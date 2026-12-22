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

function getEnrollmentViewCounts(mysqli $conn): ?array
{
    // An enquiry can include a preferred plan without a confirmed booking.
    $result = $conn->query(
        "SELECT COUNT(CASE WHEN booking_type = 'seat_lock' THEN 1 END) AS confirmed,
                COUNT(CASE WHEN booking_type = 'enquiry' THEN 1 END) AS enquiry
         FROM enrollments WHERE deleted_at IS NULL"
    );
    return $result ? $result->fetch_assoc() : null;
}
