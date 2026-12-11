<?php
/**
 * Task Details (Module 3): the READ part of Task CRUD for one task.
 * Figma: "Task details" (UI Design PDF, page 4).
 *
 * Every logged-in user can view any task. What the action buttons show
 * depends on who is looking:
 *   - the OWNER sees Edit / Delete (while Open) and Review Applications;
 *   - OTHER users see "Apply for this Task" while the task is Open.
 */

require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/task_helpers.php';

$taskId = task_id_from_query();
$task   = $taskId > 0 ? find_task($pdo, $taskId) : null;

if ($task === null) {
    show_task_not_found($currentUser);
}

$isOwner        = (int) $task['user_id'] === (int) $currentUser['id'];
$isAssignedToMe = $task['assigned_user_id'] !== null && (int) $task['assigned_user_id'] === (int) $currentUser['id'];
$isOpen         = $task['status'] === 'Open';
$deadlinePassed = $isOpen && deadline_has_passed($task);

// For other users: have they already applied, and may they apply now?
$myApplication = $isOwner ? null : find_my_application($pdo, $taskId, (int) $currentUser['id']);
$canApply      = !$isOwner && application_blocked_reason($pdo, $task, (int) $currentUser['id']) === null;

$pageTitle  = $task['title'];
$activePage = $isOwner ? 'my_tasks' : 'browse';
require __DIR__ . '/../includes/header.php';
?>

<a href="<?= e(url($isOwner ? 'tasks/my_tasks.php' : 'tasks/browse.php')) ?>" class="back-link">
    <?= icon('arrow-left', 16) ?> <?= $isOwner ? 'Back to My Tasks' : 'Back to Tasks' ?>
</a>

<?php if ($myApplication !== null && !$isAssignedToMe): ?>
    <div class="notice"><?= icon('send', 20) ?>
        <span>
            You applied for this task on <?= e(format_date($myApplication['applied_at'])) ?>.
            Your application is <?= badge($myApplication['status']) ?>
        </span>
    </div>
<?php elseif ($isAssignedToMe): ?>
    <div class="notice"><?= icon('clock', 20) ?>
        <span>You have been assigned to this task.<?= $task['status'] === 'Done' ? ' It has been marked as Done.' : ' The task owner will mark it as Done when the work is complete.' ?></span>
    </div>
<?php elseif ($isOwner && $task['status'] === 'Assigned'): ?>
    <div class="notice"><?= icon('clock', 20) ?>
        <span>This task is assigned to <strong><?= e($task['assigned_name']) ?></strong>. When the work is complete, click <strong>Mark as Done</strong>.</span>
    </div>
<?php elseif ($isOwner && $task['status'] === 'Done'): ?>
    <div class="notice notice-success"><?= icon('check', 20) ?>
        <span>This task is complete. It was done by <strong><?= e($task['assigned_name'] ?? 'the assigned member') ?></strong>.</span>
    </div>
<?php elseif (!$isOwner && !$isOpen): ?>
    <div class="notice notice-muted"><?= icon('clock', 20) ?>
        <span>This task is <?= e($task['status']) ?> and is no longer accepting applications.</span>
    </div>
<?php elseif ($deadlinePassed): ?>
    <div class="notice notice-muted"><?= icon('clock', 20) ?>
        <span>The deadline for this task has passed<?= $isOwner ? '. You can edit the task to set a new deadline.' : ', so it is no longer accepting applications.' ?></span>
    </div>
<?php endif; ?>

