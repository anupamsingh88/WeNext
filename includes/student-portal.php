<?php
/**
 * Shared helpers for the WeNext Student Portal (/student, /student/dashboard).
 */

require_once __DIR__ . '/course-catalog.php';

function studentCsrfToken(): string
{
    if (empty($_SESSION['student_csrf'])) {
        $_SESSION['student_csrf'] = bin2hex(random_bytes(24));
    }
    return (string) $_SESSION['student_csrf'];
}

function studentVerifyCsrf(?string $token): bool
{
    if (!is_string($token) || $token === '' || empty($_SESSION['student_csrf'])) {
        return false;
    }
    return hash_equals((string) $_SESSION['student_csrf'], $token);
}

function studentNormalizePhone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($digits) > 10) {
        $digits = substr($digits, -10);
    }
    return $digits;
}

function studentResolvePlanBucket(?string $planTier): string
{
    $raw = strtolower(trim((string) ($planTier ?? '')));
    if (strpos($raw, '3000') !== false || strpos($raw, '3,000') !== false || strpos($raw, 'foundation') !== false || strpos($raw, 'basic') !== false) {
        return '3000';
    }
    if (strpos($raw, '5000') !== false || strpos($raw, '5,000') !== false || preg_match('/\bpro\b/', $raw) === 1) {
        return '5000';
    }
    return '3000';
}

function studentDefaultMilestones(string $courseTitle, string $category): array
{
    $track = $category;
    if ($track === '') {
        $lower = strtolower($courseTitle);
        if (strpos($lower, 'design') !== false || strpos($lower, 'graphic') !== false) {
            $track = 'graphics';
        } elseif (strpos($lower, 'office') !== false || strpos($lower, 'computer') !== false || strpos($lower, 'excel') !== false) {
            $track = 'non-technical';
        } else {
            $track = 'technical';
        }
    }

    if ($track === 'graphics') {
        return [
            ['id' => 'm1', 'title' => 'Foundation Layouts & Brand Principles', 'status' => 'pending'],
            ['id' => 'm2', 'title' => 'Pro Tool Suite Setup (Canva Pro / Adobe / Filmora)', 'status' => 'pending'],
            ['id' => 'm3', 'title' => 'AI Video, Voice & Client Brand Kit Build', 'status' => 'pending'],
            ['id' => 'm4', 'title' => 'Portfolio Polish, LinkedIn & ATS Resume Review', 'status' => 'pending'],
        ];
    }

    if ($track === 'non-technical') {
        return [
            ['id' => 'm1', 'title' => 'Office Suite Fluency & Structured Data Workflows', 'status' => 'pending'],
            ['id' => 'm2', 'title' => 'Advanced Excel (XLOOKUP, Pivots & Formula Auditing)', 'status' => 'pending'],
            ['id' => 'm3', 'title' => 'Automated MIS Dashboards, GST & Payroll Workbook', 'status' => 'pending'],
            ['id' => 'm4', 'title' => 'AI Office Automation, LinkedIn & ATS Resume Review', 'status' => 'pending'],
        ];
    }

    return [
        ['id' => 'm1', 'title' => 'Core Stack Fundamentals & Starter Practice Builds', 'status' => 'pending'],
        ['id' => 'm2', 'title' => 'End-to-End System Design & Database Architecture', 'status' => 'pending'],
        ['id' => 'm3', 'title' => 'Production Deployment & AI Prompt-Assisted Workflow', 'status' => 'pending'],
        ['id' => 'm4', 'title' => 'GitHub Portfolio, LinkedIn & ATS Resume Review', 'status' => 'pending'],
    ];
}

function studentDecodeMilestones(?string $json, string $courseTitle, string $category): array
{
    $decoded = is_string($json) && trim($json) !== '' ? json_decode($json, true) : null;
    if (!is_array($decoded) || count($decoded) === 0) {
        return studentDefaultMilestones($courseTitle, $category);
    }

    $clean = [];
    foreach ($decoded as $idx => $item) {
        if (!is_array($item)) {
            continue;
        }
        $title = trim((string) ($item['title'] ?? ''));
        if ($title === '') {
            continue;
        }
        $status = ($item['status'] ?? 'pending') === 'completed' ? 'completed' : 'pending';
        $clean[] = [
            'id'     => trim((string) ($item['id'] ?? ('m' . ($idx + 1)))) ?: ('m' . ($idx + 1)),
            'title'  => $title,
            'status' => $status,
        ];
    }
    return count($clean) > 0 ? $clean : studentDefaultMilestones($courseTitle, $category);
}

