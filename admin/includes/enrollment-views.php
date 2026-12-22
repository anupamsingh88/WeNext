<?php

const ADMIN_STUDENT_VIEWS = [
    'confirmed' => 'Confirmed Bookings',
    'enquiry'   => 'Enquiries',
];

function resolveEnrollmentPlan(array $row): string
{
    // An approved upgrade updates the tier, but may retain the original plan code.
    $tier = strtolower(str_replace(',', '', (string) ($row['plan_tier'] ?? '')));
    if (strpos($tier, '5000') !== false || preg_match('/\bpro\b/', $tier)) {
        return '5000';
    }
    if (strpos($tier, '3000') !== false || strpos($tier, 'foundation') !== false) {
        return '3000';
    }
    $code = trim((string) ($row['plan_code'] ?? ''));
    return in_array($code, ['3000', '5000'], true) ? $code : '';
}

function confirmedBookingSqlCondition(string $alias = ''): string
{
    $p = $alias !== '' ? $alias . '.' : '';
    return "{$p}booking_type = 'seat_lock' AND ({$p}status IN ('seat_locked', 'active', 'completed') OR ({$p}status = 'enquiry' AND {$p}seat_lock_amount > 0))";
}

function getEnrollmentViewCounts(mysqli $conn): ?array
{
    // Count only paid/confirmed seat locks under confirmed; unpaid pending_payment attempts stay out.
    $confirmedCond = confirmedBookingSqlCondition();
    $result = $conn->query(
        "SELECT COUNT(CASE WHEN {$confirmedCond} THEN 1 END) AS confirmed,
                COUNT(CASE WHEN booking_type = 'enquiry' THEN 1 END) AS enquiry
         FROM enrollments WHERE deleted_at IS NULL"
    );
    return $result ? $result->fetch_assoc() : null;
}
