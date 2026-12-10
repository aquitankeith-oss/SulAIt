<?php
/**
 * SulAIt! - login.php
 * Phase 5: User login (form + processing in one file).
 * Location: C:\xampp\htdocs\sulait\login.php
 *
 * Uses these helpers from the Phase 3 foundation:
 *   $pdo / db()               (includes/bootstrap.php, config/database.php)
 *   require_guest()           (includes/auth.php)   logged-in users go to the dashboard
 *   login_user($userId)       (includes/auth.php)   regenerates the session ID
 *   csrf_field(), csrf_verify() (includes/csrf.php)
 *   e(), redirect(), flash_set(), log_exception() (includes/functions.php)
 */

require_once __DIR__ . '/includes/bootstrap.php';

// Already logged in? Go straight to the dashboard.
require_guest();

$errors = [];
$email  = '';   // sticky value (the password is never refilled)

/* ===================== PROCESS (POST) ===================== */
if (is_post_request()) {

    // 1. CSRF check first
    if (!csrf_verify()) {
        $errors[] = 'Your session expired or the form was invalid. Please try again.';
    } else {

        // 2. Read input
        $email    = strtolower(trim(post_string('email')));
        $password = $_POST['password'] ?? '';
        if (!is_string($password)) {
            $password = '';
        }

        // 3. Basic checks (field-level messages)
        if ($email === '') {
            $errors['email'] = 'Please enter your email address.';
        }
        if ($password === '') {
            $errors['password'] = 'Please enter your password.';
        }

        // 4. Look the user up and verify the password
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare(
                    'SELECT user_id, password_hash FROM users WHERE email = :email LIMIT 1'
                );
                $stmt->execute([':email' => $email]);
                $user = $stmt->fetch();

                if ($user === false) {
                    // Unknown email. Still run one password hash so this path takes about
                    // as long as a wrong password (hides which emails are registered).
                    password_hash($password, PASSWORD_DEFAULT);
                    $valid = false;
                } else {
                    $valid = password_verify($password, $user['password_hash']);
                }

                if (!$valid) {
                    // One generic message for "no such email" AND "wrong password",
                    // so attackers cannot discover which emails have accounts.
                    $errors[] = 'Incorrect email or password. Please try again.';
                } else {
                    // Success. Upgrade the stored hash if PHP's default algorithm/cost changed.
                    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                        $upgrade = $pdo->prepare(
                            'UPDATE users SET password_hash = :hash WHERE user_id = :id'
                        );
                        $upgrade->execute([
                            ':hash' => password_hash($password, PASSWORD_DEFAULT),
                            ':id'   => (int) $user['user_id'],
                        ]);
                    }

                    // login_user() regenerates the session ID (blocks session fixation)
                    // and starts the inactivity timer.
                    login_user((int) $user['user_id']);
                    redirect('dashboard.php');
                }
            } catch (PDOException $ex) {
                log_exception($ex, 'login');
                $errors[] = 'Something went wrong while logging you in. Please try again.';
            }
        }
    }
}

/* ===================== DISPLAY ===================== */
$pageTitle = 'Log in';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center auth-page">
    <div class="col-md-7 col-lg-5">
        <div class="card auth-card">
            <div class="card-body p-4">
                <div class="auth-kicker">Your smarter grocery routine</div>
                <h1 class="auth-heading mb-1 text-center">Welcome back</h1>
                <p class="text-muted text-center mb-4">Log in to plan smarter groceries with SulAIt!</p>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger" role="alert">
                        <?php foreach ($errors as $key => $msg): ?>
                            <?php if (is_int($key)): ?>
                                <div><?= e($msg) ?></div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php if (isset($errors['email']) || isset($errors['password'])): ?>
                            <div>Please fix the highlighted fields below.</div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(url('login.php')) ?>" novalidate data-single-submit>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="email" class="form-label">Email Address</label>
                        <input type="email" id="email" name="email"
                               class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                               value="<?= e($email) ?>" maxlength="150"
                               autocomplete="email" required autofocus>
                        <?php if (isset($errors['email'])): ?>
                            <div class="invalid-feedback"><?= e($errors['email']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label">Password</label>
                        <input type="password" id="password" name="password"
                               class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                               autocomplete="current-password" required>
                        <?php if (isset($errors['password'])): ?>
                            <div class="invalid-feedback"><?= e($errors['password']) ?></div>
                        <?php endif; ?>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Log in</button>
                </form>

                <p class="text-center mt-3 mb-0">
                    New to SulAIt!? <a href="<?= e(url('register.php')) ?>">Create an account</a>
                </p>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
