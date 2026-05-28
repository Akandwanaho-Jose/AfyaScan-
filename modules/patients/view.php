<?php
/**
 * View Patient Details - AfyaScan AI
 * Display patient information with specimens and AI-assisted screening.
 */

$pageTitle = "Patient Details";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

$patient_id = intval(get('id'));

if (empty($patient_id)) {
    $_SESSION['error_message'] = "Invalid patient ID.";
    redirect('list.php');
}

$stmt = $conn->prepare("SELECT * FROM patients WHERE patient_id = ? AND is_active = 1");
if (!$stmt) {
    $_SESSION['error_message'] = "Database error: " . $conn->error;
    redirect('list.php');
}

$stmt->bind_param("i", $patient_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = "Patient not found or has been deleted.";
    redirect('list.php');
}

$patient = $result->fetch_assoc();
$stmt->close();

$slide_count = 0;
$slide_count_query = $conn->query("SELECT COUNT(*) as count FROM slides WHERE patient_id = {$patient_id}");
if ($slide_count_query) {
    $slide_count_result = $slide_count_query->fetch_assoc();
    $slide_count = $slide_count_result ? intval($slide_count_result['count']) : 0;
}

$image_count = 0;
$image_count_query = "SELECT COUNT(DISTINCT i.image_id) as count
                      FROM images i
                      INNER JOIN slides s ON i.slide_id = s.slide_id
                      WHERE s.patient_id = {$patient_id}";
$image_result = $conn->query($image_count_query);
if ($image_result) {
    $image_data = $image_result->fetch_assoc();
    $image_count = $image_data ? intval($image_data['count']) : 0;
}

$ai_count = 0;
$ai_count_query = "SELECT COUNT(DISTINCT ar.result_id) as count
                   FROM ai_results ar
                   INNER JOIN slides s ON ar.slide_id = s.slide_id
                   WHERE s.patient_id = {$patient_id}";
$ai_result = $conn->query($ai_count_query);
if ($ai_result) {
    $ai_data = $ai_result->fetch_assoc();
    $ai_count = $ai_data ? intval($ai_data['count']) : 0;
}

$slides_query = "SELECT slide_id, slide_code, sample_type, collection_date,
                 sample_quality, smear_grade, bacilli_count, status
                 FROM slides
                 WHERE patient_id = {$patient_id}
                 ORDER BY collection_date DESC
                 LIMIT 8";
$slides = $conn->query($slides_query);

$patient_name = trim($patient['first_name'] . ' ' . $patient['surname']);
$hiv_status = $patient['hiv_status'] ?: 'unknown';
$hiv_class = [
    'positive' => 'positive',
    'negative' => 'negative',
    'unknown' => 'indeterminate',
][$hiv_status] ?? 'indeterminate';

function patientDisplayValue($value, string $fallback = 'Not recorded'): string {
    if ($value === null || $value === '' || $value === '-') {
        return $fallback;
    }
    return (string) $value;
}

