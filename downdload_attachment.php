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

send_helpdesk_attachment((string) $attachment['file_path'], (string) $attachment['file_name']);
