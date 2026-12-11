<?php
/**
 * Admin Dashboard: an overview of the whole platform.
 * Every number and list is read live from MySQL (nothing is hardcoded).
 */

require_once __DIR__ . '/../includes/admin_check.php';   // admins only (checked on the server)

// ---- Summary numbers: one query, several COUNTs ------------------------
// SUM(condition) counts the rows where the condition is true.
$taskStats = $pdo->query(
    "SELECT SUM(is_deleted = 0)                       AS total_tasks,
            SUM(is_deleted = 0 AND status = 'Open')     AS open_tasks,
            SUM(is_deleted = 0 AND status = 'Assigned') AS assigned_tasks,
            SUM(is_deleted = 0 AND status = 'Done')     AS done_tasks,
            SUM(is_deleted = 1)                       AS removed_tasks
       FROM tasks"
)->fetch();

$totalStudents = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();

$pendingApplications = (int) $pdo->query(
    "SELECT COUNT(*) FROM applications a JOIN tasks t ON t.id = a.task_id
      WHERE a.status = 'Pending' AND t.is_deleted = 0"
)->fetchColumn();

// ---- Recently created tasks (not removed), with owner and application count
$recentTasks = $pdo->query(
    'SELECT t.id, t.title, t.category, t.status, t.created_at,
            u.full_name AS owner_name,
            (SELECT COUNT(*) FROM applications a WHERE a.task_id = t.id) AS application_count
       FROM tasks t
       JOIN users u ON u.id = t.user_id
      WHERE t.is_deleted = 0
      ORDER BY t.created_at DESC, t.id DESC
      LIMIT 6'
)->fetchAll();

// ---- Recently registered students ---------------------------------------
$recentStudents = $pdo->query(
    "SELECT id, full_name, email, created_at
       FROM users
      WHERE role = 'student'
      ORDER BY created_at DESC, id DESC
      LIMIT 6"
)->fetchAll();

// ---- Recently removed tasks ---------------------------------------------
$removedTasks = $pdo->query(
    'SELECT t.id, t.title, t.deletion_reason, t.deleted_at,
            owner.full_name   AS owner_name,
            remover.full_name AS removed_by_name
       FROM tasks t
       JOIN users owner        ON owner.id   = t.user_id
       LEFT JOIN users remover ON remover.id = t.deleted_by
      WHERE t.is_deleted = 1
      ORDER BY t.deleted_at DESC, t.id DESC
      LIMIT 5'
)->fetchAll();

$statistics = [
    // label, value, icon, link, colour class
    ['Registered students', $totalStudents,                    'users',     'admin/manage_users.php?role=student',     'blue'],
    ['Total tasks',         (int) $taskStats['total_tasks'],    'briefcase', 'admin/manage_tasks.php',                  'navy'],
    ['Open tasks',          (int) $taskStats['open_tasks'],     'inbox',     'admin/manage_tasks.php?status=Open',      'green'],
    ['Assigned tasks',      (int) $taskStats['assigned_tasks'], 'clock',     'admin/manage_tasks.php?status=Assigned',  'amber'],
    ['Completed tasks',     (int) $taskStats['done_tasks'],     'check',     'admin/manage_tasks.php?status=Done',      'gray'],
    ['Removed tasks',       (int) $taskStats['removed_tasks'],  'shield',    'admin/manage_tasks.php?status=removed',   'red'],
];

$firstName      = explode(' ', $currentUser['full_name'])[0];
$removeReturnTo = 'dashboard';
$pageTitle      = 'Admin Dashboard';
$activePage     = 'admin_dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Admin Dashboard</h1>
        <p class="page-subtitle">Welcome, <?= e($firstName) ?>. Monitor TaskBoard activity and keep task postings relevant to the Faculty of Computing.</p>
    </div>
    <a href="<?= e(url('admin/manage_tasks.php')) ?>" class="btn btn-primary"><?= icon('list', 18) ?> Manage Tasks</a>
</div>

<section class="stat-grid stat-grid-6" aria-label="Platform statistics">
    <?php foreach ($statistics as [$label, $value, $iconName, $link, $colour]): ?>
        <a href="<?= e(url($link)) ?>" class="stat-card">
            <span class="stat-icon stat-icon-<?= e($colour) ?>"><?= icon($iconName, 20) ?></span>
            <span class="stat-body">
                <span class="stat-value"><?= (int) $value ?></span>
                <span class="stat-label"><?= e($label) ?></span>
            </span>
        </a>
    <?php endforeach; ?>
</section>

<?php if ($pendingApplications > 0): ?>
    <div class="notice"><?= icon('inbox', 20) ?>
        <span><strong><?= e(plural($pendingApplications, 'application is', 'applications are')) ?></strong> currently waiting for a task owner's decision.</span>
    </div>
