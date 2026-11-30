<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/login_verification.php';
require_once __DIR__ . '/includes/temporary_passwords.php';

header('Cache-Control: no-store');
$pending = $_SESSION['pending_login'] ?? null;
if (!login_otp_required() || !$pending || time() - $pending['started_at'] >= 900) {
    unset($_SESSION['pending_login']);
    redirect(app_url('login.php'));
}

$stmt = db()->prepare("SELECT u.id, u.email, u.password, CONCAT_WS(' ', u.first_name, u.last_name) AS full_name, r.name AS role" . temporary_password_select() . "
    FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND u.is_active = 1");
$stmt->execute([$pending['id']]);
$account = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$account || !hash_equals($pending['password_version'], temporary_password_version($account))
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
            $error = issue_login_code(db(), $pending['id'], $account['email'], $pending['challenge']) ?? '';
            $sent = $error === '';
        } else {
            $code = is_string($_POST['code'] ?? null) ? trim($_POST['code']) : '';
            if (confirm_login_code(db(), $pending['id'], $pending['challenge'], $code)) {
                complete_login($account, true);
            }
            $error = 'The code is invalid, expired, or has no attempts remaining.';
        }
    } catch (Throwable $exception) {
        error_log('Login verification request failed.');
        $error = 'Verification is unavailable. Try again later.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verify Sign In | IT Helpdesk</title>
    <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>">
</head>
<body class="auth-body">
    <main class="form-card narrow">
        <h1>Verify Sign In</h1>
        <p>Enter the six-digit code sent to your email address.</p>
        <?php if ($error): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <?php if ($sent): ?><div class="alert success" role="status">A new code was sent.</div><?php endif; ?>
        <form method="post" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <label>Verification code
                <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
            </label>
            <button class="btn primary">Verify</button>
            <button class="btn secondary" name="action" value="resend" formnovalidate>Resend Code</button>
        </form>
        <a href="<?= e(app_url('login.php')) ?>">Return to Sign In</a>
    </main>
</body>
</html>
