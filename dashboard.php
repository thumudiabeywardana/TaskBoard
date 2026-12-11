<?php
/**
 * Home / Dashboard (Module 1), student view.
 *
 * Top:     welcome message and "Post a Task".
 * Cards:   Available Tasks, My Tasks, My Applications, Assigned to Me.
 * Content: recent available tasks (left); my recent applications and a
 *          summary of my tasks by status (right).
 * Every number is counted live from MySQL. Nothing is hardcoded.
 * Tasks removed by an admin (is_deleted = 1) are never counted or listed.
 */

require_once __DIR__ . '/includes/auth_check.php';

$userId = (int) $currentUser['id'];

/**
 * Run a COUNT(*) query with the current user's id and return the number.
 */
function count_for_user(PDO $pdo, string $sql, int $userId): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['user_id' => $userId]);
    return (int) $stmt->fetchColumn();
}

// 1. Available tasks: Open tasks posted by OTHER users (the ones you could apply for).
$availableTasks = count_for_user($pdo,
    "SELECT COUNT(*) FROM tasks WHERE status = 'Open' AND is_deleted = 0 AND user_id <> :user_id",
    $userId);

// 2. Tasks you have posted.
$myPostedTasks = count_for_user($pdo,
    'SELECT COUNT(*) FROM tasks WHERE user_id = :user_id AND is_deleted = 0',
    $userId);

// 3. Applications you have submitted to other users' tasks.
$mySubmittedApplications = count_for_user($pdo,
    'SELECT COUNT(*) FROM applications WHERE applicant_id = :user_id',
    $userId);

// 4. Tasks assigned to you that are still in progress.
$assignedToMe = count_for_user($pdo,
    "SELECT COUNT(*) FROM tasks WHERE assigned_user_id = :user_id AND status = 'Assigned' AND is_deleted = 0",
    $userId);

// 5. Pending applications that OTHER users sent to YOUR tasks (waiting for your decision).
//    JOIN connects each application to its task, so we can check who owns the task.
$pendingReceived = count_for_user($pdo,
    "SELECT COUNT(*)
       FROM applications a
       JOIN tasks t ON t.id = a.task_id
      WHERE t.user_id = :user_id
        AND t.is_deleted = 0
        AND a.status = 'Pending'",
    $userId);

// Recently posted Open tasks by other users (newest first), with the poster's
// name (JOIN users) and the number of applications (a subquery that counts them).
$stmt = $pdo->prepare(
    "SELECT t.id, t.title, t.category, t.event_name, t.status, t.deadline, t.created_at,
            u.full_name AS poster_name,
            (SELECT COUNT(*) FROM applications a WHERE a.task_id = t.id) AS application_count
       FROM tasks t
       JOIN users u ON u.id = t.user_id
      WHERE t.status = 'Open'
        AND t.is_deleted = 0
        AND t.user_id <> :user_id
      ORDER BY t.created_at DESC, t.id DESC
      LIMIT 5"
);
$stmt->execute(['user_id' => $userId]);
$recentTasks = $stmt->fetchAll();

// My most recent applications, with the task they are for.
$stmt = $pdo->prepare(
    'SELECT a.status, a.applied_at, t.id AS task_id, t.title, t.is_deleted
       FROM applications a
       JOIN tasks t ON t.id = a.task_id
      WHERE a.applicant_id = :user_id
      ORDER BY a.applied_at DESC, a.id DESC
      LIMIT 4'
);
$stmt->execute(['user_id' => $userId]);
$recentApplications = $stmt->fetchAll();

// My posted tasks grouped by status, for the status summary.
$stmt = $pdo->prepare(
    "SELECT SUM(status = 'Open') AS open_count, SUM(status = 'Assigned') AS assigned_count, SUM(status = 'Done') AS done_count
       FROM tasks
      WHERE user_id = :user_id AND is_deleted = 0"
);
$stmt->execute(['user_id' => $userId]);
$statusRow = $stmt->fetch();
$statusSummary = [
    'Open'     => (int) $statusRow['open_count'],
    'Assigned' => (int) $statusRow['assigned_count'],
    'Done'     => (int) $statusRow['done_count'],
];

// The first name for the greeting, e.g. "Thumudi Abeywardana" -> "Thumudi".
$firstName = explode(' ', $currentUser['full_name'])[0];

$statistics = [
    // label, value, hint, icon, link, colour
    ['Available Tasks',  $availableTasks,          'Open tasks you can apply for', 'search',    'tasks/browse.php',                  'blue'],
    ['My Tasks',         $myPostedTasks,           'Tasks you have posted',        'briefcase', 'tasks/my_tasks.php',                'navy'],
    ['My Applications',  $mySubmittedApplications, 'Tasks you applied for',        'send',      'applications/my_applications.php',  'green'],
    ['Assigned to Me',   $assignedToMe,            'Tasks you are working on',     'clock',     'applications/my_applications.php',  'amber'],
];

