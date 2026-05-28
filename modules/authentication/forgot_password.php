<?php
/**
 * Password reset request page.
 */

$pageTitle = "Reset Password - AfyaScan AI";
$extraCSS = ['/AI_TB/assets/css/auth.css'];

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';
require_once '../../includes/password_reset_helpers.php';
require_once '../../includes/mail_helpers.php';

if (isLoggedIn()) {
    redirect('/AI_TB/modules/dashboard/index.php');
}

$error = '';
$success = '';
$demoResetUrl = '';
$email = '';

if (isPost()) {
    $email = sanitize(post('email'));

    if ($email === '') {
        $error = 'Please enter your email address.';
    } elseif (!isValidEmail($email)) {
        $error = 'Please enter a valid email address.';
    } else {
        $stmt = $conn->prepare("
            SELECT user_id, username, email, first_name, last_name
            FROM users
            WHERE email = ? AND is_active = 1
            LIMIT 1
        ");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user) {
            $token = createPasswordResetToken($conn, (int) $user['user_id']);
            if ($token) {
                $resetPath = '/AI_TB/modules/authentication/reset_password.php?token=' . urlencode($token);
                $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $resetUrl = $scheme . '://' . $host . $resetPath;
                $toName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));

                $mailResult = sendPasswordResetEmail($user['email'], $toName ?: $user['username'], $resetUrl);
                if ($mailResult['success']) {
                    $success = 'A password reset link has been sent to this email address.';
                } elseif (stripos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false) {
                    error_log('AfyaScan AI password reset link for ' . $user['email'] . ': ' . $resetUrl);
                    $demoResetUrl = $resetUrl;
                    $success = 'SMTP email is not configured yet. A local demo reset link has been prepared.';
                } else {
                    error_log('AfyaScan AI password reset email failed: ' . $mailResult['message']);
                    $error = 'Unable to send the password reset email right now. Please contact the system administrator.';
                }
            } else {
                $error = 'Unable to create a password reset link right now. Please contact the system administrator.';
            }
        } else {
            $error = 'No active AfyaScan AI account was found with that email address.';
        }
    }
}

require_once '../../includes/header.php';
?>

<div class="auth-page">
    <div class="auth-shell">
        <section class="auth-form-panel">
            <div class="auth-brand">
                <span class="auth-brand__mark"><i class="fas fa-key"></i></span>
                <div>
                    <strong>AfyaScan AI</strong>
                    <span>Account recovery</span>
                </div>
            </div>

            <div class="auth-kicker">Password reset</div>
            <h1 class="auth-title">Recover access.</h1>
            <p class="auth-copy">
                Enter the email address registered to your AfyaScan AI account.
            </p>

            <?php if (!empty($error)): ?>
                <?= showError($error); ?>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <?= showSuccess($success); ?>
            <?php endif; ?>

            <?php if ($demoResetUrl): ?>
                <div class="auth-notice">
                    <strong>Local demo mode:</strong> SMTP delivery is not configured in this XAMPP environment.
                    Use this temporary reset link for demonstration:
                    <a class="auth-reset-link" href="<?= htmlspecialchars($demoResetUrl); ?>"><?= htmlspecialchars($demoResetUrl); ?></a>
                </div>
            <?php endif; ?>

            <form method="POST" action="" class="auth-form mt-4" data-validate>
                <div class="form-group">
                    <label for="email">Email Address <span class="required">*</span></label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="auth-input"
                        placeholder="name@facility.org"
                        value="<?= htmlspecialchars($email); ?>"
                        required
                        autofocus
                    >
                </div>

                <button type="submit" class="auth-submit">
                    <i class="fas fa-paper-plane"></i>
                    Prepare Reset Link
                </button>
            </form>

            <div class="auth-support">
                Remember your password? <a class="auth-link" href="/AI_TB/modules/authentication/login.php">Return to sign in</a>.
            </div>
        </section>

        <section class="auth-hero" aria-label="AfyaScan AI account recovery visual">
            <div class="auth-hero__content">
                <div class="auth-hero__eyebrow">
                    <i class="fas fa-lock"></i>
                    Secure account recovery
                </div>
                <h2>Access is protected without slowing laboratory work.</h2>
                <p>
                    Reset links are time-limited and tied to active user accounts, keeping the
                    screening workspace controlled for authorized personnel.
                </p>
                <div class="auth-metrics" aria-label="Security capabilities">
                    <div class="auth-metric">
                        <strong>Verify</strong>
                        <span>Only active user accounts can request reset links.</span>
                    </div>
                    <div class="auth-metric">
                        <strong>Expire</strong>
                        <span>Reset tokens expire after 30 minutes.</span>
                    </div>
                    <div class="auth-metric">
                        <strong>Protect</strong>
                        <span>Passwords are stored as secure hashes.</span>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>
