<?php
$pageTitle = 'System Settings';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['super_admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    srp_csrf_check();
    foreach ($_POST as $key => $val) {
        if ($key === 'csrf_token') continue;
        $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $val = is_array($val) ? json_encode($val) : (string) $val;
        $stmt->bind_param('ss', $key, $val);
        $stmt->execute();
    }
    srp_audit($conn, srp_user_id(),'update_settings','settings',null);
    srp_flash('Settings updated.');
    srp_redirect('/admin/settings.php');
}

$rows = $conn->query("SELECT setting_key, setting_value FROM settings");
$cfg = [];
while ($r = $rows->fetch_assoc()) $cfg[$r['setting_key']] = $r['setting_value'];
?>
<form method="post">
  <?= srp_csrf_field() ?>
  <div class="srp-card mb-3">
    <div class="srp-card-h"><h3><i data-lucide="building" style="width:18px;height:18px;vertical-align:-3px"></i> Organization</h3></div>
    <div class="mb-2"><label class="form-label">Company Name</label><input class="form-control" name="company_name" value="<?= h($cfg['company_name'] ?? '') ?>"></div>
  </div>

  <div class="srp-card mb-3">
    <div class="srp-card-h"><h3><i data-lucide="calendar-clock" style="width:18px;height:18px;vertical-align:-3px"></i> Submission Window</h3></div>
    <div class="row g-2">
      <div class="col-md-4"><label class="form-label">Window Open Day of Month</label><input type="number" min="1" max="28" class="form-control" name="submission_open_day" value="<?= h($cfg['submission_open_day'] ?? '8') ?>"></div>
      <div class="col-md-4"><label class="form-label">Open Duration (days)</label><input type="number" min="1" class="form-control" name="submission_window_days" value="<?= h($cfg['submission_window_days'] ?? '2') ?>"></div>
      <div class="col-md-4"><label class="form-label">Close Time</label><input type="time" class="form-control" name="submission_close_time" value="<?= h($cfg['submission_close_time'] ?? '12:00:00') ?>"></div>
    </div>
  </div>

  <div class="srp-card mb-3">
    <div class="srp-card-h"><h3><i data-lucide="link" style="width:18px;height:18px;vertical-align:-3px"></i> PRF Portal Integration</h3></div>
    <div class="mb-2"><label class="form-label">PRF API Endpoint</label><input class="form-control" name="prf_portal_endpoint" value="<?= h($cfg['prf_portal_endpoint'] ?? '') ?>"></div>
    <p class="form-text">On final approval, the system POSTs the consolidated request to this URL. Configure your PRF Portal to accept this payload.</p>
  </div>

  <div class="srp-card mb-3">
    <div class="srp-card-h"><h3><i data-lucide="mail" style="width:18px;height:18px;vertical-align:-3px"></i> SMTP (Email)</h3></div>
    <div class="row g-2">
      <div class="col-md-6"><label class="form-label">Host</label><input class="form-control" name="smtp_host" value="<?= h($cfg['smtp_host'] ?? '') ?>"></div>
      <div class="col-md-2"><label class="form-label">Port</label><input class="form-control" name="smtp_port" value="<?= h($cfg['smtp_port'] ?? '587') ?>"></div>
      <div class="col-md-4"><label class="form-label">From Name</label><input class="form-control" name="smtp_from_name" value="<?= h($cfg['smtp_from_name'] ?? '') ?>"></div>
      <div class="col-md-6"><label class="form-label">Username</label><input class="form-control" name="smtp_user" value="<?= h($cfg['smtp_user'] ?? '') ?>"></div>
      <div class="col-md-6"><label class="form-label">Password</label><input type="password" class="form-control" name="smtp_pass" value="<?= h($cfg['smtp_pass'] ?? '') ?>"></div>
    </div>
    <p class="form-text">Email is sent via PHPMailer if installed (drop into /lib/PHPMailer/src/ or composer install). Otherwise notifications are logged in-app only.</p>
  </div>

  <button class="btn btn-primary"><i data-lucide="save" style="width:14px;height:14px;vertical-align:-2px"></i> Save Settings</button>
</form>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
