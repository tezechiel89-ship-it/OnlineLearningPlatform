<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/csrf.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate_or_die();

    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Email and password are required.';
    } else {
        $pdo = db();
        $stmt = $pdo->prepare("SELECT id, name, email, password_hash, role, is_active FROM users WHERE email = :email LIMIT 1");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Invalid credentials.';
        } else {
            if ((int)$user['is_active'] !== 1) {
                $error = 'Your account is inactive. Please contact the administrator.';
            } else {
                boot_session();
                $_SESSION['user_id'] = (int)$user['id'];
                redirect('index.php?page=dashboard');
            }
        }
    }
}

?>
<?php require __DIR__ . '/../includes/header.php'; ?>

<div class="card">
  <h1 style="margin-top:0;">Login</h1>

  <?php if ($error): ?>
    <div class="notice error"><?= e($error); ?></div>
  <?php endif; ?>

  <form method="POST">
    <?= csrf_field(); ?>

    <div class="row">
      <div>
        <label>Email</label>
        <input type="email" name="email" required placeholder="you@example.com">
      </div>
      <div>
        <label>Password</label>
        <input type="password" name="password" required placeholder="••••••••">
      </div>
    </div>

    <div style="margin-top:14px;">
      <button class="btn btn-primary" type="submit">Login</button>
      <a class="btn btn-ghost" href="index.php?page=register" style="display:inline-block; margin-left:10px; text-decoration:none;">Register (Student)</a>
    </div>

    <div style="margin-top:14px; display:flex; gap:10px; flex-wrap:wrap;">
      <a class="btn btn-ghost" href="index.php?page=forgot_password&role=student" style="display:inline-block; text-decoration:none;">Forgot Password (Student)</a>
      <a class="btn btn-ghost" href="index.php?page=forgot_password&role=teacher" style="display:inline-block; text-decoration:none;">Forgot Password (Teacher)</a>
    </div>
  </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

