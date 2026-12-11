<?php
declare(strict_types=1);
require_once __DIR__ . '/../../src/bootstrap.php';
require_once __DIR__ . '/../../src/application_deletion.php';

$admin = require_role('ADMIN');
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        audit_event('delete_application', 'invalid_request', $admin['username'], 'refused', (int) $admin['id']);
        http_response_code(403);
        exit('Invalid request. Refresh the page and try again.');
    }
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) {
        http_response_code(400);
        $error = 'Invalid application ID.';
    } else {
        try {
            $result = delete_application(app_database(), app_config()['upload_dir'], $id);
            if (!$result['deleted']) {
                http_response_code(404);
                $error = 'Application not found.';
            } else {
                $_SESSION['admin_notice'] = $result['pdf_removed']
                    ? 'Application and PDF deleted.'
                    : 'Application deleted, but PDF cleanup is pending. Contact the server administrator.';
                audit_event('delete_application', 'application:' . $id, $admin['username'],
                    $result['pdf_removed'] ? 'allowed' : 'pending_pdf_cleanup', (int) $admin['id']);
                header('Location: /admin/applications.php', true, 303);
                exit;
            }
        } catch (Throwable $exception) {
            error_log('MEDICONNECT application deletion failed: ' . $exception->getMessage());
            http_response_code(503);
            $error = 'The application could not be deleted.';
        }
    }
    audit_event('delete_application', 'application:' . ($id ?: 'invalid'),
        $admin['username'], 'refused', (int) $admin['id']);
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$page = min($page, 100000);
try {
    $statement = app_database()->prepare('SELECT id, created_at, expires_at FROM applications
        ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset');
    $statement->bindValue(':limit', 51, PDO::PARAM_INT);
    $statement->bindValue(':offset', ($page - 1) * 50, PDO::PARAM_INT);
    $statement->execute();
    $applications = $statement->fetchAll();
    $hasNext = count($applications) > 50;
    $applications = array_slice($applications, 0, 50);
} catch (Throwable $exception) {
    error_log('MEDICONNECT admin listing failed: ' . $exception->getMessage());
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
  <title>Manage applications | MEDICONNECT</title><link rel="stylesheet" href="/assets/style.css?v=2"></head>
<body><main class="card dashboard">
  <p class="eyebrow">MEDICONNECT</p><h1>Manage applications</h1>
  <nav aria-label="Administration"><a class="button-link button-link-secondary" href="/admin/">Back to administration</a></nav>
  <?php if ($error): ?><div class="notice error" role="alert"><?= escape($error) ?></div><?php endif; ?>
  <?php if ($notice): ?><div class="notice success" role="status"><?= escape($notice) ?></div><?php endif; ?>
  <div class="table-scroll"><table><thead><tr><th>ID</th><th>Submitted</th><th>Expires</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($applications as $application): ?>
      <tr><td><?= (int) $application['id'] ?></td><td><?= escape($application['created_at']) ?></td>
        <td><?= escape($application['expires_at']) ?></td><td>
          <form method="post"><input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
            <input type="hidden" name="id" value="<?= (int) $application['id'] ?>">
            <button class="button-compact button-danger" type="submit" onclick="return confirm('Delete this application and its PDF?')">Delete</button>
          </form></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <nav class="pagination">
    <?php if ($page > 1): ?><a href="?page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
    <?php if ($hasNext): ?><a href="?page=<?= $page + 1 ?>">Next</a><?php endif; ?>
  </nav>
</main></body></html>
