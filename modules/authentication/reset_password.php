<?php
/**
 * Password reset completion page.
 */

$pageTitle = "Set New Password - AfyaScan AI";
$extraCSS = ['/AI_TB/assets/css/auth.css'];

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';
require_once '../../includes/password_reset_helpers.php';

if (isLoggedIn()) {
    redirect('/AI_TB/modules/dashboard/index.php');
}

$error = '';
$token = sanitize(get('token', post('token', '')));
$reset = findValidPasswordReset($conn, $token);
$hasValidReset = (bool) $reset;

if (!$hasValidReset) {
    $error = 'This password reset link is invalid or has expired. Please request a new link.';
}

if (isPost() && $hasValidReset) {
    $password = post('password');
    $confirmPassword = post('confirm_password');

    if (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        $success = completePasswordReset(
            $conn,
            (int) $reset['token_id'],
            (int) $reset['user_id'],
            $password
        );

        if ($success) {
            logActivity($conn, 'password_reset_completed', 'user', (int) $reset['user_id']);
            redirect('/AI_TB/modules/authentication/login.php?reset=success');
        }

        $error = 'Unable to reset password right now. Please request a new link or contact the administrator.';
    }
}

$pageHeading = $hasValidReset ? 'Create new password.' : 'Reset link expired.';
$pageCopy = $hasValidReset
    ? 'Choose a strong password for your AfyaScan AI account. Use at least 8 characters.'
    : 'For security, password reset links are time-limited and can only be used once. Request a fresh link to continue.';

require_once '../../includes/header.php';
?>

<div class="auth-page">
    <div class="auth-shell">
        <section class="auth-form-panel">
            <div class="auth-brand">
                <span class="auth-brand__mark"><i class="fas fa-shield-halved"></i></span>
                <div>
                    <strong>AfyaScan AI</strong>
                    <span>Set a new password</span>
                </div>
            </div>

            <div class="auth-kicker">Account security</div>
            <h1 class="auth-title"><?= htmlspecialchars($pageHeading); ?></h1>
            <p class="auth-copy"><?= htmlspecialchars($pageCopy); ?></p>

            <?php if (!empty($error)): ?>
                <?= showError($error); ?>
            <?php endif; ?>

            <?php if ($hasValidReset): ?>
                <form method="POST" action="" class="auth-form" data-validate>
                    <input type="hidden" name="token" value="<?= htmlspecialchars($token); ?>">

                    <div class="form-group">
                        <label>Account</label>
                        <input
                            type="text"
                            class="auth-input"
                            value="<?= htmlspecialchars(trim($reset['first_name'] . ' ' . $reset['last_name']) ?: $reset['username']); ?>"
                            readonly
                        >
                    </div>

                    <div class="form-group">
                        <label for="password">New Password <span class="required">*</span></label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="auth-input"
                            placeholder="Enter new password"
                            required
                            minlength="8"
                            autofocus
                        >
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm Password <span class="required">*</span></label>
                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            class="auth-input"
                            placeholder="Re-enter new password"
                            required
                            minlength="8"
                        >
                    </div>

                    <button type="submit" class="auth-submit">
                        <i class="fas fa-check"></i>
                        Reset Password
                    </button>
                </form>
            <?php else: ?>
                <div class="auth-action-panel">
                    <a class="auth-submit auth-submit--link" href="/AI_TB/modules/authentication/forgot_password.php">
                        <i class="fas fa-paper-plane"></i>
                        Request New Reset Link
                    </a>
                </div>
            <?php endif; ?>

            <div class="auth-support">
                <a class="auth-link" href="/AI_TB/modules/authentication/login.php">Return to sign in</a>
            </div>
        </section>

        <section class="auth-hero" aria-label="AfyaScan AI password reset visual">
            <div class="auth-hero__content">
                <div class="auth-hero__eyebrow">
                    <i class="fas fa-user-shield"></i>
                    Controlled access
                </div>
                <h2>Protecting patient records and screening outputs.</h2>
                <p>
                    AfyaScan AI uses authenticated user access so patient records, microscopy images,
                    AI screening outputs, and laboratory review decisions remain traceable.
                </p>
            </div>
        </section>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>
