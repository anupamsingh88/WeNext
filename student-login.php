<?php
/**
 * GET/POST /student
 * Student Portal Sign-In (Student ID + Registered Email or Phone) for confirmed paid seat-lock students.
 */
session_start();

$jsonRequest = $_SERVER['REQUEST_METHOD'] === 'POST'
    && str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

function studentLoginComplete(bool $jsonRequest): never
{
    if ($jsonRequest) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['signedIn' => true]);
    } else {
        header('Location: student/dashboard');
    }
    exit;
}

if (!empty($_SESSION['student_enrollment_id'])) {
    studentLoginComplete($jsonRequest);
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/student-portal.php';
require_once __DIR__ . '/includes/EnrollmentValidator.php';
require_once __DIR__ . '/includes/payment/PayUConfig.php';
require_once __DIR__ . '/includes/payment/RateLimiter.php';

ensureStudentPortalSchema($conn);

$cfg = require __DIR__ . '/config.php';
$activeBrand = loadBrandLogo($conn, $cfg);
$logoSrc = $activeBrand['logo_src'];
$csrf = studentCsrfToken();

$errorMsg = '';
$infoMsg  = '';
$enteredContact = '';
$showRecovery = isset($_GET['recover']) && $_GET['recover'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? 'login'));
    $showRecovery = $action === 'recover_id';
    $postedCsrf = trim((string) ($_POST['csrf_token'] ?? ''));
    $ip = RateLimiter::clientIp();

    if (!studentVerifyCsrf($postedCsrf)) {
        $errorMsg = 'Your session expired. Please refresh and try again.';
    } elseif ($action === 'recover_id') {
        $recoverEmail = strtolower(trim((string) ($_POST['recover_email'] ?? '')));
        $rate = RateLimiter::checkAndIncrement($conn, 'student_recover', $ip, 5, 300);

        if (!$rate['allowed']) {
            $errorMsg = 'Too many recovery requests. Please wait a few minutes and try again.';
        } elseif ($recoverEmail === '' || !filter_var($recoverEmail, FILTER_VALIDATE_EMAIL)) {
            $errorMsg = 'Please enter a valid registered email address.';
        } else {
            $stmt = $conn->prepare(
                "SELECT e.enrollment_code, e.full_name, e.course
                 FROM enrollments e
                 INNER JOIN seat_orders o ON o.enrollment_id = e.id AND o.status = 'paid' AND o.needs_manual_refund = 0
                 WHERE LOWER(TRIM(e.email)) = ? AND e.deleted_at IS NULL
                 ORDER BY o.id DESC
                 LIMIT 1"
            );
            if ($stmt) {
                $stmt->bind_param('s', $recoverEmail);
                $stmt->execute();
                $found = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($found && !empty($found['enrollment_code'])) {
                    $portalUrl = rtrim(PayUConfig::appBaseUrl(), '/') . '/student';
                    EnrollmentValidator::sendStudentIdRecoveryEmail(
                        $recoverEmail,
                        (string) ($found['full_name'] ?? 'Student'),
                        (string) $found['enrollment_code'],
                        (string) ($found['course'] ?? 'WeNext Program'),
                        $portalUrl
                    );
                }
            }
            $infoMsg = 'If a confirmed paid enrollment matches that email, we have sent your Student ID to your inbox.';
        }
    } else {
        $enteredUserId = trim((string) ($_POST['user_id'] ?? ($_POST['contact'] ?? '')));
        $enteredPassword = trim((string) ($_POST['password'] ?? ($_POST['student_code'] ?? '')));
        $enteredContact = $enteredUserId;
        $rate = RateLimiter::checkAndIncrement($conn, 'student_login', $ip, 12, 300);

        if (!$rate['allowed']) {
            $errorMsg = 'Too many sign-in attempts. Please wait a few minutes before trying again.';
        } elseif ($enteredUserId === '' || $enteredPassword === '') {
            $errorMsg = 'Please enter your Email/Phone (User ID) and your Password.';
        } else {
            $student = studentLoginLookup($conn, $enteredUserId, $enteredPassword);
            if ($student) {
                session_regenerate_id(true);
                $_SESSION['student_enrollment_id'] = (int) $student['id'];
                $_SESSION['student_code'] = (string) $student['enrollment_code'];
                $_SESSION['student_force_pw_change'] = !empty($student['_needs_password_change']);
                $conn->close();
                studentLoginComplete($jsonRequest);
            }
            $errorMsg = 'Invalid User ID or Password. For your first login, use your Email/Phone and your Enrollment ID (e.g. WKT-2026-0001) as the password.';
        }
    }
}

$conn->close();

if ($jsonRequest) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $errorMsg, 'message' => $infoMsg]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Student Portal | WeNext</title>
  <link rel="icon" type="image/webp" href="assets/image/favicon.webp">
  <link rel="stylesheet" href="assets/css/fonts.css?v=<?= filemtime(__DIR__ . '/assets/css/fonts.css') ?>">
  <link rel="stylesheet" href="assets/css/student-login.css?v=<?= filemtime(__DIR__ . '/assets/css/student-login.css') ?>">
  <script defer src="assets/js/student-login.js?v=<?= filemtime(__DIR__ . '/assets/js/student-login.js') ?>"></script>
