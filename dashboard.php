<?php
/**
 * Home / Dashboard (Module 1).
 *
 * Shows a welcome message, four statistics and the most recently posted tasks.
 * Every number is counted live from MySQL. Nothing is hardcoded.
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
    "SELECT COUNT(*) FROM tasks WHERE status = 'Open' AND user_id <> :user_id",
    $userId);

// 2. Tasks you have posted.
$myPostedTasks = count_for_user($pdo,
    'SELECT COUNT(*) FROM tasks WHERE user_id = :user_id',
    $userId);

// 3. Applications you have submitted to other users' tasks.
$mySubmittedApplications = count_for_user($pdo,
    'SELECT COUNT(*) FROM applications WHERE applicant_id = :user_id',
    $userId);

// 4. Pending applications that OTHER users sent to YOUR tasks (waiting for your decision).
//    JOIN connects each application to its task, so we can check who owns the task.
$pendingReceived = count_for_user($pdo,
    "SELECT COUNT(*)
       FROM applications a
       JOIN tasks t ON t.id = a.task_id
      WHERE t.user_id = :user_id
        AND a.status = 'Pending'",
    $userId);

// 5. Tasks assigned to you that are still in progress.
$assignedToMe = count_for_user($pdo,
    "SELECT COUNT(*) FROM tasks WHERE assigned_user_id = :user_id AND status = 'Assigned'",
    $userId);

// Recently posted Open tasks by other users (newest first), with the poster's
// name (JOIN users) and the number of applications (a subquery that counts them).
$stmt = $pdo->prepare(
    "SELECT t.id, t.title, t.description, t.category, t.event_name, t.status, t.deadline, t.created_at,
            u.full_name AS poster_name,
            (SELECT COUNT(*) FROM applications a WHERE a.task_id = t.id) AS application_count
       FROM tasks t
       JOIN users u ON u.id = t.user_id
      WHERE t.status = 'Open'
        AND t.user_id <> :user_id
      ORDER BY t.created_at DESC, t.id DESC
      LIMIT 4"
);
$stmt->execute(['user_id' => $userId]);
$recentTasks = $stmt->fetchAll();

// The first name for the greeting, e.g. "Thumudi Abeywardana" -> "Thumudi".
$firstName = explode(' ', $currentUser['full_name'])[0];

$statistics = [
    ['Available tasks',        $availableTasks,          'Open tasks you can apply for',          'search',    'tasks/browse.php'],
    ['Tasks I posted',         $myPostedTasks,           'Tasks you created',                     'briefcase', 'tasks/my_tasks.php'],
    ['Applications sent',      $mySubmittedApplications, 'Tasks you applied for',                 'send',      'applications/my_applications.php'],
    ['Pending reviews',        $pendingReceived,         'Applications waiting for your decision', 'inbox',    'tasks/my_tasks.php'],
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

<!-- Statistics: each tile links to the page with the details -->
<section class="stat-grid" aria-label="Your statistics">
    <?php foreach ($statistics as [$label, $value, $hint, $iconName, $link]): ?>
        <a href="<?= e(url($link)) ?>" class="stat-card">
            <span class="stat-icon"><?= icon($iconName, 22) ?></span>
            <span class="stat-value"><?= (int) $value ?></span>
            <span class="stat-label"><?= e($label) ?></span>
            <span class="stat-hint"><?= e($hint) ?></span>
        </a>
    <?php endforeach; ?>
</section>

<?php if ($assignedToMe > 0): ?>
    <div class="notice">
        <?= icon('clock', 20) ?>
        <span>
            You have <strong><?= e(plural($assignedToMe, 'task', 'tasks')) ?></strong> assigned to you in progress.
            <a href="<?= e(url('applications/my_applications.php')) ?>">View my applications</a>
        </span>
    </div>
<?php endif; ?>

<section class="section">
    <div class="section-header">
        <h2 class="section-title">Recently posted tasks</h2>
        <a href="<?= e(url('tasks/browse.php')) ?>" class="section-link">View all tasks <?= icon('arrow-right', 16) ?></a>
    </div>

    <?php if (empty($recentTasks)): ?>
        <div class="empty-state">
            <?= icon('inbox', 36) ?>
            <h3>No open tasks right now</h3>
            <p>When other members post tasks, the newest ones will appear here.</p>
            <a href="<?= e(url('tasks/create.php')) ?>" class="btn btn-primary">Post a Task</a>
        </div>
    <?php else: ?>
        <div class="task-grid">
            <?php foreach ($recentTasks as $task): ?>
                <?php require __DIR__ . '/includes/task_card.php'; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
