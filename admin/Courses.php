<?php
/* ===== COURSES.PHP (ADMIN) ===== */
session_start();

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login');
    exit;
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/media-optimizer.php';
require_once __DIR__ . '/includes/cleanup-helper.php';
ensureCoursesImageSchema($conn);

$pageFile        = 'courses';
$activeNav       = 'courses';
$brandConfig     = require __DIR__ . '/../config.php';
$activeBrand     = loadBrandLogo($conn ?? null, $brandConfig);
$logo            = '../' . $activeBrand['logo_src'];
$brandConfig['logo_alt'] = $activeBrand['logo_alt'];
$defaultDuration = '3 months';

$categories = [
    'technical'     => 'Technical',
    'graphics'      => 'Graphics',
    'non-technical' => 'Non-technical',
];

$maxTitle     = 255;
$maxDuration  = 80;
$maxShortDesc = 255;

$navLinks = [
    'dashboard'       => 'Dashboard',
    'enrollments' => 'Enrolled Students',
    'courses'     => 'Courses',
    'team'        => 'Team & Mentors',
    'site-content' => 'Site Content',
    '../home'    => 'Live Site',
    'logout'      => 'Logout',
];

$h = static fn($value): string => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');

function postText(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function syllabusToText(string $raw): string
{
    $weeks = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($weeks) || $weeks === []) {
        return $raw;
    }

    $lines = [];
    foreach ($weeks as $week) {
        if (!is_array($week) || !isset($week['topics']) || !is_array($week['topics'])) {
            return $raw;
        }
        $lines[] = trim((string) ($week['label'] ?? 'Course plan'));
        foreach ($week['topics'] as $topic) {
            if (!is_string($topic)) {
                return $raw;
            }
            $lines[] = '- ' . $topic;
        }
        $lines[] = '';
    }
    return trim(implode(PHP_EOL, $lines));
}

function makeSlug(string $slug, string $title): string
{
    $slug = strtolower(trim($slug === '' ? $title : $slug));
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $slug), '-');
    return $slug !== '' ? $slug : 'course-' . date('YmdHis');
}

function defaultImageForCategory(string $category): string
{
    $map = [
        'technical'     => 'assets/image/course-dev.jpg',
        'graphics'      => 'assets/image/course-design.jpg',
        'non-technical' => 'assets/image/course-office.jpg',
    ];
    return $map[$category] ?? $map['technical'];
}

function getAvailableCourseImages(): array
{
    $dirs = [
        __DIR__ . '/../assets/image'                => 'assets/image/',
        __DIR__ . '/../assets/upload/admin/courses' => 'assets/upload/admin/courses/',
    ];
    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    $found = [];
    foreach ($dirs as $fsDir => $relPrefix) {
        if (!is_dir($fsDir)) {
            continue;
        }
        $files = scandir($fsDir);
        if (!is_array($files)) {
            continue;
        }
        foreach ($files as $f) {
            if ($f === '.' || $f === '..' || strpos($f, 'logo') !== false) {
                continue;
            }
            $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
            if (in_array($ext, $allowed, true) && is_file($fsDir . '/' . $f)) {
                $found[] = $relPrefix . $f;
            }
        }
    }
    return array_values(array_unique($found));
}

function handleCourseImageUpload(string $slug, array &$errors): ?string
{
    if (empty($_FILES['image_file']) || !is_array($_FILES['image_file'])) {
        return null;
    }
    $errCode = (int) ($_FILES['image_file']['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        $errors[] = 'Image upload failed. Please try another file.';
        return null;
    }

    $tmpName  = (string) ($_FILES['image_file']['tmp_name'] ?? '');
    $origName = (string) ($_FILES['image_file']['name'] ?? '');
    $size     = (int) ($_FILES['image_file']['size'] ?? 0);

    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        $errors[] = 'Uploaded image must be smaller than 5 MB.';
        return null;
    }

    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        $errors[] = 'Only JPG, JPEG, PNG, or WEBP course images are allowed.';
        return null;
    }

    $imgInfo = @getimagesize($tmpName);
    if ($imgInfo === false) {
        $errors[] = 'The uploaded file is not a valid image.';
        return null;
    }

    $uploadDir = __DIR__ . '/../assets/upload/admin/courses';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        $errors[] = 'Could not create course image directory.';
        return null;
    }

    $safeBase = trim((string) preg_replace('/[^a-z0-9-]+/', '-', strtolower($slug ?: 'course')), '-') ?: 'course';
    $baseName = $safeBase . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
    return optimizeAndSaveImageUpload(
        $tmpName,
        $origName,
        $uploadDir,
        'assets/upload/admin/courses',
        $baseName,
        $errors,
        1400,
        82
    );
}

