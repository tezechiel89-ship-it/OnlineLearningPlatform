<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/csrf.php';

require_role(['student']);

$u = current_user();
assert($u !== null);

$message = '';
$error = '';

$pdo = db();
$studentId = (int)$u['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate_or_die();
    $action = (string)($_POST['action'] ?? '');
    $courseId = (int)($_POST['course_id'] ?? 0);

    if ($courseId <= 0) {
        $error = 'Invalid course.';
    } elseif ($action === 'enroll') {
        // Only allow enrolling to active courses.
        $courseOk = $pdo->prepare("SELECT id FROM courses WHERE id = :id AND is_active = 1 LIMIT 1");
        $courseOk->execute([':id' => $courseId]);
        if (!$courseOk->fetch()) {
            $error = 'Course not found or inactive.';
        } else {
            $stmt = $pdo->prepare("INSERT IGNORE INTO course_enrollments (student_id, course_id) VALUES (:sid, :cid)");
            $stmt->execute([':sid' => $studentId, ':cid' => $courseId]);
            $message = 'Enrolled successfully.';
        }
    } elseif ($action === 'unenroll') {
        $stmt = $pdo->prepare("DELETE FROM course_enrollments WHERE student_id = :sid AND course_id = :cid");
        $stmt->execute([':sid' => $studentId, ':cid' => $courseId]);
        $message = 'Unenrolled.';
    }
}

$enrolledCourses = $pdo->prepare("
  SELECT c.id, c.title, c.description, u.name AS teacher_name
  FROM courses c
  JOIN users u ON u.id = c.teacher_id
  JOIN course_enrollments e ON e.course_id = c.id
  WHERE e.student_id = :sid AND c.is_active = 1
  ORDER BY c.created_at DESC
");
$enrolledCourses->execute([':sid' => $studentId]);
$enrolled = $enrolledCourses->fetchAll();

$availableCourses = $pdo->prepare("
  SELECT c.id, c.title, c.description, u.name AS teacher_name
  FROM courses c
  JOIN users u ON u.id = c.teacher_id
  LEFT JOIN course_enrollments e
    ON e.course_id = c.id AND e.student_id = :sid
  WHERE c.is_active = 1 AND e.id IS NULL
  ORDER BY c.created_at DESC
");
$availableCourses->execute([':sid' => $studentId]);
$available = $availableCourses->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <h1 style="margin-top:0;">Student Dashboard</h1>

  <?php if ($message): ?><div class="notice ok"><?= e($message); ?></div><?php endif; ?>
  <?php if ($error): ?><div class="notice error"><?= e($error); ?></div><?php endif; ?>

  <div class="grid-2">
    <div>
      <h2>My Enrolled Courses</h2>
      <?php if (!$enrolled): ?>
        <div class="muted">You are not enrolled in any course yet.</div>
      <?php else: ?>
        <table>
          <thead>
            <tr>
              <th>Course</th>
              <th>Teacher</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($enrolled as $c): ?>
              <tr>
                <td>
                  <div style="font-weight:900;"><?= e($c['title']); ?></div>
                  <div class="muted" style="font-size:13px;"><?= e((string)$c['description']); ?></div>
                  <div style="margin-top:6px;">
                    <a href="index.php?page=course_view&course_id=<?= (int)$c['id']; ?>">Open</a>
                  </div>
                </td>
                <td class="muted"><?= e($c['teacher_name']); ?></td>
                <td>
                  <form method="POST" style="margin:0;">
                    <?= csrf_field(); ?>
                    <input type="hidden" name="action" value="unenroll">
                    <input type="hidden" name="course_id" value="<?= (int)$c['id']; ?>">
                    <button class="btn btn-danger" type="submit">Unenroll</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

    <div>
      <h2>Available Courses</h2>
      <?php if (!$available): ?>
        <div class="muted">No courses available right now.</div>
      <?php else: ?>
        <table>
          <thead>
            <tr>
              <th>Course</th>
              <th>Teacher</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($available as $c): ?>
              <tr>
                <td>
                  <div style="font-weight:900;"><?= e($c['title']); ?></div>
                  <div class="muted" style="font-size:13px;"><?= e((string)$c['description']); ?></div>
                </td>
                <td class="muted"><?= e($c['teacher_name']); ?></td>
                <td>
                  <form method="POST" style="margin:0;">
                    <?= csrf_field(); ?>
                    <input type="hidden" name="action" value="enroll">
                    <input type="hidden" name="course_id" value="<?= (int)$c['id']; ?>">
                    <button class="btn btn-primary" type="submit">Enroll</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

