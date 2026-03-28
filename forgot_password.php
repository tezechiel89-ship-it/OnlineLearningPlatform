<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/csrf.php';

$pdo = db();

$role = strtolower((string)($_GET['role'] ?? 'student'));
if (!in_array($role, ['student', 'teacher'], true)) {
    $role = 'student';
}

$error = '';
$message = '';

// Keep reset state inside session (no tokens stored in DB).
boot_session();

$resetUserId = $_SESSION['pw_reset_user_id'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate_or_die();
    $action = (string)($_POST['action'] ?? '');

    if ($role === 'student' && $action === 'find_student_by_name') {
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        if ($fullName === '') {
            $error = 'Full name is required.';
        } else {
            // Per requirements: student provides full name.
            $stmt = $pdo->prepare("
              SELECT id, name
              FROM users
              WHERE role = 'student' AND is_active = 1 AND name = :name
              LIMIT 2
            ");
            $stmt->execute([':name' => $fullName]);
            $found = $stmt->fetchAll();
            if (!$found) {
                $error = 'No active student account found with that full name.';
            } elseif (count($found) > 1) {
                $error = 'Multiple accounts found for that name. Please contact admin support.';
            } else {
                $_SESSION['pw_reset_user_id'] = (int)$found[0]['id'];
                $resetUserId = (int)$found[0]['id'];
                $message = 'Name verified. Please set a new password below.';
            }
        }
    } elseif ($role === 'student' && $action === 'reset_student_password') {
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        if (!$resetUserId) {
            $error = 'Reset session expired. Please try again.';
        } elseif ($fullName === '' || $newPassword === '' || $confirmPassword === '') {
            $error = 'All fields are required.';
        } elseif (strlen($newPassword) < 6) {
            $error = 'Password must be at least 6 characters.';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'Passwords do not match.';
        } else {
            // Confirm the same user is still a student with that full name.
            $stmt = $pdo->prepare("
              SELECT id
              FROM users
              WHERE id = :id AND role = 'student' AND is_active = 1 AND name = :name
              LIMIT 1
            ");
            $stmt->execute([':id' => (int)$resetUserId, ':name' => $fullName]);
            $u = $stmt->fetch();
            if (!$u) {
                $error = 'Reset failed. Please try again.';
            } else {
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $upd = $pdo->prepare("UPDATE users SET password_hash = :hash WHERE id = :id");
                $upd->execute([':hash' => $hash, ':id' => (int)$resetUserId]);
                unset($_SESSION['pw_reset_user_id']);
                $resetUserId = null;
                $message = 'Password updated successfully. You can log in now.';
            }
        }
    } else {
        $error = 'Invalid request.';
    }
}

require __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <h1 style="margin-top:0;">Forgot Password</h1>

  <?php if ($error): ?>
    <div class="notice error"><?= e($error); ?></div>
  <?php endif; ?>
  <?php if ($message): ?>
    <div class="notice ok"><?= e($message); ?></div>
  <?php endif; ?>

  <?php if ($role === 'teacher'): ?>
    <div class="muted" style="margin-top:10px;">
      Teachers: please contact the Admin for password support.
    </div>
    <div class="card" style="margin-top:12px; background:#fff;">
      <div style="font-weight:900;">+250782593317</div>
      <div class="muted" style="font-size:13px; margin-top:6px;">
        We will help you reset your access.
      </div>
    </div>
    <div style="margin-top:14px;">
      <a class="btn btn-ghost" href="index.php?page=login" style="display:inline-block; text-decoration:none; width:auto;">Back to Login</a>
    </div>
  <?php else: ?>
    <?php if (!$resetUserId): ?>
      <form method="POST">
        <?= csrf_field(); ?>
        <input type="hidden" name="action" value="find_student_by_name">

        <div style="margin-top:10px;">
          <label>Your full name</label>
          <input type="text" name="full_name" required placeholder="e.g., Emma Watson">
        </div>

        <div style="margin-top:12px;">
          <button class="btn btn-primary" type="submit">Verify & Continue</button>
        </div>
      </form>
    <?php else: ?>
      <form method="POST">
        <?= csrf_field(); ?>
        <input type="hidden" name="action" value="reset_student_password">

        <div style="margin-top:10px;">
          <label>Confirm your full name</label>
          <input type="text" name="full_name" required placeholder="Must match your account name">
        </div>

        <div style="margin-top:10px;">
          <label>New password</label>
          <input type="password" name="new_password" required placeholder="At least 6 characters">
        </div>

        <div style="margin-top:10px;">
          <label>Confirm new password</label>
          <input type="password" name="confirm_password" required placeholder="Repeat password">
        </div>

        <div style="margin-top:12px;">
          <button class="btn btn-primary" type="submit">Reset Password</button>
        </div>
      </form>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

