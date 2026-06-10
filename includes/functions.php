<?php
/**
 * SRP — Shared helper functions: audit, notifications, submission window,
 * formatting, CSRF, and small DB shortcuts.
 */

require_once __DIR__ . '/../config/db.php';

/* -------------------- Settings -------------------- */

function srp_get_setting(mysqli $conn, string $key, string $default = ''): string {
    $stmt = $conn->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    return $res['setting_value'] ?? $default;
}

/* -------------------- HTML helpers -------------------- */

function h(?string $s): string {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

function money($n): string {
    return number_format((float) $n, 2);
}

function srp_redirect(string $path): void {
    $url = APP_BASE_URL . $path;

    // Discard any buffered output so we can either send the redirect header
    // cleanly OR present a minimal HTML page that auto-redirects via JS.
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (!headers_sent()) {
        header('Location: ' . $url);
        exit;
    }

    // Fallback: if headers were already sent (output buffering disabled in
    // php.ini, or some early output), perform a client-side redirect.
    $safe = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    echo '<!DOCTYPE html><html><head><meta charset="utf-8">';
    echo '<meta http-equiv="refresh" content="0;url=' . $safe . '">';
    echo '<title>Redirecting…</title></head><body>';
    echo '<script>window.location.replace(' . json_encode($url) . ');</script>';
    echo '<p>Redirecting to <a href="' . $safe . '">' . $safe . '</a>…</p>';
    echo '</body></html>';
    exit;
}

function srp_flash(?string $msg = null, string $type = 'success'): ?array {
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

/* -------------------- CSRF -------------------- */

function srp_csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function srp_csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . h(srp_csrf_token()) . '">';
}

function srp_csrf_check(): void {
    $given = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
    if (!hash_equals(srp_csrf_token(), $given)) {
        http_response_code(400);
        die('Invalid CSRF token. Please refresh the page and try again.');
    }
}

/* -------------------- Audit -------------------- */

function srp_audit(mysqli $conn, ?int $userId, string $action, string $entityType,
                   ?int $entityId = null, $previousValue = null, $newValue = null): void {
    $prev = $previousValue === null ? null : (is_string($previousValue) ? $previousValue : json_encode($previousValue));
    $new  = $newValue === null ? null : (is_string($newValue) ? $newValue : json_encode($newValue));
    $ip   = $_SERVER['REMOTE_ADDR']     ?? null;
    $ua   = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

    $stmt = $conn->prepare(
        'INSERT INTO audit_log (user_id, action, entity_type, entity_id, previous_value, new_value, ip_address, user_agent)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('ississss', $userId, $action, $entityType, $entityId, $prev, $new, $ip, $ua);
    $stmt->execute();
}

/* -------------------- Notifications -------------------- */

function srp_notify(mysqli $conn, int $userId, string $title, string $message,
                    string $type = 'info', ?string $link = null, bool $sendEmail = true): int {
    $stmt = $conn->prepare(
        'INSERT INTO notifications (user_id, title, message, type, link) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('issss', $userId, $title, $message, $type, $link);
    $stmt->execute();
    $nid = $stmt->insert_id;

    if ($sendEmail) {
        require_once __DIR__ . '/../config/mailer.php';
        $u = $conn->prepare('SELECT email FROM users WHERE id = ?');
        $u->bind_param('i', $userId);
        $u->execute();
        $row = $u->get_result()->fetch_assoc();
        if ($row && filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            $body = '<h3>' . h($title) . '</h3><p>' . nl2br(h($message)) . '</p>';
            if ($link) {
                $body .= '<p><a href="' . h($link) . '">Open in SRP</a></p>';
            }
            $res = srp_send_email($conn, $row['email'], $title, $body);
            $upd = $conn->prepare('UPDATE notifications SET email_sent = ?, email_status = ? WHERE id = ?');
            $sent = $res['ok'] ? 1 : 0;
            $status = $res['status'];
            $upd->bind_param('isi', $sent, $status, $nid);
            $upd->execute();
        }
    }

    return $nid;
}

function srp_notify_role(mysqli $conn, array $roles, string $title, string $message,
                         string $type = 'info', ?string $link = null, bool $sendEmail = true): int {
    $placeholders = implode(',', array_fill(0, count($roles), '?'));
    $types = str_repeat('s', count($roles));
    $stmt = $conn->prepare("SELECT id FROM users WHERE role IN ($placeholders) AND is_active = 1");
    $stmt->bind_param($types, ...$roles);
    $stmt->execute();
    $res = $stmt->get_result();
    $n = 0;
    while ($u = $res->fetch_assoc()) {
        srp_notify($conn, (int) $u['id'], $title, $message, $type, $link, $sendEmail);
        $n++;
    }
    return $n;
}

function srp_unread_count(mysqli $conn, int $userId): int {
    $stmt = $conn->prepare('SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    return (int) ($stmt->get_result()->fetch_assoc()['c'] ?? 0);
}

/* -------------------- Submission Window -------------------- */

function srp_is_holiday(mysqli $conn, string $ymd): bool {
    $stmt = $conn->prepare('SELECT 1 FROM holidays WHERE holiday_date = ?');
    $stmt->bind_param('s', $ymd);
    $stmt->execute();
    return (bool) $stmt->get_result()->fetch_assoc();
}

/** Returns next working date >= $startYmd (skips Sat/Sun and holidays). */
function srp_next_working_day(mysqli $conn, string $startYmd): string {
    $d = new DateTime($startYmd);
    while (true) {
        $dow = (int) $d->format('w'); // 0 Sun .. 6 Sat
        $ymd = $d->format('Y-m-d');
        if ($dow !== 0 && $dow !== 6 && !srp_is_holiday($conn, $ymd)) {
            return $ymd;
        }
        $d->modify('+1 day');
    }
}

/** Returns the currently OPEN submission window row, or null. */
function srp_current_window(mysqli $conn): ?array {
    $stmt = $conn->prepare(
        "SELECT * FROM submission_windows
         WHERE status = 'open' AND NOW() BETWEEN opens_at AND closes_at
         ORDER BY opens_at DESC LIMIT 1"
    );
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ?: null;
}

function srp_window_is_open(mysqli $conn): bool {
    return srp_current_window($conn) !== null;
}

/* -------------------- References -------------------- */

function srp_generate_reference(string $prefix): string {
    return $prefix . '-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
}

/* -------------------- Status badge helpers -------------------- */

function srp_status_badge(string $status): string {
    $map = [
        'draft'           => ['secondary',  'Draft'],
        'submitted'       => ['info',       'Submitted'],
        'approved_dept'   => ['primary',    'Approved by Dept Head'],
        'returned'        => ['warning',    'Returned'],
        'rejected'        => ['danger',     'Rejected'],
        'consolidated'    => ['primary',    'Consolidated'],
        'approved_final'  => ['success',    'Final Approved'],
        'prf_generated'   => ['success',    'PRF Generated'],
        'expired'         => ['dark',       'Expired'],
        'open'            => ['success',    'Open'],
        'closed'          => ['secondary',  'Closed'],
        'scheduled'       => ['info',       'Scheduled'],
        'approved'        => ['success',    'Approved'],
        'success'         => ['success',    'Success'],
        'failed'          => ['danger',     'Failed'],
        'pending'         => ['warning',    'Pending'],
    ];
    [$cls, $lbl] = $map[$status] ?? ['secondary', ucfirst($status)];
    return '<span class="badge bg-' . $cls . '">' . h($lbl) . '</span>';
}

function srp_role_label(string $role): string {
    return [
        'super_admin'      => 'Super Admin / Purchasing',
        'admin_dept_head'  => 'Admin Department Head',
        'dept_head'        => 'Department Head Approver',
        'requestor'        => 'Requestor',
    ][$role] ?? $role;
}

function srp_cycle_label(string $cycle): string {
    return [
        'office_quarterly'  => 'Office (Quarterly)',
        'cleaning_monthly'  => 'Cleaning (Monthly)',
    ][$cycle] ?? $cycle;
}
