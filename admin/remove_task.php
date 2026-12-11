<?php
/**
 * Admin: REMOVE a task (soft delete).
 *
 * Receives a POST from the "Remove task" confirmation dialog
 * (Admin Dashboard, Manage Tasks or the admin task view).
 *
 * The task row is NOT deleted. Inside one transaction we:
 *   1. lock the task and check it exists and is not already removed,
 *   2. mark it removed: is_deleted = 1, deleted_at, deleted_by, reason, note,
 *   3. notify the task owner (with the reason).
 * Because the row stays, its applications are kept for audit purposes,
 * and its business status (Open / Assigned / Done) is not changed.
 *
 * From then on, every student page treats the task as "not found"
 * (find_task() and the lists only load tasks WHERE is_deleted = 0),
 * so nobody can apply for, edit, assign or complete it.
 */

require_once __DIR__ . '/../includes/admin_check.php';   // admins only (checked on the server)
require_once __DIR__ . '/../includes/task_helpers.php';

if (!is_post_request()) {
    redirect('admin/manage_tasks.php');
}

verify_csrf();

$taskId = filter_var($_POST['task_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$reason = post_string('reason');
$note   = post_string('note');

// Where to go back to afterwards: only these known pages are accepted.
$returnPages = [
    'dashboard'    => 'admin/dashboard.php',
    'manage_tasks' => 'admin/manage_tasks.php',
    'view_task'    => 'admin/view_task.php?id=' . (int) $taskId,
];
$returnTo = $returnPages[post_string('return_to')] ?? 'admin/manage_tasks.php';

// ---- Validate the input ---------------------------------------------------
if ($taskId === false) {
    set_flash('error', 'Invalid request.');
    redirect('admin/manage_tasks.php');
}
if ($reason !== '' && !in_array($reason, TASK_REMOVAL_REASONS, true)) {
    set_flash('error', 'Please choose a reason from the list.');
    redirect($returnTo);
}
if (mb_strlen($note) > 500) {
    set_flash('error', 'The explanation must be no longer than 500 characters.');
    redirect($returnTo);
}

try {
    $pdo->beginTransaction();

    // Lock the task row until COMMIT, so the owner cannot accept an applicant
    // or mark it Done at the same moment as it is being removed.
    $stmt = $pdo->prepare('SELECT id, user_id, title, is_deleted FROM tasks WHERE id = :id FOR UPDATE');
    $stmt->execute(['id' => $taskId]);
    $task = $stmt->fetch();

    if ($task === false) {
        $pdo->rollBack();
        set_flash('error', 'That task could not be found.');
        redirect('admin/manage_tasks.php');
    }
    if ((int) $task['is_deleted'] === 1) {
        $pdo->rollBack();
        set_flash('error', 'This task has already been removed.');
        redirect($returnTo);
    }

    // 1. Mark the task as removed (soft delete). Nothing else is deleted.
    $stmt = $pdo->prepare(
        'UPDATE tasks
            SET is_deleted = 1, deleted_at = NOW(), deleted_by = :admin_id,
                deletion_reason = :reason, deletion_note = :note
          WHERE id = :id AND is_deleted = 0'
    );
    $stmt->execute([
        'admin_id' => $currentUser['id'],
        'reason'   => null_if_empty($reason),
        'note'     => null_if_empty($note),
        'id'       => $taskId,
    ]);

    // 2. Tell the owner, including the reason where one was given.
    //    The link opens a page that explains the removal (only the owner can open it).
    $message = 'Your task "' . $task['title'] . '" has been removed by an administrator.';
    if ($reason !== '') {
        $message .= ' Reason: ' . $reason . '.';
    }
    if ($note !== '') {
        $message .= ' ' . $note;
    }
    create_notification(
        $pdo,
        (int) $task['user_id'],
        'task_removed',
        'Your task has been removed',
        $message,
        $taskId,
        null,
        'tasks/removed.php?id=' . $taskId
    );

    $pdo->commit();   // the removal and the notification are saved together
    set_flash('success', 'The task "' . $task['title'] . '" has been removed and its owner has been notified.');
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Admin task removal failed: ' . $e->getMessage());
    set_flash('error', 'Sorry, the task could not be removed. No changes were made.');
}

redirect($returnTo);
