<?php
declare(strict_types=1);

// Correct paths because this file is in the project root
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/csrf.php';

require_role(['admin']);   // Only admin can view

$message = '';
$error = '';

$pdo = db();

// Handle unenroll action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'unenroll') {
    csrf_validate_or_die();
    $studentId = (int)($_POST['student_id'] ?? 0);
    $courseId  = (int)($_POST['course_id'] ?? 0);

    if ($studentId > 0 && $courseId > 0) {
        $stmt = $pdo->prepare("DELETE FROM course_enrollments WHERE student_id = :sid AND course_id = :cid");
        $stmt->execute([':sid' => $studentId, ':cid' => $courseId]);
        $message = 'Enrollment removed.';
    } else {
        $error = 'Invalid student or course.';
    }
}

// Fetch all students with their enrolled courses
$studentsEnrollments = $pdo->query("
    SELECT 
        u.id AS student_id,
        u.name AS student_name,
        u.email AS student_email,
        c.id AS course_id,
        c.title AS course_title,
        u2.name AS teacher_name
    FROM users u
    LEFT JOIN course_enrollments e ON u.id = e.student_id
    LEFT JOIN courses c ON e.course_id = c.id
    LEFT JOIN users u2 ON c.teacher_id = u2.id
    WHERE u.role = 'student'
    ORDER BY u.name, c.title
")->fetchAll(PDO::FETCH_ASSOC);

// Group enrollments per student
$grouped = [];
foreach ($studentsEnrollments as $row) {
    $sid = $row['student_id'];
    if (!isset($grouped[$sid])) {
        $grouped[$sid] = [
            'student_id' => $sid,
            'name'       => $row['student_name'],
            'email'      => $row['student_email'],
            'courses'    => []
        ];
    }
    if ($row['course_id'] !== null) {
        $grouped[$sid]['courses'][] = [
            'course_id'    => $row['course_id'],
            'title'        => $row['course_title'],
            'teacher_name' => $row['teacher_name']
        ];
    }
}

require __DIR__ . '/includes/header.php';
?>

<div class="card">
    <h1 style="margin-top:0;">Student Enrollments</h1>

    <?php if ($message): ?><div class="notice ok"><?= e($message); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="notice error"><?= e($error); ?></div><?php endif; ?>

    <?php if (empty($grouped)): ?>
        <div class="muted">No students found.</div>
    <?php else: ?>
        <div style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse;">
                <thead>
                    <tr style="border-bottom:1px solid #ddd; text-align:left;">
                        <th style="padding:8px 0;">Student</th>
                        <th style="padding:8px 0;">Email</th>
                        <th style="padding:8px 0;">Enrolled Courses</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($grouped as $student): ?>
                        <tr style="border-bottom:1px solid #f0f0f0;">
                            <td style="padding:8px 0; vertical-align:top;"><?= e($student['name']); ?></td>
                            <td style="padding:8px 0; vertical-align:top;"><?= e($student['email']); ?></td>
                            <td style="padding:8px 0;">
                                <?php if (empty($student['courses'])): ?>
                                    <span class="muted">No enrollments</span>
                                <?php else: ?>
                                    <ul style="margin:0; padding-left:20px;">
                                        <?php foreach ($student['courses'] as $course): ?>
                                            <li>
                                                <strong><?= e($course['title']); ?></strong>
                                                <span class="muted">(<?= e($course['teacher_name']); ?>)</span>
                                                <form method="POST" style="display:inline; margin-left:10px;">
                                                    <?= csrf_field(); ?>
                                                    <input type="hidden" name="action" value="unenroll">
                                                    <input type="hidden" name="student_id" value="<?= $student['student_id']; ?>">
                                                    <input type="hidden" name="course_id" value="<?= (int)$course['course_id']; ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm" style="padding:2px 6px; font-size:0.8rem;">Remove</button>
                                                </form>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>