<?php
declare(strict_types=1);

// ========= Database =========
// Update these for your local MySQL.
$DB_HOST = 'localhost';
$DB_NAME = 'online_learning';
$DB_USER = 'root';
$DB_PASS = '';

// ========= App =========
// Used for CSRF + session cookies.
$APP_SECRET = 'change_this_secret_in_production';

// ========= Bootstrap =========
// First run will auto-create the admin user if none exists.
$BOOTSTRAP_ADMIN_EMAIL = 'admin@local';
$BOOTSTRAP_ADMIN_PASSWORD = 'admin12345';

// ========= Paths =========
$BASE_DIR = __DIR__;
$UPLOAD_DIR = $BASE_DIR . DIRECTORY_SEPARATOR . 'uploads';

