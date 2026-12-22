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

if (empty($_SESSION['admin_pro_csrf'])) {
    $_SESSION['admin_pro_csrf'] = bin2hex(random_bytes(24));
}
$adminCsrf = (string) $_SESSION['admin_pro_csrf'];

$enrollmentId = (int) ($_GET['id'] ?? $_POST['enrollment_id'] ?? 0);
if ($enrollmentId <= 0) {
    header('Location: enrollments');
    exit;
}

$flashOk = (string) ($_SESSION['admin_pro_ok'] ?? '');
$flashErr = (string) ($_SESSION['admin_pro_err'] ?? '');
unset($_SESSION['admin_pro_ok'], $_SESSION['admin_pro_err']);

$bundle = studentFetchAuthenticatedProfile($conn, $enrollmentId);

// Also allow viewing if enrollment exists even before payment lookup, though Pro management is mainly for paid students
if (!$bundle) {
    $stmt = $conn->prepare(
        "SELECT e.*, c.title AS course_title, cf.plan_type AS resolved_plan_type, cf.display_name AS plan_tier
         FROM enrollments e
         LEFT JOIN courses c ON c.id = e.course
         LEFT JOIN course_fees cf ON cf.id = e.fee_id
         WHERE e.id = ? LIMIT 1"
    );
    $stmt->bind_param('i', $enrollmentId);
    $stmt->execute();
    $enrollRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$enrollRow) {
        $conn->close();
        header('Location: enrollments');
        exit;
    }
    $courseDisplay = (string) ($enrollRow['course_title'] ?? $enrollRow['course'] ?? '');
    $courseMeta = studentFindCourseMeta($conn, (string) ($enrollRow['course'] ?? ''));
    $category = (string) ($courseMeta['category'] ?? '');
    $proProfile = studentEnsureProProfile($conn, $enrollmentId, $courseDisplay, $category);
    $feeBasic = (int) ($courseMeta['fee_basic'] ?? 3000) ?: 3000;
    $feePro = (int) ($courseMeta['fee_pro'] ?? 5000) ?: 5000;
    $planBucket = ($enrollRow['resolved_plan_type'] ?? '') === 'pro'
        ? '5000'
        : (($enrollRow['resolved_plan_type'] ?? '') === 'basic' ? '3000' : '');
    $bundle = [
        'student' => $enrollRow + ['txnid' => '', 'amount_inr' => 0],
        'course_meta' => $courseMeta,
        'category' => $category,
        'plan_bucket' => $planBucket,
        'fee_basic' => $feeBasic,
        'fee_pro' => $feePro,
        'upgrade_diff' => max(0, $feePro - $feeBasic),
        'pro_profile' => $proProfile,
        'milestones' => studentDecodeMilestones($proProfile['milestones_json'] ?? '', $courseDisplay, $category),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = trim((string) ($_POST['csrf_token'] ?? ''));
    $action = trim((string) ($_POST['action'] ?? ''));

    if ($postedCsrf === '' || !hash_equals($adminCsrf, $postedCsrf)) {
        $_SESSION['admin_pro_err'] = 'Session expired. Please refresh and try again.';
        $conn->close();
        header('Location: student-pro?id=' . $enrollmentId);
        exit;
    }

    if ($action === 'approve_upgrade') {
        $feeCollected = max(0.0, (float) ($_POST['upgrade_fee_collected_inr'] ?? $bundle['upgrade_diff']));
        $notes = trim((string) ($_POST['upgrade_notes'] ?? ''));

        $conn->begin_transaction();
        try {
            $courseIdForUpgrade = (int) ($bundle['student']['course'] ?? 0);
            $proFeeId = null;
            $proFeeInr = (float) $bundle['fee_pro'];
            $fStmt = $conn->prepare("SELECT id, fee_inr FROM course_fees WHERE course_id = ? AND plan_type = 'pro' LIMIT 1");
            if ($fStmt) {
                $fStmt->bind_param('i', $courseIdForUpgrade);
                $fStmt->execute();
                if ($fRow = $fStmt->get_result()->fetch_assoc()) {
                    $proFeeId = (int) $fRow['id'];
                    $proFeeInr = (float) $fRow['fee_inr'];
                }
                $fStmt->close();
            }

            if ($proFeeId !== null) {
                $u1 = $conn->prepare('UPDATE enrollments SET fee_id = ?, total_fee_inr = GREATEST(total_fee_inr, ?) WHERE id = ?');
                $u1->bind_param('idi', $proFeeId, $proFeeInr, $enrollmentId);
                $u1->execute();
                $u1->close();
            }

            if ($feeCollected > 0) {
                $rcp = 'WKT-RCP-' . date('Y') . '-UPG-' . $enrollmentId . '-' . substr((string) time(), -4);
                $pIns = $conn->prepare(
                    "INSERT INTO payments (receipt_no, enrollment_id, payment_type, payment_month, payment_mode, amount_inr, status, notes, paid_at)
                     VALUES (?, ?, 'upgrade', 'none', 'cash', ?, 'paid', ?, NOW())"
                );
                if ($pIns) {
                    $pIns->bind_param('sids', $rcp, $enrollmentId, $feeCollected, $notes);
                    $pIns->execute();
                    $pIns->close();
                }
            }

            $u2 = $conn->prepare(
                "UPDATE student_pro_profiles
                 SET upgrade_status = 'approved',
                     upgrade_approved_at = NOW(),
                     upgrade_fee_collected_inr = ?,
                     upgrade_notes = ?
                 WHERE enrollment_id = ?"
            );
            $u2->bind_param('dsi', $feeCollected, $notes, $enrollmentId);
            $u2->execute();
            $u2->close();
            $conn->commit();
            $_SESSION['admin_pro_ok'] = 'Upgrade approved! Student now has full ₹5,000 Pro Studio access.';
        } catch (Throwable $e) {
            $conn->rollback();
            $_SESSION['admin_pro_err'] = 'Could not approve upgrade.';
        }
        $conn->close();
        header('Location: student-pro?id=' . $enrollmentId);
        exit;
    }

    if ($action === 'reject_upgrade') {
        $notes = trim((string) ($_POST['upgrade_notes'] ?? ''));
        $u = $conn->prepare("UPDATE student_pro_profiles SET upgrade_status = 'rejected', upgrade_notes = ? WHERE enrollment_id = ?");
        $u->bind_param('si', $notes, $enrollmentId);
        $u->execute();
        $u->close();
        $_SESSION['admin_pro_ok'] = 'Upgrade request marked as declined.';
        $conn->close();
        header('Location: student-pro?id=' . $enrollmentId);
        exit;
    }

    if ($action === 'save_pro_controls') {
        $toolsStatus = ($_POST['pro_tools_status'] ?? 'pending') === 'active' ? 'active' : 'pending';
        $toolsNotes  = trim((string) ($_POST['pro_tools_notes'] ?? ''));
        $toolName    = trim((string) ($_POST['pro_tool_name'] ?? ''));
        $toolUrl     = trim((string) ($_POST['pro_tool_login_url'] ?? ''));
        $toolUser    = trim((string) ($_POST['pro_tool_username'] ?? ''));
        $toolSecret  = trim((string) ($_POST['pro_tool_secret'] ?? ''));
        $atsRaw      = trim((string) ($_POST['ats_resume_status'] ?? 'not_submitted'));
        $atsStatus   = in_array($atsRaw, ['not_submitted', 'in_review', 'approved'], true) ? $atsRaw : 'not_submitted';
        $feedback    = trim((string) ($_POST['mentor_feedback'] ?? ''));

        $u = $conn->prepare(
            'UPDATE student_pro_profiles
             SET pro_tools_status = ?, pro_tools_notes = ?, pro_tool_name = ?, pro_tool_login_url = ?, pro_tool_username = ?, pro_tool_secret = ?, ats_resume_status = ?, mentor_feedback = ?
             WHERE enrollment_id = ?'
        );
        $u->bind_param('ssssssssi', $toolsStatus, $toolsNotes, $toolName, $toolUrl, $toolUser, $toolSecret, $atsStatus, $feedback, $enrollmentId);
        $u->execute();
        $u->close();

        $_SESSION['admin_pro_ok'] = 'Pro tools, credentials, and mentor feedback saved.';
        $conn->close();
        header('Location: student-pro?id=' . $enrollmentId);
        exit;
    }

    if ($action === 'save_monthly_fees') {
        $batchStart = trim((string) ($_POST['batch_start_date'] ?? ''));
        $batchStartVal = preg_match('/^\d{4}-\d{2}-\d{2}$/', $batchStart) ? $batchStart : null;

        $m1Paid = max(0.0, (float) ($_POST['m1_paid_inr'] ?? 0));
        $m1Status = ($_POST['m1_status'] ?? 'due') === 'paid' ? 'paid' : 'due';
        $m1PaidAt = ($m1Status === 'paid') ? date('Y-m-d') : null;

        $m2Paid = max(0.0, (float) ($_POST['m2_paid_inr'] ?? 0));
        $m2Raw = (string) ($_POST['m2_status'] ?? 'upcoming');
        $m2Status = in_array($m2Raw, ['upcoming', 'due', 'paid'], true) ? $m2Raw : 'upcoming';
        $m2PaidAt = ($m2Status === 'paid') ? date('Y-m-d') : null;

        $m3Paid = max(0.0, (float) ($_POST['m3_paid_inr'] ?? 0));
        $m3Raw = (string) ($_POST['m3_status'] ?? 'upcoming');
        $m3Status = in_array($m3Raw, ['upcoming', 'due', 'paid'], true) ? $m3Raw : 'upcoming';
        $m3PaidAt = ($m3Status === 'paid') ? date('Y-m-d') : null;

        $u = $conn->prepare('UPDATE student_pro_profiles SET batch_start_date = ? WHERE enrollment_id = ?');
        $u->bind_param('si', $batchStartVal, $enrollmentId);
        $u->execute();
        $u->close();

        $ue = $conn->prepare('UPDATE enrollments SET batch_start_date = ? WHERE id = ?');
        if ($ue) {
            $ue->bind_param('si', $batchStartVal, $enrollmentId);
            $ue->execute();
            $ue->close();
        }

        $monthEntries = [
            'month_1' => [$m1Paid, $m1Status],
            'month_2' => [$m2Paid, $m2Status],
            'month_3' => [$m3Paid, $m3Status],
        ];
        foreach ($monthEntries as $monthKey => [$amt, $st]) {
            if ($st === 'paid' && $amt > 0) {
                $chk = $conn->prepare("SELECT id FROM payments WHERE enrollment_id = ? AND payment_month = ? AND status = 'paid' LIMIT 1");
                $exists = false;
                if ($chk) {
                    $chk->bind_param('is', $enrollmentId, $monthKey);
                    $chk->execute();
                    $exists = (bool) $chk->get_result()->fetch_assoc();
                    $chk->close();
                }
                if (!$exists) {
                    $rcp = 'WKT-RCP-' . date('Y') . '-' . $enrollmentId . '-' . strtoupper($monthKey);
                    $ins = $conn->prepare(
                        "INSERT INTO payments (receipt_no, enrollment_id, payment_type, payment_month, payment_mode, amount_inr, status, notes, paid_at)
                         VALUES (?, ?, 'monthly_fee', ?, 'cash', ?, 'paid', 'Recorded via Admin Pro Manager', NOW())"
                    );
                    if ($ins) {
                        $ins->bind_param('sisd', $rcp, $enrollmentId, $monthKey, $amt);
                        $ins->execute();
                        $ins->close();
                    }
                }
            }
        }

        $_SESSION['admin_pro_ok'] = '3-month fee schedule updated.';
        $conn->close();
        header('Location: student-pro?id=' . $enrollmentId);
        exit;
    }

    if ($action === 'send_notification') {
        $nTitle = trim((string) ($_POST['notif_title'] ?? ''));
        $nMsg   = trim((string) ($_POST['notif_message'] ?? ''));
        $nTypeRaw = trim((string) ($_POST['notif_type'] ?? 'fee_due'));
        $nType = in_array($nTypeRaw, ['fee_due', 'fee_overdue', 'general'], true) ? $nTypeRaw : 'fee_due';
        $alsoEmail = !empty($_POST['also_send_email']);

        if ($nTitle === '' || $nMsg === '') {
            $_SESSION['admin_pro_err'] = 'Please enter both a notification title and message.';
        } else {
            $ins = $conn->prepare('INSERT INTO student_notifications (enrollment_id, title, message, type) VALUES (?, ?, ?, ?)');
            $ins->bind_param('isss', $enrollmentId, $nTitle, $nMsg, $nType);
            $ins->execute();
            $ins->close();

            if ($alsoEmail && !empty($bundle['student']['email'])) {
                $portalUrl = rtrim(PayUConfig::appBaseUrl(), '/') . '/student';
                EnrollmentValidator::sendStudentFeeReminderEmail(
                    (string) $bundle['student']['email'],
                    (string) ($bundle['student']['full_name'] ?? 'Student'),
                    (string) ($bundle['student']['enrollment_code'] ?? ''),
                    $nTitle,
                    $nMsg,
                    $portalUrl
                );
            }
            $_SESSION['admin_pro_ok'] = 'Notification sent to student portal' . ($alsoEmail ? ' and email.' : '.');
        }
        $conn->close();
        header('Location: student-pro?id=' . $enrollmentId);
        exit;
    }

    if ($action === 'approve_profile_req' || $action === 'reject_profile_req') {
        $reqId = (int) ($_POST['request_id'] ?? 0);
        $adminNote = mb_substr(trim((string) ($_POST['admin_note'] ?? '')), 0, 255);
        $reviewer = (string) ($_SESSION['admin_username'] ?? 'admin');

        $rStmt = $conn->prepare("SELECT * FROM student_profile_requests WHERE id = ? AND enrollment_id = ? AND status = 'pending' LIMIT 1");
        $rStmt->bind_param('ii', $reqId, $enrollmentId);
        $rStmt->execute();
        $reqRow = $rStmt->get_result()->fetch_assoc();
        $rStmt->close();

        if (!$reqRow) {
            $_SESSION['admin_pro_err'] = 'Profile request not found or already reviewed.';
        } elseif ($action === 'reject_profile_req') {
            $u = $conn->prepare("UPDATE student_profile_requests SET status = 'rejected', admin_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?");
            $u->bind_param('ssi', $adminNote, $reviewer, $reqId);
            $u->execute();
            $u->close();
            $_SESSION['admin_pro_ok'] = 'Profile update request rejected (old details preserved).';
        } else {
            $changes = json_decode((string) ($reqRow['requested_data_json'] ?? '{}'), true) ?: [];
            $allowedCols = ['phone', 'Current_location', 'college', 'current_status', 'profile_photo'];

            $conn->begin_transaction();
            try {
                $sets = [];
                $types = '';
                $vals = [];
                foreach ($allowedCols as $col) {
                    if (array_key_exists($col, $changes)) {
                        $sets[] = "{$col} = ?";
                        $types .= 's';
                        $vals[] = (string) $changes[$col];
                    }
                }
                if (count($sets) > 0) {
                    $types .= 'i';
                    $vals[] = $enrollmentId;
                    $sqlUpd = 'UPDATE enrollments SET ' . implode(', ', $sets) . ' WHERE id = ?';
                    $u1 = $conn->prepare($sqlUpd);
                    $u1->bind_param($types, ...$vals);
                    $u1->execute();
                    $u1->close();
                }

                $u2 = $conn->prepare("UPDATE student_profile_requests SET status = 'approved', admin_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?");
                $u2->bind_param('ssi', $adminNote, $reviewer, $reqId);
                $u2->execute();
                $u2->close();

                $conn->commit();
                $_SESSION['admin_pro_ok'] = 'Profile changes approved and applied! Full history saved.';
            } catch (Throwable $e) {
                $conn->rollback();
                $_SESSION['admin_pro_err'] = 'Could not apply profile changes.';
            }
        }
        $conn->close();
        header('Location: student-pro?id=' . $enrollmentId);
        exit;
    }
}