$course = [
    'id' => 0, 'title' => '', 'slug' => '', 'category' => 'technical',
    'duration' => $defaultDuration, 'short_description' => '', 'description' => '',
    'syllabus' => '', 'featured' => 0, 'image' => 'assets/image/course-dev.jpg',
    'fee_basic' => 3000, 'fee_pro' => 5000, 'plan_basic' => '', 'plan_pro' => '',
];
$errors = [];

$notice = (string) ($_SESSION['course_notice'] ?? '');
$undoCourseId = (int) ($_SESSION['course_undo_id'] ?? 0);
unset($_SESSION['course_notice'], $_SESSION['course_undo_id']);

$csrfToken = $_SESSION['courses_csrf_token'] ?? '';
if (!is_string($csrfToken) || $csrfToken === '') {
    $csrfToken = bin2hex(random_bytes(32));
    $_SESSION['courses_csrf_token'] = $csrfToken;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        http_response_code(403);
        $errors[] = 'Your session expired. Refresh the page and try again.';
    } elseif ($action === 'delete') {
        $delId = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($delId === false) {
            $errors[] = 'Invalid course selected.';
        } else {
            $res = trashCourse($conn, (int) $delId);
            if ($res['ok']) {
                $_SESSION['course_notice'] = $res['message'];
                $_SESSION['course_undo_id'] = (int) $delId;
                header('Location: ' . $pageFile);
                exit;
            }
            $errors[] = $res['message'];
        }
    } elseif ($action === 'restore') {
        $restoreId = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($restoreId !== false) {
            $res = restoreCourse($conn, (int) $restoreId);
            if ($res['ok']) {
                $_SESSION['course_notice'] = $res['message'];
                header('Location: ' . $pageFile);
                exit;
            }
            $errors[] = $res['message'];
        }
    } else {
        foreach (['title', 'slug', 'category', 'duration', 'short_description', 'description', 'syllabus', 'image', 'plan_basic', 'plan_pro'] as $field) {
            $course[$field] = postText($field);
        }
        $course['id'] = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) ?: 0;
        $course['featured'] = isset($_POST['featured']) ? 1 : 0;
        $course['fee_basic'] = max(0, (int) ($_POST['fee_basic'] ?? 3000)) ?: 3000;
        $course['fee_pro']   = max(0, (int) ($_POST['fee_pro'] ?? 5000)) ?: 5000;
        $rawBatchDate = trim((string) ($_POST['batch_start_date'] ?? ''));
        $course['batch_start_date'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawBatchDate) ? $rawBatchDate : null;
        $course['batch_timing'] = mb_substr(trim((string) ($_POST['batch_timing'] ?? '')), 0, 80);

        if (!in_array($action, ['create', 'update'], true)) {
            $errors[] = 'Invalid form action.';
        }
        if ($action === 'create' && $course['id'] !== 0) {
            $errors[] = 'Invalid course record.';
        }
        if ($action === 'update' && $course['id'] < 1) {
            $errors[] = 'Select a course to edit.';
        }
        if ($course['title'] === '' || strlen($course['title']) > $maxTitle) {
            $errors[] = "Course title is required and must be at most $maxTitle characters.";
        }
        if (!isset($categories[$course['category']])) {
            $errors[] = 'Choose a valid course category.';
        }
        if ($course['duration'] === '' || strlen($course['duration']) > $maxDuration) {
            $errors[] = "Duration is required and must be at most $maxDuration characters.";
        }
        if (strlen($course['short_description']) > $maxShortDesc) {
            $errors[] = "Short description must be at most $maxShortDesc characters.";
        }
        if ($course['description'] === '') {
            $errors[] = 'Course description is required.';
        }
        if ($course['syllabus'] === '') {
            $errors[] = 'Course syllabus / plan is required.';
        }

        $course['slug'] = makeSlug($course['slug'], $course['title']);

        $uploadedImg = handleCourseImageUpload($course['slug'], $errors);
        if ($uploadedImg !== null) {
            $course['image'] = $uploadedImg;
        } elseif ($course['image'] === '') {
            $course['image'] = defaultImageForCategory($course['category']);
        }

        if ($errors === []) {
            $featured = (int) $course['featured'];
            $feeBasic = (float) $course['fee_basic'];
            $feePro   = (float) $course['fee_pro'];

            $catId = 1;
            $ctStmt = $conn->prepare('SELECT id FROM course_types WHERE slug = ? LIMIT 1');
            if ($ctStmt) {
                $ctStmt->bind_param('s', $course['category']);
                $ctStmt->execute();
                if ($ctRow = $ctStmt->get_result()->fetch_assoc()) {
                    $catId = (int) $ctRow['id'];
                }
                $ctStmt->close();
            }

            $values = [
                $course['title'], $course['slug'], $catId, $course['duration'],
                $course['short_description'], $course['description'], $course['syllabus'],
                $featured, $course['image'],
            ];

            if ($action === 'update') {
                $sql = 'UPDATE courses
                        SET title = ?, slug = ?, category = ?, duration = ?, short_description = ?, description = ?, syllabus = ?, featured = ?, image = ?
                        WHERE id = ?';
                $types = 'ssissssisi';
                $values[] = $course['id'];
                $successMessage = 'Course updated successfully — live on website!';
            } else {
                $sql = 'INSERT INTO courses (title, slug, category, duration, short_description, description, syllabus, featured, image)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)';
                $types = 'ssissssis';
                $successMessage = 'New course added — live on website!';
            }

            $stmt = $conn->prepare($sql);
            if ($stmt === false) {
                error_log('Course save prepare failed: ' . $conn->error);
                $errors[] = 'Course could not be saved. Please try again.';
            } else {
                $stmt->bind_param($types, ...$values);
                if ($stmt->execute() && $stmt->affected_rows >= 0) {
                    $savedCourseId = $action === 'update' ? (int) $course['id'] : (int) $stmt->insert_id;
                    $stmt->close();

                    $feeUpsert = $conn->prepare(
                        "INSERT INTO course_fees (course_id, plan_type, display_name, fee_inr, plan_details, is_active)
                         VALUES (?, ?, ?, ?, ?, 1)
                         ON DUPLICATE KEY UPDATE fee_inr = VALUES(fee_inr), plan_details = VALUES(plan_details)"
                    );
                    if ($feeUpsert) {
                        $bType = 'basic';
                        $bName = 'Foundation & Small Projects';
                        $feeUpsert->bind_param('issds', $savedCourseId, $bType, $bName, $feeBasic, $course['plan_basic']);
                        $feeUpsert->execute();

                        $pType = 'pro';
                        $pName = 'Pro Production + LinkedIn & Resume';
                        $feeUpsert->bind_param('issds', $savedCourseId, $pType, $pName, $feePro, $course['plan_pro']);
                        $feeUpsert->execute();
                        $feeUpsert->close();
                    }

                    $_SESSION['course_notice'] = $successMessage;
                    header('Location: ' . $pageFile);
                    exit;
                }
                error_log('Course save failed: ' . $stmt->error);
                $errors[] = 'Course could not be saved (check if slug already exists).';
                $stmt->close();
            }
        }
    }
} elseif (isset($_GET['edit'])) {
    $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($editId === false) {
        http_response_code(400);
        $errors[] = 'Invalid course selected.';
    } else {
        $stmt = $conn->prepare(
            "SELECT c.id, c.title, c.slug, ct.slug AS category, c.duration, c.short_description, c.description, c.syllabus, c.featured, c.image,
                    COALESCE(cfb.fee_inr, 3000) AS fee_basic, COALESCE(cfp.fee_inr, 5000) AS fee_pro,
                    cfb.plan_details AS plan_basic, cfp.plan_details AS plan_pro
             FROM courses c
             INNER JOIN course_types ct ON ct.id = c.category
             LEFT JOIN course_fees cfb ON cfb.course_id = c.id AND cfb.plan_type = 'basic'
             LEFT JOIN course_fees cfp ON cfp.course_id = c.id AND cfp.plan_type = 'pro'
             WHERE c.id = ?"
        );
        if ($stmt) {
            $stmt->bind_param('i', $editId);
            if ($stmt->execute()) {
                $record = $stmt->get_result()->fetch_assoc();
                if ($record) {
                    $course = $record;
                    $course['syllabus'] = syllabusToText((string) $record['syllabus']);
                    if (trim((string) ($course['image'] ?? '')) === '') {
                        $course['image'] = defaultImageForCategory((string) $course['category']);
                    }
                } else {
                    http_response_code(404);
                    $errors[] = 'Course not found.';
                }
            }
            $stmt->close();
        }
    }
}