function studentPromptPack(string $courseTitle, string $category): array
{
    $track = $category;
    if ($track === '') {
        $lower = strtolower($courseTitle);
        if (strpos($lower, 'design') !== false || strpos($lower, 'graphic') !== false) {
            $track = 'graphics';
        } elseif (strpos($lower, 'office') !== false || strpos($lower, 'computer') !== false) {
            $track = 'non-technical';
        } else {
            $track = 'technical';
        }
    }

    if ($track === 'graphics') {
        return [
            [
                'title'  => 'Brand Identity Brief & Palette Generator',
                'tag'    => 'Branding',
                'prompt' => 'Act as a senior brand director. Create a cohesive visual identity brief for [Client/Brand] targeting [Audience]: suggest 1 primary color, 2 supporting neutrals, 1 accent, font pairing, and 3 packaging/social layout rules.',
            ],
            [
                'title'  => 'Short-Form Ad Reel Script & AI Voice Pacing',
                'tag'    => 'AI Video',
                'prompt' => 'Write a 25-second promotional reel script for [Product] with a 3-second visual hook, 3 concise benefit beats, on-screen caption cues, and natural pause markers for AI voiceover generation.',
            ],
            [
                'title'  => 'Design Critique & Hierarchy Fix',
                'tag'    => 'Review',
                'prompt' => 'Review this poster layout description: [Paste elements]. Identify visual hierarchy conflicts, contrast issues, and give 3 concrete spacing/alignment fixes to make the primary CTA stand out.',
            ],
        ];
    }

    if ($track === 'non-technical') {
        return [
            [
                'title'  => 'XLOOKUP & Multi-Sheet MIS Formula Builder',
                'tag'    => 'Excel MIS',
                'prompt' => 'Write an Excel formula using XLOOKUP and IFERROR to match [Lookup Column] in Sheet1 against [Table] in Sheet2, returning [Target Column] and flagging missing IDs as "Pending Audit". Explain each argument.',
            ],
            [
                'title'  => 'Broken Formula & #REF!/#N/A Debugger',
                'tag'    => 'Auditing',
                'prompt' => 'Diagnose why this Excel formula returns an error: [Paste Formula]. List the top 3 causes (data type mismatch, trailing spaces, range lock) and provide the cleaned, production-safe version.',
            ],
            [
                'title'  => 'Executive Weekly Operations Summary',
                'tag'    => 'Automation',
                'prompt' => 'Turn these raw weekly metrics [Paste Numbers] into a crisp 5-bullet management summary highlighting variance vs target, bottlenecks, and 2 recommended actions.',
            ],
        ];
    }

    return [
        [
            'title'  => 'System Architecture & Schema Review',
            'tag'    => 'System Design',
            'prompt' => 'Design a normalized MySQL schema and REST/PHP endpoint map for [Feature Name]. Include primary/foreign keys, indexes for frequent queries, and edge-case validation rules.',
        ],
        [
            'title'  => 'Root-Cause Bug & Security Audit',
            'tag'    => 'Debugging',
            'prompt' => 'Analyze this code snippet for SQL injection, XSS, race conditions, and logic bugs: [Paste Code]. Return only concrete fixes with brief explanations of why each change is safer.',
        ],
        [
            'title'  => 'ATS Project Bullet & GitHub README Polisher',
            'tag'    => 'Career',
            'prompt' => 'Rewrite this project description [Paste Notes] into 3 high-impact, action-verb resume bullets quantifying scale, architecture choices, and measurable outcomes.',
        ],
    ];
}

function studentEnsureProProfile(mysqli $conn, int $enrollmentId, string $courseTitle, string $category): array
{
    $stmt = $conn->prepare('SELECT * FROM student_pro_profiles WHERE enrollment_id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $enrollmentId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            return $row;
        }
    }

    $defaultMilestones = json_encode(studentDefaultMilestones($courseTitle, $category), JSON_UNESCAPED_UNICODE);
    $ins = $conn->prepare('INSERT IGNORE INTO student_pro_profiles (enrollment_id, milestones_json) VALUES (?, ?)');
    if ($ins) {
        $ins->bind_param('is', $enrollmentId, $defaultMilestones);
        $ins->execute();
        $ins->close();
    }

    $stmt2 = $conn->prepare('SELECT * FROM student_pro_profiles WHERE enrollment_id = ? LIMIT 1');
    if ($stmt2) {
        $stmt2->bind_param('i', $enrollmentId);
        $stmt2->execute();
        $row2 = $stmt2->get_result()->fetch_assoc();
        $stmt2->close();
        if ($row2) {
            return $row2;
        }
    }

    return [
        'enrollment_id' => $enrollmentId,
        'upgrade_status' => 'none',
        'upgrade_requested_at' => null,
        'upgrade_approved_at' => null,
        'upgrade_fee_collected_inr' => '0.00',
        'upgrade_notes' => null,
        'pro_tools_status' => 'pending',
        'pro_tools_notes' => null,
        'linkedin_url' => null,
        'ats_resume_status' => 'not_submitted',
        'mentor_feedback' => null,
        'milestones_json' => $defaultMilestones,
        'nudge_dismissed_at' => null,
    ];
}

