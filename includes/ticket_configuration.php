<?php
declare(strict_types=1);

function ticket_configuration_enabled(): bool
{
    return getenv('HELPDESK_TICKET_CONFIGURATION') === '1';
}

function ticket_sla_threshold(PDO $pdo, string $priority, string $kind): ?int
{
    $value = (int) get_system_setting($pdo, 'sla_' . strtolower($priority) . '_' . $kind, '0');
    return $value > 0 ? $value : null;
}
