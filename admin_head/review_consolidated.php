<?php
$pageTitle = 'Review Consolidated Request';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['admin_dept_head']);

$id = (int) ($_GET['id'] ?? 0);
$uid = srp_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    srp_csrf_check();
    $decision = $_POST['decision'] ?? '';
    $remarks  = trim($_POST['remarks'] ?? '');

    $cStmt = $conn->prepare("SELECT * FROM consolidations WHERE id=?");
    $cStmt->bind_param('i', $id); $cStmt->execute();
    $c = $cStmt->get_result()->fetch_assoc();
    if (!$c || $c['status'] !== 'submitted') {
        srp_flash('This consolidation is no longer awaiting approval.','warning');
        srp_redirect('/admin_head/pending_consolidated.php');
    }

    if (!in_array($decision, ['approve','return'], true)) {
        srp_flash('Invalid decision.','danger');
        srp_redirect('/admin_head/review_consolidated.php?id='.$id);
    }
    if ($decision === 'return' && $remarks === '') {
        srp_flash('Remarks required when returning.','danger');
        srp_redirect('/admin_head/review_consolidated.php?id='.$id);
    }

    if ($decision === 'approve') {
        $upd = $conn->prepare("UPDATE consolidations SET status='approved', admin_head_id=?, admin_remarks=?, approved_at=NOW() WHERE id=?");
        $upd->bind_param('isi', $uid, $remarks, $id);
        $upd->execute();
        srp_audit($conn, $uid, 'approve_consolidation','consolidation',$id,'submitted','approved');

        // Mark source requests as approved_final
        $conn->query("UPDATE requests r
                      JOIN consolidation_items ci ON FIND_IN_SET(r.id, ci.source_request_ids)
                      SET r.status='approved_final'
                      WHERE ci.consolidation_id=$id AND r.status='consolidated'");

        // Auto-generate PRF
        require_once __DIR__ . '/../api/prf_integration.php';
        $prfRes = srp_generate_prf($conn, $id);
        if ($prfRes['ok']) {
            srp_flash("Consolidation approved. PRF Reference: {$prfRes['reference']}");
        } else {
            srp_flash('Consolidation approved, but PRF generation failed: ' . $prfRes['error'], 'warning');
        }

        srp_notify_role($conn, ['super_admin'],
            "Consolidation approved: {$c['reference_no']}",
            "Final approval granted. " . ($prfRes['ok'] ? "PRF Reference: {$prfRes['reference']}" : "PRF generation pending."),
            'success', APP_BASE_URL . '/admin/consolidation_view.php?id=' . $id);

    } else {
        $upd = $conn->prepare("UPDATE consolidations SET status='returned', admin_head_id=?, admin_remarks=? WHERE id=?");
        $upd->bind_param('isi', $uid, $remarks, $id);
        $upd->execute();
        srp_audit($conn, $uid, 'return_consolidation','consolidation',$id,'submitted','returned');
        srp_notify_role($conn, ['super_admin'],
            "Consolidation returned: {$c['reference_no']}",
            $remarks,
            'warning', APP_BASE_URL . '/admin/consolidation_view.php?id=' . $id);
        srp_flash('Consolidation returned with remarks.');
    }

    srp_redirect('/admin_head/pending_consolidated.php');
}

$cStmt = $conn->prepare("SELECT c.*, u.full_name AS preparer FROM consolidations c JOIN users u ON u.id=c.prepared_by WHERE c.id=?");
$cStmt->bind_param('i', $id); $cStmt->execute();
$c = $cStmt->get_result()->fetch_assoc();
if (!$c) { echo '<div class="alert alert-danger">Not found.</div>'; require_once __DIR__ . '/../includes/footer.php'; exit; }

$items = $conn->prepare("SELECT ci.*, i.code, i.name, i.unit FROM consolidation_items ci JOIN items i ON i.id=ci.item_id WHERE ci.consolidation_id=? ORDER BY i.category, i.name");
$items->bind_param('i', $id); $items->execute();
$itemRows = $items->get_result();
?>
<div class="srp-card mb-3">
  <div class="srp-card-h">
    <h3>Consolidation <code><?= h($c['reference_no']) ?></code> <?= srp_status_badge($c['status']) ?></h3>
    <a class="btn btn-sm btn-light" href="<?= h(APP_BASE_URL) ?>/admin_head/pending_consolidated.php">← Back</a>
  </div>
  <div class="row g-3">
    <div class="col-md-3"><strong>Period:</strong><br><?= h($c['cycle_period']) ?></div>
    <div class="col-md-3"><strong>Cycle Type:</strong><br><?= h(srp_cycle_label($c['cycle_type'])) ?></div>
    <div class="col-md-3"><strong>Prepared by:</strong><br><?= h($c['preparer']) ?></div>
    <div class="col-md-3"><strong>Total Cost:</strong><br>₱ <?= money($c['total_estimated_cost']) ?></div>
  </div>
</div>

<div class="srp-card mb-3">
  <div class="srp-card-h"><h3>Consolidated Items</h3></div>
  <div class="table-responsive">
    <table class="table">
      <thead><tr><th>Item</th><th>Unit</th><th class="text-end">Total Qty</th><th class="text-end">Unit Price</th><th class="text-end">Line Total</th><th>Department Breakdown</th></tr></thead>
      <tbody>
        <?php while ($l = $itemRows->fetch_assoc()): ?>
          <tr>
            <td><code><?= h($l['code']) ?></code> <?= h($l['name']) ?></td>
            <td><?= h($l['unit']) ?></td>
            <td class="text-end"><?= (int) $l['total_quantity'] ?></td>
            <td class="text-end">₱ <?= money($l['unit_price']) ?></td>
            <td class="text-end">₱ <?= money($l['line_total']) ?></td>
            <td><small><?= h($l['department_breakdown']) ?></small></td>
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

<?php if ($c['status'] === 'submitted'): ?>
<form method="post" class="srp-card">
  <?= srp_csrf_field() ?>
  <div class="srp-card-h"><h3>Decision</h3></div>
  <div class="mb-3">
    <label class="form-label">Remarks <small class="text-muted">(required for return)</small></label>
    <textarea name="remarks" class="form-control" rows="3"></textarea>
  </div>
  <div class="d-flex gap-2 justify-content-end">
    <button name="decision" value="return" class="btn btn-outline-warning">
      <i data-lucide="rotate-ccw" style="width:14px;height:14px;vertical-align:-2px"></i> Return for Revision
    </button>
    <button name="decision" value="approve" class="btn btn-success" onclick="return confirm('Approve this consolidation? A PRF request will be generated automatically.')">
      <i data-lucide="check-circle" style="width:14px;height:14px;vertical-align:-2px"></i> Approve &amp; Generate PRF
    </button>
  </div>
</form>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
