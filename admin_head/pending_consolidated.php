<?php
$pageTitle = 'Pending Consolidated Requests';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['admin_dept_head']);

$rows = $conn->query("SELECT c.*, u.full_name AS preparer
                      FROM consolidations c JOIN users u ON u.id=c.prepared_by
                      WHERE c.status='submitted'
                      ORDER BY c.submitted_at ASC");
?>
<div class="srp-card">
  <div class="srp-card-h"><h3><i data-lucide="check-square" style="width:18px;height:18px;vertical-align:-3px"></i> Awaiting Final Approval</h3></div>
  <?php if ($rows->num_rows === 0): ?>
    <div class="empty-state">
      <i data-lucide="check-check"></i>
      <div class="empty-state-title">Nothing pending</div>
      <p>No consolidated requests currently require your approval.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Reference</th><th>Period</th><th>Type</th><th>Prepared by</th><th class="text-end">Items</th><th class="text-end">Total Cost</th><th>Submitted</th><th></th></tr></thead>
        <tbody>
          <?php while ($r = $rows->fetch_assoc()): ?>
            <tr>
              <td><code><?= h($r['reference_no']) ?></code></td>
              <td><?= h($r['cycle_period']) ?></td>
              <td><?= h(srp_cycle_label($r['cycle_type'])) ?></td>
              <td><?= h($r['preparer']) ?></td>
              <td class="text-end"><?= (int) $r['total_items'] ?></td>
              <td class="text-end">₱ <?= money($r['total_estimated_cost']) ?></td>
              <td><?= h(date('M d, Y h:i A', strtotime($r['submitted_at']))) ?></td>
              <td><a href="<?= h(APP_BASE_URL) ?>/admin_head/review_consolidated.php?id=<?= (int) $r['id'] ?>" class="btn btn-sm btn-primary">Review</a></td>
            </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
