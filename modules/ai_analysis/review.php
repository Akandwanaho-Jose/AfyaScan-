<?php
/**
 * Update AI-assisted screening review status.
 */

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';
require_once '../../includes/ai_analysis_helpers.php';

requireLogin();
requirePermission('ai_analysis', 'update');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /AI_TB/modules/ai_analysis/list.php');
    exit;
}

$returnTo = (string) ($_POST['return_to'] ?? '/AI_TB/modules/ai_analysis/list.php');
if (strpos($returnTo, '/AI_TB/') !== 0) {
    $returnTo = '/AI_TB/modules/ai_analysis/list.php';
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $_SESSION['error'] = 'The review form expired. Please try again.';
    header('Location: ' . $returnTo);
    exit;
}

$resultId = (int) ($_POST['result_id'] ?? 0);
if ($resultId <= 0) {
    $_SESSION['error'] = 'A valid AI result is required.';
    header('Location: ' . $returnTo);
    exit;
}

$reviewStatus = normalizeAiReviewStatus($_POST['review_status'] ?? 'Pending');
$update = updateAfyaScanAiReviewStatus($conn, $resultId, $reviewStatus, getCurrentUserId(), [
    'review_decision' => $_POST['review_decision'] ?? null,
    'corrected_grade' => $_POST['corrected_grade'] ?? null,
    'corrected_bacilli_count' => $_POST['corrected_bacilli_count'] ?? null,
    'review_notes' => $_POST['review_notes'] ?? '',
]);

$_SESSION[$update['success'] ? 'success' : 'error'] = $update['message'];

header('Location: ' . $returnTo);
exit;
