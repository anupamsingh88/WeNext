<?php
// Database connection & automatic schema setup for WeNext (MySQL / utf8mb4).
date_default_timezone_set('Asia/Kolkata');
require_once __DIR__ . '/includes/env.php';

$host = envValue('DB_HOST', 'localhost');
$username = envValue('DB_USERNAME', 'root');
$password = envValue('DB_PASSWORD', '');
$database = envValue('DB_DATABASE', 'codenest');

mysqli_report(MYSQLI_REPORT_OFF);
$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    error_log('WeNext database connection failed: ' . $conn->connect_error);
    http_response_code(500);
    exit('Database connection failed. Check .env settings.');
}

$conn->set_charset('utf8mb4');

function isSchemaV2Ready(mysqli $conn): bool
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    $res = @$conn->query("SELECT 1 FROM schema_migrations WHERE version = '002' LIMIT 1");
    $ready = ($res instanceof mysqli_result && $res->num_rows > 0);
    if ($res instanceof mysqli_result) {
        $res->free();
    }
    return $ready;
}

/**
 * Resolve a course title/ID and plan selection into clean primary keys (`course` PK + `fee_id` PK).
 */
function resolveCourseAndFee(mysqli $conn, $courseInput, string $planCode = '', string $planTier = ''): array
{
    $rawCourse = trim((string) $courseInput);
    $webStack = null;
    if (stripos($rawCourse, 'MERN Stack') !== false) {
        $webStack = 'MERN Stack';
    } elseif (stripos($rawCourse, 'PHP & MySQL') !== false) {
        $webStack = 'PHP & MySQL';
    }

    $courseId = 0;
    $courseTitle = $rawCourse;

    if (ctype_digit($rawCourse) && (int) $rawCourse > 0) {
        $cid = (int) $rawCourse;
        $st = $conn->prepare('SELECT id, title FROM courses WHERE id = ? LIMIT 1');
        if ($st) {
            $st->bind_param('i', $cid);
            $st->execute();
            $r = $st->get_result()->fetch_assoc();
            $st->close();
            if ($r) {
                $courseId = (int) $r['id'];
                $courseTitle = (string) $r['title'];
            }
        }
    }

    if ($courseId === 0 && $rawCourse !== '') {
        $st = $conn->prepare('SELECT id, title FROM courses WHERE LOWER(TRIM(title)) = LOWER(TRIM(?)) LIMIT 1');
        if ($st) {
            $st->bind_param('s', $rawCourse);
            $st->execute();
            $r = $st->get_result()->fetch_assoc();
            $st->close();
            if ($r) {
                $courseId = (int) $r['id'];
                $courseTitle = (string) $r['title'];
            }
        }
    }

    if ($courseId === 0 && stripos($rawCourse, 'Full Stack Web') !== false) {
        $res = $conn->query("SELECT id, title FROM courses WHERE slug = 'full-stack-web-development' LIMIT 1");
        if ($res && ($r = $res->fetch_assoc())) {
            $courseId = (int) $r['id'];
            $courseTitle = (string) $r['title'];
        }
    }

    $planType = 'enquiry';
    $tierLower = strtolower($planTier);
    if ($planCode === '5000' || strpos($planTier, '5,000') !== false || strpos($planTier, '5000') !== false || strpos($tierLower, 'pro') !== false) {
        $planType = 'pro';
    } elseif ($planCode === '3000' || strpos($planTier, '3,000') !== false || strpos($planTier, '3000') !== false || strpos($tierLower, 'foundation') !== false || strpos($tierLower, 'basic') !== false) {
        $planType = 'basic';
    }

    $feeId = null;
    $feeInr = 0.00;
    if ($courseId > 0 && ($planType === 'basic' || $planType === 'pro')) {
        $fst = $conn->prepare('SELECT id, fee_inr FROM course_fees WHERE course_id = ? AND plan_type = ? LIMIT 1');
        if ($fst) {
            $fst->bind_param('is', $courseId, $planType);
            $fst->execute();
            $fr = $fst->get_result()->fetch_assoc();
            $fst->close();
            if ($fr) {
                $feeId = (int) $fr['id'];
                $feeInr = (float) $fr['fee_inr'];
            }
        }
    }

    return [
        'course_id'    => $courseId,
        'course_title' => $courseTitle,
        'web_stack'    => $webStack,
        'fee_id'       => $feeId,
        'plan_type'    => $planType,
        'fee_inr'      => $feeInr,
    ];
}

function ensureEnrollmentCodeSchema(mysqli $conn): bool
{
    if (isSchemaV2Ready($conn)) {
        return true;
    }
    $columnsResult = $conn->query('SHOW COLUMNS FROM enrollments');
    if (!$columnsResult) {
        error_log('WeNext enrollment column check failed: ' . $conn->error);
        return false;
    }

    $hasEnrollmentCode = false;
    $hasPlanTier = false;
    $hasPlanCode = false;
    $hasResumePath = false;
    $hasCollege = false;
    $hasBookingType = false;
    $hasSeatLockAmount = false;
    $hasTotalFeeInr = false;
    while ($row = $columnsResult->fetch_assoc()) {
        if ($row['Field'] === 'enrollment_code') {
            $hasEnrollmentCode = true;
        } elseif ($row['Field'] === 'plan_tier') {
            $hasPlanTier = true;
        } elseif ($row['Field'] === 'plan_code') {
            $hasPlanCode = true;
        } elseif ($row['Field'] === 'resume_path') {
            $hasResumePath = true;
        } elseif ($row['Field'] === 'college') {
            $hasCollege = true;
        } elseif ($row['Field'] === 'booking_type') {
            $hasBookingType = true;
        } elseif ($row['Field'] === 'seat_lock_amount') {
            $hasSeatLockAmount = true;
        } elseif ($row['Field'] === 'total_fee_inr') {
            $hasTotalFeeInr = true;
        }
    }

    if (
        !$hasEnrollmentCode
        && !$conn->query('ALTER TABLE enrollments ADD COLUMN enrollment_code VARCHAR(20) DEFAULT NULL')
    ) {
        error_log('WeNext enrollment ID column setup failed: ' . $conn->error);
        return false;
    }

    if (!$hasCollege) {
        $conn->query('ALTER TABLE enrollments ADD COLUMN college VARCHAR(120) DEFAULT NULL AFTER Qualification');
    }
    if (!$hasBookingType) {
        $conn->query("ALTER TABLE enrollments ADD COLUMN booking_type ENUM('enquiry','seat_lock') NOT NULL DEFAULT 'enquiry' AFTER enrollment_code");
    }
    if (!$hasSeatLockAmount) {
        $conn->query('ALTER TABLE enrollments ADD COLUMN seat_lock_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER booking_type');
    }
    if (!$hasTotalFeeInr) {
        $conn->query('ALTER TABLE enrollments ADD COLUMN total_fee_inr DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER seat_lock_amount');
    }
    if (!$hasPlanTier) {
        $conn->query('ALTER TABLE enrollments ADD COLUMN plan_tier VARCHAR(60) DEFAULT NULL AFTER course');
    }
    if (!$hasPlanCode) {
        $conn->query('ALTER TABLE enrollments ADD COLUMN plan_code VARCHAR(16) DEFAULT NULL AFTER plan_tier');
    }
    if (!$hasResumePath) {
        $conn->query('ALTER TABLE enrollments ADD COLUMN resume_path VARCHAR(255) DEFAULT NULL AFTER plan_tier');
    }

    $indexResult = $conn->query("SHOW INDEX FROM enrollments WHERE Key_name = 'uq_enrollments_code'");
    if (!$indexResult) {
        error_log('WeNext enrollment ID index check failed: ' . $conn->error);
        return false;
    }
    if (
        $indexResult->num_rows === 0
        && !$conn->query('ALTER TABLE enrollments ADD UNIQUE KEY uq_enrollments_code (enrollment_code)')
    ) {
        error_log('WeNext enrollment ID index setup failed: ' . $conn->error);
        return false;
    }

    return true;
}

