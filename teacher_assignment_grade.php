<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/csrf.php';

require_role(['teacher']);

if (!isset($_GET['assignment_id'])) {
    http_response_code(400);
    require __DIR__ . '/../includes/header.php';
    echo '<div class="card">Missing assignment id.</div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$pdo = db();
$assignmentId = (int)($_GET['assignment_id'] ?? 0);
if ($assignmentId <= 0) {
    http_response_code(400);
    exit('Invalid assignment id');
}

$u = current_user();
assert($u !== null);
$teacherId = (int)$u['id'];

$asmtStmt = $pdo->prepare("
  SELECT a.id, a.title, a.description, a.course_id, a.teacher_id
  FROM assignments a
  WHERE a.id = :aid AND a.teacher_id = :tid
  LIMIT 1
");
$asmtStmt->execute([':aid' => $assignmentId, ':tid' => $teacherId]);
$assignment = $asmtStmt->fetch();
if (!$assignment) {
    http_response_code(403);
    require __DIR__ . '/../includes/header.php';
    echo '<div class="card">Access denied.</div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate_or_die();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'grade_submission') {
        $submissionId = (int)($_POST['submission_id'] ?? 0);
        $score = $_POST['score'] ?? null;
        $comment = trim((string)($_POST['teacher_comment'] ?? ''));

        if ($submissionId <= 0) {
            $error = 'Invalid submission.';
        } else {
            $scoreVal = null;
            if ($score !== null && $score !== '') {
                if (!is_numeric($score)) {
                    $error = 'Score must be numeric.';
                } else {
                    $scoreVal = (float)$score;
                }
            }

            if ($error === '') {
                // Ensure submission belongs to this assignment and the teacher still owns the assignment.
                $validate = $pdo->prepare("
                  SELECT s.id
                  FROM assignment_submissions s
                  JOIN assignments a ON a.id = s.assignment_id
                  WHERE s.id = :sid AND a.id = :aid AND a.teacher_id = :tid
                  LIMIT 1
                ");
                $validate->execute([':sid' => $submissionId, ':aid' => $assignmentId, ':tid' => $teacherId]);
                if (!$validate->fetch()) {
                    $error = 'Submission not found.';
                } else {
                    $stmt = $pdo->prepare("
                      UPDATE assignment_submissions
                      SET teacher_comment = :comment,
                          score = :score,
                          status = 'graded'
                      WHERE id = :sid
                    ");
                    $stmt->execute([
                        ':comment' => $comment !== '' ? $comment : null,
                        ':score' => $scoreVal,
                        ':sid' => $submissionId,
                    ]);
                    $message = 'Submission graded.';
                }
            }
        }
    }
}

$subsStmt = $pdo->prepare("
  SELECT
    s.id AS submission_id,
    s.student_id,
    u.name AS student_name,
    s.content,
    s.file_name,
    s.submitted_at,
    s.teacher_comment,
    s.score,
    s.status
  FROM assignment_submissions s
  JOIN users u ON u.id = s.student_id
  WHERE s.assignment_id = :aid
  ORDER BY s.submitted_at DESC
");
$subsStmt->execute([':aid' => $assignmentId]);
$submissions = $subsStmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <h1 style="margin-top:0;">Grade Assignment</h1>
  <div class="muted" style="margin-bottom:10px;">
    <?= e($assignment['title']); ?>
    · Course: <a href="index.php?page=course_view&course_id=<?= (int)$assignment['course_id']; ?>">Open course</a>
  </div>

  <?php if ($message): ?><div class="notice ok"><?= e($message); ?></div><?php endif; ?>
  <?php if ($error): ?><div class="notice error"><?= e($error); ?></div><?php endif; ?>

  <?php if ($assignment['description']): ?>
    <div class="muted" style="margin-bottom:14px; font-size:13px;"><?= e((string)$assignment['description']); ?></div>
  <?php endif; ?>

  <?php if (!$submissions): ?>
    <div class="muted">No submissions yet.</div>
  <?php else: ?>
    <table>
      <thead>
        <tr>
          <th>Student</th>
          <th>Submitted</th>
          <th>Submission</th>
          <th>Score / Comment</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($submissions as $s): ?>
          <tr>
            <td>
              <div style="font-weight:900;"><?= e($s['student_name']); ?></div>
              <div class="muted" style="font-size:13px;"><?= e((string)$s['student_id']); ?></div>
            </td>
            <td class="muted"><?= e((string)$s['submitted_at']); ?></td>
            <td>
              <?php if ($s['content']): ?>
                <div class="muted" style="white-space:pre-wrap; font-size:13px;"><?= e((string)$s['content']); ?></div>
              <?php else: ?>
                <div class="muted" style="font-size:13px;">(No text)</div>
              <?php endif; ?>
              <?php if ($s['file_name']): ?>
                <div style="margin-top:8px;">
                  <a class="btn btn-ghost" href="index.php?page=submission_download&submission_id=<?= (int)$s['submission_id']; ?>" style="display:inline-block; text-decoration:none;">
                    Download attachment
                  </a>
                </div>
              <?php endif; ?>
            </td>
            <td style="min-width:340px;">
              <div class="muted" style="font-size:13px; margin-bottom:8px;">
                Status: <?= e((string)$s['status']); ?><?= $s['score'] !== null ? ' · Score: ' . e((string)$s['score']) : ''; ?>
              </div>
              <form method="POST">
                <?= csrf_field(); ?>
                <input type="hidden" name="action" value="grade_submission">
                <input type="hidden" name="submission_id" value="<?= (int)$s['submission_id']; ?>">
                <label>Score (optional)</label>
                <input type="number" step="0.01" name="score" value="<?= $s['score'] !== null ? e((string)$s['score']) : '' ?>">
                <div style="margin-top:10px;">
                  <label>Comment</label>
                  <textarea name="teacher_comment" rows="2" placeholder="Feedback..."><?= $s['teacher_comment'] ? e((string)$s['teacher_comment']) : '' ?></textarea>
                </div>
                <div style="margin-top:10px;">
                  <button class="btn btn-primary" type="submit">Save Grade</button>
                </div>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

