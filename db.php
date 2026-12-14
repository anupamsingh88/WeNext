<?php
// Database connection & automatic schema setup for WeNext (MySQL / utf8mb4).
$host = 'localhost';
$username = 'root';
$password = 'mysql'; // Enter your MySQL password here if you have one.
// $host = 'localhost';
// $username = 'root';
// $password = 'mysql'; // Enter your MySQL password here if you have one.
// $host = 'localhost';
// $username = 'upcds';
// $password = 'Upcds@321'; // Enter your MySQL password here if you have one.
$database = 'codenest'; // Change this to the exact database name in phpMyAdmin.

mysqli_report(MYSQLI_REPORT_OFF);
$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    error_log('WeNext database connection failed: ' . $conn->connect_error);
    http_response_code(500);
    exit('Database connection failed. Check db.php settings.');
}

$conn->set_charset('utf8mb4');

function ensureEnrollmentCodeSchema(mysqli $conn): bool
{
    $columnsResult = $conn->query('SHOW COLUMNS FROM enrollments');
    if (!$columnsResult) {
        error_log('WeNext enrollment column check failed: ' . $conn->error);
        return false;
    }

    $hasEnrollmentCode = false;
    $hasPlanTier = false;
    $hasResumePath = false;
    while ($row = $columnsResult->fetch_assoc()) {
        if ($row['Field'] === 'enrollment_code') {
            $hasEnrollmentCode = true;
        } elseif ($row['Field'] === 'plan_tier') {
            $hasPlanTier = true;
        } elseif ($row['Field'] === 'resume_path') {
            $hasResumePath = true;
        }
    }

    if (
        !$hasEnrollmentCode
        && !$conn->query('ALTER TABLE enrollments ADD COLUMN enrollment_code VARCHAR(20) DEFAULT NULL')
    ) {
        error_log('WeNext enrollment ID column setup failed: ' . $conn->error);
        return false;
    }

    if (!$hasPlanTier) {
        $conn->query('ALTER TABLE enrollments ADD COLUMN plan_tier VARCHAR(60) DEFAULT NULL AFTER course');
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
    if ($checked) {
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
            'image' => 'assets/image/team-mem/samarth.jpeg',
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
            'image' => 'assets/image/team-mem/vivek.jpeg',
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
            'image' => 'assets/image/team-mem/Ankur.jpeg',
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
            'image' => 'assets/image/team-mem/Anupam.jpeg',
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
            'image' => 'assets/image/team-mem/roshan.jpeg',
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
            'image' => 'assets/image/team-mem/suraj.jpeg',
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
