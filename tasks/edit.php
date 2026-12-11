<?php
/**
 * Edit Task: the UPDATE part of Task CRUD.
 *
 * Rules (checked on the server on every request):
 *   - the task must exist,
 *   - only the task's OWNER may edit it,
 *   - only Open tasks can be edited (after someone is assigned, the task
 *     details are fixed so the assigned person's agreement does not change).
 */

require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/task_helpers.php';

$taskId = task_id_from_query();
$task   = $taskId > 0 ? find_task($pdo, $taskId) : null;

if ($task === null) {
    show_task_not_found($currentUser);
}

// Ownership check: never trust the id in the URL on its own.
if ((int) $task['user_id'] !== (int) $currentUser['id']) {
    set_flash('error', 'You can only edit tasks that you posted.');
    redirect('tasks/details.php?id=' . $taskId);
}

if ($task['status'] !== 'Open') {
    set_flash('error', 'Only Open tasks can be edited. This task is ' . $task['status'] . '.');
    redirect('tasks/details.php?id=' . $taskId);
}

// Start with the values currently stored in the database.
$input = [
    'title'           => $task['title'],
    'description'     => $task['description'],
    'category'        => $task['category'],
    'event_name'      => $task['event_name'] ?? '',
    'deadline'        => $task['deadline'],
    'location'        => $task['location'] ?? '',
    'required_skills' => $task['required_skills'] ?? '',
];
$errors = [];

if (is_post_request()) {
    verify_csrf();

    $input  = task_input_from_post();
    $errors = validate_task_input($input);

    // An unchanged deadline that has since passed is allowed to stay,
    // so the owner can still fix a typo in the title of an older task.
    if (isset($errors['deadline']) && $input['deadline'] === $task['deadline']) {
        unset($errors['deadline']);
    }

    if (empty($errors)) {
        // The WHERE clause repeats the owner and status checks, so the update
        // can only ever change this user's own Open task.
        $stmt = $pdo->prepare(
            "UPDATE tasks
                SET title = :title, description = :description, category = :category,
                    event_name = :event_name, deadline = :deadline, location = :location, required_skills = :required_skills
              WHERE id = :id AND user_id = :user_id AND status = 'Open' AND is_deleted = 0"
        );
        $stmt->execute([
            'title'           => $input['title'],
            'description'     => $input['description'],
            'category'        => $input['category'],
            'event_name'      => null_if_empty($input['event_name']),
            'deadline'        => $input['deadline'],
            'location'        => null_if_empty($input['location']),
            'required_skills' => null_if_empty($input['required_skills']),
            'id'              => $taskId,
            'user_id'         => $currentUser['id'],
        ]);

        set_flash('success', 'Your changes have been saved.');
        redirect('tasks/details.php?id=' . $taskId);
    }
}

$pageTitle  = 'Edit Task';
$activePage = 'my_tasks';
require __DIR__ . '/../includes/header.php';
?>

<a href="<?= e(url('tasks/details.php?id=' . $taskId)) ?>" class="back-link"><?= icon('arrow-left', 16) ?> Back to task</a>

<div class="page-header">
    <div>
        <h1 class="page-title">Edit Task</h1>
        <p class="page-subtitle">Update the details of your task. Applicants will see the new information.</p>
    </div>
</div>

<?php
$formAction  = url('tasks/edit.php?id=' . $taskId);
$submitLabel = 'Save Changes';
$cancelUrl   = url('tasks/details.php?id=' . $taskId);
require __DIR__ . '/../includes/task_form.php';
?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
