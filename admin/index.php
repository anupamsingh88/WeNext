<?php
session_start();

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login');
    exit;
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/includes/enrollment-views.php';
ensureEnrollmentCodeSchema($conn);
$brandConfig = require __DIR__ . '/../config.php';
$activeBrand = loadBrandLogo($conn, $brandConfig);
$logo = '../' . $activeBrand['logo_src'];
$brandConfig['logo_alt'] = $activeBrand['logo_alt'];
$activeNav = 'dashboard';

function h($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// Keep courses without activity in the list and group bookings by the stored course ID.
$courseResult = $conn->query(
    "SELECT c.id, c.title, c.category, c.duration, c.image, c.featured,
            COALESCE(stats.bookings, 0) AS bookings, COALESCE(stats.enquiries, 0) AS enquiries
     FROM courses c
     LEFT JOIN (
         SELECT course,
                COUNT(CASE WHEN " . confirmedBookingSqlCondition() . " THEN 1 END) AS bookings,
                COUNT(CASE WHEN booking_type = 'enquiry' THEN 1 END) AS enquiries
         FROM enrollments
         WHERE deleted_at IS NULL
         GROUP BY course
     ) stats ON stats.course = c.id
     WHERE c.deleted_at IS NULL
     ORDER BY c.id"
);
$courses = [];
if ($courseResult) {
    while ($row = $courseResult->fetch_assoc()) {
        $courses[] = $row;
    }
} else {
    error_log('Dashboard course overview: ' . $conn->error);
}
$courseCount = count($courses);
$featuredCount = count(array_filter(array_column($courses, 'featured')));
$categoryCount = count(array_unique(array_filter(array_column($courses, 'category'))));

$icons = [
    'bookings' => '<rect x="3" y="4.5" width="18" height="17" rx="3"/><path d="M7 2v5m10-5v5M3 10h18m-13 5 3 3 5-5"/>',
    'enquiries' => '<path d="M20.8 13.4A8.3 8.3 0 0 1 12 20a10 10 0 0 1-4-.8L3 21l1.3-4.8A8 8 0 0 1 3 12a9 9 0 1 1 17.8 1.4ZM8 10.5h8m-8 4h5"/>',
    'courses' => '<path d="M3 5c3-1 6-.6 9 1.3C15 4.4 18 4 21 5v14c-3-1-6-.6-9 1.3C9 18.4 6 18 3 19ZM12 6.3v14"/>',
    'featured' => '<path d="m12 2.5 3.1 6.1 6.8 1-4.9 4.8 1.1 6.8L12 18l-6.1 3.2L7 14.4 2.1 9.6l6.8-1Z"/>',
    'add' => '<path d="M14 4H6a3 3 0 0 0-3 3v11a3 3 0 0 0 3 3h12a3 3 0 0 0 3-3v-8M18 2v6m-3-3h6M7 11h5m-5 5h9"/>',
    'team' => '<circle cx="9" cy="8" r="3.5"/><path d="M2 20v-1a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v1m0-15a3.5 3.5 0 0 1 0 6.5M18 14a5 5 0 0 1 4 5v1"/>',
    'notify' => '<path d="M4 17h16c-1.5-2-2-4-2-8a6 6 0 1 0-12 0c0 4-.5 6-2 8Zm6 3a2.5 2.5 0 0 0 4 0"/>',
    'website' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M9 9v11"/>',
    'arrow' => '<path d="M5 12h14m-6-6 6 6-6 6"/>',
    'next' => '<path d="m9 6 6 6-6 6"/>',
    'open' => '<path d="M6 18 18 6M7 6h11v11"/>',
    'date' => '<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 10h18"/>',
];
$icon = static fn(string $name): string => '<svg viewBox="0 0 24 24" aria-hidden="true">' . $icons[$name] . '</svg>';
$quickActions = [
    ['courses?add=1#course-form', 'add', 'Add a course', 'Set fees, duration and syllabus'],
    ['notifications', 'notify', 'Notify students', 'Send a reminder or class update'],
    ['team', 'team', 'Manage mentors', 'Update team profiles and photos'],
    ['site-content', 'website', 'Edit website', 'Change your logo and homepage'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | WeNext Admin</title>
    <link rel="icon" type="image/webp" href="../assets/image/favicon.webp">
    <link rel="stylesheet" href="../assets/css/fonts.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <link rel="stylesheet" href="assets/admin-ui.css?v=<?= filemtime(__DIR__ . '/assets/admin-ui.css') ?>">
    <link rel="stylesheet" href="assets/dashboard.css?v=<?= filemtime(__DIR__ . '/assets/dashboard.css') ?>">
</head>
<body class="dashboard">
    <?php
    require __DIR__ . '/includes/sidebar.php';
    $stats = [
        ['statEnrolled', 'bookings', 'Confirmed bookings', $sidebarCounts['confirmed'] ?? null, 'enrollments?view=confirmed'],
        ['statEnquiries', 'enquiries', 'Enquiries', $sidebarCounts['enquiry'] ?? null, 'enrollments?view=enquiry'],
        ['statCourses', 'courses', 'Courses', $courseResult ? $courseCount : null, 'courses'],
        ['statFeatured', 'featured', 'Featured courses', $courseResult ? $featuredCount : null, 'courses?view=featured'],
    ];
    ?>
    <main class="adm-main" aria-label="Dashboard">
        <div class="adm-container">
            <header class="welcome">
                <time datetime="<?= date('Y-m-d') ?>"><?= $icon('date') ?><?= date('l, j F Y') ?></time>
                <h1>Welcome back, <?= h($adminUser) ?>!</h1>
                <div class="welcome-actions">
                    <a class="btn" href="enrollments?view=confirmed">View bookings <?= $icon('arrow') ?></a>
                    <a class="btn" href="enrollments?view=enquiry">View enquiries</a>
                </div>
            </header>

            <section class="dashboard-stats" aria-label="Academy totals">
                <?php foreach ($stats as [$id, $symbol, $label, $value, $url]): ?>
                    <a class="panel metric" id="<?= h($id) ?>" href="<?= h($url) ?>">
                        <span class="dash-icon icon-<?= h($symbol) ?>"><?= $icon($symbol) ?></span>
                        <span class="metric-text">
                            <span><?= h($label) ?></span>
                            <?php if ($value === null): ?>
                                <b>Unavailable</b>
                            <?php else: ?>
                                <strong><?= number_format((int) $value) ?></strong>
                            <?php endif; ?>
                        </span>
                        <?= $icon('open') ?>
                    </a>
                <?php endforeach; ?>
            </section>

            <div class="dashboard-grid">
                <section class="panel overview" aria-labelledby="overview-title">
                    <div class="panel-head">
                        <div>
                            <h2 id="overview-title">Course overview</h2>
                            <?php if ($courseResult): ?>
                                <p class="panel-desc"><?= $courseCount ?> <?= $courseCount === 1 ? 'course' : 'courses' ?> · <?= $categoryCount ?> <?= $categoryCount === 1 ? 'category' : 'categories' ?></p>
                            <?php endif; ?>
                        </div>
                        <a href="courses">Manage courses <?= $icon('arrow') ?></a>
                    </div>
                    <?php if (!$courseResult): ?>
                        <p class="overview-message">Course details couldn’t load. <a href="dashboard">Try again</a></p>
                    <?php elseif (!$courses): ?>
                        <p class="overview-message">No courses yet. <a href="courses?add=1#course-form">Add your first course</a></p>
                    <?php else: ?>
                        <table aria-labelledby="overview-title">
                            <thead>
                                <tr>
                                    <th scope="col">Course</th>
                                    <th scope="col">Bookings</th>
                                    <th scope="col">Enquiries</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($courses as $course):
                                    $title = $course['title'];
                                    $filter = rawurlencode($title);
                                    ?>
                                    <tr>
                                        <th scope="row">
                                            <a class="course-link" href="courses?edit=<?= (int) $course['id'] ?>#course-form">
                                                <img src="../<?= h($course['image'] ?: 'assets/image/course-dev.jpg') ?>" width="80" height="52" alt="">
                                                <span><?= h($title) ?><small><?= h($course['duration']) ?></small></span>
                                            </a>
                                        </th>
                                        <td>
                                            <a href="enrollments?view=confirmed&amp;course=<?= $filter ?>" aria-label="<?= (int) $course['bookings'] ?> confirmed bookings for <?= h($title) ?>"><?= number_format((int) $course['bookings']) ?></a>
                                        </td>
                                        <td>
                                            <a href="enrollments?view=enquiry&amp;course=<?= $filter ?>" aria-label="<?= (int) $course['enquiries'] ?> enquiries for <?= h($title) ?>"><?= number_format((int) $course['enquiries']) ?></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </section>

                <section class="panel shortcuts" aria-labelledby="actions-title">
                    <div class="panel-head">
                        <h2 id="actions-title">Quick actions</h2>
                    </div>
                    <?php foreach ($quickActions as [$url, $symbol, $label, $description]): ?>
                        <a href="<?= h($url) ?>">
                            <span class="dash-icon icon-<?= h($symbol) ?>"><?= $icon($symbol) ?></span>
                            <span><?= h($label) ?><small><?= h($description) ?></small></span>
                            <?= $icon('next') ?>
                        </a>
                    <?php endforeach; ?>
                </section>
            </div>
        </div>
    </main>
    <script src="assets/admin-nav.js?v=<?= filemtime(__DIR__ . '/assets/admin-nav.js') ?>"></script>
</body>
</html>