function studentFindCourseMeta(mysqli $conn, string $courseInput): ?array
{
    $raw = trim($courseInput);
    if ($raw === '') {
        return null;
    }

    $baseSelect = "SELECT c.id, c.title, c.slug, ct.slug AS category, c.category AS category_id,
                          c.duration, c.short_description, c.description, c.syllabus,
                          cfb.fee_inr AS fee_basic, cfp.fee_inr AS fee_pro,
                          cfb.plan_details AS plan_basic, cfp.plan_details AS plan_pro
                   FROM courses c
                   INNER JOIN course_types ct ON ct.id = c.category
                   LEFT JOIN course_fees cfb ON cfb.course_id = c.id AND cfb.plan_type = 'basic'
                   LEFT JOIN course_fees cfp ON cfp.course_id = c.id AND cfp.plan_type = 'pro'";

    if (ctype_digit($raw) && (int) $raw > 0) {
        $cid = (int) $raw;
        $stmt = $conn->prepare($baseSelect . ' WHERE c.id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $cid);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return $row;
            }
        }
    }

    $stmt = $conn->prepare($baseSelect . ' WHERE LOWER(TRIM(c.title)) = LOWER(?) LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('s', $raw);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            return $row;
        }
    }

    $all = $conn->query($baseSelect . ' ORDER BY c.id ASC');
    if ($all) {
        while ($c = $all->fetch_assoc()) {
            $cTitle = trim((string) ($c['title'] ?? ''));
            if ($cTitle !== '' && stripos($raw, $cTitle) === 0) {
                return $c;
            }
        }
    }

    return null;
}

function studentLoginLookup(mysqli $conn, string $userId, string $password): ?array
{
    $userTrim = trim($userId);
    $passTrim = trim($password);
    if ($userTrim === '' || $passTrim === '') {
        return null;
    }

    $isEmail = strpos($userTrim, '@') !== false;
    $emailLower = strtolower($userTrim);
    $phoneNorm = studentNormalizePhone($userTrim);

    if (!$isEmail && strlen($phoneNorm) < 10) {
        return null;
    }

    $baseSelect = "SELECT e.*,
                          o.txnid,
                          o.payu_mihpayid,
                          o.amount_inr,
                          o.paid_at,
                          o.gateway_mode
                   FROM enrollments e
                   INNER JOIN seat_orders o
                     ON o.enrollment_id = e.id
                    AND o.status = 'paid'
                    AND o.needs_manual_refund = 0";

    $row = null;
    if ($isEmail) {
        $stmt = $conn->prepare($baseSelect . ' WHERE LOWER(TRIM(e.email)) = ? ORDER BY o.id DESC LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $emailLower);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    } else {
        $likePhone = '%' . $phoneNorm;
        $stmt = $conn->prepare($baseSelect . " WHERE REGEXP_REPLACE(COALESCE(e.phone, ''), '[^0-9]', '') LIKE ? ORDER BY o.id DESC LIMIT 10");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $likePhone);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($candidate = $res->fetch_assoc()) {
            if (studentNormalizePhone((string) ($candidate['phone'] ?? '')) === $phoneNorm) {
                $row = $candidate;
                break;
            }
        }
        $stmt->close();
    }

    if (!$row) {
        return null;
    }

    $storedPw = (string) ($row['portal_password'] ?? '');
    if ($storedPw !== '') {
        if (!hash_equals($storedPw, $passTrim)) {
            return null;
        }
        $row['_needs_password_change'] = false;
    } else {
        $enrollCode = strtoupper(trim((string) ($row['enrollment_code'] ?? '')));
        if ($enrollCode === '' || strtoupper($passTrim) !== $enrollCode) {
            return null;
        }
        $row['_needs_password_change'] = true;
    }

    return $row;
}

/**
 * Sets or updates the student's portal password.
 *
 * @return array{ok: bool, message: string}
 */
function studentUpdatePortalPassword(mysqli $conn, int $enrollmentId, string $newPassword): array
{
    $pw = trim($newPassword);
    if (strlen($pw) < 6) {
        return ['ok' => false, 'message' => 'Password must be at least 6 characters long.'];
    }
    if (strlen($pw) > 128) {
        return ['ok' => false, 'message' => 'Password is too long.'];
    }

    // Self-heal schema in case column was not yet migrated on this DB
    $chkCol = $conn->query("SHOW COLUMNS FROM enrollments LIKE 'portal_password'");
    if ($chkCol && $chkCol->num_rows === 0) {
        $conn->query('ALTER TABLE enrollments ADD COLUMN portal_password VARCHAR(255) DEFAULT NULL');
    }
    $chkAt = $conn->query("SHOW COLUMNS FROM enrollments LIKE 'password_changed_at'");
    if ($chkAt && $chkAt->num_rows === 0) {
        $conn->query('ALTER TABLE enrollments ADD COLUMN password_changed_at DATETIME DEFAULT NULL');
    }

    $stmt = $conn->prepare('UPDATE enrollments SET portal_password = ?, password_changed_at = NOW() WHERE id = ? LIMIT 1');
    if (!$stmt) {
        error_log('WeNext studentUpdatePortalPassword prepare failed: ' . $conn->error);
        return ['ok' => false, 'message' => 'Could not update password.'];
    }
    $stmt->bind_param('si', $pw, $enrollmentId);
    $ok = $stmt->execute();
    if (!$ok) {
        error_log('WeNext studentUpdatePortalPassword execute failed: ' . $stmt->error);
    }
    $stmt->close();

    return $ok
        ? ['ok' => true, 'message' => 'Password updated! You can now sign in with your new password anytime.']
        : ['ok' => false, 'message' => 'Could not save new password. Please try again.'];
}

