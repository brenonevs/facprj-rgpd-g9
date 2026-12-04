<?php
declare(strict_types=1);

function db_connection(array $config): PDO
{
    $host = $config['db_host'];
    $port = (int) $config['db_port'];
    $database = $config['db_name'];
    foreach ([$host, $database] as $part) {
        if (!is_string($part) || !preg_match('/\A[a-zA-Z0-9_.-]+\z/D', $part)) {
            throw new RuntimeException('Invalid database configuration');
        }
    }

    return new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $config['db_user'],
        $config['db_password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}
