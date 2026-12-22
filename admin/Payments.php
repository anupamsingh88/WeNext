<?php
session_start();

/* ===== PAYMENTS.PHP (ADMIN) ===== */
if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login');
    exit;
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/payment/SeatOrderService.php';
require_once __DIR__ . '/../includes/payment/RateLimiter.php';
require_once __DIR__ . '/../includes/student-portal.php';

if (!ensureEnrollmentCodeSchema($conn) || !ensurePaymentSchema($conn) || !ensureStudentPortalSchema($conn)) {
    http_response_code(500);
    exit('Payment records are unavailable.');
}

SeatOrderService::expireStaleOrders($conn, 'admin');

$pageFile = 'payments';
$activeNav = 'payments';
$brandConfig = require __DIR__ . '/../config.php';
$activeBrand = loadBrandLogo($conn ?? null, $brandConfig);
$logo = '../' . $activeBrand['logo_src'];
$brandConfig['logo_alt'] = $activeBrand['logo_alt'];

if (empty($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(24));
}
$adminCsrf = (string) $_SESSION['admin_csrf_token'];
$refundNotice = '';
$refundError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string) ($_POST['csrf_token'] ?? '');
    $postAction = (string) ($_POST['action'] ?? '');
    if (!hash_equals($adminCsrf, $postedCsrf)) {
        $refundError = 'Invalid security token. Please refresh and try again.';
    } elseif ($postAction === 'refund_order') {
        $refundTxn = trim((string) ($_POST['txnid'] ?? ''));
        if ($refundTxn !== '') {
            $resRefund = SeatOrderService::adminRefundOrder(
                $conn,
                $refundTxn,
                (string) ($_SESSION['admin_username'] ?? 'admin'),
                RateLimiter::clientIp()
            );
            if ($resRefund['ok']) {
                $refundNotice = $resRefund['message'];
            } else {
                $refundError = $resRefund['message'];
            }
        }
    } elseif ($postAction === 'save_seat_pricing') {
        $p3000 = round((float) ($_POST['seat_lock_3000'] ?? 500), 2);
        $p5000 = round((float) ($_POST['seat_lock_5000'] ?? 500), 2);
        if ($p3000 < 1 || $p5000 < 1) {
            $refundError = 'Seat-lock amount must be at least ₹1.';
        } else {
            saveSiteSetting($conn, 'payment_pricing', [
                'seat_lock_3000' => $p3000,
                'seat_lock_5000' => $p5000,
            ]);
            $refundNotice = 'Seat-lock pricing updated live: ₹3,000 Plan = ₹' . number_format($p3000, $p3000 == floor($p3000) ? 0 : 2)
                . ', ₹5,000 Plan = ₹' . number_format($p5000, $p5000 == floor($p5000) ? 0 : 2) . '.';
        }
    } elseif ($postAction === 'preset_seat_pricing_1') {
        saveSiteSetting($conn, 'payment_pricing', ['seat_lock_3000' => 1.00, 'seat_lock_5000' => 1.00]);
        $refundNotice = 'Test mode enabled: both plans set to ₹1 seat lock.';
    } elseif ($postAction === 'preset_seat_pricing_500') {
        saveSiteSetting($conn, 'payment_pricing', ['seat_lock_3000' => 500.00, 'seat_lock_5000' => 500.00]);
        $refundNotice = 'Seat-lock pricing reset to ₹500 for both plans.';
    }
}
$currentPricing = loadPaymentPricing($conn);

$statusLabels = [
    'all' => 'All payments',
    'paid' => 'Paid',
    'pending' => 'Pending',
    'failed_expired' => 'Failed / expired',
    'refunded' => 'Refunded / flagged',
];
$typeLabels = ['all' => 'All payment types', 'seat_lock' => 'Seat locks', 'monthly_fee' => 'Monthly / advance fees'];
$filterStatus = trim((string) ($_GET['status'] ?? 'all'));
$filterType = trim((string) ($_GET['type'] ?? 'all'));
$search = trim((string) ($_GET['search'] ?? ''));
$filterStatus = isset($statusLabels[$filterStatus]) ? $filterStatus : 'all';
$filterType = isset($typeLabels[$filterType]) ? $filterType : 'all';
$hasFilters = $filterStatus !== 'all' || $filterType !== 'all' || $search !== '';

