<?php
/* ===== ENROLL.PHP: form submit hone par yahi file chalti hai ===== */
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/media-optimizer.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/payment/PayUConfig.php';
require_once __DIR__ . '/includes/payment/RateLimiter.php';
require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;


/* ===== SETTINGS (shared lists come from config.php) ===== */

$cfg = require __DIR__ . '/config.php';
$allowedQualifications = $cfg['qualifications'] ?? ['BBA', 'BA', 'BCA', 'MCA', 'B.TECH', 'M.TECH', 'B.COM', 'M.COM', 'B.SC', 'M.SC', 'Other'];
$allowedStatuses       = $cfg['statuses'] ?? ['Student', 'Graduate', 'Working professional', 'Career switcher', 'Other'];

$idPrefix        = 'WKT';   // Student ID aisi banegi: WKT-2026-0001
$maxPerYear      = 9999;    // ek saal mein max enrollments
$phoneDigits     = 10;      // phone kitne digit ka ho
$lockWaitSeconds = 5;       // duplicate check ke liye wait
$idLockSeconds   = 10;      // ID banane ke liye wait

$duplicateMessage = 'This email address or phone number is already enrolled. Please use your existing enrollment or contact us.';


/* ===== HELPER FUNCTIONS ===== */

function isJsonRequest(): bool
{
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    $xhr    = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    return strpos($accept, 'application/json') !== false || $xhr === 'xmlhttprequest';
}

// Page par wapas bhejo. $status = 'ok' ya 'error'
function goBack(string $status, string $message = '', string $code = ''): void
{
    global $conn;
    $conn->close();

    if (isJsonRequest()) {
        header('Content-Type: application/json; charset=UTF-8');
        if ($status !== 'ok') {
            http_response_code(422);
        }
        echo json_encode([
            'ok'              => $status === 'ok',
            'status'          => $status,
            'message'         => $message !== '' ? $message : ($status === 'ok' ? 'Enrollment submitted successfully.' : 'Something went wrong. Please check your details and try again.'),
            'enrollment_code' => $code,
        ]);
        exit;
    }

    $url = 'home?status=' . $status;
    if ($message !== '') {
        $url .= '&message=' . urlencode($message);
    }
    header('Location: ' . $url . '#enroll');
    exit;
}

function logEnrollmentMail(string $status, string $message): void
{
    $message = preg_replace('/[\r\n]+/', ' ', $message) ?? $message;
    $entry = '[' . date('Y-m-d H:i:s') . '] ' . $status . ': ' . $message . PHP_EOL;
    $logFile = __DIR__ . '/private/mail_errors.txt';

    if (file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX) === false) {
        error_log('WeNext mail log could not be written: ' . $entry);
    }
}

