<?php
require_once __DIR__ . '/includes/auth.php';

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    srp_csrf_check();
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';
    if ($email === '' || $pass === '') {
        $error = 'Please enter both email and password.';
    } else {
        $r = srp_login($conn, $email, $pass);
        if ($r['ok']) {
            srp_redirect('/dashboard.php');
        } else {
            $error = $r['error'];
        }
    }
}

if (!empty($_SESSION['user'])) {
    srp_redirect('/dashboard.php');
}

$flash = srp_flash();
$msg = $_GET['msg'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Sign in · <?= h(APP_NAME) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="<?= h(APP_BASE_URL) ?>/assets/css/style.css" rel="stylesheet">
<script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
</head>
<body>
<div class="srp-login-wrap">
  <div class="srp-login-panel">
    <h1>Supplies Requisition Portal</h1>
    <p class="lead">Centralized submission, approval, consolidation, and reporting for organizational supplies procurement.</p>
    <div class="features">
      <div class="feat"><i data-lucide="check-circle"></i> Multi-level approval workflow</div>
      <div class="feat"><i data-lucide="check-circle"></i> Automatic consolidation of duplicate requests</div>
      <div class="feat"><i data-lucide="check-circle"></i> Real-time budget &amp; request tracking</div>
      <div class="feat"><i data-lucide="check-circle"></i> PRF Portal integration</div>
      <div class="feat"><i data-lucide="check-circle"></i> Full audit trail &amp; historical reports</div>
    </div>
  </div>

  <div class="srp-login-form">
    <div class="card">
      <div class="card-body">
        <div class="srp-login-brand"><i data-lucide="boxes"></i> SRP</div>
        <h4 class="mb-1">Welcome back</h4>
        <p class="text-muted mb-4">Sign in to your account to continue</p>

        <?php if ($error): ?>
          <div class="alert alert-danger py-2"><?= h($error) ?></div>
        <?php endif; ?>
        <?php if ($msg === 'login_required'): ?>
          <div class="alert alert-warning py-2">Please sign in to continue.</div>
        <?php endif; ?>
        <?php if ($msg === 'logged_out'): ?>
          <div class="alert alert-success py-2">You have been signed out.</div>
        <?php endif; ?>

        <form method="post" action="">
          <?= srp_csrf_field() ?>
          <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" name="email" class="form-control" placeholder="you@company.com" required autofocus>
          </div>
          <div class="mb-3">
            <label class="form-label">Password</label>
            <input type="password" name="password" class="form-control" placeholder="********" required>
          </div>
          <button class="btn btn-primary w-100" type="submit">
            <i data-lucide="log-in" style="width:16px;height:16px;vertical-align:-3px"></i>
            Sign in
          </button>
        </form>

        <div class="mt-4 small text-muted">
          <strong>Demo accounts:</strong><br>
          superadmin@srp.local · adminhead@srp.local<br>
          ithead@srp.local · itreq@srp.local<br>
          (password: <code>Password123!</code>)
        </div>
      </div>
    </div>
  </div>
</div>
<script>lucide.createIcons();</script>
</body>
</html>