$allRows = [];
$counts = array_fill_keys(array_keys($statusLabels), 0);
$totalCollected = 0.0;

$hasTable = static function (mysqli $c, string $tbl): bool {
    $r = $c->query("SHOW TABLES LIKE '" . $c->real_escape_string($tbl) . "'");
    return $r && $r->num_rows > 0;
};
$hasCol = static function (mysqli $c, string $tbl, string $col): bool {
    $r = $c->query("SHOW COLUMNS FROM `{$tbl}` LIKE '" . $c->real_escape_string($col) . "'");
    return $r && $r->num_rows > 0;
};

$hasCourseFees = $hasTable($conn, 'course_fees') && $hasCol($conn, 'enrollments', 'fee_id');
$hasPlanTierCol = $hasCol($conn, 'enrollments', 'plan_tier');
$hasPlanCodeCol = $hasCol($conn, 'enrollments', 'plan_code');
$hasProProfiles = $hasTable($conn, 'student_pro_profiles');
$hasPaymentsTbl = $hasTable($conn, 'payments');
$hasFeePayTbl = $hasTable($conn, 'student_fee_payments');

$hasDeletedAtCol = $hasCol($conn, 'enrollments', 'deleted_at');
$deletedAtExpr = $hasDeletedAtCol ? 'e.deleted_at' : 'NULL';

$planTierExpr = $hasPlanTierCol ? 'e.plan_tier' : "'Training Plan'";
$planCodeExpr = $hasPlanCodeCol ? "COALESCE(e.plan_code, '')" : "''";

$feeJoin = $hasCourseFees ? 'LEFT JOIN course_fees cf ON cf.id = e.fee_id' : '';
$feeSelect = $hasCourseFees
    ? "COALESCE(cf.display_name, {$planTierExpr}) AS plan_tier, CASE WHEN cf.plan_type = 'pro' THEN '5000' WHEN cf.plan_type = 'basic' THEN '3000' ELSE {$planCodeExpr} END AS plan_code"
    : "{$planTierExpr} AS plan_tier, {$planCodeExpr} AS plan_code";

$courseJoin = "LEFT JOIN courses c ON CAST(c.id AS CHAR) = CAST(e.course AS CHAR) OR c.title = CAST(e.course AS CHAR)";

$proJoin = '';
$proSelect = '0 AS extra_paid_inr';

$seenSeatOrderIds = [];
$seenPaidEnrollmentIds = [];

if ($hasTable($conn, 'seat_orders')) {
    $sql = "SELECT o.id, o.enrollment_id, o.txnid, o.payu_mihpayid, o.amount_inr, o.gateway_mode, o.status,
                   o.needs_manual_refund, o.refund_id, o.failure_reason, o.created_at, o.paid_at,
                   e.enrollment_code, e.total_fee_inr, {$deletedAtExpr} AS student_deleted_at,
                   {$feeSelect},
                   e.full_name AS student_name,
                   e.email AS student_email,
                   e.phone AS student_phone,
                   COALESCE(c.title, CAST(e.course AS CHAR)) AS student_course,
                   {$proSelect},
                   'seat_lock' AS pay_kind,
                   0 AS month_no
            FROM seat_orders o
            LEFT JOIN enrollments e ON e.id = o.enrollment_id
            {$courseJoin}
            {$feeJoin}
            {$proJoin}
            ORDER BY o.id DESC
            LIMIT 200";
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $allRows[] = $row;
            $seenSeatOrderIds[(int) $row['id']] = true;
            if (!empty($row['enrollment_id']) && ($row['status'] ?? '') === 'paid') {
                $seenPaidEnrollmentIds[(int) $row['enrollment_id']] = true;
            }
        }
    } else {
        error_log('Payments seat_orders query failed: ' . $conn->error);
    }
}