$courses = [];
$enrollCounts = [];
$cntRes = $conn->query("SELECT course, COUNT(*) AS total FROM enrollments WHERE booking_type = 'seat_lock' AND (status IN ('seat_locked', 'active', 'completed') OR (status = 'enquiry' AND seat_lock_amount > 0)) AND deleted_at IS NULL GROUP BY course");
if ($cntRes) {
    while ($cr = $cntRes->fetch_assoc()) {
        $enrollCounts[trim((string) ($cr['course'] ?? ''))] = (int) ($cr['total'] ?? 0);
    }
}

$courseResult = $conn->query(
    "SELECT c.id, c.title, ct.slug AS category, c.duration, c.featured, c.image, c.updated_at
     FROM courses c
     INNER JOIN course_types ct ON ct.id = c.category
     WHERE c.deleted_at IS NULL
     ORDER BY c.featured DESC, ct.sort_order ASC, c.id ASC"
);
if ($courseResult) {
    while ($row = $courseResult->fetch_assoc()) {
        if (trim((string) ($row['image'] ?? '')) === '') {
            $row['image'] = defaultImageForCategory((string) ($row['category'] ?? 'technical'));
        }
        $courses[] = $row;
    }
} else {
    error_log('Course list query failed: ' . $conn->error);
    $errors[] = 'The course list could not be loaded.';
}

