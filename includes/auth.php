<?php
declare(strict_types=1);

function require_login(): void
{
    if (current_user() === null) {
        flash('error', 'Please log in to continue.');
        redirect(app_url('login.php'));
    }
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        http_response_code(403);
        exit('Access denied. Administrator permission is required.');
    }
}

function require_staff(): void
{
    require_login();
    if (!is_staff()) {
        http_response_code(403);
        exit('Access denied. IT staff permission is required.');
    }
}
