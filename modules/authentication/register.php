<?php
/**
 * User Registration Page
 * AfyaScan AI
 *
 * NOTE: User creation should remain restricted to administrators.
 *
 * This file can be:
 * 1. Disabled completely (recommended for production)
 * 2. Protected by admin authentication (current implementation)
 * 3. Used for initial setup only
 */

// Set page title
$pageTitle = "Create User - AfyaScan AI";

// Include required files
require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

// OPTION 1: Disable registration completely (recommended for production)
/*
die("
    <h1>Registration Disabled</h1>
    <p>User registration is disabled for this platform.</p>
    <p>Please contact your system administrator to create an account.</p>
    <a href='/AI_TB/modules/authentication/login.php'>Go to Login</a>
");
*/

// OPTION 2: Require admin authentication (current implementation)
requireLogin();
requireAdmin();

// Initialize variables
$error = '';
$success = '';

// Process registration form submission
if (isPost()) {
    // Get form data
    $username = sanitize(post('username'));
    $email = sanitize(post('email'));
    $firstName = sanitize(post('first_name'));
    $lastName = sanitize(post('last_name'));
    $role = sanitize(post('role'));
    $password = post('password');
    $confirmPassword = post('confirm_password');

    // Validate inputs
    if (empty($username)) {
        $error = 'Username is required';
    } elseif (strlen($username) < 4) {
        $error = 'Username must be at least 4 characters';
    } elseif (empty($email)) {
        $error = 'Email is required';
    } elseif (!isValidEmail($email)) {
        $error = 'Invalid email format';
    } elseif (empty($firstName)) {
        $error = 'First name is required';
    } elseif (empty($lastName)) {
        $error = 'Last name is required';
    } elseif (empty($role)) {
        $error = 'User role is required';
    } elseif (empty($password)) {
        $error = 'Password is required';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match';
    } else {
        // Check if username already exists
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE username = ? OR email = ?");
        $stmt->bind_param("ss", $username, $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $error = 'Username or email already exists';
            $stmt->close();
        } else {
            $stmt->close();

            // Hash the password
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            // Insert new user
            $insertStmt = $conn->prepare("INSERT INTO users (username, email, password_hash, first_name, last_name, role, is_active, email_verified, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, 0, NOW())");
            $insertStmt->bind_param("ssssss", $username, $email, $passwordHash, $firstName, $lastName, $role);

            if ($insertStmt->execute()) {
                $newUserId = $conn->insert_id;

                // Log the user creation
                logActivity($conn, 'user_created', 'user', $newUserId, null, [
                    'username' => $username,
                    'email' => $email,
                    'role' => $role,
                    'created_by' => getCurrentUserId()
                ]);

                $success = "User '{$username}' has been created successfully with role: " . getRoleName($role);

                // Clear form
                $username = $email = $firstName = $lastName = $role = '';
            } else {
                $error = 'Failed to create user: ' . $conn->error;
            }

            $insertStmt->close();
        }
    }
}

require_once '../../includes/header.php';
?>

<div class="container">
    <div class="page-header">
        <h1>Create User Account</h1>
        <p>Add an authorized user to AfyaScan AI.</p>
    </div>

    <div class="form-container" style="max-width: 600px; margin: 0 auto;">
        <?php if (!empty($error)): ?>
            <?php echo showError($error); ?>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <?php echo showSuccess($success); ?>
        <?php endif; ?>

        <form method="POST" action="" data-validate>
            <div class="form-group">
                <label for="username">Username <span class="required">*</span></label>
                <input
                    type="text"
                    id="username"
                    name="username"
                    class="form-control"
                    placeholder="Enter username (min 4 characters)"
                    value="<?php echo isset($username) ? htmlspecialchars($username) : ''; ?>"
                    required
                    minlength="4"
                >
                <small class="form-text">Username will be used for login. No spaces allowed.</small>
            </div>

            <div class="form-group">
                <label for="email">Email Address <span class="required">*</span></label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    class="form-control"
                    placeholder="user@example.com"
                    value="<?php echo isset($email) ? htmlspecialchars($email) : ''; ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="first_name">First Name <span class="required">*</span></label>
                <input
                    type="text"
                    id="first_name"
                    name="first_name"
                    class="form-control"
                    placeholder="Enter first name"
                    value="<?php echo isset($firstName) ? htmlspecialchars($firstName) : ''; ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="last_name">Last Name <span class="required">*</span></label>
                <input
                    type="text"
                    id="last_name"
                    name="last_name"
                    class="form-control"
                    placeholder="Enter last name"
                    value="<?php echo isset($lastName) ? htmlspecialchars($lastName) : ''; ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="role">User Role <span class="required">*</span></label>
                <select id="role" name="role" class="form-control" required>
                    <option value="">-- Select Role --</option>
                    <?php foreach (getAllRoles() as $roleCode => $roleName): ?>
                        <option value="<?php echo $roleCode; ?>" <?php echo (isset($role) && $role === $roleCode) ? 'selected' : ''; ?>>
                            <?php echo $roleName; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small class="form-text">Role determines user permissions in the system.</small>
            </div>

            <div class="form-group">
                <label for="password">Password <span class="required">*</span></label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    class="form-control"
                    placeholder="Enter password (min 8 characters)"
                    required
                    minlength="8"
                >
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm Password <span class="required">*</span></label>
                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    class="form-control"
                    placeholder="Re-enter password"
                    required
                    minlength="8"
                >
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" style="margin-right: 8px; vertical-align: text-bottom;">
                        <path d="M8 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm2-3a2 2 0 1 1-4 0 2 2 0 0 1 4 0zm4 8c0 1-1 1-1 1H3s-1 0-1-1 1-4 6-4 6 3 6 4zm-1-.004c-.001-.246-.154-.986-.832-1.664C11.516 10.68 10.289 10 8 10c-2.29 0-3.516.68-4.168 1.332-.678.678-.83 1.418-.832 1.664h10z"/>
                    </svg>
                    Create User Account
                </button>
                <a href="/AI_TB/modules/admin/users/list.php" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<style>
.form-text {
    display: block;
    margin-top: 0.5rem;
    color: #718096;
    font-size: 0.85rem;
}

.form-actions {
    margin-top: 2rem;
    display: flex;
    gap: 1rem;
}

.btn {
    padding: 0.75rem 1.5rem;
    border-radius: 6px;
    font-weight: 600;
    cursor: pointer;
    border: none;
    transition: all 0.3s ease;
}

.btn-primary {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px -5px rgba(102, 126, 234, 0.4);
}

.btn-secondary {
    background: #e2e8f0;
    color: #4a5568;
    text-decoration: none;
    display: inline-block;
}

.btn-secondary:hover {
    background: #cbd5e0;
}
</style>

<?php require_once '../../includes/footer.php'; ?>
