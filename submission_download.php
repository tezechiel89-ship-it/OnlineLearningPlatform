<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/helpers.php';

require_login();
require_active_user();

if (!isset($_GET['submission_id'])) {
    http_response_code(400);
    exit('Missing submission_id');
}

$pdo = db();
$submissionId = (int)($_GET['submission_id'] ?? 0);
if ($submissionId <= 0) {
    http_response_code(400);
    exit('Invalid submission_id');
}

$u = current_user();
assert($u !== null);
$role = (string)$u['role'];
$uid = (int)$u['id'];

$stmt = $pdo->prepare("
  SELECT s.id AS submission_id,
         s.assignment_id,
         s.student_id,
         s.file_name,
         s.mime_type,
         s.file_blob,
         a.course_id,
         a.teacher_id
  FROM assignment_submissions s
  JOIN assignments a ON a.id = s.assignment_id
  WHERE s.id = :sid
  LIMIT 1
");
$stmt->execute([':sid' => $submissionId]);
$s = $stmt->fetch();

if (!$s) {
    http_response_code(404);
    exit('Submission not found');
}

// Basic course permission check: assignment -> course.
if ($role === 'admin') {
    $allowed = true;
} elseif ($role === 'student') {
    $allowed = ((int)$s['student_id'] === $uid);
} elseif ($role === 'teacher') {
    $allowed = ((int)$s['teacher_id'] === $uid);
} else {
    $allowed = false;
}

if (!$allowed) {
    http_response_code(403);
    exit('Access denied');
}

if ($s['file_blob'] === null || $s['file_blob'] === '') {
    http_response_code(404);
    exit('No file attached');
}

$filename = (string)($s['file_name'] ?: ('submission_' . $s['submission_id']));
$mime = $s['mime_type'] ?: 'application/octet-stream';
$blob = $s['file_blob'];

header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
header('Content-Length: ' . (string)strlen($blob));
echo $blob;
exit;

