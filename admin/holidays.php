<?php
$pageTitle = 'Holidays';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['super_admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    srp_csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $date = $_POST['holiday_date'] ?? '';
        $desc = trim($_POST['description'] ?? '');
        if ($date && $desc) {
            $stmt = $conn->prepare("INSERT IGNORE INTO holidays (holiday_date, description) VALUES (?,?)");
            $stmt->bind_param('ss', $date, $desc);
            $stmt->execute();
            srp_audit($conn, srp_user_id(), 'add_holiday','holiday',null,null,['date'=>$date,'desc'=>$desc]);
            srp_flash('Holiday added.');
        }
    } elseif ($action === 'delete') {
        $id = (int) $_POST['id'];
        $conn->query("DELETE FROM holidays WHERE id = $id");
        srp_audit($conn, srp_user_id(),'delete_holiday','holiday',$id);
        srp_flash('Holiday removed.');
    }
    srp_redirect('/admin/holidays.php');
}

$rows = $conn->query("SELECT * FROM holidays ORDER BY holiday_date");
?>
<div class="row g-3">
  <div class="col-lg-8">
    <div class="srp-card">
      <div class="srp-card-h"><h3><i data-lucide="calendar-x" style="width:18px;height:18px;vertical-align:-3px"></i> Non-working Holidays</h3></div>
      <p class="text-muted small">When the 8th of the month falls on a weekend or any date listed below, the submission window will automatically open on the next working day.</p>
      <table class="table align-middle">
        <thead><tr><th>Date</th><th>Description</th><th></th></tr></thead>
        <tbody>
          <?php while ($r = $rows->fetch_assoc()): ?>
            <tr>
              <td><?= h(date('M d, Y (D)', strtotime($r['holiday_date']))) ?></td>
              <td><?= h($r['description']) ?></td>
              <td class="text-end">
                <form method="post" class="d-inline">
                  <?= srp_csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                  <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Remove holiday?')"><i data-lucide="trash-2" style="width:14px;height:14px"></i></button>
                </form>
              </td>
            </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="srp-card">
      <div class="srp-card-h"><h3>Add Holiday</h3></div>
      <form method="post">
        <?= srp_csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <div class="mb-2"><label class="form-label">Date</label><input type="date" class="form-control" name="holiday_date" required></div>
        <div class="mb-3"><label class="form-label">Description</label><input class="form-control" name="description" required></div>
        <button class="btn btn-primary">Add</button>
      </form>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
