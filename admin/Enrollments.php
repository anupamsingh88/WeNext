<?php
session_start();

/* ===== ENROLLMENTS.PHP (ADMIN) ===== */
if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login');
    exit;
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/includes/enrollment-views.php';
require_once __DIR__ . '/includes/cleanup-helper.php';

if (!ensureEnrollmentCodeSchema($conn) || !ensurePaymentSchema($conn) || !ensureStudentPortalSchema($conn)) {
    http_response_code(500);
    exit('Enrollment records are unavailable.');
}

$pageFile = 'enrollments';
$activeNav = 'enrollments';
$brandConfig = require __DIR__ . '/../config.php';
$activeBrand = loadBrandLogo($conn ?? null, $brandConfig);
$logo = '../' . $activeBrand['logo_src'];
$brandConfig['logo_alt'] = $activeBrand['logo_alt'];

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
$requestedView = strtolower(safeValue($_GET['view'] ?? ''));
$activeEnrollView = $requestedView === 'enquiry' ? 'enquiry' : 'confirmed';
$bookingType = $activeEnrollView === 'confirmed' ? 'seat_lock' : 'enquiry';

$enrollCsrf = $_SESSION['enroll_csrf_token'] ?? '';
if (!is_string($enrollCsrf) || $enrollCsrf === '') {
    $enrollCsrf = bin2hex(random_bytes(32));
    $_SESSION['enroll_csrf_token'] = $enrollCsrf;
}

