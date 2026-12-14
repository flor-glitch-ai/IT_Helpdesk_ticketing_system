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
    $brand = 'IT Help Desk Ticketing Management System';
    if ($reset) {
        $subject = 'IT Help Desk | Administrator password reset';
        $heading = 'Password Reset Successful';
        $message = 'An administrator reset your password. Your previous password is no longer valid.';
        $button = 'Sign In to Your Account';
        $passwordLabel = 'New temporary password';
        $warning = 'If you did not request this reset, contact your administrator immediately.';
    } else {
        $subject = 'Welcome to IT Help Desk';
        $heading = 'Welcome to Your New Workspace';
        $message = 'Your IT Help Desk account is ready. Use the details below to sign in for the first time.';
        $button = 'Access Your Account';
        $passwordLabel = 'Temporary password';
        $warning = 'If you were not expecting this account, contact your administrator.';
    }
    $instructions = 'Sign in within 24 hours. Before you can access your dashboard, you must replace this password with one that has at least 8 characters.';
    $tagline = 'Secure. Reliable. Connected.';
    $notice = 'This is an automated system-generated email.';
    $copyright = "\u{00A9} 2026 $brand.";
    $plain = <<<TEXT
    $brand

    $heading

    Hello $name,

    $message

    Registered email: $email
    Account role: $label
    $passwordLabel: $temporary

    $button: $url

    $instructions
    Never share your password.

    $warning
    Administrator: $contact

    IT HELP DESK
    $tagline
    $notice
    $copyright
    TEXT;

    [$name, $emailHtml, $label, $secret, $link, $admin] = array_map(
        static fn(#[SensitiveParameter] string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        [$name, $email, $label, $temporary, $url, $contact]
    );
    $html = <<<HTML
    <!doctype html>
    <html lang="en">
    <head>
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width,initial-scale=1">
      <title>$heading</title>
    </head>
    <body style="margin:0;padding:0;background-color:#f1f4f8">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f1f4f8">
    <tr><td align="center" style="padding:24px 10px">
      <!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff"
             style="max-width:600px;table-layout:fixed;border:1px solid #dce4ed;border-radius:16px;border-spacing:0">
        <tr><td bgcolor="#10263e" style="padding:23px 6%;border-radius:15px 15px 0 0;border-bottom:4px solid #3989ef;color:#ffffff;font-family:'Segoe UI',Arial,sans-serif">
          <div style="font-size:21px;line-height:26px;font-weight:700">IT Help Desk</div>
          <div style="font-size:13px;line-height:20px;color:#c2d4e9">Ticketing Management System</div>
        </td></tr>
        <tr><td style="padding:30px 6%;font-family:'Segoe UI',Arial,sans-serif;font-size:15px;line-height:23px;color:#344b62;overflow-wrap:anywhere;word-break:break-word">
          <h1 style="margin:0 0 20px;font-size:26px;line-height:32px;font-weight:700;color:#10263e">$heading</h1>
          <p style="margin:0 0 6px;font-weight:600;color:#10263e">Hello $name,</p>
          <p style="margin:0 0 20px">$message</p>
          <p style="margin:0 0 4px">Registered email &nbsp; <strong style="color:#10263e;display:inline-block;max-width:100%;word-break:break-all">$emailHtml</strong></p>
          <p style="margin:0 0 18px">Account role &nbsp; <strong style="color:#10263e">$label</strong></p>
          <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="table-layout:fixed">
            <tr><td bgcolor="#edf5ff" style="padding:15px 16px;border:1px solid #cee3fb;border-radius:9px">
              <div style="font:600 13px/20px 'Segoe UI',Arial,sans-serif;color:#235585">$passwordLabel</div>
              <code style="font:bold 16px/25px Consolas,'Courier New',monospace;color:#10263e;word-break:break-all">$secret</code>
            </td></tr>
          </table>
          <p style="margin:16px 0 20px;font-size:14px;line-height:21px">$instructions Never share your password.</p>
          <table role="presentation" cellpadding="0" cellspacing="0" border="0">
            <tr><td align="center" bgcolor="#175bb5" style="border-radius:8px;mso-padding-alt:13px 22px">
              <a href="$link" style="display:inline-block;padding:13px 22px;color:#ffffff;font:bold 15px/20px 'Segoe UI',Arial,sans-serif;text-decoration:none">$button</a>
            </td></tr>
          </table>
          <p style="margin:24px 0 0;padding-top:18px;border-top:1px solid #e2e8f0;font-size:13px;line-height:20px;color:#50657a">
            $warning<br>Administrator &nbsp; <a href="mailto:$admin" style="color:#175bb5;display:inline-block;max-width:100%;word-break:break-all">$admin</a>
          </p>
        </td></tr>
        <tr><td bgcolor="#10263e" align="center" style="padding:22px 5%;border-radius:0 0 15px 15px;color:#c2d4e9;font:12px/19px 'Segoe UI',Arial,sans-serif">
          <div style="color:#ffffff;font-size:14px;font-weight:700;letter-spacing:1.5px">IT HELP DESK</div>
          <div style="margin:3px 0 12px;color:#dfebfa;font-size:13px">$tagline</div>
          $notice<br>$copyright
        </td></tr>
      </table>
      <!--[if mso]></td></tr></table><![endif]-->
    </td></tr>
    </table>
    </body>
    </html>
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
