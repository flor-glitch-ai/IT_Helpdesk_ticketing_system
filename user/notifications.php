<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();
if (normalized_role() !== 'user') {
    http_response_code(403);
    exit('Access denied.');
}

$pdo    = db();
$user   = current_user();
$userId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'mark_read') {
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        if ($id) {
            $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?' . notification_visibility_condition())->execute([$id, $userId]);
        }
    } elseif ($action === 'mark_all_read') {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?' . notification_visibility_condition())->execute([$userId]);
        flash('success', 'All notifications marked as read.');
    }
    redirect('notifications.php');
}

$notifications = get_user_notifications($pdo, $userId, 100);
$unreadCount   = unread_notification_count($pdo, $userId);

$pageTitle = 'Notifications';
require __DIR__ . '/../includes/header.php';
?>

<div class="user-page">
    <section class="table-card">
        <div class="card-heading">
            <div>
                <span class="eyebrow">Inbox</span>
                <h2>Your Notifications</h2>
                <p><?= number_format($unreadCount) ?> unread notification(s)</p>
            </div>
            <?php if ($unreadCount > 0): ?>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="mark_all_read">
                    <button type="submit" class="btn secondary">Mark All as Read</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (!$notifications): ?>
            <p class="empty">No notifications yet.</p>
        <?php else: ?>
            <div class="notif-page-list">
                <?php foreach ($notifications as $n): ?>
                    <?php
                    $isUnread = (int) $n['is_read'] === 0;
                    $url = resolve_notification_url($pdo, $n, 'user');
                    ?>
                    <div class="notif-page-item <?= $isUnread ? 'unread' : '' ?>">
                        <div class="notif-page-body">
                            <div class="notif-item-top">
                                <strong><?= e($n['title'] ?? 'Notification') ?></strong>
                                <?php if ($isUnread): ?><span class="status in-progress">Unread</span><?php endif; ?>
                            </div>
                            <p><?= e($n['message'] ?? '') ?></p>
                            <small><?= e(!empty($n['created_at']) ? date('M j, Y g:i A', strtotime($n['created_at'])) : '') ?></small>
                        </div>
                        <div class="notif-page-actions">
                            <a href="<?= e($url) ?>" class="btn secondary">Open</a>
                            <?php if ($isUnread): ?>
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="mark_read">
                                    <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                                    <button type="submit" class="btn primary">Mark Read</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
