<?php
/**
 * One task card (Figma: "Available Tasks" cards). Used on Browse Tasks.
 *
 * Expects $task with: id, title, description, category, event_name, status,
 * deadline, created_at, poster_name, application_count.
 */
$cardDeadlinePassed = $task['status'] === 'Open' && $task['deadline'] < date('Y-m-d');
?>
<article class="task-card">
    <div class="task-card-top">
        <?= badge($task['category']) ?>
        <?= badge($task['status']) ?>
    </div>

    <h3 class="task-card-title">
        <!-- The whole card is clickable because this link is stretched over it (see CSS) -->
        <a href="<?= e(url('tasks/details.php?id=' . (int) $task['id'])) ?>"><?= e($task['title']) ?></a>
    </h3>

    <?php if (!empty($task['event_name'])): ?>
        <p class="task-event"><?= icon('calendar', 14) ?> <strong><?= e($task['event_name']) ?></strong></p>
    <?php endif; ?>

    <p class="task-card-text"><?= e(excerpt($task['description'], 160)) ?></p>

    <div class="task-card-poster">
        <span class="avatar avatar-xs"><?= e(initials($task['poster_name'])) ?></span>
        <span><strong><?= e($task['poster_name']) ?></strong> &middot; <?= e(format_date($task['created_at'])) ?></span>
    </div>

    <div class="task-card-meta">
        <span title="Deadline" class="<?= $cardDeadlinePassed ? 'text-danger' : '' ?>"><?= icon('clock', 15) ?> <?= e(format_date($task['deadline'])) ?></span>
        <span title="Applications"><?= icon('users', 15) ?> <?= (int) $task['application_count'] ?></span>
        <span class="task-card-cta">View details <?= icon('arrow-right', 15) ?></span>
    </div>
</article>
