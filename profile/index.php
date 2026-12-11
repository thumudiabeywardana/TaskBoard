<?php
/**
 * Profile page.
 *
 * Shows the user's account details and activity, and lets them:
 *   1. change their full name
 *   2. change their password (they must type the current password first)
 * The email address is not editable because it is the login identity.
 */

// Profile is shared by students AND admins, so it only needs a login.
require_once __DIR__ . '/../includes/login_check.php';

$userId = (int) $currentUser['id'];
$nameErrors     = [];
$passwordErrors = [];
$fullNameInput  = $currentUser['full_name'];

if (is_post_request()) {
    verify_csrf();

    // The page has two forms; a hidden "action" field says which one was sent.
    $action = post_string('action');

    // ---- Form 1: update full name ---------------------------------------
    if ($action === 'update_name') {
        $fullNameInput = clean_full_name(post_string('full_name'));

        $nameError = validate_full_name($fullNameInput);
        if ($nameError !== null) {
            $nameErrors['full_name'] = $nameError;
        } else {
            // WHERE id = the logged-in user, so a user can only ever change their OWN name.
            $stmt = $pdo->prepare('UPDATE users SET full_name = :full_name WHERE id = :id');
            $stmt->execute(['full_name' => $fullNameInput, 'id' => $userId]);

            set_flash('success', 'Your name has been updated.');
            redirect('profile/index.php');
        }
    }

    // ---- Form 2: change password ----------------------------------------
    if ($action === 'change_password') {
        $currentPassword = post_password('current_password');
        $newPassword     = post_password('new_password');
        $confirmPassword = post_password('confirm_password');

        // The current password is checked against the stored hash, so someone
        // using an unattended logged-in computer cannot change it.
        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = :id');
        $stmt->execute(['id' => $userId]);
        $storedHash = (string) $stmt->fetchColumn();

        if ($currentPassword === '') {
            $passwordErrors['current_password'] = 'Please enter your current password.';
        } elseif (!password_verify($currentPassword, $storedHash)) {
            $passwordErrors['current_password'] = 'Your current password is incorrect.';
        }

        $newPasswordError = validate_new_password($newPassword);
        if ($newPasswordError !== null) {
            $passwordErrors['new_password'] = $newPasswordError;
        } elseif ($currentPassword !== '' && $newPassword === $currentPassword) {
            $passwordErrors['new_password'] = 'Your new password must be different from the current one.';
        }

        if ($confirmPassword === '') {
            $passwordErrors['confirm_password'] = 'Please confirm your new password.';
        } elseif ($confirmPassword !== $newPassword) {
            $passwordErrors['confirm_password'] = 'Passwords do not match.';
        }

        if (empty($passwordErrors)) {
            $stmt = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
            $stmt->execute([
                'password' => password_hash($newPassword, PASSWORD_DEFAULT),
                'id'       => $userId,
            ]);

            // A security-sensitive change, so issue a fresh session ID as well.
            session_regenerate_id(true);

            set_flash('success', 'Your password has been changed.');
            redirect('profile/index.php');
        }
    }
}

// ---- Activity summary (all counted from the database) ----------------
$stmt = $pdo->prepare(
    "SELECT
        (SELECT COUNT(*) FROM tasks        WHERE user_id = :id1 AND is_deleted = 0)            AS tasks_posted,
        (SELECT COUNT(*) FROM applications WHERE applicant_id = :id2)                          AS applications_sent,
        (SELECT COUNT(*) FROM applications WHERE applicant_id = :id3 AND status = 'Accepted')  AS applications_accepted,
        (SELECT COUNT(*) FROM tasks        WHERE assigned_user_id = :id4 AND status = 'Done' AND is_deleted = 0) AS tasks_completed"
);
$stmt->execute(['id1' => $userId, 'id2' => $userId, 'id3' => $userId, 'id4' => $userId]);
$activity = $stmt->fetch();

// An admin does not post or apply, so their summary shows moderation activity instead.
if (is_admin($currentUser)) {
    $stmt = $pdo->prepare(
        'SELECT (SELECT COUNT(*) FROM tasks WHERE deleted_by = :id1)                      AS tasks_removed,
                (SELECT COUNT(*) FROM notifications WHERE user_id = :id2)                 AS notifications_received'
    );
    $stmt->execute(['id1' => $userId, 'id2' => $userId]);
    $adminActivity = $stmt->fetch();
    $profileStats = [
        'Role'                   => 'Admin',
        'Tasks removed'          => (int) $adminActivity['tasks_removed'],
        'Notifications'          => (int) $adminActivity['notifications_received'],
    ];
} else {
    $profileStats = [
        'Tasks posted'          => (int) $activity['tasks_posted'],
        'Applications sent'     => (int) $activity['applications_sent'],
        'Applications accepted' => (int) $activity['applications_accepted'],
        'Tasks completed'       => (int) $activity['tasks_completed'],
    ];
}

