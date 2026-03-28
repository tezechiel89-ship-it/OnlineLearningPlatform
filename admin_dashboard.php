<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/helpers.php';

require_role(['admin']);

require __DIR__ . '/../includes/header.php';

$pdo = db();
$counts = $pdo->query("
  SELECT
    SUM(role='student') AS students,
    SUM(role='teacher') AS teachers,
    SUM(role='admin') AS admins
  FROM users
")->fetch();
?>

<div class="card">
  <h1 style="margin-top:0;">Admin Dashboard</h1>
  <div class="grid-2">
    <div>
      <h2>Users</h2>
      <div class="muted">Manage all users and activation status.</div>
      <div style="margin-top:12px;">
        <a class="btn btn-primary" href="index.php?page=admin_users" style="display:inline-block; text-decoration:none;">Manage Users</a>
      </div>
    </div>
    <div>
      <h2>Platform Overview</h2>
       <table>
        <tbody>
          <tr><td>Students</td><td class="muted"><?= e((string)($counts['students'] ?? 0)); ?></td></tr>
          <tr><td>Teachers</td><td class="muted"><?= e((string)($counts['teachers'] ?? 0)); ?></td></tr>
          <tr><td>Admins</td><td class="muted"><?= e((string)($counts['admins'] ?? 0)); ?></td></tr>
        </tbody>
      </table>
    
  </div>
</div>

<div class="card">
  <h2>Enrollments & Courses</h2>
  <div class="grid-2">
    <div>
      <h3>Student Enrollments</h3>
      <div class="muted">View which students are enrolled in which courses.</div>
      <div style="margin-top:12px;">
        <a class="btn btn-primary" href="view_student.php" style="display:inline-block; text-decoration:none;">View Enrollments</a>
      </div>
    </div>
    <div>
      <h3>Teacher Courses</h3>
      <div class="muted">View teachers and the courses they are assigned to.</div>
      <div style="margin-top:12px;">
        <a class="btn btn-primary" href="view_teacher.php" style="display:inline-block; text-decoration:none;">View Teachers & Courses</a>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>