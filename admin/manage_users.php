<?php
/**
 * Admin: Manage Users. A read-only overview of registered accounts
 * (monitoring only: no role changes, no deleting accounts).
 */

require_once __DIR__ . '/../includes/admin_check.php';   // admins only (checked on the server)

$search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
$role   = in_array($_GET['role'] ?? '', ['student', 'admin'], true) ? $_GET['role'] : '';

$conditions = ['1 = 1'];
$params     = [];
if ($search !== '') {
    $likeValue = '%' . addcslashes($search, '%_\\') . '%';
    $conditions[] = '(u.full_name LIKE :s1 OR u.email LIKE :s2)';
    $params += ['s1' => $likeValue, 's2' => $likeValue];
}
if ($role !== '') {
    $conditions[]   = 'u.role = :role';
    $params['role'] = $role;
}

// Each user with their activity, counted with subqueries.
$stmt = $pdo->prepare(
    'SELECT u.id, u.full_name, u.email, u.role, u.created_at,
            (SELECT COUNT(*) FROM tasks t WHERE t.user_id = u.id AND t.is_deleted = 0)   AS tasks_posted,
            (SELECT COUNT(*) FROM tasks t WHERE t.user_id = u.id AND t.is_deleted = 1)   AS tasks_removed,
            (SELECT COUNT(*) FROM applications a WHERE a.applicant_id = u.id)            AS applications_sent,
            (SELECT COUNT(*) FROM tasks t WHERE t.assigned_user_id = u.id AND t.status = \'Done\' AND t.is_deleted = 0) AS tasks_completed
       FROM users u
      WHERE ' . implode(' AND ', $conditions) . '
      ORDER BY u.created_at DESC, u.id DESC'
);
$stmt->execute($params);
$users = $stmt->fetchAll();

$roleCounts = $pdo->query(
    "SELECT COUNT(*) AS all_count, SUM(role = 'student') AS student_count, SUM(role = 'admin') AS admin_count FROM users"
)->fetch();

$roleTabs = [
    ''        => ['All users', (int) $roleCounts['all_count']],
    'student' => ['Students',  (int) $roleCounts['student_count']],
    'admin'   => ['Admins',    (int) $roleCounts['admin_count']],
];

$pageTitle  = 'Manage Users';
$activePage = 'admin_users';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Manage Users</h1>
        <p class="page-subtitle">Registered TaskBoard accounts and their activity.</p>
    </div>
</div>

<nav class="tabs" aria-label="Filter by role">
    <?php foreach ($roleTabs as $value => [$label, $count]): ?>
        <?php $tabQuery = array_filter(['q' => $search, 'role' => $value], fn ($v) => $v !== ''); ?>
        <a href="<?= e(url('admin/manage_users.php' . ($tabQuery ? '?' . http_build_query($tabQuery) : ''))) ?>"
           class="tab <?= $role === $value ? 'is-active' : '' ?>" <?= $role === $value ? 'aria-current="page"' : '' ?>>
            <?= e($label) ?> <span class="tab-count"><?= $count ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<form method="get" action="<?= e(url('admin/manage_users.php')) ?>" class="toolbar toolbar-single">
    <?php if ($role !== ''): ?>
        <input type="hidden" name="role" value="<?= e($role) ?>">
    <?php endif; ?>
    <div class="toolbar-search">
        <?= icon('search', 18) ?>
        <label for="user-search" class="visually-hidden">Search users</label>
        <input type="search" id="user-search" name="q" value="<?= e($search) ?>" maxlength="100" placeholder="Search by name or email">
    </div>
    <button type="submit" class="btn btn-secondary">Search</button>
</form>

<div class="results-bar">
    <p class="results-count"><?= e(plural(count($users), 'user', 'users')) ?><?= $search !== '' ? ' matching “' . e($search) . '”' : '' ?></p>
    <?php if ($search !== ''): ?>
        <a href="<?= e(url('admin/manage_users.php' . ($role !== '' ? '?role=' . $role : ''))) ?>" class="section-link"><?= icon('x', 16) ?> Clear search</a>
    <?php endif; ?>
</div>

<?php if (empty($users)): ?>
    <div class="empty-state">
        <?= icon('users', 36) ?>
        <h3>No users found</h3>
        <p>Try a different name or email address.</p>
    </div>
<?php else: ?>
    <div class="table-card">
        <div class="table-scroll">
            <table class="data-table responsive-table">
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Email</th>
                        <th scope="col">Registered</th>
                        <th scope="col">Role</th>
                        <th scope="col" class="num-col">Tasks posted</th>
                        <th scope="col" class="num-col">Applications</th>
                        <th scope="col" class="num-col">Completed</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $user): ?>
                    <tr>
                        <td class="cell-title">
                            <span class="cell-person">
                                <span class="avatar avatar-sm"><?= e(initials($user['full_name'])) ?></span>
                                <span>
                                    <strong><?= e($user['full_name']) ?></strong>
                                    <?php if ((int) $user['id'] === (int) $currentUser['id']): ?><span class="cell-sub">This is you</span><?php endif; ?>
                                </span>
                            </span>
                        </td>
                        <td data-label="Email" class="text-muted cell-wrap"><?= e($user['email']) ?></td>
                        <td data-label="Registered" class="nowrap text-muted"><?= e(format_date($user['created_at'])) ?></td>
                        <td data-label="Role"><span class="badge badge-role-<?= e($user['role']) ?>"><?= e(ucfirst($user['role'])) ?></span></td>
                        <td data-label="Tasks posted" class="num-col">
                            <?php if ((int) $user['tasks_posted'] > 0): ?>
                                <a href="<?= e(url('admin/manage_tasks.php?q=' . rawurlencode($user['full_name']))) ?>"><?= (int) $user['tasks_posted'] ?></a>
                            <?php else: ?>0<?php endif; ?>
                            <?php if ((int) $user['tasks_removed'] > 0): ?>
                                <span class="pill-count pill-red"><?= (int) $user['tasks_removed'] ?> removed</span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Applications" class="num-col"><?= (int) $user['applications_sent'] ?></td>
                        <td data-label="Completed" class="num-col"><?= (int) $user['tasks_completed'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <p class="table-note">This page is for monitoring only. Accounts and roles are not changed here; admins are created with <code>database/create_admin.php</code>.</p>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
