<?php
/**
 * Authentication Check Script
 * TB AI Validation Platform - Mbarara Regional Referral Hospital
 * Include this file at the top of any protected page to ensure user is logged in
 *
 * Usage:
 * require_once '../../modules/authentication/check_auth.php';
 */

// Start session and load required files
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';

// Check if user is logged in
if (!isLoggedIn()) {
    // Save the current page URL to redirect back after login
    $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];

    // Redirect to login page
    header("Location: /AI_TB/modules/authentication/login.php");
    exit();
}

// Check session timeout (handled automatically in session.php)
// This ensures the user session is still valid

// Optional: Check if user account is still active - FIXED: Using is_active instead of status
$userId = getCurrentUserId();
$stmt = $conn->prepare("SELECT is_active FROM users WHERE user_id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 1) {
    $user = $result->fetch_assoc();

    // Check if account is still active (is_active = 1)
    if ($user['is_active'] != 1) {
        // User account has been deactivated
        destroyUserSession();
        header("Location: /AI_TB/modules/authentication/login.php?error=account_inactive");
        exit();
    }
} else {
    // User no longer exists in database
    destroyUserSession();
    header("Location: /AI_TB/modules/authentication/login.php?error=user_not_found");
    exit();
}

$stmt->close();

// If we reach here, user is authenticated and authorized to access the page
?>