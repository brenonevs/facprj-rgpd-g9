<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        audit_event('login', 'session', 'anonymous', 'refused');
        http_response_code(403);
        exit('Invalid request. Refresh the form and try again.');
    }
    $username = $_POST['username'] ?? null;
    $password = $_POST['password'] ?? null;
    $error = 'Invalid username or password.';
    if (is_string($username) && is_string($password) && strlen($username) <= 100 && strlen($password) <= 1024) {
        try {
            $statement = app_database()->prepare('SELECT users.id, users.username, users.password_hash,
                users.is_active, roles.name AS role FROM users
                JOIN roles ON roles.id = users.role_id WHERE users.username = :username');
            $statement->execute(['username' => trim($username)]);
            $account = $statement->fetch();
            if ($account && (int) $account['is_active'] === 1
                && password_verify($password, $account['password_hash'])
                && in_array($account['role'], ['HR', 'ADMIN'], true)) {
                app_database()->prepare('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = :id')
                    ->execute(['id' => $account['id']]);
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $account['id'];
                audit_event('login', 'session', $account['username'], 'allowed', (int) $account['id']);
                header('Location: ' . ($account['role'] === 'ADMIN' ? '/admin/' : '/hr/'), true, 303);
                exit;
            }
            audit_event('login', 'session', is_string($username) ? trim($username) : 'anonymous', 'refused');
        } catch (Throwable $exception) {
            error_log('MEDICONNECT login failed: ' . $exception->getMessage());
            $error = 'The service is temporarily unavailable. Please try again later.';
            http_response_code(503);
        }
    } else {
        audit_event('login', 'session', 'invalid_input', 'refused');
    }
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Staff sign in | MEDICONNECT</title>
  <link rel="stylesheet" href="/assets/style.css?v=2">
</head>
<body>
  <main class="card compact">
    <p class="eyebrow">MEDICONNECT</p>
    <h1>Staff sign in</h1>
    <?php if ($error !== null): ?>
      <div class="notice error" role="alert"><?= escape($error) ?></div>
    <?php endif; ?>
    <form method="post" action="/login.php">
      <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
      <div class="field"><label for="username">Username</label>
        <input id="username" name="username" maxlength="100" autocomplete="username" required></div>
      <div class="field"><label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required></div>
      <button type="submit">Sign in</button>
    </form>
    <nav aria-label="Candidate form"><a class="button-link button-link-secondary" href="/">Back to application form</a></nav>
  </main>
</body>
</html>
