<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

function send_login_email(string $email, string $name, string $code): bool
{
    $sender = (string) getenv('HELPDESK_SMTP_USER');
    $password = (string) getenv('HELPDESK_SMTP_PASSWORD');
    if (!$password || !filter_var($sender, FILTER_VALIDATE_EMAIL) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    try {
        require_once __DIR__ . '/../vendor/autoload.php';
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->Port = 587;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->SMTPAuth = true;
        $mail->Timeout = 10;
        $mail->Username = $sender;
        $mail->Password = $password;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($sender, 'IT Helpdesk Ticketing System');
        $mail->addAddress($email);
        $mail->Subject = 'Verify your IT Helpdesk sign-in';
        $mail->isHTML(true);
        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $mail->Body = <<<HTML
        <div style="max-width:480px;margin:auto;font:16px/1.6 Arial;color:#122846">
          <div style="padding:20px;background:#0b1d33;color:white">IT Helpdesk Ticketing System</div>
          <div style="padding:20px;background:#eff6ff">
            <p>Hello {$safeName},</p><p>Enter this code to verify your sign-in.</p>
            <strong style="font-size:32px;letter-spacing:6px">{$code}</strong>
            <p>This code expires in five minutes. Never share it, even with IT staff.</p>
            <p>If you did not request it, contact your helpdesk immediately.</p>
          </div>
        </div>
        HTML;
        $mail->AltBody = "IT Helpdesk Ticketing System\nHello $name,\nYour code is $code. It expires in five minutes. "
            . 'Never share this code. Contact your helpdesk if you did not request it.';
        return $mail->send();
    } catch (Throwable $exception) {
        // SMTP diagnostics may contain private information.
        return false;
    }
}
