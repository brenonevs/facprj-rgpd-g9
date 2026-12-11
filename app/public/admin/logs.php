<?php
declare(strict_types=1);
require_once __DIR__ . '/../../src/bootstrap.php';

$admin = require_role('ADMIN');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    audit_event('view_logs', 'audit_log', $admin['username'], 'refused', (int) $admin['id']);
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed.');
}
header('Content-Type: text/html; charset=UTF-8');
$records = [];
$error = null;
try {
    $configured = app_config()['audit_log_path'] ?? null;
    if (!is_string($configured) || !str_starts_with($configured, '/')) {
        $error = 'Audit log access is not configured.';
    } else {
        $path = realpath($configured);
        if ($path === false || !is_file($path) || !is_readable($path)) {
            $error = 'Audit logs are temporarily unavailable.';
            audit_event('view_logs', 'audit_log', $admin['username'], 'refused', (int) $admin['id']);
        } else {
            $handle = fopen($path, 'rb');
            if ($handle === false) {
                throw new RuntimeException('Cannot open audit log');
            }
            $size = filesize($path);
            if ($size === false || fseek($handle, max(0, $size - 1048576)) !== 0) {
                throw new RuntimeException('Cannot seek audit log');
            }
            $text = stream_get_contents($handle, 1048576);
            fclose($handle);
            if ($text === false) {
                throw new RuntimeException('Cannot read audit log');
            }
            $lines = explode("\n", $text);
            if ($size > 1048576) {
                array_shift($lines);
            }
            $records = array_slice(array_values(array_filter($lines,
                fn (string $line): bool => str_contains($line, 'mediconnect'))), -200);
            audit_event('view_logs', 'audit_log', $admin['username'], 'allowed', (int) $admin['id']);
        }
    }
} catch (Throwable $exception) {
    error_log('MEDICONNECT audit viewer failed: ' . $exception->getMessage());
    $error = 'Audit logs are temporarily unavailable.';
    audit_event('view_logs', 'audit_log', $admin['username'], 'refused', (int) $admin['id']);
}
?>
<!doctype html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Audit logs | MEDICONNECT</title><link rel="stylesheet" href="/assets/style.css?v=2"></head>
<body><main class="card dashboard">
  <p class="eyebrow">MEDICONNECT</p><h1>Audit logs</h1>
  <nav aria-label="Administration"><a class="button-link button-link-secondary" href="/admin/">Back to administration</a></nav>
  <?php if ($error): ?><div class="notice error" role="alert"><?= escape($error) ?></div><?php endif; ?>
  <?php if (!$error && !$records): ?><p>No recent application audit entries were found.</p><?php endif; ?>
  <?php if ($records): ?><ol class="audit-records">
    <?php foreach (array_reverse($records) as $record): ?>
      <li><code><?= escape($record) ?></code></li>
    <?php endforeach; ?>
  </ol><?php endif; ?>
</main></body></html>
