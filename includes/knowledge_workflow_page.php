<?php
declare(strict_types=1);

if (!function_exists('current_user') || !in_array(normalized_role(), ['admin', 'it_staff'], true)) {
    http_response_code(403);
    exit('Access denied.');
}
$user = current_user();
$admin = normalized_role($user) === 'admin';
$pdo = db();
$error = '';
$revisionId = filter_input(INPUT_GET, 'revision', FILTER_VALIDATE_INT);
if (isset($_GET['revision']) && (!$revisionId || $revisionId < 1)) {
    http_response_code(404);
    exit('Article revision not found.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!empty($_FILES)) {
        http_response_code(415);
        exit('Only text is accepted.');
    }
    if ($revisionId && $revisionId !== filter_input(INPUT_POST, 'revision', FILTER_VALIDATE_INT)) {
        http_response_code(400);
        exit('Article revision mismatch.');
    }
    try {
        $savedId = kb_apply_action($pdo, $user);
        flash('success', match (post_text('action')) {
            'approve', 'approve_publish', 'publish', 'save_publish' => 'Article published.',
            'submit', 'save_submit' => 'Article submitted for approval.',
            'reject' => 'Article rejected. The author can revise and resubmit it.',
            default => 'Knowledge Base changes saved.',
        });
        redirect('knowledge_base.php' . ($savedId ? '?revision=' . $savedId : '?categories=1'));
    } catch (DomainException $exception) {
        http_response_code($exception->getCode() ?: 422);
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log('Knowledge Base update failed.');
        $error = 'The change could not be saved. Reload the page and try again.';
    }
}

$columns = "SELECT r.*, a.author_id, CONCAT_WS(' ', u.first_name, u.last_name) AS author, c.name AS category,
    NOT EXISTS (SELECT 1 FROM kb_revisions newer WHERE newer.article_id = r.article_id AND newer.version > r.version) AS latest
    FROM kb_revisions r JOIN kb_articles a ON a.id = r.article_id
    JOIN kb_categories c ON c.id = r.category_id
    LEFT JOIN users u ON u.id = a.author_id";
