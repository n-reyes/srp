<?php
$pageTitle = 'Trend Analysis';
require_once __DIR__ . '/../includes/header.php';

$months = (int) ($_GET['months'] ?? 6);
$start = date('Y-m-01', strtotime("-$months months"));

$top = $conn->query("SELECT i.code, i.name, i.unit,
                            SUM(ri.quantity) AS total_qty,
                            SUM(ri.line_total) AS total_cost,
                            COUNT(DISTINCT ri.request_id) AS times_requested
                     FROM request_items ri
                     JOIN requests r ON r.id = ri.request_id
                     JOIN items i ON i.id = ri.item_id
                     WHERE r.created_at >= '$start'
                       AND r.status IN ('approved_dept','consolidated','approved_final','prf_generated')
                     GROUP BY i.id
                     ORDER BY total_qty DESC
                     LIMIT 15");

$deptTrend = $conn->query("SELECT d.name AS dept_name,
                                  COUNT(r.id) AS requests,
                                  SUM(r.total_quantity) AS qty,
                                  SUM(r.total_estimated_cost) AS cost
                           FROM departments d
                           LEFT JOIN requests r ON r.department_id = d.id AND r.created_at >= '$start'
                                                                   AND r.status IN ('approved_dept','consolidated','approved_final','prf_generated')
                           GROUP BY d.id ORDER BY cost DESC");
?>
<div class="srp-card mb-3">
  <div class="srp-card-h">
    <h3><i data-lucide="activity" style="width:18px;height:18px;vertical-align:-3px"></i> Top Requested Items (last <?= (int) $months ?> months)</h3>
    <form method="get">
      <select name="months" class="form-select form-select-sm" onchange="this.form.submit()">
        <?php foreach ([3,6,12,24] as $m): ?>
          <option value="<?= $m ?>" <?= $months === $m ? 'selected' : '' ?>>Last <?= $m ?> months</option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>
  <table class="table">
    <thead><tr><th>Rank</th><th>Code</th><th>Name</th><th class="text-end">Total Qty</th><th class="text-end">Times Requested</th><th class="text-end">Total Cost</th></tr></thead>
    <tbody>
      <?php $i = 1; while ($r = $top->fetch_assoc()): ?>
        <tr>
          <td><strong><?= $i++ ?></strong></td>
          <td><code><?= h($r['code']) ?></code></td>
          <td><?= h($r['name']) ?> <small class="text-muted">(<?= h($r['unit']) ?>)</small></td>
          <td class="text-end"><?= (int) $r['total_qty'] ?></td>
          <td class="text-end"><?= (int) $r['times_requested'] ?></td>
          <td class="text-end">₱ <?= money($r['total_cost']) ?></td>
        </tr>
      <?php endwhile; ?>
    </tbody>
  </table>
</div>

<div class="srp-card">
  <div class="srp-card-h"><h3>Department Consumption Pattern</h3></div>
  <table class="table">
    <thead><tr><th>Department</th><th class="text-end">Requests</th><th class="text-end">Total Qty</th><th class="text-end">Total Cost</th></tr></thead>
    <tbody>
      <?php while ($r = $deptTrend->fetch_assoc()): ?>
        <tr>
          <td><strong><?= h($r['dept_name']) ?></strong></td>
          <td class="text-end"><?= (int) $r['requests'] ?></td>
          <td class="text-end"><?= (int) $r['qty'] ?></td>
          <td class="text-end">₱ <?= money($r['cost'] ?? 0) ?></td>
        </tr>
      <?php endwhile; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
