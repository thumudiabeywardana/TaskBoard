<?php
/**
 * Admin: Manage Tasks. Lists tasks posted by ALL students, with search,
 * filters and sorting, and lets the admin view or remove any task.
 *
 * The filters arrive in the URL (GET), e.g.
 *   manage_tasks.php?q=poster&category=Design&status=Open&sort=deadline
 * status can be '' (all active tasks), Open, Assigned, Done or 'removed'.
 */

require_once __DIR__ . '/../includes/admin_check.php';   // admins only (checked on the server)

// ---- 1. Read the filters, accepting only known values -------------------
$search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';

$category = $_GET['category'] ?? '';
if (!in_array($category, TASK_CATEGORIES, true)) {
    $category = '';
}

$status = $_GET['status'] ?? '';
if ($status !== 'removed' && !in_array($status, TASK_STATUSES, true)) {
    $status = '';                                    // '' = every task that is not removed
}

$sortOptions = [
    'newest'   => 't.created_at DESC, t.id DESC',
    'oldest'   => 't.created_at ASC, t.id ASC',
    'deadline' => 't.deadline ASC, t.id DESC',
    'title'    => 't.title ASC',
];
$sort = array_key_exists($_GET['sort'] ?? '', $sortOptions) ? $_GET['sort'] : 'newest';

// ---- 2. Build the WHERE clause (placeholders only, never raw input) -----
$conditions = [];
$params     = [];

if ($status === 'removed') {
    $conditions[] = 't.is_deleted = 1';
} else {
    $conditions[] = 't.is_deleted = 0';
    if ($status !== '') {
        $conditions[]     = 't.status = :status';
        $params['status'] = $status;
    }
}
if ($category !== '') {
    $conditions[]       = 't.category = :category';
    $params['category'] = $category;
}
if ($search !== '') {
    // Search the title, description, event and the OWNER's name.
    $likeValue = '%' . addcslashes($search, '%_\\') . '%';
    $conditions[] = '(t.title LIKE :s1 OR t.description LIKE :s2 OR t.event_name LIKE :s3 OR owner.full_name LIKE :s4)';
    $params += ['s1' => $likeValue, 's2' => $likeValue, 's3' => $likeValue, 's4' => $likeValue];
}

// The ORDER BY text comes from our own fixed list ($sortOptions), never from the URL.
$stmt = $pdo->prepare(
    'SELECT t.id, t.title, t.category, t.event_name, t.status, t.deadline, t.created_at,
            t.is_deleted, t.deletion_reason, t.deleted_at,
            owner.full_name AS owner_name, owner.email AS owner_email,
            (SELECT COUNT(*) FROM applications a WHERE a.task_id = t.id) AS application_count
       FROM tasks t
       JOIN users owner ON owner.id = t.user_id
      WHERE ' . implode(' AND ', $conditions) . '
      ORDER BY ' . $sortOptions[$sort]
);
$stmt->execute($params);
$tasks = $stmt->fetchAll();

// Small counts for the status tabs above the table.
$counts = $pdo->query(
    "SELECT SUM(is_deleted = 0) AS active_count,
            SUM(is_deleted = 0 AND status = 'Open') AS open_count,
            SUM(is_deleted = 0 AND status = 'Assigned') AS assigned_count,
            SUM(is_deleted = 0 AND status = 'Done') AS done_count,
            SUM(is_deleted = 1) AS removed_count
       FROM tasks"
)->fetch();

$statusTabs = [
    ''         => ['All tasks', (int) $counts['active_count']],
    'Open'     => ['Open',      (int) $counts['open_count']],
    'Assigned' => ['Assigned',  (int) $counts['assigned_count']],
    'Done'     => ['Done',      (int) $counts['done_count']],
    'removed'  => ['Removed',   (int) $counts['removed_count']],
];

$filtersActive = $search !== '' || $category !== '' || $sort !== 'newest';

/**
 * URL of this page with one filter changed, keeping the others.
 */
function manage_tasks_url(array $changes): string
{
    $query = array_filter(array_merge([
        'q'        => is_string($_GET['q'] ?? null) ? $_GET['q'] : '',
        'category' => $_GET['category'] ?? '',
        'status'   => $_GET['status'] ?? '',
        'sort'     => $_GET['sort'] ?? '',
    ], $changes), fn ($value) => is_string($value) && $value !== '');
    return url('admin/manage_tasks.php' . ($query ? '?' . http_build_query($query) : ''));
}

$removeReturnTo = 'manage_tasks';
$pageTitle      = 'Manage Tasks';
$activePage     = 'admin_tasks';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Manage Tasks</h1>
        <p class="page-subtitle">All tasks posted by students. Remove postings that are irrelevant, inappropriate, spam or duplicates.</p>
    </div>
</div>

