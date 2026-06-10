<?php
$pageTitle = 'Item Request Summary';
require_once __DIR__ . '/../includes/header.php';

$year = (int) ($_GET['year'] ?? date('Y'));
$rows = $conn->query("SELECT i.code, i.name, i.category, i.unit,
                             COALESCE(SUM(ri.quantity),0) AS total_qty,
                             COALESCE(SUM(ri.line_total),0) AS total_cost,
                             COUNT(DISTINCT ri.request_id) AS times_requested
                      FROM items i
                      LEFT JOIN request_items ri ON ri.item_id = i.id
                      LEFT JOIN requests r ON r.id = ri.request_id
                          AND YEAR(r.created_at) = $year
                          AND r.status IN ('approved_final','prf_generated','consolidated','approved_dept')
                      GROUP BY i.id ORDER BY total_qty DESC");

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="item_summary_'.$year.'.csv"');
    $out = fopen('php://output','w');
    fputcsv($out, ['Code','Name','Category','Unit','Total Qty','Times Requested','Total Cost']);
    while ($r = $rows->fetch_assoc()) fputcsv($out, [$r['code'],$r['name'],$r['category'],$r['unit'],$r['total_qty'],$r['times_requested'],$r['total_cost']]);
    fclose($out); exit;
}
?>
<div class="srp-card">
  <div class="srp-card-h">
    <h3><i data-lucide="pie-chart" style="width:18px;height:18px;vertical-align:-3px"></i> Item Request Summary — <?= h((string) $year) ?></h3>
    <div class="d-flex gap-2">
      <form method="get" class="d-inline">
        <input type="number" name="year" value="<?= h((string) $year) ?>" class="form-control form-control-sm" style="width:100px">
      </form>
      <a class="btn btn-sm btn-outline-secondary" href="?year=<?= h((string) $year) ?>&export=csv"><i data-lucide="download" style="width:14px;height:14px"></i> CSV</a>
    </div>
  </div>
  <table class="table align-middle">
    <thead><tr><th>Code</th><th>Name</th><th>Category</th><th>Unit</th><th class="text-end">Total Qty</th><th class="text-end">Times Requested</th><th class="text-end">Total Cost</th></tr></thead>
    <tbody>
      <?php while ($r = $rows->fetch_assoc()): ?>
        <tr>
          <td><code><?= h($r['code']) ?></code></td>
          <td><?= h($r['name']) ?></td>
          <td><span class="badge bg-light text-dark border"><?= h(ucfirst($r['category'])) ?></span></td>
          <td><?= h($r['unit']) ?></td>
          <td class="text-end"><?= (int) $r['total_qty'] ?></td>
          <td class="text-end"><?= (int) $r['times_requested'] ?></td>
          <td class="text-end">₱ <?= money($r['total_cost']) ?></td>
        </tr>
      <?php endwhile; ?>
    </tbody>
  </table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