$scope = $admin ? [] : [(int) $user['id']];
$filter = $admin ? '1 = 1' : 'a.author_id = ?';
$revision = null;
$history = [];
if ($revisionId) {
    $stmt = $pdo->prepare("$columns WHERE $filter AND r.id = ?");
    $stmt->execute([...$scope, $revisionId]);
    $revision = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$revision) {
        http_response_code(404);
        exit('Article revision not found.');
    }
    $stmt = $pdo->prepare("SELECT h.*, r.version, CONCAT_WS(' ', u.first_name, u.last_name) AS actor
        FROM kb_review_history h JOIN kb_revisions r ON r.id = h.revision_id
        LEFT JOIN users u ON u.id = h.actor_id WHERE r.article_id = ? ORDER BY h.id DESC");
    $stmt->execute([$revision['article_id']]);
    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$stmt = $pdo->prepare("$columns WHERE $filter ORDER BY (r.status = 'Pending Approval') DESC, r.updated_at DESC, r.id DESC");
$stmt->execute($scope);
$revisions = $stmt->fetchAll(PDO::FETCH_ASSOC);
$pending = array_filter($revisions, static fn($item) => $item['status'] === 'Pending Approval');
$statusClass = static fn(string $status): string => match ($status) {
    'Published' => 'status-resolved',
    'Pending Approval', 'Changes Requested', 'Rejected' => 'status-pending',
    'Draft', 'Approved' => 'status-in-progress',
    default => 'status-closed',
};
$categories = $pdo->query('SELECT id, name, is_active FROM kb_categories ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
$actions = $admin ? match ($revision['status'] ?? '') {
    'Pending Approval' => ['changes' => 'Request Changes', 'reject' => 'Reject', 'approve' => 'Approve & Publish'],
    'Approved' => ['publish' => 'Publish', 'archive' => 'Archive'],
    'Published' => ['unpublish' => 'Unpublish', 'archive' => 'Archive'],
    'Rejected', 'Changes Requested' => ['archive' => 'Archive'],
    default => [],
} : [];
$editable = !$revision || ($revision['latest'] && (in_array($revision['status'], ['Draft', 'Published', 'Rejected', 'Changes Requested', 'Archived'], true)
    || ($admin && $revision['status'] === 'Approved')));
$categoriesOpen = $admin && isset($_GET['categories']) && !$revision;
$editing = $editable && !$categoriesOpen && (
    isset($_GET['new']) || isset($_GET['edit']) || ($revision['status'] ?? '') === 'Draft'
    || ($error && in_array(post_text('action'), ['save', 'save_submit', 'save_publish'], true))
);
$listing = !$revision && !$editing && !$categoriesOpen;
$pageTitle = $admin ? 'Knowledge Base Management' : 'My Knowledge Base Articles';
$back = $revision ? '?revision=' . (int) $revision['id'] : 'knowledge_base.php';
$confirm = [
    'approve' => 'Publish this revision for all employees?',
    'reject' => 'Reject this submission and send your feedback to the author?',
    'changes' => 'Return this submission to the author for changes?',
    'publish' => 'Publish this article for all employees?',
    'unpublish' => 'Remove this article from the published library?',
    'archive' => 'Archive this revision and remove it from the published library?',
];
require __DIR__ . '/header.php';
?>
<div class="kb">
    <header class="kb-bar">
        <h2><?= e($categoriesOpen ? 'Article categories' : ($editing ? ($revision ? 'Edit article' : 'New article') : $pageTitle)) ?></h2>
        <div class="kb-actions">
            <?php if ($listing): ?>
                <a class="btn secondary" href="<?= $admin ? '?categories=1' : '?browse=1' ?>"><?= $admin ? 'Categories' : 'Browse published' ?></a>
                <a class="btn primary" href="?new=1">+ New article</a>
            <?php elseif (!$editing): ?>
                <a class="text-link" href="knowledge_base.php">&larr; All articles</a>
            <?php endif; ?>
        </div>
    </header>
    <?php if ($error): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>

    <?php if ($listing): ?>
        <?php
        $groups = $admin ? ['Pending Approval' => $pending, 'Article library' => array_filter($revisions, static fn($r) => $r['status'] !== 'Pending Approval')]
                         : ['My submissions' => $revisions];
        foreach ($groups as $heading => $items): ?>
            <section class="kb-sheet">
                <h3><?= e($heading) ?> <small><?= count($items) ?></small></h3>
                <?php if (!$items): ?><p class="muted"><?= $heading === 'Pending Approval' ? 'No submissions awaiting review.' : 'No articles yet.' ?></p><?php endif; ?>
                <?php foreach ($items as $item):
                    $url = '?revision=' . (int) $item['id'];
                    $status = $item['status'];
                    $label = match ($status) {
                        'Pending Approval' => $admin ? 'Review' : 'View Submission',
                        'Draft' => 'Edit draft',
                        'Rejected', 'Changes Requested' => !$admin && $item['latest'] ? 'Revise & Resubmit' : 'View',
                        default => 'View',
                    };
                    ?>
                    <div class="kb-row">
                        <div>
                            <a class="kb-title" href="<?= $url ?>"><?= e($item['title']) ?></a>
                            <small><?= e($item['category']) ?> &middot; Version <?= (int) $item['version'] ?>
                                <?php if ($admin): ?> &middot; <?= e($item['author'] ?: 'Former author') ?><?php endif; ?>
                            </small>
                        </div>
                        <span class="status-badge <?= $statusClass($status) ?>"><?= e($status) ?></span>
                        <a class="btn secondary" href="<?= $url . ($label === 'Revise & Resubmit' ? '&amp;edit=1' : '') ?>"><?= e($label) ?></a>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
    <?php elseif ($categoriesOpen): ?>
        <section class="kb-sheet">
            <form method="post" class="kb-category">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input name="name" aria-label="New category name" placeholder="New category name" maxlength="50" required>
                <button class="btn primary" name="action" value="category_add">Add category</button>
            </form>
            <?php foreach ($categories as $category): ?>
                <form method="post" class="kb-category">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="category_id" value="<?= (int) $category['id'] ?>">
                    <input aria-label="Category name" name="name" maxlength="50" value="<?= e($category['name']) ?>" required>
                    <button class="btn secondary" name="action" value="category_rename">Rename</button>
                    <button class="btn <?= $category['is_active'] ? 'danger' : 'secondary' ?>" name="action" value="category_toggle"
                        data-confirm="Change availability of this category?" formnovalidate><?= $category['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                </form>
            <?php endforeach; ?>
        </section>
    <?php else: ?>
        <?php if ($revision && $revision['feedback']): ?>
            <aside class="kb-feedback"><strong>Reviewer feedback</strong><div><?= nl2br(e($revision['feedback'])) ?></div></aside>
        <?php endif; ?>
        <?php if ($editing):
            $selectedCategory = (int) ($error ? post_text('category_id') : ($revision['category_id'] ?? 0));
            $resubmit = in_array($revision['status'] ?? '', ['Rejected', 'Changes Requested'], true);
            ?>
            <form method="post" class="kb-sheet kb-editor form-stack">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <?php if ($revision): ?><input type="hidden" name="revision" value="<?= (int) $revision['id'] ?>"><?php endif; ?>
                <?php if (($revision['status'] ?? '') === 'Published'): ?><p class="muted">The current article stays published until its replacement is published.</p><?php endif; ?>
                <div class="kb-fields">
                    <label>Title<input name="title" maxlength="255" required value="<?= e($error ? post_text('title') : ($revision['title'] ?? '')) ?>"></label>
                    <label>Category<select name="category_id" required>
                        <option value="">Select category</option>
                        <?php foreach ($categories as $category): ?>
                            <?php if ($category['is_active']): ?>
                                <option value="<?= (int) $category['id'] ?>" <?= $selectedCategory === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select></label>
                </div>
                <label>Summary (optional)<textarea name="summary" maxlength="500" rows="2"><?= e($error ? post_text('summary') : ($revision['summary'] ?? '')) ?></textarea></label>
                <label>Article content<textarea name="content" maxlength="100000" rows="9" required><?= e($error ? post_text('content') : ($revision['content'] ?? '')) ?></textarea></label>
                <div class="kb-actions">
                    <a class="text-link" href="knowledge_base.php">Cancel</a>
                    <button type="button" class="btn secondary" data-preview hidden>Preview</button>
                    <button class="btn secondary" name="action" value="save">Save Draft</button>
                    <button class="btn primary" name="action" value="<?= $admin ? 'save_publish' : 'save_submit' ?>"
                        data-confirm="<?= $admin ? 'Publish this article for all employees?' : 'Submit this version for review? Editing pauses until review is complete.' ?>">
                        <?= $admin ? 'Publish Article' : ($resubmit ? 'Revise &amp; Resubmit' : 'Submit for Approval') ?>
                    </button>
                </div>
            </form>
            <dialog class="confirm-dialog kb-preview" aria-labelledby="preview-label">
                <header class="kb-bar"><h3 id="preview-label">Article preview</h3>
                    <button type="button" class="kb-close" aria-label="Close preview" autofocus>&times;</button>
                </header>
                <article class="kb-copy" tabindex="0"><h2></h2><p class="muted"></p><div></div></article>
                <footer class="kb-actions"><button type="button" class="btn secondary">Back to editor</button></footer>
            </dialog>
        <?php elseif ($revision): ?>
            <article class="kb-sheet">
                <span class="status-badge <?= $statusClass($revision['status']) ?>"><?= e($revision['status']) ?></span>
                <h2><?= e($revision['title']) ?></h2>
                <small><?= e($revision['category']) ?> &middot; <?= e($revision['author'] ?: 'Former author') ?> &middot; Version <?= (int) $revision['version'] ?></small>
                <div class="kb-copy" tabindex="0"><?php if ($revision['summary']): ?><p class="muted"><?= e($revision['summary']) ?></p><?php endif; ?><?= e($revision['content']) ?></div>
                <?php if ($actions || $editable): ?>
                    <form method="post" class="form-stack">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="revision" value="<?= (int) $revision['id'] ?>">
                        <?php if ($admin && $revision['status'] === 'Pending Approval'): ?>
                            <label>Reviewer feedback (required for rejection or changes)<textarea name="feedback" maxlength="5000" rows="2"><?= e(post_text('feedback')) ?></textarea></label>
                        <?php endif; ?>
                        <div class="kb-actions">
                            <?php foreach ($actions as $action => $label): ?>
                                <button class="btn <?= in_array($action, ['approve','publish'], true) ? 'primary' : (in_array($action, ['reject','archive'], true) ? 'danger' : 'secondary') ?>"
                                    name="action" value="<?= e($action) ?>" data-confirm="<?= e($confirm[$action]) ?>"><?= e($label) ?></button>
                            <?php endforeach; ?>
                            <?php if ($editable): ?><a class="btn primary" href="<?= $back ?>&amp;edit=1"><?= !$admin && in_array($revision['status'], ['Rejected','Changes Requested'], true) ? 'Revise &amp; Resubmit' : 'Edit article' ?></a><?php endif; ?>
                        </div>
                    </form>
                <?php endif; ?>
            </article>
        <?php endif; ?>
        <?php if ($history): ?>
            <details class="kb-sheet">
                <summary>Revision history (<?= count($history) ?>)</summary>
                <?php foreach ($history as $event): ?>
                    <p><strong>Version <?= (int) $event['version'] ?> &middot; <?= e(ucfirst(str_replace('_', ' ', $event['action']))) ?></strong>
                        <small><?= e($event['actor']) ?> &middot; <?= e($event['created_at']) ?></small>
                        <?php if ($event['feedback']): ?><?= e($event['feedback']) ?><?php endif; ?>
                    </p>
                <?php endforeach; ?>
            </details>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