$enrollNotice = (string) ($_SESSION['enroll_notice'] ?? '');
$enrollError  = (string) ($_SESSION['enroll_error'] ?? '');
$undoEnrollId = (int) ($_SESSION['enroll_undo_id'] ?? 0);
unset($_SESSION['enroll_notice'], $_SESSION['enroll_error'], $_SESSION['enroll_undo_id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    $token  = (string) ($_POST['csrf_token'] ?? '');
    $retView = strtolower(trim((string) ($_POST['view'] ?? $activeEnrollView))) === 'enquiry' ? 'enquiry' : 'confirmed';
    if (!hash_equals($enrollCsrf, $token)) {
        $_SESSION['enroll_error'] = 'Session expired. Please refresh and try again.';
    } elseif ($action === 'trash_enrollment') {
        $tid = (int) ($_POST['id'] ?? 0);
        $res = trashEnrollment($conn, $tid);
        if ($res['ok']) {
            $_SESSION['enroll_notice'] = $res['message'];
            $_SESSION['enroll_undo_id'] = $tid;
        } else {
            $_SESSION['enroll_error'] = $res['message'];
        }
    } elseif ($action === 'restore_enrollment') {
        $rid = (int) ($_POST['id'] ?? 0);
        $res = restoreEnrollment($conn, $rid);
        $_SESSION[$res['ok'] ? 'enroll_notice' : 'enroll_error'] = $res['message'];
    }
    header('Location: enrollments?view=' . urlencode($retView));
    exit;
}
// Preserve bookmarks from the former plan-specific sidebar links.
$requestedPlan = safeValue($_GET['plan'] ?? $requestedView);
$selectedPlan = $activeEnrollView === 'confirmed' && in_array($requestedPlan, ['3000', '5000'], true)
    ? $requestedPlan : '';

$initialFilters = [
    'course'   => safeValue($_GET['course'] ?? ''),
    'location' => safeValue($_GET['location'] ?? ''),
    'status'   => safeValue($_GET['status'] ?? ''),
    'search'   => safeValue($_GET['search'] ?? ''),
];

$viewEnrollments   = [];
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

$sql = 'SELECT e.id, e.enrollment_code, e.booking_type, e.status, e.seat_lock_amount, e.total_fee_inr, e.full_name, e.email, e.phone, e.Qualification, e.college,
               COALESCE(c.title, CAST(e.course AS CHAR)) AS course,
               COALESCE(cf.display_name, \'Need counseling on plan\') AS plan_tier,
               CASE WHEN cf.plan_type = \'pro\' THEN \'5000\' WHEN cf.plan_type = \'basic\' THEN \'3000\' ELSE NULL END AS plan_code,
               e.web_stack, e.resume_path, e.current_status, e.Current_location, e.Completion_year, e.consent, e.created_at,
               COALESCE(p.upgrade_status, \'none\') AS upgrade_status,
               (SELECT COUNT(*) FROM student_profile_requests r WHERE r.enrollment_id = e.id AND r.status = \'pending\') AS pending_profile_reqs
        FROM enrollments e
        LEFT JOIN courses c ON c.id = e.course
        LEFT JOIN course_fees cf ON cf.id = e.fee_id
        LEFT JOIN student_pro_profiles p ON p.enrollment_id = e.id
        WHERE ' . ($activeEnrollView === 'confirmed' ? confirmedBookingSqlCondition('e') : "e.booking_type = 'enquiry'") . ' AND e.deleted_at IS NULL
        ORDER BY e.id DESC';
$stmt = $conn->prepare($sql);
$res = false;
if ($stmt) {
    if ($stmt->execute()) {
        $res = $stmt->get_result();
    }
    $stmt->close();
}
if ($res === false) {
    error_log('Enrollments query failed: ' . $conn->error);
    $loadFailed = true;
} else {
    while ($row = $res->fetch_assoc()) {
        $courseName = safeValue($row['course'] ?? '');
        $normalizedCourse = $courseName !== '' ? $courseName : 'Unassigned / Other';
        $row['course_display'] = $normalizedCourse;
        $row['plan_bucket'] = resolveEnrollmentPlan($row);
        $viewEnrollments[] = $row;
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
    $matchedTotal = 0;
    foreach ($courseEnrollStats as $cName => $cnt) {
        if (strcasecmp($cName, $title) === 0 || stripos($cName, $title . ' (') === 0) {
            $matchedTotal += $cnt;
        }
    }
    $courseFilters[$title] = $matchedTotal;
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
    <title><?= h(ADMIN_STUDENT_VIEWS[$activeEnrollView]) ?> | WeNext Admin</title>
    <link rel="icon" type="image/webp" href="../assets/image/favicon.webp?v=<?= @filemtime(__DIR__ . '/../assets/image/favicon.webp') ?: 1 ?>">
    <link rel="stylesheet" href="../assets/css/fonts.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <link rel="stylesheet" href="assets/admin-ui.css?v=<?= @filemtime(__DIR__ . '/assets/admin-ui.css') ?: 1 ?>">
    <style>
        .plan-filter label { position: relative; display: flex; }
        .plan-filter input { position: absolute; width: 1px; height: 1px; opacity: 0; }
        .plan-filter input:focus-visible + span { outline: 2px solid var(--teal); outline-offset: -2px; }
        .filter-toggle:is([aria-expanded="true"], .has-filters) { color: var(--prussian); background: #e5eff8; border-color: #91acbd; }
        .extra-filters:not([hidden]) {
            display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 12px;
            padding: 0 var(--gutter) 16px;
        }
        .extra-filters label { display: grid; gap: 6px; min-width: 0; font-size: 13px; font-weight: 700; }
        .filter-summary:not([hidden]) {
            display: flex; align-items: center; gap: 12px; justify-content: space-between;
            padding: 0 var(--gutter) 12px; color: var(--muted); font-size: 13px;
        }
        .list-reset { margin-left: auto; flex: none; }
        .record-list tbody tr { cursor: pointer; }
        .record-list th:first-child { width: 20%; }
        .record-list th:nth-child(3) { width: 21%; }
        .record-list th:nth-child(5) { width: 122px; }
        .record-list th:last-child { width: 134px; }
        .record-list :is(.mono-id, .plan-info) { color: var(--muted); }
        .plan-info em { font-style: normal; color: #116645; font-weight: 700; }
        .resume-actions { display: flex; align-items: center; }
        .resume-actions > * { display: inline-flex; align-items: center; min-height: 36px; color: #23587c; }
        .resume-actions button { cursor: pointer; background: none; border: 0; padding: 0; font-size: 13px; font-family: inherit; font-weight: 700; }
        .resume-actions button:hover { text-decoration: underline; }
        .resume-actions a { width: 36px; justify-content: center; border-radius: 8px; }
        .resume-actions a:hover { background: #e5eff8; }
        .resume-actions svg { width: 16px; height: 16px; fill: none; stroke: currentColor; stroke-width: 1.8; }
        .muted { color: var(--muted); font-size: 13px; }
        .list-pages { display: flex; gap: 8px; align-items: center; padding: 16px var(--gutter); border-top: 1px solid var(--line); }
        .list-pages span { margin-right: auto; color: var(--muted); font-size: 13px; }
        @container workspace (width < 970px) {
            .record-list tbody tr {
                grid-template-columns: minmax(0,1fr) minmax(0,1fr) auto;
                grid-template-areas: "student contact action" "course profile resume";
            }
            .col-student { grid-area: student; }
            .col-action { grid-area: action; }
            .col-resume { grid-area: resume; justify-self: end; }
            .col-contact { grid-area: contact; }
            .col-course { grid-area: course; }
            .col-meta { grid-area: profile; }
        }
        @container workspace (width < 560px) {
            .record-list tbody tr {
                grid-template-columns: minmax(0,1fr) auto;
                grid-template-areas: "student action" "course course" "contact contact" "profile resume";
                font-size: 13px;
            }
            .plan-filter .section-tab { flex-wrap: wrap; }
            .extra-filters:not([hidden]) { grid-template-columns: minmax(0,1fr); }
            .filter-toggle { padding-inline: 10px; font-size: 13px; }
            .list-tools select { padding-inline: 6px; font-size: 14px; }
            .list-pages .btn { padding-inline: 8px; }
        }
        @container workspace (width < 360px) {
            .filter-bar { grid-template-columns: minmax(0,1fr); }
            .plan-filter .section-tab { flex-direction: column; }
        }

        /* Resume Preview Modal */
        .r-modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(2, 29, 46, 0.6);
            backdrop-filter: blur(4px);
            z-index: 120;
            display: grid;
            place-items: center;
            padding: 18px;
        }
        .r-modal-backdrop[hidden] { display: none; }
        .r-modal {
            width: min(920px, 100%);
            height: min(86vh, 820px);
            background: #fff;
            border-radius: 18px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            box-shadow: 0 24px 60px rgba(2, 29, 46, 0.45);
        }
        .r-modal-head {
            padding: 14px 18px;
            background: var(--prussian);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .r-modal-head h3 { margin: 0; font-size: 1rem; font-weight: 800; color: #fff; }
        .r-modal-actions { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        .r-modal-body { flex: 1; background: #F1F5F9; display: grid; place-items: center; position: relative; min-height: 0; }
        .r-modal-frame { width: 100%; height: 100%; border: 0; display: block; }
        .r-modal-fallback { padding: 32px 24px; text-align: center; max-width: 440px; display: grid; gap: 14px; justify-items: center; }
        .r-modal-fallback p { margin: 0; color: var(--muted); font-size: 0.92rem; }
        .drawer[hidden] { display: none; }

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

        .drawer, .r-modal { overflow-wrap: anywhere; }
        .drawer-close { flex: none; }
        .drawer-head-left > div:last-child, .detail-box { min-width: 0; }
        .drawer-body { grid-template-columns: minmax(0, 1fr); }
        .r-modal-body { overflow: auto; }
        body:has(.drawer:not([hidden]), .r-modal-backdrop:not([hidden])) { overflow: hidden; }
        @media (max-width: 560px) {
            .drawer-head, .drawer-body, .drawer-foot { padding: 16px; }
            .drawer-foot .btn { padding: 8px; font-size: 13px; }
            .drawer-quick-actions { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .drawer-quick-actions .btn { padding-inline: 6px; font-size: 13px; }
            .detail-grid { grid-template-columns: minmax(0, 1fr); }
            .r-modal-backdrop { padding: 10px; }
            .r-modal-head { padding: 12px; }
            .r-modal-actions .btn { padding-inline: 8px; }
        }
    </style>
</head>
<body>
    <?php require __DIR__ . '/includes/sidebar.php'; ?>

    <main class="adm-main">
        <div class="adm-container">
            <div class="page-head">
                <div>
                    <h1 class="page-heading"><?= h(ADMIN_STUDENT_VIEWS[$activeEnrollView]) ?></h1>
                    <p class="page-subtitle" id="visibleCountPill" role="status"></p>
                </div>
                <button type="button" class="btn" id="exportCsvBtn" disabled>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/></svg>
                    Export CSV
                </button>
            </div>

            <?php if ($enrollNotice !== ''): ?>
                <div class="notice" role="status" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
                    <span><?= h($enrollNotice) ?></span>
                    <?php if ($undoEnrollId > 0): ?>
                        <form method="post" action="enrollments?view=<?= h($activeEnrollView) ?>" style="display:flex;gap:8px;align-items:center;">
                            <input type="hidden" name="csrf_token" value="<?= h($enrollCsrf) ?>">
                            <input type="hidden" name="action" value="restore_enrollment">
                            <input type="hidden" name="view" value="<?= h($activeEnrollView) ?>">
                            <input type="hidden" name="id" value="<?= $undoEnrollId ?>">
                            <button type="submit" class="btn btn-sm btn-primary">Undo</button>
                            <a href="trash?tab=students" class="btn btn-sm">Open Trash</a>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($enrollError !== ''): ?>
                <div class="error-box" role="alert"><?= h($enrollError) ?></div>
            <?php endif; ?>

            <section class="panel">
                <?php if ($loadFailed): ?>
                    <div class="error-box" role="alert">Records could not be loaded. Please check the server error log.</div>
                <?php else: ?>
                    <?php if ($activeEnrollView === 'confirmed'): ?>
                        <div class="section-tabs plan-filter" role="radiogroup" aria-label="Fee plan">
                            <?php foreach (['' => 'All', '3000' => '₹3,000', '5000' => '₹5,000'] as $plan => $label): ?>
                                <label>
                                    <input type="radio" name="plan" value="<?= $plan ?>" <?= $selectedPlan === (string) $plan ? 'checked' : '' ?>>
                                    <span class="section-tab"><?= $label ?> <small></small></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <div class="filter-bar list-tools" role="search" aria-label="Find students">
                        <div class="list-search">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                            <input id="liveSearch" class="ctl-input" type="search" value="<?= h($initialFilters['search']) ?>" placeholder="Name, ID or phone" aria-label="Search students by name, ID, phone, email or qualification">
                        </div>
                        <select id="courseFilter" class="ctl-select" aria-label="Course">
                            <option value="">All courses</option>
                            <?php foreach ($courseFilters as $cName => $cCount): ?>
                                <option value="<?= h($cName) ?>" <?= strcasecmp($initialFilters['course'], $cName) === 0 ? 'selected' : '' ?>><?= h($cName) ?> (<?= (int) $cCount ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-primary filter-toggle" id="filterToggle" aria-controls="extraFilters" aria-expanded="false">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h4m4 0h10M3 17h10m4 0h4"/><circle cx="9" cy="7" r="2"/><circle cx="15" cy="17" r="2"/></svg>
                            <span>More filters</span>
                        </button>
                    </div>
                    <div id="extraFilters" class="extra-filters" hidden>
                        <label>Location
                            <select id="filterLocation" class="ctl-select">
                                <option value="">All locations</option>
                                <?php foreach ($locationOptions as $loc): ?>
                                    <option value="<?= h($loc) ?>" <?= strcasecmp($initialFilters['location'], $loc) === 0 ? 'selected' : '' ?>><?= h($loc) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>Student status
                            <select id="filterStatus" class="ctl-select">
                                <option value="">All statuses</option>
                                <?php foreach ($statusOptions as $st): ?>
                                    <option value="<?= h($st) ?>" <?= strcasecmp($initialFilters['status'], $st) === 0 ? 'selected' : '' ?>><?= h($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <div class="filter-summary" id="filterSummary" hidden>
                        <span id="appliedFilters"></span>
                        <button type="button" class="list-reset" id="resetFiltersBtn">Clear all filters</button>
                    </div>

                    <!-- Interactive Table -->
                    <div class="table-wrap" style="scroll-margin-top: 70px;" id="tableWrap">
                        <table class="record-list">
                            <thead>
                                <tr>
                                    <th scope="col">Student</th>
                                    <th scope="col">Course</th>
                                    <th scope="col">Contact</th>
                                    <th scope="col" class="col-meta">Profile</th>
                                    <th scope="col">Resume</th>
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody id="enrollmentsTbody"></tbody>
                        </table>
                    </div>
                    <nav class="list-pages" aria-label="Student pages" hidden>
                        <span role="status"></span>
                        <button class="btn btn-sm" type="button" id="pagePrev">Previous</button>
                        <button class="btn btn-sm" type="button" id="pageNext">Next</button>
                    </nav>
                    <div class="empty" id="emptyMsg" hidden>No records found for the selected filters.</div>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <!-- Slide-Over Student Detail Drawer -->
    <div class="drawer-backdrop" id="drawerBackdrop" hidden></div>
    <aside class="drawer" id="studentDrawer" role="dialog" aria-modal="true" aria-labelledby="drawerName" hidden>
        <div class="drawer-head">
            <div class="drawer-head-left">
                <div class="drawer-avatar" id="drawerAvatar">ST</div>
                <div>
                    <h3 id="drawerName">Student Name</h3>
                    <span class="drawer-id" id="drawerCode"></span>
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
            <form method="post" action="enrollments?view=<?= h($activeEnrollView) ?>" id="drawerTrashForm" style="padding-top:12px;border-top:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
                <input type="hidden" name="csrf_token" value="<?= h($enrollCsrf) ?>">
                <input type="hidden" name="action" value="trash_enrollment">
                <input type="hidden" name="view" value="<?= h($activeEnrollView) ?>">
                <input type="hidden" name="id" id="drawerTrashId" value="">
                <span class="muted" id="drawerTrashHint">Hide this record from the list. Restore anytime in Trash.</span>
                <button type="submit" class="btn btn-sm btn-danger" id="drawerTrashBtn">Move to Trash</button>
            </form>
        </div>
        <div class="drawer-foot">
            <button type="button" class="btn" id="drawerPrevBtn">&larr; Previous</button>
            <span class="drawer-pos" id="drawerPos">1 of 1</span>
            <button type="button" class="btn" id="drawerNextBtn">Next &rarr;</button>
        </div>
    </aside>

    <!-- Resume Preview Modal -->
    <div class="r-modal-backdrop" id="resumeModalBackdrop" hidden>
        <div class="r-modal" role="dialog" aria-modal="true" aria-labelledby="resumeModalTitle">
            <div class="r-modal-head">
                <h3 id="resumeModalTitle">Resume Preview</h3>
                <div class="r-modal-actions">
                    <a class="btn btn-sm" id="resumeModalNewTab" href="#" target="_blank" rel="noopener">Open in Tab</a>
                    <a class="btn btn-sm btn-lion" id="resumeModalDownload" href="#" target="_blank" rel="noopener">Download</a>
                    <button type="button" class="drawer-close" id="resumeModalClose" aria-label="Close resume preview">&times;</button>
                </div>
            </div>
            <div class="r-modal-body">
                <iframe class="r-modal-frame" id="resumeModalFrame" title="Student Resume Preview"></iframe>
                <div class="r-modal-fallback" id="resumeModalFallback" hidden>
                    <p>This resume file format cannot be previewed directly in the browser. You can download it to view.</p>
                    <a class="btn btn-lion" id="resumeModalFallbackDl" href="#" target="_blank" rel="noopener">Download Resume</a>
                </div>
            </div>
        </div>
    </div>

    <script id="enrollmentsJson" type="application/json"><?= json_encode($viewEnrollments, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
    <script>
        (() => {
            const rawEl = document.getElementById('enrollmentsJson');
            const allRows = rawEl ? JSON.parse(rawEl.textContent || '[]') : [];

            const tbody = document.getElementById('enrollmentsTbody');
            const tableWrap = document.getElementById('tableWrap');
            const emptyMsg = document.getElementById('emptyMsg');
            const countPill = document.getElementById('visibleCountPill');
            const searchInput = document.getElementById('liveSearch');
            const planOptions = [...document.querySelectorAll('.plan-filter input')];
            const locationSelect = document.getElementById('filterLocation');
            const statusSelect = document.getElementById('filterStatus');
            const resetBtn = document.getElementById('resetFiltersBtn');
            const exportBtn = document.getElementById('exportCsvBtn');
            const courseSelect = document.getElementById('courseFilter');
            const filterToggle = document.getElementById('filterToggle');
            const extraFilters = document.getElementById('extraFilters');
            const filterSummary = document.getElementById('filterSummary');
            const appliedFilters = document.getElementById('appliedFilters');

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
            const drawerTrashForm = document.getElementById('drawerTrashForm');
            const drawerTrashId = document.getElementById('drawerTrashId');
            const drawerTrashHint = document.getElementById('drawerTrashHint');
            const drawerTrashBtn = document.getElementById('drawerTrashBtn');

            const resumeBackdrop = document.getElementById('resumeModalBackdrop');
            const resumeTitle = document.getElementById('resumeModalTitle');
            const resumeFrame = document.getElementById('resumeModalFrame');
            const resumeFallback = document.getElementById('resumeModalFallback');
            const resumeFallbackDl = document.getElementById('resumeModalFallbackDl');
            const resumeNewTab = document.getElementById('resumeModalNewTab');
            const resumeDownload = document.getElementById('resumeModalDownload');
            const resumeClose = document.getElementById('resumeModalClose');

            if (!tbody) return;

            const extraSelects = [...extraFilters.querySelectorAll('select')];
            // A bookmarked course may have been renamed or have no students in this list.
            const requestedCourse = <?= json_encode($initialFilters['course'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
            if (requestedCourse && !courseSelect.value) {
                courseSelect.add(new Option(requestedCourse, requestedCourse, true, true));
            }
            let filteredRows = allRows.slice();
            let activeIndex = -1;

            const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[c]));

            const initials = (name) => {
                const parts = String(name || 'ST').trim().split(/\s+/).filter(Boolean);
                return ((parts[0]?.[0] || 'S') + (parts[1]?.[0] || parts[0]?.[1] || '')).toUpperCase();
            };

            function getPlanBucket(planTier) {
                const p = String(planTier || '').toLowerCase();
                if (p.includes('3000') || p.includes('3,000') || p.includes('foundation')) return '3000';
                if (p.includes('5000') || p.includes('5,000') || p.includes('pro')) return '5000';
                return 'other';
            }

            function openResumePreview(row) {
                if (!row || !row.resume_path) return;
                const id = Number(row.id);
                const previewUrl = `download-resume?id=${id}&preview=1`;
                const downloadUrl = `download-resume?id=${id}`;
                const isPdf = String(row.resume_path).toLowerCase().endsWith('.pdf');

                resumeTitle.textContent = `${row.full_name || 'Student'} — Resume`;
                resumeNewTab.href = previewUrl;
                resumeDownload.href = downloadUrl;
                resumeFallbackDl.href = downloadUrl;

                if (isPdf) {
                    resumeFrame.hidden = false;
                    resumeFallback.hidden = true;
                    resumeFrame.src = previewUrl;
                } else {
                    resumeFrame.hidden = true;
                    resumeFrame.src = 'about:blank';
                    resumeFallback.hidden = false;
                }
                resumeBackdrop.hidden = false;
            }

            function closeResumePreview() {
                resumeBackdrop.hidden = true;
                resumeFrame.src = 'about:blank';
            }

            function render() {
                const q = (searchInput.value || '').trim().toLowerCase();
                const activeCourse = courseSelect.value;
                const planFilter = planOptions.find(option => option.checked)?.value || '';
                const loc = (locationSelect.value || '').trim().toLowerCase();
                const st = (statusSelect.value || '').trim().toLowerCase();

                const matches = allRows.filter((r) => {
                    if (activeCourse !== '') {
                        const rowCourse = String(r.course_display || '').toLowerCase();
                        const targetCourse = activeCourse.toLowerCase();
                        if (rowCourse !== targetCourse && !rowCourse.startsWith(targetCourse + ' (')) return false;
                    }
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

                // Plan totals reflect the other filters, so switching plans is predictable.
                if (planOptions.length) {
                    const totals = { '': matches.length, '3000': 0, '5000': 0 };
                    for (const row of matches) {
                        if (row.plan_bucket) totals[row.plan_bucket]++;
                    }
                    for (const option of planOptions) {
                        option.nextElementSibling.querySelector('small').textContent = totals[option.value];
                    }
                }
                filteredRows = planFilter ? matches.filter(row => row.plan_bucket === planFilter) : matches;
                const total = allRows.length;
                const shown = filteredRows.length;
                updateFilterSummary();
                const noun = total === 1 ? 'record' : 'records';
                countPill.textContent = filterSummary.hidden ? `${total} ${noun}` : `${shown} of ${total} ${noun}`;
                exportBtn.disabled = shown === 0;
                emptyMsg.textContent = !total ? 'No records in this list yet.'
                    : planFilter && matches.length ? 'No bookings for this plan. Select All to see the other bookings.'
                    : 'No matches. Try another search or clear the filters.';
                page = 0;
                renderPage();
            }

            // Keep drawer navigation and CSV export scoped to the entire filtered set.
            const pageSize = 25;
            let page = 0;
            const pages = document.querySelector('.list-pages');
            const previous = document.getElementById('pagePrev');
            const next = document.getElementById('pageNext');
            function changePage(delta) {
                page += delta;
                renderPage();
                tableWrap.scrollIntoView({block: 'start'});
                tbody.querySelector('.row-action')?.focus({preventScroll: true});
            }
            previous.addEventListener('click', () => changePage(-1));
            next.addEventListener('click', () => changePage(1));

            function renderPage() {
                const start = page * pageSize;
                const end = Math.min(start + pageSize, filteredRows.length);
                pages.hidden = filteredRows.length <= pageSize;
                pages.querySelector('span').textContent = `${start + 1}–${end} of ${filteredRows.length}`;
                previous.disabled = page === 0;
                next.disabled = end === filteredRows.length;
                if (filteredRows.length === 0) {
                    tableWrap.hidden = true;
                    emptyMsg.hidden = false;
                    tbody.innerHTML = '';
                    return;
                }

                tableWrap.hidden = false;
                emptyMsg.hidden = true;

                tbody.innerHTML = filteredRows.slice(start, end).map((r, offset) => {
                    const idx = start + offset;
                    const metaParts = [r.Current_location, r.current_status].filter(Boolean).join(' · ');
                    const qual = r.Qualification ? `${r.Qualification}` : '';
                    const planBadge = r.plan_bucket === '3000' ? '₹3,000' : (r.plan_bucket === '5000' ? '₹5,000' : '');
                    const lockAmt = Number(r.seat_lock_amount || 0);
                    const resumeHtml = r.resume_path
                        ? `<div class="resume-actions">
                               <button type="button" class="js-preview-resume" data-idx="${idx}" aria-label="Preview resume for ${esc(r.full_name)}">Resume</button>
                               <a href="download-resume?id=${Number(r.id)}" target="_blank" rel="noopener" onclick="event.stopPropagation()" aria-label="Download resume for ${esc(r.full_name)}" title="Download resume">
                                   <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/></svg>
                               </a>
                           </div>`
                        : '<span class="muted">No resume</span>';
                    return `
                    <tr data-idx="${idx}">
                        <td class="col-student">
                            <div class="student-cell">
                                <strong>${esc(r.full_name || '-')}</strong>
                                <small class="mono-id">${esc(r.enrollment_code || '-')}</small>
                            </div>
                        </td>
                        <td class="col-course">
                            <span class="course-chip">${esc(r.course_display)}</span>
                            <?php if ($activeEnrollView === 'confirmed'): ?>
                            <small class="plan-info">
                                ${planBadge ? planBadge + ' plan' : ''}
                                ${lockAmt > 0 ? `<em>${planBadge ? ' · ' : ''}₹${lockAmt.toLocaleString('en-IN')} paid</em>` : ''}
                            </small>
                            <?php endif; ?>
                        </td>
                        <td class="col-contact">
                            <div class="contact-cell">
                                <span>${esc(r.phone || '-')}</span>
                                <small>${esc(r.email || '-')}</small>
                            </div>
                        </td>
                        <td class="col-meta">
                            <div class="meta-cell">
                                <span>${esc(metaParts || '-')}</span>
                                ${qual ? `<small>${esc(qual)}</small>` : ''}
                            </div>
                        </td>
                        <td class="col-resume">${resumeHtml}</td>
                        <td class="col-action"><button type="button" class="btn btn-sm row-action" aria-label="View details for ${esc(r.full_name || 'student')}">Details &rarr;</button></td>
                    </tr>`;
                }).join('');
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

                const isSeatLock = String(r.booking_type || 'enquiry') === 'seat_lock';
                const lockAmt = Number(r.seat_lock_amount || 0);
                const totalFee = Number(r.total_fee_inr || 0) || (getPlanBucket(r.plan_tier) === '5000' ? 5000 : (getPlanBucket(r.plan_tier) === '3000' ? 3000 : 0));
                const balanceDue = Math.max(0, totalFee - lockAmt);

                drawerDetails.innerHTML = `
                    <div class="detail-box full"><small>Enrolled Course</small><strong>${esc(r.course_display)}</strong></div>
                    <div class="detail-box full"><small>Booking Type &amp; Fee Status</small><strong>${isSeatLock ? `Seat Locked (Paid ₹${lockAmt.toLocaleString('en-IN')})` : 'Free Enquiry'}${totalFee > 0 ? ` &middot; Plan ₹${totalFee.toLocaleString('en-IN')} &middot; Balance ₹${balanceDue.toLocaleString('en-IN')}` : ''}</strong></div>
                    <div class="detail-box full"><small>Selected Training Plan</small><strong>${esc(r.plan_tier || 'Standard / Counseling')} ${r.upgrade_status === 'requested' ? '<span style="display:inline-block;margin-left:8px;padding:2px 8px;border-radius:999px;background:#FEF3C7;color:#92400E;font-size:11px;">Upgrade Requested</span>' : ''} ${Number(r.pending_profile_reqs) > 0 ? '<span style="display:inline-block;margin-left:6px;padding:2px 8px;border-radius:999px;background:#D1E2F3;color:#032A42;font-size:11px;">Profile Update Pending</span>' : ''}</strong><div style="margin-top:8px;"><a class="btn btn-primary btn-sm" href="student-pro?id=${Number(r.id)}">Manage Pro &amp; Upgrade</a></div></div>
                    <div class="detail-box full"><small>Uploaded Resume / CV</small><strong>${r.resume_path ? `<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:6px;"><button type="button" class="btn btn-primary btn-sm" id="drawerPreviewResumeBtn">Preview Resume</button><a class="btn btn-lion btn-sm" href="download-resume?id=${Number(r.id)}" target="_blank" rel="noopener">Download</a></div>` : 'Not uploaded'}</strong></div>
                    <div class="detail-box"><small>Phone Number</small><strong>${esc(phone || '-')}</strong></div>
                    <div class="detail-box"><small>Email Address</small><strong>${esc(email || '-')}</strong></div>
                    <div class="detail-box"><small>Qualification</small><strong>${esc(r.Qualification || '-')}</strong></div>
                    <div class="detail-box"><small>College / Institute</small><strong>${esc(r.college || '-')}</strong></div>
                    <div class="detail-box"><small>Current Status</small><strong>${esc(r.current_status || '-')}</strong></div>
                    <div class="detail-box"><small>Location</small><strong>${esc(r.Current_location || '-')}</strong></div>
                    <div class="detail-box"><small>Completion Year</small><strong>${esc(r.Completion_year || '-')}</strong></div>
                    <div class="detail-box"><small>Consent</small><strong>${Number(r.consent) === 1 ? 'Confirmed' : 'No'}</strong></div>
                    <div class="detail-box"><small>Enrolled On</small><strong>${esc(r.created_at || '-')}</strong></div>
                `;

                const drawerPreviewBtn = document.getElementById('drawerPreviewResumeBtn');
                if (drawerPreviewBtn) {
                    drawerPreviewBtn.addEventListener('click', () => openResumePreview(r));
                }

                drawerPos.textContent = `${idx + 1} of ${filteredRows.length}`;
                drawerPrevBtn.disabled = idx <= 0;
                drawerNextBtn.disabled = idx >= filteredRows.length - 1;
                if (drawerTrashId && drawerTrashHint && drawerTrashBtn && drawerTrashForm) {
                    drawerTrashId.value = String(r.id);
                    const isPaid = lockAmt > 0 || ['seat_locked', 'active', 'completed'].includes(String(r.status || ''));
                    drawerTrashHint.textContent = isPaid
                        ? 'Payment receipts stay safe. You can restore anytime in Trash.'
                        : 'Hide this record from the list. You can restore anytime in Trash.';
                    drawerTrashBtn.textContent = isPaid ? 'Archive record' : 'Move to Trash';
                    drawerTrashForm.dataset.confirmMsg = isPaid
                        ? `Archive ${r.full_name || 'this student'}? Their payment receipts stay safe and you can restore anytime.`
                        : `Move ${r.full_name || 'this record'} to Trash? You can restore anytime.`;
                }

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

            function updateFilterUrl(plan, reset = false) {
                const url = new URL(window.location.href);
                if (planOptions.length) url.searchParams.set('view', 'confirmed');
                if (plan) url.searchParams.set('plan', plan);
                else url.searchParams.delete('plan');
                if (reset) {
                    ['course', 'search', 'location', 'status'].forEach(key => url.searchParams.delete(key));
                }
                history.replaceState(history.state, '', url);
            }

            planOptions.forEach(option => option.addEventListener('change', () => {
                render();
                updateFilterUrl(option.value);
            }));

            function updateFilterSummary() {
                const active = extraSelects.filter(select => select.value);
                const hasFilters = Boolean(searchInput.value.trim() || courseSelect.value || active.length || planOptions.some(o => o.checked && o.value));
                filterSummary.hidden = !hasFilters;
                filterToggle.classList.toggle('has-filters', active.length > 0);
                filterToggle.querySelector('span').textContent = extraFilters.hidden ? 'More filters' : 'Hide filters';
                // Keep conditions visible even when the controls are tucked away.
                const summary = extraFilters.hidden ? active.map(select => select.selectedOptions[0].textContent) : [];
                if (courseSelect.value && courseSelect.offsetWidth < 360) summary.unshift(courseSelect.value);
                appliedFilters.hidden = !summary.length;
                appliedFilters.textContent = summary.join(' · ');
            }

            filterToggle.addEventListener('click', () => {
                extraFilters.hidden = !extraFilters.hidden;
                filterToggle.setAttribute('aria-expanded', String(!extraFilters.hidden));
                updateFilterSummary();
            });
            searchInput.addEventListener('input', render);
            [courseSelect, ...extraSelects].forEach(select => select.addEventListener('change', render));
            resetBtn.addEventListener('click', () => {
                searchInput.value = '';
                courseSelect.value = '';
                extraSelects.forEach(select => { select.value = ''; });
                if (planOptions.length) planOptions[0].checked = true;
                updateFilterUrl('', true);
                render();
                searchInput.focus();
            });

            tbody.addEventListener('click', (e) => {
                const previewBtn = e.target.closest('.js-preview-resume');
                if (previewBtn) {
                    e.stopPropagation();
                    openResumePreview(filteredRows[Number(previewBtn.dataset.idx)]);
                    return;
                }
                const tr = e.target.closest('tr[data-idx]');
                if (tr) openDrawer(Number(tr.dataset.idx));
            });

            resumeClose.addEventListener('click', closeResumePreview);
            resumeBackdrop.addEventListener('click', (e) => {
                if (e.target === resumeBackdrop) closeResumePreview();
            });

            drawerClose.addEventListener('click', closeDrawer);
            backdrop.addEventListener('click', closeDrawer);
            drawerPrevBtn.addEventListener('click', () => openDrawer(activeIndex - 1));
            drawerNextBtn.addEventListener('click', () => openDrawer(activeIndex + 1));
            if (drawerTrashForm) {
                drawerTrashForm.addEventListener('submit', (e) => {
                    const msg = drawerTrashForm.dataset.confirmMsg || 'Move this record to Trash? You can restore anytime.';
                    if (!window.confirm(msg)) {
                        e.preventDefault();
                    }
                });
            }

            document.addEventListener('keydown', (e) => {
                if (!resumeBackdrop.hidden && e.key === 'Escape') {
                    closeResumePreview();
                    return;
                }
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
                const headers = ['Student ID', 'Full Name', 'Email', 'Phone', 'Qualification', 'College', 'Course', 'Training Plan', 'Resume Uploaded', 'Status', 'Location', 'Completion Year', 'Enrolled At'];
                const csvCell = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
                const lines = [
                    headers.map(csvCell).join(','),
                    ...filteredRows.map((r) => [
                        r.enrollment_code || '', r.full_name, r.email, r.phone,
                        r.Qualification, r.college || '', r.course_display, r.plan_tier || '',
                        r.resume_path ? 'Yes' : 'No', r.current_status,
                        r.Current_location, r.Completion_year, r.created_at
                    ].map(csvCell).join(','))
                ];
                const blob = new Blob([lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
                const a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = `wenext-<?= $activeEnrollView === 'confirmed' ? 'bookings' : 'enquiries' ?>-${new Date().toISOString().slice(0, 10)}.csv`;
                a.click();
                URL.revokeObjectURL(a.href);
            });

            render();
        })();
    </script>
    <script src="assets/admin-nav.js?v=<?= @filemtime(__DIR__ . '/assets/admin-nav.js') ?: 1 ?>"></script>
</body>
</html>
