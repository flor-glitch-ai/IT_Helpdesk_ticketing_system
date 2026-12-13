<?php
if (!isset($ticket['id']) || !maintenance_ready($pdo)) return;
$linkedMaintenance = maintenance_rows($pdo, current_user(), null, (int)$ticket['id']);
if (!$linkedMaintenance) return;
?>
<section class="form-card">
    <h3>Related maintenance</h3>
    <?php foreach ($linkedMaintenance as $task): ?>
        <p>
            <a class="text-link" href="maintenance.php?id=<?= (int)$task['id'] ?>"><?= e($task['title'] ?? $task['announcement']) ?></a>
            <small class="table-sub"><?= e($task['state']) ?> &middot; <?= e(maintenance_when($task)) ?></small>
        </p>
    <?php endforeach; ?>
</section>
