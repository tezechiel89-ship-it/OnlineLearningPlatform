<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/csrf.php';

require_role(['student']);
require_once __DIR__ . '/../lib/auth.php';

if (!isset($_GET['assessment_id'])) {
    http_response_code(400);
    require __DIR__ . '/../includes/header.php';
    echo '<div class="card">Missing assessment id.</div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$pdo = db();
$assessmentId = (int)($_GET['assessment_id'] ?? 0);
if ($assessmentId <= 0) {
    http_response_code(400);
    exit('Invalid assessment id');
}

$u = current_user();
assert($u !== null);
$studentId = (int)$u['id'];

$assessmentStmt = $pdo->prepare("
  SELECT a.id, a.type, a.title, a.duration_minutes, a.attempt_limit, a.is_active, a.course_id, a.teacher_id
  FROM assessments a
  WHERE a.id = :aid
  LIMIT 1
");
$assessmentStmt->execute([':aid' => $assessmentId]);
$assessment = $assessmentStmt->fetch();
if (!$assessment || (int)$assessment['is_active'] !== 1) {
    http_response_code(404);
    require __DIR__ . '/../includes/header.php';
    echo '<div class="card"><h1 style="margin-top:0;">Assessment not found</h1><p class="muted">It may be inactive or deleted.</p></div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

// Enrollment check
$enrollStmt = $pdo->prepare("SELECT 1 FROM course_enrollments WHERE student_id = :sid AND course_id = :cid LIMIT 1");
$enrollStmt->execute([':sid' => $studentId, ':cid' => (int)$assessment['course_id']]);
if (!$enrollStmt->fetch()) {
    http_response_code(403);
    require __DIR__ . '/../includes/header.php';
    echo '<div class="card">You must enroll in this course to access this assessment.</div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$message = '';
$error = '';

// Load questions + options.
$questionsStmt = $pdo->prepare("
  SELECT id, question_text, question_order
  FROM assessment_questions
  WHERE assessment_id = :aid
  ORDER BY question_order ASC
");
$questionsStmt->execute([':aid' => $assessmentId]);
$questions = $questionsStmt->fetchAll();

if (!$questions) {
    http_response_code(400);
    require __DIR__ . '/../includes/header.php';
    echo '<div class="card"><h1 style="margin-top:0;">No questions yet</h1><p class="muted">Ask your teacher to add questions.</p></div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$questionIds = array_map(fn($q) => (int)$q['id'], $questions);
$placeholders = implode(',', array_fill(0, count($questionIds), '?'));

$optionsStmt = $pdo->prepare("
  SELECT id, question_id, option_text, is_correct, option_order
  FROM assessment_options
  WHERE question_id IN ($placeholders)
  ORDER BY question_id ASC, option_order ASC
");
$optionsStmt->execute($questionIds);
$allOptions = $optionsStmt->fetchAll();

$optionsByQuestion = [];
$correctOptionByQuestion = [];
foreach ($allOptions as $o) {
    $qid = (int)$o['question_id'];
    $optionsByQuestion[$qid][] = $o;
    if ((int)$o['is_correct'] === 1) {
        $correctOptionByQuestion[$qid] = (int)$o['id'];
    }
}

$totalQuestions = count($questions);

// Attempt state
$inProgressStmt = $pdo->prepare("
  SELECT id, score, status, started_at, submitted_at
  FROM assessment_attempts
  WHERE assessment_id = :aid AND student_id = :sid AND status = 'in_progress'
  LIMIT 1
");
$inProgressStmt->execute([':aid' => $assessmentId, ':sid' => $studentId]);
$inProgress = $inProgressStmt->fetch();

$submittedCountStmt = $pdo->prepare("
  SELECT COUNT(*) AS c
  FROM assessment_attempts
  WHERE assessment_id = :aid AND student_id = :sid AND status = 'submitted'
");
$submittedCountStmt->execute([':aid' => $assessmentId, ':sid' => $studentId]);
$submittedCount = (int)($submittedCountStmt->fetch()['c'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate_or_die();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'start_attempt') {
        if ($inProgress) {
            $message = 'Attempt already started.';
        } elseif ($submittedCount >= (int)$assessment['attempt_limit']) {
            $error = 'Attempt limit reached.';
        } else {
            $stmt = $pdo->prepare("
              INSERT INTO assessment_attempts (assessment_id, student_id, status)
              VALUES (:aid, :sid, 'in_progress')
            ");
            $stmt->execute([':aid' => $assessmentId, ':sid' => $studentId]);
            $inProgress = $pdo->lastInsertId();
            // Reload attempt row
            $inProgressStmt->execute([':aid' => $assessmentId, ':sid' => $studentId]);
            $inProgress = $inProgressStmt->fetch();
            $message = 'Attempt started.';
        }
    } elseif ($action === 'submit_attempt') {
        if (!$inProgress) {
            $error = 'No active attempt found.';
        } elseif ($submittedCount >= (int)$assessment['attempt_limit'] && (int)($inProgress['status'] ?? 'in_progress') !== 'in_progress') {
            $error = 'Attempt limit reached.';
        } else {
            $answers = $_POST['answers'] ?? [];
            if (!is_array($answers)) {
                $error = 'Invalid submission.';
            } else {
                // Ensure each question has a selection.
                $selectedByQuestion = [];
                foreach ($questions as $q) {
                    $qid = (int)$q['id'];
                    $selected = $answers[(string)$qid] ?? null;
                    $selectedByQuestion[$qid] = $selected !== null ? (int)$selected : null;
                }

                foreach ($selectedByQuestion as $qid => $sel) {
                    if ($sel === null) {
                        $error = 'Please answer all questions.';
                        break;
                    }
                    // Validate option belongs to question.
                    $optValidate = $pdo->prepare("
                      SELECT 1
                      FROM assessment_options
                      WHERE id = :optId AND question_id = :qid
                      LIMIT 1
                    ");
                    $optValidate->execute([':optId' => $sel, ':qid' => $qid]);
                    if (!$optValidate->fetch()) {
                        $error = 'Invalid answer selection.';
                        break;
                    }
                }

                if ($error === '') {
                    $attemptId = (int)$inProgress['id'];
                    $pdo->beginTransaction();
                    try {
                        // Upsert answers.
                        $ansStmt = $pdo->prepare("
                          INSERT INTO assessment_attempt_answers (attempt_id, question_id, selected_option_id)
                          VALUES (:attempt_id, :qid, :opt_id)
                          ON DUPLICATE KEY UPDATE
                            selected_option_id = VALUES(selected_option_id)
                        ");
                        foreach ($selectedByQuestion as $qid => $sel) {
                            $ansStmt->execute([
                                ':attempt_id' => $attemptId,
                                ':qid' => $qid,
                                ':opt_id' => $sel,
                            ]);
                        }

                        // Compute score.
                        $correct = 0;
                        foreach ($selectedByQuestion as $qid => $sel) {
                            if (isset($correctOptionByQuestion[$qid]) && (int)$correctOptionByQuestion[$qid] === (int)$sel) {
                                $correct++;
                            }
                        }
                        $score = round(($correct / $totalQuestions) * 100, 2);

                        $upd = $pdo->prepare("
                          UPDATE assessment_attempts
                          SET status = 'submitted',
                              submitted_at = NOW(),
                              score = :score
                          WHERE id = :aid
                        ");
                        $upd->execute([':score' => $score, ':aid' => $attemptId]);

                        $pdo->commit();
                        $message = 'Assessment submitted. Score: ' . e((string)$score) . '%';

                        // Refresh in-progress (should be null now)
                        $inProgress = null;
                        $submittedCountStmt->execute([':aid' => $assessmentId, ':sid' => $studentId]);
                        $submittedCount = (int)($submittedCountStmt->fetch()['c'] ?? 0);
                    } catch (Throwable $t) {
                        $pdo->rollBack();
                        $error = 'Could not submit attempt.';
                    }
                }
            }
        }
    }
}

// Reload attempt answers if in progress.
$attemptAnswersByQuestion = [];
if ($inProgress) {
    $attemptId = (int)$inProgress['id'];
    $aaStmt = $pdo->prepare("
      SELECT question_id, selected_option_id
      FROM assessment_attempt_answers
      WHERE attempt_id = :attempt_id
    ");
    $aaStmt->execute([':attempt_id' => $attemptId]);
    foreach ($aaStmt->fetchAll() as $row) {
        $attemptAnswersByQuestion[(int)$row['question_id']] = (int)$row['selected_option_id'];
    }
}

// If attempt limit reached and no in-progress, show last result.
$lastSubmission = null;
if (!$inProgress && $submittedCount >= (int)$assessment['attempt_limit']) {
    $lastStmt = $pdo->prepare("
      SELECT id, score, submitted_at
      FROM assessment_attempts
      WHERE assessment_id = :aid AND student_id = :sid AND status = 'submitted'
      ORDER BY submitted_at DESC
      LIMIT 1
    ");
    $lastStmt->execute([':aid' => $assessmentId, ':sid' => $studentId]);
    $lastSubmission = $lastStmt->fetch();
}

$courseId = (int)$assessment['course_id'];
require __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <h1 style="margin-top:0;"><?= e((string)$assessment['title']); ?></h1>
  <div class="muted" style="margin-bottom:12px;">
    Type: <?= e((string)$assessment['type']); ?> · Duration: <?= !empty($assessment['duration_minutes']) ? e((string)$assessment['duration_minutes']) . ' min' : 'N/A'; ?> · Attempts allowed: <?= e((string)$assessment['attempt_limit']); ?>
  </div>

  <?php if ($message): ?><div class="notice ok"><?= e($message); ?></div><?php endif; ?>
  <?php if ($error): ?><div class="notice error"><?= e($error); ?></div><?php endif; ?>

  <div style="margin-bottom:12px;">
    <a class="btn btn-ghost" href="index.php?page=course_view&course_id=<?= $courseId; ?>" style="text-decoration:none; display:inline-block;">Back to Course</a>
  </div>

  <?php if ($lastSubmission): ?>
    <div class="notice error">
      Attempt limit reached. Last score: <strong><?= e((string)$lastSubmission['score']); ?>%</strong>
      · Submitted: <?= e((string)$lastSubmission['submitted_at']); ?>
    </div>
  <?php endif; ?>

  <?php if (!$inProgress): ?>
    <div class="card">
      <h2 style="margin-top:0;">Start Attempt</h2>
      <?php if ($submittedCount >= (int)$assessment['attempt_limit']): ?>
        <div class="muted">You have no remaining attempts.</div>
      <?php else: ?>
        <form method="POST">
          <?= csrf_field(); ?>
          <input type="hidden" name="action" value="start_attempt">
          <button class="btn btn-primary" type="submit">Start</button>
        </form>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <form method="POST">
      <?= csrf_field(); ?>
      <input type="hidden" name="action" value="submit_attempt">

      <?php foreach ($questions as $q): ?>
        <?php $qid = (int)$q['id']; ?>
        <div class="card" style="padding:14px; margin-bottom:14px;">
          <div style="font-weight:900; margin-bottom:8px;"><?= e((string)$q['question_text']); ?></div>

          <?php
            $selected = $attemptAnswersByQuestion[$qid] ?? null;
            $qidOptions = $optionsByQuestion[$qid] ?? [];
          ?>

          <?php foreach ($qidOptions as $o): ?>
            <label style="display:block; font-weight:700; font-size:14px; margin:8px 0;">
              <input type="radio"
                     name="answers[<?= $qid; ?>]"
                     value="<?= (int)$o['id']; ?>"
                     <?= ((string)$selected !== '' && (int)$selected === (int)$o['id']) ? 'checked' : ''; ?>
                     required>
              <span style="margin-left:8px;"><?= e((string)$o['option_text']); ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>

      <div style="margin-top:14px;">
        <button class="btn btn-primary" type="submit">Submit Assessment</button>
      </div>
    </form>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

