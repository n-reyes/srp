<?php
$pageTitle = 'Department History';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['dept_head']);

$deptId = srp_dept_id();
$status = $_GET['status'] ?? '';
$q      = trim($_GET['q'] ?? '');

$where = 'WHERE r.department_id = ?';
$types = 'i';
$params = [$deptId];
if ($status !== '') { $where .= ' AND r.status = ?'; $types .= 's'; $params[] = $status; }
if ($q !== '') { $where .= ' AND (r.reference_no LIKE ? OR u.full_name LIKE ?)'; $types .= 'ss'; $params[] = "%$q%"; $params[] = "%$q%"; }

$sql = "SELECT r.*, u.full_name AS requestor_name
        FROM requests r JOIN users u ON u.id=r.requestor_id
        $where ORDER BY r.created_at DESC LIMIT 200";
$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result();
?>
<div class="srp-card">
  <div class="srp-card-h"><h3><i data-lucide="history" style="width:18px;height:18px;vertical-align:-3px"></i> Department History</h3></div>
  <form method="get" class="row g-2 mb-3">
    <div class="col-md-4"><input name="q" value="<?= h($q) ?>" class="form-control form-control-sm" placeholder="Search reference or requestor..."></div>
    <div class="col-md-3">
      <select name="status" class="form-select form-select-sm">
        <option value="">All statuses</option>
        <?php foreach (['submitted','approved_dept','returned','rejected','consolidated','approved_final','prf_generated','expired'] as $s): ?>
          <option value="<?= h($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= h($s) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2"><button class="btn btn-sm btn-secondary w-100">Filter</button></div>
  </form>

  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr>
        <th>Reference</th><th>Requestor</th><th>Cycle</th>
        <th class="text-end">Est. Cost</th>
        <th>Status</th><th>Created</th><th></th>
      </tr></thead>
      <tbody>
        <?php while ($r = $rows->fetch_assoc()): ?>
          <tr>
            <td><code><?= h($r['reference_no']) ?></code></td>
            <td><?= h($r['requestor_name']) ?></td>
            <td><?= h(srp_cycle_label($r['cycle_type'])) ?> · <?= h($r['cycle_period']) ?></td>
            <td class="text-end">₱ <?= money($r['total_estimated_cost']) ?></td>
            <td><?= srp_status_badge($r['status']) ?></td>
            <td><?= h(date('M d, Y', strtotime($r['created_at']))) ?></td>
            <td><a class="btn btn-sm btn-light" href="<?= h(APP_BASE_URL) ?>/approver/review_request.php?id=<?= (int) $r['id'] ?>"><i data-lucide="eye" style="width:14px;height:14px"></i></a></td>
          </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
