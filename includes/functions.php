<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function post_text(string $key): string
{
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
}

function text_preview(string $text, int $limit): string
{
    if (preg_match('/\A(.{0,' . $limit . '})./su', $text, $matches)) {
        return $matches[1] . '…';
    }
    return $text;
}

function format_ticket_description(?string $description): string
{
    $escaped = e($description);
    $formatted = preg_replace_callback('/\x60([^\x60\r\n]+)\x60|\*\*([^*\r\n]+)\*\*|(?<!\*)\*([^*\r\n]+)\*(?!\*)/',
        static function (array $match): string {
            if (isset($match[3]) && $match[3] !== '') {
                return '<em>' . $match[3] . '</em>';
            }
            if (isset($match[2]) && $match[2] !== '') {
                return '<strong>' . $match[2] . '</strong>';
            }
            return '<code>' . $match[1] . '</code>';
        }, $escaped);
    return nl2br($formatted ?? $escaped);
}

function app_base_path(): string
{
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
    $webDirectory = dirname($scriptName);
    $scriptDirectory = realpath(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $projectDirectory = dirname(__DIR__);

    // Remove the entry point's directory (admin, it_staff, user or api) from the URL.
    if ($scriptDirectory !== false && dirname($scriptDirectory) === $projectDirectory) {
        $webDirectory = dirname($webDirectory);
    }

    return str_starts_with($webDirectory, '/') ? rtrim($webDirectory, '/') : '';
}

function app_url(string $path): string
{
    return app_base_path() . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function show_flash(): void
{
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        echo '<div class="alert ' . e($f['type']) . '">' . e($f['message']) . '</div>';
        unset($_SESSION['flash']);
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        exit('Invalid form token. Go back, refresh the page, and try again.');
    }
}

function verify_ticket_post(): void
{
    verify_csrf();
    if (!empty($_FILES)) {
        http_response_code(415);
        exit('Ticket forms accept text only.');
    }
}

function log_history(PDO $pdo, int $ticketId, int $userId, string $field, ?string $old, ?string $new): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO ticket_history (ticket_id, changed_by, field_changed, old_value, new_value)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$ticketId, $userId, $field, $old, $new]);
}