function getDefaultCourseTierPresets(): array
{
    return [
        'full-stack-web-development' => [
            'fee_basic' => 3000,
            'fee_pro' => 5000,
            'plan_basic' => "Guided full stack training (HTML, CSS, JS, PHP & MySQL)\nSmall starter practice websites & CRUD demos\nComplimentary Communication & Personality Development",
            'plan_pro' => "Production-grade real-world web apps & client deployments\nEnd-to-end System Design: how websites & scalable apps are architected\nFull Prompt Engineering training for AI-assisted coding & debugging\nLinkedIn Profile optimization & ATS Resume Building guidance\nComplimentary Communication & Personality Development",
        ],
        'app-development' => [
            'fee_basic' => 3000,
            'fee_pro' => 5000,
            'plan_basic' => "Core mobile UI layouts, navigation & screen state training\nSmall demo mobile apps & guided UI practice builds\nComplimentary Communication & Personality Development",
            'plan_pro' => "Production-grade real-world mobile apps with REST APIs & auth\nMobile System Design: how scalable apps & backends connect end-to-end\nFull Prompt Engineering training for rapid app architecture & testing\nLinkedIn Profile optimization & ATS Resume Building guidance\nComplimentary Communication & Personality Development",
        ],
        'professional-graphics-design-branding' => [
            'fee_basic' => 3000,
            'fee_pro' => 5000,
            'plan_basic' => "Hands-on design training in Canva, Photoshop, Filmora & CorelDRAW (Free Plans)\nEssential posters, social posts & layout fundamentals\nComplimentary Communication & Personality Development",
            'plan_pro' => "Company-provided Pro Tool Access: Canva Pro, Adobe Pro & Filmora Pro\nAI-Generated Voice & AI Video production workflows for reels & ads\nPrompt Engineering mastery + production client brand kits & packaging\nLinkedIn Profile optimization & ATS Resume Building guidance\nComplimentary Communication & Personality Development",
        ],
        'digital-computer-proficiency' => [
            'fee_basic' => 3000,
            'fee_pro' => 5000,
            'plan_basic' => "Core computer fluency, typing accuracy, MS Word & PowerPoint basics\nStructured data-entry sheets & essential Excel formulas\nComplimentary Communication & Personality Development",
            'plan_pro' => "Real-world corporate MIS Dashboards, automated GST & payroll workbooks\nAdvanced Excel (XLOOKUP, VLOOKUP, Pivot Tables) & broken formula auditing\nPrompt Engineering for AI-powered office automation & executive reports\nLinkedIn Profile optimization & ATS Resume Building guidance\nComplimentary Communication & Personality Development",
        ],
    ];
}

function ensureCoursesImageSchema(mysqli $conn): bool
{
    static $checked = false;
    if ($checked || isSchemaV2Ready($conn)) {
        $checked = true;
        return true;
    }

    $colsRes = $conn->query('SHOW COLUMNS FROM courses');
    if (!$colsRes) {
        error_log('WeNext courses columns check failed: ' . $conn->error);
        return false;
    }

    $existingCols = [];
    while ($r = $colsRes->fetch_assoc()) {
        $existingCols[$r['Field']] = true;
    }

    $needed = [
        'image' => 'VARCHAR(255) DEFAULT NULL AFTER featured',
        'fee_basic' => 'INT UNSIGNED NOT NULL DEFAULT 3000 AFTER image',
        'fee_pro' => 'INT UNSIGNED NOT NULL DEFAULT 5000 AFTER fee_basic',
        'plan_basic' => 'TEXT NULL AFTER fee_pro',
        'plan_pro' => 'TEXT NULL AFTER plan_basic',
        'batch_start_date' => 'DATE DEFAULT NULL AFTER plan_pro',
        'batch_timing' => 'VARCHAR(80) DEFAULT NULL AFTER batch_start_date',
    ];
    foreach ($needed as $colName => $colDef) {
        if (!isset($existingCols[$colName])) {
            if (!$conn->query("ALTER TABLE courses ADD COLUMN $colName $colDef")) {
                error_log("WeNext courses $colName column add failed: " . $conn->error);
                return false;
            }
        }
    }

    // Backfill default course photos for any existing rows without an image
    $defaults = [
        'technical' => 'assets/image/course-dev.jpg',
        'graphics' => 'assets/image/course-design.jpg',
        'non-technical' => 'assets/image/course-office.jpg',
    ];
    foreach ($defaults as $cat => $img) {
        $stmt = $conn->prepare("UPDATE courses SET image = ? WHERE category = ? AND (image IS NULL OR TRIM(image) = '')");
        if ($stmt) {
            $stmt->bind_param('ss', $img, $cat);
            $stmt->execute();
            $stmt->close();
        }
    }

    // Backfill ₹3,000 / ₹5,000 tier plans for courses where empty
    $presets = getDefaultCourseTierPresets();
    foreach ($presets as $slug => $tier) {
        $uStmt = $conn->prepare(
            "UPDATE courses
             SET fee_basic = IF(fee_basic = 0, ?, fee_basic),
                 fee_pro = IF(fee_pro = 0, ?, fee_pro),
                 plan_basic = IF(plan_basic IS NULL OR TRIM(plan_basic) = '', ?, plan_basic),
                 plan_pro = IF(plan_pro IS NULL OR TRIM(plan_pro) = '', ?, plan_pro)
             WHERE slug = ?"
        );
        if ($uStmt) {
            $uStmt->bind_param('iisss', $tier['fee_basic'], $tier['fee_pro'], $tier['plan_basic'], $tier['plan_pro'], $slug);
            $uStmt->execute();
            $uStmt->close();
        }
    }

    // Migrate legacy course image paths to assets/upload/admin/courses/
    $conn->query("UPDATE courses SET image = REPLACE(image, 'assets/image/courses/', 'assets/upload/admin/courses/') WHERE image LIKE 'assets/image/courses/%'");

    $checked = true;
    return true;
}