$pageTitle  = 'Profile';
$activePage = 'profile';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Profile</h1>
        <p class="page-subtitle">Your account details and activity on TaskBoard.</p>
    </div>
</div>

<div class="profile-layout">
    <!-- Left: account summary -->
    <section class="card profile-summary">
        <span class="avatar avatar-lg"><?= e(initials($currentUser['full_name'])) ?></span>
        <h2 class="profile-name"><?= e($currentUser['full_name']) ?></h2>
        <p class="profile-email"><?= e($currentUser['email']) ?></p>
        <p class="profile-since"><?= icon('calendar', 16) ?> Member since <?= e(format_date($currentUser['created_at'])) ?></p>

        <dl class="profile-stats">
            <?php foreach ($profileStats as $statLabel => $statValue): ?>
                <div><dt><?= e($statLabel) ?></dt><dd><?= e((string) $statValue) ?></dd></div>
            <?php endforeach; ?>
        </dl>
    </section>

    <div class="profile-forms">
        <!-- Form 1: account details -->
        <section class="card">
            <h2 class="card-title">Account details</h2>
            <form method="post" action="<?= e(url('profile/index.php')) ?>" novalidate data-validate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_name">

                <div class="form-group">
                    <label for="full_name" class="form-label">Full name</label>
                    <input type="text" id="full_name" name="full_name" class="form-control <?= isset($nameErrors['full_name']) ? 'has-error' : '' ?>"
                           value="<?= e($fullNameInput) ?>" minlength="2" maxlength="150" autocomplete="name" required
                           placeholder="Full name">
                    <?php field_error($nameErrors, 'full_name'); ?>
                </div>

                <div class="form-group">
                    <label for="email" class="form-label">Email address</label>
                    <input type="email" id="email" class="form-control" value="<?= e($currentUser['email']) ?>" disabled>
                    <p class="field-hint">Your email is used to log in and cannot be changed.</p>
                </div>

                <button type="submit" class="btn btn-primary">Save changes</button>
            </form>
        </section>

        <!-- Form 2: change password -->
        <section class="card">
            <h2 class="card-title">Change password</h2>
            <form method="post" action="<?= e(url('profile/index.php')) ?>" novalidate data-validate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_password">

                <div class="form-group">
                    <label for="current_password" class="form-label">Current password</label>
                    <input type="password" id="current_password" name="current_password"
                           class="form-control <?= isset($passwordErrors['current_password']) ? 'has-error' : '' ?>"
                           autocomplete="current-password" required placeholder="Current password"
                           data-required-message="Please enter your current password.">
                    <?php field_error($passwordErrors, 'current_password'); ?>
                </div>

                <div class="form-group">
                    <label for="new_password" class="form-label">New password</label>
                    <input type="password" id="new_password" name="new_password"
                           class="form-control <?= isset($passwordErrors['new_password']) ? 'has-error' : '' ?>"
                           minlength="8" maxlength="72" autocomplete="new-password" required placeholder="New password"
                           pattern="(?=.*[A-Za-z])(?=.*[0-9]).{8,}" data-validate-live
                           data-required-message="Please enter a new password."
                           data-minlength-message="Password must be at least 8 characters long."
                           data-pattern-message="Password must contain at least one letter and one number.">
                    <?php if (isset($passwordErrors['new_password'])): ?>
                        <?php field_error($passwordErrors, 'new_password'); ?>
                    <?php else: ?>
                        <p class="field-hint">At least 8 characters, including a letter and a number.</p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="confirm_password" class="form-label">Confirm new password</label>
                    <input type="password" id="confirm_password" name="confirm_password"
                           class="form-control <?= isset($passwordErrors['confirm_password']) ? 'has-error' : '' ?>"
                           maxlength="72" autocomplete="new-password" required placeholder="Confirm new password"
                           data-match="new_password" data-validate-live
                           data-required-message="Please confirm your new password.">
                    <?php field_error($passwordErrors, 'confirm_password'); ?>
                </div>

                <button type="submit" class="btn btn-primary">Change password</button>
            </form>
        </section>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
