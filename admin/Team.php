<?php
/* ===== TEAM.PHP (ADMIN): Trainers & Mentors Control Panel ===== */
session_start();

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login');
    exit;
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/media-optimizer.php';
ensureTeamMembersSchema($conn);

$pageFile = 'team';
$activeNav = 'team';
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

function getTeamMemImages(): array
{
    $dir = __DIR__ . '/../assets/upload/admin/team-member';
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
            $found[] = 'assets/upload/admin/team-member/' . $f;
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
    $dir = __DIR__ . '/../assets/upload/admin/team-member';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        $errors[] = 'Could not create team-member folder.';
        return null;
    }
    $safeBase = trim((string) preg_replace('/[^a-z0-9-]+/', '-', strtolower($memberName ?: 'mentor')), '-') ?: 'mentor';
    $baseName = $safeBase . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
    return optimizeAndSaveImageUpload(
        $tmpName,
        $origName,
        $dir,
        'assets/upload/admin/team-member',
        $baseName,
        $errors,
        900,
        84
    );
}

$member = [
    'id'         => 0,
    'name'       => '',
    'role'       => '',
    'track'      => 'Web Development',
    'experience' => '3+ Years',
    'summary'    => '',
    'skills'     => '',
    'image'      => 'assets/upload/admin/team-member/Ankur.jpeg',
    'sort_order' => 1,
    'is_active'  => 1,
];