function getDefaultSiteContent(): array
{
    return [
        'hero_copy' => [
            'eyebrow' => 'Admissions Open · Hazratganj, Lucknow',
            'heading' => 'Empowering Talent. Building Careers.',
            'flip_words' => ['Shaping Futures.', 'Building Real Projects.', 'Launching Careers.'],
            'sub' => 'Your next step towards a successful career begins here. Practical, mentor-led training designed to turn learners into industry-ready professionals.',
            'm1_val' => '3',
            'm1_suffix' => ' Months',
            'm1_label' => 'Intensive Training',
            'm2_val' => '100',
            'm2_suffix' => '%',
            'm2_label' => 'Live Projects',
            'm3_val' => '12',
            'm3_suffix' => ' Weeks',
            'm3_label' => 'Structured Roadmap',
        ],
        'hero_simulator' => [
            'top_title' => 'Batch 2026 Open',
            'top_sub' => 'Mentor-led Studio',
            'bottom_title' => 'Industry Certified',
            'bottom_sub' => 'Portfolio Verified',
            'tab_code' => 'Full Stack',
            'tab_design' => 'Design',
            'tab_office' => 'Data & Office',
            'code_file' => 'app/landing.php → live preview',
            'code_badge' => 'Writing Code...',
            'site_url' => 'wenext.app/student',
            'site_chip' => 'Portfolio v1',
            'site_title' => 'Build Real Apps',
            'site_btn' => 'Join Batch',
            'site_stat' => '4 Live Projects',
            'terminal_text' => 'Typing layout & PHP modules...',
            'design_file' => 'Artboard 01 · Brand_Poster.fig',
            'design_tag' => 'Brand Identity',
            'design_title' => 'Visual System',
            'office_file' => 'Placement_MIS_2026.xlsx',
            'foot_caption' => 'Interactive Auto Studio · Click any tab',
            'foot_cta' => 'Join Next Batch →',
        ],
        'studio_bento' => [
            'eyebrow' => 'DAILY STUDIO EXPERIENCE',
            'headline' => 'Make Every Session Count',
            'subtext' => 'Live projects, mentor feedback, and real career workflows — all in one studio.',
            'cta_label' => 'Explore Studio',
            'bg_image' => 'assets/image/hero-students.jpg',
            'quotes' => [
                'A brighter you, a bolder tomorrow.',
                'Learn by building, ship real work.',
                'Every project unlocks confidence.',
            ],
        ],
        'skills_ticker' => [
            'HTML5 & CSS3',
            'JavaScript ES6+',
            'PHP & MySQL',
            'Git & GitHub',
            'Generative AI',
            'Photoshop',
            'CorelDRAW',
            'Canva Pro',
            'Brand Systems',
            'MS Excel',
            'Office Automation',
            'Live Client Projects',
        ],
        'commitments' => [
            'Delivering industry-grade practical training',
            'Developing technical & creative problem solving',
            'Strengthening communication & leadership',
            'Preparing trainees for jobs & entrepreneurship',
        ],
        'brand_logo' => [
            'logo_path' => 'assets/image/logo.svg',
            'logo_alt' => 'WeNext Tech Academy',
        ],
    ];
}

function getDefaultStudioSchedules(): array
{
    return [
        [
            'day_title' => 'Mon, Batch 2026',
            'badge_text' => 'Today',
            'ev1_title' => 'Full Stack Lab',
            'ev1_time' => '10:00 AM – 12:30 PM',
            'ev1_span' => '1 / 4',
            'ev2_title' => 'Mentor Review',
            'ev2_time' => '4:00 PM – 5:30 PM',
            'ev2_span' => '4 / 6',
            'ev3_title' => 'Design Critique',
            'ev3_time' => '1:00 PM – 2:30 PM',
            'ev3_span' => '3 / 5',
            'ev4_title' => 'Live Project Sprint',
            'ev4_time' => '11:30 AM – 5:30 PM',
            'ev4_span' => '2 / 6',
        ],
        [
            'day_title' => 'Wed, Build Day',
            'badge_text' => 'Midweek',
            'ev1_title' => 'PHP & MySQL CRUD',
            'ev1_time' => '10:00 AM – 12:00 PM',
            'ev1_span' => '1 / 3',
            'ev2_title' => 'Portfolio Audit',
            'ev2_time' => '4:30 PM – 6:00 PM',
            'ev2_span' => '4 / 6',
            'ev3_title' => 'Brand Vector UI',
            'ev3_time' => '12:30 PM – 3:00 PM',
            'ev3_span' => '2 / 5',
            'ev4_title' => 'Excel Formula Clinic',
            'ev4_time' => '1:30 PM – 5:00 PM',
            'ev4_span' => '3 / 6',
        ],
        [
            'day_title' => 'Fri, Demo Day',
            'badge_text' => 'Showcase',
            'ev1_title' => 'GitHub Ship & Deploy',
            'ev1_time' => '10:00 AM – 1:00 PM',
            'ev1_span' => '1 / 4',
            'ev2_title' => 'Hiring Prep',
            'ev2_time' => '4:00 PM – 6:00 PM',
            'ev2_span' => '4 / 6',
            'ev3_title' => 'MIS Case Evaluation',
            'ev3_time' => '1:30 PM – 3:00 PM',
            'ev3_span' => '3 / 5',
            'ev4_title' => '1-on-1 Live Showcase',
            'ev4_time' => '11:00 AM – 5:30 PM',
            'ev4_span' => '2 / 6',
        ],
    ];
}