</head>
<body>
  <main class="portal">
    <aside class="landscape" aria-label="WeNext student portal">
      <div class="scenery" aria-hidden="true">
        <div class="sky"><span class="sun"></span></div>
        <?php require __DIR__ . '/assets/image/portal-waves.svg'; ?>
      </div>
      <div class="intro">
        <span class="wordmark">WeNext</span>
        <p class="title">Student <em>Portal</em></p>
        <p class="description">Manage your enrollment, view course details and download your receipts.</p>
      </div>
      <div class="airspace" aria-hidden="true">
        <svg class="flight" viewBox="0 0 340 140" preserveAspectRatio="xMinYMid meet">
          <defs>
            <linearGradient id="wing" x2=".5" y2="1">
              <stop stop-color="#fff"/>
              <stop offset="1" stop-color="#98daff"/>
            </linearGradient>
            <linearGradient id="fold" x2="1" y2=".4">
              <stop stop-color="#418bd9"/>
              <stop offset="1" stop-color="#c9eaff"/>
            </linearGradient>
          </defs>
          <path class="trail" d="M-10 106C47 73 110 140 141 92C163 57 119 41 111 69C101 110 171 128 219 82"/>
          <g class="plane">
            <path class="streaks" d="M207 69 111 100 204 74ZM223 87 162 115 222 91Z"/>
            <path fill="url(#wing)" d="M186 45 315 20 228 67Z"/>
            <path fill="url(#fold)" d="M228 67 315 20 235 92Z"/>
            <path fill="#f5a245" d="M235 92 246 69 315 20Z"/>
            <path fill="#fff" d="M239 69 315 20 279 101Z"/>
            <path fill="url(#wing)" d="M239 69 315 20 278 97Z"/>
          </g>
        </svg>
      </div>
      <button class="motion-toggle" type="button" aria-label="Pause animation" hidden>
        <svg viewBox="0 0 24 24" aria-hidden="true">
          <path class="pause" d="M8 6v12M16 6v12"/>
          <path class="play" d="M7 5v14l12-7z"/>
        </svg>
      </button>
    </aside>

    <a class="home" href="home">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
      Back to WeNext
    </a>
    <div class="access">
      <a class="brand" href="home"><img src="<?= h($logoSrc) ?>" alt="<?= h($activeBrand['logo_alt']) ?>"></a>

      <form method="post" action="student" id="studentLoginForm" <?= $showRecovery ? 'hidden' : '' ?>>
        <h1>Welcome back</h1>
        <p class="subtitle">Sign in with your Email or Phone and Password (first-time login: use your Enrollment ID).</p>
        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
        <input type="hidden" name="action" value="login">

        <label for="user_id">User ID (Email or Phone)</label>
        <div class="field">
          <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="3"/><path d="m3 6 9 7 9-7"/></svg>
          <input id="user_id" name="user_id" required placeholder="Registered email or 10-digit mobile"
                 value="<?= h($enteredContact) ?>" spellcheck="false" autocapitalize="none" autocomplete="username">
        </div>

        <div class="label-row">
          <label for="password">Password</label>
          <a href="student?recover=1" data-switch>Forgot Enrollment ID?</a>
        </div>
        <div class="field">
          <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
          <input id="password" name="password" type="password" required placeholder="Your password (or WKT-2026-0001 on first login)"
                 spellcheck="false" autocomplete="current-password">
        </div>
        <button type="submit" data-pending="Signing in…">
          <span>Sign in to portal</span>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
        </button>
      </form>

      <form method="post" action="student?recover=1" id="studentRecoverForm" <?= $showRecovery ? '' : 'hidden' ?>>
        <h1>Recover your ID</h1>
        <p class="subtitle">Enter the email you used to book your seat. We’ll send your Student ID to that address.</p>
        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
        <input type="hidden" name="action" value="recover_id">
        <label for="recover_email">Registered email</label>
        <div class="field">
          <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="3"/><path d="m3 6 9 7 9-7"/></svg>
          <input id="recover_email" name="recover_email" type="email" autocomplete="email" required
                 value="<?= h($recoverEmail ?? '') ?>" placeholder="you@example.com">
        </div>
        <button type="submit" data-pending="Sending…">
          <span>Email my Student ID</span>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
        </button>
        <a class="return" href="student" data-switch>Back to sign in</a>
      </form>
      <div class="feedback" id="feedback" tabindex="-1" role="<?= $errorMsg ? 'alert' : 'status' ?>" <?= $errorMsg || $infoMsg ? '' : 'hidden' ?>><?= h($errorMsg ?: $infoMsg) ?></div>
      <div class="sr-only" role="status" id="progress"></div>

      <p class="booking">New to WeNext?
        <a href="home#enroll">Book a seat <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 19 19 5M6 5h13v13"/></svg></a>
      </p>
    </div>
  </main>
</body>
</html>
