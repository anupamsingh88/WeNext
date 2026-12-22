<?php
/**
 * Shared soft-delete (Trash), restore, safe permanent purge, and junk cleanup helpers.
 *
 * Safety rules:
 *  - Paid financial records are never permanently deleted from the admin UI.
 *  - Courses referenced by any enrollment (active or archived) cannot be permanently deleted.
 *  - Uploaded resume files are only removed if resolved strictly inside assets/upload/student/.
 */

function cleanupTableExists(mysqli $conn, string $table): bool
{
    static $cache = [];
    if (array_key_exists($table, $cache)) {
        return $cache[$table];
    }
    $esc = $conn->real_escape_string($table);
    $res = @$conn->query("SHOW TABLES LIKE '{$esc}'");
    $cache[$table] = ($res instanceof mysqli_result && $res->num_rows > 0);
    if ($res instanceof mysqli_result) {
        $res->free();
    }
    return $cache[$table];
}

function cleanupColumnExists(mysqli $conn, string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    if (!cleanupTableExists($conn, $table)) {
        $cache[$key] = false;
        return false;
    }
    $esc = $conn->real_escape_string($column);
    $res = @$conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$esc}'");
    $cache[$key] = ($res instanceof mysqli_result && $res->num_rows > 0);
    if ($res instanceof mysqli_result) {
        $res->free();
    }
    return $cache[$key];
}

function cleanupScalarInt(mysqli $conn, string $sql, string $types = '', array $params = []): int
{
    if ($types === '') {
        $res = @$conn->query($sql);
        if (!$res instanceof mysqli_result) {
            return 0;
        }
        $row = $res->fetch_row();
        $res->free();
        return (int) ($row[0] ?? 0);
    }
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param($types, ...$params);
    $value = 0;
    if ($stmt->execute()) {
        $row = $stmt->get_result()->fetch_row();
        $value = (int) ($row[0] ?? 0);
    }
    $stmt->close();
    return $value;
}

function cleanupDeleteResumeFile(?string $relPath): bool
{
    $rel = trim((string) ($relPath ?? ''));
    if ($rel === '') {
        return true;
    }
    $root = realpath(__DIR__ . '/../../assets/upload/student');
    $target = realpath(__DIR__ . '/../../' . ltrim($rel, '/\\'));
    if ($root === false || $target === false || !is_file($target)) {
        return true;
    }
    if (strpos($target, $root . DIRECTORY_SEPARATOR) !== 0) {
        return false;
    }
    return @unlink($target);
}

/**
 * Returns true if an enrollment has any paid transaction or confirmed seat lock amount.
 */
function enrollmentHasPaidHistory(mysqli $conn, int $enrollmentId): bool
{
    if ($enrollmentId <= 0) {
        return true;
    }

    $seatLockAmt = 0.0;
    $stmt = $conn->prepare('SELECT seat_lock_amount, status FROM enrollments WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return true;
    }
    $stmt->bind_param('i', $enrollmentId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return false;
    }
    $seatLockAmt = (float) ($row['seat_lock_amount'] ?? 0);
    if ($seatLockAmt > 0 || in_array((string) ($row['status'] ?? ''), ['seat_locked', 'active', 'completed'], true)) {
        return true;
    }

    if (cleanupTableExists($conn, 'seat_orders')) {
        if (cleanupScalarInt($conn, "SELECT COUNT(*) FROM seat_orders WHERE enrollment_id = ? AND status IN ('paid', 'refunded')", 'i', [$enrollmentId]) > 0) {
            return true;
        }
        if (cleanupScalarInt($conn, 'SELECT COUNT(*) FROM seat_orders WHERE enrollment_id = ? AND needs_manual_refund = 1', 'i', [$enrollmentId]) > 0) {
            return true;
        }
    }

    if (cleanupTableExists($conn, 'payments')) {
        if (cleanupScalarInt($conn, "SELECT COUNT(*) FROM payments WHERE enrollment_id = ? AND status IN ('paid', 'refunded')", 'i', [$enrollmentId]) > 0) {
            return true;
        }
    }

    if (cleanupTableExists($conn, 'student_fee_payments')) {
        if (cleanupScalarInt($conn, "SELECT COUNT(*) FROM student_fee_payments WHERE enrollment_id = ? AND status = 'paid'", 'i', [$enrollmentId]) > 0) {
            return true;
        }
    }

    return false;
}

