<?php
$pageTitle = 'Submission Window Control';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['super_admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    srp_csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'open_manual') {
        $cyclePeriod = trim($_POST['cycle_period'] ?? '');
        $cycleType   = $_POST['cycle_type'] ?? 'office_quarterly';
        $opensAt     = $_POST['opens_at'] ?? '';
        $closesAt    = $_POST['closes_at'] ?? '';

        // Close any currently-open windows of the same type
        $conn->query("UPDATE submission_windows SET status='closed' WHERE status='open' AND cycle_type='" . $conn->real_escape_string($cycleType) . "'");

        $stmt = $conn->prepare("INSERT INTO submission_windows (cycle_type, cycle_period, opens_at, closes_at, status) VALUES (?,?,?,?,'open')");
        $stmt->bind_param('ssss', $cycleType, $cyclePeriod, $opensAt, $closesAt);
        $stmt->execute();
        $wid = $stmt->insert_id;

        srp_audit($conn, srp_user_id(), 'open_window_manual', 'submission_window', $wid, null,
                  ['period'=>$cyclePeriod,'opens'=>$opensAt,'closes'=>$closesAt]);

        srp_notify_role($conn, ['requestor','dept_head','admin_dept_head','super_admin'],
            "Submission window OPEN — $cyclePeriod",
            "The submission window for cycle $cyclePeriod is now open. Closes at " . date('M d, Y h:i A', strtotime($closesAt)) . ".",
            'success', APP_BASE_URL . '/dashboard.php');

        srp_flash('Window opened and users notified.');
    } elseif ($action === 'close') {
        $id = (int) $_POST['id'];
        $conn->query("UPDATE submission_windows SET status='closed' WHERE id=$id");
        // mark expired drafts
        $conn->query("UPDATE requests SET status='expired' WHERE status='draft' AND submission_window_id=$id");
        srp_audit($conn, srp_user_id(), 'close_window','submission_window',$id);
        srp_flash('Window closed and drafts marked as expired.');
    } elseif ($action === 'schedule_next') {
        // Compute next opening based on settings, holiday-aware
        $day  = (int) srp_get_setting($conn, 'submission_open_day', '8');
        $days = (int) srp_get_setting($conn, 'submission_window_days', '2');
        $closeTime = srp_get_setting($conn, 'submission_close_time', '12:00:00');

        $year = (int) date('Y');
        $month = (int) date('n');
        // For this month if not yet passed; otherwise next month.
        $candidate = sprintf('%04d-%02d-%02d', $year, $month, $day);
        if (strtotime($candidate) < strtotime(date('Y-m-d'))) {
            $next = strtotime("+1 month", strtotime($candidate));
            $candidate = date('Y-m-d', $next);
        }
        $openYmd = srp_next_working_day($conn, $candidate);
        $opensAt = $openYmd . ' 08:00:00';
        $closesAt = date('Y-m-d', strtotime("+" . ($days - 1) . " days", strtotime($openYmd))) . ' ' . $closeTime;

        $period = date('Y-m', strtotime($openYmd));
        $stmt = $conn->prepare("INSERT INTO submission_windows (cycle_type, cycle_period, opens_at, closes_at, status) VALUES ('office_quarterly', ?, ?, ?, 'scheduled')");
        $stmt->bind_param('sss', $period, $opensAt, $closesAt);
        $stmt->execute();
        $wid = $stmt->insert_id;
        srp_audit($conn, srp_user_id(),'schedule_window','submission_window',$wid,null,['opens'=>$opensAt,'closes'=>$closesAt]);
        srp_flash("Next window scheduled: opens $opensAt, closes $closesAt.");
    }

    srp_redirect('/admin/submission_window.php');
}

$windows = $conn->query("SELECT * FROM submission_windows ORDER BY opens_at DESC LIMIT 50");
$current = srp_current_window($conn);
?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="srp-card">
      <div class="srp-card-h">
        <h3><i data-lucide="calendar-clock" style="width:18px;height:18px;vertical-align:-3px"></i> Submission Windows</h3>
        <form method="post" class="d-inline">
          <?= srp_csrf_field() ?>
          <input type="hidden" name="action" value="schedule_next">
          <button class="btn btn-sm btn-outline-primary"><i data-lucide="calendar-plus" style="width:14px;height:14px;vertical-align:-2px"></i> Schedule Next (auto)</button>
        </form>
      </div>
      <table class="table align-middle">
        <thead><tr><th>Period</th><th>Type</th><th>Opens</th><th>Closes</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php while ($w = $windows->fetch_assoc()): ?>
            <tr>
              <td><strong><?= h($w['cycle_period']) ?></strong></td>
              <td><?= h(srp_cycle_label($w['cycle_type'])) ?></td>
              <td><?= h(date('M d, Y h:i A', strtotime($w['opens_at']))) ?></td>
              <td><?= h(date('M d, Y h:i A', strtotime($w['closes_at']))) ?></td>
              <td><?= srp_status_badge($w['status']) ?></td>
              <td>
                <?php if ($w['status'] === 'open'): ?>
                  <form method="post" class="d-inline">
                    <?= srp_csrf_field() ?>
                    <input type="hidden" name="action" value="close">
                    <input type="hidden" name="id" value="<?= (int) $w['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Close this window now?')">Close</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="srp-card">
      <div class="srp-card-h"><h3><i data-lucide="unlock" style="width:18px;height:18px;vertical-align:-3px"></i> Open Window Manually</h3></div>
      <p class="text-muted small">Use this to override the schedule and open a window immediately (e.g. for testing).</p>
      <form method="post">
        <?= srp_csrf_field() ?>
        <input type="hidden" name="action" value="open_manual">
        <div class="mb-2"><label class="form-label">Cycle Type</label>
          <select name="cycle_type" class="form-select">
            <option value="office_quarterly">Office Supplies (Quarterly)</option>
            <option value="cleaning_monthly">Cleaning Supplies (Monthly)</option>
          </select></div>
        <div class="mb-2"><label class="form-label">Cycle Period</label>
          <input class="form-control" name="cycle_period" value="<?= h(date('Y-m')) ?>" required></div>
        <div class="mb-2"><label class="form-label">Opens At</label>
          <input type="datetime-local" name="opens_at" class="form-control" value="<?= h(date('Y-m-d\TH:i')) ?>" required></div>
        <div class="mb-3"><label class="form-label">Closes At</label>
          <input type="datetime-local" name="closes_at" class="form-control" value="<?= h(date('Y-m-d\TH:i', strtotime('+2 days'))) ?>" required></div>
        <button class="btn btn-primary"><i data-lucide="play" style="width:14px;height:14px;vertical-align:-2px"></i> Open Window</button>
      </form>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
