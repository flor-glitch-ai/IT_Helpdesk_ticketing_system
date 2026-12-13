<?php

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/login_verification.php';
require_once __DIR__ . '/includes/temporary_passwords.php';

/**
 * Get the correct dashboard based on the user's role.
 */
function get_dashboard_path($user): ?string
{
    return in_array(normalized_role($user), ['admin', 'it_staff', 'user'], true)
        ? role_dashboard_path($user)
        : null;
}

/**
 * Redirect authenticated users to their dashboard.
 */
function redirect_user_to_dashboard($user): void
{
    $dashboard = get_dashboard_path($user);

    if ($dashboard !== null) {
        header('Location: ' . $dashboard);
        exit;
    }

    unset($_SESSION['user']);
}

header('Cache-Control: no-store');

/* Redirect logged-in users. */
$loggedInUser = current_user();

if ($loggedInUser) {
    redirect_user_to_dashboard($loggedInUser);
}

unset($_SESSION['pending_login'], $_SESSION['password_change']);
$error = '';

/* PROCESS LOGIN */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $password = $_POST['password'] ?? '';
    try {
        if (!login_attempt_allowed(db(), $email)) {
            http_response_code(429);
            header('Retry-After: 300');
            $error = 'Too many sign-in attempts. Try again in a few minutes.';
        }
    } catch (Throwable $exception) {
        http_response_code(503);
        error_log('Login throttling unavailable.');
        $error = 'Sign-in is temporarily unavailable.';
    }
    if ($error === '') {

        $stmt = db()->prepare("
            SELECT
                u.id,
                CONCAT(u.first_name, ' ', u.last_name) AS full_name,
                u.email,
                u.password,
                r.name AS role" . temporary_password_select() . "
            FROM users u
            LEFT JOIN roles r ON r.id = u.role_id
            WHERE u.email = ?
              AND u.is_active = 1
            LIMIT 1
        ");

        $stmt->execute([$email]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && is_string($password) && !str_contains($password, "\0")
            && password_verify($password, $user['temporary_hash'] ?? $user['password'])) {

            $dashboard = get_dashboard_path($user);

            if ($dashboard === null) {

                $error = 'Invalid account role. Contact your administrator.';

            } elseif (!empty($user['temporary_hash']) || login_otp_required()) {
                try {
                    $challenge = bin2hex(random_bytes(32));
                    $error = issue_login_code(db(), (int) $user['id'], $user['email'], $user['full_name'], $challenge) ?? '';
                    if ($error === '') {
                        session_regenerate_id(true);
                        unset($_SESSION['csrf_token']);
                        $_SESSION['pending_login'] = [
                            'id' => (int) $user['id'],
                            'challenge' => $challenge,
                            'email' => $user['email'],
                            'started_at' => time(),
                            'password_version' => temporary_password_version($user),
                        ];
                        redirect(app_url('verify_login.php'));
                    }
                } catch (Throwable $exception) {
                    error_log('Login verification is unavailable.');
                    $error = 'Verification is unavailable. Contact your administrator.';
                }
            } else {
                complete_login($user);
            }

        } else {

            $error = 'Incorrect email or password, or inactive account.';

        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="theme-color"
          content="#102744">

    <title>Sign In | IT Help Desk</title>

    <!-- LOGIN STYLESHEETS -->
    <link rel="stylesheet"
          href="<?= e(app_url('assets/css/base.css')) ?>">

    <link rel="stylesheet"
          href="<?= e(app_url('assets/css/login.css')) ?>">

</head>

<body class="auth-body">

<div class="auth-layout">

    <!-- BACKGROUND AND BRANDING -->
    <section class="auth-art"
             aria-label="IT Help Desk branding">

        <div class="auth-brand">

            <span class="brand-mark">HD</span>

            <div class="brand-text">

                <strong>IT HELP DESK</strong>

                <small>
                    TICKETING MANAGEMENT SYSTEM
                </small>

            </div>

        </div>

    </section>


    <!-- LOGIN SECTION -->
    <main class="auth-panel">

        <div class="auth-form-wrap">

            <!-- LOGIN HEADING -->
            <div class="login-heading">

                <span class="eyebrow">
                    WELCOME BACK
                </span>

                <h2>Sign In</h2>

                <p>
                    Sign in to continue.
                </p>

            </div>


            <!-- ERROR MESSAGE -->
            <?php if ($error): ?>

                <div class="alert error"
                     role="alert"
                     aria-live="polite">

                    <span class="alert-icon">!</span>

                    <?= e($error) ?>

                </div>

            <?php endif; ?>


            <!-- FLASH MESSAGE -->
            <?php show_flash(); ?>


            <!-- LOGIN FORM -->
            <form method="POST"
                  action=""
                  class="form-stack">

                <!-- CSRF TOKEN -->
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >


                <!-- EMAIL FIELD -->
                <div class="auth-field">

                    <label for="email">
                        Email Address
                    </label>

                    <div class="input-wrapper">

                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true">

                            <rect
                                x="3"
                                y="5"
                                width="18"
                                height="14"
                                rx="2"
                            />

                            <path d="m3 7 9 6 9-6"/>

                        </svg>

                        <input
                            id="email"
                            type="email"
                            name="email"
                            required
                            autocomplete="username"
                            placeholder="Enter your email"
                            value="<?= e($_POST['email'] ?? '') ?>"
                        >

                    </div>

                </div>


                <!-- PASSWORD FIELD -->
                <div class="auth-field">

                    <label for="password">
                        Password
                    </label>

                    <div class="password-field input-wrapper">

                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true">

                            <rect
                                x="3"
                                y="10"
                                width="18"
                                height="11"
                                rx="2"
                            />

                            <path d="M7 10V7a5 5 0 0 1 10 0v3"/>

                        </svg>

                        <input
                            id="password"
                            type="password"
                            name="password"
                            required
                            autocomplete="current-password"
                            placeholder="Enter your password"
                        >

                        <button
                            class="password-toggle"
                            type="button"
                            data-toggle-password
                            aria-controls="password"
                            aria-label="Show password"
                            aria-pressed="false">

                            Show

                        </button>

                    </div>

                </div>

                <p style="text-align:right; margin-top:.25rem;">
                    <a href="#" style="color:#60a5fa;" onclick="document.getElementById('forgot-modal').showModal(); return false;">Forgot password?</a>
                </p>

                <dialog id="forgot-modal" style="max-width:420px; width:90vw; background:#11273e; color:#fff; border:1px solid #1e3a5f; border-radius:12px; box-shadow:0 10px 30px rgba(0,0,0,.4); padding:1.5rem;">
                    <button type="button" onclick="this.closest('dialog').close()" style="position:absolute; top:.5rem; right:.75rem; background:none; border:none; color:#fff; font-size:1.2rem; cursor:pointer;">&times;</button>
                    <h3 style="margin:0 0 .5rem; display:flex; align-items:center; gap:.5rem;"> Password Recovery</h3>
                    <p style="color:#cbd5e1; margin:.5rem 0 1rem;">Contact your administrator to request a temporary password. After verification via email OTP, you must replace the temporary password on first login.</p>
                    <button type="button" onclick="this.closest('dialog').close()" style="background:#2563eb; color:#fff; border:none; padding:.5rem 1rem; border-radius:6px; cursor:pointer;">Understood</button>
                </dialog>
                <button
                    class="btn primary full login-submit"
                    type="submit">

                    <span>Sign In</span>

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true">

                        <path d="M5 12h14"/>
                        <path d="m13 6 6 6-6 6"/>

                    </svg>

                </button>

            </form>


            <!-- LOGIN FOOTER -->
            <div class="login-bottom">

                <div class="secure-note">

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true">

                        <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/>

                        <path d="m9 12 2 2 4-4"/>

                    </svg>

                    <span>Secure Login</span>

                </div>

                <p>
                    Need an account? Contact your administrator.
                </p>

            </div>

        </div>


        <!-- COPYRIGHT -->
        <div class="auth-copyright">

            &copy; <?= date('Y') ?> IT Help Desk.
            All rights reserved.

        </div>

    </main>

</div>


<!-- JAVASCRIPT -->
<script src="<?= e(app_url('assets/js/app.js')) ?>"></script>

</body>
</html>
