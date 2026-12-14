<?php
declare(strict_types=1);

function complete_login(array $account): void
{
    session_regenerate_id(true);
    unset($_SESSION['pending_login'], $_SESSION['csrf_token']);
    if (!empty($account['temporary_hash'])) {
        unset($_SESSION['user']);
        $_SESSION['password_change'] = [
            'id' => (int) $account['id'],
            'expires' => time() + 600,
            'version' => temporary_password_version($account),
            'email' => $account['email'],
        ];
        redirect(app_url('change_temporary_password.php'));
    }
    unset($_SESSION['password_change']);
    $_SESSION['user'] = [
        'id' => (int) $account['id'],
        'name' => $account['full_name'],
        'email' => $account['email'],
        'role' => $account['role'],
        'started_at' => time(),
        'last_activity' => time(),
        'password_version' => hash('sha256', $account['password']),
    ];
    log_audit(db(), (int) $account['id'], 'Login', 'User logged in.');
    redirect(role_dashboard_path($account));
}

function login_attempt_allowed(PDO $pdo, string $email): bool
{
    if (getenv('HELPDESK_LOGIN_RATE_LIMIT') !== '1') {
        return true;
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $limits = [
        hash('sha256', "ip\0" . $ip) => 60,
        hash('sha256', "account-ip\0" . strtolower(substr($email, 0, 254)) . "\0" . $ip) => 12,
    ];
    $now = time();
    $pdo->beginTransaction();
    try {
        $allowed = consume_login_limits($pdo, $limits, 300);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    if (random_int(1, 100) === 1) {
        $cleanup = $pdo->prepare('DELETE FROM login_rate_limits WHERE window_started < ? LIMIT 1000');
        $cleanup->execute([$now - 86400]);
    }
    return $allowed;
}

function consume_login_limits(PDO $pdo, array $limits, int $seconds): bool
{
    $now = time();
    $allowed = true;
    $record = $pdo->prepare('INSERT INTO login_rate_limits (bucket, window_started, attempt_count) VALUES (?, ?, 1)
        ON DUPLICATE KEY UPDATE attempt_count = IF(window_started <= ?, 1, LEAST(attempt_count + 1, 1000)),
            window_started = IF(window_started <= ?, VALUES(window_started), window_started)');
    $read = $pdo->prepare('SELECT attempt_count FROM login_rate_limits WHERE bucket = ?');
    foreach ($limits as $bucket => $limit) {
        $record->execute([$bucket, $now, $now - $seconds, $now - $seconds]);
        $read->execute([$bucket]);
        $allowed = $allowed && (int) $read->fetchColumn() <= $limit;
        $read->closeCursor();
        if (!$allowed) {
            break;
        }
    }
    return $allowed;
}
