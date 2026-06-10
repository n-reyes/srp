<?php
$pageTitle = 'Department Requisition Summary';
require_once __DIR__ . '/../includes/header.php';

$year = (int) ($_GET['year'] ?? date('Y'));
$rows = $conn->query("SELECT d.name AS dept_name, d.code,
                             COUNT(r.id) AS requests,
                             COALESCE(SUM(r.total_items),0) AS items,
                             COALESCE(SUM(r.total_quantity),0) AS qty,
                             COALESCE(SUM(r.total_estimated_cost),0) AS cost
                      FROM departments d
                      LEFT JOIN requests r ON r.department_id = d.id AND YEAR(r.created_at) = $year
                                              AND r.status IN ('approved_final','prf_generated','consolidated','approved_dept')
                      GROUP BY d.id ORDER BY d.name");

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="department_summary_'.$year.'.csv"');
    $out = fopen('php://output','w');
    fputcsv($out, ['Department','Code','Requests','Items','Total Qty','Estimated Cost']);
    while ($r = $rows->fetch_assoc()) fputcsv($out, [$r['dept_name'],$r['code'],$r['requests'],$r['items'],$r['qty'],$r['cost']]);
    fclose($out); exit;
}
?>
<div class="srp-card">
  <div class="srp-card-h">
    <h3><i data-lucide="bar-chart-3" style="width:18px;height:18px;vertical-align:-3px"></i> Department Requisition Summary — <?= h((string) $year) ?></h3>
    <div class="d-flex gap-2">
      <form method="get" class="d-inline">
        <input type="number" name="year" value="<?= h((string) $year) ?>" class="form-control form-control-sm" style="width:100px">
      </form>
      <a class="btn btn-sm btn-outline-secondary" href="?year=<?= h((string) $year) ?>&export=csv"><i data-lucide="download" style="width:14px;height:14px"></i> CSV</a>
    </div>
  </div>
  <table class="table align-middle">
    <thead><tr><th>Department</th><th>Code</th><th class="text-end">Requests</th><th class="text-end">Items</th><th class="text-end">Total Qty</th><th class="text-end">Estimated Cost</th></tr></thead>
    <tbody>
      <?php while ($r = $rows->fetch_assoc()): ?>
        <tr>
          <td><strong><?= h($r['dept_name']) ?></strong></td>
          <td><code><?= h($r['code']) ?></code></td>
          <td class="text-end"><?= (int) $r['requests'] ?></td>
          <td class="text-end"><?= (int) $r['items'] ?></td>
          <td class="text-end"><?= (int) $r['qty'] ?></td>
          <td class="text-end">₱ <?= money($r['cost']) ?></td>
        </tr>
      <?php endwhile; ?>
    </tbody>
  </table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
