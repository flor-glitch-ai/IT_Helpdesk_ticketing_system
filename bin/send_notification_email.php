<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (getenv('HELPDESK_EMAIL_NOTIFICATIONS') !== '1') {
    fwrite(STDERR, "Enable email notifications before running this job.\n");
    exit(1);
}
$from = getenv('HELPDESK_MAIL_FROM');
$url = getenv('HELPDESK_PUBLIC_URL');
$urlParts = $url ? parse_url($url) : false;
if (!$from || !filter_var($from, FILTER_VALIDATE_EMAIL) || !$url || !filter_var($url, FILTER_VALIDATE_URL)
    || !$urlParts || !in_array($urlParts['scheme'] ?? '', ['http', 'https'], true)
    || isset($urlParts['user']) || isset($urlParts['query']) || isset($urlParts['fragment'])) {
    fwrite(STDERR, "Configure the sender and the application URL before running this job.\n");
    exit(1);
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = db();
$pdo->beginTransaction();
try {
    $baseline = $pdo->query('SELECT initial_notification_id FROM notification_email_baseline WHERE id = 1 FOR UPDATE')->fetchColumn();
    if ($baseline === false) {
        throw new LogicException('Email delivery migration is incomplete.');
    }
    $window = $pdo->prepare('SELECT n.id FROM notifications n LEFT JOIN notification_email_deliveries d ON d.notification_id = n.id
        WHERE n.id > ? AND d.notification_id IS NULL ORDER BY n.id LIMIT 200');
    $window->execute([$baseline]);
    $ids = $window->fetchAll(PDO::FETCH_COLUMN);
    if ($ids) {
        $enqueue = $pdo->prepare('INSERT INTO notification_email_deliveries (notification_id) VALUES (?)
            ON DUPLICATE KEY UPDATE notification_id = notification_email_deliveries.notification_id');
        foreach ($ids as $id) {
            $enqueue->execute([$id]);
        }
    }
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Unable to queue helpdesk notification mail.');
    exit(1);
}

$candidates = $pdo->query("SELECT notification_id FROM notification_email_deliveries
    WHERE status IN ('queued','failed') AND available_at <= CURRENT_TIMESTAMP AND attempts < 3
    ORDER BY notification_id LIMIT 200")->fetchAll(PDO::FETCH_COLUMN);
$claim = $pdo->prepare("UPDATE notification_email_deliveries SET status = 'sending', attempts = attempts + 1
    WHERE notification_id = ? AND status IN ('queued','failed') AND available_at <= CURRENT_TIMESTAMP AND attempts < 3");
$recipient = $pdo->prepare('SELECT u.email, r.name AS role, n.title
    FROM notifications n JOIN users u ON u.id = n.user_id JOIN roles r ON r.id = u.role_id
    WHERE n.id = ? AND u.is_active = 1');
$finish = $pdo->prepare('UPDATE notification_email_deliveries
    SET status = ?, available_at = DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 10 MINUTE)
    WHERE notification_id = ? AND status = ?');
$delivered = 0;
$failed = 0;
$skipped = 0;
foreach ($candidates as $id) {
    $claim->execute([$id]);
    if ($claim->rowCount() !== 1) {
        continue;
    }

    $recipient->execute([$id]);
    $account = $recipient->fetch(PDO::FETCH_ASSOC);
    $recipient->closeCursor();
    $role = $account ? normalized_role($account) : '';
    $internal = $account && (str_starts_with($account['title'] ?? '', 'Knowledge Base revision ') || str_starts_with($account['title'] ?? '', 'SLA '));
    if (!$account || !filter_var($account['email'], FILTER_VALIDATE_EMAIL)
        || !in_array($role, ['user', 'it_staff', 'admin'], true) || ($role === 'user' && $internal)) {
        $finish->execute(['skipped', $id, 'sending']);
        $skipped++;
        continue;
    }

    $accepted = @mail($account['email'], 'IT Helpdesk notification',
        "A notification is available in IT Helpdesk. Sign in to view it.\n\n" . rtrim($url, '/') . '/login.php',
        ['From' => $from]);
    $finish->execute([$accepted ? 'delivered' : 'failed', $id, 'sending']);
    if ($accepted) {
        $delivered++;
    } else {
        $failed++;
    }
}

echo "Notification emails accepted by transport: $delivered, failed: $failed, skipped: $skipped\n";
