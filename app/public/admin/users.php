<?php
declare(strict_types=1);
require_once __DIR__ . '/../../src/bootstrap.php';

$admin = require_role('ADMIN');
header('Cache-Control: no-store, private');
$error = null;

function posted_string(string $key, int $maxLength): ?string
{
    $value = $_POST[$key] ?? null;
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return null;
    }
    $value = trim($value);
    return mb_strlen($value, 'UTF-8') <= $maxLength ? $value : null;
}

function chosen_role(PDO $database, string $name): int
{
    if (!in_array($name, ['HR', 'ADMIN'], true)) {
        throw new InvalidArgumentException('Invalid role.');
    }
    $statement = $database->prepare('SELECT id FROM roles WHERE name = :name');
    $statement->execute(['name' => $name]);
    $id = $statement->fetchColumn();
    if ($id === false) {
        throw new RuntimeException('Role is not configured');
    }
    return (int) $id;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        audit_event('manage_user', 'users', $admin['username'], 'refused', (int) $admin['id']);
        http_response_code(403);
        exit('Invalid request. Refresh the page and try again.');
    }
    $action = posted_string('action', 30);
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    try {
        $database = app_database();
        if ($action === 'create') {
            $firstName = posted_string('first_name', 100);
            $lastName = posted_string('last_name', 100);
            $username = posted_string('username', 100);
            $email = posted_string('email', 254);
            $password = $_POST['password'] ?? null;
            $role = posted_string('role', 30);
            if (!$firstName || !$lastName || !$username || !$email || !is_string($password) || !$role
                || !preg_match('/\A[a-zA-Z0-9._-]{3,100}\z/D', $username)
                || !filter_var($email, FILTER_VALIDATE_EMAIL)
                || strlen($password) < 12 || strlen($password) > 1024) {
                throw new InvalidArgumentException('Enter valid account details and a password of at least 12 characters.');
            }
            $roleId = chosen_role($database, $role);
            $statement = $database->prepare('INSERT INTO users
                (role_id, first_name, last_name, username, email, password_hash, is_active)
                VALUES (:role_id, :first_name, :last_name, :username, :email, :password_hash, 1)');
            $statement->execute([
                'role_id' => $roleId, 'first_name' => $firstName, 'last_name' => $lastName,
                'username' => $username, 'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $target = 'user:' . $database->lastInsertId();
        } elseif (in_array($action, ['status', 'role', 'password'], true) && $id && $id !== (int) $admin['id']) {
            $target = 'user:' . $id;
            if ($action === 'status') {
                $active = posted_string('is_active', 1);
                if (!in_array($active, ['0', '1'], true)) {
                    throw new InvalidArgumentException('Invalid account status.');
                }
                $statement = $database->prepare('UPDATE users SET is_active = :active WHERE id = :id');
                $statement->execute(['active' => (int) $active, 'id' => $id]);
            } elseif ($action === 'role') {
                $role = posted_string('role', 30);
                $roleId = chosen_role($database, $role ?? '');
                $statement = $database->prepare('UPDATE users SET role_id = :role_id WHERE id = :id');
                $statement->execute(['role_id' => $roleId, 'id' => $id]);
            } else {
                $password = $_POST['password'] ?? null;
                if (!is_string($password) || strlen($password) < 12 || strlen($password) > 1024) {
                    throw new InvalidArgumentException('Enter a password of at least 12 characters.');
                }
                $statement = $database->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
                $statement->execute(['hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $id]);
            }
            if ($statement->rowCount() < 1) {
                throw new InvalidArgumentException('Account not found or no change was made.');
            }
        } else {
            throw new InvalidArgumentException('Invalid action or account.');
        }
        audit_event('manage_user_' . $action, $target, $admin['username'], 'allowed', (int) $admin['id']);
        $_SESSION['admin_notice'] = 'Account updated successfully.';
        header('Location: /admin/users.php', true, 303);
        exit;
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
        http_response_code(400);
    } catch (PDOException $exception) {
        error_log('MEDICONNECT account operation failed: ' . $exception->getMessage());
        $error = $exception->getCode() === '23000'
            ? 'Username or email is already in use.' : 'The account could not be updated.';
        http_response_code(400);
    } catch (Throwable $exception) {
        error_log('MEDICONNECT account operation failed: ' . $exception->getMessage());
        $error = 'The account could not be updated.';
        http_response_code(503);
    }
    audit_event('manage_user_' . ($action ?? 'invalid'), isset($target) ? $target : 'users',
        $admin['username'], 'refused', (int) $admin['id']);
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

try {
    $accounts = app_database()->query('SELECT users.id, users.first_name, users.last_name,
        users.username, users.email, users.is_active, roles.name AS role
        FROM users JOIN roles ON roles.id = users.role_id ORDER BY users.id')->fetchAll();
    audit_event('view_users', 'users', $admin['username'], 'allowed', (int) $admin['id']);
} catch (Throwable $exception) {
    error_log('MEDICONNECT account listing failed: ' . $exception->getMessage());
    http_response_code(503);
    exit('The service is temporarily unavailable.');
}
$notice = $_SESSION['admin_notice'] ?? null;
unset($_SESSION['admin_notice']);
header('Content-Type: text/html; charset=UTF-8');
?>
<!doctype html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Manage accounts | MEDICONNECT</title><link rel="stylesheet" href="/assets/style.css?v=2"></head>
<body><main class="card dashboard">
  <p class="eyebrow">MEDICONNECT</p><h1>Manage accounts</h1>
  <nav aria-label="Administration"><a class="button-link button-link-secondary" href="/admin/">Back to administration</a></nav>
  <?php if ($error): ?><div class="notice error" role="alert"><?= escape($error) ?></div><?php endif; ?>
  <?php if ($notice): ?><div class="notice success" role="status"><?= escape($notice) ?></div><?php endif; ?>
  <h2>Create account</h2>
  <form method="post" class="grid">
    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
    <input type="hidden" name="action" value="create">
    <?php foreach (['first_name' => 'First name', 'last_name' => 'Last name',
        'username' => 'Username', 'email' => 'Email'] as $name => $label): ?>
      <div class="field"><label for="new-<?= escape($name) ?>"><?= escape($label) ?></label>
        <input id="new-<?= escape($name) ?>" name="<?= escape($name) ?>" maxlength="<?= $name === 'email' ? 254 : 100 ?>"
          <?= $name === 'email' ? 'type="email"' : 'type="text"' ?> required></div>
    <?php endforeach; ?>
    <div class="field"><label for="new-password">Password (at least 12 characters)</label>
      <input id="new-password" name="password" type="password" minlength="12" autocomplete="new-password" required></div>
    <div class="field"><label for="new-role">Role</label><select id="new-role" name="role">
      <option value="HR">HR</option><option value="ADMIN">Administrator</option></select></div>
    <div class="wide"><button type="submit">Create account</button></div>
  </form>
  <h2>Existing accounts</h2>
  <div class="account-list">
    <?php foreach ($accounts as $account): ?>
      <article class="account-card">
        <div class="account-summary">
          <div>
            <h3><?= escape($account['first_name'] . ' ' . $account['last_name']) ?>
              <span class="account-username">(<?= escape($account['username']) ?>)</span></h3>
            <p class="account-email"><?= escape($account['email']) ?></p>
          </div>
          <div class="account-badges">
            <span class="account-badge"><?= escape($account['role']) ?></span>
            <span class="account-badge <?= $account['is_active'] ? '' : 'inactive' ?>">
              <?= $account['is_active'] ? 'Active' : 'Inactive' ?></span>
          </div>
        </div>
        <?php if ((int) $account['id'] === (int) $admin['id']): ?>
          <p class="account-self">Your account</p>
        <?php else: ?>
          <div class="account-actions">
            <form method="post" class="account-action">
              <span class="action-label">Account status</span>
              <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
              <input type="hidden" name="action" value="status">
              <input type="hidden" name="id" value="<?= (int) $account['id'] ?>">
              <input type="hidden" name="is_active" value="<?= $account['is_active'] ? 0 : 1 ?>">
              <button class="button-compact <?= $account['is_active'] ? 'button-danger' : 'button-outline' ?>" type="submit">
                <?= $account['is_active'] ? 'Deactivate' : 'Activate' ?></button>
            </form>
            <form method="post" class="account-action">
              <label for="role-<?= (int) $account['id'] ?>">Change role</label>
              <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
              <input type="hidden" name="action" value="role">
              <input type="hidden" name="id" value="<?= (int) $account['id'] ?>">
              <div class="action-controls">
                <select id="role-<?= (int) $account['id'] ?>" name="role">
                  <option value="HR" <?= $account['role'] === 'HR' ? 'selected' : '' ?>>HR</option>
                  <option value="ADMIN" <?= $account['role'] === 'ADMIN' ? 'selected' : '' ?>>Administrator</option>
                </select>
                <button class="button-compact" type="submit">Save role</button>
              </div>
            </form>
            <form method="post" class="account-action">
              <label for="password-<?= (int) $account['id'] ?>">Reset password</label>
              <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
              <input type="hidden" name="action" value="password">
              <input type="hidden" name="id" value="<?= (int) $account['id'] ?>">
              <div class="action-controls">
                <input id="password-<?= (int) $account['id'] ?>" name="password" type="password"
                  minlength="12" autocomplete="new-password" required>
                <button class="button-compact" type="submit">Reset password</button>
              </div>
            </form>
          </div>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
</main></body></html>
