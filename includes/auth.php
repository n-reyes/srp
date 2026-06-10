<?php
/**
 * SRP — Authentication & access control helpers.
 */

// Output buffering must be on so srp_redirect()/header() can run even after
// header.php has already emitted HTML on POST-handler pages.
if (!ob_get_level()) {
    ob_start();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';

function srp_login(mysqli $conn, string $email, string $password): array {
    $stmt = $conn->prepare('SELECT id, full_name, email, password_hash, role, department_id, is_active FROM users WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if (!$user) {
        return ['ok' => false, 'error' => 'No account found with that email.'];
    }
    if (!$user['is_active']) {
        return ['ok' => false, 'error' => 'This account is deactivated.'];
    }
    if (!password_verify($password, $user['password_hash'])) {
        return ['ok' => false, 'error' => 'Incorrect password.'];
    }

    $upd = $conn->prepare('UPDATE users SET last_login = NOW() WHERE id = ?');
    $upd->bind_param('i', $user['id']);
    $upd->execute();

    $_SESSION['user'] = [
        'id'            => (int) $user['id'],
        'full_name'     => $user['full_name'],
        'email'         => $user['email'],
        'role'          => $user['role'],
        'department_id' => $user['department_id'] ? (int) $user['department_id'] : null,
    ];

    srp_audit($conn, $user['id'], 'login', 'user', $user['id']);

    return ['ok' => true, 'user' => $_SESSION['user']];
}

function srp_logout(mysqli $conn): void {
    if (!empty($_SESSION['user'])) {
        srp_audit($conn, $_SESSION['user']['id'], 'logout', 'user', $_SESSION['user']['id']);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function srp_require_login(): void {
    if (empty($_SESSION['user'])) {
        header('Location: ' . APP_BASE_URL . '/index.php?msg=login_required');
        exit;
    }
}

function srp_require_role(array $allowed): void {
    srp_require_login();
    if (!in_array($_SESSION['user']['role'], $allowed, true)) {
        http_response_code(403);
        echo '<div style="padding:40px;font-family:sans-serif"><h2>403 — Access denied</h2><p>You do not have permission to view this page.</p><p><a href="' . htmlspecialchars(APP_BASE_URL) . '/dashboard.php">Return to dashboard</a></p></div>';
        exit;
    }
}

function srp_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function srp_role(): ?string {
    return $_SESSION['user']['role'] ?? null;
}

function srp_user_id(): ?int {
    return isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null;
}

function srp_dept_id(): ?int {
    return $_SESSION['user']['department_id'] ?? null;
}