function reorderTeamMembers(mysqli $conn, int $targetId = 0, int $desiredOrder = 1): void
{
    $ids = [];
    if ($targetId > 0) {
        $stmt = $conn->prepare('SELECT id FROM team_members WHERE id != ? ORDER BY sort_order ASC, id ASC');
        if ($stmt) {
            $stmt->bind_param('i', $targetId);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                while ($r = $res->fetch_assoc()) {
                    $ids[] = (int) $r['id'];
                }
            }
            $stmt->close();
        }
        $pos = max(0, min(count($ids), $desiredOrder - 1));
        array_splice($ids, $pos, 0, [$targetId]);
    } else {
        $res = $conn->query('SELECT id FROM team_members ORDER BY sort_order ASC, id ASC');
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $ids[] = (int) $r['id'];
            }
        }
    }

    $upd = $conn->prepare('UPDATE team_members SET sort_order = ? WHERE id = ?');
    if ($upd) {
        foreach ($ids as $idx => $id) {
            $order = $idx + 1;
            $upd->bind_param('ii', $order, $id);
            $upd->execute();
        }
        $upd->close();
    }
}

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
            reorderTeamMembers($conn);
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
        $member['sort_order'] = max(1, (int) ($_POST['sort_order'] ?? 1));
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
                reorderTeamMembers($conn, (int) $member['id'], (int) $member['sort_order']);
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
                    $newId = (int) $conn->insert_id;
                    $stmt->close();
                    if ($newId > 0) {
                        reorderTeamMembers($conn, $newId, (int) $member['sort_order']);
                    }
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
if (!$isEditing && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $member['sort_order'] = count($members) + 1;
}
$showForm  = $isEditing || isset($_GET['add']) || ($_SERVER['REQUEST_METHOD'] === 'POST' && $errors !== []);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Team &amp; Mentors | WeNext Admin</title>
    <link rel="icon" type="image/webp" href="../assets/image/favicon.webp?v=<?= @filemtime(__DIR__ . '/../assets/image/favicon.webp') ?: 1 ?>">
    <link rel="stylesheet" href="../assets/css/fonts.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <link rel="stylesheet" href="assets/admin-ui.css?v=<?= @filemtime(__DIR__ . '/assets/admin-ui.css') ?: 1 ?>">
    <style>
        .img-preview-box { width: 140px; height: 165px; }
        .img-preview-box img { object-position: center 18%; }
        .preset-thumb { width: 52px; height: 60px; }
        .preset-thumb img { object-position: center 18%; }

        .mentor-admin-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; padding-top: 0; }
        .m-card {
            border: 1px solid var(--line); border-radius: 14px; padding: 16px;
            display: flex; flex-direction: column; gap: 12px; min-width: 0;
        }
        .m-card.is-hidden-card { background: var(--surface); }
        .m-top { display: flex; gap: 12px; align-items: start; }
        .m-photo { width: 60px; height: 70px; border-radius: 10px; object-fit: cover; object-position: center 18%; border: 1px solid var(--line); flex: none; }
        .m-meta strong { font-size: 15px; font-weight: 800; }
        .m-meta span, .m-meta small { display: block; margin-top: 3px; font-size: 13px; }
        .m-meta .badge { display: inline-flex; font-size: 12px; }
        .m-meta small, .m-summary { color: var(--muted); }
        .m-summary { margin: 0; font-size: 13px; line-height: 1.6; }
        .m-skills { display: flex; flex-wrap: wrap; gap: 6px; }
        .m-skill { font-size: 12px; font-weight: 600; padding: 3px 8px; border-radius: 7px; background: #eef3f7; }
        .m-actions { margin-top: auto; display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 8px; padding-top: 14px; border-top: 1px solid var(--line); }
        .m-actions .btn { padding-inline: 4px; width: 100%; }
        @container workspace (width >= 660px) {
            .mentor-admin-grid { grid-auto-rows: 1fr; }
            .m-skills { margin-top: auto; }
            .m-skills + .m-actions { margin-top: 0; }
        }
        @container workspace (width < 1000px) { .mentor-admin-grid { grid-template-columns: repeat(2,minmax(0,1fr)); } }
        @container workspace (width < 660px) {
            .mentor-admin-grid { grid-template-columns: minmax(0,1fr); padding: 0; gap: 0; }
            .m-card { border: none; border-radius: 0; padding: 18px var(--gutter); border-top: 1px solid var(--line); }
        }
    </style>
</head>
<body>
    <?php require __DIR__ . '/includes/sidebar.php'; ?>

    <main class="adm-main">
        <div class="adm-container">
            <div class="page-head">
                <div>
                    <h1 class="page-heading">Team &amp; Mentors</h1>
                    <p class="page-subtitle">Manage trainer profiles, photos, skills, and visibility on the homepage.</p>
                </div>
                <div class="page-head-actions">
                    <?php if ($showForm): ?>
                        <a class="btn" href="<?= $h($pageFile) ?>">&larr; Back to Team</a>
                    <?php else: ?>
                        <a class="btn btn-primary" href="<?= $h($pageFile) ?>?add=1">+ Add trainer</a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($notice !== ''): ?>
                <div class="notice" role="status"><?= $h($notice) ?></div>
            <?php endif; ?>
            <?php if ($errors !== []): ?>
                <div class="error-box" role="alert"><?= $h(implode(' ', $errors)) ?></div>
            <?php endif; ?>

            <?php if ($showForm): ?>
            <!-- Add / Edit Trainer Form -->
            <section class="panel" id="trainer-form">
                <div class="panel-head">
                    <h2><?= $isEditing ? 'Edit trainer · ' . $h($member['name']) : 'Add trainer' ?></h2>
                </div>
                <div class="panel-body">
                    <form method="post" enctype="multipart/form-data" action="<?= $h($pageFile) ?><?= $isEditing ? '?edit=' . (int) $member['id'] : '?add=1' ?>">
                        <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                        <input type="hidden" name="action" value="<?= $isEditing ? 'update' : 'create' ?>">
                        <input type="hidden" name="id" value="<?= (int) $member['id'] ?>">

                        <div class="form-grid">
                            <div class="field">
                                <label for="name">Trainer Name</label>
                                <input id="name" name="name" type="text" required value="<?= $h($member['name']) ?>" placeholder="e.g. Ankur Singh">
                            </div>
                            <div class="field">
                                <label for="role">Role / Title</label>
                                <input id="role" name="role" type="text" required value="<?= $h($member['role']) ?>" placeholder="e.g. Full Stack Developer Trainer">
                            </div>
                            <div class="field">
                                <label for="experience">Experience</label>
                                <input id="experience" name="experience" type="text" required value="<?= $h($member['experience']) ?>" placeholder="e.g. 5+ Years">
                            </div>
                            <div class="field">
                                <label for="track">Training Track / Specialty</label>
                                <input id="track" name="track" type="text" required value="<?= $h($member['track']) ?>" placeholder="e.g. Web Development, Graphic Design">
                            </div>

                            <div class="field field-full">
                                <label>Portrait Photo</label>
                                <div class="img-studio">
                                    <div class="img-preview-box">
                                        <img id="mentorImgPreview" src="../<?= $h($member['image']) ?>" alt="Trainer preview">
                                    </div>
                                    <div class="img-controls">
                                        <div class="field">
                                            <label for="mentorFileInput">Upload New Photo</label>
                                            <input type="file" name="photo_file" id="mentorFileInput" accept=".jpg,.jpeg,.png,.webp,image/*">
                                        </div>
                                        <?php if ($availablePhotos !== []): ?>
                                            <div>
                                                <p class="help">Or pick an existing photo:</p>
                                                <div class="preset-gallery" id="mentorPresetGallery">
                                                    <?php foreach ($availablePhotos as $pRel): ?>
                                                        <button type="button" class="preset-thumb <?= $member['image'] === $pRel ? 'is-picked' : '' ?>" data-img-src="<?= $h($pRel) ?>" title="<?= $h(basename($pRel)) ?>">
                                                            <img src="../<?= $h($pRel) ?>" alt="<?= $h(basename($pRel)) ?>">
                                                        </button>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="field field-full">
                                <label for="summary">Short Bio (shown when hovering on trainer card)</label>
                                <textarea id="summary" name="summary" required placeholder="Briefly describe what they teach and their mentoring style..."><?= $h($member['summary']) ?></textarea>
                            </div>

                            <div class="field field-full">
                                <label for="skills">Key Skills (comma separated)</label>
                                <input id="skills" name="skills" type="text" value="<?= $h($member['skills']) ?>" placeholder="e.g. HTML5, CSS3, JavaScript, PHP, MySQL">
                                <p class="help">Each skill appears as a tag on the trainer's card.</p>
                            </div>

                            <div class="field field-full">
                                <label class="check-row" for="is_active">
                                    <input id="is_active" name="is_active" type="checkbox" value="1" <?= (int) $member['is_active'] === 1 ? 'checked' : '' ?>>
                                    Show this trainer on the live website
                                </label>
                            </div>

                            <div class="field field-full">
                                <details class="adm-collapse">
                                    <summary>Optional Settings (Display Order &amp; Photo Path)</summary>
                                    <div class="adm-collapse-body">
                                        <div class="form-grid">
                                            <div class="field">
                                                <label for="sort_order">Display Order (1 = first)</label>
                                                <input id="sort_order" name="sort_order" type="number" min="1" max="999" value="<?= max(1, (int) $member['sort_order']) ?>">
                                            </div>
                                            <div class="field">
                                                <label for="mentorPathInput">Manual Photo Path</label>
                                                <input type="text" id="mentorPathInput" name="image" value="<?= $h($member['image']) ?>">
                                            </div>
                                        </div>
                                    </div>
                                </details>
                            </div>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary"><?= $isEditing ? 'Save Trainer Profile' : 'Add Trainer to Website' ?></button>
                            <a href="<?= $h($pageFile) ?>" class="btn">Cancel</a>
                        </div>
                    </form>
                </div>
            </section>
            <?php endif; ?>

        <!-- Current Trainers Grid -->
        <section class="panel" <?= $members ? 'data-directory' : '' ?>>
            <div class="panel-head">
                <h2>Training team</h2>
                <span class="badge" data-count role="status"><?= count($members) ?> members</span>
            </div>
            <?php if (!$members): ?>
                <div class="empty">No trainers yet.</div>
            <?php else: ?>
            <div class="list-tools" role="search" aria-label="Find trainers">
                <div class="list-search">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="7"/><path d="m16 16 5 5"/></svg>
                    <input type="search" class="ctl-input" placeholder="Search trainers or skills" aria-label="Search trainers or skills">
                </div>
                <select class="ctl-select" aria-label="Website visibility">
                    <option value="">All trainers</option>
                    <option value="visible">Visible</option>
                    <option value="hidden">Hidden</option>
                </select>
                <button type="button" class="list-reset" hidden>Clear filters</button>
            </div>
            <div class="empty" hidden>No matching trainers. Try another search or clear the filters.</div>
                <div class="panel-body mentor-admin-grid" data-results>
                    <?php foreach ($members as $m):
                        $skArr = array_filter(array_map('trim', explode(',', (string) $m['skills'])));
                        ?>
                        <article class="m-card <?= (int) $m['is_active'] === 0 ? 'is-hidden-card' : '' ?>"
                                 data-group="<?= (int) $m['is_active'] === 1 ? 'visible' : 'hidden' ?>"
                                 data-search="<?= $h(implode(' ', [$m['name'], $m['role'], $m['skills'], $m['track']])) ?>">
                            <div class="m-top">
                                <img class="m-photo" src="../<?= $h($m['image']) ?>" alt="<?= $h($m['name']) ?>">
                                <div class="m-meta">
                                    <strong>#<?= max(1, (int) $m['sort_order']) ?> &middot; <?= $h($m['name']) ?></strong>
                                    <span><?= $h($m['role']) ?></span>
                                    <small><?= $h($m['experience']) ?> &middot; <?= $h($m['track']) ?></small>
                                    <?php if (!(int) $m['is_active']): ?><span class="badge">Hidden</span><?php endif; ?>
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
                                <a class="btn btn-sm btn-primary" href="<?= $h($pageFile) ?>?edit=<?= (int) $m['id'] ?>#trainer-form">Edit</a>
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
            <?php endif; ?>
        </section>
        </div>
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
    <script src="assets/admin-list.js?v=<?= filemtime(__DIR__ . '/assets/admin-list.js') ?>"></script>
    <script src="assets/admin-nav.js?v=<?= @filemtime(__DIR__ . '/assets/admin-nav.js') ?: 1 ?>"></script>
</body>
</html>
