<?php
/**
 * "Your task was removed": the page the owner's removal notification opens.
 *
 * Only the OWNER of a task that an admin removed can open this page.
 * It shows WHY the task was removed (not the task itself): removed tasks
 * are otherwise only visible in the admin area.
 */

require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/task_helpers.php';

$taskId = task_id_from_query();
$task   = $taskId > 0 ? find_task($pdo, $taskId, true) : null;

// Not found, or not this user's task: show the same "not found" page,
// so nobody can find out about other users' removed tasks.
if ($task === null || (int) $task['user_id'] !== (int) $currentUser['id']) {
    show_task_not_found($currentUser);
}

// The task was not removed after all: show it normally.
if ((int) $task['is_deleted'] === 0) {
    redirect('tasks/details.php?id=' . $taskId);
}

$pageTitle  = 'Task removed';
$activePage = 'my_tasks';
require __DIR__ . '/../includes/header.php';
?>

<a href="<?= e(url('notifications/index.php')) ?>" class="back-link"><?= icon('arrow-left', 16) ?> Back to notifications</a>

<div class="card removal-card">
    <span class="removal-icon"><?= icon('shield', 28) ?></span>
    <h1 class="page-title">Your task was removed</h1>
    <p class="page-subtitle">An administrator removed <strong>“<?= e($task['title']) ?>”</strong> from TaskBoard on <?= e(format_date($task['deleted_at'])) ?>.</p>

    <dl class="side-facts removal-facts">
        <div><dt>Reason</dt><dd><?= e($task['deletion_reason'] ?? 'No reason was given') ?></dd></div>
        <?php if ($task['deletion_note'] !== null): ?>
            <div><dt>Explanation</dt><dd><?= e($task['deletion_note']) ?></dd></div>
        <?php endif; ?>
        <div><dt>Originally posted</dt><dd><?= e(format_date($task['created_at'])) ?></dd></div>
    </dl>

    <p class="text-muted">
        Removed tasks are no longer shown to students and cannot receive applications.
        TaskBoard is for tasks related to Faculty of Computing activities. If you think this was a mistake,
        please contact the faculty TaskBoard administrator.
    </p>
    <div class="button-row button-row-start">
        <a href="<?= e(url('tasks/my_tasks.php')) ?>" class="btn btn-secondary">Go to My Tasks</a>
        <a href="<?= e(url('tasks/create.php')) ?>" class="btn btn-primary"><?= icon('plus-box', 18) ?> Post a new task</a>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
