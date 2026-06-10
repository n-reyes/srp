<?php
$pageTitle = 'Review Request';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['dept_head']);

$id = (int) ($_GET['id'] ?? 0);
$uid = srp_user_id();
$deptId = srp_dept_id();

$stmt = $conn->prepare(
    "SELECT r.*, d.name AS dept_name, u.full_name AS requestor_name, u.email AS requestor_email
     FROM requests r
     JOIN departments d ON d.id = r.department_id
     JOIN users u ON u.id = r.requestor_id
     WHERE r.id = ?"
);
$stmt->bind_param('i', $id);
$stmt->execute();
$req = $stmt->get_result()->fetch_assoc();

if (!$req || (int) $req['department_id'] !== $deptId) {
    echo '<div class="alert alert-danger">Request not found or not in your department.</div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    srp_csrf_check();
    $decision = $_POST['decision'] ?? '';
    $remarks  = trim($_POST['remarks'] ?? '');

    if (!in_array($decision, ['approve','return','reject'], true)) {
        srp_flash('Invalid decision.', 'danger');
        srp_redirect('/approver/review_request.php?id=' . $id);
    }
    if ($req['status'] !== 'submitted') {
        srp_flash('This request is no longer pending.', 'warning');
        srp_redirect('/approver/review_request.php?id=' . $id);
    }
    if (in_array($decision, ['return','reject'], true) && $remarks === '') {
        srp_flash('Please provide remarks when returning or rejecting a request.', 'danger');
        srp_redirect('/approver/review_request.php?id=' . $id);
    }

    $newStatus = ['approve' => 'approved_dept', 'return' => 'returned', 'reject' => 'rejected'][$decision];
    $approvedAt = $decision === 'approve' ? date('Y-m-d H:i:s') : null;

    $upd = $conn->prepare("UPDATE requests SET status = ?, approver_id = ?, approver_remarks = ?, approved_at = ? WHERE id = ?");
    $upd->bind_param('sissi', $newStatus, $uid, $remarks, $approvedAt, $id);
    $upd->execute();

    srp_audit($conn, $uid, "dept_$decision", 'request', $id, $req['status'], $newStatus);

    // Notify requestor
    $titleMap = [
        'approve' => 'Request approved by Department Head',
        'return'  => 'Request returned for revision',
        'reject'  => 'Request rejected',
    ];
    srp_notify($conn, (int) $req['requestor_id'], $titleMap[$decision] . ': ' . $req['reference_no'],
        ($remarks ?: 'See full details in the system.'),
        $decision === 'approve' ? 'success' : ($decision === 'return' ? 'warning' : 'danger'),
        APP_BASE_URL . '/requestor/view_request.php?id=' . $id);

    // Notify super_admin if approved
    if ($decision === 'approve') {
        srp_notify_role($conn, ['super_admin'],
            'Approved request ready for consolidation: ' . $req['reference_no'],
            "Department {$req['department_id']} approved request {$req['reference_no']} (₱" . number_format($req['total_estimated_cost'], 2) . "). Ready to consolidate.",
            'info',
            APP_BASE_URL . '/admin/requests_inbox.php');
    }

    srp_flash('Decision recorded: ' . ucfirst($decision));
    srp_redirect('/approver/pending_approvals.php');
}

$lines = $conn->prepare(
    "SELECT ri.*, i.code, i.name, i.unit
     FROM request_items ri JOIN items i ON i.id = ri.item_id
     WHERE ri.request_id = ?"
);
$lines->bind_param('i', $id);
$lines->execute();
$lineRows = $lines->get_result();

$atts = $conn->prepare("SELECT * FROM attachments WHERE request_id = ? ORDER BY uploaded_at");
$atts->bind_param('i', $id);
$atts->execute();
$attRows = $atts->get_result();
?>

