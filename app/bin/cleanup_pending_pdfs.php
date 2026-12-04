<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require_once __DIR__ . '/../src/database.php';
require_once __DIR__ . '/../src/logger.php';

$config = app_config();
$database = db_connection($config);
$directory = $config['upload_dir'];
if (!is_dir($directory) || !is_writable($directory)) {
    throw new RuntimeException('PDF directory is not writable');
}
$statement = $database->prepare('SELECT 1 FROM applications WHERE cv_storage_key = :key LIMIT 1');
$removed = 0;
$restored = 0;
foreach (glob(rtrim($directory, '/') . '/*.pdf.deleting.*') ?: [] as $path) {
    $name = basename($path);
    if (!preg_match('/\A([a-f0-9]{48}\.pdf)\.deleting\.[a-f0-9]{16}\z/D', $name, $match)
        || !is_file($path) || (int) filemtime($path) > time() - 300) {
        continue;
    }
    $statement->execute(['key' => $match[1]]);
    $original = rtrim($directory, '/') . '/' . $match[1];
    if ($statement->fetchColumn() !== false) {
        if (!file_exists($original) && rename($path, $original)) {
            $restored++;
        }
    } elseif (unlink($path)) {
        $removed++;
    }
}
audit_event('cleanup_pending_pdfs', 'files', 'maintenance', 'allowed');
echo "Removed {$removed} orphaned PDFs; restored {$restored} PDFs.\n";
