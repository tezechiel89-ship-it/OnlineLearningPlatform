<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../config.php';

function boot_session(): void
{
    static $started = false;
    if ($started) {
        return;
    }

    // Note: For production, set secure=true when using HTTPS.
    $cookieParams = session_get_cookie_params();
    $cookieParams['samesite'] = 'Lax';

    session_set_cookie_params($cookieParams);
    session_start();
    $started = true;
}

function current_user(): ?array
{
    boot_session();
    $uid = $_SESSION['user_id'] ?? null;
    if (!$uid) {
        return null;
    }

    $pdo = db();
    $stmt = $pdo->prepare("SELECT id, name, email, role, is_active FROM users WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => (int)$uid]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function require_login(): void
{
    if (!current_user()) {
        header('Location: index.php?page=login');
        exit;
    }
}

function require_active_user(): void
{
    $u = current_user();
    if (!$u || (int)$u['is_active'] !== 1) {
        http_response_code(403);
        echo 'Your account is inactive. Please contact an administrator.';
        exit;
    }
}

function require_role(array $roles): void
{
    $u = current_user();
    if (!$u) {
        header('Location: index.php?page=login');
        exit;
    }
    if (!in_array($u['role'], $roles, true)) {
        http_response_code(403);
        echo 'Access denied.';
        exit;
    }
}

function logout(): void
{
    boot_session();
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool)$params['secure'], (bool)$params['httponly']);
    }
    session_destroy();
}

