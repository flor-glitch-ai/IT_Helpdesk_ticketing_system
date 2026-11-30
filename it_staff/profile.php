<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_login();
if (normalized_role() !== 'it_staff') {
    http_response_code(403);
    exit('Access denied.');
}

$pdo    = db();
$user   = current_user();
$userId = (int) $user['id'];
$error  = '';

$stmt = $pdo->prepare('SELECT id, first_name, last_name, email, password FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$profile) {
    http_response_code(404);
    exit('Account not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $first = trim($_POST['first_name'] ?? '');
        $last  = trim($_POST['last_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));

        if ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid first name, last name, and email.';
        } else {
            $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1');
            $dup->execute([$email, $userId]);
            if ($dup->fetchColumn()) {
                $error = 'That email address is already in use.';
            } else {
                $pdo->prepare('UPDATE users SET first_name = ?, last_name = ?, email = ? WHERE id = ?')
                    ->execute([$first, $last, $email, $userId]);
                $_SESSION['user']['name']  = $first . ' ' . $last;
                $_SESSION['user']['email'] = $email;
                log_audit($pdo, $userId, 'Profile updated', $email);
                flash('success', 'Profile updated.');
                redirect('profile.php');
            }
        }
    } elseif ($action === 'change_password') {
        $curr    = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!password_verify($curr, $profile['password'])) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($new) < 8) {
            $error = 'New password must be at least 8 characters.';
        } elseif ($new !== $confirm) {
            $error = 'New passwords do not match.';
        } else {
            $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
            log_audit($pdo, $userId, 'Password changed', 'IT Staff changed password');
            flash('success', 'Password changed successfully.');
            redirect('profile.php');
        }
    }
}

$pageTitle = 'My Profile';
require __DIR__ . '/../includes/header.php';
?>

<div class="staff-page">
    <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="reports-grid">
        <section class="form-card">
            <div class="card-heading">
                <div>
                    <span class="eyebrow">Account</span>
                    <h2>Personal Information</h2>
                    <p>Update your IT Staff profile information.</p>
                </div>
            </div>
            <form method="POST" class="form-stack">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="update_profile">
                <label>First Name<input type="text" name="first_name" required value="<?= e($profile['first_name']) ?>"></label>
                <label>Last Name<input type="text" name="last_name" required value="<?= e($profile['last_name']) ?>"></label>
                <label>Email Address<input type="email" name="email" required value="<?= e($profile['email']) ?>"></label>
                <div class="form-actions"><button type="submit" class="btn primary">Save Changes</button></div>
            </form>
        </section>

        <section class="form-card">
            <div class="card-heading">
                <div>
                    <span class="eyebrow">Security</span>
                    <h2>Change Password</h2>
                    <p>Use a strong password with at least 8 characters.</p>
                </div>
            </div>
            <form method="POST" class="form-stack">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="change_password">
                <label>Current Password<input type="password" name="current_password" required></label>
                <label>New Password<input type="password" name="new_password" minlength="8" required></label>
                <label>Confirm New Password<input type="password" name="confirm_password" minlength="8" required></label>
                <div class="form-actions"><button type="submit" class="btn primary">Update Password</button></div>
            </form>
        </section>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
