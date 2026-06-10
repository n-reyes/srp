<?php
/**
 * PRF Portal integration stub.
 *
 * On final approval, this function builds a payload describing the consolidated
 * request and POSTs it to the configured PRF Portal endpoint. If the endpoint is
 * unreachable, the call is still logged and marked pending — the consolidation is
 * tagged 'prf_generated' with a locally-generated reference so the workflow can continue.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/mailer.php';

function srp_generate_prf(mysqli $conn, int $consolidationId): array {
    $cStmt = $conn->prepare("SELECT * FROM consolidations WHERE id=?");
    $cStmt->bind_param('i', $consolidationId);
    $cStmt->execute();
    $c = $cStmt->get_result()->fetch_assoc();
    if (!$c) return ['ok' => false, 'error' => 'Consolidation not found'];

    $items = $conn->prepare("SELECT ci.*, i.code, i.name, i.unit FROM consolidation_items ci JOIN items i ON i.id=ci.item_id WHERE ci.consolidation_id=?");
    $items->bind_param('i', $consolidationId);
    $items->execute();
    $lines = $items->get_result()->fetch_all(MYSQLI_ASSOC);

    $prfRef = 'PRF-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

    $payload = [
        'source'        => 'SRP',
        'consolidation' => $c['reference_no'],
        'cycle_period'  => $c['cycle_period'],
        'cycle_type'    => $c['cycle_type'],
        'total'         => (float) $c['total_estimated_cost'],
        'items'         => array_map(function($l) {
            return [
                'code'      => $l['code'],
                'name'      => $l['name'],
                'unit'      => $l['unit'],
                'quantity'  => (int) $l['total_quantity'],
                'unit_price'=> (float) $l['unit_price'],
                'line_total'=> (float) $l['line_total'],
            ];
        }, $lines),
        'reference'     => $prfRef,
        'generated_at'  => date('c'),
    ];

    $endpoint = srp_get_setting($conn, 'prf_portal_endpoint', '');
    $status   = 'pending';
    $response = '';

    if ($endpoint && filter_var($endpoint, FILTER_VALIDATE_URL)) {
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        ]);
        $response = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($response !== false && $code >= 200 && $code < 300) {
            $status = 'success';
        } else {
            $status = 'failed';
            $response = ($response ?: 'no response') . ' | curl_err=' . $err . ' | http=' . $code;
        }
    } else {
        $status = 'pending';
        $response = 'No PRF endpoint configured — payload stored locally as stub.';
    }

    // Persist PRF log + mark consolidation
    $payloadJson = json_encode($payload);
    $log = $conn->prepare("INSERT INTO prf_log (consolidation_id, prf_reference, payload, response, status) VALUES (?,?,?,?,?)");
    $log->bind_param('issss', $consolidationId, $prfRef, $payloadJson, $response, $status);
    $log->execute();

    $upd = $conn->prepare("UPDATE consolidations SET status='prf_generated', prf_reference=?, prf_generated_at=NOW() WHERE id=?");
    $upd->bind_param('si', $prfRef, $consolidationId);
    $upd->execute();

    // Mark all source request lines as prf_generated
    $conn->query("UPDATE requests r
                  JOIN consolidation_items ci ON FIND_IN_SET(r.id, ci.source_request_ids)
                  SET r.status='prf_generated'
                  WHERE ci.consolidation_id=$consolidationId AND r.status='approved_final'");

    srp_audit($conn, $_SESSION['user']['id'] ?? null, 'prf_generated','consolidation',$consolidationId,null,
              ['prf_reference'=>$prfRef,'status'=>$status]);

    return ['ok' => $status !== 'failed', 'reference' => $prfRef, 'status' => $status, 'error' => $status === 'failed' ? $response : null];
}
