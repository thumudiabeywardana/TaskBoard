<?php
/**
 * Delete Task: the DELETE part of Task CRUD.
 *
 * Only accepts POST (with a CSRF token) from the Delete buttons on
 * My Tasks and Task Details. The browser first asks "Are you sure?".
 *
 * Rules: the task must exist, belong to the logged-in user, and still be Open.
 * Assigned or Done tasks are kept as a record of the work.
 * The task's applications are removed automatically by the database
 * (FOREIGN KEY ... ON DELETE CASCADE on applications.task_id).
 */

require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/task_helpers.php';

if (!is_post_request()) {
    redirect('tasks/my_tasks.php');
}

verify_csrf();

$taskId = filter_var($_POST['task_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$task   = $taskId ? find_task($pdo, $taskId) : null;

if ($task === null) {
    set_flash('error', 'That task could not be found. It may already have been deleted.');
    redirect('tasks/my_tasks.php');
}

if ((int) $task['user_id'] !== (int) $currentUser['id']) {
    set_flash('error', 'You can only delete tasks that you posted.');
    redirect('tasks/details.php?id=' . $taskId);
}

if ($task['status'] !== 'Open') {
    set_flash('error', 'Only Open tasks can be deleted. This task is ' . $task['status'] . ' and is kept as a record.');
    redirect('tasks/details.php?id=' . $taskId);
}

// The WHERE clause repeats every rule, so even a request that slips past the
// checks above can only delete this user's own Open task.
$stmt = $pdo->prepare("DELETE FROM tasks WHERE id = :id AND user_id = :user_id AND status = 'Open' AND is_deleted = 0");
$stmt->execute(['id' => $taskId, 'user_id' => $currentUser['id']]);

if ($stmt->rowCount() === 1) {
    set_flash('success', 'The task "' . $task['title'] . '" has been deleted.');
} else {
    set_flash('error', 'The task could not be deleted. Please try again.');
}
redirect('tasks/my_tasks.php');
