<?php
/**
 * SulAIt! - register.php
 * Phase 4: User registration (form + processing in one file).
 * Location: C:\xampp\htdocs\sulait\register.php
 *
 * Note: users has NO role column. Roles live in household_members.
 *
 * Expects these helpers from the Phase 3 foundation:
 *   $pdo                      (includes/bootstrap.php via config/database.php)
 *   is_logged_in()            (includes/auth.php)
 *   e($value)                 (includes/functions.php)  HTML escape
 *   redirect($path)           (includes/functions.php)
 *   flash_set($type, $msg)    (includes/functions.php)
 *   csrf_field()              (includes/csrf.php)       hidden csrf_token input
 *   csrf_verify($token)       (includes/csrf.php)       returns bool
 */

require_once __DIR__ . '/includes/bootstrap.php';

// Already logged in? No need to register.
if (is_logged_in()) {
    redirect('dashboard.php');
}

$errors = [];
$old    = ['full_name' => '', 'email' => ''];   // sticky values (never the password)

/* ===================== PROCESS (POST) ===================== */
if (is_post_request()) {

    // 1. CSRF check first
    if (!csrf_verify()) {
        $errors[] = 'Your session expired or the form was invalid. Please try again.';
    } else {

        // 2. Read input
        // post_string() rejects array-shaped input instead of passing it to trim().
        $full_name = post_string('full_name');
        $email = strtolower(post_string('email'));
        $password = isset($_POST['password']) && is_string($_POST['password'])
            ? $_POST['password'] : '';
        $confirm_password = isset($_POST['confirm_password']) && is_string($_POST['confirm_password'])
            ? $_POST['confirm_password'] : '';

        $old['full_name'] = $full_name;
        $old['email']     = $email;

        // 3. Validate: full name
        if ($full_name === '') {
            $errors['full_name'] = 'Full name is required.';
        } elseif (mb_strlen($full_name) < 2 || mb_strlen($full_name) > 100) {
            $errors['full_name'] = 'Full name must be 2 to 100 characters.';
        }

        // 4. Validate: email
        if ($email === '') {
            $errors['email'] = 'Email address is required.';
        } elseif (mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        // 5. Validate: password
        if ($password === '') {
            $errors['password'] = 'Password is required.';
        } elseif (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters.';
        } elseif (strlen($password) > 72) {
            // bcrypt only uses the first 72 bytes
            $errors['password'] = 'Password must be 72 characters or fewer.';
        } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            $errors['password'] = 'Password must contain at least one letter and one number.';
        }

        // 6. Validate: confirmation
        if ($confirm_password === '') {
            $errors['confirm_password'] = 'Please confirm your password.';
        } elseif ($password !== $confirm_password) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }

        // 7. Duplicate email check (only if the email itself looks valid)
        if (!isset($errors['email'])) {
            $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = :email LIMIT 1');
            $stmt->execute([':email' => $email]);
            if ($stmt->fetch()) {
                $errors['email'] = 'That email is already registered. Try logging in instead.';
            }
        }

        // 8. Insert
        if (empty($errors)) {
            try {
                $hash = password_hash($password, PASSWORD_DEFAULT);

                $insert = $pdo->prepare(
                    'INSERT INTO users (full_name, email, password_hash)
                     VALUES (:full_name, :email, :password_hash)'
                );
                $insert->execute([
                    ':full_name'     => $full_name,
                    ':email'         => $email,
                    ':password_hash' => $hash,
                ]);

                flash_set('success', 'Account created successfully. You can now log in.');
                redirect('login.php');

            } catch (PDOException $ex) {
                // 23000 = integrity violation (e.g. two people registering the same email at once;
                // the UNIQUE key on users.email is the final safeguard)
                if ($ex->getCode() === '23000') {
                    $errors['email'] = 'That email is already registered. Try logging in instead.';
                } else {
                    error_log('Registration error: ' . $ex->getMessage());
                    $errors[] = 'Something went wrong while creating your account. Please try again.';
                }
            }
        }
    }
}

