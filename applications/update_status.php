<?php
/**
 * Accept or Reject an application: the UPDATE part of Application CRUD.
 * Receives a POST from the Review Applications page.
 *
 * ACCEPT changes several rows that must stay consistent, so it runs inside
 * a database TRANSACTION. Either ALL of these happen, or NONE of them:
 *   1. the chosen application  -> 'Accepted'
 *   2. the task                -> 'Assigned', assigned_user_id = the applicant
 *   3. every other Pending application for the task -> 'Rejected'
 *
 * REJECT only changes one application -> 'Rejected'. The task stays Open.
 */

require_once __DIR__ . '/../includes/auth_check.php';

if (!is_post_request()) {
    redirect('tasks/my_tasks.php');
}

verify_csrf();

$userId        = (int) $currentUser['id'];
$applicationId = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$decision      = $_POST['decision'] ?? '';

if ($applicationId === false || !in_array($decision, ['accept', 'reject'], true)) {
    set_flash('error', 'Invalid request.');
    redirect('tasks/my_tasks.php');
}

// Find which task the application belongs to (needed for the redirect and the lock).
$stmt = $pdo->prepare('SELECT task_id FROM applications WHERE id = :id');
$stmt->execute(['id' => $applicationId]);
$taskId = $stmt->fetchColumn();

if ($taskId === false) {
    set_flash('error', 'That application could not be found.');
    redirect('tasks/my_tasks.php');
}
$taskId     = (int) $taskId;
$reviewPage = 'applications/review.php?task_id=' . $taskId;

try {
    $pdo->beginTransaction();

    // Lock the task row (FOR UPDATE) until COMMIT. If the owner double-clicks
    // or two requests arrive together, the second one waits here and then
    // sees the task is no longer Open, so two people can never be assigned.
    $stmt = $pdo->prepare('SELECT user_id, status FROM tasks WHERE id = :id FOR UPDATE');
    $stmt->execute(['id' => $taskId]);
    $task = $stmt->fetch();

    // Lock and re-read the application inside the transaction as well.
    $stmt = $pdo->prepare(
        'SELECT applicant_id, status FROM applications WHERE id = :id AND task_id = :task_id FOR UPDATE'
    );
    $stmt->execute(['id' => $applicationId, 'task_id' => $taskId]);
    $application = $stmt->fetch();

    // ---- Business rules ------------------------------------------------
    $isOwner = $task !== false && (int) $task['user_id'] === $userId;

    $error = null;
    if ($task === false || $application === false) {
        $error = 'That application could not be found.';
    } elseif (!$isOwner) {
        $error = 'You can only review applications for tasks that you posted.';
    } elseif ($task['status'] !== 'Open') {
        $error = 'This task is already ' . $task['status'] . ', so its applications can no longer be changed.';
    } elseif ($application['status'] !== 'Pending') {
        $error = 'Only pending applications can be accepted or rejected. This one is already ' . $application['status'] . '.';
    }

    if ($error !== null) {
        $pdo->rollBack();
        set_flash('error', $error);
        redirect($isOwner ? $reviewPage : 'tasks/my_tasks.php');
    }

    if ($decision === 'accept') {
        // 1. Accept this application.
        $stmt = $pdo->prepare("UPDATE applications SET status = 'Accepted' WHERE id = :id");
        $stmt->execute(['id' => $applicationId]);

        // 2. Assign the task to the applicant.
        $stmt = $pdo->prepare(
            "UPDATE tasks SET status = 'Assigned', assigned_user_id = :applicant_id WHERE id = :id"
        );
        $stmt->execute(['applicant_id' => $application['applicant_id'], 'id' => $taskId]);

        // 3. Reject everyone else who is still waiting.
        $stmt = $pdo->prepare(
            "UPDATE applications SET status = 'Rejected'
              WHERE task_id = :task_id AND status = 'Pending' AND id <> :id"
        );
        $stmt->execute(['task_id' => $taskId, 'id' => $applicationId]);
        $autoRejected = $stmt->rowCount();

        $pdo->commit();   // make all three changes permanent together

        $message = 'Application accepted. The task is now assigned.';
        if ($autoRejected > 0) {
            $message .= ' ' . plural($autoRejected, 'other pending application was', 'other pending applications were') . ' rejected automatically.';
        }
        set_flash('success', $message);
    } else {
        $stmt = $pdo->prepare("UPDATE applications SET status = 'Rejected' WHERE id = :id");
        $stmt->execute(['id' => $applicationId]);

        $pdo->commit();
        set_flash('success', 'Application rejected. The task is still open for other applicants.');
    }
} catch (PDOException $e) {
    // Something went wrong in the database: undo every change made in this transaction.
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Application status update failed: ' . $e->getMessage());
    set_flash('error', 'Sorry, the application could not be updated. No changes were made.');
}

redirect($reviewPage);
