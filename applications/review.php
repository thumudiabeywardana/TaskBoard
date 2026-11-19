<?php
/**
 * Review Applications (Module 6): the task OWNER reads the applications
 * received for one of their tasks and accepts or rejects them.
 *
 * Only the owner of the task may open this page.
 * The Accept / Reject buttons post to update_status.php.
 */

require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/task_helpers.php';

$taskId = task_id_from_query('task_id');
$task   = $taskId > 0 ? find_task($pdo, $taskId) : null;

if ($task === null) {
    show_task_not_found($currentUser);
}

// Ownership check: only the person who posted the task can see its applicants.
if ((int) $task['user_id'] !== (int) $currentUser['id']) {
    set_flash('error', 'You can only review applications for tasks that you posted.');
    redirect('tasks/details.php?id=' . $taskId);
}

// Applications with each applicant's name and email.
// Accepted first, then Pending (oldest first), then Rejected.
$stmt = $pdo->prepare(
    "SELECT a.id, a.application_message, a.status, a.applied_at,
            u.full_name AS applicant_name, u.email AS applicant_email
       FROM applications a
       JOIN users u ON u.id = a.applicant_id
      WHERE a.task_id = :task_id
      ORDER BY FIELD(a.status, 'Accepted', 'Pending', 'Rejected'), a.applied_at ASC, a.id ASC"
);
$stmt->execute(['task_id' => $taskId]);
$applications = $stmt->fetchAll();

$taskIsOpen = $task['status'] === 'Open';

$pageTitle  = 'Review Applications';
$activePage = 'my_tasks';
require __DIR__ . '/../includes/header.php';
?>

<a href="<?= e(url('tasks/details.php?id=' . $taskId)) ?>" class="back-link"><?= icon('arrow-left', 16) ?> Back to task</a>

<div class="page-header">
    <div>
        <h1 class="page-title">Review Applications</h1>
        <p class="page-subtitle">
            For <a href="<?= e(url('tasks/details.php?id=' . $taskId)) ?>"><strong><?= e($task['title']) ?></strong></a>
            <?php if (!empty($task['event_name'])): ?>(Event: <?= e($task['event_name']) ?>)<?php endif; ?>
            &middot; <?= e(plural(count($applications), 'application', 'applications')) ?>
        </p>
    </div>
    <?= badge($task['status']) ?>
</div>

<?php if (!$taskIsOpen): ?>
    <div class="notice notice-muted"><?= icon('clock', 20) ?>
        <span>
            This task is <?= e($task['status']) ?><?= $task['assigned_name'] !== null ? ' and assigned to <strong>' . e($task['assigned_name']) . '</strong>' : '' ?>.
            Applications can no longer be accepted or rejected.
        </span>
    </div>
<?php else: ?>
    <p class="review-help">Accepting an applicant assigns the task to them and automatically rejects the other pending applications.</p>
<?php endif; ?>

<?php if (empty($applications)): ?>
    <div class="empty-state">
        <?= icon('inbox', 36) ?>
        <h3>No applications yet</h3>
        <p>When members apply for this task, their applications will appear here.</p>
    </div>
<?php else: ?>
    <div class="application-list">
        <?php foreach ($applications as $application): ?>
            <article class="card application-card <?= $application['status'] === 'Accepted' ? 'is-accepted' : '' ?>">
                <div class="application-head">
                    <span class="avatar"><?= e(initials($application['applicant_name'])) ?></span>
                    <div class="application-who">
                        <strong><?= e($application['applicant_name']) ?></strong>
                        <span><?= icon('mail', 15) ?> <?= e($application['applicant_email']) ?></span>
                    </div>
                    <div class="application-when">
                        <?= badge($application['status']) ?>
                        <span>Applied <?= e(format_date($application['applied_at'])) ?></span>
                    </div>
                </div>

                <p class="application-message"><?= nl2br(e($application['application_message'])) ?></p>

                <?php if ($taskIsOpen && $application['status'] === 'Pending'): ?>
                    <div class="button-row application-actions">
                        <form method="post" action="<?= e(url('applications/update_status.php')) ?>"
                              data-confirm="Reject the application from <?= e($application['applicant_name']) ?>?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="application_id" value="<?= (int) $application['id'] ?>">
                            <input type="hidden" name="decision" value="reject">
                            <button type="submit" class="btn btn-danger">Reject</button>
                        </form>
                        <form method="post" action="<?= e(url('applications/update_status.php')) ?>"
                              data-confirm="Accept <?= e($application['applicant_name']) ?> for this task? The task will be assigned to them and all other pending applications will be rejected.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="application_id" value="<?= (int) $application['id'] ?>">
                            <input type="hidden" name="decision" value="accept">
                            <button type="submit" class="btn btn-primary"><?= icon('check', 18) ?> Accept</button>
                        </form>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
