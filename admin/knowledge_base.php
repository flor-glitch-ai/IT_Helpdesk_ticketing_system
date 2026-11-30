<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/admin_helpers.php';

require_admin();
require_once __DIR__ . '/../includes/knowledge_workflow.php';
if (knowledge_workflow_enabled()) {
    require __DIR__ . '/../includes/knowledge_workflow_page.php';
    return;
}

$pdo       = db();
$user      = current_user();
$currentId = (int) $user['id'];
$error     = '';

$categories = ticket_categories();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $id       = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        $title    = trim($_POST['title'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $content  = trim($_POST['content'] ?? '');

        if ($title === '' || $content === '') {
            $error = 'Title and article content are required.';
        } elseif ($action === 'create') {
            $pdo->prepare('INSERT INTO knowledge_base (title, content, category, created_by) VALUES (?, ?, ?, ?)')
                ->execute([$title, $content, $category ?: 'Other', $currentId]);
            log_audit($pdo, $currentId, 'KB article created', $title);
            flash('success', 'Knowledge base article published.');
            redirect('knowledge_base.php');
        } elseif ($id) {
            $pdo->prepare('UPDATE knowledge_base SET title = ?, category = ?, content = ? WHERE id = ?')
                ->execute([$title, $category ?: 'Other', $content, $id]);
            log_audit($pdo, $currentId, 'KB article updated', $title);
            flash('success', 'Knowledge base article updated.');
            redirect('knowledge_base.php');
        }
    } elseif ($action === 'delete') {
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        if ($id) {
            $pdo->prepare('DELETE FROM knowledge_base WHERE id = ?')->execute([$id]);
            log_audit($pdo, $currentId, 'KB article deleted', 'Article #' . $id);
            flash('success', 'Article deleted.');
            redirect('knowledge_base.php');
        }
    }
}

$editing = null;
if ($editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT)) {
    $st = $pdo->prepare('SELECT * FROM knowledge_base WHERE id = ? LIMIT 1');
    $st->execute([$editId]);
    $editing = $st->fetch(PDO::FETCH_ASSOC) ?: null;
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

$stmt = $pdo->prepare("
    SELECT k.*, CONCAT_WS(' ', u.first_name, u.last_name) AS author
    FROM knowledge_base k
    LEFT JOIN users u ON u.id = k.created_by
    $whereSql
    ORDER BY k.created_at DESC, k.id DESC
");
$stmt->execute($params);
$articles = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Knowledge Base';
require __DIR__ . '/../includes/header.php';
?>

<div class="admin-page">
    <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="form-card" id="kb-form">
        <div class="card-heading">
            <div>
                <span class="eyebrow"><?= $editing ? 'Edit Article' : 'Publish Article' ?></span>
                <h2><?= $editing ? 'Edit Knowledge Base Article' : 'New Knowledge Base Article' ?></h2>
                <p>Create troubleshooting guides and FAQs visible to IT Staff and Users.</p>
            </div>
        </div>

        <form method="POST" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
            <?php if ($editing): ?>
                <input type="hidden" name="id" value="<?= (int) $editing['id'] ?>">
            <?php endif; ?>

            <div class="form-row">
                <label>
                    Article Title
                    <input type="text" name="title" required maxlength="255" value="<?= e($editing['title'] ?? '') ?>" placeholder="e.g. How to reset your VPN connection">
                </label>
                <label>
                    Category
                    <select name="category">
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= e($c) ?>" <?= ($editing['category'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <label>
                Article Content
                <textarea name="content" rows="6" required placeholder="Write clear step-by-step instructions..."><?= e($editing['content'] ?? '') ?></textarea>
            </label>

            <div class="form-actions">
                <button type="submit" class="btn primary"><?= $editing ? 'Save Changes' : 'Publish Article' ?></button>
                <?php if ($editing): ?>
                    <a href="knowledge_base.php" class="btn secondary">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <section class="table-card">
        <div class="card-heading">
            <div>
                <span class="eyebrow">Published Articles</span>
                <h2>Knowledge Base Directory</h2>
                <p><?= count($articles) ?> article(s)</p>
            </div>
        </div>

        <form method="GET" class="filter-bar">
            <label>
                Search
                <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search title or content...">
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
                <?php if ($search !== '' || $cat !== ''): ?>
                    <a href="knowledge_base.php" class="btn secondary">Reset</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Category</th>
                        <th>Author</th>
                        <th>Views</th>
                        <th>Published</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$articles): ?>
                    <tr><td colspan="6" class="empty">No knowledge base articles found.</td></tr>
                <?php endif; ?>
                <?php foreach ($articles as $art): ?>
                    <tr>
                        <td>
                            <strong><?= e($art['title']) ?></strong>
                            <small class="table-sub"><?= e(text_preview((string) $art['content'], 100)) ?></small>
                        </td>
                        <td><span class="admin-role-badge"><?= e($art['category'] ?: 'Other') ?></span></td>
                        <td><?= e(trim($art['author'] ?? '') ?: 'Admin') ?></td>
                        <td><?= number_format((int) $art['views']) ?></td>
                        <td><?= e(fmt_dt($art['created_at'], 'M j, Y')) ?></td>
                        <td>
                            <div class="admin-user-actions">
                                <a href="knowledge_base.php?edit=<?= (int) $art['id'] ?>#kb-form" class="admin-edit-link">Edit</a>
                                <form method="POST" class="admin-toggle-form">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $art['id'] ?>">
                                    <button type="submit" class="admin-deactivate-link" data-confirm="Delete this article?">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
