
<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/internal_ticket_notes.php';
require_once __DIR__ . '/../includes/canned_responses.php';

require_login();

$pdo = db();
$user = current_user();

$role = strtolower(str_replace(
    [' ', '-'],
    '_',
    trim($user['role'] ?? '')
));

if ($role !== 'it_staff') {
    http_response_code(403);
    exit('Access denied.');
}

$userId = (int)$user['id'];

$ticketId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$ticketId || $ticketId < 1) {
    http_response_code(404);
    exit('Ticket not found.');
}

// Get only tickets assigned to this staff member
// or active tickets that are still unassigned.
function getStaffTicket(PDO $pdo, int $ticketId, int $userId): array|false
{
    $stmt = $pdo->prepare("
        SELECT
            t.*,
            CONCAT(u.first_name, ' ', u.last_name) AS requester,
            u.email AS requester_email,
            CONCAT(a.first_name, ' ', a.last_name) AS assignee
        FROM tickets t
        LEFT JOIN users u ON u.id = t.requester_id
        LEFT JOIN users a ON a.id = t.assigned_to
        WHERE t.id = ?
          AND (
                t.assigned_to = ?
                OR (
                    t.assigned_to IS NULL
                    AND t.status NOT IN ('Resolved', 'Closed')
                )
          )
        LIMIT 1
    ");

    $stmt->execute([$ticketId, $userId]);

    return $stmt->fetch();
}

$ticket = getStaffTicket($pdo, $ticketId, $userId);

if (!$ticket) {
    http_response_code(404);
    exit('Ticket not found or access denied.');
}

$error = '';

// Statuses that IT Staff can select.
$allowedStatuses = [
    $ticket['status'],
    'Reviewed',
    'In Progress',
    'Pending User',
    'Resolved'
];

// Handle actions.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $action = $_POST['action'] ?? '';
    if ($action === 'internal_note') {
        add_ticket_internal_note($pdo, $ticketId, $ticket['ticket_number'], $_POST['internal_note'] ?? null);
        redirect('ticket_view.php?id=' . $ticketId);
    }

    try {

        // Claim an unassigned ticket.
        if ($action === 'claim') {

            if ($ticket['assigned_to'] !== null) {
                throw new RuntimeException('This ticket is no longer available for claiming.');
            }

            if (in_array($ticket['status'], ['Resolved', 'Closed'], true)) {
                throw new RuntimeException('This ticket is already completed.');
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                UPDATE tickets
                SET assigned_to = ?,
                    status = 'Assigned',
                    updated_at = NOW()
                WHERE id = ?
                  AND assigned_to IS NULL
                  AND status NOT IN ('Resolved', 'Closed')
            ");

            $stmt->execute([$userId, $ticketId]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Another staff member may have claimed this ticket.');
            }

            $history = $pdo->prepare("
                INSERT INTO ticket_history (
                    ticket_id,
                    changed_by,
                    field_changed,
                    old_value,
                    new_value,
                    created_at
                )
                VALUES (?, ?, ?, ?, ?, NOW())
            ");

            $history->execute([
                $ticketId,
                $userId,
                'assigned_to',
                'Unassigned',
                $user['name']
            ]);

            $history->execute([
                $ticketId,
                $userId,
                'status',
                $ticket['status'],
                'Assigned'
            ]);

            $pdo->commit();

            if (!empty($ticket['requester_id']) && (int) $ticket['requester_id'] !== $userId) {
                notify_user(
                    $pdo,
                    (int) $ticket['requester_id'],
                    'Ticket assigned',
                    $ticket['ticket_number'] . ' has been assigned to ' . ($user['name'] ?? 'IT Staff')
                );
            }
            log_audit($pdo, $userId, 'Ticket claimed', $ticket['ticket_number']);

            flash('success', 'You have successfully claimed this ticket.');

            redirect('ticket_view.php?id=' . $ticketId);
        }

        // Update ticket status.
        elseif ($action === 'update_status') {

            if ((int)$ticket['assigned_to'] !== $userId) {
                throw new RuntimeException('Claim this ticket before updating its status.');
            }

            if (in_array($ticket['status'], ['Resolved', 'Closed'], true)) {
                throw new RuntimeException('This ticket is already completed.');
            }

            $newStatus = post_text('status');
            $note = post_text('resolution_note');
            $priority = post_text('priority') ?: $ticket['priority'];
            if (!in_array($priority, priorities(), true) || strlen($note) > 5000
                || ($newStatus === 'Resolved' && $note === '')) {
                throw new DomainException('Choose a valid priority and provide a resolution note when resolving a ticket.');
            }

            if (!in_array($newStatus, $allowedStatuses, true) || !ticket_transition_allowed($ticket['status'], $newStatus)) {
                throw new RuntimeException('Please select a valid ticket status.');
            }

            if ($newStatus !== $ticket['status'] || $priority !== $ticket['priority']) {

                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    UPDATE tickets
                    SET status = ?, priority = ?, updated_at = NOW()
                    WHERE id = ? AND assigned_to = ? AND status = ? AND priority = ?
                ");

                $stmt->execute([
                    $newStatus,
                    $priority,
                    $ticketId,
                    $userId,
                    $ticket['status'],
                    $ticket['priority'],
                ]);

                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('Unable to update this ticket.');
                }

                if ($newStatus !== $ticket['status']) {
                    log_history($pdo, $ticketId, $userId, 'status', $ticket['status'], $newStatus);
                }
                if ($priority !== $ticket['priority']) {
                    log_history($pdo, $ticketId, $userId, 'priority', $ticket['priority'], $priority);
                }
                if ($newStatus === 'Resolved') {
                    $pdo->prepare('INSERT INTO ticket_comments (ticket_id, user_id, comment) VALUES (?, ?, ?)')
                        ->execute([$ticketId, $userId, 'Resolution: ' . $note]);
                }
                $pdo->commit();

                if ($newStatus !== $ticket['status'] && !empty($ticket['requester_id']) && (int) $ticket['requester_id'] !== $userId) {
                    notify_user(
                        $pdo,
                        (int) $ticket['requester_id'],
                        'Ticket status changed',
                        $ticket['ticket_number'] . ' is now ' . $newStatus
                    );
                }
                log_audit($pdo, $userId, 'Ticket status updated', $ticket['ticket_number'] . ' -> ' . $newStatus);

                flash('success', 'Ticket status updated successfully.');

                redirect('ticket_view.php?id=' . $ticketId);
            }

            flash('success', 'No status changes were made.');

            redirect('ticket_view.php?id=' . $ticketId);
        }

        elseif ($action === 'reassign') {
            $target = filter_input(INPUT_POST, 'assignee', FILTER_VALIDATE_INT);
            if (!$target || $target === $userId || (int) $ticket['assigned_to'] !== $userId
                || in_array($ticket['status'], ['Resolved', 'Closed'], true)) {
                throw new DomainException('Choose an active technician for a ticket assigned to you.');
            }
            $pdo->beginTransaction();
            $recipient = $pdo->prepare("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
                WHERE u.id = ? AND u.is_active = 1 AND LOWER(REPLACE(REPLACE(TRIM(r.name), ' ', '_'), '-', '_')) = 'it_staff' FOR UPDATE");
            $recipient->execute([$target]);
            if (!$recipient->fetchColumn()) {
                throw new DomainException('The selected technician is unavailable.');
            }
            $stmt = $pdo->prepare("UPDATE tickets SET assigned_to = ? WHERE id = ? AND assigned_to = ?
                AND status NOT IN ('Resolved', 'Closed')");
            $stmt->execute([$target, $ticketId, $userId]);
            if ($stmt->rowCount() !== 1) {
                throw new DomainException('The ticket changed. Reload and try again.');
            }
            log_history($pdo, $ticketId, $userId, 'assigned_to', (string) $userId, (string) $target);
            $pdo->commit();
            log_audit($pdo, $userId, 'Ticket reassigned', $ticket['ticket_number']);
            notify_user($pdo, $target, 'Ticket reassigned', 'You have been assigned ' . $ticket['ticket_number']);
            if (!empty($ticket['requester_id'])) {
                notify_user($pdo, (int) $ticket['requester_id'], 'Ticket reassigned', $ticket['ticket_number'] . ' was transferred to another technician.');
            }
            flash('success', 'Ticket reassigned.');
            redirect('tickets.php');
        }

        // Add a comment to the ticket.
        elseif ($action === 'comment') {

            if ((int)$ticket['assigned_to'] !== $userId) {
                throw new RuntimeException('You must claim this ticket before sending a comment.');
            }

            if (in_array($ticket['status'], ['Resolved', 'Closed'], true)) {
                throw new RuntimeException('This ticket is already completed.');
            }

            $comment = post_text('comment');

            if ($comment === '') {
                throw new RuntimeException('Please enter a comment.');
            }

            if (strlen($comment) > 5000) {
                throw new RuntimeException('Comment must not exceed 5,000 characters.');
            }

            $stmt = $pdo->prepare("INSERT INTO ticket_comments (ticket_id, user_id, comment)
                SELECT id, ?, ? FROM tickets WHERE id = ? AND assigned_to = ? AND status NOT IN ('Resolved', 'Closed')");
            $stmt->execute([$userId, $comment, $ticketId, $userId]);
            if ($stmt->rowCount() !== 1) {
                throw new DomainException('The ticket is no longer available for replies.');
            }

            if (!empty($ticket['requester_id']) && (int) $ticket['requester_id'] !== $userId) {
                notify_user(
                    $pdo,
                    (int) $ticket['requester_id'],
                    'Ticket update',
                    'A new comment was added to ' . $ticket['ticket_number']
                );
            }
            log_audit($pdo, $userId, 'Ticket comment', $ticket['ticket_number']);

            flash('success', 'Your comment has been sent.');

            redirect('ticket_view.php?id=' . $ticketId);
        }

        else {
            throw new RuntimeException('Invalid action.');
        }

    } catch (Throwable $exception) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $expected = $exception instanceof DomainException
            || ($exception instanceof RuntimeException && !$exception instanceof PDOException);
        if (!$expected) {
            error_log('Staff ticket update failed.');
        }
        $error = $expected ? $exception->getMessage() : 'An unexpected error occurred. Please try again.';
    }

    // Refresh ticket information after a failed action.
    $ticket = getStaffTicket($pdo, $ticketId, $userId);

    if (!$ticket) {
        http_response_code(404);
        exit('Ticket not found or access denied.');
    }
}

// Get ticket comments.
$commentStmt = $pdo->prepare("
    SELECT
        c.*,
        CONCAT(u.first_name, ' ', u.last_name) AS commenter,
        r.name AS commenter_role
    FROM ticket_comments c
    INNER JOIN users u ON u.id = c.user_id
    LEFT JOIN roles r ON r.id = u.role_id
    WHERE c.ticket_id = ?
    ORDER BY c.created_at ASC
");

$commentStmt->execute([$ticketId]);
$comments = $commentStmt->fetchAll();

// Get ticket history (resolve numeric assignee IDs to user names).
$historyStmt = $pdo->prepare("
    SELECT
        h.*,
        CONCAT(u.first_name, ' ', u.last_name) AS changed_by_name,
        CONCAT_WS(' ', uo.first_name, uo.last_name) AS old_name,
        CONCAT_WS(' ', un.first_name, un.last_name) AS new_name
    FROM ticket_history h
    LEFT JOIN users u  ON u.id = h.changed_by
    LEFT JOIN users uo ON h.field_changed = 'assigned_to' AND h.old_value REGEXP '^[0-9]+$' AND uo.id = CAST(h.old_value AS UNSIGNED)
    LEFT JOIN users un ON h.field_changed = 'assigned_to' AND h.new_value REGEXP '^[0-9]+$' AND un.id = CAST(h.new_value AS UNSIGNED)
    WHERE h.ticket_id = ?
    ORDER BY h.created_at DESC, h.id DESC
");

$historyStmt->execute([$ticketId]);
$historyRecords = $historyStmt->fetchAll();

$formatHistoryVal = static function (array $item, string $side): string {
    $raw = $item[$side . '_value'] ?? null;
    $name = trim((string) ($item[$side . '_name'] ?? ''));
    if ($item['field_changed'] === 'assigned_to') {
        if ($raw === null || $raw === '') {
            return 'Unassigned';
        }
        return $name !== '' ? $name : (string) $raw;
    }
    return ($raw === null || $raw === '') ? '—' : (string) $raw;
};

$isAssignedToMe = (int)($ticket['assigned_to'] ?? 0) === $userId;
$isUnassigned = $ticket['assigned_to'] === null;
$isCompleted = in_array($ticket['status'], ['Resolved', 'Closed'], true);

$attStmt = $pdo->prepare('SELECT id, file_name, created_at FROM ticket_attachments WHERE ticket_id = ? ORDER BY created_at DESC');
$attStmt->execute([$ticketId]);
$attachments = $attStmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Ticket Details';

$technicians = [];
if ($isAssignedToMe && !$isCompleted) {
    $staffQuery = $pdo->prepare("SELECT u.id, CONCAT_WS(' ', u.first_name, u.last_name) AS name
        FROM users u JOIN roles r ON r.id = u.role_id
        WHERE u.id <> ? AND u.is_active = 1 AND LOWER(REPLACE(REPLACE(TRIM(r.name), ' ', '_'), '-', '_')) = 'it_staff'
        ORDER BY name, u.id");
    $staffQuery->execute([$userId]);
    $technicians = $staffQuery->fetchAll(PDO::FETCH_ASSOC);
}
$cannedResponses = staff_canned_responses($pdo, $userId);
$internalNotes = ticket_internal_notes($pdo, $ticketId);
$canAddInternalNote = (int) $ticket['assigned_to'] === $userId;
require __DIR__ . '/../includes/header.php';
?>

<div class="staff-page">

    <div class="back-row">
        <a class="text-link" href="tickets.php">← Back to Tickets</a>
        <span class="ticket-no"><?= e($ticket['ticket_number']) ?></span>
    </div>

    <?php if ($error): ?>
        <div class="alert error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="ticket-layout">

        <!-- MAIN COLUMN -->
        <div class="main-column">

            <!-- Title & Description -->
            <div class="form-card">
                <div class="ticket-title-row">
                    <div>
                        <span class="eyebrow"><?= e($ticket['category'] ?? 'Support Request') ?></span>
                        <h2><?= e($ticket['title']) ?></h2>
                        <p class="muted">
                            Submitted by <?= e($ticket['requester'] ?? 'Unknown') ?>
                            · <?= e(date('M j, Y g:i A', strtotime($ticket['created_at']))) ?>
                        </p>
                    </div>
                    <span class="priority <?= e(strtolower($ticket['priority'])) ?>">
                        <?= e($ticket['priority']) ?>
                    </span>
                </div>

                <div class="description"><?= format_ticket_description($ticket['description']) ?></div>
            </div>

            <!-- Conversation -->
            <div class="form-card">
                <div class="card-heading">
                    <h2>Conversation</h2>
                    <p>Messages between the requester and IT Staff.</p>
                </div>

                <div class="comment-list">
                    <?php if (!$comments): ?>
                        <p class="empty">No comments have been added yet.</p>
                    <?php endif; ?>

                    <?php foreach ($comments as $comment): ?>
                        <div class="comment">
                            <div class="comment-avatar" aria-hidden="true">
                                <?= e(strtoupper(substr($comment['commenter'] ?: 'U', 0, 1))) ?>
                            </div>

                            <div class="comment-body">
                                <div class="comment-meta">
                                    <strong><?= e($comment['commenter'] ?: 'Unknown User') ?></strong>
                                    <span><?= e(ucwords(str_replace('_', ' ', $comment['commenter_role'] ?? 'User'))) ?> · <?= e(date('M j, Y g:i A', strtotime($comment['created_at']))) ?></span>
                                </div>
                                <p><?= nl2br(e($comment['comment'])) ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Add Comment Form -->
                <?php if ($isAssignedToMe && !$isCompleted): ?>
                    <form method="POST" class="form-stack comment-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="comment">

                        <?php if ($cannedResponses !== null): ?>
                            <label>Response template
                                <select data-reply-template aria-controls="staff-public-reply">
                                    <option value="">Select a template</option>
                                    <?php foreach ($cannedResponses as $response): ?>
                                        <option value="<?= e($response['body']) ?>"><?= e($response['title']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <a href="canned_responses.php" class="text-link">Manage Response Templates</a>
                        <?php endif; ?>
                        <label>
                            Public reply
                            <textarea
                                name="comment"
                                id="staff-public-reply"
                                rows="4"
                                maxlength="5000"
                                required
                                placeholder="Write an update or ask the requester for details..."
                            ></textarea>
                        </label>

                        <div class="form-actions">
                            <button type="submit" class="btn primary">Send Message</button>
                        </div>
                    </form>
                <?php elseif ($isCompleted): ?>
                    <div class="alert">
                        This ticket is completed. Comments are no longer available.
                    </div>
                <?php elseif ($isUnassigned): ?>
                    <p class="muted">
                        Claim this ticket to communicate with the requester.
                    </p>
                <?php endif; ?>
            </div>

            <!-- Ticket History -->
            <div class="form-card">
                <div class="card-heading">
                    <h2>Ticket History</h2>
                    <p>Recorded changes for this ticket.</p>
                </div>

                <?php if (!$historyRecords): ?>
                    <p class="empty">No history records available.</p>
                <?php else: ?>
                    <div class="table-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>Changed By</th>
                                    <th>Field</th>
                                    <th>Previous Value</th>
                                    <th>New Value</th>
                                    <th>Date</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($historyRecords as $history): ?>
                                    <tr>
                                        <td><strong><?= e($history['changed_by_name'] ?? 'Unknown') ?></strong></td>
                                        <td><?= e(ucwords(str_replace('_', ' ', $history['field_changed']))) ?></td>
                                        <td><?= e($formatHistoryVal($history, 'old')) ?></td>
                                        <td><?= e($formatHistoryVal($history, 'new')) ?></td>
                                        <td><?= e(date('M j, Y g:i A', strtotime($history['created_at']))) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

        </div>

        <!-- SIDE COLUMN -->
        <aside class="side-column">
            <?php require __DIR__ . '/../includes/internal_ticket_notes_panel.php'; ?>

            <!-- Ticket Information -->
            <div class="form-card">
                <h3>Ticket Information</h3>

                <div class="detail-pair">
                    <span>Ticket Number</span>
                    <strong><?= e($ticket['ticket_number']) ?></strong>
                </div>

                <div class="detail-pair">
                    <span>Status</span>
                    <span class="status <?= e(strtolower(str_replace([' ', '_'], '-', $ticket['status']))) ?>">
                        <?= e($ticket['status']) ?>
                    </span>
                </div>

                <div class="detail-pair">
                    <span>Priority</span>
                    <span class="priority <?= e(strtolower($ticket['priority'])) ?>">
                        <?= e($ticket['priority']) ?>
                    </span>
                </div>

                <div class="detail-pair">
                    <span>Category</span>
                    <strong><?= e($ticket['category']) ?></strong>
                </div>

                <div class="detail-pair">
                    <span>Requester</span>
                    <strong><?= e($ticket['requester'] ?? 'Unknown') ?></strong>
                </div>

                <div class="detail-pair">
                    <span>Requester Email</span>
                    <strong><?= e($ticket['requester_email'] ?? 'Not available') ?></strong>
                </div>

                <div class="detail-pair">
                    <span>Assigned To</span>
                    <strong><?= e($ticket['assignee'] ?: 'Unassigned') ?></strong>
                </div>

                <div class="detail-pair">
                    <span>Date Submitted</span>
                    <strong><?= e(date('M j, Y g:i A', strtotime($ticket['created_at']))) ?></strong>
                </div>

                <div class="detail-pair">
                    <span>Last Updated</span>
                    <strong><?= e(date('M j, Y g:i A', strtotime($ticket['updated_at']))) ?></strong>
                </div>
            </div>

            <!-- Manage Ticket -->
            <div class="form-card">
                <h3>Manage Ticket</h3>

                <?php if ($isUnassigned): ?>
                    <p class="muted" style="margin-bottom:15px;">
                        This ticket is currently unassigned. You can claim it to take ownership.
                    </p>

                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="claim">

                        <button
                            type="submit"
                            class="btn primary full"
                            data-confirm="Do you want to claim this ticket?"
                        >
                            Claim This Ticket
                        </button>
                    </form>

                <?php elseif ($isAssignedToMe && !$isCompleted): ?>
                    <form method="POST" class="form-stack">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="update_status">

                        <label>
                            Update Status
                            <select name="status" required>
                                <?php foreach (array_filter(array_unique($allowedStatuses), fn(string $status): bool => ticket_transition_allowed($ticket['status'], $status)) as $status): ?>
                                    <option
                                        value="<?= e($status) ?>"
                                        <?= $ticket['status'] === $status ? 'selected' : '' ?>
                                    >
                                        <?= e($status) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <label>Priority<select name="priority" required>
                            <?php foreach (priorities() as $priority): ?>
                                <option value="<?= e($priority) ?>" <?= $priority === $ticket['priority'] ? 'selected' : '' ?>><?= e($priority) ?></option>
                            <?php endforeach; ?>
                        </select></label>
                        <label>Resolution note (required when resolving)<textarea name="resolution_note" rows="3" maxlength="5000"></textarea></label>
                        <button type="submit" class="btn primary full">Save Ticket Changes</button>
                    </form>
                    <?php if ($technicians): ?>
                        <form method="post" class="form-stack">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="reassign">
                            <label>Reassign to<select name="assignee" required>
                                <option value="">Select technician</option>
                                <?php foreach ($technicians as $technician): ?>
                                    <option value="<?= (int) $technician['id'] ?>"><?= e($technician['name']) ?></option>
                                <?php endforeach; ?>
                            </select></label>
                            <button class="btn secondary" data-confirm="Transfer this ticket to the selected technician?">Reassign Ticket</button>
                        </form>
                    <?php endif; ?>

                <?php elseif ($isCompleted): ?>
                    <div class="alert" style="margin-bottom:0;">
                        This ticket is marked as <?= e($ticket['status']) ?>.
                    </div>

                <?php else: ?>
                    <p class="muted">
                        Assigned to <?= e($ticket['assignee']) ?>.
                    </p>
                <?php endif; ?>
            </div>

            <div class="form-card">
                <h3>Attachments</h3>
                <?php if (!$attachments): ?>
                    <p class="muted">No files attached.</p>
                <?php else: ?>
                    <div class="attachment-list">
                        <?php foreach ($attachments as $att): ?>
                            <a href="<?= e(app_url('downdload_attachment.php')) ?>?id=<?= (int) $att['id'] ?>" class="attachment-link">
                                <span><?= e($att['file_name']) ?></span>
                                <small>Download</small>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

        </aside>

    </div>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
