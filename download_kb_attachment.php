<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/knowledge_workflow.php';
require_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!knowledge_workflow_enabled() || !$id || $id < 1) {
    http_response_code(404);
    exit('Attachment not found.');
}
$user = current_user();
$role = normalized_role($user);
$stmt = db()->prepare("SELECT f.file_path, f.file_name
    FROM kb_revision_attachments f JOIN kb_revisions r ON f.revision_id = r.id
    JOIN kb_articles a ON r.article_id = a.id
    WHERE f.id = ? AND (r.status = 'Published' OR ? = 'admin' OR (? = 'it_staff' AND a.author_id = ?))");
$stmt->execute([$id, $role, $role, (int) $user['id']]);
$file = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$file) {
    http_response_code(404);
    exit('Attachment not found.');
}
send_helpdesk_attachment($file['file_path'], $file['file_name']);
