<?php
declare(strict_types=1);

function private_attachment_directory(): ?string
{
    $configured = getenv('HELPDESK_ATTACHMENT_DIR') ?: '/var/lib/it-helpdesk/attachments';
    return attachment_directory_outside_web($configured);
}

function attachment_directory_outside_web(string $configured): ?string
{
    $directory = realpath($configured);
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: dirname(__DIR__);
    if ($directory === false || !is_dir($directory)) {
        return null;
    }
    foreach ([$documentRoot, dirname(__DIR__)] as $publicRoot) {
        if ($directory === $publicRoot || str_starts_with($directory, rtrim($publicRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            return null;
        }
    }
    return $directory;
}

function attachment_disk_path(string $storedPath): ?string
{
    if (preg_match('/\Aprivate\/([a-f0-9]{32}\.[a-z0-9]+)\z/', $storedPath, $match)) {
        $directory = private_attachment_directory();
    } elseif (preg_match('/\Auploads\/tickets\/([^\/\\\\]+)\z/', $storedPath, $match)) {
        $legacyDirectory = getenv('HELPDESK_LEGACY_ATTACHMENT_DIR');
        $directory = $legacyDirectory ? attachment_directory_outside_web($legacyDirectory) : realpath(dirname(__DIR__) . '/uploads/tickets');
    } else {
        return null;
    }
    if (!$directory) {
        return null;
    }
    $file = realpath($directory . DIRECTORY_SEPARATOR . $match[1]);
    return $file && dirname($file) === $directory && is_file($file) ? $file : null;
}

function handle_ticket_attachment_upload(PDO $pdo, int $ticketId, int $userId, array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
        && get_system_setting($pdo, 'allow_attachments', '1') !== '1') {
        return 'Ticket attachments are disabled.';
    }

    return store_helpdesk_attachment($file, static function (string $name, string $path) use ($pdo, $ticketId, $userId): void {
        $stmt = $pdo->prepare('INSERT INTO ticket_attachments (ticket_id, file_name, file_path, uploaded_by)
            VALUES (?, ?, ?, ?)');
        $stmt->execute([$ticketId, $name, $path, $userId]);
    });
}

function store_helpdesk_attachment(array $file, callable $store): ?string
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $temporary = $file['tmp_name'] ?? null;
    if ($error !== UPLOAD_ERR_OK || !is_string($temporary) || !is_uploaded_file($temporary)) {
        return 'File upload failed. Please try again.';
    }
    $size = filesize($temporary);
    if ($size === false || $size < 1 || $size > 5 * 1024 * 1024) {
        return 'Attachment must contain between 1 byte and 5 MB.';
    }
    $name = basename(str_replace('\\', '/', (string) ($file['name'] ?? '')));
    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $allowed = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
        'png' => ['image/png'], 'gif' => ['image/gif'], 'pdf' => ['application/pdf'],
        'txt' => ['text/plain'], 'log' => ['text/plain'], 'csv' => ['text/plain', 'text/csv'],
        'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
    ];
    $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($temporary);
    if (!in_array($mimeType, $allowed[$extension] ?? [], true) || strlen($name) > 255
        || preg_match('/[\x00-\x1f\x7f]/', $name)) {
        return 'The attachment type or filename is invalid.';
    }
    $directory = private_attachment_directory();
    if (!$directory || !is_writable($directory)) {
        return 'Attachment storage is unavailable.';
    }

    $safeName = bin2hex(random_bytes(16)) . '.' . $extension;
    $destination = $directory . DIRECTORY_SEPARATOR . $safeName;
    if (!move_uploaded_file($temporary, $destination)) {
        return 'Unable to save uploaded attachment.';
    }
    try {
        $store($name, 'private/' . $safeName);
    } catch (Throwable $e) {
        unlink($destination);
        error_log('Attachment metadata could not be saved.');
        return 'Unable to save attachment information.';
    }
    return null;
}

function send_helpdesk_attachment(string $path, string $name): never
{
    $fullPath = attachment_disk_path($path);
    if ($fullPath === null || !is_readable($fullPath)) {
        http_response_code(404);
        exit('File not found on server.');
    }

    $fileName = basename(str_replace('\\', '/', $name));
    $fallbackName = preg_replace('/[^a-zA-Z0-9._ -]/', '_', $fileName) ?: 'attachment';
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $fallbackName . '"; filename*=UTF-8\'\'' . rawurlencode($fileName));
    header('Content-Length: ' . filesize($fullPath));
    header('Cache-Control: private, no-store');
    readfile($fullPath);
    exit;
}
