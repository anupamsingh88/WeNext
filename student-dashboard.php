<?php
/**
 * GET/POST /student/dashboard
 * App-Shell Student Portal with distinct ₹3,000 Daylight Utility and ₹5,000 Prussian Pro Studio themes.
 */
session_start();

if (empty($_SESSION['student_enrollment_id'])) {
    header('Location: ../student');
    exit;
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/student-portal.php';
require_once __DIR__ . '/includes/EnrollmentValidator.php';

ensureStudentPortalSchema($conn);

$enrollmentId = (int) $_SESSION['student_enrollment_id'];
$bundle = studentFetchAuthenticatedProfile($conn, $enrollmentId);

if (!$bundle) {
    unset($_SESSION['student_enrollment_id'], $_SESSION['student_code']);
    $conn->close();
    header('Location: ../student');
    exit;
}

$student    = $bundle['student'];
$courseMeta = $bundle['course_meta'];
$planBucket = $bundle['plan_bucket'];
$isPro      = ($planBucket === '5000');
$proProfile = $bundle['pro_profile'];
$csrf       = studentCsrfToken();

$flashSuccess = (string) ($_SESSION['student_flash_ok'] ?? '');
$flashError   = (string) ($_SESSION['student_flash_err'] ?? '');
unset($_SESSION['student_flash_ok'], $_SESSION['student_flash_err']);

if (!empty($_GET['fee_txnid']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $feeTxn = trim((string) $_GET['fee_txnid']);
    if ($feeTxn !== '') {
        $chk = studentHandleFeeGatewayCallback($conn, $feeTxn, $_GET);
        if ($chk['ok'] && $flashSuccess === '') {
            $flashSuccess = $chk['message'];
            $bundle = studentFetchAuthenticatedProfile($conn, $enrollmentId) ?: $bundle;
            $student = $bundle['student'];
            $proProfile = $bundle['pro_profile'];
        } elseif (!$chk['ok'] && $flashError === '' && $chk['status'] !== 'not_found') {
            $flashError = $chk['message'];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    $postedCsrf = trim((string) ($_POST['csrf_token'] ?? ''));

    if (!studentVerifyCsrf($postedCsrf)) {
        $_SESSION['student_flash_err'] = 'Session expired. Please try again.';
        $conn->close();
        header('Location: dashboard');
        exit;
    }

    if ($action === 'set_portal_password') {
        $newPw = trim((string) ($_POST['new_password'] ?? ''));
        $confirmPw = trim((string) ($_POST['confirm_password'] ?? ''));
        if ($newPw !== $confirmPw) {
            $_SESSION['student_flash_err'] = 'Passwords do not match. Please enter the same password twice.';
        } else {
            $pwRes = studentUpdatePortalPassword($conn, $enrollmentId, $newPw);
            if ($pwRes['ok']) {
                $_SESSION['student_force_pw_change'] = false;
                $_SESSION['student_flash_ok'] = $pwRes['message'];
            } else {
                $_SESSION['student_flash_err'] = $pwRes['message'];
            }
        }
        $conn->close();
        $selfUrl = strtok((string) ($_SERVER['REQUEST_URI'] ?? 'dashboard'), '?') ?: 'dashboard';
        header('Location: ' . $selfUrl);
        exit;
    }

    if ($action === 'pay_month_fee') {
        $monthNo = (int) ($_POST['month_no'] ?? 0);
        $dueAmt  = 0.0;
        foreach ($bundle['schedule']['months'] as $mItem) {
            if ((int) $mItem['month_no'] === $monthNo) {
                $dueAmt = (float) $mItem['remaining'];
                break;
            }
        }
        if ($dueAmt <= 0.01) {
            $_SESSION['student_flash_err'] = 'This installment is already paid.';
            $conn->close();
            header('Location: dashboard');
            exit;
        }
        $requestedAmt = isset($_POST['pay_amount']) ? (float) $_POST['pay_amount'] : $dueAmt;
        if ($requestedAmt <= 0 || $requestedAmt > $dueAmt) {
            $payAmt = $dueAmt;
        } elseif ($requestedAmt < 100 && $dueAmt >= 100) {
            $_SESSION['student_flash_err'] = 'Minimum partial payment amount is ₹100.';
            $conn->close();
            header('Location: dashboard');
            exit;
        } else {
            $payAmt = round($requestedAmt, 2);
        }
        $payInit = studentCreateFeePaymentOrder($conn, $student, $monthNo, $payAmt);
        if (!$payInit['ok']) {
            $_SESSION['student_flash_err'] = $payInit['message'];
            $conn->close();
            header('Location: dashboard');
            exit;
        }
        $conn->close();
        if (!empty($payInit['payment_link_url'])) {
            header('Location: ' . $payInit['payment_link_url']);
            exit;
        }
        if (!empty($payInit['checkout']['action'])) {
            $actionUrl = (string) $payInit['checkout']['action'];
            $fields    = (array) ($payInit['checkout']['fields'] ?? []);
            echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Redirecting to PayU...</title></head><body style="font-family:sans-serif;display:grid;place-items:center;min-height:100vh;background:#F0F0DC;color:#032A42;">';
            echo '<p>Redirecting to PayU secure checkout...</p><form id="payuFeeForm" method="POST" action="' . h($actionUrl) . '">';
            foreach ($fields as $k => $v) {
                echo '<input type="hidden" name="' . h((string) $k) . '" value="' . h((string) $v) . '">';
            }
            echo '</form><script>document.getElementById("payuFeeForm").submit();</script></body></html>';
            exit;
        }
        header('Location: dashboard');
        exit;
    }

    if ($action === 'request_upgrade' && !$isPro) {
        $currentUp = (string) ($proProfile['upgrade_status'] ?? 'none');
        if ($currentUp === 'none' || $currentUp === 'rejected') {
            $upd = $conn->prepare(
                "UPDATE student_pro_profiles
                 SET upgrade_status = 'requested', upgrade_requested_at = NOW(), upgrade_notes = NULL
                 WHERE enrollment_id = ?"
            );
            if ($upd) {
                $upd->bind_param('i', $enrollmentId);
                $upd->execute();
                $upd->close();
            }

            EnrollmentValidator::sendUpgradeRequestAdminEmail([
                'enrollment_code' => $student['enrollment_code'],
                'full_name'       => $student['full_name'],
                'email'           => $student['email'],
                'phone'           => $student['phone'],
                'course'          => $student['course'],
                'upgrade_diff'    => $bundle['upgrade_diff'],
            ]);

            $_SESSION['student_flash_ok'] = 'Upgrade request submitted! Our team will contact you to confirm the ₹' . number_format($bundle['upgrade_diff']) . '/month difference and unlock your ₹5,000 Pro Studio.';
        } else {
            $_SESSION['student_flash_ok'] = 'Your upgrade request is already recorded and pending review.';
        }
        $conn->close();
        header('Location: dashboard');
        exit;
    }

    if ($action === 'dismiss_nudge' && !$isPro) {
        $upd = $conn->prepare('UPDATE student_pro_profiles SET nudge_dismissed_at = NOW() WHERE enrollment_id = ?');
        if ($upd) {
            $upd->bind_param('i', $enrollmentId);
            $upd->execute();
            $upd->close();
        }
        $conn->close();
        header('Location: dashboard');
        exit;
    }

    if ($action === 'mark_notif_read') {
        $notifId = (int) ($_POST['notif_id'] ?? 0);
        if ($notifId > 0) {
            $upd = $conn->prepare('UPDATE student_notifications SET is_read = 1 WHERE id = ? AND enrollment_id = ?');
            if ($upd) {
                $upd->bind_param('ii', $notifId, $enrollmentId);
                $upd->execute();
                $upd->close();
            }
        }
        $conn->close();
        header('Location: dashboard');
        exit;
    }

    if ($action === 'save_career_links' && $isPro) {
        $linkedin = trim((string) ($_POST['linkedin_url'] ?? ''));
        if ($linkedin !== '' && !preg_match('#^https?://#i', $linkedin)) {
            $linkedin = 'https://' . $linkedin;
        }
        if ($linkedin !== '' && !filter_var($linkedin, FILTER_VALIDATE_URL)) {
            $_SESSION['student_flash_err'] = 'Please enter a valid LinkedIn profile URL.';
        } else {
            $curAts = (string) ($proProfile['ats_resume_status'] ?? 'not_submitted');
            $nextAts = ($linkedin !== '' && $curAts === 'not_submitted') ? 'in_review' : $curAts;
            $upd = $conn->prepare('UPDATE student_pro_profiles SET linkedin_url = ?, ats_resume_status = ? WHERE enrollment_id = ?');
            if ($upd) {
                $upd->bind_param('ssi', $linkedin, $nextAts, $enrollmentId);
                $upd->execute();
                $upd->close();
            }
            $_SESSION['student_flash_ok'] = 'Career profile saved! Your mentor will review your LinkedIn & ATS resume.';
        }
        $conn->close();
        header('Location: dashboard#career');
        exit;
    }

    if ($action === 'update_profile') {
        $newPhone   = studentNormalizePhone((string) ($_POST['phone'] ?? ''));
        $newLoc     = mb_substr(trim((string) ($_POST['Current_location'] ?? '')), 0, 80);
        $newCollege = mb_substr(trim((string) ($_POST['college'] ?? '')), 0, 120);
        $newStatus  = mb_substr(trim((string) ($_POST['current_status'] ?? '')), 0, 80);

        if (strlen($newPhone) !== 10) {
            $_SESSION['student_flash_err'] = 'Please enter a valid 10-digit mobile number.';
            $conn->close();
            header('Location: dashboard#profile');
            exit;
        }

        $upload = studentHandleAvatarUpload($_FILES['profile_photo'] ?? [], (string) ($student['enrollment_code'] ?? ''));
        if (!$upload['ok']) {
            $_SESSION['student_flash_err'] = (string) $upload['error'];
            $conn->close();
            header('Location: dashboard#profile');
            exit;
        }

        $prevSnap = [
            'profile_photo'    => (string) ($student['profile_photo'] ?? ''),
            'phone'            => (string) ($student['phone'] ?? ''),
            'Current_location' => (string) ($student['Current_location'] ?? ''),
            'college'          => (string) ($student['college'] ?? ''),
            'current_status'   => (string) ($student['current_status'] ?? ''),
        ];

        $reqChanges = [];
        if ($upload['path'] !== null) {
            $reqChanges['profile_photo'] = (string) $upload['path'];
        }
        if ($newPhone !== studentNormalizePhone($prevSnap['phone'])) {
            $reqChanges['phone'] = $newPhone;
        }
        if ($newLoc !== trim($prevSnap['Current_location'])) {
            $reqChanges['Current_location'] = $newLoc;
        }
        if ($newCollege !== trim($prevSnap['college'])) {
            $reqChanges['college'] = $newCollege;
        }
        if ($newStatus !== trim($prevSnap['current_status'])) {
            $reqChanges['current_status'] = $newStatus;
        }

        if ($reqChanges === []) {
            $_SESSION['student_flash_ok'] = 'No changes detected to submit.';
        } else {
            $conn->begin_transaction();
            try {
                $sup = $conn->prepare("UPDATE student_profile_requests SET status = 'rejected', admin_note = 'Superseded by newer request', reviewed_at = NOW() WHERE enrollment_id = ? AND status = 'pending'");
                $sup->bind_param('i', $enrollmentId);
                $sup->execute();
                $sup->close();

                $prevJson = json_encode($prevSnap, JSON_UNESCAPED_UNICODE);
                $reqJson  = json_encode($reqChanges, JSON_UNESCAPED_UNICODE);
                $ins = $conn->prepare('INSERT INTO student_profile_requests (enrollment_id, previous_data_json, requested_data_json) VALUES (?, ?, ?)');
                $ins->bind_param('iss', $enrollmentId, $prevJson, $reqJson);
                $ins->execute();
                $ins->close();
                $conn->commit();

                $_SESSION['student_flash_ok'] = 'Profile update submitted for Admin approval! Your current details stay active until approved.';
            } catch (Throwable $e) {
                $conn->rollback();
                $_SESSION['student_flash_err'] = 'Could not submit profile update. Please try again.';
            }
        }
        $conn->close();
        header('Location: dashboard#profile');
        exit;
    }
}

$cfg = require __DIR__ . '/config.php';
$activeBrand = loadBrandLogo($conn, $cfg);
$logoSrc = '../' . $activeBrand['logo_src'];
$mentors = array_slice(loadTeamMembers($conn, true), 0, 3);
$feePayments = studentFetchFeePayments($conn, $enrollmentId);
$conn->close();

$upgradeCollected = (($proProfile['upgrade_status'] ?? '') === 'approved') ? (float) ($proProfile['upgrade_fee_collected_inr'] ?? 0) : 0.0;
$schedule = $bundle['schedule'];
$notifications = $bundle['notifications'];
$profileRequests = $bundle['profile_requests'] ?? [];
$pendingProfileReq = null;
foreach ($profileRequests as $pr) {
    if (($pr['status'] ?? '') === 'pending') {
        $pendingProfileReq = $pr;
        break;
    }
}
$fieldLabels = studentProfileFieldLabels();
$unreadNotifs = array_values(array_filter($notifications, static fn($n): bool => (int) ($n['is_read'] ?? 0) === 0));
$monthlyFee = (int) $bundle['monthly_fee'];
$planFullFee = (float) $bundle['total_3m_fee'];
$totalPaid = (float) $schedule['total_paid'] + $upgradeCollected;
$remainingBalance = max(0.0, $planFullFee - $totalPaid);
$paidDate = !empty($student['paid_at']) ? date('d M Y, h:i A', strtotime((string) $student['paid_at'])) : 'Confirmed';
$forcePwChange = !empty($_SESSION['student_force_pw_change']) || empty($student['portal_password']);
$receiptUrl = '../payment/receipt?txnid=' . urlencode((string) $student['txnid']);
$courseGuideExists = is_file(__DIR__ . '/WeNext-Course-Guide.pdf');

// Ethical nudge cooldown (7 days)
$showNudge = false;
$upgradeStatus = (string) ($proProfile['upgrade_status'] ?? 'none');
if (!$isPro && $upgradeStatus === 'none') {
    $dismissedAt = !empty($proProfile['nudge_dismissed_at']) ? strtotime((string) $proProfile['nudge_dismissed_at']) : 0;
    if ($dismissedAt === 0 || (time() - $dismissedAt) > (7 * 86400)) {
        $showNudge = true;
    }
}

// Batch Session Ring
$feePaidPct = $planFullFee > 0 ? min(100, (int) round(($totalPaid / $planFullFee) * 100)) : 0;
$ringRadius = 33;
$ringCirc = round(2 * M_PI * $ringRadius, 2);
$ringPct = (int) ($schedule['batch_progress_pct'] ?? 0);
$ringOffset = round($ringCirc * (1 - ($ringPct / 100)), 2);

// Initials for avatar
$nameParts = preg_split('/\s+/', trim((string) ($student['full_name'] ?? 'S')));
$initials = strtoupper(substr($nameParts[0] ?? 'S', 0, 1) . substr($nameParts[1] ?? '', 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $isPro ? 'Pro Studio' : 'Student Portal' ?> &mdash; <?= h($student['enrollment_code']) ?> | WeNext</title>
  <link rel="icon" type="image/webp" href="../assets/image/favicon.webp">
  <link rel="stylesheet" href="../assets/css/theme.css?v=<?= @filemtime(__DIR__ . '/assets/css/theme.css') ?: 1 ?>">
  <link rel="stylesheet" href="../assets/css/student-portal.css?v=<?= @filemtime(__DIR__ . '/assets/css/student-portal.css') ?: 1 ?>">
</head>
<body class="wn-student-body <?= $isPro ? 'theme-pro' : 'theme-basic' ?>">
  <div class="wn-side-backdrop" id="sideBackdrop" hidden></div>

  <div class="wn-app-outer">
    <div class="wn-app-frame">
      <!-- Left Vertical Sidebar -->
      <aside class="wn-sidebar" id="portalSidebar" aria-label="Portal navigation">
        <div>
          <a class="wn-side-brand" href="../home" title="WeNext Home">
            <img src="<?= h($logoSrc) ?>" alt="WeNext">
          </a>

          <nav class="wn-side-nav">
            <button type="button" class="wn-side-link is-active" data-view-target="dashboard">
              <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
              <span>Dashboard</span>
            </button>
            <button type="button" class="wn-side-link" data-view-target="schedule">
              <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
              <span>Fee Schedule</span>
            </button>
            <button type="button" class="wn-side-link" data-view-target="receipt">
              <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
              <span>Payment &amp; Receipt</span>
            </button>
            <button type="button" class="wn-side-link" data-view-target="curriculum">
              <svg viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
              <span>Curriculum</span>
            </button>

            <?php if ($isPro): ?>
              <button type="button" class="wn-side-link" data-view-target="tools">
                <svg viewBox="0 0 24 24"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
                <span>Pro Tools &amp; Creds</span>
              </button>
              <button type="button" class="wn-side-link" data-view-target="career">
                <svg viewBox="0 0 24 24"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
                <span>LinkedIn &amp; ATS</span>
              </button>
            <?php else: ?>
              <button type="button" class="wn-side-link" id="sideUpgradeBtn">
                <svg viewBox="0 0 24 24"><path d="M12 19V5M5 12l7-7 7 7"/></svg>
                <span>Upgrade to Pro</span>
              </button>
            <?php endif; ?>
            <button type="button" class="wn-side-link" data-view-target="profile">
              <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
              <span>My Profile</span>
            </button>
          </nav>
        </div>

        <div class="wn-side-foot">
          <a class="wn-side-link" href="logout">
            <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
            <span>Sign Out</span>
          </a>
        </div>
      </aside>

      <!-- Main Content Column -->
      <main class="wn-main-col">
        <!-- Top Header Bar -->
        <header class="wn-header-bar wn-stage" style="--stage:0">
          <div class="wn-header-left">
            <button type="button" class="wn-mobile-menu-btn" id="mobileMenuBtn" aria-label="Open menu" aria-controls="portalSidebar" aria-expanded="false">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12h18M3 6h18M3 18h18"/></svg>
            </button>
            <div class="wn-search-box">
              <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
              <input type="search" id="portalQuickSearch" placeholder="Search portal" aria-label="Filter curriculum, notices, or schedule">
            </div>
            <button type="button" class="wn-copy-chip wn-pulse-btn" data-copy-text="<?= h($student['enrollment_code']) ?>" title="Copy Student ID">
              <span><?= h($student['enrollment_code']) ?></span>
            </button>
          </div>

          <div class="wn-header-right">
            <div class="wn-user-chip">
              <div class="wn-avatar">
                <?php if (!empty($student['profile_photo'])): ?>
                  <img src="../<?= h($student['profile_photo']) ?>" alt="<?= h($student['full_name']) ?>">
                <?php else: ?>
                  <?= h($initials) ?>
                <?php endif; ?>
              </div>
              <div class="wn-user-meta">
                <strong><?= h($student['full_name']) ?></strong>
                <span><?= $isPro ? 'Pro Studio · ₹' . number_format($monthlyFee) . '/mo' : 'Foundation · ₹' . number_format($monthlyFee) . '/mo' ?></span>
              </div>
            </div>
            <a class="wn-bell-btn" href="#dailyNoticeCard" title="Notices &amp; Reminders">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
              <?php if (count($unreadNotifs) > 0 || $schedule['overdue_count'] > 0): ?>
                <span class="wn-bell-dot"></span>
              <?php endif; ?>
            </a>
          </div>
        </header>

        <?php if ($flashSuccess !== ''): ?>
          <div class="wn-alert wn-alert-success" role="status"><?= h($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
          <div class="wn-alert wn-alert-error" role="alert"><?= h($flashError) ?></div>
        <?php endif; ?>

        <!-- Welcome Hero Banner -->
        <section class="wn-hero wn-stage" style="--stage:1" data-view-panel="dashboard">
          <div class="wn-hero-grid-bg" aria-hidden="true"></div>
          <div class="wn-hero-copy">
            <span class="wn-hero-date"><?= date('d F, Y') ?> &middot; <?= h($schedule['elapsed_label']) ?></span>
            <h1>Welcome back, <?= h($student['full_name']) ?>!</h1>
            <p class="wn-hero-sub">
              <?= h($student['course'] ?: 'Program') ?> &middot; Always stay updated with your fee schedule, receipt, and <?= $isPro ? 'Pro Studio tools' : 'curriculum' ?>.
            </p>
            <div class="wn-hero-actions">
              <a class="wn-btn <?= $isPro ? 'wn-btn-gold' : 'wn-btn-primary' ?> wn-pulse-btn" href="<?= h($receiptUrl) ?>" target="_blank" rel="noopener">
                <svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
                Download PDF Receipt
              </a>
              <?php if ($forcePwChange): ?>
    <div class="wn-modal-backdrop" id="firstLoginPwModal" style="z-index:9999;">
      <div class="wn-modal" role="dialog" aria-modal="true" aria-labelledby="firstPwTitle" style="max-width:440px;">
        <span class="wn-eyebrow">First-Time Sign In</span>
        <h2 id="firstPwTitle" style="margin:4px 0 8px;">Set Your New Password</h2>
        <p class="wn-sub" style="margin-bottom:14px;">
          You signed in using your Enrollment ID (<strong><?= h($student['enrollment_code']) ?></strong>). Please create a personal password to secure your Student Portal.
        </p>
        <?php if ($flashError !== ''): ?>
          <div class="wn-alert wn-alert-err" style="margin-bottom:12px;"><?= h($flashError) ?></div>
        <?php endif; ?>
        <form method="post" style="display:grid;gap:12px;">
          <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
          <input type="hidden" name="action" value="set_portal_password">
          <div>
            <label for="first_new_pw" style="display:block;font-size:12.5px;font-weight:700;margin-bottom:4px;">New Password (min 6 characters)</label>
            <input class="wn-input" id="first_new_pw" name="new_password" type="password" minlength="6" required autocomplete="new-password" placeholder="Choose a strong password">
          </div>
          <div>
            <label for="first_confirm_pw" style="display:block;font-size:12.5px;font-weight:700;margin-bottom:4px;">Confirm Password</label>
            <input class="wn-input" id="first_confirm_pw" name="confirm_password" type="password" minlength="6" required autocomplete="new-password" placeholder="Re-enter password">
          </div>
          <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:4px;">
            <a href="logout" class="wn-btn wn-btn-outline">Sign Out</a>
            <button type="submit" class="wn-btn wn-btn-primary wn-pulse-btn">Save &amp; Continue</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <?php if (!$isPro): ?>
                <?php if ($upgradeStatus === 'requested'): ?>
                  <span class="wn-pill wn-pill-pending">Upgrade Requested &middot; Pending Approval</span>
                <?php else: ?>
                  <button type="button" class="wn-btn wn-btn-gold wn-pulse-btn" id="openUpgradeModalBtn">
                    Upgrade to ₹<?= number_format($bundle['fee_pro']) ?>/mo Pro
                  </button>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </div>

          <div class="wn-hero-visual">
            <div class="wn-hero-summary">
              <div class="wn-hero-summary-row"><span>Student ID</span><strong><?= h($student['enrollment_code']) ?></strong></div>
              <div class="wn-hero-summary-row"><span>Plan</span><strong>&#8377;<?= number_format($monthlyFee) ?>/mo</strong></div>
              <div class="wn-hero-summary-row"><span>Status</span><strong>Seat Locked</strong></div>
            </div>
            <div class="wn-ring-wrap" aria-hidden="true">
              <svg viewBox="0 0 82 82">
                <circle class="wn-ring-track" cx="41" cy="41" r="<?= $ringRadius ?>"/>
                <circle class="wn-ring-fill" cx="41" cy="41" r="<?= $ringRadius ?>"
                        stroke-dasharray="<?= $ringCirc ?>"
                        stroke-dashoffset="<?= $ringCirc ?>"
                        data-target-offset="<?= $ringOffset ?>"/>
              </svg>
              <span class="wn-ring-label"><?= h($schedule['batch_badge']) ?></span>
            </div>
          </div>
        </section>

        <?php if ($showNudge): ?>
          <aside class="wn-nudge wn-stage" style="--stage:2" data-view-panel="dashboard">
            <div>
              <strong style="display:block;font-size:14px;">Unlock Pro Production, Tool Credentials &amp; ATS Resume Review</strong>
              <span style="font-size:12.5px;color:var(--wn-muted);">Upgrade anytime by paying only the ₹<?= number_format($bundle['upgrade_diff']) ?>/month difference.</span>
            </div>
            <div class="wn-nudge-actions">
              <button type="button" class="wn-btn wn-btn-primary wn-pulse-btn" id="nudgeCompareBtn" style="padding:8px 14px;font-size:12.5px;">Compare Plans</button>
              <form method="post" style="margin:0;">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="dismiss_nudge">
                <button type="submit" class="wn-btn wn-btn-ghost" style="font-size:12.5px;">Dismiss</button>
              </form>
            </div>
          </aside>
        <?php endif; ?>

        <!-- 2-Column Body Grid (Main Left + Right Rail) -->
        <div class="wn-body-split">
          <div class="wn-left-stack">

            <!-- VIEW 1: Dashboard Overview (Matches Reference Finance + Courses) -->
            <div class="wn-view-panel wn-stage" style="--stage:2" data-view-panel="dashboard">
              <div>
                <div class="wn-section-head">
                  <h2>Finance (3-Month Program)</h2>
                  <button type="button" class="wn-see-all" data-view-target="schedule">View schedule &rarr;</button>
                </div>
                <div class="wn-finance-grid">
                  <div class="wn-fin-card">
                    <div class="wn-fin-top">
                      <div class="wn-fin-icon">
                        <svg viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
                      </div>
                      <span class="wn-pill wn-pill-basic">3 Months</span>
                    </div>
                    <div class="wn-fin-val">&#8377;<span data-countup="<?= (int) round($planFullFee) ?>">0</span></div>
                    <div class="wn-fin-label">Total Payable</div>
                    <div class="wn-fin-sub">&#8377;<?= number_format($monthlyFee) ?>/mo &times; 3</div>
                  </div>
                  <div class="wn-fin-card is-featured">
                    <div class="wn-fin-top">
                      <div class="wn-fin-icon">
                        <svg viewBox="0 0 24 24"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                      </div>
                      <span class="wn-pill wn-pill-paid"><?= $feePaidPct ?>%</span>
                    </div>
                    <div class="wn-fin-val">&#8377;<span data-countup="<?= (int) round($totalPaid) ?>">0</span></div>
                    <div class="wn-fin-label">Total Paid</div>
                    <div class="wn-mini-bar"><span style="width:<?= $feePaidPct ?>%"></span></div>
                  </div>
                  <div class="wn-fin-card">
                    <div class="wn-fin-top">
                      <div class="wn-fin-icon">
                        <svg viewBox="0 0 24 24"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
                      </div>
                      <span class="wn-pill <?= $schedule['due_now_amount'] > 0 ? 'wn-pill-pending' : 'wn-pill-paid' ?>"><?= $schedule['due_now_amount'] > 0 ? 'Due' : 'Clear' ?></span>
                    </div>
                    <div class="wn-fin-val">&#8377;<span data-countup="<?= (int) round($schedule['due_now_amount']) ?>">0</span></div>
                    <div class="wn-fin-label">Due Before Class</div>
                    <div class="wn-fin-sub">Rem: &#8377;<?= number_format($remainingBalance) ?></div>
                  </div>
                  <div class="wn-fin-card">
                    <div class="wn-fin-top">
                      <div class="wn-fin-icon">
                        <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                      </div>
                      <span class="wn-pill wn-pill-basic">Batch</span>
                    </div>
                    <div class="wn-fin-val"><?= h($schedule['batch_badge']) ?></div>
                    <div class="wn-fin-label">Session Status</div>
                    <div class="wn-fin-sub"><?= h($schedule['batch_start_fmt']) ?></div>
                  </div>
                </div>
              </div>

              <div>
                <div class="wn-section-head">
                  <h2>Enrolled Program &amp; Workspace</h2>
                  <button type="button" class="wn-see-all" data-view-target="curriculum">See all</button>
                </div>
                <div class="wn-course-cards">
                  <div class="wn-course-tile wn-searchable">
                    <div>
                      <h3><?= h($student['course'] ?: 'Training Track') ?></h3>
                      <p><?= h($courseMeta['duration'] ?? '3 Months') ?> &middot; <?= $isPro ? 'Pro Studio' : 'Foundation' ?></p>
                      <button type="button" class="wn-btn wn-btn-primary wn-pulse-btn" data-view-target="curriculum" style="padding:7px 16px;font-size:12px;">View</button>
                    </div>
                    <svg class="wn-tile-svg" viewBox="0 0 72 72" fill="none" aria-hidden="true">
                      <rect x="10" y="14" width="52" height="36" rx="7" fill="#FFFFFF" stroke="#032A42" stroke-width="2.5"/>
                      <rect x="16" y="20" width="40" height="24" rx="4" fill="#D1E2F3"/>
                      <path d="M22 28h16M22 34h26" stroke="#032A42" stroke-width="2.5" stroke-linecap="round"/>
                      <path d="M6 52h60l-3 6H9l-3-6z" fill="#032A42"/>
                      <rect x="29" y="54" width="14" height="2.5" rx="1.2" fill="#F0D8B6"/>
                    </svg>
                  </div>
                  <div class="wn-course-tile wn-searchable">
                    <div>
                      <h3><?= $isPro ? 'Pro Tools &amp; Credentials' : '3-Month Fee Schedule' ?></h3>
                      <p><?= $isPro ? (($proProfile['pro_tools_status'] ?? 'pending') === 'active' ? 'Tools Active' : 'Pending Setup') : 'Monthly due dates &amp; status' ?></p>
                      <button type="button" class="wn-btn wn-btn-primary wn-pulse-btn" data-view-target="<?= $isPro ? 'tools' : 'schedule' ?>" style="padding:7px 16px;font-size:12px;">View</button>
                    </div>
                    <svg class="wn-tile-svg" viewBox="0 0 72 72" fill="none" aria-hidden="true">
                      <circle cx="36" cy="36" r="28" fill="#F0D8B6" opacity="0.55"/>
                      <rect x="16" y="18" width="40" height="36" rx="8" fill="#FFFFFF" stroke="#032A42" stroke-width="2.5"/>
                      <path d="M16 29h40" stroke="#032A42" stroke-width="2.5"/>
                      <path d="M26 14v8M46 14v8" stroke="#B3926F" stroke-width="3" stroke-linecap="round"/>
                      <rect x="24" y="36" width="10" height="8" rx="2" fill="#D1E2F3"/>
                      <rect x="38" y="36" width="10" height="8" rx="2" fill="#032A42"/>
                    </svg>
                  </div>
                </div>
              </div>

              <!-- 3-Month Fee Schedule Summary on Dashboard -->
              <article class="wn-card wn-fee-schedule">
                <div class="wn-card-head">
                  <h2>3-Month Fee Schedule (&#8377;<?= number_format($monthlyFee) ?>/mo)</h2>
                  <button type="button" class="wn-see-all" data-view-target="schedule">Full breakdown &rarr;</button>
                </div>
                <div class="wn-schedule-grid">
                  <?php foreach ($schedule['months'] as $m):
                    $st = $m['status'];
                    $cardCls = $st === 'paid' ? 'is-paid' : ($st === 'overdue' ? 'is-overdue' : '');
                    $badgeCls = $st === 'paid' ? 'wn-pill-paid' : ($st === 'overdue' ? 'wn-pill-pending' : 'wn-pill-basic');
                    $badgeTxt = $st === 'paid' ? 'Paid' : ($st === 'overdue' ? 'Overdue' : ($st === 'due' ? 'Due Before Class' : 'Upcoming'));
                  ?>
                    <div class="wn-month-card wn-searchable <?= $cardCls ?>">
                      <div class="wn-month-top">
                        <strong><?= h($m['label']) ?></strong>
                        <span class="wn-pill <?= $badgeCls ?>"><?= h($badgeTxt) ?></span>
                      </div>
                      <div style="font-size:12px;color:var(--wn-muted);">Due: <strong><?= h($m['due_date_fmt']) ?></strong></div>
                      <div class="wn-month-balance">Balance: <strong>&#8377;<?= number_format($m['remaining'], 0) ?></strong></div>
                      <?php if ($m['remaining'] > 0.01): ?>
                        <form method="POST" action="dashboard" style="margin-top:10px;">
                          <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                          <input type="hidden" name="action" value="pay_month_fee">
                          <input type="hidden" name="month_no" value="<?= (int) $m['month_no'] ?>">
                          <button type="submit" class="wn-btn <?= $isPro ? 'wn-btn-gold' : 'wn-btn-primary' ?>" style="width:100%;padding:7px 12px;font-size:12px;">Pay &#8377;<?= number_format($m['remaining'], 0) ?> Now</button>
                        </form>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
              </article>

              <!-- Batch & Studio Details -->
              <article class="wn-card">
                <div class="wn-card-head">
                  <h2>Batch &amp; Studio Details</h2>
                  <button type="button" class="wn-see-all" data-view-target="profile">Edit contact &rarr;</button>
                </div>
                <div class="wn-kv-grid">
                  <div class="wn-kv"><small>Batch Start Date</small><strong><?= h($schedule['batch_start_fmt']) ?></strong></div>
                  <div class="wn-kv"><small>Session Status</small><strong><?= h($schedule['elapsed_label']) ?></strong></div>
                  <div class="wn-kv"><small>Batch Timing</small><strong><?= h(!empty($courseMeta['batch_timing']) ? $courseMeta['batch_timing'] : 'Offline · Hazratganj Studio') ?></strong></div>
                  <div class="wn-kv"><small>Registered Phone</small><strong><?= h($student['phone']) ?></strong></div>
                </div>
              </article>

              <?php if ($forcePwChange): ?>
    <div class="wn-modal-backdrop" id="firstLoginPwModal" style="z-index:9999;">
      <div class="wn-modal" role="dialog" aria-modal="true" aria-labelledby="firstPwTitle" style="max-width:440px;">
        <span class="wn-eyebrow">First-Time Sign In</span>
        <h2 id="firstPwTitle" style="margin:4px 0 8px;">Set Your New Password</h2>
        <p class="wn-sub" style="margin-bottom:14px;">
          You signed in using your Enrollment ID (<strong><?= h($student['enrollment_code']) ?></strong>). Please create a personal password to secure your Student Portal.
        </p>
        <?php if ($flashError !== ''): ?>
          <div class="wn-alert wn-alert-err" style="margin-bottom:12px;"><?= h($flashError) ?></div>
        <?php endif; ?>
        <form method="post" style="display:grid;gap:12px;">
          <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
          <input type="hidden" name="action" value="set_portal_password">
          <div>
            <label for="first_new_pw" style="display:block;font-size:12.5px;font-weight:700;margin-bottom:4px;">New Password (min 6 characters)</label>
            <input class="wn-input" id="first_new_pw" name="new_password" type="password" minlength="6" required autocomplete="new-password" placeholder="Choose a strong password">
          </div>
          <div>
            <label for="first_confirm_pw" style="display:block;font-size:12.5px;font-weight:700;margin-bottom:4px;">Confirm Password</label>
            <input class="wn-input" id="first_confirm_pw" name="confirm_password" type="password" minlength="6" required autocomplete="new-password" placeholder="Re-enter password">
          </div>
          <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:4px;">
            <a href="logout" class="wn-btn wn-btn-outline">Sign Out</a>
            <button type="submit" class="wn-btn wn-btn-primary wn-pulse-btn">Save &amp; Continue</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <?php if (!$isPro): ?>
                <article class="wn-card">
                  <div class="wn-card-head">
                    <h2>Included in ₹<?= number_format($bundle['fee_pro']) ?>/mo Pro Studio</h2>
                    <button type="button" class="wn-btn wn-btn-gold wn-pulse-btn" id="openUpgradeCardBtn" style="padding:7px 14px;font-size:12px;">Compare Plans</button>
                  </div>
                  <div class="wn-locked-grid">
                    <div class="wn-locked-card wn-searchable">
                      <span class="wn-locked-tag">Locked &middot; Pro</span>
                      <h3>Pro Tool Credentials</h3>
                      <p>Company-provided Canva/Adobe/Filmora Pro or staging access managed in your portal.</p>
                    </div>
                    <div class="wn-locked-card wn-searchable">
                      <span class="wn-locked-tag">Locked &middot; Pro</span>
                      <h3>Live Production &amp; System Design</h3>
                      <p>End-to-end production builds and automated workflows tailored to your track.</p>
                    </div>
                    <div class="wn-locked-card wn-searchable">
                      <span class="wn-locked-tag">Locked &middot; Pro</span>
                      <h3>LinkedIn &amp; ATS Resume</h3>
                      <p>Direct mentor review, status tracking, and feedback inside your workspace.</p>
                    </div>
                  </div>
                </article>
              <?php endif; ?>
            </div>

            <!-- VIEW 2: 3-Month Fee Schedule -->
            <div class="wn-view-panel" data-view-panel="schedule" hidden>
              <article class="wn-card wn-fee-schedule">
                <div class="wn-card-head">
                  <h2>3-Month Fee Schedule (&#8377;<?= number_format($monthlyFee) ?>/month)</h2>
                  <span class="wn-pill wn-pill-basic">Payable at month start before classes</span>
                </div>
                <div class="wn-schedule-grid">
                  <?php foreach ($schedule['months'] as $m):
                    $st = $m['status'];
                    $cardCls = $st === 'paid' ? 'is-paid' : ($st === 'overdue' ? 'is-overdue' : '');
                    $badgeCls = $st === 'paid' ? 'wn-pill-paid' : ($st === 'overdue' ? 'wn-pill-pending' : 'wn-pill-basic');
                    $badgeTxt = $st === 'paid' ? 'Paid' : ($st === 'overdue' ? 'Overdue' : ($st === 'due' ? 'Due Before Class' : 'Upcoming'));
                  ?>
                    <div class="wn-month-card wn-searchable <?= $cardCls ?>">
                      <div class="wn-month-top">
                        <strong><?= h($m['label']) ?></strong>
                        <span class="wn-pill <?= $badgeCls ?>"><?= h($badgeTxt) ?></span>
                      </div>
                      <div style="font-size:12px;color:var(--wn-muted);">Due Date: <strong><?= h($m['due_date_fmt']) ?></strong></div>
                      <div style="font-size:12.5px;margin-top:6px;">Monthly Fee: <strong>&#8377;<?= number_format($m['monthly_fee'], 0) ?></strong></div>
                      <?php if ($m['seat_credit'] > 0): ?>
                        <div style="font-size:11.5px;color:#166534;">Seat-Lock Credited: -&#8377;<?= number_format($m['seat_credit'], 0) ?></div>
                      <?php endif; ?>
                      <div class="wn-month-balance">Balance Due: <strong>&#8377;<?= number_format($m['remaining'], 0) ?></strong></div>
                      <?php if ($m['remaining'] > 0.01): ?>
                        <form method="POST" action="dashboard" class="wn-month-payment">
                          <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                          <input type="hidden" name="action" value="pay_month_fee">
                          <input type="hidden" name="month_no" value="<?= (int) $m['month_no'] ?>">
                          <input type="number" name="pay_amount" value="<?= h((string) round($m['remaining'], 0)) ?>" min="<?= $m['remaining'] >= 100 ? '100' : '1' ?>" max="<?= h((string) round($m['remaining'], 2)) ?>" step="1" aria-label="Amount to pay for <?= h($m['label']) ?>">
                          <button type="submit" class="wn-btn <?= $isPro ? 'wn-btn-gold' : 'wn-btn-primary' ?>">Pay Now</button>
                        </form>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
                <div class="wn-fee-meter">
                  <div class="wn-fee-meter-head">
                    <span>3-Month Fee Credited</span>
                    <span><?= $feePaidPct ?>% (&#8377;<?= number_format($totalPaid, 0) ?> / &#8377;<?= number_format($planFullFee, 0) ?>)</span>
                  </div>
                  <div class="wn-fee-track">
                    <div class="wn-fee-fill" data-target-width="<?= $feePaidPct ?>%"></div>
                  </div>
                </div>
              </article>
            </div>

            <!-- VIEW 3: Payment & Receipt -->
            <div class="wn-view-panel" data-view-panel="receipt" hidden>
              <article class="wn-card">
                <div class="wn-card-head">
                  <h2>Seat-Lock Receipt Details</h2>
                  <a class="wn-btn wn-btn-primary wn-pulse-btn" href="<?= h($receiptUrl) ?>" target="_blank" rel="noopener" style="padding:7px 14px;font-size:12px;">Download PDF</a>
                </div>
                <div class="wn-kv-grid">
                  <div class="wn-kv"><small>Student ID</small><strong><?= h($student['enrollment_code']) ?></strong></div>
                  <div class="wn-kv"><small>Order Reference</small><strong><?= h($student['txnid']) ?></strong></div>
                  <div class="wn-kv"><small>Gateway Reference</small><strong><?= h($student['payu_mihpayid'] ?: 'Verified') ?></strong></div>
                  <div class="wn-kv"><small>Confirmed On</small><strong><?= h($paidDate) ?></strong></div>
                  <div class="wn-kv"><small>Email</small><strong><?= h($student['email']) ?></strong></div>
                  <div class="wn-kv"><small>Phone</small><strong><?= h($student['phone']) ?></strong></div>
                </div>
              </article>

              <article class="wn-card">
                <div class="wn-card-head">
                  <h2>Monthly &amp; Advance Fee Receipts</h2>
                  <span class="wn-pill wn-pill-basic"><?= count($feePayments) ?> record<?= count($feePayments) === 1 ? '' : 's' ?></span>
                </div>
                <?php if ($feePayments === []): ?>
                  <p style="margin:0;color:var(--wn-muted);font-size:13.5px;">No monthly or advance fee payments recorded yet. You can pay any installment from the <strong>Fee Schedule</strong> tab.</p>
                <?php else: ?>
                  <div style="display:grid;gap:10px;">
                    <?php foreach ($feePayments as $fp):
                      $fpStatus = (string) ($fp['status'] ?? 'created');
                      $fpPaidAt = !empty($fp['paid_at']) ? date('d M Y, h:i A', strtotime((string) $fp['paid_at'])) : date('d M Y, h:i A', strtotime((string) $fp['created_at']));
                    ?>
                      <div class="wn-payment-record">
                        <div>
                          <strong>Month <?= (int) $fp['month_no'] ?> Fee &mdash; &#8377;<?= h(number_format((float) $fp['amount_inr'], 2)) ?></strong>
                          <div style="font-size:12px;color:var(--wn-muted);margin-top:2px;">
                            Order: <code><?= h($fp['txnid']) ?></code> &middot; <?= h($fpPaidAt) ?> &middot; Status: <strong><?= h(strtoupper($fpStatus)) ?></strong>
                          </div>
                        </div>
                        <?php if ($fpStatus === 'paid'): ?>
                          <a class="wn-btn wn-btn-primary" href="../payment/receipt?txnid=<?= urlencode((string) $fp['txnid']) ?>" target="_blank" rel="noopener" style="padding:7px 14px;font-size:12px;">Print / PDF Receipt</a>
                        <?php endif; ?>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </article>
            </div>

            <!-- VIEW 4: Curriculum -->
            <div class="wn-view-panel" data-view-panel="curriculum" hidden>
              <article class="wn-card">
                <div class="wn-card-head">
                  <h2><?= $isPro ? 'Pro Studio Curriculum' : 'Foundation Curriculum' ?></h2>
                  <span class="wn-pill wn-pill-basic"><?= h($courseMeta['duration'] ?? '3 Months') ?></span>
                </div>
                <ul class="wn-list">
                  <?php foreach (($isPro ? $bundle['pro_bullets'] : $bundle['basic_bullets']) as $item): ?>
                    <li class="wn-searchable">
                      <svg viewBox="0 0 24 24"><path d="M20 6L9 17l-5-5"/></svg>
                      <span><?= h($item) ?></span>
                    </li>
                  <?php endforeach; ?>
                </ul>
                <div class="wn-curriculum-actions">
                  <?php if ($courseGuideExists): ?>
                    <a class="wn-btn wn-btn-outline" href="../WeNext-Course-Guide.pdf" target="_blank" rel="noopener">Course Guide PDF</a>
                  <?php endif; ?>
                  <a class="wn-btn wn-btn-outline" href="mailto:<?= h($cfg['contact']['email'] ?? 'training@weknowtech.in') ?>">Email Support</a>
                </div>
              </article>
            </div>

            <?php if ($isPro): ?>
              <!-- VIEW 5: Pro Tools & Credentials -->
              <div class="wn-view-panel" data-view-panel="tools" hidden>
                <article class="wn-card wn-card-pro-accent">
                  <div class="wn-card-head">
                    <h2>Pro Tool &amp; Studio Credentials</h2>
                    <span class="wn-pill <?= ($proProfile['pro_tools_status'] ?? 'pending') === 'active' ? 'wn-pill-paid' : 'wn-pill-pending' ?>">
                      <?= ($proProfile['pro_tools_status'] ?? 'pending') === 'active' ? 'Active' : 'Pending Setup' ?>
                    </span>
                  </div>
                  <p class="wn-sub">
                    <?= !empty($proProfile['pro_tools_notes']) ? h($proProfile['pro_tools_notes']) : 'Your mentor will activate your Pro tool licenses / deployment access during batch onboarding.' ?>
                  </p>
                  <?php $hasCreds = !empty($proProfile['pro_tool_name']) || !empty($proProfile['pro_tool_login_url']) || !empty($proProfile['pro_tool_username']) || !empty($proProfile['pro_tool_secret']); ?>
                  <?php if ($hasCreds): ?>
                    <div class="wn-kv-grid">
                      <?php if (!empty($proProfile['pro_tool_name'])): ?>
                        <div class="wn-kv"><small>Platform / Tool</small><strong><?= h($proProfile['pro_tool_name']) ?></strong></div>
                      <?php endif; ?>
                      <?php if (!empty($proProfile['pro_tool_login_url'])): ?>
                        <div class="wn-kv"><small>Portal URL</small><strong><a href="<?= h($proProfile['pro_tool_login_url']) ?>" target="_blank" rel="noopener" style="text-decoration:underline;">Open Portal &rarr;</a></strong></div>
                      <?php endif; ?>
                      <?php if (!empty($proProfile['pro_tool_username'])): ?>
                        <div class="wn-kv wn-credential">
                          <small>Username / Login Email</small>
                          <strong><?= h($proProfile['pro_tool_username']) ?></strong>
                          <div class="wn-credential-actions">
                            <button type="button" class="wn-copy-chip wn-pulse-btn" data-copy-text="<?= h($proProfile['pro_tool_username']) ?>"><span>Copy</span></button>
                          </div>
                        </div>
                      <?php endif; ?>
                      <?php if (!empty($proProfile['pro_tool_secret'])): ?>
                        <div class="wn-kv wn-credential">
                          <small>Password / Access Key</small>
                          <strong id="proSecretVal" data-secret="<?= h($proProfile['pro_tool_secret']) ?>">&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</strong>
                          <div class="wn-credential-actions">
                            <button type="button" class="wn-copy-chip" id="toggleSecretBtn"><span>Show</span></button>
                            <button type="button" class="wn-copy-chip wn-pulse-btn" data-copy-text="<?= h($proProfile['pro_tool_secret']) ?>"><span>Copy</span></button>
                          </div>
                        </div>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </article>
              </div>

              <!-- VIEW 7: LinkedIn & ATS Resume -->
              <div class="wn-view-panel" data-view-panel="career" hidden>
                <article class="wn-card wn-card-pro-accent">
                  <div class="wn-card-head">
                    <h2>LinkedIn &amp; ATS Resume Review</h2>
                    <?php
                      $ats = (string) ($proProfile['ats_resume_status'] ?? 'not_submitted');
                      $atsLabel = $ats === 'approved' ? 'Approved' : ($ats === 'in_review' ? 'In Review' : 'Not Submitted');
                      $atsClass = $ats === 'approved' ? 'wn-pill-paid' : ($ats === 'in_review' ? 'wn-pill-pending' : 'wn-pill-basic');
                    ?>
                    <span class="wn-pill <?= $atsClass ?>"><?= h($atsLabel) ?></span>
                  </div>
                  <form method="post" style="margin-bottom:18px;">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="save_career_links">
                    <div class="wn-field">
                      <label for="linkedin_url">Your LinkedIn Profile URL</label>
                      <input class="wn-input" id="linkedin_url" name="linkedin_url" type="url" placeholder="https://linkedin.com/in/name" value="<?= h($proProfile['linkedin_url'] ?? '') ?>">
                    </div>
                    <button type="submit" class="wn-btn wn-btn-primary wn-pulse-btn">Save &amp; Request Mentor Review</button>
                  </form>
                  <div style="padding-top:14px;border-top:1px solid #E2E8F0;">
                    <strong style="display:block;font-size:13.5px;margin-bottom:4px;">Mentor Feedback</strong>
                    <p class="wn-sub" style="margin:0;">
                      <?= !empty($proProfile['mentor_feedback']) ? nl2br(h($proProfile['mentor_feedback'])) : 'No mentor feedback posted yet.' ?>
                    </p>
                  </div>
                </article>
              </div>
            <?php endif; ?>

            <!-- VIEW 8: My Profile (Admin-Approved Updates & Photo Upload) -->
            <div class="wn-view-panel" data-view-panel="profile" hidden>
              <article class="wn-card">
                <div class="wn-card-head">
                  <h2>My Profile &amp; Photo</h2>
                  <span class="wn-pill <?= $pendingProfileReq ? 'wn-pill-pending' : 'wn-pill-basic' ?>">
                    <?= $pendingProfileReq ? 'Update Pending Admin Approval' : h($student['enrollment_code']) ?>
                  </span>
                </div>
                <p class="wn-sub">Any photo or contact update is sent to Admin for verification. Your current details remain active until approved.</p>

                <?php if ($pendingProfileReq): ?>
                  <div class="wn-alert wn-alert-info">
                    <strong>Pending Approval (<?= h(date('d M Y, h:i A', strtotime((string) $pendingProfileReq['created_at']))) ?>):</strong>
                    <ul style="margin:6px 0 0 18px;padding:0;font-size:12.5px;">
                      <?php foreach ($pendingProfileReq['requested'] as $k => $v): ?>
                        <li>
                          <strong><?= h($fieldLabels[$k] ?? $k) ?>:</strong>
                          <?= $k === 'profile_photo' ? 'New photo uploaded (awaiting review)' : h((string) $v) ?>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                  </div>
                <?php endif; ?>

                <form class="wn-profile-form" method="post" enctype="multipart/form-data">
                  <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                  <input type="hidden" name="action" value="update_profile">

                  <div class="wn-profile-photo-row">
                    <div class="wn-profile-avatar-lg" id="profileAvatarPreview">
                      <?php if (!empty($student['profile_photo'])): ?>
                        <img src="../<?= h($student['profile_photo']) ?>" alt="<?= h($student['full_name']) ?>">
                      <?php else: ?>
                        <?= h($initials) ?>
                      <?php endif; ?>
                    </div>
                    <label for="profile_photo_input">Profile Photo <span>JPG, PNG, WEBP &middot; Max 2 MB</span></label>
                    <input class="wn-input" id="profile_photo_input" name="profile_photo" type="file" accept="image/jpeg,image/png,image/webp">
                  </div>

                  <div class="wn-kv-grid">
                    <div class="wn-kv"><small>Full Name (Admissions)</small><strong><?= h($student['full_name']) ?></strong></div>
                    <div class="wn-kv"><small>Email (Admissions)</small><strong><?= h($student['email']) ?></strong></div>
                  </div>

                  <div class="wn-kv-grid">
                    <div class="wn-field">
                      <label for="prof_phone">Mobile Number (10 digits)</label>
                      <input class="wn-input" id="prof_phone" name="phone" type="tel" required maxlength="15" value="<?= h($student['phone']) ?>">
                    </div>
                    <div class="wn-field">
                      <label for="prof_loc">City / Location</label>
                      <input class="wn-input" id="prof_loc" name="Current_location" type="text" maxlength="80" value="<?= h($student['Current_location'] ?? '') ?>">
                    </div>
                    <div class="wn-field">
                      <label for="prof_college">College / Institute</label>
                      <input class="wn-input" id="prof_college" name="college" type="text" maxlength="120" value="<?= h($student['college'] ?? '') ?>">
                    </div>
                    <div class="wn-field">
                      <label for="prof_status">Current Status</label>
                      <input class="wn-input" id="prof_status" name="current_status" type="text" maxlength="80" value="<?= h($student['current_status'] ?? '') ?>">
                    </div>
                  </div>
                  <button type="submit" class="wn-btn wn-btn-primary wn-pulse-btn">Submit Changes for Admin Approval</button>
                </form>

                <?php if (count($profileRequests) > 0): ?>
                  <div style="margin-top:20px;padding-top:16px;border-top:1px solid #ECE8D6;">
                    <strong style="display:block;font-size:13.5px;margin-bottom:8px;">Profile Change History</strong>
                    <div style="display:grid;gap:8px;">
                      <?php foreach (array_slice($profileRequests, 0, 5) as $pr):
                        $st = (string) ($pr['status'] ?? 'pending');
                        $pCls = $st === 'approved' ? 'wn-pill-paid' : ($st === 'pending' ? 'wn-pill-pending' : 'wn-pill-basic');
                      ?>
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 12px;background:#FAF9F2;border:1px solid #ECE8D6;border-radius:10px;font-size:12.5px;flex-wrap:wrap;">
                          <div>
                            <strong><?= h(implode(', ', array_map(static fn($k): string => $fieldLabels[$k] ?? $k, array_keys($pr['requested'])))) ?></strong>
                            <?php if (!empty($pr['admin_note'])): ?>
                              <span style="color:var(--wn-muted);"> &middot; <?= h($pr['admin_note']) ?></span>
                            <?php endif; ?>
                          </div>
                          <span class="wn-pill <?= $pCls ?>"><?= h(ucfirst($st)) ?></span>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>
                <?php endif; ?>
              </article>

              <article class="wn-card" style="margin-top:20px;">
                <div class="wn-card-head">
                  <h2>Portal Password</h2>
                  <span class="wn-pill wn-pill-basic"><?= $forcePwChange ? 'Action Needed' : 'Secured' ?></span>
                </div>
                <p class="wn-sub">Update your Student Portal password. Next time, sign in with your Email/Phone and this password.</p>
                <form method="post" style="display:grid;gap:12px;max-width:420px;">
                  <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                  <input type="hidden" name="action" value="set_portal_password">
                  <div>
                    <label for="profile_new_pw" style="display:block;font-size:12.5px;font-weight:700;margin-bottom:4px;">New Password (min 6 characters)</label>
                    <input class="wn-input" id="profile_new_pw" name="new_password" type="password" minlength="6" required autocomplete="new-password" placeholder="Enter new password">
                  </div>
                  <div>
                    <label for="profile_confirm_pw" style="display:block;font-size:12.5px;font-weight:700;margin-bottom:4px;">Confirm New Password</label>
                    <input class="wn-input" id="profile_confirm_pw" name="confirm_password" type="password" minlength="6" required autocomplete="new-password" placeholder="Re-enter new password">
                  </div>
                  <div>
                    <button type="submit" class="wn-btn wn-btn-primary">Update Password</button>
                  </div>
                </form>
              </article>
            </div>
          </div>

          <!-- Right Rail (Mentors + Daily Notice) -->
          <aside class="wn-right-rail wn-stage" style="--stage:3">
            <?php if (count($mentors) > 0): ?>
              <section class="wn-card">
                <div class="wn-section-head">
                  <h2>Course Mentors</h2>
                  <a class="wn-see-all" href="../home#team" target="_blank" rel="noopener">See all</a>
                </div>
                <div class="wn-mentors-row">
                  <?php foreach ($mentors as $mt): ?>
                    <a class="wn-mentor-avatar" href="../home#team" target="_blank" rel="noopener" title="<?= h($mt['name']) ?> — <?= h($mt['role']) ?>">
                      <img src="../<?= h($mt['image']) ?>" alt="<?= h($mt['name']) ?>">
                      <span><?= h(explode(' ', trim((string) $mt['name']))[0]) ?></span>
                    </a>
                  <?php endforeach; ?>
                </div>
              </section>
            <?php endif; ?>

            <section class="wn-card" id="dailyNoticeCard">
              <div class="wn-section-head">
                <h2>Daily Notice</h2>
                <button type="button" class="wn-see-all" data-view-target="schedule">See all</button>
              </div>
              <div class="wn-notice-list">
                <?php if ($schedule['overdue_count'] > 0 && $schedule['due_now_amount'] > 0): ?>
                  <div class="wn-notice-item is-overdue wn-searchable">
                    <strong>Monthly Fee Due (<?= h($schedule['elapsed_label']) ?>)</strong>
                    <p>Monthly fees are due before classes start. Pending due: <strong>&#8377;<?= number_format($schedule['due_now_amount'], 0) ?></strong>.</p>
                    <a class="wn-see-all" href="mailto:<?= h($cfg['contact']['email'] ?? 'training@weknowtech.in') ?>?subject=Fee%20Payment%20<?= urlencode((string) $student['enrollment_code']) ?>">Contact Accounts &rarr;</a>
                  </div>
                <?php endif; ?>

                <?php if (count($unreadNotifs) > 0): ?>
                  <?php foreach ($unreadNotifs as $nf): ?>
                    <div class="wn-notice-item wn-searchable <?= ($nf['type'] ?? '') === 'fee_overdue' ? 'is-overdue' : '' ?>">
                      <strong><?= h($nf['title']) ?></strong>
                      <p><?= h($nf['message']) ?></p>
                      <form method="post" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="mark_notif_read">
                        <input type="hidden" name="notif_id" value="<?= (int) $nf['id'] ?>">
                        <button type="submit" class="wn-see-all">Mark as read</button>
                      </form>
                    </div>
                  <?php endforeach; ?>
                <?php elseif ($schedule['overdue_count'] === 0): ?>
                  <div class="wn-notice-item wn-searchable">
                    <strong>All Caught Up</strong>
                    <p>No pending fee alerts right now. Batch start: <?= h($schedule['batch_start_fmt']) ?>.</p>
                  </div>
                <?php endif; ?>
              </div>
            </section>
          </aside>
        </div>
      </main>
    </div>
  </div>

  <?php if ($forcePwChange): ?>
    <div class="wn-modal-backdrop" id="firstLoginPwModal" style="z-index:9999;">
      <div class="wn-modal" role="dialog" aria-modal="true" aria-labelledby="firstPwTitle" style="max-width:440px;">
        <span class="wn-eyebrow">First-Time Sign In</span>
        <h2 id="firstPwTitle" style="margin:4px 0 8px;">Set Your New Password</h2>
        <p class="wn-sub" style="margin-bottom:14px;">
          You signed in using your Enrollment ID (<strong><?= h($student['enrollment_code']) ?></strong>). Please create a personal password to secure your Student Portal.
        </p>
        <?php if ($flashError !== ''): ?>
          <div class="wn-alert wn-alert-err" style="margin-bottom:12px;"><?= h($flashError) ?></div>
        <?php endif; ?>
        <form method="post" style="display:grid;gap:12px;">
          <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
          <input type="hidden" name="action" value="set_portal_password">
          <div>
            <label for="first_new_pw" style="display:block;font-size:12.5px;font-weight:700;margin-bottom:4px;">New Password (min 6 characters)</label>
            <input class="wn-input" id="first_new_pw" name="new_password" type="password" minlength="6" required autocomplete="new-password" placeholder="Choose a strong password">
          </div>
          <div>
            <label for="first_confirm_pw" style="display:block;font-size:12.5px;font-weight:700;margin-bottom:4px;">Confirm Password</label>
            <input class="wn-input" id="first_confirm_pw" name="confirm_password" type="password" minlength="6" required autocomplete="new-password" placeholder="Re-enter password">
          </div>
          <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:4px;">
            <a href="logout" class="wn-btn wn-btn-outline">Sign Out</a>
            <button type="submit" class="wn-btn wn-btn-primary wn-pulse-btn">Save &amp; Continue</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <?php if (!$isPro): ?>
    <!-- Upgrade Comparison Modal -->
    <div class="wn-modal-backdrop" id="upgradeModal" hidden>
      <div class="wn-modal" role="dialog" aria-modal="true" aria-labelledby="upgradeModalTitle">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
          <div>
            <span class="wn-eyebrow">Transparent Upgrade</span>
            <h2 id="upgradeModalTitle" style="margin:0;">Upgrade to &#8377;<?= number_format($bundle['fee_pro']) ?>/mo Pro Studio</h2>
          </div>
          <button type="button" class="wn-btn wn-btn-ghost" id="closeUpgradeModalBtn" aria-label="Close">&times;</button>
        </div>
        <p class="wn-sub" style="margin-top:8px;">
          Pay only the <strong>&#8377;<?= number_format($bundle['upgrade_diff']) ?>/month difference</strong> (collected by our team during onboarding or at the center). Your &#8377;<?= number_format((float) ($student['amount_inr'] ?? 0), 0) ?> seat deposit stays credited.
        </p>
        <div class="wn-compare-cols">
          <div class="wn-compare-box">
            <strong>Current: &#8377;<?= number_format($bundle['fee_basic']) ?>/mo Foundation</strong>
            <ul class="wn-list" style="margin-top:10px;">
              <?php foreach ($bundle['basic_bullets'] as $b): ?>
                <li><span>&bull; <?= h($b) ?></span></li>
              <?php endforeach; ?>
            </ul>
          </div>
          <div class="wn-compare-box is-pro">
            <strong style="color:#F0D8B6;">Upgrade: &#8377;<?= number_format($bundle['fee_pro']) ?>/mo Pro Studio</strong>
            <ul class="wn-list" style="margin-top:10px;">
              <?php foreach ($bundle['pro_bullets'] as $p): ?>
                <li><span style="color:#E2E8F0;">&check; <?= h($p) ?></span></li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>
        <?php if ($upgradeStatus === 'requested'): ?>
          <div class="wn-alert wn-alert-info" style="margin-bottom:0;">Your upgrade request is pending admin approval.</div>
        <?php else: ?>
          <form method="post" style="display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="request_upgrade">
            <button type="button" class="wn-btn wn-btn-outline" id="cancelUpgradeModalBtn">Maybe Later</button>
            <button type="submit" class="wn-btn wn-btn-primary wn-pulse-btn">Request Upgrade (+&#8377;<?= number_format($bundle['upgrade_diff']) ?>/mo)</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

  <script>
    (function () {
      // Pulse to Confirm on buttons
      document.querySelectorAll('.wn-pulse-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
          btn.classList.remove('is-pulsing');
          void btn.offsetWidth;
          btn.classList.add('is-pulsing');
        });
      });

      // Sidebar & View Switching
      var viewBtns = document.querySelectorAll('[data-view-target]');
      var viewPanels = document.querySelectorAll('[data-view-panel]');
      var sidebar = document.getElementById('portalSidebar');
      var sideBackdrop = document.getElementById('sideBackdrop');
      var mobileMenuBtn = document.getElementById('mobileMenuBtn');

      function closeMobileMenu() {
        if (sidebar) sidebar.classList.remove('is-open');
        if (sideBackdrop) sideBackdrop.hidden = true;
        mobileMenuBtn.setAttribute('aria-expanded', 'false');
      }

      if (mobileMenuBtn && sidebar && sideBackdrop) {
        mobileMenuBtn.addEventListener('click', function () {
          sidebar.classList.add('is-open');
          sideBackdrop.hidden = false;
          mobileMenuBtn.setAttribute('aria-expanded', 'true');
        });
        sideBackdrop.addEventListener('click', closeMobileMenu);
        window.matchMedia('(max-width: 920px)').addEventListener('change', closeMobileMenu);
      }

      function switchView(name) {
        viewPanels.forEach(function (p) {
          p.hidden = (p.getAttribute('data-view-panel') !== name);
        });
        document.querySelectorAll('.wn-side-link[data-view-target]').forEach(function (b) {
          var active = b.getAttribute('data-view-target') === name;
          b.classList.toggle('is-active', active);
          if (active) b.setAttribute('aria-current', 'page');
          else b.removeAttribute('aria-current');
        });
        closeMobileMenu();
        window.scrollTo(0, 0);
      }

      viewBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
          var name = btn.getAttribute('data-view-target');
          switchView(name);
          history.replaceState(null, '', location.pathname + location.search + (name === 'dashboard' ? '' : '#' + name));
        });
      });

      function showLinkedView() {
        var name = location.hash.slice(1) || 'dashboard';
        if (Array.from(viewPanels).some(function (panel) { return panel.dataset.viewPanel === name; })) {
          switchView(name);
        }
      }
      showLinkedView();
      window.addEventListener('hashchange', showLinkedView);

      // Live Photo Preview in My Profile
      var photoInput = document.getElementById('profile_photo_input');
      var photoPreview = document.getElementById('profileAvatarPreview');
      if (photoInput && photoPreview) {
        photoInput.addEventListener('change', function () {
          var file = photoInput.files && photoInput.files[0];
          if (!file) return;
          var reader = new FileReader();
          reader.onload = function (e) {
            photoPreview.innerHTML = '<img src="' + e.target.result + '" alt="Preview">';
          };
          reader.readAsDataURL(file);
        });
      }

      // Click-to-copy chips
      document.querySelectorAll('[data-copy-text]').forEach(function (chip) {
        chip.addEventListener('click', function () {
          var val = chip.getAttribute('data-copy-text') || '';
          if (navigator.clipboard && val) {
            navigator.clipboard.writeText(val).then(function () {
              var span = chip.querySelector('span');
              if (!span) return;
              var orig = span.textContent;
              span.textContent = 'Copied!';
              setTimeout(function () { span.textContent = orig; }, 1200);
            });
          }
        });
      });

      // Quick Search Filter across cards & notices
      var searchInput = document.getElementById('portalQuickSearch');
      if (searchInput) {
        searchInput.addEventListener('input', function () {
          var q = searchInput.value.trim().toLowerCase();
          document.querySelectorAll('.wn-searchable').forEach(function (el) {
            el.style.display = (q === '' || el.textContent.toLowerCase().indexOf(q) !== -1) ? '' : 'none';
          });
        });
      }

      // Animate Ring, Fee Meter, and Count-Up KPIs
      requestAnimationFrame(function () {
        document.querySelectorAll('.wn-ring-fill[data-target-offset]').forEach(function (el) {
          el.style.strokeDashoffset = el.getAttribute('data-target-offset');
        });
        document.querySelectorAll('.wn-fee-fill[data-target-width]').forEach(function (el) {
          el.style.width = el.getAttribute('data-target-width');
        });
      });

      var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      document.querySelectorAll('[data-countup]').forEach(function (el) {
        var target = parseInt(el.getAttribute('data-countup') || '0', 10);
        if (reducedMotion || target <= 0) {
          el.textContent = target.toLocaleString('en-IN');
          return;
        }
        var start = performance.now();
        function tick(now) {
          var t = Math.min(1, (now - start) / 600);
          var eased = 1 - Math.pow(1 - t, 3);
          el.textContent = Math.round(target * eased).toLocaleString('en-IN');
          if (t < 1) requestAnimationFrame(tick);
        }
        requestAnimationFrame(tick);
      });

      // Show/Hide Pro Credential Secret
      var toggleSecretBtn = document.getElementById('toggleSecretBtn');
      var secretEl = document.getElementById('proSecretVal');
      if (toggleSecretBtn && secretEl) {
        var revealed = false;
        toggleSecretBtn.addEventListener('click', function () {
          revealed = !revealed;
          secretEl.textContent = revealed ? (secretEl.getAttribute('data-secret') || '') : '••••••••';
          var sp = toggleSecretBtn.querySelector('span');
          if (sp) sp.textContent = revealed ? 'Hide' : 'Show';
        });
      }

      // Upgrade Modal
      var modal = document.getElementById('upgradeModal');
      function openModal() { if (modal) { closeMobileMenu(); modal.hidden = false; } }
      function closeModal() { if (modal) modal.hidden = true; }
      ['openUpgradeModalBtn', 'nudgeCompareBtn', 'openUpgradeCardBtn', 'sideUpgradeBtn'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) el.addEventListener('click', openModal);
      });
      ['closeUpgradeModalBtn', 'cancelUpgradeModalBtn'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) el.addEventListener('click', closeModal);
      });
      if (modal) {
        modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
      }
    })();
  </script>
</body>
</html>