function sendEnrollmentEmail(string $recipient, string $replyTo, array $details): bool
{
    $recipient = trim($recipient);
    $replyTo = trim($replyTo);
    if ($recipient === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL) ||
        $replyTo === '' || !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        logEnrollmentMail('FAILED', 'Invalid recipient or reply-to email for enrollment ' . $details['enrollment_code']);
        return false;
    }

    $cfg = require __DIR__ . '/config.php';
    $smtp = $cfg['smtp'] ?? [];
    $privateConfig = __DIR__ . '/private/smtp_private.php';
    $smtpPassword = is_file($privateConfig) ? require $privateConfig : '';
    if (!is_string($smtpPassword) || $smtpPassword === '') {
        logEnrollmentMail('FAILED', 'SMTP password is not configured for enrollment ' . $details['enrollment_code']);
        return false;
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = (string) ($smtp['host'] ?? '');
        $mail->SMTPAuth = true;
        $mail->Username = (string) ($smtp['username'] ?? '');
        $mail->Password = $smtpPassword;
        $mail->SMTPSecure = (string) ($smtp['secure'] ?? 'ssl');
        $mail->Port = (int) ($smtp['port'] ?? 465);
        $mail->Timeout = 15;
        $mail->CharSet = 'UTF-8';

        $mail->setFrom((string) ($smtp['username'] ?? ''), 'WeKnowTech Portal');
        $mail->addAddress($recipient);
        $mail->addReplyTo($details['email']);

        $mail->isHTML(true);
        $mail->Subject = 'New Enrollment: ' . $details['full_name'];
        $mail->Body = '
          <h3>New student enrolled</h3>
          <p><b>Student ID:</b> ' . htmlspecialchars($details['enrollment_code'], ENT_QUOTES, 'UTF-8') . '</p>
          <p><b>Name:</b> ' . htmlspecialchars($details['full_name'], ENT_QUOTES, 'UTF-8') . '</p>
          <p><b>Email:</b> ' . htmlspecialchars($details['email'], ENT_QUOTES, 'UTF-8') . '</p>
          <p><b>Course:</b> ' . htmlspecialchars($details['course'] !== '' ? $details['course'] : 'Not sure yet', ENT_QUOTES, 'UTF-8') . '</p>
          <p><b>Training Plan:</b> ' . htmlspecialchars($details['plan_tier'] !== '' ? $details['plan_tier'] : 'Not specified', ENT_QUOTES, 'UTF-8') . '</p>
          <p><b>Resume:</b> ' . htmlspecialchars(!empty($details['resume_path']) ? 'Attached in Admin Portal' : 'Not provided', ENT_QUOTES, 'UTF-8') . '</p>
          <p><b>Phone:</b> ' . htmlspecialchars($details['phone'], ENT_QUOTES, 'UTF-8') . '</p>
          <p><b>Qualification:</b> ' . htmlspecialchars($details['qualification'], ENT_QUOTES, 'UTF-8') . '</p>
          <p><b>College / Institute:</b> ' . htmlspecialchars($details['college'] ?? '', ENT_QUOTES, 'UTF-8') . '</p>
          <p><b>Current Status:</b> ' . htmlspecialchars($details['status'], ENT_QUOTES, 'UTF-8') . '</p>
          <p><b>Location:</b> ' . htmlspecialchars($details['location'], ENT_QUOTES, 'UTF-8') . '</p>
          <p><b>Completion Year:</b> ' . htmlspecialchars($details['year'], ENT_QUOTES, 'UTF-8') . '</p>';
        $mail->AltBody = "New student enrolled\n"
            . "Student ID: " . $details['enrollment_code'] . "\n"
            . "Name: " . $details['full_name'] . "\n"
            . "Email: " . $details['email'] . "\n"
            . "Course: " . ($details['course'] !== '' ? $details['course'] : 'Not sure yet') . "\n"
            . "Training Plan: " . ($details['plan_tier'] !== '' ? $details['plan_tier'] : 'Not specified') . "\n"
            . "Resume: " . (!empty($details['resume_path']) ? 'Attached in Admin Portal' : 'Not provided') . "\n"
            . "Phone: " . $details['phone'] . "\n"
            . "Qualification: " . $details['qualification'] . "\n"
            . "College / Institute: " . ($details['college'] ?? '') . "\n"
            . "Current Status: " . $details['status'] . "\n"
            . "Location: " . $details['location'] . "\n"
            . "Completion Year: " . $details['year'];

        if (!$mail->send()) {
            logEnrollmentMail('FAILED', 'Enrollment ' . $details['enrollment_code'] . ': ' . $mail->ErrorInfo);
            return false;
        }

        logEnrollmentMail('SENT', 'Enrollment ' . $details['enrollment_code'] . ' accepted by SMTP server.');
        return true;
    } catch (Exception $e) {
        logEnrollmentMail('FAILED', 'Enrollment ' . $details['enrollment_code'] . ': ' . $e->getMessage());
        return false;
    }
}

