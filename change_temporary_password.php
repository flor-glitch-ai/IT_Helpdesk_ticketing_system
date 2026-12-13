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
    <title>Change Temporary Password | IT Helpdesk</title>
    <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>">
</head>
<body class="auth-body">
    <main class="form-card narrow">
        <h1>Change Temporary Password</h1>
        <?php if ($error): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <label>New password<input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
            <label>Confirm password<input type="password" name="confirm" autocomplete="new-password" minlength="12" maxlength="72" required></label>
            <button class="btn primary">Change Password</button>
        </form>
    </main>
</body>
</html>
