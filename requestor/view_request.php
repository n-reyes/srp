<?php
$pageTitle = 'View Request';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['requestor','dept_head','super_admin','admin_dept_head']);

$id  = (int) ($_GET['id'] ?? 0);
$uid = srp_user_id();
$role = srp_role();

$stmt = $conn->prepare(
    "SELECT r.*, d.name AS dept_name, u.full_name AS requestor_name, u.email AS requestor_email,
            a.full_name AS approver_name
     FROM requests r
     JOIN departments d ON d.id = r.department_id
     JOIN users u ON u.id = r.requestor_id
     LEFT JOIN users a ON a.id = r.approver_id
     WHERE r.id = ?"
);
$stmt->bind_param('i', $id);
$stmt->execute();
$req = $stmt->get_result()->fetch_assoc();

if (!$req) {
    echo '<div class="alert alert-danger">Request not found.</div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

// Authorisation: requestor can only view own; dept_head only own dept; others ok.
if ($role === 'requestor' && (int) $req['requestor_id'] !== $uid) {
    http_response_code(403);
    echo '<div class="alert alert-danger">You do not have access to this request.</div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}
if ($role === 'dept_head' && (int) $req['department_id'] !== (int) srp_dept_id()) {
    http_response_code(403);
    echo '<div class="alert alert-danger">You do not have access to this request.</div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$lines = $conn->prepare(
    "SELECT ri.*, i.code, i.name, i.unit, i.category
     FROM request_items ri
     JOIN items i ON i.id = ri.item_id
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
    <h3><i data-lucide="file-text" style="width:18px;height:18px;vertical-align:-3px"></i>
        Request <code><?= h($req['reference_no']) ?></code>
        <?= srp_status_badge($req['status']) ?>
    </h3>
    <div>
      <?php if ($role === 'requestor' && in_array($req['status'], ['draft','returned'], true)): ?>
        <a class="btn btn-outline-primary btn-sm" href="<?= h(APP_BASE_URL) ?>/requestor/edit_request.php?id=<?= (int) $req['id'] ?>">
          <i data-lucide="pencil" style="width:14px;height:14px;vertical-align:-2px"></i> Edit
        </a>
      <?php endif; ?>
      <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
        <i data-lucide="printer" style="width:14px;height:14px;vertical-align:-2px"></i> Print
      </button>
    </div>
  </div>
  <div class="row g-3">
    <div class="col-md-3"><strong>Requestor:</strong><br><?= h($req['requestor_name']) ?><br><small class="text-muted"><?= h($req['requestor_email']) ?></small></div>
    <div class="col-md-3"><strong>Department:</strong><br><?= h($req['dept_name']) ?></div>
    <div class="col-md-3"><strong>Cycle:</strong><br><?= h(srp_cycle_label($req['cycle_type'])) ?> — <?= h($req['cycle_period']) ?></div>
    <div class="col-md-3"><strong>Submitted:</strong><br><?= $req['submitted_at'] ? h(date('M d, Y h:i A', strtotime($req['submitted_at']))) : '—' ?></div>
    <?php if ($req['justification']): ?>
      <div class="col-12"><strong>Justification:</strong><br><?= nl2br(h($req['justification'])) ?></div>
    <?php endif; ?>
    <?php if ($req['approver_remarks']): ?>
      <div class="col-12">
        <div class="alert alert-warning mb-0">
          <strong>Approver remarks:</strong> <?= nl2br(h($req['approver_remarks'])) ?>
          <?php if ($req['approver_name']): ?><br><small>— <?= h($req['approver_name']) ?></small><?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="srp-card mb-3">
  <div class="srp-card-h"><h3><i data-lucide="package" style="width:18px;height:18px;vertical-align:-3px"></i> Line Items</h3></div>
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
      <tfoot>
        <tr>
          <th colspan="2">Totals</th>
          <th class="text-end"><?= (int) $req['total_quantity'] ?></th>
          <th></th>
          <th class="text-end">₱ <?= money($req['total_estimated_cost']) ?></th>
          <th></th>
        </tr>
      </tfoot>
    </table>
  </div>
</div>

<div class="srp-card">
  <div class="srp-card-h"><h3><i data-lucide="image" style="width:18px;height:18px;vertical-align:-3px"></i> Inventory Evidence</h3></div>
  <?php if ($attRows->num_rows === 0): ?>
    <p class="text-muted">No attachments uploaded.</p>
  <?php else: ?>
    <div class="d-flex flex-wrap gap-2">
      <?php while ($a = $attRows->fetch_assoc()): ?>
        <a href="<?= h(APP_BASE_URL . '/' . $a['file_path']) ?>" target="_blank" title="<?= h($a['file_name']) ?>">
          <img src="<?= h(APP_BASE_URL . '/' . $a['file_path']) ?>" class="attachment-thumb" alt="<?= h($a['file_name']) ?>">
        </a>
      <?php endwhile; ?>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