<nav class="tabs" aria-label="Filter by status">
    <?php foreach ($statusTabs as $value => [$label, $count]): ?>
        <a href="<?= e(manage_tasks_url(['status' => $value])) ?>"
           class="tab <?= $status === $value ? 'is-active' : '' ?>" <?= $status === $value ? 'aria-current="page"' : '' ?>>
            <?= e($label) ?> <span class="tab-count"><?= $count ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<form method="get" action="<?= e(url('admin/manage_tasks.php')) ?>" class="toolbar" data-auto-submit>
    <?php if ($status !== ''): ?>
        <input type="hidden" name="status" value="<?= e($status) ?>">
    <?php endif; ?>

    <div class="toolbar-search">
        <?= icon('search', 18) ?>
        <label for="filter-q" class="visually-hidden">Search tasks</label>
        <input type="search" id="filter-q" name="q" value="<?= e($search) ?>" maxlength="100"
               placeholder="Search by title, description, event or owner">
    </div>

    <label class="visually-hidden" for="filter-category">Category</label>
    <select id="filter-category" name="category" class="form-control">
        <option value="">All categories</option>
        <?php foreach (TASK_CATEGORIES as $option): ?>
            <option value="<?= e($option) ?>" <?= $category === $option ? 'selected' : '' ?>><?= e($option) ?></option>
        <?php endforeach; ?>
    </select>

    <label class="visually-hidden" for="filter-sort">Sort by</label>
    <select id="filter-sort" name="sort" class="form-control">
        <option value="newest"   <?= $sort === 'newest' ? 'selected' : '' ?>>Sort: Newest first</option>
        <option value="oldest"   <?= $sort === 'oldest' ? 'selected' : '' ?>>Sort: Oldest first</option>
        <option value="deadline" <?= $sort === 'deadline' ? 'selected' : '' ?>>Sort: Deadline</option>
        <option value="title"    <?= $sort === 'title' ? 'selected' : '' ?>>Sort: Title A–Z</option>
    </select>

    <button type="submit" class="btn btn-secondary" data-hide-with-js>Apply</button>
</form>

<div class="results-bar">
    <p class="results-count"><?= e(plural(count($tasks), 'task', 'tasks')) ?><?= $search !== '' ? ' matching “' . e($search) . '”' : '' ?></p>
    <?php if ($filtersActive): ?>
        <a href="<?= e(manage_tasks_url(['q' => '', 'category' => '', 'sort' => ''])) ?>" class="section-link"><?= icon('x', 16) ?> Clear filters</a>
    <?php endif; ?>
</div>

<?php if (empty($tasks)): ?>
    <div class="empty-state">
        <?= icon($status === 'removed' ? 'shield' : 'search', 36) ?>
        <h3><?= $status === 'removed' ? 'No removed tasks' : 'No tasks found' ?></h3>
        <p><?= $status === 'removed' ? 'Tasks you remove will be listed here with their reason.' : 'Try a different search or filter.' ?></p>
    </div>
<?php else: ?>
    <div class="table-card">
        <div class="table-scroll">
            <table class="data-table responsive-table">
                <thead>
                    <tr>
                        <th scope="col">Task Title</th>
                        <th scope="col">Task Owner</th>
                        <th scope="col">Category</th>
                        <th scope="col">Created</th>
                        <th scope="col">Deadline</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="actions-col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($tasks as $task): ?>
                    <tr class="<?= $task['is_deleted'] ? 'is-removed' : '' ?>">
                        <td class="cell-title">
                            <a href="<?= e(url('admin/view_task.php?id=' . (int) $task['id'])) ?>"><?= e($task['title']) ?></a>
                            <span class="cell-sub">
                                #<?= (int) $task['id'] ?>
                                <?= $task['event_name'] !== null ? ' &middot; ' . e($task['event_name']) : '' ?>
                                &middot; <?= e(plural((int) $task['application_count'], 'application', 'applications')) ?>
                            </span>
                        </td>
                        <td data-label="Task Owner">
                            <span class="cell-person">
                                <span class="avatar avatar-xs"><?= e(initials($task['owner_name'])) ?></span>
                                <?= e($task['owner_name']) ?>
                            </span>
                        </td>
                        <td data-label="Category"><?= badge($task['category']) ?></td>
                        <td data-label="Created" class="nowrap text-muted"><?= e(format_date($task['created_at'])) ?></td>
                        <td data-label="Deadline" class="nowrap text-muted"><?= e(format_date($task['deadline'])) ?></td>
                        <td data-label="Status">
                            <?php if ($task['is_deleted']): ?>
                                <span class="badge badge-removed">Removed</span>
                                <span class="cell-sub"><?= e($task['deletion_reason'] ?? 'No reason') ?> &middot; <?= e(format_date($task['deleted_at'])) ?></span>
                            <?php else: ?>
                                <?= badge($task['status']) ?>
                            <?php endif; ?>
                        </td>
                        <td class="actions-col">
                            <div class="table-actions">
                                <a href="<?= e(url('admin/view_task.php?id=' . (int) $task['id'])) ?>" class="btn btn-sm btn-secondary"><?= icon('eye', 15) ?> View</a>
                                <?php if (!$task['is_deleted']): ?>
                                    <a href="<?= e(url('admin/view_task.php?id=' . (int) $task['id'] . '#remove')) ?>" class="btn btn-sm btn-danger"
                                       data-remove-task="<?= (int) $task['id'] ?>" data-task-title="<?= e($task['title']) ?>"><?= icon('trash', 15) ?> Remove</a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/remove_task_dialog.php'; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
