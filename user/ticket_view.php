
<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();

$pdo = db();
$user = current_user();

$role = strtolower(str_replace(
    [' ', '-'],
    '_',
    trim($user['role'] ?? '')
));

if ($role !== 'user') {
    http_response_code(403);
    exit('Access denied.');
}

$userId = (int)$user['id'];
$ticketId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$ticketId || $ticketId < 1) {
    http_response_code(404);
    exit('Ticket not found.');
}

// Get the ticket only if it belongs to the logged-in user.
$stmt = $pdo->prepare("
    SELECT
        t.*,
        CONCAT(a.first_name, ' ', a.last_name) AS assignee
    FROM tickets t
    LEFT JOIN users a ON a.id = t.assigned_to
    WHERE t.id = ?
      AND t.requester_id = ?
    LIMIT 1
");

$stmt->execute([$ticketId, $userId]);
$ticket = $stmt->fetch();

if (!$ticket) {
    http_response_code(404);
    exit('Ticket not found or access denied.');
}

$error = '';

// Process user comment or satisfaction rating.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $action = $_POST['action'] ?? 'comment';

    if (in_array($action, ['confirm_resolution', 'reopen'], true)) {
        $reason = post_text('reason');
        $previous = $ticket['status'];
        $reopen = $action === 'reopen';
        $next = $reopen ? ($ticket['assigned_to'] ? 'Assigned' : 'Submitted') : 'Closed';
        if ((!$reopen && $previous !== 'Resolved') || ($reopen && !in_array($previous, ['Resolved', 'Closed'], true))) {
            $error = 'The ticket is not in the right state for this action.';
        } elseif ($reopen && ($reason === '' || strlen($reason) > 5000)) {
            $error = 'Enter a reopening reason of up to 5,000 bytes.';
        } else {
            $pdo->beginTransaction();
            try {
                $update = $pdo->prepare('UPDATE tickets SET status = ? WHERE id = ? AND requester_id = ?
                    AND status = ? AND assigned_to <=> ?');
                $update->execute([$next, $ticketId, $userId, $previous, $ticket['assigned_to']]);
                if ($update->rowCount() !== 1) {
                    throw new DomainException('The ticket has changed. Reload the page and try again.');
                }
                log_history($pdo, $ticketId, $userId, 'status', $previous, $next);
                if ($reopen) {
                    $pdo->prepare('INSERT INTO ticket_comments (ticket_id, user_id, comment) VALUES (?, ?, ?)')
                        ->execute([$ticketId, $userId, 'Reopened: ' . $reason]);
                }
                $pdo->commit();
                $title = $reopen ? 'Ticket reopened' : 'Ticket closed';
                $message = $ticket['ticket_number'] . ($reopen ? ' was reopened by the requester.' : ' resolution was confirmed by the requester.');
                if ($ticket['assigned_to']) {
                    notify_user($pdo, (int) $ticket['assigned_to'], $title, $message);
                } else {
                    notify_admins($pdo, $title, $message, $userId);
                }
                log_audit($pdo, $userId, $title, $ticket['ticket_number']);
                flash('success', $message);
                redirect('ticket_view.php?id=' . $ticketId);
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = $exception instanceof DomainException ? $exception->getMessage() : 'Unable to update the ticket.';
            }
        }
    } elseif ($action === 'rate') {
        $rating   = filter_var($_POST['rating'] ?? 0, FILTER_VALIDATE_INT);
        $feedback = trim($_POST['feedback'] ?? '');

        if (!in_array($ticket['status'], ['Resolved', 'Closed'], true)) {
            $error = 'You can only rate resolved or closed tickets.';
        } elseif (!$rating || $rating < 1 || $rating > 5) {
            $error = 'Please select a rating between 1 and 5.';
        } else {
            $dup = $pdo->prepare('SELECT id FROM satisfaction_ratings WHERE ticket_id = ? AND user_id = ? LIMIT 1');
            $dup->execute([$ticketId, $userId]);
            if ($dup->fetchColumn()) {
                $error = 'You have already rated this ticket.';
            } else {
                $pdo->prepare('INSERT INTO satisfaction_ratings (ticket_id, user_id, rating, feedback) VALUES (?, ?, ?, ?)')
                    ->execute([$ticketId, $userId, $rating, $feedback]);
                log_audit($pdo, $userId, 'Ticket rated', $ticket['ticket_number'] . " ($rating/5)");
                flash('success', 'Thank you for your feedback!');
                redirect('ticket_view.php?id=' . $ticketId);
            }
        }
    } else {
        $comment = post_text('comment');

        if ($ticket['status'] === 'Closed') {
            $error = 'This ticket is already closed. You cannot add a comment.';
        } elseif ($comment === '') {
            $error = 'Please enter a comment before submitting.';
        } elseif (strlen($comment) > 5000) {
            $error = 'Your comment must not exceed 5,000 characters.';
        } else {

            try {

                $insert = $pdo->prepare("
                    INSERT INTO ticket_comments (
                        ticket_id,
                        user_id,
                        comment,
                        created_at
                    )
                    VALUES (?, ?, ?, NOW())
                ");

                $insert->execute([
                    $ticketId,
                    $userId,
                    $comment
                ]);

                $uploadErr = null;
                if (!empty($_FILES['attachment']) && ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $uploadErr = handle_ticket_attachment_upload($pdo, $ticketId, $userId, $_FILES['attachment']);
                }

                if (!empty($ticket['assigned_to']) && (int) $ticket['assigned_to'] !== $userId) {
                    notify_user($pdo, (int) $ticket['assigned_to'], 'New user comment', 'Requester commented on ' . $ticket['ticket_number']);
                } else {
                    notify_admins($pdo, 'New user comment', 'Requester commented on ' . $ticket['ticket_number'], $userId);
                }

                flash($uploadErr ? 'warning' : 'success', 'Your comment was submitted.'
                    . ($uploadErr ? ' Attachment skipped: ' . $uploadErr : ''));

                redirect('ticket_view.php?id=' . $ticketId);

            } catch (Throwable $exception) {

                error_log($exception->getMessage());

                $error = 'Unable to submit your comment. Please try again.';
            }
        }
    }
}

// Get ticket attachments.
$attStmt = $pdo->prepare('SELECT id, file_name, created_at FROM ticket_attachments WHERE ticket_id = ? ORDER BY created_at DESC');
$attStmt->execute([$ticketId]);
$attachments = $attStmt->fetchAll(PDO::FETCH_ASSOC);

// Get existing satisfaction rating.
$ratStmt = $pdo->prepare('SELECT rating, feedback, created_at FROM satisfaction_ratings WHERE ticket_id = ? AND user_id = ? LIMIT 1');
$ratStmt->execute([$ticketId, $userId]);
$existingRating = $ratStmt->fetch(PDO::FETCH_ASSOC);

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

$pageTitle = 'Ticket Details';

require __DIR__ . '/../includes/header.php';
?>

<div class="user-page">

    <div class="back-row">
        <a class="text-link" href="tickets.php">← Back to My Tickets</a>
        <span class="ticket-no"><?= e($ticket['ticket_number']) ?></span>
    </div>

    <?php if ($error): ?>
        <div class="alert error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="ticket-layout">

        <!-- MAIN COLUMN -->
        <div class="main-column">

            <div class="form-card">
                <div class="ticket-title-row">
                    <div>
                        <span class="eyebrow"><?= e($ticket['category'] ?? 'Support Request') ?></span>
                        <h2><?= e($ticket['title']) ?></h2>
                        <p class="muted">
                            Submitted on <?= e(date('M j, Y g:i A', strtotime($ticket['created_at']))) ?>
                        </p>
                    </div>
                    <span class="priority <?= e(strtolower($ticket['priority'])) ?>">
                        <?= e($ticket['priority']) ?>
                    </span>
                </div>

                <div class="description"><?= format_ticket_description($ticket['description']) ?></div>
            </div>

            <div class="form-card">
                <div class="card-heading">
                    <h2>Conversation</h2>
                    <p>Messages and updates for this ticket.</p>
                </div>

                <div class="comment-list">
                    <?php if (!$comments): ?>
                        <p class="empty">No comments yet. You can send a message to the IT team below.</p>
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

                <?php if ($ticket['status'] !== 'Closed'): ?>
                    <form method="POST" enctype="multipart/form-data" class="form-stack comment-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="comment">

                        <label>
                            Add a comment
                            <textarea
                                name="comment"
                                rows="4"
                                maxlength="5000"
                                required
                                placeholder="Type your message here..."
                            ></textarea>
                        </label>

                        <label>
                            Attach File (Optional)
                            <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.gif,.pdf,.txt,.log,.doc,.docx,.csv,.xlsx">
                        </label>

                        <div class="form-actions">
                            <button type="submit" class="btn primary">Send Comment</button>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="alert">
                        This ticket is closed. Comments are no longer available.
                    </div>
                <?php endif; ?>
            </div>

            <?php if (in_array($ticket['status'], ['Resolved', 'Closed'], true)): ?>
                <div class="form-card">
                    <div class="card-heading">
                        <div>
                            <h2>Service Satisfaction Rating</h2>
                            <p>Rate your support experience for this ticket.</p>
                        </div>
                    </div>

                    <?php if ($existingRating): ?>
                        <div class="alert success" style="margin-bottom:0;">
                            You rated this ticket <strong><?= (int) $existingRating['rating'] ?> / 5</strong>.
                            <?php if (!empty($existingRating['feedback'])): ?>
                                — "<?= e($existingRating['feedback']) ?>"
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <form method="POST" class="form-stack">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="rate">

                            <label>
                                Rating
                                <select name="rating" required>
                                    <option value="">Select Rating</option>
                                    <option value="5">5 — Excellent</option>
                                    <option value="4">4 — Good</option>
                                    <option value="3">3 — Average</option>
                                    <option value="2">2 — Poor</option>
                                    <option value="1">1 — Very Poor</option>
                                </select>
                            </label>

                            <label>
                                Feedback (Optional)
                                <textarea name="feedback" rows="3" placeholder="Share any feedback about how your issue was handled..."></textarea>
                            </label>

                            <div class="form-actions">
                                <button type="submit" class="btn primary">Submit Rating</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

        </div>

        <!-- SIDE COLUMN -->
        <aside class="side-column">
            <?php if (in_array($ticket['status'], ['Resolved', 'Closed'], true)): ?>
                <section class="form-card">
                    <h3>Resolution</h3>
                    <?php if ($ticket['status'] === 'Resolved'): ?>
                        <form method="post" class="form-actions">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button class="btn primary" name="action" value="confirm_resolution"
                                data-confirm="Confirm the issue is resolved and close this ticket?">Confirm Resolution</button>
                        </form>
                    <?php endif; ?>
                    <form method="post" class="form-stack">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <label>Reopening reason<textarea name="reason" maxlength="5000" rows="3" required><?= e(post_text('reason')) ?></textarea></label>
                        <button class="btn secondary" name="action" value="reopen">Reopen Ticket</button>
                    </form>
                </section>
            <?php endif; ?>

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
                    <span>Assigned IT Staff</span>
                    <strong><?= e($ticket['assignee'] ?: 'Not yet assigned') ?></strong>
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