if ($hasPaymentsTbl) {
    $paySql = "SELECT pm.id, pm.enrollment_id, pm.seat_order_id,
                      COALESCE(NULLIF(pm.txnid, ''), pm.receipt_no, CONCAT('PAY-', pm.id)) AS txnid,
                      COALESCE(pm.gateway_txn_id, '') AS payu_mihpayid,
                      pm.amount_inr, pm.payment_mode AS gateway_mode, pm.status,
                      0 AS needs_manual_refund, NULL AS refund_id, pm.notes AS failure_reason,
                      pm.created_at, pm.paid_at,
                      e.enrollment_code, e.total_fee_inr, {$deletedAtExpr} AS student_deleted_at,
                      {$feeSelect},
                      e.full_name AS student_name,
                      e.email AS student_email,
                      e.phone AS student_phone,
                      COALESCE(c.title, CAST(e.course AS CHAR)) AS student_course,
                      {$proSelect},
                      CASE WHEN pm.payment_type IN ('monthly_fee', 'remaining_fee', 'full_fee') THEN 'monthly_fee' ELSE 'seat_lock' END AS pay_kind,
                      0 AS month_no
               FROM payments pm
               INNER JOIN enrollments e ON e.id = pm.enrollment_id
               {$courseJoin}
               {$feeJoin}
               {$proJoin}
               ORDER BY pm.id DESC
               LIMIT 200";
    $payRes = $conn->query($paySql);
    if ($payRes) {
        while ($row = $payRes->fetch_assoc()) {
            $soId = (int) ($row['seat_order_id'] ?? 0);
            if ($soId > 0 && isset($seenSeatOrderIds[$soId])) {
                continue;
            }
            $allRows[] = $row;
            if (!empty($row['enrollment_id']) && ($row['status'] ?? '') === 'paid' && $row['pay_kind'] === 'seat_lock') {
                $seenPaidEnrollmentIds[(int) $row['enrollment_id']] = true;
            }
        }
    } else {
        error_log('Payments table query failed: ' . $conn->error);
    }
}

if ($hasFeePayTbl) {
    $feeSql = "SELECT f.id, f.enrollment_id, f.txnid, f.payu_mihpayid, f.amount_inr, f.gateway_mode, f.status,
                      0 AS needs_manual_refund, NULL AS refund_id, NULL AS failure_reason, f.created_at, f.paid_at,
                      e.enrollment_code, e.total_fee_inr, {$deletedAtExpr} AS student_deleted_at,
                      {$feeSelect},
                      e.full_name AS student_name,
                      e.email AS student_email,
                      e.phone AS student_phone,
                      COALESCE(c.title, CAST(e.course AS CHAR)) AS student_course,
                      {$proSelect},
                      'monthly_fee' AS pay_kind,
                      f.month_no
               FROM student_fee_payments f
               INNER JOIN enrollments e ON e.id = f.enrollment_id
               {$courseJoin}
               {$feeJoin}
               {$proJoin}
               ORDER BY f.id DESC
               LIMIT 200";
    $feeRes = $conn->query($feeSql);
    if ($feeRes) {
        while ($row = $feeRes->fetch_assoc()) {
            $allRows[] = $row;
        }
    } else {
        error_log('Payments student_fee_payments query failed: ' . $conn->error);
    }
}

