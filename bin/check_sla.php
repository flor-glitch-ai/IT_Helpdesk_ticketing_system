<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ticket_configuration.php';
if (!ticket_configuration_enabled()) {
    fwrite(STDERR, "Enable ticket configuration before running SLA checks.\n");
    exit(1);
}

$pdo = db();
$warningMinutes = filter_var(getenv('HELPDESK_SLA_WARNING_MINUTES') ?: '15', FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1, 'max_range' => 1440]]) ?: 15;
$admins = $pdo->query("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
    WHERE u.is_active = 1 AND LOWER(TRIM(r.name)) = 'admin'")->fetchAll(PDO::FETCH_COLUMN);
$created = 0;
foreach (['response', 'resolution'] as $metric) {
    $deadline = $metric . '_due_at';
    $completed = $metric === 'response'
        ? 'EXISTS (SELECT 1 FROM ticket_comments c WHERE c.ticket_id = t.id AND c.user_id <> t.requester_id)'
        : "EXISTS (SELECT 1 FROM ticket_history h WHERE h.ticket_id = t.id AND h.field_changed = 'status'
            AND h.new_value IN ('Resolved', 'Closed'))";
    $candidates = $pdo->prepare("SELECT t.id, t.ticket_number, t.assigned_to,
            CASE WHEN s.$deadline <= NOW() THEN 'breach' ELSE 'warning' END AS severity
        FROM ticket_sla_targets s JOIN tickets t ON t.id = s.ticket_id
        LEFT JOIN ticket_sla_events e ON e.ticket_id = t.id
            AND e.event = CONCAT(?, '_', IF(s.$deadline <= NOW(), 'breach', 'warning'))
        WHERE t.status NOT IN ('Resolved', 'Closed') AND NOT ($completed)
            AND s.$deadline <= DATE_ADD(NOW(), INTERVAL ? MINUTE) AND e.ticket_id IS NULL
        ORDER BY s.$deadline, t.id LIMIT 200");
    $candidates->execute([$metric, $warningMinutes]);

    $assigned = $pdo->prepare("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?
        AND u.is_active = 1 AND LOWER(REPLACE(REPLACE(TRIM(r.name), ' ', '_'), '-', '_')) IN ('admin', 'it_staff')");
    $claim = $pdo->prepare('INSERT INTO ticket_sla_events (ticket_id, event) VALUES (?, ?)');
    $notify = $pdo->prepare('INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)');
    foreach ($candidates->fetchAll(PDO::FETCH_ASSOC) as $ticket) {
        $pdo->beginTransaction();
        try {
            $claim->execute([$ticket['id'], $metric . '_' . $ticket['severity']]);
            $assigned->execute([$ticket['assigned_to']]);
            $recipients = array_unique(array_filter([...$admins, $assigned->fetchColumn()]));
            $assigned->closeCursor();
            foreach ($recipients as $recipient) {
                $notify->execute([$recipient, 'SLA ' . $ticket['severity'],
                    $ticket['ticket_number'] . ' ' . $metric . ' SLA ' . $ticket['severity'] . '.']);
            }
            $pdo->commit();
            $created++;
        } catch (PDOException $exception) {
            $pdo->rollBack();
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }
        }
    }
}

echo "SLA events recorded: $created\n";
