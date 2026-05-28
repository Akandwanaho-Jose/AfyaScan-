<?php
/**
 * Legacy export endpoint redirect.
 */

require_once '../../../config/session.php';
require_once '../../../includes/permissions.php';

if (!isLoggedIn()) {
    header('Location: /AI_TB/modules/authentication/login.php');
    exit;
}

if (!hasPermission('labelling', 'export')) {
    $_SESSION['error'] = "You don't have permission to export labels.";
    header('Location: /AI_TB/modules/dashboard/index.php');
    exit;
}

$query = $_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : '';
header('Location: /AI_TB/modules/labelling/export-dataset.php' . $query);
exit;
