<?php
/**
 * Add New User
 * TB AI Validation Platform - MRRH
 * Allows administrators to add new user accounts to the system.
 */

$pageTitle = "Add New User";

require_once '../../../config/database.php';
require_once '../../../config/session.php';
require_once '../../../includes/functions.php';

requireLogin();
requireAdmin(); // Only admins can access this page

$errors = [];
$success_message = '';

// Check if form was submitted
if (isPost()) {
    // Sanitize and retrieve form data
    $username = sanitize(post('username'));
    $email = sanitize(post('email'));
    $password = post('password'); // Password not sanitized with htmlspecialchars for hashing
    $confirm_password = post('confirm_password');
    $first_name = sanitize(post('first_name'));
    $last_name = sanitize(post('last_name'));
    $phone = sanitize(post('phone'));
    $role = sanitize(post('role'));
    $is_active = isset($_POST['is_active']) ? 1 : 0; // Checkbox value

    // Validate inputs
    if (empty($username)) { $errors[] = "Username is required."; }
    if (empty($email)) { $errors[] = "Email is required."; }
    if (!isValidEmail($email)) { $errors[] = "Invalid email format."; }
    if (empty($password)) { $errors[] = "Password is required."; }
    if (strlen($password) < 8) { $errors[] = "Password must be at least 8 characters long."; }
    if ($password !== $confirm_password) { $errors[] = "Passwords do not match."; }
    if (empty($first_name)) { $errors[] = "First name is required."; }
    if (empty($last_name)) { $errors[] = "Last name is required."; }
    if (!empty($phone) && !isValidPhone($phone)) { $errors[] = "Invalid phone number format. Use +2567xxxxxxxx or 07xxxxxxxx."; }

    // Check for existing username or email
    if (empty($errors)) {
        $stmt_check = $conn->prepare("SELECT user_id FROM users WHERE username = ? OR email = ? LIMIT 1");
        if ($stmt_check) {
            $stmt_check->bind_param("ss", $username, $email);
            $stmt_check->execute();
            $stmt_check->store_result();
            if ($stmt_check->num_rows > 0) {
                $errors[] = "Username or email already exists.";
            }
            $stmt_check->close();
        } else {
            $errors[] = "Database error during username/email check: " . $conn->error;
        }
    }

    // If no validation errors, proceed to insert
    if (empty($errors)) {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        $created_by = getCurrentUserId(); // Admin creating the user

        $stmt = $conn->prepare("INSERT INTO users (username, email, password_hash, first_name, last_name, phone, role, is_active, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");

        if ($stmt) {
            $stmt->bind_param("ssssssisi", $username, $email, $password_hash, $first_name, $last_name, $phone, $role, $is_active, $created_by);

            if ($stmt->execute()) {
                $success_message = "User '{$username}' added successfully!";
                logActivity($conn, 'create', 'user', $conn->insert_id, null, [
                    'username' => $username,
                    'email' => $email,
                    'role' => $role,
                    'is_active' => $is_active,
                    'created_by' => $created_by
                ]);
                // Clear form fields after successful submission (optional)
                $_POST = [];
            } else {
                $errors[] = "Error adding user: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $errors[] = "Database error preparing user insert statement: " . $conn->error;
        }
    }
}

require_once '../../../includes/header.php';
?>

<div class="container-fluid mt-4 admin-dashboard">
    <div class="row mb-4">
        <div class="col-md-8">
            <h2><i class="fas fa-user-plus"></i> Add New User</h2>
            <p class="text-muted">Create a new user account with specified roles and permissions.</p>
        </div>
        <div class="col-md-4 text-end">
            <a href="list.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to User List
            </a>
        </div>
    </div>

    <div class="section-card">
        <?php if (!empty($errors)): ?>
            <?php foreach ($errors as $error): ?>
                <?= showError($error) ?>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($success_message): ?>
            <?= showSuccess($success_message) ?>
        <?php endif; ?>

        <form action="add.php" method="POST">
            <!-- Basic User Info -->
            <div class="row mb-3">
                <div class="col-md-6">
                    <label for="username" class="form-label">Username <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="username" name="username" value="<?= htmlspecialchars(post('username')) ?>" required>
                </div>
                <div class="col-md-6">
                    <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                    <input type="email" class="form-control" id="email" name="email" value="<?= htmlspecialchars(post('email')) ?>" required>
                </div>
            </div>

            <div class="row mb-3">
                <div class="col-md-6">
                    <label for="password" class="form-label">Password <span class="text-danger">*</span></label>
                    <input type="password" class="form-control" id="password" name="password" required>
                    <small class="form-text text-muted">Minimum 8 characters.</small>
                </div>
                <div class="col-md-6">
                    <label for="confirm_password" class="form-label">Confirm Password <span class="text-danger">*</span></label>
                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                </div>
            </div>

            <div class="row mb-3">
                <div class="col-md-6">
                    <label for="first_name" class="form-label">First Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="first_name" name="first_name" value="<?= htmlspecialchars(post('first_name')) ?>" required>
                </div>
                <div class="col-md-6">
                    <label for="last_name" class="form-label">Last Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="last_name" name="last_name" value="<?= htmlspecialchars(post('last_name')) ?>" required>
                </div>
            </div>

            <div class="row mb-3">
                <div class="col-md-6">
                    <label for="phone" class="form-label">Phone Number</label>
                    <input type="text" class="form-control" id="phone" name="phone" value="<?= htmlspecialchars(post('phone')) ?>">
                    <small class="form-text text-muted">e.g., +256700123456 or 0700123456</small>
                </div>
                <div class="col-md-6">
                    <label for="role" class="form-label">Role <span class="text-danger">*</span></label>
                    <select class="form-select" id="role" name="role" required>
                        <?php
                        // Get roles from database schema or define them
                        $roles = ['admin', 'researcher', 'technician', 'microscopist', 'viewer']; // Matches enum in DB
                        foreach ($roles as $r) {
                            echo '<option value="' . $r . '" ' . (post('role') == $r ? 'selected' : '') . '>' . ucfirst($r) . '</option>';
                        }
                        ?>
                    </select>
                </div>
            </div>

            <div class="mb-4">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="is_active" name="is_active" <?= post('is_active', 1) == 1 ? 'checked' : '' ?>>
                    <label class="form-check-label" for="is_active">User is Active</label>
                </div>
            </div>

            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Add User</button>
            <button type="reset" class="btn btn-outline-secondary"><i class="fas fa-redo"></i> Reset Form</button>
        </form>
    </div>
</div>

<?php require_once '../../../includes/footer.php'; ?>