function canPermanentlyDeleteEnrollment(mysqli $conn, int $enrollmentId): bool
{
    if ($enrollmentId <= 0) {
        return false;
    }
    return !enrollmentHasPaidHistory($conn, $enrollmentId);
}

function canPermanentlyDeleteCourse(mysqli $conn, int $courseId): bool
{
    if ($courseId <= 0) {
        return false;
    }
    $refs = cleanupScalarInt($conn, 'SELECT COUNT(*) FROM enrollments WHERE course = ?', 'i', [$courseId]);
    return $refs === 0;
}

function getCourseEnrollmentRefCount(mysqli $conn, int $courseId): int
{
    if ($courseId <= 0) {
        return 0;
    }
    return cleanupScalarInt($conn, 'SELECT COUNT(*) FROM enrollments WHERE course = ?', 'i', [$courseId]);
}

function trashEnrollment(mysqli $conn, int $id): array
{
    if ($id <= 0) {
        return ['ok' => false, 'message' => 'Invalid student record selected.'];
    }
    $stmt = $conn->prepare('SELECT full_name, booking_type, deleted_at FROM enrollments WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'message' => 'Could not access student record.'];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return ['ok' => false, 'message' => 'Student record not found.'];
    }
    if (!empty($row['deleted_at'])) {
        return ['ok' => false, 'message' => 'That record is already in Trash.'];
    }

    $upd = $conn->prepare('UPDATE enrollments SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL');
    if (!$upd) {
        return ['ok' => false, 'message' => 'Could not move record to Trash.'];
    }
    $upd->bind_param('i', $id);
    $ok = $upd->execute() && $upd->affected_rows > 0;
    $upd->close();

    $name = trim((string) ($row['full_name'] ?? 'Record'));
    return $ok
        ? ['ok' => true, 'name' => $name, 'message' => "\"{$name}\" moved to Trash."]
        : ['ok' => false, 'message' => 'Could not move record to Trash.'];
}

function restoreEnrollment(mysqli $conn, int $id): array
{
    if ($id <= 0) {
        return ['ok' => false, 'message' => 'Invalid student record selected.'];
    }
    $stmt = $conn->prepare('SELECT full_name FROM enrollments WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'message' => 'Could not access student record.'];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return ['ok' => false, 'message' => 'Student record not found.'];
    }

    $upd = $conn->prepare('UPDATE enrollments SET deleted_at = NULL WHERE id = ? AND deleted_at IS NOT NULL');
    if (!$upd) {
        return ['ok' => false, 'message' => 'Could not restore record.'];
    }
    $upd->bind_param('i', $id);
    $ok = $upd->execute();
    $upd->close();

    $name = trim((string) ($row['full_name'] ?? 'Record'));
    return $ok
        ? ['ok' => true, 'name' => $name, 'message' => "\"{$name}\" restored."]
        : ['ok' => false, 'message' => 'Could not restore record.'];
}

/**
 * Permanently deletes an already-trashed, unpaid enrollment and its dependent unpaid child rows.
 */
