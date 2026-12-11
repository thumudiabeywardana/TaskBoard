<?php
/**
 * Apply for a Task: the CREATE part of Application CRUD.
 *
 * GET  -> show the task summary and the application form.
 * POST -> check every rule again on the server, then INSERT the application
 *         with status 'Pending' (the database default).
 *
 * Rules (application_blocked_reason() in task_helpers.php):
 *   not your own task, task is Open, deadline not passed, not applied before.
 */

require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/task_helpers.php';

$userId = (int) $currentUser['id'];
$taskId = task_id_from_query('task_id');
$task   = $taskId > 0 ? find_task($pdo, $taskId) : null;

if ($task === null) {
    show_task_not_found($currentUser);
}

// Check the rules before showing the form, too, so nobody fills in a form
// that can never be accepted.
$blockedReason = application_blocked_reason($pdo, $task, $userId);
if ($blockedReason !== null) {
    set_flash('error', $blockedReason);
    redirect('tasks/details.php?id=' . $taskId);
}

$message = '';
$errors  = [];

if (is_post_request()) {
    verify_csrf();

    $message = post_string('application_message');

    if ($message === '') {
        $errors['application_message'] = 'Please write a short message to the task owner.';
    } elseif (mb_strlen($message) < 20) {
        $errors['application_message'] = 'Your message must be at least 20 characters, so the owner can decide.';
    } elseif (mb_strlen($message) > 2000) {
        $errors['application_message'] = 'Your message must be no longer than 2000 characters.';
    }

    if (empty($errors)) {
        // INSERT ... SELECT: the row is only inserted if the task is STILL Open
        // and not the user's own at this exact moment. If the owner accepted
        // someone a second ago, the SELECT finds no row and nothing is inserted.
        // applicant_id comes from the session, never from the form.
        $stmt = $pdo->prepare(
            "INSERT INTO applications (task_id, applicant_id, application_message)
             SELECT id, :applicant_id, :message
               FROM tasks
              WHERE id = :task_id AND status = 'Open' AND is_deleted = 0 AND user_id <> :owner_check"
        );

        try {
            // The application and the owner's notification are saved together.
            $pdo->beginTransaction();

            $stmt->execute([
                'applicant_id' => $userId,
                'message'      => $message,
                'task_id'      => $taskId,
                'owner_check'  => $userId,
            ]);

            if ($stmt->rowCount() === 1) {
                $applicationId = (int) $pdo->lastInsertId();

                // Notification for the task OWNER, linking to the review page.
                create_notification(
                    $pdo,
                    (int) $task['user_id'],
                    'application_received',
                    'New application received',
                    $currentUser['full_name'] . ' has applied for your task "' . $task['title'] . '".',
                    $taskId,
                    $applicationId,
                    'applications/review.php?task_id=' . $taskId
                );

                $pdo->commit();
                set_flash('success', 'Your application has been sent. You can follow its status on My Applications.');
                redirect('tasks/details.php?id=' . $taskId);
            }
            $pdo->rollBack();
            set_flash('error', 'This task is no longer accepting applications.');
            redirect('tasks/details.php?id=' . $taskId);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // 23000 = the UNIQUE (task_id, applicant_id) rule: already applied
            // (e.g. the form was submitted twice).
            if ($e->getCode() === '23000') {
                set_flash('error', 'You have already applied for this task.');
                redirect('tasks/details.php?id=' . $taskId);
            }
            throw $e;
        }
    }
}

$pageTitle  = 'Apply for a Task';
$activePage = 'browse';
require __DIR__ . '/../includes/header.php';
?>

<a href="<?= e(url('tasks/details.php?id=' . $taskId)) ?>" class="back-link"><?= icon('arrow-left', 16) ?> Back to task</a>

<div class="page-header">
    <div>
        <h1 class="page-title">Apply for this Task</h1>
        <p class="page-subtitle">Tell the task owner why you would like to help.</p>
    </div>
</div>

<div class="apply-layout">
    <form method="post" action="<?= e(url('applications/apply.php?task_id=' . $taskId)) ?>" class="card" novalidate data-validate>
        <?= csrf_field() ?>

        <div class="form-group">
            <label for="application_message" class="form-label">Your message <span class="required">*</span></label>
            <textarea id="application_message" name="application_message" rows="8"
                      class="form-control <?= isset($errors['application_message']) ? 'has-error' : '' ?>"
                      minlength="20" maxlength="2000" required
                      placeholder="e.g. Your relevant skills or experience, and when you are available."
                      data-required-message="Please write a short message to the task owner."
                      data-minlength-message="Your message must be at least 20 characters long."><?= e($message) ?></textarea>
            <?php if (isset($errors['application_message'])): ?>
                <?php field_error($errors, 'application_message'); ?>
            <?php else: ?>
                <p class="field-hint">20 to 2000 characters. The task owner will see this message, your name and your email.</p>
            <?php endif; ?>
        </div>

        <div class="form-actions">
            <a href="<?= e(url('tasks/details.php?id=' . $taskId)) ?>" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><?= icon('send', 18) ?> Submit Application</button>
        </div>
    </form>

    <aside class="card apply-summary">
        <div class="task-card-top">
            <?= badge($task['category']) ?>
            <?= badge($task['status']) ?>
        </div>
        <?php if (!empty($task['event_name'])): ?>
            <p class="task-event"><?= icon('calendar', 15) ?> Event: <strong><?= e($task['event_name']) ?></strong></p>
        <?php endif; ?>
        <h2 class="apply-summary-title"><?= e($task['title']) ?></h2>
        <p class="task-card-text"><?= e(excerpt($task['description'], 220)) ?></p>
        <dl class="apply-summary-list">
            <div><dt>Posted by</dt><dd><?= e($task['poster_name']) ?></dd></div>
            <div><dt>Deadline</dt><dd><?= e(format_date($task['deadline'])) ?></dd></div>
            <div><dt>Applications so far</dt><dd><?= (int) $task['application_count'] ?></dd></div>
        </dl>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
