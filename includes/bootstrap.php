<?php
declare(strict_types=1);
require_once __DIR__ . '/functions.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    // Keep sessions separate from other helpdesk copies on the same host.
    $cookiePath = app_base_path() . '/';
    session_name('Helpdesk' . substr(hash('sha256', $cookiePath), 0, 16));
    session_set_cookie_params(['path' => $cookiePath]);
    session_start();
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/auth.php';