function purgeEnrollment(mysqli $conn, int $id): array
{
    if ($id <= 0) {
        return ['ok' => false, 'message' => 'Invalid student record selected.'];
    }
    $stmt = $conn->prepare('SELECT full_name, resume_path, deleted_at FROM enrollments WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'message' => 'Could not access student record.'];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return ['ok' => false, 'message' => 'Record already deleted.'];
    }
    if (empty($row['deleted_at'])) {
        return ['ok' => false, 'message' => 'Move the record to Trash before permanently deleting it.'];
    }
    if (enrollmentHasPaidHistory($conn, $id)) {
        return ['ok' => false, 'message' => 'Protected record: paid or refunded students cannot be permanently deleted.'];
    }

    $name = trim((string) ($row['full_name'] ?? 'Record'));
    $resumePath = (string) ($row['resume_path'] ?? '');

    $conn->begin_transaction();
    try {
        // Delete child rows respecting ON DELETE RESTRICT foreign keys.
        $childTables = [
            'payment_audit_logs'       => 'DELETE FROM payment_audit_logs WHERE enrollment_id = ?',
            'student_fee_payments'     => "DELETE FROM student_fee_payments WHERE enrollment_id = ? AND status <> 'paid'",
            'payments'                 => "DELETE FROM payments WHERE enrollment_id = ? AND status NOT IN ('paid', 'refunded')",
            'seat_orders'              => "DELETE FROM seat_orders WHERE enrollment_id = ? AND status NOT IN ('paid', 'refunded') AND needs_manual_refund = 0",
            'student_pro_profiles'     => 'DELETE FROM student_pro_profiles WHERE enrollment_id = ?',
            'student_notifications'    => 'DELETE FROM student_notifications WHERE enrollment_id = ?',
            'student_profile_requests' => 'DELETE FROM student_profile_requests WHERE enrollment_id = ?',
        ];
        foreach ($childTables as $table => $sql) {
            if (!cleanupTableExists($conn, $table)) {
                continue;
            }
            $ds = $conn->prepare($sql);
            if ($ds) {
                $ds->bind_param('i', $id);
                if (!$ds->execute()) {
                    $err = $ds->error;
                    $ds->close();
                    throw new RuntimeException("Failed cleaning {$table}: {$err}");
                }
                $ds->close();
            }
        }

        $del = $conn->prepare('DELETE FROM enrollments WHERE id = ? AND deleted_at IS NOT NULL');
        if (!$del) {
            throw new RuntimeException('Failed preparing enrollment delete.');
        }
        $del->bind_param('i', $id);
        if (!$del->execute() || $del->affected_rows < 1) {
            $err = $del->error;
            $del->close();
            throw new RuntimeException('Failed deleting enrollment: ' . $err);
        }
        $del->close();
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('WeNext purgeEnrollment failed for #' . $id . ': ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Could not permanently delete "' . $name . '" because linked records still exist.'];
    }

    cleanupDeleteResumeFile($resumePath);
    return ['ok' => true, 'name' => $name, 'message' => "\"{$name}\" permanently deleted."];
}

function trashCourse(mysqli $conn, int $id): array
{
    if ($id <= 0) {
        return ['ok' => false, 'message' => 'Invalid course selected.'];
    }
    $stmt = $conn->prepare('SELECT title, deleted_at FROM courses WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'message' => 'Could not access course.'];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return ['ok' => false, 'message' => 'Course not found.'];
    }
    if (!empty($row['deleted_at'])) {
        return ['ok' => false, 'message' => 'That course is already in Trash.'];
    }

    $hasIsActive = cleanupColumnExists($conn, 'courses', 'is_active');
    $sql = $hasIsActive
        ? 'UPDATE courses SET deleted_at = NOW(), is_active = 0 WHERE id = ? AND deleted_at IS NULL'
        : 'UPDATE courses SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL';
    $upd = $conn->prepare($sql);
    if (!$upd) {
        return ['ok' => false, 'message' => 'Could not move course to Trash.'];
    }
    $upd->bind_param('i', $id);
    $ok = $upd->execute() && $upd->affected_rows > 0;
    $upd->close();

    $title = trim((string) ($row['title'] ?? 'Course'));
    return $ok
        ? ['ok' => true, 'name' => $title, 'message' => "\"{$title}\" moved to Trash."]
        : ['ok' => false, 'message' => 'Could not move course to Trash.'];
}

