<?php
/**
 * Shared validation, locking, Student ID generation, and email notification helpers
 * used by both Enquire (enroll.php) and Lock My Seat (SeatOrderService.php).
 */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/media-optimizer.php';
require_once __DIR__ . '/../PHPMailer/src/Exception.php';
require_once __DIR__ . '/../PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

final class EnrollmentValidator
{
    public const ID_PREFIX = 'WKT';
    public const MAX_PER_YEAR = 9999;
    public const PHONE_DIGITS = 10;

    public static function allowedWebStacks(): array
    {
        return [
            'PHP & MySQL',
            'MERN Stack',
            'Need counseling (PHP or MERN)',
        ];
    }

    /**
     * Extracts, sanitizes, and validates student enrollment/seat-lock fields from $_POST & $_FILES.
     *
     * @return array{errors: string[], data: array<string,mixed>, resumeUpload: ?array{tmp_name:string,ext:string}}
     */
    public static function validateRequest(array $cfg, bool $requireCourse = false, bool $requireResume = true): array
    {
        $allowedQualifications = $cfg['qualifications'] ?? ['BBA', 'BA', 'BCA', 'MCA', 'B.TECH', 'M.TECH', 'B.COM', 'M.COM', 'B.SC', 'M.SC', 'Other'];
        $allowedStatuses       = $cfg['statuses'] ?? ['Student', 'Graduate', 'Working professional', 'Career switcher', 'Other'];
        $allowedWebStacks      = self::allowedWebStacks();

        $fullName      = postString('full_name');
        $phone         = preg_replace('/[^0-9]/', '', postString('phone')) ?? '';
        $email         = strtolower(postString('email'));
        $qualification = postString('qualification') ?: postString('learning_track');
        $college       = postString('college');
        $location      = postString('student_location');
        $status        = postString('current_course') ?: postString('persuing');
        $year          = postString('completion_year');
        $course        = postString('course');
        $webStack      = postString('web_stack');
        $planTier      = mb_substr(postString('plan_tier'), 0, 100);
        $planCode      = mb_substr(postString('plan_code'), 0, 16);
        $consent       = (($_POST['consent'] ?? '') === '1') ? 1 : 0;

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
        } elseif ($requireResume) {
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

        if ($requireCourse && trim($course) === '') {
            $errors[] = 'Please select a course before locking your seat.';
        }

        if ($course !== '' && stripos($course, 'web') !== false) {
            if ($webStack === '' || !in_array($webStack, $allowedWebStacks, true)) {
                $errors[] = 'Please choose your preferred web development stack (PHP & MySQL or MERN Stack).';
            } else {
                $course = mb_substr($course . ' (' . $webStack . ')', 0, 100);
            }
        }

        if ($phone === '') {
            $errors[] = 'Phone number is required.';
        } elseif (!preg_match('/^[0-9]{' . self::PHONE_DIGITS . '}$/', $phone)) {
            $errors[] = 'Please enter a ' . self::PHONE_DIGITS . '-digit phone number.';
        }

        return [
            'errors' => $errors,
            'resumeUpload' => $resumeUpload,
            'data' => [
                'full_name'       => $fullName,
                'phone'           => $phone,
                'email'           => $email,
                'qualification'   => $qualification,
                'college'         => $college,
                'location'        => $location,
                'status'          => $status,
                'year'            => $year,
                'course'          => $course,
                'web_stack'       => $webStack,
                'plan_tier'       => $planTier,
                'plan_code'       => $planCode,
                'consent'         => $consent,
            ],
        ];
    }

    public static function acquireLock(mysqli $conn, string $name, int $seconds = 5): bool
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

    public static function releaseLock(mysqli $conn, string $name): void
    {
        $stmt = $conn->prepare('SELECT RELEASE_LOCK(?)');
        if ($stmt) {
            $stmt->bind_param('s', $name);
            $stmt->execute();
            $stmt->close();
        }
    }

