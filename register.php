<?php
/**
 * register.php  —  User Registration
 * ----------------------------------------------------------
 * Allows new users (role = 'user') to create an account.
 * POST handler validates input, hashes the password, and
 * inserts into the users table using PDO prepared statements.
 * ----------------------------------------------------------
 */

define('APP_ROOT', __DIR__);
require_once APP_ROOT . '/config/config.php';
require_once APP_ROOT . '/config/db.php';
require_once APP_ROOT . '/includes/session.php';
require_once APP_ROOT . '/includes/auth.php';
require_once APP_ROOT . '/includes/helpers.php';

// Already logged in? Send them home.
redirectIfLoggedIn();

$errors = [];
$old    = [];   // repopulate form fields on validation failure

// ── Handle POST submission ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();   // CSRF check

    // 1. Sanitise & trim inputs
    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']      ?? '';
    $confirm  = $_POST['confirm']       ?? '';
    $old      = compact('username', 'email');

    // 2. Validate
    if (empty($username) || strlen($username) < 3 || strlen($username) > 50) {
        $errors['username'] = 'Username must be between 3 and 50 characters.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $errors['username'] = 'Username may only contain letters, numbers, and underscores.';
    }

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    if (strlen($password) < 8) {
        $errors['password'] = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $errors['confirm'] = 'Passwords do not match.';
    }

    // 3. Check uniqueness (only if basic validation passes)
    if (empty($errors)) {
        try {
            $pdo = getDB();

            // Check username
            $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
            $stmt->execute([$username]);
            if ($stmt->fetch()) {
                $errors['username'] = 'This username is already taken.';
            }

            // Check email
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $errors['email'] = 'An account with this email already exists.';
            }

        } catch (RuntimeException $e) {
            $errors['db'] = 'Database error. Please try again.';
            error_log('[Register] ' . $e->getMessage());
        }
    }

    // 4. Insert if no errors
    if (empty($errors)) {
        try {
            $pdo = getDB();

            $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

            $stmt = $pdo->prepare(
                'INSERT INTO users (username, email, password_hash, role_id)
                 VALUES (?, ?, ?, 1)'   // role_id 1 = 'user'
            );
            $stmt->execute([$username, $email, $hash]);

            setFlash('success', 'Account created! Please log in.');
            header('Location: ' . APP_URL . '/index.php');
            exit;

        } catch (RuntimeException $e) {
            $errors['db'] = 'Registration failed. Please try again.';
            error_log('[Register Insert] ' . $e->getMessage());
        }
    }
}

// ── Render page ─────────────────────────────────────────────
$pageTitle = 'Create Account';
require_once APP_ROOT . '/includes/header.php';
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <h1 class="auth-title">📚 Create Account</h1>
        <p class="auth-subtitle">Join the Book Request Management System</p>

        <?php if (!empty($errors['db'])): ?>
            <div class="alert alert-error"><?= e($errors['db']) ?></div>
        <?php endif; ?>

        <form method="POST" action="register.php" novalidate>
            <?php csrfInput(); ?>

            <!-- Username -->
            <div class="form-group">
                <label class="form-label" for="username">Username</label>
                <input
                    id="username"
                    type="text"
                    name="username"
                    class="form-control"
                    placeholder="e.g. john_doe"
                    value="<?= e($old['username'] ?? '') ?>"
                    required
                >
                <?php if (!empty($errors['username'])): ?>
                    <p class="form-error"><?= e($errors['username']) ?></p>
                <?php endif; ?>
            </div>

            <!-- Email -->
            <div class="form-group">
                <label class="form-label" for="email">Email Address</label>
                <input
                    id="email"
                    type="email"
                    name="email"
                    class="form-control"
                    placeholder="you@example.com"
                    value="<?= e($old['email'] ?? '') ?>"
                    required
                >
                <?php if (!empty($errors['email'])): ?>
                    <p class="form-error"><?= e($errors['email']) ?></p>
                <?php endif; ?>
            </div>

            <!-- Password -->
            <div class="form-group">
                <label class="form-label" for="password">Password</label>
                <input
                    id="password"
                    type="password"
                    name="password"
                    class="form-control"
                    placeholder="Min 8 characters"
                    required
                >
                <?php if (!empty($errors['password'])): ?>
                    <p class="form-error"><?= e($errors['password']) ?></p>
                <?php endif; ?>
            </div>

            <!-- Confirm Password -->
            <div class="form-group">
                <label class="form-label" for="confirm">Confirm Password</label>
                <input
                    id="confirm"
                    type="password"
                    name="confirm"
                    class="form-control"
                    placeholder="Repeat your password"
                    required
                >
                <?php if (!empty($errors['confirm'])): ?>
                    <p class="form-error"><?= e($errors['confirm']) ?></p>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary btn-block mt-md">
                Create Account
            </button>
        </form>

        <p class="text-center mt-md text-muted" style="font-size:.9rem;">
            Already have an account? <a href="<?= APP_URL ?>/index.php">Log in</a>
        </p>
    </div>
</div>

<?php require_once APP_ROOT . '/includes/footer.php'; ?>