<div class="details-layout">
    <!-- Main section: what the task is -->
    <article class="card details-card">
        <div class="badge-row"><?= badge($task['category']) ?> <?= badge($task['status']) ?></div>
        <?php if (!empty($task['event_name'])): ?>
            <p class="task-event task-event-lg"><?= icon('calendar', 17) ?> Event: <strong><?= e($task['event_name']) ?></strong></p>
        <?php endif; ?>
        <h1 class="details-title"><?= e($task['title']) ?></h1>
        <p class="details-meta">
            Posted by
            <span class="avatar avatar-xs"><?= e(initials($task['poster_name'])) ?></span>
            <strong><?= e($isOwner ? 'You' : $task['poster_name']) ?></strong>
            <span class="dot">&middot;</span>
            <?= icon('calendar', 16) ?> <?= e(format_date($task['created_at'])) ?>
        </p>

        <h2 class="details-section-title">Description</h2>
        <!-- nl2br keeps the line breaks the poster typed; e() runs first so it stays safe -->
        <p class="details-description"><?= nl2br(e($task['description'])) ?></p>

        <dl class="details-facts">
            <div><dt><?= icon('folder', 16) ?> Category</dt><dd><?= e($task['category']) ?></dd></div>
            <div><dt><?= icon('calendar', 16) ?> Deadline</dt><dd><?= e(date('j F Y', strtotime($task['deadline']))) ?></dd></div>
            <div><dt><?= icon('map-pin', 16) ?> Location</dt><dd><?= e($task['location'] ?? 'Not specified') ?></dd></div>
            <div><dt><?= icon('tool', 16) ?> Required skills</dt><dd><?= e($task['required_skills'] ?? 'Not specified') ?></dd></div>
        </dl>
    </article>

    <!-- Side section: status and the main action -->
    <aside class="details-side">
        <section class="card side-card">
            <h2 class="side-card-title">Task information</h2>
            <dl class="side-facts">
                <div><dt>Status</dt><dd><?= badge($task['status']) ?></dd></div>
                <div><dt>Applications</dt><dd><?= icon('users', 16) ?> <?= (int) $task['application_count'] ?></dd></div>
                <?php if ($task['assigned_name'] !== null): ?>
                    <div><dt>Assigned to</dt><dd><?= icon('user', 16) ?> <?= e($isAssignedToMe ? 'You' : $task['assigned_name']) ?></dd></div>
                <?php endif; ?>
                <div><dt>Deadline</dt><dd><?= icon('clock', 16) ?> <?= e(format_date($task['deadline'])) ?></dd></div>
                <div><dt>Created</dt><dd><?= icon('calendar', 16) ?> <?= e(format_date($task['created_at'])) ?></dd></div>
                <?php if ($task['updated_at'] !== $task['created_at']): ?>
                    <div><dt>Last updated</dt><dd><?= e(format_date($task['updated_at'])) ?></dd></div>
                <?php endif; ?>
            </dl>

            <div class="side-actions">
                <?php if ($isOwner): ?>
                    <?php if ($task['status'] === 'Assigned'): ?>
                        <!-- Assigned -> Done: the only status change the owner makes by hand -->
                        <form method="post" action="<?= e(url('tasks/update_status.php')) ?>"
                              data-confirm="Mark &quot;<?= e($task['title']) ?>&quot; as Done? This means <?= e($task['assigned_name']) ?> has completed the work. It cannot be undone.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="task_id" value="<?= $taskId ?>">
                            <input type="hidden" name="status" value="Done">
                            <button type="submit" class="btn btn-success btn-block"><?= icon('check', 18) ?> Mark as Done</button>
                        </form>
                    <?php endif; ?>
                    <a href="<?= e(url('applications/review.php?task_id=' . $taskId)) ?>"
                       class="btn btn-block <?= $isOpen ? 'btn-primary' : 'btn-secondary' ?>">
                        <?= icon('users', 18) ?> <?= $isOpen ? 'Review Applications' : 'View Applications' ?> (<?= (int) $task['application_count'] ?>)
                    </a>
                    <?php if ($isOpen): ?>
                        <div class="side-actions-row">
                            <a href="<?= e(url('tasks/edit.php?id=' . $taskId)) ?>" class="btn btn-secondary"><?= icon('edit', 18) ?> Edit</a>
                            <form method="post" action="<?= e(url('tasks/delete.php')) ?>"
                                  data-confirm="Delete &quot;<?= e($task['title']) ?>&quot;? This also removes its <?= (int) $task['application_count'] ?> application(s) and cannot be undone.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="task_id" value="<?= $taskId ?>">
                                <button type="submit" class="btn btn-danger"><?= icon('trash', 18) ?> Delete</button>
                            </form>
                        </div>
                    <?php endif; ?>
                <?php elseif ($myApplication !== null): ?>
                    <p class="side-status">Your application: <?= badge($myApplication['status']) ?></p>
                    <a href="<?= e(url('applications/my_applications.php')) ?>" class="btn btn-secondary btn-block">
                        <?= icon('clipboard', 18) ?> View My Applications
                    </a>
                <?php elseif ($canApply): ?>
                    <a href="<?= e(url('applications/apply.php?task_id=' . $taskId)) ?>" class="btn btn-primary btn-lg btn-block">
                        <?= icon('plus-box', 18) ?> Apply for this Task
                    </a>
                    <p class="side-hint">The owner will see your message, name and email.</p>
                <?php else: ?>
                    <p class="side-hint">This task is not accepting applications.</p>
                <?php endif; ?>
            </div>
        </section>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
