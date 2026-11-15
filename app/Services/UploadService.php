<?php

namespace App\Services;

use App\Database;

use PDO;
use RuntimeException;

final class UploadService
{
    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf'
    ];

    public static function store(array $file, string $entityType, int $entityId, string $fileRole, int $userId): int
    {
        if (!isset($file['error']) || is_array($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('File upload error or no file provided.');
        }

        $maxBytes = ((int)($_ENV['UPLOAD_MAX_MB'] ?? 8)) * 1024 * 1024;
        if ($file['size'] > $maxBytes) {
            throw new RuntimeException("File exceeds maximum size limit of " . ($_ENV['UPLOAD_MAX_MB'] ?? 8) . "MB.");
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);

        if (!array_key_exists($mime, self::ALLOWED_MIMES)) {
            throw new RuntimeException('Invalid file type. Only JPEG, PNG, WEBP, and PDF files are allowed.');
        }

        $extension = self::ALLOWED_MIMES[$mime];
        $storedName = sprintf('%s_%d_%s.%s', $entityType, $entityId, bin2hex(random_bytes(10)), $extension);
        $targetDir = ROOT_PATH . '/storage/uploads';

        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $targetPath = $targetDir . '/' . $storedName;
        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            throw new RuntimeException('Failed to move uploaded file.');
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('INSERT INTO attachments(entity_type, entity_id, file_role, original_name, stored_name, mime_type, file_size, uploaded_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())');
        $stmt->execute([
            $entityType,
            $entityId,
            $fileRole,
            basename($file['name']),
            $storedName,
            $mime,
            $file['size'],
            $userId
        ]);

        $attachmentId = (int)$pdo->lastInsertId();
        audit('upload_attachment', $entityType, $entityId, [
            'attachment_id' => $attachmentId,
            'original_name' => $file['name'],
            'role'          => $fileRole
        ]);

        return $attachmentId;
    }

    public static function serve(int $attachmentId): never
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT * FROM attachments WHERE id = ?');
        $stmt->execute([$attachmentId]);
        $att = $stmt->fetch();

        if (!$att) {
            http_response_code(404);
            exit('Attachment not found.');
        }

        $path = ROOT_PATH . '/storage/uploads/' . $att['stored_name'];
        if (!file_exists($path)) {
            http_response_code(404);
            exit('File is missing from storage.');
        }

        header('Content-Type: ' . $att['mime_type']);
        header('Content-Length: ' . (string)filesize($path));
        header('Content-Disposition: inline; filename="' . rawurlencode($att['original_name']) . '"');
        readfile($path);
        exit;
    }

    public static function delete(int $attachmentId, int $userId): void
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT * FROM attachments WHERE id = ?');
        $stmt->execute([$attachmentId]);
        $att = $stmt->fetch();

        if (!$att) {
            return;
        }

        $path = ROOT_PATH . '/storage/uploads/' . $att['stored_name'];
        if (file_exists($path)) {
            @unlink($path);
        }

        $pdo->prepare('DELETE FROM attachments WHERE id = ?')->execute([$attachmentId]);
        audit('delete_attachment', $att['entity_type'], (int)$att['entity_id'], [
            'attachment_id' => $attachmentId,
            'original_name' => $att['original_name']
        ]);
    }
}
