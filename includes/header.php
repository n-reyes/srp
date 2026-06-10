<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';
srp_require_login();
$user = srp_user();
$role = srp_role();
$pageTitle = $pageTitle ?? 'Dashboard';
$unread = srp_unread_count($conn, (int) $user['id']);
$window = srp_current_window($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($pageTitle) ?> · <?= h(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="<?= h(APP_BASE_URL) ?>/assets/css/style.css" rel="stylesheet">
<script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
</head>
<body>
<div class="srp-layout">
  <aside class="srp-sidebar">
    <div class="srp-brand">
      <i data-lucide="boxes"></i>
      <div>
        <div class="srp-brand-title">SRP</div>
        <div class="srp-brand-sub">Supplies Requisition</div>
      </div>
    </div>

    <nav class="srp-nav">
      <a href="<?= h(APP_BASE_URL) ?>/dashboard.php" class="srp-nav-link <?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>">
        <i data-lucide="layout-dashboard"></i><span>Dashboard</span>
      </a>

      <?php if ($role === 'requestor'): ?>
        <div class="srp-nav-section">Requests</div>
        <a href="<?= h(APP_BASE_URL) ?>/requestor/create_request.php" class="srp-nav-link">
          <i data-lucide="file-plus"></i><span>New Request</span>
        </a>
        <a href="<?= h(APP_BASE_URL) ?>/requestor/my_requests.php" class="srp-nav-link">
          <i data-lucide="list"></i><span>My Requests</span>
        </a>
      <?php endif; ?>

      <?php if ($role === 'dept_head'): ?>
        <div class="srp-nav-section">Approvals</div>
        <a href="<?= h(APP_BASE_URL) ?>/approver/pending_approvals.php" class="srp-nav-link">
          <i data-lucide="check-circle-2"></i><span>Pending Approvals</span>
        </a>
        <a href="<?= h(APP_BASE_URL) ?>/approver/department_history.php" class="srp-nav-link">
          <i data-lucide="history"></i><span>Department History</span>
        </a>
      <?php endif; ?>

      <?php if ($role === 'super_admin'): ?>
        <div class="srp-nav-section">Procurement</div>
        <a href="<?= h(APP_BASE_URL) ?>/admin/requests_inbox.php" class="srp-nav-link">
          <i data-lucide="inbox"></i><span>Approved Requests</span>
        </a>
        <a href="<?= h(APP_BASE_URL) ?>/admin/consolidate.php" class="srp-nav-link">
          <i data-lucide="combine"></i><span>Consolidate</span>
        </a>
        <a href="<?= h(APP_BASE_URL) ?>/admin/consolidation_history.php" class="srp-nav-link">
          <i data-lucide="file-stack"></i><span>Consolidation History</span>
        </a>
        <div class="srp-nav-section">Management</div>
        <a href="<?= h(APP_BASE_URL) ?>/admin/items.php" class="srp-nav-link">
          <i data-lucide="package"></i><span>Item Master List</span>
        </a>
        <a href="<?= h(APP_BASE_URL) ?>/admin/users.php" class="srp-nav-link">
          <i data-lucide="users"></i><span>Users</span>
        </a>
        <a href="<?= h(APP_BASE_URL) ?>/admin/departments.php" class="srp-nav-link">
          <i data-lucide="building-2"></i><span>Departments</span>
        </a>
        <a href="<?= h(APP_BASE_URL) ?>/admin/submission_window.php" class="srp-nav-link">
          <i data-lucide="calendar-clock"></i><span>Submission Window</span>
        </a>
        <a href="<?= h(APP_BASE_URL) ?>/admin/holidays.php" class="srp-nav-link">
          <i data-lucide="calendar-x"></i><span>Holidays</span>
        </a>
        <a href="<?= h(APP_BASE_URL) ?>/admin/settings.php" class="srp-nav-link">
          <i data-lucide="settings"></i><span>Settings</span>
        </a>
        <a href="<?= h(APP_BASE_URL) ?>/admin/audit_log.php" class="srp-nav-link">
          <i data-lucide="scroll-text"></i><span>Audit Log</span>
        </a>
      <?php endif; ?>

      <?php if ($role === 'admin_dept_head'): ?>
        <div class="srp-nav-section">Final Approval</div>
        <a href="<?= h(APP_BASE_URL) ?>/admin_head/pending_consolidated.php" class="srp-nav-link">
          <i data-lucide="check-square"></i><span>Pending Consolidated</span>
        </a>
        <a href="<?= h(APP_BASE_URL) ?>/admin_head/consolidation_history.php" class="srp-nav-link">
          <i data-lucide="history"></i><span>History</span>
        </a>
      <?php endif; ?>

      <div class="srp-nav-section">Reports</div>
      <a href="<?= h(APP_BASE_URL) ?>/reports/department_summary.php" class="srp-nav-link">
        <i data-lucide="bar-chart-3"></i><span>Department Summary</span>
      </a>
      <a href="<?= h(APP_BASE_URL) ?>/reports/item_summary.php" class="srp-nav-link">
        <i data-lucide="pie-chart"></i><span>Item Summary</span>
      </a>
      <a href="<?= h(APP_BASE_URL) ?>/reports/budget_utilization.php" class="srp-nav-link">
        <i data-lucide="wallet"></i><span>Budget Utilization</span>
      </a>
      <a href="<?= h(APP_BASE_URL) ?>/reports/monthly_comparison.php" class="srp-nav-link">
        <i data-lucide="trending-up"></i><span>Monthly Comparison</span>
      </a>
      <a href="<?= h(APP_BASE_URL) ?>/reports/trend_analysis.php" class="srp-nav-link">
        <i data-lucide="activity"></i><span>Trend Analysis</span>
      </a>
      <a href="<?= h(APP_BASE_URL) ?>/reports/approval_history.php" class="srp-nav-link">
        <i data-lucide="clipboard-list"></i><span>Approval History</span>
      </a>
    </nav>
  </aside>

  <main class="srp-main">
    <header class="srp-topbar">
      <button class="srp-burger" type="button" onclick="document.body.classList.toggle('sidebar-open')">
        <i data-lucide="menu"></i>
      </button>
      <div class="srp-page-title"><?= h($pageTitle) ?></div>

      <div class="srp-topbar-right">
        <?php if ($window): ?>
          <span class="srp-window-pill window-open">
            <i data-lucide="unlock"></i> Submission window OPEN — closes <?= h(date('M d, h:i A', strtotime($window['closes_at']))) ?>
          </span>
        <?php else: ?>
          <span class="srp-window-pill window-closed">
            <i data-lucide="lock"></i> Submission window closed
          </span>
        <?php endif; ?>

        <a href="<?= h(APP_BASE_URL) ?>/notifications.php" class="srp-notif-bell" title="Notifications">
          <i data-lucide="bell"></i>
          <?php if ($unread > 0): ?>
            <span class="srp-notif-count"><?= (int) $unread ?></span>
          <?php endif; ?>
        </a>

        <div class="srp-user-chip">
          <div class="srp-user-avatar"><?= h(strtoupper(substr($user['full_name'], 0, 1))) ?></div>
          <div class="srp-user-meta">
            <div class="srp-user-name"><?= h($user['full_name']) ?></div>
            <div class="srp-user-role"><?= h(srp_role_label($role)) ?></div>
          </div>
          <a class="srp-logout" href="<?= h(APP_BASE_URL) ?>/logout.php" title="Logout">
            <i data-lucide="log-out"></i>
          </a>
        </div>
      </div>
    </header>

    <div class="srp-content">
      <?php $flash = srp_flash(); if ($flash): ?>
        <div class="alert alert-<?= h($flash['type']) ?> alert-dismissible fade show" role="alert">
          <?= h($flash['msg']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>