function ensureSiteContentSchema(mysqli $conn): bool
{
    static $ready = false;
    if ($ready) {
        return true;
    }

    $sqlSettings = "CREATE TABLE IF NOT EXISTS site_settings (
        setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
        setting_value MEDIUMTEXT NOT NULL,
        updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($sqlSettings)) {
        error_log('WeNext site_settings table setup failed: ' . $conn->error);
        return false;
    }

    $sqlSchedule = "CREATE TABLE IF NOT EXISTS studio_schedules (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        day_title VARCHAR(80) NOT NULL,
        badge_text VARCHAR(40) NOT NULL DEFAULT 'Today',
        ev1_title VARCHAR(100) NOT NULL,
        ev1_time VARCHAR(60) NOT NULL,
        ev1_span VARCHAR(24) NOT NULL DEFAULT '1 / 4',
        ev2_title VARCHAR(100) NOT NULL,
        ev2_time VARCHAR(60) NOT NULL,
        ev2_span VARCHAR(24) NOT NULL DEFAULT '4 / 6',
        ev3_title VARCHAR(100) NOT NULL,
        ev3_time VARCHAR(60) NOT NULL,
        ev3_span VARCHAR(24) NOT NULL DEFAULT '3 / 5',
        ev4_title VARCHAR(100) NOT NULL,
        ev4_time VARCHAR(60) NOT NULL,
        ev4_span VARCHAR(24) NOT NULL DEFAULT '2 / 6',
        sort_order INT NOT NULL DEFAULT 0,
        updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($sqlSchedule)) {
        error_log('WeNext studio_schedules table setup failed: ' . $conn->error);
        return false;
    }

    // Seed default settings without overwriting user edits
    $defaults = getDefaultSiteContent();
    $stmt = $conn->prepare('INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES (?, ?)');
    if ($stmt) {
        foreach ($defaults as $key => $val) {
            $json = json_encode($val, JSON_UNESCAPED_UNICODE);
            if ($json !== false) {
                $stmt->bind_param('ss', $key, $json);
                $stmt->execute();
            }
        }
        $stmt->close();
    }

    // Seed studio_schedules if empty
    $cntRes = $conn->query('SELECT COUNT(*) AS total FROM studio_schedules');
    $cntRow = $cntRes ? $cntRes->fetch_assoc() : null;
    if ((int) ($cntRow['total'] ?? 0) === 0) {
        $ins = $conn->prepare(
            'INSERT INTO studio_schedules
             (day_title, badge_text, ev1_title, ev1_time, ev1_span, ev2_title, ev2_time, ev2_span, ev3_title, ev3_time, ev3_span, ev4_title, ev4_time, ev4_span, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        if ($ins) {
            foreach (getDefaultStudioSchedules() as $order => $d) {
                $ins->bind_param(
                    'ssssssssssssssi',
                    $d['day_title'],
                    $d['badge_text'],
                    $d['ev1_title'],
                    $d['ev1_time'],
                    $d['ev1_span'],
                    $d['ev2_title'],
                    $d['ev2_time'],
                    $d['ev2_span'],
                    $d['ev3_title'],
                    $d['ev3_time'],
                    $d['ev3_span'],
                    $d['ev4_title'],
                    $d['ev4_time'],
                    $d['ev4_span'],
                    $order
                );
                $ins->execute();
            }
            $ins->close();
        }
    }

    $feePaySql = "CREATE TABLE IF NOT EXISTS student_fee_payments (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        txnid VARCHAR(64) NOT NULL,
        enrollment_id INT NOT NULL,
        month_no TINYINT UNSIGNED NOT NULL,
        amount_inr DECIMAL(10,2) NOT NULL,
        gateway_mode ENUM('test','live') NOT NULL DEFAULT 'test',
        status ENUM('created','pending','paid','failed') NOT NULL DEFAULT 'created',
        payu_mihpayid VARCHAR(80) DEFAULT NULL,
        payment_link_id VARCHAR(120) DEFAULT NULL,
        payment_link_url VARCHAR(500) DEFAULT NULL,
        paid_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_student_fee_txnid (txnid),
        KEY idx_student_fee_enrollment (enrollment_id, month_no, status),
        CONSTRAINT fk_student_fee_enrollment FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!$conn->query($feePaySql)) {
        error_log('WeNext student_fee_payments schema setup failed: ' . $conn->error);
        return false;
    }

    $ready = true;
    return true;
}

function loadSiteContent(mysqli $conn): array
{
    $content = getDefaultSiteContent();
    if (!ensureSiteContentSchema($conn)) {
        return $content;
    }

    $res = $conn->query('SELECT setting_key, setting_value FROM site_settings');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $k = (string) ($row['setting_key'] ?? '');
            $decoded = json_decode((string) ($row['setting_value'] ?? ''), true);
            if ($k !== '' && is_array($decoded)) {
                if (isset($content[$k]) && is_array($content[$k]) && array_keys($content[$k]) !== range(0, count($content[$k]) - 1)) {
                    $content[$k] = array_merge($content[$k], $decoded);
                } else {
                    $content[$k] = $decoded;
                }
            }
        }
    }

    return $content;
}

