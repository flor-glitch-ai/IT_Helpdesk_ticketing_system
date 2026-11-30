
<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();

$pdo = db();
$user = current_user();

/* =========================================
   ACCESS CONTROL
========================================= */

$role = strtolower(str_replace(
    [' ', '-'],
    '_',
    trim($user['role'] ?? '')
));

if ($role !== 'user') {
    http_response_code(403);
    exit('Access denied.');
}

$userId = (int) $user['id'];

/* =========================================
   FILTER INPUTS
========================================= */

$search = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';
$statusFilter = strtolower(is_string($_GET['status'] ?? null) ? trim($_GET['status']) : '');
$priorityFilter = strtolower(is_string($_GET['priority'] ?? null) ? trim($_GET['priority']) : '');
$sort = $_GET['sort'] ?? 'newest';

$allowedStatuses = [
    'open',
    'pending',
    'reviewed',
    'assigned',
    'in_progress',
    'resolved',
    'closed'
];

$allowedPriorities = [
    'low',
    'medium',
    'high',
    'critical'
];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

if (!in_array($priorityFilter, $allowedPriorities, true)) {
    $priorityFilter = '';
}

if (!in_array($sort, ['newest', 'oldest'], true)) {
    $sort = 'newest';
}

/* =========================================
   TICKET STATISTICS
========================================= */

$statsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(
            CASE
                WHEN LOWER(TRIM(status)) IN ('resolved', 'closed')
                THEN 1
                ELSE 0
            END
        ) AS completed
    FROM tickets
    WHERE requester_id = ?
");

$statsStmt->execute([$userId]);

$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

$totalTickets = (int) ($stats['total'] ?? 0);
$completedTickets = (int) ($stats['completed'] ?? 0);
$activeTickets = $totalTickets - $completedTickets;

/* =========================================
   BUILD FILTER QUERY
========================================= */

$where = ['t.requester_id = ?'];
$params = [$userId];

if ($search !== '') {
    $where[] = "(
        t.ticket_number LIKE ?
        OR t.title LIKE ?
        OR t.category LIKE ?
    )";

    $keyword = '%' . $search . '%';

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

if ($statusFilter === 'open') {
    $where[] = "t.status IN ('Submitted', 'Reviewed', 'Assigned', 'In Progress')";
} elseif ($statusFilter === 'pending') {
    $where[] = "t.status = 'Pending User'";
} elseif ($statusFilter !== '') {
    $where[] = "
        LOWER(
            REPLACE(
                REPLACE(TRIM(t.status), ' ', '_'),
                '-',
                '_'
            )
        ) = ?
    ";

    $params[] = $statusFilter;
}

if ($priorityFilter !== '') {
    $where[] = "LOWER(TRIM(t.priority)) = ?";
    $params[] = $priorityFilter;
}

$condition = implode(' AND ', $where);
$count = $pdo->prepare("SELECT COUNT(*) FROM tickets t WHERE $condition");
$count->execute($params);
$filteredCount = (int) $count->fetchColumn();
$perPage = 20;
$totalPages = max(1, (int) ceil($filteredCount / $perPage));
$page = max(1, min($totalPages, filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1));
$offset = ($page - 1) * $perPage;
$pageUrl = static fn(int $number): string => '?' . http_build_query([
    'search' => $search, 'status' => $statusFilter, 'priority' => $priorityFilter, 'sort' => $sort, 'page' => $number,
]);
$orderBy = $sort === 'oldest' ? 'ASC' : 'DESC';

/* =========================================
   FETCH FILTERED TICKETS
========================================= */

$sql = "
    SELECT
        t.*,
        NULLIF(
            TRIM(CONCAT_WS(' ', a.first_name, a.last_name)),
            ''
        ) AS assignee

    FROM tickets t

    LEFT JOIN users a
        ON a.id = t.assigned_to

    WHERE $condition

    ORDER BY t.created_at $orderBy, t.id $orderBy
    LIMIT $perPage OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);


