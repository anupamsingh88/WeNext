<?php
session_start();
/* ===== ADMIN DASHBOARD (Index.php) ===== */

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login');
    exit;
}

require_once __DIR__ . '/../db.php';
if (function_exists('ensureEnrollmentCodeSchema')) {
    ensureEnrollmentCodeSchema($conn);
}

/*
$logo        = '../assets/image/wenextlogo.png?v=' . (@filemtime(__DIR__ . '/../assets/image/wenextlogo.png') ?: 1);
*/
$brandConfig = require __DIR__ . '/../config.php';
$logo = '../' . $brandConfig['logo_src'];
$pageTitle   = 'WeNext Admin Dashboard';
$websiteLink = '../home';

function h($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function tableExists(mysqli $conn, string $table): bool
{
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    return $result && $result->num_rows > 0;
}

$courses           = [];
$courseCount       = 0;
$featuredCount     = 0;
$categoryCount     = 0;
$enrollmentCount   = 0;
$courseEnrollStats = [];

if ($conn && tableExists($conn, 'courses')) {
    $res = $conn->query('SELECT id, title, slug, category, duration, featured FROM courses ORDER BY id ASC');
    if ($res) {
        $cats = [];
        while ($row = $res->fetch_assoc()) {
            $courses[] = $row;
            if ((int) ($row['featured'] ?? 0) === 1) {
                $featuredCount++;
            }
            $cat = trim((string) ($row['category'] ?? ''));
            if ($cat !== '') {
                $cats[$cat] = true;
            }
        }
        $courseCount   = count($courses);
        $categoryCount = count($cats);
    }
}

if ($conn && tableExists($conn, 'enrollments')) {
    $res = $conn->query('SELECT course, COUNT(*) AS total FROM enrollments GROUP BY course');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $courseName = trim((string) ($row['course'] ?? ''));
            $normalizedCourse = $courseName !== '' ? $courseName : 'Unassigned / Other';
            $cnt = (int) ($row['total'] ?? 0);
            $courseEnrollStats[$normalizedCourse] = ($courseEnrollStats[$normalizedCourse] ?? 0) + $cnt;
            $enrollmentCount += $cnt;
        }
    }
}

/* Build unified course breakdown: registered courses first, then any extra/legacy enrolled course names */
$courseFilters = [];
foreach ($courses as $c) {
    $t = trim((string) ($c['title'] ?? ''));
    if ($t !== '') {
        $courseFilters[$t] = $courseEnrollStats[$t] ?? 0;
    }
}
foreach ($courseEnrollStats as $cName => $cnt) {
    if (!isset($courseFilters[$cName])) {
        $courseFilters[$cName] = $cnt;
    }
}

$stats = [
    [
        'id'      => 'statCourses',
        'label'   => 'Total Courses',
        'value'   => $courseCount,
        'caption' => 'Click to manage catalog',
        'href'    => 'courses?view=all',
    ],
    [
        'id'      => 'statFeatured',
        'label'   => 'Featured',
        'value'   => $featuredCount,
        'caption' => 'Priority tracks',
        'href'    => 'courses?view=all',
    ],
    [
        'id'      => 'statCategories',
        'label'   => 'Categories',
        'value'   => $categoryCount,
        'caption' => 'Course groups',
        'href'    => '#courseOverview',
    ],
    [
        'id'      => 'statEnrolled',
        'label'   => 'Enrolled Students',
        'value'   => $enrollmentCount,
        'caption' => 'Click to open enrollments',
        'href'    => 'enrollments',
    ],
];

