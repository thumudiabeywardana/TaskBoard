<?php
/**
 * Admin: view ONE task in full, including removed tasks, its applications
 * (read-only: the admin monitors, the owner decides) and, if it is not yet
 * removed, the form to remove it.
 */

require_once __DIR__ . '/../includes/admin_check.php';   // admins only (checked on the server)
require_once __DIR__ . '/../includes/task_helpers.php';

$taskId = task_id_from_query();
$task   = $taskId > 0 ? find_task($pdo, $taskId, true) : null;   // true = removed tasks too

if ($task === null) {
    set_flash('error', 'That task could not be found.');
    redirect('admin/manage_tasks.php');
}

$isRemoved = (int) $task['is_deleted'] === 1;

// The task's applications, read-only.
$stmt = $pdo->prepare(
    "SELECT a.id, a.status, a.applied_at, u.full_name AS applicant_name, u.email AS applicant_email
       FROM applications a
       JOIN users u ON u.id = a.applicant_id
      WHERE a.task_id = :task_id
      ORDER BY FIELD(a.status, 'Accepted', 'Pending', 'Rejected'), a.applied_at ASC"
);
$stmt->execute(['task_id' => $taskId]);
$applications = $stmt->fetchAll();

$removeReturnTo = 'view_task';
$pageTitle      = $task['title'];
$activePage     = 'admin_tasks';
require __DIR__ . '/../includes/header.php';
?>

<a href="<?= e(url('admin/manage_tasks.php' . ($isRemoved ? '?status=removed' : ''))) ?>" class="back-link"><?= icon('arrow-left', 16) ?> Back to Manage Tasks</a>

<?php if ($isRemoved): ?>
    <div class="notice notice-danger"><?= icon('shield', 20) ?>
        <span>
            This task was <strong>removed</strong> on <?= e(format_date($task['deleted_at'])) ?>
            by <?= e($task['removed_by_name'] ?? 'an administrator') ?>.
            Reason: <strong><?= e($task['deletion_reason'] ?? 'No reason given') ?></strong><?= $task['deletion_note'] !== null ? ' &mdash; ' . e($task['deletion_note']) : '' ?>.
            It is hidden from students; its applications are kept below as a record.
        </span>
    </div>
<?php endif; ?>

<div class="details-layout">
    <article class="card details-card">
        <div class="task-card-top">
            <div class="badge-row"><?= badge($task['category']) ?> <?= $isRemoved ? '<span class="badge badge-removed">Removed</span>' : badge($task['status']) ?></div>
            <span class="text-muted">Task #<?= (int) $task['id'] ?></span>
        </div>
        <?php if (!empty($task['event_name'])): ?>
            <p class="task-event task-event-lg"><?= icon('calendar', 17) ?> Event: <strong><?= e($task['event_name']) ?></strong></p>
        <?php endif; ?>
        <h1 class="details-title"><?= e($task['title']) ?></h1>
        <p class="details-meta">
            Posted by <span class="avatar avatar-xs"><?= e(initials($task['poster_name'])) ?></span>
            <strong><?= e($task['poster_name']) ?></strong> (<?= e($task['poster_email']) ?>)
            <span class="dot">&middot;</span> <?= e(format_date($task['created_at'])) ?>
        </p>

        <h2 class="details-section-title">Description</h2>
        <p class="details-description"><?= nl2br(e($task['description'])) ?></p>

        <dl class="details-facts">
            <div><dt><?= icon('folder', 16) ?> Category</dt><dd><?= e($task['category']) ?></dd></div>
            <div><dt><?= icon('calendar', 16) ?> Deadline</dt><dd><?= e(date('j F Y', strtotime($task['deadline']))) ?></dd></div>
            <div><dt><?= icon('map-pin', 16) ?> Location</dt><dd><?= e($task['location'] ?? 'Not specified') ?></dd></div>
            <div><dt><?= icon('tool', 16) ?> Required skills</dt><dd><?= e($task['required_skills'] ?? 'Not specified') ?></dd></div>
        </dl>

        <h2 class="details-section-title">Applications (<?= count($applications) ?>)</h2>
        <?php if (empty($applications)): ?>
            <p class="panel-empty">No one has applied for this task.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table data-table-compact responsive-table">
                    <thead><tr><th scope="col">Applicant</th><th scope="col">Applied</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($applications as $application): ?>
                        <tr>
                            <td class="cell-title">
                                <strong><?= e($application['applicant_name']) ?></strong>
                                <span class="cell-sub"><?= e($application['applicant_email']) ?></span>
                            </td>
                            <td data-label="Applied" class="nowrap text-muted"><?= e(format_date($application['applied_at'])) ?></td>
                            <td data-label="Status"><?= badge($application['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="table-note">Admins can see applications but cannot accept or reject them. That decision belongs to the task owner.</p>
        <?php endif; ?>
    </article>

    <aside class="details-side">
        <section class="card side-card">
            <h2 class="side-card-title">Task information</h2>
            <dl class="side-facts">
                <div><dt>Status</dt><dd><?= $isRemoved ? '<span class="badge badge-removed">Removed</span>' : badge($task['status']) ?></dd></div>
                <div><dt>Applications</dt><dd><?= (int) $task['application_count'] ?></dd></div>
                <div><dt>Assigned to</dt><dd><?= e($task['assigned_name'] ?? 'Nobody yet') ?></dd></div>
                <div><dt>Created</dt><dd><?= e(format_date($task['created_at'])) ?></dd></div>
                <div><dt>Deadline</dt><dd><?= e(format_date($task['deadline'])) ?></dd></div>
            </dl>
        </section>

        <?php if (!$isRemoved): ?>
            <!-- Works without JavaScript; with JavaScript the button opens the confirmation dialog -->
            <section class="card side-card" id="remove">
                <h2 class="side-card-title"><?= icon('shield', 18) ?> Remove this task</h2>
                <p class="text-muted small">Hides the task from all students. Applications are kept, and the owner is notified with your reason.</p>
                <form method="post" action="<?= e(url('admin/remove_task.php')) ?>"
                      data-confirm="Are you sure you want to remove this task? It will be hidden from all students.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="task_id" value="<?= (int) $task['id'] ?>">
                    <input type="hidden" name="return_to" value="view_task">
                    <div class="form-group">
                        <label for="inline-reason" class="form-label">Reason <span class="optional">(optional)</span></label>
                        <select id="inline-reason" name="reason" class="form-control">
                            <option value="">Choose a reason</option>
                            <?php foreach (TASK_REMOVAL_REASONS as $reasonOption): ?>
                                <option value="<?= e($reasonOption) ?>"><?= e($reasonOption) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="inline-note" class="form-label">Short explanation <span class="optional">(optional)</span></label>
                        <textarea id="inline-note" name="note" class="form-control" rows="3" maxlength="500"></textarea>
                    </div>
                    <button type="submit" class="btn btn-danger-solid btn-block"><?= icon('trash', 18) ?> Remove task</button>
                </form>
            </section>
        <?php endif; ?>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