function restoreCourse(mysqli $conn, int $id): array
{
    if ($id <= 0) {
        return ['ok' => false, 'message' => 'Invalid course selected.'];
    }
    $stmt = $conn->prepare('SELECT title FROM courses WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'message' => 'Could not access course.'];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return ['ok' => false, 'message' => 'Course not found.'];
    }

    $hasIsActive = cleanupColumnExists($conn, 'courses', 'is_active');
    $sql = $hasIsActive
        ? 'UPDATE courses SET deleted_at = NULL, is_active = 1 WHERE id = ? AND deleted_at IS NOT NULL'
        : 'UPDATE courses SET deleted_at = NULL WHERE id = ? AND deleted_at IS NOT NULL';
    $upd = $conn->prepare($sql);
    if (!$upd) {
        return ['ok' => false, 'message' => 'Could not restore course.'];
    }
    $upd->bind_param('i', $id);
    $ok = $upd->execute();
    $upd->close();

    $title = trim((string) ($row['title'] ?? 'Course'));
    return $ok
        ? ['ok' => true, 'name' => $title, 'message' => "\"{$title}\" restored to live catalog."]
        : ['ok' => false, 'message' => 'Could not restore course.'];
}

/**
 * Permanently deletes a trashed course only when zero enrollments reference it.
 */
function purgeCourse(mysqli $conn, int $id): array
{
    if ($id <= 0) {
        return ['ok' => false, 'message' => 'Invalid course selected.'];
    }
    $stmt = $conn->prepare('SELECT title, deleted_at FROM courses WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'message' => 'Could not access course.'];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return ['ok' => false, 'message' => 'Course already deleted.'];
    }
    if (empty($row['deleted_at'])) {
        return ['ok' => false, 'message' => 'Move the course to Trash before permanently deleting it.'];
    }

    $title = trim((string) ($row['title'] ?? 'Course'));
    $refs = getCourseEnrollmentRefCount($conn, $id);
    if ($refs > 0) {
        return ['ok' => false, 'message' => "Protected course: {$refs} student record(s) reference \"{$title}\". Keep it archived instead."];
    }

    $conn->begin_transaction();
    try {
        if (cleanupTableExists($conn, 'course_fees')) {
            $df = $conn->prepare('DELETE FROM course_fees WHERE course_id = ?');
            if ($df) {
                $df->bind_param('i', $id);
                if (!$df->execute()) {
                    $err = $df->error;
                    $df->close();
                    throw new RuntimeException($err);
                }
                $df->close();
            }
        }
        $dc = $conn->prepare('DELETE FROM courses WHERE id = ? AND deleted_at IS NOT NULL');
        if (!$dc) {
            throw new RuntimeException('Failed preparing course delete.');
        }
        $dc->bind_param('i', $id);
        if (!$dc->execute() || $dc->affected_rows < 1) {
            $err = $dc->error;
            $dc->close();
            throw new RuntimeException($err);
        }
        $dc->close();
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('WeNext purgeCourse failed for #' . $id . ': ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Could not permanently delete "' . $title . '".'];
    }

    return ['ok' => true, 'name' => $title, 'message' => "\"{$title}\" permanently deleted."];
}

function getTrashCounts(mysqli $conn): array
{
    $enrollments = cleanupColumnExists($conn, 'enrollments', 'deleted_at')
        ? cleanupScalarInt($conn, 'SELECT COUNT(*) FROM enrollments WHERE deleted_at IS NOT NULL')
        : 0;
    $courses = cleanupColumnExists($conn, 'courses', 'deleted_at')
        ? cleanupScalarInt($conn, 'SELECT COUNT(*) FROM courses WHERE deleted_at IS NOT NULL')
        : 0;
    return [
        'enrollments' => $enrollments,
        'courses'     => $courses,
        'total'       => $enrollments + $courses,
    ];
}

/**
 * Preview counts for safe junk cleanup categories (strictly unpaid / read / expired noise).
 */