    public static function generateNextEnrollmentCode(mysqli $conn): ?string
    {
        $currentYear = date('Y');
        $prefix      = self::ID_PREFIX . '-' . $currentYear . '-';

        if (!self::acquireLock($conn, 'enrollment-id-' . $currentYear, 10)) {
            return null;
        }

        $numberStart = strlen($prefix) + 1;
        $stmt = $conn->prepare(
            "SELECT MAX(CAST(SUBSTRING(enrollment_code, $numberStart) AS UNSIGNED)) AS last_number
             FROM enrollments
             WHERE enrollment_code LIKE CONCAT(?, '%')"
        );
        if (!$stmt) {
            error_log('WeNext ID sequence prepare failed: ' . $conn->error);
            self::releaseLock($conn, 'enrollment-id-' . $currentYear);
            return null;
        }
        $stmt->bind_param('s', $prefix);
        if (!$stmt->execute()) {
            error_log('WeNext ID sequence lookup failed: ' . $stmt->error);
            $stmt->close();
            self::releaseLock($conn, 'enrollment-id-' . $currentYear);
            return null;
        }
        $lastNumber = (int) ($stmt->get_result()->fetch_assoc()['last_number'] ?? 0);
        $stmt->close();

        if ($lastNumber >= self::MAX_PER_YEAR) {
            error_log('WeNext enrollment ID sequence exhausted for ' . $currentYear);
            self::releaseLock($conn, 'enrollment-id-' . $currentYear);
            return null;
        }

        return $prefix . str_pad((string) ($lastNumber + 1), 4, '0', STR_PAD_LEFT);
    }

    public static function slugifySegment(string $value, string $fallback = 'item', int $maxLen = 40): string
    {
        $clean = strtolower(trim($value));
        $clean = (string) preg_replace('/[^a-z0-9]+/', '-', $clean);
        $clean = trim($clean, '-');
        if ($clean === '') {
            return $fallback;
        }
        return trim(substr($clean, 0, $maxLen), '-') ?: $fallback;
    }

    public static function saveResumeUpload(?array $resumeUpload, string $fullName, string $college, string $course, string $planTier, string $codeOrTxn): ?string
    {
        if ($resumeUpload === null) {
            return null;
        }

        $courseFolder = stripos($course, 'mern') !== false
            ? 'mern'
            : (stripos($course, 'php') !== false ? 'php' : (trim($course) === '' ? 'general' : self::slugifySegment($course, 'general', 50)));

        $tierFolder = (strpos($planTier, '3,000') !== false || strpos($planTier, '3000') !== false)
            ? '3000'
            : ((strpos($planTier, '5,000') !== false || strpos($planTier, '5000') !== false) ? '5000' : 'other');

        $relDir    = 'assets/upload/student/' . $courseFolder . '/' . $tierFolder;
        $resumeDir = __DIR__ . '/../' . $relDir;
        if (!is_dir($resumeDir) && !mkdir($resumeDir, 0750, true)) {
            error_log('WeNext resume upload dir creation failed: ' . $resumeDir);
            return null;
        }

        $candidateSlug = self::slugifySegment($fullName, 'student', 40);
        $collegeSlug   = self::slugifySegment($college, 'college', 40);
        $safeFile      = $candidateSlug . '_' . $collegeSlug . '_' . self::slugifySegment($codeOrTxn, 'file', 32) . '.' . $resumeUpload['ext'];
        $destAbs       = $resumeDir . '/' . $safeFile;

        if (!saveCompressedCandidateFile($resumeUpload['tmp_name'], $destAbs)) {
            error_log('WeNext resume upload save failed for ' . $codeOrTxn);
            return null;
        }

        return $relDir . '/' . $safeFile;
    }

