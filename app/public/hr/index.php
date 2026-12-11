<?php
declare(strict_types=1);
require_once __DIR__ . '/../../src/bootstrap.php';

$user = require_role('HR');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    audit_event('view_applications', 'applications', $user['username'], 'refused', (int) $user['id']);
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed.');
}
header('Content-Type: text/html; charset=UTF-8');
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$page = min($page, 100000);
$limit = 50;

try {
    $statement = app_database()->prepare('SELECT id, first_name, last_name, email, birth_date,
        birth_place, education_level, postal_address, social_security_number,
        phone_number, created_at, expires_at FROM applications
        WHERE expires_at > UTC_TIMESTAMP() ORDER BY created_at DESC, id DESC
        LIMIT :limit OFFSET :offset');
    $statement->bindValue(':limit', $limit + 1, PDO::PARAM_INT);
    $statement->bindValue(':offset', ($page - 1) * $limit, PDO::PARAM_INT);
    $statement->execute();
    $applications = $statement->fetchAll();
    $hasNext = count($applications) > $limit;
    $applications = array_slice($applications, 0, $limit);
    audit_event('view_applications', 'applications', $user['username'], 'allowed', (int) $user['id']);
} catch (Throwable $exception) {
    error_log('MEDICONNECT HR listing failed: ' . $exception->getMessage());
    http_response_code(503);
    exit('The service is temporarily unavailable.');
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>HR applications | MEDICONNECT</title>
  <link rel="stylesheet" href="/assets/style.css?v=2">
</head>
<body>
  <main class="card dashboard">
    <p class="eyebrow">MEDICONNECT</p>
    <h1>Applications</h1>
    <p>Signed in as <?= escape($user['username']) ?> (HR)</p>
    <nav aria-label="HR actions"><a class="button-link" href="/hr/export.php">Export CSV</a></nav>
    <?php if (!$applications): ?>
      <p>No active applications were found.</p>
    <?php else: ?>
      <div class="table-scroll"><table>
        <thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Date of birth</th>
          <th>Place of birth</th><th>Education</th><th>Address</th><th>Social security number</th>
          <th>Phone</th><th>Submitted</th><th>Expires</th><th>Resume</th></tr></thead>
        <tbody>
        <?php foreach ($applications as $application): ?>
          <tr>
            <td><?= (int) $application['id'] ?></td>
            <td><?= escape($application['first_name'] . ' ' . $application['last_name']) ?></td>
            <?php foreach (['email', 'birth_date', 'birth_place', 'education_level', 'postal_address', 'social_security_number', 'phone_number', 'created_at', 'expires_at'] as $field): ?>
              <td><?= escape((string) ($application[$field] ?? '')) ?></td>
            <?php endforeach; ?>
            <td><a href="/hr/download.php?id=<?= (int) $application['id'] ?>">Download PDF</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <nav class="pagination">
        <?php if ($page > 1): ?><a href="?page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
        <?php if ($hasNext): ?><a href="?page=<?= $page + 1 ?>">Next</a><?php endif; ?>
      </nav>
    <?php endif; ?>
    <form method="post" action="/logout.php">
      <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
      <button type="submit">Sign out</button>
    </form>
  </main>
</body>
</html>
