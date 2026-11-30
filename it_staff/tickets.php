
<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/ticket_configuration.php';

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

$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
$queue = is_string($_GET['queue'] ?? null) ? $_GET['queue'] : '';
$sort = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : '';
$queueOptions = ['unassigned' => 'Unassigned', 'mine' => 'Assigned to Me', 'high' => 'High Priority'];
$sortOptions = ['priority' => 'Priority', 'newest' => 'Newest', 'oldest' => 'Oldest'];

$where = ["(t.assigned_to = ? OR (t.assigned_to IS NULL AND t.status NOT IN ('Resolved', 'Closed')))"];
$params = [$userId];
if ($queue === 'unassigned') {
    $where[] = 't.assigned_to IS NULL';
} elseif ($queue === 'mine') {
    $where[] = 't.assigned_to IS NOT NULL';
} elseif ($queue === 'high') {
    $where[] = "t.priority IN ('High', 'Critical')";
}
if (in_array($status, ticket_statuses(), true)) {
    $where[] = 't.status = ?';
    $params[] = $status;
}
if ($search !== '') {
    $term = '%' . $search . '%';
    $where[] = '(t.ticket_number LIKE ? OR t.title LIKE ? OR t.category LIKE ?)';
    array_push($params, $term, $term, $term);
}
$condition = implode(' AND ', $where);
$count = $pdo->prepare("SELECT COUNT(*) FROM tickets t WHERE $condition");
$count->execute($params);
$perPage = 20;
$totalPages = max(1, (int) ceil((int) $count->fetchColumn() / $perPage));
$page = max(1, min($totalPages, filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1));
$offset = ($page - 1) * $perPage;
$order = match ($sort) {
    'newest' => 't.created_at DESC, t.id DESC',
    'oldest' => 't.created_at ASC, t.id ASC',
    default => "FIELD(t.priority, 'Critical', 'High', 'Medium', 'Low'), t.created_at DESC, t.id DESC",
};
$pageUrl = static fn(int $number): string => '?' . http_build_query([
    'q' => $search, 'status' => $status, 'queue' => $queue, 'sort' => $sort, 'page' => $number,
]);
$slaJoin = ticket_configuration_enabled() ? 'LEFT JOIN ticket_sla_targets sla ON sla.ticket_id = t.id' : '';
$responseDue = $slaJoin ? "CASE WHEN t.status NOT IN ('Resolved', 'Closed')
    AND NOT EXISTS (SELECT 1 FROM ticket_comments c WHERE c.ticket_id = t.id AND c.user_id <> t.requester_id)
    THEN sla.response_due_at END" : 'NULL';
$resolutionDue = $slaJoin ? "CASE WHEN t.status NOT IN ('Resolved', 'Closed')
    AND NOT EXISTS (SELECT 1 FROM ticket_history h WHERE h.ticket_id = t.id AND h.field_changed = 'status'
        AND h.new_value IN ('Resolved', 'Closed'))
    THEN COALESCE(sla.resolution_due_at, t.sla_deadline) END"
    : "CASE WHEN t.status NOT IN ('Resolved', 'Closed') THEN t.sla_deadline END";
