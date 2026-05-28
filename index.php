<?php
/**
 * Root Index - TB AI Validation Platform
 * Main entry point - redirects to appropriate page based on login status
 */

// Include required files
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in
if (isLoggedIn()) {
    // Redirect to dashboard if logged in
    redirect('/AI_TB/modules/dashboard/index.php');
} else {
    // Redirect to login page if not logged in
    redirect('/AI_TB/modules/authentication/login.php');
}
?>