function previewJunkCounts(mysqli $conn): array
{
    $staleOrders = 0;
    if (cleanupTableExists($conn, 'seat_orders')) {
        $staleOrders = cleanupScalarInt(
            $conn,
            "SELECT COUNT(*) FROM seat_orders
             WHERE status IN ('expired', 'failed')
               AND needs_manual_refund = 0
               AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)"
        );
    }

    $stalePendingEnrollments = 0;
    if (cleanupColumnExists($conn, 'enrollments', 'status')) {
        $hasOrders = cleanupTableExists($conn, 'seat_orders');
        $hasPayments = cleanupTableExists($conn, 'payments');
        $noPaidOrders = $hasOrders
            ? "AND NOT EXISTS (SELECT 1 FROM seat_orders o WHERE o.enrollment_id = e.id AND (o.status IN ('paid','refunded') OR o.needs_manual_refund = 1))"
            : '';
        $noPaidPayments = $hasPayments
            ? "AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.enrollment_id = e.id AND p.status IN ('paid','refunded'))"
            : '';
        $stalePendingEnrollments = cleanupScalarInt(
            $conn,
            "SELECT COUNT(*) FROM enrollments e
             WHERE e.status = 'pending_payment'
               AND e.seat_lock_amount = 0
               AND e.created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)
               {$noPaidOrders}
               {$noPaidPayments}"
        );
    }

    $oldNotifications = 0;
    if (cleanupTableExists($conn, 'student_notifications')) {
        $oldNotifications = cleanupScalarInt(
            $conn,
            'SELECT COUNT(*) FROM student_notifications
             WHERE is_read = 1
               AND created_at < DATE_SUB(NOW(), INTERVAL 60 DAY)'
        );
    }

    $oldRateLimits = 0;
    if (cleanupTableExists($conn, 'rate_limits')) {
        $oldRateLimits = cleanupScalarInt(
            $conn,
            'SELECT COUNT(*) FROM rate_limits
             WHERE window_start < DATE_SUB(NOW(), INTERVAL 1 DAY)'
        );
    }

    return [
        'stale_orders'        => $staleOrders + $stalePendingEnrollments,
        'stale_orders_rows'   => $staleOrders,
        'stale_pending_enr'   => $stalePendingEnrollments,
        'old_notifications'   => $oldNotifications,
        'old_rate_limits'     => $oldRateLimits,
        'total'               => $staleOrders + $stalePendingEnrollments + $oldNotifications + $oldRateLimits,
    ];
}

