<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/csrf.php';

require_role(['teacher']);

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
$teacherId = (int)$u['id'];

// Load course and permission-check.
$courseStmt = $pdo->prepare("
  SELECT id, title, description, teacher_id, is_active
  FROM courses
  WHERE id = :cid
  LIMIT 1
");
$courseStmt->execute([':cid' => $courseId]);
$course = $courseStmt->fetch();
if (!$course || (int)$course['teacher_id'] !== $teacherId) {
    http_response_code(403);
    require __DIR__ . '/../includes/header.php';
    echo '<div class="card">Access denied for this course.</div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$message = '';
$error = '';

// Handle POST actions.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate_or_die();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'add_material') {
        $title = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));

        if ($title === '') {
            $error = 'Material title is required.';
        } elseif (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
            $error = 'Material file is required.';
        } else {
            $err = $_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE;
            if ($err !== UPLOAD_ERR_OK) {
                $error = 'File upload failed.';
            } else {
                $maxSize = 20 * 1024 * 1024;
                if (($_FILES['file']['size'] ?? 0) > $maxSize) {
                    $error = 'File is too large (max 20MB).';
                } else {
                    $origName = (string)($_FILES['file']['name'] ?? 'material');
                    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                    $safeExt = preg_replace('/[^a-z0-9]/i', '', $ext);
                    $fname = 'mat_' . $courseId . '_' . $teacherId . '_' . bin2hex(random_bytes(6)) . ($safeExt ? '.' . $safeExt : '');

                    $blob = file_get_contents((string)($_FILES['file']['tmp_name'] ?? ''));
                    if ($blob === false) {
                        $error = 'Could not read uploaded file.';
                    } else {
                        $mime = (string)($_FILES['file']['type'] ?? '');
                        $stmt = $pdo->prepare("
                          INSERT INTO course_materials (course_id, uploaded_by, title, description, file_name, mime_type, file_blob, is_active)
                          VALUES (:cid, :uid, :title, :desc, :file_name, :mime, :blob, 1)
                        ");
                        $stmt->execute([
                            ':cid' => $courseId,
                            ':uid' => $teacherId,
                            ':title' => $title,
                            ':desc' => $description !== '' ? $description : null,
                            ':file_name' => $fname,
                            ':mime' => $mime !== '' ? $mime : null,
                            ':blob' => $blob,
                        ]);
                        $message = 'Material uploaded.';
                    }
                }
            }
        }
    } elseif ($action === 'create_assignment') {
        $title = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $dueLocal = trim((string)($_POST['due_at'] ?? ''));
        $dueAt = null;

        if ($dueLocal !== '') {
            // Convert YYYY-MM-DDTHH:MM to YYYY-MM-DD HH:MM:00
            $dueAt = str_replace('T', ' ', $dueLocal) . ':00';
        }

        if ($title === '') {
            $error = 'Assignment title is required.';
        } else {
            $stmt = $pdo->prepare("
              INSERT INTO assignments (course_id, teacher_id, title, description, due_at, is_active)
              VALUES (:cid, :tid, :title, :desc, :due, 1)
            ");
            $stmt->execute([
                ':cid' => $courseId,
                ':tid' => $teacherId,
                ':title' => $title,
                ':desc' => $description !== '' ? $description : null,
                ':due' => $dueAt,
            ]);
            $message = 'Assignment created.';
        }
    } elseif ($action === 'deactivate_material') {
        $materialId = (int)($_POST['material_id'] ?? 0);
        if ($materialId > 0) {
            $stmt = $pdo->prepare("
              UPDATE course_materials
              SET is_active = 0
              WHERE id = :id AND course_id = :cid AND uploaded_by = :uid
            ");
            $stmt->execute([':id' => $materialId, ':cid' => $courseId, ':uid' => $teacherId]);
            $message = 'Material deactivated.';
        }
    } elseif ($action === 'activate_material') {
        $materialId = (int)($_POST['material_id'] ?? 0);
        if ($materialId > 0) {
            $stmt = $pdo->prepare("
              UPDATE course_materials
              SET is_active = 1
              WHERE id = :id AND course_id = :cid AND uploaded_by = :uid
            ");
            $stmt->execute([':id' => $materialId, ':cid' => $courseId, ':uid' => $teacherId]);
            $message = 'Material activated.';
        }
    } elseif ($action === 'deactivate_assignment') {
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        if ($assignmentId > 0) {
            $stmt = $pdo->prepare("
              UPDATE assignments
              SET is_active = 0
              WHERE id = :id AND course_id = :cid AND teacher_id = :uid
            ");
            $stmt->execute([':id' => $assignmentId, ':cid' => $courseId, ':uid' => $teacherId]);
            $message = 'Assignment deactivated.';
        }
    } elseif ($action === 'create_assessment') {
        $type = (string)($_POST['type'] ?? 'quiz');
        $title = trim((string)($_POST['title'] ?? ''));
        $duration = (int)($_POST['duration_minutes'] ?? 0);
        $attemptLimit = (int)($_POST['attempt_limit'] ?? 1);
        if (!in_array($type, ['quiz', 'exam'], true)) {
            $error = 'Invalid assessment type.';
        } elseif ($title === '') {
            $error = 'Assessment title is required.';
        } else {
            $stmt = $pdo->prepare("
              INSERT INTO assessments (type, course_id, teacher_id, title, duration_minutes, attempt_limit, is_active)
              VALUES (:type, :cid, :tid, :title, :dur, :limit, 1)
            ");
            $stmt->execute([
                ':type' => $type,
                ':cid' => $courseId,
                ':tid' => $teacherId,
                ':title' => $title,
                ':dur' => $duration > 0 ? $duration : null,
                ':limit' => $attemptLimit > 0 ? $attemptLimit : 1,
            ]);
            $message = 'Assessment created. Add questions next.';
        }
    } elseif ($action === 'deactivate_assessment') {
        $assessmentId = (int)($_POST['assessment_id'] ?? 0);
        if ($assessmentId > 0) {
            $stmt = $pdo->prepare("
              UPDATE assessments
              SET is_active = 0
              WHERE id = :id AND course_id = :cid AND teacher_id = :uid
            ");
            $stmt->execute([':id' => $assessmentId, ':cid' => $courseId, ':uid' => $teacherId]);
            $message = 'Assessment deactivated.';
        }
    }
}

// Fetch course content.
$materialsStmt = $pdo->prepare("
  SELECT id, title, description, file_name, is_active, created_at
  FROM course_materials
  WHERE course_id = :cid
  ORDER BY created_at DESC
");
$materialsStmt->execute([':cid' => $courseId]);
$materials = $materialsStmt->fetchAll();

$assignmentsStmt = $pdo->prepare("
  SELECT id, title, description, due_at, is_active, created_at
  FROM assignments
  WHERE course_id = :cid
  ORDER BY created_at DESC
");
$assignmentsStmt->execute([':cid' => $courseId]);
$assignments = $assignmentsStmt->fetchAll();

$assessmentsStmt = $pdo->prepare("
  SELECT id, type, title, duration_minutes, attempt_limit, is_active, created_at
  FROM assessments
  WHERE course_id = :cid
  ORDER BY created_at DESC
");
$assessmentsStmt->execute([':cid' => $courseId]);
$assessments = $assessmentsStmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <h1 style="margin-top:0;">Manage Course</h1>
  <div class="muted" style="margin-bottom:12px;">
    <?= e($course['title']); ?> · <?= ((int)$course['is_active'] === 1) ? 'Active' : 'Inactive'; ?>
  </div>

  <?php if ($message): ?><div class="notice ok"><?= e($message); ?></div><?php endif; ?>
  <?php if ($error): ?><div class="notice error"><?= e($error); ?></div><?php endif; ?>

  <div class="grid-2">
    <div>
      <h2>Course Materials</h2>
      <form method="POST" enctype="multipart/form-data">
        <?= csrf_field(); ?>
        <input type="hidden" name="action" value="add_material">
        <div style="margin-top:10px;">
          <label>Title</label>
          <input type="text" name="title" required placeholder="e.g., Week 1 Slides">
        </div>
        <div style="margin-top:10px;">
          <label>Description (optional)</label>
          <textarea name="description" rows="3" placeholder="Short description..."></textarea>
        </div>
        <div style="margin-top:10px;">
          <label>File</label>
          <input type="file" name="file" required>
        </div>
        <div style="margin-top:12px;">
          <button class="btn btn-primary" type="submit">Upload Material</button>
        </div>
      </form>

      <div style="margin-top:16px;">
        <h3>Uploaded Materials</h3>
        <?php if (!$materials): ?>
          <div class="muted">No materials yet.</div>
        <?php else: ?>
          <table>
            <thead>
              <tr><th>Title</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($materials as $m): ?>
                <tr>
                  <td>
                    <div style="font-weight:900;"><?= e($m['title']); ?></div>
                    <div class="muted" style="font-size:13px;"><?= e((string)$m['description']); ?></div>
                  </td>
                  <td class="muted"><?= ((int)$m['is_active'] === 1) ? 'Active' : 'Inactive'; ?></td>
                  <td>
                    <?php if ((int)$m['is_active'] === 1): ?>
                      <form method="POST" style="margin:0;">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="action" value="deactivate_material">
                        <input type="hidden" name="material_id" value="<?= (int)$m['id']; ?>">
                        <button class="btn btn-danger" type="submit" title="Deactivate material">Deactivate</button>
                      </form>
                    <?php else: ?>
                      <form method="POST" style="margin:0;">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="action" value="activate_material">
                        <input type="hidden" name="material_id" value="<?= (int)$m['id']; ?>">
                        <button class="btn btn-primary" type="submit" title="Activate material">Activate</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>

    <div>
      <h2>Assignments</h2>
      <form method="POST">
        <?= csrf_field(); ?>
        <input type="hidden" name="action" value="create_assignment">
        <div style="margin-top:10px;">
          <label>Title</label>
          <input type="text" name="title" required placeholder="e.g., Essay on MVC">
        </div>
        <div style="margin-top:10px;">
          <label>Description (optional)</label>
          <textarea name="description" rows="3" placeholder="Assignment instructions..."></textarea>
        </div>
        <div style="margin-top:10px;">
          <label>Due date/time (optional)</label>
          <input type="datetime-local" name="due_at">
        </div>
        <div style="margin-top:12px;">
          <button class="btn btn-primary" type="submit">Create Assignment</button>
        </div>
      </form>

      <div style="margin-top:16px;">
        <h3>Assignments List</h3>
        <?php if (!$assignments): ?>
          <div class="muted">No assignments yet.</div>
        <?php else: ?>
          <table>
            <thead>
              <tr><th>Assignment</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($assignments as $a): ?>
                <tr>
                  <td>
                    <div style="font-weight:900;"><?= e($a['title']); ?></div>
                    <div class="muted" style="font-size:13px;">
                      Due: <?= $a['due_at'] ? e((string)$a['due_at']) : 'N/A'; ?>
                    </div>
                  </td>
                  <td class="muted"><?= ((int)$a['is_active'] === 1) ? 'Active' : 'Inactive'; ?></td>
                  <td>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                      <a class="btn btn-ghost" href="index.php?page=teacher_assignment_grade&assignment_id=<?= (int)$a['id']; ?>" style="text-decoration:none; display:inline-block;">Grade</a>
                      <?php if ((int)$a['is_active'] === 1): ?>
                        <form method="POST" style="margin:0;">
                          <?= csrf_field(); ?>
                          <input type="hidden" name="action" value="deactivate_assignment">
                          <input type="hidden" name="assignment_id" value="<?= (int)$a['id']; ?>">
                          <button class="btn btn-danger" type="submit" title="Deactivate assignment">Deactivate</button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>

      <div style="margin-top:18px;">
        <h2>Quizzes & Exams</h2>
        <form method="POST">
          <?= csrf_field(); ?>
          <input type="hidden" name="action" value="create_assessment">
          <div style="margin-top:10px;">
            <label>Type</label>
            <select name="type">
              <option value="quiz">Quiz</option>
              <option value="exam">Exam</option>
            </select>
          </div>
          <div style="margin-top:10px;">
            <label>Title</label>
            <input type="text" name="title" required placeholder="e.g., Quiz 1 - Basics">
          </div>
          <div style="margin-top:10px;">
            <label>Duration (minutes, optional)</label>
            <input type="number" name="duration_minutes" min="0" placeholder="e.g., 20">
          </div>
          <div style="margin-top:10px;">
            <label>Attempt limit</label>
            <input type="number" name="attempt_limit" min="1" value="1">
          </div>
          <div style="margin-top:12px;">
            <button class="btn btn-primary" type="submit">Create Assessment</button>
          </div>
        </form>

        <div style="margin-top:16px;">
          <h3>Assessments List</h3>
          <?php if (!$assessments): ?>
            <div class="muted">No quizzes/exams yet.</div>
          <?php else: ?>
            <table>
              <thead>
                <tr><th>Assessment</th><th>Status</th><th></th></tr>
              </thead>
              <tbody>
                <?php foreach ($assessments as $asmt): ?>
                  <tr>
                    <td>
                      <div style="font-weight:900;"><?= e((string)$asmt['title']); ?></div>
                      <div class="muted" style="font-size:13px;">
                        <?= e((string)$asmt['type']); ?> · Attempt limit: <?= e((string)$asmt['attempt_limit']); ?>
                      </div>
                    </td>
                    <td class="muted"><?= ((int)$asmt['is_active'] === 1) ? 'Active' : 'Inactive'; ?></td>
                    <td>
                      <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <a class="btn btn-ghost" href="index.php?page=teacher_assessment_questions&assessment_id=<?= (int)$asmt['id']; ?>" style="text-decoration:none; display:inline-block;">
                          Questions
                        </a>
                        <?php if ((int)$asmt['is_active'] === 1): ?>
                          <form method="POST" style="margin:0;">
                            <?= csrf_field(); ?>
                            <input type="hidden" name="action" value="deactivate_assessment">
                            <input type="hidden" name="assessment_id" value="<?= (int)$asmt['id']; ?>">
                            <button class="btn btn-danger" type="submit">Deactivate</button>
                          </form>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

