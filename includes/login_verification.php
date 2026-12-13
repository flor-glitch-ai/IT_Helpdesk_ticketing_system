<?php
declare(strict_types=1);

function login_otp_required(): bool
{
    return getenv('HELPDESK_REQUIRE_OTP') === '1';
}

function login_code_hash(int $userId, string $challenge, string $code): string
{
    $key = (string) getenv('HELPDESK_OTP_KEY');
    if (strlen($key) < 32) {
        throw new RuntimeException('Missing verification key.');
    }
    return hash_hmac('sha256', "$userId:$challenge:$code", $key);
}

function issue_login_code(PDO $pdo, int $userId, string $email, string $name, string $challenge): ?string
{
    require_once __DIR__ . '/otp_mailer.php';
    $code = sprintf('%06d', random_int(0, 999999));
    $hash = login_code_hash($userId, $challenge, $code);

    $pdo->beginTransaction();
    try {
        // Lock the account so two browser sessions cannot issue codes concurrently.
        $account = $pdo->prepare('SELECT email FROM users WHERE id = ? AND is_active = 1 FOR UPDATE');
        $account->execute([$userId]);
        if ($account->fetchColumn() !== $email) {
            $pdo->rollBack();
            return 'Sign in again to continue.';
        }

        $stmt = $pdo->prepare('SELECT issued_at, window_start, issue_count FROM login_verification WHERE user_id = ?');
        $stmt->execute([$userId]);
        $previous = $stmt->fetch(PDO::FETCH_ASSOC);
        $now = time();
        $window = $previous && $now - (int) $previous['window_start'] < 900 ? (int) $previous['window_start'] : $now;
        $count = $previous && $window === (int) $previous['window_start'] ? (int) $previous['issue_count'] : 0;
        if ($previous && ($now - (int) $previous['issued_at'] < 60 || $count >= 4)) {
            $pdo->rollBack();
            return 'Please wait before requesting another code.';
        }

        $pdo->prepare('REPLACE INTO login_verification
            (user_id, challenge, code_hash, expires_at, attempts_left, issued_at, window_start, issue_count)
            VALUES (?, ?, ?, ?, 0, ?, ?, ?)')
            ->execute([$userId, hash('sha256', $challenge), $hash, $now + 300, $now, $window, $count + 1]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    // Only activate this specific challenge after SMTP accepts the message.
    if (!send_login_email($email, $name, $code)) {
        return 'Email delivery failed. Wait a minute and try again or contact support.';
    }
    $activate = $pdo->prepare('UPDATE login_verification SET attempts_left = 5
        WHERE user_id = ? AND challenge = ? AND expires_at > ?');
    $activate->execute([$userId, hash('sha256', $challenge), time()]);
    return $activate->rowCount() === 1 ? null : 'Request a new code to continue.';
}

function confirm_login_code(PDO $pdo, int $userId, string $challenge, string $code): bool
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT challenge, code_hash, expires_at, attempts_left
            FROM login_verification WHERE user_id = ? FOR UPDATE');
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int) $row['expires_at'] <= time() || (int) $row['attempts_left'] < 1
            || !hash_equals($row['challenge'], hash('sha256', $challenge))) {
            $pdo->commit();
            return false;
        }

        // Reissuing a challenge must not reset the account's guess budget.
        if (!consume_login_limits($pdo, [hash('sha256', 'otp-verify:' . $userId) => 10], 900)) {
            $pdo->commit();
            throw new OverflowException('Verification limit reached.');
        }
        $valid = preg_match('/\A[0-9]{6}\z/', $code) && hash_equals($row['code_hash'], login_code_hash($userId, $challenge, $code));
        $remaining = $valid ? 0 : (int) $row['attempts_left'] - 1;
        $pdo->prepare('UPDATE login_verification SET attempts_left = ? WHERE user_id = ?')->execute([$remaining, $userId]);
        $pdo->commit();
        return (bool) $valid;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function complete_login(array $account, bool $otpVerified = false): void
{
    if ((login_otp_required() || !empty($account['temporary_hash'])) && !$otpVerified) {
        unset($_SESSION['password_change'], $_SESSION['pending_login']);
        redirect(app_url('login.php'));
    }
    session_regenerate_id(true);
    unset($_SESSION['pending_login'], $_SESSION['csrf_token']);
    if (!empty($account['temporary_hash'])) {
        unset($_SESSION['user']);
        $_SESSION['password_change'] = [
            'id' => (int) $account['id'],
            'expires' => time() + 600,
            'version' => temporary_password_version($account),
            'email' => $account['email'],
            'otp_verified' => $otpVerified,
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
        'otp_verified' => $otpVerified,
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
