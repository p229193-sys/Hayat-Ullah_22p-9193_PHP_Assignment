<?php
/**
 * index.php  —  Login / Home page
 * ----------------------------------------------------------
 * Handles login for all roles.
 * After verifying credentials, the user is redirected to
 * their role-specific dashboard.
 * ----------------------------------------------------------
 */

define('APP_ROOT', __DIR__);
require_once APP_ROOT . '/config/config.php';
require_once APP_ROOT . '/config/db.php';
require_once APP_ROOT . '/includes/session.php';
require_once APP_ROOT . '/includes/auth.php';
require_once APP_ROOT . '/includes/helpers.php';

// Already logged in? Redirect.
redirectIfLoggedIn();

$errors = [];
$old    = [];

// ── Handle POST submission ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']      ?? '';
    $old      = ['email' => $email];

    // Basic validation
    if (empty($email)) {
        $errors['email'] = 'Email is required.';
    }
    if (empty($password)) {
        $errors['password'] = 'Password is required.';
    }

    // DB lookup
    if (empty($errors)) {
        try {
            $pdo = getDB();

            // Join roles to get the role name in one query
            $stmt = $pdo->prepare(
                'SELECT u.id, u.username, u.email, u.password_hash,
                        u.is_active, r.name AS role_name
                 FROM   users u
                 JOIN   roles r ON r.id = u.role_id
                 WHERE  u.email = ?
                 LIMIT  1'
            );
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password_hash'])) {
                // Generic message — don't reveal which field is wrong
                $errors['general'] = 'Invalid email or password.';
            } elseif (!$user['is_active']) {
                $errors['general'] = 'Your account has been deactivated. Contact support.';
            } else {
                // ✅ Credentials valid — start session
                loginUser($user);

                // Redirect to role dashboard
                $dashboards = [
                    'user'       => '/user/dashboard.php',
                    'admin'      => '/admin/dashboard.php',
                    'superadmin' => '/superadmin/dashboard.php',
                ];
                $dest = $dashboards[$user['role_name']] ?? '/index.php';
                header('Location: ' . APP_URL . $dest);
                exit;
            }

        } catch (RuntimeException $e) {
            $errors['general'] = 'Server error. Please try again.';
            error_log('[Login] ' . $e->getMessage());
        }
    }
}

// ── Render page ─────────────────────────────────────────────
$pageTitle = 'Login';
require_once APP_ROOT . '/includes/header.php';
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <h1 class="auth-title">📖 Welcome Back</h1>
        <p class="auth-subtitle">Sign in to your account</p>

        <?php if (isset($_GET['timeout'])): ?>
            <div class="alert alert-warning">Your session expired. Please log in again.</div>
        <?php endif; ?>

        <?php if (isset($_GET['error']) && $_GET['error'] === 'unauthorized'): ?>
            <div class="alert alert-error">Access denied. Please log in with the correct account.</div>
        <?php endif; ?>

        <?php if (!empty($errors['general'])): ?>
            <div class="alert alert-error"><?= e($errors['general']) ?></div>
        <?php endif; ?>

        <form method="POST" action="index.php" novalidate>
            <?php csrfInput(); ?>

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
                    placeholder="Your password"
                    required
                >
                <?php if (!empty($errors['password'])): ?>
                    <p class="form-error"><?= e($errors['password']) ?></p>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary btn-block mt-md">
                Sign In
            </button>
        </form>

        <p class="text-center mt-md text-muted" style="font-size:.9rem;">
            No account? <a href="<?= APP_URL ?>/register.php">Create one here</a>
        </p>

        <!-- Demo credentials hint (remove in production) -->
        <div class="alert alert-info mt-md" style="font-size:.8rem; flex-direction:column; gap:4px; align-items:flex-start;">
            <strong>Demo credentials (change these!):</strong>
            <span>Super Admin — superadmin@bookrequest.com / password</span>
            <span>Admin — admin@bookrequest.com / password</span>
            <span>(Run setup/seed_passwords.php to set real hashed passwords)</span>
        </div>
    </div>
</div>

<?php require_once APP_ROOT . '/includes/footer.php'; ?>
