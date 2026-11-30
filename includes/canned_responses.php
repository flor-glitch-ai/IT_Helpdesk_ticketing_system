<?php
declare(strict_types=1);

function staff_canned_responses(PDO $pdo, int $owner, bool $activeOnly = true): ?array
{
    try {
        $stmt = $pdo->prepare('SELECT id, title, body, is_active FROM canned_responses WHERE owner_id = ?'
            . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY title, id');
        $stmt->execute([$owner]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $exception) {
        if ($exception->getCode() !== '42S02' || helpdesk_schema_columns($pdo, ['canned_responses'])) {
            throw $exception;
        }
        return null;
    }
}
