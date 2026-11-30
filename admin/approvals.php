<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/admin_helpers.php';

require_admin();

$pdo       = db();
$user      = current_user();
$currentId = (int) $user['id'];
$error     = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $ticketId = filter_var($_POST['ticket_id'] ?? 0, FILTER_VALIDATE_INT);
        $remarks  = trim($_POST['remarks'] ?? '');
        if (!$ticketId) {
            $error = 'Please select a ticket for approval.';
        } else {
            $tStmt = $pdo->prepare('SELECT id, ticket_number FROM tickets WHERE id = ? LIMIT 1');
            $tStmt->execute([$ticketId]);
            $t = $tStmt->fetch(PDO::FETCH_ASSOC);
            if (!$t) {
                $error = 'Selected ticket was not found.';
            } else {
                $pdo->prepare("INSERT INTO approvals (ticket_id, approver_id, status, remarks) VALUES (?, ?, 'Pending', ?)")
                    ->execute([$ticketId, $currentId, $remarks]);
                notify_admins($pdo, 'Pending approval', 'Approval requested for ' . $t['ticket_number']);
                log_audit($pdo, $currentId, 'Approval requested', $t['ticket_number']);
                flash('success', 'Approval request created.');
                redirect('approvals.php');
            }
        }
    } elseif ($action === 'decide') {
        $appId   = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        $status  = $_POST['status'] ?? '';
        $remarks = trim($_POST['remarks'] ?? '');

        if ($appId && in_array($status, ['Approved', 'Rejected'], true)) {
            $infoStmt = $pdo->prepare('
                SELECT a.id, t.ticket_number, t.requester_id, t.assigned_to
                FROM approvals a
                INNER JOIN tickets t ON t.id = a.ticket_id
                WHERE a.id = ? LIMIT 1
            ');
            $infoStmt->execute([$appId]);
            $info = $infoStmt->fetch(PDO::FETCH_ASSOC);

            if ($info) {
                $pdo->prepare('UPDATE approvals SET status = ?, approver_id = ?, remarks = ?, approved_at = NOW() WHERE id = ?')
                    ->execute([$status, $currentId, $remarks, $appId]);

                if (!empty($info['requester_id'])) {
                    notify_user($pdo, (int) $info['requester_id'], 'Approval ' . $status, $info['ticket_number'] . ' request was ' . strtolower($status) . '.');
                }
                if (!empty($info['assigned_to'])) {
                    notify_user($pdo, (int) $info['assigned_to'], 'Approval ' . $status, $info['ticket_number'] . ' approval is ' . strtolower($status) . '.');
                }
                log_audit($pdo, $currentId, 'Approval ' . strtolower($status), $info['ticket_number']);
                flash('success', 'Approval decision recorded.');
                redirect('approvals.php');
            }
        }
    }
}

$approvals = $pdo->query("
    SELECT a.*, t.ticket_number, t.title, t.priority,
           CONCAT_WS(' ', u.first_name, u.last_name) AS approver_name
    FROM approvals a
    INNER JOIN tickets t ON t.id = a.ticket_id
    LEFT JOIN users u ON u.id = a.approver_id
    ORDER BY FIELD(a.status, 'Pending', 'Approved', 'Rejected'), a.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

$openTickets = $pdo->query("
    SELECT id, ticket_number, title
    FROM tickets
    WHERE status NOT IN ('Closed')
    ORDER BY created_at DESC
    LIMIT 100
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Approvals';
require __DIR__ . '/../includes/header.php';
?>

<div class="admin-page">
    <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="form-card">
        <div class="card-heading">
            <div>
                <span class="eyebrow">Request Approval</span>
                <h2>Create Approval Request</h2>
                <p>Attach an administrative approval workflow to a support ticket.</p>
            </div>
        </div>

        <form method="POST" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="create">

            <div class="form-row">
                <label>
                    Ticket
                    <select name="ticket_id" required>
                        <option value="">Select Ticket</option>
                        <?php foreach ($openTickets as $t): ?>
                            <option value="<?= (int) $t['id'] ?>"><?= e($t['ticket_number'] . ' — ' . $t['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    Remarks
                    <input type="text" name="remarks" placeholder="Reason or scope of approval">
                </label>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn primary">Create Approval</button>
            </div>
        </form>
    </section>

    <section class="table-card">
        <div class="card-heading">
            <div>
                <span class="eyebrow">Queue</span>
                <h2>Approval Requests</h2>
                <p><?= count($approvals) ?> record(s)</p>
            </div>
        </div>

        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Ticket</th>
                        <th>Priority</th>
                        <th>Remarks</th>
                        <th>Status</th>
                        <th>Approver</th>
                        <th>Date</th>
                        <th>Decision</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$approvals): ?>
                    <tr><td colspan="7" class="empty">No approval requests found.</td></tr>
                <?php endif; ?>
                <?php foreach ($approvals as $ap): ?>
                    <tr>
                        <td>
                            <a href="ticket_view.php?id=<?= (int) $ap['ticket_id'] ?>" class="ticket-no"><?= e($ap['ticket_number']) ?></a>
                            <small class="table-sub"><?= e($ap['title']) ?></small>
                        </td>
                        <td><?= badge('priority', $ap['priority']) ?></td>
                        <td><?= e($ap['remarks'] ?: '—') ?></td>
                        <td>
                            <span class="status <?= $ap['status'] === 'Approved' ? 'resolved' : ($ap['status'] === 'Rejected' ? 'closed' : 'pending') ?>">
                                <?= e($ap['status']) ?>
                            </span>
                        </td>
                        <td><?= e(trim($ap['approver_name'] ?? '') ?: '—') ?></td>
                        <td><?= e(fmt_dt($ap['approved_at'] ?: $ap['created_at'])) ?></td>
                        <td>
                            <?php if ($ap['status'] === 'Pending'): ?>
                                <form method="POST" class="admin-user-actions">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="decide">
                                    <input type="hidden" name="id" value="<?= (int) $ap['id'] ?>">
                                    <input type="hidden" name="remarks" value="<?= e($ap['remarks'] ?? '') ?>">
                                    <button type="submit" name="status" value="Approved" class="admin-activate-link">Approve</button>
                                    <button type="submit" name="status" value="Rejected" class="admin-deactivate-link">Reject</button>
                                </form>
                            <?php else: ?>
                                <span class="muted">Processed</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