// Fallback: Include confirmed seat-locked enrollments whose ₹500 is stored on enrollments without a seat_orders/payments row
$enrSql = "SELECT e.id AS enrollment_id, e.enrollment_code, e.seat_lock_amount AS amount_inr, e.total_fee_inr, {$deletedAtExpr} AS student_deleted_at,
                  e.created_at, e.created_at AS paid_at,
                  {$feeSelect},
                  e.full_name AS student_name,
                  e.email AS student_email,
                  e.phone AS student_phone,
                  COALESCE(c.title, CAST(e.course AS CHAR)) AS student_course,
                  {$proSelect}
           FROM enrollments e
           {$courseJoin}
           {$feeJoin}
           {$proJoin}
           WHERE e.booking_type = 'seat_lock' AND e.seat_lock_amount > 0
           ORDER BY e.id DESC
           LIMIT 200";
$enrRes = $conn->query($enrSql);
if ($enrRes) {
    while ($er = $enrRes->fetch_assoc()) {
        $eid = (int) $er['enrollment_id'];
        if (isset($seenPaidEnrollmentIds[$eid])) {
            continue;
        }
        $er['id'] = $eid;
        $er['txnid'] = ($er['enrollment_code'] ?: 'ENR-' . $eid);
        $er['payu_mihpayid'] = '';
        $er['gateway_mode'] = 'seat_lock';
        $er['status'] = 'paid';
        $er['needs_manual_refund'] = 0;
        $er['refund_id'] = null;
        $er['failure_reason'] = null;
        $er['pay_kind'] = 'seat_lock';
        $er['month_no'] = 0;
        $allRows[] = $er;
    }
}

usort($allRows, static function (array $a, array $b): int {
    return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
});

$orders = [];
foreach ($allRows as $row) {
    if ($filterType === 'seat_lock' && $row['pay_kind'] !== 'seat_lock') {
        continue;
    }
    if ($filterType === 'monthly_fee' && $row['pay_kind'] !== 'monthly_fee') {
        continue;
    }

    // Keep the tab counts and collected amount scoped to the same search and type.
    if ($search !== '') {
        $haystack = implode(' ', [
            $row['txnid'], $row['payu_mihpayid'], $row['student_name'],
            $row['student_email'], $row['student_phone'], $row['enrollment_code'] ?? '',
        ]);
        if (stripos($haystack, $search) === false) {
            continue;
        }
    }

    $st = (string) $row['status'];
    $flagged = (int) $row['needs_manual_refund'] === 1;
    $matches = [
        'all' => true,
        'paid' => $st === 'paid' && !$flagged,
        'pending' => $st === 'created' || $st === 'pending',
        'failed_expired' => $st === 'failed' || $st === 'expired',
        'refunded' => $st === 'refunded' || $flagged,
    ];
    foreach ($matches as $key => $matchesTab) {
        if ($matchesTab) {
            $counts[$key]++;
        }
    }
    if ($matches['paid']) {
        $totalCollected += (float) $row['amount_inr'];
    }
    if ($matches[$filterStatus]) {
        $orders[] = $row;
    }
}
$pageSize = 25;
$resultCount = count($orders);
$lastPage = max(1, (int) ceil($resultCount / $pageSize));
$page = min($lastPage, max(1, (int) ($_GET['page'] ?? 1)));
$offset = ($page - 1) * $pageSize;
$orders = array_slice($orders, $offset, $pageSize);

