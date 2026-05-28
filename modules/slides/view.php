<?php
/**
 * View Specimen Details - AfyaScan AI
 */

$pageTitle = "View Specimen Details";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';
require_once '../../includes/ai_analysis_helpers.php';

requireLogin();

$slide_id = intval(get('id'));

if (empty($slide_id)) {
    redirect('list.php');
}

$sql = "SELECT
            s.*,
            p.patient_number,
            p.first_name,
            p.surname,
            p.date_of_birth,
            p.age,
            p.gender,
            p.sex,
            p.hiv_status,
            p.diabetes,
            p.smoking_status,
            p.previous_tb,
            p.contact_number,
            p.district,
            p.village,
            p.hospital,
            p.unit,
            p.ward,
            CONCAT(p.first_name, ' ', p.surname) as patient_name,
            creator.username as created_by_name
        FROM slides s
        LEFT JOIN patients p ON s.patient_id = p.patient_id
        LEFT JOIN users creator ON s.created_by = creator.user_id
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

$images_sql = "SELECT * FROM images WHERE slide_id = ? ORDER BY field_number, uploaded_at";
$images_stmt = $conn->prepare($images_sql);
$images_stmt->bind_param("i", $slide_id);
$images_stmt->execute();
$images = $images_stmt->get_result();
$image_count = $images ? $images->num_rows : 0;

$first_image_id = null;
$firstImageStmt = $conn->prepare("SELECT image_id FROM images WHERE slide_id = ? ORDER BY field_number, uploaded_at LIMIT 1");
if ($firstImageStmt) {
    $firstImageStmt->bind_param("i", $slide_id);
    $firstImageStmt->execute();
    $firstImageResult = $firstImageStmt->get_result();
    $firstImageRow = $firstImageResult ? $firstImageResult->fetch_assoc() : null;
    $first_image_id = $firstImageRow['image_id'] ?? null;
    $firstImageStmt->close();
}

$readings_sql = "SELECT
                    mr.*,
                    u.username as microscopist_name
                FROM microscopy_results mr
                LEFT JOIN users u ON mr.microscopist_id = u.user_id
                WHERE mr.slide_id = ?
                ORDER BY mr.reviewed_at DESC";
$readings_stmt = $conn->prepare($readings_sql);
$readings_stmt->bind_param("i", $slide_id);
$readings_stmt->execute();
$readings = $readings_stmt->get_result();
$reading_count = $readings ? $readings->num_rows : 0;

$ai_sql = "SELECT
                ar.*,
                u.username as analyzed_by_name
            FROM ai_results ar
            LEFT JOIN users u ON ar.analyzed_by = u.user_id
            WHERE ar.slide_id = ?
            ORDER BY ar.analysis_datetime DESC";
$ai_stmt = $conn->prepare($ai_sql);
$ai_stmt->bind_param("i", $slide_id);
$ai_stmt->execute();
$ai_results = $ai_stmt->get_result();
$ai_count = $ai_results ? $ai_results->num_rows : 0;

$adjudication_sql = "SELECT
                        a.*,
                        u.username as expert_name
                    FROM adjudication_results a
                    LEFT JOIN users u ON a.expert_id = u.user_id
                    WHERE a.slide_id = ?
                    ORDER BY a.adjudicated_at DESC
                    LIMIT 1";
$adj_stmt = $conn->prepare($adjudication_sql);
$adj_stmt->bind_param("i", $slide_id);
$adj_stmt->execute();
$adjudication = $adj_stmt->get_result()->fetch_assoc();

function specimenDisplayValue($value, string $fallback = 'Not recorded'): string {
    if ($value === null || $value === '' || $value === '-') {
        return $fallback;
    }
    return (string) $value;
}

function specimenDisplayDate($value, string $format = 'Y-m-d', string $fallback = 'Not recorded'): string {
    if ($value === null || $value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
        return $fallback;
    }

    $timestamp = strtotime((string) $value);
    if ($timestamp === false || (int) date('Y', $timestamp) < 1900) {
        return $fallback;
    }

    return date($format, $timestamp);
}

