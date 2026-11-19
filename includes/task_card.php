<?php
/**
 * One task card (Figma: "Available Tasks" cards).
 * Used on the Dashboard and the Browse Tasks page.
 *
 * Expects $task with: id, title, description, category, event_name, status,
 * deadline, created_at, poster_name, application_count.
 */
?>
<article class="task-card">
    <div class="task-card-top">
        <?= badge($task['category']) ?>
        <?= badge($task['status']) ?>
    </div>

    <?php if (!empty($task['event_name'])): ?>
        <p class="task-event"><?= icon('calendar', 15) ?> Event: <strong><?= e($task['event_name']) ?></strong></p>
    <?php endif; ?>

    <h3 class="task-card-title">
        <!-- The whole card is clickable because this link is stretched over it (see CSS) -->
        <a href="<?= e(url('tasks/details.php?id=' . (int) $task['id'])) ?>"><?= e($task['title']) ?></a>
    </h3>
    <p class="task-card-text"><?= e(excerpt($task['description'])) ?></p>

    <p class="task-card-poster">
        Posted by <strong><?= e($task['poster_name']) ?></strong> on <?= e(format_date($task['created_at'])) ?>
    </p>

    <div class="task-card-meta">
        <span title="Deadline"><?= icon('calendar', 16) ?> <?= e(format_date($task['deadline'])) ?></span>
        <span><?= icon('users', 16) ?> <?= e(plural((int) $task['application_count'], 'application', 'applications')) ?></span>
    </div>
</article>
