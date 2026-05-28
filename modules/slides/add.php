<?php
/**
 * Register Specimen - AfyaScan AI
 */

$pageTitle = "Register Specimen";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

$error = '';
$success = '';
$preselected_patient_id = intval(get('patient_id', 0));

$patients = $conn->query("SELECT patient_id, patient_number, first_name, surname, age, hiv_status
                          FROM patients
                          WHERE is_active = 1
                          ORDER BY first_name");

$current_date = date('Y-m-d');

if (isPost()) {
    $patient_id = intval(post('patient_id'));
    $lab_number = sanitize(post('lab_number'));
    $collection_date = post('collection_date');
    $staining_date = post('staining_date');
    $sample_type = post('sample_type');
    $sample_quality = post('sample_quality');
    $staining_method = post('staining_method');
    $staining_quality = post('staining_quality');
    $technician_notes = sanitize(post('technician_notes'));
    $status = 'pending';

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
    } else {
        $year = date('Y');
        $result = $conn->query("SELECT MAX(slide_id) as max_id FROM slides");
        $row = $result->fetch_assoc();
        $next_id = ($row['max_id'] ?? 0) + 1;

        $slide_code = 'MRRH-TB-' . $year . '-' . str_pad($next_id, 4, '0', STR_PAD_LEFT);

        $check = $conn->prepare("SELECT slide_id FROM slides WHERE slide_code = ?");
        $check->bind_param("s", $slide_code);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $slide_code = 'MRRH-TB-' . date('YmdHis') . '-' . $next_id;
        }
        $check->close();

        $stmt = $conn->prepare("INSERT INTO slides (
            patient_id, slide_code, lab_number, collection_date, staining_date,
            sample_type, sample_quality, staining_method, staining_quality,
            technician_notes, status, created_by
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        $created_by = getCurrentUserId();

        $stmt->bind_param("issssssssssi",
            $patient_id, $slide_code, $lab_number, $collection_date, $staining_date,
            $sample_type, $sample_quality, $staining_method, $staining_quality,
            $technician_notes, $status, $created_by
        );

        if ($stmt->execute()) {
            $slide_id = $conn->insert_id;

            logActivity($conn, 'create_slide', 'slide', $slide_id, null, [
                'slide_code' => $slide_code,
                'patient_id' => $patient_id,
                'sample_type' => $sample_type
            ]);

            $success = "Specimen registered successfully.<br><strong>Specimen Code: {$slide_code}</strong>";
            header("refresh:2;url=view.php?id={$slide_id}");
        } else {
            $error = "Error adding specimen: " . $conn->error;
        }

        $stmt->close();
    }
}

