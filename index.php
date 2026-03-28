<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/auth.php';

$page = $_GET['page'] ?? 'home';

// Normalize page name (avoid path traversal).
$page = preg_replace('/[^a-z0-9_]/i', '', (string)$page);

switch ($page) {
    case 'home':
        require __DIR__ . '/pages/home.php';
        break;
    case 'login':
        require __DIR__ . '/pages/login.php';
        break;
    case 'register':
        require __DIR__ . '/pages/register.php';
        break;
    case 'logout':
        require __DIR__ . '/pages/logout.php';
        break;
    case 'dashboard':
        require __DIR__ . '/pages/dashboard.php';
        break;
    case 'course_view':
        require __DIR__ . '/pages/course_view.php';
        break;
    case 'teacher_course_manage':
        require __DIR__ . '/pages/teacher_course_manage.php';
        break;
    case 'teacher_assignment_grade':
        require __DIR__ . '/pages/teacher_assignment_grade.php';
        break;
    case 'teacher_assessment_questions':
        require __DIR__ . '/pages/teacher_assessment_questions.php';
        break;
    case 'student_take_assessment':
        require __DIR__ . '/pages/student_take_assessment.php';
        break;
    case 'admin_users':
        require __DIR__ . '/pages/admin_users.php';
        break;
    case 'material_download':
        require __DIR__ . '/pages/material_download.php';
        break;
    case 'submission_download':
        require __DIR__ . '/pages/submission_download.php';
        break;
    case 'forgot_password':
        require __DIR__ . '/pages/forgot_password.php';
        break;
    default:
        http_response_code(404);
        require __DIR__ . '/pages/not_found.php';
        break;
}

