<?php
declare(strict_types=1);

function knowledge_workflow_enabled(): bool
{
    return getenv('HELPDESK_KB_APPROVAL') === '1';
}

function kb_record_event(PDO $pdo, int $revisionId, int $actor, string $action, string $feedback = ''): void
{
    $pdo->prepare('INSERT INTO kb_review_history (revision_id, actor_id, action, feedback) VALUES (?, ?, ?, ?)')
        ->execute([$revisionId, $actor, $action, $feedback !== '' ? $feedback : null]);
}

function kb_apply_action(PDO $pdo, array $user): void
{
    $action = post_text('action');
    $role = normalized_role($user);
    if (!in_array($role, ['admin', 'it_staff'], true)) {
        throw new DomainException('Access denied.');
    }
    $admin = $role === 'admin';
    $actor = (int) $user['id'];
    $revisionId = filter_input(INPUT_POST, 'revision', FILTER_VALIDATE_INT) ?: 0;
    $article = null;
    $revision = null;
    $notice = null;

    $pdo->beginTransaction();
    try {
        if ($revisionId) {
            $stmt = $pdo->prepare('SELECT a.* FROM kb_articles a JOIN kb_revisions r ON r.article_id = a.id
                WHERE r.id = ? FOR UPDATE');
            $stmt->execute([$revisionId]);
            $article = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$article || (!$admin && (int) $article['author_id'] !== $actor)) {
                throw new DomainException('Article is unavailable.');
            }
            $stmt = $pdo->prepare('SELECT * FROM kb_revisions WHERE id = ?');
            $stmt->execute([$revisionId]);
            $revision = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        if (!$admin && $action === 'attachment') {
            if (!$revision || $revision['status'] !== 'Draft'
                || ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                throw new DomainException('Choose a file for an editable draft.');
            }
            $error = store_helpdesk_attachment($_FILES['attachment'],
                static function (string $name, string $path) use ($pdo, $revisionId): void {
                    $pdo->prepare('INSERT INTO kb_revision_attachments (revision_id, file_name, file_path) VALUES (?, ?, ?)')
                        ->execute([$revisionId, $name, $path]);
                });
            if ($error) {
                throw new DomainException($error);
            }
        } elseif ($admin && in_array($action, ['category_add', 'category_rename', 'category_toggle'], true)) {
            if ($action === 'category_add' || $action === 'category_rename') {
                $name = post_text('name');
                if ($name === '' || strlen($name) > 50) {
                    throw new DomainException('Enter a category name of up to 50 characters.');
                }
                if ($action === 'category_rename') {
                    $categoryId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
                    if (!$categoryId) {
                        throw new DomainException('Choose a category to rename.');
                    }
                    $pdo->prepare('UPDATE kb_categories SET name = ? WHERE id = ?')->execute([$name, $categoryId]);
                } else {
                    $pdo->prepare('INSERT INTO kb_categories (name) VALUES (?) ON DUPLICATE KEY UPDATE is_active = TRUE')
                        ->execute([$name]);
                }
            } else {
                $pdo->prepare('UPDATE kb_categories SET is_active = NOT is_active WHERE id = ?')
                    ->execute([filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT)]);
            }
        } elseif (!$admin && $action === 'save') {
            $title = post_text('title');
            $summary = post_text('summary');
            $content = post_text('content');
            $categoryId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
            if ($title === '' || strlen($title) > 255 || strlen($summary) > 500
                || $content === '' || strlen($content) > 100000 || !$categoryId) {
                throw new DomainException('Enter a title, category, and article content within the displayed limits.');
            }
            $category = $pdo->prepare('SELECT id FROM kb_categories WHERE id = ? AND is_active = TRUE');
            $category->execute([$categoryId]);
            if (!$category->fetchColumn()) {
                throw new DomainException('Choose an active category.');
            }
            if (!$article) {
                $pdo->prepare('INSERT INTO kb_articles (author_id) VALUES (?)')->execute([$actor]);
                $articleId = (int) $pdo->lastInsertId();
                $version = 1;
            } else {
                $articleId = (int) $article['id'];
                $latest = $pdo->prepare('SELECT MAX(version) FROM kb_revisions WHERE article_id = ?');
                $latest->execute([$articleId]);
                $version = (int) $latest->fetchColumn();
                if ($version !== (int) $revision['version']
                    || !in_array($revision['status'], ['Draft', 'Rejected', 'Changes Requested', 'Published', 'Archived'], true)) {
                    throw new DomainException('This version cannot be edited. Open the latest version.');
                }
                if ($revision['status'] === 'Draft') {
                    $pdo->prepare('UPDATE kb_revisions SET title = ?, summary = ?, content = ?, category_id = ? WHERE id = ?')
                        ->execute([$title, $summary, $content, $categoryId, $revisionId]);
                    $pdo->commit();
                    return;
                }
                $version++;
            }
            $pdo->prepare("INSERT INTO kb_revisions (article_id, version, title, summary, content, category_id, status)
                VALUES (?, ?, ?, ?, ?, ?, 'Draft')")->execute([$articleId, $version, $title, $summary, $content, $categoryId]);
            $priorRevision = $revisionId;
            $revisionId = (int) $pdo->lastInsertId();
            if ($priorRevision) {
                $pdo->prepare('INSERT INTO kb_revision_attachments (revision_id, file_name, file_path)
                    SELECT ?, file_name, file_path FROM kb_revision_attachments WHERE revision_id = ?')
                    ->execute([$revisionId, $priorRevision]);
            }
            kb_record_event($pdo, $revisionId, $actor, 'Draft created');
        } else {
            $transitions = $admin ? [
                'approve' => [['Pending Approval'], 'Approved'],
                'approve_publish' => [['Pending Approval'], 'Published'],
                'reject' => [['Pending Approval'], 'Rejected'],
                'changes' => [['Pending Approval'], 'Changes Requested'],
                'publish' => [['Approved'], 'Published'],
                'unpublish' => [['Published'], 'Approved'],
                'archive' => [['Published', 'Approved', 'Rejected', 'Changes Requested'], 'Archived'],
            ] : ['submit' => [['Draft'], 'Pending Approval']];

            if (!$revision || !isset($transitions[$action]) || !in_array($revision['status'], $transitions[$action][0], true)) {
                throw new DomainException('That action is unavailable for this revision.');
            }
            $status = $transitions[$action][1];
            $feedback = $admin ? post_text('feedback') : '';
            if (strlen($feedback) > 5000 || (in_array($action, ['reject', 'changes'], true) && $feedback === '')) {
                throw new DomainException('Enter reviewer feedback of up to 5,000 characters.');
            }
            if (in_array($status, ['Approved', 'Published'], true) && trim($revision['content']) === '') {
                throw new DomainException('Add article content before approving or publishing.');
            }
            if ($status === 'Published') {
                $newer = $pdo->prepare("SELECT 1 FROM kb_revisions WHERE article_id = ? AND version > ? AND published_at IS NOT NULL LIMIT 1");
                $newer->execute([$article['id'], $revision['version']]);
                if ($newer->fetchColumn()) {
                    throw new DomainException('A newer version has already been published.');
                }
                $old = $pdo->prepare("SELECT id FROM kb_revisions WHERE article_id = ? AND status = 'Published'");
                $old->execute([$article['id']]);
                foreach ($old->fetchAll(PDO::FETCH_COLUMN) as $oldId) {
                    $pdo->prepare("UPDATE kb_revisions SET status = 'Archived' WHERE id = ?")->execute([$oldId]);
                    kb_record_event($pdo, (int) $oldId, $actor, 'Superseded');
                }
            }
            $fields = ['status = ?'];
            $values = [$status];
            if ($admin) {
                $fields[] = 'reviewer_id = ?';
                $fields[] = 'feedback = ?';
                array_push($values, $actor, $feedback !== '' ? $feedback : null);
            }
            if ($action === 'submit') {
                $fields[] = 'submitted_at = CURRENT_TIMESTAMP';
            }
            if (in_array($action, ['approve', 'approve_publish'], true)) {
                $fields[] = 'approved_at = CURRENT_TIMESTAMP';
            }
            if ($status === 'Published') {
                $fields[] = 'published_at = CURRENT_TIMESTAMP';
            }
            $values[] = $revisionId;
            $pdo->prepare('UPDATE kb_revisions SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($values);
            kb_record_event($pdo, $revisionId, $actor, $action, $feedback);
            log_audit($pdo, $actor, 'Knowledge Base ' . $action, 'Revision ' . $revisionId);
            $notice = [$article['author_id'], 'Knowledge Base revision ' . str_replace('_', ' ', $action), 'Revision #' . $revisionId . ': Review activity is available in the Knowledge Base.'];
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    if ($notice) {
        if ($admin && $notice[0]) {
            $recipient = $pdo->prepare("SELECT 1 FROM users u JOIN roles r ON r.id = u.role_id
                WHERE u.id = ? AND u.is_active = 1 AND LOWER(REPLACE(REPLACE(TRIM(r.name), ' ', '_'), '-', '_')) = 'it_staff'");
            $recipient->execute([$notice[0]]);
            if ($recipient->fetchColumn()) {
                notify_user($pdo, (int) $notice[0], $notice[1], $notice[2]);
            }
        } elseif (!$admin) {
            notify_admins($pdo, $notice[1], $notice[2], $actor);
        }
    }
}

function kb_attachments(PDO $pdo, int $revisionId): array
{
    $stmt = $pdo->prepare('SELECT id, file_name FROM kb_revision_attachments WHERE revision_id = ? ORDER BY id');
    $stmt->execute([$revisionId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
