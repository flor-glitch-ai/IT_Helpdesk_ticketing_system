<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

// Only internal stage labels and three-digit SMTP status codes belong in the log.
function account_mail_failure(string $stage, string $code = ''): bool
{
    $status = preg_match('/^[45][0-9]{2}$/D', $code) ? " smtp=$code" : '';
    error_log("Account email failed: stage=$stage$status");
    return false;
}

function send_temporary_password_email(
    string $email, string $name, string $role, #[SensitiveParameter] string $temporary, bool $reset
): bool {
    $base = rtrim(trim((string) getenv('HELPDESK_PUBLIC_URL')), '/');
    // WSL forwarding can reach Apache on a non-loopback interface. Never
    // interpolate request headers into a password email's destination URL.
    if ($base === '' && (in_array($_SERVER['SERVER_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        || in_array(strtolower($_SERVER['HTTP_HOST'] ?? ''), ['localhost', 'localhost:80'], true))) {
        $base = 'http://localhost' . app_base_path();
    }
    $parts = parse_url($base);
    $local = in_array($parts['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true);
    if (!filter_var($base, FILTER_VALIDATE_URL) || !in_array($parts['scheme'] ?? '', $local ? ['http', 'https'] : ['https'], true)
        || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts ?: []))) {
        return account_mail_failure('public_url');
    }
    $url = $base . '/login.php';
    $contact = getenv('HELPDESK_ADMIN_EMAIL') ?: getenv('HELPDESK_SMTP_USER');
    if (!filter_var($contact, FILTER_VALIDATE_EMAIL)) {
        return account_mail_failure('administrator_address');
    }
    $label = ['admin' => 'Administrator', 'it_staff' => 'IT Staff', 'user' => 'Employee'][strtolower($role)] ?? $role;
    if ($reset) {
        $subject = 'IT Help Desk | Administrator password reset';
        $heading = 'Your password has been reset';
        $message = 'An administrator reset your password. Your previous password no longer works.';
        $warning = 'If you did not request this reset, contact your administrator immediately.';
    } else {
        $subject = 'Welcome to IT Help Desk';
        $heading = 'Welcome to your account';
        $message = 'Your IT Help Desk account has been created. Use the details below for your first sign-in.';
        $warning = 'If you were not expecting this account, contact your administrator.';
    }
    $instructions = 'Sign in within 24 hours. You must replace this temporary password with a new password of at least 8 characters before accessing your dashboard.';
    $footer = 'Automated message from IT Help Desk. Never share your password or forward this email.';
    $plain = <<<TEXT
    IT Help Desk
    $heading

    Hello $name,

    $message
    Registered email: $email
    Role: $label
    Temporary password: $temporary

    $instructions
    Sign In: $url

    $warning
    Administrator: $contact

    $footer
    TEXT;

    [$name, $emailHtml, $label, $secret, $link, $admin] = array_map(
        static fn(#[SensitiveParameter] string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        [$name, $email, $label, $temporary, $url, $contact]
    );
    $html = <<<HTML
    <!doctype html>
    <html lang="en"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head>
    <body style="margin:0;background:#edf2f7">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#edf2f7">
    <tr><td align="center" style="padding:24px 10px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;font:15px/1.55 Arial,sans-serif;color:#263f56">
    <tr><td style="background:#10263e;color:#fff;padding:18px 24px;font-size:19px;font-weight:bold">IT Help Desk</td></tr>
    <tr><td style="padding:24px;word-break:break-word">
    <h1 style="font-size:23px;line-height:1.25;color:#10263e;margin:0 0 18px">$heading</h1>
    <p>Hello $name,</p><p>$message</p>
    <p><b>Registered email</b><br>$emailHtml<br><b>Role</b> &nbsp; $label</p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
    <td style="padding:14px;background:#edf5ff;border-left:4px solid #32669b;color:#10263e">
    <b>Temporary password</b><br><code style="font:16px/1.6 monospace;word-break:break-all">$secret</code></td>
    </tr></table>
    <p>$instructions</p>
    <a href="$link" style="display:inline-block;background:#10263e;color:#fff;padding:12px 30px;border-radius:6px;text-decoration:none;font-weight:bold">Sign In</a>
    <p style="margin:22px 0 0">$warning<br>Administrator: <a style="color:#21578d" href="mailto:$admin">$admin</a></p>
    </td></tr>
    <tr><td style="border-top:1px solid #dce4ec;padding:16px 24px;color:#52667a;font-size:13px">$footer</td></tr>
    </table></td></tr></table></body></html>
    HTML;
    return send_helpdesk_email($email, $subject, $html, $plain);
}

function send_helpdesk_email(string $email, string $subject, #[SensitiveParameter] string $html, #[SensitiveParameter] string $plain): bool
{
    $sender = (string) getenv('HELPDESK_SMTP_USER');
    $password = (string) getenv('HELPDESK_SMTP_PASSWORD');
    if (!$password || !filter_var($sender, FILTER_VALIDATE_EMAIL)) {
        return account_mail_failure('smtp_configuration');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return account_mail_failure('recipient_address');
    }
    $stage = 'phpmailer_initialization';
    try {
        require_once __DIR__ . '/../vendor/autoload.php';
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->Port = 587;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->SMTPAuth = true;
        $mail->Timeout = 30;
        $mail->Username = $sender;
        $mail->Password = $password;
        $mail->CharSet = 'UTF-8';
        $stage = 'message_setup';
        $mail->setFrom($sender, 'IT Help Desk');
        $mail->addAddress($email);
        $mail->Subject = $subject;
        $mail->isHTML(true);
        $mail->Body = $html;
        $mail->AltBody = $plain;
        $stage = 'smtp_connect_or_tls';
        if (!$mail->smtpConnect()) {
            return account_mail_failure($stage);
        }
        $stage = 'smtp_submission';
        return $mail->send() || account_mail_failure($stage);
    } catch (Throwable $exception) {
        $code = isset($mail) ? (string) ($mail->getSMTPInstance()->getError()['smtp_code'] ?? '') : '';
        if (in_array($code, ['534', '535', '538'], true)
            || str_contains($exception->getMessage(), 'Could not authenticate')) {
            $stage = 'smtp_authentication';
        }
        return account_mail_failure($stage, $code);
    }
}