function log_audit(PDO $pdo, ?int $userId, string $action, string $details = ''): void
{
    try {
        $stmt = $pdo->prepare('INSERT INTO audit_logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)');
        $stmt->execute([$userId, $action, $details, $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Throwable $e) {
        // Audit logging must not break the main user action.
        error_log('Audit log error: ' . $e->getMessage());
    }
}

function notify_user(PDO $pdo, int $userId, string $title, string $message): void
{
    try {
        $stmt = $pdo->prepare('INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)');
        $stmt->execute([$userId, $title, $message]);
    } catch (Throwable $e) {
        error_log('Notify error: ' . $e->getMessage());
    }
}

function notify_admins(PDO $pdo, string $title, string $message, ?int $excludeUserId = null): void
{
    try {
        $sql = "
            SELECT u.id
            FROM users u
            INNER JOIN roles r ON r.id = u.role_id
            WHERE LOWER(r.name) = 'admin' AND u.is_active = 1
        ";
        $admins = $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
        foreach ($admins as $adminId) {
            $aid = (int) $adminId;
            if ($excludeUserId !== null && $aid === $excludeUserId) {
                continue;
            }
            notify_user($pdo, $aid, $title, $message);
        }
    } catch (Throwable $e) {
        error_log('Notify admins error: ' . $e->getMessage());
    }
}

function notification_visibility_condition(): string
{
    return normalized_role() === 'user'
        ? " AND (title IS NULL OR (title NOT LIKE 'Knowledge Base revision %' AND title NOT LIKE 'SLA %'))"
        : '';
}

function unread_notification_count(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0' . notification_visibility_condition());
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

function get_user_notifications(PDO $pdo, int $userId, int $limit = 10): array
{
    $limit = max(1, min(100, $limit));
    $visible = notification_visibility_condition();
    $stmt = $pdo->prepare("
        SELECT id, user_id, title, message, is_read, created_at
        FROM notifications
        WHERE user_id = ? $visible
        ORDER BY created_at DESC, id DESC
        LIMIT $limit
    ");
    $stmt->execute([$userId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function resolve_notification_url(PDO $pdo, array $notification, string $role): string
{
    $base = match ($role) {
        'admin'    => app_url('admin/'),
        'it_staff' => app_url('it_staff/'),
        default    => app_url('user/'),
    };

    $text = ($notification['title'] ?? '') . ' ' . ($notification['message'] ?? '');
    if (preg_match('/\b(HD-\d{8}-[A-Z0-9]+)\b/i', $text, $m)) {
        $stmt = $pdo->prepare('SELECT id FROM tickets WHERE ticket_number = ? LIMIT 1');
        $stmt->execute([strtoupper($m[1])]);
        $ticketId = $stmt->fetchColumn();
        if ($ticketId) {
            return $base . 'ticket_view.php?id=' . (int) $ticketId;
        }
    }

    if (in_array($role, ['admin', 'it_staff'], true)
        && str_starts_with($notification['title'] ?? '', 'Knowledge Base revision ')
        && preg_match('/\ARevision #([0-9]+):/', $notification['message'] ?? '', $revision)) {
        return $base . 'knowledge_base.php?revision=' . (int) $revision[1];
    }

    if (stripos($text, 'approval') !== false && $role === 'admin') {
        return app_url('admin/approvals.php');
    }
    if (str_starts_with($notification['title'] ?? '', 'Maintenance ')
        && preg_match('/^Maintenance #([0-9]+):/', $notification['message'] ?? '', $maintenance)) {
        return $base . 'maintenance.php?id=' . (int)$maintenance[1];
    }
    if (stripos($text, 'maintenance') !== false && in_array($role, ['admin', 'it_staff'], true)) {
        return $base . 'maintenance.php';
    }

    return $base . 'notifications.php';
}

function get_system_setting(PDO $pdo, string $key, string $default = ''): string
{
    $stmt = $pdo->prepare('SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1');
    $stmt->execute([$key]);
    $val = $stmt->fetchColumn();
    return $val !== false && $val !== null ? (string) $val : $default;
}

function current_user(): ?array
{
    static $validated = false;
    if (empty($_SESSION['user'])) {
        return null;
    }
    if ($validated) {
        return $_SESSION['user'];
    }

    $now = time();
    $session = $_SESSION['user'];
    if ((getenv('HELPDESK_REQUIRE_OTP') !== '1' || !empty($session['otp_verified']))
        && $now - ($session['started_at'] ?? 0) <= 8 * 3600
        && $now - ($session['last_activity'] ?? 0) <= 30 * 60) {
        $stmt = db()->prepare("
            SELECT CONCAT(u.first_name, ' ', u.last_name) AS name, u.email, u.password, r.name AS role
            FROM users u JOIN roles r ON r.id = u.role_id
            WHERE u.id = ? AND u.is_active = 1
        ");
        $stmt->execute([(int) $session['id']]);
        $account = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($account && in_array(normalized_role($account), ['admin', 'it_staff', 'user'], true)
            && normalized_role($account) === normalized_role($session)
            && hash_equals($session['password_version'] ?? '', hash('sha256', $account['password']))) {
            $_SESSION['user']['name'] = $account['name'];
            $_SESSION['user']['email'] = $account['email'];
            // The background notification poll should not extend idle sessions.
            if (basename(dirname($_SERVER['SCRIPT_NAME'] ?? '')) !== 'api') {
                $_SESSION['user']['last_activity'] = $now;
            }
            $validated = true;
            return $_SESSION['user'];
        }
    }

    $_SESSION = [];
    session_regenerate_id(true);
    return null;
}

function normalized_role(?array $user = null): string
{
    $target = $user ?? current_user();
    $role = strtolower(trim((string) ($target['role'] ?? '')));
    return str_replace([' ', '-'], '_', $role);
}

function role_dashboard_path(?array $user = null): string
{
    $dashboards = [
        'admin'    => app_url('admin/dashboard.php'),
        'it_staff' => app_url('it_staff/dashboard.php'),
        'user'     => app_url('user/dashboard.php'),
    ];

    return $dashboards[normalized_role($user)] ?? app_url('login.php');
}

function is_admin(): bool
{
    return normalized_role() === 'admin';
}

function is_staff(): bool
{
    return in_array(normalized_role(), ['admin', 'it_staff'], true);
}

function ticket_statuses(): array
{
    return ['Submitted', 'Reviewed', 'Assigned', 'In Progress', 'Pending User', 'Resolved', 'Closed'];
}

function ticket_transition_allowed(string $from, string $to): bool
{
    if ($from === $to) {
        return true;
    }
    $transitions = [
        'Submitted' => ['Reviewed', 'Assigned', 'In Progress', 'Pending User', 'Resolved', 'Closed'],
        'Reviewed' => ['Assigned', 'In Progress', 'Pending User', 'Resolved', 'Closed'],
        'Assigned' => ['Reviewed', 'In Progress', 'Pending User', 'Resolved', 'Closed'],
        'In Progress' => ['Assigned', 'Pending User', 'Resolved', 'Closed'],
        'Pending User' => ['Assigned', 'In Progress', 'Resolved', 'Closed'],
        'Resolved' => ['Submitted', 'Assigned', 'In Progress', 'Closed'],
        'Closed' => ['Submitted', 'Assigned', 'In Progress'],
    ];
    return in_array($to, $transitions[$from] ?? [], true);
}

function priorities(): array
{
    return ['Low', 'Medium', 'High', 'Critical'];
}

function ticket_categories(): array
{
    return ['Hardware', 'Software', 'Network', 'Printer', 'Account Access', 'Other'];
}
