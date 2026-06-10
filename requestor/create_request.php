<?php
$pageTitle = 'New Requisition Request';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['requestor']);

$uid    = srp_user_id();
$deptId = srp_dept_id();
$window = srp_current_window($conn);

if (!$window) {
    ?>
    <div class="srp-card">
      <div class="empty-state">
        <i data-lucide="lock"></i>
        <div class="empty-state-title">Submission window is closed</div>
        <p>The system opens automatically on the 8th of the month (or the next working day) and stays open for 2 days, closing at exactly 12:00 NN.</p>
        <a class="btn btn-outline-primary" href="<?= h(APP_BASE_URL) ?>/dashboard.php">Back to dashboard</a>
      </div>
    </div>
    <?php
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    srp_csrf_check();

    $cycleType    = $_POST['cycle_type']   ?? 'office_quarterly';
    $cyclePeriod  = trim($_POST['cycle_period'] ?? $window['cycle_period']);
    $justification = trim($_POST['justification'] ?? '');
    $action       = $_POST['action'] ?? 'draft';

    $itemIds  = $_POST['item_id']    ?? [];
    $qtys     = $_POST['quantity']   ?? [];
    $specs    = $_POST['specs']      ?? [];
    $remarks  = $_POST['remarks']    ?? [];

    $cleanLines = [];
    foreach ($itemIds as $i => $iid) {
        $iid = (int) $iid;
        $q   = (int) ($qtys[$i] ?? 0);
        if ($iid <= 0 || $q <= 0) continue;
        $cleanLines[] = [
            'item_id'  => $iid,
            'quantity' => $q,
            'specs'    => trim($specs[$i] ?? ''),
            'remarks'  => trim($remarks[$i] ?? ''),
        ];
    }

    if (empty($cleanLines)) {
        $errors[] = 'Please add at least one line item with quantity greater than zero.';
    }

    if ($action === 'submit' && empty($_FILES['attachments']['name'][0])) {
        $errors[] = 'Inventory evidence picture is required before final submission.';
    }

    if (empty($errors)) {
        $conn->begin_transaction();
        try {
            $ref = srp_generate_reference('REQ');
            $stmt = $conn->prepare(
                "INSERT INTO requests (reference_no, requestor_id, department_id, cycle_type, cycle_period,
                                       justification, status, submission_window_id)
                 VALUES (?, ?, ?, ?, ?, ?, 'draft', ?)"
            );
            $wid = (int) $window['id'];
            $stmt->bind_param('siisssi', $ref, $uid, $deptId, $cycleType, $cyclePeriod, $justification, $wid);
            $stmt->execute();
            $requestId = $stmt->insert_id;

            $totalItems = 0; $totalQty = 0; $totalCost = 0.0;

            $itStmt  = $conn->prepare('SELECT id, unit_price FROM items WHERE id = ?');
            $insLine = $conn->prepare(
                'INSERT INTO request_items (request_id, item_id, quantity, unit_price, line_total, specifications, remarks)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );

            foreach ($cleanLines as $line) {
                $itStmt->bind_param('i', $line['item_id']);
                $itStmt->execute();
                $itemRow = $itStmt->get_result()->fetch_assoc();
                if (!$itemRow) continue;
                $unitPrice = (float) $itemRow['unit_price'];
                $lineTotal = $unitPrice * $line['quantity'];
                $qty = (int) $line['quantity'];
                $iid = (int) $line['item_id'];
                $specsVal = $line['specs'];
                $remarksVal = $line['remarks'];
                $insLine->bind_param('iiiddss',
                    $requestId, $iid, $qty, $unitPrice, $lineTotal, $specsVal, $remarksVal);
                $insLine->execute();
                $totalItems++;
                $totalQty += $qty;
                $totalCost += $lineTotal;
            }

            // Upload attachments
            if (!empty($_FILES['attachments']['name'][0])) {
                if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0775, true);
                $count = count($_FILES['attachments']['name']);
                $insAtt = $conn->prepare(
                    'INSERT INTO attachments (request_id, file_name, file_path, file_size, mime_type, uploaded_by)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                for ($i = 0; $i < $count; $i++) {
                    if ($_FILES['attachments']['error'][$i] !== UPLOAD_ERR_OK) continue;
                    $orig = basename($_FILES['attachments']['name'][$i]);
                    $size = (int) $_FILES['attachments']['size'][$i];
                    $mime = mime_content_type($_FILES['attachments']['tmp_name'][$i]);
                    if (!in_array($mime, ['image/jpeg','image/png','image/webp','image/gif'])) continue;
                    if ($size > MAX_UPLOAD_BYTES) continue;
                    $newName = $requestId . '_' . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $orig);
                    $dest = UPLOAD_DIR . $newName;
                    if (move_uploaded_file($_FILES['attachments']['tmp_name'][$i], $dest)) {
                        $relPath = 'uploads/' . $newName;
                        $insAtt->bind_param('issisi', $requestId, $orig, $relPath, $size, $mime, $uid);
                        $insAtt->execute();
                    }
                }
            }

            $status = $action === 'submit' ? 'submitted' : 'draft';
            $submittedAt = $action === 'submit' ? date('Y-m-d H:i:s') : null;
            $upd = $conn->prepare(
                'UPDATE requests SET total_items = ?, total_quantity = ?, total_estimated_cost = ?,
                                     status = ?, submitted_at = ? WHERE id = ?'
            );
            $upd->bind_param('iidssi', $totalItems, $totalQty, $totalCost, $status, $submittedAt, $requestId);
            $upd->execute();

            srp_audit($conn, $uid, $action === 'submit' ? 'submit_request' : 'save_draft',
                      'request', $requestId, null,
                      ['reference_no' => $ref, 'total_cost' => $totalCost]);

            // Notify dept head if submitted
            if ($action === 'submit') {
                $h = $conn->prepare("SELECT id, full_name FROM users WHERE role='dept_head' AND department_id = ? AND is_active=1");
                $h->bind_param('i', $deptId);
                $h->execute();
                $heads = $h->get_result();
                while ($head = $heads->fetch_assoc()) {
                    srp_notify($conn, (int) $head['id'],
                        "New request submitted: $ref",
                        "A new requisition request ($ref) was submitted and awaits your review.",
                        'info',
                        APP_BASE_URL . '/approver/review_request.php?id=' . $requestId
                    );
                }
            }

            $conn->commit();
            srp_flash($action === 'submit' ? "Request $ref submitted for approval." : "Draft $ref saved.");
            srp_redirect('/requestor/view_request.php?id=' . $requestId);
        } catch (Throwable $e) {
            $conn->rollback();
            $errors[] = 'Failed to save request: ' . $e->getMessage();
        }
    }
}

