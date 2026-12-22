<?php
session_start();

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../login');
    exit;
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/student-portal.php';
require_once __DIR__ . '/../includes/EnrollmentValidator.php';
require_once __DIR__ . '/../includes/payment/PayUConfig.php';

if (!ensureStudentPortalSchema($conn)) {
    http_response_code(500);
    exit('Student portal schema unavailable.');
}

if (empty($_SESSION['admin_notif_csrf'])) {
    $_SESSION['admin_notif_csrf'] = bin2hex(random_bytes(24));
}
$csrfToken = (string) $_SESSION['admin_notif_csrf'];

$notice = (string) ($_SESSION['admin_notif_ok'] ?? '');
$error  = (string) ($_SESSION['admin_notif_err'] ?? '');
unset($_SESSION['admin_notif_ok'], $_SESSION['admin_notif_err']);

function classifyStudentGroup(array $row): string
{
    $planCode = strtolower(trim((string) ($row['plan_code'] ?? '')));
    $planTier = strtolower(trim((string) ($row['plan_tier'] ?? '')));
    if ($planCode === '3000' || strpos($planTier, '3000') !== false || strpos($planTier, '3,000') !== false || strpos($planTier, 'foundation') !== false) {
        return '3000';
    }
    if ($planCode === '5000' || strpos($planTier, '5000') !== false || strpos($planTier, '5,000') !== false || strpos($planTier, 'pro') !== false) {
        return '5000';
    }
    return 'enquiry';
}

$students = [];
$sRes = $conn->query(
    "SELECT id, enrollment_code, full_name, email, course, plan_tier, plan_code, booking_type
     FROM enrollments
     WHERE deleted_at IS NULL AND status <> 'pending_payment'
     ORDER BY id DESC"
);
if ($sRes) {
    while ($r = $sRes->fetch_assoc()) {
        $r['group_bucket'] = classifyStudentGroup($r);
        $students[] = $r;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $token)) {
        http_response_code(403);
        $_SESSION['admin_notif_err'] = 'Session expired. Please refresh and try again.';
        header('Location: notifications');
        exit;
    }

    $targetMode = trim((string) ($_POST['target_mode'] ?? 'single'));
    $targetId   = (int) ($_POST['enrollment_id'] ?? 0);
    $groupKey   = trim((string) ($_POST['group_key'] ?? 'all'));
    $nTypeRaw   = trim((string) ($_POST['notif_type'] ?? 'general'));
    $nType      = in_array($nTypeRaw, ['fee_due', 'fee_overdue', 'general'], true) ? $nTypeRaw : 'general';
    $nTitle     = trim((string) ($_POST['notif_title'] ?? ''));
    $nMsg       = trim((string) ($_POST['notif_message'] ?? ''));
    $alsoEmail  = !empty($_POST['also_send_email']);

    if ($nTitle === '' || $nMsg === '') {
        $_SESSION['admin_notif_err'] = 'Please enter both a notification title and message.';
        header('Location: notifications');
        exit;
    }

    $recipients = [];
    if ($targetMode === 'group') {
        foreach ($students as $st) {
            if ($groupKey === 'all' || $st['group_bucket'] === $groupKey) {
                $recipients[] = $st;
            }
        }
    } else {
        foreach ($students as $st) {
            if ((int) $st['id'] === $targetId) {
                $recipients[] = $st;
                break;
            }
        }
    }

    if ($recipients === []) {
        $_SESSION['admin_notif_err'] = 'Please select a valid student or group with at least one student.';
        header('Location: notifications');
        exit;
    }

    $ins = $conn->prepare('INSERT INTO student_notifications (enrollment_id, title, message, type) VALUES (?, ?, ?, ?)');
    $sentCount = 0;
    $emailCount = 0;
    $portalUrl = rtrim(PayUConfig::appBaseUrl(), '/') . '/student';

    if ($ins) {
        foreach ($recipients as $rec) {
            $eid = (int) $rec['id'];
            $ins->bind_param('isss', $eid, $nTitle, $nMsg, $nType);
            if ($ins->execute()) {
                $sentCount++;
                if ($alsoEmail && !empty($rec['email'])) {
                    EnrollmentValidator::sendStudentFeeReminderEmail(
                        (string) $rec['email'],
                        (string) ($rec['full_name'] ?? 'Student'),
                        (string) ($rec['enrollment_code'] ?? ''),
                        $nTitle,
                        $nMsg,
                        $portalUrl
                    );
                    $emailCount++;
                }
            }
        }
        $ins->close();
    }

    $_SESSION['admin_notif_ok'] = "Sent notification to {$sentCount} student" . ($sentCount === 1 ? '' : 's')
        . ($emailCount > 0 ? " (and {$emailCount} email" . ($emailCount === 1 ? '' : 's') . ').' : '.');
    header('Location: notifications');
    exit;
}

