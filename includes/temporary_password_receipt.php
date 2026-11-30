<?php
header('Cache-Control: no-store');
$pageTitle = 'Temporary Password';
require __DIR__ . '/header.php';
?>
<section class="form-card" aria-labelledby="temporary-password-title">
    <h2 id="temporary-password-title">Temporary Password</h2>
    <p>Deliver this password to <?= e($credentialEmail) ?> through an approved private channel. It is shown only here and expires in 24 hours.</p>
    <label>Temporary password
        <input type="password" id="temporary-password" value="<?= e($credential) ?>" readonly autocomplete="off">
    </label>
    <div class="form-actions">
        <button type="button" class="btn secondary" data-toggle-password aria-controls="temporary-password" aria-pressed="false">Show</button>
        <button type="button" class="btn secondary" data-copy-input="temporary-password">Copy</button>
        <span role="status" data-copy-status></span>
        <a href="users.php" class="btn primary">Done</a>
    </div>
</section>
<?php require __DIR__ . '/footer.php'; ?>