function saveSiteSetting(mysqli $conn, string $key, array $value): bool
{
    if (!ensureSiteContentSchema($conn)) {
        return false;
    }
    $json = json_encode($value, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }
    $stmt = $conn->prepare(
        'INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ss', $key, $json);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

/**
 * Resolve the active site logo (admin-uploaded override from site_settings, or fallback to config.php).
 */
function loadBrandLogo(?mysqli $conn, array $brandConfig): array
{
    $defaultPath = (string) ($brandConfig['logo'] ?? 'assets/image/logo.svg');
    $logoPath = $defaultPath;
    $logoAlt = (string) ($brandConfig['logo_alt'] ?? 'WeNext Tech Academy');

    if ($conn && ensureSiteContentSchema($conn)) {
        $stmt = $conn->prepare('SELECT setting_value FROM site_settings WHERE setting_key = ? LIMIT 1');
        if ($stmt) {
            $k = 'brand_logo';
            $stmt->bind_param('s', $k);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                $row = $res ? $res->fetch_assoc() : null;
                if ($row) {
                    $decoded = json_decode((string) ($row['setting_value'] ?? ''), true);
                    if (is_array($decoded)) {
                        $custom = trim((string) ($decoded['logo_path'] ?? ''));
                        if ($custom !== '' && is_file(__DIR__ . '/' . ltrim($custom, '/'))) {
                            $logoPath = ltrim($custom, '/');
                        }
                        $alt = trim((string) ($decoded['logo_alt'] ?? ''));
                        if ($alt !== '') {
                            $logoAlt = $alt;
                        }
                    }
                }
            }
            $stmt->close();
        }
    }

    $ver = @filemtime(__DIR__ . '/' . ltrim($logoPath, '/')) ?: 1;
    return [
        'logo' => $logoPath,
        'logo_src' => $logoPath . '?v=' . $ver,
        'logo_alt' => $logoAlt,
        'logo_width' => (int) ($brandConfig['logo_width'] ?? 1516),
        'logo_height' => (int) ($brandConfig['logo_height'] ?? 425),
    ];
}

/**
 * Load admin-configured seat-lock prices from site_settings (with .env fallback).
 */
function loadPaymentPricing(?mysqli $conn): array
{
    $defaultBase = (float) envValue('SEAT_LOCK_AMOUNT_INR', '500');
    if ($defaultBase <= 0) {
        $defaultBase = 500.0;
    }
    $lock3000 = (float) envValue('SEAT_LOCK_AMOUNT_3000_INR', (string) $defaultBase);
    $lock5000 = (float) envValue('SEAT_LOCK_AMOUNT_5000_INR', (string) $defaultBase);

    if ($conn && ensureSiteContentSchema($conn)) {
        $stmt = $conn->prepare('SELECT setting_value FROM site_settings WHERE setting_key = ? LIMIT 1');
        if ($stmt) {
            $k = 'payment_pricing';
            $stmt->bind_param('s', $k);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                $row = $res ? $res->fetch_assoc() : null;
                if ($row) {
                    $decoded = json_decode((string) ($row['setting_value'] ?? ''), true);
                    if (is_array($decoded)) {
                        if (isset($decoded['seat_lock_3000']) && (float) $decoded['seat_lock_3000'] > 0) {
                            $lock3000 = round((float) $decoded['seat_lock_3000'], 2);
                        }
                        if (isset($decoded['seat_lock_5000']) && (float) $decoded['seat_lock_5000'] > 0) {
                            $lock5000 = round((float) $decoded['seat_lock_5000'], 2);
                        }
                    }
                }
            }
            $stmt->close();
        }
    }

    return [
        'seat_lock_3000' => $lock3000 > 0 ? round($lock3000, 2) : 500.00,
        'seat_lock_5000' => $lock5000 > 0 ? round($lock5000, 2) : 500.00,
    ];
}

function loadStudioSchedules(mysqli $conn): array
{
    if (!ensureSiteContentSchema($conn)) {
        return getDefaultStudioSchedules();
    }

    $rows = [];
    $res = $conn->query('SELECT * FROM studio_schedules ORDER BY sort_order ASC, id ASC');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows !== [] ? $rows : getDefaultStudioSchedules();
}

function getDefaultTeamMembers(): array
{
    return [
        [
            'name' => 'Samarth',
            'role' => 'Java Developer',
            'track' => 'Career & Strategy',
            'experience' => '10+ Years',
            'summary' => 'Guides WeNext training standards, client-grade project benchmarks, and placement interview mentoring.',
            'skills' => 'Program Leadership, Software Architecture, Client Strategy, Career Mentoring',
            'image' => 'assets/upload/admin/team-member/Samarth.jpeg',
            'sort_order' => 1,
            'is_active' => 1,
        ],
        [
            'name' => 'Vivek',
            'role' => 'Senior Software Developer',
            'track' => 'Backend & Systems',
            'experience' => '7+ Years',
            'summary' => 'Mentors learners on production backend logic, scalable database design, and real-world code reviews.',
            'skills' => 'PHP, MySQL, System Design, REST APIs, Debugging, Cloud Hosting',
            'image' => 'assets/upload/admin/team-member/Vivek.jpeg',
            'sort_order' => 2,
            'is_active' => 1,
        ],
        [
            'name' => 'Ankur',
            'role' => 'Software Developer',
            'track' => 'Web Development',
            'experience' => '5+ Years',
            'summary' => 'Leads hands-on full stack coding sessions covering responsive interfaces, backend integration, and Git.',
            'skills' => 'HTML5, CSS3, JavaScript, PHP, MySQL, Git & GitHub',
            'image' => 'assets/upload/admin/team-member/Ankur.jpeg',
            'sort_order' => 3,
            'is_active' => 1,
        ],
        [
            'name' => 'Anupam',
            'role' => 'Sr App Developer',
            'track' => 'Full Stack & AI',
            'experience' => '4+ Years',
            'summary' => 'Helps students ship modern web apps faster with structured UI craft, clean JavaScript, and AI tooling.',
            'skills' => 'JavaScript ES6+, UI Engineering, PHP & SQL, Generative AI, Prompt Engineering',
            'image' => 'assets/upload/admin/team-member/Anupam.jpeg',
            'sort_order' => 4,
            'is_active' => 1,
        ],
        [
            'name' => 'Roshan',
            'role' => 'Senior Software Developer',
            'track' => 'Graphic Design',
            'experience' => '4+ Years',
            'summary' => 'Trains students in visual branding, social campaigns, vector craft, and agency-ready design portfolios.',
            'skills' => 'Photoshop, CorelDRAW, Canva Pro, Brand Systems, Print Media',
            'image' => 'assets/upload/admin/team-member/roshan.jpeg',
            'sort_order' => 5,
            'is_active' => 1,
        ],
        [
            'name' => 'Suraj',
            'role' => 'Senior Software Developer',
            'track' => 'Data & Office',
            'experience' => '4+ Years',
            'summary' => 'Builds job-ready office fluency with advanced Excel formulas, MIS reporting, and spreadsheet debugging.',
            'skills' => 'MS Excel, VLOOKUP & Pivot, MIS Reporting, MS Word, PowerPoint, Office Automation',
            'image' => 'assets/upload/admin/team-member/suraj.jpeg',
            'sort_order' => 6,
            'is_active' => 1,
        ],
    ];
}

