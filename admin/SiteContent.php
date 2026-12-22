<?php
/* ===== SITECONTENT.PHP (ADMIN): Edit Hero, Simulator, Studio Schedule & Images ===== */
session_start();

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login');
    exit;
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/media-optimizer.php';
ensureSiteContentSchema($conn);

$pageFile = 'site-content';
$activeNav = 'site-content';
$brandConfig = require __DIR__ . '/../config.php';
$activeBrand = loadBrandLogo($conn ?? null, $brandConfig);
$logo = '../' . $activeBrand['logo_src'];
$brandConfig['logo_alt'] = $activeBrand['logo_alt'];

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
    $dir = __DIR__ . '/../assets/upload/admin/courses';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        $errors[] = 'Could not create upload folder.';
        return null;
    }
    $baseName = 'studio-' . substr(bin2hex(random_bytes(4)), 0, 8);
    return optimizeAndSaveImageUpload(
        $tmpName,
        $origName,
        $dir,
        'assets/upload/admin/courses',
        $baseName,
        $errors,
        1600,
        82
    );
}

function handleBrandLogoUpload(array &$errors): ?string
{
    if (empty($_FILES['brand_logo_file']) || !is_array($_FILES['brand_logo_file'])) {
        return null;
    }
    $errCode = (int) ($_FILES['brand_logo_file']['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        $errors[] = 'Logo upload failed.';
        return null;
    }
    $tmpName  = (string) ($_FILES['brand_logo_file']['tmp_name'] ?? '');
    $origName = (string) ($_FILES['brand_logo_file']['name'] ?? '');
    $size     = (int) ($_FILES['brand_logo_file']['size'] ?? 0);
    if ($size <= 0 || $size > 2 * 1024 * 1024) {
        $errors[] = 'Logo file must be under 2 MB.';
        return null;
    }
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowed = ['png', 'jpg', 'jpeg', 'webp', 'svg'];
    if (!in_array($ext, $allowed, true)) {
        $errors[] = 'Logo must be PNG, JPG, WEBP, or SVG.';
        return null;
    }
    if ($ext !== 'svg' && @getimagesize($tmpName) === false) {
        $errors[] = 'Uploaded logo is not a valid image file.';
        return null;
    }
    $dir = __DIR__ . '/../assets/upload/admin/logo';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        $errors[] = 'Could not create logo upload folder.';
        return null;
    }
    $baseName = 'logo-' . substr(bin2hex(random_bytes(4)), 0, 8);
    return optimizeAndSaveImageUpload(
        $tmpName,
        $origName,
        $dir,
        'assets/upload/admin/logo',
        $baseName,
        $errors,
        800,
        88
    );
}

