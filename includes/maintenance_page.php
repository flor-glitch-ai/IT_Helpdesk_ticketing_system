<?php
declare(strict_types=1);
if (!isset($maintenanceRole)) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/bootstrap.php';
require_login();
$user = current_user();
if (normalized_role($user) !== $maintenanceRole) {
    http_response_code(403);
    exit('Access denied.');
}
require_once __DIR__ . '/maintenance.php';
header('Cache-Control: no-store');
$pdo = db();
if (!maintenance_ready($pdo)) {
    http_response_code(503);
    exit('Maintenance scheduling is temporarily unavailable.');
}
$admin = $maintenanceRole === 'admin';
$employee = $maintenanceRole === 'user';
$recordId = filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
if (isset($_GET['id']) && (!$recordId || $recordId < 1)) {
    http_response_code(404);
    exit('Maintenance not found.');
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($employee) {
        http_response_code(403);
        exit('Read-only schedule.');
    }
    verify_csrf();
    if ($_FILES || ($recordId && post_text('id') !== (string)$recordId)) {
        http_response_code(400);
        exit('Invalid request.');
    }
    try {
        $saved = maintenance_apply($pdo,$user);
        flash('success','Maintenance record updated.');
        redirect('maintenance.php?id=' . $saved);
    } catch (DomainException $ex) {
        if ($ex->getCode() === 403) {
            http_response_code(403);
            exit('Access denied.');
        }
        http_response_code($ex->getCode() ?: 422);
        $error = $ex->getMessage();
    } catch (Throwable $ex) {
        $duplicate = $ex instanceof PDOException && ($ex->errorInfo[1] ?? null) === 1062;
        http_response_code($duplicate ? 409 : 500);
        $error = $duplicate ? 'This schedule has already been saved.' : 'Could not save the change. Refresh and try again.';
        if (!$duplicate) error_log('Maintenance update failed.');
    }
}
$filters = [];
if (!$recordId) {
    foreach (['status','date','staff'] as $field) {
        if (!isset($_GET[$field]) || $_GET[$field] === '') continue;
        $value = $_GET[$field];
        try {
            if (!is_string($value)
                || ($field === 'status' && !in_array($value,MAINTENANCE_STATES,true))
                || ($field === 'staff' && (!$admin || !ctype_digit($value)))) {
                throw new DomainException('Invalid filter.');
            }
            $filters[$field] = $field === 'date' ? maintenance_date($value) : $value;
        } catch (DomainException $ex) {
            http_response_code(400);
            exit('Invalid schedule filter.');
        }
    }
}
$records = maintenance_rows($pdo,$user,$recordId,null,$filters);
$record = $recordId ? ($records[0] ?? null) : null;
if ($recordId && !$record) {
    http_response_code(404);
    exit('Maintenance not found.');
}
$history = [];
if ($record && !$employee) {
    $events = $pdo->prepare("SELECT h.*, CONCAT_WS(' ',u.first_name,u.last_name) AS actor
        FROM maintenance_history h JOIN users u ON u.id=h.actor_id WHERE maintenance_id=? ORDER BY h.id DESC");
    $events->execute([$recordId]);
    $history = $events->fetchAll();
}
$actions = $record ? maintenance_actions($maintenanceRole,$record['state']) : ($admin ? ['create'=>'Schedule maintenance'] : []);
if ($admin) {
    $staff = $pdo->query("SELECT u.id, CONCAT_WS(' ',u.first_name,u.last_name) AS name FROM users u JOIN roles r ON r.id=u.role_id
        WHERE u.is_active=1 AND LOWER(REPLACE(REPLACE(TRIM(r.name),' ','_'),'-','_'))='it_staff' ORDER BY name")->fetchAll();
    if (!$record) $assets = $pdo->query('SELECT id,asset_id,name FROM assets ORDER BY asset_id')->fetchAll();
    if ($actions) $tickets = $pdo->query('SELECT id,ticket_number,title FROM tickets ORDER BY id DESC')->fetchAll();
}
$pageTitle = $employee ? 'Maintenance announcements' : ($admin ? 'Maintenance management' : 'My maintenance');
require __DIR__ . '/header.php';
?>
<div class="maintenance">
    <div class="mt-bar">
        <h2><?= e($pageTitle) ?></h2>
        <?php if ($record): ?><a class="text-link" href="maintenance.php">&larr; Schedule</a>
        <?php elseif ($admin): ?><button class="btn primary" data-open="mt-create">+ Schedule maintenance</button><?php endif; ?>
    </div>
    <?php if ($error): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if (!$record): ?>
        <form method="get" class="mt-filters">
            <label>Status<select name="status"><option value="">All statuses</option>
                <?php foreach (MAINTENANCE_STATES as $state): ?>
                    <option <?= ($filters['status'] ?? '') === $state ? 'selected' : '' ?>><?= e($state) ?></option>
                <?php endforeach; ?>
            </select></label>
            <?php if ($admin): ?>
                <label>Assigned to<select name="staff"><option value="">All staff</option>
                    <?php foreach ($staff as $member): ?>
                        <option value="<?= (int)$member['id'] ?>" <?= ($filters['staff'] ?? '') === (string)$member['id'] ? 'selected' : '' ?>><?= e($member['name']) ?></option>
                    <?php endforeach; ?>
                </select></label>
            <?php endif; ?>
            <label>Scheduled date<input type="date" name="date" value="<?= e($filters['date'] ?? '') ?>"></label>
            <button class="btn primary">Filter</button>
            <?php if ($filters): ?><a class="btn secondary" href="maintenance.php">Clear</a><?php endif; ?>
        </form>
    <?php endif; ?>
    <section class="mt-panel">
        <?php if (!$records): ?><p class="muted">No maintenance matches this schedule.</p><?php endif; ?>
        <?php foreach ($records as $item):
            $color = match ($item['state']) {
                'Completed'=>'resolved', 'Cancelled'=>'closed', 'Overdue','Rescheduled'=>'pending', default=>'in-progress'
            }; ?>
            <div class="mt-row">
                <div>
                    <?php if ($record): ?><h3><?= e($employee ? $item['announcement'] : $item['title']) ?></h3>
                    <?php else: ?><a class="text-link" href="?id=<?= (int)$item['id'] ?>"><?= e($employee ? $item['announcement'] : $item['title']) ?></a><?php endif; ?>
                    <?php if (!$employee): ?><small><?= e($item['maintenance_type']) ?> &middot; <?= e($item['staff_name'] ?: 'Unassigned') ?></small><?php endif; ?>
                </div>
                <strong><?= e(maintenance_when($item)) ?></strong>
                <span class="status-badge status-<?= $color ?>"><?= e($item['state']) ?></span>
            </div>
        <?php endforeach; ?>
        <?php if ($record && !$employee): ?>
            <p class="mt-text"><?= e($record['description']) ?></p>
            <div class="mt-info">
                <?php if ($record['asset_code']): ?><span>Asset &middot; <?= e($record['asset_code'].' '.$record['asset_name']) ?></span><?php endif; ?>
                <?php if ($admin && $record['cost'] !== null): ?><span>Estimated cost &middot; <?= e($record['cost']) ?></span><?php endif; ?>
                <?php if ($record['ticket_id']): ?><a class="text-link" href="ticket_view.php?id=<?= (int)$record['ticket_id'] ?>">Ticket <?= e($record['ticket_number']) ?> &rarr;</a><?php endif; ?>
                <?php if ($record['completed_date']): ?><span>Completed <?= e($record['completed_date']) ?></span><?php endif; ?>
            </div>
            <?php if ($admin): ?><p class="muted">Audience &middot; <?= e($record['audience'] ?? 'Private') ?> <?= e($record['announcement']) ?></p><?php endif; ?>
            <?php if ($actions): ?>
                <div class="mt-actions">
                    <?php foreach ($actions as $key=>$label): ?>
                        <button class="btn <?= $key==='cancel' ? 'danger' : (in_array($key,['assign','start','complete'],true) ? 'primary' : 'secondary') ?>" data-open="mt-<?= $key ?>"><?= e($label) ?></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php if ($record && !$employee): ?>
        <section class="mt-panel">
            <h3>Progress and history</h3>
            <?php if (!$history): ?><p class="muted">No updates yet.</p><?php endif; ?>
            <?php foreach ($history as $event): ?>
                <div class="mt-event">
                    <strong><?= e(ucfirst($event['action'])) ?> &middot; <?= e($event['previous_status'] ? $event['previous_status'].' ? ' : '') ?><?= e($event['new_status']) ?></strong>
                    <small><?= e($event['actor']) ?> &middot; <?= e($event['created_at']) ?> PHT</small>
                    <?php foreach (['findings'=>'Findings','work_performed'=>'Work performed','notes'=>'Notes'] as $key=>$caption): ?>
                        <?php if ($event[$key] !== '' && $event[$key] !== null): ?><p class="mt-text"><b><?= $caption ?></b> &middot; <?= e($event[$key]) ?></p><?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
    <?php foreach ($actions as $action=>$label): ?>
        <dialog class="confirm-dialog mt-dialog" id="mt-<?= $action ?>" aria-labelledby="heading-<?= $action ?>">
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="<?= $action ?>">
                <header class="mt-bar"><h3 id="heading-<?= $action ?>"><?= e($label) ?></h3><button type="button" data-close aria-label="Close">&times;</button></header>
                <div class="mt-body">
                    <?php if ($record): ?>
                        <input type="hidden" name="id" value="<?= (int)$recordId ?>">
                        <input type="hidden" name="version" value="<?= (int)$record['version'] ?>">
                        <strong><?= e($record['title']) ?></strong>
                    <?php else: ?>
                        <input type="hidden" name="submission_key" value="<?= bin2hex(random_bytes(16)) ?>">
                        <label>Maintenance title (internal)<input name="title" required maxlength="150"></label>
                        <label>Description (internal)<textarea name="description" rows="3" required maxlength="5000"></textarea></label>
                        <div class="mt-pair">
                            <label>Type<select name="maintenance_type"><?php foreach (MAINTENANCE_TYPES as $type): ?><option><?= e($type) ?></option><?php endforeach; ?></select></label>
                            <label>Estimated cost<input type="number" name="cost" step=".01" min="0" max="99999999.99"></label>
                        </div>
                        <label>Asset<select name="asset_id"><option value="">No asset</option>
                            <?php foreach ($assets as $asset): ?><option value="<?= (int)$asset['id'] ?>"><?= e($asset['asset_id'].' ? '.$asset['name']) ?></option><?php endforeach; ?>
                        </select></label>
                    <?php endif; ?>
                    <?php if (in_array($action,['create','reschedule'],true)): ?>
                        <label>Scheduled date and time (Philippine Time)<input type="datetime-local" name="scheduled_at" min="<?= maintenance_now()->modify('+1 minute')->format('Y-m-d\TH:i') ?>" required></label>
                    <?php endif; ?>
                    <?php if (in_array($action,['create','assign'],true)): ?>
                        <label>IT Staff<select name="performed_by" <?= $record ? 'required' : '' ?>><option value=""><?= $record ? 'Select staff' : 'Unassigned' ?></option>
                            <?php foreach ($staff as $member): ?>
                                <?php if ((int)$member['id'] !== (int)($record['performed_by'] ?? 0)): ?><option value="<?= (int)$member['id'] ?>"><?= e($member['name']) ?></option><?php endif; ?>
                            <?php endforeach; ?>
                        </select></label>
                    <?php endif; ?>
                    <?php if (in_array($action,['create','link'],true)): ?>
                        <label>Related ticket<select name="ticket_id"><option value="">No linked ticket</option>
                            <?php foreach ($tickets as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (int)($record['ticket_id'] ?? 0)===(int)$t['id']?'selected':'' ?>><?= e($t['ticket_number'].' ? '.$t['title']) ?></option><?php endforeach; ?>
                        </select></label>
                        <?php if ($action==='link'): ?><small>Changing the link hides requester-only announcements until published again.</small><?php endif; ?>
                    <?php endif; ?>
                    <?php if (in_array($action,['create','publish'],true)): ?>
                        <label>Announcement audience<select name="audience">
                            <?php foreach (['Private'=>'Private','Requester'=>'Linked ticket requester','All'=>'All employees'] as $key=>$name): ?>
                                <option value="<?= $key ?>" <?= ($record['audience'] ?? 'Private')===$key?'selected':'' ?>><?= $name ?></option>
                            <?php endforeach; ?>
                        </select></label>
                        <label>Employee message<textarea name="announcement" rows="2" maxlength="1000" placeholder="Only this message, schedule and status are shared."><?= e($record['announcement'] ?? '') ?></textarea></label>
                    <?php endif; ?>
                    <?php if (in_array($action,['progress','complete'],true)): ?>
                        <label>Findings<textarea name="findings" rows="2" maxlength="5000"></textarea></label>
                        <label>Actions performed<textarea name="work_performed" rows="2" maxlength="5000"></textarea></label>
                    <?php endif; ?>
                    <?php if (in_array($action,['cancel','reschedule','progress','complete'],true)): ?>
                        <label><?= match ($action) {'complete'=>'Completion notes','progress'=>'Progress update',default=>'Reason'} ?><textarea name="notes" rows="3" required maxlength="5000"></textarea></label>
                    <?php endif; ?>
                    <?php if ($action==='cancel'): ?><p>This cancellation is final. The related ticket will stay unchanged.</p>
                    <?php elseif ($action==='complete'): ?><p>Completion is final. Resolve any related ticket separately.</p>
                    <?php elseif (in_array($action,['start','confirm'],true)): ?><p>Confirm this action for <?= e(maintenance_when($record)) ?>?</p><?php endif; ?>
                </div>
                <footer class="mt-actions">
                    <button class="btn secondary" type="button" data-close>Go back</button>
                    <button class="btn <?= $action==='cancel'?'danger':'primary' ?>" type="submit"><?= e(match ($action) {'assign','link','publish'=>'Save changes','cancel'=>'Confirm cancellation',default=>$label}) ?></button>
                </footer>
            </form>
        </dialog>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
