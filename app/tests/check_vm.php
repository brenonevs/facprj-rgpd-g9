<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require_once __DIR__ . '/../src/database.php';

$passed = true;
function report_check(string $name, bool $result): void
{
    global $passed;
    echo ($result ? 'PASS' : 'FAIL') . ': ' . $name . PHP_EOL;
    $passed = $passed && $result;
}

$configPath = __DIR__ . '/../config/config.php';
if (!is_file($configPath) || !is_readable($configPath)) {
    report_check('private configuration is readable by this user', false);
    exit(1);
}
$config = require $configPath;
report_check('180-day retention is configured', ($config['retention_days'] ?? null) === 180);
$adminIps = $config['admin_allowed_ips'] ?? null;
report_check('administrator workstation IP is configured',
    is_array($adminIps) && count($adminIps) > 0
    && count(array_filter($adminIps, fn ($ip): bool => is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false)) === count($adminIps));
report_check('PDO MySQL is available', extension_loaded('pdo_mysql'));
report_check('fileinfo and mbstring are available', extension_loaded('fileinfo') && extension_loaded('mbstring'));
$auditPath = $config['audit_log_path'] ?? null;
report_check('protected audit log is readable by this user',
    is_string($auditPath) && str_starts_with($auditPath, '/')
    && is_file($auditPath) && is_readable($auditPath) && !is_writable($auditPath));

$uploadDir = $config['upload_dir'] ?? null;
report_check(
    'PDF directory exists and is writable by this user',
    is_string($uploadDir) && is_dir($uploadDir) && is_writable($uploadDir)
);

try {
    $pdo = db_connection($config);
    report_check('MariaDB connection', true);
} catch (Throwable $exception) {
    report_check('MariaDB connection', false);
    exit(1);
}

try {
    $pdo->query('SELECT first_name, last_name, birth_date, birth_place, education_level,
        postal_address, email, social_security_number, phone_number, cv_storage_key,
        expires_at FROM applications LIMIT 0');
    report_check('application columns match the form', true);
} catch (Throwable $exception) {
    report_check('application columns match the form', false);
}

try {
    $pdo->query('SELECT users.id, users.username, users.password_hash, users.is_active,
        users.last_login_at, roles.name FROM users JOIN roles ON roles.id = users.role_id LIMIT 0');
    $roles = $pdo->query("SELECT name FROM roles WHERE name IN ('HR', 'ADMIN')")
        ->fetchAll(PDO::FETCH_COLUMN);
    report_check('HR and ADMIN roles and account columns exist',
        in_array('HR', $roles, true) && in_array('ADMIN', $roles, true));
} catch (Throwable $exception) {
    report_check('HR and ADMIN roles and account columns exist', false);
}

exit($passed ? 0 : 1);
