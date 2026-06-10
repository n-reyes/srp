<?php
$pageTitle = 'Consolidation';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['super_admin','admin_dept_head']);

$id = (int) ($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    srp_csrf_check();
    if (($_POST['action'] ?? '') === 'submit_to_admin') {
        $upd = $conn->prepare("UPDATE consolidations SET status='submitted', submitted_at=NOW() WHERE id=? AND status='draft'");
        $upd->bind_param('i', $id);
        $upd->execute();
        srp_audit($conn, srp_user_id(),'submit_consolidation','consolidation',$id);

        $info = $conn->query("SELECT reference_no, cycle_period, total_estimated_cost FROM consolidations WHERE id=$id")->fetch_assoc();
        srp_notify_role($conn, ['admin_dept_head'],
            "Consolidated request awaiting final approval: {$info['reference_no']}",
            "Period {$info['cycle_period']}, total ₱" . number_format($info['total_estimated_cost'], 2),
            'info', APP_BASE_URL . '/admin_head/pending_consolidated.php');
        srp_flash('Submitted to Admin Dept Head.');
    }
    srp_redirect('/admin/consolidation_view.php?id='.$id);
}

$cStmt = $conn->prepare("SELECT c.*, u.full_name AS preparer FROM consolidations c JOIN users u ON u.id=c.prepared_by WHERE c.id=?");
$cStmt->bind_param('i', $id);
$cStmt->execute();
$c = $cStmt->get_result()->fetch_assoc();
if (!$c) { echo '<div class="alert alert-danger">Not found.</div>'; require_once __DIR__ . '/../includes/footer.php'; exit; }

$items = $conn->prepare("SELECT ci.*, i.code, i.name, i.unit FROM consolidation_items ci JOIN items i ON i.id=ci.item_id WHERE ci.consolidation_id=? ORDER BY i.category, i.name");
$items->bind_param('i', $id);
$items->execute();
$itemRows = $items->get_result();
?>
<div class="srp-card mb-3">
  <div class="srp-card-h">
    <h3>Consolidation <code><?= h($c['reference_no']) ?></code> <?= srp_status_badge($c['status']) ?></h3>
    <div class="d-flex gap-2">
      <a class="btn btn-sm btn-outline-secondary" href="<?= h(APP_BASE_URL) ?>/admin/consolidation_export.php?id=<?= (int) $id ?>">
        <i data-lucide="download" style="width:14px;height:14px;vertical-align:-2px"></i> Export CSV
      </a>
      <button class="btn btn-sm btn-outline-secondary" onclick="window.print()"><i data-lucide="printer" style="width:14px;height:14px;vertical-align:-2px"></i> Print</button>
    </div>
  </div>
  <div class="row g-3">
    <div class="col-md-3"><strong>Cycle Period:</strong><br><?= h($c['cycle_period']) ?></div>
    <div class="col-md-3"><strong>Cycle Type:</strong><br><?= h(srp_cycle_label($c['cycle_type'])) ?></div>
    <div class="col-md-3"><strong>Prepared by:</strong><br><?= h($c['preparer']) ?></div>
    <div class="col-md-3"><strong>Total Cost:</strong><br>₱ <?= money($c['total_estimated_cost']) ?></div>
    <?php if ($c['admin_remarks']): ?>
      <div class="col-12"><div class="alert alert-warning mb-0"><strong>Admin remarks:</strong> <?= nl2br(h($c['admin_remarks'])) ?></div></div>
    <?php endif; ?>
    <?php if ($c['prf_reference']): ?>
      <div class="col-12"><div class="alert alert-success mb-0"><strong>PRF Reference:</strong> <code><?= h($c['prf_reference']) ?></code> generated <?= h($c['prf_generated_at']) ?></div></div>
    <?php endif; ?>
  </div>
</div>

<div class="srp-card mb-3">
  <div class="srp-card-h"><h3>Consolidated Items</h3></div>
  <div class="table-responsive">
    <table class="table">
      <thead><tr><th>Item</th><th>Unit</th><th class="text-end">Total Qty</th><th class="text-end">Unit Price</th><th class="text-end">Line Total</th><th>Per Department</th></tr></thead>
      <tbody>
        <?php while ($l = $itemRows->fetch_assoc()): ?>
          <tr>
            <td><code><?= h($l['code']) ?></code> <?= h($l['name']) ?></td>
            <td><?= h($l['unit']) ?></td>
            <td class="text-end"><?= (int) $l['total_quantity'] ?></td>
            <td class="text-end">₱ <?= money($l['unit_price']) ?></td>
            <td class="text-end">₱ <?= money($l['line_total']) ?></td>
            <td><small class="text-muted"><?= h($l['department_breakdown']) ?></small></td>
          </tr>
        <?php endwhile; ?>
      </tbody>
      <tfoot><tr>
        <th colspan="4" class="text-end">Total</th>
        <th class="text-end">₱ <?= money($c['total_estimated_cost']) ?></th>
        <th></th>
      </tr></tfoot>
    </table>
  </div>
</div>

<?php if (srp_role() === 'super_admin' && $c['status'] === 'draft'): ?>
  <form method="post">
    <?= srp_csrf_field() ?>
    <input type="hidden" name="action" value="submit_to_admin">
    <button class="btn btn-primary" onclick="return confirm('Submit this consolidation to the Admin Department Head?')">
      <i data-lucide="send" style="width:14px;height:14px;vertical-align:-2px"></i> Submit for Final Approval
    </button>
  </form>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
