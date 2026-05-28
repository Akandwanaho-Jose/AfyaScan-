<?php
/**
 * Delete TB Patient
 * Soft delete patient record from TB study
 * Study: Validation of AI-Driven Sputum Analysis Platform - MRRH
 */

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

// Require login and admin permissions
requireLogin();
requirePermission('delete', 'patients');

// Get patient ID
$patient_id = intval(get('id'));

if (empty($patient_id)) {
    redirect('list.php');
}

// Fetch patient info
$stmt = $conn->prepare("SELECT first_name, surname, patient_number FROM patients WHERE patient_id = ? AND is_active = 1");
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = "Patient not found or already deleted.";
    redirect('list.php');
}

$patient = $result->fetch_assoc();
$stmt->close();

// Check if patient has associated slides
$slide_check = $conn->query("SELECT COUNT(*) as count FROM slides WHERE patient_id = {$patient_id}");
$slide_count = $slide_check->fetch_assoc()['count'];

if ($slide_count > 0) {
    $_SESSION['error_message'] = "Cannot delete patient {$patient['first_name']} {$patient['surname']} ({$patient['patient_number']}): Patient has {$slide_count} associated TB slide(s). Please delete slides first.";
    redirect('list.php');
}

// Perform soft delete (set is_active = 0)
$stmt = $conn->prepare("UPDATE patients SET is_active = 0, updated_at = NOW() WHERE patient_id = ?");
$stmt->bind_param("i", $patient_id);

if ($stmt->execute()) {
    // Log activity
    logActivity($conn, 'delete_patient', 'patient', $patient_id, $patient, null);

    // Redirect with success message
    $_SESSION['success_message'] = "TB Patient <strong>{$patient['first_name']} {$patient['surname']}</strong> ({$patient['patient_number']}) has been deleted successfully from the study.";
    redirect('list.php');
} else {
    // Redirect with error
    $_SESSION['error_message'] = "Error deleting TB patient: " . $conn->error;
    redirect('list.php');
}

$stmt->close();
?>