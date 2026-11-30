<?php if ($articleAttachments): ?>
    <h3>Attachments</h3>
    <ul>
        <?php foreach ($articleAttachments as $attachment): ?>
            <li><a class="text-link" href="<?= e(app_url('download_kb_attachment.php?id=' . (int) $attachment['id'])) ?>">
                <?= e($attachment['file_name']) ?>
            </a></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
