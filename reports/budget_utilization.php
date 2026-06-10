<?php
$pageTitle = 'Budget Utilization';
require_once __DIR__ . '/../includes/header.php';

$year = (int) ($_GET['year'] ?? date('Y'));

$rows = $conn->query("SELECT d.name AS dept_name, d.code,
        COALESCE(SUM(CASE WHEN r.status IN ('approved_dept','consolidated') THEN r.total_estimated_cost END),0) AS pending,
        COALESCE(SUM(CASE WHEN r.status IN ('approved_final','prf_generated') THEN r.total_estimated_cost END),0) AS approved,
        COALESCE(SUM(CASE WHEN r.status IN ('rejected','returned','expired') THEN r.total_estimated_cost END),0) AS rejected,
        COALESCE(SUM(r.total_estimated_cost),0) AS total
        FROM departments d
        LEFT JOIN requests r ON r.department_id = d.id AND YEAR(r.created_at) = $year
        GROUP BY d.id ORDER BY total DESC");

$total = $conn->query("SELECT
        COALESCE(SUM(CASE WHEN status IN ('approved_dept','consolidated') THEN total_estimated_cost END),0) AS pending,
        COALESCE(SUM(CASE WHEN status IN ('approved_final','prf_generated') THEN total_estimated_cost END),0) AS approved,
        COALESCE(SUM(total_estimated_cost),0) AS grand_total
        FROM requests WHERE YEAR(created_at)=$year")->fetch_assoc();

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="budget_utilization_'.$year.'.csv"');
    $out = fopen('php://output','w');
    fputcsv($out, ['Department','Code','Pending','Approved','Rejected','Total']);
    while ($r = $rows->fetch_assoc()) fputcsv($out, [$r['dept_name'],$r['code'],$r['pending'],$r['approved'],$r['rejected'],$r['total']]);
    fclose($out); exit;
}
?>
<div class="srp-stats">
  <div class="srp-stat"><div class="srp-stat-icon amber"><i data-lucide="clock"></i></div>
    <div class="srp-stat-label">Pending Budget</div><div class="srp-stat-value">₱ <?= money($total['pending']) ?></div></div>
  <div class="srp-stat"><div class="srp-stat-icon green"><i data-lucide="check"></i></div>
    <div class="srp-stat-label">Approved Budget</div><div class="srp-stat-value">₱ <?= money($total['approved']) ?></div></div>
  <div class="srp-stat"><div class="srp-stat-icon"><i data-lucide="wallet"></i></div>
    <div class="srp-stat-label">Total <?= h((string) $year) ?></div><div class="srp-stat-value">₱ <?= money($total['grand_total']) ?></div></div>
  <div class="srp-stat"><div class="srp-stat-icon"><i data-lucide="trending-up"></i></div>
    <div class="srp-stat-label">% Approved</div><div class="srp-stat-value"><?= $total['grand_total'] > 0 ? number_format($total['approved'] / $total['grand_total'] * 100, 1) : '0' ?>%</div></div>
</div>

<div class="srp-card">
  <div class="srp-card-h">
    <h3><i data-lucide="wallet" style="width:18px;height:18px;vertical-align:-3px"></i> Budget Utilization — <?= h((string) $year) ?></h3>
    <div class="d-flex gap-2">
      <form method="get" class="d-inline">
        <input type="number" name="year" value="<?= h((string) $year) ?>" class="form-control form-control-sm" style="width:100px">
      </form>
      <a class="btn btn-sm btn-outline-secondary" href="?year=<?= h((string) $year) ?>&export=csv"><i data-lucide="download" style="width:14px;height:14px"></i> CSV</a>
    </div>
  </div>
  <table class="table align-middle">
    <thead><tr><th>Department</th><th class="text-end">Pending</th><th class="text-end">Approved</th><th class="text-end">Rejected / Expired</th><th class="text-end">Total</th></tr></thead>
    <tbody>
      <?php while ($r = $rows->fetch_assoc()): ?>
        <tr>
          <td><strong><?= h($r['dept_name']) ?></strong></td>
          <td class="text-end">₱ <?= money($r['pending']) ?></td>
          <td class="text-end">₱ <?= money($r['approved']) ?></td>
          <td class="text-end">₱ <?= money($r['rejected']) ?></td>
          <td class="text-end"><strong>₱ <?= money($r['total']) ?></strong></td>
        </tr>
      <?php endwhile; ?>
    </tbody>
  </table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
