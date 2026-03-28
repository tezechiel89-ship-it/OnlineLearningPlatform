<?php
declare(strict_types=1);

// Correct paths because this file is in the project root
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/csrf.php';

require_role(['admin']);   // Only admin can view

$pdo = db();

// Fetch all teachers with their courses
$teachersCourses = $pdo->query("
    SELECT 
        u.id AS teacher_id,
        u.name AS teacher_name,
        u.email AS teacher_email,
        c.id AS course_id,
        c.title AS course_title,
        c.description AS course_description,
        c.is_active,
        c.created_at
    FROM users u
    LEFT JOIN courses c ON u.id = c.teacher_id
    WHERE u.role = 'teacher'
    ORDER BY u.name, c.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Group courses per teacher
$grouped = [];
foreach ($teachersCourses as $row) {
    $tid = $row['teacher_id'];
    if (!isset($grouped[$tid])) {
        $grouped[$tid] = [
            'teacher_id' => $tid,
            'name'       => $row['teacher_name'],
            'email'      => $row['teacher_email'],
            'courses'    => []
        ];
    }
    if ($row['course_id'] !== null) {
        $grouped[$tid]['courses'][] = [
            'course_id'     => $row['course_id'],
            'title'         => $row['course_title'],
            'description'   => $row['course_description'],
            'is_active'     => (bool)$row['is_active'],
            'created_at'    => $row['created_at']
        ];
    }
}

require __DIR__ . '/includes/header.php';
?>

<div class="card">
    <h1 style="margin-top:0;">Teachers & Their Courses</h1>

    <?php if (empty($grouped)): ?>
        <div class="muted">No teachers found.</div>
    <?php else: ?>
        <div style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse;">
                <thead>
                    <tr style="border-bottom:1px solid #ddd; text-align:left;">
                        <th style="padding:8px 0;">Teacher</th>
                        <th style="padding:8px 0;">Email</th>
                        <th style="padding:8px 0;">Courses</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($grouped as $teacher): ?>
                        <tr style="border-bottom:1px solid #f0f0f0;">
                            <td style="padding:8px 0; vertical-align:top;"><?= e($teacher['name']); ?></td>
                            <td style="padding:8px 0; vertical-align:top;"><?= e($teacher['email']); ?></td>
                            <td style="padding:8px 0;">
                                <?php if (empty($teacher['courses'])): ?>
                                    <span class="muted">No courses</span>
                                <?php else: ?>
                                    <ul style="margin:0; padding-left:20px;">
                                        <?php foreach ($teacher['courses'] as $course): ?>
                                            <li>
                                                <strong><?= e($course['title']); ?></strong>
                                                <span class="muted">(<?= $course['is_active'] ? 'Active' : 'Inactive'; ?>)</span>
                                                <?php if ($course['description']): ?>
                                                    <div class="muted" style="font-size:0.85em;"><?= e($course['description']); ?></div>
                                                <?php endif; ?>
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