function cleanJunkCategory(mysqli $conn, string $category): array
{
    if ($category === 'stale_orders') {
        $removedOrders = 0;
        $removedEnr = 0;
        $resumesToDelete = [];

        $conn->begin_transaction();
        try {
            if (cleanupTableExists($conn, 'seat_orders')) {
                if (cleanupTableExists($conn, 'payment_audit_logs')) {
                    $conn->query(
                        "UPDATE payment_audit_logs a
                         INNER JOIN seat_orders o ON o.id = a.order_id
                         SET a.order_id = NULL
                         WHERE o.status IN ('expired', 'failed')
                           AND o.needs_manual_refund = 0
                           AND o.created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)"
                    );
                }
                if (cleanupTableExists($conn, 'payments')) {
                    $conn->query(
                        "DELETE p FROM payments p
                         INNER JOIN seat_orders o ON o.id = p.seat_order_id
                         WHERE o.status IN ('expired', 'failed')
                           AND o.needs_manual_refund = 0
                           AND o.created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)
                           AND p.status NOT IN ('paid', 'refunded')"
                    );
                }
                $ok = $conn->query(
                    "DELETE FROM seat_orders
                     WHERE status IN ('expired', 'failed')
                       AND needs_manual_refund = 0
                       AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)
                       AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.seat_order_id = seat_orders.id)"
                );
                if ($ok) {
                    $removedOrders = $conn->affected_rows;
                }
            }

            if (cleanupColumnExists($conn, 'enrollments', 'status')) {
                $noOrders = cleanupTableExists($conn, 'seat_orders')
                    ? 'AND NOT EXISTS (SELECT 1 FROM seat_orders o WHERE o.enrollment_id = e.id)'
                    : '';
                $noPayments = cleanupTableExists($conn, 'payments')
                    ? 'AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.enrollment_id = e.id)'
                    : '';
                $noFeePay = cleanupTableExists($conn, 'student_fee_payments')
                    ? 'AND NOT EXISTS (SELECT 1 FROM student_fee_payments f WHERE f.enrollment_id = e.id)'
                    : '';

                $find = $conn->query(
                    "SELECT e.id, e.resume_path FROM enrollments e
                     WHERE e.status = 'pending_payment'
                       AND e.seat_lock_amount = 0
                       AND e.created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)
                       {$noOrders}
                       {$noPayments}
                       {$noFeePay}"
                );
                $ids = [];
                if ($find) {
                    while ($r = $find->fetch_assoc()) {
                        $ids[] = (int) $r['id'];
                        if (!empty($r['resume_path'])) {
                            $resumesToDelete[] = (string) $r['resume_path'];
                        }
                    }
                    $find->free();
                }

                if ($ids !== []) {
                    $idList = implode(',', $ids);
                    if (cleanupTableExists($conn, 'payment_audit_logs')) {
                        $conn->query("UPDATE payment_audit_logs SET enrollment_id = NULL WHERE enrollment_id IN ({$idList})");
                    }
                    if (cleanupTableExists($conn, 'student_pro_profiles')) {
                        $conn->query("DELETE FROM student_pro_profiles WHERE enrollment_id IN ({$idList})");
                    }
                    if (cleanupTableExists($conn, 'student_notifications')) {
                        $conn->query("DELETE FROM student_notifications WHERE enrollment_id IN ({$idList})");
                    }
                    if (cleanupTableExists($conn, 'student_profile_requests')) {
                        $conn->query("DELETE FROM student_profile_requests WHERE enrollment_id IN ({$idList})");
                    }
                    if ($conn->query("DELETE FROM enrollments WHERE id IN ({$idList})")) {
                        $removedEnr = $conn->affected_rows;
                    }
                }
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('WeNext cleanJunkCategory(stale_orders) failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Could not clean stale unpaid orders.'];
        }

        foreach ($resumesToDelete as $rp) {
            cleanupDeleteResumeFile($rp);
        }

        $total = $removedOrders + $removedEnr;
        return [
            'ok'      => true,
            'removed' => $total,
            'message' => $total > 0
                ? "Cleaned {$removedOrders} expired/failed order(s) and {$removedEnr} abandoned checkout(s)."
                : 'No expired/failed orders older than 30 days to clean.',
        ];
    }

    if ($category === 'old_notifications') {
        if (!cleanupTableExists($conn, 'student_notifications')) {
            return ['ok' => true, 'removed' => 0, 'message' => 'No old notifications to clean.'];
        }
        $ok = $conn->query(
            'DELETE FROM student_notifications
             WHERE is_read = 1
               AND created_at < DATE_SUB(NOW(), INTERVAL 60 DAY)'
        );
        $removed = $ok ? $conn->affected_rows : 0;
        return [
            'ok'      => (bool) $ok,
            'removed' => $removed,
            'message' => $removed > 0
                ? "Cleaned {$removed} read notification(s) older than 60 days."
                : 'No read notifications older than 60 days to clean.',
        ];
    }

    if ($category === 'old_rate_limits') {
        if (!cleanupTableExists($conn, 'rate_limits')) {
            return ['ok' => true, 'removed' => 0, 'message' => 'No expired rate limit logs to clean.'];
        }
        $ok = $conn->query('DELETE FROM rate_limits WHERE window_start < DATE_SUB(NOW(), INTERVAL 1 DAY)');
        $removed = $ok ? $conn->affected_rows : 0;
        return [
            'ok'      => (bool) $ok,
            'removed' => $removed,
            'message' => $removed > 0
                ? "Cleaned {$removed} expired rate limit record(s)."
                : 'No expired rate limit records to clean.',
        ];
    }

    return ['ok' => false, 'message' => 'Unknown cleanup category.'];
}

function emptyUnpaidTrash(mysqli $conn): array
{
    $ids = [];
    $res = $conn->query('SELECT id FROM enrollments WHERE deleted_at IS NOT NULL ORDER BY id ASC');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $eid = (int) $row['id'];
            if (canPermanentlyDeleteEnrollment($conn, $eid)) {
                $ids[] = $eid;
            }
        }
        $res->free();
    }

    $deleted = 0;
    foreach ($ids as $eid) {
        $result = purgeEnrollment($conn, $eid);
        if ($result['ok']) {
            $deleted++;
        }
    }

    return [
        'ok'      => true,
        'removed' => $deleted,
        'message' => $deleted > 0
            ? "Permanently deleted {$deleted} unpaid trashed record(s). Protected paid records were kept safe."
            : 'No unprotected trashed student records to delete.',
    ];
}
