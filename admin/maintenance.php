<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/admin_helpers.php';

require_admin();

$pdo       = db();
$user      = current_user();
$currentId = (int) $user['id'];
$error     = '';

$maintStatuses = ['Scheduled', 'Completed', 'Overdue'];
$maintTypes    = ['Preventive', 'Corrective', 'Hardware Upgrade', 'Software Patch', 'Inspection', 'Cleaning'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $assetId       = filter_var($_POST['asset_id'] ?? 0, FILTER_VALIDATE_INT);
        $type          = trim($_POST['maintenance_type'] ?? '');
        $description   = trim($_POST['description'] ?? '');
        $scheduledDate = trim($_POST['scheduled_date'] ?? '') ?: null;
        $cost          = trim($_POST['cost'] ?? '') !== '' ? (float) $_POST['cost'] : null;
        $performedBy   = trim($_POST['performed_by'] ?? '') !== '' ? filter_var($_POST['performed_by'], FILTER_VALIDATE_INT) : null;
        $status        = $_POST['status'] ?? 'Scheduled';

        if (!$assetId || $type === '' || !$scheduledDate || !in_array($status, $maintStatuses, true)) {
            $error = 'Please select an asset, maintenance type, and scheduled date.';
        } else {
            $completedDate = $status === 'Completed' ? date('Y-m-d') : null;
            $stmt = $pdo->prepare('
                INSERT INTO maintenance_records (asset_id, maintenance_type, description, scheduled_date, completed_date, cost, performed_by, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([$assetId, $type, $description, $scheduledDate, $completedDate, $cost, $performedBy, $status]);

            if ($performedBy && $performedBy !== $currentId) {
                notify_user($pdo, $performedBy, 'Maintenance scheduled', "You are assigned $type maintenance on $scheduledDate.");
            }
            log_audit($pdo, $currentId, 'Maintenance scheduled', "$type for asset #$assetId on $scheduledDate");
            flash('success', 'Maintenance record created successfully.');
            redirect('maintenance.php');
        }
    } elseif ($action === 'update_status') {
        $recId  = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        $status = $_POST['status'] ?? '';
        if ($recId && in_array($status, $maintStatuses, true)) {
            $completedDate = $status === 'Completed' ? date('Y-m-d') : null;
            $pdo->prepare('UPDATE maintenance_records SET status = ?, completed_date = ? WHERE id = ?')
                ->execute([$status, $completedDate, $recId]);
            log_audit($pdo, $currentId, 'Maintenance status updated', "Record #$recId -> $status");
            flash('success', 'Maintenance status updated.');
            redirect('maintenance.php');
        }
    }
}

$records = $pdo->query("
    SELECT m.*, a.asset_id AS asset_code, a.name AS asset_name,
           CONCAT_WS(' ', u.first_name, u.last_name) AS staff_name
    FROM maintenance_records m
    INNER JOIN assets a ON a.id = m.asset_id
    LEFT JOIN users u ON u.id = m.performed_by
    ORDER BY m.scheduled_date DESC, m.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$assets = $pdo->query('SELECT id, asset_id, name FROM assets ORDER BY asset_id ASC')->fetchAll(PDO::FETCH_ASSOC);
$staff  = $pdo->query("
    SELECT u.id, CONCAT_WS(' ', u.first_name, u.last_name) AS name
    FROM users u
    INNER JOIN roles r ON r.id = u.role_id
    WHERE r.name IN ('admin', 'it_staff') AND u.is_active = 1
    ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Maintenance Management';
require __DIR__ . '/../includes/header.php';
?>

<div class="admin-page">
    <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="form-card">
        <div class="card-heading">
            <div>
                <span class="eyebrow">Schedule Maintenance</span>
                <h2>New Maintenance Record</h2>
                <p>Plan preventive or corrective maintenance and assign IT staff.</p>
            </div>
        </div>

        <form method="POST" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="create">

            <div class="form-row">
                <label>
                    Asset
                    <select name="asset_id" required>
                        <option value="">Select Asset</option>
                        <?php foreach ($assets as $a): ?>
                            <option value="<?= (int) $a['id'] ?>"><?= e($a['asset_id'] . ' - ' . $a['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    Maintenance Type
                    <select name="maintenance_type" required>
                        <?php foreach ($maintTypes as $t): ?>
                            <option value="<?= e($t) ?>"><?= e($t) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="form-row">
                <label>
                    Scheduled Date
                    <input type="date" name="scheduled_date" required value="<?= e(date('Y-m-d')) ?>">
                </label>
                <label>
                    Assigned IT Staff
                    <select name="performed_by">
                        <option value="">Unassigned</option>
                        <?php foreach ($staff as $s): ?>
                            <option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="form-row">
                <label>
                    Estimated Cost
                    <input type="number" step="0.01" min="0" name="cost" placeholder="0.00">
                </label>
                <label>
                    Status
                    <select name="status">
                        <?php foreach ($maintStatuses as $st): ?>
                            <option value="<?= e($st) ?>"><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <label>
                Description / Scope
                <textarea name="description" rows="3" placeholder="Describe maintenance tasks or notes..."></textarea>
            </label>

            <div class="form-actions">
                <button type="submit" class="btn primary">Schedule Maintenance</button>
            </div>
        </form>
    </section>

    <section class="table-card">
        <div class="card-heading">
            <div>
                <span class="eyebrow">Maintenance Log</span>
                <h2>All Maintenance Records</h2>
                <p><?= count($records) ?> record(s)</p>
            </div>
        </div>

        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Asset</th>
                        <th>Type</th>
                        <th>Assigned Staff</th>
                        <th>Scheduled</th>
                        <th>Completed</th>
                        <th>Status</th>
                        <th>Update</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$records): ?>
                    <tr><td colspan="7" class="empty">No maintenance records found.</td></tr>
                <?php endif; ?>
                <?php foreach ($records as $r): ?>
                    <tr>
                        <td>
                            <strong class="ticket-no"><?= e($r['asset_code']) ?></strong>
                            <small class="table-sub"><?= e($r['asset_name']) ?></small>
                        </td>
                        <td>
                            <strong><?= e($r['maintenance_type']) ?></strong>
                            <?php if (!empty($r['description'])): ?>
                                <small class="table-sub"><?= e($r['description']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?= e(trim($r['staff_name'] ?? '') ?: 'Unassigned') ?></td>
                        <td><?= e(fmt_dt($r['scheduled_date'], 'M j, Y')) ?></td>
                        <td><?= e($r['completed_date'] ? fmt_dt($r['completed_date'], 'M j, Y') : '—') ?></td>
                        <td>
                            <span class="status <?= e(strtolower($r['status']) === 'completed' ? 'resolved' : (strtolower($r['status']) === 'overdue' ? 'pending' : 'in-progress')) ?>">
                                <?= e($r['status']) ?>
                            </span>
                        </td>
                        <td>
                            <form method="POST" class="inline-status-form">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="update_status">
                                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                <select name="status" onchange="this.form.submit()">
                                    <?php foreach ($maintStatuses as $st): ?>
                                        <option value="<?= e($st) ?>" <?= $r['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
