<?php if ($totalPages > 1): ?>
    <nav class="form-actions ticket-pager" aria-label="Result pages">
        <?php if ($page > 1): ?><a class="btn secondary" rel="prev" href="<?= e($pageUrl($page - 1)) ?>">Previous</a><?php endif; ?>
        <span>Page <?= $page ?> of <?= $totalPages ?></span>
        <?php if ($page < $totalPages): ?><a class="btn secondary" rel="next" href="<?= e($pageUrl($page + 1)) ?>">Next</a><?php endif; ?>
    </nav>
<?php endif; ?>
