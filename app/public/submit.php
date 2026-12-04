<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}
if (!csrf_valid($_POST['csrf_token'] ?? null)) {
    audit_event('submit_application', 'submission', 'candidate', 'refused');
    header('Content-Type: text/plain; charset=UTF-8');
    http_response_code(403);
    exit('Invalid request. Refresh the form and try again.');
}

[$data, $errors] = validate_application($_POST);
$cvError = validate_cv($_FILES['cv'] ?? null);
if ($cvError !== null) {
    $errors['cv'] = $cvError;
}
if ($errors) {
    audit_event('submit_application', 'validation', 'candidate', 'refused');
    $_SESSION['form_errors'] = $errors;
    $_SESSION['form_old'] = $data;
    redirect_home();
}

$storedPath = null;
try {
    $configPath = __DIR__ . '/../config/config.php';
    if (!is_file($configPath)) {
        throw new RuntimeException('Missing local configuration');
    }
    $config = require $configPath;
    $days = $config['retention_days'] ?? null;
    if (!is_int($days) || $days < 1 || $days > 3650) {
        throw new RuntimeException('Retention period not decided');
    }
    $pdo = db_connection($config);

    $directory = $config['upload_dir'] ?? null;
    if (!is_string($directory) || !str_starts_with($directory, '/')
        || !is_dir($directory) || !is_writable($directory)) {
        throw new RuntimeException('Upload directory not writable');
    }
    $key = bin2hex(random_bytes(24)) . '.pdf';
    $storedPath = $directory . '/' . $key;
    if (!move_uploaded_file($_FILES['cv']['tmp_name'], $storedPath)) {
        throw new RuntimeException('Could not store PDF');
    }
    if (!chmod($storedPath, 0600)) {
        throw new RuntimeException('Could not protect PDF');
    }

    $expires = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
        ->modify("+{$days} days")->format('Y-m-d H:i:s');
    $stmt = $pdo->prepare('INSERT INTO applications
        (first_name, last_name, birth_date, birth_place, education_level,
         postal_address, email, social_security_number, phone_number,
         cv_storage_key, expires_at)
        VALUES (:first_name, :last_name, :birth_date, :birth_place, :education_level,
                :postal_address, :email, :social_security_number, :phone_number,
                :cv_storage_key, :expires_at)');
    $params = [];
    foreach ($data as $field => $value) {
        $params[$field] = $value === '' ? null : $value;
    }
    $params['cv_storage_key'] = $key;
    $params['expires_at'] = $expires;
    $stmt->execute($params);

    audit_event('submit_application', 'application:' . $pdo->lastInsertId(), 'candidate', 'allowed');

    $_SESSION['form_success'] = true;
    unset($_SESSION['form_old'], $_SESSION['form_errors']);
} catch (Throwable $exception) {
    if ($storedPath !== null && is_file($storedPath)) {
        unlink($storedPath);
    }
    error_log('MEDICONNECT application submission failed: ' . $exception->getMessage());
    audit_event('submit_application', 'submission', 'candidate', 'refused');
    $_SESSION['form_errors'] = ['_form' => 'Your application could not be submitted right now. Please try again later.'];
    $_SESSION['form_old'] = $data;
}
redirect_home();