<div class="srp-card mb-3">
  <div class="srp-card-h">
    <h3>Request <code><?= h($req['reference_no']) ?></code> <?= srp_status_badge($req['status']) ?></h3>
    <a href="<?= h(APP_BASE_URL) ?>/approver/pending_approvals.php" class="btn btn-sm btn-light">← Back</a>
  </div>
  <div class="row g-3">
    <div class="col-md-3"><strong>Requestor:</strong><br><?= h($req['requestor_name']) ?><br><small class="text-muted"><?= h($req['requestor_email']) ?></small></div>
    <div class="col-md-3"><strong>Department:</strong><br><?= h($req['dept_name']) ?></div>
    <div class="col-md-3"><strong>Cycle:</strong><br><?= h(srp_cycle_label($req['cycle_type'])) ?> — <?= h($req['cycle_period']) ?></div>
    <div class="col-md-3"><strong>Submitted:</strong><br><?= $req['submitted_at'] ? h(date('M d, Y h:i A', strtotime($req['submitted_at']))) : '—' ?></div>
    <?php if ($req['justification']): ?>
      <div class="col-12"><strong>Justification:</strong><br><?= nl2br(h($req['justification'])) ?></div>
    <?php endif; ?>
  </div>
</div>

<div class="srp-card mb-3">
  <div class="srp-card-h"><h3>Line Items</h3></div>
  <div class="table-responsive">
    <table class="table">
      <thead><tr>
        <th>Item</th><th>Unit</th>
        <th class="text-end">Qty</th>
        <th class="text-end">Unit Price</th>
        <th class="text-end">Line Total</th>
        <th>Specs / Remarks</th>
      </tr></thead>
      <tbody>
      <?php while ($l = $lineRows->fetch_assoc()): ?>
        <tr>
          <td><code><?= h($l['code']) ?></code> <?= h($l['name']) ?></td>
          <td><?= h($l['unit']) ?></td>
          <td class="text-end"><?= (int) $l['quantity'] ?></td>
          <td class="text-end">₱ <?= money($l['unit_price']) ?></td>
          <td class="text-end">₱ <?= money($l['line_total']) ?></td>
          <td><small><?= h($l['specifications']) ?><?= $l['remarks'] ? '<br><em>'.h($l['remarks']).'</em>' : '' ?></small></td>
        </tr>
      <?php endwhile; ?>
      </tbody>
      <tfoot><tr>
        <th colspan="4" class="text-end">Total Estimated Cost:</th>
        <th class="text-end">₱ <?= money($req['total_estimated_cost']) ?></th>
        <th></th>
      </tr></tfoot>
    </table>
  </div>
</div>

<div class="srp-card mb-3">
  <div class="srp-card-h"><h3>Inventory Evidence</h3></div>
  <?php if ($attRows->num_rows === 0): ?>
    <div class="alert alert-warning"><i data-lucide="alert-triangle" style="width:14px;height:14px"></i> No attachments. This request should not have been submitted without inventory evidence.</div>
  <?php else: ?>
    <div class="d-flex flex-wrap gap-2">
      <?php while ($a = $attRows->fetch_assoc()): ?>
        <a href="<?= h(APP_BASE_URL . '/' . $a['file_path']) ?>" target="_blank">
          <img src="<?= h(APP_BASE_URL . '/' . $a['file_path']) ?>" class="attachment-thumb">
        </a>
      <?php endwhile; ?>
    </div>
  <?php endif; ?>
</div>

<?php if ($req['status'] === 'submitted'): ?>
<form method="post" class="srp-card">
  <?= srp_csrf_field() ?>
  <div class="srp-card-h"><h3><i data-lucide="gavel" style="width:18px;height:18px;vertical-align:-3px"></i> Decision</h3></div>
  <div class="mb-3">
    <label class="form-label">Remarks <small class="text-muted">(required for return/reject)</small></label>
    <textarea name="remarks" rows="3" class="form-control" placeholder="Explain your decision..."></textarea>
  </div>
  <div class="d-flex gap-2 justify-content-end">
    <button name="decision" value="reject" class="btn btn-outline-danger" onclick="return confirm('Reject this request?')">
      <i data-lucide="x-circle" style="width:14px;height:14px;vertical-align:-2px"></i> Reject
    </button>
    <button name="decision" value="return" class="btn btn-outline-warning">
      <i data-lucide="rotate-ccw" style="width:14px;height:14px;vertical-align:-2px"></i> Return for Revision
    </button>
    <button name="decision" value="approve" class="btn btn-success" onclick="return confirm('Approve and forward this request to Purchasing?')">
      <i data-lucide="check-circle" style="width:14px;height:14px;vertical-align:-2px"></i> Approve
    </button>
  </div>
</form>
<?php else: ?>
  <div class="alert alert-info">This request is no longer pending. Status: <?= srp_status_badge($req['status']) ?></div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