function ensureTeamMembersSchema(mysqli $conn): bool
{
    static $ready = false;
    if ($ready) {
        return true;
    }

    $sql = "CREATE TABLE IF NOT EXISTS team_members (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        role VARCHAR(120) NOT NULL,
        track VARCHAR(80) NOT NULL DEFAULT 'Mentorship',
        experience VARCHAR(50) NOT NULL DEFAULT '3+ Years',
        summary TEXT NOT NULL,
        skills VARCHAR(255) NOT NULL DEFAULT '',
        image VARCHAR(255) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($sql)) {
        error_log('WeNext team_members table setup failed: ' . $conn->error);
        return false;
    }

    $cntRes = $conn->query('SELECT COUNT(*) AS total FROM team_members');
    $cntRow = $cntRes ? $cntRes->fetch_assoc() : null;
    if ((int) ($cntRow['total'] ?? 0) === 0) {
        $ins = $conn->prepare(
            'INSERT INTO team_members (name, role, track, experience, summary, skills, image, sort_order, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        if ($ins) {
            foreach (getDefaultTeamMembers() as $m) {
                $ins->bind_param(
                    'sssssssii',
                    $m['name'],
                    $m['role'],
                    $m['track'],
                    $m['experience'],
                    $m['summary'],
                    $m['skills'],
                    $m['image'],
                    $m['sort_order'],
                    $m['is_active']
                );
                $ins->execute();
            }
            $ins->close();
        }
    }

    // Migrate legacy team-mem paths to assets/upload/admin/team-member/
    $conn->query("UPDATE team_members SET image = REPLACE(image, 'assets/image/team-mem/', 'assets/upload/admin/team-member/') WHERE image LIKE 'assets/image/team-mem/%'");

    $feePaySql = "CREATE TABLE IF NOT EXISTS student_fee_payments (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        txnid VARCHAR(64) NOT NULL,
        enrollment_id INT NOT NULL,
        month_no TINYINT UNSIGNED NOT NULL,
        amount_inr DECIMAL(10,2) NOT NULL,
        gateway_mode ENUM('test','live') NOT NULL DEFAULT 'test',
        status ENUM('created','pending','paid','failed') NOT NULL DEFAULT 'created',
        payu_mihpayid VARCHAR(80) DEFAULT NULL,
        payment_link_id VARCHAR(120) DEFAULT NULL,
        payment_link_url VARCHAR(500) DEFAULT NULL,
        paid_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_student_fee_txnid (txnid),
        KEY idx_student_fee_enrollment (enrollment_id, month_no, status),
        CONSTRAINT fk_student_fee_enrollment FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!$conn->query($feePaySql)) {
        error_log('WeNext student_fee_payments schema setup failed: ' . $conn->error);
        return false;
    }

    $ready = true;
    return true;
}

