<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/admin_helpers.php';

require_admin();

$pdo       = db();
$user      = current_user();
$currentId = (int) $user['id'];
$error     = '';

$assetStatuses = ['Available', 'Assigned', 'Under Repair', 'Retired', 'Disposed'];
$healthScores  = ['Excellent', 'Warning', 'Critical'];
$assetCats     = ['Laptop', 'Desktop', 'Monitor', 'Printer', 'Networking', 'Server', 'Peripheral', 'Software License', 'Other'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $id             = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        $assetCode      = strtoupper(trim($_POST['asset_id'] ?? ''));
        $name           = trim($_POST['name'] ?? '');
        $category       = trim($_POST['category'] ?? '');
        $serialNumber   = trim($_POST['serial_number'] ?? '');
        $brand          = trim($_POST['brand'] ?? '');
        $model          = trim($_POST['model'] ?? '');
        $purchaseDate   = trim($_POST['purchase_date'] ?? '') ?: null;
        $purchaseCost   = trim($_POST['purchase_cost'] ?? '') !== '' ? (float) $_POST['purchase_cost'] : null;
        $warrantyExpiry = trim($_POST['warranty_expiry'] ?? '') ?: null;
        $assignedTo     = trim($_POST['assigned_to'] ?? '') !== '' ? filter_var($_POST['assigned_to'], FILTER_VALIDATE_INT) : null;
        $status         = $_POST['status'] ?? 'Available';
        $healthScore    = $_POST['health_score'] ?? 'Excellent';

        if ($assetCode === '' || $name === '' || !in_array($status, $assetStatuses, true) || !in_array($healthScore, $healthScores, true)) {
            $error = 'Please complete Asset ID, Asset Name, Status, and Health Score.';
        } else {
            try {
                if ($action === 'create') {
                    $dup = $pdo->prepare('SELECT id FROM assets WHERE asset_id = ? LIMIT 1');
                    $dup->execute([$assetCode]);
                    if ($dup->fetchColumn()) {
                        $error = 'Asset ID already exists.';
                    } else {
                        $stmt = $pdo->prepare('
                            INSERT INTO assets (asset_id, name, category, serial_number, brand, model, purchase_date, purchase_cost, warranty_expiry, assigned_to, status, health_score)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ');
                        $stmt->execute([$assetCode, $name, $category, $serialNumber, $brand, $model, $purchaseDate, $purchaseCost, $warrantyExpiry, $assignedTo, $status, $healthScore]);
                        log_audit($pdo, $currentId, 'Asset created', $assetCode . ' - ' . $name);
                        flash('success', 'Asset added successfully.');
                        redirect('assets.php');
                    }
                } else {
                    $dup = $pdo->prepare('SELECT id FROM assets WHERE asset_id = ? AND id != ? LIMIT 1');
                    $dup->execute([$assetCode, $id]);
                    if (!$id || $dup->fetchColumn()) {
                        $error = 'Invalid asset or duplicate Asset ID.';
                    } else {
                        $stmt = $pdo->prepare('
                            UPDATE assets
                            SET asset_id = ?, name = ?, category = ?, serial_number = ?, brand = ?, model = ?,
                                purchase_date = ?, purchase_cost = ?, warranty_expiry = ?, assigned_to = ?, status = ?, health_score = ?
                            WHERE id = ?
                        ');
                        $stmt->execute([$assetCode, $name, $category, $serialNumber, $brand, $model, $purchaseDate, $purchaseCost, $warrantyExpiry, $assignedTo, $status, $healthScore, $id]);
                        log_audit($pdo, $currentId, 'Asset updated', $assetCode . ' - ' . $name);
                        flash('success', 'Asset updated successfully.');
                        redirect('assets.php');
                    }
                }
            } catch (Throwable $e) {
                error_log($e->getMessage());
                $error = 'Unable to save asset record.';
            }
        }
    }
}

$editingAsset = null;
if ($editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT)) {
    $st = $pdo->prepare('SELECT * FROM assets WHERE id = ? LIMIT 1');
    $st->execute([$editId]);
    $editingAsset = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

$filterStatus = (string) ($_GET['status'] ?? '');
$filterHealth = (string) ($_GET['health'] ?? '');
$search       = trim((string) ($_GET['q'] ?? ''));

$where = [];
$params = [];
if ($search !== '') {
    $like = '%' . addcslashes($search, '%_\\') . '%';
    $where[] = '(a.asset_id LIKE ? OR a.name LIKE ? OR a.serial_number LIKE ? OR a.brand LIKE ? OR a.model LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}
if (in_array($filterStatus, $assetStatuses, true)) {
    $where[] = 'a.status = ?';
    $params[] = $filterStatus;
} else {
    $filterStatus = '';
}
if (in_array($filterHealth, $healthScores, true)) {
    $where[] = 'a.health_score = ?';
    $params[] = $filterHealth;
} else {
    $filterHealth = '';
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT a.*, CONCAT_WS(' ', u.first_name, u.last_name) AS assigned_user
    FROM assets a
    LEFT JOIN users u ON u.id = a.assigned_to
    $whereSql
    ORDER BY a.created_at DESC, a.id DESC
");
$stmt->execute($params);
$assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

$allUsers = $pdo->query("SELECT id, CONCAT_WS(' ', first_name, last_name) AS name FROM users WHERE is_active = 1 ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

$stats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'Available') AS available,
        SUM(status = 'Assigned') AS assigned,
        SUM(status = 'Under Repair' OR health_score = 'Critical') AS attention
    FROM assets
")->fetch(PDO::FETCH_ASSOC) ?: [];

$pageTitle = 'Asset Management';
require __DIR__ . '/../includes/header.php';
?>

<div class="admin-page">
    <?php if ($error): ?>
        <div class="alert error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="admin-stats-grid admin-user-stats">
        <div class="admin-stat-card">
            <div class="admin-stat-top"><span>Total Assets</span><span class="admin-stat-icon">▣</span></div>
            <h3><?= number_format((int) ($stats['total'] ?? 0)) ?></h3>
            <p>Registered IT inventory</p>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-top"><span>Available</span><span class="admin-stat-icon">✓</span></div>
            <h3><?= number_format((int) ($stats['available'] ?? 0)) ?></h3>
            <p>Ready for assignment</p>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-top"><span>Assigned</span><span class="admin-stat-icon">♙</span></div>
            <h3><?= number_format((int) ($stats['assigned'] ?? 0)) ?></h3>
            <p>Currently deployed</p>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-top"><span>Needs Attention</span><span class="admin-stat-icon">!</span></div>
            <h3><?= number_format((int) ($stats['attention'] ?? 0)) ?></h3>
            <p>Under repair or critical</p>
        </div>
    </div>

    <section class="form-card" id="asset-form">
        <div class="card-heading">
            <div>
                <span class="eyebrow"><?= $editingAsset ? 'Update Asset' : 'New Asset' ?></span>
                <h2><?= $editingAsset ? 'Edit Asset: ' . e($editingAsset['asset_id']) : 'Register IT Asset' ?></h2>
                <p>Track hardware, serial numbers, warranties, and user assignments.</p>
            </div>
        </div>

        <form method="POST" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="<?= $editingAsset ? 'update' : 'create' ?>">
            <?php if ($editingAsset): ?>
                <input type="hidden" name="id" value="<?= (int) $editingAsset['id'] ?>">
            <?php endif; ?>

            <div class="form-row">
                <label>
                    Asset ID
                    <input type="text" name="asset_id" required maxlength="20" placeholder="e.g. AST-001"
                           value="<?= e($editingAsset['asset_id'] ?? '') ?>">
                </label>
                <label>
                    Asset Name
                    <input type="text" name="name" required maxlength="100" placeholder="e.g. Dell Latitude 5430"
                           value="<?= e($editingAsset['name'] ?? '') ?>">
                </label>
            </div>

            <div class="form-row">
                <label>
                    Category
                    <select name="category">
                        <option value="">Select Category</option>
                        <?php foreach ($assetCats as $c): ?>
                            <option value="<?= e($c) ?>" <?= ($editingAsset['category'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    Serial Number
                    <input type="text" name="serial_number" maxlength="100" value="<?= e($editingAsset['serial_number'] ?? '') ?>" placeholder="Serial no.">
                </label>
            </div>

            <div class="form-row">
                <label>
                    Brand
                    <input type="text" name="brand" maxlength="50" value="<?= e($editingAsset['brand'] ?? '') ?>" placeholder="e.g. Dell, HP, Cisco">
                </label>
                <label>
                    Model
                    <input type="text" name="model" maxlength="50" value="<?= e($editingAsset['model'] ?? '') ?>" placeholder="Model number">
                </label>
            </div>

            <div class="form-row">
                <label>
                    Purchase Date
                    <input type="date" name="purchase_date" value="<?= e($editingAsset['purchase_date'] ?? '') ?>">
                </label>
                <label>
                    Warranty Expiry
                    <input type="date" name="warranty_expiry" value="<?= e($editingAsset['warranty_expiry'] ?? '') ?>">
                </label>
            </div>

            <div class="form-row">
                <label>
                    Purchase Cost
                    <input type="number" step="0.01" min="0" name="purchase_cost" value="<?= e((string) ($editingAsset['purchase_cost'] ?? '')) ?>" placeholder="0.00">
                </label>
                <label>
                    Assigned User
                    <select name="assigned_to">
                        <option value="">Unassigned</option>
                        <?php foreach ($allUsers as $u): ?>
                            <option value="<?= (int) $u['id'] ?>" <?= (string) ($editingAsset['assigned_to'] ?? '') === (string) $u['id'] ? 'selected' : '' ?>>
                                <?= e($u['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="form-row">
                <label>
                    Status
                    <select name="status" required>
                        <?php foreach ($assetStatuses as $s): ?>
                            <option value="<?= e($s) ?>" <?= ($editingAsset['status'] ?? 'Available') === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    Health Score
                    <select name="health_score" required>
                        <?php foreach ($healthScores as $h): ?>
                            <option value="<?= e($h) ?>" <?= ($editingAsset['health_score'] ?? 'Excellent') === $h ? 'selected' : '' ?>><?= e($h) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn primary"><?= $editingAsset ? 'Save Changes' : 'Register Asset' ?></button>
                <?php if ($editingAsset): ?>
                    <a href="assets.php" class="btn secondary">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <section class="table-card">
        <div class="card-heading">
            <div>
                <span class="eyebrow">Inventory</span>
                <h2>IT Assets Directory</h2>
                <p><?= count($assets) ?> asset(s) found</p>
            </div>
        </div>

        <form method="GET" class="filter-bar">
            <label>
                Search
                <input type="search" name="q" value="<?= e($search) ?>" placeholder="Asset ID, name, serial, brand...">
            </label>
            <label>
                Status
                <select name="status">
                    <option value="">All Statuses</option>
                    <?php foreach ($assetStatuses as $s): ?>
                        <option value="<?= e($s) ?>" <?= $filterStatus === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                Health
                <select name="health">
                    <option value="">All Health</option>
                    <?php foreach ($healthScores as $h): ?>
                        <option value="<?= e($h) ?>" <?= $filterHealth === $h ? 'selected' : '' ?>><?= e($h) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="filter-actions">
                <button type="submit" class="btn primary">Filter</button>
                <?php if ($search !== '' || $filterStatus !== '' || $filterHealth !== ''): ?>
                    <a href="assets.php" class="btn secondary">Reset</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Asset ID</th>
                        <th>Name / Model</th>
                        <th>Category</th>
                        <th>Assigned To</th>
                        <th>Status</th>
                        <th>Health</th>
                        <th>Warranty</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$assets): ?>
                    <tr><td colspan="8" class="empty">No asset records found.</td></tr>
                <?php endif; ?>
                <?php foreach ($assets as $a): ?>
                    <tr>
                        <td class="ticket-no"><?= e($a['asset_id']) ?></td>
                        <td>
                            <strong><?= e($a['name']) ?></strong>
                            <small class="table-sub"><?= e(trim(($a['brand'] ?? '') . ' ' . ($a['model'] ?? '')) ?: ($a['serial_number'] ?: '—')) ?></small>
                        </td>
                        <td><?= e($a['category'] ?: '—') ?></td>
                        <td><?= e(trim($a['assigned_user'] ?? '') ?: 'Unassigned') ?></td>
                        <td><span class="admin-role-badge"><?= e($a['status']) ?></span></td>
                        <td><?= badge('priority', $a['health_score'] === 'Critical' ? 'Critical' : ($a['health_score'] === 'Warning' ? 'Medium' : 'Low')) ?></td>
                        <td><?= e($a['warranty_expiry'] ? fmt_dt($a['warranty_expiry'], 'M j, Y') : '—') ?></td>
                        <td><a href="assets.php?edit=<?= (int) $a['id'] ?>#asset-form" class="admin-edit-link">Edit</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
