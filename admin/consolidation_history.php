<?php
$pageTitle = 'Consolidation History';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['super_admin','admin_dept_head']);

$status = $_GET['status'] ?? '';
$where = ''; $types = ''; $params = [];
if ($status !== '') { $where = 'WHERE c.status = ?'; $types .= 's'; $params[] = $status; }

$sql = "SELECT c.*, u.full_name AS preparer, ah.full_name AS approver
        FROM consolidations c
        JOIN users u ON u.id = c.prepared_by
        LEFT JOIN users ah ON ah.id = c.admin_head_id
        $where
        ORDER BY c.created_at DESC LIMIT 100";
$stmt = $conn->prepare($sql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result();
?>
<div class="srp-card">
  <div class="srp-card-h"><h3><i data-lucide="file-stack" style="width:18px;height:18px;vertical-align:-3px"></i> Consolidation History</h3></div>
  <form method="get" class="mb-3">
    <select name="status" class="form-select form-select-sm w-auto d-inline" onchange="this.form.submit()">
      <option value="">All</option>
      <?php foreach (['draft','submitted','approved','returned','prf_generated'] as $s): ?>
        <option value="<?= h($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= h($s) ?></option>
      <?php endforeach; ?>
    </select>
  </form>
  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th>Reference</th><th>Period</th><th>Type</th><th>Prepared by</th><th>Approver</th><th class="text-end">Items</th><th class="text-end">Total</th><th>Status</th><th>Created</th><th></th></tr></thead>
      <tbody>
        <?php while ($r = $rows->fetch_assoc()): ?>
          <tr>
            <td><code><?= h($r['reference_no']) ?></code></td>
            <td><?= h($r['cycle_period']) ?></td>
            <td><?= h(srp_cycle_label($r['cycle_type'])) ?></td>
            <td><?= h($r['preparer']) ?></td>
            <td><?= h($r['approver'] ?? '—') ?></td>
            <td class="text-end"><?= (int) $r['total_items'] ?></td>
            <td class="text-end">₱ <?= money($r['total_estimated_cost']) ?></td>
            <td><?= srp_status_badge($r['status']) ?></td>
            <td><small><?= h(date('M d, Y', strtotime($r['created_at']))) ?></small></td>
            <td><a class="btn btn-sm btn-light" href="<?= h(APP_BASE_URL) ?>/admin/consolidation_view.php?id=<?= (int) $r['id'] ?>"><i data-lucide="eye" style="width:14px;height:14px"></i></a></td>
          </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