$stmt = $pdo->prepare("
    SELECT t.*, CONCAT_WS(' ', u.first_name, u.last_name) AS requester,
           CONCAT_WS(' ', a.first_name, a.last_name) AS assignee,
           TIMESTAMPDIFF(SECOND, NOW(), ($responseDue)) AS response_seconds,
           TIMESTAMPDIFF(SECOND, NOW(), ($resolutionDue)) AS resolution_seconds
    FROM tickets t
    LEFT JOIN users u ON u.id = t.requester_id
    LEFT JOIN users a ON a.id = t.assigned_to
    $slaJoin
    WHERE $condition ORDER BY $order LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$tickets = $stmt->fetchAll();

// Ticket statistics.
$countStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(status NOT IN ('Resolved', 'Closed')) AS active,
        SUM(status IN ('Resolved', 'Closed')) AS resolved,
        SUM(priority = 'Critical' AND status NOT IN ('Resolved', 'Closed')) AS critical
    FROM tickets
    WHERE assigned_to = ?
");

$countStmt->execute([$userId]);
$stats = $countStmt->fetch();

$unassigned = (int)$pdo->query("
    SELECT COUNT(*)
    FROM tickets
    WHERE assigned_to IS NULL
      AND status NOT IN ('Resolved', 'Closed')
")->fetchColumn();

$pageTitle = 'Ticket Management';

require __DIR__ . '/../includes/header.php';
?>

<div class="staff-page">

    <div class="welcome-row">
        <div>
            <h2>Support Tickets</h2>
            <p class="muted">
                Manage your assigned tickets and review requests awaiting assignment.
            </p>
        </div>
    </div>

    <div class="staff-stats-grid" style="margin-bottom:20px;">

        <div class="staff-stat-card">
            <div class="staff-stat-top">
                <span>My Assigned</span>
                <span class="staff-stat-icon" aria-hidden="true">▤</span>
            </div>
            <h3><?= (int)($stats['total'] ?? 0) ?></h3>
            <p>Tickets assigned to you</p>
        </div>

        <div class="staff-stat-card">
            <div class="staff-stat-top">
                <span>Active</span>
                <span class="staff-stat-icon" aria-hidden="true">◷</span>
            </div>
            <h3><?= (int)($stats['active'] ?? 0) ?></h3>
            <p>Assigned and in progress</p>
        </div>

        <div class="staff-stat-card">
            <div class="staff-stat-top">
                <span>Resolved / Closed</span>
                <span class="staff-stat-icon" aria-hidden="true">✓</span>
            </div>
            <h3><?= (int)($stats['resolved'] ?? 0) ?></h3>
            <p>Completed tickets</p>
        </div>

        <div class="staff-stat-card">
            <div class="staff-stat-top">
                <span>Critical</span>
                <span class="staff-stat-icon" aria-hidden="true">!</span>
            </div>
            <h3><?= (int)($stats['critical'] ?? 0) ?></h3>
            <p>Urgent assigned issues</p>
        </div>

    </div>

    <?php if ($unassigned > 0): ?>
        <div class="staff-system-overview" style="margin-bottom:24px;">
            <div class="staff-system-item">
                <div class="staff-system-icon" aria-hidden="true">?</div>
                <div>
                    <h3><?= $unassigned ?></h3>
                    <p>Unassigned Active Ticket(s) in Queue</p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="section-heading">
        <div>
            <h2>Available Tickets</h2>
            <p class="muted">
                Tickets assigned to you and active tickets that have not yet been assigned.
            </p>
        </div>
    </div>

    <section class="form-card">
        <form method="get" class="filter-bar">
            <label>Search<input type="search" name="q" value="<?= e($search) ?>"></label>
            <label>Queue<select name="queue">
                <option value="">All Queues</option>
                <?php foreach ($queueOptions as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $queue === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Status<select name="status">
                <option value="">All Statuses</option>
                <?php foreach (ticket_statuses() as $option): ?>
                    <option value="<?= e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Sort<select name="sort">
                <?php foreach ($sortOptions as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $sort === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select></label>
            <button class="btn primary">Filter Tickets</button>
        </form>
    </section>
    <div class="table-card">
        <div class="table-scroll">

            <table>
                <thead>
                    <tr>
                        <th>Ticket No.</th>
                        <th>Subject</th>
                        <th>Requester</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>Assigned To</th>
                        <th>Date Submitted</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$tickets): ?>
                    <tr>
                        <td colspan="8" class="empty">
                            No assigned or unassigned tickets available.
                        </td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($tickets as $ticket): ?>
                    <tr>

                        <td class="ticket-no">
                            <?= e($ticket['ticket_number']) ?>
                        </td>

                        <td>
                            <strong><?= e($ticket['title']) ?></strong>
                            <?php if (!empty($ticket['category'])): ?>
                                <small class="table-sub">
                                    <?= e($ticket['category']) ?>
                                </small>
                            <?php endif; ?>
                        </td>

                        <td>
                            <?= e($ticket['requester'] ?? 'Unknown') ?>
                        </td>

                        <td>
                            <span class="priority <?= e(strtolower($ticket['priority'])) ?>">
                                <?= e($ticket['priority']) ?>
                            </span>
                        </td>

                        <td>
                            <span class="status <?= e(strtolower(str_replace([' ', '_'], '-', $ticket['status']))) ?>">
                                <?= e($ticket['status']) ?>
                            </span>
                            <?php foreach (['Response' => 'response_seconds', 'Resolution' => 'resolution_seconds'] as $label => $field): ?>
                                <?php if ($ticket[$field] !== null): ?>
                                    <?php $seconds = (int) $ticket[$field]; ?>
                                    <small class="table-sub" data-sla-seconds="<?= $seconds ?>" data-sla-label="<?= e($label) ?>">
                                        <?= e($label) ?> <?= $seconds <= 0 ? 'overdue' : 'due in ' . (int) ceil($seconds / 60) . ' min' ?>
                                    </small>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </td>

                        <td>
                            <?= e($ticket['assignee'] ?: 'Unassigned') ?>
                        </td>

                        <td>
                            <?= e(date('M j, Y', strtotime($ticket['created_at']))) ?>
                        </td>

                        <td>
                            <a
                                class="text-link"
                                href="ticket_view.php?id=<?= (int)$ticket['id'] ?>"
                            >
                                Open →
                            </a>
                        </td>

                    </tr>
                <?php endforeach; ?>

                </tbody>
            </table>
            <?php require __DIR__ . '/../includes/ticket_pagination.php'; ?>

        </div>
    </div>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
