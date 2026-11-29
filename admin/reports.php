<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/admin_helpers.php';

require_admin();

$pdo = db();

$startDate = trim((string) ($_GET['start'] ?? date('Y-m-01')));
$endDate   = trim((string) ($_GET['end'] ?? date('Y-m-d')));
$category  = trim((string) ($_GET['category'] ?? ''));
$status    = trim((string) ($_GET['status'] ?? ''));

$where  = [];
$params = [];

if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
    $where[]  = 'DATE(t.created_at) >= ?';
    $params[] = $startDate;
} else {
    $startDate = '';
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
    $where[]  = 'DATE(t.created_at) <= ?';
    $params[] = $endDate;
} else {
    $endDate = '';
}
if ($category !== '') {
    $where[]  = 't.category = ?';
    $params[] = $category;
}
if (in_array($status, ticket_statuses(), true)) {
    $where[]  = 't.status = ?';
    $params[] = $status;
} else {
    $status = '';
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

/* CSV Export */
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $expStmt = $pdo->prepare("
        SELECT t.ticket_number, t.title, t.category, t.priority, t.status,
               CONCAT_WS(' ', u.first_name, u.last_name) AS requester,
               CONCAT_WS(' ', a.first_name, a.last_name) AS assignee,
               t.created_at, t.updated_at
        FROM tickets t
        LEFT JOIN users u ON u.id = t.requester_id
        LEFT JOIN users a ON a.id = t.assigned_to
        $whereSql
        ORDER BY t.created_at DESC
    ");
    $expStmt->execute($params);
    $rows = $expStmt->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="helpdesk_report_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Ticket Number', 'Title', 'Category', 'Priority', 'Status', 'Requester', 'Assignee', 'Created At', 'Updated At']);
    foreach ($rows as $r) {
        fputcsv($out, $r);
    }
    fclose($out);
    exit;
}

/* Summary KPIs */
$kpiStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(t.status IN ('Resolved', 'Closed')) AS resolved,
        SUM(t.status NOT IN ('Resolved', 'Closed')) AS open_tickets,
        SUM(t.sla_deadline IS NOT NULL AND t.sla_deadline < NOW() AND t.status NOT IN ('Resolved', 'Closed')) AS overdue,
        ROUND(AVG(CASE WHEN t.status IN ('Resolved', 'Closed') THEN TIMESTAMPDIFF(HOUR, t.created_at, t.updated_at) END), 1) AS avg_hours
    FROM tickets t
    $whereSql
");
$kpiStmt->execute($params);
$kpi = $kpiStmt->fetch(PDO::FETCH_ASSOC) ?: [];

/* By Category */
$catStmt = $pdo->prepare("SELECT COALESCE(NULLIF(t.category, ''), 'Other') AS label, COUNT(*) AS total FROM tickets t $whereSql GROUP BY label ORDER BY total DESC");
$catStmt->execute($params);
$byCategory = $catStmt->fetchAll(PDO::FETCH_ASSOC);

/* By Priority */
$priStmt = $pdo->prepare("SELECT t.priority AS label, COUNT(*) AS total FROM tickets t $whereSql GROUP BY t.priority ORDER BY FIELD(t.priority, 'Critical', 'High', 'Medium', 'Low')");
$priStmt->execute($params);
$byPriority = $priStmt->fetchAll(PDO::FETCH_ASSOC);

/* By Status */
$stStmt = $pdo->prepare("SELECT t.status AS label, COUNT(*) AS total FROM tickets t $whereSql GROUP BY t.status ORDER BY total DESC");
$stStmt->execute($params);
$byStatus = $stStmt->fetchAll(PDO::FETCH_ASSOC);

/* IT Staff Workload */
$staffStmt = $pdo->prepare("
    SELECT CONCAT_WS(' ', u.first_name, u.last_name) AS staff_name,
           COUNT(t.id) AS total_assigned,
           SUM(t.status IN ('Resolved', 'Closed')) AS resolved_count,
           SUM(t.status NOT IN ('Resolved', 'Closed')) AS active_count
    FROM users u
    INNER JOIN roles r ON r.id = u.role_id
    LEFT JOIN tickets t ON t.assigned_to = u.id" . ($where ? ' AND ' . implode(' AND ', $where) : '') . "
    WHERE r.name = 'it_staff' AND u.is_active = 1
    GROUP BY u.id, staff_name
    ORDER BY total_assigned DESC
");
$staffStmt->execute($params);
$staffWorkload = $staffStmt->fetchAll(PDO::FETCH_ASSOC);

/* Monthly Trend (last 6 months) */
$monthly = $pdo->query("
    SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, DATE_FORMAT(created_at, '%b %Y') AS label, COUNT(*) AS total
    FROM tickets
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY ym, label
    ORDER BY ym ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* Satisfaction Ratings */
$ratingStats = $pdo->query("
    SELECT COUNT(*) AS total_ratings, ROUND(AVG(rating), 2) AS avg_rating
    FROM satisfaction_ratings
")->fetch(PDO::FETCH_ASSOC) ?: [];

$pageTitle = 'Reports & Analytics';
require __DIR__ . '/../includes/header.php';

$maxCat = max(1, ...array_map(static fn($r) => (int) $r['total'], $byCategory ?: [['total' => 1]]));
$maxMon = max(1, ...array_map(static fn($r) => (int) $r['total'], $monthly ?: [['total' => 1]]));
$exportQuery = http_build_query(array_filter(['start' => $startDate, 'end' => $endDate, 'category' => $category, 'status' => $status, 'export' => 'csv']));
?>

<div class="admin-page">
    <section class="form-card">
        <div class="card-heading">
            <div>
                <span class="eyebrow">Analytics</span>
                <h2>Filter Reports</h2>
                <p>Generate real-time reports from your help desk database.</p>
            </div>
            <a href="reports.php?<?= e($exportQuery) ?>" class="btn secondary">Export CSV</a>
        </div>

        <form method="GET" class="filter-bar">
            <label>
                Start Date
                <input type="date" name="start" value="<?= e($startDate) ?>">
            </label>
            <label>
                End Date
                <input type="date" name="end" value="<?= e($endDate) ?>">
            </label>
            <label>
                Category
                <select name="category">
                    <option value="">All Categories</option>
                    <?php foreach (ticket_categories() as $c): ?>
                        <option value="<?= e($c) ?>" <?= $category === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                Status
                <select name="status">
                    <option value="">All Statuses</option>
                    <?php foreach (ticket_statuses() as $s): ?>
                        <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="filter-actions">
                <button type="submit" class="btn primary">Apply</button>
                <a href="reports.php" class="btn secondary">Reset</a>
            </div>
        </form>
    </section>

    <div class="admin-stats-grid admin-user-stats">
        <div class="admin-stat-card">
            <div class="admin-stat-top"><span>Tickets Received</span><span class="admin-stat-icon">▤</span></div>
            <h3><?= number_format((int) ($kpi['total'] ?? 0)) ?></h3>
            <p>Matching filter criteria</p>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-top"><span>Resolved / Closed</span><span class="admin-stat-icon">✓</span></div>
            <h3><?= number_format((int) ($kpi['resolved'] ?? 0)) ?></h3>
            <p>Avg resolution: <?= e((string) ($kpi['avg_hours'] ?? '0')) ?> hrs</p>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-top"><span>Open / Pending</span><span class="admin-stat-icon">◷</span></div>
            <h3><?= number_format((int) ($kpi['open_tickets'] ?? 0)) ?></h3>
            <p>Overdue: <?= number_format((int) ($kpi['overdue'] ?? 0)) ?></p>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-top"><span>User Satisfaction</span><span class="admin-stat-icon">★</span></div>
            <h3><?= e((string) ($ratingStats['avg_rating'] ?? '0.0')) ?> / 5</h3>
            <p><?= number_format((int) ($ratingStats['total_ratings'] ?? 0)) ?> rating(s) submitted</p>
        </div>
    </div>

    <div class="reports-grid">
        <section class="form-card">
            <div class="card-heading">
                <div>
                    <span class="eyebrow">Breakdown</span>
                    <h2>Tickets by Category</h2>
                </div>
            </div>
            <?php if (!$byCategory): ?>
                <p class="empty">No data for the selected period.</p>
            <?php else: ?>
                <div class="bar-chart-list">
                    <?php foreach ($byCategory as $row): ?>
                        <?php $pct = round(((int) $row['total'] / $maxCat) * 100); ?>
                        <div class="bar-chart-item">
                            <div class="bar-chart-meta">
                                <span><?= e($row['label']) ?></span>
                                <strong><?= number_format((int) $row['total']) ?></strong>
                            </div>
                            <div class="bar-chart-track">
                                <div class="bar-chart-fill" style="width: <?= $pct ?>%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="form-card">
            <div class="card-heading">
                <div>
                    <span class="eyebrow">6-Month Trend</span>
                    <h2>Monthly Ticket Volume</h2>
                </div>
            </div>
            <?php if (!$monthly): ?>
                <p class="empty">No monthly ticket data available.</p>
            <?php else: ?>
                <div class="bar-chart-list">
                    <?php foreach ($monthly as $row): ?>
                        <?php $pct = round(((int) $row['total'] / $maxMon) * 100); ?>
                        <div class="bar-chart-item">
                            <div class="bar-chart-meta">
                                <span><?= e($row['label']) ?></span>
                                <strong><?= number_format((int) $row['total']) ?></strong>
                            </div>
                            <div class="bar-chart-track">
                                <div class="bar-chart-fill navy" style="width: <?= $pct ?>%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <div class="reports-grid">
        <section class="table-card">
            <div class="card-heading">
                <div>
                    <span class="eyebrow">Distribution</span>
                    <h2>By Priority &amp; Status</h2>
                </div>
            </div>
            <div class="table-scroll">
                <table>
                    <thead><tr><th>Priority</th><th>Count</th></tr></thead>
                    <tbody>
                    <?php foreach ($byPriority as $p): ?>
                        <tr><td><?= badge('priority', $p['label']) ?></td><td><strong><?= number_format((int) $p['total']) ?></strong></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="table-scroll" style="margin-top:16px;">
                <table>
                    <thead><tr><th>Status</th><th>Count</th></tr></thead>
                    <tbody>
                    <?php foreach ($byStatus as $s): ?>
                        <tr><td><?= badge('status', $s['label']) ?></td><td><strong><?= number_format((int) $s['total']) ?></strong></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="table-card">
            <div class="card-heading">
                <div>
                    <span class="eyebrow">Team Performance</span>
                    <h2>IT Staff Workload</h2>
                </div>
            </div>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>Staff Member</th>
                            <th>Assigned</th>
                            <th>Active</th>
                            <th>Resolved</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$staffWorkload): ?>
                        <tr><td colspan="4" class="empty">No active IT staff accounts.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($staffWorkload as $sw): ?>
                        <tr>
                            <td><strong><?= e($sw['staff_name']) ?></strong></td>
                            <td><?= number_format((int) $sw['total_assigned']) ?></td>
                            <td><?= number_format((int) $sw['active_count']) ?></td>
                            <td><?= number_format((int) $sw['resolved_count']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