function studentFetchAuthenticatedProfile(mysqli $conn, int $enrollmentId): ?array
{
    if ($enrollmentId <= 0) {
        return null;
    }

    $sql = "SELECT e.*,
                   c.title AS course_title,
                   cf.plan_type AS resolved_plan_type,
                   cf.display_name AS plan_tier,
                   o.txnid,
                   o.payu_mihpayid,
                   o.amount_inr,
                   o.paid_at,
                   o.gateway_mode
            FROM enrollments e
            LEFT JOIN courses c ON c.id = e.course
            LEFT JOIN course_fees cf ON cf.id = e.fee_id
            INNER JOIN seat_orders o
              ON o.enrollment_id = e.id
             AND o.status = 'paid'
             AND o.needs_manual_refund = 0
            WHERE e.id = ?
            ORDER BY o.id DESC
            LIMIT 1";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $enrollmentId);
    $stmt->execute();
    $student = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$student) {
        return null;
    }

    $courseDisplay = trim((string) ($student['course_title'] ?? ''));
    $courseMeta = studentFindCourseMeta($conn, $courseDisplay !== '' ? $courseDisplay : (string) ($student['course'] ?? ''));
    if ($courseDisplay === '' && !empty($courseMeta['title'])) {
        $courseDisplay = (string) $courseMeta['title'];
    }
    if ($courseDisplay !== '') {
        $student['course'] = $courseDisplay;
    }
    $category = (string) ($courseMeta['category'] ?? '');
    $slug = (string) ($courseMeta['slug'] ?? '');
    $proProfile = studentEnsureProProfile($conn, $enrollmentId, $courseDisplay, $category);

    $feeBasic = (int) ($courseMeta['fee_basic'] ?? 3000) ?: 3000;
    $feePro = (int) ($courseMeta['fee_pro'] ?? 5000) ?: 5000;
    $planBucket = ($student['resolved_plan_type'] ?? '') === 'pro'
        ? '5000'
        : (($student['resolved_plan_type'] ?? '') === 'basic' ? '3000' : studentResolvePlanBucket($student['plan_tier'] ?? ''));
    $monthlyFee = $planBucket === '5000' ? $feePro : $feeBasic;
    $seatLockPaid = (float) ($student['amount_inr'] ?? 0);

    return [
        'student'         => $student,
        'course_meta'     => $courseMeta,
        'category'        => $category,
        'slug'            => $slug,
        'plan_bucket'     => $planBucket,
        'fee_basic'       => $feeBasic,
        'fee_pro'         => $feePro,
        'monthly_fee'     => $monthlyFee,
        'total_3m_fee'    => $monthlyFee * 3,
        'upgrade_diff'    => max(0, $feePro - $feeBasic),
        'basic_bullets'   => parsePlanBullets($courseMeta['plan_basic'] ?? '', $slug, 'basic', $category),
        'pro_bullets'     => parsePlanBullets($courseMeta['plan_pro'] ?? '', $slug, 'pro', $category),
        'pro_profile'     => $proProfile,
        'milestones'      => studentDecodeMilestones($proProfile['milestones_json'] ?? '', (string) ($student['course'] ?? ''), $category),
        'schedule'        => studentComputeMonthlySchedule($student, $proProfile, $monthlyFee, $seatLockPaid, $courseMeta),
        'notifications'   => studentFetchNotifications($conn, $enrollmentId),
        'profile_requests' => studentFetchProfileRequests($conn, $enrollmentId),
    ];
}

function studentProfileFieldLabels(): array
{
    return [
        'profile_photo'    => 'Profile Photo',
        'phone'            => 'Mobile Number',
        'Current_location' => 'City / Location',
        'college'          => 'College / Institute',
        'current_status'   => 'Current Status',
    ];
}

function studentFetchProfileRequests(mysqli $conn, int $enrollmentId): array
{
    $rows = [];
    $stmt = $conn->prepare('SELECT id, status, previous_data_json, requested_data_json, admin_note, reviewed_by, reviewed_at, created_at FROM student_profile_requests WHERE enrollment_id = ? ORDER BY id DESC LIMIT 20');
    if ($stmt) {
        $stmt->bind_param('i', $enrollmentId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $r['previous']  = json_decode((string) ($r['previous_data_json'] ?? '{}'), true) ?: [];
            $r['requested'] = json_decode((string) ($r['requested_data_json'] ?? '{}'), true) ?: [];
            $rows[] = $r;
        }
        $stmt->close();
    }
    return $rows;
}

