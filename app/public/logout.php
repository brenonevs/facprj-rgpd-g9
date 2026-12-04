<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}
if (!csrf_valid($_POST['csrf_token'] ?? null)) {
    audit_event('logout', 'session', 'anonymous', 'refused');
    http_response_code(403);
    exit('Invalid request. Refresh the page and try again.');
}
$userId = $_SESSION['user_id'] ?? null;
audit_event('logout', 'session', is_int($userId) ? (string) $userId : 'anonymous', 'allowed', is_int($userId) ? $userId : null);
$_SESSION = [];
session_regenerate_id(true);
header('Location: /login.php', true, 303);
exit;
