<?php
/**
 * Edit Specimen - AfyaScan AI
 */

$pageTitle = "Edit Specimen";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();
requirePermission('slides', 'update');

$slide_id = intval(get('id'));

if (empty($slide_id)) {
    redirect('list.php');
}

$error = '';

$sql = "SELECT
            s.*,
            p.patient_number,
            p.first_name,
            p.surname,
            p.age,
            p.sex,
            p.hiv_status,
            CONCAT(p.first_name, ' ', p.surname) as patient_name
        FROM slides s
        LEFT JOIN patients p ON s.patient_id = p.patient_id
        WHERE s.slide_id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $slide_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = "Specimen not found.";
    redirect('list.php');
}

$slide = $result->fetch_assoc();
$old_data = $slide;

$patients = $conn->query("SELECT patient_id, patient_number, first_name, surname, age, hiv_status
                          FROM patients
                          WHERE is_active = 1
                          ORDER BY first_name");

function specimenInputDate($value): string {
    if ($value === null || $value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
        return '';
    }

    $timestamp = strtotime((string) $value);
    if ($timestamp === false || (int) date('Y', $timestamp) < 1900) {
        return '';
    }

    return date('Y-m-d', $timestamp);
}

if (isPost()) {
    $patient_id = intval(post('patient_id'));
    $lab_number = sanitize(post('lab_number'));
    $collection_date = post('collection_date');
    $staining_date = post('staining_date');
    $sample_type = post('sample_type');
    $sample_quality = post('sample_quality');
    $staining_method = post('staining_method');
    $staining_quality = post('staining_quality');
    $smear_grade = post('smear_grade');
    $bacilli_count = post('bacilli_count') !== '' ? intval(post('bacilli_count')) : null;
    $status = post('status');
    $exclusion_reason = sanitize(post('exclusion_reason'));
    $technician_notes = sanitize(post('technician_notes'));
    $notes = sanitize(post('notes'));

    if (empty($patient_id)) {
        $error = 'Please select a patient';
    } elseif (empty($lab_number)) {
        $error = 'Lab number is required';
    } elseif (empty($collection_date)) {
        $error = 'Collection date is required';
    } elseif (empty($sample_type)) {
        $error = 'Sample type is required';
    } elseif (empty($sample_quality)) {
        $error = 'Sample quality assessment is required';
    } elseif (empty($staining_method)) {
        $error = 'Staining method is required';
    } elseif (empty($status)) {
        $error = 'Status is required';
    } elseif ($status === 'excluded' && empty($exclusion_reason)) {
        $error = 'Reason is required when a specimen is excluded from the active workflow';
    } else {
        $update_sql = "UPDATE slides SET
                        patient_id = ?,
                        lab_number = ?,
                        collection_date = ?,
                        staining_date = ?,
                        sample_type = ?,
                        sample_quality = ?,
                        staining_method = ?,
                        staining_quality = ?,
                        smear_grade = ?,
                        bacilli_count = ?,
                        status = ?,
                        exclusion_reason = ?,
                        technician_notes = ?,
                        notes = ?
                      WHERE slide_id = ?";

        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param(
            "issssssssissssi",
            $patient_id,
            $lab_number,
            $collection_date,
            $staining_date,
            $sample_type,
            $sample_quality,
            $staining_method,
            $staining_quality,
            $smear_grade,
            $bacilli_count,
            $status,
            $exclusion_reason,
            $technician_notes,
            $notes,
            $slide_id
        );

        if ($update_stmt->execute()) {
            $new_stmt = $conn->prepare("SELECT * FROM slides WHERE slide_id = ?");
            $new_stmt->bind_param("i", $slide_id);
            $new_stmt->execute();
            $new_data = $new_stmt->get_result()->fetch_assoc();

            logActivity($conn, 'update_slide', 'slides', $slide_id, $old_data, $new_data);

            $_SESSION['success_message'] = "Specimen {$slide['slide_code']} updated successfully.";
            redirect("view.php?id=$slide_id");
        } else {
            $error = "Error updating specimen: " . $conn->error;
        }
    }
}

include '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">Edit specimen record</div>
            <h1><?= htmlspecialchars($slide['slide_code']) ?></h1>
            <p>Update specimen metadata, sample quality, staining details, and workflow status.</p>
        </div>
        <div class="afya-command-actions">
            <a href="view.php?id=<?= (int) $slide_id ?>" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left"></i> Back to Specimen
            </a>
        </div>
    </section>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" id="editSlideForm" class="afya-form-shell">
        <div class="afya-form-main">
            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Patient and Identification</h2>
                        <p>Confirm the patient link and laboratory tracking details.</p>
                    </div>
                </div>
                <div class="afya-form-grid">
                    <div class="form-group afya-form-span-2">
                        <label>Patient <span class="required">*</span></label>
                        <select name="patient_id" id="patient_id" class="form-select" required>
                            <option value="">Select patient</option>
                            <?php while ($patient = $patients->fetch_assoc()): ?>
                                <option value="<?= (int) $patient['patient_id'] ?>"
                                        <?= (int) $patient['patient_id'] === (int) $slide['patient_id'] ? 'selected' : '' ?>
                                        data-age="<?= (int) $patient['age'] ?>"
                                        data-hiv="<?= htmlspecialchars($patient['hiv_status']) ?>">
                                    <?= htmlspecialchars($patient['patient_number']) ?> -
                                    <?= htmlspecialchars($patient['first_name'] . ' ' . $patient['surname']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                        <div class="afya-selected-summary">
                            <strong>Current patient context:</strong>
                            <?= htmlspecialchars($slide['patient_name']) ?> |
                            <?= htmlspecialchars($slide['age'] ?: 'Age not recorded') ?> years |
                            HIV <?= htmlspecialchars(strtoupper($slide['hiv_status'] ?: 'unknown')) ?>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Specimen Code</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($slide['slide_code']) ?>" readonly>
                    </div>
                    <div class="form-group">
                        <label>Lab Number <span class="required">*</span></label>
                        <input type="text" name="lab_number" class="form-control"
                               value="<?= htmlspecialchars($slide['lab_number'] ?? '') ?>"
                               placeholder="Laboratory accession number" required>
                    </div>
                </div>
            </section>

            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Collection and Staining</h2>
                        <p>Maintain the clinical and laboratory context needed for review.</p>
                    </div>
                </div>
                <div class="afya-form-grid">
                    <div class="form-group">
                        <label>Collection Date <span class="required">*</span></label>
                        <input type="date" name="collection_date" class="form-control"
                               value="<?= htmlspecialchars(specimenInputDate($slide['collection_date'])) ?>"
                               max="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Staining Date</label>
                        <input type="date" name="staining_date" class="form-control"
                               value="<?= htmlspecialchars(specimenInputDate($slide['staining_date'])) ?>"
                               max="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="form-group">
                        <label>Sample Type <span class="required">*</span></label>
                        <select name="sample_type" class="form-select" required>
                            <option value="">Select Sample Type</option>
                            <option value="sputum" <?= $slide['sample_type'] === 'sputum' ? 'selected' : '' ?>>Sputum</option>
                            <option value="induced_sputum" <?= $slide['sample_type'] === 'induced_sputum' ? 'selected' : '' ?>>Induced Sputum</option>
                            <option value="gastric_aspirate" <?= $slide['sample_type'] === 'gastric_aspirate' ? 'selected' : '' ?>>Gastric Aspirate</option>
                            <option value="other" <?= $slide['sample_type'] === 'other' ? 'selected' : '' ?>>Other</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Sample Quality <span class="required">*</span></label>
                        <select name="sample_quality" id="sample_quality" class="form-select" required>
                            <option value="">Select Quality</option>
                            <option value="excellent" <?= $slide['sample_quality'] === 'excellent' ? 'selected' : '' ?>>Excellent</option>
                            <option value="good" <?= $slide['sample_quality'] === 'good' ? 'selected' : '' ?>>Good</option>
                            <option value="fair" <?= $slide['sample_quality'] === 'fair' ? 'selected' : '' ?>>Fair</option>
                            <option value="poor" <?= $slide['sample_quality'] === 'poor' ? 'selected' : '' ?>>Poor</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Staining Method <span class="required">*</span></label>
                        <select name="staining_method" class="form-select" required>
                            <option value="">Select Method</option>
                            <option value="ziehl_neelsen" <?= $slide['staining_method'] === 'ziehl_neelsen' ? 'selected' : '' ?>>Ziehl-Neelsen (ZN)</option>
                            <option value="auramine" <?= $slide['staining_method'] === 'auramine' ? 'selected' : '' ?>>Auramine</option>
                            <option value="other" <?= $slide['staining_method'] === 'other' ? 'selected' : '' ?>>Other</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Staining Quality</label>
                        <select name="staining_quality" class="form-select">
                            <option value="">Not assessed</option>
                            <option value="excellent" <?= $slide['staining_quality'] === 'excellent' ? 'selected' : '' ?>>Excellent</option>
                            <option value="good" <?= $slide['staining_quality'] === 'good' ? 'selected' : '' ?>>Good</option>
                            <option value="fair" <?= $slide['staining_quality'] === 'fair' ? 'selected' : '' ?>>Fair</option>
                            <option value="poor" <?= $slide['staining_quality'] === 'poor' ? 'selected' : '' ?>>Poor</option>
                        </select>
                    </div>
                    <div class="form-group afya-form-span-2">
                        <label>Technician Notes</label>
                        <textarea name="technician_notes" class="form-control" rows="3"
                                  placeholder="Sample collection, preparation, staining, or quality notes"><?= htmlspecialchars($slide['technician_notes'] ?? '') ?></textarea>
                    </div>
                </div>
            </section>

            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Review Context</h2>
                        <p>Optional manual microscopy and workflow status information.</p>
                    </div>
                </div>
                <div class="afya-form-grid">
                    <div class="form-group">
                        <label>Smear Grade</label>
                        <select name="smear_grade" id="smear_grade" class="form-select">
                            <option value="">Not graded</option>
                            <option value="negative" <?= $slide['smear_grade'] === 'negative' ? 'selected' : '' ?>>Negative</option>
                            <option value="scanty" <?= $slide['smear_grade'] === 'scanty' ? 'selected' : '' ?>>Scanty</option>
                            <option value="1+" <?= $slide['smear_grade'] === '1+' ? 'selected' : '' ?>>1+</option>
                            <option value="2+" <?= $slide['smear_grade'] === '2+' ? 'selected' : '' ?>>2+</option>
                            <option value="3+" <?= $slide['smear_grade'] === '3+' ? 'selected' : '' ?>>3+</option>
                        </select>
                    </div>
                    <div class="form-group" id="bacilliCountDiv" style="display: <?= in_array($slide['smear_grade'], ['scanty', '1+', '2+', '3+'], true) ? 'block' : 'none' ?>;">
                        <label>Bacilli Count</label>
                        <input type="number" name="bacilli_count" id="bacilli_count" class="form-control"
                               value="<?= htmlspecialchars($slide['bacilli_count'] ?? '') ?>"
                               min="0" placeholder="Total AFB counted">
                    </div>
                    <div class="form-group">
                        <label>Workflow Status <span class="required">*</span></label>
                        <select name="status" id="status" class="form-select" required>
                            <option value="pending" <?= $slide['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="digitized" <?= $slide['status'] === 'digitized' ? 'selected' : '' ?>>Digitized</option>
                            <option value="analyzed" <?= $slide['status'] === 'analyzed' ? 'selected' : '' ?>>Analyzed</option>
                            <option value="reviewed" <?= $slide['status'] === 'reviewed' ? 'selected' : '' ?>>Reviewed</option>
                            <option value="adjudicated" <?= $slide['status'] === 'adjudicated' ? 'selected' : '' ?>>Adjudicated</option>
                            <option value="excluded" <?= $slide['status'] === 'excluded' ? 'selected' : '' ?>>Excluded</option>
                        </select>
                    </div>
                    <div class="form-group" id="exclusionDiv" style="display: <?= $slide['status'] === 'excluded' ? 'block' : 'none' ?>;">
                        <label>Exclusion Reason <span class="required">*</span></label>
                        <textarea name="exclusion_reason" id="exclusion_reason" class="form-control" rows="2"
                                  placeholder="Reason this specimen is excluded from the active workflow"><?= htmlspecialchars($slide['exclusion_reason'] ?? '') ?></textarea>
                    </div>
                    <div class="form-group afya-form-span-2">
                        <label>Additional Notes</label>
                        <textarea name="notes" class="form-control" rows="3"
                                  placeholder="Additional review or operational notes"><?= htmlspecialchars($slide['notes'] ?? '') ?></textarea>
                    </div>
                </div>
            </section>
        </div>

        <aside class="afya-form-side">
            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Specimen Summary</h2>
                    </div>
                </div>
                <div class="afya-detail-list">
                    <div><span>Specimen</span><strong><?= htmlspecialchars($slide['slide_code']) ?></strong></div>
                    <div><span>Patient</span><strong><?= htmlspecialchars($slide['patient_name'] ?: 'Not recorded') ?></strong></div>
                    <div><span>Status</span><strong><?= htmlspecialchars(ucfirst($slide['status'] ?: 'Pending')) ?></strong></div>
                </div>
            </section>

            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Save Changes</h2>
                    </div>
                </div>
                <div class="afya-side-actions">
                    <button type="submit" class="btn btn-primary">Update Specimen</button>
                    <a href="view.php?id=<?= (int) $slide_id ?>" class="btn btn-outline-primary">Cancel</a>
                </div>
            </section>
        </aside>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const statusSelect = document.getElementById('status');
    const exclusionDiv = document.getElementById('exclusionDiv');
    const exclusionTextarea = document.getElementById('exclusion_reason');
    const smearGradeSelect = document.getElementById('smear_grade');
    const bacilliCountDiv = document.getElementById('bacilliCountDiv');
    const bacilliCount = document.getElementById('bacilli_count');

    function updateExclusion() {
        const excluded = statusSelect.value === 'excluded';
        exclusionDiv.style.display = excluded ? 'block' : 'none';
        exclusionTextarea.required = excluded;
        if (!excluded) {
            exclusionTextarea.value = '';
        }
    }

    function updateBacilliCount() {
        const needsCount = ['scanty', '1+', '2+', '3+'].includes(smearGradeSelect.value);
        bacilliCountDiv.style.display = needsCount ? 'block' : 'none';
        if (!needsCount && bacilliCount) {
            bacilliCount.value = '';
        }
    }

    statusSelect.addEventListener('change', updateExclusion);
    smearGradeSelect.addEventListener('change', updateBacilliCount);
    updateExclusion();
    updateBacilliCount();
});
</script>

<?php include '../../includes/footer.php'; ?>
