<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/knowledge_workflow.php';

require_login();
if (normalized_role() !== 'user') {
    http_response_code(403);
    exit('Access denied.');
}
kb_require_workflow();
require __DIR__ . '/../includes/knowledge_reader.php';
