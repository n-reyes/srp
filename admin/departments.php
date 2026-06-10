<?php
$pageTitle = 'Departments';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['super_admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    srp_csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $description = trim($_POST['description'] ?? '');
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        if ($name === '' || $code === '') { srp_flash('Name and code required.','danger'); srp_redirect('/admin/departments.php'); }

        if ($id > 0) {
            $stmt = $conn->prepare("UPDATE departments SET name=?, code=?, description=?, is_active=? WHERE id=?");
            $stmt->bind_param('sssii', $name, $code, $description, $isActive, $id);
        } else {
            $stmt = $conn->prepare("INSERT INTO departments (name, code, description, is_active) VALUES (?,?,?,?)");
            $stmt->bind_param('sssi', $name, $code, $description, $isActive);
        }
        try { $stmt->execute(); srp_flash('Department saved.'); srp_audit($conn,srp_user_id(),$id?'edit_dept':'create_dept','department',$id ?: $stmt->insert_id); }
        catch (Throwable $e) { srp_flash('Failed: '.$e->getMessage(),'danger'); }
    }
    srp_redirect('/admin/departments.php');
}

$rows = $conn->query("SELECT d.*, COUNT(u.id) AS user_count
                      FROM departments d LEFT JOIN users u ON u.department_id = d.id AND u.is_active=1
                      GROUP BY d.id ORDER BY d.name");

$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;
if ($editId > 0) {
    $st = $conn->prepare("SELECT * FROM departments WHERE id=?");
    $st->bind_param('i', $editId);
    $st->execute();
    $editing = $st->get_result()->fetch_assoc();
}
?>
<div class="row g-3">
  <div class="col-lg-8">
    <div class="srp-card">
      <div class="srp-card-h"><h3><i data-lucide="building-2" style="width:18px;height:18px;vertical-align:-3px"></i> Departments</h3></div>
      <table class="table align-middle">
        <thead><tr><th>Code</th><th>Name</th><th>Description</th><th class="text-end">Users</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php while ($d = $rows->fetch_assoc()): ?>
            <tr>
              <td><code><?= h($d['code']) ?></code></td>
              <td><strong><?= h($d['name']) ?></strong></td>
              <td><small><?= h($d['description']) ?></small></td>
              <td class="text-end"><?= (int) $d['user_count'] ?></td>
              <td><?= $d['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>' ?></td>
              <td><a class="btn btn-sm btn-light" href="?edit=<?= (int) $d['id'] ?>"><i data-lucide="pencil" style="width:14px;height:14px"></i></a></td>
            </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="srp-card">
      <div class="srp-card-h"><h3><?= $editing ? 'Edit Department' : 'New Department' ?></h3></div>
      <form method="post">
        <?= srp_csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
        <div class="mb-2"><label class="form-label">Department Name</label><input class="form-control" name="name" required value="<?= h($editing['name'] ?? '') ?>"></div>
        <div class="mb-2"><label class="form-label">Code</label><input class="form-control" name="code" required value="<?= h($editing['code'] ?? '') ?>"></div>
        <div class="mb-2"><label class="form-label">Description</label><input class="form-control" name="description" value="<?= h($editing['description'] ?? '') ?>"></div>
        <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="is_active" id="da" <?= ($editing['is_active'] ?? 1) ? 'checked' : '' ?>><label class="form-check-label" for="da">Active</label></div>
        <button class="btn btn-primary">Save</button>
        <?php if ($editing): ?><a href="<?= h(APP_BASE_URL) ?>/admin/departments.php" class="btn btn-outline-secondary">Cancel</a><?php endif; ?>
      </form>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
