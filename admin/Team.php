<?php
/* ===== TEAM.PHP (ADMIN): Trainers & Mentors Control Panel ===== */
session_start();

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login');
    exit;
}

require_once __DIR__ . '/../db.php';
ensureTeamMembersSchema($conn);

$pageFile = 'team';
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

function getTeamMemImages(): array
{
    $dir = __DIR__ . '/../assets/image/team-mem';
    if (!is_dir($dir)) {
        return [];
    }
    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    $found = [];
    foreach (scandir($dir) ?: [] as $f) {
        if ($f === '.' || $f === '..') {
            continue;
        }
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if (in_array($ext, $allowed, true) && is_file($dir . '/' . $f)) {
            $found[] = 'assets/image/team-mem/' . $f;
        }
    }
    return $found;
}

function handleMentorPhotoUpload(string $memberName, array &$errors): ?string
{
    if (empty($_FILES['photo_file']) || !is_array($_FILES['photo_file'])) {
        return null;
    }
    $errCode = (int) ($_FILES['photo_file']['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        $errors[] = 'Photo upload failed. Please try another file.';
        return null;
    }
    $tmpName  = (string) ($_FILES['photo_file']['tmp_name'] ?? '');
    $origName = (string) ($_FILES['photo_file']['name'] ?? '');
    $size     = (int) ($_FILES['photo_file']['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        $errors[] = 'Uploaded photo must be smaller than 5 MB.';
        return null;
    }
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || @getimagesize($tmpName) === false) {
        $errors[] = 'Only valid JPG, JPEG, PNG, or WEBP photos are allowed.';
        return null;
    }
    $dir = __DIR__ . '/../assets/image/team-mem';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        $errors[] = 'Could not create team-mem folder.';
        return null;
    }
    $safeBase = trim((string) preg_replace('/[^a-z0-9-]+/', '-', strtolower($memberName ?: 'mentor')), '-') ?: 'mentor';
    $fileName = $safeBase . '-' . substr(bin2hex(random_bytes(3)), 0, 6) . '.' . $ext;
    if (!move_uploaded_file($tmpName, $dir . '/' . $fileName)) {
        $errors[] = 'Could not save uploaded photo.';
        return null;
    }
    return 'assets/image/team-mem/' . $fileName;
}

$member = [
    'id'         => 0,
    'name'       => '',
    'role'       => '',
    'track'      => 'Web Development',
    'experience' => '3+ Years',
    'summary'    => '',
    'skills'     => '',
    'image'      => 'assets/image/team-mem/Ankur.jpeg',
    'sort_order' => 0,
    'is_active'  => 1,
];

$availablePhotos = getTeamMemImages();
if ($availablePhotos !== [] && !in_array($member['image'], $availablePhotos, true)) {
    $member['image'] = $availablePhotos[0];
}

$errors = [];
$notice = (string) ($_SESSION['team_notice'] ?? '');
unset($_SESSION['team_notice']);

