<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/canned_responses.php';
require_login();
if (normalized_role() !== 'it_staff') {
    http_response_code(403);
    exit('Access denied.');
}
$pdo = db();
$owner = (int) current_user()['id'];
$templates = staff_canned_responses($pdo, $owner, false);
if ($templates === null) {
    http_response_code(404);
    exit('Canned responses require the database migration.');
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $title = post_text('title');
    $body = post_text('body');
    if ($title === '' || strlen($title) > 100 || $body === '' || strlen($body) > 5000) {
        $error = 'Enter a title and response within the displayed limits.';
    } elseif ($id) {
        $pdo->prepare('UPDATE canned_responses SET title = ?, body = ?, is_active = ? WHERE id = ? AND owner_id = ?')
            ->execute([$title, $body, isset($_POST['active']) ? 1 : 0, $id, $owner]);
    } else {
        $pdo->prepare('INSERT INTO canned_responses (owner_id, title, body) VALUES (?, ?, ?)')->execute([$owner, $title, $body]);
    }
    if ($error === '') {
        flash('success', 'Response template saved.');
        redirect('canned_responses.php');
    }
}
$pageTitle = 'Canned Responses';
require __DIR__ . '/../includes/header.php';
?>
<div class="staff-page">
    <div class="welcome-row"><h2>Canned Responses</h2><a href="tickets.php" class="btn secondary">Support Tickets</a></div>
    <?php if ($error): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php foreach ([['id' => null, 'title' => '', 'body' => '', 'is_active' => true], ...$templates] as $template): ?>
        <section class="form-card">
            <h3><?= $template['id'] ? 'Edit Response' : 'New Response' ?></h3>
            <form method="post" class="form-stack">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <?php if ($template['id']): ?><input type="hidden" name="id" value="<?= (int) $template['id'] ?>"><?php endif; ?>
                <label>Title<input name="title" maxlength="100" value="<?= e($template['title']) ?>" required></label>
                <label>Response<textarea name="body" rows="4" maxlength="5000" required><?= e($template['body']) ?></textarea></label>
                <?php if ($template['id']): ?><label><input type="checkbox" name="active" <?= $template['is_active'] ? 'checked' : '' ?>> Active</label><?php endif; ?>
                <button class="btn primary">Save Response</button>
            </form>
        </section>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
