<?php
/**
 * POST /payment/create-order
 * Validates student details, enforces rate limiting, creates a seat_orders lock,
 * and returns a server-signed PayU Hosted Checkout form payload.
 */
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/EnrollmentValidator.php';
require_once __DIR__ . '/includes/payment/PayUConfig.php';
require_once __DIR__ . '/includes/payment/RateLimiter.php';
require_once __DIR__ . '/includes/payment/SeatOrderService.php';

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);
    exit;
}

if (!ensureEnrollmentCodeSchema($conn) || !ensurePaymentSchema($conn)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Payment service is temporarily unavailable.']);
    exit;
}

$ip = RateLimiter::clientIp();
$rate = RateLimiter::checkAndIncrement(
    $conn,
    'payment-create-order',
    $ip,
    PayUConfig::rateLimitMaxRequests(),
    PayUConfig::rateLimitWindowSeconds()
);
if (!$rate['allowed']) {
    header('Retry-After: ' . $rate['retry_after']);
    http_response_code(429);
    echo json_encode([
        'ok' => false,
        'message' => 'Too many payment attempts. Please wait ' . $rate['retry_after'] . ' seconds and try again.',
    ]);
    exit;
}

// Honeypot bot check
if (!empty($_POST['website'] ?? '')) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Invalid submission.']);
    exit;
}

if (!PayUConfig::isConfigured()) {
    error_log('WeNext PayU create-order blocked: ' . PayUConfig::getMissingConfigMessage());
    http_response_code(503);
    echo json_encode([
        'ok' => false,
        'message' => 'Online seat booking is not configured yet. Please use "Enquire" or contact our admissions team.',
    ]);
    exit;
}

$cfg = require __DIR__ . '/config.php';
$validation = EnrollmentValidator::validateRequest($cfg, true);
if ($validation['errors'] !== []) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'message' => implode(' ', $validation['errors']),
    ]);
    exit;
}

$result = SeatOrderService::createOrder($conn, $validation['data'], $validation['resumeUpload'], $ip);
$conn->close();

http_response_code((int) ($result['status_code'] ?? 200));
echo json_encode($result);