<?php endif; ?>

<div class="dashboard-grid">
    <!-- Left: recently created tasks -->
    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('briefcase', 18) ?> Recently created tasks</h2>
            <a href="<?= e(url('admin/manage_tasks.php')) ?>" class="section-link">View all <?= icon('arrow-right', 16) ?></a>
        </div>
        <?php if (empty($recentTasks)): ?>
            <p class="panel-empty">No tasks have been posted yet.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table data-table-compact responsive-table">
                    <thead>
                        <tr>
                            <th scope="col">Task</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="actions-col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentTasks as $task): ?>
                        <tr>
                            <td class="cell-title">
                                <a href="<?= e(url('admin/view_task.php?id=' . (int) $task['id'])) ?>"><?= e($task['title']) ?></a>
                                <span class="cell-sub">by <?= e($task['owner_name']) ?> &middot; <?= e(format_date($task['created_at'])) ?> &middot; <?= e(plural((int) $task['application_count'], 'application', 'applications')) ?></span>
                            </td>
                            <td data-label="Status"><?= badge($task['status']) ?></td>
                            <td class="actions-col">
                                <div class="table-actions">
                                    <a href="<?= e(url('admin/view_task.php?id=' . (int) $task['id'])) ?>" class="btn btn-sm btn-secondary">View</a>
                                    <a href="<?= e(url('admin/view_task.php?id=' . (int) $task['id'] . '#remove')) ?>" class="btn btn-sm btn-danger"
                                       data-remove-task="<?= (int) $task['id'] ?>" data-task-title="<?= e($task['title']) ?>">Remove</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- Right column -->
    <div class="dashboard-side">
        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title"><?= icon('users', 18) ?> New students</h2>
                <a href="<?= e(url('admin/manage_users.php')) ?>" class="section-link">All users <?= icon('arrow-right', 16) ?></a>
            </div>
            <?php if (empty($recentStudents)): ?>
                <p class="panel-empty">No students have registered yet.</p>
            <?php else: ?>
                <ul class="people-list">
                    <?php foreach ($recentStudents as $student): ?>
                        <li>
                            <span class="avatar avatar-sm"><?= e(initials($student['full_name'])) ?></span>
                            <span class="people-text">
                                <strong><?= e($student['full_name']) ?></strong>
                                <small><?= e($student['email']) ?></small>
                            </span>
                            <small class="text-muted nowrap"><?= e(format_date($student['created_at'])) ?></small>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title"><?= icon('grid', 18) ?> Quick actions</h2>
            </div>
            <div class="quick-actions">
                <a href="<?= e(url('admin/manage_tasks.php?status=Open')) ?>" class="quick-action"><?= icon('inbox', 18) ?> Review open tasks</a>
                <a href="<?= e(url('admin/manage_tasks.php?status=removed')) ?>" class="quick-action"><?= icon('shield', 18) ?> Removed tasks</a>
                <a href="<?= e(url('admin/manage_users.php')) ?>" class="quick-action"><?= icon('users', 18) ?> Manage users</a>
                <a href="<?= e(url('notifications/index.php')) ?>" class="quick-action"><?= icon('bell', 18) ?> Notifications</a>
            </div>
        </section>
    </div>
</div>

<section class="panel section">
    <div class="panel-head">
        <h2 class="panel-title"><?= icon('shield', 18) ?> Recently removed tasks</h2>
        <a href="<?= e(url('admin/manage_tasks.php?status=removed')) ?>" class="section-link">View all <?= icon('arrow-right', 16) ?></a>
    </div>
    <?php if (empty($removedTasks)): ?>
        <p class="panel-empty">No tasks have been removed. Removed tasks will be listed here with their reason.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="data-table data-table-compact responsive-table">
                <thead>
                    <tr>
                        <th scope="col">Task</th>
                        <th scope="col">Reason</th>
                        <th scope="col">Removed by</th>
                        <th scope="col">Removed on</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($removedTasks as $task): ?>
                    <tr>
                        <td class="cell-title">
                            <a href="<?= e(url('admin/view_task.php?id=' . (int) $task['id'])) ?>"><?= e($task['title']) ?></a>
                            <span class="cell-sub">Posted by <?= e($task['owner_name']) ?></span>
                        </td>
                        <td data-label="Reason"><?= e($task['deletion_reason'] ?? 'No reason given') ?></td>
                        <td data-label="Removed by" class="text-muted"><?= e($task['removed_by_name'] ?? 'Unknown admin') ?></td>
                        <td data-label="Removed on" class="nowrap text-muted"><?= e(format_date($task['deleted_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/remove_task_dialog.php'; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
