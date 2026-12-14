<?php
/* ===== COURSES.PHP (ADMIN) ===== */
session_start();

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login');
    exit;
}

require_once __DIR__ . '/../db.php';
ensureCoursesImageSchema($conn);

$pageFile        = 'courses';
/*
$logo            = '../assets/image/wenextlogo.png?v=' . (@filemtime(__DIR__ . '/../assets/image/wenextlogo.png') ?: 1);
*/
$brandConfig = require __DIR__ . '/../config.php';
$logo = '../' . $brandConfig['logo_src'];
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
        __DIR__ . '/../assets/image'         => 'assets/image/',
        __DIR__ . '/../assets/image/courses' => 'assets/image/courses/',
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

    $uploadDir = __DIR__ . '/../assets/image/courses';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        $errors[] = 'Could not create course image directory.';
        return null;
    }

    $safeBase = trim((string) preg_replace('/[^a-z0-9-]+/', '-', strtolower($slug ?: 'course')), '-') ?: 'course';
    $fileName = $safeBase . '-' . substr(bin2hex(random_bytes(4)), 0, 8) . '.' . $ext;
    $destPath = $uploadDir . '/' . $fileName;

    if (!move_uploaded_file($tmpName, $destPath)) {
        $errors[] = 'Could not save uploaded image file.';
        return null;
    }

    return 'assets/image/courses/' . $fileName;
}

$course = [
    'id' => 0, 'title' => '', 'slug' => '', 'category' => 'technical',
    'duration' => $defaultDuration, 'short_description' => '', 'description' => '',
    'syllabus' => '', 'featured' => 0, 'image' => 'assets/image/course-dev.jpg',
    'fee_basic' => 3000, 'fee_pro' => 5000, 'plan_basic' => '', 'plan_pro' => '',
];
$errors = [];

