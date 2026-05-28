<?php
/**
 * Session Configuration and Management
 * TB AI Validation Platform - Mbarara Regional Referral Hospital
 * Handles user authentication, login state, and access control
 */

// Only configure and start if session hasn't been started
if (session_status() === PHP_SESSION_NONE) {
    // Configure session settings FIRST (before starting session)
    ini_set('session.cookie_httponly', 1);  // Prevent JavaScript access to session cookie
    ini_set('session.use_only_cookies', 1);  // Force cookies, no URL parameters
    ini_set('session.cookie_secure', 0);     // Set to 1 if using HTTPS

    // NOW start the session
    session_start();
}

/**
 * Check if user is logged in
 * @return bool True if user is logged in, false otherwise
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Check if user has specific role
 * @param string $role The role to check (admin, microscopist, lab_technician, clinician, researcher)
 * @return bool True if user has the role
 */
function hasRole($role) {
    if (!isLoggedIn()) {
        return false;
    }
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
}

/**
 * Require user to be logged in
 * Redirects to login page if not logged in
 */
function requireLogin() {
    if (!isLoggedIn()) {
        // Save current page to redirect back after login
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];

        // Redirect to login page (TB AI Platform)
        header("Location: /AI_TB/modules/authentication/login.php");
        exit();
    }
}

/**
 * Require specific role
 * @param string $role Required role
 */
function requireRole($role) {
    requireLogin();

    if (!hasRole($role)) {
        // User doesn't have required role
        http_response_code(403); // Forbidden
        die("
            <h1>Access Denied</h1>
            <p>You do not have permission to access this page.</p>
            <p>Required role: <strong>{$role}</strong></p>
            <p>Your role: <strong>{$_SESSION['user_role']}</strong></p>
            <a href='/AI_TB/modules/dashboard/index.php'>Go to Dashboard</a>
        ");
    }
}

/**
 * Get current user ID
 * @return int|null User ID or null if not logged in
 */
function getCurrentUserId() {
    return isLoggedIn() ? $_SESSION['user_id'] : null;
}

/**
 * Get current user name
 * @return string User's full name or 'Guest'
 */
function getCurrentUserName() {
    return isset($_SESSION['user_name']) ? $_SESSION['user_name'] : 'Guest';
}

/**
 * Get current user role
 * @return string|null User's role or null
 */
function getCurrentUserRole() {
    return isset($_SESSION['user_role']) ? $_SESSION['user_role'] : null;
}

/**
 * Set user session after successful login
 * @param int $userId User ID
 * @param string $userName User's full name
 * @param string $userRole User's role
 * @param string $userEmail User's email
 */
function setUserSession($userId, $userName, $userRole, $userEmail) {
    $_SESSION['user_id'] = $userId;
    $_SESSION['user_name'] = $userName;
    $_SESSION['user_role'] = $userRole;
    $_SESSION['user_email'] = $userEmail;
    $_SESSION['login_time'] = time();

    // Regenerate session ID for security
    session_regenerate_id(true);
}

/**
 * Destroy user session (logout)
 */
function destroyUserSession() {
    // Unset all session variables
    $_SESSION = array();

    // Destroy session cookie
    if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time() - 3600, '/');
    }

    // Destroy session
    session_destroy();
}

/**
 * Check session timeout (30 minutes of inactivity)
 * @param int $timeout Timeout in seconds (default: 1800 = 30 minutes)
 */
function checkSessionTimeout($timeout = 1800) {
    if (isLoggedIn()) {
        if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $timeout)) {
            // Session expired due to inactivity
            destroyUserSession();
            header("Location: /AI_TB/modules/authentication/login.php?timeout=1");
            exit();
        }
        // Update last activity time
        $_SESSION['last_activity'] = time();
    }
}

// Automatically check session timeout on every page load
checkSessionTimeout();

// Load permission functions
require_once __DIR__ . '/../includes/permissions.php';
?>