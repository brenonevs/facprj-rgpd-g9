<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/logger.php';

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_name('MEDICONNECT_SESSION');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

function current_user(): ?array
{
    $id = $_SESSION['user_id'] ?? null;
    if (!is_int($id) || $id < 1) {
        return null;
    }

    $statement = app_database()->prepare('SELECT users.id, users.username, users.first_name,
        users.last_name, roles.name AS role
        FROM users JOIN roles ON roles.id = users.role_id
        WHERE users.id = :id AND users.is_active = 1');
    $statement->execute(['id' => $id]);
    $user = $statement->fetch();
    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }
    return $user;
}

function require_role(string $role): array
{
    header('Cache-Control: no-store, private');
    $target = $_SERVER['SCRIPT_NAME'] ?? 'page';
    if ($role === 'ADMIN') {
        try {
            $allowedIps = app_config()['admin_allowed_ips'] ?? [];
        } catch (Throwable $exception) {
            error_log('MEDICONNECT administrator IP check failed: ' . $exception->getMessage());
            http_response_code(503);
            exit('The service is temporarily unavailable.');
        }
        if (!is_array($allowedIps) || !in_array($_SERVER['REMOTE_ADDR'] ?? '', $allowedIps, true)) {
            audit_event('access_denied', $target, 'ip_restriction', 'refused');
            http_response_code(403);
            exit('Access denied.');
        }
    }
    try {
        $user = current_user();
    } catch (Throwable $exception) {
        error_log('MEDICONNECT authorization failed: ' . $exception->getMessage());
        http_response_code(503);
        exit('The service is temporarily unavailable.');
    }
    if ($user === null) {
        audit_event('access_denied', $target, 'anonymous', 'refused');
        header('Location: /login.php', true, 303);
        exit;
    }
    if ($user['role'] !== $role) {
        audit_event('access_denied', $target, $user['username'], 'refused', (int) $user['id']);
        http_response_code(403);
        exit('Access denied.');
    }
    return $user;
}