$pageFile = 'enrollments';
$activeNav = 'enrollments';
$brandConfig = require __DIR__ . '/../config.php';
$activeBrand = loadBrandLogo($conn, $brandConfig);
$logo = '../' . $activeBrand['logo_src'];
$brandConfig['logo_alt'] = $activeBrand['logo_alt'];
$notifications = studentFetchNotifications($conn, $enrollmentId);
$profileRequests = studentFetchProfileRequests($conn, $enrollmentId);
$fieldLabels = studentProfileFieldLabels();
$monthlyFee = $bundle['monthly_fee'] ?? (($bundle['plan_bucket'] === '5000') ? $bundle['fee_pro'] : $bundle['fee_basic']);
$schedule = $bundle['schedule'] ?? studentComputeMonthlySchedule($bundle['student'], $bundle['pro_profile'], (int) $monthlyFee, (float) ($bundle['student']['amount_inr'] ?? 0));
$student = $bundle['student'];
$activeEnrollView = ($student['booking_type'] ?? '') === 'enquiry' ? 'enquiry' : 'confirmed';
$proProfile = $bundle['pro_profile'];
$isPro = ($bundle['plan_bucket'] === '5000');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Pro &amp; Upgrade Manager &mdash; <?= h($student['full_name']) ?> | WeNext Admin</title>
  <link rel="icon" type="image/webp" href="../assets/image/favicon.webp">
  <link rel="stylesheet" href="../assets/css/fonts.css">
  <link rel="stylesheet" href="../assets/css/theme.css?v=<?= @filemtime(__DIR__ . '/../assets/css/theme.css') ?: 1 ?>">
  <link rel="stylesheet" href="assets/admin-ui.css?v=<?= @filemtime(__DIR__ . '/assets/admin-ui.css') ?: 1 ?>">
  <style>
    .pro-form { display: grid; gap: 16px; grid-template-columns: minmax(0,1fr); }
    .pro-subbox { padding: 16px; background: var(--surface); border: 1px solid var(--line); border-radius: 14px; }
    .fee-card { display: flex; flex-direction: column; gap: 12px; }
    .fee-card .help { margin-bottom: auto; }
    .fee-card strong { display: block; font-size: 15px; }
    .pro-updates { display: grid; gap: 12px; }
    .pro-updates header { display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap; font-size: 13px; color: var(--muted); }
    @container workspace (width < 560px) {
      .page-head-actions, .panel-body .btn-primary { width: 100%; }
      .page-head-actions .btn { flex: 1; padding-inline: 6px; font-size: 13px; }
      .pro-subbox { padding: 12px; }
    }
  </style>
