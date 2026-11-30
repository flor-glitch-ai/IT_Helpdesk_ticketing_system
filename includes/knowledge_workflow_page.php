<?php
declare(strict_types=1);

$user = current_user();
$admin = normalized_role($user) === 'admin';
$pdo = db();
$error = '';
$revisionId = filter_input(INPUT_GET, 'revision', FILTER_VALIDATE_INT);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        kb_apply_action($pdo, $user);
        flash('success', 'Knowledge Base changes saved.');
        redirect('knowledge_base.php');
    } catch (DomainException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log('Knowledge Base update failed.');
        $error = 'The change could not be saved. Reload the page and try again.';
    }
}

$columns = "SELECT r.*, a.author_id, CONCAT_WS(' ', u.first_name, u.last_name) AS author, c.name AS category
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
$categories = $pdo->query('SELECT id, name, is_active FROM kb_categories ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
$actions = $admin ? match ($revision['status'] ?? '') {
    'Pending Approval' => ['approve' => 'Approve', 'approve_publish' => 'Approve and Publish', 'reject' => 'Reject', 'changes' => 'Request Changes'],
    'Approved' => ['publish' => 'Publish', 'archive' => 'Archive'],
    'Published' => ['unpublish' => 'Unpublish', 'archive' => 'Archive'],
    'Rejected', 'Changes Requested' => ['archive' => 'Archive'],
    default => [],
} : (($revision['status'] ?? '') === 'Draft' ? ['submit' => 'Submit for Approval'] : []);
$editable = !$admin && (!$revision || in_array($revision['status'], ['Draft', 'Published', 'Rejected', 'Changes Requested', 'Archived'], true));
$pageTitle = $admin ? 'Knowledge Base Review' : 'Knowledge Base Authoring';
require __DIR__ . '/header.php';
?>
<div class="<?= $admin ? 'admin-page' : 'staff-page' ?>">
    <div class="welcome-row">
        <h2><?= e($pageTitle) ?></h2>
        <a class="btn secondary" href="<?= $revision ? 'knowledge_base.php' : ($admin ? '#kb-categories' : 'knowledge_base.php?browse=1') ?>">
            <?= $revision ? 'All Revisions' : ($admin ? 'Manage Categories' : 'Browse Published Articles') ?>
        </a>
    </div>
    <?php if ($error): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if ($revision): ?>
        <article class="form-card">
            <span class="eyebrow"><?= e($revision['category']) ?> · <?= e($revision['status']) ?> · Version <?= (int) $revision['version'] ?></span>
            <h3><?= e($revision['title']) ?></h3>
            <p class="muted"><?= e($revision['author'] ?: 'Former author') ?><?php if ($revision['submitted_at']): ?> · Submitted <?= e($revision['submitted_at']) ?><?php endif; ?></p>
            <?php if ($revision['summary']): ?><p><?= e($revision['summary']) ?></p><?php endif; ?>
            <div class="description"><?= nl2br(e($revision['content'])) ?></div>
            <?php if ($revision['feedback']): ?><p>Reviewer feedback: <?= e($revision['feedback']) ?></p><?php endif; ?>
            <?php $articleAttachments = kb_attachments($pdo, (int) $revision['id']); ?>
            <?php require __DIR__ . '/knowledge_attachments_list.php'; ?>
            <?php if (!$admin && $revision['status'] === 'Draft'): ?>
                <form method="post" enctype="multipart/form-data" class="form-stack">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="attachment">
                    <input type="hidden" name="revision" value="<?= (int) $revision['id'] ?>">
                    <label>Article attachment<input type="file" name="attachment" required
                        accept=".jpg,.jpeg,.png,.gif,.pdf,.txt,.log,.doc,.docx,.csv,.xlsx"></label>
                    <button type="submit" class="btn secondary">Upload Attachment</button>
                </form>
            <?php endif; ?>
            <?php if ($actions): ?>
                <form method="post" class="form-stack">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="revision" value="<?= (int) $revision['id'] ?>">
                    <?php if ($admin): ?><label>Reviewer feedback<textarea name="feedback" maxlength="5000" rows="3"></textarea></label><?php endif; ?>
                    <div class="form-actions">
                        <?php foreach ($actions as $action => $label): ?>
                            <button class="btn secondary" name="action" value="<?= e($action) ?>"><?= e($label) ?></button>
                        <?php endforeach; ?>
                    </div>
                </form>
            <?php endif; ?>
        </article>
        <section class="form-card">
            <h3>Revision History</h3>
            <?php if (!$history): ?><p class="empty">No review actions recorded.</p><?php endif; ?>
            <?php foreach ($history as $event): ?>
                <p><strong>Version <?= (int) $event['version'] ?> · <?= e(ucfirst(str_replace('_', ' ', $event['action']))) ?></strong>
                    · <?= e($event['actor']) ?> · <?= e($event['created_at']) ?>
                    <?php if ($event['feedback']): ?><br><?= e($event['feedback']) ?><?php endif; ?>
                </p>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <?php if ($editable): ?>
        <section class="form-card">
            <h3><?= $revision ? 'Edit or Revise Article' : 'Create Article Draft' ?></h3>
            <form method="post" class="form-stack">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="save">
                <?php if ($revision): ?><input type="hidden" name="revision" value="<?= (int) $revision['id'] ?>"><?php endif; ?>
                <label>Title<input name="title" value="<?= e(post_text('title') ?: ($revision['title'] ?? '')) ?>" maxlength="255" required></label>
                <label>Summary<textarea name="summary" maxlength="500" rows="2"><?= e(post_text('summary') ?: ($revision['summary'] ?? '')) ?></textarea></label>
                <label>Category<select name="category_id" required>
                    <option value="">Select category</option>
                    <?php foreach ($categories as $category): ?>
                        <?php if ($category['is_active']): ?>
                            <option value="<?= (int) $category['id'] ?>" <?= (int) $category['id'] === (int) ($revision['category_id'] ?? 0) ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select></label>
                <label>Content<textarea name="content" rows="8" maxlength="100000" required><?= e(post_text('content') ?: ($revision['content'] ?? '')) ?></textarea></label>
                <button type="submit" class="btn primary">Save Draft</button>
            </form>
        </section>
    <?php endif; ?>

    <section class="form-card">
        <h3><?= $admin ? 'Review Queue and Article Revisions' : 'My Article Revisions' ?></h3>
        <?php if (!$revisions): ?><p class="empty">No article revisions found.</p><?php endif; ?>
        <ul>
            <?php foreach ($revisions as $item): ?>
                <li><a class="text-link" href="?revision=<?= (int) $item['id'] ?>"><?= e($item['title']) ?></a>
                    · Version <?= (int) $item['version'] ?> · <?= e($item['status']) ?> · <?= e($item['category']) ?>
                    <?php if ($admin): ?> · <?= e($item['author']) ?><?php endif; ?>
                    <?php if ($item['submitted_at']): ?> · <?= e($item['submitted_at']) ?><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <?php if ($admin): ?>
        <section class="form-card" id="kb-categories">
            <h3>Knowledge Base Categories</h3>
            <form method="post" class="form-stack">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="category_add">
                <label>Category name<input name="name" maxlength="50" required></label>
                <button type="submit" class="btn primary">Add Category</button>
            </form>
            <?php foreach ($categories as $category): ?>
                <form method="post" class="form-actions">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="category_id" value="<?= (int) $category['id'] ?>">
                    <label>Category name<input name="name" maxlength="50" value="<?= e($category['name']) ?>" required></label>
                    <button class="btn secondary" name="action" value="category_rename">Rename</button>
                    <button class="btn secondary" name="action" value="category_toggle" formnovalidate><?= $category['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                </form>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
