<?php
/**
 * Registration page.
 *
 * GET  -> show the registration form.
 * POST -> validate the details, then create the account with a hashed password.
 */

require_once __DIR__ . '/../includes/guest_check.php';

$fullName = '';
$email    = '';
$errors   = [];   // field name => error message

if (is_post_request()) {
    verify_csrf();

    $fullName        = clean_full_name(post_string('full_name'));
    $email           = mb_strtolower(post_string('email'));
    $password        = post_password('password');
    $confirmPassword = post_password('confirm_password');

    // ---- 1. Validate every field on the server ---------------------------
    // (The browser also checks some of these, but browser checks can be
    //  bypassed, so the server must never rely on them.)
    // The name and password rules live in includes/functions.php so that
    // the Profile page uses exactly the same rules.

    $nameError = validate_full_name($fullName);
    if ($nameError !== null) {
        $errors['full_name'] = $nameError;
    }

    if ($email === '') {
        $errors['email'] = 'Please enter your email address.';
    } elseif (mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    $passwordError = validate_new_password($password);
    if ($passwordError !== null) {
        $errors['password'] = $passwordError;
    }

    if ($confirmPassword === '') {
        $errors['confirm_password'] = 'Please confirm your password.';
    } elseif ($confirmPassword !== $password) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    // ---- 2. Check that the email is not already registered ---------------
    if (!isset($errors['email'])) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email');
        $stmt->execute(['email' => $email]);
        if ($stmt->fetch() !== false) {
            $errors['email'] = 'An account with this email address already exists.';
        }
    }

    // ---- 3. Save the new user --------------------------------------------
    if (empty($errors)) {
        // password_hash() creates a salted bcrypt hash. Only the hash is stored.
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO users (full_name, email, password) VALUES (:full_name, :email, :password)'
            );
            $stmt->execute([
                'full_name' => $fullName,
                'email'     => $email,
                'password'  => $passwordHash,
            ]);

            set_flash('success', 'Your account has been created. Please log in.');
            redirect('auth/login.php');
        } catch (PDOException $e) {
            // Error 23000 = the UNIQUE email rule. This can happen if two people
            // register the same email at the same moment, after the check above.
            if ($e->getCode() === '23000') {
                $errors['email'] = 'An account with this email address already exists.';
            } else {
                error_log('Registration failed: ' . $e->getMessage());
                $errors['form'] = 'Sorry, something went wrong. Please try again.';
            }
        }
    }
}

$pageTitle = 'Register';
$activeTab = 'register';
require __DIR__ . '/../includes/auth_header.php';
?>

<h2 class="auth-title">Create your account</h2>
<p class="auth-subtitle">Join TaskBoard to post faculty tasks and apply to help with others.</p>

<?php display_flash(); ?>
<?php if (isset($errors['form'])): ?>
    <div class="alert alert-error" role="alert"><?= e($errors['form']) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('auth/register.php')) ?>" class="auth-form" novalidate data-validate>
    <?= csrf_field() ?>

    <div class="form-group">
        <label for="full_name" class="visually-hidden">Full name</label>
        <div class="input-icon <?= isset($errors['full_name']) ? 'has-error' : '' ?>">
            <?= icon('user') ?>
            <input type="text" id="full_name" name="full_name" placeholder="Full name"
                   value="<?= e($fullName) ?>" minlength="2" maxlength="150" autocomplete="name" required autofocus>
        </div>
        <?php field_error($errors, 'full_name'); ?>
    </div>

    <div class="form-group">
        <label for="email" class="visually-hidden">Email address</label>
        <div class="input-icon <?= isset($errors['email']) ? 'has-error' : '' ?>">
            <?= icon('mail') ?>
            <input type="email" id="email" name="email" placeholder="Email address"
                   value="<?= e($email) ?>" maxlength="150" autocomplete="email" required>
        </div>
        <?php field_error($errors, 'email'); ?>
    </div>

    <div class="form-group">
        <label for="password" class="visually-hidden">Password</label>
        <div class="input-icon <?= isset($errors['password']) ? 'has-error' : '' ?>">
            <?= icon('lock') ?>
            <input type="password" id="password" name="password" placeholder="Password"
                   minlength="8" maxlength="72" autocomplete="new-password" required
                   pattern="(?=.*[A-Za-z])(?=.*[0-9]).{8,}"
                   data-required-message="Please enter a password." data-validate-live
                   data-minlength-message="Password must be at least 8 characters long."
                   data-pattern-message="Password must contain at least one letter and one number.">
            <button type="button" class="password-toggle" data-toggle-password="password"
                    aria-label="Show password"><?= icon('eye') ?></button>
        </div>
        <?php if (isset($errors['password'])): ?>
            <?php field_error($errors, 'password'); ?>
        <?php else: /* show the rule until there is an error to show instead */ ?>
            <p class="field-hint">At least 8 characters, including a letter and a number.</p>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label for="confirm_password" class="visually-hidden">Confirm password</label>
        <div class="input-icon <?= isset($errors['confirm_password']) ? 'has-error' : '' ?>">
            <?= icon('lock') ?>
            <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm password"
                   maxlength="72" autocomplete="new-password" required data-match="password"
                   data-required-message="Please confirm your password." data-validate-live>
            <button type="button" class="password-toggle" data-toggle-password="confirm_password"
                    aria-label="Show password"><?= icon('eye') ?></button>
        </div>
        <?php field_error($errors, 'confirm_password'); ?>
    </div>

    <button type="submit" class="btn btn-primary btn-block">Create account</button>
</form>

<div class="auth-divider"><span>OR</span></div>
<p class="auth-switch">
    Already have an account? <a href="<?= e(url('auth/login.php')) ?>">Log in</a>
</p>

<?php require __DIR__ . '/../includes/auth_footer.php'; ?>
