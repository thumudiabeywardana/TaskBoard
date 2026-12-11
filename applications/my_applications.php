<?php
/**
 * My Applications (Module 7): the READ part of Application CRUD for the applicant.
 * Figma: "My Applications" (UI Design PDF, page 5).
 *
 * Only rows WHERE applicant_id = the logged-in user are loaded, so a user
 * can never see other people's applications here.
 */

require_once __DIR__ . '/../includes/auth_check.php';

$stmt = $pdo->prepare(
    'SELECT a.id, a.status, a.applied_at,
            t.id AS task_id, t.title, t.category, t.event_name, t.status AS task_status, t.assigned_user_id, t.is_deleted,
            poster.full_name AS poster_name
       FROM applications a
       JOIN tasks t      ON t.id = a.task_id
       JOIN users poster ON poster.id = t.user_id
      WHERE a.applicant_id = :user_id
      ORDER BY a.applied_at DESC, a.id DESC'
);
$stmt->execute(['user_id' => $currentUser['id']]);
$applications = $stmt->fetchAll();

// Small summary above the table, e.g. "2 Pending · 1 Accepted · 1 Rejected"
$statusCounts = array_fill_keys(APPLICATION_STATUSES, 0);
foreach ($applications as $application) {
    $statusCounts[$application['status']]++;
}

$pageTitle  = 'My Applications';
$activePage = 'my_applications';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">My Applications</h1>
        <p class="page-subtitle">Track the status of tasks you've applied for.</p>
    </div>
    <a href="<?= e(url('tasks/browse.php')) ?>" class="btn btn-primary"><?= icon('search') ?> Browse Tasks</a>
</div>

<?php if (empty($applications)): ?>
    <div class="empty-state">
        <?= icon('clipboard', 36) ?>
        <h3>You have not applied for any tasks yet</h3>
        <p>Browse the open tasks and apply for one you would like to help with.</p>
        <a href="<?= e(url('tasks/browse.php')) ?>" class="btn btn-primary">Browse Tasks</a>
    </div>
<?php else: ?>
    <div class="status-summary">
        <?php foreach ($statusCounts as $statusName => $count): ?>
            <span><?= badge($statusName) ?> <?= (int) $count ?></span>
        <?php endforeach; ?>
    </div>

    <div class="table-card">
        <div class="table-scroll">
            <table class="data-table responsive-table">
                <thead>
                    <tr>
                        <th scope="col">Task Title</th>
                        <th scope="col">Category</th>
                        <th scope="col">Applied Date</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="actions-col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($applications as $application): ?>
                    <?php
                    // A short note about the TASK's progress, under the title.
                    $assignedToMe = (int) $application['assigned_user_id'] === (int) $currentUser['id'];
                    $taskRemoved  = (int) $application['is_deleted'] === 1;
                    if ($taskRemoved) {
                        // Removed by an admin: the application is kept as a record only.
                        $taskNote = 'Task removed by an administrator';
                    } elseif ($application['task_status'] === 'Done' && $assignedToMe) {
                        $taskNote = 'Task completed';
                    } elseif ($application['task_status'] === 'Assigned' && $assignedToMe) {
                        $taskNote = 'You are assigned to this task';
                    } else {
                        $taskNote = 'Posted by ' . $application['poster_name'];
                    }
                    ?>
                    <tr>
                        <td class="cell-title">
                            <?php if ($taskRemoved): ?>
                                <strong class="text-muted"><?= e($application['title']) ?></strong>
                            <?php else: ?>
                                <a href="<?= e(url('tasks/details.php?id=' . (int) $application['task_id'])) ?>"><?= e($application['title']) ?></a>
                            <?php endif; ?>
                            <?php if ($application['event_name'] !== null): ?>
                                <span class="cell-sub">Event: <?= e($application['event_name']) ?></span>
                            <?php endif; ?>
                            <span class="cell-sub <?= $taskRemoved ? 'text-danger' : '' ?>"><?= e($taskNote) ?></span>
                        </td>
                        <td data-label="Category"><?= badge($application['category']) ?></td>
                        <td data-label="Applied Date" class="nowrap text-muted"><?= e(format_date($application['applied_at'])) ?></td>
                        <td data-label="Status"><?= badge($application['status']) ?></td>
                        <td class="actions-col">
                            <div class="table-actions">
                                <?php if (!$taskRemoved): ?>
                                    <a href="<?= e(url('tasks/details.php?id=' . (int) $application['task_id'])) ?>" class="btn btn-sm btn-secondary">View <?= icon('chevron-right', 14) ?></a>
                                <?php endif; ?>
                                <?php if ($application['status'] === 'Pending' && !$taskRemoved): ?>
                                    <form method="post" action="<?= e(url('applications/cancel.php')) ?>"
                                          data-confirm="Withdraw your application for &quot;<?= e($application['title']) ?>&quot;?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="application_id" value="<?= (int) $application['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Withdraw</button>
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
    <p class="table-note">Pending applications can be withdrawn. Accepted and rejected applications are kept as a record.</p>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
