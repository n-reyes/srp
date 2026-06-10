<?php
$pageTitle = 'Audit Log';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['super_admin']);

$q = trim($_GET['q'] ?? '');
$action = $_GET['action'] ?? '';

$where = 'WHERE 1=1';
$types = ''; $params = [];
if ($q !== '') { $where .= ' AND (u.full_name LIKE ? OR u.email LIKE ?)'; $types .= 'ss'; $params[] = "%$q%"; $params[] = "%$q%"; }
if ($action !== '') { $where .= ' AND a.action LIKE ?'; $types .= 's'; $params[] = "%$action%"; }

$sql = "SELECT a.*, u.full_name AS user_name, u.email
        FROM audit_log a LEFT JOIN users u ON u.id = a.user_id
        $where ORDER BY a.created_at DESC LIMIT 300";
$stmt = $conn->prepare($sql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result();
?>
<div class="srp-card">
  <div class="srp-card-h"><h3><i data-lucide="scroll-text" style="width:18px;height:18px;vertical-align:-3px"></i> Audit Log</h3></div>
  <form method="get" class="row g-2 mb-3">
    <div class="col-md-4"><input name="q" value="<?= h($q) ?>" class="form-control form-control-sm" placeholder="Search user..."></div>
    <div class="col-md-3"><input name="action" value="<?= h($action) ?>" class="form-control form-control-sm" placeholder="Action filter (e.g. login, approve)..."></div>
    <div class="col-md-2"><button class="btn btn-sm btn-secondary w-100">Filter</button></div>
  </form>

  <div class="table-responsive">
    <table class="table table-sm">
      <thead><tr><th>When</th><th>User</th><th>Action</th><th>Entity</th><th>Previous → New</th><th>IP</th></tr></thead>
      <tbody>
        <?php while ($r = $rows->fetch_assoc()): ?>
          <tr>
            <td><small><?= h(date('Y-m-d H:i:s', strtotime($r['created_at']))) ?></small></td>
            <td><small><?= h($r['user_name'] ?? '—') ?><br><span class="text-muted"><?= h($r['email']) ?></span></small></td>
            <td><code><?= h($r['action']) ?></code></td>
            <td><?= h($r['entity_type']) ?>#<?= h($r['entity_id'] ?? '') ?></td>
            <td><small><?= h(($r['previous_value'] ? $r['previous_value'] . ' → ' : '') . ($r['new_value'] ?? '')) ?></small></td>
            <td><small><?= h($r['ip_address']) ?></small></td>
          </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
