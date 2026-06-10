<?php
$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';

$role   = srp_role();
$uid    = srp_user_id();
$deptId = srp_dept_id();

/* ---- Pull role-specific stats ---- */
$stats = [];

if ($role === 'requestor') {
    $r = $conn->prepare("SELECT
        SUM(status='draft') AS drafts,
        SUM(status='submitted') AS submitted,
        SUM(status IN ('approved_dept','consolidated','approved_final','prf_generated')) AS approved,
        SUM(status IN ('returned','rejected','expired')) AS issues
        FROM requests WHERE requestor_id = ?");
    $r->bind_param('i', $uid);
    $r->execute();
    $stats = $r->get_result()->fetch_assoc() ?: [];

} elseif ($role === 'dept_head') {
    $r = $conn->prepare("SELECT
        SUM(status='submitted') AS pending,
        SUM(status='approved_dept') AS approved,
        SUM(status IN ('returned','rejected')) AS rejected,
        COUNT(*) AS total
        FROM requests WHERE department_id = ?");
    $r->bind_param('i', $deptId);
    $r->execute();
    $stats = $r->get_result()->fetch_assoc() ?: [];

} elseif ($role === 'super_admin') {
    $stats = $conn->query("SELECT
        (SELECT COUNT(*) FROM requests WHERE status='approved_dept') AS to_consolidate,
        (SELECT COUNT(*) FROM consolidations WHERE status IN ('draft','submitted')) AS in_progress,
        (SELECT COUNT(*) FROM consolidations WHERE status IN ('approved','prf_generated')) AS approved,
        (SELECT COUNT(*) FROM requests WHERE status='submitted') AS pending_dept
    ")->fetch_assoc();

} elseif ($role === 'admin_dept_head') {
    $stats = $conn->query("SELECT
        (SELECT COUNT(*) FROM consolidations WHERE status='submitted') AS pending,
        (SELECT COUNT(*) FROM consolidations WHERE status='approved') AS approved,
        (SELECT COUNT(*) FROM consolidations WHERE status='returned') AS returned,
        (SELECT COUNT(*) FROM consolidations WHERE status='prf_generated') AS prf
    ")->fetch_assoc();
}

/* ---- Budget summary (current year) ---- */
$year = date('Y');
$budget = $conn->query("SELECT COALESCE(SUM(total_estimated_cost),0) AS budget
    FROM requests
    WHERE status IN ('approved_final','prf_generated','consolidated','approved_dept')
      AND YEAR(created_at) = $year")->fetch_assoc();

/* ---- Recent activity ---- */
$recentSql = "SELECT r.id, r.reference_no, r.status, r.total_estimated_cost, r.created_at,
                     d.name AS dept_name, u.full_name AS requestor
              FROM requests r
              JOIN departments d ON d.id = r.department_id
              JOIN users u ON u.id = r.requestor_id";
if ($role === 'requestor') {
    $recentSql .= " WHERE r.requestor_id = $uid";
} elseif ($role === 'dept_head') {
    $recentSql .= " WHERE r.department_id = $deptId";
}
$recentSql .= " ORDER BY r.created_at DESC LIMIT 8";
$recent = $conn->query($recentSql);
?>
<div class="srp-stats">
  <?php if ($role === 'requestor'): ?>
    <div class="srp-stat">
      <div class="srp-stat-icon"><i data-lucide="file-edit"></i></div>
      <div class="srp-stat-label">Draft Requests</div>
      <div class="srp-stat-value"><?= (int) ($stats['drafts'] ?? 0) ?></div>
      <div class="srp-stat-foot">Awaiting completion</div>
    </div>
    <div class="srp-stat">
      <div class="srp-stat-icon"><i data-lucide="send"></i></div>
      <div class="srp-stat-label">Submitted</div>
      <div class="srp-stat-value"><?= (int) ($stats['submitted'] ?? 0) ?></div>
      <div class="srp-stat-foot">Pending Dept Head review</div>
    </div>
    <div class="srp-stat">
      <div class="srp-stat-icon green"><i data-lucide="check"></i></div>
      <div class="srp-stat-label">Approved / Forwarded</div>
      <div class="srp-stat-value"><?= (int) ($stats['approved'] ?? 0) ?></div>
    </div>
    <div class="srp-stat">
      <div class="srp-stat-icon red"><i data-lucide="alert-circle"></i></div>
      <div class="srp-stat-label">Returned / Rejected</div>
      <div class="srp-stat-value"><?= (int) ($stats['issues'] ?? 0) ?></div>
    </div>
  <?php elseif ($role === 'dept_head'): ?>
    <div class="srp-stat">
      <div class="srp-stat-icon amber"><i data-lucide="clock"></i></div>
      <div class="srp-stat-label">Pending My Approval</div>
      <div class="srp-stat-value"><?= (int) ($stats['pending'] ?? 0) ?></div>
    </div>
    <div class="srp-stat">
      <div class="srp-stat-icon green"><i data-lucide="check"></i></div>
      <div class="srp-stat-label">Approved</div>
      <div class="srp-stat-value"><?= (int) ($stats['approved'] ?? 0) ?></div>
    </div>
    <div class="srp-stat">
      <div class="srp-stat-icon red"><i data-lucide="x"></i></div>
      <div class="srp-stat-label">Returned / Rejected</div>
      <div class="srp-stat-value"><?= (int) ($stats['rejected'] ?? 0) ?></div>
    </div>
    <div class="srp-stat">
      <div class="srp-stat-icon"><i data-lucide="archive"></i></div>
      <div class="srp-stat-label">Total Dept Requests</div>
      <div class="srp-stat-value"><?= (int) ($stats['total'] ?? 0) ?></div>
    </div>
  <?php elseif ($role === 'super_admin'): ?>
    <div class="srp-stat">
      <div class="srp-stat-icon amber"><i data-lucide="combine"></i></div>
      <div class="srp-stat-label">Ready to Consolidate</div>
      <div class="srp-stat-value"><?= (int) ($stats['to_consolidate'] ?? 0) ?></div>
    </div>
    <div class="srp-stat">
      <div class="srp-stat-icon"><i data-lucide="clock"></i></div>
      <div class="srp-stat-label">Consolidations in Progress</div>
      <div class="srp-stat-value"><?= (int) ($stats['in_progress'] ?? 0) ?></div>
    </div>
    <div class="srp-stat">
      <div class="srp-stat-icon green"><i data-lucide="check"></i></div>
      <div class="srp-stat-label">Approved / PRF</div>
      <div class="srp-stat-value"><?= (int) ($stats['approved'] ?? 0) ?></div>
    </div>
    <div class="srp-stat">
      <div class="srp-stat-icon"><i data-lucide="inbox"></i></div>
      <div class="srp-stat-label">Dept Pending Approvals</div>
      <div class="srp-stat-value"><?= (int) ($stats['pending_dept'] ?? 0) ?></div>
    </div>
  <?php elseif ($role === 'admin_dept_head'): ?>
    <div class="srp-stat">
      <div class="srp-stat-icon amber"><i data-lucide="clock"></i></div>
      <div class="srp-stat-label">Awaiting Final Approval</div>
      <div class="srp-stat-value"><?= (int) ($stats['pending'] ?? 0) ?></div>
    </div>
    <div class="srp-stat">
      <div class="srp-stat-icon green"><i data-lucide="check"></i></div>
      <div class="srp-stat-label">Approved</div>
      <div class="srp-stat-value"><?= (int) ($stats['approved'] ?? 0) ?></div>
    </div>
    <div class="srp-stat">
      <div class="srp-stat-icon red"><i data-lucide="rotate-ccw"></i></div>
      <div class="srp-stat-label">Returned</div>
      <div class="srp-stat-value"><?= (int) ($stats['returned'] ?? 0) ?></div>
    </div>
    <div class="srp-stat">
      <div class="srp-stat-icon"><i data-lucide="file-check"></i></div>
      <div class="srp-stat-label">PRF Generated</div>
      <div class="srp-stat-value"><?= (int) ($stats['prf'] ?? 0) ?></div>
    </div>
  <?php endif; ?>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="srp-card">
      <div class="srp-card-h">
        <h3><i data-lucide="activity" style="width:18px;height:18px;vertical-align:-3px"></i> Recent Requests</h3>
        <?php if ($role === 'requestor'): ?>
          <a href="<?= h(APP_BASE_URL) ?>/requestor/my_requests.php" class="btn btn-sm btn-outline-primary">View all</a>
        <?php endif; ?>
      </div>
      <?php if ($recent && $recent->num_rows): ?>
        <div class="table-responsive">
          <table class="table align-middle">
            <thead><tr>
              <th>Reference</th>
              <th>Department</th>
              <th>Requestor</th>
              <th class="text-end">Est. Cost</th>
              <th>Status</th>
              <th>Created</th>
              <th></th>
            </tr></thead>
            <tbody>
            <?php while ($r = $recent->fetch_assoc()): ?>
              <tr>
                <td><code><?= h($r['reference_no']) ?></code></td>
                <td><?= h($r['dept_name']) ?></td>
                <td><?= h($r['requestor']) ?></td>
                <td class="text-end">₱ <?= money($r['total_estimated_cost']) ?></td>
                <td><?= srp_status_badge($r['status']) ?></td>
                <td><?= h(date('M d, Y', strtotime($r['created_at']))) ?></td>
                <td>
                  <?php
                    $viewBase = APP_BASE_URL . ($role === 'dept_head' ? '/approver/review_request.php'
                                              : ($role === 'super_admin' ? '/admin/view_request.php'
                                              : '/requestor/view_request.php'));
                  ?>
                  <a href="<?= h($viewBase) ?>?id=<?= (int) $r['id'] ?>" class="btn btn-sm btn-light">
                    <i data-lucide="eye" style="width:14px;height:14px"></i>
                  </a>
                </td>
              </tr>
            <?php endwhile; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="empty-state">
          <i data-lucide="inbox"></i>
          <div class="empty-state-title">No requests yet</div>
          <p>Recent requests will appear here once activity begins.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="srp-card mb-3">
      <div class="srp-card-h"><h3><i data-lucide="wallet" style="width:18px;height:18px;vertical-align:-3px"></i> Budget (<?= h($year) ?>)</h3></div>
      <div class="srp-stat-value">₱ <?= money($budget['budget']) ?></div>
      <div class="srp-stat-foot">Total estimated cost of approved/consolidated requests this year.</div>
    </div>

    <div class="srp-card">
      <div class="srp-card-h"><h3><i data-lucide="calendar-clock" style="width:18px;height:18px;vertical-align:-3px"></i> Submission Window</h3></div>
      <?php if ($window): ?>
        <p class="mb-1"><strong>Status:</strong> <span class="badge bg-success">OPEN</span></p>
        <p class="mb-1"><strong>Period:</strong> <?= h($window['cycle_period']) ?></p>
        <p class="mb-1"><strong>Opens:</strong> <?= h(date('M d, Y h:i A', strtotime($window['opens_at']))) ?></p>
        <p class="mb-0"><strong>Closes:</strong> <?= h(date('M d, Y h:i A', strtotime($window['closes_at']))) ?></p>
      <?php else: ?>
        <p class="mb-1"><strong>Status:</strong> <span class="badge bg-secondary">CLOSED</span></p>
        <p class="text-muted small mb-0">Window opens automatically on the 8th of the month (or next working day) and remains open for 2 days, closing at 12:00 NN.</p>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
