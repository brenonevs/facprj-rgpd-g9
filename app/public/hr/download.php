<?php
declare(strict_types=1);
require_once __DIR__ . '/../../src/bootstrap.php';

$user = require_role('HR');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    audit_event('download_resume', 'invalid_method', $user['username'], 'refused', (int) $user['id']);
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed.');
}
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    http_response_code(400);
    exit('Invalid application ID.');
}

try {
    $statement = app_database()->prepare('SELECT cv_storage_key FROM applications
        WHERE id = :id AND expires_at > UTC_TIMESTAMP()');
    $statement->execute(['id' => $id]);
    $key = $statement->fetchColumn();
    if (!is_string($key) || !preg_match('/\A[a-f0-9]{48}\.pdf\z/D', $key)) {
        audit_event('download_resume', 'application:' . $id, $user['username'], 'refused', (int) $user['id']);
        http_response_code(404);
        exit('Resume not found.');
    }
    $directory = realpath(app_config()['upload_dir']);
    $path = $directory === false ? false : realpath($directory . DIRECTORY_SEPARATOR . $key);
    if ($path === false || !str_starts_with($path, $directory . DIRECTORY_SEPARATOR) || !is_readable($path)) {
        throw new RuntimeException('Resume file is unavailable');
    }
    $size = filesize($path);
    if ($size === false) {
        throw new RuntimeException('Resume size is unavailable');
    }
    audit_event('download_resume', 'application:' . $id, $user['username'], 'allowed', (int) $user['id']);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="resume-' . $id . '.pdf"');
    header('Content-Length: ' . $size);
    header('X-Content-Type-Options: nosniff');
    readfile($path);
} catch (Throwable $exception) {
    error_log('MEDICONNECT resume download failed: ' . $exception->getMessage());
    http_response_code(503);
    exit('The resume is temporarily unavailable.');
}
