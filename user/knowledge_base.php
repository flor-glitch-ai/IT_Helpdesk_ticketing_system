<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();
if (normalized_role() !== 'user') {
    http_response_code(403);
    exit('Access denied.');
}

$pdo = db();
$viewId = filter_input(INPUT_GET, 'view', FILTER_VALIDATE_INT);
$selectedArticle = null;

if ($viewId) {
    $pdo->prepare('UPDATE knowledge_base SET views = views + 1 WHERE id = ?')->execute([$viewId]);
    $st = $pdo->prepare("
        SELECT k.*, CONCAT_WS(' ', u.first_name, u.last_name) AS author
        FROM knowledge_base k LEFT JOIN users u ON u.id = k.created_by
        WHERE k.id = ? LIMIT 1
    ");
    $st->execute([$viewId]);
    $selectedArticle = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

$search = trim((string) ($_GET['q'] ?? ''));
$cat    = trim((string) ($_GET['category'] ?? ''));

$where = [];
$params = [];
if ($search !== '') {
    $like = '%' . addcslashes($search, '%_\\') . '%';
    $where[] = '(k.title LIKE ? OR k.content LIKE ?)';
    array_push($params, $like, $like);
}
if ($cat !== '') {
    $where[] = 'k.category = ?';
    $params[] = $cat;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("SELECT k.* FROM knowledge_base k $whereSql ORDER BY k.views DESC, k.created_at DESC");
$stmt->execute($params);
$articles = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Knowledge Base';
require __DIR__ . '/../includes/header.php';
?>

<div class="user-page">
    <div class="welcome-row">
        <div>
            <h2>Knowledge Base</h2>
            <p class="muted">Find quick answers and troubleshooting guides before submitting a ticket.</p>
        </div>
        <a href="create_ticket.php" class="btn primary">+ Submit Ticket</a>
    </div>

    <?php if ($selectedArticle): ?>
        <div class="back-row">
            <a href="knowledge_base.php" class="text-link">← Back to Articles</a>
        </div>
        <article class="form-card">
            <span class="eyebrow"><?= e($selectedArticle['category'] ?: 'Guide') ?></span>
            <h2 style="margin:6px 0;"><?= e($selectedArticle['title']) ?></h2>
            <p class="muted" style="margin-bottom:16px;">
                By <?= e(trim($selectedArticle['author'] ?? '') ?: 'IT Support') ?> · <?= number_format((int) $selectedArticle['views']) ?> views
            </p>
            <div class="description"><?= e($selectedArticle['content']) ?></div>
        </article>
    <?php else: ?>
        <section class="form-card">
            <form method="GET" class="filter-bar" style="margin-bottom:0;">
                <label>
                    Search Help Articles
                    <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search keywords (e.g. Wi-Fi, password, printer)...">
                </label>
                <label>
                    Category
                    <select name="category">
                        <option value="">All Categories</option>
                        <?php foreach (ticket_categories() as $c): ?>
                            <option value="<?= e($c) ?>" <?= $cat === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="filter-actions">
                    <button type="submit" class="btn primary">Search</button>
                    <?php if ($search !== '' || $cat !== ''): ?><a href="knowledge_base.php" class="btn secondary">Reset</a><?php endif; ?>
                </div>
            </form>
        </section>

        <?php if (!$articles): ?>
            <div class="form-card"><p class="empty">No articles found matching your search.</p></div>
        <?php else: ?>
            <div class="kb-grid">
                <?php foreach ($articles as $a): ?>
                    <a href="knowledge_base.php?view=<?= (int) $a['id'] ?>" class="kb-card">
                        <span class="eyebrow"><?= e($a['category'] ?: 'Guide') ?></span>
                        <h3><?= e($a['title']) ?></h3>
                        <p><?= e(mb_strimwidth((string) $a['content'], 0, 140, '...')) ?></p>
                        <small><?= number_format((int) $a['views']) ?> views · Read guide →</small>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
