<?php
$pageTitle = 'My Requests';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['requestor']);

$uid = srp_user_id();

$status = $_GET['status'] ?? '';
$q      = trim($_GET['q'] ?? '');

$where  = 'WHERE r.requestor_id = ?';
$types  = 'i';
$params = [$uid];

if ($status !== '') {
    $where .= ' AND r.status = ?';
    $types .= 's';
    $params[] = $status;
}
if ($q !== '') {
    $where .= ' AND r.reference_no LIKE ?';
    $types .= 's';
    $params[] = "%$q%";
}

$sql = "SELECT r.*, d.name AS dept_name
        FROM requests r
        JOIN departments d ON d.id = r.department_id
        $where
        ORDER BY r.created_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result();
?>

<div class="srp-card">
  <div class="srp-card-h">
    <h3><i data-lucide="list" style="width:18px;height:18px;vertical-align:-3px"></i> My Requisition Requests</h3>
    <a href="<?= h(APP_BASE_URL) ?>/requestor/create_request.php" class="btn btn-primary btn-sm">
      <i data-lucide="plus" style="width:14px;height:14px;vertical-align:-2px"></i> New Request
    </a>
  </div>

  <form method="get" class="row g-2 mb-3">
    <div class="col-md-4">
      <input type="text" name="q" value="<?= h($q) ?>" class="form-control form-control-sm" placeholder="Search reference no...">
    </div>
    <div class="col-md-3">
      <select name="status" class="form-select form-select-sm">
        <option value="">All statuses</option>
        <?php foreach (['draft','submitted','approved_dept','consolidated','approved_final','prf_generated','returned','rejected','expired'] as $s): ?>
          <option value="<?= h($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= h($s) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2"><button class="btn btn-sm btn-secondary w-100">Filter</button></div>
  </form>

  <?php if ($rows->num_rows === 0): ?>
    <div class="empty-state">
      <i data-lucide="inbox"></i>
      <div class="empty-state-title">No requests found</div>
      <p>Click "New Request" to create your first requisition.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr>
          <th>Reference</th>
          <th>Cycle</th>
          <th>Period</th>
          <th class="text-end">Items</th>
          <th class="text-end">Qty</th>
          <th class="text-end">Est. Cost</th>
          <th>Status</th>
          <th>Created</th>
          <th></th>
        </tr></thead>
        <tbody>
        <?php while ($r = $rows->fetch_assoc()): ?>
          <tr>
            <td><code><?= h($r['reference_no']) ?></code></td>
            <td><?= h(srp_cycle_label($r['cycle_type'])) ?></td>
            <td><?= h($r['cycle_period']) ?></td>
            <td class="text-end"><?= (int) $r['total_items'] ?></td>
            <td class="text-end"><?= (int) $r['total_quantity'] ?></td>
            <td class="text-end">₱ <?= money($r['total_estimated_cost']) ?></td>
            <td><?= srp_status_badge($r['status']) ?></td>
            <td><?= h(date('M d, Y', strtotime($r['created_at']))) ?></td>
            <td class="text-end">
              <a class="btn btn-sm btn-light" href="<?= h(APP_BASE_URL) ?>/requestor/view_request.php?id=<?= (int) $r['id'] ?>" title="View">
                <i data-lucide="eye" style="width:14px;height:14px"></i>
              </a>
              <?php if (in_array($r['status'], ['draft','returned'], true)): ?>
                <a class="btn btn-sm btn-outline-primary" href="<?= h(APP_BASE_URL) ?>/requestor/edit_request.php?id=<?= (int) $r['id'] ?>" title="Edit">
                  <i data-lucide="pencil" style="width:14px;height:14px"></i>
                </a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
