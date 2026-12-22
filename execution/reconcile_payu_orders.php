<?php
/**
 * CLI / Cron Reconciliation Script for PayU Seat Orders:
 * 1. Expires unpaid created/pending orders past expires_at.
 * 2. Re-queries PayU verify_payment API for pending/created orders older than 2 minutes.
 *
 * Usage: H:\php8\php.exe execution\reconcile_payu_orders.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/payment/PayUConfig.php';
require_once __DIR__ . '/../includes/payment/PayUClient.php';
require_once __DIR__ . '/../includes/payment/SeatOrderService.php';
require_once __DIR__ . '/../includes/student-portal.php';

ensureEnrollmentCodeSchema($conn);
ensurePaymentSchema($conn);
ensureStudentPortalSchema($conn);

$expiredCount = SeatOrderService::expireStaleOrders($conn, 'cron');
echo "Expired stale orders: {$expiredCount}\n";

if (!PayUConfig::isConfigured()) {
    echo "PayU credentials not configured; skipping verify_payment reconciliation.\n";
    $conn->close();
    exit(0);
}

$res = $conn->query(
    "SELECT * FROM seat_orders
     WHERE status IN ('created', 'pending', 'expired')
       AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
     ORDER BY id ASC
     LIMIT 50"
);

$checked = 0;
$confirmed = 0;
if ($res) {
    while ($order = $res->fetch_assoc()) {
        $checked++;
        $txnid = (string) $order['txnid'];
        $verify = PayUClient::verifyPayment($txnid);
        if ($verify['ok'] && $verify['verified_paid']) {
            $r = SeatOrderService::handleGatewayResult($conn, [
                'txnid'    => $txnid,
                'status'   => 'success',
                'mihpayid' => $verify['mihpayid'],
            ], 'cron_reconcile', '127.0.0.1');
            if ($r['ok']) {
                $confirmed++;
            }
        }
    }
}

echo "Checked pending orders: {$checked}, Confirmed: {$confirmed}\n";

$feeChecked = 0;
$feeConfirmed = 0;
$feeRes = $conn->query(
    "SELECT txnid FROM student_fee_payments
     WHERE status IN ('created', 'pending')
       AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
     ORDER BY id ASC
     LIMIT 50"
);
if ($feeRes) {
    while ($fRow = $feeRes->fetch_assoc()) {
        $feeChecked++;
        $fTxn = (string) $fRow['txnid'];
        $verify = PayUClient::verifyPayment($fTxn);
        if ($verify['ok'] && $verify['verified_paid']) {
            $r = studentHandleFeeGatewayCallback($conn, $fTxn, ['mihpayid' => $verify['mihpayid']]);
            if ($r['ok']) {
                $feeConfirmed++;
            }
        }
    }
}
echo "Checked pending fee payments: {$feeChecked}, Confirmed: {$feeConfirmed}\n";
$conn->close();
