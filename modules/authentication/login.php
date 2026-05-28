<?php
/**
 * Login Page
 * AfyaScan AI
 */

$pageTitle = "Sign In - AfyaScan AI";
$extraCSS = ['/AI_TB/assets/css/auth.css'];

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

if (isLoggedIn()) {
    redirect('/AI_TB/modules/dashboard/index.php');
}

$error = '';
$success = '';
$username = '';

if (isset($_GET['timeout']) && $_GET['timeout'] == 1) {
    $error = 'Your session has expired due to inactivity. Please sign in again.';
}

if (isset($_GET['logout']) && $_GET['logout'] == 1) {
    $success = 'You have been logged out successfully.';
}

if (isset($_GET['reset']) && $_GET['reset'] === 'success') {
    $success = 'Your password has been reset. You can sign in with the new password.';
}

if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'account_inactive':
            $error = 'Your account has been deactivated. Please contact the administrator.';
            break;
        case 'user_not_found':
            $error = 'User account not found. Please contact the administrator.';
            break;
        default:
            $error = 'An error occurred. Please try again.';
    }
}

if (isPost()) {
    $username = sanitize(post('username'));
    $password = post('password');

    if (empty($username)) {
        $error = 'Please enter your username or email.';
    } elseif (empty($password)) {
        $error = 'Please enter your password.';
    } else {
        $stmt = $conn->prepare("
            SELECT user_id, username, email, password_hash, first_name, last_name, role, is_active
            FROM users
            WHERE (username = ? OR email = ?) AND is_active = 1
        ");
        $stmt->bind_param("ss", $username, $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            $fullName = trim($user['first_name'] . ' ' . $user['last_name']);

            if (password_verify($password, $user['password_hash'])) {
                setUserSession(
                    $user['user_id'],
                    $fullName,
                    $user['role'],
                    $user['email']
                );

                $updateStmt = $conn->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
                $updateStmt->bind_param("i", $user['user_id']);
                $updateStmt->execute();
                $updateStmt->close();

                logActivity($conn, 'login', 'user', $user['user_id']);

                $redirectTo = isset($_SESSION['redirect_after_login'])
                    ? $_SESSION['redirect_after_login']
                    : '/AI_TB/modules/dashboard/index.php';

                unset($_SESSION['redirect_after_login']);
                redirect($redirectTo);
            } else {
                $error = 'Invalid username/email or password.';
            }
        } else {
            $error = 'Invalid username/email or password.';
        }

        $stmt->close();
    }
}

require_once '../../includes/header.php';
?>

<div class="auth-page">
    <div class="auth-shell">
        <section class="auth-form-panel">
            <div class="auth-brand">
                <span class="auth-brand__mark"><i class="fas fa-microscope"></i></span>
                <div>
                    <strong>AfyaScan AI</strong>
                    <span>Community TB screening platform</span>
                </div>
            </div>

            <div class="auth-kicker">Secure laboratory access</div>
            <h1 class="auth-title">Sign in.</h1>
            <p class="auth-copy">
                Access the AfyaScan AI screening workspace.
            </p>

            <?php if (!empty($error)): ?>
                <?= showError($error); ?>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <?= showSuccess($success); ?>
            <?php endif; ?>

            <form method="POST" action="" class="auth-form" data-validate>
                <div class="form-group">
                    <label for="username">Username or Email <span class="required">*</span></label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        class="auth-input"
                        placeholder="Username or email"
                        value="<?= htmlspecialchars($username); ?>"
                        required
                        autofocus
                    >
                </div>

                <div class="form-group">
                    <label for="password">Password <span class="required">*</span></label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="auth-input"
                        placeholder="Enter your password"
                        required
                    >
                </div>

                <div class="auth-row">
                    <a class="auth-link" href="/AI_TB/modules/authentication/forgot_password.php">Forgot password?</a>
                </div>

                <button type="submit" class="auth-submit">
                    <i class="fas fa-arrow-right-to-bracket"></i>
                    Sign In
                </button>
            </form>

            <div class="auth-support">
                <strong>Need access?</strong> Contact your system administrator. Authorized personnel only.
            </div>
        </section>

        <section class="auth-hero" aria-label="AfyaScan AI laboratory screening visual">
            <div class="auth-hero__content">
                <div class="auth-hero__eyebrow">
                    <i class="fas fa-shield-heart"></i>
                    AI-assisted TB screening
                </div>
                <h2>Fast, traceable screening support.</h2>
                <p>
                    Patient records, microscopy images, AI results, review, and reports in one secure workflow.
                </p>
                <div class="auth-metrics" aria-label="Platform capabilities">
                    <div class="auth-metric">
                        <strong>Screen</strong>
                    </div>
                    <div class="auth-metric">
                        <strong>Review</strong>
                    </div>
                    <div class="auth-metric">
                        <strong>Report</strong>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>
