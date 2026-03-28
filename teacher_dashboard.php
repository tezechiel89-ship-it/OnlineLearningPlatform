<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/csrf.php';

require_role(['teacher']);
require __DIR__ . '/../includes/header.php';

$u = current_user();
assert($u !== null);

$pdo = db();
$teacherId = (int)$u['id'];
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate_or_die();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_course') {
        $title = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));

        if ($title === '') {
            $error = 'Course title is required.';
        } else {
            $stmt = $pdo->prepare("INSERT INTO courses (title, description, teacher_id, is_active) VALUES (:title, :desc, :tid, 1)");
            $stmt->execute([
                ':title' => $title,
                ':desc' => $description,
                ':tid' => $teacherId,
            ]);
            $message = 'Course created.';
        }
    }
}

$coursesStmt = $pdo->prepare("
  SELECT id, title, description, is_active, created_at
  FROM courses
  WHERE teacher_id = :tid
  ORDER BY created_at DESC
");
$coursesStmt->execute([':tid' => $teacherId]);
$courses = $coursesStmt->fetchAll();
?>

<div class="card">
  <h1 style="margin-top:0;">Teacher Dashboard</h1>

  <?php if ($message): ?><div class="notice ok"><?= e($message); ?></div><?php endif; ?>
  <?php if ($error): ?><div class="notice error"><?= e($error); ?></div><?php endif; ?>

  <div class="grid-2">
    <div>
      <h2>Create Course</h2>
      <form method="POST">
        <?= csrf_field(); ?>
        <input type="hidden" name="action" value="create_course">
        <div style="margin-top:10px;">
          <label>Course Title</label>
          <input type="text" name="title" required>
        </div>
        <div style="margin-top:10px;">
          <label>Description</label>
          <textarea name="description" rows="4" placeholder="Short description..."></textarea>
        </div>
        <div style="margin-top:12px;">
          <button class="btn btn-primary" type="submit">Create</button>
        </div>
      </form>
    </div>

    <div>
      <h2>My Courses</h2>
      <?php if (!$courses): ?>
        <div class="muted">No courses yet. Create one.</div>
      <?php else: ?>
        <table>
          <thead>
            <tr>
              <th>Course</th>
              <th>Status</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($courses as $c): ?>
              <tr>
                <td>
                  <div style="font-weight:900;"><?= e($c['title']); ?></div>
                  <div class="muted" style="font-size:13px;"><?= e((string)$c['description']); ?></div>
                </td>
                <td class="muted"><?= ((int)$c['is_active'] === 1) ? 'Active' : 'Inactive'; ?></td>
                <td>
                  <a class="btn btn-ghost" href="index.php?page=teacher_course_manage&course_id=<?= (int)$c['id']; ?>" style="display:inline-block; padding:8px 10px; text-decoration:none;">Manage</a>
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