function getAvailableLogoImages(): array
{
    $found = [];
    $imgDir = __DIR__ . '/../assets/image';
    if (is_dir($imgDir)) {
        foreach (scandir($imgDir) ?: [] as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            if (stripos($f, 'logo') !== false || stripos($f, 'wenext') !== false) {
                $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
                if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg'], true) && is_file($imgDir . '/' . $f)) {
                    $found[] = 'assets/image/' . $f;
                }
            }
        }
    }
    $upDir = __DIR__ . '/../assets/upload/admin/logo';
    if (is_dir($upDir)) {
        foreach (scandir($upDir) ?: [] as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
            if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg'], true) && is_file($upDir . '/' . $f)) {
                $found[] = 'assets/upload/admin/logo/' . $f;
            }
        }
    }
    return array_values(array_unique($found));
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
        $dayTitle  = postStr('day_title', 'Mon, Batch 2027');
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
            'top_title'     => postStr('top_title', 'Batch 2027 Open'),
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
    } elseif ($section === 'save_logo') {
        $logoPath = postStr('logo_path', $activeBrand['logo']);
        $uploadedLogo = handleBrandLogoUpload($errors);
        if ($uploadedLogo !== null) {
            $logoPath = $uploadedLogo;
        }
        $logoAlt = postStr('logo_alt', $activeBrand['logo_alt']);
        if ($logoPath === '' || !is_file(__DIR__ . '/../' . ltrim($logoPath, '/'))) {
            $errors[] = 'Please upload a valid logo file or pick an existing logo.';
        }
        if ($errors === []) {
            saveSiteSetting($conn, 'brand_logo', [
                'logo_path' => ltrim($logoPath, '/'),
                'logo_alt'  => $logoAlt !== '' ? $logoAlt : 'WeNext Tech Academy',
            ]);
            $_SESSION['site_content_notice'] = 'Website logo updated live!';
            header("Location: $pageFile?tab=studio");
            exit;
        }
    } elseif ($section === 'reset_logo') {
        saveSiteSetting($conn, 'brand_logo', [
            'logo_path' => '',
            'logo_alt'  => (string) ($brandConfig['logo_alt'] ?? 'WeNext Tech Academy'),
        ]);
        $_SESSION['site_content_notice'] = 'Website logo reset to default.';
        header("Location: $pageFile?tab=studio");
        exit;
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
$availableLogos  = getAvailableLogoImages();

$spanPresets = [
    '1 / 4' => 'Morning Block (10AM – 2PM)',
    '1 / 3' => 'Morning Short (10AM – 12PM)',
    '2 / 5' => 'Mid Block (12PM – 4PM)',
    '2 / 6' => 'Full Day (11AM – 5:30PM)',
    '3 / 5' => 'Afternoon (1PM – 3PM)',
    '3 / 6' => 'Afternoon-to-Evening (1PM – 6PM)',
    '4 / 6' => 'Evening (4PM – 6PM)',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Website Content | WeNext Admin</title>
    <link rel="icon" type="image/webp" href="../assets/image/favicon.webp?v=<?= @filemtime(__DIR__ . '/../assets/image/favicon.webp') ?: 1 ?>">
    <link rel="stylesheet" href="../assets/css/fonts.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <link rel="stylesheet" href="assets/admin-ui.css?v=<?= @filemtime(__DIR__ . '/assets/admin-ui.css') ?: 1 ?>">
    <style>
        .slot-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        .slot-card { padding: 16px; border-radius: 14px; background: var(--surface); border: 1px solid var(--line); display: grid; grid-template-columns: minmax(0,1fr); gap: 12px; }
        .slot-card h4 { margin: 0; font-size: 14px; }
        .section-tabs { border: 1px solid var(--line); border-radius: 14px; background: #fff; }
        @container workspace (width < 560px) {
            .section-tabs { padding-inline: 10px; }
            .slot-card { padding: 12px; }
        }
        .day-summary-meta { display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .preset-thumb.is-logo img { object-fit: contain; padding: 4px; background: #fff; }
        @media (max-width: 820px) { .slot-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <?php require __DIR__ . '/includes/sidebar.php'; ?>

    <main class="adm-main">
        <div class="adm-container">
            <div class="page-head">
                <div>
                    <h1 class="page-heading">Website content</h1>
                    <p class="page-subtitle">Update your weekly schedule, homepage headline, studio photos, and brand logo.</p>
                </div>
            </div>

            <?php if ($notice !== ''): ?>
                <div class="notice" role="status"><?= $h($notice) ?></div>
            <?php endif; ?>
            <?php if ($errors !== []): ?>
                <div class="error-box" role="alert"><?= $h(implode(' ', $errors)) ?></div>
            <?php endif; ?>

            <nav class="section-tabs" aria-label="Website sections">
                <?php foreach (['schedule' => 'Schedule', 'hero' => 'Homepage', 'studio' => 'Brand &amp; studio'] as $key => $label): ?>
                    <a href="<?= $h($pageFile) ?>?tab=<?= $key ?>" class="section-tab" <?= $activeTab === $key ? 'aria-current="page"' : '' ?>><?= $label ?></a>
                <?php endforeach; ?>
            </nav>

            <?php if ($activeTab === 'schedule'): ?>
                <section class="panel">
                    <div class="panel-head">
                        <div>
                            <h2>Weekly schedule</h2>
                            <p class="panel-desc">Select a day to edit its four class sessions.</p>
                        </div>
                        <span class="badge"><?= count($schedules) ?> days</span>
                    </div>
                    <div class="panel-body" style="display: grid; gap: 12px;">
                        <?php foreach ($schedules as $idx => $day): ?>
                            <details class="adm-collapse" <?= $idx === 0 ? 'open' : '' ?>>
                                <summary>
                                    <span class="day-summary-meta">
                                        <span><?= $h($day['day_title']) ?></span>
                                        <span class="badge"><?= $h($day['badge_text'] ?? 'Today') ?></span>
                                    </span>
                                </summary>
                                <div class="adm-collapse-body">
                                    <form method="post" action="<?= $h($pageFile) ?>?tab=schedule">
                                        <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                                        <input type="hidden" name="section" value="save_schedule_day">
                                        <input type="hidden" name="id" value="<?= (int) ($day['id'] ?? 0) ?>">
                                        <input type="hidden" name="sort_order" value="<?= (int) ($day['sort_order'] ?? $idx) ?>">

                                        <div class="form-grid" style="margin-bottom: 14px;">
                                            <div class="field">
                                                <label>Day Title</label>
                                                <input type="text" name="day_title" required value="<?= $h($day['day_title']) ?>" placeholder="e.g. Mon, Batch 2027">
                                            </div>
                                            <div class="field">
                                                <label>Status Label</label>
                                                <input type="text" name="badge_text" required value="<?= $h($day['badge_text'] ?? 'Today') ?>" placeholder="e.g. Today">
                                            </div>
                                        </div>

                                        <div class="slot-grid">
                                            <?php for ($s = 1; $s <= 4; $s++):
                                                $curSpan = (string) ($day["ev{$s}_span"] ?? '1 / 4');
                                                ?>
                                                <div class="slot-card">
                                                    <h4>Session 0<?= $s ?></h4>
                                                    <div class="field">
                                                        <label>Session Name</label>
                                                        <input type="text" name="ev<?= $s ?>_title" required value="<?= $h($day["ev{$s}_title"] ?? '') ?>">
                                                    </div>
                                                    <div class="field">
                                                        <label>Time</label>
                                                        <input type="text" name="ev<?= $s ?>_time" required value="<?= $h($day["ev{$s}_time"] ?? '') ?>">
                                                    </div>
                                                    <div class="field">
                                                        <label>Time Slot Position</label>
                                                        <select name="ev<?= $s ?>_span">
                                                            <?php foreach ($spanPresets as $spVal => $spLbl): ?>
                                                                <option value="<?= $h($spVal) ?>" <?= $curSpan === $spVal ? 'selected' : '' ?>><?= $h($spLbl) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                </div>
                                            <?php endfor; ?>
                                        </div>

                                        <div class="form-actions">
                                            <button type="submit" class="btn btn-primary">Save Day Schedule</button>
                                            <?php if (!empty($day['id']) && count($schedules) > 1): ?>
                                                <button type="submit"
                                                        formaction="<?= $h($pageFile) ?>?tab=schedule"
                                                        name="section"
                                                        value="delete_schedule_day"
                                                        class="btn btn-danger btn-sm"
                                                        onclick="return confirm('Remove this schedule day?');">Remove Day</button>
                                            <?php endif; ?>
                                        </div>
                                    </form>
                                </div>
                            </details>
                        <?php endforeach; ?>

                        <!-- Add New Schedule Day (Collapsed by default) -->
                        <details class="adm-collapse">
                            <summary>+ Add Another Schedule Day</summary>
                            <div class="adm-collapse-body">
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
                                            <label>Status Label</label>
                                            <input type="text" name="badge_text" value="Weekend" required>
                                        </div>
                                    </div>

                                    <div class="slot-grid">
                                        <div class="slot-card">
                                            <h4>Session 01</h4>
                                            <div class="field"><label>Session Name</label><input type="text" name="ev1_title" value="Morning Coding Lab" required></div>
                                            <div class="field"><label>Time</label><input type="text" name="ev1_time" value="10:00 AM – 12:30 PM" required></div>
                                            <div class="field"><label>Time Slot Position</label><select name="ev1_span"><?php foreach ($spanPresets as $v => $l): ?><option value="<?= $h($v) ?>" <?= $v === '1 / 4' ? 'selected' : '' ?>><?= $h($l) ?></option><?php endforeach; ?></select></div>
                                        </div>
                                        <div class="slot-card">
                                            <h4>Session 02</h4>
                                            <div class="field"><label>Session Name</label><input type="text" name="ev2_title" value="1-on-1 Feedback" required></div>
                                            <div class="field"><label>Time</label><input type="text" name="ev2_time" value="4:00 PM – 5:30 PM" required></div>
                                            <div class="field"><label>Time Slot Position</label><select name="ev2_span"><?php foreach ($spanPresets as $v => $l): ?><option value="<?= $h($v) ?>" <?= $v === '4 / 6' ? 'selected' : '' ?>><?= $h($l) ?></option><?php endforeach; ?></select></div>
                                        </div>
                                        <div class="slot-card">
                                            <h4>Session 03</h4>
                                            <div class="field"><label>Session Name</label><input type="text" name="ev3_title" value="UI Design Workshop" required></div>
                                            <div class="field"><label>Time</label><input type="text" name="ev3_time" value="1:00 PM – 2:30 PM" required></div>
                                            <div class="field"><label>Time Slot Position</label><select name="ev3_span"><?php foreach ($spanPresets as $v => $l): ?><option value="<?= $h($v) ?>" <?= $v === '3 / 5' ? 'selected' : '' ?>><?= $h($l) ?></option><?php endforeach; ?></select></div>
                                        </div>
                                        <div class="slot-card">
                                            <h4>Session 04</h4>
                                            <div class="field"><label>Session Name</label><input type="text" name="ev4_title" value="Team Project Sprint" required></div>
                                            <div class="field"><label>Time</label><input type="text" name="ev4_time" value="11:30 AM – 5:00 PM" required></div>
                                            <div class="field"><label>Time Slot Position</label><select name="ev4_span"><?php foreach ($spanPresets as $v => $l): ?><option value="<?= $h($v) ?>" <?= $v === '2 / 6' ? 'selected' : '' ?>><?= $h($l) ?></option><?php endforeach; ?></select></div>
                                        </div>
                                    </div>

                                    <div class="form-actions">
                                        <button type="submit" class="btn btn-primary">Add Schedule Day</button>
                                    </div>
                                </form>
                            </div>
                        </details>
                    </div>
                </section>

            <?php elseif ($activeTab === 'hero'): ?>
                <form method="post" action="<?= $h($pageFile) ?>?tab=hero" style="display: grid; gap: 20px;">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                    <input type="hidden" name="section" value="save_hero">

                    <section class="panel">
                        <div class="panel-head">
                            <div>
                                <h2>Homepage headline &amp; highlights</h2>
                                <p class="panel-desc">This is the first thing visitors see when they open your website.</p>
                            </div>
                        </div>
                        <div class="panel-body" style="display: grid; gap: 16px;">
                            <div class="form-grid">
                                <div class="field">
                                    <label>Top Tagline (above headline)</label>
                                    <input type="text" name="eyebrow" value="<?= $h($heroCopy['eyebrow']) ?>">
                                </div>
                                <div class="field">
                                    <label>Main Headline</label>
                                    <input type="text" name="heading" value="<?= $h($heroCopy['heading']) ?>">
                                </div>
                                <div class="field field-full">
                                    <label>Rotating Phrases (1 per line)</label>
                                    <textarea name="flip_words"><?= $h(implode(PHP_EOL, (array) ($heroCopy['flip_words'] ?? []))) ?></textarea>
                                </div>
                                <div class="field field-full">
                                    <label>Short Intro Paragraph</label>
                                    <textarea name="sub"><?= $h($heroCopy['sub']) ?></textarea>
                                </div>
                            </div>
                            <div class="form-grid-3">
                                <?php for ($m = 1; $m <= 3; $m++): ?>
                                    <div class="slot-card">
                                        <h4>Highlight Number 0<?= $m ?></h4>
                                        <div class="field"><label>Number</label><input type="text" name="m<?= $m ?>_val" value="<?= $h($heroCopy["m{$m}_val"]) ?>"></div>
                                        <div class="field"><label>Unit (e.g. Months, %)</label><input type="text" name="m<?= $m ?>_suffix" value="<?= $h($heroCopy["m{$m}_suffix"]) ?>"></div>
                                        <div class="field"><label>Label</label><input type="text" name="m<?= $m ?>_label" value="<?= $h($heroCopy["m{$m}_label"]) ?>"></div>
                                    </div>
                                <?php endfor; ?>
                            </div>

                            <details class="adm-collapse">
                                <summary>Interactive Preview Card Labels (Optional / Advanced)</summary>
                                <div class="adm-collapse-body" style="display: grid; gap: 14px;">
                                    <p class="help">Only edit these if you want to change the text inside the animated laptop/code preview card on the homepage.</p>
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
                                </div>
                            </details>

                            <div>
                                <button type="submit" class="btn btn-primary">Save Homepage Hero</button>
                            </div>
                        </div>
                    </section>
                </form>

            <?php else: ?>
                <!-- Website logo Card -->
                <form method="post" enctype="multipart/form-data" action="<?= $h($pageFile) ?>?tab=studio">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                    <input type="hidden" name="section" value="save_logo">

                    <section class="panel">
                        <div class="panel-head">
                            <div>
                                <h2>Website logo</h2>
                                <p class="panel-desc">Change the brand logo shown across the website header, footer, and admin panel.</p>
                            </div>
                        </div>
                        <div class="panel-body" style="display: grid; gap: 16px;">
                            <div class="img-studio">
                                <div class="img-preview-box is-logo">
                                    <img id="brandLogoPreview" src="../<?= $h($activeBrand['logo_src']) ?>" alt="Current website logo">
                                </div>
                                <div class="img-controls">
                                    <div class="field">
                                        <label for="brandLogoFile">Upload New Logo (PNG, JPG, WEBP, or SVG)</label>
                                        <input type="file" name="brand_logo_file" id="brandLogoFile" accept=".png,.jpg,.jpeg,.webp,.svg,image/*">
                                    </div>
                                    <div class="field">
                                        <label for="brandLogoAlt">Logo Alt Text (Brand Name)</label>
                                        <input type="text" id="brandLogoAlt" name="logo_alt" value="<?= $h($activeBrand['logo_alt']) ?>" placeholder="WeNext Tech Academy">
                                    </div>
                                    <?php if ($availableLogos !== []): ?>
                                        <div>
                                            <p class="help">Or pick an existing logo:</p>
                                            <div class="preset-gallery" id="brandLogoGallery">
                                                <?php foreach ($availableLogos as $lRel): ?>
                                                    <button type="button" class="preset-thumb is-logo <?= $activeBrand['logo'] === $lRel ? 'is-picked' : '' ?>" data-img-src="<?= $h($lRel) ?>" title="<?= $h(basename($lRel)) ?>">
                                                        <img src="../<?= $h($lRel) ?>" alt="<?= $h(basename($lRel)) ?>">
                                                    </button>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                    <input type="hidden" id="brandLogoPathInput" name="logo_path" value="<?= $h($activeBrand['logo']) ?>">
                                </div>
                            </div>
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">Save Website Logo</button>
                                <button type="submit" name="section" value="reset_logo" class="btn" onclick="return confirm('Reset to the default logo?');">Reset to Default</button>
                            </div>
                        </div>
                    </section>
                </form>

                <!-- Studio Card, Quotes & Skills -->
                <form method="post" enctype="multipart/form-data" action="<?= $h($pageFile) ?>?tab=studio" style="display: grid; gap: 20px;">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                    <input type="hidden" name="section" value="save_studio">

                    <section class="panel">
                        <div class="panel-head">
                            <div>
                                <h2>Studio photo &amp; quotes</h2>
                                <p class="panel-desc">Update the Daily Studio card background and rotating quotes.</p>
                            </div>
                        </div>
                        <div class="panel-body" style="display: grid; gap: 16px;">
                            <div class="img-studio">
                                <div class="img-preview-box">
                                    <img id="studioBgPreview" src="../<?= $h($studioBento['bg_image']) ?>" alt="Studio background">
                                </div>
                                <div class="img-controls">
                                    <div class="field">
                                        <label for="studioBgFile">Upload New Studio Photo</label>
                                        <input type="file" name="studio_bg_file" id="studioBgFile" accept=".jpg,.jpeg,.png,.webp,image/*">
                                    </div>
                                    <?php if ($availableImages !== []): ?>
                                        <div>
                                            <p class="help">Or pick an existing photo:</p>
                                            <div class="preset-gallery" id="studioPresetGallery">
                                                <?php foreach ($availableImages as $imgRel): ?>
                                                    <button type="button" class="preset-thumb <?= $studioBento['bg_image'] === $imgRel ? 'is-picked' : '' ?>" data-img-src="<?= $h($imgRel) ?>">
                                                        <img src="../<?= $h($imgRel) ?>" alt="" loading="lazy">
                                                    </button>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                    <details class="adm-collapse">
                                        <summary>Manual Photo Path (Optional)</summary>
                                        <div class="adm-collapse-body">
                                            <div class="field">
                                                <label for="studioBgInput">Photo Path</label>
                                                <input type="text" id="studioBgInput" name="bg_image" value="<?= $h($studioBento['bg_image']) ?>">
                                            </div>
                                        </div>
                                    </details>
                                </div>
                            </div>

                            <div class="form-grid">
                                <div class="field"><label>Section Tagline</label><input type="text" name="studio_eyebrow" value="<?= $h($studioBento['eyebrow']) ?>"></div>
                                <div class="field"><label>Button Label</label><input type="text" name="studio_cta_label" value="<?= $h($studioBento['cta_label']) ?>"></div>
                                <div class="field"><label>Studio Headline</label><input type="text" name="studio_headline" value="<?= $h($studioBento['headline']) ?>"></div>
                                <div class="field"><label>Studio Subtext</label><input type="text" name="studio_subtext" value="<?= $h($studioBento['subtext']) ?>"></div>
                                <div class="field field-full">
                                    <label>Rotating Quotes (1 per line)</label>
                                    <textarea name="quotes"><?= $h(implode(PHP_EOL, (array) ($studioBento['quotes'] ?? []))) ?></textarea>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="panel">
                        <div class="panel-head">
                            <div>
                                <h2>Skills ribbon &amp; commitments</h2>
                                <p class="panel-desc">Enter one item per line.</p>
                            </div>
                        </div>
                        <div class="panel-body" style="display: grid; gap: 16px;">
                            <div class="form-grid">
                                <div class="field">
                                    <label>Skills Ticker (1 skill per line)</label>
                                    <textarea style="min-height: 180px;" name="skills_ticker"><?= $h(implode(PHP_EOL, (array) $skillsTicker)) ?></textarea>
                                </div>
                                <div class="field">
                                    <label>Our Commitments (1 per line)</label>
                                    <textarea style="min-height: 180px;" name="commitments"><?= $h(implode(PHP_EOL, (array) $commitments)) ?></textarea>
                                </div>
                            </div>
                            <div>
                                <button type="submit" class="btn btn-primary">Save Studio, Skills &amp; Commitments</button>
                            </div>
                        </div>
                    </section>
                </form>
            <?php endif; ?>
        </div>
    </main>

    <script>
        (() => {
            function bindImagePicker(previewId, inputId, fileId, galleryId) {
                const preview = document.getElementById(previewId);
                const input = document.getElementById(inputId);
                const file = document.getElementById(fileId);
                const thumbs = Array.from(document.querySelectorAll('#' + galleryId + ' .preset-thumb'));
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
            }
            bindImagePicker('studioBgPreview', 'studioBgInput', 'studioBgFile', 'studioPresetGallery');
            bindImagePicker('brandLogoPreview', 'brandLogoPathInput', 'brandLogoFile', 'brandLogoGallery');
        })();
    </script>
    <script src="assets/admin-nav.js?v=<?= @filemtime(__DIR__ . '/assets/admin-nav.js') ?: 1 ?>"></script>
</body>
</html>
