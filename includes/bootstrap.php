<?php
declare(strict_types=1);
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/attachment_storage.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    // Keep sessions separate from other helpdesk copies on the same host.
    $cookiePath = app_base_path() . '/';
    session_name('Helpdesk' . substr(hash('sha256', $cookiePath), 0, 16));
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'path' => $cookiePath,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/auth.php';

require_once __DIR__ . '/deployment_schema.php';

if (PHP_SAPI !== 'cli') {
    $required = helpdesk_enabled_web_schema($_SERVER['SCRIPT_NAME'] ?? '');
    if ($required) {
        $missing = helpdesk_missing_columns($required, helpdesk_schema_columns(db(), array_keys($required)));
        if ($missing) {
            error_log('Helpdesk feature schema missing: ' . implode(', ', $missing));
            http_response_code(503);
            header('Cache-Control: no-store');
            exit('This helpdesk feature is temporarily unavailable. Contact your administrator.');
        }
    }
}
