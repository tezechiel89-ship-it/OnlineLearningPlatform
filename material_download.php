<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/helpers.php';

require_login();
require_active_user();

if (!isset($_GET['material_id'])) {
    http_response_code(400);
    exit('Missing material_id');
}

$pdo = db();
$materialId = (int)($_GET['material_id'] ?? 0);
if ($materialId <= 0) {
    http_response_code(400);
    exit('Invalid material id');
}

$u = current_user();
assert($u !== null);
$role = (string)$u['role'];
$uid = (int)$u['id'];

$stmt = $pdo->prepare("
  SELECT cm.id,
         cm.course_id,
         cm.title,
         cm.file_name,
         cm.mime_type,
         cm.file_blob,
         cm.is_active AS material_active,
         c.is_active AS course_active,
         c.teacher_id AS teacher_id
  FROM course_materials cm
  JOIN courses c ON c.id = cm.course_id
  JOIN users a ON a.id = c.teacher_id
  WHERE cm.id = :id
  LIMIT 1
");
$stmt->execute([':id' => $materialId]);
$m = $stmt->fetch();

if (!$m || (int)$m['material_active'] !== 1 || (int)$m['course_active'] !== 1) {
    http_response_code(404);
    exit('Material not found');
}

$allowed = false;
if ($role === 'admin') {
    $allowed = true;
} elseif ($role === 'teacher') {
    $allowed = ((int)$m['teacher_id'] === $uid);
} elseif ($role === 'student') {
    $enroll = $pdo->prepare("SELECT 1 FROM course_enrollments WHERE student_id = :sid AND course_id = :cid LIMIT 1");
    $enroll->execute([':sid' => $uid, ':cid' => (int)$m['course_id']]);
    $allowed = (bool)$enroll->fetch();
}

if (!$allowed) {
    http_response_code(403);
    exit('Access denied');
}

$filename = (string)$m['file_name'];
$mime = $m['mime_type'] ?: 'application/octet-stream';
$blob = $m['file_blob'];
if ($blob === null) {
    http_response_code(404);
    exit('File content not available');
}

header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
header('Content-Length: ' . (string)strlen($blob));
// Stream binary content.
echo $blob;
exit;

