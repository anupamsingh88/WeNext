-- ============================================================================
-- Migration 004 (Option A): Verification Queries (Read-Only)
-- ============================================================================

SELECT `version`, `description`, `applied_at`
FROM `schema_migrations`
ORDER BY `version`;

-- 1. Clean Courses -> Course Types
SELECT c.id, c.title, c.category AS category_id, ct.name AS category_name
FROM `courses` c
JOIN `course_types` ct ON ct.id = c.category
ORDER BY c.id;

-- 2. Clean Enrollments -> Course PK + Fee Structure PK
SELECT
  e.id,
  e.enrollment_code,
  e.full_name,
  e.course AS course_id,
  c.title AS course_title,
  e.web_stack,
  e.fee_id,
  COALESCE(cf.plan_type, 'enquiry') AS enrollment_type,
  COALESCE(cf.fee_inr, 0.00) AS plan_fee_inr,
  e.status
FROM `enrollments` e
JOIN `courses` c ON c.id = e.course
LEFT JOIN `course_fees` cf ON cf.id = e.fee_id
ORDER BY e.id;
