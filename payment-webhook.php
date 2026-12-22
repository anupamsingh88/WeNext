<?php
/**
 * POST /payment/webhook (Server-to-Server PayU Webhook)
 * Verifies reverse SHA-512 hash + verify_payment API idempotently.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/payment/PayUConfig.php';
require_once __DIR__ . '/includes/payment/RateLimiter.php';
require_once __DIR__ . '/includes/payment/SeatOrderService.php';
require_once __DIR__ . '/includes/student-portal.php';

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);
    exit;
}

if (!ensureEnrollmentCodeSchema($conn) || !ensurePaymentSchema($conn) || !ensureStudentPortalSchema($conn)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Database unavailable.']);
    exit;
}

$ip = RateLimiter::clientIp();
$rate = RateLimiter::checkAndIncrement($conn, 'payment-webhook', $ip, 60, 60);
if (!$rate['allowed']) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'message' => 'Rate limit exceeded.']);
    exit;
}

$payload = $_POST;
if ($payload === []) {
    $raw = file_get_contents('php://input');
    if (is_string($raw) && $raw !== '') {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $payload = $json;
        } else {
            parse_str($raw, $parsed);
            if (is_array($parsed)) {
                $payload = $parsed;
            }
        }
    }
}

$rawRef = trim((string) ($payload['order_txnid'] ?? ($payload['invoiceNumber'] ?? ($payload['txnid'] ?? ($payload['merchantTransactionId'] ?? '')))));
$resolvedFee = $rawRef !== '' ? studentResolveFeeTxnId($conn, $rawRef) : '';
if ($resolvedFee !== '' && stripos($resolvedFee, 'WKTFEE') === 0) {
    $result = studentHandleFeeGatewayCallback($conn, $resolvedFee, $payload);
    $result['txnid'] = $resolvedFee;
} else {
    $result = SeatOrderService::handleGatewayResult($conn, $payload, 'webhook', $ip);
}
$conn->close();

if (($result['status'] ?? '') === 'invalid_signature' || ($result['status'] ?? '') === 'invalid') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'status' => $result['status'], 'message' => $result['message']]);
    exit;
}

http_response_code(200);
echo json_encode([
    'ok'         => true,
    'status'     => $result['status'] ?? 'processed',
    'txnid'      => $result['txnid'] ?? '',
    'idempotent' => !empty($result['idempotent']),
]);
