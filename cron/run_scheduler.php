<?php
/**
 * SRP — Submission window scheduler (cron-style)
 *
 * Run this every 5 minutes via Windows Task Scheduler or cron:
 *   php C:\xampp\htdocs\srp\cron\run_scheduler.php
 *
 * Responsibilities:
 *   1. If a scheduled window's `opens_at` has arrived, mark it 'open' and notify users.
 *   2. If a window's `closes_at` has passed, mark it 'closed' and expire any drafts.
 *   3. Auto-schedule the next monthly window if one isn't already scheduled.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$now = date('Y-m-d H:i:s');

/* 1. Open any scheduled windows that have reached opens_at. */
$toOpen = $conn->query("SELECT * FROM submission_windows WHERE status='scheduled' AND opens_at <= '$now'");
while ($w = $toOpen->fetch_assoc()) {
    $conn->query("UPDATE submission_windows SET status='open', notified=1 WHERE id={$w['id']}");
    srp_notify_role($conn, ['requestor','dept_head','admin_dept_head','super_admin'],
        "Submission window OPEN — {$w['cycle_period']}",
        "The submission window for cycle {$w['cycle_period']} is now open. Closes at " . date('M d, Y h:i A', strtotime($w['closes_at'])) . ". Please remember to attach inventory evidence pictures.",
        'success', APP_BASE_URL . '/dashboard.php');
    echo "[OPEN] Window #{$w['id']} ({$w['cycle_period']})\n";
}

/* 2. Close windows past their closes_at. */
$toClose = $conn->query("SELECT * FROM submission_windows WHERE status='open' AND closes_at <= '$now'");
while ($w = $toClose->fetch_assoc()) {
    $conn->query("UPDATE submission_windows SET status='closed' WHERE id={$w['id']}");
    $conn->query("UPDATE requests SET status='expired' WHERE status='draft' AND submission_window_id={$w['id']}");
    srp_notify_role($conn, ['requestor','dept_head','admin_dept_head','super_admin'],
        "Submission window CLOSED — {$w['cycle_period']}",
        "The submission window for {$w['cycle_period']} has closed. Any unsubmitted drafts have been marked as expired.",
        'info', APP_BASE_URL . '/dashboard.php');
    echo "[CLOSE] Window #{$w['id']} ({$w['cycle_period']})\n";
}

/* 3. Auto-schedule next month's window if nothing is scheduled. */
$res = $conn->query("SELECT COUNT(*) c FROM submission_windows WHERE status='scheduled'");
$scheduled = (int) $res->fetch_assoc()['c'];
if ($scheduled === 0) {
    $day  = (int) srp_get_setting($conn, 'submission_open_day', '8');
    $days = (int) srp_get_setting($conn, 'submission_window_days', '2');
    $closeTime = srp_get_setting($conn, 'submission_close_time', '12:00:00');

    $year = (int) date('Y');
    $month = (int) date('n');
    $candidate = sprintf('%04d-%02d-%02d', $year, $month, $day);
    if (strtotime($candidate) < strtotime(date('Y-m-d'))) {
        $candidate = date('Y-m-d', strtotime('+1 month', strtotime($candidate)));
    }
    $openYmd = srp_next_working_day($conn, $candidate);
    $opensAt = $openYmd . ' 08:00:00';
    $closeYmd = date('Y-m-d', strtotime("+" . ($days - 1) . " days", strtotime($openYmd)));
    $closesAt = $closeYmd . ' ' . $closeTime;
    $period = date('Y-m', strtotime($openYmd));

    $stmt = $conn->prepare("INSERT INTO submission_windows (cycle_type, cycle_period, opens_at, closes_at, status) VALUES ('office_quarterly', ?, ?, ?, 'scheduled')");
    $stmt->bind_param('sss', $period, $opensAt, $closesAt);
    $stmt->execute();
    echo "[SCHED] Next window for $period — opens $opensAt, closes $closesAt\n";
}

echo "Done @ $now\n";
