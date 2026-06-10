<?php
$pageTitle = 'Approved Department Requests';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['super_admin']);

$status = $_GET['status'] ?? 'approved_dept';
$dept   = (int) ($_GET['dept'] ?? 0);
$q      = trim($_GET['q'] ?? '');

$where = "WHERE r.status = ?";
$types = 's';
$params = [$status];
if ($dept > 0) { $where .= " AND r.department_id = ?"; $types .= 'i'; $params[] = $dept; }
if ($q !== '')  { $where .= " AND r.reference_no LIKE ?"; $types .= 's'; $params[] = "%$q%"; }

$sql = "SELECT r.*, d.name AS dept_name, u.full_name AS requestor_name
        FROM requests r
        JOIN departments d ON d.id = r.department_id
        JOIN users u ON u.id = r.requestor_id
        $where
        ORDER BY r.approved_at DESC, r.created_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result();

$depts = $conn->query("SELECT id, name FROM departments WHERE is_active=1 ORDER BY name");
?>
<div class="srp-card">
  <div class="srp-card-h">
    <h3><i data-lucide="inbox" style="width:18px;height:18px;vertical-align:-3px"></i> Approved Department Requests</h3>
    <a href="<?= h(APP_BASE_URL) ?>/admin/consolidate.php" class="btn btn-primary btn-sm">
      <i data-lucide="combine" style="width:14px;height:14px;vertical-align:-2px"></i> Create Consolidation
    </a>
  </div>

  <form method="get" class="row g-2 mb-3">
    <div class="col-md-3"><input name="q" value="<?= h($q) ?>" class="form-control form-control-sm" placeholder="Search reference..."></div>
    <div class="col-md-3">
      <select name="dept" class="form-select form-select-sm">
        <option value="0">All departments</option>
        <?php while ($d = $depts->fetch_assoc()): ?>
          <option value="<?= (int) $d['id'] ?>" <?= $dept === (int) $d['id'] ? 'selected' : '' ?>><?= h($d['name']) ?></option>
        <?php endwhile; ?>
      </select>
    </div>
    <div class="col-md-3">
      <select name="status" class="form-select form-select-sm">
        <?php foreach (['approved_dept'=>'Awaiting consolidation','consolidated'=>'Already consolidated','approved_final'=>'Final approved'] as $s=>$lbl): ?>
          <option value="<?= h($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= h($lbl) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2"><button class="btn btn-sm btn-secondary w-100">Filter</button></div>
  </form>

  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th>Reference</th><th>Department</th><th>Requestor</th><th>Cycle</th><th class="text-end">Items</th><th class="text-end">Est. Cost</th><th>Approved</th><th></th></tr></thead>
      <tbody>
        <?php while ($r = $rows->fetch_assoc()): ?>
          <tr>
            <td><code><?= h($r['reference_no']) ?></code></td>
            <td><?= h($r['dept_name']) ?></td>
            <td><?= h($r['requestor_name']) ?></td>
            <td><?= h(srp_cycle_label($r['cycle_type'])) ?> · <?= h($r['cycle_period']) ?></td>
            <td class="text-end"><?= (int) $r['total_items'] ?></td>
            <td class="text-end">₱ <?= money($r['total_estimated_cost']) ?></td>
            <td><?= $r['approved_at'] ? h(date('M d, Y', strtotime($r['approved_at']))) : '—' ?></td>
            <td><a href="<?= h(APP_BASE_URL) ?>/requestor/view_request.php?id=<?= (int) $r['id'] ?>" class="btn btn-sm btn-light"><i data-lucide="eye" style="width:14px;height:14px"></i></a></td>
          </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
