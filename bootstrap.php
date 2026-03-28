<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../config.php';

function bootstrap_admin_if_missing(): void
{
    $pdo = db();

    // If schema isn't installed yet, the `users` table won't exist.
    try {
        global $DB_NAME;
        $tableStmt = $pdo->prepare("
            SELECT 1
            FROM information_schema.tables
            WHERE table_schema = :db AND table_name = 'users'
            LIMIT 1
        ");
        $tableStmt->execute([':db' => (string)($DB_NAME ?? 'learning_platform')]);
        $hasUsersTable = (bool)$tableStmt->fetch();
        if (!$hasUsersTable) {
            http_response_code(500);
            echo "Database schema not found. Please import `schema.sql` into MySQL first.";
            exit;
        }
    } catch (PDOException $e) {
        http_response_code(500);
        echo "Database schema check failed: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        exit;
    }

    $stmt = $pdo->prepare("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
    $stmt->execute();
    $existing = $stmt->fetch();
    if ($existing) {
        return;
    }

    $email = trim((string)$GLOBALS['BOOTSTRAP_ADMIN_EMAIL']);
    $password = (string)$GLOBALS['BOOTSTRAP_ADMIN_PASSWORD'];
    if ($email === '' || $password === '') {
        // If you cleared bootstrap credentials, don't block app startup.
        return;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("
        INSERT INTO users (name, email, password_hash, role, is_active)
        VALUES (:name, :email, :hash, 'admin', 1)
    ");
    $stmt->execute([
        ':name' => 'Platform Admin',
        ':email' => $email,
        ':hash' => $hash,
    ]);
}

bootstrap_admin_if_missing();

