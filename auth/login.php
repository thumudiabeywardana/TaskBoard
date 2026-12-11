<?php
/**
 * Login page.
 *
 * GET  -> show the login form.
 * POST -> check the email and password; if correct, log the user in.
 */

require_once __DIR__ . '/../includes/guest_check.php';

$email  = '';
$errors = [];   // field name => error message

if (is_post_request()) {
    verify_csrf();

    $email    = mb_strtolower(post_string('email'));
    $password = $_POST['password'] ?? '';
    $password = is_string($password) ? $password : '';

    // ---- 1. Validate the input -------------------------------------------
    if ($email === '') {
        $errors['email'] = 'Please enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    if ($password === '') {
        $errors['password'] = 'Please enter your password.';
    }

    // ---- 2. Check the credentials ----------------------------------------
    if (empty($errors)) {
        $stmt = $pdo->prepare('SELECT id, full_name, password, role FROM users WHERE email = :email');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        // password_verify() hashes the typed password the same way and compares
        // it with the stored hash. The plain password is never stored anywhere.
        //
        // If the email does not exist we still run password_verify() on a dummy
        // hash, so the response takes about the same time either way. Otherwise an
        // attacker could measure the time to find out which emails are registered.
        // (The dummy is a real hash of a random string that nobody knows.)
        $dummyHash  = '$2y$10$fN8N8z4IK0WylF1rlyO/1uEQwHmNtRMfoQbmPSSfHB.ItIHNZmRD6';
        $storedHash = $user !== false ? $user['password'] : $dummyHash;
        $passwordIsCorrect = password_verify($password, $storedHash);

        if ($user !== false && $passwordIsCorrect) {
            // ---- 3. Log in ----------------------------------------------------
            // Give the user a brand-new session ID. Any ID an attacker might have
            // planted before login becomes useless (prevents session fixation).
            session_regenerate_id(true);

            $_SESSION['user_id']   = (int) $user['id'];
            $_SESSION['user_name'] = $user['full_name'];
            $_SESSION['user_role'] = $user['role'];

            // Same login page for everyone; the ROLE stored in the database
            // decides where to go: admin -> Admin Dashboard, student -> Dashboard.
            // (Every admin page checks the role again on the server.)
            set_flash('success', 'Welcome back, ' . $user['full_name'] . '!');
            redirect(home_page_for($user['role']));
        }

        // The same message for "unknown email" and "wrong password", so the
        // form does not reveal which emails have accounts.
        $errors['form'] = 'Invalid email or password.';
    }
}

$pageTitle = 'Log in';
$activeTab = 'login';
require __DIR__ . '/../includes/auth_header.php';
?>

<h2 class="auth-title">Welcome to TaskBoard</h2>
<p class="auth-subtitle">Log in to continue to your Faculty of Computing task board account.</p>

<?php display_flash(); ?>
<?php if (isset($_GET['logged_out'])): ?>
    <div class="alert alert-success" role="alert">You have been logged out.</div>
<?php endif; ?>
<?php if (isset($errors['form'])): ?>
    <div class="alert alert-error" role="alert"><?= e($errors['form']) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('auth/login.php')) ?>" class="auth-form" novalidate data-validate>
    <?= csrf_field() ?>

    <div class="form-group">
        <label for="email" class="visually-hidden">Email address</label>
        <div class="input-icon <?= isset($errors['email']) ? 'has-error' : '' ?>">
            <?= icon('mail') ?>
            <input type="email" id="email" name="email" placeholder="Email address"
                   value="<?= e($email) ?>" maxlength="150" autocomplete="email" required autofocus>
        </div>
        <?php field_error($errors, 'email'); ?>
    </div>

    <div class="form-group">
        <label for="password" class="visually-hidden">Password</label>
        <div class="input-icon <?= isset($errors['password']) ? 'has-error' : '' ?>">
            <?= icon('lock') ?>
            <input type="password" id="password" name="password" placeholder="Password"
                   autocomplete="current-password" required>
            <button type="button" class="password-toggle" data-toggle-password="password"
                    aria-label="Show password"><?= icon('eye') ?></button>
        </div>
        <?php field_error($errors, 'password'); ?>
    </div>

    <button type="submit" class="btn btn-primary btn-block">Log in</button>
</form>

<div class="auth-divider"><span>OR</span></div>
<p class="auth-switch">
    Don't have an account? <a href="<?= e(url('auth/register.php')) ?>">Register now</a>
</p>

<?php require __DIR__ . '/../includes/auth_footer.php'; ?>
