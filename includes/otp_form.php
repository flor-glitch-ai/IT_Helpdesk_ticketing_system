<?php
if (!isset($masked)) {
    http_response_code(404);
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verify your email | IT Helpdesk</title>
    <link rel="stylesheet" href="<?= e(app_url('assets/css/login.css')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('assets/css/otp.css')) ?>">
    <script defer src="<?= e(app_url('assets/js/otp.js')) ?>"></script>
</head>
<body class="auth-body">
<div class="auth-layout">
    <section class="auth-art" aria-label="IT Help Desk">
        <div class="auth-brand">
            <span class="brand-mark">HD</span>
            <div class="brand-text"><strong>IT HELP DESK</strong><small>TICKETING MANAGEMENT SYSTEM</small></div>
        </div>
    </section>
    <main class="auth-panel">
        <div class="auth-form-wrap otp">
            <small>IT HELPDESK &nbsp; / &nbsp; SIGN IN</small>
            <h1>Verify your email</h1>
            <p>Enter the six-digit code sent to <strong><?= e($masked) ?></strong>.</p>
            <?php if ($error): ?><p class="problem" role="alert"><?= e($error) ?></p>
            <?php elseif ($sent): ?><p role="status">A new code was sent. Use the latest email.</p><?php endif; ?>
            <form method="post" id="otp" data-life="<?= (int) $remaining ?>" data-wait="<?= (int) $cooldown ?>">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <label for="code">Verification code</label>
                <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code"
                       pattern="[0-9]{6}" required aria-describedby="expiry" placeholder="000000">
                <p id="expiry"><?= $remaining ? 'Codes expire after five minutes.' : 'Code unavailable. Request a new one.' ?></p>
                <button type="submit" id="verify">Verify code</button>
                <button name="action" value="resend" formnovalidate id="resend">Resend code</button>
                <span role="status" id="busy"></span>
            </form>
            <a href="<?= e(app_url('login.php')) ?>">&#8592; Back to login</a>
        </div>
    </main>
</div>
</body>
</html>
