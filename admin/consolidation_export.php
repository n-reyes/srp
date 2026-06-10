<?php
require_once __DIR__ . '/../includes/auth.php';
srp_require_role(['super_admin','admin_dept_head']);

$id = (int) ($_GET['id'] ?? 0);
$cStmt = $conn->prepare("SELECT * FROM consolidations WHERE id=?");
$cStmt->bind_param('i', $id);
$cStmt->execute();
$c = $cStmt->get_result()->fetch_assoc();
if (!$c) { die('Not found.'); }

$items = $conn->prepare("SELECT ci.*, i.code, i.name, i.unit FROM consolidation_items ci JOIN items i ON i.id=ci.item_id WHERE ci.consolidation_id=?");
$items->bind_param('i', $id);
$items->execute();
$rows = $items->get_result();

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="' . $c['reference_no'] . '.csv"');
$out = fopen('php://output', 'w');
fputcsv($out, ['Consolidation', $c['reference_no']]);
fputcsv($out, ['Period', $c['cycle_period']]);
fputcsv($out, ['Type', $c['cycle_type']]);
fputcsv($out, ['Total Estimated Cost', $c['total_estimated_cost']]);
fputcsv($out, []);
fputcsv($out, ['Item Code','Item Name','Unit','Total Qty','Unit Price','Line Total','Per-Department Breakdown']);
while ($r = $rows->fetch_assoc()) {
    fputcsv($out, [$r['code'], $r['name'], $r['unit'], $r['total_quantity'], $r['unit_price'], $r['line_total'], $r['department_breakdown']]);
}
fclose($out);
