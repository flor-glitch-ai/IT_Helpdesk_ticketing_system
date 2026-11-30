<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/admin_helpers.php';

require_admin();

$pdo       = db();
$user      = current_user();
$currentId = (int) $user['id'];
$error     = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_read') {
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        if ($id) {
            $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?')->execute([$id, $currentId]);
        }
        redirect('notifications.php');
    } elseif ($action === 'mark_all_read') {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$currentId]);
        flash('success', 'All notifications marked as read.');
        redirect('notifications.php');
    } elseif ($action === 'broadcast') {
        $target  = $_POST['target'] ?? 'all';
        $title   = trim($_POST['title'] ?? '');
        $message = trim($_POST['message'] ?? '');

        if ($title === '' || $message === '') {
            $error = 'Announcement title and message are required.';
        } else {
            $roleFilter = match ($target) {
                'it_staff' => "AND LOWER(r.name) = 'it_staff'",
                'user'     => "AND LOWER(r.name) = 'user'",
                default    => '',
            };
            $recipients = $pdo->query("
                SELECT u.id
                FROM users u
                INNER JOIN roles r ON r.id = u.role_id
                WHERE u.is_active = 1 $roleFilter
            ")->fetchAll(PDO::FETCH_COLUMN);

            foreach ($recipients as $rid) {
                notify_user($pdo, (int) $rid, $title, $message);
            }
            log_audit($pdo, $currentId, 'Announcement sent', "Target: $target | $title");
            flash('success', 'Announcement sent to ' . count($recipients) . ' active user(s).');
            redirect('notifications.php');
        }
    }
}

$notifications = get_user_notifications($pdo, $currentId, 100);
$unreadCount   = unread_notification_count($pdo, $currentId);

$pageTitle = 'Notifications';
require __DIR__ . '/../includes/header.php';
?>

<div class="admin-page">
    <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="form-card">
        <div class="card-heading">
            <div>
                <span class="eyebrow">Broadcast</span>
                <h2>Send Administrative Announcement</h2>
                <p>Notify active users, IT staff, or everyone in the system.</p>
            </div>
        </div>

        <form method="POST" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="broadcast">

            <div class="form-row">
                <label>
                    Recipients
                    <select name="target">
                        <option value="all">All Active Accounts</option>
                        <option value="it_staff">IT Staff Only</option>
                        <option value="user">Users / Requesters Only</option>
                    </select>
                </label>
                <label>
                    Announcement Title
                    <input type="text" name="title" required maxlength="255" placeholder="e.g. Scheduled System Maintenance">
                </label>
            </div>

            <label>
                Message
                <textarea name="message" rows="3" required placeholder="Write your announcement message..."></textarea>
            </label>

            <div class="form-actions">
                <button type="submit" class="btn primary">Send Announcement</button>
            </div>
        </form>
    </section>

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
            <p class="empty">No notifications found.</p>
        <?php else: ?>
            <div class="notif-page-list">
                <?php foreach ($notifications as $n): ?>
                    <?php
                    $isUnread = (int) $n['is_read'] === 0;
                    $url = resolve_notification_url($pdo, $n, 'admin');
                    ?>
                    <div class="notif-page-item <?= $isUnread ? 'unread' : '' ?>">
                        <div class="notif-page-body">
                            <div class="notif-item-top">
                                <strong><?= e($n['title'] ?? 'Notification') ?></strong>
                                <?php if ($isUnread): ?><span class="status in-progress">Unread</span><?php endif; ?>
                            </div>
                            <p><?= e($n['message'] ?? '') ?></p>
                            <small><?= e(fmt_dt($n['created_at'])) ?></small>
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