/* ===================== DISPLAY ===================== */
$page_title = 'Register';
require __DIR__ . '/includes/header.php';
?>

<div class="auth-page auth-register-page">
    <div class="auth-layout">
        <aside class="auth-story" aria-label="About SulAIt">
            <a class="auth-wordmark" href="<?= e(url('login.php')) ?>">SulAIt<span>!</span></a>
            <div class="auth-story-copy">
                <span class="auth-eyebrow">A FRESH START FOR YOUR HOUSEHOLD</span>
                <h2>Make every grocery decision count.</h2>
                <p>Bring your grocery lists, household budget, and pantry planning into one simple place.</p>
            </div>
            <div class="auth-visual" aria-hidden="true">
                <div class="auth-visual-orbit"></div>
                <div class="auth-grocery-bag"><span></span><i></i><b></b></div>
                <div class="auth-price-tag auth-price-one">PLAN</div>
                <div class="auth-price-tag auth-price-two">SAVE</div>
                <div class="auth-visual-caption">Small choices. Better grocery habits.</div>
            </div>
            <div class="auth-story-foot">Start with a plan. Shop with confidence.</div>
        </aside>
        <section class="auth-form-panel">
            <div class="auth-form-wrap">
                <div class="auth-mobile-brand">SulAIt<span>!</span></div>
                <div class="auth-heading">
                    <span class="auth-eyebrow">GET STARTED</span>
                    <h1>Create your account.</h1>
                    <p>Set up your account and start planning smarter groceries.</p>
                </div>
                <div class="auth-card">
                    <div class="card-body">
                <h1 class="h3 mb-1 text-center">Create your account</h1>
                <p class="text-muted text-center mb-4">Join SulAIt! and start planning smarter groceries.</p>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger" role="alert">
                        Please fix the highlighted fields below.
                        <?php foreach ($errors as $key => $msg): ?>
                            <?php if (is_int($key)): ?>
                                <div><?= e($msg) ?></div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form class="auth-form" method="post" action="register.php" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="full_name" class="form-label">Full Name</label>
                        <input type="text" id="full_name" name="full_name"
                               class="form-control auth-input <?= isset($errors['full_name']) ? 'is-invalid' : '' ?>"
                               value="<?= e($old['full_name']) ?>" maxlength="100"
                               autocomplete="name" required autofocus>
                        <?php if (isset($errors['full_name'])): ?>
                            <div class="invalid-feedback"><?= e($errors['full_name']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label">Email Address</label>
                        <input type="email" id="email" name="email"
                               class="form-control auth-input <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                               value="<?= e($old['email']) ?>" maxlength="150"
                               autocomplete="email" required>
                        <?php if (isset($errors['email'])): ?>
                            <div class="invalid-feedback"><?= e($errors['email']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label">Password</label>
                        <input type="password" id="password" name="password"
                               class="form-control auth-input <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                               autocomplete="new-password" required>
                        <div class="form-text">At least 8 characters, with a letter and a number.</div>
                        <?php if (isset($errors['password'])): ?>
                            <div class="invalid-feedback"><?= e($errors['password']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="mb-4">
                        <label for="confirm_password" class="form-label">Confirm Password</label>
                        <input type="password" id="confirm_password" name="confirm_password"
                               class="form-control auth-input <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>"
                               autocomplete="new-password" required>
                        <?php if (isset($errors['confirm_password'])): ?>
                            <div class="invalid-feedback"><?= e($errors['confirm_password']) ?></div>
                        <?php endif; ?>
                    </div>

                    <button type="submit" class="btn btn-primary auth-submit w-100">Create account <span aria-hidden="true">→</span></button>
                </form>

                <p class="text-center mt-3 mb-0">
                    Already have an account? <a href="login.php">Log in</a>
                </p>
            </div>
                </div>
                <p class="auth-switch">Already have an account? <a href="<?= e(url('login.php')) ?>">Log in</a></p>
            </div>
        </section>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
