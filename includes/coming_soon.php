<?php
/**
 * TEMPORARY placeholder used by pages that are built in a later phase,
 * so that every sidebar link already opens a real, protected page.
 * Each placeholder file is replaced by the real page in Phase 5 / 6.
 *
 * Before including, the page sets $pageTitle, $activePage and $comingInPhase.
 */
require __DIR__ . '/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= e($pageTitle) ?></h1>
    </div>
</div>
<div class="empty-state">
    <?= icon('clock', 36) ?>
    <h3>This page is being built</h3>
    <p>It will be available after Phase <?= (int) $comingInPhase ?> of development.</p>
    <a href="<?= e(url('dashboard.php')) ?>" class="btn btn-primary">Back to Home</a>
</div>
<?php require __DIR__ . '/footer.php'; ?>
