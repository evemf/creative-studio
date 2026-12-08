<?php
declare(strict_types=1);
// Payment provider webhooks (sandbox). Verified by HMAC signature; idempotent on event id.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Billing.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"error":"method"}'); }
$len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($len < 2 || $len > 65536) { http_response_code(413); exit('{"error":"size"}'); }
$body = (string)file_get_contents('php://input', false, null, 0, 65536);
try {
    $result = (new Billing(db(), studio_config()))->handleWebhook($body, (string)($_SERVER['HTTP_STUDIO_SIGNATURE'] ?? ''));
    echo json_encode(['result' => $result]);
} catch (BillingError $e) {
    http_response_code(400);
    echo json_encode(['error' => 'rejected']);
} catch (Throwable $e) {
    error_log('billing webhook: '.$e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'server']);
}
