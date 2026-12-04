<?php
declare(strict_types=1);
require_once __DIR__ . '/../../src/bootstrap.php';

$user = require_role('HR');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    audit_event('export_applications', 'invalid_method', $user['username'], 'refused', (int) $user['id']);
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed.');
}

function safe_csv_value(mixed $value): string
{
    $text = (string) ($value ?? '');
    if (preg_match('/\A[\x00-\x20]*[=+@-]|\A[\x00-\x1f]/', $text)) {
        return "'" . $text;
    }
    return $text;
}

try {
    $columns = ['id', 'first_name', 'last_name', 'birth_date', 'birth_place',
        'education_level', 'postal_address', 'email', 'social_security_number',
        'phone_number', 'created_at', 'expires_at'];
    $statement = app_database()->query('SELECT id, first_name, last_name, birth_date,
        birth_place, education_level, postal_address, email, social_security_number,
        phone_number, created_at, expires_at FROM applications
        WHERE expires_at > UTC_TIMESTAMP() ORDER BY created_at DESC, id DESC');
    $output = fopen('php://temp/maxmemory:1048576', 'w+');
    if ($output === false) {
        throw new RuntimeException('Cannot write CSV');
    }
    fputcsv($output, $columns, ',', '"', '');
    while ($row = $statement->fetch()) {
        fputcsv($output, array_map(fn (string $field): string => safe_csv_value($row[$field]), $columns), ',', '"', '');
    }
    rewind($output);
    audit_event('export_applications', 'applications', $user['username'], 'allowed', (int) $user['id']);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="applications.csv"');
    header('X-Content-Type-Options: nosniff');
    fpassthru($output);
    fclose($output);
} catch (Throwable $exception) {
    error_log('MEDICONNECT HR export failed: ' . $exception->getMessage());
    http_response_code(503);
    exit('The export is temporarily unavailable.');
}
