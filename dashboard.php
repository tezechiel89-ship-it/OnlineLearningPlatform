<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';

require_login();
require_active_user();

$u = current_user();
if (!$u) {
    redirect('index.php?page=login');
}

switch ($u['role']) {
    case 'student':
        require __DIR__ . '/student_dashboard.php';
        break;
    case 'teacher':
        require __DIR__ . '/teacher_dashboard.php';
        break;
    case 'admin':
        require __DIR__ . '/admin_dashboard.php';
        break;
    default:
        http_response_code(403);
        echo 'Unknown role.';
}

