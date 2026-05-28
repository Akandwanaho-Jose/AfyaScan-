<?php
/**
 * Logout Script
 * TB AI Validation Platform - Mbarara Regional Referral Hospital
 * Destroys user session and redirects to login page
 */

require_once '../../config/session.php';
require_once '../../includes/functions.php';

// Log the logout action before destroying session
if (isLoggedIn()) {
    require_once '../../config/database.php';
    logActivity($conn, 'logout', 'user', getCurrentUserId());
}

// Destroy session
destroyUserSession();

// Redirect to login page with success message
redirect('/AI_TB/modules/authentication/login.php?logout=1');
?>