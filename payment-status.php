<?php
/**
 * GET /payment/status?txnid=...
 * Displays seat booking & payment status (with live JSON polling for pending orders).
 */
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/payment/PayUConfig.php';
require_once __DIR__ . '/includes/payment/RateLimiter.php';
require_once __DIR__ . '/includes/payment/SeatOrderService.php';

ensureEnrollmentCodeSchema($conn);
ensurePaymentSchema($conn);
SeatOrderService::expireStaleOrders($conn);

$rawTxn = trim((string) ($_GET['txnid'] ?? ($_GET['order_txnid'] ?? '')));
$txnid = $rawTxn !== '' ? SeatOrderService::resolveOrderTxnId($conn, $rawTxn) : '';
$isJson = strtolower((string) ($_GET['format'] ?? '')) === 'json';

$order = null;
$enrollmentCode = '';

if ($txnid !== '') {
    $stmt = $conn->prepare(
        'SELECT o.*,
                e.enrollment_code,
                e.full_name AS student_name,
                c.title AS student_course
         FROM seat_orders o
         LEFT JOIN enrollments e ON e.id = o.enrollment_id
         LEFT JOIN courses c ON c.id = e.course
         WHERE o.txnid = ? LIMIT 1'
    );
    if ($stmt) {
        $stmt->bind_param('s', $txnid);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    // If order is still pending/created (or recently expired), do a server-side verify_payment check
    if ($order && in_array($order['status'], ['created', 'pending', 'expired'], true) && PayUConfig::isConfigured()) {
        $ip = RateLimiter::clientIp();
        $rate = RateLimiter::checkAndIncrement($conn, 'payment-status-poll', $ip, 20, 60);
        if ($rate['allowed']) {
            $verify = PayUClient::verifyPayment($txnid);
            if ($verify['ok'] && $verify['verified_paid']) {
                SeatOrderService::handleGatewayResult($conn, [
                    'txnid'    => $txnid,
                    'status'   => 'success',
                    'mihpayid' => $verify['mihpayid'],
                ], 'status_reconcile', $ip);

                $reStmt = $conn->prepare(
                    'SELECT o.*,
                            e.enrollment_code,
                            e.full_name AS student_name,
                            c.title AS student_course
                     FROM seat_orders o
                     LEFT JOIN enrollments e ON e.id = o.enrollment_id
                     LEFT JOIN courses c ON c.id = e.course
                     WHERE o.txnid = ? LIMIT 1'
                );
                if ($reStmt) {
                    $reStmt->bind_param('s', $txnid);
                    $reStmt->execute();
                    $order = $reStmt->get_result()->fetch_assoc();
                    $reStmt->close();
                }
            }
        }
    }

    if ($order) {
        $enrollmentCode = (string) ($order['enrollment_code'] ?? '');
    }
}

if ($isJson) {
    header('Content-Type: application/json; charset=UTF-8');
    if (!$order) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'status' => 'not_found']);
        exit;
    }
    echo json_encode([
        'ok'              => $order['status'] === 'paid' && !(int) $order['needs_manual_refund'],
        'status'          => (string) $order['status'],
        'txnid'           => (string) $order['txnid'],
        'enrollment_code' => $enrollmentCode,
        'needs_manual_refund' => (int) $order['needs_manual_refund'],
        'failure_reason'  => (string) ($order['failure_reason'] ?? ''),
    ]);
    exit;
}

