<?php
$pageTitle = 'Monthly Comparison Report';
require_once __DIR__ . '/../includes/header.php';

$year = (int) ($_GET['year'] ?? date('Y'));

$rows = $conn->query("SELECT MONTH(r.created_at) AS m,
                             COUNT(*) AS requests,
                             COALESCE(SUM(r.total_quantity),0) AS qty,
                             COALESCE(SUM(r.total_estimated_cost),0) AS cost
                      FROM requests r
                      WHERE YEAR(r.created_at) = $year
                        AND r.status IN ('approved_dept','consolidated','approved_final','prf_generated')
                      GROUP BY m ORDER BY m");
$data = array_fill(1, 12, ['requests'=>0,'qty'=>0,'cost'=>0]);
while ($r = $rows->fetch_assoc()) $data[(int) $r['m']] = ['requests'=>(int) $r['requests'], 'qty'=>(int) $r['qty'], 'cost'=>(float) $r['cost']];

$prevYear = $year - 1;
$prevRows = $conn->query("SELECT MONTH(r.created_at) AS m, COALESCE(SUM(r.total_estimated_cost),0) AS cost
                          FROM requests r WHERE YEAR(r.created_at)=$prevYear
                          AND r.status IN ('approved_dept','consolidated','approved_final','prf_generated')
                          GROUP BY m");
$prev = array_fill(1, 12, 0);
while ($r = $prevRows->fetch_assoc()) $prev[(int) $r['m']] = (float) $r['cost'];

$labels = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
?>
<div class="srp-card mb-3">
  <div class="srp-card-h">
    <h3><i data-lucide="trending-up" style="width:18px;height:18px;vertical-align:-3px"></i> Monthly Comparison — <?= h((string) $year) ?> vs <?= h((string) $prevYear) ?></h3>
    <form method="get" class="d-inline">
      <input type="number" name="year" value="<?= h((string) $year) ?>" class="form-control form-control-sm" style="width:100px">
    </form>
  </div>
  <canvas id="chart" height="80"></canvas>
</div>

<div class="srp-card">
  <table class="table">
    <thead><tr><th>Month</th><th class="text-end">Requests</th><th class="text-end">Total Qty</th><th class="text-end"><?= h((string) $year) ?> Cost</th><th class="text-end"><?= h((string) $prevYear) ?> Cost</th><th class="text-end">Δ%</th></tr></thead>
    <tbody>
      <?php for ($i = 1; $i <= 12; $i++):
        $delta = $prev[$i] > 0 ? (($data[$i]['cost'] - $prev[$i]) / $prev[$i] * 100) : null; ?>
        <tr>
          <td><?= h($labels[$i-1]) ?></td>
          <td class="text-end"><?= (int) $data[$i]['requests'] ?></td>
          <td class="text-end"><?= (int) $data[$i]['qty'] ?></td>
          <td class="text-end">₱ <?= money($data[$i]['cost']) ?></td>
          <td class="text-end">₱ <?= money($prev[$i]) ?></td>
          <td class="text-end"><?php
            if ($delta === null) echo '<span class="text-muted">—</span>';
            else echo '<span class="' . ($delta >= 0 ? 'text-success' : 'text-danger') . '">' . ($delta >= 0 ? '+' : '') . number_format($delta, 1) . '%</span>';
          ?></td>
        </tr>
      <?php endfor; ?>
    </tbody>
  </table>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const ctx = document.getElementById('chart');
new Chart(ctx, {
  type: 'bar',
  data: {
    labels: <?= json_encode($labels) ?>,
    datasets: [
      { label: '<?= h((string) $year) ?>', data: <?= json_encode(array_values(array_column($data,'cost'))) ?>, backgroundColor: '#0d6efd' },
      { label: '<?= h((string) $prevYear) ?>', data: <?= json_encode(array_values($prev)) ?>, backgroundColor: '#94a3b8' }
    ]
  },
  options: { responsive: true, plugins: { legend: { position: 'top' } }, scales: { y: { beginAtZero: true } } }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