$csrfToken = $_SESSION['team_csrf_token'] ?? '';
if (!is_string($csrfToken) || $csrfToken === '') {
    $csrfToken = bin2hex(random_bytes(32));
    $_SESSION['team_csrf_token'] = $csrfToken;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $token  = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals($csrfToken, $token)) {
        http_response_code(403);
        $errors[] = 'Session expired. Refresh and try again.';
    } elseif ($action === 'delete') {
        $delId = (int) ($_POST['id'] ?? 0);
        if ($delId > 0) {
            $stmt = $conn->prepare('DELETE FROM team_members WHERE id = ?');
            if ($stmt) {
                $stmt->bind_param('i', $delId);
                $stmt->execute();
                $stmt->close();
            }
            $_SESSION['team_notice'] = 'Trainer removed from team list.';
            header('Location: ' . $pageFile);
            exit;
        }
    } elseif ($action === 'toggle') {
        $togId = (int) ($_POST['id'] ?? 0);
        if ($togId > 0) {
            $stmt = $conn->prepare('UPDATE team_members SET is_active = 1 - is_active WHERE id = ?');
            if ($stmt) {
                $stmt->bind_param('i', $togId);
                $stmt->execute();
                $stmt->close();
            }
            $_SESSION['team_notice'] = 'Visibility updated.';
            header('Location: ' . $pageFile);
            exit;
        }
    } else {
        $member['id']         = (int) ($_POST['id'] ?? 0);
        $member['name']       = postStr('name');
        $member['role']       = postStr('role');
        $member['track']      = postStr('track', 'Mentorship');
        $member['experience'] = postStr('experience', '3+ Years');
        $member['summary']    = postStr('summary');
        $member['skills']     = postStr('skills');
        $member['image']      = postStr('image');
        $member['sort_order'] = (int) ($_POST['sort_order'] ?? 0);
        $member['is_active']  = isset($_POST['is_active']) ? 1 : 0;

        if ($member['name'] === '') {
            $errors[] = 'Trainer name is required.';
        }
        if ($member['role'] === '') {
            $errors[] = 'Role / designation is required.';
        }
        if ($member['summary'] === '') {
            $errors[] = 'Short hover summary is required.';
        }

        $uploaded = handleMentorPhotoUpload($member['name'], $errors);
        if ($uploaded !== null) {
            $member['image'] = $uploaded;
        } elseif ($member['image'] === '') {
            $errors[] = 'Select or upload a trainer photo.';
        }

        if ($errors === []) {
            if ($action === 'update' && $member['id'] > 0) {
                $stmt = $conn->prepare(
                    'UPDATE team_members
                     SET name = ?, role = ?, track = ?, experience = ?, summary = ?, skills = ?, image = ?, sort_order = ?, is_active = ?
                     WHERE id = ?'
                );
                if ($stmt) {
                    $stmt->bind_param(
                        'sssssssiii',
                        $member['name'], $member['role'], $member['track'], $member['experience'],
                        $member['summary'], $member['skills'], $member['image'],
                        $member['sort_order'], $member['is_active'], $member['id']
                    );
                    $stmt->execute();
                    $stmt->close();
                }
                $_SESSION['team_notice'] = 'Trainer profile updated live on website!';
                header('Location: ' . $pageFile);
                exit;
            } else {
                $stmt = $conn->prepare(
                    'INSERT INTO team_members (name, role, track, experience, summary, skills, image, sort_order, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                if ($stmt) {
                    $stmt->bind_param(
                        'sssssssii',
                        $member['name'], $member['role'], $member['track'], $member['experience'],
                        $member['summary'], $member['skills'], $member['image'],
                        $member['sort_order'], $member['is_active']
                    );
                    $stmt->execute();
                    $stmt->close();
                }
                $_SESSION['team_notice'] = 'New trainer added to website!';
                header('Location: ' . $pageFile);
                exit;
            }
        }
    }
} elseif (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    if ($editId > 0) {
        $stmt = $conn->prepare('SELECT * FROM team_members WHERE id = ?');
        if ($stmt) {
            $stmt->bind_param('i', $editId);
            if ($stmt->execute()) {
                $row = $stmt->get_result()->fetch_assoc();
                if ($row) {
                    $member = $row;
                } else {
                    $errors[] = 'Trainer not found.';
                }
            }
            $stmt->close();
        }
    }
}

