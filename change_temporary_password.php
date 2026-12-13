<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/login_verification.php';
require_once __DIR__ . '/includes/temporary_passwords.php';

header('Cache-Control: no-store');
$pending = $_SESSION['password_change'] ?? null;
if (!temporary_passwords_enabled() || !$pending || $pending['expires'] <= time()
    || empty($pending['otp_verified'])) {
    unset($_SESSION['password_change']);
    redirect(app_url('login.php'));
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $new = $_POST['password'] ?? null;
    $confirm = $_POST['confirm'] ?? null;
    if (!is_string($new) || strlen($new) < 12 || strlen($new) > 72 || str_contains($new, "\0") || $new !== $confirm) {
        $error = 'Enter a matching password between 12 and 72 bytes.';
    } else {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT u.id, u.email, u.password, CONCAT_WS(' ', u.first_name, u.last_name) AS full_name,
                r.name AS role, t.password_hash AS temporary_hash
                FROM users u JOIN roles r ON r.id = u.role_id JOIN user_temporary_passwords t ON u.id = t.user_id
                WHERE u.id = ? AND u.is_active = 1 AND t.expires_at > UNIX_TIMESTAMP() FOR UPDATE");
            $stmt->execute([$pending['id']]);
            $account = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$account || ($pending['email'] ?? null) !== $account['email'] || !hash_equals($pending['version'], temporary_password_version($account))
                || !in_array(normalized_role($account), ['user', 'it_staff', 'admin'], true)) {
                $pdo->rollBack();
                unset($_SESSION['password_change']);
                redirect(app_url('login.php'));
            }
            if (password_verify($new, $account['temporary_hash'])) {
                $pdo->rollBack();
                $error = 'Choose a password different from the temporary password.';
            } else {
                $account['password'] = password_hash($new, PASSWORD_DEFAULT);
                $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$account['password'], $account['id']]);
                $pdo->prepare('DELETE FROM user_temporary_passwords WHERE user_id = ?')->execute([$account['id']]);
                $pdo->commit();
                unset($account['temporary_hash']);
                log_audit($pdo, (int) $account['id'], 'Temporary password changed');
                complete_login($account, !empty($pending['otp_verified']));
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Temporary password update failed.');
            $error = 'The password could not be changed. Try again later.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Set Your New Password | IT Helpdesk</title>
    <link rel="stylesheet" href="<?= e(app_url('assets/css/login.css')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('assets/css/password-setup.css')) ?>">
    <script defer src="<?= e(app_url('assets/js/password-setup.js')) ?>"></script>
</head>
<body class="auth-body">
<div class="auth-layout password-setup">
    <div class="auth-art" aria-hidden="true"></div>
    <main class="auth-form-wrap">
        <header class="login-heading">
            <div class="auth-brand"><span class="brand-mark" aria-hidden="true">HD</span>IT HELPDESK</div>
            <h1>Set Your New Password</h1>
            <p>Replace your temporary password to secure your account and finish signing in.</p>
        </header>
        <?php if ($error): ?><div class="setup-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <?php foreach (['password' => 'New password', 'confirm' => 'Confirm password'] as $field => $label): ?>
            <div class="auth-field">
                <label for="<?= $field ?>"><?= $label ?></label>
                <div class="input-wrapper">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <rect x="5" y="10" width="14" height="11" rx="2"/>
                        <path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>
                    </svg>
                    <input type="password" id="<?= $field ?>" name="<?= $field ?>" autocomplete="new-password"
                           minlength="12" maxlength="72" required
                           aria-describedby="<?= $field === 'password' ? 'rules strength' : 'match' ?>">
                    <button type="button" class="password-toggle" aria-controls="<?= $field ?>"
                            aria-label="Show <?= strtolower($label) ?>" hidden>
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M2 12Q12 -3 22 12Q12 27 2 12Z"/><circle cx="12" cy="12" r="3"/>
                            <path class="slash" d="M3 3l18 18"/>
                        </svg>
                    </button>
                </div>
                <?php if ($field === 'password'): ?>
                    <div class="strength" hidden>
                        <span class="track" aria-hidden="true"></span>
                        <span id="strength" role="status">Strength</span>
                    </div>
                    <p id="rules">Use at least 12 characters and no more than 72 bytes. Some characters use multiple bytes. Choose a password different from your temporary one.</p>
                <?php else: ?>
                    <span id="match" role="status"></span>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <button type="submit" class="login-submit">Update Password &amp; Continue</button>
        </form>
    </main>
</div>
</body>
</html>
