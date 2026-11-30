<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/deployment_schema.php';
require_once __DIR__ . '/../includes/attachment_storage.php';

$targets = helpdesk_feature_schema() + [
    'Internal notes' => ['ticket_internal_notes' => ['id', 'ticket_id', 'author_id', 'body', 'created_at']],
    'Canned responses' => ['canned_responses' => ['id', 'owner_id', 'title', 'body', 'is_active']],
    'SLA job' => ['ticket_sla_events' => ['ticket_id', 'event', 'created_at']],
];
try {
    $pdo = db();
    $database = $pdo->query('SELECT VERSION(), DATABASE()')->fetch(PDO::FETCH_NUM);
    echo 'Server ', $database[0], ' | schema ', $database[1], PHP_EOL;
    $tables = array_merge(...array_values($targets));
    $actual = helpdesk_schema_columns($pdo, array_keys($tables));
} catch (Throwable $exception) {
    fwrite(STDERR, 'Deployment metadata query failed with code ' . $exception->getCode() . PHP_EOL);
    exit(1);
}

$ready = true;
foreach ($targets as $feature => $required) {
    $missing = helpdesk_missing_columns($required, $actual);
    $flag = str_starts_with($feature, 'HELPDESK_') ? (getenv($feature) === '1' ? ' [enabled]' : ' [disabled]') : '';
    echo $feature, $flag, ' — ', $missing ? 'missing ' . implode(', ', $missing) : 'schema present', PHP_EOL;
    $ready = $ready && !$missing;
}
$directory = private_attachment_directory();
echo $directory && is_writable($directory) ? "Private storage is writable for this process.\n" : "Private storage is unavailable to this process.\n";
exit($ready && $directory && is_writable($directory) ? 0 : 2);
