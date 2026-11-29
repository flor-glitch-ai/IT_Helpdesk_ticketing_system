<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

require_login();

$pdo    = db();
$user   = current_user();
$userId = (int) $user['id'];
$role   = normalized_role($user);

$attachmentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$attachmentId || $attachmentId < 1) {
    http_response_code(404);
    exit('Attachment not found.');
}

$stmt = $pdo->prepare('
    SELECT a.*, t.requester_id, t.assigned_to, t.status
    FROM ticket_attachments a
    INNER JOIN tickets t ON t.id = a.ticket_id
    WHERE a.id = ?
    LIMIT 1
');
$stmt->execute([$attachmentId]);
$attachment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$attachment) {
    http_response_code(404);
    exit('Attachment not found.');
}

$allowed = false;
if ($role === 'admin') {
    $allowed = true;
} elseif ($role === 'it_staff') {
    $allowed = ((int) ($attachment['assigned_to'] ?? 0) === $userId)
        || ($attachment['assigned_to'] === null && !in_array($attachment['status'], ['Resolved', 'Closed'], true));
} elseif ($role === 'user') {
    $allowed = ((int) ($attachment['requester_id'] ?? 0) === $userId);
}

if (!$allowed) {
    http_response_code(403);
    exit('Access denied.');
}

$fullPath = realpath(__DIR__ . '/' . ltrim((string) $attachment['file_path'], '/'));
$uploadsRoot = realpath(__DIR__ . '/uploads/tickets');

if (!$fullPath || !$uploadsRoot || strpos($fullPath, $uploadsRoot) !== 0 || !is_file($fullPath)) {
    http_response_code(404);
    exit('File not found on server.');
}

$fileName = basename((string) ($attachment['file_name'] ?? 'attachment'));
header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $fileName) . '"');
header('Content-Length: ' . filesize($fullPath));
header('Cache-Control: private, max-age=0, must-revalidate');
readfile($fullPath);
exit;