$notice = (string) ($_SESSION['course_notice'] ?? '');
unset($_SESSION['course_notice']);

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
            $errors[] = 'Invalid course selected for deletion.';
        } else {
            $stmt = $conn->prepare('DELETE FROM courses WHERE id = ?');
            if ($stmt) {
                $stmt->bind_param('i', $delId);
                if ($stmt->execute()) {
                    $_SESSION['course_notice'] = 'Course removed from website catalog.';
                    $stmt->close();
                    header('Location: ' . $pageFile);
                    exit;
                }
                $stmt->close();
            }
            $errors[] = 'Course could not be deleted.';
        }
    } else {
        foreach (['title', 'slug', 'category', 'duration', 'short_description', 'description', 'syllabus', 'image', 'plan_basic', 'plan_pro'] as $field) {
            $course[$field] = postText($field);
        }
        $course['id'] = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) ?: 0;
        $course['featured'] = isset($_POST['featured']) ? 1 : 0;
        $course['fee_basic'] = max(0, (int) ($_POST['fee_basic'] ?? 3000)) ?: 3000;
        $course['fee_pro']   = max(0, (int) ($_POST['fee_pro'] ?? 5000)) ?: 5000;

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
            $feeBasic = (int) $course['fee_basic'];
            $feePro   = (int) $course['fee_pro'];
            $values = [
                $course['title'], $course['slug'], $course['category'], $course['duration'],
                $course['short_description'], $course['description'], $course['syllabus'],
                $featured, $course['image'], $feeBasic, $feePro, $course['plan_basic'], $course['plan_pro'],
            ];

            if ($action === 'update') {
                $sql = 'UPDATE courses
                        SET title = ?, slug = ?, category = ?, duration = ?, short_description = ?, description = ?, syllabus = ?, featured = ?, image = ?, fee_basic = ?, fee_pro = ?, plan_basic = ?, plan_pro = ?
                        WHERE id = ?';
                $types = 'sssssssisiissi';
                $values[] = $course['id'];
                $successMessage = 'Course updated successfully — live on website!';
            } else {
                $sql = 'INSERT INTO courses (title, slug, category, duration, short_description, description, syllabus, featured, image, fee_basic, fee_pro, plan_basic, plan_pro)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
                $types = 'sssssssisiiss';
                $successMessage = 'New course added — live on website!';
            }

            $stmt = $conn->prepare($sql);
            if ($stmt === false) {
                error_log('Course save prepare failed: ' . $conn->error);
                $errors[] = 'Course could not be saved. Please try again.';
            } else {
                $stmt->bind_param($types, ...$values);
                if ($stmt->execute() && $stmt->affected_rows >= 0) {
                    $_SESSION['course_notice'] = $successMessage;
                    $stmt->close();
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
        $stmt = $conn->prepare('SELECT id, title, slug, category, duration, short_description, description, syllabus, featured, image, fee_basic, fee_pro, plan_basic, plan_pro FROM courses WHERE id = ?');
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
$cntRes = $conn->query('SELECT course, COUNT(*) AS total FROM enrollments GROUP BY course');
if ($cntRes) {
    while ($cr = $cntRes->fetch_assoc()) {
        $enrollCounts[trim((string) ($cr['course'] ?? ''))] = (int) ($cr['total'] ?? 0);
    }
}

$courseResult = $conn->query(
    "SELECT id, title, category, duration, featured, image, updated_at
     FROM courses
     ORDER BY featured DESC, FIELD(category, 'technical', 'graphics', 'non-technical'), id ASC"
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Courses | WeNext Admin</title>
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
        a { color: inherit; text-decoration: none; }
        button, input, select, textarea { font-family: inherit; }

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

        .shell { max-width: 1280px; margin: 0 auto; padding: 26px 24px 64px; display: grid; gap: 22px; }
        .page-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
        .page-heading { margin: 0 0 4px; font-size: clamp(1.6rem, 3vw, 2.1rem); font-weight: 800; letter-spacing: -0.04em; color: var(--prussian); }
        .page-subtitle { margin: 0; color: var(--muted); font-size: 0.95rem; }

        .panel {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 22px;
            box-shadow: 0 10px 26px -18px rgba(3, 42, 66, 0.2);
            overflow: hidden;
        }
        .panel-head {
            padding: 18px 24px;
            border-bottom: 1px solid var(--line);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            background: #fff;
        }
        .panel-head h2 { margin: 0; font-size: 1.2rem; font-weight: 800; letter-spacing: -0.03em; color: var(--prussian); }
        .panel-body { padding: 22px 24px; }
        .badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 5px 11px;
            border-radius: 999px;
            background: var(--prussian);
            color: var(--wheat);
            font: 700 12px "JetBrains Mono", monospace;
        }

        .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        .field { display: flex; flex-direction: column; gap: 7px; }
        .field-full { grid-column: 1 / -1; }
        .field label { color: var(--muted); font-size: 0.75rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; }
        .field input[type="text"], .field select, .field textarea {
            width: 100%;
            padding: 11px 13px;
            border: 1px solid var(--line);
            border-radius: 11px;
            background: #fff;
            color: var(--prussian);
            font-size: 0.92rem;
            font-weight: 600;
        }
        .field textarea { min-height: 96px; resize: vertical; }
        .field textarea.syllabus { min-height: 190px; }
        .field input:focus, .field select:focus, .field textarea:focus {
            outline: none;
            border-color: var(--lion);
            box-shadow: 0 0 0 3px var(--focus-ring);
        }
        .help { margin: 0; color: var(--muted); font-size: 0.82rem; line-height: 1.5; }

        /* Image Upload + Picker */
        .img-studio {
            display: grid;
            grid-template-columns: 240px 1fr;
            gap: 18px;
            padding: 16px;
            border-radius: 16px;
            background: #fff;
            border: 1px solid var(--line);
            align-items: start;
        }
        .img-preview-box {
            border-radius: 14px;
            overflow: hidden;
            border: 1px solid var(--line);
            background: var(--beige);
            aspect-ratio: 16 / 10;
            position: relative;
        }
        .img-preview-box img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .img-controls { display: grid; gap: 10px; }
        .upload-row { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .file-input {
            padding: 8px 10px;
            border-radius: 10px;
            border: 1px dashed var(--lion);
            background: var(--coral-soft);
            font-size: 0.84rem;
            font-weight: 600;
            color: var(--prussian);
            cursor: pointer;
        }
        .preset-gallery { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 4px; }
        .preset-thumb {
            width: 68px;
            height: 46px;
            border-radius: 9px;
            padding: 0;
            border: 2px solid var(--line);
            overflow: hidden;
            cursor: pointer;
            background: #fff;
            transition: transform 0.16s, border-color 0.16s;
        }
        .preset-thumb:hover { transform: scale(1.04); border-color: var(--lion); }
        .preset-thumb.is-picked { border-color: var(--prussian); box-shadow: 0 0 0 3px var(--focus-ring); }
        .preset-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }

        .check-row { display: inline-flex; align-items: center; gap: 9px; color: var(--prussian); font-weight: 700; cursor: pointer; }
        .check-row input { width: 18px; height: 18px; accent-color: var(--prussian); }
        .actions { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 18px; }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 16px;
            border: 1px solid var(--line);
            border-radius: 11px;
            background: #fff;
            color: var(--prussian);
            font-weight: 700;
            font-size: 0.9rem;
            cursor: pointer;
            transition: background 0.18s, border-color 0.18s, transform 0.18s;
        }
        .btn:hover { border-color: var(--lion); background: var(--coral-soft); transform: translateY(-1px); }
        .btn-primary { border-color: var(--prussian); background: var(--prussian); color: #fff; }
        .btn-primary:hover { background: var(--prussian-mid); border-color: var(--prussian-mid); color: #fff; }
        .btn-danger { border-color: #E7B3A9; background: #FFF4F2; color: #A63423; padding: 6px 11px; font-size: 0.8rem; }
        .btn-danger:hover { background: #FDE5E0; border-color: #D98272; }

        .notice, .error-box { padding: 13px 16px; border-radius: 12px; font-weight: 700; }
        .notice { border: 1px solid #B7E4C7; background: #EAF9EF; color: #166534; }
        .error-box { border: 1px solid #F2B1A1; background: #FFF0EC; color: #9A3D2B; }
        .error-box ul { margin: 0; padding-left: 20px; }

        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 780px; }
        th, td { padding: 13px 14px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: middle; }
        th { background: #F6F4E8; color: var(--prussian); font-size: 0.74rem; text-transform: uppercase; letter-spacing: 0.06em; font-weight: 800; }
        td { font-size: 0.9rem; background: #fff; }
        .tbl-thumb { width: 72px; height: 46px; border-radius: 9px; object-fit: cover; display: block; border: 1px solid var(--line); }
        .course-title { font-weight: 800; color: var(--prussian); }
        .tbl-actions { display: flex; align-items: center; gap: 8px; }
        .edit-link {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 8px;
            background: var(--coral-soft);
            color: var(--coral-text);
            font-weight: 700;
            font-size: 0.8rem;
        }
        .edit-link:hover { background: var(--prussian); color: #fff; }
        .empty { padding: 28px; color: var(--muted); text-align: center; }

        @media (max-width: 760px) {
            .img-studio { grid-template-columns: 1fr; }
            .form-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 640px) {
            .shell, .topbar-inner { padding-left: 16px; padding-right: 16px; }
            .panel-body { padding: 16px; }
        }
    </style>
    <link rel="stylesheet" href="assets/admin-responsive.css?v=<?= @filemtime(__DIR__ . '/assets/admin-responsive.css') ?: 1 ?>">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="dashboard">
                <?php /*
                <img class="brand-logo" src="<?= $h($logo) ?>" alt="WeNext" width="649" height="218">
                */ ?>
                <img class="brand-logo" src="<?= $h($logo) ?>" alt="<?= $h($brandConfig['logo_alt']) ?>" width="<?= (int) $brandConfig['logo_width'] ?>" height="<?= (int) $brandConfig['logo_height'] ?>">
                <span class="brand-pill">Courses</span>
            </a>
            <nav class="nav-links" aria-label="Admin navigation">
                <?php foreach ($navLinks as $file => $label): ?>
                    <a href="<?= $h($file) ?>" class="<?= $file === $pageFile ? 'is-active' : '' ?>"><?= $h($label) ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
    </header>

    <main class="shell">
        <div class="page-head">
            <div>
                <h1 class="page-heading">Manage Courses &amp; Images</h1>
                <p class="page-subtitle">Add or edit courses, upload card photos, and control everything shown on the live website.</p>
            </div>
            <a class="btn" href="dashboard">&larr; Dashboard</a>
        </div>

        <?php if ($notice !== ''): ?>
            <div class="notice" role="status"><?= $h($notice) ?></div>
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

        <!-- ===== ADD / EDIT FORM ===== -->
        <section class="panel" id="course-form">
            <div class="panel-head">
                <h2><?= $isEditing ? 'Edit Course: ' . $h($course['title']) : 'Add a New Course' ?></h2>
                <?php if ($isEditing): ?>
                    <a class="btn" href="<?= $h($pageFile) ?>">Cancel edit</a>
                <?php endif; ?>
            </div>
            <div class="panel-body">
                <form method="post" enctype="multipart/form-data" action="<?= $h($pageFile) ?><?= $isEditing ? '?edit=' . (int) $course['id'] : '' ?>">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                    <input type="hidden" name="action" value="<?= $isEditing ? 'update' : 'create' ?>">
                    <input type="hidden" name="id" value="<?= (int) $course['id'] ?>">

                    <div class="form-grid">
                        <div class="field">
                            <label for="title">Course title</label>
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
                            <label for="slug">Slug (URL identifier)</label>
                            <input id="slug" name="slug" type="text" maxlength="255" value="<?= $h($course['slug']) ?>" placeholder="Auto-generated from title if blank">
                        </div>
                        <div class="field">
                            <label for="duration">Course duration</label>
                            <input id="duration" name="duration" type="text" maxlength="<?= $maxDuration ?>" required value="<?= $h($course['duration']) ?>" placeholder="e.g. 3 months">
                        </div>

                        <!-- Course Card Image Control -->
                        <div class="field field-full">
                            <label>Course card image</label>
                            <div class="img-studio">
                                <div class="img-preview-box">
                                    <img id="courseImgPreview" src="../<?= $h($course['image'] ?: 'assets/image/course-dev.jpg') ?>" alt="Course preview">
                                </div>
                                <div class="img-controls">
                                    <div class="upload-row">
                                        <input type="file" name="image_file" id="imageFileInput" class="file-input" accept=".jpg,.jpeg,.png,.webp,image/*">
                                    </div>
                                    <div>
                                        <input type="text" id="imagePathInput" name="image" value="<?= $h($course['image']) ?>" placeholder="assets/image/course-dev.jpg">
                                    </div>
                                    <?php if ($availableImages !== []): ?>
                                        <div>
                                            <p class="help" style="margin-bottom:6px;">Or pick an existing image:</p>
                                            <div class="preset-gallery" id="presetGallery">
                                                <?php foreach ($availableImages as $imgRel): ?>
                                                    <button type="button" class="preset-thumb <?= $course['image'] === $imgRel ? 'is-picked' : '' ?>" data-img-src="<?= $h($imgRel) ?>" title="<?= $h($imgRel) ?>">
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
                            <label for="short_description">Short description (shown on homepage card)</label>
                            <input id="short_description" name="short_description" type="text" maxlength="<?= $maxShortDesc ?>" value="<?= $h($course['short_description']) ?>" placeholder="One or two crisp lines about what students learn">
                        </div>
                        <div class="field field-full">
                            <label for="description">Full course description</label>
                            <textarea id="description" name="description" required><?= $h($course['description']) ?></textarea>
                        </div>
                        <div class="field field-full">
                            <label for="syllabus">Skills &amp; Syllabus (comma / bullet separated tags or detailed plan)</label>
                            <textarea class="syllabus" id="syllabus" name="syllabus" required placeholder="e.g. HTML5 • CSS3 • JavaScript • PHP • MySQL"><?= $h($course['syllabus']) ?></textarea>
                            <p class="help">Bullet/comma items (like <code>HTML5 • CSS3 • JavaScript</code>) automatically render as skill tags on the homepage card &amp; syllabus drawer.</p>
                        </div>
                        <div class="field">
                            <label for="fee_basic">Foundation Fee (&#8377;)</label>
                            <input id="fee_basic" name="fee_basic" type="text" value="<?= (int) ($course['fee_basic'] ?? 3000) ?>">
                        </div>
                        <div class="field">
                            <label for="fee_pro">Pro Track Fee (&#8377;)</label>
                            <input id="fee_pro" name="fee_pro" type="text" value="<?= (int) ($course['fee_pro'] ?? 5000) ?>">
                        </div>
                        <div class="field">
                            <label for="plan_basic">Foundation Plan Highlights (1 per line)</label>
                            <textarea id="plan_basic" name="plan_basic" placeholder="Core training + small demo projects&#10;Complimentary Communication &amp; Personality Dev"><?= $h($course['plan_basic'] ?? '') ?></textarea>
                        </div>
                        <div class="field">
                            <label for="plan_pro">Pro Plan Highlights (1 per line)</label>
                            <textarea id="plan_pro" name="plan_pro" placeholder="Production-grade real projects &amp; System Design&#10;Included Prompt Engineering + Complimentary Soft Skills"><?= $h($course['plan_pro'] ?? '') ?></textarea>
                        </div>
                        <div class="field field-full">
                            <label class="check-row" for="featured">
                                <input id="featured" name="featured" type="checkbox" value="1" <?= (int) $course['featured'] === 1 ? 'checked' : '' ?>>
                                Mark as Featured course (shown first on homepage)
                            </label>
                        </div>
                    </div>

                    <div class="actions">
                        <button class="btn btn-primary" type="submit"><?= $isEditing ? 'Save Changes' : 'Add Course to Website' ?></button>
                        <?php if ($isEditing): ?>
                            <a class="btn" href="<?= $h($pageFile) ?>">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </section>

        <!-- ===== COURSE LIST TABLE ===== -->
        <section class="panel">
            <div class="panel-head">
                <h2>Published Courses</h2>
                <span class="badge"><?= count($courses) ?> live</span>
            </div>
            <?php if ($courses === []): ?>
                <div class="empty">No courses added yet. Add your first course above!</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Image</th>
                                <th>Course</th>
                                <th>Category</th>
                                <th>Duration</th>
                                <th>Enrolled</th>
                                <th>Featured</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($courses as $entry):
                                $enrolledNum = $enrollCounts[trim((string) $entry['title'])] ?? 0;
                                ?>
                                <tr>
                                    <td><img class="tbl-thumb" src="../<?= $h($entry['image']) ?>" alt="" loading="lazy"></td>
                                    <td class="course-title"><?= $h($entry['title']) ?></td>
                                    <td><?= $h($categories[$entry['category']] ?? $entry['category']) ?></td>
                                    <td><?= $h($entry['duration']) ?></td>
                                    <td>
                                        <a href="enrollments?course=<?= rawurlencode((string) $entry['title']) ?>" class="edit-link">
                                            <?= (int) $enrolledNum ?> students
                                        </a>
                                    </td>
                                    <td><?= (int) $entry['featured'] === 1 ? 'Featured' : 'Standard' ?></td>
                                    <td>
                                        <div class="tbl-actions">
                                            <a class="edit-link" href="<?= $h($pageFile) ?>?edit=<?= (int) $entry['id'] ?>#course-form">Edit</a>
                                            <form method="post" action="<?= $h($pageFile) ?>" onsubmit="return confirm('Delete this course from the website?');">
                                                <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int) $entry['id'] ?>">
                                                <button type="submit" class="btn btn-danger">Delete</button>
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
    <script src="assets/admin-nav.js?v=<?= @filemtime(__DIR__ . '/assets/admin-nav.js') ?: 1 ?>"></script>
</body>
</html>