function loadTeamMembers(mysqli $conn, bool $activeOnly = true): array
{
    if (!ensureTeamMembersSchema($conn)) {
        return getDefaultTeamMembers();
    }

    $sql = 'SELECT * FROM team_members';
    if ($activeOnly) {
        $sql .= ' WHERE is_active = 1';
    }
    $sql .= ' ORDER BY sort_order ASC, id ASC';

    $rows = [];
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

/**
 * Ensures payment, audit trail, and rate-limiting tables exist.
 */
function ensurePaymentSchema(mysqli $conn): bool
{
    static $ready = false;
    if ($ready || isSchemaV2Ready($conn)) {
        $ready = true;
        return true;
    }

    $ordersSql = "CREATE TABLE IF NOT EXISTS seat_orders (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        txnid VARCHAR(40) NOT NULL,
        payu_mihpayid VARCHAR(64) DEFAULT NULL,
        payment_link_id VARCHAR(64) DEFAULT NULL,
        payment_link_url VARCHAR(500) DEFAULT NULL,
        seat_key CHAR(64) NOT NULL,
        enrollment_id INT DEFAULT NULL,
        full_name VARCHAR(100) NOT NULL,
        phone VARCHAR(20) NOT NULL DEFAULT '',
        email VARCHAR(190) NOT NULL,
        Qualification VARCHAR(100) DEFAULT NULL,
        college VARCHAR(120) DEFAULT NULL,
        course VARCHAR(100) NOT NULL DEFAULT '',
        web_stack VARCHAR(80) DEFAULT NULL,
        plan_tier VARCHAR(100) DEFAULT NULL,
        plan_code VARCHAR(16) DEFAULT NULL,
        resume_path VARCHAR(255) DEFAULT NULL,
        current_status VARCHAR(100) DEFAULT NULL,
        Current_location VARCHAR(100) DEFAULT NULL,
        Completion_year VARCHAR(20) DEFAULT NULL,
        consent TINYINT(1) NOT NULL DEFAULT 1,
        amount_inr DECIMAL(10,2) NOT NULL,
        currency CHAR(3) NOT NULL DEFAULT 'INR',
        gateway_mode ENUM('test','live') NOT NULL DEFAULT 'test',
        status ENUM('created','pending','paid','failed','expired','refunded') NOT NULL DEFAULT 'created',
        needs_manual_refund TINYINT(1) NOT NULL DEFAULT 0,
        refund_id VARCHAR(64) DEFAULT NULL,
        failure_reason VARCHAR(255) DEFAULT NULL,
        expires_at DATETIME NOT NULL,
        paid_at DATETIME DEFAULT NULL,
        refunded_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_seat_orders_txnid (txnid),
        KEY idx_seat_orders_seat_status (seat_key, status),
        KEY idx_seat_orders_expires (status, expires_at),
        KEY idx_seat_orders_mihpayid (payu_mihpayid),
        KEY idx_seat_orders_email (email),
        KEY idx_seat_orders_enrollment_id (enrollment_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($ordersSql)) {
        error_log('WeNext seat_orders schema setup failed: ' . $conn->error);
        return false;
    }

    $fkRes = $conn->query(
        "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seat_orders' AND CONSTRAINT_NAME = 'fk_seat_orders_enrollment'"
    );
    if ($fkRes && $fkRes->num_rows === 0) {
        // Ensure enrollment_id index exists before adding FK
        $idxCheck = $conn->query("SHOW INDEX FROM seat_orders WHERE Key_name = 'idx_seat_orders_enrollment_id'");
        if ($idxCheck && $idxCheck->num_rows === 0) {
            $conn->query('ALTER TABLE seat_orders ADD KEY idx_seat_orders_enrollment_id (enrollment_id)');
        }
        $conn->query(
            'ALTER TABLE seat_orders
             ADD CONSTRAINT fk_seat_orders_enrollment
             FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE SET NULL'
        );
    }

    $ordColsRes = $conn->query('SHOW COLUMNS FROM seat_orders');
    if ($ordColsRes) {
        $ordCols = [];
        while ($r = $ordColsRes->fetch_assoc()) {
            $ordCols[$r['Field']] = true;
        }
        if (!isset($ordCols['payment_link_id'])) {
            $conn->query('ALTER TABLE seat_orders ADD COLUMN payment_link_id VARCHAR(64) DEFAULT NULL AFTER payu_mihpayid');
        }
        if (!isset($ordCols['payment_link_url'])) {
            $conn->query('ALTER TABLE seat_orders ADD COLUMN payment_link_url VARCHAR(500) DEFAULT NULL AFTER payment_link_id');
        }
        if (!isset($ordCols['plan_code'])) {
            $conn->query('ALTER TABLE seat_orders ADD COLUMN plan_code VARCHAR(16) DEFAULT NULL AFTER plan_tier');
        }
    }

    $auditSql = "CREATE TABLE IF NOT EXISTS payment_audit_logs (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        order_id BIGINT UNSIGNED DEFAULT NULL,
        txnid VARCHAR(40) NOT NULL,
        event_type VARCHAR(50) NOT NULL,
        old_status VARCHAR(20) DEFAULT NULL,
        new_status VARCHAR(20) DEFAULT NULL,
        gateway_status VARCHAR(40) DEFAULT NULL,
        payload_summary TEXT DEFAULT NULL,
        ip_address VARCHAR(45) DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_audit_txnid (txnid),
        KEY idx_audit_order_id (order_id),
        KEY idx_audit_event (event_type)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($auditSql)) {
        error_log('WeNext payment_audit_logs schema setup failed: ' . $conn->error);
        return false;
    }

    $rateSql = "CREATE TABLE IF NOT EXISTS rate_limits (
        rate_key VARCHAR(80) NOT NULL PRIMARY KEY,
        hits INT UNSIGNED NOT NULL DEFAULT 1,
        window_start DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($rateSql)) {
        error_log('WeNext rate_limits schema setup failed: ' . $conn->error);
        return false;
    }

    $feePaySql = "CREATE TABLE IF NOT EXISTS student_fee_payments (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        txnid VARCHAR(64) NOT NULL,
        enrollment_id INT NOT NULL,
        month_no TINYINT UNSIGNED NOT NULL,
        amount_inr DECIMAL(10,2) NOT NULL,
        gateway_mode ENUM('test','live') NOT NULL DEFAULT 'test',
        status ENUM('created','pending','paid','failed') NOT NULL DEFAULT 'created',
        payu_mihpayid VARCHAR(80) DEFAULT NULL,
        payment_link_id VARCHAR(120) DEFAULT NULL,
        payment_link_url VARCHAR(500) DEFAULT NULL,
        paid_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_student_fee_txnid (txnid),
        KEY idx_student_fee_enrollment (enrollment_id, month_no, status),
        CONSTRAINT fk_student_fee_enrollment FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!$conn->query($feePaySql)) {
        error_log('WeNext student_fee_payments schema setup failed: ' . $conn->error);
        return false;
    }

    $ready = true;
    return true;
}