/* =========================================
   HELPER: NORMALIZE CSS CLASSES
========================================= */

function ticket_css_class($value)
{
    return strtolower(
        trim(
            preg_replace('/[^a-zA-Z0-9]+/', '_', (string) $value),
            '_'
        )
    );
}

$pageTitle = 'My Tickets';

require __DIR__ . '/../includes/header.php';
?>

<div class="user-page user-tickets-page">

    <!-- PAGE INTRODUCTION -->
    <section class="welcome-row">

        <div class="tickets-intro">
            <span class="section-label">YOUR SUPPORT PORTAL</span>

            <h2>Track Your Requests</h2>

            <p>
                View, manage, and track the progress of your submitted
                support requests.
            </p>
        </div>

        <a href="create_ticket.php" class="btn primary create-ticket-btn">
            <span aria-hidden="true">+</span>
            Create New Ticket
        </a>

    </section>

    <!-- STATISTICS -->
    <section class="user-stats-grid">

        <article class="user-stat-card">
            <div class="user-stat-top">
                <span>Total Tickets</span>
                <span class="user-stat-icon" aria-hidden="true">
                    &#9776;
                </span>
            </div>

            <h3><?= $totalTickets ?></h3>
            <p>All submitted support requests</p>
        </article>

        <article class="user-stat-card">
            <div class="user-stat-top">
                <span>Active Tickets</span>
                <span class="user-stat-icon amber" aria-hidden="true">
                    &#9711;
                </span>
            </div>

            <h3><?= $activeTickets ?></h3>
            <p>Requests not yet completed</p>
        </article>

        <article class="user-stat-card">
            <div class="user-stat-top">
                <span>Resolved / Closed</span>
                <span class="user-stat-icon green" aria-hidden="true">
                    &#10003;
                </span>
            </div>

            <h3><?= $completedTickets ?></h3>
            <p>Successfully completed requests</p>
        </article>

    </section>

    <!-- TICKET MANAGEMENT -->
    <section class="user-content-card">

        <div class="user-card-heading">

            <div>
                <span class="section-label">TICKET MANAGEMENT</span>

                <h2>All Support Requests</h2>

                <p>
                    Your ticket history and current support status.
                </p>
            </div>

            <span class="ticket-count">
                <?= $filteredCount ?> of <?= $totalTickets ?> tickets
            </span>

        </div>

        <!-- SEARCH AND FILTERS -->
        <form method="GET" action="tickets.php" class="ticket-filter-form">

            <div class="ticket-search">
                <input
                    type="search"
                    name="search"
                    placeholder="Search ticket number, subject, or category..."
                    value="<?= e($search) ?>"
                    aria-label="Search tickets"
                >
            </div>

            <div class="ticket-filter">
                <select name="status" aria-label="Filter by status">

                    <option value="">All Statuses</option>

                    <?php
                    $statusOptions = [
                        'open' => 'Open',
                        'pending' => 'Pending',
                        'reviewed' => 'Reviewed',
                        'assigned' => 'Assigned',
                        'in_progress' => 'In Progress',
                        'resolved' => 'Resolved',
                        'closed' => 'Closed'
                    ];
                    ?>

                    <?php foreach ($statusOptions as $value => $label): ?>
                        <option
                            value="<?= e($value) ?>"
                            <?= $statusFilter === $value ? 'selected' : '' ?>
                        >
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="ticket-filter">
                <select name="priority" aria-label="Filter by priority">

                    <option value="">All Priorities</option>

                    <?php
                    $priorityOptions = [
                        'low' => 'Low',
                        'medium' => 'Medium',
                        'high' => 'High',
                        'critical' => 'Critical'
                    ];
                    ?>

                    <?php foreach ($priorityOptions as $value => $label): ?>
                        <option
                            value="<?= e($value) ?>"
                            <?= $priorityFilter === $value ? 'selected' : '' ?>
                        >
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="ticket-filter">
                <select name="sort" aria-label="Sort tickets">

                    <option value="newest"
                        <?= $sort === 'newest' ? 'selected' : '' ?>>
                        Newest First
                    </option>

                    <option value="oldest"
                        <?= $sort === 'oldest' ? 'selected' : '' ?>>
                        Oldest First
                    </option>

                </select>
            </div>

            <div class="ticket-filter-actions">
                <button type="submit" class="btn primary">
                    Apply
                </button>

                <a href="tickets.php" class="btn secondary">
                    Reset
                </a>
            </div>

        </form>

        <!-- TICKETS TABLE -->
        <div class="user-table-wrapper">

            <table class="user-data-table">

                <thead>
                    <tr>
                        <th>Ticket No.</th>
                        <th>Subject</th>
                        <th>Category</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>Assigned To</th>
                        <th>Date Submitted</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($tickets)): ?>

                    <tr>
                        <td colspan="8">

                            <div class="ticket-empty-state">

                                <div class="empty-icon" aria-hidden="true">
                                    &#128203;
                                </div>

                                <h3>No Tickets Found</h3>

                                <p>
                                    <?php if (
                                        $search !== '' ||
                                        $statusFilter !== '' ||
                                        $priorityFilter !== ''
                                    ): ?>
                                        No support requests match your current filters.
                                    <?php else: ?>
                                        You haven't submitted any support tickets yet.
                                    <?php endif; ?>
                                </p>

                                <?php if (
                                    $search !== '' ||
                                    $statusFilter !== '' ||
                                    $priorityFilter !== ''
                                ): ?>

                                    <a href="tickets.php" class="btn secondary">
                                        Clear Filters
                                    </a>

                                <?php else: ?>

                                    <a href="create_ticket.php" class="btn primary">
                                        Create Your First Ticket
                                    </a>

                                <?php endif; ?>

                            </div>

                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($tickets as $ticket): ?>

                        <?php
                        $statusClass = ticket_css_class(
                            $ticket['status'] ?? ''
                        );

                        $priorityClass = ticket_css_class(
                            $ticket['priority'] ?? ''
                        );

                        $submittedDate = !empty($ticket['created_at'])
                            ? strtotime($ticket['created_at'])
                            : false;
                        ?>

                        <tr>

                            <td>
                                <span class="user-ticket-number">
                                    <?= e($ticket['ticket_number'] ?? '') ?>
                                </span>
                            </td>

                            <td>
                                <span class="user-ticket-title">
                                    <?= e($ticket['title'] ?? '') ?>
                                </span>
                            </td>

                            <td>
                                <?= e($ticket['category'] ?: 'Uncategorized') ?>
                            </td>

                            <td>
                                <span class="priority <?= e($priorityClass) ?>">
                                    <?= e(ucfirst($ticket['priority'] ?? 'Normal')) ?>
                                </span>
                            </td>

                            <td>
                                <span class="ticket-status <?= e($statusClass) ?>">
                                    <?= e($ticket['status'] ?? 'Unknown') ?>
                                </span>
                            </td>

                            <td>
                                <?= e($ticket['assignee'] ?: 'Not yet assigned') ?>
                            </td>

                            <td>
                                <?= $submittedDate
                                    ? e(date('M j, Y', $submittedDate))
                                    : '—' ?>
                            </td>

                            <td>
                                <a
                                    href="ticket_view.php?id=<?= (int) $ticket['id'] ?>"
                                    class="user-action-link"
                                >
                                    View Details
                                    <span aria-hidden="true">&rarr;</span>
                                </a>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>
            <?php require __DIR__ . '/../includes/ticket_pagination.php'; ?>

        </div>

        <div class="ticket-table-footer">
            Showing <?= $filteredCount ?> ticket<?= $filteredCount === 1 ? '' : 's' ?>
        </div>

    </section>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
