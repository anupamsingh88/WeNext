<?php
/**
 * SeatOrderService: transactional seat locking, order lifecycle, idempotent
 * webhook/callback processing, conflict auto-refund, and audit logging.
 */
require_once __DIR__ . '/../EnrollmentValidator.php';
require_once __DIR__ . '/PayUConfig.php';
require_once __DIR__ . '/PayUClient.php';

final class SeatOrderService
{
    public static function computeSeatKey(string $email, string $phone, string $course): string
    {
        $normEmail  = strtolower(trim($email));
        $normPhone  = preg_replace('/[^0-9]/', '', $phone) ?? '';
        $normCourse = strtolower(trim($course));
        return hash('sha256', $normEmail . '|' . $normPhone . '|' . $normCourse);
    }

    public static function writeAuditLog(
        mysqli $conn,
        ?int $orderId,
        string $txnid,
        string $eventType,
        ?string $oldStatus,
        ?string $newStatus,
        ?string $gatewayStatus,
        array $payload,
        string $ip
    ): void {
        $summary = PayUClient::sanitizePayloadForLog($payload);
        $enrollmentId = isset($payload['enrollment_id']) && is_numeric($payload['enrollment_id']) ? (int) $payload['enrollment_id'] : null;
        $studentEmail = isset($payload['email']) ? trim((string) $payload['email']) : null;
        $studentPhone = isset($payload['phone']) ? trim((string) $payload['phone']) : null;
        $failureReason = isset($payload['reason']) ? trim((string) $payload['reason']) : (isset($payload['error']) ? trim((string) $payload['error']) : null);

        if ($orderId !== null && ($enrollmentId === null || $studentEmail === null || $failureReason === null)) {
            $ost = $conn->prepare(
                'SELECT o.enrollment_id, o.failure_reason, e.email, e.phone
                 FROM seat_orders o
                 LEFT JOIN enrollments e ON e.id = o.enrollment_id
                 WHERE o.id = ? LIMIT 1'
            );
            if ($ost) {
                $ost->bind_param('i', $orderId);
                $ost->execute();
                if ($orow = $ost->get_result()->fetch_assoc()) {
                    if ($enrollmentId === null && $orow['enrollment_id'] !== null) {
                        $enrollmentId = (int) $orow['enrollment_id'];
                    }
                    if ($studentEmail === null || $studentEmail === '') {
                        $studentEmail = $orow['email'] ?: null;
                    }
                    if ($studentPhone === null || $studentPhone === '') {
                        $studentPhone = $orow['phone'] ?: null;
                    }
                    if ($failureReason === null || $failureReason === '') {
                        $failureReason = $orow['failure_reason'] ?: null;
                    }
                }
                $ost->close();
            }
        }

        $stmt = $conn->prepare(
            'INSERT INTO payment_audit_logs
                (order_id, enrollment_id, txnid, student_email, student_phone, event_type, old_status, new_status, gateway_status, failure_reason, payload_summary, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        if (!$stmt) {
            error_log('WeNext audit log prepare failed: ' . $conn->error);
            return;
        }
        $stmt->bind_param(
            'iissssssssss',
            $orderId,
            $enrollmentId,
            $txnid,
            $studentEmail,
            $studentPhone,
            $eventType,
            $oldStatus,
            $newStatus,
            $gatewayStatus,
            $failureReason,
            $summary,
            $ip
        );
        $stmt->execute();
        $stmt->close();
    }

    /**
     * Marks any unpaid created/pending orders past expires_at as expired.
     */
    public static function expireStaleOrders(mysqli $conn, string $ip = 'system'): int
    {
        $res = $conn->query(
            "SELECT id, txnid, status FROM seat_orders
             WHERE status IN ('created', 'pending') AND expires_at < NOW()
             LIMIT 100"
        );
        if (!$res) {
            return 0;
        }

        $count = 0;
        $upd = $conn->prepare("UPDATE seat_orders SET status = 'expired' WHERE id = ? AND status IN ('created', 'pending')");
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $oldStatus = (string) $row['status'];
            if ($upd) {
                $upd->bind_param('i', $id);
                $upd->execute();
                if ($upd->affected_rows > 0) {
                    $count++;
                    self::writeAuditLog($conn, $id, (string) $row['txnid'], 'order_expired', $oldStatus, 'expired', 'expired', ['reason' => 'Unpaid order timeout'], $ip);
                }
            }
        }
        if ($upd) {
            $upd->close();
        }
        return $count;
    }

    /**
     * Atomically creates (or reuses unexpired 'created') seat order and returns PayU checkout payload.
     *
     * @return array{ok: bool, status_code: int, message: string, txnid?: string, expires_at?: string, amount_inr?: float, checkout?: array}
     */
    public static function createOrder(mysqli $conn, array $data, ?array $resumeUpload, string $ip): array
    {
        if (!PayUConfig::isConfigured()) {
            return [
                'ok' => false,
                'status_code' => 503,
                'message' => 'Online seat booking is not configured yet. Please use "Enquire" or call our admissions team.',
            ];
        }

        $seatKey = self::computeSeatKey($data['email'], $data['phone'], $data['course']);
        $lockNames = [
            'enroll-email-' . substr(hash('sha256', strtolower(trim($data['email']))), 0, 51),
            'enroll-phone-' . substr(hash('sha256', preg_replace('/[^0-9]/', '', $data['phone']) ?? ''), 0, 51),
        ];
        sort($lockNames, SORT_STRING);
        $acquiredLocks = [];
        foreach ($lockNames as $ln) {
            if (!EnrollmentValidator::acquireLock($conn, $ln, 5)) {
                foreach ($acquiredLocks as $held) {
                    EnrollmentValidator::releaseLock($conn, $held);
                }
                return [
                    'ok' => false,
                    'status_code' => 409,
                    'message' => 'Another booking request is currently in progress for this email or phone. Please wait a few seconds and try again.',
                ];
            }
            $acquiredLocks[] = $ln;
        }

        try {
            self::expireStaleOrders($conn, $ip);

            $conn->begin_transaction();

            // 1. Check all non-deleted enrollments matching this email or phone.
            //    Block ONLY if a confirmed/paid seat already exists; allow enquiry upgrade & unpaid retries.
            $dupEnroll = $conn->prepare(
                "SELECT id, enrollment_code, booking_type, status, seat_lock_amount, fee_id, resume_path
                 FROM enrollments
                 WHERE deleted_at IS NULL
                   AND (LOWER(TRIM(email)) = ?
                     OR (? <> '' AND REGEXP_REPLACE(COALESCE(phone, ''), '[^0-9]', '') = ?))
                 ORDER BY
                   CASE
                     WHEN status IN ('seat_locked', 'active', 'completed') OR (booking_type = 'seat_lock' AND seat_lock_amount > 0 AND status <> 'dropped') THEN 0
                     WHEN booking_type = 'enquiry' THEN 1
                     ELSE 2
                   END ASC,
                   id DESC
                 FOR UPDATE"
            );
            $dupEnroll->bind_param('sss', $data['email'], $data['phone'], $data['phone']);
            $dupEnroll->execute();
            $matchedEnrollments = $dupEnroll->get_result()->fetch_all(MYSQLI_ASSOC);
            $dupEnroll->close();

            $targetEnrollment = null;
            $matchedIds = [];
            foreach ($matchedEnrollments as $row) {
                $rowStatus = (string) ($row['status'] ?? '');
                $rowType   = (string) ($row['booking_type'] ?? '');
                $rowLock   = (float) ($row['seat_lock_amount'] ?? 0);
                $isConfirmedPaid = in_array($rowStatus, ['seat_locked', 'active', 'completed'], true)
                    || ($rowType === 'seat_lock' && $rowLock > 0 && $rowStatus !== 'dropped');

                if ($isConfirmedPaid) {
                    $conn->rollback();
                    $codeLabel = trim((string) ($row['enrollment_code'] ?? ''));
                    return [
                        'ok' => false,
                        'status_code' => 409,
                        'message' => 'This email or phone number already has a confirmed paid seat' . ($codeLabel !== '' ? ' (ID: ' . $codeLabel . ')' : '') . '. Please sign in to the Student Portal or contact our team for assistance.',
                    ];
                }
                $matchedIds[] = (int) $row['id'];
            }
            if ($matchedEnrollments !== []) {
                $targetEnrollment = $matchedEnrollments[0];
            }
            $targetEnrollmentId = $targetEnrollment ? (int) $targetEnrollment['id'] : 0;

            // Check active/paid orders linked to any matched unpaid enrollment OR the same seat_key
            $linkedOrders = [];
            if ($matchedIds !== []) {
                $inPlaceholders = implode(',', array_fill(0, count($matchedIds), '?'));
                $inTypes = str_repeat('i', count($matchedIds));
                $ordByEnroll = $conn->prepare(
                    "SELECT * FROM seat_orders
                     WHERE enrollment_id IN ({$inPlaceholders})
                       AND status IN ('created', 'pending', 'paid')
                     ORDER BY id DESC FOR UPDATE"
                );
                if ($ordByEnroll) {
                    $ordByEnroll->bind_param($inTypes, ...$matchedIds);
                    $ordByEnroll->execute();
                    $linkedOrders = $ordByEnroll->get_result()->fetch_all(MYSQLI_ASSOC);
                    $ordByEnroll->close();
                }
            }

            $ordCheck = $conn->prepare(
                "SELECT * FROM seat_orders
                 WHERE seat_key = ? AND status IN ('created', 'pending', 'paid')
                 ORDER BY id DESC FOR UPDATE"
            );
            $ordCheck->bind_param('s', $seatKey);
            $ordCheck->execute();
            $seatKeyOrders = $ordCheck->get_result()->fetch_all(MYSQLI_ASSOC);
            $ordCheck->close();

            $activeOrdersById = [];
            foreach (array_merge($linkedOrders, $seatKeyOrders) as $ordRow) {
                $activeOrdersById[(int) $ordRow['id']] = $ordRow;
            }
            krsort($activeOrdersById);

            $existingOrder = null;
            foreach ($activeOrdersById as $ordRow) {
                $ordStatus = (string) ($ordRow['status'] ?? '');
                if ($ordStatus === 'paid') {
                    $conn->rollback();
                    return [
                        'ok' => false,
                        'status_code' => 409,
                        'message' => 'Your seat is already locked and paid (Order: ' . $ordRow['txnid'] . '). Please sign in to the Student Portal or contact our team.',
                    ];
                }
                if ($ordStatus === 'pending') {
                    $conn->commit();
                    $statusUrl = PayUConfig::appBaseUrl() . '/payment/status?txnid=' . urlencode((string) $ordRow['txnid']);
                    if ((string) ($ordRow['seat_key'] ?? '') === $seatKey) {
                        return [
                            'ok'          => true,
                            'status_code' => 200,
                            'message'     => 'Checking your in-progress payment...',
                            'txnid'       => (string) $ordRow['txnid'],
                            'status_url'  => $statusUrl,
                        ];
                    }
                    return [
                        'ok'          => false,
                        'status_code' => 409,
                        'message'     => 'A payment is already in progress for this email or phone (Order: ' . $ordRow['txnid'] . '). Please check its status before starting a new booking.',
                        'txnid'       => (string) $ordRow['txnid'],
                        'status_url'  => $statusUrl,
                    ];
                }
                if ($existingOrder === null && $ordStatus === 'created' && (string) ($ordRow['seat_key'] ?? '') === $seatKey) {
                    $existingOrder = $ordRow;
                }
            }

            $planCode = PayUConfig::resolvePlanCode($data['plan_code'] ?? '', $data['plan_tier'] ?? '');
            if ($planCode !== '3000' && $planCode !== '5000') {
                $conn->rollback();
                return [
                    'ok' => false,
                    'status_code' => 422,
                    'message' => 'Please select either the ₹3,000 or ₹5,000 training plan to lock your seat.',
                ];
            }
            $amountInr = PayUConfig::seatLockAmountForPlan($planCode, $data['plan_tier'] ?? '');
            $canonicalPlanTier = $data['plan_tier'] !== '' ? $data['plan_tier'] : PayUConfig::canonicalPlanTierLabel($planCode);

            $resolvedOrderCourse = function_exists('resolveCourseAndFee')
                ? resolveCourseAndFee($conn, $data['course'], $planCode, $canonicalPlanTier)
                : ['course_id' => 0, 'fee_id' => null, 'fee_inr' => 0.00, 'web_stack' => $data['web_stack'] ?? null];
            $courseIdParam = $resolvedOrderCourse['course_id'] > 0 ? $resolvedOrderCourse['course_id'] : 0;
            $feeIdParam = $resolvedOrderCourse['fee_id'];
            $totalFeeInrParam = $resolvedOrderCourse['fee_inr'] > 0 ? $resolvedOrderCourse['fee_inr'] : PayUConfig::totalFeeForPlan($planCode, $canonicalPlanTier);
            $webStackParam = $data['web_stack'] !== '' ? $data['web_stack'] : $resolvedOrderCourse['web_stack'];

            $samePlan = array_key_exists('plan_code', $existingOrder ?? [])
                ? ((string) ($existingOrder['plan_code'] ?? '') === $planCode)
                : ($targetEnrollment !== null && (int) ($feeIdParam ?? 0) > 0 && (int) ($targetEnrollment['fee_id'] ?? 0) === (int) $feeIdParam);

            $resumeMatchingCreatedOrder = $existingOrder !== null
                && strtotime((string) $existingOrder['expires_at']) > time()
                && abs((float) $existingOrder['amount_inr'] - $amountInr) < 0.01
                && $samePlan;

            // Only resume directly when linked to an active non-deleted enrollment (or the same target enrollment)
            if ($resumeMatchingCreatedOrder && $targetEnrollmentId > 0 && (int) ($existingOrder['enrollment_id'] ?? 0) === $targetEnrollmentId) {
                $resumePath = EnrollmentValidator::saveResumeUpload(
                    $resumeUpload,
                    $data['full_name'],
                    $data['college'],
                    $data['course'],
                    $canonicalPlanTier,
                    (string) $existingOrder['txnid']
                );

                // Keep existing unpaid booking_type/status (so enquiries stay in Enquiries until paid)
                $updEnroll = $conn->prepare(
                    "UPDATE enrollments
                     SET total_fee_inr = ?, full_name = ?, phone = ?, email = ?, Qualification = ?, college = ?,
                         course = ?, fee_id = ?, web_stack = ?, resume_path = COALESCE(?, resume_path),
                         current_status = ?, Current_location = ?, Completion_year = ?, consent = ?
                     WHERE id = ?"
                );
                if (!$updEnroll) {
                    $conn->rollback();
                    return ['ok' => false, 'status_code' => 500, 'message' => 'Could not update enrollment record. Please try again.'];
                }
                $updEnroll->bind_param(
                    'dsssssiisssssii',
                    $totalFeeInrParam,
                    $data['full_name'],
                    $data['phone'],
                    $data['email'],
                    $data['qualification'],
                    $data['college'],
                    $courseIdParam,
                    $feeIdParam,
                    $webStackParam,
                    $resumePath,
                    $data['status'],
                    $data['location'],
                    $data['year'],
                    $data['consent'],
                    $targetEnrollmentId
                );
                if (!$updEnroll->execute()) {
                    $updEnroll->close();
                    $conn->rollback();
                    return ['ok' => false, 'status_code' => 500, 'message' => 'Could not update enrollment record. Please try again.'];
                }
                $updEnroll->close();

                if (PayUConfig::useHostedCheckout()) {
                    $resumedOrderRow = array_merge($existingOrder, [
                        'full_name'  => $data['full_name'],
                        'email'      => $data['email'],
                        'phone'      => $data['phone'],
                        'course'     => $data['course'],
                        'plan_tier'  => $canonicalPlanTier,
                        'amount_inr' => (float) $existingOrder['amount_inr'],
                    ]);
                    $conn->commit();
                    return [
                        'ok'          => true,
                        'status_code' => 200,
                        'message'     => 'Resuming your active seat lock. Redirecting to PayU...',
                        'txnid'       => (string) $existingOrder['txnid'],
                        'expires_at'  => (string) $existingOrder['expires_at'],
                        'amount_inr'  => (float) $existingOrder['amount_inr'],
                        'checkout'    => PayUClient::buildHostedCheckoutPayload($resumedOrderRow),
                        'status_url'  => PayUConfig::appBaseUrl() . '/payment/status?txnid=' . urlencode((string) $existingOrder['txnid']),
                    ];
                }
                $linkUrl = (string) ($existingOrder['payment_link_url'] ?? '');
                if ($linkUrl === '') {
                    $resumedOrderRow = array_merge($existingOrder, [
                        'full_name'  => $data['full_name'],
                        'email'      => $data['email'],
                        'phone'      => $data['phone'],
                        'course'     => $data['course'],
                        'plan_tier'  => $canonicalPlanTier,
                        'amount_inr' => (float) $existingOrder['amount_inr'],
                    ]);
                    $link = PayUClient::createPaymentLink($resumedOrderRow);
                    if (!$link['ok']) {
                        $conn->rollback();
                        return [
                            'ok' => false,
                            'status_code' => 502,
                            'message' => 'Could not create PayU payment link: ' . $link['error'],
                        ];
                    }
                    $linkUrl = $link['payment_link_url'];
                    $updLink = $conn->prepare('UPDATE seat_orders SET payment_link_id = ?, payment_link_url = ? WHERE id = ?');
                    if ($updLink) {
                        $updLink->bind_param('ssi', $link['payment_link_id'], $linkUrl, $existingOrder['id']);
                        $updLink->execute();
                        $updLink->close();
                    }
                }
                $conn->commit();
                $host = strtolower((string) parse_url(PayUConfig::appBaseUrl(), PHP_URL_HOST));
                return [
                    'ok'               => true,
                    'status_code'      => 200,
                    'message'          => 'Resuming your active seat lock.',
                    'txnid'            => (string) $existingOrder['txnid'],
                    'expires_at'       => (string) $existingOrder['expires_at'],
                    'amount_inr'       => (float) $existingOrder['amount_inr'],
                    'payment_link_url' => $linkUrl,
                    'status_url'       => PayUConfig::appBaseUrl() . '/payment/status?txnid=' . urlencode((string) $existingOrder['txnid']),
                    'is_local_host'    => ($host === 'localhost' || $host === '127.0.0.1'),
                ];
            }

            // Expire any stale/superseded 'created' orders across matched unpaid enrollments or same seat_key
            $expOld = $conn->prepare("UPDATE seat_orders SET status = 'expired', failure_reason = 'Superseded by updated course/plan selection' WHERE id = ? AND status = 'created'");
            if ($expOld) {
                foreach ($activeOrdersById as $ordRow) {
                    if ((string) ($ordRow['status'] ?? '') === 'created') {
                        $oldId = (int) $ordRow['id'];
                        $expOld->bind_param('i', $oldId);
                        $expOld->execute();
                    }
                }
                $expOld->close();
            }

            // 2. Create new order
            $txnid = 'WKTORD' . date('YmdHis') . strtoupper(bin2hex(random_bytes(3)));
            $expiryMinutes = PayUConfig::orderExpiryMinutes();
            $expiresAt = date('Y-m-d H:i:s', time() + ($expiryMinutes * 60));
            $mode = PayUConfig::mode();

            $resumePath = EnrollmentValidator::saveResumeUpload(
                $resumeUpload,
                $data['full_name'],
                $data['college'],
                $data['course'],
                $canonicalPlanTier,
                $txnid
            );

            // 1) Reuse existing unpaid enrollment (enquiry or pending_payment), or create a new pending_payment row.
            //    Enquiry rows keep booking_type='enquiry' and status='enquiry' until payment is verified.
            if ($targetEnrollmentId > 0) {
                $updEnroll = $conn->prepare(
                    "UPDATE enrollments
                     SET total_fee_inr = ?, full_name = ?, phone = ?, email = ?, Qualification = ?, college = ?,
                         course = ?, fee_id = ?, web_stack = ?, resume_path = COALESCE(?, resume_path),
                         current_status = ?, Current_location = ?, Completion_year = ?, consent = ?
                     WHERE id = ?"
                );
                if (!$updEnroll) {
                    $conn->rollback();
                    return ['ok' => false, 'status_code' => 500, 'message' => 'Could not update enrollment record. Please try again.'];
                }
                $updEnroll->bind_param(
                    'dsssssiisssssii',
                    $totalFeeInrParam,
                    $data['full_name'],
                    $data['phone'],
                    $data['email'],
                    $data['qualification'],
                    $data['college'],
                    $courseIdParam,
                    $feeIdParam,
                    $webStackParam,
                    $resumePath,
                    $data['status'],
                    $data['location'],
                    $data['year'],
                    $data['consent'],
                    $targetEnrollmentId
                );
                if (!$updEnroll->execute()) {
                    $updEnroll->close();
                    $conn->rollback();
                    return ['ok' => false, 'status_code' => 500, 'message' => 'Could not update enrollment record. Please try again.'];
                }
                $updEnroll->close();
                $newEnrollmentId = $targetEnrollmentId;
            } else {
                $insEnroll = $conn->prepare(
                    "INSERT INTO enrollments
                        (enrollment_code, booking_type, seat_lock_amount, total_fee_inr, full_name, phone, email, Qualification, college, course, fee_id, web_stack, resume_path, current_status, Current_location, Completion_year, consent, status)
                     VALUES (NULL, 'seat_lock', 0.00, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_payment')"
                );
                $insEnroll->bind_param(
                    'dsssssiisssssi',
                    $totalFeeInrParam,
                    $data['full_name'],
                    $data['phone'],
                    $data['email'],
                    $data['qualification'],
                    $data['college'],
                    $courseIdParam,
                    $feeIdParam,
                    $webStackParam,
                    $resumePath,
                    $data['status'],
                    $data['location'],
                    $data['year'],
                    $data['consent']
                );
                if (!$insEnroll->execute()) {
                    $insEnroll->close();
                    $conn->rollback();
                    return ['ok' => false, 'status_code' => 500, 'message' => 'Could not initialize enrollment record. Please try again.'];
                }
                $newEnrollmentId = (int) $insEnroll->insert_id;
                $insEnroll->close();
            }

            // 2) Create slim seat_orders row linked by enrollment_id
            $ins = $conn->prepare(
                "INSERT INTO seat_orders
                    (txnid, seat_key, enrollment_id, amount_inr, currency, gateway_mode, status, expires_at)
                 VALUES (?, ?, ?, ?, 'INR', ?, 'created', ?)"
            );
            $ins->bind_param(
                'ssidss',
                $txnid,
                $seatKey,
                $newEnrollmentId,
                $amountInr,
                $mode,
                $expiresAt
            );

            if (!$ins->execute()) {
                $ins->close();
                $conn->rollback();
                return [
                    'ok' => false,
                    'status_code' => 500,
                    'message' => 'Could not create payment order. Please try again.',
                ];
            }
            $orderId = (int) $ins->insert_id;
            $ins->close();

            $orderRow = [
                'id'         => $orderId,
                'txnid'      => $txnid,
                'full_name'  => $data['full_name'],
                'email'      => $data['email'],
                'phone'      => $data['phone'],
                'course'     => $data['course'],
                'plan_tier'  => $data['plan_tier'],
                'amount_inr' => $amountInr,
                'expires_at' => $expiresAt,
            ];

            if (PayUConfig::useHostedCheckout()) {
                self::writeAuditLog($conn, $orderId, $txnid, 'order_created', null, 'created', 'created', [
                    'course'     => $data['course'],
                    'amount_inr' => $amountInr,
                    'mode'       => $mode,
                    'flow'       => 'hosted_checkout',
                    'expires_at' => $expiresAt,
                ], $ip);

                $conn->commit();
                return [
                    'ok'          => true,
                    'status_code' => 200,
                    'message'     => 'Order created. Redirecting to PayU...',
                    'txnid'       => $txnid,
                    'expires_at'  => $expiresAt,
                    'amount_inr'  => $amountInr,
                    'checkout'    => PayUClient::buildHostedCheckoutPayload($orderRow),
                    'status_url'  => PayUConfig::appBaseUrl() . '/payment/status?txnid=' . urlencode($txnid),
                ];
            }

            $link = PayUClient::createPaymentLink($orderRow);
            if (!$link['ok']) {
                $conn->rollback();
                self::writeAuditLog($conn, null, $txnid, 'payment_link_failed', null, 'failed', 'api_error', ['error' => $link['error']], $ip);
                return [
                    'ok' => false,
                    'status_code' => 502,
                    'message' => 'Could not create PayU payment link. Please try again or use Enquire.',
                ];
            }

            $updLink = $conn->prepare('UPDATE seat_orders SET payment_link_id = ?, payment_link_url = ? WHERE id = ?');
            if ($updLink) {
                $updLink->bind_param('ssi', $link['payment_link_id'], $link['payment_link_url'], $orderId);
                $updLink->execute();
                $updLink->close();
            }

            self::writeAuditLog($conn, $orderId, $txnid, 'order_created', null, 'created', 'created', [
                'course' => $data['course'],
                'amount_inr' => $amountInr,
                'mode' => $mode,
                'expires_at' => $expiresAt,
                'payment_link_id' => $link['payment_link_id'],
            ], $ip);

            $conn->commit();
            $host = strtolower((string) parse_url(PayUConfig::appBaseUrl(), PHP_URL_HOST));

            return [
                'ok'               => true,
                'status_code'      => 200,
                'message'          => 'Payment link created. Redirecting to PayU...',
                'txnid'            => $txnid,
                'expires_at'       => $expiresAt,
                'amount_inr'       => $amountInr,
                'payment_link_url' => $link['payment_link_url'],
                'status_url'       => PayUConfig::appBaseUrl() . '/payment/status?txnid=' . urlencode($txnid),
                'is_local_host'    => ($host === 'localhost' || $host === '127.0.0.1'),
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('WeNext createOrder exception: ' . $e->getMessage());
            return [
                'ok' => false,
                'status_code' => 500,
                'message' => 'Unable to initialize payment right now. Please try again.',
            ];
        } finally {
            foreach ($acquiredLocks as $held) {
                EnrollmentValidator::releaseLock($conn, $held);
            }
        }
    }

    public static function resolveOrderTxnId(mysqli $conn, string $ref): string
    {
        $ref = trim($ref);
        if ($ref === '') {
            return '';
        }
        $stmt = $conn->prepare(
            'SELECT txnid FROM seat_orders
             WHERE txnid = ? OR payment_link_id = ? OR payu_mihpayid = ?
             ORDER BY id DESC LIMIT 1'
        );
        if (!$stmt) {
            return $ref;
        }
        $stmt->bind_param('sss', $ref, $ref, $ref);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return !empty($row['txnid']) ? (string) $row['txnid'] : $ref;
    }

    /**
     * Idempotent handler for PayU callback (surl/furl) and S2S webhook.
     *
     * @return array{ok: bool, status: string, txnid: string, message: string, enrollment_code?: string, idempotent?: bool}
     */
    public static function handleGatewayResult(mysqli $conn, array $postData, string $source, string $ip): array
    {
        $rawRef = trim((string) ($postData['order_txnid'] ?? ($postData['invoiceNumber'] ?? ($postData['txnid'] ?? ($postData['merchantTransactionId'] ?? '')))));
        $txnid = self::resolveOrderTxnId($conn, $rawRef);
        if ($txnid === '') {
            return ['ok' => false, 'status' => 'invalid', 'txnid' => '', 'message' => 'Missing transaction ID.'];
        }

        if (!PayUConfig::isConfigured() && !PayUConfig::hasKeyAndSalt()) {
            return ['ok' => false, 'status' => 'unconfigured', 'txnid' => $txnid, 'message' => 'Payment gateway is not configured.'];
        }

        // If a PayU hash is present and Key+Salt are configured, verify signature strictly
        if (!empty($postData['hash']) && PayUConfig::hasKeyAndSalt()) {
            $hashValid = PayUClient::verifyResponseHash($postData, PayUConfig::merchantKey(), PayUConfig::merchantSalt());
            if (!$hashValid) {
                self::writeAuditLog($conn, null, $txnid, $source . '_invalid_hash', null, null, (string) ($postData['status'] ?? ''), $postData, $ip);
                return ['ok' => false, 'status' => 'invalid_signature', 'txnid' => $txnid, 'message' => 'Payment signature verification failed.'];
            }
        }

        $lockName = 'order-txn-' . substr(hash('sha256', $txnid), 0, 48);
        if (!EnrollmentValidator::acquireLock($conn, $lockName, 8)) {
            return ['ok' => false, 'status' => 'busy', 'txnid' => $txnid, 'message' => 'Order is currently being processed. Please refresh in a moment.'];
        }

        try {
            $conn->begin_transaction();

            $stmt = $conn->prepare(
                'SELECT o.*,
                        e.enrollment_code, e.full_name, e.phone, e.email, e.Qualification, e.college,
                        e.course, e.fee_id, e.web_stack, e.resume_path,
                        e.current_status, e.Current_location, e.Completion_year, e.consent,
                        c.title AS course_title,
                        cf.display_name AS plan_tier, cf.fee_inr AS fee_inr
                 FROM seat_orders o
                 LEFT JOIN enrollments e ON e.id = o.enrollment_id
                 LEFT JOIN courses c ON c.id = e.course
                 LEFT JOIN course_fees cf ON cf.id = e.fee_id
                 WHERE o.txnid = ? LIMIT 1 FOR UPDATE'
            );
            $stmt->bind_param('s', $txnid);
            $stmt->execute();
            $order = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$order) {
                $conn->rollback();
                self::writeAuditLog($conn, null, $txnid, $source . '_order_not_found', null, null, (string) ($postData['status'] ?? ''), $postData, $ip);
                return ['ok' => false, 'status' => 'not_found', 'txnid' => $txnid, 'message' => 'Order not found.'];
            }

            $orderId = (int) $order['id'];
            $currentStatus = (string) $order['status'];
            $gwRawStatus = strtolower(trim((string) ($postData['status'] ?? '')));

            // Idempotency guard for terminal states
            if (in_array($currentStatus, ['paid', 'refunded'], true)) {
                self::writeAuditLog($conn, $orderId, $txnid, $source . '_duplicate_ignored', $currentStatus, $currentStatus, $gwRawStatus, $postData, $ip);
                $conn->commit();
                return [
                    'ok' => true,
                    'status' => $currentStatus,
                    'txnid' => $txnid,
                    'idempotent' => true,
                    'message' => $currentStatus === 'paid' ? 'Your seat is already confirmed.' : 'This order has been refunded.',
                ];
            }

            // Server-to-Server verification with PayU verify_payment API
            $verify = PayUClient::verifyPayment($txnid);
            self::writeAuditLog($conn, $orderId, $txnid, $source . '_verify_api', $currentStatus, null, $verify['gateway_status'], [
                'verify_ok' => $verify['ok'],
                'verified_paid' => $verify['verified_paid'],
                'mihpayid' => $verify['mihpayid'],
                'amount' => $verify['amount'],
                'error' => $verify['error'],
            ], $ip);

            $mihpayid = $verify['mihpayid'] !== '' ? $verify['mihpayid'] : trim((string) ($postData['mihpayid'] ?? ''));

            // Determine authoritative status
            if ($verify['ok'] && $verify['verified_paid']) {
                // Verify amount matches server-side order amount
                if ((float) $verify['amount'] + 0.01 < (float) $order['amount_inr']) {
                    $reason = 'Amount mismatch: paid ' . $verify['amount'] . ' expected ' . $order['amount_inr'];
                    $upd = $conn->prepare("UPDATE seat_orders SET status = 'failed', payu_mihpayid = ?, failure_reason = ? WHERE id = ?");
                    $upd->bind_param('ssi', $mihpayid, $reason, $orderId);
                    $upd->execute();
                    $upd->close();
                    self::writeAuditLog($conn, $orderId, $txnid, 'amount_mismatch', $currentStatus, 'failed', $verify['gateway_status'], ['reason' => $reason], $ip);
                    $conn->commit();
                    return ['ok' => false, 'status' => 'failed', 'txnid' => $txnid, 'message' => 'Payment amount verification failed.'];
                }

                $orderEnrollmentId = (int) ($order['enrollment_id'] ?? 0);
                // Re-check if seat was already taken by another paid enrollment while payment was in flight
                $conflictStmt = $conn->prepare(
                    "SELECT id FROM enrollments
                     WHERE id <> ?
                       AND deleted_at IS NULL
                       AND (status IN ('seat_locked', 'active', 'completed') OR (booking_type = 'seat_lock' AND seat_lock_amount > 0 AND status <> 'dropped'))
                       AND (LOWER(TRIM(email)) = ?
                        OR (? <> '' AND REGEXP_REPLACE(COALESCE(phone, ''), '[^0-9]', '') = ?))
                     LIMIT 1 FOR UPDATE"
                );
                $conflictStmt->bind_param('isss', $orderEnrollmentId, $order['email'], $order['phone'], $order['phone']);
                $conflictStmt->execute();
                $conflictEnroll = $conflictStmt->get_result()->fetch_assoc();
                $conflictStmt->close();

                if ($conflictEnroll) {
                    // Seat already taken: attempt auto-refund first, fallback to manual refund flag
                    $refund = PayUClient::refundTransaction($mihpayid, $txnid, (float) $order['amount_inr']);
                    if ($refund['ok']) {
                        $upd = $conn->prepare(
                            "UPDATE seat_orders
                             SET status = 'refunded', payu_mihpayid = ?, refund_id = ?, refunded_at = NOW(),
                                 failure_reason = 'Seat already taken; auto-refunded'
                             WHERE id = ?"
                        );
                        $upd->bind_param('ssi', $mihpayid, $refund['refund_id'], $orderId);
                        $upd->execute();
                        $upd->close();
                        self::writeAuditLog($conn, $orderId, $txnid, 'auto_refund_succeeded', $currentStatus, 'refunded', $verify['gateway_status'], $refund, $ip);
                        $conn->commit();
                        return [
                            'ok' => false,
                            'status' => 'refunded',
                            'txnid' => $txnid,
                            'message' => 'This seat was already confirmed. An automatic refund has been initiated (Ref: ' . $refund['refund_id'] . ').',
                        ];
                    }

                    $reason = 'Seat already taken; auto-refund failed: ' . $refund['message'];
                    $upd = $conn->prepare(
                        "UPDATE seat_orders
                         SET status = 'paid', payu_mihpayid = ?, paid_at = NOW(), needs_manual_refund = 1, failure_reason = ?
                         WHERE id = ?"
                    );
                    $upd->bind_param('ssi', $mihpayid, $reason, $orderId);
                    $upd->execute();
                    $upd->close();
                    self::writeAuditLog($conn, $orderId, $txnid, 'auto_refund_failed_flagged', $currentStatus, 'paid', $verify['gateway_status'], $refund, $ip);
                    $conn->commit();
                    return [
                        'ok' => false,
                        'status' => 'paid',
                        'txnid' => $txnid,
                        'message' => 'Your payment was received, but this seat was already taken. Your order has been flagged for an immediate manual refund.',
                    ];
                }

                // Confirm seat: preserve existing enquiry Student ID (if any), else assign next WKT-YYYY-NNNN
                $existingCode = trim((string) ($order['enrollment_code'] ?? ''));
                $enrollmentCode = $existingCode !== '' ? $existingCode : EnrollmentValidator::generateNextEnrollmentCode($conn);
                if ($enrollmentCode === null) {
                    $conn->rollback();
                    return ['ok' => false, 'status' => 'error', 'txnid' => $txnid, 'message' => 'Could not assign Student ID. Please contact support with Order ' . $txnid];
                }

                $seatLockAmount = (float) $order['amount_inr'];
                $totalFeeInr = (float) ($order['fee_inr'] ?? 0.00);
                $enrollmentId = (int) ($order['enrollment_id'] ?? 0);

                if ($enrollmentId > 0) {
                    $updEnroll = $conn->prepare(
                        "UPDATE enrollments
                         SET enrollment_code = ?,
                             booking_type = 'seat_lock',
                             seat_lock_amount = ?,
                             total_fee_inr = CASE WHEN ? > 0 THEN ? ELSE total_fee_inr END,
                             status = 'seat_locked'
                         WHERE id = ?"
                    );
                    $updEnroll->bind_param('sdddi', $enrollmentCode, $seatLockAmount, $totalFeeInr, $totalFeeInr, $enrollmentId);
                    if (!$updEnroll->execute()) {
                        $updEnroll->close();
                        $conn->rollback();
                        return ['ok' => false, 'status' => 'error', 'txnid' => $txnid, 'message' => 'Failed to confirm seat enrollment.'];
                    }
                    $updEnroll->close();
                } else {
                    $conn->rollback();
                    return ['ok' => false, 'status' => 'error', 'txnid' => $txnid, 'message' => 'Missing linked enrollment for order ' . $txnid];
                }

                $receiptNo = 'WKT-RCP-' . date('Y') . '-' . str_pad((string) $enrollmentId, 4, '0', STR_PAD_LEFT) . '-' . substr($txnid, -4);
                $insPay = $conn->prepare(
                    "INSERT INTO payments
                        (receipt_no, enrollment_id, seat_order_id, payment_type, payment_month, payment_mode, amount_inr, status, txnid, gateway_txn_id, notes, paid_at)
                     VALUES (?, ?, ?, 'enrollment', 'none', 'payu', ?, 'paid', ?, ?, 'Seat booking via PayU', NOW())"
                );
                if ($insPay) {
                    $insPay->bind_param('siidss', $receiptNo, $enrollmentId, $orderId, $seatLockAmount, $txnid, $mihpayid);
                    $insPay->execute();
                    $insPay->close();
                }

                $upd = $conn->prepare(
                    "UPDATE seat_orders
                     SET status = 'paid', payu_mihpayid = ?, enrollment_id = ?, paid_at = NOW(), failure_reason = NULL
                     WHERE id = ?"
                );
                $upd->bind_param('sii', $mihpayid, $enrollmentId, $orderId);
                $upd->execute();
                $upd->close();

                self::writeAuditLog($conn, $orderId, $txnid, 'seat_confirmed', $currentStatus, 'paid', $verify['gateway_status'], [
                    'enrollment_code' => $enrollmentCode,
                    'enrollment_id' => $enrollmentId,
                    'mihpayid' => $mihpayid,
                ], $ip);

                $conn->commit();

                $cfg = require __DIR__ . '/../../config.php';
                $recipient = (string) ($cfg['contact']['email'] ?? '');
                $courseLabel = trim((string) ($order['course_title'] ?? '')) !== ''
                    ? (string) $order['course_title']
                    : (string) ($order['course'] ?? '');
                $planLabel = trim((string) ($order['plan_tier'] ?? ''));
                $planFeeInr = (float) ($order['fee_inr'] ?? 0);
                if ($planLabel !== '' && $planFeeInr > 0 && strpos($planLabel, '₹') === false) {
                    $planLabel = '₹' . number_format($planFeeInr, 0) . ' · ' . $planLabel;
                }
                EnrollmentValidator::sendEnrollmentEmail($recipient, (string) $order['email'], [
                    'enrollment_code' => $enrollmentCode,
                    'full_name'       => $order['full_name'],
                    'phone'           => $order['phone'],
                    'email'           => $order['email'],
                    'qualification'   => $order['Qualification'],
                    'college'         => $order['college'],
                    'course'          => $courseLabel,
                    'plan_tier'       => $planLabel,
                    'resume_path'     => $order['resume_path'],
                    'status'          => $order['current_status'],
                    'location'        => $order['Current_location'],
                    'year'            => $order['Completion_year'],
                    'payment_summary' => 'PAID ₹' . number_format((float) $order['amount_inr'], 2) . " (Txn: {$txnid}, PayU: {$mihpayid})",
                ], 'Seat Locked (Paid): ');

                EnrollmentValidator::sendStudentConfirmationEmail([
                    'enrollment_code' => $enrollmentCode,
                    'txnid'           => $txnid,
                    'full_name'       => $order['full_name'],
                    'email'           => $order['email'],
                    'course'          => $courseLabel,
                    'plan_tier'       => $planLabel,
                    'amount_inr'      => $order['amount_inr'],
                    'base_url'        => PayUConfig::appBaseUrl(),
                ]);

                return [
                    'ok'              => true,
                    'status'          => 'paid',
                    'txnid'           => $txnid,
                    'enrollment_code' => $enrollmentCode,
                    'message'         => 'Payment verified and your seat is locked!',
                ];
            }

            // Handle pending vs failed
            $gwStatus = $verify['ok'] ? $verify['gateway_status'] : $gwRawStatus;
            $isPending = in_array($gwStatus, ['pending', 'in progress', 'initiated', 'auth'], true) || !$verify['ok'];
            $newStatus = $isPending ? 'pending' : 'failed';
            $reason = $verify['error'] !== '' ? $verify['error'] : (string) ($postData['error_Message'] ?? ($postData['field9'] ?? 'Payment not completed'));
            $reason = substr($reason, 0, 250);

            $upd = $conn->prepare('UPDATE seat_orders SET status = ?, payu_mihpayid = COALESCE(NULLIF(?, \'\'), payu_mihpayid), failure_reason = ? WHERE id = ?');
            $upd->bind_param('sssi', $newStatus, $mihpayid, $reason, $orderId);
            $upd->execute();
            $upd->close();

            self::writeAuditLog($conn, $orderId, $txnid, $source . '_' . $newStatus, $currentStatus, $newStatus, $gwStatus, $postData, $ip);
            $conn->commit();

            return [
                'ok' => false,
                'status' => $newStatus,
                'txnid' => $txnid,
                'message' => $newStatus === 'pending'
                    ? 'Payment is currently pending confirmation from your bank. We will update your seat status automatically.'
                    : 'Payment failed or was cancelled. Your seat has not been locked.',
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('WeNext handleGatewayResult error: ' . $e->getMessage());
            return ['ok' => false, 'status' => 'error', 'txnid' => $txnid, 'message' => 'Error verifying payment.'];
        } finally {
            foreach ($acquiredLocks as $held) {
                EnrollmentValidator::releaseLock($conn, $held);
            }
        }
    }

    /**
     * Admin-triggered refund for a paid order.
     *
     * @return array{ok: bool, message: string}
     */
    public static function adminRefundOrder(mysqli $conn, string $txnid, string $adminUser, string $ip): array
    {
        $stmt = $conn->prepare('SELECT * FROM seat_orders WHERE txnid = ? LIMIT 1');
        $stmt->bind_param('s', $txnid);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$order) {
            return ['ok' => false, 'message' => 'Order not found.'];
        }
        if ($order['status'] === 'refunded') {
            return ['ok' => true, 'message' => 'Order is already marked refunded.'];
        }
        if ($order['status'] !== 'paid') {
            return ['ok' => false, 'message' => 'Only paid orders can be refunded.'];
        }

        $mihpayid = (string) ($order['payu_mihpayid'] ?? '');
        $refund = PayUClient::refundTransaction($mihpayid, $txnid, (float) $order['amount_inr']);
        if (!$refund['ok']) {
            self::writeAuditLog($conn, (int) $order['id'], $txnid, 'admin_refund_failed', 'paid', 'paid', 'refund_failed', ['admin' => $adminUser, 'error' => $refund['message']], $ip);
            return ['ok' => false, 'message' => 'PayU Refund API failed: ' . $refund['message']];
        }

        $upd = $conn->prepare(
            "UPDATE seat_orders SET status = 'refunded', refund_id = ?, needs_manual_refund = 0, refunded_at = NOW() WHERE id = ?"
        );
        $upd->bind_param('si', $refund['refund_id'], $order['id']);
        $upd->execute();
        $upd->close();

        self::writeAuditLog($conn, (int) $order['id'], $txnid, 'admin_refund_succeeded', 'paid', 'refunded', 'refunded', [
            'admin' => $adminUser,
            'refund_id' => $refund['refund_id'],
        ], $ip);

        return ['ok' => true, 'message' => 'Refund initiated successfully (Ref: ' . $refund['refund_id'] . ').'];
    }
}