require_once '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">New specimen record</div>
            <h1>Register Specimen</h1>
            <p>Create a specimen record before uploading microscopy images and running AI-assisted screening.</p>
        </div>
        <div class="afya-command-actions">
            <a href="list.php" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left"></i> Specimen Registry
            </a>
        </div>
    </section>

    <?php if (!empty($error)): ?>
        <?php echo showError($error); ?>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <?php echo showSuccess($success); ?>
    <?php endif; ?>

    <form method="POST" action="" class="afya-form-shell">
        <div class="afya-form-main">
            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Patient and Identification</h2>
                        <p>Link this specimen to the correct patient and laboratory accession number.</p>
                    </div>
                </div>
                <div class="afya-form-grid">
                    <div class="form-group afya-form-span-2">
                        <label>Select Patient <span class="required">*</span></label>
                        <select name="patient_id" class="form-select" required id="patientSelect">
                            <option value="">Select patient</option>
                            <?php if ($patients && $patients->num_rows > 0): ?>
                                <?php while ($patient = $patients->fetch_assoc()): ?>
                                    <option value="<?= (int) $patient['patient_id'] ?>"
                                        data-age="<?= (int) $patient['age'] ?>"
                                        data-hiv="<?= htmlspecialchars($patient['hiv_status']) ?>"
                                        <?= ($preselected_patient_id == $patient['patient_id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($patient['first_name'] . ' ' . $patient['surname']) ?>
                                        (<?= htmlspecialchars($patient['patient_number']) ?>)
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                        <div id="patientInfo" class="afya-selected-summary" style="display: none;"></div>
                    </div>

                    <div class="form-group">
                        <label>Lab Number <span class="required">*</span></label>
                        <input type="text" name="lab_number" class="form-control"
                               placeholder="Laboratory accession number"
                               value="<?= htmlspecialchars(post('lab_number')) ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Specimen Code</label>
                        <input type="text" class="form-control" value="MRRH-TB-<?= date('Y') ?>-####" readonly>
                        <span class="help-text">Generated automatically after saving.</span>
                    </div>
                </div>
            </section>

            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Collection and Staining</h2>
                        <p>Record sample type, quality, and staining information for screening context.</p>
                    </div>
                </div>
                <div class="afya-form-grid">
                    <div class="form-group">
                        <label>Collection Date <span class="required">*</span></label>
                        <input type="date" name="collection_date" class="form-control" required
                               max="<?= date('Y-m-d') ?>"
                               value="<?= htmlspecialchars(post('collection_date', $current_date)) ?>">
                    </div>
                    <div class="form-group">
                        <label>Staining Date</label>
                        <input type="date" name="staining_date" class="form-control"
                               max="<?= date('Y-m-d') ?>"
                               value="<?= htmlspecialchars(post('staining_date')) ?>">
                    </div>
                    <div class="form-group">
                        <label>Sample Type <span class="required">*</span></label>
                        <select name="sample_type" class="form-select" required>
                            <option value="">Select Sample Type</option>
                            <option value="sputum" <?= post('sample_type') === 'sputum' ? 'selected' : '' ?>>Sputum</option>
                            <option value="induced_sputum" <?= post('sample_type') === 'induced_sputum' ? 'selected' : '' ?>>Induced Sputum</option>
                            <option value="gastric_aspirate" <?= post('sample_type') === 'gastric_aspirate' ? 'selected' : '' ?>>Gastric Aspirate</option>
                            <option value="other" <?= post('sample_type') === 'other' ? 'selected' : '' ?>>Other</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Sample Quality <span class="required">*</span></label>
                        <select name="sample_quality" class="form-select" required>
                            <option value="">Assess Quality</option>
                            <option value="excellent" <?= post('sample_quality') === 'excellent' ? 'selected' : '' ?>>Excellent</option>
                            <option value="good" <?= post('sample_quality') === 'good' ? 'selected' : '' ?>>Good</option>
                            <option value="fair" <?= post('sample_quality') === 'fair' ? 'selected' : '' ?>>Fair</option>
                            <option value="poor" <?= post('sample_quality') === 'poor' ? 'selected' : '' ?>>Poor</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Staining Method <span class="required">*</span></label>
                        <select name="staining_method" class="form-select" required>
                            <option value="">Select Method</option>
                            <option value="ziehl_neelsen" <?= post('staining_method', 'ziehl_neelsen') === 'ziehl_neelsen' ? 'selected' : '' ?>>Ziehl-Neelsen (ZN)</option>
                            <option value="auramine" <?= post('staining_method') === 'auramine' ? 'selected' : '' ?>>Auramine</option>
                            <option value="other" <?= post('staining_method') === 'other' ? 'selected' : '' ?>>Other</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Staining Quality</label>
                        <select name="staining_quality" class="form-select">
                            <option value="">Assess Staining Quality</option>
                            <option value="excellent" <?= post('staining_quality') === 'excellent' ? 'selected' : '' ?>>Excellent</option>
                            <option value="good" <?= post('staining_quality') === 'good' ? 'selected' : '' ?>>Good</option>
                            <option value="fair" <?= post('staining_quality') === 'fair' ? 'selected' : '' ?>>Fair</option>
                            <option value="poor" <?= post('staining_quality') === 'poor' ? 'selected' : '' ?>>Poor</option>
                        </select>
                    </div>
                    <div class="form-group afya-form-span-2">
                        <label>Technician Notes</label>
                        <textarea name="technician_notes" class="form-control" rows="4"
                                  placeholder="Sample collection, preparation, staining, or quality notes"><?= htmlspecialchars(post('technician_notes')) ?></textarea>
                    </div>
                </div>
            </section>
        </div>

        <aside class="afya-form-side">
            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Next Steps</h2>
                    </div>
                </div>
                <div class="afya-check-list">
                    <div class="afya-check-item is-complete">
                        <i class="fas fa-user"></i>
                        <span>Select the correct patient record.</span>
                    </div>
                    <div class="afya-check-item is-muted">
                        <i class="fas fa-images"></i>
                        <span>Upload microscopy images after saving.</span>
                    </div>
                    <div class="afya-check-item is-muted">
                        <i class="fas fa-robot"></i>
                        <span>Run AI-assisted screening when images are ready.</span>
                    </div>
                </div>
            </section>

            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Save Specimen</h2>
                    </div>
                </div>
                <div class="afya-side-actions">
                    <button type="submit" class="btn btn-primary">Save Specimen</button>
                    <button type="reset" class="btn btn-outline-secondary">Reset Form</button>
                    <a href="list.php" class="btn btn-outline-primary">Cancel</a>
                </div>
            </section>
        </aside>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const patientSelect = document.getElementById('patientSelect');
    const patientInfo = document.getElementById('patientInfo');

    if (patientSelect) {
        patientSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            if (selectedOption.value) {
                const age = selectedOption.getAttribute('data-age') || 'Not recorded';
                const hiv = selectedOption.getAttribute('data-hiv') || 'unknown';
                patientInfo.innerHTML = `<strong>Selected patient context:</strong> Age ${age} years | HIV ${hiv.toUpperCase()}`;
                patientInfo.style.display = 'block';
            } else {
                patientInfo.style.display = 'none';
            }
        });

        if (patientSelect.value) {
            patientSelect.dispatchEvent(new Event('change'));
        }
    }
});
</script>

<?php require_once '../../includes/footer.php'; ?>