$pageTitle  = 'Home';
$activePage = 'home';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Welcome back, <?= e($firstName) ?></h1>
        <p class="page-subtitle">Here is what is happening on TaskBoard today.</p>
    </div>
    <a href="<?= e(url('tasks/create.php')) ?>" class="btn btn-primary"><?= icon('plus-box') ?> Post a Task</a>
</div>

<!-- Statistics: each card links to the page with the details -->
<section class="stat-grid" aria-label="Your statistics">
    <?php foreach ($statistics as [$label, $value, $hint, $iconName, $link, $colour]): ?>
        <a href="<?= e(url($link)) ?>" class="stat-card">
            <span class="stat-icon stat-icon-<?= e($colour) ?>"><?= icon($iconName, 20) ?></span>
            <span class="stat-body">
                <span class="stat-value"><?= (int) $value ?></span>
                <span class="stat-label"><?= e($label) ?></span>
                <span class="stat-hint"><?= e($hint) ?></span>
            </span>
        </a>
    <?php endforeach; ?>
</section>

<?php if ($pendingReceived > 0): ?>
    <div class="notice">
        <?= icon('inbox', 20) ?>
        <span>
            <strong><?= e(plural($pendingReceived, 'application is', 'applications are')) ?></strong> waiting for your decision.
            <a href="<?= e(url('tasks/my_tasks.php')) ?>">Review them on My Tasks</a>
        </span>
    </div>
<?php endif; ?>

<div class="dashboard-grid">
    <!-- Left: recent available tasks -->
    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('search', 18) ?> Recent available tasks</h2>
            <a href="<?= e(url('tasks/browse.php')) ?>" class="section-link">View all tasks <?= icon('arrow-right', 16) ?></a>
        </div>

        <?php if (empty($recentTasks)): ?>
            <div class="panel-empty">
                <p>No open tasks right now. When other members post tasks, the newest ones will appear here.</p>
                <a href="<?= e(url('tasks/create.php')) ?>" class="btn btn-sm btn-primary">Post a Task</a>
            </div>
        <?php else: ?>
            <ul class="task-rows">
                <?php foreach ($recentTasks as $task): ?>
                    <li class="task-row">
                        <div class="task-row-main">
                            <a href="<?= e(url('tasks/details.php?id=' . (int) $task['id'])) ?>" class="task-row-title"><?= e($task['title']) ?></a>
                            <span class="task-row-meta">
                                <?= badge($task['category']) ?>
                                <span><?= icon('user', 14) ?> <?= e($task['poster_name']) ?></span>
                                <?php if (!empty($task['event_name'])): ?><span><?= icon('calendar', 14) ?> <?= e($task['event_name']) ?></span><?php endif; ?>
                            </span>
                        </div>
                        <div class="task-row-side">
                            <span title="Deadline"><?= icon('clock', 14) ?> <?= e(format_date($task['deadline'])) ?></span>
                            <span><?= icon('users', 14) ?> <?= e(plural((int) $task['application_count'], 'applicant', 'applicants')) ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <!-- Right: my applications and my task status -->
    <div class="dashboard-side">
        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title"><?= icon('send', 18) ?> My recent applications</h2>
                <a href="<?= e(url('applications/my_applications.php')) ?>" class="section-link">All <?= icon('arrow-right', 16) ?></a>
            </div>
            <?php if (empty($recentApplications)): ?>
                <p class="panel-empty">You have not applied for any tasks yet. <a href="<?= e(url('tasks/browse.php')) ?>">Browse tasks</a></p>
            <?php else: ?>
                <ul class="mini-list">
                    <?php foreach ($recentApplications as $application): ?>
                        <li>
                            <span class="mini-list-text">
                                <?php if ($application['is_deleted']): ?>
                                    <strong><?= e($application['title']) ?></strong>
                                    <small>Task removed by an administrator</small>
                                <?php else: ?>
                                    <a href="<?= e(url('tasks/details.php?id=' . (int) $application['task_id'])) ?>"><?= e($application['title']) ?></a>
                                    <small>Applied <?= e(format_date($application['applied_at'])) ?></small>
                                <?php endif; ?>
                            </span>
                            <?= badge($application['status']) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title"><?= icon('chart', 18) ?> My tasks by status</h2>
                <a href="<?= e(url('tasks/my_tasks.php')) ?>" class="section-link">My Tasks <?= icon('arrow-right', 16) ?></a>
            </div>
            <?php if ($myPostedTasks === 0): ?>
                <p class="panel-empty">You have not posted any tasks yet. <a href="<?= e(url('tasks/create.php')) ?>">Post your first task</a></p>
            <?php else: ?>
                <ul class="status-bars">
                    <?php foreach ($statusSummary as $statusName => $count): ?>
                        <li>
                            <span class="status-bars-label"><?= badge($statusName) ?></span>
                            <span class="status-bars-track">
                                <span class="status-bars-fill status-fill-<?= strtolower($statusName) ?>"
                                      style="width: <?= round($count / $myPostedTasks * 100) ?>%"></span>
                            </span>
                            <strong><?= $count ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="panel-foot">Open &rarr; Assigned (you accept an applicant) &rarr; Done (you mark it complete)</p>
            <?php endif; ?>
        </section>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
