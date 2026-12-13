<?php
declare(strict_types=1);
if (!function_exists('current_user')) {
    http_response_code(404);
    exit;
}
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)
    || isset($_GET['revision']) || isset($_GET['edit']) || isset($_GET['action'])) {
    http_response_code(403);
    exit('Read-only article access.');
}
$staff = normalized_role() === 'it_staff';
$pdo = db();
$source = "(SELECT r.id, r.title, r.content, r.summary, c.name AS category, a.author_id AS created_by, r.views, r.published_at AS created_at
    FROM kb_revisions r JOIN kb_articles a ON a.id = r.article_id
    JOIN kb_categories c ON c.id = r.category_id WHERE r.status = 'Published')";
$browseUrl = $staff ? 'knowledge_base.php?browse=1' : 'knowledge_base.php';
$categories = $pdo->query("SELECT DISTINCT c.name FROM kb_categories c JOIN kb_revisions r ON r.category_id = c.id
    WHERE r.status = 'Published' ORDER BY c.name")->fetchAll(PDO::FETCH_COLUMN);
$viewId = filter_input(INPUT_GET, 'view', FILTER_VALIDATE_INT);
$selectedArticle = null;
if (isset($_GET['view'])) {
    if (!$viewId || $viewId < 1) {
        http_response_code(404);
        exit('Article not found.');
    }
    $pdo->prepare("UPDATE kb_revisions SET views = views + 1, updated_at = updated_at WHERE id = ? AND status = 'Published'")
        ->execute([$viewId]);
    $st = $pdo->prepare("
        SELECT k.*, CONCAT_WS(' ', u.first_name, u.last_name) AS author
        FROM $source k LEFT JOIN users u ON u.id = k.created_by
        WHERE k.id = ? LIMIT 1
    ");
    $st->execute([$viewId]);
    $selectedArticle = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$selectedArticle) {
        http_response_code(404);
        exit('Article not found.');
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
$cat    = trim((string) ($_GET['category'] ?? ''));

$where = [];
$params = [];
if ($search !== '') {
    $like = '%' . addcslashes($search, '%_\\') . '%';
    $where[] = '(k.title LIKE ? OR k.content LIKE ? OR k.summary LIKE ?)';
    array_push($params, $like, $like, $like);
}
if ($cat !== '') {
    $where[] = 'k.category = ?';
    $params[] = $cat;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

if (!$selectedArticle) {
    $stmt = $pdo->prepare("SELECT k.* FROM $source k $whereSql ORDER BY k.views DESC, k.created_at DESC");
    $stmt->execute($params);
    $articles = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
$filters = array_filter(['q' => $search, 'category' => $cat], static fn($v) => $v !== '');
$browseLink = $browseUrl . ($filters ? ($staff ? '&' : '?') . http_build_query($filters) : '');

$pageTitle = 'Knowledge Base';
require __DIR__ . '/header.php';
?>
<div class="kb">
    <header class="kb-bar">
        <h2>Knowledge Base</h2>
        <?php if ($staff): ?><a href="knowledge_base.php" class="btn secondary">My articles</a><?php endif; ?>
    </header>
    <?php if ($selectedArticle): ?>
        <a class="text-link" href="<?= e($browseLink) ?>">&larr; Back to articles</a>
        <article class="kb-sheet kb-reading">
            <span class="eyebrow"><?= e($selectedArticle['category']) ?></span>
            <h2><?= e($selectedArticle['title']) ?></h2>
            <small><?= e($selectedArticle['author'] ?: 'IT Support') ?> &middot; <?= number_format((int) $selectedArticle['views']) ?> views</small>
            <div class="kb-copy"><?= e($selectedArticle['content']) ?></div>
        </article>
    <?php else: ?>
        <form method="get" class="kb-search" role="search">
            <?php if ($staff): ?><input type="hidden" name="browse" value="1"><?php endif; ?>
            <input type="search" aria-label="Search articles" name="q" value="<?= e($search) ?>" placeholder="Search articles and solutions">
            <select name="category" aria-label="Category">
                <option value="">All categories</option>
                <?php foreach ($categories as $name): ?>
                    <option <?= $cat === $name ? 'selected' : '' ?>><?= e($name) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn primary">Search</button>
            <?php if ($filters): ?><a class="text-link" href="<?= e($browseUrl) ?>">Clear</a><?php endif; ?>
        </form>
        <?php if (!$articles): ?>
            <p class="muted"><?= $filters ? 'No articles match these filters.' : 'No guides have been published yet.' ?></p>
        <?php else: ?>
            <div class="kb-grid">
                <?php foreach ($articles as $a): ?>
                    <a class="kb-card" href="<?= e($browseLink . (str_contains($browseLink, '?') ? '&' : '?') . 'view=' . (int) $a['id']) ?>">
                        <span class="eyebrow"><?= e($a['category']) ?></span>
                        <h3><?= e($a['title']) ?></h3>
                        <p><?= e(text_preview($a['summary'] ?: $a['content'], 140)) ?></p>
                        <small><?= number_format((int) $a['views']) ?> views &middot; Read guide &rarr;</small>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
