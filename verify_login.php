<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/login_verification.php';
require_once __DIR__ . '/includes/temporary_passwords.php';

header('Cache-Control: no-store');
$pending = $_SESSION['pending_login'] ?? null;
if (!$pending || time() - $pending['started_at'] >= 900) {
    unset($_SESSION['pending_login']);
    redirect(app_url('login.php'));
}

$stmt = db()->prepare("SELECT u.id, u.email, u.password, CONCAT_WS(' ', u.first_name, u.last_name) AS full_name, r.name AS role" . temporary_password_select() . "
    FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND u.is_active = 1");
$stmt->execute([$pending['id']]);
$account = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$account || ($pending['email'] ?? null) !== $account['email']
    || (!login_otp_required() && empty($account['temporary_hash'])) || !hash_equals($pending['password_version'], temporary_password_version($account))
    || !in_array(normalized_role($account), ['user', 'it_staff', 'admin'], true)) {
    unset($_SESSION['pending_login']);
    redirect(app_url('login.php'));
}
$error = '';
$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        if (($_POST['action'] ?? '') === 'resend') {
            $replacement = bin2hex(random_bytes(32));
            $error = issue_login_code(db(), $pending['id'], $account['email'], $account['full_name'], $replacement) ?? '';
            $sent = $error === '';
            if ($sent) {
                $_SESSION['pending_login']['challenge'] = $pending['challenge'] = $replacement;
            }
        } else {
            $code = is_string($_POST['code'] ?? null) ? trim($_POST['code']) : '';
            if (confirm_login_code(db(), $pending['id'], $pending['challenge'], $code)) {
                complete_login($account, true);
            }
            $error = 'The code is invalid, expired, or has no attempts remaining.';
        }
    } catch (OverflowException $exception) {
        http_response_code(429);
        $error = 'Too many attempts. Wait 15 minutes, then sign in again.';
    } catch (Throwable $exception) {
        error_log('Login verification request failed.');
        $error = 'Verification is unavailable. Try again later.';
    }
}

$stmt = db()->prepare('SELECT challenge, issued_at, expires_at, attempts_left, window_start, issue_count
    FROM login_verification WHERE user_id = ?');
$stmt->execute([$pending['id']]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
$now = time();
$remaining = $row && $row['attempts_left'] && hash_equals($row['challenge'], hash('sha256', $pending['challenge']))
    ? max(0, $row['expires_at'] - $now) : 0;
$cooldown = $row ? max(0, $row['issued_at'] + 60 - $now,
    $row['issue_count'] >= 4 ? $row['window_start'] + 900 - $now : 0) : 0;
[$local, $domain] = explode('@', $account['email'], 2);
$masked = (strlen($local) > 1 ? $local[0] : '') . '***@' . $domain;
require __DIR__ . '/includes/otp_form.php';
