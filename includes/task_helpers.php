<?php
/**
 * Helper functions for the Task pages (create, edit, details, delete).
 * Keeping the shared logic here means every task page uses exactly the
 * same rules and queries.
 */

/**
 * Read the task id from the URL (?id=5). Returns 0 if it is missing or not a positive whole number.
 */
function task_id_from_query(string $key = 'id'): int
{
    $id = filter_var($_GET[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? 0 : $id;
}

/**
 * Load one task with its poster's name, the assigned user's name and its
 * number of applications. Returns null if no task has this id.
 *
 * Tasks REMOVED by an admin (is_deleted = 1) are treated as "not found",
 * so no student page can show, edit, apply for or assign them.
 * Only the admin pages pass $includeRemoved = true.
 */
function find_task(PDO $pdo, int $taskId, bool $includeRemoved = false): ?array
{
    $stmt = $pdo->prepare(
        'SELECT t.*,
                poster.full_name   AS poster_name,
                poster.email       AS poster_email,
                assignee.full_name AS assigned_name,
                remover.full_name  AS removed_by_name,
                (SELECT COUNT(*) FROM applications a WHERE a.task_id = t.id) AS application_count
           FROM tasks t
           JOIN users poster        ON poster.id   = t.user_id
           LEFT JOIN users assignee ON assignee.id = t.assigned_user_id
           LEFT JOIN users remover  ON remover.id  = t.deleted_by
          WHERE t.id = :id' . ($includeRemoved ? '' : ' AND t.is_deleted = 0')
    );
    $stmt->execute(['id' => $taskId]);
    $task = $stmt->fetch();
    return $task === false ? null : $task;
}

/**
 * Show a "task not found" page (HTTP 404) inside the normal layout and stop.
 * Used when the id in the URL does not match any task.
 */
function show_task_not_found(array $currentUser): void
{
    http_response_code(404);
    $pageTitle  = 'Task not found';
    $activePage = 'browse';
    require __DIR__ . '/header.php';
    echo '<div class="empty-state">' . icon('inbox', 36)
        . '<h3>Task not found</h3>'
        . '<p>This task does not exist, or it has been deleted or removed.</p>'
        . '<a href="' . e(url('tasks/browse.php')) . '" class="btn btn-primary">Back to tasks</a></div>';
    require __DIR__ . '/footer.php';
    exit;
}

/**
 * Collect the task form fields from $_POST (used by Create and Edit).
 */
function task_input_from_post(): array
{
    return [
        'title'           => post_string('title'),
        'description'     => post_string('description'),
        'category'        => post_string('category'),
        // Collapse repeated spaces so "AI  Workshop" and "AI Workshop" are the same event.
        'event_name'      => preg_replace('/[\s\p{Z}]+/u', ' ', post_string('event_name')),
        'deadline'        => post_string('deadline'),
        'location'        => post_string('location'),
        'required_skills' => post_string('required_skills'),
    ];
}

/**
 * Validate the task form on the server. Returns an array of
 * field name => error message (an empty array means everything is valid).
 */
function validate_task_input(array $input): array
{
    $errors = [];

    // Title: required, 5-200 characters (VARCHAR(200) in the database).
    if ($input['title'] === '') {
        $errors['title'] = 'Please enter a task title.';
    } elseif (mb_strlen($input['title']) < 5 || mb_strlen($input['title']) > 200) {
        $errors['title'] = 'Title must be between 5 and 200 characters.';
    }

    // Description: required, 20-5000 characters.
    if ($input['description'] === '') {
        $errors['description'] = 'Please describe the task.';
    } elseif (mb_strlen($input['description']) < 20) {
        $errors['description'] = 'Description must be at least 20 characters, so applicants understand the task.';
    } elseif (mb_strlen($input['description']) > 5000) {
        $errors['description'] = 'Description must be no longer than 5000 characters.';
    }

    // Category: must be one of the allowed values (never trust the <select>).
    if (!in_array($input['category'], TASK_CATEGORIES, true)) {
        $errors['category'] = 'Please choose a category from the list.';
    }

    // Deadline: a real date in the format YYYY-MM-DD, not in the past,
    // and at most one year ahead (catches typing mistakes such as year 20266).
    $deadline = DateTime::createFromFormat('!Y-m-d', $input['deadline']);
    $isRealDate = $deadline !== false && $deadline->format('Y-m-d') === $input['deadline'];
    $today = new DateTime('today');

    if ($input['deadline'] === '') {
        $errors['deadline'] = 'Please choose a deadline.';
    } elseif (!$isRealDate) {
        $errors['deadline'] = 'Please enter a valid date.';
    } elseif ($deadline < $today) {
        $errors['deadline'] = 'The deadline cannot be in the past.';
    } elseif ($deadline > (clone $today)->modify('+1 year')) {
        $errors['deadline'] = 'The deadline must be within one year from today.';
    }

    // Event: required, 3-150 characters (VARCHAR(150) in the database).
    if ($input['event_name'] === '') {
        $errors['event_name'] = 'Please enter the event this task is for.';
    } elseif (mb_strlen($input['event_name']) < 3 || mb_strlen($input['event_name']) > 150) {
        $errors['event_name'] = 'Event name must be between 3 and 150 characters.';
    }

    // Optional fields: only their length is checked.
    if (mb_strlen($input['location']) > 150) {
        $errors['location'] = 'Location must be no longer than 150 characters.';
    }
    if (mb_strlen($input['required_skills']) > 255) {
        $errors['required_skills'] = 'Required skills must be no longer than 255 characters.';
    }

    return $errors;
}

/**
 * Every event name used by at least one task, A-Z.
 * Used for the "All Events" filter on Browse and the suggestions in the task form.
 */
function existing_event_names(PDO $pdo): array
{
    return $pdo->query(
        'SELECT DISTINCT event_name FROM tasks WHERE event_name IS NOT NULL AND is_deleted = 0 ORDER BY event_name'
    )->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Empty optional fields are stored as NULL rather than an empty string.
 */
function null_if_empty(string $value): ?string
{
    return $value === '' ? null : $value;
}

/**
 * The logged-in user's application for a task, or null if they have not applied.
 */
function find_my_application(PDO $pdo, int $taskId, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, status, applied_at FROM applications WHERE task_id = :task_id AND applicant_id = :user_id'
    );
    $stmt->execute(['task_id' => $taskId, 'user_id' => $userId]);
    $application = $stmt->fetch();
    return $application === false ? null : $application;
}

/**
 * The application rules in one place. Returns the reason the user may NOT
 * apply for this task, or null if they may apply.
 * Used by Task Details (to decide whether to show the Apply button) and by
 * apply.php (to enforce the rules on the server).
 */
function application_blocked_reason(PDO $pdo, array $task, int $userId): ?string
{
    if ((int) $task['user_id'] === $userId) {
        return 'You cannot apply for your own task.';
    }
    if ($task['status'] !== 'Open') {
        return 'This task is ' . $task['status'] . ' and is no longer accepting applications.';
    }
    if (deadline_has_passed($task)) {
        return 'The deadline for this task has passed, so it is no longer accepting applications.';
    }
    if (find_my_application($pdo, (int) $task['id'], $userId) !== null) {
        return 'You have already applied for this task.';
    }
    return null;
}

/**
 * Has this task's deadline already passed? (Only meaningful while it is Open.)
 */
function deadline_has_passed(array $task): bool
{
    return $task['deadline'] < date('Y-m-d');
}
