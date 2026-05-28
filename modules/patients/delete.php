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
requirePermission('patients', 'delete');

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

try {
    $conn->begin_transaction();

    $slide_check = $conn->prepare("SELECT COUNT(*) AS count FROM slides WHERE patient_id = ? AND COALESCE(is_active, 1) = 1");
    $slide_check->bind_param("i", $patient_id);
    $slide_check->execute();
    $slide_count = (int) $slide_check->get_result()->fetch_assoc()['count'];
    $slide_check->close();

    $archive_images = $conn->prepare("
        UPDATE images i
        JOIN slides s ON i.slide_id = s.slide_id
        SET i.is_active = 0, i.updated_at = NOW()
        WHERE s.patient_id = ?
    ");
    $archive_images->bind_param("i", $patient_id);
    $archive_images->execute();
    $archive_images->close();

    $archive_slides = $conn->prepare("
        UPDATE slides
        SET is_active = 0,
            status = 'excluded',
            exclusion_reason = COALESCE(NULLIF(exclusion_reason, ''), 'Patient archived'),
            updated_at = NOW()
        WHERE patient_id = ?
    ");
    $archive_slides->bind_param("i", $patient_id);
    $archive_slides->execute();
    $archive_slides->close();

    $stmt = $conn->prepare("UPDATE patients SET is_active = 0, updated_at = NOW() WHERE patient_id = ?");
    $stmt->bind_param("i", $patient_id);
    $stmt->execute();
    $stmt->close();

    logActivity($conn, 'archive_patient', 'patient', $patient_id, $patient, [
        'archived_slides' => $slide_count
    ]);

    $conn->commit();

    $_SESSION['success_message'] = "Patient <strong>{$patient['first_name']} {$patient['surname']}</strong> ({$patient['patient_number']}) has been archived. Linked specimens and images were preserved for audit history.";
} catch (Throwable $e) {
    $conn->rollback();
    $_SESSION['error_message'] = "Error archiving patient: " . $e->getMessage();
}

redirect('list.php');
?>
