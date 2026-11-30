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
$error  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'add_repair') {
        $assetId    = filter_var($_POST['asset_id'] ?? 0, FILTER_VALIDATE_INT);
        $ticketId   = trim($_POST['ticket_id'] ?? '') !== '' ? filter_var($_POST['ticket_id'], FILTER_VALIDATE_INT) : null;
        $issue      = trim($_POST['issue_description'] ?? '');
        $resolution = trim($_POST['resolution'] ?? '');
        $cost       = trim($_POST['repair_cost'] ?? '') !== '' ? (float) $_POST['repair_cost'] : null;

        if (!$assetId || $issue === '') {
            $error = 'Please select an asset and describe the issue.';
        } else {
            $pdo->prepare('
                INSERT INTO repair_history (asset_id, ticket_id, issue_description, resolution, repair_cost, repaired_by, repair_date)
                VALUES (?, ?, ?, ?, ?, ?, CURDATE())
            ')->execute([$assetId, $ticketId, $issue, $resolution, $cost, $userId]);
            log_audit($pdo, $userId, 'Repair logged', 'Asset #' . $assetId);
            flash('success', 'Repair record added.');
            redirect('assets.php');
        }
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
$where  = '';
$params = [];
if ($search !== '') {
    $like = '%' . addcslashes($search, '%_\\') . '%';
    $where = 'WHERE (a.asset_id LIKE ? OR a.name LIKE ? OR a.serial_number LIKE ?)';
    $params = [$like, $like, $like];
}

$stmt = $pdo->prepare("
    SELECT a.*, CONCAT_WS(' ', u.first_name, u.last_name) AS assigned_user
    FROM assets a
    LEFT JOIN users u ON u.id = a.assigned_to
    $where
    ORDER BY a.asset_id ASC
");
$stmt->execute($params);
$assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

$repairs = $pdo->query("
    SELECT r.*, a.asset_id AS asset_code, a.name AS asset_name,
           t.ticket_number, CONCAT_WS(' ', u.first_name, u.last_name) AS tech_name
    FROM repair_history r
    INNER JOIN assets a ON a.id = r.asset_id
    LEFT JOIN tickets t ON t.id = r.ticket_id
    LEFT JOIN users u ON u.id = r.repaired_by
    ORDER BY r.repair_date DESC, r.id DESC
    LIMIT 30
")->fetchAll(PDO::FETCH_ASSOC);

$myTickets = $pdo->prepare('SELECT id, ticket_number, title FROM tickets WHERE assigned_to = ? ORDER BY created_at DESC LIMIT 50');
$myTickets->execute([$userId]);
$staffTickets = $myTickets->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Assets & Repairs';
require __DIR__ . '/../includes/header.php';
?>

<div class="staff-page">
    <div class="welcome-row">
        <div>
            <h2>IT Assets &amp; Repair History</h2>
            <p class="muted">Inspect hardware inventory and log technical repairs.</p>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="form-card">
        <div class="card-heading">
            <div>
                <span class="eyebrow">Log Repair</span>
                <h2>Record Hardware Repair</h2>
            </div>
        </div>
        <form method="POST" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="add_repair">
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
                    Related Ticket (Optional)
                    <select name="ticket_id">
                        <option value="">None</option>
                        <?php foreach ($staffTickets as $t): ?>
                            <option value="<?= (int) $t['id'] ?>"><?= e($t['ticket_number'] . ' — ' . $t['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="form-row">
                <label>
                    Issue Description
                    <input type="text" name="issue_description" required placeholder="Describe hardware/software issue">
                </label>
                <label>
                    Repair Cost (Optional)
                    <input type="number" step="0.01" min="0" name="repair_cost" placeholder="0.00">
                </label>
            </div>
            <label>
                Resolution / Action Taken
                <textarea name="resolution" rows="3" placeholder="Describe parts replaced or steps taken..."></textarea>
            </label>
            <div class="form-actions">
                <button type="submit" class="btn primary">Save Repair Record</button>
            </div>
        </form>
    </section>

    <section class="table-card">
        <div class="card-heading">
            <div>
                <span class="eyebrow">Inventory</span>
                <h2>Asset Directory</h2>
            </div>
        </div>
        <form method="GET" class="filter-bar">
            <label>
                Search Assets
                <input type="search" name="q" value="<?= e($search) ?>" placeholder="Asset ID, name, serial...">
            </label>
            <div class="filter-actions">
                <button type="submit" class="btn primary">Search</button>
                <?php if ($search !== ''): ?><a href="assets.php" class="btn secondary">Reset</a><?php endif; ?>
            </div>
        </form>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Asset ID</th>
                        <th>Name / Model</th>
                        <th>Category</th>
                        <th>Assigned User</th>
                        <th>Status</th>
                        <th>Health</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$assets): ?>
                    <tr><td colspan="6" class="empty">No assets found.</td></tr>
                <?php endif; ?>
                <?php foreach ($assets as $a): ?>
                    <tr>
                        <td class="ticket-no"><?= e($a['asset_id']) ?></td>
                        <td><strong><?= e($a['name']) ?></strong><small class="table-sub"><?= e(trim(($a['brand'] ?? '') . ' ' . ($a['model'] ?? '')) ?: '—') ?></small></td>
                        <td><?= e($a['category'] ?: '—') ?></td>
                        <td><?= e(trim($a['assigned_user'] ?? '') ?: 'Unassigned') ?></td>
                        <td><?= e($a['status']) ?></td>
                        <td><span class="priority <?= $a['health_score'] === 'Critical' ? 'critical' : ($a['health_score'] === 'Warning' ? 'medium' : 'low') ?>"><?= e($a['health_score']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="table-card">
        <div class="card-heading">
            <div>
                <span class="eyebrow">History</span>
                <h2>Recent Repair Records</h2>
            </div>
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Asset</th>
                        <th>Ticket</th>
                        <th>Issue &amp; Resolution</th>
                        <th>Technician</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$repairs): ?>
                    <tr><td colspan="5" class="empty">No repair history recorded yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($repairs as $r): ?>
                    <tr>
                        <td><strong class="ticket-no"><?= e($r['asset_code']) ?></strong><small class="table-sub"><?= e($r['asset_name']) ?></small></td>
                        <td><?= e($r['ticket_number'] ?: '—') ?></td>
                        <td><strong><?= e($r['issue_description']) ?></strong><small class="table-sub"><?= e($r['resolution'] ?: '—') ?></small></td>
                        <td><?= e(trim($r['tech_name'] ?? '') ?: '—') ?></td>
                        <td><?= e($r['repair_date'] ? date('M j, Y', strtotime($r['repair_date'])) : '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
