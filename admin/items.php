<?php
$pageTitle = 'Item Master List';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['super_admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    srp_csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $unit = trim($_POST['unit'] ?? 'pcs');
        $category = $_POST['category'] ?? 'office';
        $price = (float) ($_POST['unit_price'] ?? 0);
        $active = isset($_POST['is_active']) ? 1 : 0;
        if ($code === '' || $name === '') { srp_flash('Code and name required.','danger'); srp_redirect('/admin/items.php'); }

        if ($id > 0) {
            // Check prev price
            $prevSt = $conn->prepare("SELECT unit_price FROM items WHERE id=?");
            $prevSt->bind_param('i',$id); $prevSt->execute();
            $prev = $prevSt->get_result()->fetch_assoc();
            $stmt = $conn->prepare("UPDATE items SET code=?, name=?, description=?, unit=?, category=?, unit_price=?, is_active=? WHERE id=?");
            $stmt->bind_param('sssssdii', $code, $name, $desc, $unit, $category, $price, $active, $id);
            try { $stmt->execute();
                srp_audit($conn, srp_user_id(), 'edit_item', 'item', $id,
                          ['unit_price'=>$prev['unit_price']], ['unit_price'=>$price]);
                srp_flash('Item updated.');
            } catch (Throwable $e) { srp_flash('Failed: '.$e->getMessage(),'danger'); }
        } else {
            $uid = srp_user_id();
            $stmt = $conn->prepare("INSERT INTO items (code, name, description, unit, category, unit_price, is_active, created_by) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->bind_param('sssssdii', $code, $name, $desc, $unit, $category, $price, $active, $uid);
            try { $stmt->execute(); srp_audit($conn, $uid, 'create_item','item',$stmt->insert_id,null,['code'=>$code,'price'=>$price]); srp_flash('Item created.'); }
            catch (Throwable $e) { srp_flash('Failed: '.$e->getMessage(),'danger'); }
        }
    } elseif ($action === 'toggle') {
        $id = (int) $_POST['id'];
        $conn->query("UPDATE items SET is_active = 1 - is_active WHERE id=$id");
        srp_audit($conn, srp_user_id(),'toggle_item','item',$id);
    }
    srp_redirect('/admin/items.php');
}

$q = trim($_GET['q'] ?? '');
$cat = $_GET['cat'] ?? '';
$where = 'WHERE 1=1';
$types = ''; $params = [];
if ($q !== '') { $where .= ' AND (code LIKE ? OR name LIKE ?)'; $types .= 'ss'; $params[] = "%$q%"; $params[] = "%$q%"; }
if ($cat !== '') { $where .= ' AND category = ?'; $types .= 's'; $params[] = $cat; }

$sql = "SELECT * FROM items $where ORDER BY category, name";
$stmt = $conn->prepare($sql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result();

$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;
if ($editId > 0) {
    $st = $conn->prepare("SELECT * FROM items WHERE id=?");
    $st->bind_param('i', $editId);
    $st->execute();
    $editing = $st->get_result()->fetch_assoc();
}
?>
<div class="row g-3">
  <div class="col-lg-8">
    <div class="srp-card">
      <div class="srp-card-h"><h3><i data-lucide="package" style="width:18px;height:18px;vertical-align:-3px"></i> Master Item List</h3></div>
      <form method="get" class="row g-2 mb-3">
        <div class="col-md-5"><input name="q" value="<?= h($q) ?>" class="form-control form-control-sm" placeholder="Search code or name..."></div>
        <div class="col-md-3"><select name="cat" class="form-select form-select-sm">
          <option value="">All categories</option>
          <option value="office"   <?= $cat==='office'?'selected':'' ?>>Office</option>
          <option value="cleaning" <?= $cat==='cleaning'?'selected':'' ?>>Cleaning</option>
          <option value="others"   <?= $cat==='others'?'selected':'' ?>>Others</option>
        </select></div>
        <div class="col-md-2"><button class="btn btn-sm btn-secondary w-100">Filter</button></div>
      </form>

      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>Code</th><th>Name</th><th>Category</th><th>Unit</th><th class="text-end">Unit Price</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php while ($i = $rows->fetch_assoc()): ?>
              <tr>
                <td><code><?= h($i['code']) ?></code></td>
                <td><?= h($i['name']) ?><br><small class="text-muted"><?= h($i['description']) ?></small></td>
                <td><span class="badge bg-light text-dark border"><?= h(ucfirst($i['category'])) ?></span></td>
                <td><?= h($i['unit']) ?></td>
                <td class="text-end">₱ <?= money($i['unit_price']) ?></td>
                <td><?= $i['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>' ?></td>
                <td>
                  <a class="btn btn-sm btn-light" href="?edit=<?= (int) $i['id'] ?>"><i data-lucide="pencil" style="width:14px;height:14px"></i></a>
                  <form method="post" class="d-inline">
                    <?= srp_csrf_field() ?>
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int) $i['id'] ?>">
                    <button class="btn btn-sm btn-outline-secondary"><i data-lucide="power" style="width:14px;height:14px"></i></button>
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
      <div class="srp-card-h"><h3><?= $editing ? 'Edit Item' : 'New Item' ?></h3></div>
      <form method="post">
        <?= srp_csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>

        <div class="mb-2"><label class="form-label">Code</label><input class="form-control" name="code" required value="<?= h($editing['code'] ?? '') ?>"></div>
        <div class="mb-2"><label class="form-label">Name</label><input class="form-control" name="name" required value="<?= h($editing['name'] ?? '') ?>"></div>
        <div class="mb-2"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="2"><?= h($editing['description'] ?? '') ?></textarea></div>
        <div class="row g-2">
          <div class="col-6 mb-2"><label class="form-label">Unit</label><input class="form-control" name="unit" value="<?= h($editing['unit'] ?? 'pcs') ?>"></div>
          <div class="col-6 mb-2"><label class="form-label">Category</label>
            <select class="form-select" name="category">
              <?php foreach (['office','cleaning','others'] as $c): ?>
                <option value="<?= h($c) ?>" <?= ($editing['category'] ?? 'office') === $c ? 'selected' : '' ?>><?= h(ucfirst($c)) ?></option>
              <?php endforeach; ?>
            </select></div>
        </div>
        <div class="mb-2"><label class="form-label">Unit Price (₱)</label><input type="number" step="0.01" class="form-control" name="unit_price" value="<?= h($editing['unit_price'] ?? '0.00') ?>"></div>
        <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="is_active" id="ia" <?= ($editing['is_active'] ?? 1) ? 'checked' : '' ?>><label class="form-check-label" for="ia">Active</label></div>
        <button class="btn btn-primary">Save</button>
        <?php if ($editing): ?><a href="<?= h(APP_BASE_URL) ?>/admin/items.php" class="btn btn-outline-secondary">Cancel</a><?php endif; ?>
      </form>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
