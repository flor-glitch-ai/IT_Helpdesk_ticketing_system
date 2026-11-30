<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/admin_helpers.php';

require_admin();

$pdo       = db();
$user      = current_user();
$currentId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $settings = [
        'site_name'         => trim($_POST['site_name'] ?? 'IT Help Desk'),
        'support_email'     => trim($_POST['support_email'] ?? ''),
        'default_sla_hours' => (string) max(1, (int) ($_POST['default_sla_hours'] ?? 24)),
        'allow_attachments' => isset($_POST['allow_attachments']) ? '1' : '0',
    ];

    $stmt = $pdo->prepare('
        INSERT INTO system_settings (setting_key, setting_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ');
    foreach ($settings as $k => $v) {
        $stmt->execute([$k, $v]);
    }

    log_audit($pdo, $currentId, 'System settings updated', 'Updated global configuration');
    flash('success', 'System settings saved successfully.');
    redirect('settings.php');
}

$siteName        = get_system_setting($pdo, 'site_name', 'IT Help Desk');
$supportEmail    = get_system_setting($pdo, 'support_email', 'support@example.com');
$defaultSlaHours = get_system_setting($pdo, 'default_sla_hours', '24');
$allowAttach     = get_system_setting($pdo, 'allow_attachments', '1') === '1';

$auditLogs = $pdo->query("
    SELECT l.*, CONCAT_WS(' ', u.first_name, u.last_name) AS actor
    FROM audit_logs l
    LEFT JOIN users u ON u.id = l.user_id
    ORDER BY l.created_at DESC, l.id DESC
    LIMIT 40
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'System Settings';
require __DIR__ . '/../includes/header.php';
?>

<div class="admin-page">
    <section class="form-card">
        <div class="card-heading">
            <div>
                <span class="eyebrow">Configuration</span>
                <h2>System Settings</h2>
                <p>Configure global help desk preferences and SLA defaults.</p>
            </div>
        </div>

        <?php if (getenv('HELPDESK_TICKET_CONFIGURATION') === '1'): ?>
            <p><a class="text-link" href="ticket_configuration.php">Manage ticket categories and SLA targets</a></p>
        <?php endif; ?>
        <form method="POST" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="form-row">
                <label>
                    Help Desk Name
                    <input type="text" name="site_name" required value="<?= e($siteName) ?>">
                </label>
                <label>
                    Support Email
                    <input type="email" name="support_email" value="<?= e($supportEmail) ?>">
                </label>
            </div>

            <div class="form-row">
                <label>
                    Default SLA Deadline (Hours)
                    <input type="number" name="default_sla_hours" min="1" max="720" value="<?= e($defaultSlaHours) ?>">
                </label>
                <div style="display:flex;align-items:flex-end;padding-bottom:8px;">
                    <label class="checkbox-label">
                        <input type="checkbox" name="allow_attachments" value="1" <?= $allowAttach ? 'checked' : '' ?>>
                        Allow ticket file attachments
                    </label>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn primary">Save Settings</button>
            </div>
        </form>
    </section>

    <section class="table-card">
        <div class="card-heading">
            <div>
                <span class="eyebrow">Security &amp; Activity</span>
                <h2>Recent Audit Logs</h2>
                <p>Latest 40 system events recorded in the database.</p>
            </div>
        </div>

        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Action</th>
                        <th>Details</th>
                        <th>IP Address</th>
                        <th>Timestamp</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$auditLogs): ?>
                    <tr><td colspan="5" class="empty">No audit logs recorded yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($auditLogs as $log): ?>
                    <tr>
                        <td><strong><?= e(trim($log['actor'] ?? '') ?: 'System') ?></strong></td>
                        <td><span class="admin-role-badge"><?= e($log['action']) ?></span></td>
                        <td><?= e($log['details'] ?: '—') ?></td>
                        <td><?= e($log['ip_address'] ?: '—') ?></td>
                        <td><?= e(fmt_dt($log['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
