<?php
$pageTitle = 'Users';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['super_admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    srp_csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'add' || $action === 'edit') {
        $id        = (int) ($_POST['id'] ?? 0);
        $fullName  = trim($_POST['full_name'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $role      = $_POST['role'] ?? 'requestor';
        $deptId    = ($_POST['department_id'] ?? '') !== '' ? (int) $_POST['department_id'] : null;
        $isActive  = isset($_POST['is_active']) ? 1 : 0;
        $password  = $_POST['password'] ?? '';

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            srp_flash('Valid name and email are required.', 'danger');
        } elseif (!in_array($role, ['super_admin','admin_dept_head','dept_head','requestor'], true)) {
            srp_flash('Invalid role.', 'danger');
        } else {
            if ($action === 'add') {
                if ($password === '') { srp_flash('Password required for new users.', 'danger'); srp_redirect('/admin/users.php'); }
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (full_name, email, password_hash, role, department_id, is_active) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->bind_param('ssssii', $fullName, $email, $hash, $role, $deptId, $isActive);
                try {
                    $stmt->execute();
                    srp_audit($conn, srp_user_id(), 'create_user', 'user', $stmt->insert_id, null, ['email'=>$email,'role'=>$role]);
                    srp_flash('User created.');
                } catch (Throwable $e) { srp_flash('Failed: '.$e->getMessage(),'danger'); }
            } else {
                if ($password !== '') {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE users SET full_name=?, email=?, role=?, department_id=?, is_active=?, password_hash=? WHERE id=?");
                    $stmt->bind_param('sssiisi', $fullName, $email, $role, $deptId, $isActive, $hash, $id);
                } else {
                    $stmt = $conn->prepare("UPDATE users SET full_name=?, email=?, role=?, department_id=?, is_active=? WHERE id=?");
                    $stmt->bind_param('sssiii', $fullName, $email, $role, $deptId, $isActive, $id);
                }
                try { $stmt->execute(); srp_audit($conn, srp_user_id(), 'edit_user','user',$id); srp_flash('User updated.'); }
                catch (Throwable $e) { srp_flash('Failed: '.$e->getMessage(),'danger'); }
            }
        }
    } elseif ($action === 'toggle') {
        $id = (int) $_POST['id'];
        $conn->query("UPDATE users SET is_active = 1 - is_active WHERE id = $id");
        srp_audit($conn, srp_user_id(),'toggle_user','user',$id);
        srp_flash('User status changed.');
    }
    srp_redirect('/admin/users.php');
}

$users = $conn->query("SELECT u.*, d.name AS dept_name
                       FROM users u LEFT JOIN departments d ON d.id = u.department_id
                       ORDER BY u.role, u.full_name");
$depts = $conn->query("SELECT id, name FROM departments WHERE is_active=1 ORDER BY name");
$deptsArr = $depts->fetch_all(MYSQLI_ASSOC);

$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;
if ($editId > 0) {
    $st = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $st->bind_param('i', $editId);
    $st->execute();
    $editing = $st->get_result()->fetch_assoc();
}
?>
<div class="row g-3">
  <div class="col-lg-8">
    <div class="srp-card">
      <div class="srp-card-h">
        <h3><i data-lucide="users" style="width:18px;height:18px;vertical-align:-3px"></i> User Accounts</h3>
        <span class="badge bg-secondary"><?= (int) $users->num_rows ?> users</span>
      </div>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Department</th><th>Status</th><th>Last Login</th><th></th></tr></thead>
          <tbody>
          <?php while ($u = $users->fetch_assoc()): ?>
            <tr>
              <td><strong><?= h($u['full_name']) ?></strong></td>
              <td><?= h($u['email']) ?></td>
              <td><span class="badge bg-light text-dark border"><?= h(srp_role_label($u['role'])) ?></span></td>
              <td><?= h($u['dept_name'] ?? '—') ?></td>
              <td><?= $u['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>' ?></td>
              <td><small><?= $u['last_login'] ? h(date('M d, Y', strtotime($u['last_login']))) : '—' ?></small></td>
              <td class="text-end">
                <a class="btn btn-sm btn-light" href="?edit=<?= (int) $u['id'] ?>"><i data-lucide="pencil" style="width:14px;height:14px"></i></a>
                <form method="post" class="d-inline">
                  <?= srp_csrf_field() ?>
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                  <button class="btn btn-sm btn-outline-secondary" title="Toggle active"><i data-lucide="power" style="width:14px;height:14px"></i></button>
                </form>
              </td>
            </tr>
          <?php endwhile; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="srp-card">
      <div class="srp-card-h"><h3><?= $editing ? 'Edit User' : 'New User' ?></h3></div>
      <form method="post">
        <?= srp_csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editing ? 'edit' : 'add' ?>">
        <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>

        <div class="mb-2"><label class="form-label">Full Name</label>
          <input name="full_name" class="form-control" required value="<?= h($editing['full_name'] ?? '') ?>"></div>
        <div class="mb-2"><label class="form-label">Email</label>
          <input type="email" name="email" class="form-control" required value="<?= h($editing['email'] ?? '') ?>"></div>
        <div class="mb-2"><label class="form-label">Role</label>
          <select name="role" class="form-select">
            <?php foreach (['super_admin','admin_dept_head','dept_head','requestor'] as $r): ?>
              <option value="<?= h($r) ?>" <?= ($editing['role'] ?? '') === $r ? 'selected' : '' ?>><?= h(srp_role_label($r)) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="mb-2"><label class="form-label">Department</label>
          <select name="department_id" class="form-select">
            <option value="">— None —</option>
            <?php foreach ($deptsArr as $d): ?>
              <option value="<?= (int) $d['id'] ?>" <?= (int) ($editing['department_id'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>><?= h($d['name']) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="mb-2"><label class="form-label">Password <?= $editing ? '<small class="text-muted">(leave blank to keep)</small>' : '' ?></label>
          <input type="password" name="password" class="form-control" <?= $editing ? '' : 'required' ?>></div>
        <div class="form-check mb-3">
          <input type="checkbox" name="is_active" class="form-check-input" id="active" <?= ($editing['is_active'] ?? 1) ? 'checked' : '' ?>>
          <label for="active" class="form-check-label">Active</label>
        </div>

        <div class="d-flex gap-2">
          <button class="btn btn-primary"><i data-lucide="save" style="width:14px;height:14px;vertical-align:-2px"></i> Save</button>
          <?php if ($editing): ?><a href="<?= h(APP_BASE_URL) ?>/admin/users.php" class="btn btn-outline-secondary">Cancel</a><?php endif; ?>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
