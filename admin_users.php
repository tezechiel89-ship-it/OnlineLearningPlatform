<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/csrf.php';

require_role(['admin']);

$pdo = db();
$message = '';
$error = '';

$editUserId = isset($_GET['edit_user_id']) ? (int)($_GET['edit_user_id'] ?? 0) : 0;
$editing = false;
$editUser = null;

if ($editUserId > 0) {
    $stmt = $pdo->prepare("SELECT id, name, email, role, is_active, created_at FROM users WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $editUserId]);
    $editUser = $stmt->fetch();
    $editing = (bool)$editUser;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate_or_die();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_user') {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $role = trim((string)($_POST['role'] ?? 'student'));
        $password = (string)($_POST['password'] ?? '');
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '' || $email === '' || $password === '') {
            $error = 'Name, email, and password are required.';
        } elseif (!in_array($role, ['student', 'teacher', 'admin'], true)) {
            $error = 'Invalid role.';
        } elseif (strlen($password) < 6) {
            $error = 'Password must be at least 6 characters.';
        } else {
            try {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("
                  INSERT INTO users (name, email, password_hash, role, is_active)
                  VALUES (:name, :email, :hash, :role, :active)
                ");
                $stmt->execute([
                    ':name' => $name,
                    ':email' => $email,
                    ':hash' => $hash,
                    ':role' => $role,
                    ':active' => $isActive ? 1 : 0,
                ]);
                $message = 'User created.';
                $editUserId = 0;
            } catch (PDOException $ex) {
                $error = 'Could not create user. Email may already exist.';
            }
        }
    } elseif ($action === 'update_user') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $role = trim((string)($_POST['role'] ?? ''));
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $password = (string)($_POST['password'] ?? '');

        if ($userId <= 0) {
            $error = 'Invalid user.';
        } elseif ($name === '' || $email === '' || !in_array($role, ['student', 'teacher', 'admin'], true)) {
            $error = 'Invalid input.';
        } else {
            try {
                if ($password !== '') {
                    if (strlen($password) < 6) {
                        $error = 'Password must be at least 6 characters.';
                        throw new RuntimeException('invalid_pw');
                    }
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("
                      UPDATE users
                      SET name = :name,
                          email = :email,
                          role = :role,
                          is_active = :active,
                          password_hash = :hash
                      WHERE id = :id
                    ");
                    $stmt->execute([
                        ':name' => $name,
                        ':email' => $email,
                        ':role' => $role,
                        ':active' => $isActive ? 1 : 0,
                        ':hash' => $hash,
                        ':id' => $userId,
                    ]);
                } else {
                    $stmt = $pdo->prepare("
                      UPDATE users
                      SET name = :name,
                          email = :email,
                          role = :role,
                          is_active = :active
                      WHERE id = :id
                    ");
                    $stmt->execute([
                        ':name' => $name,
                        ':email' => $email,
                        ':role' => $role,
                        ':active' => $isActive ? 1 : 0,
                        ':id' => $userId,
                    ]);
                }

                $message = 'User updated.';
            } catch (Throwable $ex) {
                if ($error === '') {
                    $error = 'Could not update user. Email may already exist.';
                }
            }
        }
    } elseif ($action === 'delete_user') {
        $userId = (int)($_POST['user_id'] ?? 0);
        if ($userId <= 0) {
            $error = 'Invalid user.';
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = :id");
                $stmt->execute([':id' => $userId]);
                $message = 'User deleted.';
                if ($editUserId === $userId) {
                    $editUserId = 0;
                }
            } catch (PDOException $ex) {
                $error = 'Delete failed (likely due to related data). Try deactivate instead.';
            }
        }
    }
}

$usersStmt = $pdo->query("
  SELECT id, name, email, role, is_active, created_at
  FROM users
  ORDER BY role, is_active DESC, created_at DESC
");
$users = $usersStmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <h1 style="margin-top:0;">Admin - Manage Users</h1>
  <?php if ($message): ?><div class="notice ok"><?= e($message); ?></div><?php endif; ?>
  <?php if ($error): ?><div class="notice error"><?= e($error); ?></div><?php endif; ?>

  <div class="grid-2">
    <div>
      <h2 style="margin-top:0;">User List</h2>
      <table>
        <thead>
          <tr>
            <th>User</th>
            <th>Role</th>
            <th>Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $user): ?>
            <tr>
              <td>
                <div style="font-weight:900;"><?= e($user['name']); ?></div>
                <div class="muted" style="font-size:13px;"><?= e((string)$user['email']); ?></div>
              </td>
              <td class="muted"><?= e((string)$user['role']); ?></td>
              <td class="muted"><?= ((int)$user['is_active'] === 1) ? 'Active' : 'Inactive'; ?></td>
              <td style="min-width:230px;">
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                  <a class="btn btn-ghost" href="index.php?page=admin_users&edit_user_id=<?= (int)$user['id']; ?>" style="text-decoration:none; display:inline-block;">
                    Edit
                  </a>
                  <form method="POST">
                    <?= csrf_field(); ?>
                    <input type="hidden" name="action" value="delete_user">
                    <input type="hidden" name="user_id" value="<?= (int)$user['id']; ?>">
                    <button class="btn btn-danger" type="submit" onclick="return confirm('Delete this user?');">Delete</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div>
      <h2 style="margin-top:0;"><?= $editing ? 'Edit User' : 'Create User' ?></h2>

      <form method="POST">
        <?= csrf_field(); ?>
        <input type="hidden" name="action" value="<?= $editing ? 'update_user' : 'create_user'; ?>">
        <?php if ($editing): ?>
          <input type="hidden" name="user_id" value="<?= (int)$editUser['id']; ?>">
        <?php endif; ?>

        <div style="margin-top:10px;">
          <label>Name</label>
          <input type="text" name="name" required value="<?= $editing ? e((string)$editUser['name']) : ''; ?>">
        </div>

        <div style="margin-top:10px;">
          <label>Email</label>
          <input type="email" name="email" required value="<?= $editing ? e((string)$editUser['email']) : ''; ?>">
        </div>

        <div style="margin-top:10px;">
          <label>Role</label>
          <select name="role">
            <?php foreach (['student', 'teacher', 'admin'] as $r): ?>
              <option value="<?= e($r); ?>" <?= $editing && $editUser['role'] === $r ? 'selected' : ''; ?>><?= e($r); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div style="margin-top:10px;">
          <label>
            <input type="checkbox" name="is_active" value="1" <?= $editing ? ((int)$editUser['is_active'] === 1 ? 'checked' : '') : 'checked'; ?>>
            Active
          </label>
        </div>

        <div style="margin-top:10px;">
          <label>Password <?= $editing ? '(leave blank to keep unchanged)' : '' ?></label>
          <input type="password" name="password" <?= $editing ? '' : 'required' ?> placeholder="<?= $editing ? 'Optional' : 'At least 6 characters' ?>">
        </div>

        <div style="margin-top:12px;">
          <button class="btn btn-primary" type="submit"><?= $editing ? 'Save Changes' : 'Create User' ?></button>
          <?php if ($editing): ?>
            <a class="btn btn-ghost" href="index.php?page=admin_users" style="display:inline-block; margin-left:10px; text-decoration:none;">Cancel</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

