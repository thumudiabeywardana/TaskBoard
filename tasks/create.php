<?php
/**
 * Post a Task (Module 4): the CREATE part of Task CRUD.
 *
 * GET  -> show an empty task form.
 * POST -> validate the form and INSERT the task. The logged-in user becomes
 *         the owner, and the status starts as 'Open' (the database default).
 */

require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/task_helpers.php';

$input = [
    'title' => '', 'description' => '', 'category' => '', 'event_name' => '',
    'deadline' => '', 'location' => '', 'required_skills' => '',
];
$errors = [];

if (is_post_request()) {
    verify_csrf();

    $input  = task_input_from_post();
    $errors = validate_task_input($input);

    if (empty($errors)) {
        // user_id comes from the SESSION, never from the form, so nobody can
        // create a task in another user's name. status is not set here: the
        // database default ('Open') is used.
        // The task and the admins' notification are saved together.
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'INSERT INTO tasks (user_id, title, description, category, event_name, deadline, location, required_skills)
             VALUES (:user_id, :title, :description, :category, :event_name, :deadline, :location, :required_skills)'
        );
        $stmt->execute([
            'user_id'         => $currentUser['id'],
            'title'           => $input['title'],
            'description'     => $input['description'],
            'category'        => $input['category'],
            'event_name'      => null_if_empty($input['event_name']),
            'deadline'        => $input['deadline'],
            'location'        => null_if_empty($input['location']),
            'required_skills' => null_if_empty($input['required_skills']),
        ]);

        // lastInsertId() = the id MySQL gave the new task (AUTO_INCREMENT).
        $newTaskId = (int) $pdo->lastInsertId();

        // Let the admins know, so new postings can be checked (monitoring).
        notify_admins(
            $pdo,
            'task_posted',
            'New task posted',
            $currentUser['full_name'] . ' posted a new ' . $input['category'] . ' task: "' . $input['title'] . '".',
            $newTaskId,
            'admin/view_task.php?id=' . $newTaskId
        );
        $pdo->commit();

        set_flash('success', 'Your task has been posted and is now open for applications.');
        redirect('tasks/details.php?id=' . $newTaskId);
    }
}

$pageTitle  = 'Post a Task';
$activePage = 'create';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Post a Task</h1>
        <p class="page-subtitle">Describe a small task for a Faculty of Computing activity. Other members can then apply to help.</p>
    </div>
</div>

<?php
$formAction  = url('tasks/create.php');
$submitLabel = 'Post Task';
$cancelUrl   = url('tasks/my_tasks.php');
require __DIR__ . '/../includes/task_form.php';
?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