function studentHandleAvatarUpload(array $file, string $studentCode): array
{
    $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'error' => null];
    }
    if ($err !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'error' => 'Photo upload failed. Please try a smaller image.'];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 2 * 1024 * 1024) {
        return ['ok' => false, 'path' => null, 'error' => 'Profile photo must be under 2 MB.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'path' => null, 'error' => 'Invalid upload source.'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string) finfo_file($finfo, $tmp) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $extMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($extMap[$mime])) {
        return ['ok' => false, 'path' => null, 'error' => 'Only JPG, PNG, or WEBP images are allowed.'];
    }

    $relDir = 'assets/upload/student/avatars';
    $absDir = dirname(__DIR__) . '/' . $relDir;
    if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
        return ['ok' => false, 'path' => null, 'error' => 'Could not prepare upload directory.'];
    }

    $safeCode = preg_replace('/[^a-zA-Z0-9_-]/', '', $studentCode) ?: 'student';
    $filename = strtolower($safeCode) . '_' . bin2hex(random_bytes(8)) . '.' . $extMap[$mime];
    $destAbs = $absDir . '/' . $filename;
    if (!move_uploaded_file($tmp, $destAbs)) {
        return ['ok' => false, 'path' => null, 'error' => 'Could not save uploaded photo.'];
    }

    return ['ok' => true, 'path' => $relDir . '/' . $filename, 'error' => null];
}

