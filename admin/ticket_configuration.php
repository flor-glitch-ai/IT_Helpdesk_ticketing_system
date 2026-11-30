<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/ticket_configuration.php';
require_admin();
if (!ticket_configuration_enabled()) {
    http_response_code(404);
    exit('Ticket configuration is not enabled.');
}
$pdo = db();
$actor = (int) current_user()['id'];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post_text('action');
    try {
        if ($action === 'save_category') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $name = post_text('name');
            $description = post_text('description');
            if ($name === '' || strlen($name) > 50 || strlen($description) > 500) {
                throw new DomainException('Enter a valid name and description.');
            }
            $pdo->beginTransaction();
            if ($id) {
                $stmt = $pdo->prepare('SELECT name FROM ticket_categories WHERE id = ? FOR UPDATE');
                $stmt->execute([$id]);
                $previous = $stmt->fetchColumn();
                if ($previous === false) {
                    throw new DomainException('Category not found.');
                }
                $pdo->prepare('UPDATE ticket_categories SET name = ?, description = ?, is_active = ? WHERE id = ?')
                    ->execute([$name, $description, isset($_POST['active']) ? 1 : 0, $id]);
                // Ticket categories are stored as text in the shared legacy schema.
                if ($name !== $previous) {
                    $pdo->prepare('UPDATE tickets SET category = ?, updated_at = updated_at WHERE category = ?')
                        ->execute([$name, $previous]);
                }
            } else {
                $pdo->prepare('INSERT INTO ticket_categories (name, description) VALUES (?, ?)')->execute([$name, $description]);
                $id = (int) $pdo->lastInsertId();
            }
            log_audit($pdo, $actor, 'Ticket category saved', 'Category ' . $id);
            $pdo->commit();
        } elseif ($action === 'save_sla') {
            $values = [];
            foreach (priorities() as $priority) {
                $prefix = 'sla_' . strtolower($priority);
                $limits = ['options' => ['min_range' => 1, 'max_range' => 43200]];
                $response = filter_input(INPUT_POST, $prefix . '_response', FILTER_VALIDATE_INT, $limits);
                $resolution = filter_input(INPUT_POST, $prefix . '_resolution', FILTER_VALIDATE_INT, $limits);
                if (!$response || !$resolution || $response > $resolution) {
                    throw new DomainException('Enter valid targets. Response time must be at or below resolution time.');
                }
                $values[$prefix . '_response'] = $response;
                $values[$prefix . '_resolution'] = $resolution;
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
            foreach ($values as $key => $value) {
                $stmt->execute([$key, $value]);
            }
            log_audit($pdo, $actor, 'SLA thresholds updated', 'Response and resolution by priority');
            $pdo->commit();
        } else {
            throw new DomainException('Unknown action.');
        }
        flash('success', 'Ticket configuration saved.');
        redirect('ticket_configuration.php');
    } catch (DomainException | PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception instanceof DomainException ? $exception->getMessage() : 'Unable to save the configuration. Category names must be unique.';
    }
}
$categories = $pdo->query('SELECT c.*, (SELECT COUNT(*) FROM tickets WHERE category = c.name) AS ticket_count
    FROM ticket_categories c ORDER BY c.name')->fetchAll(PDO::FETCH_ASSOC);
$pageTitle = 'Ticket Categories and SLA';
require __DIR__ . '/../includes/header.php';
?>
<div class="admin-page">
    <div class="welcome-row"><h2>Ticket Categories and SLA</h2><a class="btn secondary" href="settings.php">System Settings</a></div>
    <?php if ($error): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <section class="form-card">
        <h3>New Ticket Category</h3>
        <form method="post" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_category">
            <label>Name<input name="name" maxlength="50" required></label>
            <label>Description<input name="description" maxlength="500"></label>
            <button class="btn primary">Add Category</button>
        </form>
    </section>
    <section class="form-card">
        <h3>Existing Categories</h3>
        <?php foreach ($categories as $category): ?>
            <form method="post" class="form-stack">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="save_category">
                <input type="hidden" name="id" value="<?= (int) $category['id'] ?>">
                <label>Name<input name="name" maxlength="50" value="<?= e($category['name']) ?>" required></label>
                <label>Description<input name="description" maxlength="500" value="<?= e($category['description']) ?>"></label>
                <label><input name="active" type="checkbox" <?= $category['is_active'] ? 'checked' : '' ?>> Available for new tickets</label>
                <p class="muted"><?= (int) $category['ticket_count'] ?> existing tickets</p>
                <button class="btn secondary">Save Category</button>
            </form>
        <?php endforeach; ?>
    </section>
    <section class="form-card">
        <h3>SLA Targets by Priority</h3>
        <p>Targets use elapsed minutes from submission. The first public technician reply completes the response target. The first resolution or closure completes the resolution target. Pending User does not pause the clock.</p>
        <form method="post" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_sla">
            <?php foreach (priorities() as $priority): ?>
                <fieldset>
                    <legend><?= e($priority) ?></legend>
                    <?php foreach (['response' => 'Response minutes', 'resolution' => 'Resolution minutes'] as $kind => $label): ?>
                        <label><?= e($label) ?><input type="number" min="1" max="43200" required
                            name="sla_<?= e(strtolower($priority) . '_' . $kind) ?>"
                            value="<?= e((string) ticket_sla_threshold($pdo, $priority, $kind)) ?>"></label>
                    <?php endforeach; ?>
                </fieldset>
            <?php endforeach; ?>
            <button class="btn primary">Save SLA Targets</button>
        </form>
    </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
