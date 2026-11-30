<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();
if (normalized_role() !== 'it_staff') {
    http_response_code(403);
    exit('Access denied.');
}

require_once __DIR__ . '/../includes/knowledge_workflow.php';
$approvalEnabled = knowledge_workflow_enabled();
if ($approvalEnabled && !isset($_GET['browse'])) {
    require __DIR__ . '/../includes/knowledge_workflow_page.php';
    return;
}

$pdo = db();
$source = $approvalEnabled
    ? "(SELECT r.id, r.title, r.content, r.summary, c.name AS category, a.author_id AS created_by, r.views, r.published_at AS created_at
          FROM kb_revisions r JOIN kb_articles a ON a.id = r.article_id
          JOIN kb_categories c ON c.id = r.category_id WHERE r.status = 'Published')"
    : 'knowledge_base';
$browseUrl = $approvalEnabled && normalized_role() === 'it_staff' ? 'knowledge_base.php?browse=1' : 'knowledge_base.php';
$categories = $approvalEnabled
    ? $pdo->query("SELECT DISTINCT c.name FROM kb_categories c JOIN kb_revisions r ON r.category_id = c.id
        WHERE r.status = 'Published' ORDER BY c.name")->fetchAll(PDO::FETCH_COLUMN)
    : ticket_categories();
$viewId = filter_input(INPUT_GET, 'view', FILTER_VALIDATE_INT);
$selectedArticle = null;

if ($viewId) {
    $update = $approvalEnabled
        ? "UPDATE kb_revisions SET views = views + 1, updated_at = updated_at WHERE id = ? AND status = 'Published'"
        : 'UPDATE knowledge_base SET views = views + 1 WHERE id = ?';
    $pdo->prepare($update)->execute([$viewId]);
    $st = $pdo->prepare("
        SELECT k.*, CONCAT_WS(' ', u.first_name, u.last_name) AS author
        FROM $source k LEFT JOIN users u ON u.id = k.created_by
        WHERE k.id = ? LIMIT 1
    ");
    $st->execute([$viewId]);
    $selectedArticle = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$selectedArticle) {
        http_response_code(404);
    }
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

$stmt = $pdo->prepare("SELECT k.* FROM $source k $whereSql ORDER BY k.views DESC, k.created_at DESC");
$stmt->execute($params);
$articles = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Knowledge Base';
require __DIR__ . '/../includes/header.php';
?>

<div class="staff-page">
    <div class="welcome-row">
        <div>
            <h2>Knowledge Base</h2>
            <p class="muted">Reference troubleshooting guides and standard IT solutions.</p>
        </div>
    </div>

    <?php if ($selectedArticle): ?>
        <div class="back-row">
            <a href="<?= e($browseUrl) ?>" class="text-link">← Back to Articles</a>
        </div>
        <article class="form-card">
            <span class="eyebrow"><?= e($selectedArticle['category'] ?: 'Guide') ?></span>
            <h2 style="margin:6px 0;"><?= e($selectedArticle['title']) ?></h2>
            <p class="muted" style="margin-bottom:16px;">
                By <?= e(trim($selectedArticle['author'] ?? '') ?: 'Admin') ?> · <?= number_format((int) $selectedArticle['views']) ?> views
            </p>
            <div class="description"><?= e($selectedArticle['content']) ?></div>
            <?php if ($approvalEnabled): ?>
                <?php $articleAttachments = kb_attachments($pdo, (int) $selectedArticle['id']); ?>
                <?php require __DIR__ . '/../includes/knowledge_attachments_list.php'; ?>
            <?php endif; ?>
        </article>
    <?php else: ?>
        <section class="form-card">
            <form method="GET" class="filter-bar" style="margin-bottom:0;">
                <?php if ($browseUrl !== 'knowledge_base.php'): ?><input type="hidden" name="browse" value="1"><?php endif; ?>
                <label>
                    Search Articles
                    <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search keywords...">
                </label>
                <label>
                    Category
                    <select name="category">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= e($c) ?>" <?= $cat === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="filter-actions">
                    <button type="submit" class="btn primary">Search</button>
                    <?php if ($search !== '' || $cat !== ''): ?><a href="<?= e($browseUrl) ?>" class="btn secondary">Reset</a><?php endif; ?>
                </div>
            </form>
        </section>

        <?php if (!$articles): ?>
            <div class="form-card"><p class="empty">No knowledge base articles found.</p></div>
        <?php else: ?>
            <div class="kb-grid">
                <?php foreach ($articles as $a): ?>
                    <a href="<?= e($browseUrl . (str_contains($browseUrl, '?') ? '&' : '?') . 'view=' . (int) $a['id']) ?>" class="kb-card">
                        <span class="eyebrow"><?= e($a['category'] ?: 'Guide') ?></span>
                        <h3><?= e($a['title']) ?></h3>
                        <p><?= e(text_preview(($a['summary'] ?? '') ?: $a['content'], 140)) ?></p>
                        <small><?= number_format((int) $a['views']) ?> views · Read article →</small>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
