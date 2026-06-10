<?php
$pageTitle = 'Edit Request';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['requestor']);

$id  = (int) ($_GET['id'] ?? 0);
$uid = srp_user_id();
$window = srp_current_window($conn);

$stmt = $conn->prepare("SELECT * FROM requests WHERE id = ? AND requestor_id = ?");
$stmt->bind_param('ii', $id, $uid);
$stmt->execute();
$req = $stmt->get_result()->fetch_assoc();

if (!$req) {
    echo '<div class="alert alert-danger">Request not found.</div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}
if (!in_array($req['status'], ['draft','returned'], true)) {
    echo '<div class="alert alert-warning">This request is no longer editable (status: '.h($req['status']).').</div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}
if (!$window) {
    echo '<div class="alert alert-danger">Submission window is closed. You cannot edit or resubmit at this time.</div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    srp_csrf_check();
    $action = $_POST['action'] ?? 'draft';
    $justification = trim($_POST['justification'] ?? '');

    $itemIds = $_POST['item_id'] ?? [];
    $qtys    = $_POST['quantity'] ?? [];
    $specs   = $_POST['specs'] ?? [];
    $remarks = $_POST['remarks'] ?? [];

    $cleanLines = [];
    foreach ($itemIds as $i => $iid) {
        $iid = (int) $iid; $q = (int) ($qtys[$i] ?? 0);
        if ($iid <= 0 || $q <= 0) continue;
        $cleanLines[] = ['item_id' => $iid, 'quantity' => $q, 'specs' => trim($specs[$i] ?? ''), 'remarks' => trim($remarks[$i] ?? '')];
    }
    if (empty($cleanLines)) $errors[] = 'Add at least one valid line item.';

    // For submit: require at least one attachment (already attached OR newly uploaded)
    if ($action === 'submit') {
        $hasAtt = $conn->prepare("SELECT COUNT(*) c FROM attachments WHERE request_id = ?");
        $hasAtt->bind_param('i', $id);
        $hasAtt->execute();
        $cur = (int) $hasAtt->get_result()->fetch_assoc()['c'];
        $newUploads = !empty($_FILES['attachments']['name'][0]);
        if ($cur === 0 && !$newUploads) {
            $errors[] = 'Inventory evidence picture is required before submission.';
        }
    }

    if (empty($errors)) {
        $conn->begin_transaction();
        try {
            $conn->query("DELETE FROM request_items WHERE request_id = $id");
            $insLine = $conn->prepare('INSERT INTO request_items (request_id, item_id, quantity, unit_price, line_total, specifications, remarks)
                                       VALUES (?, ?, ?, ?, ?, ?, ?)');
            $itStmt = $conn->prepare('SELECT unit_price FROM items WHERE id = ?');

            $totalItems = 0; $totalQty = 0; $totalCost = 0.0;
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
                $insLine->bind_param('iiiddss', $id, $iid, $qty, $unitPrice, $lineTotal, $specsVal, $remarksVal);
                $insLine->execute();
                $totalItems++; $totalQty += $qty; $totalCost += $lineTotal;
            }

            if (!empty($_FILES['attachments']['name'][0])) {
                if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0775, true);
                $count = count($_FILES['attachments']['name']);
                $insAtt = $conn->prepare('INSERT INTO attachments (request_id, file_name, file_path, file_size, mime_type, uploaded_by)
                                          VALUES (?, ?, ?, ?, ?, ?)');
                for ($i = 0; $i < $count; $i++) {
                    if ($_FILES['attachments']['error'][$i] !== UPLOAD_ERR_OK) continue;
                    $orig = basename($_FILES['attachments']['name'][$i]);
                    $size = (int) $_FILES['attachments']['size'][$i];
                    $mime = mime_content_type($_FILES['attachments']['tmp_name'][$i]);
                    if (!in_array($mime, ['image/jpeg','image/png','image/webp','image/gif'])) continue;
                    if ($size > MAX_UPLOAD_BYTES) continue;
                    $newName = $id . '_' . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $orig);
                    $dest = UPLOAD_DIR . $newName;
                    if (move_uploaded_file($_FILES['attachments']['tmp_name'][$i], $dest)) {
                        $relPath = 'uploads/' . $newName;
                        $insAtt->bind_param('issisi', $id, $orig, $relPath, $size, $mime, $uid);
                        $insAtt->execute();
                    }
                }
            }

            $status = $action === 'submit' ? 'submitted' : ($req['status'] === 'returned' ? 'returned' : 'draft');
            $submittedAt = $action === 'submit' ? date('Y-m-d H:i:s') : $req['submitted_at'];
            $upd = $conn->prepare('UPDATE requests SET total_items=?, total_quantity=?, total_estimated_cost=?,
                                                       justification=?, status=?, submitted_at=?, approver_remarks=NULL WHERE id=?');
            $upd->bind_param('iidsssi', $totalItems, $totalQty, $totalCost, $justification, $status, $submittedAt, $id);
            $upd->execute();

            srp_audit($conn, $uid, $action === 'submit' ? 'resubmit_request' : 'edit_request', 'request', $id);

            if ($action === 'submit') {
                $h = $conn->prepare("SELECT id FROM users WHERE role='dept_head' AND department_id = ? AND is_active=1");
                $deptId = (int) $req['department_id'];
                $h->bind_param('i', $deptId);
                $h->execute();
                $heads = $h->get_result();
                while ($head = $heads->fetch_assoc()) {
                    srp_notify($conn, (int) $head['id'],
                        "Request resubmitted: {$req['reference_no']}",
                        "Requestor has revised and resubmitted request {$req['reference_no']}.",
                        'info',
                        APP_BASE_URL . '/approver/review_request.php?id=' . $id);
                }
            }

            $conn->commit();
            srp_flash($action === 'submit' ? 'Request resubmitted.' : 'Changes saved.');
            srp_redirect('/requestor/view_request.php?id=' . $id);
        } catch (Throwable $e) {
            $conn->rollback();
            $errors[] = 'Failed to save: ' . $e->getMessage();
        }
    }
}

$items = $conn->query("SELECT id, code, name, unit, unit_price FROM items WHERE is_active=1 ORDER BY category, name");
$existing = $conn->prepare("SELECT ri.*, i.code, i.name, i.unit FROM request_items ri JOIN items i ON i.id=ri.item_id WHERE ri.request_id=?");
$existing->bind_param('i', $id);
$existing->execute();
$existingLines = $existing->get_result()->fetch_all(MYSQLI_ASSOC);

$existingAtts = $conn->prepare("SELECT * FROM attachments WHERE request_id = ?");
$existingAtts->bind_param('i', $id);
$existingAtts->execute();
$attRows = $existingAtts->get_result();
?>

<form method="post" enctype="multipart/form-data">
  <?= srp_csrf_field() ?>
  <?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $e) echo '<div>'.h($e).'</div>'; ?></div><?php endif; ?>

  <?php if ($req['status'] === 'returned' && $req['approver_remarks']): ?>
    <div class="alert alert-warning">
      <strong><i data-lucide="alert-triangle" style="width:16px;height:16px"></i> Returned for revision:</strong>
      <?= nl2br(h($req['approver_remarks'])) ?>
    </div>
  <?php endif; ?>

  <div class="srp-card mb-3">
    <div class="srp-card-h"><h3>Request <code><?= h($req['reference_no']) ?></code></h3></div>
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label">Cycle Period</label>
        <input class="form-control" value="<?= h($req['cycle_period']) ?>" disabled>
      </div>
      <div class="col-md-6">
        <label class="form-label">Cycle Type</label>
        <input class="form-control" value="<?= h(srp_cycle_label($req['cycle_type'])) ?>" disabled>
      </div>
      <div class="col-12">
        <label class="form-label">Justification</label>
        <textarea name="justification" rows="2" class="form-control"><?= h($req['justification']) ?></textarea>
      </div>
    </div>
  </div>

  <div class="srp-card mb-3">
    <div class="srp-card-h">
      <h3>Line Items</h3>
      <button type="button" class="btn btn-sm btn-primary" id="addLine">
        <i data-lucide="plus" style="width:14px;height:14px;vertical-align:-2px"></i> Add Item
      </button>
    </div>
    <div class="table-responsive">
      <table class="table align-middle" id="lineTable">
        <thead><tr>
          <th style="width:30%">Item</th><th style="width:8%">Unit</th>
          <th style="width:12%" class="text-end">Unit Price</th>
          <th style="width:10%">Qty</th>
          <th style="width:14%" class="text-end">Line Total</th>
          <th>Specs / Remarks</th><th></th>
        </tr></thead>
        <tbody>
          <?php foreach ($existingLines as $l): ?>
            <tr class="line-item-row">
              <td>
                <select name="item_id[]" class="form-select item-pick" required>
                  <option value="">Select...</option>
                  <?php
                    $items->data_seek(0);
                    while ($it = $items->fetch_assoc()):
                  ?>
                    <option value="<?= (int) $it['id'] ?>" data-price="<?= h($it['unit_price']) ?>" data-unit="<?= h($it['unit']) ?>"
                      <?= ((int) $it['id'] === (int) $l['item_id']) ? 'selected' : '' ?>>
                      [<?= h($it['code']) ?>] <?= h($it['name']) ?>
                    </option>
                  <?php endwhile; ?>
                </select>
              </td>
              <td><span class="line-unit text-muted small"><?= h($l['unit']) ?></span></td>
              <td class="text-end"><span class="line-price"><?= money($l['unit_price']) ?></span></td>
              <td><input type="number" name="quantity[]" class="form-control line-qty" min="1" value="<?= (int) $l['quantity'] ?>" required></td>
              <td class="text-end"><span class="line-total"><?= money($l['line_total']) ?></span></td>
              <td>
                <input type="text" name="specs[]"   class="form-control mb-1" value="<?= h($l['specifications']) ?>">
                <input type="text" name="remarks[]" class="form-control"      value="<?= h($l['remarks']) ?>">
              </td>
              <td><button type="button" class="btn btn-sm btn-outline-danger remove-line"><i data-lucide="trash-2" style="width:14px;height:14px"></i></button></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr>
          <th colspan="4" class="text-end">Estimated Total:</th>
          <th class="text-end">₱ <span id="totalCost">0.00</span></th>
          <th colspan="2"></th>
        </tr></tfoot>
      </table>
    </div>
  </div>

  <div class="srp-card mb-3">
    <div class="srp-card-h"><h3>Inventory Evidence</h3></div>
    <?php if ($attRows->num_rows > 0): ?>
      <p class="small text-muted">Existing attachments:</p>
      <div class="d-flex flex-wrap gap-2 mb-2">
        <?php while ($a = $attRows->fetch_assoc()): ?>
          <img src="<?= h(APP_BASE_URL . '/' . $a['file_path']) ?>" class="attachment-thumb">
        <?php endwhile; ?>
      </div>
    <?php endif; ?>
    <label class="form-label">Add more pictures (optional, required if none exist before submission):</label>
    <input type="file" name="attachments[]" multiple accept="image/*" class="form-control">
  </div>

  <div class="d-flex gap-2 justify-content-end">
    <a href="<?= h(APP_BASE_URL) ?>/requestor/view_request.php?id=<?= (int) $req['id'] ?>" class="btn btn-outline-secondary">Cancel</a>
    <button type="submit" name="action" value="draft" class="btn btn-outline-primary">Save Draft</button>
    <button type="submit" name="action" value="submit" class="btn btn-primary">
      <i data-lucide="send" style="width:14px;height:14px;vertical-align:-2px"></i> Submit / Resubmit
    </button>
  </div>
</form>

<script>
(function () {
  const tbody = document.querySelector('#lineTable tbody');
  const totalEl = document.querySelector('#totalCost');

  function recalc() {
    let sum = 0;
    tbody.querySelectorAll('tr').forEach(tr => {
      const opt = tr.querySelector('.item-pick').selectedOptions[0];
      const price = opt ? parseFloat(opt.dataset.price || 0) : 0;
      const qty = parseInt(tr.querySelector('.line-qty').value || 0, 10);
      const total = price * qty;
      tr.querySelector('.line-price').textContent = price.toFixed(2);
      tr.querySelector('.line-total').textContent = total.toFixed(2);
      tr.querySelector('.line-unit').textContent = opt && opt.dataset.unit ? opt.dataset.unit : '—';
      if (!isNaN(total)) sum += total;
    });
    totalEl.textContent = sum.toFixed(2);
  }

  tbody.addEventListener('input', recalc);
  tbody.addEventListener('change', recalc);
  tbody.addEventListener('click', (e) => {
    if (e.target.closest('.remove-line')) { e.target.closest('tr').remove(); recalc(); }
  });

  document.querySelector('#addLine').addEventListener('click', () => {
    const tr = tbody.querySelector('tr');
    if (!tr) return;
    const clone = tr.cloneNode(true);
    clone.querySelectorAll('input').forEach(el => { if (el.type !== 'hidden') el.value = ''; });
    clone.querySelector('.line-qty').value = 1;
    tbody.appendChild(clone);
    if (window.lucide) lucide.createIcons();
    recalc();
  });

  recalc();
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
