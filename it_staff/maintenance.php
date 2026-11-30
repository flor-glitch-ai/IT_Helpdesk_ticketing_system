<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();
if (normalized_role() !== 'it_staff') {
    http_response_code(403);
    exit('Access denied.');
}

$pdo    = db();
$user   = current_user();
$userId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $recId  = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
    $status = $_POST['status'] ?? '';

    if ($recId && in_array($status, ['Scheduled', 'Completed', 'Overdue'], true)) {
        $completedDate = $status === 'Completed' ? date('Y-m-d') : null;
        $stmt = $pdo->prepare('
            UPDATE maintenance_records
            SET status = ?, completed_date = ?
            WHERE id = ? AND (performed_by = ? OR performed_by IS NULL)
        ');
        $stmt->execute([$status, $completedDate, $recId, $userId]);
        if ($stmt->rowCount() > 0) {
            log_audit($pdo, $userId, 'Maintenance updated', "Record #$recId -> $status");
            flash('success', 'Maintenance record updated.');
        }
    }
    redirect('maintenance.php');
}

$stmt = $pdo->prepare("
    SELECT m.*, a.asset_id AS asset_code, a.name AS asset_name
    FROM maintenance_records m
    INNER JOIN assets a ON a.id = m.asset_id
    WHERE m.performed_by = ? OR m.performed_by IS NULL
    ORDER BY FIELD(m.status, 'Overdue', 'Scheduled', 'Completed'), m.scheduled_date ASC
");
$stmt->execute([$userId]);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Maintenance';
require __DIR__ . '/../includes/header.php';
?>

<div class="staff-page">
    <div class="welcome-row">
        <div>
            <h2>Maintenance Schedule</h2>
            <p class="muted">View assigned preventive and corrective maintenance tasks.</p>
        </div>
    </div>

    <section class="table-card">
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Asset</th>
                        <th>Type</th>
                        <th>Description</th>
                        <th>Scheduled Date</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$records): ?>
                    <tr><td colspan="6" class="empty">No maintenance tasks assigned to you.</td></tr>
                <?php endif; ?>
                <?php foreach ($records as $r): ?>
                    <tr>
                        <td><strong class="ticket-no"><?= e($r['asset_code']) ?></strong><small class="table-sub"><?= e($r['asset_name']) ?></small></td>
                        <td><strong><?= e($r['maintenance_type']) ?></strong></td>
                        <td><?= e($r['description'] ?: '—') ?></td>
                        <td><?= e($r['scheduled_date'] ? date('M j, Y', strtotime($r['scheduled_date'])) : '—') ?></td>
                        <td>
                            <span class="status <?= $r['status'] === 'Completed' ? 'resolved' : ($r['status'] === 'Overdue' ? 'pending' : 'in-progress') ?>">
                                <?= e($r['status']) ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($r['status'] !== 'Completed'): ?>
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                    <input type="hidden" name="status" value="Completed">
                                    <button type="submit" class="btn primary">Mark Completed</button>
                                </form>
                            <?php else: ?>
                                <span class="muted">Completed</span>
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