$cfg = require __DIR__ . '/config.php';
$activeBrand = loadBrandLogo($conn, $cfg);
$logoSrc = $activeBrand['logo_src'];
$status = (string) ($order['status'] ?? 'not_found');
$needsManualRefund = (int) ($order['needs_manual_refund'] ?? 0) === 1;
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Seat Booking Status &mdash; WeNext</title>
  <link rel="icon" type="image/webp" href="../assets/image/favicon.webp">
  <link rel="stylesheet" href="../assets/css/theme.css">
  <style>
    body {
      margin: 0;
      min-height: 100vh;
      display: grid;
      place-items: center;
      padding: 24px;
      background: var(--beige, #F0F0DC);
      color: var(--prussian, #032A42);
      font-family: var(--body, "Plus Jakarta Sans", system-ui, sans-serif);
    }
    .status-card {
      width: 100%;
      max-width: 560px;
      background: var(--white, #fff);
      border: 1px solid var(--border, #DCD8C2);
      border-radius: 22px;
      padding: 34px 30px;
      box-shadow: 0 20px 50px rgba(3, 42, 66, 0.08);
    }
    .brand-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 22px; }
    .brand-row img { height: 34px; width: auto; }
    .pill {
      display: inline-flex; align-items: center; gap: 6px;
      font-family: var(--mono, monospace); font-size: 12px; font-weight: 600;
      padding: 5px 12px; border-radius: 999px; text-transform: uppercase; letter-spacing: .04em;
    }
    .pill.paid { background: #E7F7EE; color: #166534; }
    .pill.pending, .pill.created { background: #FEF3C7; color: #92400E; }
    .pill.failed, .pill.expired, .pill.not_found { background: #FEE2E2; color: #991B1B; }
    .pill.refunded { background: #E0F2FE; color: #075985; }
    h1 { margin: 0 0 10px; font-size: 26px; line-height: 1.2; }
    p.lead { margin: 0 0 22px; color: var(--muted, #3E596B); line-height: 1.55; }
    .meta-box {
      background: var(--card, #FAF9F2);
      border: 1px solid var(--border, #DCD8C2);
      border-radius: 14px;
      padding: 16px 18px;
      margin-bottom: 22px;
      display: grid;
      gap: 10px;
      font-size: 14px;
    }
    .meta-row { display: flex; justify-content: space-between; gap: 12px; }
    .meta-row span { color: var(--muted, #3E596B); }
    .meta-row strong { color: var(--prussian, #032A42); font-family: var(--mono, monospace); word-break: break-all; text-align: right; }
    .actions { display: flex; flex-wrap: wrap; gap: 12px; }
    .btn-primary {
      background: var(--lion, #B3926F); color: #fff; border: 0; border-radius: 12px;
      padding: 12px 20px; font-weight: 600; text-decoration: none; cursor: pointer; font-size: 14px;
    }
    .btn-primary:hover { background: var(--lion-hover, #967552); }
    .btn-secondary:hover { background: var(--card, #FAF9F2); }
    .portal-banner {
      background: linear-gradient(135deg, #032A42 0%, #0A4366 100%);
      color: #FFFFFF;
      border-radius: 16px;
      padding: 20px 22px;
      margin-bottom: 18px;
      display: flex;
      flex-direction: column;
      gap: 12px;
    }
    .portal-banner-title {
      margin: 0;
      font-size: 17px;
      font-weight: 700;
      color: #FFFFFF;
    }
    .portal-banner-text {
      margin: 0;
      font-size: 13.5px;
      line-height: 1.5;
      color: rgba(255, 255, 255, 0.88);
    }
    .portal-banner-code {
      display: inline-block;
      background: rgba(255, 255, 255, 0.14);
      border: 1px solid rgba(255, 255, 255, 0.25);
      padding: 2px 9px;
      border-radius: 6px;
      font-family: var(--mono, monospace);
      font-weight: 700;
      color: #FFFFFF;
    }
    .btn-portal {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      align-self: flex-start;
      background: #FFFFFF;
      color: #032A42;
      border: 0;
      border-radius: 10px;
      padding: 10px 18px;
      font-weight: 700;
      font-size: 14px;
      text-decoration: none;
      cursor: pointer;
    }
    .btn-portal:hover { background: #F0F0DC; }
  </style>
</head>
<body>
  <main class="status-card">
    <div class="brand-row">
      <a href="../home"><img src="../<?= h($logoSrc) ?>" alt="WeNext"></a>
      <span class="pill <?= h($status) ?>"><?= h($needsManualRefund ? 'Refund Flagged' : $status) ?></span>
    </div>

    <?php if (!$order): ?>
      <h1>Order not found</h1>
      <p class="lead">We couldn't locate that payment reference. Please check your link or return to the enrollment page.</p>
    <?php elseif ($status === 'paid' && !$needsManualRefund): ?>
      <h1>Your seat is locked!</h1>
      <p class="lead">Payment verified successfully. Your seat in <strong><?= h($order['course']) ?></strong> is confirmed, and our team will reach out with batch onboarding details.</p>
    <?php elseif ($status === 'paid' && $needsManualRefund): ?>
      <h1>Seat already taken &mdash; Refund flagged</h1>
      <p class="lead">Your payment was received, but this seat was already confirmed earlier. We have flagged your transaction for an immediate manual refund.</p>
    <?php elseif ($status === 'refunded'): ?>
      <h1>Payment refunded</h1>
      <p class="lead">This seat was already confirmed before your payment settled, so we automatically initiated a refund to your original payment method.</p>
    <?php elseif ($status === 'pending' || $status === 'created'): ?>
      <h1>Payment confirmation pending</h1>
      <p class="lead">We are waiting for final confirmation from PayU / your bank. This page refreshes automatically every few seconds.</p>
    <?php elseif ($status === 'expired'): ?>
      <h1>Order expired</h1>
      <p class="lead">Your unpaid seat lock expired after <?= PayUConfig::orderExpiryMinutes() ?> minutes and the seat was released. You can start a new booking anytime.</p>
    <?php else: ?>
      <h1>Payment not completed</h1>
      <p class="lead"><?= h($order['failure_reason'] ?: 'Your payment failed or was cancelled. No seat was charged or locked.') ?></p>
    <?php endif; ?>

    <?php if ($order): ?>
      <div class="meta-box">
        <div class="meta-row"><span>Order ID</span><strong><?= h($order['txnid']) ?></strong></div>
        <?php if ($enrollmentCode !== ''): ?>
          <div class="meta-row"><span>Student ID</span><strong><?= h($enrollmentCode) ?></strong></div>
        <?php endif; ?>
        <?php if (!empty($order['payu_mihpayid'])): ?>
          <div class="meta-row"><span>Gateway Payment ID</span><strong><?= h($order['payu_mihpayid']) ?></strong></div>
        <?php endif; ?>
        <?php if (!empty($order['refund_id'])): ?>
          <div class="meta-row"><span>Refund Reference</span><strong><?= h($order['refund_id']) ?></strong></div>
        <?php endif; ?>
        <div class="meta-row"><span>Course</span><strong><?= h($order['student_course'] ?: ($order['course'] ?: 'Program')) ?></strong></div>
        <div class="meta-row"><span>Deposit Amount</span><strong>&#8377;<?= h(number_format((float) $order['amount_inr'], 2)) ?></strong></div>
      </div>
    <?php endif; ?>

    <?php if ($status === 'paid' && !$needsManualRefund): ?>
      <div class="portal-banner" role="region" aria-label="Student Portal Login">
        <h2 class="portal-banner-title">Login into your Student Portal</h2>
        <p class="portal-banner-text">
          Use your registered <strong>Email or Phone</strong> as User ID and your Student ID
          <?php if ($enrollmentCode !== ''): ?>
            <span class="portal-banner-code"><?= h($enrollmentCode) ?></span>
          <?php endif; ?>
          as your first-time password (you can change it on first login).
        </p>
        <a class="btn-portal" href="../student">Login to Student Portal</a>
      </div>
    <?php endif; ?>

    <div class="actions">
      <?php if ($status === 'paid' && !$needsManualRefund): ?>
        <a class="btn-primary" href="receipt?txnid=<?= urlencode($txnid) ?>" target="_blank" rel="noopener">Download Receipt (PDF)</a>
        <a class="btn-secondary" href="../home#enroll">Back to WeNext</a>
      <?php elseif ($status === 'pending' || $status === 'created'): ?>
        <button type="button" class="btn-primary" onclick="window.location.reload()">Verify Payment Now</button>
        <a class="btn-secondary" href="../home">Go to Home</a>
      <?php else: ?>
        <a class="btn-primary" href="../home#enroll">Try Again / Enquire</a>
        <a class="btn-secondary" href="../home">Go to Home</a>
      <?php endif; ?>
    </div>
  </main>

  <?php if ($order && in_array($status, ['pending', 'created'], true)): ?>
  <script>
    (function () {
      var polls = 0;
      var timer = setInterval(function () {
        polls++;
        if (polls > 60) { clearInterval(timer); return; }
        fetch("status?txnid=<?= urlencode($txnid) ?>&format=json", { headers: { Accept: "application/json" } })
          .then(function (r) { return r.json(); })
          .then(function (d) {
            if (d && d.status && d.status !== "pending" && d.status !== "created") {
              window.location.reload();
            }
          })
          .catch(function () {});
      }, 4000);
    })();
  </script>
  <?php endif; ?>
</body>
</html>
