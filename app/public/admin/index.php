<?php
declare(strict_types=1);
require_once __DIR__ . '/../../src/bootstrap.php';
$user = require_role('ADMIN');
header('Content-Type: text/html; charset=UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Administration | MEDICONNECT</title>
  <link rel="stylesheet" href="/assets/style.css?v=2">
</head>
<body>
  <main class="card">
    <p class="eyebrow">MEDICONNECT</p>
    <h1>Administration</h1>
    <p>Signed in as <?= escape($user['username']) ?> (Administrator)</p>
    <nav aria-label="Administration"><a class="button-link" href="/admin/users.php">Manage accounts</a>
      <a class="button-link" href="/admin/applications.php">Manage applications</a>
      <a class="button-link" href="/admin/logs.php">Audit logs</a></nav>
    <form method="post" action="/logout.php">
      <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
      <button type="submit">Sign out</button>
    </form>
  </main>
</body>
</html>
