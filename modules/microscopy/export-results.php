<?php
/**
 * Legacy microscopy export route.
 *
 * The active model-improvement export lives in the reviewed image library.
 * Keep this endpoint as a compatibility redirect so older links do not expose
 * outdated study wording or broken export logic.
 */

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

if (!hasPermission('labelling', 'export')) {
    $_SESSION['error'] = "You don't have permission to export reviewed model data.";
    header('Location: /AI_TB/modules/dashboard/index.php');
    exit;
}

$format = isset($_GET['format']) ? sanitize($_GET['format']) : '';
$target = '/AI_TB/modules/labelling/export-dataset.php';

if (in_array($format, ['complete', 'csv', 'json'], true)) {
    $target .= '?format=' . urlencode($format);
}

header('Location: ' . $target);
exit;
