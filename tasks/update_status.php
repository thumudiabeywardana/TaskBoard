<?php
/**
 * Mark a task as Done (Module 8: task status management).
 *
 * Receives a POST from the "Mark as Done" button (Task Details / My Tasks).
 * Rules:
 *   - only the task OWNER may change its status,
 *   - the change must follow TASK_STATUS_FLOW in config/app.php,
 *     so only Assigned -> Done is possible here.
 * Open -> Assigned is NOT done here: it only happens by accepting an
 * applicant, so a task can never be "Assigned" without an assigned person.
 */

require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/task_helpers.php';

if (!is_post_request()) {
    redirect('tasks/my_tasks.php');
}

verify_csrf();

$taskId    = filter_var($_POST['task_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$newStatus = $_POST['status'] ?? '';
$task      = $taskId ? find_task($pdo, $taskId) : null;

if ($task === null) {
    set_flash('error', 'That task could not be found.');
    redirect('tasks/my_tasks.php');
}

if ((int) $task['user_id'] !== (int) $currentUser['id']) {
    set_flash('error', 'Only the person who posted a task can change its status.');
    redirect('tasks/details.php?id=' . $taskId);
}

// Validate the transition against the workflow table.
$allowedNext = TASK_STATUS_FLOW[$task['status']] ?? null;

if ($newStatus !== 'Done' || $allowedNext !== 'Done' || $task['assigned_user_id'] === null) {
    $message = $task['status'] === 'Done'
        ? 'This task is already Done.'
        : 'Only an Assigned task can be marked as Done. This task is ' . $task['status'] . '.';
    set_flash('error', $message);
    redirect('tasks/details.php?id=' . $taskId);
}

// The WHERE clause repeats the rules, so the update can only affect this
// owner's task while it is still Assigned.
// The status change and the notification are saved together (transaction).
$pdo->beginTransaction();
$stmt = $pdo->prepare(
    "UPDATE tasks SET status = 'Done', completed_at = NOW()
      WHERE id = :id AND user_id = :user_id AND status = 'Assigned' AND assigned_user_id IS NOT NULL
        AND is_deleted = 0"
);
$stmt->execute(['id' => $taskId, 'user_id' => $currentUser['id']]);

if ($stmt->rowCount() === 1) {
    // Notify the assigned student that their task is complete.
    create_notification(
        $pdo,
        (int) $task['assigned_user_id'],
        'task_completed',
        'Task marked as completed',
        'The task "' . $task['title'] . '" has been marked as completed by ' . $currentUser['full_name'] . '. Thank you for your help!',
        $taskId,
        null,
        'tasks/details.php?id=' . $taskId
    );
    $pdo->commit();
    set_flash('success', 'Task marked as Done. Thank you, ' . $task['assigned_name'] . ', for completing it!');
} else {
    $pdo->rollBack();
    set_flash('error', 'The task status could not be changed. Please try again.');
}
redirect('tasks/details.php?id=' . $taskId);
