<?php
$pageTitle = 'Pending Approvals';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['dept_head']);

$deptId = srp_dept_id();

$stmt = $conn->prepare(
    "SELECT r.*, u.full_name AS requestor_name
     FROM requests r
     JOIN users u ON u.id = r.requestor_id
     WHERE r.department_id = ? AND r.status = 'submitted'
     ORDER BY r.submitted_at ASC"
);
$stmt->bind_param('i', $deptId);
$stmt->execute();
$rows = $stmt->get_result();
?>
<div class="srp-card">
  <div class="srp-card-h">
    <h3><i data-lucide="check-circle-2" style="width:18px;height:18px;vertical-align:-3px"></i> Pending Approvals</h3>
    <span class="badge bg-warning"><?= (int) $rows->num_rows ?> awaiting review</span>
  </div>

  <?php if ($rows->num_rows === 0): ?>
    <div class="empty-state">
      <i data-lucide="check-check"></i>
      <div class="empty-state-title">All caught up</div>
      <p>No requests are currently waiting for your review.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr>
          <th>Reference</th>
          <th>Requestor</th>
          <th>Cycle</th>
          <th class="text-end">Items</th>
          <th class="text-end">Est. Cost</th>
          <th>Submitted</th>
          <th></th>
        </tr></thead>
        <tbody>
        <?php while ($r = $rows->fetch_assoc()): ?>
          <tr>
            <td><code><?= h($r['reference_no']) ?></code></td>
            <td><?= h($r['requestor_name']) ?></td>
            <td><?= h(srp_cycle_label($r['cycle_type'])) ?> · <?= h($r['cycle_period']) ?></td>
            <td class="text-end"><?= (int) $r['total_items'] ?></td>
            <td class="text-end">₱ <?= money($r['total_estimated_cost']) ?></td>
            <td><?= h(date('M d, Y h:i A', strtotime($r['submitted_at']))) ?></td>
            <td><a href="<?= h(APP_BASE_URL) ?>/approver/review_request.php?id=<?= (int) $r['id'] ?>" class="btn btn-sm btn-primary">
              <i data-lucide="eye" style="width:14px;height:14px;vertical-align:-2px"></i> Review
            </a></td>
          </tr>
        <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