    public static function logMail(string $status, string $message): void
    {
        $message = preg_replace('/[\r\n]+/', ' ', $message) ?? $message;
        $entry = '[' . date('Y-m-d H:i:s') . '] ' . $status . ': ' . $message . PHP_EOL;
        $logFile = __DIR__ . '/../private/mail_errors.txt';

        if (file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX) === false) {
            error_log('WeNext mail log could not be written: ' . $entry);
        }
    }

    private static function createConfiguredMailer(string $contextLabel): ?PHPMailer
    {
        $cfg = require __DIR__ . '/../config.php';
        $smtp = $cfg['smtp'] ?? [];
        $privateConfig = __DIR__ . '/../private/smtp_private.php';
        $smtpPassword = is_file($privateConfig) ? require $privateConfig : '';
        if (!is_string($smtpPassword) || $smtpPassword === '') {
            self::logMail('FAILED', 'SMTP password is not configured for ' . $contextLabel);
            return null;
        }

        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = (string) ($smtp['host'] ?? '');
        $mail->SMTPAuth   = true;
        $mail->Username   = (string) ($smtp['username'] ?? '');
        $mail->Password   = $smtpPassword;
        $mail->SMTPSecure = (string) ($smtp['secure'] ?? 'ssl');
        $mail->Port       = (int) ($smtp['port'] ?? 465);
        $mail->Timeout    = 15;
        $mail->CharSet    = 'UTF-8';
        $mail->setFrom((string) ($smtp['username'] ?? ''), 'WeNext · WeKnowTech');

        return $mail;
    }

    public static function sendEnrollmentEmail(string $recipient, string $replyTo, array $details, string $subjectPrefix = 'New Enrollment: '): bool
    {
        $recipient = trim($recipient);
        $replyTo   = trim($replyTo);
        if ($recipient === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL) ||
            $replyTo === '' || !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            self::logMail('FAILED', 'Invalid recipient or reply-to email for ' . ($details['enrollment_code'] ?? 'unknown'));
            return false;
        }

        try {
            $mail = self::createConfiguredMailer((string) ($details['enrollment_code'] ?? 'unknown'));
            if (!$mail) {
                return false;
            }
            $mail->addAddress($recipient);
            $mail->addReplyTo($details['email']);

            $paymentLineHtml = '';
            $paymentLineText = '';
            if (!empty($details['payment_summary'])) {
                $paymentLineHtml = '<p><b>Seat Lock Payment:</b> ' . htmlspecialchars((string) $details['payment_summary'], ENT_QUOTES, 'UTF-8') . '</p>';
                $paymentLineText = 'Seat Lock Payment: ' . $details['payment_summary'] . "\n";
            }

            $mail->isHTML(true);
            $mail->Subject = $subjectPrefix . $details['full_name'];
            $mail->Body = '
              <h3>New student enrolled</h3>
              <p><b>Student ID:</b> ' . htmlspecialchars($details['enrollment_code'], ENT_QUOTES, 'UTF-8') . '</p>
              ' . $paymentLineHtml . '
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
                . $paymentLineText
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
                self::logMail('FAILED', 'Enrollment ' . $details['enrollment_code'] . ': ' . $mail->ErrorInfo);
                return false;
            }

            self::logMail('SENT', 'Enrollment ' . $details['enrollment_code'] . ' accepted by SMTP server.');
            return true;
        } catch (Exception $e) {
            self::logMail('FAILED', 'Enrollment ' . $details['enrollment_code'] . ': ' . $e->getMessage());
            return false;
        }
    }

    public static function sendStudentConfirmationEmail(array $details): bool
    {
        $studentEmail = trim((string) ($details['email'] ?? ''));
        $code         = trim((string) ($details['enrollment_code'] ?? ''));
        $txnid        = trim((string) ($details['txnid'] ?? ''));
        $baseUrl      = rtrim((string) ($details['base_url'] ?? ''), '/');

        if ($studentEmail === '' || !filter_var($studentEmail, FILTER_VALIDATE_EMAIL) || $code === '') {
            return false;
        }

        $portalUrl  = $baseUrl !== '' ? $baseUrl . '/student' : '/student';
        $receiptUrl = $baseUrl !== '' ? $baseUrl . '/payment/receipt?txnid=' . urlencode($txnid) : '/payment/receipt?txnid=' . urlencode($txnid);
        $fullName   = (string) ($details['full_name'] ?? 'Student');
        $course     = (string) ($details['course'] ?? 'WeNext Program');
        $planTier   = (string) ($details['plan_tier'] ?? '');
        $amount     = number_format((float) ($details['amount_inr'] ?? 0), 2);

        try {
            $mail = self::createConfiguredMailer('Student Confirmation ' . $code);
            if (!$mail) {
                return false;
            }
            $mail->addAddress($studentEmail, $fullName);
            $mail->isHTML(true);
            $mail->Subject = 'Seat Confirmed — Your WeNext Student ID: ' . $code;
            $mail->Body = '
              <div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;color:#032A42;line-height:1.6;">
                <h2 style="color:#032A42;margin-bottom:8px;">Your WeNext Seat is Locked!</h2>
                <p>Hi ' . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . ',</p>
                <p>Thank you for confirming your seat in <strong>' . htmlspecialchars($course, ENT_QUOTES, 'UTF-8') . '</strong>. Keep your Student ID below to access your Student Portal and download your receipt anytime.</p>
                <div style="background:#F0F0DC;border:1px solid #DCD8C2;border-radius:10px;padding:16px;margin:18px 0;">
                  <p style="margin:4px 0;"><strong>Student ID:</strong> ' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</p>
                  <p style="margin:4px 0;"><strong>Order Reference:</strong> ' . htmlspecialchars($txnid, ENT_QUOTES, 'UTF-8') . '</p>
                  <p style="margin:4px 0;"><strong>Plan:</strong> ' . htmlspecialchars($planTier !== '' ? $planTier : 'Standard', ENT_QUOTES, 'UTF-8') . '</p>
                  <p style="margin:4px 0;"><strong>Deposit Paid:</strong> &#8377;' . htmlspecialchars($amount, ENT_QUOTES, 'UTF-8') . ' INR</p>
                </div>
                <p>
                  <a href="' . htmlspecialchars($portalUrl, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#032A42;color:#FFFFFF;text-decoration:none;padding:10px 18px;border-radius:8px;font-weight:bold;margin-right:8px;">Open Student Portal</a>
                  <a href="' . htmlspecialchars($receiptUrl, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#F0D8B6;color:#032A42;text-decoration:none;padding:10px 18px;border-radius:8px;font-weight:bold;">Download PDF Receipt</a>
                </p>
              </div>';
            $mail->AltBody = "Your WeNext Seat is Locked!\n"
                . "Student ID: {$code}\n"
                . "Order Reference: {$txnid}\n"
                . "Course: {$course}\n"
                . "Plan: {$planTier}\n"
                . "Deposit Paid: INR {$amount}\n"
                . "Student Portal: {$portalUrl}\n"
                . "Receipt: {$receiptUrl}\n";

            if (!$mail->send()) {
                self::logMail('FAILED', 'Student confirmation ' . $code . ': ' . $mail->ErrorInfo);
                return false;
            }
            self::logMail('SENT', 'Student confirmation ' . $code . ' sent.');
            return true;
        } catch (Exception $e) {
            self::logMail('FAILED', 'Student confirmation ' . $code . ': ' . $e->getMessage());
            return false;
        }
    }

    public static function sendStudentIdRecoveryEmail(string $email, string $fullName, string $enrollmentCode, string $course, string $portalUrl): bool
    {
        $email = trim($email);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $enrollmentCode === '') {
            return false;
        }
        try {
            $mail = self::createConfiguredMailer('Student ID Recovery ' . $enrollmentCode);
            if (!$mail) {
                return false;
            }
            $mail->addAddress($email, $fullName);
            $mail->isHTML(true);
            $mail->Subject = 'Your WeNext Student ID: ' . $enrollmentCode;
            $mail->Body = '
              <div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;color:#032A42;line-height:1.6;">
                <h2 style="margin-bottom:8px;">Your WeNext Student ID</h2>
                <p>Hi ' . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . ',</p>
                <p>Here is your Student ID for <strong>' . htmlspecialchars($course, ENT_QUOTES, 'UTF-8') . '</strong>:</p>
                <p style="font-size:20px;font-weight:bold;background:#F0F0DC;padding:12px 16px;border-radius:8px;display:inline-block;">' . htmlspecialchars($enrollmentCode, ENT_QUOTES, 'UTF-8') . '</p>
                <p><a href="' . htmlspecialchars($portalUrl, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#032A42;color:#fff;text-decoration:none;padding:10px 18px;border-radius:8px;font-weight:bold;">Sign in to Student Portal</a></p>
              </div>';
            $mail->AltBody = "Your WeNext Student ID is: {$enrollmentCode}\nSign in: {$portalUrl}";
            return $mail->send();
        } catch (Exception $e) {
            self::logMail('FAILED', 'ID recovery ' . $enrollmentCode . ': ' . $e->getMessage());
            return false;
        }
    }

    public static function sendUpgradeRequestAdminEmail(array $details): bool
    {
        $cfg = require __DIR__ . '/../config.php';
        $recipient = trim((string) ($cfg['contact']['email'] ?? ''));
        if ($recipient === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $code = (string) ($details['enrollment_code'] ?? '');
        try {
            $mail = self::createConfiguredMailer('Upgrade Request ' . $code);
            if (!$mail) {
                return false;
            }
            $mail->addAddress($recipient);
            if (!empty($details['email']) && filter_var($details['email'], FILTER_VALIDATE_EMAIL)) {
                $mail->addReplyTo((string) $details['email']);
            }
            $mail->isHTML(true);
            $mail->Subject = 'Pro Plan Upgrade Requested: ' . ($details['full_name'] ?? 'Student') . ' (' . $code . ')';
            $mail->Body = '
              <h3>Student Requested Upgrade to ₹5,000 Pro Plan</h3>
              <p><b>Student ID:</b> ' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</p>
              <p><b>Name:</b> ' . htmlspecialchars((string) ($details['full_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</p>
              <p><b>Email:</b> ' . htmlspecialchars((string) ($details['email'] ?? ''), ENT_QUOTES, 'UTF-8') . '</p>
              <p><b>Phone:</b> ' . htmlspecialchars((string) ($details['phone'] ?? ''), ENT_QUOTES, 'UTF-8') . '</p>
              <p><b>Course:</b> ' . htmlspecialchars((string) ($details['course'] ?? ''), ENT_QUOTES, 'UTF-8') . '</p>
              <p><b>Upgrade Difference:</b> ₹' . htmlspecialchars((string) ($details['upgrade_diff'] ?? '2000'), ENT_QUOTES, 'UTF-8') . '</p>
              <p>Approve this request in Admin &rarr; Enrollments once the upgrade fee is confirmed.</p>';
            $mail->AltBody = "Upgrade Requested by {$details['full_name']} ({$code}) for {$details['course']}. Difference: INR {$details['upgrade_diff']}.";
            return $mail->send();
        } catch (Exception $e) {
            self::logMail('FAILED', 'Upgrade request ' . $code . ': ' . $e->getMessage());
            return false;
        }
    }

    public static function sendStudentFeeReminderEmail(string $email, string $fullName, string $code, string $title, string $message, string $portalUrl): bool
    {
        $email = trim($email);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        try {
            $mail = self::createConfiguredMailer('Fee Reminder ' . $code);
            if (!$mail) {
                return false;
            }
            $mail->addAddress($email, $fullName);
            $mail->isHTML(true);
            $mail->Subject = 'WeNext Fee Notice (' . $code . '): ' . $title;
            $mail->Body = '
              <div style="font-family:Arial,sans-serif;max-width:580px;margin:0 auto;color:#032A42;line-height:1.6;">
                <h2 style="margin-bottom:8px;">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h2>
                <p>Hi ' . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . ' (' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '),</p>
                <div style="background:#FEF3C7;border:1px solid #FCD34D;border-radius:10px;padding:14px 16px;margin:14px 0;color:#78350F;">
                  ' . nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8')) . '
                </div>
                <p><a href="' . htmlspecialchars($portalUrl, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#032A42;color:#fff;text-decoration:none;padding:10px 18px;border-radius:8px;font-weight:bold;">View Schedule in Student Portal</a></p>
              </div>';
            $mail->AltBody = "{$title}\n\n{$message}\n\nStudent Portal: {$portalUrl}";
            return $mail->send();
        } catch (Exception $e) {
            self::logMail('FAILED', 'Fee reminder ' . $code . ': ' . $e->getMessage());
            return false;
        }
    }
}
