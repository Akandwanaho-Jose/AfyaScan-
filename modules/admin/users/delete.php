<?php
/**
 * Delete User
 * Super Admin only
 */

require_once '../../../config/database.php';
require_once '../../../config/session.php';
require_once '../../../includes/functions.php';

// Require admin access
requireLogin();
requireAdmin();

$user_id = intval(get('id'));

if ($user_id <= 0) {
    $_SESSION['error_message'] = "Invalid user ID.";
    redirect('list.php');
    exit;
}

// Prevent admin from deleting themselves
if ($user_id == getCurrentUserId()) {
    $_SESSION['error_message'] = "You cannot delete your own account.";
    redirect('list.php');
    exit;
}

// Fetch user details
$stmt = $conn->prepare("SELECT username, first_name, last_name, is_active FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = "User not found.";
    redirect('list.php');
    exit;
}

$user = $result->fetch_assoc();
$stmt->close();

if ((int) $user['is_active'] === 0) {
    $_SESSION['success_message'] = "User '{$user['username']}' is already inactive.";
    redirect('list.php');
    exit;
}

// Deactivate user instead of hard-deleting records referenced by audit, labels, reports, or password resets.
$delete_stmt = $conn->prepare("UPDATE users SET is_active = 0, updated_at = NOW() WHERE user_id = ?");
$delete_stmt->bind_param("i", $user_id);

if ($delete_stmt->execute()) {
    // Log activity
    $fullName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
    logActivity($conn, 'deactivate_user', 'users', $user_id, null, ['username' => $user['username'], 'name' => $fullName]);

    $_SESSION['success_message'] = "User '{$user['username']}' has been deactivated successfully.";
} else {
    $_SESSION['error_message'] = "Error deactivating user: " . $conn->error;
}

$delete_stmt->close();
redirect('list.php');
exit;
?>
