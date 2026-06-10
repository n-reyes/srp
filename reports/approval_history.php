<?php
$pageTitle = 'Approval & Transaction History';
require_once __DIR__ . '/../includes/header.php';

$year = (int) ($_GET['year'] ?? date('Y'));
$rows = $conn->query("SELECT a.created_at, a.action, a.entity_type, a.entity_id,
                             u.full_name, u.email, a.previous_value, a.new_value
                      FROM audit_log a LEFT JOIN users u ON u.id = a.user_id
                      WHERE YEAR(a.created_at) = $year
                        AND a.action IN ('submit_request','resubmit_request','dept_approve','dept_return','dept_reject',
                                         'create_consolidation','submit_consolidation','approve_consolidation','return_consolidation','prf_generated')
                      ORDER BY a.created_at DESC LIMIT 500");

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="approval_history_'.$year.'.csv"');
    $out = fopen('php://output','w');
    fputcsv($out, ['When','User','Email','Action','Entity','Entity ID','Previous','New']);
    while ($r = $rows->fetch_assoc()) fputcsv($out, [$r['created_at'],$r['full_name'],$r['email'],$r['action'],$r['entity_type'],$r['entity_id'],$r['previous_value'],$r['new_value']]);
    fclose($out); exit;
}
?>
<div class="srp-card">
  <div class="srp-card-h">
    <h3><i data-lucide="clipboard-list" style="width:18px;height:18px;vertical-align:-3px"></i> Approval &amp; Transaction History — <?= h((string) $year) ?></h3>
    <div class="d-flex gap-2">
      <form method="get">
        <input type="number" name="year" value="<?= h((string) $year) ?>" class="form-control form-control-sm" style="width:100px">
      </form>
      <a class="btn btn-sm btn-outline-secondary" href="?year=<?= h((string) $year) ?>&export=csv"><i data-lucide="download" style="width:14px;height:14px"></i> CSV</a>
    </div>
  </div>
  <div class="table-responsive">
    <table class="table table-sm">
      <thead><tr><th>When</th><th>User</th><th>Action</th><th>Entity</th><th>Previous → New</th></tr></thead>
      <tbody>
        <?php while ($r = $rows->fetch_assoc()): ?>
          <tr>
            <td><small><?= h(date('M d, Y H:i', strtotime($r['created_at']))) ?></small></td>
            <td><small><?= h($r['full_name'] ?? '—') ?></small></td>
            <td><code><?= h($r['action']) ?></code></td>
            <td><?= h($r['entity_type']) ?>#<?= h((string) $r['entity_id']) ?></td>
            <td><small><?= h(($r['previous_value'] ? $r['previous_value'].' → ' : '') . ($r['new_value'] ?? '')) ?></small></td>
          </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
