<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/csrf.php';

$error = '';
$ok = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate_or_die();

    $name = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($name === '' || $email === '' || $password === '') {
        $error = 'All fields are required.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } else {
        $pdo = db();
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("
                INSERT INTO users (name, email, password_hash, role, is_active)
                VALUES (:name, :email, :hash, 'student', 1)
            ");
            $stmt->execute([
                ':name' => $name,
                ':email' => $email,
                ':hash' => $hash,
            ]);
            $ok = 'Account created. You can log in now.';
        } catch (PDOException $ex) {
            // Most likely duplicate email.
            $error = 'Could not create account. Email may already be in use.';
        }
    }
}
?>
<?php require __DIR__ . '/../includes/header.php'; ?>

<div class="card">
  <h1 style="margin-top:0;">Student Registration</h1>

  <?php if ($error): ?>
    <div class="notice error"><?= e($error); ?></div>
  <?php endif; ?>
  <?php if ($ok): ?>
    <div class="notice ok"><?= e($ok); ?></div>
  <?php endif; ?>

  <form method="POST">
    <?= csrf_field(); ?>

    <div class="row">
      <div>
        <label>Full Name</label>
        <input type="text" name="name" required placeholder="Your name">
      </div>
      <div>
        <label>Email</label>
        <input type="email" name="email" required placeholder="you@example.com">
      </div>
    </div>

    <div style="margin-top:10px;">
      <label>Password</label>
      <input type="password" name="password" required placeholder="At least 6 characters">
    </div>

    <div style="margin-top:14px;">
      <button class="btn btn-primary" type="submit">Create Account</button>
      <a class="btn btn-ghost" href="index.php?page=login" style="display:inline-block; margin-left:10px; text-decoration:none;">Back to Login</a>
    </div>
  </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

