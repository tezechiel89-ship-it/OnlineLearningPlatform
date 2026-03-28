<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';

$u = current_user();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Learning Platform</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <div class="container">
    <header>
      <div class="topbar">
        <div class="brand">
          <div class="logo">L</div>
          <div>
            <div style="font-size: 18px; font-weight: 900;">Learning Platform</div>
            <div class="muted" style="font-size: 13px;">Student, Teacher, Admin role-based system</div>
          </div>
        </div>
        <nav style="display:flex; gap: 14px; align-items:center; flex-wrap:wrap;">
          <?php if ($u): ?>
            <span class="muted" style="font-size: 13px;">
              Logged in as <strong><?= e($u['name']); ?></strong> (<strong><?= e((string)$u['role']); ?></strong>)
            </span>
            <a href="index.php?page=dashboard">Dashboard</a>
            <a href="index.php?page=logout" style="color:#b91c1c;">Logout</a>
          <?php else: ?>
            <a href="index.php?page=login">Login</a>
            <a href="index.php?page=register">Register (Student)</a>
          <?php endif; ?>
        </nav>
      </div>
    </header>

