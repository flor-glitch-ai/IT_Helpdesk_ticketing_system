<?php
require_once __DIR__ . '/includes/bootstrap.php';
$user = current_user();
redirect($user ? role_dashboard_path($user) : '/erp-helpdesk/login.php');
