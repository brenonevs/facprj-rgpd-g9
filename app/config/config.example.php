<?php
declare(strict_types=1);

// Copy to config.php (ignored by Git). The agreed application retention
// period is 180 days after submission.
return [
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'mediconnect',
    'db_user' => 'mediconnect_app',
    'db_password' => 'REPLACE_WITH_LOCAL_SECRET',
    'upload_dir' => '/var/mediconnect_uploads',
    'retention_days' => 180,
    // Add the exact IP address of the administrator workstation (Mac B).
    'admin_allowed_ips' => [],
    // Set this to a dedicated, root-owned syslog file with read-only access for www-data.
    'audit_log_path' => null,
];
