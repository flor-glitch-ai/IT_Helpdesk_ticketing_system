<?php
declare(strict_types=1);

function helpdesk_feature_schema(): array
{
    return [
        'HELPDESK_REQUIRE_OTP' => ['login_verification' => ['user_id', 'challenge', 'code_hash', 'expires_at', 'attempts_left', 'issued_at', 'window_start', 'issue_count']],
        'HELPDESK_TEMP_PASSWORDS' => ['user_temporary_passwords' => ['user_id', 'password_hash', 'expires_at']],
        'HELPDESK_LOGIN_RATE_LIMIT' => ['login_rate_limits' => ['bucket', 'window_started', 'attempt_count']],
        'HELPDESK_KB_APPROVAL' => [
            'kb_articles' => ['id', 'author_id'],
            'kb_categories' => ['id', 'name', 'is_active'],
            'kb_revisions' => ['id', 'article_id', 'version', 'title', 'summary', 'content', 'category_id', 'status', 'reviewer_id', 'feedback', 'submitted_at', 'approved_at', 'published_at', 'created_at', 'updated_at', 'views'],
            'kb_review_history' => ['id', 'revision_id', 'actor_id', 'action', 'feedback', 'created_at'],
            'kb_revision_attachments' => ['id', 'revision_id', 'file_name', 'file_path'],
        ],
        'HELPDESK_TICKET_CONFIGURATION' => [
            'ticket_categories' => ['id', 'name', 'description', 'is_active'],
            'ticket_sla_targets' => ['ticket_id', 'response_due_at', 'resolution_due_at'],
        ],
        'HELPDESK_EMAIL_NOTIFICATIONS' => [
            'notification_email_baseline' => ['id', 'initial_notification_id'],
            'notification_email_deliveries' => ['notification_id', 'status', 'attempts', 'available_at'],
        ],
    ];
}

function helpdesk_schema_columns(PDO $pdo, array $tables): array
{
    if (!$tables) {
        return [];
    }
    $placeholders = implode(', ', array_fill(0, count($tables), '?'));
    $stmt = $pdo->prepare("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($placeholders)");
    $stmt->execute(array_values($tables));
    $columns = [];
    foreach ($stmt->fetchAll(PDO::FETCH_NUM) as [$table, $column]) {
        $columns[$table][] = $column;
    }
    return $columns;
}

function helpdesk_missing_columns(array $required, array $actual): array
{
    $missing = [];
    foreach ($required as $table => $columns) {
        if (!isset($actual[$table])) {
            $missing[] = $table;
            continue;
        }
        foreach (array_diff($columns, $actual[$table]) as $column) {
            $missing[] = $table . '.' . $column;
        }
    }
    return $missing;
}

function helpdesk_enabled_web_schema(string $scriptName): array
{
    $features = helpdesk_feature_schema();
    $eligible = ['HELPDESK_REQUIRE_OTP', 'HELPDESK_TEMP_PASSWORDS', 'HELPDESK_LOGIN_RATE_LIMIT'];
    if (basename($scriptName) === 'knowledge_base.php' || basename($scriptName) === 'download_kb_attachment.php') {
        $eligible[] = 'HELPDESK_KB_APPROVAL';
    }
    if (preg_match('~/(?:admin/(?:ticket_configuration|reports)|it_staff/tickets|user/create_ticket)\.php$~', $scriptName)) {
        $eligible[] = 'HELPDESK_TICKET_CONFIGURATION';
    }

    $required = [];
    foreach ($eligible as $flag) {
        if (getenv($flag) === '1') {
            $required += $features[$flag];
        }
    }
    return $required;
}