// Database lock lo, taaki do log ek saath submit karein to dikkat na ho
function getLock(mysqli $conn, string $name, int $seconds): bool
{
    $stmt = $conn->prepare('SELECT GET_LOCK(?, ?)');
    if (!$stmt) {
        error_log('WeNext lock prepare failed: ' . $conn->error);
        return false;
    }
    $stmt->bind_param('si', $name, $seconds);
    if (!$stmt->execute()) {
        error_log('WeNext lock failed: ' . $stmt->error);
        $stmt->close();
        return false;
    }
    $row = $stmt->get_result()->fetch_row();
    $stmt->close();
    if ((int) ($row[0] ?? 0) !== 1) {
        error_log('WeNext lock timed out: ' . $name);
        return false;
    }
    return true;
}

// enrollments table banao, aur kam columns ho to add karo
function ensureEnrollmentsTable(mysqli $conn): bool
{
    $created = $conn->query("CREATE TABLE IF NOT EXISTS enrollments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        enrollment_code VARCHAR(20) DEFAULT NULL,
        full_name VARCHAR(100) NOT NULL,
        phone VARCHAR(20) NOT NULL DEFAULT '',
        email VARCHAR(190) NOT NULL,
        Qualification VARCHAR(100) DEFAULT NULL,
        college VARCHAR(120) DEFAULT NULL,
        course VARCHAR(100) NOT NULL,
        plan_tier VARCHAR(100) DEFAULT NULL,
        resume_path VARCHAR(255) DEFAULT NULL,
        current_status VARCHAR(100) DEFAULT NULL,
        Current_location VARCHAR(100) DEFAULT NULL,
        Completion_year VARCHAR(20) DEFAULT NULL,
        consent TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_enrollments_code (enrollment_code)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$created) {
        error_log('WeNext enrollment table setup failed: ' . $conn->error);
        return false;
    }

    $result = $conn->query('SHOW COLUMNS FROM enrollments');
    if (!$result) {
        error_log('WeNext enrollment column check failed: ' . $conn->error);
        return false;
    }
    $existing = [];
    while ($row = $result->fetch_assoc()) {
        $existing[$row['Field']] = true;
    }

    // ensureEnrollmentCodeSchema() db.php mein hai
    if (!ensureEnrollmentCodeSchema($conn)) {
        return false;
    }

    $extraColumns = [
        'college'          => 'VARCHAR(120) DEFAULT NULL AFTER Qualification',
        'plan_tier'        => 'VARCHAR(100) DEFAULT NULL AFTER course',
        'resume_path'      => 'VARCHAR(255) DEFAULT NULL AFTER plan_tier',
        'current_status'   => 'VARCHAR(100) DEFAULT NULL AFTER resume_path',
        'Current_location' => 'VARCHAR(100) DEFAULT NULL AFTER current_status',
        'Completion_year'  => 'VARCHAR(20) DEFAULT NULL AFTER Current_location',
        'consent'          => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER Completion_year',
        'created_at'       => 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP AFTER consent',
    ];
    foreach ($extraColumns as $column => $definition) {
        if (!isset($existing[$column])) {
            $conn->query("ALTER TABLE enrollments ADD COLUMN $column $definition");
        }
    }
    return true;
}


/* ===== STEP 1: table ready hai ya nahi ===== */

if (!ensureEnrollmentsTable($conn)) {
    goBack('error');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: home');
    exit;
}

if (ensurePaymentSchema($conn)) {
    $rate = RateLimiter::checkAndIncrement(
        $conn,
        'enroll-enquiry',
        RateLimiter::clientIp(),
        PayUConfig::rateLimitMaxRequests(),
        PayUConfig::rateLimitWindowSeconds()
    );
    if (!$rate['allowed']) {
        header('Retry-After: ' . $rate['retry_after']);
        if (isJsonRequest()) {
            http_response_code(429);
        }
        goBack('error', 'Too many requests. Please wait ' . $rate['retry_after'] . ' seconds and try again.');
    }
}

// Hidden "website" field bharne wale bot ko chupchap ok bol do
if (!empty($_POST['website'] ?? '')) {
    goBack('ok', 'Your enrollment application has been submitted successfully.', $enrollmentCode);
}


