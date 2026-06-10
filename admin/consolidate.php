<?php
$pageTitle = 'Consolidate Requests';
require_once __DIR__ . '/../includes/header.php';
srp_require_role(['super_admin']);

$uid = srp_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    srp_csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $cycleType   = $_POST['cycle_type'] ?? 'office_quarterly';
        $cyclePeriod = trim($_POST['cycle_period'] ?? date('Y-m'));
        $reqIds      = $_POST['request_ids'] ?? [];
        $reqIds      = array_map('intval', (array) $reqIds);
        $reqIds      = array_filter($reqIds);
        $submit      = !empty($_POST['submit_to_admin']);

        if (empty($reqIds)) {
            srp_flash('Select at least one approved request to consolidate.','danger');
            srp_redirect('/admin/consolidate.php');
        }

        $conn->begin_transaction();
        try {
            $ref = srp_generate_reference('CON');
            $stmt = $conn->prepare("INSERT INTO consolidations (reference_no, cycle_period, cycle_type, prepared_by, status)
                                    VALUES (?,?,?,?, 'draft')");
            $stmt->bind_param('sssi', $ref, $cyclePeriod, $cycleType, $uid);
            $stmt->execute();
            $cid = $stmt->insert_id;

            // Aggregate items
            $placeholders = implode(',', array_fill(0, count($reqIds), '?'));
            $sql = "SELECT ri.item_id, i.unit_price, SUM(ri.quantity) AS total_qty,
                           GROUP_CONCAT(CONCAT(d.code,':',ri.quantity) SEPARATOR ', ') AS breakdown,
                           GROUP_CONCAT(DISTINCT ri.request_id) AS req_ids
                    FROM request_items ri
                    JOIN requests r ON r.id = ri.request_id
                    JOIN departments d ON d.id = r.department_id
                    JOIN items i ON i.id = ri.item_id
                    WHERE ri.request_id IN ($placeholders)
                    GROUP BY ri.item_id";
            $aggStmt = $conn->prepare($sql);
            $aggStmt->bind_param(str_repeat('i', count($reqIds)), ...$reqIds);
            $aggStmt->execute();
            $agg = $aggStmt->get_result();

            $insAgg = $conn->prepare("INSERT INTO consolidation_items (consolidation_id, item_id, total_quantity, unit_price, line_total, department_breakdown, source_request_ids)
                                      VALUES (?,?,?,?,?,?,?)");
            $totalItems = 0; $totalQty = 0; $totalCost = 0.0;
            while ($row = $agg->fetch_assoc()) {
                $lt = (float) $row['unit_price'] * (int) $row['total_qty'];
                $iid = (int) $row['item_id'];
                $tq  = (int) $row['total_qty'];
                $up  = (float) $row['unit_price'];
                $bd  = $row['breakdown'];
                $ri  = $row['req_ids'];
                $insAgg->bind_param('iiiddss', $cid, $iid, $tq, $up, $lt, $bd, $ri);
                $insAgg->execute();
                $totalItems++; $totalQty += $tq; $totalCost += $lt;
            }

            // Update header & mark requests as consolidated
            $status = $submit ? 'submitted' : 'draft';
            $submittedAt = $submit ? date('Y-m-d H:i:s') : null;
            $upd = $conn->prepare("UPDATE consolidations SET total_items=?, total_quantity=?, total_estimated_cost=?, status=?, submitted_at=? WHERE id=?");
            $upd->bind_param('iidssi', $totalItems, $totalQty, $totalCost, $status, $submittedAt, $cid);
            $upd->execute();

            $updReq = $conn->prepare("UPDATE requests SET status='consolidated' WHERE id=? AND status='approved_dept'");
            foreach ($reqIds as $rid) { $updReq->bind_param('i', $rid); $updReq->execute(); }

            srp_audit($conn, $uid, 'create_consolidation','consolidation', $cid, null,
                      ['ref'=>$ref,'requests'=>$reqIds,'cost'=>$totalCost]);

            if ($submit) {
                srp_notify_role($conn, ['admin_dept_head'],
                    "Consolidated request awaiting final approval: $ref",
                    "A new consolidated requisition request ($ref) for $cyclePeriod has been submitted. Total: ₱" . number_format($totalCost, 2),
                    'info', APP_BASE_URL . '/admin_head/pending_consolidated.php');
            }

            $conn->commit();
            srp_flash("Consolidation $ref created" . ($submit ? ' and submitted for final approval.' : '.'));
            srp_redirect('/admin/consolidation_view.php?id=' . $cid);
        } catch (Throwable $e) {
            $conn->rollback();
            srp_flash('Failed: '.$e->getMessage(),'danger');
            srp_redirect('/admin/consolidate.php');
        }
    }
}

