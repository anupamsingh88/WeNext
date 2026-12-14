<?php
/* ===== SITECONTENT.PHP (ADMIN): Edit Hero, Simulator, Studio Schedule & Images ===== */
session_start();

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login');
    exit;
}

require_once __DIR__ . '/../db.php';
ensureSiteContentSchema($conn);

$pageFile = 'site-content';
/*
$logo     = '../assets/image/wenextlogo.png?v=' . (@filemtime(__DIR__ . '/../assets/image/wenextlogo.png') ?: 1);
*/
$brandConfig = require __DIR__ . '/../config.php';
$logo = '../' . $brandConfig['logo_src'];

$navLinks = [
    'dashboard'       => 'Dashboard',
    'enrollments' => 'Enrolled Students',
    'courses'     => 'Courses',
    'team'        => 'Team & Mentors',
    'site-content' => 'Site Content',
    '../home'    => 'Live Site',
    'logout'      => 'Logout',
];

$h = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');

function postStr(string $k, string $default = ''): string
{
    $v = $_POST[$k] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function linesToArray(string $raw): array
{
    $lines = preg_split('/\r?\n/', $raw);
    $out = [];
    if (is_array($lines)) {
        foreach ($lines as $line) {
            $t = trim($line);
            if ($t !== '') {
                $out[] = $t;
            }
        }
    }
    return $out;
}

function getAvailableSiteImages(): array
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

function handleStudioBgUpload(array &$errors): ?string
{
    if (empty($_FILES['studio_bg_file']) || !is_array($_FILES['studio_bg_file'])) {
        return null;
    }
    $errCode = (int) ($_FILES['studio_bg_file']['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        $errors[] = 'Studio image upload failed.';
        return null;
    }
    $tmpName  = (string) ($_FILES['studio_bg_file']['tmp_name'] ?? '');
    $origName = (string) ($_FILES['studio_bg_file']['name'] ?? '');
    $size     = (int) ($_FILES['studio_bg_file']['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        $errors[] = 'Uploaded image must be under 5 MB.';
        return null;
    }
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || @getimagesize($tmpName) === false) {
        $errors[] = 'Only valid JPG, PNG, or WEBP images are allowed.';
        return null;
    }
    $dir = __DIR__ . '/../assets/image/courses';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        $errors[] = 'Could not create upload folder.';
        return null;
    }
    $name = 'studio-' . substr(bin2hex(random_bytes(4)), 0, 8) . '.' . $ext;
    if (!move_uploaded_file($tmpName, $dir . '/' . $name)) {
        $errors[] = 'Could not save uploaded studio image.';
        return null;
    }
    return 'assets/image/courses/' . $name;
}

$csrfToken = $_SESSION['site_content_csrf'] ?? '';
if (!is_string($csrfToken) || $csrfToken === '') {
    $csrfToken = bin2hex(random_bytes(32));
    $_SESSION['site_content_csrf'] = $csrfToken;
}

$notice = (string) ($_SESSION['site_content_notice'] ?? '');
unset($_SESSION['site_content_notice']);
$errors = [];

$activeTab = $_GET['tab'] ?? ($_POST['active_tab'] ?? 'schedule');
if (!in_array($activeTab, ['schedule', 'hero', 'studio'], true)) {
    $activeTab = 'schedule';
}

$content = loadSiteContent($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $section = $_POST['section'] ?? '';

    if (!is_string($token) || !hash_equals($csrfToken, $token)) {
        http_response_code(403);
        $errors[] = 'Session expired. Please refresh and try again.';
    } elseif ($section === 'save_schedule_day') {
        $id        = (int) ($_POST['id'] ?? 0);
        $dayTitle  = postStr('day_title', 'Mon, Batch 2026');
        $badgeText = postStr('badge_text', 'Today');
        $ev1t = postStr('ev1_title'); $ev1tm = postStr('ev1_time'); $ev1s = postStr('ev1_span', '1 / 4');
        $ev2t = postStr('ev2_title'); $ev2tm = postStr('ev2_time'); $ev2s = postStr('ev2_span', '4 / 6');
        $ev3t = postStr('ev3_title'); $ev3tm = postStr('ev3_time'); $ev3s = postStr('ev3_span', '3 / 5');
        $ev4t = postStr('ev4_title'); $ev4tm = postStr('ev4_time'); $ev4s = postStr('ev4_span', '2 / 6');
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);

        if ($dayTitle === '' || $ev1t === '' || $ev2t === '' || $ev3t === '' || $ev4t === '') {
            $errors[] = 'Day title and all 4 schedule slot titles are required.';
        } else {
            if ($id > 0) {
                $stmt = $conn->prepare(
                    'UPDATE studio_schedules
                     SET day_title = ?, badge_text = ?, ev1_title = ?, ev1_time = ?, ev1_span = ?,
                         ev2_title = ?, ev2_time = ?, ev2_span = ?, ev3_title = ?, ev3_time = ?, ev3_span = ?,
                         ev4_title = ?, ev4_time = ?, ev4_span = ?, sort_order = ?
                     WHERE id = ?'
                );
                if ($stmt) {
                    $stmt->bind_param('ssssssssssssssii', $dayTitle, $badgeText, $ev1t, $ev1tm, $ev1s, $ev2t, $ev2tm, $ev2s, $ev3t, $ev3tm, $ev3s, $ev4t, $ev4tm, $ev4s, $sortOrder, $id);
                    $stmt->execute();
                    $stmt->close();
                }
                $_SESSION['site_content_notice'] = "Schedule for \"$dayTitle\" updated!";
            } else {
                $stmt = $conn->prepare(
                    'INSERT INTO studio_schedules
                     (day_title, badge_text, ev1_title, ev1_time, ev1_span, ev2_title, ev2_time, ev2_span, ev3_title, ev3_time, ev3_span, ev4_title, ev4_time, ev4_span, sort_order)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                if ($stmt) {
                    $stmt->bind_param('ssssssssssssssi', $dayTitle, $badgeText, $ev1t, $ev1tm, $ev1s, $ev2t, $ev2tm, $ev2s, $ev3t, $ev3tm, $ev3s, $ev4t, $ev4tm, $ev4s, $sortOrder);
                    $stmt->execute();
                    $stmt->close();
                }
                $_SESSION['site_content_notice'] = "New schedule day \"$dayTitle\" added!";
            }
            header("Location: $pageFile?tab=schedule");
            exit;
        }
    } elseif ($section === 'delete_schedule_day') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $conn->prepare('DELETE FROM studio_schedules WHERE id = ?');
            if ($stmt) {
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
            }
            $_SESSION['site_content_notice'] = 'Schedule day removed.';
        }
        header("Location: $pageFile?tab=schedule");
        exit;
    } elseif ($section === 'save_hero') {
        $flipArr = linesToArray(postStr('flip_words'));
        if ($flipArr === []) {
            $flipArr = ['Shaping Futures.'];
        }
        $heroCopy = [
            'eyebrow'    => postStr('eyebrow', $content['hero_copy']['eyebrow']),
            'heading'    => postStr('heading', $content['hero_copy']['heading']),
            'flip_words' => $flipArr,
            'sub'        => postStr('sub', $content['hero_copy']['sub']),
            'm1_val'     => postStr('m1_val', '3'),
            'm1_suffix'  => postStr('m1_suffix', ' Months'),
            'm1_label'   => postStr('m1_label', 'Intensive Training'),
            'm2_val'     => postStr('m2_val', '100'),
            'm2_suffix'  => postStr('m2_suffix', '%'),
            'm2_label'   => postStr('m2_label', 'Live Projects'),
            'm3_val'     => postStr('m3_val', '12'),
            'm3_suffix'  => postStr('m3_suffix', ' Weeks'),
            'm3_label'   => postStr('m3_label', 'Structured Roadmap'),
        ];
        $heroSim = [
            'top_title'     => postStr('top_title', 'Batch 2026 Open'),
            'top_sub'       => postStr('top_sub', 'Mentor-led Studio'),
            'bottom_title'  => postStr('bottom_title', 'Industry Certified'),
            'bottom_sub'    => postStr('bottom_sub', 'Portfolio Verified'),
            'tab_code'      => postStr('tab_code', 'Full Stack'),
            'tab_design'    => postStr('tab_design', 'Design'),
            'tab_office'    => postStr('tab_office', 'Data & Office'),
            'code_file'     => postStr('code_file', 'app/landing.php → live preview'),
            'code_badge'    => postStr('code_badge', 'Writing Code...'),
            'site_url'      => postStr('site_url', 'wenext.app/student'),
            'site_chip'     => postStr('site_chip', 'Portfolio v1'),
            'site_title'    => postStr('site_title', 'Build Real Apps'),
            'site_btn'      => postStr('site_btn', 'Join Batch'),
            'site_stat'     => postStr('site_stat', '4 Live Projects'),
            'terminal_text' => postStr('terminal_text', 'Typing layout & PHP modules...'),
            'design_file'   => postStr('design_file', 'Artboard 01 · Brand_Poster.fig'),
            'design_tag'    => postStr('design_tag', 'Brand Identity'),
            'design_title'  => postStr('design_title', 'Visual System'),
            'office_file'   => postStr('office_file', 'Placement_MIS_2026.xlsx'),
            'foot_caption'  => postStr('foot_caption', 'Interactive Auto Studio · Click any tab'),
            'foot_cta'      => postStr('foot_cta', 'Join Next Batch →'),
        ];

        saveSiteSetting($conn, 'hero_copy', $heroCopy);
        saveSiteSetting($conn, 'hero_simulator', $heroSim);
        $_SESSION['site_content_notice'] = 'Hero copy & interactive simulator updated live!';
        header("Location: $pageFile?tab=hero");
        exit;
    } elseif ($section === 'save_studio') {
        $bgImage = postStr('bg_image', $content['studio_bento']['bg_image']);
        $uploaded = handleStudioBgUpload($errors);
        if ($uploaded !== null) {
            $bgImage = $uploaded;
        }
        $quotes = linesToArray(postStr('quotes'));
        if ($quotes === []) {
            $quotes = $content['studio_bento']['quotes'];
        }
        $studioBento = [
            'eyebrow'   => postStr('studio_eyebrow', 'DAILY STUDIO EXPERIENCE'),
            'headline'  => postStr('studio_headline', 'Make Every Session Count'),
            'subtext'   => postStr('studio_subtext', 'Live projects, mentor feedback, and real career workflows — all in one studio.'),
            'cta_label' => postStr('studio_cta_label', 'Explore Studio'),
            'bg_image'  => $bgImage ?: 'assets/image/hero-students.jpg',
            'quotes'    => $quotes,
        ];
        $skills = linesToArray(postStr('skills_ticker'));
        $commits = linesToArray(postStr('commitments'));

        if ($errors === []) {
            saveSiteSetting($conn, 'studio_bento', $studioBento);
            if ($skills !== []) {
                saveSiteSetting($conn, 'skills_ticker', $skills);
            }
            if ($commits !== []) {
                saveSiteSetting($conn, 'commitments', $commits);
            }
            $_SESSION['site_content_notice'] = 'Studio card image, quotes, skills ticker & commitments saved live!';
            header("Location: $pageFile?tab=studio");
            exit;
        }
    }
}

