<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    // Import config vars into function scope.
    global $DB_HOST, $DB_NAME, $DB_USER, $DB_PASS;
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', (string)$DB_HOST, (string)$DB_NAME);
    $pdo = new PDO($dsn, (string)$DB_USER, (string)$DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

