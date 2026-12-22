<?php
/**
 * GET /payment/receipt?txnid=...
 * Printable receipts for confirmed seat deposits and course fee payments.
 */
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/payment/PayUConfig.php';
require_once __DIR__ . '/includes/student-portal.php';

ensureEnrollmentCodeSchema($conn);
ensurePaymentSchema($conn);
ensureStudentPortalSchema($conn);

$rawTxn = trim((string) ($_GET['txnid'] ?? ''));
$autoPrint = ($_GET['autoprint'] ?? '') === '1';
$order = null;
$isFeeReceipt = false;
$feeDetails = null;

if ($rawTxn !== '') {
    $resolvedFee = studentResolveFeeTxnId($conn, $rawTxn);
    if (stripos($resolvedFee, 'WKTFEE') === 0) {
        $fStmt = $conn->prepare(
            'SELECT f.*,
                    e.enrollment_code,
                    e.full_name,
                    e.email,
                    e.phone,
                    COALESCE(c.title, CAST(e.course AS CHAR)) AS course,
                    COALESCE(cf.display_name, \'Training Plan\') AS plan_tier
             FROM student_fee_payments f
             INNER JOIN enrollments e ON e.id = f.enrollment_id
             LEFT JOIN courses c ON c.id = e.course
             LEFT JOIN course_fees cf ON cf.id = e.fee_id
             WHERE f.txnid = ? LIMIT 1'
        );
        if ($fStmt) {
            $fStmt->bind_param('s', $resolvedFee);
            $fStmt->execute();
            $feeRow = $fStmt->get_result()->fetch_assoc();
            $fStmt->close();
            if ($feeRow && $feeRow['status'] === 'paid') {
                $isFeeReceipt = true;
                $order = $feeRow;
                $order['needs_manual_refund'] = 0;
                $bundle = studentFetchAuthenticatedProfile($conn, (int) $feeRow['enrollment_id']);
                $feeDetails = [
                    'month_no'        => (int) $feeRow['month_no'],
                    'total_paid_all'  => $bundle ? (float) $bundle['schedule']['total_paid'] : (float) $feeRow['amount_inr'],
                    'total_remaining' => $bundle ? (float) $bundle['schedule']['total_remaining'] : 0.0,
                    'total_program'   => $bundle ? (float) $bundle['schedule']['total_program'] : 0.0,
                ];
            }
        }
    }

    if (!$order) {
        $stmt = $conn->prepare(
            'SELECT o.*,
                    e.enrollment_code,
                    e.full_name,
                    e.email,
                    e.phone,
                    COALESCE(c.title, CAST(e.course AS CHAR)) AS course,
                    COALESCE(cf.display_name, \'Training Plan\') AS plan_tier,
                    p.upgrade_status,
                    p.upgrade_fee_collected_inr
             FROM seat_orders o
             LEFT JOIN enrollments e ON e.id = o.enrollment_id
             LEFT JOIN courses c ON c.id = e.course
             LEFT JOIN course_fees cf ON cf.id = e.fee_id
             LEFT JOIN student_pro_profiles p ON p.enrollment_id = e.id
             WHERE o.txnid = ? LIMIT 1'
        );
        if ($stmt) {
            $stmt->bind_param('s', $rawTxn);
            $stmt->execute();
            $order = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
    }
}

$cfg = require __DIR__ . '/config.php';
$activeBrand = loadBrandLogo($conn, $cfg);
$logoSrc = $activeBrand['logo_src'];
// The payments ledger is optional on older installations. Use its issued number
// only when it belongs to this exact seat order and gateway transaction.
$receiptNo = '';
if (!$isFeeReceipt && $order && $order['status'] === 'paid' && !(int) $order['needs_manual_refund']) {
    $ledger = $conn->query("SHOW TABLES LIKE 'payments'");
    if ($ledger && $ledger->num_rows) {
        $receiptStmt = $conn->prepare(
            "SELECT receipt_no FROM payments WHERE seat_order_id = ? AND txnid = ? AND status = 'paid' LIMIT 1"
        );
        if ($receiptStmt) {
            $receiptStmt->bind_param('is', $order['id'], $order['txnid']);
            $receiptStmt->execute();
            $receiptNo = trim((string) ($receiptStmt->get_result()->fetch_assoc()['receipt_no'] ?? ''));
            $receiptStmt->close();
        }
    }
}
$conn->close();

if (!$order || $order['status'] !== 'paid' || (int) $order['needs_manual_refund'] === 1) {
    http_response_code(404);
    exit('Receipt is only available for confirmed paid orders.');
}

$paidAt = !empty($order['paid_at']) ? strtotime((string) $order['paid_at']) : false;
$testMode = strtolower((string) $order['gateway_mode']) === 'test';
$gatewayRef = trim((string) ($order['payu_mihpayid'] ?? ''));
$amount = (float) $order['amount_inr'];
$upgrade = !$isFeeReceipt && ($order['upgrade_status'] ?? '') === 'approved'
    ? max(0, (float) ($order['upgrade_fee_collected_inr'] ?? 0)) : 0.0;
$total = $amount + $upgrade;
$description = $isFeeReceipt ? 'Tuition fee · Month ' . (int) $feeDetails['month_no'] : 'Seat booking deposit';
$contact = $cfg['contact'];
$money = static function (float $value): string {
    [$whole, $fraction] = explode('.', number_format($value, 2, '.', ''));
    return '₹' . preg_replace('/(\d)(?=(?:\d{2})*\d{3}$)/', '$1,', $whole) . '.' . $fraction;
};

// Spell out the same rounded total on hosts with the PHP internationalization extension.
$amountWords = '';
if (class_exists(NumberFormatter::class)) {
    $spell = new NumberFormatter('en_IN', NumberFormatter::SPELLOUT);
    $minorUnits = (int) round($total * 100);
    $rupees = intdiv($minorUnits, 100);
    $paise = $minorUnits % 100;
    $amountWords = ucfirst($spell->format($rupees)) . ($rupees === 1 ? ' rupee' : ' rupees');
    if ($paise) {
        $amountWords .= ' and ' . $spell->format($paise) . ($paise === 1 ? ' paisa' : ' paise');
    }
    $amountWords .= ' only';
}

header('Cache-Control: private, no-store');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>WeNext<?= $testMode ? ' TEST' : '' ?> Payment Receipt - <?= h($receiptNo ?: $order['txnid']) ?></title>
  <link rel="icon" type="image/webp" href="../assets/image/favicon.webp">
  <link rel="stylesheet" href="../assets/css/fonts.css">
  <link rel="stylesheet" href="../assets/css/payment-receipt.css?v=<?= filemtime(__DIR__ . '/assets/css/payment-receipt.css') ?>">
</head>
<body>
  <nav aria-label="Receipt actions">
    <a href="../student/dashboard">Student portal</a>
    <?php if (!$isFeeReceipt): ?>
      <a href="status?txnid=<?= urlencode((string) $order['txnid']) ?>">Payment status</a>
    <?php endif; ?>
    <button type="button" id="print">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V3h12v6M6 18H3V9h18v9h-3M6 14h12v7H6zM17 12h1"/></svg>
      Print / Save PDF
    </button>
  </nav>
  <main>
    <header>
      <img src="../<?= h($logoSrc) ?>" alt="<?= h($activeBrand['logo_alt']) ?>" loading="eager">
      <div class="title">
        <h1>Payment receipt</h1>
        <?php if ($testMode): ?>
          <strong class="test">Test payment · No funds received</strong>
        <?php else: ?>
          <strong class="paid">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg>
            Payment received
          </strong>
        <?php endif; ?>
      </div>
    </header>
    <dl class="meta">
      <div>
        <dt><?= $receiptNo !== '' ? 'Receipt number' : 'Receipt reference' ?></dt>
        <dd><?= h($receiptNo ?: $order['txnid']) ?></dd>
      </div>
      <div>
        <dt>Payment date</dt>
        <dd><?= $paidAt !== false && $paidAt > 0 ? h(date('d M Y, g:i A', $paidAt)) : 'Not recorded' ?></dd>
      </div>
    </dl>
    <div class="parties">
      <section>
        <h2>Student</h2>
        <p class="primary"><?= h($order['full_name'] ?: 'Name unavailable') ?></p>
        <?php if (!empty($order['enrollment_code'])): ?><p>Student ID &nbsp;<?= h($order['enrollment_code']) ?></p><?php endif; ?>
        <?php if (!empty($order['email'])): ?><p><?= h($order['email']) ?></p><?php endif; ?>
        <?php if (!empty($order['phone'])): ?><p><?= h($order['phone']) ?></p><?php endif; ?>
      </section>
      <section>
        <h2>Course &amp; plan</h2>
        <p class="primary"><?= h($order['course'] ?: 'Training program') ?></p>
        <?php if (!empty($order['plan_tier'])): ?><p><?= h($order['plan_tier']) ?></p><?php endif; ?>
      </section>
    </div>
    <section class="charges" aria-label="Payment breakdown">
      <table>
        <thead>
          <tr><th scope="col">Description</th><th scope="col">Amount (INR)</th></tr>
        </thead>
        <tbody>
          <tr>
            <th scope="row"><?= h($description) ?></th>
            <td><?= $money($amount) ?></td>
          </tr>
          <?php if ($upgrade > 0): ?>
            <tr><th scope="row">Pro plan upgrade <small>Recorded separately from the deposit</small></th><td><?= $money($upgrade) ?></td></tr>
          <?php endif; ?>
        </tbody>
        <tfoot>
          <tr><th scope="row"><?= $testMode ? 'Test total' : 'Total paid' ?></th><td><?= $money($total) ?></td></tr>
        </tfoot>
      </table>
      <?php if ($amountWords !== ''): ?>
        <p class="words"><?= h($amountWords) ?></p>
      <?php endif; ?>
    </section>
    <?php if ($isFeeReceipt && $feeDetails['total_program'] > 0): ?>
      <section class="balance">
        <h2>Current program balance</h2>
        <dl>
          <div><dt>Program fee</dt><dd><?= $money($feeDetails['total_program']) ?></dd></div>
          <div><dt>Paid to date</dt><dd><?= $money($feeDetails['total_paid_all']) ?></dd></div>
          <div><dt>Remaining</dt><dd><?= $money($feeDetails['total_remaining']) ?></dd></div>
        </dl>
      </section>
    <?php elseif (!$isFeeReceipt): ?>
      <p class="note">The seat deposit counts toward the first month’s training fee.</p>
    <?php endif; ?>
    <section class="references">
      <h2><?= $isFeeReceipt ? 'Transaction details' : 'Deposit transaction' ?></h2>
      <dl>
        <?php if ($receiptNo !== ''): ?>
          <div><dt>Order ID</dt><dd><?= h($order['txnid']) ?></dd></div>
        <?php endif; ?>
        <div><dt>Payment channel</dt><dd>PayU<?= $testMode ? ' (test)' : '' ?></dd></div>
        <?php if ($gatewayRef !== ''): ?>
          <div><dt>PayU reference</dt><dd><?= h($gatewayRef) ?></dd></div>
        <?php endif; ?>
      </dl>
    </section>
    <footer>
      <div class="issuer">
        <div>
          <strong>WeKnow Technologies Pvt. Ltd.</strong>
          <?php foreach ($contact['address'] as $line): ?><p><?= h($line) ?></p><?php endforeach; ?>
        </div>
        <div>
          <strong>Receipt enquiries</strong>
          <p><?= h($contact['email']) ?></p>
          <p><?= h($contact['phones'][0]['label']) ?></p>
        </div>
      </div>
      <p class="disclaimer"><?= $testMode ? 'For testing only. This document is not proof of payment.' : 'This receipt was generated electronically and does not require a signature.' ?></p>
    </footer>
  </main>
  <script>
    async function printReceipt() {
      await document.fonts.ready;
      await document.querySelector('header img').decode().catch(() => {});
      window.print();
    }
    document.getElementById('print').addEventListener('click', printReceipt);
    <?php if ($autoPrint): ?>
    window.addEventListener('load', printReceipt, { once: true });
    <?php endif; ?>
  </script>
</body>
</html>