include '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">Specimen profile</div>
            <h1><?= htmlspecialchars($slide['slide_code']) ?></h1>
            <p>
                Lab number <strong><?= htmlspecialchars(specimenDisplayValue($slide['lab_number'])) ?></strong>
                | Patient <strong><?= htmlspecialchars(specimenDisplayValue($slide['patient_name'])) ?></strong>
            </p>
        </div>
        <div class="afya-command-actions">
            <a href="list.php" class="btn btn-outline-primary"><i class="fas fa-arrow-left"></i> Back</a>
            <?php if (hasPermission('images', 'create')): ?>
            <a href="../images/upload.php?slide_id=<?= (int) $slide_id ?>" class="btn btn-primary"><i class="fas fa-upload"></i> Upload Images</a>
            <?php endif; ?>
            <?php if (hasPermission('slides', 'update')): ?>
            <a href="edit.php?id=<?= (int) $slide_id ?>" class="btn btn-outline-primary"><i class="fas fa-pen"></i> Edit</a>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($slide['status'] == 'excluded'): ?>
        <div class="alert alert-warning">
            <strong>Excluded from Screening Workflow:</strong>
            <?= htmlspecialchars($slide['exclusion_reason'] ?? 'No reason provided') ?>
        </div>
    <?php endif; ?>

    <section class="afya-kpi-grid afya-kpi-grid--four">
        <div class="afya-kpi">
            <span class="afya-kpi__icon"><i class="fas fa-vial"></i></span>
            <span class="afya-kpi__label">Status</span>
            <strong><?= htmlspecialchars(ucfirst($slide['status'] ?: 'Pending')) ?></strong>
            <small>Workflow state</small>
        </div>
        <div class="afya-kpi">
            <span class="afya-kpi__icon"><i class="fas fa-images"></i></span>
            <span class="afya-kpi__label">Images</span>
            <strong><?= number_format($image_count) ?></strong>
            <small>Microscopy fields</small>
        </div>
        <div class="afya-kpi">
            <span class="afya-kpi__icon afya-kpi__icon--green"><i class="fas fa-robot"></i></span>
            <span class="afya-kpi__label">AI Results</span>
            <strong><?= number_format($ai_count) ?></strong>
            <small>Screening outputs</small>
        </div>
        <div class="afya-kpi">
            <span class="afya-kpi__icon afya-kpi__icon--amber"><i class="fas fa-microscope"></i></span>
            <span class="afya-kpi__label">Microscopy</span>
            <strong><?= number_format($reading_count) ?></strong>
            <small>Manual readings</small>
        </div>
    </section>

    <section class="afya-profile-grid">
        <div class="afya-profile-main">
            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Specimen Information</h2>
                        <p>Collection, sample, staining, and quality context.</p>
                    </div>
                </div>
                <div class="afya-detail-grid">
                    <div><span>Specimen Code</span><strong><?= htmlspecialchars($slide['slide_code']) ?></strong></div>
                    <div><span>Lab Number</span><strong><?= htmlspecialchars(specimenDisplayValue($slide['lab_number'])) ?></strong></div>
                    <div><span>Collection Date</span><strong><?= specimenDisplayDate($slide['collection_date']) ?></strong></div>
                    <div><span>Staining Date</span><strong><?= specimenDisplayDate($slide['staining_date']) ?></strong></div>
                    <div><span>Sample Type</span><strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', $slide['sample_type']))) ?></strong></div>
                    <div><span>Sample Quality</span><strong><?= htmlspecialchars(ucfirst(specimenDisplayValue($slide['sample_quality']))) ?></strong></div>
                    <div><span>Staining Method</span><strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', $slide['staining_method']))) ?></strong></div>
                    <div><span>Staining Quality</span><strong><?= htmlspecialchars(ucfirst(specimenDisplayValue($slide['staining_quality']))) ?></strong></div>
                    <div><span>Smear Grade</span><strong><?= htmlspecialchars(specimenDisplayValue($slide['smear_grade'], 'Not graded')) ?></strong></div>
                    <div><span>Bacilli Count</span><strong><?= htmlspecialchars(specimenDisplayValue($slide['bacilli_count'], 'Not recorded')) ?></strong></div>
                </div>
                <?php if (!empty($slide['technician_notes']) || !empty($slide['notes'])): ?>
                <div class="afya-note-block">
                    <?php if (!empty($slide['technician_notes'])): ?>
                        <strong>Technician Notes</strong>
                        <p><?= nl2br(htmlspecialchars($slide['technician_notes'])) ?></p>
                    <?php endif; ?>
                    <?php if (!empty($slide['notes'])): ?>
                        <strong>Additional Notes</strong>
                        <p><?= nl2br(htmlspecialchars($slide['notes'])) ?></p>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Microscopy Images</h2>
                        <p>Uploaded image fields for this specimen.</p>
                    </div>
                    <?php if (hasPermission('images', 'create')): ?>
                    <a href="../images/upload.php?slide_id=<?= (int) $slide_id ?>" class="btn btn-sm btn-outline-primary">Upload</a>
                    <?php endif; ?>
                </div>
                <?php if ($images && $images->num_rows > 0): ?>
                    <div class="afya-image-strip">
                        <?php while ($image = $images->fetch_assoc()): ?>
                            <a href="../images/view.php?id=<?= (int) $image['image_id'] ?>" class="afya-specimen-image">
                                <?php $imgPath = $image['thumbnail_path'] ?: $image['filepath']; ?>
                                <?php if ($imgPath): ?>
                                    <img src="/AI_TB/<?= htmlspecialchars($imgPath) ?>" alt="Field <?= htmlspecialchars($image['field_number'] ?? 'N/A') ?>">
                                <?php else: ?>
                                    <span><i class="fas fa-image"></i></span>
                                <?php endif; ?>
                                <small>Field <?= htmlspecialchars($image['field_number'] ?? 'N/A') ?></small>
                            </a>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <div class="afya-empty-state">
                        <i class="fas fa-images"></i>
                        <strong>No images uploaded</strong>
                        <span>Upload microscopy images before running AI-assisted screening.</span>
                        <?php if (hasPermission('images', 'create')): ?>
                            <a href="../images/upload.php?slide_id=<?= (int) $slide_id ?>" class="btn btn-primary">Upload Images</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>AI-Assisted Screening</h2>
                        <p>Preliminary AI-assisted screening outputs for laboratory review.</p>
                    </div>
                    <?php if (hasPermission('ai_analysis', 'create') && $first_image_id): ?>
                    <a href="../ai_analysis/run.php?image_id=<?= (int) $first_image_id ?>" class="btn btn-sm btn-outline-primary">Run Screening</a>
                    <?php endif; ?>
                </div>
                <div class="table-responsive">
                    <table class="table afya-table align-middle">
                        <thead>
                            <tr>
                                <th>Model</th>
                                <th>Screening Result</th>
                                <th>Grade</th>
                                <th>Detection Confidence</th>
                                <th>Review</th>
                                <th>Decision</th>
                                <th>Date</th>
                                <th>Report</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($ai_results && $ai_results->num_rows > 0): ?>
                                <?php while ($ai = $ai_results->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($ai['model_name']) ?> <span class="text-muted"><?= htmlspecialchars($ai['model_version']) ?></span></td>
                                    <td>
                                        <span class="afya-pill afya-pill--<?= htmlspecialchars($ai['prediction']) ?>">
                                            <?= $ai['prediction'] === 'positive' ? 'Suspected TB support' : ucfirst($ai['prediction']) ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($ai['predicted_grade'] ?: 'N/A') ?></td>
                                    <?php $slideDetectionConfidence = summarizeAiDetectionConfidence($ai); ?>
                                    <td>
                                        <?= $slideDetectionConfidence['highest'] !== null ? formatAiConfidencePercent($slideDetectionConfidence['highest']) : 'No detections' ?>
                                        <div class="afya-mini-stack"><span><?= htmlspecialchars($slideDetectionConfidence['range']) ?></span></div>
                                    </td>
                                    <td><?= htmlspecialchars($ai['review_status'] ?? 'Pending') ?></td>
                                    <td>
                                        <?= htmlspecialchars($ai['review_decision'] ?? 'Not reviewed') ?>
                                        <?php if (!empty($ai['corrected_grade']) || $ai['corrected_bacilli_count'] !== null): ?>
                                            <div class="afya-mini-stack">
                                                <span>Corrected: <?= htmlspecialchars($ai['corrected_grade'] ?: 'grade unchanged') ?>, <?= $ai['corrected_bacilli_count'] !== null ? number_format((int) $ai['corrected_bacilli_count']) . ' bacilli' : 'count unchanged' ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= specimenDisplayDate($ai['analysis_datetime'], 'M j, Y H:i') ?></td>
                                    <td>
                                        <a href="/AI_TB/modules/reports/screening.php?result_id=<?= (int) $ai['result_id'] ?>" class="btn btn-sm btn-outline-primary">Report</a>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">
                                        No AI-assisted screening result has been saved for this specimen.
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
                        <h2>Patient</h2>
                    </div>
                </div>
                <div class="afya-detail-list">
                    <div><span>Name</span><strong><a href="../patients/view.php?id=<?= (int) $slide['patient_id'] ?>"><?= htmlspecialchars(specimenDisplayValue($slide['patient_name'])) ?></a></strong></div>
                    <div><span>Patient Number</span><strong><?= htmlspecialchars(specimenDisplayValue($slide['patient_number'])) ?></strong></div>
                    <div><span>Age / Sex</span><strong><?= htmlspecialchars(specimenDisplayValue($slide['age'])) ?> years / <?= htmlspecialchars(ucfirst($slide['sex'] ?? $slide['gender'] ?? 'Not recorded')) ?></strong></div>
                    <div><span>HIV Status</span><strong><?= htmlspecialchars(ucfirst(specimenDisplayValue($slide['hiv_status']))) ?></strong></div>
                    <div><span>District</span><strong><?= htmlspecialchars(specimenDisplayValue($slide['district'])) ?></strong></div>
                    <div><span>Facility</span><strong><?= htmlspecialchars(specimenDisplayValue($slide['hospital'])) ?></strong></div>
                </div>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Workflow Status</h2>
                    </div>
                </div>
                <div class="afya-check-list">
                    <div class="afya-check-item is-complete">
                        <i class="fas fa-check"></i>
                        <span>Specimen registered</span>
                    </div>
                    <div class="afya-check-item <?= $image_count > 0 ? 'is-complete' : 'is-warning' ?>">
                        <i class="fas <?= $image_count > 0 ? 'fa-check' : 'fa-triangle-exclamation' ?>"></i>
                        <span><?= number_format($image_count) ?> image<?= $image_count === 1 ? '' : 's' ?> uploaded</span>
                    </div>
                    <div class="afya-check-item <?= $ai_count > 0 ? 'is-complete' : 'is-muted' ?>">
                        <i class="fas <?= $ai_count > 0 ? 'fa-check' : 'fa-clock' ?>"></i>
                        <span><?= number_format($ai_count) ?> AI-assisted result<?= $ai_count === 1 ? '' : 's' ?></span>
                    </div>
                    <div class="afya-check-item <?= in_array($slide['status'], ['reviewed', 'adjudicated'], true) ? 'is-complete' : 'is-muted' ?>">
                        <i class="fas <?= in_array($slide['status'], ['reviewed', 'adjudicated'], true) ? 'fa-check' : 'fa-clock' ?>"></i>
                        <span>Review status: <?= htmlspecialchars(ucfirst($slide['status'])) ?></span>
                    </div>
                </div>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Microscopy Results</h2>
                    </div>
                </div>
                <div class="afya-detail-list">
                    <?php if ($readings && $readings->num_rows > 0): ?>
                        <?php while ($reading = $readings->fetch_assoc()): ?>
                            <div>
                                <span><?= specimenDisplayDate($reading['reviewed_at'], 'M j, Y') ?></span>
                                <strong><?= htmlspecialchars(ucfirst($reading['result'])) ?> | <?= htmlspecialchars($reading['smear_grade'] ?? 'N/A') ?></strong>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div><span>Status</span><strong>No microscopy results recorded</strong></div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($adjudication): ?>
            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Expert Adjudication</h2>
                    </div>
                </div>
                <div class="afya-detail-list">
                    <div><span>Final Result</span><strong><?= htmlspecialchars(ucfirst($adjudication['final_result'])) ?></strong></div>
                    <div><span>Final Grade</span><strong><?= htmlspecialchars($adjudication['final_grade'] ?? 'N/A') ?></strong></div>
                    <div><span>Expert</span><strong><?= htmlspecialchars($adjudication['expert_name'] ?? 'Unknown') ?></strong></div>
                    <div><span>Date</span><strong><?= specimenDisplayDate($adjudication['adjudicated_at'], 'M j, Y H:i') ?></strong></div>
                </div>
            </div>
            <?php endif; ?>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Record Details</h2>
                    </div>
                </div>
                <div class="afya-detail-list">
                    <div><span>Created</span><strong><?= specimenDisplayDate($slide['created_at'], 'Y-m-d H:i') ?></strong></div>
                    <div><span>Created By</span><strong><?= htmlspecialchars($slide['created_by_name'] ?: 'Not recorded') ?></strong></div>
                    <div><span>Last Updated</span><strong><?= specimenDisplayDate($slide['updated_at'], 'Y-m-d H:i') ?></strong></div>
                </div>
            </div>
        </aside>
    </section>
</div>

<?php include '../../includes/footer.php'; ?>