$availableImages = getAvailableCourseImages();
$isEditing = (int) $course['id'] > 0;
$showForm  = $isEditing || isset($_GET['add']) || ($_SERVER['REQUEST_METHOD'] === 'POST' && $errors !== []);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Courses | WeNext Admin</title>
    <link rel="icon" type="image/webp" href="../assets/image/favicon.webp?v=<?= @filemtime(__DIR__ . '/../assets/image/favicon.webp') ?: 1 ?>">
    <link rel="stylesheet" href="../assets/css/fonts.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <link rel="stylesheet" href="assets/admin-ui.css?v=<?= @filemtime(__DIR__ . '/assets/admin-ui.css') ?: 1 ?>">
    <style>
        .field textarea.syllabus { min-height: 150px; }
        .course-info { display: flex; gap: 14px; align-items: center; }
        .tbl-thumb { flex: none; width: 60px; height: 46px; }
        .record-list th:nth-child(2) { width: 16%; }
        .record-list th:nth-child(3) { width: 15%; }
        .record-list th:nth-child(4) { width: 14%; }
        .booked-link { color: #23587c; font-weight: 700; font-size: 13px; }
        .booked-link:hover { text-decoration: underline; }
        .featured { color: #116645; background: #e4f7ef; }
        @container workspace (width < 970px) {
            .record-list tbody tr {
                grid-template-columns: minmax(0,1fr) auto auto;
                grid-template-areas: "course course actions" "duration visibility booked";
                font-size: 13px;
            }
            .record-list td:first-child { grid-area: course; }
            .record-list td:nth-child(2) { grid-area: duration; color: var(--muted); }
            .record-list td:nth-child(3) { grid-area: visibility; }
            .record-list td:nth-child(4) { grid-area: booked; text-align: right; }
            .record-list td:last-child { grid-area: actions; }
        }
        @container workspace (width < 560px) {
            .record-list tbody tr {
                grid-template-columns: minmax(0,1fr) auto;
                grid-template-areas: "course course" "duration visibility" "booked booked" "actions actions";
                gap: 10px;
            }
            .record-list td:nth-child(4) { text-align: left; }
            .booked-link { display: inline-block; padding-block: 6px; }
        }
    </style>
</head>
<body>
    <?php require __DIR__ . '/includes/sidebar.php'; ?>

    <main class="adm-main">
        <div class="adm-container">
            <div class="page-head">
                <div>
                    <h1 class="page-heading">Courses</h1>
                    <p class="page-subtitle">Manage course details, fees, syllabi and website placement.</p>
                </div>
                <div class="page-head-actions">
                    <?php if ($showForm): ?>
                        <a class="btn" href="<?= $h($pageFile) ?>">&larr; Back to Courses</a>
                    <?php else: ?>
                        <a class="btn btn-primary" href="<?= $h($pageFile) ?>?add=1">+ Add course</a>
                    <?php endif; ?>
                </div>
            </div>

        <?php if ($notice !== ''): ?>
            <div class="notice" role="status" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
                <span><?= $h($notice) ?></span>
                <?php if ($undoCourseId > 0): ?>
                    <form method="post" action="<?= $h($pageFile) ?>" style="display:flex;gap:8px;align-items:center;">
                        <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                        <input type="hidden" name="action" value="restore">
                        <input type="hidden" name="id" value="<?= $undoCourseId ?>">
                        <button type="submit" class="btn btn-sm btn-primary">Undo</button>
                        <a href="trash?tab=courses" class="btn btn-sm">Open Trash</a>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($errors !== []): ?>
            <div class="error-box" role="alert">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= $h($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($showForm): ?>
        <!-- ===== ADD / EDIT FORM ===== -->
        <section class="panel" id="course-form">
            <div class="panel-head">
                <h2><?= $isEditing ? 'Edit course · ' . $h($course['title']) : 'Add course' ?></h2>
            </div>
            <div class="panel-body">
                <form method="post" enctype="multipart/form-data" action="<?= $h($pageFile) ?><?= $isEditing ? '?edit=' . (int) $course['id'] : '?add=1' ?>">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                    <input type="hidden" name="action" value="<?= $isEditing ? 'update' : 'create' ?>">
                    <input type="hidden" name="id" value="<?= (int) $course['id'] ?>">

                    <div class="form-grid">
                        <div class="field">
                            <label for="title">Course Title</label>
                            <input id="title" name="title" type="text" maxlength="<?= $maxTitle ?>" required value="<?= $h($course['title']) ?>" placeholder="e.g. Full Stack Web Development">
                        </div>
                        <div class="field">
                            <label for="category">Category</label>
                            <select id="category" name="category" required>
                                <?php foreach ($categories as $value => $label): ?>
                                    <option value="<?= $h($value) ?>" <?= $course['category'] === $value ? 'selected' : '' ?>><?= $h($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="duration">Course Duration</label>
                            <input id="duration" name="duration" type="text" maxlength="<?= $maxDuration ?>" required value="<?= $h($course['duration']) ?>" placeholder="e.g. 3 months">
                        </div>
                        <div class="field" style="justify-content: flex-end;">
                            <label class="check-row" for="featured">
                                <input id="featured" name="featured" type="checkbox" value="1" <?= (int) $course['featured'] === 1 ? 'checked' : '' ?>>
                                Feature this course first on homepage
                            </label>
                        </div>

                        <!-- Course Card Image Control -->
                        <div class="field field-full">
                            <label>Course Photo</label>
                            <div class="img-studio">
                                <div class="img-preview-box">
                                    <img id="courseImgPreview" src="../<?= $h($course['image'] ?: 'assets/image/course-dev.jpg') ?>" alt="Course preview">
                                </div>
                                <div class="img-controls">
                                    <div class="field">
                                        <label for="imageFileInput">Upload a new photo</label>
                                        <input type="file" name="image_file" id="imageFileInput" accept=".jpg,.jpeg,.png,.webp,image/*">
                                    </div>
                                    <?php if ($availableImages !== []): ?>
                                        <div>
                                            <p class="help">Or pick an existing photo:</p>
                                            <div class="preset-gallery" id="presetGallery">
                                                <?php foreach ($availableImages as $imgRel): ?>
                                                    <button type="button" class="preset-thumb <?= $course['image'] === $imgRel ? 'is-picked' : '' ?>" data-img-src="<?= $h($imgRel) ?>" title="<?= $h(basename($imgRel)) ?>">
                                                        <img src="../<?= $h($imgRel) ?>" alt="<?= $h(basename($imgRel)) ?>" loading="lazy">
                                                    </button>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="field field-full">
                            <label for="short_description">Short Summary (shown on homepage card)</label>
                            <input id="short_description" name="short_description" type="text" maxlength="<?= $maxShortDesc ?>" value="<?= $h($course['short_description']) ?>" placeholder="One or two crisp lines about what students learn">
                        </div>
                        <div class="field field-full">
                            <label for="description">Full Course Description</label>
                            <textarea id="description" name="description" required><?= $h($course['description']) ?></textarea>
                        </div>
                        <div class="field field-full">
                            <label for="syllabus">Skills &amp; Syllabus</label>
                            <textarea class="syllabus" id="syllabus" name="syllabus" required placeholder="e.g. HTML5 • CSS3 • JavaScript • PHP • MySQL"><?= $h($course['syllabus']) ?></textarea>
                            <p class="help">Separate skills with bullets (<code>•</code>) or commas so they appear as clean tags on the card.</p>
                        </div>

                        <div class="field field-full">
                            <details class="adm-collapse">
                                <summary>Fees &amp; Track Highlights (Optional)</summary>
                                <div class="adm-collapse-body">
                                    <div class="form-grid">
                                        <div class="field">
                                            <label for="fee_basic">Foundation Fee (&#8377;)</label>
                                            <input id="fee_basic" name="fee_basic" type="text" value="<?= (int) ($course['fee_basic'] ?? 3000) ?>">
                                        </div>
                                        <div class="field">
                                            <label for="fee_pro">Pro Track Fee (&#8377;)</label>
                                            <input id="fee_pro" name="fee_pro" type="text" value="<?= (int) ($course['fee_pro'] ?? 5000) ?>">
                                        </div>
                                        <div class="field">
                                            <label for="batch_start_date">Batch Start Date (All Students)</label>
                                            <input id="batch_start_date" name="batch_start_date" type="date" value="<?= $h($course['batch_start_date'] ?? '') ?>">
                                        </div>
                                        <div class="field">
                                            <label for="batch_timing">Batch Timing (e.g. 10:00 AM - 12:00 PM)</label>
                                            <input id="batch_timing" name="batch_timing" type="text" maxlength="80" value="<?= $h($course['batch_timing'] ?? '') ?>" placeholder="10:00 AM - 12:00 PM">
                                        </div>
                                        <div class="field">
                                            <label for="plan_basic">Foundation Plan Highlights (1 per line)</label>
                                            <textarea id="plan_basic" name="plan_basic" placeholder="Core training + small demo projects&#10;Complimentary Communication &amp; Personality Dev"><?= $h($course['plan_basic'] ?? '') ?></textarea>
                                        </div>
                                        <div class="field">
                                            <label for="plan_pro">Pro Plan Highlights (1 per line)</label>
                                            <textarea id="plan_pro" name="plan_pro" placeholder="Production-grade real projects &amp; System Design&#10;Included Prompt Engineering + Complimentary Soft Skills"><?= $h($course['plan_pro'] ?? '') ?></textarea>
                                        </div>
                                    </div>
                                </div>
                            </details>
                        </div>

                        <div class="field field-full">
                            <details class="adm-collapse">
                                <summary>Advanced Settings (URL Slug &amp; Image Path)</summary>
                                <div class="adm-collapse-body">
                                    <div class="form-grid">
                                        <div class="field">
                                            <label for="slug">URL Slug (auto-generated if blank)</label>
                                            <input id="slug" name="slug" type="text" maxlength="255" value="<?= $h($course['slug']) ?>" placeholder="Auto-generated from title">
                                        </div>
                                        <div class="field">
                                            <label for="imagePathInput">Manual Image Path</label>
                                            <input type="text" id="imagePathInput" name="image" value="<?= $h($course['image']) ?>" placeholder="assets/image/course-dev.jpg">
                                        </div>
                                    </div>
                                </div>
                            </details>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button class="btn btn-primary" type="submit"><?= $isEditing ? 'Save Changes' : 'Add Course to Website' ?></button>
                        <a class="btn" href="<?= $h($pageFile) ?>">Cancel</a>
                    </div>
                </form>
            </div>
        </section>
        <?php endif; ?>

        <!-- ===== COURSE LIST TABLE ===== -->
        <section class="panel" <?= $courses ? 'data-directory' : '' ?>>
            <div class="panel-head">
                <h2>Published courses</h2>
                <span class="badge" data-count role="status"><?= count($courses) ?> live</span>
            </div>
            <?php if ($courses === []): ?>
                <div class="empty">No courses added yet. Add your first course above!</div>
            <?php else: ?>
            <div class="list-tools" role="search" aria-label="Find courses">
                <div class="list-search">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="7"/><path d="m16 16 5 5"/></svg>
                    <input type="search" class="ctl-input" placeholder="Search courses or categories" aria-label="Search courses or categories">
                </div>
                <select class="ctl-select" aria-label="Course placement">
                    <option value="">All courses</option>
                    <option value="featured" <?= ($_GET['view'] ?? '') === 'featured' ? 'selected' : '' ?>>Featured</option>
                    <option value="standard">Standard</option>
                </select>
                <button type="button" class="list-reset" hidden>Clear filters</button>
            </div>
            <div class="empty" hidden>No matching courses. Try another search or clear the filters.</div>
                <div class="table-wrap" data-results>
                    <table class="record-list">
                        <thead>
                            <tr>
                                <th scope="col">Course</th>
                                <th scope="col">Duration</th>
                                <th scope="col">Placement</th>
                                <th scope="col">Bookings</th>
                                <th scope="col" class="action-pair">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($courses as $entry):
                                $cTitle = trim((string) ($entry['title'] ?? ''));
                                $enrolledNum = $enrollCounts[$entry['id']] ?? 0;
                                $category = $categories[$entry['category']] ?? $entry['category'];
                                $featured = (int) $entry['featured'] === 1;
                                ?>
                                <tr data-group="<?= $featured ? 'featured' : 'standard' ?>" data-search="<?= $h($cTitle . ' ' . $category) ?>">
                                    <td>
                                        <div class="course-info">
                                            <img class="tbl-thumb" src="../<?= $h($entry['image']) ?>" alt="" loading="lazy">
                                            <div><strong><?= $h($cTitle) ?></strong><small><?= $h($category) ?></small></div>
                                        </div>
                                    </td>
                                    <td><?= $h($entry['duration']) ?></td>
                                    <td><span class="badge <?= $featured ? 'featured' : '' ?>"><?= $featured ? 'Featured' : 'Standard' ?></span></td>
                                    <td>
                                        <a href="enrollments?course=<?= rawurlencode((string) $entry['title']) ?>" class="booked-link">
                                            <?= (int) $enrolledNum ?> booked &rarr;
                                        </a>
                                    </td>
                                    <td>
                                        <div class="tbl-actions">
                                            <a class="btn btn-sm" href="<?= $h($pageFile) ?>?edit=<?= (int) $entry['id'] ?>#course-form">Edit</a>
                                            <form method="post" action="<?= $h($pageFile) ?>" onsubmit="return confirm('Move this course to Trash? You can restore it anytime.');">
                                                <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int) $entry['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-danger">Move to Trash</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
        </div>
    </main>

    <script>
        (() => {
            const preview = document.getElementById('courseImgPreview');
            const pathInput = document.getElementById('imagePathInput');
            const fileInput = document.getElementById('imageFileInput');
            const thumbs = Array.from(document.querySelectorAll('#presetGallery .preset-thumb'));

            thumbs.forEach((btn) => {
                btn.addEventListener('click', () => {
                    const rel = btn.dataset.imgSrc || '';
                    pathInput.value = rel;
                    preview.src = '../' + rel;
                    thumbs.forEach((b) => b.classList.toggle('is-picked', b === btn));
                    if (fileInput) fileInput.value = '';
                });
            });

            if (pathInput) {
                pathInput.addEventListener('input', () => {
                    const v = pathInput.value.trim();
                    if (v) preview.src = v.startsWith('http') || v.startsWith('/') ? v : '../' + v;
                });
            }

            if (fileInput) {
                fileInput.addEventListener('change', () => {
                    const f = fileInput.files && fileInput.files[0];
                    if (!f) return;
                    preview.src = URL.createObjectURL(f);
                    thumbs.forEach((b) => b.classList.remove('is-picked'));
                });
            }
        })();
    </script>
    <script src="assets/admin-list.js?v=<?= filemtime(__DIR__ . '/assets/admin-list.js') ?>"></script>
    <script src="assets/admin-nav.js?v=<?= @filemtime(__DIR__ . '/assets/admin-nav.js') ?: 1 ?>"></script>
</body>
</html>
