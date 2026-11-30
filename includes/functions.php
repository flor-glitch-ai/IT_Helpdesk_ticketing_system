<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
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
        http_response_code(419);
        exit('Invalid form token. Go back, refresh the page, and try again.');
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

function unread_notification_count(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

function get_user_notifications(PDO $pdo, int $userId, int $limit = 10): array
{
    $limit = max(1, min(100, $limit));
    $stmt = $pdo->prepare("
        SELECT id, user_id, title, message, is_read, created_at
        FROM notifications
        WHERE user_id = ?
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

    if (stripos($text, 'approval') !== false && $role === 'admin') {
        return app_url('admin/approvals.php');
    }
    if (stripos($text, 'maintenance') !== false && in_array($role, ['admin', 'it_staff'], true)) {
        return $base . 'maintenance.php';
    }

    return $base . 'notifications.php';
}

function get_system_setting(PDO $pdo, string $key, string $default = ''): string
{
    try {
        $stmt = $pdo->prepare('SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1');
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return $val !== false && $val !== null ? (string) $val : $default;
    } catch (Throwable $e) {
        return $default;
    }
}

function handle_ticket_attachment_upload(PDO $pdo, int $ticketId, int $userId, array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return 'File upload failed. Please try again.';
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        return 'Attachment must not exceed 5 MB.';
    }

    $originalName = basename((string) ($file['name'] ?? 'file'));
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'txt', 'doc', 'docx', 'csv', 'xlsx'];

    if (!in_array($ext, $allowed, true)) {
        return 'Invalid file type. Allowed: ' . implode(', ', $allowed) . '.';
    }

    $uploadDir = __DIR__ . '/../uploads/tickets';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        return 'Unable to prepare upload directory.';
    }

    $safeFilename = bin2hex(random_bytes(16)) . '.' . $ext;
    $destPath = $uploadDir . '/' . $safeFilename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return 'Unable to save uploaded attachment.';
    }

    $stmt = $pdo->prepare('
        INSERT INTO ticket_attachments (ticket_id, file_name, file_path, uploaded_by)
        VALUES (?, ?, ?, ?)
    ');
    $stmt->execute([$ticketId, $originalName, 'uploads/tickets/' . $safeFilename, $userId]);

    return null;
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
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

function priorities(): array
{
    return ['Low', 'Medium', 'High', 'Critical'];
}

function ticket_categories(): array
{
    return ['Hardware', 'Software', 'Network', 'Printer', 'Account Access', 'Other'];
}
