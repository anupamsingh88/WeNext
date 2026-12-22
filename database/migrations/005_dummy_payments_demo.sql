-- ============================================================================
-- Demo Script 005: Dummy Payment & Seat Booking Data (FOR LOCAL TESTING ONLY!)
-- Do NOT run on production! Run this on local XAMPP to inspect how:
--   1) Seat Lock via PayU
--   2) Month 1 + Remaining Full Fee
--   3) Full Fee at once
--   4) Failed PayU Log (who failed + why)
-- look inside `seat_orders`, `payments`, and `payment_audit_logs`.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- 1. Demo Paid Seat Order (for Enrollment #65 - Anupam Singh)
INSERT IGNORE INTO `seat_orders` (
  `id`, `txnid`, `payu_mihpayid`, `seat_key`, `enrollment_id`,
  `amount_inr`, `currency`, `gateway_mode`, `status`, `expires_at`, `paid_at`
) VALUES (
  9001, 'DEMO_SEAT_65_01', '403993715520001', SHA2('demo-seat-65', 256), 65,
  500.00, 'INR', 'test', 'paid', DATE_ADD(NOW(), INTERVAL 15 MINUTE), NOW()
);

-- 2. Demo Failed Seat Order (for Enrollment #66 - Shaurya Tripathi)
INSERT IGNORE INTO `seat_orders` (
  `id`, `txnid`, `seat_key`, `enrollment_id`,
  `amount_inr`, `currency`, `gateway_mode`, `status`, `failure_reason`, `expires_at`
) VALUES (
  9002, 'DEMO_FAIL_66_01', SHA2('demo-fail-66', 256), 66,
  500.00, 'INR', 'test', 'failed',
  'Insufficient funds / Bank declined transaction',
  DATE_ADD(NOW(), INTERVAL 15 MINUTE)
);

-- 3. Demo Payments Rows:
--    a) Enrollment #65: Seat Lock (Rs 500) + Month 1 (Rs 1500) + Remaining All (Rs 3000) = Rs 5000 Paid
INSERT IGNORE INTO `payments` (
  `receipt_no`, `enrollment_id`, `seat_order_id`, `payment_type`, `payment_month`,
  `payment_mode`, `amount_inr`, `status`, `txnid`, `gateway_txn_id`, `notes`, `paid_at`
) VALUES
('WKT-RCP-DEMO-0001', 65, 9001, 'enrollment',    'none',          'payu', 500.00,  'paid', 'DEMO_SEAT_65_01', '403993715520001', 'Seat lock payment via PayU', NOW()),
('WKT-RCP-DEMO-0002', 65, NULL, 'monthly_fee',   'month_1',       'upi',  1500.00, 'paid', NULL,              'UPI-99887766',    'Month 1 installment via UPI', NOW()),
('WKT-RCP-DEMO-0003', 65, NULL, 'remaining_fee', 'remaining_all', 'cash', 3000.00, 'paid', NULL,              NULL,              'Remaining full balance paid in cash', NOW());

--    b) Enrollment #67: Full Course Fee Paid At Once (Rs 3000)
INSERT IGNORE INTO `payments` (
  `receipt_no`, `enrollment_id`, `seat_order_id`, `payment_type`, `payment_month`,
  `payment_mode`, `amount_inr`, `status`, `txnid`, `gateway_txn_id`, `notes`, `paid_at`
) VALUES
('WKT-RCP-DEMO-0004', 67, NULL, 'full_fee', 'full_course', 'upi', 3000.00, 'paid', NULL, 'UPI-11223344', 'Full Basic fee paid at once', NOW());

-- 4. Demo PayU Audit Logs (Success + Failure showing WHO failed and WHY)
INSERT INTO `payment_audit_logs` (
  `order_id`, `enrollment_id`, `txnid`, `student_email`, `student_phone`,
  `event_type`, `old_status`, `new_status`, `gateway_status`, `failure_reason`, `payload_summary`, `ip_address`
)
SELECT
  9001, 65, 'DEMO_SEAT_65_01', e.email, e.phone,
  'seat_confirmed', 'pending', 'paid', 'success', NULL,
  '{"mihpayid":"403993715520001","amount":"500.00"}', '127.0.0.1'
FROM `enrollments` e WHERE e.id = 65 LIMIT 1;

INSERT INTO `payment_audit_logs` (
  `order_id`, `enrollment_id`, `txnid`, `student_email`, `student_phone`,
  `event_type`, `old_status`, `new_status`, `gateway_status`, `failure_reason`, `payload_summary`, `ip_address`
)
SELECT
  9002, 66, 'DEMO_FAIL_66_01', e.email, e.phone,
  'payment_failed', 'pending', 'failed', 'failure',
  'Insufficient funds / Bank declined transaction',
  '{"error_Message":"E000 - Bank declined","amount":"500.00"}', '127.0.0.1'
FROM `enrollments` e WHERE e.id = 66 LIMIT 1;

-- 5. Quick View: Student Balance Summary (Total Fee - Total Paid = Remaining)
SELECT
  e.id AS enrollment_id,
  e.enrollment_code,
  e.full_name,
  c.title AS course,
  COALESCE(cf.plan_type, 'enquiry') AS plan,
  e.total_fee_inr,
  COALESCE(SUM(CASE WHEN p.status = 'paid' AND p.payment_type <> 'refund' THEN p.amount_inr ELSE 0 END), 0.00) AS total_paid_inr,
  GREATEST(0, e.total_fee_inr - COALESCE(SUM(CASE WHEN p.status = 'paid' AND p.payment_type <> 'refund' THEN p.amount_inr ELSE 0 END), 0.00)) AS balance_due_inr
FROM `enrollments` e
JOIN `courses` c ON c.id = e.course
LEFT JOIN `course_fees` cf ON cf.id = e.fee_id
LEFT JOIN `payments` p ON p.enrollment_id = e.id
GROUP BY e.id, e.enrollment_code, e.full_name, c.title, cf.plan_type, e.total_fee_inr
ORDER BY e.id;
