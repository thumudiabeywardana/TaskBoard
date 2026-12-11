<?php
/**
 * Browse Tasks (Module 2): READ part of Task CRUD for the task list.
 * Figma: "Available Tasks" (UI Design PDF, page 3).
 *
 * Lists tasks posted by OTHER users (your own tasks are on My Tasks).
 * The filters arrive in the URL (GET), e.g.
 *   browse.php?q=poster&event=AI+Workshop&category=Design&status=Open&sort=deadline
 * so a filtered list can be bookmarked or shared.
 */

require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/task_helpers.php';

// ---- 1. Read the filters, accepting only known values -------------------
$search   = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$search   = mb_substr($search, 0, 100);

// Event: only accept a name that really exists in the database.
$eventNames = existing_event_names($pdo);
$event = $_GET['event'] ?? '';
if (!in_array($event, $eventNames, true)) {
    $event = '';                          // '' = all events
}

$category = $_GET['category'] ?? '';
if (!in_array($category, TASK_CATEGORIES, true)) {
    $category = '';                       // '' = all categories
}

// By default only Open tasks are shown, because those are the ones you can apply for.
$status = $_GET['status'] ?? 'Open';
if ($status !== 'all' && !in_array($status, TASK_STATUSES, true)) {
    $status = 'Open';
}

$sort = ($_GET['sort'] ?? '') === 'deadline' ? 'deadline' : 'newest';

// ---- 2. Build the WHERE clause from the chosen filters ------------------
// Each condition uses a named placeholder, so user input never becomes part
// of the SQL text itself (prevents SQL injection).
$conditions = ['t.user_id <> :user_id', 't.is_deleted = 0'];   // never list removed tasks
$params     = ['user_id' => $currentUser['id']];

if ($search !== '') {
    // LIKE '%word%' finds the word anywhere in the title, description, category or event.
    // addcslashes() makes % and _ typed by the user match literally.
    $conditions[]    = '(t.title LIKE :search1 OR t.description LIKE :search2
                         OR t.category LIKE :search3 OR t.event_name LIKE :search4)';
    $likeValue       = '%' . addcslashes($search, '%_\\') . '%';
    $params['search1'] = $likeValue;
    $params['search2'] = $likeValue;
    $params['search3'] = $likeValue;
    $params['search4'] = $likeValue;
}
if ($event !== '') {
    $conditions[]    = 't.event_name = :event';
    $params['event'] = $event;
}
if ($category !== '') {
    $conditions[]       = 't.category = :category';
    $params['category'] = $category;
}
if ($status !== 'all') {
    $conditions[]     = 't.status = :status';
    $params['status'] = $status;
}

// The ORDER BY text comes from a fixed list chosen by our own code (never
// from the URL directly), because column names cannot be placeholders.
$orderBy = $sort === 'deadline'
    ? 't.deadline ASC, t.created_at DESC'
    : 't.created_at DESC, t.id DESC';

$sql = 'SELECT t.id, t.title, t.description, t.category, t.event_name, t.status, t.deadline, t.created_at,
               u.full_name AS poster_name,
               (SELECT COUNT(*) FROM applications a WHERE a.task_id = t.id) AS application_count
          FROM tasks t
          JOIN users u ON u.id = t.user_id
         WHERE ' . implode(' AND ', $conditions) . '
         ORDER BY ' . $orderBy;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tasks = $stmt->fetchAll();

$filtersActive = $search !== '' || $event !== '' || $category !== '' || $status !== 'Open' || $sort !== 'newest';

$pageTitle  = 'Browse Tasks';
$activePage = 'browse';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Available Tasks</h1>
        <p class="page-subtitle">Find and apply for tasks posted by Faculty of Computing members and students.</p>
    </div>
    <a href="<?= e(url('tasks/create.php')) ?>" class="btn btn-primary"><?= icon('plus-box') ?> Post a Task</a>
</div>

<!-- Filters toolbar: search + dropdowns. Changing a dropdown submits the form (see script.js) -->
<form method="get" action="<?= e(url('tasks/browse.php')) ?>" class="toolbar" data-auto-submit>
    <div class="toolbar-search">
        <?= icon('search', 18) ?>
        <label class="visually-hidden" for="filter-q">Search tasks</label>
        <input type="search" id="filter-q" name="q" value="<?= e($search) ?>" maxlength="100"
               placeholder="Search tasks or events">
    </div>

    <label class="visually-hidden" for="filter-event">Event</label>
    <select id="filter-event" name="event" class="form-control">
        <option value="">All events</option>
        <?php foreach ($eventNames as $option): ?>
            <option value="<?= e($option) ?>" <?= $event === $option ? 'selected' : '' ?>><?= e($option) ?></option>
        <?php endforeach; ?>
    </select>

    <label class="visually-hidden" for="filter-category">Category</label>
    <select id="filter-category" name="category" class="form-control">
        <option value="">All categories</option>
        <?php foreach (TASK_CATEGORIES as $option): ?>
            <option value="<?= e($option) ?>" <?= $category === $option ? 'selected' : '' ?>><?= e($option) ?></option>
        <?php endforeach; ?>
    </select>

    <label class="visually-hidden" for="filter-status">Status</label>
    <select id="filter-status" name="status" class="form-control">
        <option value="Open"     <?= $status === 'Open' ? 'selected' : '' ?>>Status: Open</option>
        <option value="Assigned" <?= $status === 'Assigned' ? 'selected' : '' ?>>Status: Assigned</option>
        <option value="Done"     <?= $status === 'Done' ? 'selected' : '' ?>>Status: Done</option>
        <option value="all"      <?= $status === 'all' ? 'selected' : '' ?>>All statuses</option>
    </select>

    <label class="visually-hidden" for="filter-sort">Sort by</label>
    <select id="filter-sort" name="sort" class="form-control">
        <option value="newest"   <?= $sort === 'newest' ? 'selected' : '' ?>>Sort: Newest</option>
        <option value="deadline" <?= $sort === 'deadline' ? 'selected' : '' ?>>Sort: Deadline</option>
    </select>

    <!-- Shown only if JavaScript is off; with JavaScript the dropdowns submit on change -->
    <button type="submit" class="btn btn-secondary" data-hide-with-js>Apply</button>
</form>

<div class="results-bar">
    <p class="results-count">
        <?= e(plural(count($tasks), 'task', 'tasks')) ?> found<?= $search !== '' ? ' for “' . e($search) . '”' : '' ?><?= $event !== '' ? ' in ' . e($event) : '' ?>
    </p>
    <?php if ($filtersActive): ?>
        <a href="<?= e(url('tasks/browse.php')) ?>" class="section-link"><?= icon('x', 16) ?> Clear filters</a>
    <?php endif; ?>
</div>

<?php if (empty($tasks)): ?>
    <div class="empty-state">
        <?= icon('search', 36) ?>
        <h3>No tasks match your search</h3>
        <p>Try a different word, another category, or a different status.</p>
        <?php if ($filtersActive): ?>
            <a href="<?= e(url('tasks/browse.php')) ?>" class="btn btn-primary">Show all open tasks</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="task-grid">
        <?php foreach ($tasks as $task): ?>
            <?php require __DIR__ . '/../includes/task_card.php'; ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