// Items list for dropdown
$items = $conn->query("SELECT id, code, name, unit, unit_price, category FROM items WHERE is_active=1 ORDER BY category, name");
?>

<form method="post" enctype="multipart/form-data" id="reqForm">
  <?= srp_csrf_field() ?>

  <?php if ($errors): ?>
    <div class="alert alert-danger"><?php foreach ($errors as $e) echo '<div>' . h($e) . '</div>'; ?></div>
  <?php endif; ?>

  <div class="srp-card mb-3">
    <div class="srp-card-h"><h3><i data-lucide="file-plus" style="width:18px;height:18px;vertical-align:-3px"></i> Request Details</h3></div>
    <div class="row g-3">
      <div class="col-md-4">
        <label class="form-label">Cycle Type</label>
        <select name="cycle_type" class="form-select">
          <option value="office_quarterly">Office Supplies (Quarterly)</option>
          <option value="cleaning_monthly">Cleaning Supplies (Monthly)</option>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label">Cycle Period</label>
        <input type="text" name="cycle_period" class="form-control" value="<?= h($window['cycle_period']) ?>" required>
      </div>
      <div class="col-md-4">
        <label class="form-label">Submission Window Closes</label>
        <input type="text" class="form-control" value="<?= h(date('M d, Y h:i A', strtotime($window['closes_at']))) ?>" disabled>
      </div>
      <div class="col-12">
        <label class="form-label">Justification / Notes</label>
        <textarea name="justification" rows="2" class="form-control" placeholder="Brief reason or context for this requisition..."></textarea>
      </div>
    </div>
  </div>

  <div class="srp-card mb-3">
    <div class="srp-card-h">
      <h3><i data-lucide="package" style="width:18px;height:18px;vertical-align:-3px"></i> Line Items</h3>
      <button type="button" class="btn btn-sm btn-primary" id="addLine">
        <i data-lucide="plus" style="width:14px;height:14px;vertical-align:-2px"></i> Add Item
      </button>
    </div>
    <div class="table-responsive">
      <table class="table align-middle" id="lineTable">
        <thead>
          <tr>
            <th style="width:30%">Item</th>
            <th style="width:8%">Unit</th>
            <th style="width:12%" class="text-end">Unit Price</th>
            <th style="width:10%">Qty</th>
            <th style="width:14%" class="text-end">Line Total</th>
            <th>Specifications / Remarks</th>
            <th></th>
          </tr>
        </thead>
        <tbody></tbody>
        <tfoot>
          <tr>
            <th colspan="4" class="text-end">Estimated Total:</th>
            <th class="text-end">₱ <span id="totalCost">0.00</span></th>
            <th colspan="2"></th>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>

  <div class="srp-card mb-3">
    <div class="srp-card-h"><h3><i data-lucide="image" style="width:18px;height:18px;vertical-align:-3px"></i> Inventory Evidence <span class="text-danger">*</span></h3></div>
    <p class="text-muted small mb-2">Upload pictures showing the remaining/current stock of the requested items. <strong>Required before submission.</strong></p>
    <input type="file" name="attachments[]" multiple accept="image/*" class="form-control">
    <div class="form-text">Accepted: JPG, PNG, WEBP, GIF · Max 5 MB per file.</div>
  </div>

  <div class="d-flex gap-2 justify-content-end">
    <a href="<?= h(APP_BASE_URL) ?>/requestor/my_requests.php" class="btn btn-outline-secondary">Cancel</a>
    <button type="submit" name="action" value="draft" class="btn btn-outline-primary">
      <i data-lucide="save" style="width:14px;height:14px;vertical-align:-2px"></i> Save Draft
    </button>
    <button type="submit" name="action" value="submit" class="btn btn-primary">
      <i data-lucide="send" style="width:14px;height:14px;vertical-align:-2px"></i> Submit for Approval
    </button>
  </div>
