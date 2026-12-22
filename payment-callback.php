<?php
/**
 * POST /payment/callback (PayU surl & furl handler)
 * Verifies reverse SHA-512 hash + verify_payment API, updates order atomically,
 * and redirects (303) to /payment/status?txnid=...
 */
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/payment/PayUConfig.php';
require_once __DIR__ . '/includes/payment/RateLimiter.php';
require_once __DIR__ . '/includes/payment/SeatOrderService.php';
require_once __DIR__ . '/includes/student-portal.php';

if (!ensureEnrollmentCodeSchema($conn) || !ensurePaymentSchema($conn) || !ensureStudentPortalSchema($conn)) {
    http_response_code(500);
    exit('Payment service is temporarily unavailable.');
}

$payload = $_POST !== [] ? $_POST : $_GET;
$rawOrderTxn = trim((string) ($_GET['order_txnid'] ?? ($payload['order_txnid'] ?? ($payload['invoiceNumber'] ?? ($payload['txnid'] ?? '')))));
$resolvedFeeTxn = $rawOrderTxn !== '' ? studentResolveFeeTxnId($conn, $rawOrderTxn) : '';

if ($resolvedFeeTxn !== '' && stripos($resolvedFeeTxn, 'WKTFEE') === 0) {
    $feeRes = studentHandleFeeGatewayCallback($conn, $resolvedFeeTxn, $payload);
    if ($feeRes['ok']) {
        $_SESSION['student_flash_ok'] = $feeRes['message'];
        $conn->close();
        header('Location: ' . PayUConfig::appBaseUrl() . '/payment/receipt?txnid=' . urlencode($resolvedFeeTxn) . '&autoprint=1', true, 303);
        exit;
    }
    $_SESSION['student_flash_err'] = $feeRes['message'];
    $conn->close();
    $dest = !empty($_SESSION['student_enrollment_id'])
        ? PayUConfig::appBaseUrl() . '/student/dashboard?fee_txnid=' . urlencode($resolvedFeeTxn)
        : PayUConfig::appBaseUrl() . '/student';
    header('Location: ' . $dest, true, 303);
    exit;
}

$txnid = $rawOrderTxn !== '' ? SeatOrderService::resolveOrderTxnId($conn, $rawOrderTxn) : '';

if ($txnid !== '') {
    $ip = RateLimiter::clientIp();
    $result = SeatOrderService::handleGatewayResult($conn, $payload + ['order_txnid' => $txnid], 'callback', $ip);
    if (!empty($result['enrollment_code'])) {
        $_SESSION['enrollment_code'] = $result['enrollment_code'];
    }
}

$conn->close();

$redirectUrl = PayUConfig::appBaseUrl() . '/payment/status';
if ($txnid !== '') {
    $redirectUrl .= '?txnid=' . urlencode($txnid);
}
header('Location: ' . $redirectUrl, true, 303);
exit;