require_once '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">Patient profile</div>
            <h1><?= htmlspecialchars($patient_name) ?></h1>
            <p>
                <strong><?= htmlspecialchars($patient['patient_number']) ?></strong>
                <?php if (!empty($patient['ip_number']) && $patient['ip_number'] !== '-'): ?>
                    | IP <?= htmlspecialchars($patient['ip_number']) ?>
                <?php endif; ?>
                <?php if (!empty($patient['op_number']) && $patient['op_number'] !== '-'): ?>
                    | OP <?= htmlspecialchars($patient['op_number']) ?>
                <?php endif; ?>
            </p>
        </div>
        <div class="afya-command-actions">
            <a href="list.php" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left"></i> Back
            </a>
            <a href="edit.php?id=<?= (int) $patient_id ?>" class="btn btn-primary">
                <i class="fas fa-pen"></i> Edit Patient
            </a>
            <a href="../slides/add.php?patient_id=<?= (int) $patient_id ?>" class="btn btn-outline-primary">
                <i class="fas fa-vial"></i> Add Specimen
            </a>
        </div>
    </section>

    <section class="afya-kpi-grid afya-kpi-grid--four">
        <div class="afya-kpi">
            <span class="afya-kpi__icon"><i class="fas fa-calendar-day"></i></span>
            <span class="afya-kpi__label">Age</span>
            <strong><?= (int) $patient['age'] ?></strong>
            <small>Reporting context</small>
        </div>
        <a class="afya-kpi" href="../slides/list.php?search=<?= urlencode($patient['patient_number']) ?>">
            <span class="afya-kpi__icon"><i class="fas fa-vial"></i></span>
            <span class="afya-kpi__label">Specimens</span>
            <strong><?= number_format($slide_count) ?></strong>
            <small>Registered records</small>
        </a>
        <a class="afya-kpi" href="../images/list.php?search=<?= urlencode($patient_name) ?>">
            <span class="afya-kpi__icon"><i class="fas fa-images"></i></span>
            <span class="afya-kpi__label">Images</span>
            <strong><?= number_format($image_count) ?></strong>
            <small>Microscopy fields</small>
        </a>
        <div class="afya-kpi">
            <span class="afya-kpi__icon afya-kpi__icon--<?= $hiv_status === 'positive' ? 'red' : ($hiv_status === 'negative' ? 'green' : 'amber') ?>">
                <i class="fas fa-notes-medical"></i>
            </span>
            <span class="afya-kpi__label">HIV Status</span>
            <strong><?= htmlspecialchars(ucfirst($hiv_status)) ?></strong>
            <small>Clinical context</small>
        </div>
    </section>

    <section class="afya-profile-grid">
        <div class="afya-profile-main">
            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Personal Information</h2>
                        <p>Patient demographics and clinical context.</p>
                    </div>
                </div>
                <div class="afya-detail-grid">
                    <div><span>First Name</span><strong><?= htmlspecialchars($patient['first_name']) ?></strong></div>
                    <div><span>Surname</span><strong><?= htmlspecialchars($patient['surname']) ?></strong></div>
                    <div><span>Date of Birth</span><strong><?= $patient['date_of_birth'] ? date('Y-m-d', strtotime($patient['date_of_birth'])) : 'Not recorded' ?></strong></div>
                    <div><span>Sex</span><strong><?= htmlspecialchars(ucfirst($patient['sex'])) ?></strong></div>
                    <div><span>HIV Status</span><strong><span class="afya-pill afya-pill--<?= $hiv_class ?>"><?= htmlspecialchars(ucfirst($hiv_status)) ?></span></strong></div>
                    <div><span>Tribe</span><strong><?= htmlspecialchars(patientDisplayValue($patient['tribe'], 'Not specified')) ?></strong></div>
                    <div><span>Race</span><strong><?= htmlspecialchars(patientDisplayValue($patient['race'], 'Not specified')) ?></strong></div>
                </div>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Location and Contact</h2>
                        <p>Community, district, and family contact information.</p>
                    </div>
                </div>
                <div class="afya-detail-grid">
                    <div><span>Village</span><strong><?= htmlspecialchars(patientDisplayValue($patient['village'], 'Not specified')) ?></strong></div>
                    <div><span>Sub-County</span><strong><?= htmlspecialchars(patientDisplayValue($patient['sub_county'], 'Not specified')) ?></strong></div>
                    <div><span>County</span><strong><?= htmlspecialchars(patientDisplayValue($patient['county'], 'Not specified')) ?></strong></div>
                    <div><span>District</span><strong><?= htmlspecialchars(patientDisplayValue($patient['district'])) ?></strong></div>
                    <div><span>Contact Number</span><strong><?= htmlspecialchars(patientDisplayValue($patient['contact_number'], 'Not provided')) ?></strong></div>
                    <div><span>Next of Kin</span><strong><?= htmlspecialchars(patientDisplayValue($patient['next_of_kin_name'], 'Not provided')) ?></strong></div>
                    <div><span>Relationship</span><strong><?= htmlspecialchars(patientDisplayValue($patient['next_of_kin_relationship'], 'Not specified')) ?></strong></div>
                    <div><span>Next of Kin Contact</span><strong><?= htmlspecialchars(patientDisplayValue($patient['next_of_kin_contact_number'], 'Not provided')) ?></strong></div>
                </div>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Specimens and Screening Results</h2>
                        <p>Recent specimen records connected to this patient.</p>
                    </div>
                    <a href="../slides/add.php?patient_id=<?= (int) $patient_id ?>" class="btn btn-sm btn-outline-primary">Add Specimen</a>
                </div>
                <div class="table-responsive">
                    <table class="table afya-table align-middle">
                        <thead>
                            <tr>
                                <th>Specimen</th>
                                <th>Sample</th>
                                <th>Collection Date</th>
                                <th>Smear Grade</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($slides && $slides->num_rows > 0): ?>
                                <?php while ($slide = $slides->fetch_assoc()): ?>
                                    <tr>
                                        <td>
                                            <a href="../slides/view.php?id=<?= (int) $slide['slide_id'] ?>">
                                                <?= htmlspecialchars($slide['slide_code']) ?>
                                            </a>
                                        </td>
                                        <td><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $slide['sample_type']))) ?></td>
                                        <td><?= $slide['collection_date'] ? date('Y-m-d', strtotime($slide['collection_date'])) : 'Not recorded' ?></td>
                                        <td><?= htmlspecialchars($slide['smear_grade'] ?: 'Pending') ?></td>
                                        <td><span class="afya-status-chip"><?= htmlspecialchars(ucfirst($slide['status'])) ?></span></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5">
                                        <div class="afya-empty-state">
                                            <i class="fas fa-vial"></i>
                                            <strong>No specimens recorded</strong>
                                            <span>Add a specimen to continue the screening workflow.</span>
                                            <a href="../slides/add.php?patient_id=<?= (int) $patient_id ?>" class="btn btn-primary">Add Specimen</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <aside class="afya-profile-side">
            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Workflow Status</h2>
                        <p>Current readiness for screening.</p>
                    </div>
                </div>
                <div class="afya-check-list">
                    <div class="afya-check-item is-complete">
                        <i class="fas fa-check"></i>
                        <span>Age recorded for reporting context</span>
                    </div>
                    <div class="afya-check-item is-complete">
                        <i class="fas fa-check"></i>
                        <span>HIV status recorded</span>
                    </div>
                    <div class="afya-check-item <?= $slide_count > 0 ? 'is-complete' : 'is-warning' ?>">
                        <i class="fas <?= $slide_count > 0 ? 'fa-check' : 'fa-triangle-exclamation' ?>"></i>
                        <span><?= number_format($slide_count) ?> specimen<?= $slide_count === 1 ? '' : 's' ?> recorded</span>
                    </div>
                    <div class="afya-check-item <?= $ai_count > 0 ? 'is-complete' : 'is-muted' ?>">
                        <i class="fas <?= $ai_count > 0 ? 'fa-check' : 'fa-clock' ?>"></i>
                        <span><?= number_format($ai_count) ?> AI-assisted screening result<?= $ai_count === 1 ? '' : 's' ?></span>
                    </div>
                </div>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Facility Information</h2>
                    </div>
                </div>
                <div class="afya-detail-list">
                    <div><span>Hospital</span><strong><?= htmlspecialchars(patientDisplayValue($patient['hospital'])) ?></strong></div>
                    <div><span>Unit</span><strong><?= htmlspecialchars(patientDisplayValue($patient['unit'], 'Not specified')) ?></strong></div>
                    <div><span>Ward</span><strong><?= htmlspecialchars(patientDisplayValue($patient['ward'], 'Not specified')) ?></strong></div>
                    <div><span>IP Number</span><strong><?= htmlspecialchars(patientDisplayValue($patient['ip_number'], 'Not recorded')) ?></strong></div>
                    <div><span>OP Number</span><strong><?= htmlspecialchars(patientDisplayValue($patient['op_number'], 'Not recorded')) ?></strong></div>
                </div>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Record Details</h2>
                    </div>
                </div>
                <div class="afya-detail-list">
                    <div><span>Patient ID</span><strong><?= (int) $patient['patient_id'] ?></strong></div>
                    <div><span>Created</span><strong><?= date('Y-m-d H:i', strtotime($patient['created_at'])) ?></strong></div>
                    <div><span>Last Updated</span><strong><?= date('Y-m-d H:i', strtotime($patient['updated_at'])) ?></strong></div>
                </div>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Actions</h2>
                    </div>
                </div>
                <div class="afya-side-actions">
                    <a href="../slides/add.php?patient_id=<?= (int) $patient_id ?>" class="btn btn-primary">Add Specimen</a>
                    <a href="edit.php?id=<?= (int) $patient_id ?>" class="btn btn-outline-primary">Edit Patient</a>
                    <?php if (hasPermission('patients', 'delete')): ?>
                        <a href="delete.php?id=<?= (int) $patient_id ?>"
                           class="btn btn-outline-danger"
                           onclick="return confirm('Archive this patient and linked workflow records? The records will be preserved for audit history.')">
                            Archive Patient
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </aside>
    </section>
</div>

<?php require_once '../../includes/footer.php'; ?>
