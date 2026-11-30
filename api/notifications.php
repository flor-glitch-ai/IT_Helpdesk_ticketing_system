<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if (current_user() === null) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$pdo    = db();
$user   = current_user();
$userId = (int) $user['id'];
$role   = normalized_role($user);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        echo json_encode(['error' => 'Invalid CSRF token']);
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'mark_read') {
        $notifId = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
        if ($notifId) {
            $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?' . notification_visibility_condition());
            $stmt->execute([$notifId, $userId]);
        }
    } elseif ($action === 'mark_all_read') {
        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0' . notification_visibility_condition());
        $stmt->execute([$userId]);
    }
}

$unreadCount = unread_notification_count($pdo, $userId);
$items = get_user_notifications($pdo, $userId, 10);

$formatted = array_map(static function (array $n) use ($pdo, $role): array {
    $ts = !empty($n['created_at']) ? strtotime($n['created_at']) : false;
    return [
        'id'         => (int) $n['id'],
        'title'      => (string) ($n['title'] ?? 'Notification'),
        'message'    => (string) ($n['message'] ?? ''),
        'is_read'    => (int) ($n['is_read'] ?? 0) === 1,
        'created_at' => $ts ? date('M j, g:i A', $ts) : '',
        'url'        => resolve_notification_url($pdo, $n, $role),
    ];
}, $items);

echo json_encode([
    'unread_count'  => $unreadCount,
    'notifications' => $formatted,
]);
