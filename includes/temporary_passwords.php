<?php
declare(strict_types=1);

function temporary_passwords_enabled(): bool
{
    return getenv('HELPDESK_TEMP_PASSWORDS') === '1';
}

function temporary_password_select(): string
{
    return temporary_passwords_enabled()
        ? ', (SELECT password_hash FROM user_temporary_passwords WHERE user_id = u.id AND expires_at > UNIX_TIMESTAMP()) AS temporary_hash'
        : ', NULL AS temporary_hash';
}

function issue_temporary_password(PDO $pdo, int $userId): string
{
    $password = bin2hex(random_bytes(16));
    $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
        ->execute([password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $userId]);
    $pdo->prepare('REPLACE INTO user_temporary_passwords (user_id, password_hash, expires_at) VALUES (?, ?, ?)')
        ->execute([$userId, password_hash($password, PASSWORD_DEFAULT), time() + 86400]);
    return $password;
}

function temporary_password_version(array $account): string
{
    return hash('sha256', $account['password'] . ($account['temporary_hash'] ?? ''));
}