</head>
<body>
  <?php include __DIR__ . '/includes/sidebar.php'; ?>
  <main class="adm-main">
    <div class="adm-container">
      <div class="page-head">
        <div>
          <h1 class="page-heading"><?= h($student['full_name']) ?></h1>
          <p class="page-subtitle"><?= h($student['enrollment_code'] ?: '#' . $enrollmentId) ?> &middot; <?= h($student['course']) ?> &middot; <?= h($student['plan_tier'] ?: '₹3,000 Foundation') ?></p>
        </div>
        <div class="page-head-actions">
          <a href="enrollments" class="btn">&larr; Students</a>
          <a href="notifications?student_id=<?= (int) $enrollmentId ?>" class="btn btn-primary">Notifications</a>
        </div>
      </div>

      <?php if ($flashOk !== ''): ?>
        <div class="notice" role="status"><?= h($flashOk) ?></div>
      <?php endif; ?>
      <?php if ($flashErr !== ''): ?>
        <div class="error-box" role="alert"><?= h($flashErr) ?></div>
      <?php endif; ?>

      <!-- Upgrade Approval Card -->
      <section class="panel">
        <div class="panel-head">
          <h2>Plan upgrade status · <?= h(ucfirst((string) ($proProfile['upgrade_status'] ?? 'none'))) ?></h2>
          <span class="badge"><?= $isPro ? '₹5,000 Pro' : '₹3,000 Foundation' ?></span>
        </div>
        <div class="panel-body">
        <?php if ($isPro): ?>
          <p style="color:#166534;font-weight:700;margin:0;">This student is on the ₹5,000 Pro Studio plan.
            <?php if ((float) ($proProfile['upgrade_fee_collected_inr'] ?? 0) > 0): ?>
              (Upgrade fee collected: ₹<?= h(number_format((float) $proProfile['upgrade_fee_collected_inr'], 2)) ?>)
            <?php endif; ?>
          </p>
        <?php else: ?>
          <form method="post" class="form-grid">
            <input type="hidden" name="csrf_token" value="<?= h($adminCsrf) ?>">
            <input type="hidden" name="enrollment_id" value="<?= (int) $enrollmentId ?>">
            <div class="field">
              <label>Upgrade Fee Collected (INR)</label>
              <input class="ctl-input" type="number" step="1" min="0" name="upgrade_fee_collected_inr" value="<?= (int) $bundle['upgrade_diff'] ?>">
            </div>
            <div class="field">
              <label>Admin Note (optional)</label>
              <input class="ctl-input" type="text" name="upgrade_notes" placeholder="e.g. Paid via UPI / Cash at Hazratganj center" value="<?= h($proProfile['upgrade_notes'] ?? '') ?>">
            </div>
            <div class="form-actions field-full">
              <button type="submit" name="action" value="approve_upgrade" class="btn btn-primary">Approve Upgrade &amp; Unlock ₹5,000 Pro</button>
              <?php if (($proProfile['upgrade_status'] ?? '') === 'requested'): ?>
                <button type="submit" name="action" value="reject_upgrade" class="btn">Decline Request</button>
              <?php endif; ?>
            </div>
          </form>
        <?php endif; ?>
        </div>
      </section>

      <!-- Pro Controls Card -->
      <section class="panel">
        <div class="panel-head">
          <h2>Pro tools &amp; career review</h2>
        </div>
        <div class="panel-body">
        <form method="post" class="pro-form">
          <input type="hidden" name="csrf_token" value="<?= h($adminCsrf) ?>">
          <input type="hidden" name="enrollment_id" value="<?= (int) $enrollmentId ?>">
          <input type="hidden" name="action" value="save_pro_controls">

          <div class="field">
            <label>Pro Tool Access Status</label>
            <select class="ctl-select" name="pro_tools_status">
              <option value="pending" <?= ($proProfile['pro_tools_status'] ?? 'pending') === 'pending' ? 'selected' : '' ?>>Pending Setup</option>
              <option value="active" <?= ($proProfile['pro_tools_status'] ?? '') === 'active' ? 'selected' : '' ?>>Active</option>
            </select>
          </div>

          <div class="field">
            <label>Pro Tool Access Notes / Instructions</label>
            <textarea class="ctl-input" name="pro_tools_notes" rows="2" placeholder="e.g. Canva Pro invite sent to student email; GitHub repo access granted."><?= h($proProfile['pro_tools_notes'] ?? '') ?></textarea>
          </div>

          <div class="form-grid pro-subbox">
            <div style="grid-column:1 / -1;">
              <strong>Pro Tool / Studio Credentials (Visible to Student)</strong>
            </div>
            <div class="field">
              <label>Tool / Platform Name</label>
              <input class="ctl-input" type="text" name="pro_tool_name" placeholder="e.g. Canva Pro / Adobe / Staging" value="<?= h($proProfile['pro_tool_name'] ?? '') ?>">
            </div>
            <div class="field">
              <label>Login / Portal URL</label>
              <input class="ctl-input" type="url" name="pro_tool_login_url" placeholder="https://..." value="<?= h($proProfile['pro_tool_login_url'] ?? '') ?>">
            </div>
            <div class="field">
              <label>Username / Login Email</label>
              <input class="ctl-input" type="text" name="pro_tool_username" placeholder="student@example.com" value="<?= h($proProfile['pro_tool_username'] ?? '') ?>">
            </div>
            <div class="field">
              <label>Password / Access Key</label>
              <input class="ctl-input" type="text" name="pro_tool_secret" placeholder="Optional password or invite code" value="<?= h($proProfile['pro_tool_secret'] ?? '') ?>">
            </div>
          </div>

          <div class="field">
            <label>Student LinkedIn URL</label>
            <div>
              <?php if (!empty($proProfile['linkedin_url'])): ?>
                <a href="<?= h($proProfile['linkedin_url']) ?>" target="_blank" rel="noopener" style="color:var(--prussian);font-weight:700;text-decoration:underline;"><?= h($proProfile['linkedin_url']) ?></a>
              <?php else: ?>
                <em class="help">Not submitted yet</em>
              <?php endif; ?>
            </div>
          </div>

          <div class="field">
            <label>ATS Resume &amp; LinkedIn Review Status</label>
            <select class="ctl-select" name="ats_resume_status">
              <option value="not_submitted" <?= ($proProfile['ats_resume_status'] ?? 'not_submitted') === 'not_submitted' ? 'selected' : '' ?>>Not Submitted</option>
              <option value="in_review" <?= ($proProfile['ats_resume_status'] ?? '') === 'in_review' ? 'selected' : '' ?>>In Review</option>
              <option value="approved" <?= ($proProfile['ats_resume_status'] ?? '') === 'approved' ? 'selected' : '' ?>>Approved</option>
            </select>
          </div>

          <div class="field">
            <label>Mentor Feedback (Visible on Student Pro Dashboard)</label>
            <textarea class="ctl-input" name="mentor_feedback" rows="3" placeholder="Share actionable feedback on their resume, LinkedIn headline, or capstone project..."><?= h($proProfile['mentor_feedback'] ?? '') ?></textarea>
          </div>

          <div>
            <button type="submit" class="btn btn-primary">Save Pro Controls</button>
          </div>
        </form>
        </div>
      </section>

      <!-- Fee schedule Card -->
      <section class="panel">
        <div class="panel-head">
          <div>
            <h2>3-Month Fee Schedule (₹<?= number_format($monthlyFee) ?>/month &middot; <?= h($schedule['elapsed_label']) ?>)</h2>
            <p class="panel-desc">Fees are due at the start of each month before classes begin. Seat-lock deposit (₹<?= number_format((float) ($student['amount_inr'] ?? 0), 0) ?>) is automatically credited to Month 1.</p>
          </div>
        </div>
        <div class="panel-body">
        <form method="post" class="pro-form">
          <input type="hidden" name="csrf_token" value="<?= h($adminCsrf) ?>">
          <input type="hidden" name="enrollment_id" value="<?= (int) $enrollmentId ?>">
          <input type="hidden" name="action" value="save_monthly_fees">

          <div class="field" style="max-width:340px;">
            <label>Student Batch Date Override (Optional)</label>
            <input class="ctl-input" type="date" name="batch_start_date" value="<?= h($proProfile['batch_start_date'] ?? '') ?>">
          </div>

          <div class="form-grid-3">
            <?php foreach ($schedule['months'] as $m): $mn = (int) $m['month_no']; ?>
            <div class="pro-subbox fee-card">
              <div>
                <strong>Month <?= $mn ?></strong>
                <span class="help">Due <?= h($m['due_date_fmt']) ?></span>
              </div>
              <p class="help">₹<?= number_format($m['monthly_fee'], 0) ?> fee<?= $mn === 1 && $m['seat_credit'] > 0 ? ' · ₹' . number_format($m['seat_credit'], 0) . ' seat lock credited' : '' ?></p>
              <div class="field">
                  <label>Paid Amount (INR)</label>
                  <input class="ctl-input" type="number" step="1" min="0" name="m<?= $mn ?>_paid_inr" value="<?= (float) $m['recorded_paid'] ?>">
                </div>
                <div class="field">
                  <label>Status</label>
                  <select class="ctl-select" name="m<?= $mn ?>_status">
                    <?php if ($mn > 1): ?>
                      <option value="upcoming" <?= ($proProfile['m' . $mn . '_status'] ?? 'upcoming') === 'upcoming' ? 'selected' : '' ?>>Upcoming</option>
                    <?php endif; ?>
                    <option value="due" <?= ($proProfile['m' . $mn . '_status'] ?? '') === 'due' ? 'selected' : '' ?>>Due</option>
                    <option value="paid" <?= ($proProfile['m' . $mn . '_status'] ?? '') === 'paid' ? 'selected' : '' ?>>Paid</option>
                  </select>
                </div>
              </div>
            <?php endforeach; ?>
          </div>

          <div>
            <button type="submit" class="btn btn-primary">Save 3-Month Fee Schedule</button>
          </div>
        </form>
        </div>
      </section>

      <!-- Send Fee / Class Notification Card -->
      <section class="panel">
        <div class="panel-head">
          <div>
            <h2>Send a notification</h2>
            <p class="panel-desc">Send a fee reminder or announcement directly to <?= h($student['full_name']) ?>.</p>
          </div>
          <a href="notifications" class="btn btn-sm">All Notifications &rarr;</a>
        </div>
        <div class="panel-body">
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
          <button type="button" class="btn btn-sm" onclick="fillNotif('Month 2 Fee Due Before Classes', 'Your next month has started (<?= h($schedule['elapsed_label']) ?>). Kindly pay your monthly fee of ₹<?= number_format($monthlyFee) ?> before classes begin to continue uninterrupted.', 'fee_due')">Next month due</button>
          <button type="button" class="btn btn-sm" onclick="fillNotif('Overdue Monthly Fee Reminder', 'Your monthly fee is overdue (<?= h($schedule['elapsed_label']) ?>). Kindly clear your pending balance of ₹<?= number_format($schedule['due_now_amount'] ?: $monthlyFee) ?> at the earliest.', 'fee_overdue')">Overdue reminder</button>
        </div>

        <form method="post" class="pro-form">
          <input type="hidden" name="csrf_token" value="<?= h($adminCsrf) ?>">
          <input type="hidden" name="enrollment_id" value="<?= (int) $enrollmentId ?>">
          <input type="hidden" name="action" value="send_notification">

          <div class="field">
            <label>Notification Type</label>
            <select class="ctl-select" name="notif_type" id="notifTypeInput">
              <option value="fee_due">Fee Due (Start of Month)</option>
              <option value="fee_overdue">Fee Overdue Reminder</option>
              <option value="general">General Announcement</option>
            </select>
          </div>

          <div class="field">
            <label>Title</label>
            <input class="ctl-input" type="text" name="notif_title" id="notifTitleInput" required placeholder="e.g. Month 2 Fee Due Before Classes">
          </div>

          <div class="field">
            <label>Message</label>
            <textarea class="ctl-input" name="notif_message" id="notifMsgInput" rows="3" required placeholder="Write a polite, clear reminder..."></textarea>
          </div>

          <label class="check-row">
            <input type="checkbox" name="also_send_email" value="1" checked>
            <span>Also send this reminder via Email to <?= h($student['email']) ?></span>
          </label>

          <div>
            <button type="submit" class="btn btn-primary">Send Notification</button>
          </div>
        </form>

        <?php if (count($notifications) > 0): ?>
          <div style="margin-top:20px;border-top:1px solid var(--line, #E2DFD7);padding-top:16px;">
            <strong style="display:block;margin-bottom:10px;">Recent notifications</strong>
            <div class="pro-updates">
              <?php foreach ($notifications as $nf): ?>
                <div class="pro-subbox" style="padding:12px 14px;">
                  <header>
                    <strong style="color:var(--prussian);"><?= h($nf['title']) ?></strong>
                    <span><?= h($nf['created_at']) ?> &middot; <?= (int) $nf['is_read'] === 1 ? 'Read' : 'Unread' ?></span>
                  </header>
                  <div style="font-size:13px;margin-top:4px;"><?= h($nf['message']) ?></div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
        </div>
      </section>

      <!-- Profile Update Requests & Audit History -->
      <section class="panel">
        <div class="panel-head">
          <h2>Profile requests &amp; history</h2>
        </div>
        <div class="panel-body">
        <?php if (count($profileRequests) === 0): ?>
          <p class="help" style="margin:0;">No profile change requests submitted by this student yet.</p>
        <?php else: ?>
          <div style="display:grid;gap:14px;">
            <?php foreach ($profileRequests as $pr):
              $pStatus = (string) ($pr['status'] ?? 'pending');
              $isPending = ($pStatus === 'pending');
              $badgeBg = $pStatus === 'approved' ? '#E7F7EE' : ($isPending ? '#FEF3C7' : '#FEE2E2');
              $badgeFg = $pStatus === 'approved' ? '#166534' : ($isPending ? '#92400E' : '#991B1B');
            ?>
              <div style="padding:16px;border:1px solid <?= $isPending ? '#FCD34D' : '#E2E8F0' ?>;border-radius:12px;background:<?= $isPending ? '#FFFBEB' : '#F8FAFC' ?>;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
                  <strong>Request #<?= (int) $pr['id'] ?> &middot; <?= h($pr['created_at']) ?></strong>
                  <span style="padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;background:<?= $badgeBg ?>;color:<?= $badgeFg ?>;">
                    <?= h(ucfirst($pStatus)) ?>
                  </span>
                </div>

                <div style="display:grid;gap:8px;margin-bottom:12px;">
                  <?php foreach ($pr['requested'] as $field => $newVal):
                    $oldVal = (string) ($pr['previous'][$field] ?? '');
                  ?>
                    <div style="padding:10px 12px;background:#FFFFFF;border:1px solid #E2E8F0;border-radius:8px;font-size:13px;">
                      <strong style="display:block;margin-bottom:4px;"><?= h($fieldLabels[$field] ?? $field) ?></strong>
                      <?php if ($field === 'profile_photo'): ?>
                        <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
                          <div>
                            <small style="display:block;color:#64748B;">Previous:</small>
                            <?php if ($oldVal !== ''): ?>
                              <img src="../<?= h($oldVal) ?>" alt="Previous" style="width:52px;height:52px;border-radius:50%;object-fit:cover;border:1px solid #CBD5E1;">
                            <?php else: ?>
                              <em>None</em>
                            <?php endif; ?>
                          </div>
                          <span>&rarr;</span>
                          <div>
                            <small style="display:block;color:#64748B;">Changed to:</small>
                            <img src="../<?= h((string) $newVal) ?>" alt="Requested" style="width:52px;height:52px;border-radius:50%;object-fit:cover;border:2px solid #032A42;">
                          </div>
                        </div>
                      <?php else: ?>
                        <span><small style="color:#64748B;">Previous:</small> <del style="color:#991B1B;"><?= h($oldVal !== '' ? $oldVal : '(empty)') ?></del> &rarr; <small style="color:#64748B;">Changed to:</small> <strong style="color:#166534;"><?= h((string) $newVal) ?></strong></span>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>

                <?php if ($isPending): ?>
                  <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                    <input type="hidden" name="csrf_token" value="<?= h($adminCsrf) ?>">
                    <input type="hidden" name="enrollment_id" value="<?= (int) $enrollmentId ?>">
                    <input type="hidden" name="request_id" value="<?= (int) $pr['id'] ?>">
                    <input class="ctl-input" type="text" name="admin_note" placeholder="Optional note (e.g. Verified ID / Reason)" style="max-width:280px;">
                    <button type="submit" name="action" value="approve_profile_req" class="btn btn-primary btn-sm">Approve &amp; Apply</button>
                    <button type="submit" name="action" value="reject_profile_req" class="btn btn-sm">Reject</button>
                  </form>
                <?php elseif (!empty($pr['admin_note']) || !empty($pr['reviewed_at'])): ?>
                  <div style="font-size:12px;color:#475569;">
                    Reviewed <?= h($pr['reviewed_at'] ?? '') ?> <?= !empty($pr['reviewed_by']) ? 'by ' . h($pr['reviewed_by']) : '' ?>
                    <?= !empty($pr['admin_note']) ? ' &middot; Note: ' . h($pr['admin_note']) : '' ?>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        </div>
      </section>
    </div>
  </main>
  <script>
    function fillNotif(title, msg, type) {
      document.getElementById('notifTitleInput').value = title;
      document.getElementById('notifMsgInput').value = msg;
      document.getElementById('notifTypeInput').value = type;
    }
  </script>
  <script src="assets/admin-nav.js?v=<?= @filemtime(__DIR__ . '/assets/admin-nav.js') ?: 1 ?>"></script>
</body>
</html>