$avail = $conn->query("SELECT r.*, d.name AS dept_name, u.full_name AS requestor_name
                       FROM requests r
                       JOIN departments d ON d.id = r.department_id
                       JOIN users u ON u.id = r.requestor_id
                       WHERE r.status = 'approved_dept'
                       ORDER BY d.name, r.created_at");
?>
<form method="post">
  <?= srp_csrf_field() ?>
  <input type="hidden" name="action" value="create">

  <div class="srp-card mb-3">
    <div class="srp-card-h"><h3><i data-lucide="combine" style="width:18px;height:18px;vertical-align:-3px"></i> Create Consolidation</h3></div>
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
        <input class="form-control" name="cycle_period" value="<?= h(date('Y-m')) ?>" required>
      </div>
    </div>
  </div>

  <div class="srp-card mb-3">
    <div class="srp-card-h">
      <h3>Select Approved Requests</h3>
      <span class="badge bg-info"><?= (int) $avail->num_rows ?> available</span>
    </div>
    <?php if ($avail->num_rows === 0): ?>
      <div class="empty-state">
        <i data-lucide="inbox"></i>
        <div class="empty-state-title">No approved requests waiting</div>
        <p>Department-approved requests will appear here for consolidation.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr>
            <th><input type="checkbox" id="selAll"></th>
            <th>Reference</th><th>Department</th><th>Requestor</th>
            <th class="text-end">Items</th><th class="text-end">Est. Cost</th><th>Approved</th>
          </tr></thead>
          <tbody>
          <?php while ($r = $avail->fetch_assoc()): ?>
            <tr>
              <td><input type="checkbox" name="request_ids[]" value="<?= (int) $r['id'] ?>" class="sel-req"></td>
              <td><code><?= h($r['reference_no']) ?></code></td>
              <td><?= h($r['dept_name']) ?></td>
              <td><?= h($r['requestor_name']) ?></td>
              <td class="text-end"><?= (int) $r['total_items'] ?></td>
              <td class="text-end">₱ <?= money($r['total_estimated_cost']) ?></td>
              <td><?= $r['approved_at'] ? h(date('M d, Y', strtotime($r['approved_at']))) : '—' ?></td>
            </tr>
          <?php endwhile; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="d-flex justify-content-end gap-2">
    <a href="<?= h(APP_BASE_URL) ?>/admin/requests_inbox.php" class="btn btn-outline-secondary">Cancel</a>
    <button class="btn btn-outline-primary" type="submit"><i data-lucide="save" style="width:14px;height:14px;vertical-align:-2px"></i> Save as Draft</button>
    <button class="btn btn-primary" type="submit" name="submit_to_admin" value="1" onclick="return confirm('Create consolidation and submit to Admin Dept Head for final approval?')">
      <i data-lucide="send" style="width:14px;height:14px;vertical-align:-2px"></i> Create &amp; Submit for Final Approval
    </button>
  </div>
</form>

<script>
document.getElementById('selAll')?.addEventListener('change', function() {
  document.querySelectorAll('.sel-req').forEach(c => c.checked = this.checked);
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