$quickActions = [
    ['enrollments',                          'users', 'View all enrollments',  'Filter course-wise & inspect student details.'],
    ['courses',                              'book',  'Courses & images',      'Add courses, upload photos & edit syllabus.'],
    ['team',                                 'users', 'Team & mentors',        'Edit trainer roles, experience & hover bio.'],
    ['site-content',                          'list',  'Hero & studio content', 'Edit schedule, simulator, quotes & skills.'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($pageTitle) ?></title>
    <link rel="icon" type="image/png" href="../assets/image/favicon.png?v=<?= @filemtime(__DIR__ . '/../assets/image/favicon.png') ?: 1 ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body {
            min-height: 100vh;
            margin: 0;
            font-family: "Plus Jakarta Sans", system-ui, -apple-system, sans-serif;
            background: var(--bg);
            color: var(--text);
        }
        a { text-decoration: none; color: inherit; }

        /* Topbar */
        .topbar {
            background: rgba(255, 255, 255, 0.92);
            border-bottom: 1px solid var(--line);
            backdrop-filter: blur(12px);
            position: sticky;
            top: 0;
            z-index: 60;
        }
        .topbar-inner {
            max-width: 1280px;
            margin: 0 auto;
            padding: 12px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }
        .brand { display: inline-flex; align-items: center; gap: 12px; }
        .brand-logo { display: block; height: 48px; width: auto; }
        .brand-pill {
            font: 700 11px "JetBrains Mono", monospace;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            padding: 4px 10px;
            border-radius: 999px;
            background: var(--coral-soft);
            color: var(--coral-text);
            border: 1px solid rgba(179, 146, 111, 0.35);
        }
        .top-nav { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
        .top-nav a {
            padding: 8px 13px;
            border-radius: 10px;
            font-size: 0.88rem;
            font-weight: 700;
            color: var(--muted);
            transition: background 0.18s, color 0.18s;
        }
        .top-nav a:hover { background: #fff; color: var(--prussian); }
        .top-nav a.is-active { background: var(--prussian); color: #fff; }
        .top-right { display: flex; align-items: center; gap: 10px; }
        .user-chip {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 5px 12px 5px 6px;
            border-radius: 999px;
            background: #fff;
            border: 1px solid var(--line);
            font-size: 0.82rem;
            font-weight: 700;
        }
        .avatar {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: var(--prussian);
            color: var(--wheat);
            font-weight: 800;
            font-size: 0.78rem;
        }
        .logout-btn {
            padding: 8px 13px;
            border-radius: 10px;
            border: 1px solid var(--line);
            background: #fff;
            font-weight: 700;
            font-size: 0.85rem;
            color: var(--prussian);
            transition: border-color 0.2s, background 0.2s;
        }
        .logout-btn:hover { border-color: var(--lion); background: var(--coral-soft); }

        /* Page & Hero */
        .page { max-width: 1280px; margin: 0 auto; padding: 26px 24px 64px; display: grid; gap: 22px; }
        .hero {
            background: linear-gradient(135deg, var(--prussian) 0%, #063858 60%, #09496F 100%);
            border-radius: 24px;
            padding: 30px 32px;
            color: #fff;
            position: relative;
            overflow: hidden;
            box-shadow: 0 18px 38px -18px rgba(3, 42, 66, 0.45);
        }
        .hero::after {
            content: "";
            position: absolute;
            width: 280px;
            height: 280px;
            right: -70px;
            top: -110px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(240, 216, 182, 0.22), transparent 68%);
            pointer-events: none;
        }
        .hero-inner {
            position: relative;
            z-index: 1;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            flex-wrap: wrap;
        }
        .hero-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font: 700 11px "JetBrains Mono", monospace;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--wheat);
            margin-bottom: 8px;
        }
        .hero-eyebrow i { width: 7px; height: 7px; border-radius: 50%; background: #4ADE80; box-shadow: 0 0 0 3px rgba(74, 222, 128, 0.24); }
        .hero h1 { margin: 0 0 6px; font-size: clamp(1.7rem, 3vw, 2.35rem); font-weight: 800; letter-spacing: -0.04em; color: #fff; }
        .hero p { margin: 0; color: rgba(240, 240, 220, 0.82); font-size: 0.96rem; max-width: 580px; }
        .hero-actions { display: flex; gap: 10px; flex-wrap: wrap; }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 16px;
            border-radius: 12px;
            font-weight: 700;
            font-size: 0.88rem;
            border: 1px solid transparent;
            transition: transform 0.18s, background 0.18s, border-color 0.18s;
        }
        .btn:hover { transform: translateY(-1px); }
        .btn-lion { background: var(--lion); color: #fff; box-shadow: 0 10px 20px -10px rgba(179, 146, 111, 0.7); }
        .btn-lion:hover { background: var(--lion-hover); }
        .btn-ghost { background: rgba(255, 255, 255, 0.1); border-color: rgba(255, 255, 255, 0.22); color: #fff; }
        .btn-ghost:hover { background: rgba(255, 255, 255, 0.18); }
        .btn-outline { background: #fff; border-color: var(--line); color: var(--prussian); }
        .btn-outline:hover { border-color: var(--lion); background: var(--coral-soft); }

        /* Interactive Stat Cards */
        .stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
        .stat-card {
            display: flex;
            flex-direction: column;
            padding: 20px 22px;
            border-radius: 18px;
            background: var(--card);
            border: 1px solid var(--line);
            box-shadow: 0 8px 20px -14px rgba(3, 42, 66, 0.18);
            transition: transform 0.2s, border-color 0.2s, box-shadow 0.2s;
        }
        .stat-card:hover {
            transform: translateY(-3px);
            border-color: var(--lion);
            box-shadow: 0 16px 30px -16px rgba(3, 42, 66, 0.22);
        }
        .stat-card.is-highlight {
            background: linear-gradient(145deg, #FFFFFF 0%, #FBF4E8 100%);
            border-color: rgba(179, 146, 111, 0.48);
        }
        .stat-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
        .stat-label { font-size: 0.78rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; color: var(--muted); }
        .stat-arrow {
            width: 28px;
            height: 28px;
            border-radius: 8px;
            display: grid;
            place-items: center;
            background: rgba(3, 42, 66, 0.06);
            color: var(--prussian);
            font-size: 0.9rem;
            transition: background 0.2s, color 0.2s, transform 0.2s;
        }
        .stat-card:hover .stat-arrow { background: var(--prussian); color: #fff; transform: translate(1px, -1px); }
        .stat-value {
            margin: 12px 0 6px;
            font-size: clamp(1.9rem, 3vw, 2.5rem);
            font-weight: 800;
            letter-spacing: -0.04em;
            color: var(--prussian);
            line-height: 1;
        }
        .stat-caption { font-size: 0.82rem; font-weight: 600; color: var(--muted); }
        .stat-card.is-highlight .stat-caption { color: var(--lion-text); }

        /* Panels */
        .bottom-grid { display: grid; grid-template-columns: 1.15fr 0.85fr; gap: 22px; }
        .panel {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 22px;
            box-shadow: 0 10px 26px -18px rgba(3, 42, 66, 0.2);
            overflow: hidden;
        }
        .panel-head {
            padding: 20px 24px;
            background: #fff;
            border-bottom: 1px solid var(--line);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
        }
        .panel-head h2 { margin: 0; font-size: 1.25rem; font-weight: 800; letter-spacing: -0.03em; color: var(--prussian); }
        .panel-body { padding: 22px 24px; }

        .course-cards { display: grid; gap: 12px; }
        .course-stat-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding: 15px 16px;
            border-radius: 15px;
            background: #fff;
            border: 1px solid var(--line);
            transition: border-color 0.18s, transform 0.18s, box-shadow 0.18s;
        }
        .course-stat-row:hover {
            border-color: var(--lion);
            transform: translateY(-2px);
            box-shadow: 0 10px 22px -16px rgba(3, 42, 66, 0.25);
        }
        .course-stat-info strong { display: block; font-size: 0.96rem; color: var(--prussian); }
        .course-stat-info small { color: var(--muted); font-weight: 600; font-size: 0.8rem; }
        .course-stat-bar-wrap { flex: 1; max-width: 160px; height: 8px; border-radius: 999px; background: var(--beige); overflow: hidden; }
        .course-stat-bar { height: 100%; border-radius: 999px; background: linear-gradient(90deg, var(--prussian), var(--lion)); }
        .course-stat-num {
            font: 700 12.5px "JetBrains Mono", monospace;
            padding: 5px 11px;
            border-radius: 999px;
            background: var(--coral-soft);
            color: var(--coral-text);
            white-space: nowrap;
        }

        .quick-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .quick-card {
            display: flex;
            flex-direction: column;
            padding: 16px;
            border-radius: 15px;
            background: #fff;
            border: 1px solid var(--line);
            transition: transform 0.18s, border-color 0.18s, box-shadow 0.18s;
        }
        .quick-card:hover { transform: translateY(-2px); border-color: var(--lion); box-shadow: 0 10px 22px -16px rgba(3, 42, 66, 0.25); }
        .quick-card svg { width: 22px; height: 22px; stroke: var(--lion-text); fill: none; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
        .quick-card strong { margin-top: 10px; font-size: 0.96rem; color: var(--prussian); }
        .quick-card span { margin-top: 4px; font-size: 0.82rem; color: var(--muted); line-height: 1.45; }

        @media (max-width: 1020px) {
            .stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .bottom-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 640px) {
            .page, .topbar-inner { padding-left: 16px; padding-right: 16px; }
            .stats, .quick-grid { grid-template-columns: 1fr; }
            .course-stat-bar-wrap { display: none; }
        }
    </style>
    <link rel="stylesheet" href="assets/admin-responsive.css?v=<?= @filemtime(__DIR__ . '/assets/admin-responsive.css') ?: 1 ?>">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="dashboard">
                <?php /*
                <img class="brand-logo" src="<?= h($logo) ?>" alt="WeNext" width="649" height="218">
                */ ?>
                <img class="brand-logo" src="<?= h($logo) ?>" alt="<?= h($brandConfig['logo_alt']) ?>" width="<?= (int) $brandConfig['logo_width'] ?>" height="<?= (int) $brandConfig['logo_height'] ?>">
                <span class="brand-pill">Admin</span>
            </a>
            <nav class="top-nav" aria-label="Admin navigation">
                <a href="dashboard" class="is-active">Dashboard</a>
                <a href="enrollments">Enrolled Students</a>
                <a href="courses">Courses</a>
                <a href="team">Team &amp; Mentors</a>
                <a href="site-content">Site Content</a>
                <a href="<?= h($websiteLink) ?>" target="_blank" rel="noopener noreferrer">Live Site &nearr;</a>
            </nav>
            <div class="top-right">
                <div class="user-chip">
                    <span class="avatar"><?= h(strtoupper(substr((string) ($_SESSION['admin_username'] ?? 'A'), 0, 1))) ?></span>
                    <span><?= h($_SESSION['admin_username'] ?? 'admin') ?></span>
                </div>
                <a href="logout" class="logout-btn">Logout</a>
            </div>
        </div>
    </header>

    <main class="page">
        <section class="hero">
            <div class="hero-inner">
                <div>
                    <span class="hero-eyebrow"><i></i> Live Admissions &amp; Catalog Control</span>
                    <h1>Welcome back, <?= h($_SESSION['admin_username'] ?? 'admin') ?>.</h1>
                    <p>Manage courses, inspect course-wise enrollment numbers, or open the interactive student explorer.</p>
                </div>
                <div class="hero-actions">
                    <a href="enrollments" class="btn btn-lion">Enrolled Students (<?= (int) $enrollmentCount ?>) &rarr;</a>
                    <a href="courses" class="btn btn-ghost">Manage Courses</a>
                </div>
            </div>
        </section>

        <!-- Clickable Stat Cards -->
        <section class="stats" aria-label="Dashboard summary">
            <?php foreach ($stats as $s): ?>
                <a href="<?= h($s['href']) ?>" id="<?= h($s['id']) ?>" class="stat-card <?= $s['id'] === 'statEnrolled' ? 'is-highlight' : '' ?>">
                    <div class="stat-top">
                        <span class="stat-label"><?= h($s['label']) ?></span>
                        <span class="stat-arrow" aria-hidden="true">&rarr;</span>
                    </div>
                    <div class="stat-value"><?= (int) $s['value'] ?></div>
                    <span class="stat-caption"><?= h($s['caption']) ?></span>
                </a>
            <?php endforeach; ?>
        </section>

        <!-- Course Breakdown + Quick Actions -->
        <section class="bottom-grid" id="courseOverview">
            <div class="panel">
                <div class="panel-head">
                    <h2>Course-Wise Enrollment</h2>
                    <a href="enrollments" class="btn btn-outline">View All &rarr;</a>
                </div>
                <div class="panel-body">
                    <div class="course-cards">
                        <?php $maxCourseCount = max(1, ...array_values($courseFilters ?: [1])); ?>
                        <?php foreach ($courseFilters as $cName => $cCount):
                            $pct = (int) round(($cCount / $maxCourseCount) * 100);
                            $courseUrl = 'enrollments?course=' . rawurlencode($cName);
                            ?>
                            <a href="<?= h($courseUrl) ?>" class="course-stat-row">
                                <div class="course-stat-info">
                                    <strong><?= h($cName) ?></strong>
                                    <small>Click to view enrolled students &rarr;</small>
                                </div>
                                <div class="course-stat-bar-wrap" aria-hidden="true">
                                    <div class="course-stat-bar" style="width: <?= $pct ?>%;"></div>
                                </div>
                                <span class="course-stat-num"><?= (int) $cCount ?> enrolled</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="panel">
                <div class="panel-head">
                    <h2>Quick Actions</h2>
                </div>
                <div class="panel-body">
                    <div class="quick-grid">
                        <?php
                        $quickSvgs = [
                            'book'  => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
                            'list'  => '<svg viewBox="0 0 24 24" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>',
                            'users' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
                            'grid'  => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>',
                        ];
                        foreach ($quickActions as [$link, $icon, $title, $desc]): ?>
                            <a href="<?= h($link) ?>" class="quick-card">
                                <?= $quickSvgs[$icon] ?? $quickSvgs['book'] ?>
                                <strong><?= h($title) ?></strong>
                                <span><?= h($desc) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </section>
    </main>
    <script src="assets/admin-nav.js?v=<?= @filemtime(__DIR__ . '/assets/admin-nav.js') ?: 1 ?>"></script>
</body>
</html>
