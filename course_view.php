<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/csrf.php';

require_login();
require_active_user();

if (!isset($_GET['course_id'])) {
    http_response_code(400);
    require __DIR__ . '/../includes/header.php';
    echo '<div class="card">Missing course id.</div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$pdo = db();
$courseId = (int)($_GET['course_id'] ?? 0);
if ($courseId <= 0) {
    http_response_code(400);
    exit('Invalid course id');
}

$u = current_user();
assert($u !== null);
$role = (string)$u['role'];
$uid = (int)$u['id'];

// Permission: student must be enrolled; teacher must be the course owner; admin can view all.
$courseStmt = $pdo->prepare("
  SELECT c.id, c.title, c.description, c.teacher_id, c.is_active, u.name AS teacher_name
  FROM courses c
  JOIN users u ON u.id = c.teacher_id
  WHERE c.id = :cid
  LIMIT 1
");
$courseStmt->execute([':cid' => $courseId]);
$course = $courseStmt->fetch();
if (!$course || (int)$course['is_active'] !== 1) {
    http_response_code(404);
    require __DIR__ . '/../includes/header.php';
    echo '<div class="card"><h1 style="margin-top:0;">Course not found</h1><p class="muted">It may be inactive or deleted.</p></div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$allowed = false;
if ($role === 'student') {
    $enroll = $pdo->prepare("SELECT 1 FROM course_enrollments WHERE student_id = :sid AND course_id = :cid LIMIT 1");
    $enroll->execute([':sid' => $uid, ':cid' => $courseId]);
    $allowed = (bool)$enroll->fetch();
} elseif ($role === 'teacher') {
    $allowed = ((int)$course['teacher_id'] === $uid);
} elseif ($role === 'admin') {
    $allowed = true;
}

if (!$allowed) {
    http_response_code(403);
    require __DIR__ . '/../includes/header.php';
    echo '<div class="card">Access denied for this course.</div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

// Handle assignment submission for students.
$submitMsg = '';
$submitErr = '';
if ($role === 'student' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate_or_die();

    $action = (string)($_POST['action'] ?? '');
    if ($action === 'submit_assignment') {
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        $content = trim((string)($_POST['content'] ?? ''));

        // Validate assignment belongs to this course.
        $asmt = $pdo->prepare("SELECT id FROM assignments WHERE id = :aid AND course_id = :cid AND is_active = 1 LIMIT 1");
        $asmt->execute([':aid' => $assignmentId, ':cid' => $courseId]);
        if (!$asmt->fetch()) {
            $submitErr = 'Assignment not found.';
        } else {
            $fileName = null;
            $mimeType = null;
            $fileBlob = null;
            if (isset($_FILES['file']) && is_array($_FILES['file']) && ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if (($_FILES['file']['error'] ?? 1) !== UPLOAD_ERR_OK) {
                    $submitErr = 'File upload failed.';
                } else {
                    $maxSize = 10 * 1024 * 1024;
                    if (($_FILES['file']['size'] ?? 0) > $maxSize) {
                        $submitErr = 'File is too large (max 10MB).';
                    } else {
                        $origName = (string)($_FILES['file']['name'] ?? 'upload');
                        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                        $safeExt = preg_replace('/[^a-z0-9]/i', '', $ext);
                        $fname = 'asmt_' . $assignmentId . '_' . $uid . '_' . bin2hex(random_bytes(6)) . ($safeExt ? '.' . $safeExt : '');

                        $blob = file_get_contents((string)($_FILES['file']['tmp_name'] ?? ''));
                        if ($blob === false) {
                            $submitErr = 'Could not read uploaded file.';
                        } else {
                            $fileName = $fname;
                            $mimeType = (string)($_FILES['file']['type'] ?? '');
                            $fileBlob = $blob;
                        }
                    }
                }
            }

            if ($submitErr === '') {
                // Upsert submission (unique assignment_id+student_id).
                $stmt = $pdo->prepare("
                  INSERT INTO assignment_submissions (assignment_id, student_id, content, file_name, mime_type, file_blob, status)
                  VALUES (:aid, :sid, :content, :file_name, :mime_type, :file_blob, 'submitted')
                  ON DUPLICATE KEY UPDATE
                    content = VALUES(content),
                    file_name = COALESCE(VALUES(file_name), file_name),
                    mime_type = COALESCE(VALUES(mime_type), mime_type),
                    file_blob = COALESCE(VALUES(file_blob), file_blob),
                    teacher_comment = NULL,
                    score = NULL,
                    status = 'submitted'
                ");
                $stmt->execute([
                    ':aid' => $assignmentId,
                    ':sid' => $uid,
                    ':content' => $content !== '' ? $content : null,
                    ':file_name' => $fileName,
                    ':mime_type' => ($mimeType !== '' ? $mimeType : null),
                    ':file_blob' => $fileBlob,
                ]);
                $submitMsg = 'Submission saved.';
            }
        }
    }
}

$materialsStmt = $pdo->prepare("
  SELECT id, title, description, file_name, is_active, created_at
  FROM course_materials
  WHERE course_id = :cid AND is_active = 1
  ORDER BY created_at DESC
");
$materialsStmt->execute([':cid' => $courseId]);
$materials = $materialsStmt->fetchAll();

$assignmentsStmt = $pdo->prepare("
  SELECT id, title, description, due_at, is_active, created_at
  FROM assignments
  WHERE course_id = :cid AND is_active = 1
  ORDER BY created_at DESC
");
$assignmentsStmt->execute([':cid' => $courseId]);
$assignments = $assignmentsStmt->fetchAll();

// If the user is a student, fetch their existing submissions for this course's assignments.
$studentSubmissionsByAssignmentId = [];
if ($role === 'student' && $assignments) {
    $aids = array_map(fn($a) => (int)$a['id'], $assignments);
    $placeholders = implode(',', array_fill(0, count($aids), '?'));
    $subsStmt = $pdo->prepare("
      SELECT
        s.id AS submission_id,
        s.assignment_id,
        s.content,
        s.file_name,
        s.submitted_at,
        s.teacher_comment,
        s.score,
        s.status
      FROM assignment_submissions s
      WHERE s.student_id = ? AND s.assignment_id IN ($placeholders)
    ");
    $subsParams = array_merge([$uid], $aids);
    $subsStmt->execute($subsParams);
    foreach ($subsStmt->fetchAll() as $row) {
        $studentSubmissionsByAssignmentId[(int)$row['assignment_id']] = $row;
    }
}

$assessmentsStmt = $pdo->prepare("
  SELECT id, type, title, duration_minutes, attempt_limit, created_at
  FROM assessments
  WHERE course_id = :cid AND is_active = 1
  ORDER BY type, created_at DESC
");
$assessmentsStmt->execute([':cid' => $courseId]);
$assessments = $assessmentsStmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <h1 style="margin-top:0;"><?= e($course['title']); ?></h1>
  <div class="muted" style="margin-bottom:12px;">
    Taught by <?= e((string)$course['teacher_name']); ?>
  </div>

  <?php if ($submitMsg): ?><div class="notice ok"><?= e($submitMsg); ?></div><?php endif; ?>
  <?php if ($submitErr): ?><div class="notice error"><?= e($submitErr); ?></div><?php endif; ?>

  <div class="grid-2">
    <div>
      <h2>Materials</h2>
      <?php if (!$materials): ?>
        <div class="muted">No materials uploaded yet.</div>
      <?php else: ?>
        <table>
          <thead>
            <tr><th>File</th><th></th></tr>
          </thead>
          <tbody>
            <?php foreach ($materials as $m): ?>
              <tr>
                <td>
                  <div style="font-weight:900;"><?= e($m['title']); ?></div>
                  <div class="muted" style="font-size:13px;"><?= e((string)$m['description']); ?></div>
                </td>
                <td>
                  <a href="index.php?page=material_download&material_id=<?= (int)$m['id']; ?>" class="btn btn-ghost" style="display:inline-block; padding:8px 10px; text-decoration:none;">Download</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

    <div>
      <h2>Assignments</h2>
      <?php if (!$assignments): ?>
        <div class="muted">No assignments yet.</div>
      <?php else: ?>
        <?php foreach ($assignments as $a): ?>
          <div class="card" style="padding:14px; margin-bottom:14px;">
            <div style="font-weight:900;"><?= e($a['title']); ?></div>
            <div class="muted" style="font-size:13px; margin-top:4px;">
              Due: <?= $a['due_at'] ? e((string)$a['due_at']) : 'N/A'; ?>
            </div>
            <?php if ($a['description']): ?>
              <div class="muted" style="margin-top:8px; font-size:13px;"><?= e((string)$a['description']); ?></div>
            <?php endif; ?>

            <?php if ($role === 'student'): ?>
              <div style="margin-top:12px;">
                <?php $existing = $studentSubmissionsByAssignmentId[(int)$a['id']] ?? null; ?>
                <?php if ($existing): ?>
                  <div class="notice ok" style="margin-bottom:10px;">
                    Status: <strong><?= e((string)$existing['status']); ?></strong>
                    <?php if ($existing['score'] !== null): ?>
                      · Score: <strong><?= e((string)$existing['score']); ?></strong>
                    <?php endif; ?>
                    <?php if (!empty($existing['submitted_at'])): ?>
                      <div class="muted" style="font-size:13px; margin-top:4px;">Submitted: <?= e((string)$existing['submitted_at']); ?></div>
                    <?php endif; ?>
                  </div>
                  <?php if ($existing['file_name']): ?>
                    <div style="margin-bottom:10px;">
                      <a class="btn btn-ghost" href="index.php?page=submission_download&submission_id=<?= (int)$existing['submission_id']; ?>" style="display:inline-block; text-decoration:none;">
                        Download my attachment
                      </a>
                    </div>
                  <?php endif; ?>
                  <?php if ($existing['teacher_comment']): ?>
                    <div class="muted" style="white-space:pre-wrap; font-size:13px; margin-bottom:10px;">
                      Teacher feedback: <?= e((string)$existing['teacher_comment']); ?>
                    </div>
                  <?php endif; ?>
                <?php endif; ?>
                <form method="POST" enctype="multipart/form-data">
                  <?= csrf_field(); ?>
                  <input type="hidden" name="action" value="submit_assignment">
                  <input type="hidden" name="assignment_id" value="<?= (int)$a['id']; ?>">
                  <label>Your submission (text)</label>
                  <textarea name="content" rows="3" placeholder="Write your answer here..."><?= $existing && $existing['content'] ? e((string)$existing['content']) : ''; ?></textarea>
                  <div style="margin-top:10px;">
                    <label>Optional file</label>
                    <input type="file" name="file">
                  </div>
                  <div style="margin-top:10px;">
                    <button class="btn btn-primary" type="submit">Submit</button>
                  </div>
                </form>
              </div>
            <?php elseif ($role === 'teacher'): ?>
              <div style="margin-top:10px;">
                <a class="btn btn-ghost" href="index.php?page=teacher_assignment_grade&assignment_id=<?= (int)$a['id']; ?>" style="display:inline-block; text-decoration:none;">Grade Submissions</a>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <div style="margin-top:16px;">
    <h2>Quizzes & Exams</h2>
    <?php if (!$assessments): ?>
      <div class="muted">No quizzes/exams yet.</div>
    <?php else: ?>
      <table>
        <thead>
          <tr><th>Assessment</th><th>Type</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($assessments as $asmt): ?>
            <tr>
              <td>
                <div style="font-weight:900;"><?= e($asmt['title']); ?></div>
                <div class="muted" style="font-size:13px;">
                  Duration: <?= $asmt['duration_minutes'] ? e((string)$asmt['duration_minutes']) . ' min' : 'N/A'; ?>
                </div>
              </td>
              <td class="muted"><?= e((string)$asmt['type']); ?></td>
              <td>
                <?php if ($role === 'student'): ?>
                  <a class="btn btn-primary" href="index.php?page=student_take_assessment&assessment_id=<?= (int)$asmt['id']; ?>" style="display:inline-block; text-decoration:none;">Start</a>
                <?php elseif ($role === 'teacher'): ?>
                  <a class="btn btn-ghost" href="index.php?page=teacher_assessment_questions&assessment_id=<?= (int)$asmt['id']; ?>" style="display:inline-block; text-decoration:none;">Manage Questions</a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

