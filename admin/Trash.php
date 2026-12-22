<?php
session_start();

/* ===== TRASH.PHP (ADMIN) ===== */
if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login');
    exit;
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/includes/cleanup-helper.php';

ensureEnrollmentCodeSchema($conn);
ensureCoursesImageSchema($conn);

$pageFile = 'trash';
$activeNav = 'trash';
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

$csrfToken = $_SESSION['trash_csrf_token'] ?? '';
if (!is_string($csrfToken) || $csrfToken === '') {
    $csrfToken = bin2hex(random_bytes(32));
    $_SESSION['trash_csrf_token'] = $csrfToken;
}

$activeTab = strtolower(trim((string) ($_GET['tab'] ?? 'students')));
if (!in_array($activeTab, ['students', 'courses'], true)) {
    $activeTab = 'students';
}

$notice = (string) ($_SESSION['trash_notice'] ?? '');
$error  = (string) ($_SESSION['trash_error'] ?? '');
unset($_SESSION['trash_notice'], $_SESSION['trash_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    $token  = (string) ($_POST['csrf_token'] ?? '');
    $retTab = strtolower(trim((string) ($_POST['tab'] ?? $activeTab)));
    if (!in_array($retTab, ['students', 'courses'], true)) {
        $retTab = 'students';
    }

    if (!hash_equals($csrfToken, $token)) {
        $_SESSION['trash_error'] = 'Session expired. Please refresh and try again.';
    } else {
        $id = (int) ($_POST['id'] ?? 0);
        if ($action === 'restore_enrollment') {
            $res = restoreEnrollment($conn, $id);
            $_SESSION[$res['ok'] ? 'trash_notice' : 'trash_error'] = $res['message'];
        } elseif ($action === 'purge_enrollment') {
            $res = purgeEnrollment($conn, $id);
            $_SESSION[$res['ok'] ? 'trash_notice' : 'trash_error'] = $res['message'];
        } elseif ($action === 'empty_unpaid_trash') {
            $res = emptyUnpaidTrash($conn);
            $_SESSION[$res['ok'] ? 'trash_notice' : 'trash_error'] = $res['message'];
        } elseif ($action === 'restore_course') {
            $res = restoreCourse($conn, $id);
            $_SESSION[$res['ok'] ? 'trash_notice' : 'trash_error'] = $res['message'];
            $retTab = 'courses';
        } elseif ($action === 'purge_course') {
            $res = purgeCourse($conn, $id);
            $_SESSION[$res['ok'] ? 'trash_notice' : 'trash_error'] = $res['message'];
            $retTab = 'courses';
        } elseif ($action === 'clean_junk') {
            $category = trim((string) ($_POST['category'] ?? ''));
            $res = cleanJunkCategory($conn, $category);
            $_SESSION[$res['ok'] ? 'trash_notice' : 'trash_error'] = $res['message'];
        } else {
            $_SESSION['trash_error'] = 'Invalid action requested.';
        }
    }

    header('Location: trash' . ($retTab !== 'students' ? '?tab=' . urlencode($retTab) : ''));
    exit;
}

$trashCounts = getTrashCounts($conn);
$junkCounts  = previewJunkCounts($conn);

$trashedEnrollments = [];
$unpaidTrashCount = 0;
if (cleanupColumnExists($conn, 'enrollments', 'deleted_at')) {
    $eSql = "SELECT e.id, e.enrollment_code, e.full_name, e.email, e.phone, e.booking_type, e.status,
                    e.seat_lock_amount, e.resume_path, e.deleted_at,
                    COALESCE(c.title, CAST(e.course AS CHAR)) AS course_title
             FROM enrollments e
             LEFT JOIN courses c ON c.id = e.course
             WHERE e.deleted_at IS NOT NULL
             ORDER BY e.deleted_at DESC, e.id DESC";
    $eRes = $conn->query($eSql);
    if ($eRes) {
        while ($row = $eRes->fetch_assoc()) {
            $protected = enrollmentHasPaidHistory($conn, (int) $row['id']);
            $row['is_protected'] = $protected;
            if (!$protected) {
                $unpaidTrashCount++;
            }
            $trashedEnrollments[] = $row;
        }
        $eRes->free();
    }
}

$trashedCourses = [];
if (cleanupColumnExists($conn, 'courses', 'deleted_at')) {
    $cSql = "SELECT c.id, c.title, c.duration, c.image, c.deleted_at,
                    COALESCE(ct.name, '') AS category_name
             FROM courses c
             LEFT JOIN course_types ct ON ct.id = c.category
             WHERE c.deleted_at IS NOT NULL
             ORDER BY c.deleted_at DESC, c.id DESC";
    $cRes = $conn->query($cSql);
    if ($cRes) {
        while ($row = $cRes->fetch_assoc()) {
            $refs = getCourseEnrollmentRefCount($conn, (int) $row['id']);
            $row['ref_count'] = $refs;
            $row['is_protected'] = $refs > 0;
            $trashedCourses[] = $row;
        }
        $cRes->free();
    }
}

$junkItems = [
    [
        'key'   => 'stale_orders',
        'title' => 'Expired & failed unpaid checkouts',
        'desc'  => 'Unpaid orders and abandoned checkouts older than 30 days. Never touches paid records.',
        'count' => (int) $junkCounts['stale_orders'],
    ],
    [
        'key'   => 'old_notifications',
        'title' => 'Old read notifications',
        'desc'  => 'Student notifications already marked read and older than 60 days.',
        'count' => (int) $junkCounts['old_notifications'],
    ],
    [
        'key'   => 'old_rate_limits',
        'title' => 'Expired rate-limit logs',
        'desc'  => 'Temporary anti-spam counters older than 24 hours.',
        'count' => (int) $junkCounts['old_rate_limits'],
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trash &amp; Cleanup | WeNext Admin</title>
    <link rel="icon" type="image/webp" href="../assets/image/favicon.webp?v=<?= @filemtime(__DIR__ . '/../assets/image/favicon.webp') ?: 1 ?>">
    <link rel="stylesheet" href="../assets/css/fonts.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <link rel="stylesheet" href="assets/admin-ui.css?v=<?= @filemtime(__DIR__ . '/assets/admin-ui.css') ?: 1 ?>">
    <style>
        .trash-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
        }
        .trash-stat {
            padding: 18px 20px;
            display: grid;
            gap: 4px;
        }
        .trash-stat span {
            font-size: 13px;
            color: var(--muted);
            font-weight: 600;
        }
        .trash-stat strong {
            font-size: 28px;
            line-height: 1.1;
            color: var(--prussian);
            font-weight: 800;
        }
        .trash-tabs {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 14px var(--gutter);
            border-bottom: 1px solid var(--line);
            flex-wrap: wrap;
        }
        .trash-tab {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            border-radius: 10px;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--prussian);
            font-size: 13.5px;
            font-weight: 700;
            text-decoration: none;
        }
        .trash-tab.is-active {
            background: var(--prussian);
            color: #fff;
            border-color: var(--prussian);
        }
        .trash-tab small {
            font-size: 12px;
            opacity: 0.78;
            font-weight: 700;
        }
        .trash-empty-all { margin-left: auto; }
        .badge-safe {
            background: #e4f7ef;
            color: #116645;
        }
        .badge-open {
            background: #f3f4f6;
            color: #475569;
        }
        .junk-list {
            display: grid;
        }
        .junk-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 16px var(--gutter);
            border-top: 1px solid var(--line);
            flex-wrap: wrap;
        }
        .junk-row:first-child { border-top: 0; }
        .junk-info { display: grid; gap: 3px; min-width: 0; flex: 1; }
        .junk-info strong { font-size: 15px; color: var(--prussian); }
        .junk-info span { font-size: 13px; color: var(--muted); }
        .junk-actions { display: flex; align-items: center; gap: 10px; flex: none; }
        .junk-count {
            font-size: 13px;
            font-weight: 700;
            color: var(--prussian);
            background: #eef4fa;
            padding: 5px 11px;
            border-radius: 999px;
            white-space: nowrap;
        }
        .junk-count.is-zero {
            color: var(--muted);
            background: #f3f4f6;
        }
        .trash-date { font-size: 13px; color: var(--muted); }
        .trash-sub { display: block; font-size: 12.5px; color: var(--muted); margin-top: 2px; }
        .course-mini { display: flex; align-items: center; gap: 12px; }
        .course-mini img { width: 56px; height: 42px; object-fit: cover; border-radius: 8px; flex: none; }
        @container workspace (width < 970px) {
            .record-list tbody tr { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .record-list td:last-child { grid-column: 1 / -1; }
            .record-list td:nth-child(even) { text-align: right; }
        }
        @container workspace (width < 720px) {
            .trash-summary { grid-template-columns: minmax(0, 1fr); }
            .trash-empty-all { margin-left: 0; width: 100%; }
            .junk-info { flex-basis: 100%; }
            .junk-actions { width: 100%; justify-content: space-between; flex-wrap: wrap; }
        }
        @container workspace (width < 560px) {
            .record-list tbody tr { grid-template-columns: minmax(0, 1fr); gap: 8px; }
            .record-list td:nth-child(even) { text-align: left; }
            .tbl-actions { margin-top: 4px; }
        }
    </style>
</head>
<body>
    <?php require __DIR__ . '/includes/sidebar.php'; ?>

    <main class="adm-main">
        <div class="adm-container">
            <header class="page-head">
                <div>
                    <h1 class="page-heading">Trash &amp; Cleanup</h1>
                    <p class="page-subtitle">Restore mistakes anytime. Paid student records stay protected.</p>
                </div>
                <div class="page-head-actions">
                    <a href="enrollments" class="btn">Back to Students</a>
                </div>
            </header>

            <?php if ($notice !== ''): ?>
                <div class="notice" role="status"><?= h($notice) ?></div>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <div class="error-box" role="alert"><?= h($error) ?></div>
            <?php endif; ?>

            <section class="trash-summary" aria-label="Cleanup summary">
                <div class="panel trash-stat">
                    <span>Trashed students &amp; enquiries</span>
                    <strong><?= number_format((int) $trashCounts['enrollments']) ?></strong>
                </div>
                <div class="panel trash-stat">
                    <span>Trashed courses</span>
                    <strong><?= number_format((int) $trashCounts['courses']) ?></strong>
                </div>
                <div class="panel trash-stat">
                    <span>Old junk ready to clean</span>
                    <strong><?= number_format((int) $junkCounts['total']) ?></strong>
                </div>
            </section>

            <!-- ===== TRASH BIN ===== -->
            <section class="panel" aria-label="Trash bin">
                <div class="trash-tabs" role="tablist" aria-label="Trash categories">
                    <a href="trash?tab=students" class="trash-tab<?= $activeTab === 'students' ? ' is-active' : '' ?>" <?= $activeTab === 'students' ? 'aria-current="page"' : '' ?>>
                        Students &amp; Enquiries <small><?= count($trashedEnrollments) ?></small>
                    </a>
                    <a href="trash?tab=courses" class="trash-tab<?= $activeTab === 'courses' ? ' is-active' : '' ?>" <?= $activeTab === 'courses' ? 'aria-current="page"' : '' ?>>
                        Courses <small><?= count($trashedCourses) ?></small>
                    </a>

                    <?php if ($activeTab === 'students' && $unpaidTrashCount > 0): ?>
                        <form method="post" class="trash-empty-all" onsubmit="return confirm('Permanently delete <?= (int) $unpaidTrashCount ?> unpaid trashed record(s)? Protected paid records will stay safe.');">
                            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                            <input type="hidden" name="action" value="empty_unpaid_trash">
                            <input type="hidden" name="tab" value="students">
                            <button type="submit" class="btn btn-sm btn-danger">Empty unpaid trash (<?= (int) $unpaidTrashCount ?>)</button>
                        </form>
                    <?php endif; ?>
                </div>

                <?php if ($activeTab === 'students'): ?>
                    <?php if ($trashedEnrollments === []): ?>
                        <div class="empty">Trash is empty — no hidden student or enquiry records.</div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="record-list">
                                <thead>
                                    <tr>
                                        <th scope="col">Name</th>
                                        <th scope="col">Course</th>
                                        <th scope="col">Moved to Trash</th>
                                        <th scope="col">Safety</th>
                                        <th scope="col" class="action-pair">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($trashedEnrollments as $row):
                                        $eid = (int) $row['id'];
                                        $name = trim((string) ($row['full_name'] ?? 'Student'));
                                        $isPaid = !empty($row['is_protected']);
                                        $ts = strtotime((string) ($row['deleted_at'] ?? ''));
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><?= h($name) ?></strong>
                                                <span class="trash-sub"><?= h($row['enrollment_code'] ?: 'ID #' . $eid) ?> · <?= h(ucfirst((string) ($row['booking_type'] ?? 'enquiry'))) ?></span>
                                            </td>
                                            <td>
                                                <?= h($row['course_title'] ?: '—') ?>
                                                <?php if (!empty($row['phone'])): ?>
                                                    <span class="trash-sub"><?= h($row['phone']) ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="trash-date"><?= $ts ? date('d M Y, g:i A', $ts) : '—' ?></td>
                                            <td>
                                                <?php if ($isPaid): ?>
                                                    <span class="badge badge-safe">Paid · Protected</span>
                                                <?php else: ?>
                                                    <span class="badge badge-open">Unpaid · Safe to purge</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="tbl-actions">
                                                    <form method="post">
                                                        <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                                        <input type="hidden" name="action" value="restore_enrollment">
                                                        <input type="hidden" name="tab" value="students">
                                                        <input type="hidden" name="id" value="<?= $eid ?>">
                                                        <button type="submit" class="btn btn-sm btn-primary">Restore</button>
                                                    </form>
                                                    <?php if (!$isPaid): ?>
                                                        <form method="post" onsubmit="return confirm('Delete <?= h(addslashes($name)) ?> forever? This also removes any uploaded resume.');">
                                                            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                                            <input type="hidden" name="action" value="purge_enrollment">
                                                            <input type="hidden" name="tab" value="students">
                                                            <input type="hidden" name="id" value="<?= $eid ?>">
                                                            <button type="submit" class="btn btn-sm btn-danger">Delete forever</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <?php if ($trashedCourses === []): ?>
                        <div class="empty">No courses in Trash.</div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="record-list">
                                <thead>
                                    <tr>
                                        <th scope="col">Course</th>
                                        <th scope="col">Duration</th>
                                        <th scope="col">Moved to Trash</th>
                                        <th scope="col">Safety</th>
                                        <th scope="col" class="action-pair">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($trashedCourses as $course):
                                        $cid = (int) $course['id'];
                                        $title = trim((string) ($course['title'] ?? 'Course'));
                                        $protected = !empty($course['is_protected']);
                                        $refs = (int) ($course['ref_count'] ?? 0);
                                        $ts = strtotime((string) ($course['deleted_at'] ?? ''));
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="course-mini">
                                                    <img src="../<?= h($course['image'] ?: 'assets/image/course-dev.jpg') ?>" alt="" loading="lazy">
                                                    <div>
                                                        <strong><?= h($title) ?></strong>
                                                        <span class="trash-sub"><?= h($course['category_name'] ?: 'Course') ?></span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td><?= h($course['duration'] ?: '—') ?></td>
                                            <td class="trash-date"><?= $ts ? date('d M Y, g:i A', $ts) : '—' ?></td>
                                            <td>
                                                <?php if ($protected): ?>
                                                    <span class="badge badge-safe"><?= $refs ?> linked · Protected</span>
                                                <?php else: ?>
                                                    <span class="badge badge-open">Unused · Safe to purge</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="tbl-actions">
                                                    <form method="post">
                                                        <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                                        <input type="hidden" name="action" value="restore_course">
                                                        <input type="hidden" name="tab" value="courses">
                                                        <input type="hidden" name="id" value="<?= $cid ?>">
                                                        <button type="submit" class="btn btn-sm btn-primary">Restore</button>
                                                    </form>
                                                    <?php if (!$protected): ?>
                                                        <form method="post" onsubmit="return confirm('Delete <?= h(addslashes($title)) ?> forever?');">
                                                            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                                            <input type="hidden" name="action" value="purge_course">
                                                            <input type="hidden" name="tab" value="courses">
                                                            <input type="hidden" name="id" value="<?= $cid ?>">
                                                            <button type="submit" class="btn btn-sm btn-danger">Delete forever</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </section>

            <!-- ===== JUNK CLEANUP ===== -->
            <section class="panel" aria-labelledby="junk-title">
                <div class="panel-head">
                    <div>
                        <h2 id="junk-title">Clean old junk</h2>
                        <p class="panel-desc">Preview counts first. Only expired, failed, or already-read noise is touched.</p>
                    </div>
                </div>
                <div class="junk-list">
                    <?php foreach ($junkItems as $item):
                        $count = (int) $item['count'];
                        ?>
                        <div class="junk-row">
                            <div class="junk-info">
                                <strong><?= h($item['title']) ?></strong>
                                <span><?= h($item['desc']) ?></span>
                            </div>
                            <div class="junk-actions">
                                <span class="junk-count<?= $count === 0 ? ' is-zero' : '' ?>">
                                    <?= $count === 0 ? 'All clean' : number_format($count) . ' found' ?>
                                </span>
                                <form method="post" onsubmit="return confirm('Clean <?= (int) $count ?> item(s) from <?= h(addslashes($item['title'])) ?>?');">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                    <input type="hidden" name="action" value="clean_junk">
                                    <input type="hidden" name="category" value="<?= h($item['key']) ?>">
                                    <button type="submit" class="btn btn-sm<?= $count > 0 ? ' btn-lion' : '' ?>" <?= $count === 0 ? 'disabled' : '' ?>>
                                        <?= $count === 0 ? 'Nothing to clean' : 'Clean ' . number_format($count) ?>
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    </main>
    <script src="assets/admin-nav.js?v=<?= @filemtime(__DIR__ . '/assets/admin-nav.js') ?: 1 ?>"></script>
</body>
</html>
