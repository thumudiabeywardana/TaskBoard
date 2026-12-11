<?php
/**
 * My Tasks (Module 5): the tasks the logged-in user has posted.
 *
 * From here the owner can View, Edit, Delete (Open tasks only) and
 * Review Applications. Only rows WHERE user_id = the logged-in user are
 * loaded, so other users' tasks can never appear here.
 */

require_once __DIR__ . '/../includes/auth_check.php';

// One query loads each task plus two counts:
//   application_count = all applications for the task,
//   pending_count     = applications still waiting for a decision.
$stmt = $pdo->prepare(
    "SELECT t.id, t.title, t.category, t.event_name, t.deadline, t.status, t.created_at,
            assignee.full_name AS assigned_name,
            COUNT(a.id) AS application_count,
            SUM(a.status = 'Pending') AS pending_count
       FROM tasks t
       LEFT JOIN applications a ON a.task_id = t.id
       LEFT JOIN users assignee ON assignee.id = t.assigned_user_id
      WHERE t.user_id = :user_id
        AND t.is_deleted = 0
      GROUP BY t.id
      ORDER BY FIELD(t.status, 'Open', 'Assigned', 'Done'), t.created_at DESC"
);
$stmt->execute(['user_id' => $currentUser['id']]);
$myTasks = $stmt->fetchAll();

$pageTitle  = 'My Tasks';
$activePage = 'my_tasks';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">My Tasks</h1>
        <p class="page-subtitle">Tasks you have posted. Review applications, edit open tasks, and mark assigned tasks as Done.</p>
    </div>
    <a href="<?= e(url('tasks/create.php')) ?>" class="btn btn-primary"><?= icon('plus-box') ?> Post a Task</a>
</div>

<?php if (empty($myTasks)): ?>
    <div class="empty-state">
        <?= icon('briefcase', 36) ?>
        <h3>You have not posted any tasks yet</h3>
        <p>Post a task to get help from other Faculty of Computing members.</p>
        <a href="<?= e(url('tasks/create.php')) ?>" class="btn btn-primary">Post your first task</a>
    </div>
<?php else: ?>
    <div class="table-card">
        <div class="table-scroll">
            <!-- On phones each row is shown as a card; data-label gives each cell its heading (see CSS) -->
            <table class="data-table responsive-table">
                <thead>
                    <tr>
                        <th scope="col">Task Title</th>
                        <th scope="col">Category</th>
                        <th scope="col">Deadline</th>
                        <th scope="col">Applications</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="actions-col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($myTasks as $task): ?>
                    <?php $isOpen = $task['status'] === 'Open'; ?>
                    <tr>
                        <td class="cell-title">
                            <a href="<?= e(url('tasks/details.php?id=' . (int) $task['id'])) ?>"><?= e($task['title']) ?></a>
                            <?php if ($task['event_name'] !== null): ?>
                                <span class="cell-sub">Event: <?= e($task['event_name']) ?></span>
                            <?php endif; ?>
                            <span class="cell-sub">Created <?= e(format_date($task['created_at'])) ?></span>
                            <?php if ($task['assigned_name'] !== null): ?>
                                <span class="cell-sub">Assigned to <?= e($task['assigned_name']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Category"><?= badge($task['category']) ?></td>
                        <td data-label="Deadline" class="nowrap"><?= e(format_date($task['deadline'])) ?></td>
                        <td data-label="Applications">
                            <span>
                                <?= (int) $task['application_count'] ?>
                                <?php if ((int) $task['pending_count'] > 0): ?>
                                    <span class="pill-count"><?= (int) $task['pending_count'] ?> pending</span>
                                <?php endif; ?>
                            </span>
                        </td>
                        <td data-label="Status"><?= badge($task['status']) ?></td>
                        <td class="actions-col">
                            <div class="table-actions">
                                <a href="<?= e(url('tasks/details.php?id=' . (int) $task['id'])) ?>" class="btn btn-sm btn-secondary">View</a>
                                <a href="<?= e(url('applications/review.php?task_id=' . (int) $task['id'])) ?>" class="btn btn-sm <?= (int) $task['pending_count'] > 0 ? 'btn-primary' : 'btn-secondary' ?>">Review</a>
                                <?php if ($task['status'] === 'Assigned'): ?>
                                    <form method="post" action="<?= e(url('tasks/update_status.php')) ?>"
                                          data-confirm="Mark &quot;<?= e($task['title']) ?>&quot; as Done? This cannot be undone.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="task_id" value="<?= (int) $task['id'] ?>">
                                        <input type="hidden" name="status" value="Done">
                                        <button type="submit" class="btn btn-sm btn-success">Mark Done</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($isOpen): ?>
                                    <a href="<?= e(url('tasks/edit.php?id=' . (int) $task['id'])) ?>" class="btn btn-sm btn-secondary">Edit</a>
                                    <form method="post" action="<?= e(url('tasks/delete.php')) ?>"
                                          data-confirm="Delete &quot;<?= e($task['title']) ?>&quot;? This also removes its <?= (int) $task['application_count'] ?> application(s) and cannot be undone.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="task_id" value="<?= (int) $task['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <p class="table-note">Task progress: Open &rarr; Assigned (when you accept an applicant) &rarr; Done (when you mark it). Assigned and Done tasks cannot be edited or deleted, so the record of the work is kept.</p>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