function studentFetchNotifications(mysqli $conn, int $enrollmentId): array
{
    $rows = [];
    $stmt = $conn->prepare('SELECT id, title, message, type, is_read, created_at FROM student_notifications WHERE enrollment_id = ? ORDER BY id DESC LIMIT 20');
    if ($stmt) {
        $stmt->bind_param('i', $enrollmentId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        $stmt->close();
    }
    return $rows;
}

function studentComputeMonthlySchedule(array $student, array $proProfile, int $monthlyFee, float $seatLockPaid, ?array $courseMeta = null): array
{
    // Priority: 1) per-student override, 2) course-level batch start date, 3) null (waiting for admin)
    $rawStart = trim((string) ($proProfile['batch_start_date'] ?? ''));
    if ($rawStart === '' && $courseMeta) {
        $rawStart = trim((string) ($courseMeta['batch_start_date'] ?? ''));
    }

    $todayDt = new DateTimeImmutable('today');
    $startDt = null;
    if ($rawStart !== '') {
        try {
            $startDt = new DateTimeImmutable($rawStart);
        } catch (Throwable $e) {
            $startDt = null;
        }
    }

    if ($startDt === null) {
        $batchState = 'not_scheduled';
        $elapsedLabel = 'Batch date TBA';
        $batchBadge = 'TBA';
        $batchProgressPct = 0;
        $daysElapsed = 0;
        $monthsElapsed = 0;
    } elseif ($todayDt < $startDt) {
        $batchState = 'upcoming';
        $daysUntil = max(1, (int) $todayDt->diff($startDt)->days);
        $elapsedLabel = 'Starts in ' . $daysUntil . ' day' . ($daysUntil === 1 ? '' : 's') . ' (' . $startDt->format('d M Y') . ')';
        $batchBadge = $daysUntil . 'd left';
        $batchProgressPct = 0;
        $daysElapsed = 0;
        $monthsElapsed = 0;
    } else {
        $batchState = 'active';
        $daysElapsed = min(90, max(1, (int) $todayDt->diff($startDt)->days + 1));
        $monthsElapsed = (int) floor(($daysElapsed - 1) / 30);
        $elapsedLabel = 'Day ' . $daysElapsed . ' of 90';
        $batchBadge = 'Day ' . $daysElapsed;
        $batchProgressPct = min(100, (int) round(($daysElapsed / 90) * 100));
    }

    $months = [];
    $totalPaidAll = $seatLockPaid;
    $overdueCount = 0;
    $dueNowAmount = 0.0;

    for ($i = 1; $i <= 3; $i++) {
        $dueDt = $startDt ? ($i === 1 ? $startDt : $startDt->modify('+' . ($i - 1) . ' month')) : null;
        $statusKey = 'm' . $i . '_status';
        $paidKey   = 'm' . $i . '_paid_inr';
        $paidAtKey = 'm' . $i . '_paid_at';

        $dbStatus = (string) ($proProfile[$statusKey] ?? ($i === 1 ? 'due' : 'upcoming'));
        $recordedPaid = (float) ($proProfile[$paidKey] ?? 0);
        $creditApplied = $i === 1 ? $seatLockPaid : 0.0;
        $monthTotalPaid = $recordedPaid + $creditApplied;
        $totalPaidAll += $recordedPaid;

        $remaining = max(0.0, (float) $monthlyFee - $monthTotalPaid);
        if ($dbStatus === 'paid' || $remaining <= 0.01) {
            $effectiveStatus = 'paid';
        } elseif ($batchState === 'not_scheduled' || $batchState === 'upcoming') {
            $effectiveStatus = ($i === 1) ? 'due' : 'upcoming';
            if ($i === 1) {
                $dueNowAmount += $remaining;
            }
        } elseif ($dueDt !== null && $todayDt >= $dueDt) {
            $effectiveStatus = ($todayDt > $dueDt) ? 'overdue' : 'due';
            $overdueCount++;
            $dueNowAmount += $remaining;
        } else {
            $effectiveStatus = $dbStatus === 'due' ? 'due' : 'upcoming';
            if ($effectiveStatus === 'due') {
                $dueNowAmount += $remaining;
            }
        }

        $months[] = [
            'month_no'        => $i,
            'label'           => 'Month ' . $i,
            'due_date'        => $dueDt ? $dueDt->format('Y-m-d') : '',
            'due_date_fmt'    => $dueDt ? $dueDt->format('d M Y') : ($i === 1 ? 'Before Batch Starts' : 'Month ' . $i . ' Start'),
            'monthly_fee'     => (float) $monthlyFee,
            'seat_credit'     => $creditApplied,
            'recorded_paid'   => $recordedPaid,
            'remaining'       => $remaining,
            'status'          => $effectiveStatus,
            'paid_at'         => (string) ($proProfile[$paidAtKey] ?? ''),
        ];
    }

    return [
        'batch_state'        => $batchState,
        'batch_start_date'   => $startDt ? $startDt->format('Y-m-d') : '',
        'batch_start_fmt'    => $startDt ? $startDt->format('d M Y') : 'To Be Announced',
        'elapsed_label'      => $elapsedLabel,
        'batch_badge'        => $batchBadge,
        'batch_progress_pct' => $batchProgressPct,
        'days_elapsed'       => $daysElapsed,
        'months_elapsed'     => $monthsElapsed,
        'months'             => $months,
        'total_program'      => (float) ($monthlyFee * 3),
        'total_paid'         => $totalPaidAll,
        'total_remaining'    => max(0.0, ($monthlyFee * 3) - $totalPaidAll),
        'overdue_count'      => $overdueCount,
        'due_now_amount'     => $dueNowAmount,
    ];
}

/**
 * Resolves a fee transaction ID from txnid, payment_link_id, or payu_mihpayid.
 */
function studentResolveFeeTxnId(mysqli $conn, string $ref): string
{
    $ref = trim($ref);
    if ($ref === '') {
        return '';
    }
    $stmt = $conn->prepare(
        'SELECT txnid FROM student_fee_payments
         WHERE txnid = ? OR payment_link_id = ? OR payu_mihpayid = ?
         ORDER BY id DESC LIMIT 1'
    );
    if (!$stmt) {
        return $ref;
    }
    $stmt->bind_param('sss', $ref, $ref, $ref);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return !empty($row['txnid']) ? (string) $row['txnid'] : $ref;
}

/**
 * Lists all portal fee payments for a student (newest first).
 */
function studentFetchFeePayments(mysqli $conn, int $enrollmentId): array
{
    $rows = [];
    $stmt = $conn->prepare(
        'SELECT id, txnid, month_no, amount_inr, gateway_mode, status, payu_mihpayid, paid_at, created_at
         FROM student_fee_payments
         WHERE enrollment_id = ?
         ORDER BY id DESC LIMIT 50'
    );
    if ($stmt) {
        $stmt->bind_param('i', $enrollmentId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        $stmt->close();
    }
    return $rows;
}

/**
 * Creates a PayU order for a student's monthly fee installment inside the Student Portal.
 * Enforces advisory locking and prevents duplicate/concurrent charges for the same month.
 *
 * @return array{ok: bool, message: string, txnid?: string, checkout?: array, payment_link_url?: string}
 */
function studentCreateFeePaymentOrder(mysqli $conn, array $student, int $monthNo, float $amountInr): array
{
    require_once __DIR__ . '/EnrollmentValidator.php';
    require_once __DIR__ . '/payment/PayUConfig.php';
    require_once __DIR__ . '/payment/PayUClient.php';

    if (!PayUConfig::isConfigured()) {
        return ['ok' => false, 'message' => 'Online payment gateway is not configured yet. Please contact the admissions team.'];
    }
    if ($monthNo < 1 || $monthNo > 3 || $amountInr <= 0) {
        return ['ok' => false, 'message' => 'Invalid fee installment selected.'];
    }

    $enrollmentId = (int) ($student['id'] ?? 0);
    $lockName = 'fee-lock-' . $enrollmentId . '-' . $monthNo;
    if (!EnrollmentValidator::acquireLock($conn, $lockName, 5)) {
        return ['ok' => false, 'message' => 'Another payment attempt for Month ' . $monthNo . ' is in progress. Please wait a few seconds.'];
    }

    try {
        // Check for recent active/pending payment for this enrollment + month
        $chk = $conn->prepare(
            "SELECT * FROM student_fee_payments
             WHERE enrollment_id = ? AND month_no = ? AND status IN ('created', 'pending')
               AND created_at >= DATE_SUB(NOW(), INTERVAL 20 MINUTE)
             ORDER BY id DESC LIMIT 1"
        );
        $existing = null;
        if ($chk) {
            $chk->bind_param('ii', $enrollmentId, $monthNo);
            $chk->execute();
            $existing = $chk->get_result()->fetch_assoc();
            $chk->close();
        }

        if ($existing) {
            $verify = PayUClient::verifyPayment((string) $existing['txnid']);
            if ($verify['ok'] && $verify['verified_paid']) {
                studentHandleFeeGatewayCallback($conn, (string) $existing['txnid'], ['mihpayid' => $verify['mihpayid']]);
                return ['ok' => false, 'message' => 'Your Month ' . $monthNo . ' payment (Order: ' . $existing['txnid'] . ') was just confirmed! Please refresh to view your receipt.'];
            }
            if ($existing['status'] === 'pending') {
                return ['ok' => false, 'message' => 'A payment for Month ' . $monthNo . ' is currently pending bank confirmation (Order: ' . $existing['txnid'] . ').'];
            }
            // Mark stale 'created' attempt as failed before issuing a fresh order
            $expireStmt = $conn->prepare("UPDATE student_fee_payments SET status = 'failed' WHERE id = ? AND status = 'created'");
            if ($expireStmt) {
                $expireStmt->bind_param('i', $existing['id']);
                $expireStmt->execute();
                $expireStmt->close();
            }
        }

        $txnid = 'WKTFEE' . date('YmdHis') . strtoupper(bin2hex(random_bytes(3)));
        $mode  = PayUConfig::mode();
        $amt   = round($amountInr, 2);

        $ins = $conn->prepare(
            "INSERT INTO student_fee_payments (txnid, enrollment_id, month_no, amount_inr, gateway_mode, status)
             VALUES (?, ?, ?, ?, ?, 'created')"
        );
        if (!$ins) {
            return ['ok' => false, 'message' => 'Could not initialize fee payment. Please try again.'];
        }
        $ins->bind_param('siids', $txnid, $enrollmentId, $monthNo, $amt, $mode);
        if (!$ins->execute()) {
            $ins->close();
            return ['ok' => false, 'message' => 'Could not save fee payment order.'];
        }
        $ins->close();

        $orderRow = [
            'txnid'      => $txnid,
            'full_name'  => (string) ($student['full_name'] ?? 'Student'),
            'email'      => (string) ($student['email'] ?? ''),
            'phone'      => (string) ($student['phone'] ?? ''),
            'course'     => trim((string) ($student['course'] ?? 'Program')) . ' - Month ' . $monthNo . ' Fee',
            'plan_tier'  => (string) ($student['plan_tier'] ?? ''),
            'amount_inr' => $amt,
            'expires_at' => date('Y-m-d H:i:s', time() + 900),
        ];

        if (PayUConfig::useHostedCheckout()) {
            return [
                'ok'       => true,
                'message'  => 'Redirecting to PayU...',
                'txnid'    => $txnid,
                'checkout' => PayUClient::buildHostedCheckoutPayload($orderRow),
            ];
        }

        $link = PayUClient::createPaymentLink($orderRow);
        if (!$link['ok']) {
            return ['ok' => false, 'message' => 'Could not create PayU payment link: ' . $link['error']];
        }

        $upd = $conn->prepare('UPDATE student_fee_payments SET payment_link_id = ?, payment_link_url = ? WHERE txnid = ?');
        if ($upd) {
            $upd->bind_param('sss', $link['payment_link_id'], $link['payment_link_url'], $txnid);
            $upd->execute();
            $upd->close();
        }

        return [
            'ok'               => true,
            'message'          => 'Redirecting to PayU...',
            'txnid'            => $txnid,
            'payment_link_url' => $link['payment_link_url'],
        ];
    } finally {
        EnrollmentValidator::releaseLock($conn, $lockName);
    }
}

/**
 * Verifies and records a Student Portal monthly fee payment (idempotent).
 *
 * @return array{ok: bool, status: string, message: string, month_no?: int, amount_inr?: float}
 */
function studentHandleFeeGatewayCallback(mysqli $conn, string $txnid, array $postData = []): array
{
    require_once __DIR__ . '/payment/PayUConfig.php';
    require_once __DIR__ . '/payment/PayUClient.php';

    $txnid = trim($txnid);
    if ($txnid === '') {
        return ['ok' => false, 'status' => 'invalid', 'message' => 'Missing fee transaction ID.'];
    }

    if (!empty($postData['hash']) && PayUConfig::hasKeyAndSalt()) {
        if (!PayUClient::verifyResponseHash($postData, PayUConfig::merchantKey(), PayUConfig::merchantSalt())) {
            return ['ok' => false, 'status' => 'invalid_signature', 'message' => 'Payment signature verification failed.'];
        }
    }

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare('SELECT * FROM student_fee_payments WHERE txnid = ? LIMIT 1 FOR UPDATE');
        $stmt->bind_param('s', $txnid);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            $conn->rollback();
            return ['ok' => false, 'status' => 'not_found', 'message' => 'Fee payment order not found.'];
        }

        $monthNo = (int) $row['month_no'];
        $amtInr  = (float) $row['amount_inr'];
        if ($row['status'] === 'paid') {
            $conn->commit();
            return ['ok' => true, 'status' => 'paid', 'message' => "Month {$monthNo} fee is already recorded as paid.", 'month_no' => $monthNo, 'amount_inr' => $amtInr];
        }

        $verify = PayUClient::verifyPayment($txnid);
        $mihpayid = $verify['mihpayid'] !== '' ? $verify['mihpayid'] : trim((string) ($postData['mihpayid'] ?? ''));

        if ($verify['ok'] && $verify['verified_paid']) {
            if ((float) $verify['amount'] + 0.01 < $amtInr) {
                $updFail = $conn->prepare("UPDATE student_fee_payments SET status = 'failed', payu_mihpayid = ? WHERE id = ?");
                $updFail->bind_param('si', $mihpayid, $row['id']);
                $updFail->execute();
                $updFail->close();
                $conn->commit();
                return ['ok' => false, 'status' => 'failed', 'message' => 'Payment amount mismatch.'];
            }

            $updPay = $conn->prepare("UPDATE student_fee_payments SET status = 'paid', payu_mihpayid = ?, paid_at = NOW() WHERE id = ?");
            $updPay->bind_param('si', $mihpayid, $row['id']);
            $updPay->execute();
            $updPay->close();

            if ($monthNo >= 1 && $monthNo <= 3) {
                $paidCol   = 'm' . $monthNo . '_paid_inr';
                $statusCol = 'm' . $monthNo . '_status';
                $dateCol   = 'm' . $monthNo . '_paid_at';

                // Determine monthly fee & seat-lock credit so partial payments don't falsely mark 'paid'
                $enrollStmt = $conn->prepare(
                    "SELECT e.course, e.plan_tier, COALESCE(o.amount_inr, 0) AS seat_lock_paid
                     FROM enrollments e
                     LEFT JOIN seat_orders o ON o.enrollment_id = e.id AND o.status = 'paid' AND o.needs_manual_refund = 0
                     WHERE e.id = ?
                     ORDER BY o.id DESC LIMIT 1"
                );
                $monthlyFee = 3000.0;
                $seatCredit = 0.0;
                if ($enrollStmt) {
                    $enrollStmt->bind_param('i', $row['enrollment_id']);
                    $enrollStmt->execute();
                    $eRow = $enrollStmt->get_result()->fetch_assoc();
                    $enrollStmt->close();
                    if ($eRow) {
                        $cMeta = studentFindCourseMeta($conn, (string) ($eRow['course'] ?? ''));
                        $bucket = studentResolvePlanBucket($eRow['plan_tier'] ?? '');
                        $monthlyFee = $bucket === '5000'
                            ? (float) (($cMeta['fee_pro'] ?? 5000) ?: 5000)
                            : (float) (($cMeta['fee_basic'] ?? 3000) ?: 3000);
                        $seatCredit = ($monthNo === 1) ? (float) ($eRow['seat_lock_paid'] ?? 0) : 0.0;
                    }
                }

                $curPaidStmt = $conn->prepare("SELECT {$paidCol} AS cur_paid, {$statusCol} AS cur_status FROM student_pro_profiles WHERE enrollment_id = ? LIMIT 1");
                $curPaid = 0.0;
                $curStatus = $monthNo === 1 ? 'due' : 'upcoming';
                if ($curPaidStmt) {
                    $curPaidStmt->bind_param('i', $row['enrollment_id']);
                    $curPaidStmt->execute();
                    $pRow = $curPaidStmt->get_result()->fetch_assoc();
                    $curPaidStmt->close();
                    if ($pRow) {
                        $curPaid = (float) ($pRow['cur_paid'] ?? 0);
                        $curStatus = (string) ($pRow['cur_status'] ?? $curStatus);
                    }
                }

                $newPaid = $curPaid + $amtInr;
                $isFullyPaid = ($newPaid + $seatCredit) >= ($monthlyFee - 0.01);
                $nextStatus = $isFullyPaid ? 'paid' : $curStatus;

                $updPro = $conn->prepare(
                    "UPDATE student_pro_profiles
                     SET {$paidCol} = ?, {$statusCol} = ?, {$dateCol} = CURDATE()
                     WHERE enrollment_id = ?"
                );
                if ($updPro) {
                    $updPro->bind_param('dsi', $newPaid, $nextStatus, $row['enrollment_id']);
                    $updPro->execute();
                    $updPro->close();
                }
            }

            $conn->commit();
            return [
                'ok'         => true,
                'status'     => 'paid',
                'message'    => "Month {$monthNo} fee (₹" . number_format($amtInr, 2) . ") paid and credited successfully!",
                'month_no'   => $monthNo,
                'amount_inr' => $amtInr,
            ];
        }

        $gwStatus = $verify['ok'] ? $verify['gateway_status'] : strtolower(trim((string) ($postData['status'] ?? '')));
        $newStatus = in_array($gwStatus, ['pending', 'in progress', 'initiated', 'auth'], true) || !$verify['ok'] ? 'pending' : 'failed';
        $upd = $conn->prepare('UPDATE student_fee_payments SET status = ?, payu_mihpayid = COALESCE(NULLIF(?, \'\'), payu_mihpayid) WHERE id = ?');
        $upd->bind_param('ssi', $newStatus, $mihpayid, $row['id']);
        $upd->execute();
        $upd->close();
        $conn->commit();

        return [
            'ok'      => false,
            'status'  => $newStatus,
            'message' => $newStatus === 'pending' ? 'Fee payment is pending confirmation from PayU.' : 'Fee payment was not completed.',
        ];
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('WeNext studentHandleFeeGatewayCallback error: ' . $e->getMessage());
        return ['ok' => false, 'status' => 'error', 'message' => 'Could not verify fee payment.'];
    }
}
