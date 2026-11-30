<?php if ($internalNotes !== null): ?>
    <section class="form-card">
        <h3>Internal Notes</h3>
        <p class="muted">Visible to authorized IT Staff and Admin.</p>
        <?php if (!$internalNotes): ?>
            <p class="empty">No internal notes have been added.</p>
        <?php endif; ?>
        <div class="comment-list">
            <?php foreach ($internalNotes as $note): ?>
                <article class="comment">
                    <div>
                        <strong><?= e($note['author']) ?></strong>
                        <small><?= e($note['created_at']) ?></small>
                        <div class="description"><?= nl2br(e($note['body'])) ?></div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if ($canAddInternalNote): ?>
            <form method="post" class="form-stack">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="internal_note">
                <label>Internal note<textarea name="internal_note" maxlength="5000" rows="4" required></textarea></label>
                <button type="submit" class="btn secondary">Save Internal Note</button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>