$recentNotifications = [];
$nRes = $conn->query(
    'SELECT n.id, n.enrollment_id, n.title, n.message, n.type, n.is_read, n.created_at,
            e.full_name, e.enrollment_code, e.course
     FROM student_notifications n
     LEFT JOIN enrollments e ON e.id = n.enrollment_id
     ORDER BY n.id DESC
     LIMIT 30'
);
if ($nRes) {
    while ($nr = $nRes->fetch_assoc()) {
        $recentNotifications[] = $nr;
    }
}

$preselectStudentId = (int) ($_GET['student_id'] ?? 0);
$activeNav = 'notifications';
$brandConfig = require __DIR__ . '/../config.php';
$activeBrand = loadBrandLogo($conn, $brandConfig);
$logo = '../' . $activeBrand['logo_src'];
$brandConfig['logo_alt'] = $activeBrand['logo_alt'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications | WeNext Admin</title>
    <link rel="icon" type="image/webp" href="../assets/image/favicon.webp?v=<?= @filemtime(__DIR__ . '/../assets/image/favicon.webp') ?: 1 ?>">
    <link rel="stylesheet" href="../assets/css/fonts.css">
    <link rel="stylesheet" href="../assets/css/theme.css?v=<?= @filemtime(__DIR__ . '/../assets/css/theme.css') ?: 1 ?>">
    <link rel="stylesheet" href="assets/admin-ui.css?v=<?= @filemtime(__DIR__ . '/assets/admin-ui.css') ?: 1 ?>">
    <style>
        .notif-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.05fr) minmax(0, 0.95fr);
            gap: 20px;
            align-items: start;
        }
        .tpl-row { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
        .tpl-row .btn { flex: 1; padding-inline: 6px; }
        .mode-pills {
            display: inline-flex;
            gap: 6px;
            padding: 4px;
            border-radius: 12px;
            background: var(--surface);
            border: 1px solid var(--line, #E2DFD7);
        }
        .mode-pill {
            padding: 8px; flex: 1; min-height: 38px;
            border-radius: 9px;
            border: 0;
            background: transparent;
            color: var(--muted, #64748B);
            font-family: inherit;
            font-size: 0.84rem;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.16s, color 0.16s;
        }
        .mode-pill.is-active {
            background: var(--prussian, #032A42);
            color: #ffffff;
        }
        .notif-feed { max-height: 680px; overflow-y: auto; }
        .notif-item { padding: 18px var(--gutter); display: grid; gap: 8px; }
        .notif-item + .notif-item { border-top: 1px solid var(--line); }
        .notif-feed .empty { margin: 0; }
        .notif-item-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }
        .notif-student {
            font-weight: 800;
            font-size: 0.9rem;
            color: var(--prussian, #032A42);
        }
        .notif-code {
            display: block; font-size: 12.5px; color: var(--muted); margin-top: 3px;
        }
        .notif-item h4 {
            margin: 0;
            font-size: 0.92rem;
            color: var(--prussian, #032A42);
        }
        .notif-item p {
            margin: 0;
            font-size: 0.84rem;
            color: var(--muted, #475569);
            line-height: 1.45;
        }
        .notif-item-foot {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
            font-size: 0.76rem;
            color: var(--muted, #64748B);
            margin-top: 2px;
        }
        .type-pill {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .type-fee_due { background: #FEF3C7; color: #92400E; }
        .type-fee_overdue { background: #FEE2E2; color: #991B1B; }
        .type-general { background: #E0F2FE; color: #075985; }
        .read-pill {
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 0.72rem;
        }
        .read-pill.is-read { background: #DCFCE7; color: #166534; }
        .read-pill.is-unread { background: #F1F5F9; color: #475569; }
        @container workspace (width < 900px) {
            .notif-grid { grid-template-columns: minmax(0,1fr); }
            .notif-feed { max-height: none; }
        }
        @container workspace (width < 560px) {
            .notif-grid .btn-primary { width: 100%; }
            .notif-item-foot > div { width: 100%; justify-content: space-between; }
        }
    </style>
</head>
<body>
    <?php require __DIR__ . '/includes/sidebar.php'; ?>

    <main class="adm-main">
        <div class="adm-container">
            <div class="page-head">
                <div>
                    <h1 class="page-heading">Student notifications</h1>
                    <p class="page-subtitle">Send reminders and updates to students by portal or email.</p>
                </div>
                <div class="page-head-actions">
                    <a href="enrollments" class="btn">&larr; Back to students</a>
                </div>
            </div>

            <?php if ($notice !== ''): ?>
                <div class="notice" role="status"><?= h($notice) ?></div>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <div class="error-box" role="alert"><?= h($error) ?></div>
            <?php endif; ?>

            <div class="notif-grid">
                <!-- Compose notification -->
                <section class="panel">
                    <div class="panel-head">
                        <div>
                            <h2>Compose notification</h2>
                            <p class="panel-desc">Choose a single student or broadcast to an entire plan group.</p>
                        </div>
                    </div>
                    <div class="panel-body">
                        <div class="field"><label>Templates</label>
                        <div class="tpl-row">
                            <button type="button" class="btn btn-sm" onclick="fillNotif('Monthly Fee Reminder', 'Your next month training fee is due. Kindly clear your balance before classes begin to continue uninterrupted.', 'fee_due')">Fee due</button>
                            <button type="button" class="btn btn-sm" onclick="fillNotif('Overdue Fee Reminder', 'Your monthly training fee is currently overdue. Please clear your pending balance at the earliest.', 'fee_overdue')">Overdue</button>
                            <button type="button" class="btn btn-sm" onclick="fillNotif('Batch & Class Update', 'Important update regarding your upcoming training session. Please check your schedule or contact your mentor.', 'general')">Class update</button>
                        </div>

                        </div>
                        <form method="post" style="display: grid; gap: 14px;">
                            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                            <input type="hidden" name="target_mode" id="targetModeInput" value="single">

                            <div class="field">
                                <label>Send To</label>
                            <div class="mode-pills" role="group" aria-label="Recipients">
                                <button type="button" class="mode-pill is-active" data-mode="single" aria-pressed="true">One student</button>
                                <button type="button" class="mode-pill" data-mode="group" aria-pressed="false">Group</button>
                                </div>
                            </div>

                            <div class="field" id="singleStudentField">
                                <label for="enrollmentSelect">Select Student</label>
                                <select id="enrollmentSelect" name="enrollment_id">
                                    <option value="">-- Choose a student --</option>
                                    <?php foreach ($students as $st): ?>
                                        <option value="<?= (int) $st['id'] ?>" <?= $preselectStudentId === (int) $st['id'] ? 'selected' : '' ?>>
                                            <?= h($st['full_name']) ?> (<?= h($st['enrollment_code'] ?: '#' . $st['id']) ?>) &middot; <?= h($st['course']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="field" id="groupField" hidden>
                                <label for="groupKeySelect">Select Student Group</label>
                                <select id="groupKeySelect" name="group_key">
                                    <option value="all">All Students (<?= count($students) ?>)</option>
                                    <option value="3000">&#8377;3,000 Foundation Plan</option>
                                    <option value="5000">&#8377;5,000 Pro Plan</option>
                                    <option value="enquiry">Enquiries Only</option>
                                </select>
                            </div>

                            <div class="field">
                                <label for="notifTypeInput">Notification Type</label>
                                <select id="notifTypeInput" name="notif_type">
                                    <option value="general">General Announcement</option>
                                    <option value="fee_due">Fee Due (Start of Month)</option>
                                    <option value="fee_overdue">Fee Overdue Reminder</option>
                                </select>
                            </div>

                            <div class="field">
                                <label for="notifTitleInput">Title</label>
                                <input type="text" id="notifTitleInput" name="notif_title" required placeholder="e.g. Tomorrow's Batch Timing Update">
                            </div>

                            <div class="field">
                                <label for="notifMsgInput">Message</label>
                                <textarea id="notifMsgInput" name="notif_message" required placeholder="Write a clear, helpful message for the student..."></textarea>
                            </div>

                            <label class="check-row">
                                <input type="checkbox" name="also_send_email" value="1" checked>
                                Also send this notification via Email
                            </label>

                            <div>
                                <button type="submit" class="btn btn-primary">Send Notification</button>
                            </div>
                        </form>
                    </div>
                </section>

                <!-- Sent History -->
                <section class="panel">
                    <div class="panel-head">
                        <div>
                            <h2>Sent notifications</h2>
                            <p class="panel-desc">The 30 most recent messages across all students.</p>
                        </div>
                        <span class="badge"><?= count($recentNotifications) ?> recent</span>
                    </div>
                    <div class="notif-feed">
                        <?php if ($recentNotifications === []): ?>
                            <p class="empty">No notifications have been sent yet.</p>
                        <?php else: ?>
                                <?php foreach ($recentNotifications as $nf):
                                    $t = (string) ($nf['type'] ?? 'general');
                                    $tLabel = $t === 'fee_due' ? 'Fee Due' : ($t === 'fee_overdue' ? 'Overdue' : 'General');
                                    $isRead = !empty($nf['is_read']);
                                    ?>
                                    <article class="notif-item">
                                        <div class="notif-item-top">
                                            <div>
                                                <span class="notif-student"><?= h($nf['full_name'] ?: 'Student #' . $nf['enrollment_id']) ?></span>
                                                <?php if (!empty($nf['enrollment_code'])): ?>
                                                    <span class="notif-code"><?= h($nf['enrollment_code']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <span class="type-pill type-<?= h($t) ?>"><?= h($tLabel) ?></span>
                                        </div>
                                        <h4><?= h($nf['title']) ?></h4>
                                        <p><?= h($nf['message']) ?></p>
                                        <div class="notif-item-foot">
                                            <span><?= h(date('d M Y · g:i A', strtotime($nf['created_at']))) ?></span>
                                            <div style="display:flex;gap:8px;align-items:center;">
                                                <span class="read-pill <?= $isRead ? 'is-read' : 'is-unread' ?>"><?= $isRead ? 'Read' : 'Unread' ?></span>
                                                <a href="student-pro?id=<?= (int) $nf['enrollment_id'] ?>" class="btn btn-sm">Student Profile</a>
                                            </div>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>
            </div>
        </div>
    </main>

    <script>
        function fillNotif(title, msg, type) {
            document.getElementById('notifTitleInput').value = title;
            document.getElementById('notifMsgInput').value = msg;
            document.getElementById('notifTypeInput').value = type;
        }
        (() => {
            const modeInput = document.getElementById('targetModeInput');
            const singleField = document.getElementById('singleStudentField');
            const groupField = document.getElementById('groupField');
            const pills = Array.from(document.querySelectorAll('.mode-pill'));
            pills.forEach((btn) => {
                btn.addEventListener('click', () => {
                    const mode = btn.dataset.mode || 'single';
                    modeInput.value = mode;
                    pills.forEach((b) => {
                        b.classList.toggle('is-active', b === btn);
                        b.setAttribute('aria-pressed', String(b === btn));
                    });
                    singleField.hidden = mode !== 'single';
                    groupField.hidden = mode !== 'group';
                });
            });
        })();
    </script>
    <script src="assets/admin-nav.js?v=<?= @filemtime(__DIR__ . '/assets/admin-nav.js') ?: 1 ?>"></script>
</body>
</html>