$paymentsUrl = static function (string $status, int $page = 1) use ($filterType, $search): string {
    return 'payments?' . http_build_query(['status' => $status, 'type' => $filterType, 'search' => $search, 'page' => $page]);
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payments &amp; Seat Locks &mdash; WeNext Admin</title>
    <link rel="icon" type="image/webp" href="../assets/image/favicon.webp">
    <link rel="stylesheet" href="../assets/css/fonts.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <link rel="stylesheet" href="assets/admin-ui.css?v=<?= @filemtime(__DIR__ . '/assets/admin-ui.css') ?: 1 ?>">
    <link rel="stylesheet" href="assets/payments.css?v=<?= filemtime(__DIR__ . '/assets/payments.css') ?>">
</head>
<body>
    <?php require __DIR__ . '/includes/sidebar.php'; ?>

    <main class="adm-main">
        <div class="adm-container payments">
            <header class="page-head">
                <div>
                    <h1 class="page-heading">Payments &amp; seat locks</h1>
                    <p class="page-subtitle"><strong>₹<?= number_format($totalCollected, $totalCollected == floor($totalCollected) ? 0 : 2) ?></strong> collected from <?= $counts['paid'] ?> paid <?= $counts['paid'] === 1 ? 'transaction' : 'transactions' ?></p>
                </div>
                <div class="page-head-actions">
                    <a href="dashboard" class="pay-back">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
                        Dashboard
                    </a>
                    <a href="enrollments" class="btn">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="7" r="3.5"/><path d="M2 20v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2M16 4a3.5 3.5 0 0 1 0 6.5M19 14a4 4 0 0 1 3 4v2"/></svg>
                        View students
                    </a>
                </div>
            </header>

            <!-- Seat-Lock Booking Price Control (Live & Gateway Testing) -->
            <section class="panel">
                <div class="panel-head">
                    <div>
                        <h2>Seat-Lock / Enrollment Booking Price</h2>
                        <p class="panel-desc">Current live checkout price: <strong>&#8377;<?= number_format((float) $currentPricing['seat_lock_3000'], $currentPricing['seat_lock_3000'] == floor($currentPricing['seat_lock_3000']) ? 0 : 2) ?></strong> (3k Plan) &middot; <strong>&#8377;<?= number_format((float) $currentPricing['seat_lock_5000'], $currentPricing['seat_lock_5000'] == floor($currentPricing['seat_lock_5000']) ? 0 : 2) ?></strong> (5k Plan)</p>
                    </div>
                </div>
                <div class="panel-body">
                    <form method="post" style="display:flex;flex-wrap:wrap;gap:14px;align-items:flex-end;">
                        <input type="hidden" name="csrf_token" value="<?= h($adminCsrf) ?>">
                        <div class="field" style="min-width:190px;">
                            <label for="seatLock3000">&#8377;3,000 Plan Seat Lock (&#8377;)</label>
                            <input id="seatLock3000" type="number" step="0.01" min="1" name="seat_lock_3000" value="<?= h((string) $currentPricing['seat_lock_3000']) ?>" required>
                        </div>
                        <div class="field" style="min-width:190px;">
                            <label for="seatLock5000">&#8377;5,000 Plan Seat Lock (&#8377;)</label>
                            <input id="seatLock5000" type="number" step="0.01" min="1" name="seat_lock_5000" value="<?= h((string) $currentPricing['seat_lock_5000']) ?>" required>
                        </div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <button type="submit" name="action" value="save_seat_pricing" class="btn btn-primary">Save Price</button>
                            <button type="submit" name="action" value="preset_seat_pricing_1" class="btn btn-lion">Test Mode (&#8377;1)</button>
                            <button type="submit" name="action" value="preset_seat_pricing_500" class="btn">Reset &#8377;500</button>
                        </div>
                    </form>
                    <p class="help" style="margin-top:10px;">Changes apply immediately to the <code>book-seat</code> checkout page and PayU order amount—no code or <code>.env</code> edits needed.</p>
                </div>
            </section>

            <?php if ($refundNotice !== ''): ?>
                <div class="notice" role="status"><?= h($refundNotice) ?></div>
            <?php endif; ?>
            <?php if ($refundError !== ''): ?>
                <div class="error-box" role="alert"><?= h($refundError) ?></div>
            <?php endif; ?>

            <section class="panel" aria-label="Payment records">
                <nav class="pay-tabs" aria-label="Payment status">
                    <?php foreach ($statusLabels as $key => $label): ?>
                        <a href="<?= h($paymentsUrl($key)) ?>" <?= $filterStatus === $key ? 'aria-current="page"' : '' ?>>
                            <?= h($label) ?> <span><?= $counts[$key] ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <form method="get" class="pay-filters" role="search">
                    <div class="pay-search">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="7"/><path d="m16 16 5 5"/></svg>
                        <input type="search" name="search" value="<?= h($search) ?>" placeholder="Search by student or order ID"
                               aria-label="Search by name, student ID, phone, email, order ID or PayU ID">
                    </div>
                    <select name="type" aria-label="Payment type">
                        <?php foreach ($typeLabels as $key => $label): ?>
                            <option value="<?= h($key) ?>" <?= $key === $filterType ? 'selected' : '' ?>><?= h($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select class="pay-status-select" name="status" aria-label="Payment status">
                        <?php foreach ($statusLabels as $key => $label): ?>
                            <option value="<?= h($key) ?>" <?= $key === $filterStatus ? 'selected' : '' ?>><?= $key === 'all' ? 'All statuses' : h($label) ?> (<?= $counts[$key] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-primary">Search</button>
                    <?php if ($hasFilters): ?><a class="pay-reset" href="payments">Clear filters</a><?php endif; ?>
                </form>

                <?php if (!$orders): ?>
                    <div class="pay-empty">
                        <strong><?= $hasFilters ? 'No matching payments' : 'No payments yet' ?></strong>
                        <?php if ($hasFilters): ?>Try another search or clear the filters.<?php endif; ?>
                    </div>
                <?php else: ?>
                    <table class="pay-table" aria-label="Payments by student">
                        <thead>
                            <tr>
                                <th scope="col">Student</th>
                                <th scope="col">Course &amp; type</th>
                                <th scope="col">Date</th>
                                <th scope="col" class="pay-amount">Amount</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="pay-actions">Actions</th>
                            </tr>
                        </thead>
                        <?php foreach ($orders as $i => $ord):
                            $student = trim((string) $ord['student_name']) ?: 'Unknown student';
                            $type = $ord['pay_kind'] === 'seat_lock' ? 'Seat lock'
                                : ($ord['month_no'] > 0 ? 'Month ' . (int) $ord['month_no'] . ' fee' : 'Monthly / advance fee');
                            $status = (string) $ord['status'];
                            $flagged = (int) $ord['needs_manual_refund'] === 1;
                            $timestamp = strtotime((string) ($ord['paid_at'] ?: $ord['created_at']));
                            $mode = strtoupper((string) $ord['gateway_mode']);
                            $canRefund = $status === 'paid' && !empty($ord['payu_mihpayid']) && $ord['pay_kind'] === 'seat_lock';
                            $planTotal = (float) ($ord['total_fee_inr'] ?? 0);
                            if ($planTotal <= 0) {
                                $tier = str_replace(',', '', (string) ($ord['plan_tier'] ?? ''));
                                $planTotal = ($ord['plan_code'] === '5000' || str_contains($tier, '5000')) ? 5000 : 3000;
                            }
                        ?>
                            <tbody>
                                <tr class="pay-row">
                                    <td class="pay-student">
                                        <strong><?= h($student) ?></strong>
                                        <span class="pay-sub"><?= h($ord['enrollment_code'] ?: 'No student ID') ?><?= !empty($ord['student_deleted_at']) ? ' · Archived' : '' ?></span>
                                    </td>
                                    <td class="pay-course">
                                        <?= h($ord['student_course'] ?: 'Course unavailable') ?>
                                        <span class="pay-sub"><?= h($type) ?><?= $mode === 'TEST' ? ' · Test' : '' ?></span>
                                    </td>
                                    <td class="pay-date">
                                        <?= date('d M Y', $timestamp) ?>
                                        <span class="pay-sub"><?= date('g:i A', $timestamp) ?></span>
                                    </td>
                                    <td class="pay-amount">₹<?= number_format((float) $ord['amount_inr'], 2) ?></td>
                                    <td class="pay-status">
                                        <span class="pay-badge <?= h($status) ?>"><?= h(ucfirst($status)) ?></span>
                                        <?php if ($flagged): ?><strong class="pay-flag">Manual refund needed</strong><?php endif; ?>
                                    </td>
                                    <td class="pay-actions">
                                        <div>
                                            <?php if ($status === 'paid' && !$flagged): ?>
                                                <a class="pay-receipt" href="../payment/receipt?txnid=<?= urlencode((string) $ord['txnid']) ?>" target="_blank" rel="noopener">
                                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 21V3l3 2 4-2 4 2 3-2v18l-3-2-4 2-4-2-3 2Zm4-11h6m-6 4h4"/></svg>
                                                    Receipt
                                                </a>
                                            <?php endif; ?>
                                            <button type="button" class="pay-toggle" aria-controls="payment-<?= $i ?>" aria-expanded="false" aria-label="Details for <?= h($student) ?>, order <?= h($ord['txnid']) ?>">
                                                Details
                                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr class="pay-detail" id="payment-<?= $i ?>" hidden>
                                    <td colspan="6">
                                        <dl>
                                            <div><dt>Order ID</dt><dd><?= h($ord['txnid']) ?></dd></div>
                                            <div><dt>PayU ID</dt><dd><?= h($ord['payu_mihpayid'] ?: '—') ?></dd></div>
                                            <div><dt>Payment mode</dt><dd><?= h($mode ?: '—') ?></dd></div>
                                            <div><dt>Plan amount</dt><dd>₹<?= number_format($planTotal, 2) ?></dd></div>
                                            <div><dt>Email</dt><dd><?= h($ord['student_email'] ?: '—') ?></dd></div>
                                            <div><dt>Phone</dt><dd><?= h($ord['student_phone'] ?: '—') ?></dd></div>
                                            <?php if (!empty($ord['refund_id'])): ?>
                                                <div><dt>Refund reference</dt><dd><?= h($ord['refund_id']) ?></dd></div>
                                            <?php endif; ?>
                                            <?php if ($status === 'paid' && !$flagged): ?>
                                                <div class="pay-balance"><dt>Plan less this payment</dt><dd>₹<?= number_format(max(0, $planTotal - (float) $ord['amount_inr']), 2) ?></dd></div>
                                            <?php endif; ?>
                                        </dl>
                                        <?php if ($canRefund): ?>
                                            <form method="post" class="pay-refund" onsubmit="return confirm('Initiate PayU refund for ' + this.elements.txnid.value + '?');">
                                                <input type="hidden" name="csrf_token" value="<?= h($adminCsrf) ?>">
                                                <input type="hidden" name="action" value="refund_order">
                                                <input type="hidden" name="txnid" value="<?= h($ord['txnid']) ?>">
                                                <button type="submit" class="btn btn-sm btn-danger">Refund payment</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            </tbody>
                        <?php endforeach; ?>
                    </table>
                    <?php if ($lastPage > 1): ?>
                        <nav class="pay-pages" aria-label="Payment pages">
                            <span><?= $offset + 1 ?>–<?= $offset + count($orders) ?> of <?= $resultCount ?></span>
                            <?php if ($page > 1): ?><a class="btn btn-sm" href="<?= h($paymentsUrl($filterStatus, $page - 1)) ?>">Previous</a><?php endif; ?>
                            <?php if ($page < $lastPage): ?><a class="btn btn-sm" href="<?= h($paymentsUrl($filterStatus, $page + 1)) ?>">Next</a><?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>
    </main>
    <script src="assets/admin-nav.js?v=<?= @filemtime(__DIR__ . '/assets/admin-nav.js') ?: 1 ?>"></script>
    <script>
        document.querySelectorAll('.pay-filters select').forEach(function (select) {
            select.addEventListener('change', function () { select.form.requestSubmit(); });
        });
        document.querySelectorAll('.pay-toggle').forEach(function (button) {
            button.addEventListener('click', function () {
                const details = document.getElementById(button.getAttribute('aria-controls'));
                details.hidden = !details.hidden;
                button.setAttribute('aria-expanded', String(!details.hidden));
            });
        });
    </script>
</body>
</html>
