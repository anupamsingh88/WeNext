<?php
session_start();

/* ===== ENROLLMENTS.PHP (ADMIN) ===== */
if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login');
    exit;
}

require_once __DIR__ . '/../db.php';

if (!ensureEnrollmentCodeSchema($conn)) {
    http_response_code(500);
    exit('Enrollment records are unavailable.');
}

$pageFile = 'enrollments';
/*
$logo     = '../assets/image/wenextlogo.png?v=' . (@filemtime(__DIR__ . '/../assets/image/wenextlogo.png') ?: 1);
*/
$brandConfig = require __DIR__ . '/../config.php';
$logo = '../' . $brandConfig['logo_src'];

$navLinks = [
    'dashboard'       => 'Dashboard',
    'enrollments' => 'Enrollments',
    'courses'     => 'Courses',
    'team'        => 'Team & Mentors',
    'site-content' => 'Site Content',
    '../home'    => 'Live Site',
    'logout'      => 'Logout',
];

if (!function_exists('h')) {
    function h($value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

function safeValue($value): string
{
    return trim((string) ($value ?? ''));
}

/* Load initial URL filter values so bookmarked/shared links pre-filter cleanly */
$initialFilters = [
    'course'   => safeValue($_GET['course'] ?? ''),
    'location' => safeValue($_GET['location'] ?? ''),
    'status'   => safeValue($_GET['status'] ?? ''),
    'search'   => safeValue($_GET['search'] ?? ''),
];

$allEnrollments    = [];
$courseEnrollStats = [];
$locations         = [];
$statuses          = [];
$courses           = [];
$loadFailed        = false;

$cRes = $conn->query('SELECT title FROM courses ORDER BY id ASC');
if ($cRes) {
    while ($cRow = $cRes->fetch_assoc()) {
        $title = safeValue($cRow['title'] ?? '');
        if ($title !== '') {
            $courses[] = $title;
        }
    }
}

$sql = 'SELECT id, enrollment_code, full_name, email, phone, Qualification, course, plan_tier, resume_path, current_status, Current_location, Completion_year, consent, created_at
        FROM enrollments
        ORDER BY id DESC';
$res = $conn->query($sql);
if ($res === false) {
    error_log('Enrollments query failed: ' . $conn->error);
    $loadFailed = true;
} else {
    while ($row = $res->fetch_assoc()) {
        $courseName = safeValue($row['course'] ?? '');
        $normalizedCourse = $courseName !== '' ? $courseName : 'Unassigned / Other';
        $row['course_display'] = $normalizedCourse;
        $allEnrollments[] = $row;

        $courseEnrollStats[$normalizedCourse] = ($courseEnrollStats[$normalizedCourse] ?? 0) + 1;

        $loc = safeValue($row['Current_location'] ?? '');
        if ($loc !== '') {
            $locations[$loc] = true;
        }
        $st = safeValue($row['current_status'] ?? '');
        if ($st !== '') {
            $statuses[$st] = true;
        }
    }
}

$courseFilters = [];
foreach ($courses as $title) {
    $courseFilters[$title] = $courseEnrollStats[$title] ?? 0;
}
foreach ($courseEnrollStats as $cName => $cnt) {
    if (!isset($courseFilters[$cName])) {
        $courseFilters[$cName] = $cnt;
    }
}

$locationOptions = array_keys($locations);
sort($locationOptions, SORT_NATURAL | SORT_FLAG_CASE);
$statusOptions = array_keys($statuses);
sort($statusOptions, SORT_NATURAL | SORT_FLAG_CASE);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enrollments | WeNext Admin</title>
    <link rel="icon" type="image/png" href="../assets/image/favicon.png?v=<?= @filemtime(__DIR__ . '/../assets/image/favicon.png') ?: 1 ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        * { box-sizing: border-box; }
        body {
            min-height: 100vh;
            margin: 0;
            background: var(--bg);
            color: var(--text);
            font-family: "Plus Jakarta Sans", system-ui, -apple-system, sans-serif;
        }
        a { text-decoration: none; color: inherit; }
        button, input, select { font-family: inherit; }

        .topbar {
            background: rgba(255, 255, 255, 0.92);
            border-bottom: 1px solid var(--line);
            backdrop-filter: blur(12px);
            position: sticky;
            top: 0;
            z-index: 60;
        }
        .topbar-inner {
            max-width: 1320px;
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
        .nav-links { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
        .nav-links a {
            padding: 8px 13px;
            border-radius: 10px;
            font-size: 0.88rem;
            font-weight: 700;
            color: var(--muted);
            transition: background 0.18s, color 0.18s;
        }
        .nav-links a:hover { background: #fff; color: var(--prussian); }
        .nav-links a.is-active { background: var(--prussian); color: #fff; }

        .shell { max-width: 1320px; margin: 0 auto; padding: 24px 24px 64px; }
        .panel {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 22px;
            box-shadow: 0 10px 26px -18px rgba(3, 42, 66, 0.2);
            overflow: hidden;
        }
        .panel-head {
            padding: 20px 24px;
            border-bottom: 1px solid var(--line);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            background: #fff;
        }
        .panel-title-wrap { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        .panel-head h1 { margin: 0; font-size: 1.35rem; font-weight: 800; letter-spacing: -0.03em; color: var(--prussian); }
        .count-pill {
            font: 700 12px "JetBrains Mono", monospace;
            padding: 5px 11px;
            border-radius: 999px;
            background: var(--prussian);
            color: var(--wheat);
        }
        .panel-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .panel-body { padding: 22px 24px; display: grid; gap: 18px; }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 9px 14px;
            border-radius: 11px;
            font-weight: 700;
            font-size: 0.86rem;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--prussian);
            cursor: pointer;
            transition: background 0.18s, border-color 0.18s, transform 0.18s;
        }
        .btn:hover { border-color: var(--lion); background: var(--coral-soft); transform: translateY(-1px); }
        .btn-lion { background: var(--lion); border-color: var(--lion); color: #fff; }
        .btn-lion:hover { background: var(--lion-hover); border-color: var(--lion-hover); }

        .course-tabs { display: flex; flex-wrap: wrap; gap: 8px; }
        .course-tab {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 14px;
            border-radius: 999px;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--prussian);
            font-size: 0.85rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.18s ease;
        }
        .course-tab:hover { border-color: var(--lion); background: var(--coral-soft); }
        .course-tab.is-active { background: var(--prussian); border-color: var(--prussian); color: #fff; }
        .course-tab-count {
            font: 700 11px "JetBrains Mono", monospace;
            padding: 2px 8px;
            border-radius: 999px;
            background: rgba(3, 42, 66, 0.08);
            color: var(--prussian);
        }
        .course-tab.is-active .course-tab-count { background: rgba(240, 216, 182, 0.22); color: var(--wheat); }

        .filter-bar {
            display: grid;
            grid-template-columns: 1.5fr 1fr 1fr auto;
            gap: 10px;
            align-items: center;
        }
        .ctl-input, .ctl-select {
            width: 100%;
            height: 42px;
            padding: 0 13px;
            border-radius: 11px;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--prussian);
            font-size: 0.88rem;
            font-weight: 600;
        }
        .ctl-input:focus, .ctl-select:focus {
            outline: none;
            border-color: var(--lion);
            box-shadow: 0 0 0 3px var(--focus-ring);
        }

        .table-wrap { overflow-x: auto; border: 1px solid var(--line); border-radius: 16px; background: #fff; }
        table { width: 100%; border-collapse: collapse; min-width: 980px; }
        th, td { padding: 13px 14px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: middle; }
        th {
            background: #F6F4E8;
            color: var(--prussian);
            font-size: 0.74rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }
        td { font-size: 0.88rem; }
        tbody tr { cursor: pointer; transition: background 0.14s ease; }
        tbody tr:hover { background: #FFFBF2; }
        tbody tr:last-child td { border-bottom: 0; }
        .mono-id { font: 700 12px "JetBrains Mono", monospace; color: var(--lion-text); white-space: nowrap; }
        .course-chip {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 999px;
            background: var(--teal-soft);
            color: var(--prussian);
            font-size: 0.78rem;
            font-weight: 700;
        }
        .row-action {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 8px;
            background: var(--beige);
            font-size: 0.78rem;
            font-weight: 700;
            color: var(--prussian);
        }
        tbody tr:hover .row-action { background: var(--prussian); color: #fff; }
        .muted { color: var(--muted); }
        .empty { padding: 34px 20px; color: var(--muted); text-align: center; font-weight: 600; }
        .error-box { padding: 14px 16px; border-radius: 12px; border: 1px solid #F2B1A1; background: #FFF0EC; color: #9A3D2B; font-weight: 700; }

        /* Slide-Over Drawer */
        .drawer-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(2, 29, 46, 0.52);
            backdrop-filter: blur(4px);
            z-index: 90;
            opacity: 0;
            transition: opacity 0.22s ease;
        }
        .drawer-backdrop.is-open { opacity: 1; }
        .drawer {
            position: fixed;
            top: 0;
            right: 0;
            bottom: 0;
            width: min(490px, 100vw);
            background: var(--card);
            z-index: 100;
            display: flex;
            flex-direction: column;
            box-shadow: -20px 0 50px rgba(2, 29, 46, 0.35);
            transform: translateX(100%);
            transition: transform 0.26s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .drawer.is-open { transform: translateX(0); }
        .drawer-head {
            padding: 20px 24px;
            background: var(--prussian);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
        }
        .drawer-head-left { display: flex; align-items: center; gap: 14px; min-width: 0; }
        .drawer-avatar {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            display: grid;
            place-items: center;
            background: var(--wheat);
            color: var(--prussian);
            font-weight: 800;
            font-size: 1.1rem;
            flex: none;
        }
        .drawer-head h3 { margin: 0; font-size: 1.2rem; font-weight: 800; color: #fff; }
        .drawer-id {
            display: inline-block;
            margin-top: 4px;
            font: 700 11.5px "JetBrains Mono", monospace;
            padding: 3px 9px;
            border-radius: 999px;
            background: rgba(240, 216, 182, 0.18);
            color: var(--wheat);
        }
        .drawer-close {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            border: 1px solid rgba(255, 255, 255, 0.22);
            background: rgba(255, 255, 255, 0.08);
            color: #fff;
            font-size: 1.3rem;
            cursor: pointer;
            display: grid;
            place-items: center;
        }
        .drawer-body { padding: 22px 24px; overflow-y: auto; flex: 1; display: grid; gap: 18px; align-content: start; }
        .drawer-quick-actions { display: flex; flex-wrap: wrap; gap: 8px; }
        .detail-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .detail-box { padding: 12px 14px; border-radius: 13px; background: #fff; border: 1px solid var(--line); }
        .detail-box.full { grid-column: 1 / -1; }
        .detail-box small { display: block; font-size: 0.72rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.07em; color: var(--muted); margin-bottom: 4px; }
        .detail-box strong { display: block; font-size: 0.94rem; color: var(--prussian); word-break: break-word; }
        .drawer-foot { padding: 14px 24px; border-top: 1px solid var(--line); background: #fff; display: flex; align-items: center; justify-content: space-between; gap: 10px; }
        .drawer-pos { font: 700 12px "JetBrains Mono", monospace; color: var(--muted); }

        @media (max-width: 860px) { .filter-bar { grid-template-columns: 1fr 1fr; } }
        @media (max-width: 560px) {
            .shell, .topbar-inner { padding-left: 16px; padding-right: 16px; }
            .panel-body { padding: 16px; }
            .filter-bar, .detail-grid { grid-template-columns: 1fr; }
        }
    </style>
    <link rel="stylesheet" href="assets/admin-responsive.css?v=<?= @filemtime(__DIR__ . '/assets/admin-responsive.css') ?: 1 ?>">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="dashboard">
                <?php /*
                <img class="brand-logo" src="<?= h($logo) ?>" alt="WeNext" width="1082" height="363">
                */ ?>
                <img class="brand-logo" src="<?= h($logo) ?>" alt="<?= h($brandConfig['logo_alt']) ?>" width="<?= (int) $brandConfig['logo_width'] ?>" height="<?= (int) $brandConfig['logo_height'] ?>">
                <span class="brand-pill">Enrollments</span>
            </a>
            <nav class="nav-links" aria-label="Admin navigation">
                <?php foreach ($navLinks as $file => $label): ?>
                    <a href="<?= h($file) ?>" class="<?= $file === $pageFile ? 'is-active' : '' ?>"><?= h($label) ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
    </header>

    <main class="shell">
        <section class="panel">
            <div class="panel-head">
                <div class="panel-title-wrap">
                    <h1>Student Enrollments</h1>
                    <span class="count-pill" id="visibleCountPill"><?= count($allEnrollments) ?> total</span>
                </div>
                <div class="panel-actions">
                    <button type="button" class="btn" id="exportCsvBtn">Export CSV</button>
                    <a href="dashboard" class="btn">&larr; Dashboard</a>
                </div>
            </div>

            <div class="panel-body">
                <?php if ($loadFailed): ?>
                    <div class="error-box" role="alert">Records could not be loaded. Please check the server error log.</div>
                <?php else: ?>
                    <!-- Course-Wise Interactive Tabs -->
                    <div class="course-tabs" id="courseTabs" role="tablist" aria-label="Course filter">
                        <button type="button" class="course-tab <?= $initialFilters['course'] === '' ? 'is-active' : '' ?>" data-course="">
                            <span>All Courses</span>
                            <span class="course-tab-count"><?= count($allEnrollments) ?></span>
                        </button>
                        <?php foreach ($courseFilters as $cName => $cCount): ?>
                            <button type="button" class="course-tab <?= strcasecmp($initialFilters['course'], $cName) === 0 ? 'is-active' : '' ?>" data-course="<?= h($cName) ?>">
                                <span><?= h($cName) ?></span>
                                <span class="course-tab-count"><?= (int) $cCount ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <!-- Live Search & Dropdowns -->
                    <div class="filter-bar">
                        <input id="liveSearch" class="ctl-input" type="search" value="<?= h($initialFilters['search']) ?>" placeholder="Search name, Student ID, phone, email, qualification..." aria-label="Search enrollments">
                        <select id="mobileCourseFilter" class="ctl-select adm-mobile-course-select" aria-label="Course filter">
                            <option value="">All Courses (<?= count($allEnrollments) ?>)</option>
                            <?php foreach ($courseFilters as $cName => $cCount): ?>
                                <option value="<?= h($cName) ?>" <?= strcasecmp($initialFilters['course'], $cName) === 0 ? 'selected' : '' ?>><?= h($cName) ?> (<?= (int) $cCount ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <select id="filterLocation" class="ctl-select" aria-label="Location filter">
                            <option value="">All Locations</option>
                            <?php foreach ($locationOptions as $loc): ?>
                                <option value="<?= h($loc) ?>" <?= strcasecmp($initialFilters['location'], $loc) === 0 ? 'selected' : '' ?>><?= h($loc) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select id="filterStatus" class="ctl-select" aria-label="Status filter">
                            <option value="">All Status</option>
                            <?php foreach ($statusOptions as $st): ?>
                                <option value="<?= h($st) ?>" <?= strcasecmp($initialFilters['status'], $st) === 0 ? 'selected' : '' ?>><?= h($st) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn" id="resetFiltersBtn">Reset</button>
                    </div>

                    <!-- Interactive Table -->
                    <div class="table-wrap" id="tableWrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Student ID</th>
                                    <th>Name</th>
                                    <th>Course</th>
                                    <th>Phone</th>
                                    <th>Email</th>
                                    <th>Location</th>
                                    <th>Status</th>
                                    <th>Qualification</th>
                                    <th>Resume</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="enrollmentsTbody"></tbody>
                        </table>
                    </div>
                    <div class="empty" id="emptyMsg" hidden>No records found for the selected filters.</div>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <!-- Slide-Over Student Detail Drawer -->
    <div class="drawer-backdrop" id="drawerBackdrop" hidden></div>
    <aside class="drawer" id="studentDrawer" role="dialog" aria-modal="true" aria-labelledby="drawerName" hidden>
        <div class="drawer-head">
            <div class="drawer-head-left">
                <div class="drawer-avatar" id="drawerAvatar">ST</div>
                <div>
                    <h3 id="drawerName">Student Name</h3>
                    <span class="drawer-id" id="drawerCode">WKT-2026</span>
                </div>
            </div>
            <button type="button" class="drawer-close" id="drawerClose" aria-label="Close student details">&times;</button>
        </div>
        <div class="drawer-body">
            <div class="drawer-quick-actions">
                <a class="btn btn-lion" id="drawerCallLink" href="#">Call Student</a>
                <a class="btn" id="drawerMailLink" href="#">Send Email</a>
                <button type="button" class="btn" id="drawerCopyPhone">Copy Phone</button>
                <button type="button" class="btn" id="drawerCopyEmail">Copy Email</button>
            </div>
            <div class="detail-grid" id="drawerDetails"></div>
        </div>
        <div class="drawer-foot">
            <button type="button" class="btn" id="drawerPrevBtn">&larr; Previous</button>
            <span class="drawer-pos" id="drawerPos">1 of 1</span>
            <button type="button" class="btn" id="drawerNextBtn">Next &rarr;</button>
        </div>
    </aside>

    <script id="enrollmentsJson" type="application/json"><?= json_encode($allEnrollments, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
    <script>
        (() => {
            const rawEl = document.getElementById('enrollmentsJson');
            const allRows = rawEl ? JSON.parse(rawEl.textContent || '[]') : [];

            const tbody = document.getElementById('enrollmentsTbody');
            const tableWrap = document.getElementById('tableWrap');
            const emptyMsg = document.getElementById('emptyMsg');
            const countPill = document.getElementById('visibleCountPill');
            const searchInput = document.getElementById('liveSearch');
            const locationSelect = document.getElementById('filterLocation');
            const statusSelect = document.getElementById('filterStatus');
            const resetBtn = document.getElementById('resetFiltersBtn');
            const exportBtn = document.getElementById('exportCsvBtn');
            const courseTabs = Array.from(document.querySelectorAll('#courseTabs .course-tab'));
            const mobileCourseSelect = document.getElementById('mobileCourseFilter');

            const drawer = document.getElementById('studentDrawer');
            const backdrop = document.getElementById('drawerBackdrop');
            const drawerClose = document.getElementById('drawerClose');
            const drawerAvatar = document.getElementById('drawerAvatar');
            const drawerName = document.getElementById('drawerName');
            const drawerCode = document.getElementById('drawerCode');
            const drawerDetails = document.getElementById('drawerDetails');
            const drawerCallLink = document.getElementById('drawerCallLink');
            const drawerMailLink = document.getElementById('drawerMailLink');
            const drawerCopyPhone = document.getElementById('drawerCopyPhone');
            const drawerCopyEmail = document.getElementById('drawerCopyEmail');
            const drawerPrevBtn = document.getElementById('drawerPrevBtn');
            const drawerNextBtn = document.getElementById('drawerNextBtn');
            const drawerPos = document.getElementById('drawerPos');

            if (!tbody) return;

            let activeCourse = <?= json_encode($initialFilters['course'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?> || '';
            let filteredRows = allRows.slice();
            let activeIndex = -1;

            const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[c]));

            const initials = (name) => {
                const parts = String(name || 'ST').trim().split(/\s+/).filter(Boolean);
                return ((parts[0]?.[0] || 'S') + (parts[1]?.[0] || parts[0]?.[1] || '')).toUpperCase();
            };

            function render() {
                const q = (searchInput.value || '').trim().toLowerCase();
                const loc = (locationSelect.value || '').trim().toLowerCase();
                const st = (statusSelect.value || '').trim().toLowerCase();

                filteredRows = allRows.filter((r) => {
                    if (activeCourse !== '' && String(r.course_display || '').toLowerCase() !== activeCourse.toLowerCase()) return false;
                    if (loc !== '' && String(r.Current_location || '').trim().toLowerCase() !== loc) return false;
                    if (st !== '' && String(r.current_status || '').trim().toLowerCase() !== st) return false;
                    if (q !== '') {
                        const hay = [
                            r.enrollment_code, r.full_name, r.email, r.phone,
                            r.Qualification, r.course_display, r.plan_tier, r.current_status,
                            r.Current_location, r.Completion_year
                        ].join(' ').toLowerCase();
                        if (!hay.includes(q)) return false;
                    }
                    return true;
                });

                countPill.textContent = `${filteredRows.length} total`;

                if (filteredRows.length === 0) {
                    tableWrap.hidden = true;
                    emptyMsg.hidden = false;
                    tbody.innerHTML = '';
                    return;
                }

                tableWrap.hidden = false;
                emptyMsg.hidden = true;

                tbody.innerHTML = filteredRows.map((r, idx) => `
                    <tr data-idx="${idx}">
                        <td class="mono-id">${esc(r.enrollment_code || '-')}</td>
                        <td><strong>${esc(r.full_name || '-')}</strong></td>
                        <td><span class="course-chip">${esc(r.course_display)}</span></td>
                        <td>${esc(r.phone || '-')}</td>
                        <td class="muted">${esc(r.email || '-')}</td>
                        <td>${esc(r.Current_location || '-')}</td>
                        <td>${esc(r.current_status || '-')}</td>
                        <td>${esc(r.Qualification || '-')}</td>
                        <td>${r.resume_path ? `<a class="course-chip" href="download-resume?id=${Number(r.id)}" target="_blank" rel="noopener" onclick="event.stopPropagation()">Download</a>` : '<span class="muted">-</span>'}</td>
                        <td><span class="row-action">Details &rarr;</span></td>
                    </tr>
                `).join('');
            }

            function openDrawer(idx) {
                if (idx < 0 || idx >= filteredRows.length) return;
                activeIndex = idx;
                const r = filteredRows[idx];

                drawerAvatar.textContent = initials(r.full_name);
                drawerName.textContent = r.full_name || 'Student';
                drawerCode.textContent = r.enrollment_code || ('Record #' + r.id);

                const phone = String(r.phone || '').trim();
                const email = String(r.email || '').trim();
                drawerCallLink.href = phone ? `tel:${phone}` : '#';
                drawerMailLink.href = email ? `mailto:${email}` : '#';
                drawerCopyPhone.dataset.copy = phone;
                drawerCopyEmail.dataset.copy = email;
                drawerCopyPhone.textContent = 'Copy Phone';
                drawerCopyEmail.textContent = 'Copy Email';

                drawerDetails.innerHTML = `
                    <div class="detail-box full"><small>Enrolled Course</small><strong>${esc(r.course_display)}</strong></div>
                    <div class="detail-box full"><small>Selected Training Plan</small><strong>${esc(r.plan_tier || 'Standard / Counseling')}</strong></div>
                    <div class="detail-box full"><small>Uploaded Resume / CV</small><strong>${r.resume_path ? `<a class="btn btn-lion" href="download-resume?id=${Number(r.id)}" target="_blank" rel="noopener" style="margin-top:4px;display:inline-flex">Download Resume</a>` : 'Not uploaded'}</strong></div>
                    <div class="detail-box"><small>Phone Number</small><strong>${esc(phone || '-')}</strong></div>
                    <div class="detail-box"><small>Email Address</small><strong>${esc(email || '-')}</strong></div>
                    <div class="detail-box"><small>Qualification</small><strong>${esc(r.Qualification || '-')}</strong></div>
                    <div class="detail-box"><small>Current Status</small><strong>${esc(r.current_status || '-')}</strong></div>
                    <div class="detail-box"><small>Location</small><strong>${esc(r.Current_location || '-')}</strong></div>
                    <div class="detail-box"><small>Completion Year</small><strong>${esc(r.Completion_year || '-')}</strong></div>
                    <div class="detail-box"><small>Consent</small><strong>${Number(r.consent) === 1 ? 'Confirmed' : 'No'}</strong></div>
                    <div class="detail-box"><small>Enrolled On</small><strong>${esc(r.created_at || '-')}</strong></div>
                `;

                drawerPos.textContent = `${idx + 1} of ${filteredRows.length}`;
                drawerPrevBtn.disabled = idx <= 0;
                drawerNextBtn.disabled = idx >= filteredRows.length - 1;

                backdrop.hidden = false;
                drawer.hidden = false;
                requestAnimationFrame(() => {
                    backdrop.classList.add('is-open');
                    drawer.classList.add('is-open');
                });
            }

            function closeDrawer() {
                backdrop.classList.remove('is-open');
                drawer.classList.remove('is-open');
                setTimeout(() => {
                    backdrop.hidden = true;
                    drawer.hidden = true;
                }, 240);
            }

            courseTabs.forEach((btn) => {
                btn.addEventListener('click', () => {
                    activeCourse = btn.dataset.course || '';
                    courseTabs.forEach((b) => b.classList.toggle('is-active', b === btn));
                    if (mobileCourseSelect) mobileCourseSelect.value = activeCourse;
                    render();
                });
            });

            if (mobileCourseSelect) {
                mobileCourseSelect.addEventListener('change', () => {
                    activeCourse = mobileCourseSelect.value || '';
                    courseTabs.forEach((b) => {
                        b.classList.toggle('is-active', (b.dataset.course || '').toLowerCase() === activeCourse.toLowerCase());
                    });
                    render();
                });
            }

            [searchInput, locationSelect, statusSelect].forEach((el) => {
                el.addEventListener('input', render);
                el.addEventListener('change', render);
            });

            resetBtn.addEventListener('click', () => {
                searchInput.value = '';
                locationSelect.value = '';
                statusSelect.value = '';
                activeCourse = '';
                if (mobileCourseSelect) mobileCourseSelect.value = '';
                courseTabs.forEach((b, i) => b.classList.toggle('is-active', i === 0));
                render();
            });

            tbody.addEventListener('click', (e) => {
                const tr = e.target.closest('tr[data-idx]');
                if (tr) openDrawer(Number(tr.dataset.idx));
            });

            drawerClose.addEventListener('click', closeDrawer);
            backdrop.addEventListener('click', closeDrawer);
            drawerPrevBtn.addEventListener('click', () => openDrawer(activeIndex - 1));
            drawerNextBtn.addEventListener('click', () => openDrawer(activeIndex + 1));

            document.addEventListener('keydown', (e) => {
                if (drawer.hidden) return;
                if (e.key === 'Escape') closeDrawer();
                if (e.key === 'ArrowLeft' && activeIndex > 0) openDrawer(activeIndex - 1);
                if (e.key === 'ArrowRight' && activeIndex < filteredRows.length - 1) openDrawer(activeIndex + 1);
            });

            [drawerCopyPhone, drawerCopyEmail].forEach((btn) => {
                btn.addEventListener('click', async () => {
                    const val = btn.dataset.copy || '';
                    if (!val) return;
                    try {
                        await navigator.clipboard.writeText(val);
                        const orig = btn.textContent;
                        btn.textContent = 'Copied!';
                        setTimeout(() => { btn.textContent = orig; }, 1400);
                    } catch (_) {}
                });
            });

            exportBtn.addEventListener('click', () => {
                if (!filteredRows.length) return;
                const headers = ['Student ID', 'Full Name', 'Email', 'Phone', 'Qualification', 'Course', 'Training Plan', 'Resume Uploaded', 'Status', 'Location', 'Completion Year', 'Enrolled At'];
                const csvCell = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
                const lines = [
                    headers.map(csvCell).join(','),
                    ...filteredRows.map((r) => [
                        r.enrollment_code || '', r.full_name, r.email, r.phone,
                        r.Qualification, r.course_display, r.plan_tier || '',
                        r.resume_path ? 'Yes' : 'No', r.current_status,
                        r.Current_location, r.Completion_year, r.created_at
                    ].map(csvCell).join(','))
                ];
                const blob = new Blob([lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
                const a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = `wenext-enrollments-${new Date().toISOString().slice(0, 10)}.csv`;
                a.click();
                URL.revokeObjectURL(a.href);
            });

            render();
        })();
    </script>
    <script src="assets/admin-nav.js?v=<?= @filemtime(__DIR__ . '/assets/admin-nav.js') ?: 1 ?>"></script>
</body>
</html>
