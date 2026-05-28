<?php
/**
 * View Microscopy Image - AfyaScan AI
 */

$pageTitle = "View Microscopy Image";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';
require_once '../../includes/ai_analysis_helpers.php';

requireLogin();

$image_id = intval($_GET['id'] ?? 0);

if ($image_id <= 0) {
    $_SESSION['error_message'] = 'Invalid image ID.';
    header('Location: list.php');
    exit();
}

$query = "SELECT
            i.*,
            s.slide_code,
            s.lab_number,
            s.collection_date,
            s.staining_date,
            s.sample_type,
            s.staining_method,
            s.smear_grade,
            s.status as slide_status,
            p.patient_number,
            p.first_name,
            p.surname,
            p.age,
            p.gender,
            p.sex,
            u.username as uploaded_by_name
          FROM images i
          LEFT JOIN slides s ON i.slide_id = s.slide_id
          LEFT JOIN patients p ON s.patient_id = p.patient_id
          LEFT JOIN users u ON i.uploaded_by = u.user_id
          WHERE i.image_id = ? AND COALESCE(i.is_active, 1) = 1";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $image_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = 'Image not found.';
    header('Location: list.php');
    exit();
}

$image = $result->fetch_assoc();
$stmt->close();

$ai_result = null;
$ai_stmt = $conn->prepare("SELECT *
                           FROM ai_results
                           WHERE slide_id = ?
                           ORDER BY analysis_datetime DESC, result_id DESC
                           LIMIT 1");
if ($ai_stmt) {
    $ai_stmt->bind_param("i", $image['slide_id']);
    $ai_stmt->execute();
    $ai_result = $ai_stmt->get_result()->fetch_assoc();
    $ai_stmt->close();
}

function imageDisplayValue($value, string $fallback = 'Not recorded'): string {
    if ($value === null || $value === '' || $value === '-') {
        return $fallback;
    }

    return (string) $value;
}

function imageDisplayDate($value, string $format = 'M j, Y H:i', string $fallback = 'Not recorded'): string {
    if ($value === null || $value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
        return $fallback;
    }

    $timestamp = strtotime((string) $value);
    if ($timestamp === false || (int) date('Y', $timestamp) < 1900) {
        return $fallback;
    }

    return date($format, $timestamp);
}

function imageStatusLabel($status): string {
    $labels = [
        'uploaded' => 'Uploaded',
        'quality_checked' => 'Quality Checked',
        'ready_for_ai' => 'Ready for AI',
        'ai_analyzed' => 'AI Analyzed',
        'reviewed' => 'Reviewed',
    ];

    return $labels[$status] ?? ucwords(str_replace('_', ' ', (string) $status));
}

if (!function_exists('formatFileSize')) {
    function formatFileSize($bytes) {
        $bytes = (int) $bytes;
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        }
        return $bytes . ' bytes';
    }
}

$detectionsPayload = $ai_result ? parseAiDetectionsPayload($ai_result) : [];
$detectionConfidence = $ai_result ? summarizeAiDetectionConfidence($ai_result) : ['count' => 0, 'highest' => null, 'average' => null, 'range' => 'No detections'];
$aiReviewStatus = $ai_result ? normalizeAiReviewStatus($ai_result['review_status'] ?? 'Pending') : 'Pending';
$aiReviewDecision = $ai_result ? ($ai_result['review_decision'] ?? '') : '';
$correctedGrade = $ai_result ? ($ai_result['corrected_grade'] ?? '') : '';
$correctedBacilliCount = $ai_result ? ($ai_result['corrected_bacilli_count'] ?? '') : '';
$reviewNotes = $ai_result ? ($ai_result['review_notes'] ?? '') : '';
$patientName = trim(($image['first_name'] ?? '') . ' ' . ($image['surname'] ?? ''));
$sex = $image['sex'] ?: ($image['gender'] ?? '');

