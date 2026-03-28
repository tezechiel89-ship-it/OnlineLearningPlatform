<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/csrf.php';

require_role(['teacher']);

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
$teacherId = (int)$u['id'];

$assessmentStmt = $pdo->prepare("
  SELECT a.id, a.type, a.course_id, a.teacher_id, a.title, a.duration_minutes, a.attempt_limit, a.is_active
  FROM assessments a
  WHERE a.id = :aid AND a.teacher_id = :tid
  LIMIT 1
");
$assessmentStmt->execute([':aid' => $assessmentId, ':tid' => $teacherId]);
$assessment = $assessmentStmt->fetch();
if (!$assessment) {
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
    if ($action === 'add_question') {
        $questionText = trim((string)($_POST['question_text'] ?? ''));
        $opt1 = trim((string)($_POST['opt1'] ?? ''));
        $opt2 = trim((string)($_POST['opt2'] ?? ''));
        $opt3 = trim((string)($_POST['opt3'] ?? ''));
        $opt4 = trim((string)($_POST['opt4'] ?? ''));
        $correctIndex = (int)($_POST['correct_index'] ?? 0); // 1..4

        $options = [$opt1, $opt2, $opt3, $opt4];
        if ($questionText === '') {
            $error = 'Question text is required.';
        } elseif ($correctIndex < 1 || $correctIndex > 4) {
            $error = 'Select which option is correct.';
        } elseif (in_array('', $options, true)) {
            $error = 'All 4 options are required.';
        } else {
            $maxOrderStmt = $pdo->prepare("SELECT COALESCE(MAX(question_order), 0) AS m FROM assessment_questions WHERE assessment_id = :aid");
            $maxOrderStmt->execute([':aid' => $assessmentId]);
            $maxOrder = (int)($maxOrderStmt->fetch()['m'] ?? 0);
            $questionOrder = $maxOrder + 1;

            $pdo->beginTransaction();
            try {
                $qstmt = $pdo->prepare("
                  INSERT INTO assessment_questions (assessment_id, question_text, question_order, question_type)
                  VALUES (:aid, :qt, :qo, 'single_choice')
                ");
                $qstmt->execute([
                    ':aid' => $assessmentId,
                    ':qt' => $questionText,
                    ':qo' => $questionOrder,
                ]);
                $questionId = (int)$pdo->lastInsertId();

                $ostmt = $pdo->prepare("
                  INSERT INTO assessment_options (question_id, option_text, is_correct, option_order)
                  VALUES (:qid, :text, :is_correct, :ord)
                ");
                for ($i = 0; $i < 4; $i++) {
                    $isCorrect = ($i + 1) === $correctIndex ? 1 : 0;
                    $ostmt->execute([
                        ':qid' => $questionId,
                        ':text' => $options[$i],
                        ':is_correct' => $isCorrect,
                        ':ord' => $i + 1,
                    ]);
                }

                $pdo->commit();
                $message = 'Question added.';
            } catch (Throwable $t) {
                $pdo->rollBack();
                $error = 'Could not add question.';
            }
        }
    } elseif ($action === 'deactivate_assessment') {
        $stmt = $pdo->prepare("UPDATE assessments SET is_active = 0 WHERE id = :aid AND teacher_id = :tid");
        $stmt->execute([':aid' => $assessmentId, ':tid' => $teacherId]);
        redirect('index.php?page=teacher_course_manage&course_id=' . (int)$assessment['course_id']);
    }
}

$questionsStmt = $pdo->prepare("
  SELECT id, question_text, question_order
  FROM assessment_questions
  WHERE assessment_id = :aid
  ORDER BY question_order ASC
");
$questionsStmt->execute([':aid' => $assessmentId]);
$questions = $questionsStmt->fetchAll();

$optionsByQuestion = [];
if ($questions) {
    $qids = array_map(fn($q) => (int)$q['id'], $questions);
    // Build placeholders for IN clause safely.
    $placeholders = implode(',', array_fill(0, count($qids), '?'));
    $optStmt = $pdo->prepare("
      SELECT id, question_id, option_text, is_correct, option_order
      FROM assessment_options
      WHERE question_id IN ($placeholders)
      ORDER BY question_id ASC, option_order ASC
    ");
    $optStmt->execute($qids);
    $opts = $optStmt->fetchAll();
    foreach ($opts as $o) {
        $qid = (int)$o['question_id'];
        $optionsByQuestion[$qid][] = $o;
    }
}

require __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <h1 style="margin-top:0;">Manage Questions</h1>
  <div class="muted" style="margin-bottom:10px;">
    <?= e((string)$assessment['title']); ?> · <?= e((string)$assessment['type']); ?> · Course:
    <a href="index.php?page=course_view&course_id=<?= (int)$assessment['course_id']; ?>">Open</a>
  </div>

  <?php if ($message): ?><div class="notice ok"><?= e($message); ?></div><?php endif; ?>
  <?php if ($error): ?><div class="notice error"><?= e($error); ?></div><?php endif; ?>

  <div class="grid-2">
    <div>
      <h2>Add Question (Single Choice)</h2>
      <form method="POST">
        <?= csrf_field(); ?>
        <input type="hidden" name="action" value="add_question">

        <label>Question Text</label>
        <textarea name="question_text" rows="3" required placeholder="Write the question..."></textarea>

        <div class="row" style="margin-top:10px;">
          <div>
            <label>Option 1</label>
            <input type="text" name="opt1" required>
          </div>
          <div>
            <label>Option 2</label>
            <input type="text" name="opt2" required>
          </div>
        </div>
        <div class="row" style="margin-top:10px;">
          <div>
            <label>Option 3</label>
            <input type="text" name="opt3" required>
          </div>
          <div>
            <label>Option 4</label>
            <input type="text" name="opt4" required>
          </div>
        </div>

        <div style="margin-top:10px;">
          <label>Correct Option</label>
          <select name="correct_index" required>
            <option value="1">Option 1</option>
            <option value="2">Option 2</option>
            <option value="3">Option 3</option>
            <option value="4">Option 4</option>
          </select>
        </div>

        <div style="margin-top:12px;">
          <button class="btn btn-primary" type="submit">Add Question</button>
        </div>
      </form>

      <?php if ((int)$assessment['is_active'] === 1): ?>
        <form method="POST" style="margin-top:12px;">
          <?= csrf_field(); ?>
          <input type="hidden" name="action" value="deactivate_assessment">
          <button class="btn btn-danger" type="submit">Deactivate Assessment</button>
        </form>
      <?php endif; ?>
    </div>

    <div>
      <h2>Questions</h2>
      <?php if (!$questions): ?>
        <div class="muted">No questions yet. Add one on the left.</div>
      <?php else: ?>
        <?php foreach ($questions as $i => $q): ?>
          <div class="card" style="padding:14px; margin-bottom:14px;">
            <div style="font-weight:900;">Q<?= (int)($i + 1); ?>. <?= e((string)$q['question_text']); ?></div>
            <div style="margin-top:8px;">
              <?php
                $qid = (int)$q['id'];
                $opts = $optionsByQuestion[$qid] ?? [];
              ?>
              <?php foreach ($opts as $o): ?>
                <div class="muted" style="font-size:13px; margin-top:6px;">
                  <?php if ((int)$o['is_correct'] === 1): ?>
                    <strong style="color:#16a34a;">Correct</strong>:
                  <?php endif; ?>
                  Option <?= (int)$o['option_order']; ?>: <?= e((string)$o['option_text']); ?>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