$members = loadTeamMembers($conn, false);
$isEditing = (int) $member['id'] > 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Team &amp; Mentors | WeNext Admin</title>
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

        .shell { max-width: 1320px; margin: 0 auto; padding: 26px 24px 64px; display: grid; gap: 22px; }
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
        .panel-head h2 { margin: 0; font-size: 1.18rem; font-weight: 800; color: var(--prussian); }
        .panel-body { padding: 22px 24px; }
        .badge {
            font: 700 12px "JetBrains Mono", monospace;
            padding: 5px 11px;
            border-radius: 999px;
            background: var(--prussian);
            color: var(--wheat);
        }

        .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 15px; }
        .field { display: flex; flex-direction: column; gap: 6px; }
        .field-full { grid-column: 1 / -1; }
        .field label { font-size: 0.74rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: var(--muted); }
        .field input[type="text"], .field input[type="number"], .field textarea {
            width: 100%;
            padding: 10px 12px;
            border-radius: 10px;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--prussian);
            font-size: 0.9rem;
            font-weight: 600;
        }
        .field textarea { min-height: 92px; resize: vertical; }
        .field input:focus, .field textarea:focus {
            outline: none;
            border-color: var(--lion);
            box-shadow: 0 0 0 3px var(--focus-ring);
        }
        .help { margin: 0; font-size: 0.8rem; color: var(--muted); }

        .img-studio {
            display: grid;
            grid-template-columns: 160px 1fr;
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
            aspect-ratio: 4 / 4.6;
        }
        .img-preview-box img { width: 100%; height: 100%; object-fit: cover; object-position: center 18%; display: block; }
        .preset-gallery { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
        .preset-thumb {
            width: 56px;
            height: 64px;
            padding: 0;
            border-radius: 10px;
            border: 2px solid var(--line);
            overflow: hidden;
            cursor: pointer;
            background: #fff;
            transition: transform 0.16s, border-color 0.16s;
        }
        .preset-thumb:hover { transform: scale(1.04); border-color: var(--lion); }
        .preset-thumb.is-picked { border-color: var(--prussian); box-shadow: 0 0 0 3px var(--focus-ring); }
        .preset-thumb img { width: 100%; height: 100%; object-fit: cover; object-position: center 18%; display: block; }

        .check-row { display: inline-flex; align-items: center; gap: 9px; font-weight: 700; color: var(--prussian); cursor: pointer; }
        .check-row input { width: 18px; height: 18px; accent-color: var(--prussian); }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 9px 15px;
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
        .btn-sm { padding: 6px 11px; font-size: 0.78rem; border-radius: 8px; }
        .btn-danger { border-color: #E7B3A9; background: #FFF4F2; color: #A63423; }
        .btn-danger:hover { background: #FDE5E0; }

        .mentor-admin-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
        .m-card {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 16px;
            display: grid;
            gap: 12px;
            align-content: start;
        }
        .m-card.is-hidden-card { opacity: 0.62; background: #F7F5EA; }
        .m-top { display: flex; gap: 12px; align-items: center; }
        .m-photo { width: 64px; height: 74px; border-radius: 12px; object-fit: cover; object-position: center 18%; border: 1px solid var(--line); flex: none; }
        .m-meta strong { display: block; font-size: 1.02rem; color: var(--prussian); }
        .m-meta span { display: block; font-size: 0.82rem; font-weight: 700; color: var(--lion-text); margin-top: 2px; }
        .m-meta small { display: inline-block; margin-top: 4px; font: 700 11px "JetBrains Mono", monospace; padding: 2px 8px; border-radius: 999px; background: var(--columbia); color: var(--prussian); }
        .m-summary { margin: 0; font-size: 0.84rem; color: var(--muted); line-height: 1.5; }
        .m-skills { display: flex; flex-wrap: wrap; gap: 5px; }
        .m-skill { font-size: 11px; font-weight: 700; padding: 3px 9px; border-radius: 999px; background: var(--beige); border: 1px solid var(--line); color: var(--prussian); }
        .m-actions { display: flex; flex-wrap: wrap; gap: 8px; padding-top: 8px; border-top: 1px solid var(--line); }

        .notice, .error-box { padding: 13px 16px; border-radius: 12px; font-weight: 700; }
        .notice { border: 1px solid #B7E4C7; background: #EAF9EF; color: #166534; }
        .error-box { border: 1px solid #F2B1A1; background: #FFF0EC; color: #9A3D2B; }

        @media (max-width: 1020px) { .mentor-admin-grid { grid-template-columns: 1fr 1fr; } }
        @media (max-width: 720px) { .form-grid, .img-studio, .mentor-admin-grid { grid-template-columns: 1fr; } }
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
                <span class="brand-pill">Team &amp; Mentors</span>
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
                <h1 class="page-heading">Mentors &amp; Trainers Control</h1>
                <p class="page-subtitle">Each trainer can customize their name, role, experience, hover summary, skills, and portrait photo live on the homepage.</p>
            </div>
            <a class="btn" href="dashboard">&larr; Dashboard</a>
        </div>

        <?php if ($notice !== ''): ?>
            <div class="notice" role="status"><?= $h($notice) ?></div>
        <?php endif; ?>
        <?php if ($errors !== []): ?>
            <div class="error-box" role="alert"><?= $h(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <!-- Add / Edit Trainer Form -->
        <section class="panel" id="trainer-form">
            <div class="panel-head">
                <h2><?= $isEditing ? 'Edit Trainer: ' . $h($member['name']) : 'Add New Trainer / Mentor' ?></h2>
                <?php if ($isEditing): ?>
                    <a class="btn btn-sm" href="<?= $h($pageFile) ?>">Cancel edit</a>
                <?php endif; ?>
            </div>
            <div class="panel-body">
                <form method="post" enctype="multipart/form-data" action="<?= $h($pageFile) ?><?= $isEditing ? '?edit=' . (int) $member['id'] : '' ?>">
                    <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                    <input type="hidden" name="action" value="<?= $isEditing ? 'update' : 'create' ?>">
                    <input type="hidden" name="id" value="<?= (int) $member['id'] ?>">

                    <div class="form-grid">
                        <div class="field">
                            <label for="name">Trainer Name</label>
                            <input id="name" name="name" type="text" required value="<?= $h($member['name']) ?>" placeholder="e.g. Ankur Singh">
                        </div>
                        <div class="field">
                            <label for="role">Role / Designation</label>
                            <input id="role" name="role" type="text" required value="<?= $h($member['role']) ?>" placeholder="e.g. Full Stack Developer Trainer">
                        </div>
                        <div class="field">
                            <label for="experience">Experience (shown on card badge)</label>
                            <input id="experience" name="experience" type="text" required value="<?= $h($member['experience']) ?>" placeholder="e.g. 5+ Years">
                        </div>
                        <div class="field">
                            <label for="track">Training Track / Specialty</label>
                            <input id="track" name="track" type="text" required value="<?= $h($member['track']) ?>" placeholder="e.g. Web Development, Graphic Design">
                        </div>

                        <div class="field field-full">
                            <label>Trainer Portrait Photo (`assets/image/team-mem/`)</label>
                            <div class="img-studio">
                                <div class="img-preview-box">
                                    <img id="mentorImgPreview" src="../<?= $h($member['image']) ?>" alt="Trainer preview">
                                </div>
                                <div>
                                    <div class="field">
                                        <label>Upload New Portrait Photo</label>
                                        <input type="file" name="photo_file" id="mentorFileInput" accept=".jpg,.jpeg,.png,.webp,image/*">
                                    </div>
                                    <div class="field" style="margin-top:10px;">
                                        <label>Or Photo Path</label>
                                        <input type="text" id="mentorPathInput" name="image" value="<?= $h($member['image']) ?>">
                                    </div>
                                    <?php if ($availablePhotos !== []): ?>
                                        <div class="preset-gallery" id="mentorPresetGallery">
                                            <?php foreach ($availablePhotos as $pRel): ?>
                                                <button type="button" class="preset-thumb <?= $member['image'] === $pRel ? 'is-picked' : '' ?>" data-img-src="<?= $h($pRel) ?>" title="<?= $h(basename($pRel)) ?>">
                                                    <img src="../<?= $h($pRel) ?>" alt="<?= $h(basename($pRel)) ?>">
                                                </button>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="field field-full">
                            <label for="summary">Short Summary (appears in floating hover card)</label>
                            <textarea id="summary" name="summary" required placeholder="Kya karte hain, kaise train karte hain, students ko kya sikhate hain..."><?= $h($member['summary']) ?></textarea>
                        </div>

                        <div class="field">
                            <label for="skills">Skills &amp; Expertise ("Kya kya aata hai" — comma separated)</label>
                            <input id="skills" name="skills" type="text" value="<?= $h($member['skills']) ?>" placeholder="e.g. HTML5, CSS3, JavaScript, PHP, MySQL">
                            <p class="help">Har skill ko comma se alag karein — floating hover card par chips ke roop me dikhegi.</p>
                        </div>
                        <div class="field">
                            <label for="sort_order">Display Order (1 = first)</label>
                            <input id="sort_order" name="sort_order" type="number" min="0" max="999" value="<?= (int) $member['sort_order'] ?>">
                        </div>

                        <div class="field field-full">
                            <label class="check-row" for="is_active">
                                <input id="is_active" name="is_active" type="checkbox" value="1" <?= (int) $member['is_active'] === 1 ? 'checked' : '' ?>>
                                Show this trainer on live website
                            </label>
                        </div>
                    </div>

                    <div style="margin-top:16px; display:flex; gap:10px; flex-wrap:wrap;">
                        <button type="submit" class="btn btn-primary"><?= $isEditing ? 'Save Trainer Profile' : 'Add Trainer to Website' ?></button>
                        <?php if ($isEditing): ?>
                            <a href="<?= $h($pageFile) ?>" class="btn">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </section>

        <!-- Current Trainers Grid -->
        <section class="panel">
            <div class="panel-head">
                <h2>Training Team (Click Edit to customize bio)</h2>
                <span class="badge"><?= count($members) ?> members</span>
            </div>
            <div class="panel-body">
                <div class="mentor-admin-grid">
                    <?php foreach ($members as $m):
                        $skArr = array_filter(array_map('trim', explode(',', (string) $m['skills'])));
                        ?>
                        <article class="m-card <?= (int) $m['is_active'] === 0 ? 'is-hidden-card' : '' ?>">
                            <div class="m-top">
                                <img class="m-photo" src="../<?= $h($m['image']) ?>" alt="<?= $h($m['name']) ?>">
                                <div class="m-meta">
                                    <strong><?= $h($m['name']) ?></strong>
                                    <span><?= $h($m['role']) ?></span>
                                    <small><?= $h($m['experience']) ?> &middot; <?= $h($m['track']) ?></small>
                                </div>
                            </div>
                            <p class="m-summary"><?= $h($m['summary']) ?></p>
                            <?php if ($skArr !== []): ?>
                                <div class="m-skills">
                                    <?php foreach ($skArr as $sk): ?>
                                        <span class="m-skill"><?= $h($sk) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <div class="m-actions">
                                <a class="btn btn-sm btn-primary" href="<?= $h($pageFile) ?>?edit=<?= (int) $m['id'] ?>#trainer-form">Edit Bio</a>
                                <form method="post" action="<?= $h($pageFile) ?>">
                                    <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                    <button type="submit" class="btn btn-sm"><?= (int) $m['is_active'] === 1 ? 'Hide' : 'Show' ?></button>
                                </form>
                                <form method="post" action="<?= $h($pageFile) ?>" onsubmit="return confirm('Remove this trainer?');">
                                    <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    </main>

    <script>
        (() => {
            const preview = document.getElementById('mentorImgPreview');
            const input = document.getElementById('mentorPathInput');
            const file = document.getElementById('mentorFileInput');
            const thumbs = Array.from(document.querySelectorAll('#mentorPresetGallery .preset-thumb'));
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