</form>

<template id="lineTpl">
  <tr class="line-item-row">
    <td>
      <select name="item_id[]" class="form-select item-pick" required>
        <option value="">Select item...</option>
        <?php while ($it = $items->fetch_assoc()): ?>
          <option value="<?= (int) $it['id'] ?>"
                  data-price="<?= h($it['unit_price']) ?>"
                  data-unit="<?= h($it['unit']) ?>">
            [<?= h($it['code']) ?>] <?= h($it['name']) ?>
          </option>
        <?php endwhile; ?>
      </select>
    </td>
    <td><span class="line-unit text-muted small">—</span></td>
    <td class="text-end"><span class="line-price">0.00</span></td>
    <td><input type="number" name="quantity[]" class="form-control line-qty" min="1" value="1" required></td>
    <td class="text-end"><span class="line-total">0.00</span></td>
    <td>
      <input type="text" name="specs[]"   class="form-control mb-1" placeholder="Specifications...">
      <input type="text" name="remarks[]" class="form-control" placeholder="Remarks...">
    </td>
    <td>
      <button type="button" class="btn btn-sm btn-outline-danger remove-line">
        <i data-lucide="trash-2" style="width:14px;height:14px"></i>
      </button>
    </td>
  </tr>
</template>

<script>
(function() {
  const tbody = document.querySelector('#lineTable tbody');
  const tpl   = document.querySelector('#lineTpl').innerHTML;
  const totalEl = document.querySelector('#totalCost');

  function recalc() {
    let sum = 0;
    tbody.querySelectorAll('tr').forEach(tr => {
      const opt = tr.querySelector('.item-pick').selectedOptions[0];
      const price = opt ? parseFloat(opt.dataset.price || 0) : 0;
      const qty   = parseInt(tr.querySelector('.line-qty').value || 0, 10);
      const total = price * qty;
      tr.querySelector('.line-price').textContent = price.toFixed(2);
      tr.querySelector('.line-total').textContent = total.toFixed(2);
      tr.querySelector('.line-unit').textContent  = opt && opt.dataset.unit ? opt.dataset.unit : '—';
      if (!isNaN(total)) sum += total;
    });
    totalEl.textContent = sum.toFixed(2);
  }

  function addLine() {
    const wrap = document.createElement('tbody');
    wrap.innerHTML = tpl;
    const row = wrap.querySelector('tr');
    tbody.appendChild(row);
    if (window.lucide) lucide.createIcons();
    row.querySelector('.item-pick').addEventListener('change', recalc);
    row.querySelector('.line-qty').addEventListener('input', recalc);
    row.querySelector('.remove-line').addEventListener('click', () => { row.remove(); recalc(); });
    recalc();
  }

  document.querySelector('#addLine').addEventListener('click', addLine);
  addLine();
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
