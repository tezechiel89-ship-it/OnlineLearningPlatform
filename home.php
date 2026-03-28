<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';

$u = current_user();
$pdo = db();

// Show a public list of active courses (students can enroll; teachers/admins will see it via dashboards).
$courses = $pdo->query("
  SELECT c.id, c.title, c.description, u.name AS teacher_name
  FROM courses c
  JOIN users u ON u.id = c.teacher_id
  WHERE c.is_active = 1
  ORDER BY c.created_at DESC
  LIMIT 10
")->fetchAll();
?>
<?php require __DIR__ . '/../includes/header.php'; ?>

<div class="card" style="margin-bottom: 16px;">
  <h1 style="margin:0 0 6px 0;">Online Learning Platform</h1>
  <p class="muted" style="margin:0; line-height:1.4;">
    Students enroll and access course materials. Teachers create courses, assignments, quizzes, and exams. Admins manage users and oversee the platform.
  </p>
</div>

<div class="grid-2">
  <div class="card">
    <h2 style="margin-top:0;">Active Courses</h2>
    <?php if (!$courses): ?>
      <div class="muted">No courses yet.</div>
    <?php else: ?>
      <table>
        <thead>
          <tr>
            <th>Course</th>
            <th>Teacher</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($courses as $c): ?>
            <tr>
              <td>
                <div style="font-weight:900;"><?= e($c['title']); ?></div>
                <div class="muted" style="font-size:13px;"><?= e((string)$c['description']); ?></div>
              </td>
              <td class="muted"><?= e($c['teacher_name']); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 style="margin-top:0;">Get Started</h2>
    <?php if ($u): ?>
      <div class="notice ok">
        You are logged in as <strong><?= e($u['name']); ?></strong> (<strong><?= e((string)$u['role']); ?></strong>).
      </div>
      <a class="btn btn-primary" href="index.php?page=dashboard" style="display:inline-block; text-decoration:none;">Go to Dashboard</a>
    <?php else: ?>
      <div class="notice ok">
        Create a student account to enroll in courses and submit assignments.
      </div>
      <div style="display:flex; gap:10px; flex-wrap:wrap;">
        <a class="btn btn-primary" href="index.php?page=login" style="display:inline-block; text-decoration:none;">Login</a>
        <a class="btn btn-ghost" href="index.php?page=register" style="display:inline-block; text-decoration:none;">Register</a>
      </div>
      <p class="muted" style="margin-top:14px; font-size:13px;">
        Teachers and Admin accounts are created by the Admin in the system.
      </p>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