function ensureStudentPortalSchema(mysqli $conn): bool
{
    static $ready = false;
    if ($ready || isSchemaV2Ready($conn)) {
        $ready = true;
        return true;
    }

    if (!ensureEnrollmentCodeSchema($conn) || !ensurePaymentSchema($conn)) {
        return false;
    }

    $sql = "CREATE TABLE IF NOT EXISTS student_pro_profiles (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        enrollment_id INT NOT NULL,
        upgrade_status ENUM('none','requested','approved','rejected') NOT NULL DEFAULT 'none',
        upgrade_requested_at DATETIME DEFAULT NULL,
        upgrade_approved_at DATETIME DEFAULT NULL,
        upgrade_fee_collected_inr DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        upgrade_notes VARCHAR(255) DEFAULT NULL,
        pro_tools_status ENUM('pending','active') NOT NULL DEFAULT 'pending',
        pro_tools_notes VARCHAR(500) DEFAULT NULL,
        pro_tool_name VARCHAR(120) DEFAULT NULL,
        pro_tool_login_url VARCHAR(255) DEFAULT NULL,
        pro_tool_username VARCHAR(190) DEFAULT NULL,
        pro_tool_secret VARCHAR(255) DEFAULT NULL,
        batch_start_date DATE DEFAULT NULL,
        m1_paid_inr DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        m1_status ENUM('due','paid') NOT NULL DEFAULT 'due',
        m1_paid_at DATE DEFAULT NULL,
        m2_paid_inr DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        m2_status ENUM('upcoming','due','paid') NOT NULL DEFAULT 'upcoming',
        m2_paid_at DATE DEFAULT NULL,
        m3_paid_inr DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        m3_status ENUM('upcoming','due','paid') NOT NULL DEFAULT 'upcoming',
        m3_paid_at DATE DEFAULT NULL,
        linkedin_url VARCHAR(255) DEFAULT NULL,
        ats_resume_status ENUM('not_submitted','in_review','approved') NOT NULL DEFAULT 'not_submitted',
        mentor_feedback TEXT DEFAULT NULL,
        milestones_json LONGTEXT DEFAULT NULL,
        nudge_dismissed_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_student_pro_enrollment (enrollment_id),
        KEY idx_student_pro_upgrade (upgrade_status),
        CONSTRAINT fk_student_pro_enrollment FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($sql)) {
        error_log('WeNext student_pro_profiles schema setup failed: ' . $conn->error);
        return false;
    }

    $proColsRes = $conn->query('SHOW COLUMNS FROM student_pro_profiles');
    if ($proColsRes) {
        $proCols = [];
        while ($r = $proColsRes->fetch_assoc()) {
            $proCols[$r['Field']] = true;
        }
        if (!isset($proCols['pro_tool_name'])) {
            $conn->query('ALTER TABLE student_pro_profiles ADD COLUMN pro_tool_name VARCHAR(120) DEFAULT NULL AFTER pro_tools_notes');
        }
        if (!isset($proCols['pro_tool_login_url'])) {
            $conn->query('ALTER TABLE student_pro_profiles ADD COLUMN pro_tool_login_url VARCHAR(255) DEFAULT NULL AFTER pro_tool_name');
        }
        if (!isset($proCols['pro_tool_username'])) {
            $conn->query('ALTER TABLE student_pro_profiles ADD COLUMN pro_tool_username VARCHAR(190) DEFAULT NULL AFTER pro_tool_login_url');
        }
        if (!isset($proCols['pro_tool_secret'])) {
            $conn->query('ALTER TABLE student_pro_profiles ADD COLUMN pro_tool_secret VARCHAR(255) DEFAULT NULL AFTER pro_tool_username');
        }
        $monthlyAlter = [
            'batch_start_date' => 'DATE DEFAULT NULL AFTER pro_tool_secret',
            'm1_paid_inr'      => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER batch_start_date',
            'm1_status'        => "ENUM('due','paid') NOT NULL DEFAULT 'due' AFTER m1_paid_inr",
            'm1_paid_at'       => 'DATE DEFAULT NULL AFTER m1_status',
            'm2_paid_inr'      => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER m1_paid_at',
            'm2_status'        => "ENUM('upcoming','due','paid') NOT NULL DEFAULT 'upcoming' AFTER m2_paid_inr",
            'm2_paid_at'       => 'DATE DEFAULT NULL AFTER m2_status',
            'm3_paid_inr'      => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER m2_paid_at',
            'm3_status'        => "ENUM('upcoming','due','paid') NOT NULL DEFAULT 'upcoming' AFTER m3_paid_inr",
            'm3_paid_at'       => 'DATE DEFAULT NULL AFTER m3_status',
        ];
        foreach ($monthlyAlter as $col => $def) {
            if (!isset($proCols[$col])) {
                $conn->query("ALTER TABLE student_pro_profiles ADD COLUMN {$col} {$def}");
            }
        }
    }

    $notifSql = "CREATE TABLE IF NOT EXISTS student_notifications (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        enrollment_id INT NOT NULL,
        title VARCHAR(160) NOT NULL,
        message TEXT NOT NULL,
        type ENUM('fee_due','fee_overdue','general') NOT NULL DEFAULT 'fee_due',
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_notif_enrollment (enrollment_id, is_read, id),
        CONSTRAINT fk_notif_enrollment FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!$conn->query($notifSql)) {
        error_log('WeNext student_notifications schema setup failed: ' . $conn->error);
        return false;
    }

    $eCols = $conn->query("SHOW COLUMNS FROM enrollments LIKE 'profile_photo'");
    if ($eCols && $eCols->num_rows === 0) {
        $conn->query('ALTER TABLE enrollments ADD COLUMN profile_photo VARCHAR(255) DEFAULT NULL AFTER resume_path');
    }

    $pwHashCol = $conn->query("SHOW COLUMNS FROM enrollments LIKE 'portal_password_hash'");
    if ($pwHashCol && $pwHashCol->num_rows === 0) {
        $conn->query('ALTER TABLE enrollments ADD COLUMN portal_password_hash VARCHAR(255) DEFAULT NULL AFTER profile_photo');
    }

    $pwPlainCol = $conn->query("SHOW COLUMNS FROM enrollments LIKE 'portal_password'");
    if ($pwPlainCol && $pwPlainCol->num_rows === 0) {
        $conn->query('ALTER TABLE enrollments ADD COLUMN portal_password VARCHAR(255) DEFAULT NULL AFTER portal_password_hash');
    }

    $pwChangedCol = $conn->query("SHOW COLUMNS FROM enrollments LIKE 'password_changed_at'");
    if ($pwChangedCol && $pwChangedCol->num_rows === 0) {
        $conn->query('ALTER TABLE enrollments ADD COLUMN password_changed_at DATETIME DEFAULT NULL AFTER portal_password_hash');
    }

    $profReqSql = "CREATE TABLE IF NOT EXISTS student_profile_requests (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        enrollment_id INT NOT NULL,
        status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
        previous_data_json LONGTEXT NOT NULL,
        requested_data_json LONGTEXT NOT NULL,
        admin_note VARCHAR(255) DEFAULT NULL,
        reviewed_by VARCHAR(80) DEFAULT NULL,
        reviewed_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_prof_req_enrollment (enrollment_id, status, id),
        CONSTRAINT fk_prof_req_enrollment FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!$conn->query($profReqSql)) {
        error_log('WeNext student_profile_requests schema setup failed: ' . $conn->error);
        return false;
    }

    $feePaySql = "CREATE TABLE IF NOT EXISTS student_fee_payments (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        txnid VARCHAR(64) NOT NULL,
        enrollment_id INT NOT NULL,
        month_no TINYINT UNSIGNED NOT NULL,
        amount_inr DECIMAL(10,2) NOT NULL,
        gateway_mode ENUM('test','live') NOT NULL DEFAULT 'test',
        status ENUM('created','pending','paid','failed') NOT NULL DEFAULT 'created',
        payu_mihpayid VARCHAR(80) DEFAULT NULL,
        payment_link_id VARCHAR(120) DEFAULT NULL,
        payment_link_url VARCHAR(500) DEFAULT NULL,
        paid_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_student_fee_txnid (txnid),
        KEY idx_student_fee_enrollment (enrollment_id, month_no, status),
        CONSTRAINT fk_student_fee_enrollment FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!$conn->query($feePaySql)) {
        error_log('WeNext student_fee_payments schema setup failed: ' . $conn->error);
        return false;
    }

    $ready = true;
    return true;
}
