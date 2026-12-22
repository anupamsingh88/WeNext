<?php
session_start();
/* ===== DOWNLOAD-RESUME.PHP (ADMIN) ===== */

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/media-optimizer.php';

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(400);
    exit('Invalid enrollment ID.');
}

$stmt = $conn->prepare('SELECT enrollment_code, full_name, resume_path FROM enrollments WHERE id = ? LIMIT 1');
if (!$stmt) {
    http_response_code(500);
    exit('Database error.');
}
$stmt->bind_param('i', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$relPath = trim((string) ($row['resume_path'] ?? ''));
if (!$row || $relPath === '') {
    http_response_code(404);
    exit('Resume not found.');
}

$allowedRoots = array_filter([
    realpath(__DIR__ . '/../assets/upload/student'),
]);
$targetFile = realpath(__DIR__ . '/../' . ltrim($relPath, '/\\'));

$isInsideAllowedRoot = false;
if ($targetFile !== false && is_file($targetFile)) {
    foreach ($allowedRoots as $root) {
        if (strpos($targetFile, $root . DIRECTORY_SEPARATOR) === 0) {
            $isInsideAllowedRoot = true;
            break;
        }
    }
}

if (!$isInsideAllowedRoot) {
    http_response_code(404);
    exit('Resume file missing.');
}

$ext = strtolower(pathinfo($targetFile, PATHINFO_EXTENSION));
$mimeMap = [
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
];
$mime = $mimeMap[$ext] ?? 'application/octet-stream';

$safeCode = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($row['enrollment_code'] ?? 'WKT'));
$safeName = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) ($row['full_name'] ?? 'Student'));
$downloadName = trim($safeCode . '_' . $safeName, '_') . '_Resume.' . ($ext ?: 'pdf');
$isPreview = isset($_GET['preview']) && $_GET['preview'] === '1' && $ext === 'pdf';

$content = readPossiblyCompressedFile($targetFile);
if ($content === null) {
    http_response_code(500);
    exit('Could not read resume file.');
}

header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . $mime);
header('Content-Disposition: ' . ($isPreview ? 'inline' : 'attachment') . '; filename="' . $downloadName . '"');
header('Content-Length: ' . strlen($content));
header('Cache-Control: private, no-store, max-age=0');

echo $content;
exit;
