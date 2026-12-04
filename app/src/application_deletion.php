<?php
declare(strict_types=1);
require_once __DIR__ . '/database.php';

function delete_application(PDO $database, string $uploadDirectory, int $id): array
{
    $pending = null;
    $original = null;
    $database->beginTransaction();
    try {
        $statement = $database->prepare('SELECT cv_storage_key FROM applications WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $id]);
        $key = $statement->fetchColumn();
        if ($key === false) {
            $database->rollBack();
            return ['deleted' => false, 'pdf_removed' => true];
        }
        if (!is_string($key) || !preg_match('/\A[a-f0-9]{48}\.pdf\z/D', $key)
            || !is_dir($uploadDirectory)) {
            throw new RuntimeException('Invalid PDF storage configuration');
        }
        $original = rtrim($uploadDirectory, '/') . '/' . $key;
        if (is_file($original)) {
            $pending = $original . '.deleting.' . bin2hex(random_bytes(8));
            if (!rename($original, $pending)) {
                throw new RuntimeException('Cannot move the PDF for deletion');
            }
        }
        $statement = $database->prepare('DELETE FROM applications WHERE id = :id');
        $statement->execute(['id' => $id]);
        $database->commit();
    } catch (Throwable $exception) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        if ($pending !== null && is_file($pending)) {
            rename($pending, $original);
        }
        throw $exception;
    }

    $removed = $pending === null || unlink($pending);
    return ['deleted' => true, 'pdf_removed' => $removed];
}