require_once '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">Microscopy image</div>
            <h1>Image #<?= (int) $image_id ?></h1>
            <p>
                Specimen <strong><?= htmlspecialchars(imageDisplayValue($image['slide_code'])) ?></strong>
                | Patient <strong><?= htmlspecialchars(imageDisplayValue($patientName)) ?></strong>
            </p>
        </div>
        <div class="afya-command-actions">
            <a href="list.php" class="btn btn-outline-primary"><i class="fas fa-arrow-left"></i> Image Registry</a>
            <?php if (hasPermission('ai_analysis', 'create')): ?>
            <a href="/AI_TB/modules/ai_analysis/run.php?image_id=<?= (int) $image['image_id'] ?>" class="btn btn-primary">
                <i class="fas fa-play"></i> Run Screening
            </a>
            <?php endif; ?>
        </div>
    </section>

    <section class="afya-kpi-grid afya-kpi-grid--four">
        <div class="afya-kpi">
            <span class="afya-kpi__icon"><i class="fas fa-image"></i></span>
            <span class="afya-kpi__label">Image Status</span>
            <strong><?= htmlspecialchars(imageStatusLabel($image['status'] ?: 'uploaded')) ?></strong>
            <small>Processing state</small>
        </div>
        <div class="afya-kpi">
            <span class="afya-kpi__icon afya-kpi__icon--green"><i class="fas fa-robot"></i></span>
            <span class="afya-kpi__label">AI Screening</span>
            <strong><?= $ai_result ? 'Available' : 'Pending' ?></strong>
            <small>Preliminary support</small>
        </div>
        <div class="afya-kpi">
            <span class="afya-kpi__icon afya-kpi__icon--amber"><i class="fas fa-microscope"></i></span>
            <span class="afya-kpi__label">Magnification</span>
            <strong><?= htmlspecialchars(imageDisplayValue($image['magnification'])) ?></strong>
            <small><?= $image['field_number'] ? 'Field ' . (int) $image['field_number'] : 'Field not recorded' ?></small>
        </div>
        <div class="afya-kpi">
            <span class="afya-kpi__icon"><i class="fas fa-ruler-combined"></i></span>
            <span class="afya-kpi__label">Dimensions</span>
            <strong><?= (int) $image['width_px'] ?> x <?= (int) $image['height_px'] ?></strong>
            <small><?= htmlspecialchars(strtoupper(imageDisplayValue($image['image_format'], ''))) ?></small>
        </div>
    </section>

    <section class="afya-profile-grid">
        <div class="afya-profile-main">
            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Original Image</h2>
                        <p>Uploaded microscopy field used for laboratory review and AI-assisted screening.</p>
                    </div>
                    <a href="/AI_TB/<?= htmlspecialchars($image['filepath']) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                        Full Size
                    </a>
                </div>
                <div class="afya-image-viewer">
                    <img src="/AI_TB/<?= htmlspecialchars($image['filepath']) ?>" alt="<?= htmlspecialchars($image['filename']) ?>">
                </div>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>AI-Assisted Screening</h2>
                        <p>Preliminary screening support generated from the linked specimen image workflow.</p>
                    </div>
                    <?php if (hasPermission('ai_analysis', 'create')): ?>
                    <a href="/AI_TB/modules/ai_analysis/run.php?image_id=<?= (int) $image['image_id'] ?>" class="btn btn-sm btn-outline-primary">Run Screening</a>
                    <?php endif; ?>
                </div>

                <?php if ($ai_result): ?>
                    <div class="afya-detail-grid">
                        <div>
                            <span>Screening Result</span>
                            <strong>
                                <?= $ai_result['prediction'] === 'positive'
                                    ? 'Suspected TB support'
                                    : htmlspecialchars(ucfirst($ai_result['prediction'])) ?>
                            </strong>
                        </div>
                        <div><span>Smear Grade</span><strong><?= htmlspecialchars(imageDisplayValue($ai_result['predicted_grade'], 'Not graded')) ?></strong></div>
                        <div><span>Total Bacilli</span><strong><?= number_format((int) ($ai_result['predicted_bacilli_count'] ?? 0)) ?></strong></div>
                        <div><span>Review Status</span><strong><?= htmlspecialchars($aiReviewStatus) ?></strong></div>
                        <div><span>Review Decision</span><strong><?= htmlspecialchars($aiReviewDecision ?: 'Not reviewed') ?></strong></div>
                        <div><span>Processing Time</span><strong><?= $ai_result['inference_time_ms'] ? number_format((int) $ai_result['inference_time_ms']) . ' ms' : 'Not recorded' ?></strong></div>
                    </div>

                    <?php if ($aiReviewDecision || $correctedGrade || $correctedBacilliCount !== '' || $reviewNotes): ?>
                    <div class="afya-note-block">
                        <strong>Laboratory Review</strong>
                        <?php if ($correctedGrade || $correctedBacilliCount !== ''): ?>
                            <p>
                                Corrected output:
                                <?= $correctedGrade ? 'Grade ' . htmlspecialchars($correctedGrade) : 'Grade not changed' ?>,
                                <?= $correctedBacilliCount !== '' ? number_format((int) $correctedBacilliCount) . ' bacilli' : 'count not changed' ?>.
                            </p>
                        <?php endif; ?>
                        <?php if ($reviewNotes): ?>
                            <p><?= nl2br(htmlspecialchars($reviewNotes)) ?></p>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <div class="afya-detail-grid">
                        <div><span>Non-overlap Count</span><strong><?= number_format((int) ($detectionsPayload['non_overlap_count'] ?? 0)) ?></strong></div>
                        <div><span>Overlap Count</span><strong><?= number_format((int) ($detectionsPayload['overlap_count'] ?? 0)) ?></strong></div>
                        <div><span>Highest Detection Confidence</span><strong><?= $detectionConfidence['highest'] !== null ? formatAiConfidencePercent($detectionConfidence['highest']) : 'No detections' ?></strong></div>
                        <div><span>Detection Confidence Range</span><strong><?= htmlspecialchars($detectionConfidence['range']) ?></strong></div>
                        <div><span>Model</span><strong><?= htmlspecialchars($ai_result['model_name'] . ' ' . $ai_result['model_version']) ?></strong></div>
                        <div><span>Analyzed</span><strong><?= imageDisplayDate($ai_result['analysis_datetime']) ?></strong></div>
                    </div>

                    <?php if (!empty($ai_result['processing_notes'])): ?>
                    <div class="afya-note-block">
                        <strong>Interpretation</strong>
                        <p><?= nl2br(htmlspecialchars($ai_result['processing_notes'])) ?></p>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($ai_result['annotated_image_path'])): ?>
                    <div class="afya-comparison-grid">
                        <div>
                            <span>Original image</span>
                            <img src="/AI_TB/<?= htmlspecialchars($image['filepath']) ?>" alt="Original microscopy image">
                        </div>
                        <div>
                            <span>Annotated image</span>
                            <img src="/AI_TB/<?= htmlspecialchars($ai_result['annotated_image_path']) ?>" alt="Annotated AI-assisted screening output">
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="afya-action-row">
                        <a href="/AI_TB/modules/reports/screening.php?result_id=<?= (int) $ai_result['result_id'] ?>&image_id=<?= (int) $image['image_id'] ?>" target="_blank" class="btn btn-sm btn-primary">Screening Report</a>
                        <?php if (!empty($ai_result['annotated_image_path'])): ?>
                        <a href="/AI_TB/<?= htmlspecialchars($ai_result['annotated_image_path']) ?>" target="_blank" class="btn btn-sm btn-outline-primary">Annotated Image</a>
                        <?php endif; ?>
                        <?php if (!empty($ai_result['json_report_path'])): ?>
                        <a href="/AI_TB/<?= htmlspecialchars($ai_result['json_report_path']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">JSON Report</a>
                        <?php endif; ?>
                    </div>

                    <?php if (hasPermission('ai_analysis', 'update') && !empty($ai_result['result_id'])): ?>
                    <form method="post" action="/AI_TB/modules/ai_analysis/review.php" class="afya-review-form afya-review-form--expanded">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                        <input type="hidden" name="result_id" value="<?= (int) $ai_result['result_id'] ?>">
                        <input type="hidden" name="return_to" value="/AI_TB/modules/images/view.php?id=<?= (int) $image['image_id'] ?>">
                        <div class="afya-review-form__header">
                            <strong>Laboratory Review</strong>
                            <span>Record whether the AI-assisted screening output is accepted, corrected, or rejected.</span>
                        </div>
                        <div class="form-group">
                            <label>Review Status</label>
                            <select name="review_status" id="reviewStatus" class="form-select">
                                <?php foreach (['Pending', 'Reviewed', 'Approved', 'Rejected'] as $statusOption): ?>
                                    <option value="<?= htmlspecialchars($statusOption) ?>" <?= $aiReviewStatus === $statusOption ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($statusOption) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Review Decision</label>
                            <select name="review_decision" id="reviewDecision" class="form-select">
                                <option value="">Select decision</option>
                                <?php foreach (['Accept AI Output', 'Correct AI Output', 'Reject AI Output'] as $decisionOption): ?>
                                    <option value="<?= htmlspecialchars($decisionOption) ?>" <?= $aiReviewDecision === $decisionOption ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($decisionOption) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Corrected Smear Grade</label>
                            <select name="corrected_grade" class="form-select">
                                <option value="">No correction</option>
                                <?php foreach (['negative', 'scanty', '1+', '2+', '3+'] as $gradeOption): ?>
                                    <option value="<?= htmlspecialchars($gradeOption) ?>" <?= $correctedGrade === $gradeOption ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($gradeOption) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Corrected Bacilli Count</label>
                            <input type="number" name="corrected_bacilli_count" class="form-control"
                                   min="0" value="<?= htmlspecialchars((string) $correctedBacilliCount) ?>"
                                   placeholder="No correction">
                        </div>
                        <div class="form-group afya-review-form__notes">
                            <label>Review Notes</label>
                            <textarea name="review_notes" class="form-control" rows="3"
                                      placeholder="Reason for correction/rejection, image quality observations, or reviewer comment"><?= htmlspecialchars($reviewNotes) ?></textarea>
                        </div>
                        <button type="submit" class="btn btn-outline-primary">Save Review</button>
                    </form>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="afya-empty-state">
                        <i class="fas fa-robot"></i>
                        <strong>No AI-assisted screening result yet</strong>
                        <span>Run screening when the microscopy image is ready for preliminary screening support.</span>
                        <?php if (hasPermission('ai_analysis', 'create')): ?>
                        <a href="/AI_TB/modules/ai_analysis/run.php?image_id=<?= (int) $image['image_id'] ?>" class="btn btn-primary">Run Screening</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <aside class="afya-profile-side">
            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div><h2>File Details</h2></div>
                </div>
                <div class="afya-detail-list">
                    <div><span>Filename</span><strong><?= htmlspecialchars($image['filename']) ?></strong></div>
                    <div><span>Format</span><strong><?= htmlspecialchars(strtoupper(imageDisplayValue($image['image_format'], 'N/A'))) ?></strong></div>
                    <div><span>Size</span><strong><?= formatFileSize($image['file_size_bytes']) ?></strong></div>
                    <div><span>Uploaded</span><strong><?= imageDisplayDate($image['uploaded_at']) ?></strong></div>
                    <div><span>Uploaded By</span><strong><?= htmlspecialchars(imageDisplayValue($image['uploaded_by_name'])) ?></strong></div>
                </div>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div><h2>Specimen</h2></div>
                </div>
                <div class="afya-detail-list">
                    <div><span>Specimen Code</span><strong><a href="../slides/view.php?id=<?= (int) $image['slide_id'] ?>"><?= htmlspecialchars(imageDisplayValue($image['slide_code'])) ?></a></strong></div>
                    <div><span>Lab Number</span><strong><?= htmlspecialchars(imageDisplayValue($image['lab_number'])) ?></strong></div>
                    <div><span>Sample Type</span><strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', imageDisplayValue($image['sample_type'], '')))) ?></strong></div>
                    <div><span>Staining Method</span><strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', imageDisplayValue($image['staining_method'], '')))) ?></strong></div>
                    <div><span>Collection</span><strong><?= imageDisplayDate($image['collection_date'], 'M j, Y') ?></strong></div>
                    <div><span>Status</span><strong><?= htmlspecialchars(ucfirst(imageDisplayValue($image['slide_status'], 'Pending'))) ?></strong></div>
                </div>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div><h2>Patient</h2></div>
                </div>
                <div class="afya-detail-list">
                    <div><span>Patient Number</span><strong><?= htmlspecialchars(imageDisplayValue($image['patient_number'])) ?></strong></div>
                    <div><span>Name</span><strong><?= htmlspecialchars(imageDisplayValue($patientName)) ?></strong></div>
                    <div><span>Age / Sex</span><strong><?= htmlspecialchars(imageDisplayValue($image['age'])) ?> years / <?= htmlspecialchars(ucfirst(imageDisplayValue($sex))) ?></strong></div>
                </div>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div><h2>Actions</h2></div>
                </div>
                <div class="afya-side-actions">
                    <a href="/AI_TB/<?= htmlspecialchars($image['filepath']) ?>" download class="btn btn-outline-primary">Download Image</a>
                    <?php if (hasPermission('images', 'delete')): ?>
                    <a href="delete.php?id=<?= (int) $image_id ?>" class="btn btn-outline-danger" onclick="return confirm('Delete this image?')">Delete Image</a>
                    <?php endif; ?>
                </div>
            </div>
        </aside>
    </section>
</div>

<?php require_once '../../includes/footer.php'; ?>
