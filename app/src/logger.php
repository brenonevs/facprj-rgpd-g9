<?php
declare(strict_types=1);

function audit_event(string $action, string $target, string $identity, string $result, ?int $userId = null): void
{
    $record = [
        'timestamp' => gmdate('c'),
        'user_id' => $userId,
        'identity' => mb_substr($identity, 0, 100, 'UTF-8'),
        'action' => $action,
        'target' => $target,
        'result' => $result,
        'source_ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
    ];
    $message = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($message !== false) {
        openlog('mediconnect', LOG_PID, LOG_AUTHPRIV);
        syslog($result === 'refused' ? LOG_WARNING : LOG_NOTICE, $message);
        closelog();
    }
}
