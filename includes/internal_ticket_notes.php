<?php
declare(strict_types=1);

function ticket_internal_notes(PDO $pdo, int $ticketId): ?array
{
    if (!is_staff()) {
        throw new LogicException('Internal notes require a staff account.');
    }

    try {
        $stmt = $pdo->prepare("
            SELECT n.body, n.created_at, CONCAT_WS(' ', u.first_name, u.last_name) AS author
            FROM ticket_internal_notes n JOIN users u ON u.id = n.author_id
            WHERE n.ticket_id = ? ORDER BY n.created_at, n.id
        ");
        $stmt->execute([$ticketId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $exception) {
        if ($exception->getCode() !== '42S02' || helpdesk_schema_columns($pdo, ['ticket_internal_notes'])) {
            throw $exception;
        }
        return null;
    }
}

function add_ticket_internal_note(PDO $pdo, int $ticketId, string $ticketNumber, mixed $input): void
{
    $user = current_user();
    if (!$user || !is_staff()) {
        http_response_code(403);
        exit('Access denied.');
    }
    $body = is_string($input) ? trim($input) : '';
    if ($body === '' || strlen($body) > 5000) {
        flash('error', 'Enter an internal note of up to 5,000 bytes.');
        return;
    }
    try {
        $stmt = $pdo->prepare("
            INSERT INTO ticket_internal_notes (ticket_id, author_id, body)
            SELECT t.id, ?, ? FROM tickets t WHERE t.id = ?
              AND (? = 'admin' OR t.assigned_to = ?)
        ");
        $stmt->execute([(int) $user['id'], $body, $ticketId, normalized_role($user), (int) $user['id']]);
    } catch (PDOException $exception) {
        if ($exception->getCode() !== '42S02' || helpdesk_schema_columns($pdo, ['ticket_internal_notes'])) {
            throw $exception;
        }
        flash('error', 'Internal notes require the database migration.');
        return;
    }
    if ($stmt->rowCount() !== 1) {
        flash('error', 'Claim the ticket before adding an internal note.');
        return;
    }
    log_audit($pdo, (int) $user['id'], 'Internal ticket note added', $ticketNumber);
    flash('success', 'Internal note saved.');
}