/* ===== STEP 2: form ki values lo ===== */

$fullName      = postString('full_name');
$phone         = postString('phone');
$email         = strtolower(postString('email'));
$qualification = postString('qualification') ?: postString('learning_track');   // purane form ka naam bhi chalega
$college       = postString('college');
$location      = postString('student_location');
$status        = postString('current_course') ?: postString('persuing');        // purane form ka naam bhi chalega
$year          = postString('completion_year');
$course        = postString('course');
$webStack      = postString('web_stack');
$planTier      = mb_substr(postString('plan_tier'), 0, 100);
$consent       = (($_POST['consent'] ?? '') === '1') ? 1 : 0;

$allowedWebStacks = [
    'PHP & MySQL',
    'MERN Stack',
    'Need counseling (PHP or MERN)',
];


/* ===== STEP 3: check karo sab sahi hai ===== */

$errors = [];

$resumeUpload = null;
if (isset($_FILES['resume']) && ($_FILES['resume']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $fileErr  = (int) ($_FILES['resume']['error'] ?? UPLOAD_ERR_NO_FILE);
    $fileSize = (int) ($_FILES['resume']['size'] ?? 0);
    $tmpName  = (string) ($_FILES['resume']['tmp_name'] ?? '');
    $origName = (string) ($_FILES['resume']['name'] ?? '');
    $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowedResumeExts = ['pdf', 'doc', 'docx'];

    if ($fileErr === UPLOAD_ERR_INI_SIZE || $fileErr === UPLOAD_ERR_FORM_SIZE || $fileSize > 5 * 1024 * 1024) {
        $errors[] = 'Resume file must be 5 MB or smaller.';
    } elseif ($fileErr !== UPLOAD_ERR_OK || !is_uploaded_file($tmpName)) {
        $errors[] = 'Could not process the uploaded resume. Please try again.';
    } elseif (!in_array($ext, $allowedResumeExts, true)) {
        $errors[] = 'Resume must be a PDF, DOC, or DOCX file.';
    } else {
        $resumeUpload = ['tmp_name' => $tmpName, 'ext' => $ext];
    }
} else {
    $errors[] = 'Resume / CV is required. Please upload a PDF, DOC, or DOCX file (Max 5 MB).';
}

if ($fullName === '') {
    $errors[] = 'Full name is required.';
} elseif (mb_strlen($fullName) > 100) {
    $errors[] = 'Full name is too long.';
}

if ($email === '') {
    $errors[] = 'Email is required.';
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
    $errors[] = 'Please enter a valid email address.';
}

if ($qualification === '') {
    $errors[] = 'Qualification is required.';
} elseif (!in_array($qualification, $allowedQualifications, true)) {
    $errors[] = 'Please select a valid qualification.';
}

if ($college === '') {
    $errors[] = 'College / Institute name is required.';
} elseif (mb_strlen($college) > 120) {
    $errors[] = 'College / Institute name is too long.';
}

if ($status === '') {
    $errors[] = 'Current status is required.';
} elseif (!in_array($status, $allowedStatuses, true)) {
    $errors[] = 'Please select a valid current status.';
}

if ($location === '') {
    $errors[] = 'Location is required.';
} elseif (mb_strlen($location) > 100) {
    $errors[] = 'Location is too long.';
}

if ($year === '') {
    $errors[] = 'Completion year is required.';
} elseif (mb_strlen($year) > 20) {
    $errors[] = 'Completion year is too long.';
}

if ($consent !== 1) {
    $errors[] = 'Please agree to be contacted about courses.';
}

if (stripos($course, 'web') !== false) {
    if ($webStack === '' || !in_array($webStack, $allowedWebStacks, true)) {
        $errors[] = 'Please choose your preferred web development stack (PHP & MySQL or MERN Stack).';
    } else {
        $course = mb_substr($course . ' (' . $webStack . ')', 0, 100);
    }
}

if ($phone === '') {
    $errors[] = 'Phone number is required.';
} elseif (!preg_match('/^[0-9]{' . $phoneDigits . '}$/', $phone)) {
    $errors[] = "Please enter a $phoneDigits-digit phone number.";
}

if ($errors !== []) {
    goBack('error', implode(' ', $errors));
}


/* ===== STEP 4: duplicate check (same email ya phone) ===== */

$lockNames = [
    'enroll-email-' . substr(hash('sha256', $email), 0, 51),
    'enroll-phone-' . substr(hash('sha256', $phone), 0, 51),
];
sort($lockNames, SORT_STRING);
foreach ($lockNames as $lockName) {
    if (!getLock($conn, $lockName, $lockWaitSeconds)) {
        goBack('error');
    }
}

$stmt = $conn->prepare(
    "SELECT id FROM enrollments
     WHERE LOWER(TRIM(email)) = ?
        OR (? <> '' AND REGEXP_REPLACE(COALESCE(phone, ''), '[^0-9]', '') = ?)
     LIMIT 1"
);
if (!$stmt) {
    error_log('WeNext duplicate check prepare failed: ' . $conn->error);
    goBack('error');
}
$stmt->bind_param('sss', $email, $phone, $phone);
if (!$stmt->execute()) {
    error_log('WeNext duplicate check failed: ' . $stmt->error);
    $stmt->close();
    goBack('error');
}
$duplicate = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($duplicate) {
    goBack('error', $duplicateMessage);
}


/* ===== STEP 5: nayi Student ID banao (jaise WKT-2026-0001) ===== */

$currentYear = date('Y');
$prefix      = $idPrefix . '-' . $currentYear . '-';

if (!getLock($conn, 'enrollment-id-' . $currentYear, $idLockSeconds)) {
    goBack('error');
}

$numberStart = strlen($prefix) + 1;   // prefix ke baad ka number yahan se shuru hota hai
$stmt = $conn->prepare(
    "SELECT MAX(CAST(SUBSTRING(enrollment_code, $numberStart) AS UNSIGNED)) AS last_number
     FROM enrollments
     WHERE enrollment_code LIKE CONCAT(?, '%')"
);
if (!$stmt) {
    error_log('WeNext ID sequence prepare failed: ' . $conn->error);
    goBack('error');
}
$stmt->bind_param('s', $prefix);
if (!$stmt->execute()) {
    error_log('WeNext ID sequence lookup failed: ' . $stmt->error);
    $stmt->close();
    goBack('error');
}
$lastNumber = (int) ($stmt->get_result()->fetch_assoc()['last_number'] ?? 0);
$stmt->close();

if ($lastNumber >= $maxPerYear) {
    error_log('WeNext enrollment ID sequence exhausted for ' . $currentYear);
    goBack('error');
}

$enrollmentCode = $prefix . str_pad((string) ($lastNumber + 1), 4, '0', STR_PAD_LEFT);

function slugifyUploadSegment(string $value, string $fallback = 'item', int $maxLen = 40): string
{
    $clean = strtolower(trim($value));
    $clean = (string) preg_replace('/[^a-z0-9]+/', '-', $clean);
    $clean = trim($clean, '-');
    if ($clean === '') {
        return $fallback;
    }
    return trim(substr($clean, 0, $maxLen), '-') ?: $fallback;
}

function resolveCourseUploadFolder(string $course): string
{
    if (stripos($course, 'mern') !== false) {
        return 'mern';
    }
    if (stripos($course, 'php') !== false) {
        return 'php';
    }
    if (trim($course) === '') {
        return 'general';
    }
    return slugifyUploadSegment($course, 'general', 50);
}

function resolvePlanTierFolder(string $planTier): string
{
    if (strpos($planTier, '3,000') !== false || strpos($planTier, '3000') !== false) {
        return '3000';
    }
    if (strpos($planTier, '5,000') !== false || strpos($planTier, '5000') !== false) {
        return '5000';
    }
    return 'other';
}

$resumePath = null;
$savedResumeAbs = null;
if ($resumeUpload !== null) {
    $courseFolder = resolveCourseUploadFolder($course);
    $tierFolder   = resolvePlanTierFolder($planTier);
    $relDir       = 'assets/upload/student/' . $courseFolder . '/' . $tierFolder;
    $resumeDir    = __DIR__ . '/' . $relDir;
    if (!is_dir($resumeDir) && !mkdir($resumeDir, 0750, true)) {
        error_log('WeNext resume upload dir creation failed: ' . $resumeDir);
        goBack('error', 'Could not prepare resume upload folder. Please try again.');
    }

    $candidateSlug = slugifyUploadSegment($fullName, 'student', 40);
    $collegeSlug   = slugifyUploadSegment($college, 'college', 40);
    $safeFile      = $candidateSlug . '_' . $collegeSlug . '_' . $enrollmentCode . '.' . $resumeUpload['ext'];
    $destAbs       = $resumeDir . '/' . $safeFile;

    if (!saveCompressedCandidateFile($resumeUpload['tmp_name'], $destAbs)) {
        error_log('WeNext resume upload save failed for ' . $enrollmentCode);
        goBack('error', 'Could not save uploaded resume. Please try again.');
    }
    $savedResumeAbs = $destAbs;
    $resumePath     = $relDir . '/' . $safeFile;
}


/* ===== STEP 6: database mein save karo ===== */

$planCode = PayUConfig::resolvePlanCode(postString('plan_code'), $planTier);
$resolved = resolveCourseAndFee($conn, $course, $planCode, $planTier);
if ($resolved['course_id'] <= 0) {
    if ($savedResumeAbs && is_file($savedResumeAbs)) {
        @unlink($savedResumeAbs);
    }
    goBack('error', 'Selected course was not found. Please refresh and try again.');
}

$courseId = $resolved['course_id'];
$feeId = $resolved['fee_id'];
$webStack = $resolved['web_stack'];
$seatLockAmount = 0.00;
$totalFeeInr = $resolved['fee_inr'] > 0 ? $resolved['fee_inr'] : PayUConfig::totalFeeForPlan($planCode, $planTier);

$stmt = $conn->prepare(
    'INSERT INTO enrollments
        (enrollment_code, booking_type, seat_lock_amount, total_fee_inr, full_name, phone, email, Qualification, college, course, fee_id, web_stack, resume_path, current_status, Current_location, Completion_year, consent, status)
     VALUES (?, \'enquiry\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'enquiry\')'
);
if (!$stmt) {
    if ($savedResumeAbs && is_file($savedResumeAbs)) {
        @unlink($savedResumeAbs);
    }
    error_log('WeNext enrollment prepare failed: ' . $conn->error);
    goBack('error');
}

$stmt->bind_param(
    'sddsssssiisssssi',
    $enrollmentCode, $seatLockAmount, $totalFeeInr, $fullName, $phone, $email, $qualification, $college,
    $courseId, $feeId, $webStack, $resumePath, $status, $location, $year, $consent
);

if ($stmt->execute()) {
    $_SESSION['enrollment_code'] = $enrollmentCode;
    $stmt->close();
    $cfg = require __DIR__ . '/config.php';
    $recipient = $cfg['contact']['email'] ?? '';
    sendEnrollmentEmail($recipient, $email, [
        'enrollment_code' => $enrollmentCode,
        'full_name' => $fullName,
        'phone' => $phone,
        'email' => $email,
        'qualification' => $qualification,
        'college' => $college,
        'course' => $course,
        'plan_tier' => $planTier,
        'resume_path' => $resumePath,
        'status' => $status,
        'location' => $location,
        'year' => $year,
    ]);
    goBack('ok', 'Your enrollment application has been submitted successfully.', $enrollmentCode);
}

if ($savedResumeAbs && is_file($savedResumeAbs)) {
    @unlink($savedResumeAbs);
}

error_log('WeNext enrollment insert failed: ' . $stmt->error);
$stmt->close();
goBack('error');