$content         = loadSiteContent($conn);
$schedules       = loadStudioSchedules($conn);
$heroCopy        = $content['hero_copy'];
$heroSim         = $content['hero_simulator'];
$studioBento     = $content['studio_bento'];
$skillsTicker    = $content['skills_ticker'];
$commitments     = $content['commitments'];
$availableImages = getAvailableSiteImages();

$spanPresets = [
    '1 / 4' => 'Early Block (10AM – 2PM)',
    '1 / 3' => 'Morning Short (10AM – 12PM)',
    '2 / 5' => 'Mid Block (12PM – 4PM)',
    '2 / 6' => 'Full Sprint (11AM – 5:30PM)',
    '3 / 5' => 'Afternoon (1PM – 3PM)',
    '3 / 6' => 'Mid-to-Evening (1PM – 6PM)',
    '4 / 6' => 'Evening (4PM – 6PM)',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Site &amp; Studio Content | WeNext Admin</title>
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

        .section-tabs { display: flex; flex-wrap: wrap; gap: 8px; }
        .section-tab {
            padding: 10px 18px;
            border-radius: 999px;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--prussian);
            font-weight: 700;
            font-size: 0.88rem;
            transition: all 0.18s ease;
        }
        .section-tab:hover { border-color: var(--lion); background: var(--coral-soft); }
        .section-tab.is-active { background: var(--prussian); border-color: var(--prussian); color: #fff; }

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
        .panel-head h2 { margin: 0; font-size: 1.18rem; font-weight: 800; color: var(--prussian); }
        .panel-body { padding: 22px 24px; display: grid; gap: 18px; }

        .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 15px; }
        .form-grid-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
        .field { display: flex; flex-direction: column; gap: 6px; }
        .field-full { grid-column: 1 / -1; }
        .field label { font-size: 0.74rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: var(--muted); }
        .field input[type="text"], .field input[type="number"], .field select, .field textarea {
            width: 100%;
            padding: 10px 12px;
            border-radius: 10px;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--prussian);
            font-size: 0.9rem;
            font-weight: 600;
        }
        .field textarea { min-height: 108px; resize: vertical; }
        .field input:focus, .field select:focus, .field textarea:focus {
            outline: none;
            border-color: var(--lion);
            box-shadow: 0 0 0 3px var(--focus-ring);
        }

        .slot-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        .slot-card { padding: 14px; border-radius: 14px; background: #fff; border: 1px solid var(--line); display: grid; gap: 10px; }
        .slot-card h4 { margin: 0; font-size: 0.82rem; text-transform: uppercase; letter-spacing: 0.06em; color: var(--lion-text); }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 16px;
            border-radius: 11px;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--prussian);
            font-weight: 700;
            font-size: 0.88rem;
            cursor: pointer;
            transition: all 0.18s;
        }
        .btn:hover { border-color: var(--lion); background: var(--coral-soft); transform: translateY(-1px); }
        .btn-primary { background: var(--prussian); border-color: var(--prussian); color: #fff; }
        .btn-primary:hover { background: var(--prussian-mid); border-color: var(--prussian-mid); color: #fff; }
        .btn-danger { border-color: #E7B3A9; background: #FFF4F2; color: #A63423; }
        .btn-danger:hover { background: #FDE5E0; }

        .img-studio { display: grid; grid-template-columns: 220px 1fr; gap: 16px; padding: 14px; border-radius: 14px; background: #fff; border: 1px solid var(--line); }
        .img-preview-box { border-radius: 12px; overflow: hidden; border: 1px solid var(--line); aspect-ratio: 16 / 10; background: var(--beige); }
        .img-preview-box img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .preset-gallery { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
        .preset-thumb { width: 64px; height: 44px; padding: 0; border-radius: 8px; border: 2px solid var(--line); overflow: hidden; cursor: pointer; background: #fff; }
        .preset-thumb.is-picked { border-color: var(--prussian); box-shadow: 0 0 0 3px var(--focus-ring); }
        .preset-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }

        .notice, .error-box { padding: 13px 16px; border-radius: 12px; font-weight: 700; }
        .notice { border: 1px solid #B7E4C7; background: #EAF9EF; color: #166534; }
        .error-box { border: 1px solid #F2B1A1; background: #FFF0EC; color: #9A3D2B; }

        @media (max-width: 820px) {
            .form-grid, .form-grid-3, .slot-grid, .img-studio { grid-template-columns: 1fr; }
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
                <span class="brand-pill">Site Content</span>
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
                <h1 class="page-heading">Dynamic Site &amp; Studio Content</h1>
                <p class="page-subtitle">Control the Studio Schedule, Hero Simulator, Quotes, Skills Ribbon &amp; Studio Photos straight from the database.</p>
            </div>
            <a class="btn" href="dashboard">&larr; Dashboard</a>
        </div>

        <?php if ($notice !== ''): ?>
            <div class="notice" role="status"><?= $h($notice) ?></div>
        <?php endif; ?>
        <?php if ($errors !== []): ?>
            <div class="error-box" role="alert"><?= $h(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <div class="section-tabs" role="tablist">
            <a href="<?= $h($pageFile) ?>?tab=schedule" class="section-tab <?= $activeTab === 'schedule' ? 'is-active' : '' ?>">1. Studio Schedule (Batch Calendar)</a>
            <a href="<?= $h($pageFile) ?>?tab=hero" class="section-tab <?= $activeTab === 'hero' ? 'is-active' : '' ?>">2. Hero &amp; Live Simulator</a>
            <a href="<?= $h($pageFile) ?>?tab=studio" class="section-tab <?= $activeTab === 'studio' ? 'is-active' : '' ?>">3. Studio Photo, Quotes &amp; Skills</a>
        </div>

        <?php if ($activeTab === 'schedule'): ?>
            <?php foreach ($schedules as $idx => $day): ?>
                <section class="panel">
                    <div class="panel-head">
                        <h2><?= $h($day['day_title']) ?></h2>
                        <?php if (!empty($day['id']) && count($schedules) > 1): ?>
                            <form method="post" action="<?= $h($pageFile) ?>?tab=schedule" onsubmit="return confirm('Remove this schedule day?');">
                                <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                                <input type="hidden" name="section" value="delete_schedule_day">
                                <input type="hidden" name="id" value="<?= (int) $day['id'] ?>">
                                <button type="submit" class="btn btn-danger">Remove Day</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <div class="panel-body">
                        <form method="post" action="<?= $h($pageFile) ?>?tab=schedule">
                            <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                            <input type="hidden" name="section" value="save_schedule_day">
                            <input type="hidden" name="id" value="<?= (int) ($day['id'] ?? 0) ?>">
                            <input type="hidden" name="sort_order" value="<?= (int) ($day['sort_order'] ?? $idx) ?>">

                            <div class="form-grid" style="margin-bottom: 14px;">
                                <div class="field">
                                    <label>Day Title (e.g. Mon, Batch 2026)</label>
                                    <input type="text" name="day_title" required value="<?= $h($day['day_title']) ?>">
                                </div>
                                <div class="field">
                                    <label>Status Pill (e.g. Today)</label>
                                    <input type="text" name="badge_text" required value="<?= $h($day['badge_text'] ?? 'Today') ?>">
                                </div>
                            </div>

                            <div class="slot-grid">
                                <?php for ($s = 1; $s <= 4; $s++):
                                    $curSpan = (string) ($day["ev{$s}_span"] ?? '1 / 4');
                                    ?>
                                    <div class="slot-card">
                                        <h4>Session Block 0<?= $s ?></h4>
                                        <div class="field">
                                            <label>Session Name</label>
                                            <input type="text" name="ev<?= $s ?>_title" required value="<?= $h($day["ev{$s}_title"] ?? '') ?>">
                                        </div>
                                        <div class="field">
                                            <label>Time Label</label>
                                            <input type="text" name="ev<?= $s ?>_time" required value="<?= $h($day["ev{$s}_time"] ?? '') ?>">
                                        </div>
                                        <div class="field">
                                            <label>Timeline Position</label>
                                            <select name="ev<?= $s ?>_span">
                                                <?php foreach ($spanPresets as $spVal => $spLbl): ?>
                                                    <option value="<?= $h($spVal) ?>" <?= $curSpan === $spVal ? 'selected' : '' ?>><?= $h($spLbl) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                <?php endfor; ?>
                            </div>

                            <div style="margin-top: 14px;">
                                <button type="submit" class="btn btn-primary">Save Day Schedule</button>
                            </div>
                        </form>
                    </div>
                </section>
            <?php endforeach; ?>

            <!-- Add New Schedule Day -->
            <section class="panel">
                <div class="panel-head">
                    <h2>+ Add Another Schedule Day</h2>
                </div>
                <div class="panel-body">
                    <form method="post" action="<?= $h($pageFile) ?>?tab=schedule">
                        <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                        <input type="hidden" name="section" value="save_schedule_day">
                        <input type="hidden" name="id" value="0">
                        <input type="hidden" name="sort_order" value="<?= count($schedules) ?>">

                        <div class="form-grid" style="margin-bottom: 14px;">
                            <div class="field">
                                <label>New Day Title</label>
                                <input type="text" name="day_title" placeholder="e.g. Sat, Hackathon" required>
                            </div>
                            <div class="field">
                                <label>Status Pill</label>
                                <input type="text" name="badge_text" value="Weekend" required>
                            </div>
                        </div>

                        <div class="slot-grid">
                            <div class="slot-card">
                                <h4>Session Block 01</h4>
                                <div class="field"><label>Session Name</label><input type="text" name="ev1_title" value="Morning Coding Lab" required></div>
                                <div class="field"><label>Time Label</label><input type="text" name="ev1_time" value="10:00 AM – 12:30 PM" required></div>
                                <div class="field"><label>Position</label><select name="ev1_span"><?php foreach ($spanPresets as $v => $l): ?><option value="<?= $h($v) ?>" <?= $v === '1 / 4' ? 'selected' : '' ?>><?= $h($l) ?></option><?php endforeach; ?></select></div>
                            </div>
                            <div class="slot-card">
                                <h4>Session Block 02</h4>
                                <div class="field"><label>Session Name</label><input type="text" name="ev2_title" value="1-on-1 Feedback" required></div>
                                <div class="field"><label>Time Label</label><input type="text" name="ev2_time" value="4:00 PM – 5:30 PM" required></div>
                                <div class="field"><label>Position</label><select name="ev2_span"><?php foreach ($spanPresets as $v => $l): ?><option value="<?= $h($v) ?>" <?= $v === '4 / 6' ? 'selected' : '' ?>><?= $h($l) ?></option><?php endforeach; ?></select></div>
                            </div>
                            <div class="slot-card">
                                <h4>Session Block 03</h4>
                                <div class="field"><label>Session Name</label><input type="text" name="ev3_title" value="UI Design Workshop" required></div>
                                <div class="field"><label>Time Label</label><input type="text" name="ev3_time" value="1:00 PM – 2:30 PM" required></div>
                                <div class="field"><label>Position</label><select name="ev3_span"><?php foreach ($spanPresets as $v => $l): ?><option value="<?= $h($v) ?>" <?= $v === '3 / 5' ? 'selected' : '' ?>><?= $h($l) ?></option><?php endforeach; ?></select></div>
                            </div>
                            <div class="slot-card">
                                <h4>Session Block 04</h4>
                                <div class="field"><label>Session Name</label><input type="text" name="ev4_title" value="Team Project Sprint" required></div>
                                <div class="field"><label>Time Label</label><input type="text" name="ev4_time" value="11:30 AM – 5:00 PM" required></div>
                                <div class="field"><label>Position</label><select name="ev4_span"><?php foreach ($spanPresets as $v => $l): ?><option value="<?= $h($v) ?>" <?= $v === '2 / 6' ? 'selected' : '' ?>><?= $h($l) ?></option><?php endforeach; ?></select></div>
                            </div>
                        </div>

                        <div style="margin-top: 14px;">
                            <button type="submit" class="btn btn-primary">Add Schedule Day</button>
                        </div>
                    </form>
                </div>
            </section>

        <?php elseif ($activeTab === 'hero'): ?>
            <form method="post" action="<?= $h($pageFile) ?>?tab=hero" style="display: grid; gap: 22px;">
                <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                <input type="hidden" name="section" value="save_hero">

                <section class="panel">
                    <div class="panel-head"><h2>Hero Heading &amp; Highlights</h2></div>
                    <div class="panel-body">
                        <div class="form-grid">
                            <div class="field">
                                <label>Top Eyebrow Badge</label>
                                <input type="text" name="eyebrow" value="<?= $h($heroCopy['eyebrow']) ?>">
                            </div>
                            <div class="field">
                                <label>Main Headline</label>
                                <input type="text" name="heading" value="<?= $h($heroCopy['heading']) ?>">
                            </div>
                            <div class="field field-full">
                                <label>Rotating Flip Phrases (one per line)</label>
                                <textarea name="flip_words"><?= $h(implode(PHP_EOL, (array) ($heroCopy['flip_words'] ?? []))) ?></textarea>
                            </div>
                            <div class="field field-full">
                                <label>Hero Subheadline</label>
                                <textarea name="sub"><?= $h($heroCopy['sub']) ?></textarea>
                            </div>
                        </div>
                        <div class="form-grid-3">
                            <?php for ($m = 1; $m <= 3; $m++): ?>
                                <div class="slot-card">
                                    <h4>Metric 0<?= $m ?></h4>
                                    <div class="field"><label>Number</label><input type="text" name="m<?= $m ?>_val" value="<?= $h($heroCopy["m{$m}_val"]) ?>"></div>
                                    <div class="field"><label>Suffix (e.g. Months, %)</label><input type="text" name="m<?= $m ?>_suffix" value="<?= $h($heroCopy["m{$m}_suffix"]) ?>"></div>
                                    <div class="field"><label>Label</label><input type="text" name="m<?= $m ?>_label" value="<?= $h($heroCopy["m{$m}_label"]) ?>"></div>
                                </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head"><h2>Hero Studio Simulator Card</h2></div>
                    <div class="panel-body">
                        <div class="form-grid">
                            <div class="field"><label>Top Floating Pill Title</label><input type="text" name="top_title" value="<?= $h($heroSim['top_title']) ?>"></div>
                            <div class="field"><label>Top Floating Pill Subtitle</label><input type="text" name="top_sub" value="<?= $h($heroSim['top_sub']) ?>"></div>
                            <div class="field"><label>Bottom Floating Pill Title</label><input type="text" name="bottom_title" value="<?= $h($heroSim['bottom_title']) ?>"></div>
                            <div class="field"><label>Bottom Floating Pill Subtitle</label><input type="text" name="bottom_sub" value="<?= $h($heroSim['bottom_sub']) ?>"></div>
                        </div>
                        <div class="form-grid-3">
                            <div class="field"><label>Tab 1 Label</label><input type="text" name="tab_code" value="<?= $h($heroSim['tab_code']) ?>"></div>
                            <div class="field"><label>Tab 2 Label</label><input type="text" name="tab_design" value="<?= $h($heroSim['tab_design']) ?>"></div>
                            <div class="field"><label>Tab 3 Label</label><input type="text" name="tab_office" value="<?= $h($heroSim['tab_office']) ?>"></div>
                        </div>
                        <div class="form-grid">
                            <div class="field"><label>Preview File Bar</label><input type="text" name="code_file" value="<?= $h($heroSim['code_file']) ?>"></div>
                            <div class="field"><label>Preview Status Pill</label><input type="text" name="code_badge" value="<?= $h($heroSim['code_badge']) ?>"></div>
                            <div class="field"><label>Mini Browser URL</label><input type="text" name="site_url" value="<?= $h($heroSim['site_url']) ?>"></div>
                            <div class="field"><label>Mini Browser Chip</label><input type="text" name="site_chip" value="<?= $h($heroSim['site_chip']) ?>"></div>
                            <div class="field"><label>Mini Browser Hero Title</label><input type="text" name="site_title" value="<?= $h($heroSim['site_title']) ?>"></div>
                            <div class="field"><label>Mini Browser Button</label><input type="text" name="site_btn" value="<?= $h($heroSim['site_btn']) ?>"></div>
                            <div class="field"><label>Mini Browser Projects Tag</label><input type="text" name="site_stat" value="<?= $h($heroSim['site_stat']) ?>"></div>
                            <div class="field"><label>Terminal Status Text</label><input type="text" name="terminal_text" value="<?= $h($heroSim['terminal_text']) ?>"></div>
                            <div class="field"><label>Design Artboard Title</label><input type="text" name="design_title" value="<?= $h($heroSim['design_title']) ?>"></div>
                            <div class="field"><label>Office Spreadsheet File</label><input type="text" name="office_file" value="<?= $h($heroSim['office_file']) ?>"></div>
                            <div class="field"><label>Simulator Footer Caption</label><input type="text" name="foot_caption" value="<?= $h($heroSim['foot_caption']) ?>"></div>
                            <div class="field"><label>Simulator Footer CTA</label><input type="text" name="foot_cta" value="<?= $h($heroSim['foot_cta']) ?>"></div>
                        </div>
                        <input type="hidden" name="design_file" value="<?= $h($heroSim['design_file']) ?>">
                        <input type="hidden" name="design_tag" value="<?= $h($heroSim['design_tag']) ?>">
                        <div>
                            <button type="submit" class="btn btn-primary">Save Hero &amp; Simulator</button>
                        </div>
                    </div>
                </section>
            </form>

        <?php else: ?>
            <form method="post" enctype="multipart/form-data" action="<?= $h($pageFile) ?>?tab=studio" style="display: grid; gap: 22px;">
                <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                <input type="hidden" name="section" value="save_studio">

                <section class="panel">
                    <div class="panel-head"><h2>Daily Studio Card, Image &amp; Quotes</h2></div>
                    <div class="panel-body">
                        <div class="img-studio">
                            <div class="img-preview-box">
                                <img id="studioBgPreview" src="../<?= $h($studioBento['bg_image']) ?>" alt="Studio background">
                            </div>
                            <div>
                                <div class="field">
                                    <label>Upload New Studio Background Photo</label>
                                    <input type="file" name="studio_bg_file" id="studioBgFile" accept=".jpg,.jpeg,.png,.webp,image/*">
                                </div>
                                <div class="field" style="margin-top: 10px;">
                                    <label>Or Photo Path</label>
                                    <input type="text" id="studioBgInput" name="bg_image" value="<?= $h($studioBento['bg_image']) ?>">
                                </div>
                                <?php if ($availableImages !== []): ?>
                                    <div class="preset-gallery" id="studioPresetGallery">
                                        <?php foreach ($availableImages as $imgRel): ?>
                                            <button type="button" class="preset-thumb <?= $studioBento['bg_image'] === $imgRel ? 'is-picked' : '' ?>" data-img-src="<?= $h($imgRel) ?>">
                                                <img src="../<?= $h($imgRel) ?>" alt="" loading="lazy">
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="form-grid">
                            <div class="field"><label>Studio Eyebrow</label><input type="text" name="studio_eyebrow" value="<?= $h($studioBento['eyebrow']) ?>"></div>
                            <div class="field"><label>Studio CTA Button</label><input type="text" name="studio_cta_label" value="<?= $h($studioBento['cta_label']) ?>"></div>
                            <div class="field"><label>Studio Headline</label><input type="text" name="studio_headline" value="<?= $h($studioBento['headline']) ?>"></div>
                            <div class="field"><label>Studio Subtext</label><input type="text" name="studio_subtext" value="<?= $h($studioBento['subtext']) ?>"></div>
                            <div class="field field-full">
                                <label>Rotating Studio Quotes (one per line)</label>
                                <textarea name="quotes"><?= $h(implode(PHP_EOL, (array) ($studioBento['quotes'] ?? []))) ?></textarea>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head"><h2>Skills Ticker &amp; Commitments</h2></div>
                    <div class="panel-body">
                        <div class="form-grid">
                            <div class="field">
                                <label>Skills Ticker Ribbon (one skill per line)</label>
                                <textarea style="min-height: 200px;" name="skills_ticker"><?= $h(implode(PHP_EOL, (array) $skillsTicker)) ?></textarea>
                            </div>
                            <div class="field">
                                <label>Our Commitments Checklist (one per line)</label>
                                <textarea style="min-height: 200px;" name="commitments"><?= $h(implode(PHP_EOL, (array) $commitments)) ?></textarea>
                            </div>
                        </div>
                        <div>
                            <button type="submit" class="btn btn-primary">Save Studio, Skills &amp; Commitments</button>
                        </div>
                    </div>
                </section>
            </form>
        <?php endif; ?>
    </main>

    <script>
        (() => {
            const preview = document.getElementById('studioBgPreview');
            const input = document.getElementById('studioBgInput');
            const file = document.getElementById('studioBgFile');
            const thumbs = Array.from(document.querySelectorAll('#studioPresetGallery .preset-thumb'));
            thumbs.forEach((b) => {
                b.addEventListener('click', () => {
                    const rel = b.dataset.imgSrc || '';
                    if (input) input.value = rel;
                    if (preview) preview.src = '../' + rel;
                    thumbs.forEach((x) => x.classList.toggle('is-picked', x === b));
                    if (file) file.value = '';
                });
            });
            if (file) {
                file.addEventListener('change', () => {
                    const f = file.files && file.files[0];
                    if (f && preview) preview.src = URL.createObjectURL(f);
                });
            }
        })();
    </script>
    <script src="assets/admin-nav.js?v=<?= @filemtime(__DIR__ . '/assets/admin-nav.js') ?: 1 ?>"></script>
</body>
</html>
