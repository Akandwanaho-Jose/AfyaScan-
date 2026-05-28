<?php
/**
 * Screening Report - AfyaScan AI
 */

$pageTitle = "Screening Report";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';
require_once '../../includes/ai_analysis_helpers.php';

requireLogin();
requirePermission('reports', 'read');

$resultId = (int) ($_GET['result_id'] ?? 0);
$imageId = (int) ($_GET['image_id'] ?? 0);

$whereSql = '';
$params = [];
$types = '';

if ($resultId > 0 && $imageId > 0) {
    $whereSql = 'ar.result_id = ? AND i.image_id = ?';
    $params = [$resultId, $imageId];
    $types = 'ii';
} elseif ($resultId > 0) {
    $whereSql = 'ar.result_id = ?';
    $params = [$resultId];
    $types = 'i';
} elseif ($imageId > 0) {
    $whereSql = 'i.image_id = ?';
    $params = [$imageId];
    $types = 'i';
} else {
    $_SESSION['error'] = 'Select a valid screening result before opening a report.';
    header('Location: /AI_TB/modules/ai_analysis/list.php');
    exit;
}

$sql = "
    SELECT
        ar.*,
        i.image_id,
        i.filename,
        i.filepath,
        i.thumbnail_path,
        i.magnification,
        i.field_number,
        i.uploaded_at,
        s.slide_id,
        s.slide_code,
        s.lab_number,
        s.collection_date,
        s.staining_date,
        s.sample_type,
        s.sample_quality,
        s.staining_method,
        s.staining_quality,
        s.status AS slide_status,
        p.patient_id,
        p.patient_number,
        p.first_name,
        p.surname,
        p.age,
        p.sex,
        p.gender,
        p.hiv_status,
        p.district,
        p.hospital,
        p.unit,
        p.ward,
        reviewer.username AS reviewer_username
    FROM ai_results ar
    JOIN slides s ON ar.slide_id = s.slide_id
    LEFT JOIN images i ON i.slide_id = s.slide_id
    LEFT JOIN patients p ON s.patient_id = p.patient_id
    LEFT JOIN users reviewer ON ar.reviewed_by = reviewer.user_id
    WHERE {$whereSql}
    ORDER BY i.uploaded_at DESC, i.image_id DESC
    LIMIT 1
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    $_SESSION['error'] = 'Screening report could not be prepared.';
    header('Location: /AI_TB/modules/ai_analysis/list.php');
    exit;
}

$stmt->bind_param($types, ...$params);
$stmt->execute();
$report = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$report) {
    $_SESSION['error'] = 'Screening result not found.';
    header('Location: /AI_TB/modules/ai_analysis/list.php');
    exit;
}

$detectionsPayload = parseAiDetectionsPayload($report);
$detectionConfidence = summarizeAiDetectionConfidence($report);
$reviewStatus = normalizeAiReviewStatus($report['review_status'] ?? 'Pending');
$patientName = trim(($report['first_name'] ?? '') . ' ' . ($report['surname'] ?? ''));
$sex = $report['sex'] ?: ($report['gender'] ?? '');

function reportValue($value, string $fallback = 'Not recorded'): string {
    if ($value === null || $value === '' || $value === '-') {
        return $fallback;
    }
    return (string) $value;
}

function reportDate($value, string $format = 'M j, Y H:i'): string {
    if ($value === null || $value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
        return 'Not recorded';
    }
    $timestamp = strtotime((string) $value);
    if ($timestamp === false || (int) date('Y', $timestamp) < 1900) {
        return 'Not recorded';
    }
    return date($format, $timestamp);
}

function reportPredictionLabel($prediction): string {
    if ($prediction === 'positive') {
        return 'Suspected TB support';
    }
    return ucfirst((string) $prediction);
}

include '../../includes/header.php';
?>

<div class="afya-registry afya-report">
    <section class="afya-command-header afya-print-hide">
        <div>
            <div class="afya-eyebrow">Screening report</div>
            <h1>AI-Assisted Screening Report</h1>
            <p>Consolidated patient, specimen, image, AI-assisted screening, and laboratory review summary.</p>
        </div>
        <div class="afya-command-actions">
            <a href="/AI_TB/modules/images/view.php?id=<?= (int) $report['image_id'] ?>" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left"></i> Back to Result
            </a>
            <button type="button" class="btn btn-primary" onclick="window.print()">
                <i class="fas fa-print"></i> Print
            </button>
        </div>
    </section>

    <section class="afya-report-sheet">
        <header class="afya-report-header">
            <div>
                <span>AfyaScan AI</span>
                <h2>AI-Assisted Screening Report</h2>
                <p>Preliminary screening support for laboratory review and facility reporting.</p>
            </div>
            <div>
                <strong>Report Date</strong>
                <span><?= date('M j, Y H:i') ?></span>
            </div>
        </header>

        <div class="afya-report-alert">
            This report provides AI-assisted preliminary screening support. It is not a clinical diagnosis and must be interpreted by qualified health personnel.
        </div>

        <section class="afya-report-section">
            <h3>Screening Summary</h3>
            <div class="afya-report-grid">
                <div><span>Screening Result</span><strong><?= htmlspecialchars(reportPredictionLabel($report['prediction'])) ?></strong></div>
                <div><span>AI Smear Grade</span><strong><?= htmlspecialchars(reportValue($report['predicted_grade'], 'Not graded')) ?></strong></div>
                <div><span>Total Bacilli</span><strong><?= number_format((int) ($report['predicted_bacilli_count'] ?? 0)) ?></strong></div>
                <div><span>Highest Detection Confidence</span><strong><?= $detectionConfidence['highest'] !== null ? formatAiConfidencePercent($detectionConfidence['highest']) : 'No detections' ?></strong></div>
                <div><span>Detection Confidence Range</span><strong><?= htmlspecialchars($detectionConfidence['range']) ?></strong></div>
                <div><span>Non-overlap Count</span><strong><?= number_format((int) ($detectionsPayload['non_overlap_count'] ?? 0)) ?></strong></div>
                <div><span>Overlap Count</span><strong><?= number_format((int) ($detectionsPayload['overlap_count'] ?? 0)) ?></strong></div>
            </div>
        </section>

        <section class="afya-report-section">
            <h3>Laboratory Review</h3>
            <div class="afya-report-grid">
                <div><span>Review Status</span><strong><?= htmlspecialchars($reviewStatus) ?></strong></div>
                <div><span>Review Decision</span><strong><?= htmlspecialchars(reportValue($report['review_decision'], 'Not reviewed')) ?></strong></div>
                <div><span>Corrected Grade</span><strong><?= htmlspecialchars(reportValue($report['corrected_grade'], 'No correction')) ?></strong></div>
                <div><span>Corrected Bacilli Count</span><strong><?= $report['corrected_bacilli_count'] !== null ? number_format((int) $report['corrected_bacilli_count']) : 'No correction' ?></strong></div>
                <div><span>Reviewed By</span><strong><?= htmlspecialchars(reportValue($report['reviewer_username'])) ?></strong></div>
                <div><span>Reviewed At</span><strong><?= reportDate($report['reviewed_at']) ?></strong></div>
            </div>
            <?php if (!empty($report['review_notes'])): ?>
                <p class="afya-report-note"><?= nl2br(htmlspecialchars($report['review_notes'])) ?></p>
            <?php endif; ?>
        </section>

        <section class="afya-report-section">
            <h3>Patient and Specimen</h3>
            <div class="afya-report-grid">
                <div><span>Patient Number</span><strong><?= htmlspecialchars(reportValue($report['patient_number'])) ?></strong></div>
                <div><span>Age / Sex</span><strong><?= htmlspecialchars(reportValue($report['age'])) ?> years / <?= htmlspecialchars(ucfirst(reportValue($sex))) ?></strong></div>
                <div><span>HIV Status</span><strong><?= htmlspecialchars(ucfirst(reportValue($report['hiv_status']))) ?></strong></div>
                <div><span>Facility</span><strong><?= htmlspecialchars(reportValue($report['hospital'])) ?></strong></div>
                <div><span>District</span><strong><?= htmlspecialchars(reportValue($report['district'])) ?></strong></div>
                <div><span>Specimen Code</span><strong><?= htmlspecialchars(reportValue($report['slide_code'])) ?></strong></div>
                <div><span>Lab Number</span><strong><?= htmlspecialchars(reportValue($report['lab_number'])) ?></strong></div>
                <div><span>Sample Type</span><strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', reportValue($report['sample_type'], '')))) ?></strong></div>
                <div><span>Collection Date</span><strong><?= reportDate($report['collection_date'], 'M j, Y') ?></strong></div>
            </div>
        </section>

        <section class="afya-report-section">
            <h3>Image Evidence</h3>
            <div class="afya-report-images">
                <div>
                    <span>Original Image</span>
                    <img src="/AI_TB/<?= htmlspecialchars($report['filepath']) ?>" alt="Original microscopy image">
                </div>
                <?php if (!empty($report['annotated_image_path'])): ?>
                <div>
                    <span>Annotated Image</span>
                    <img src="/AI_TB/<?= htmlspecialchars($report['annotated_image_path']) ?>" alt="Annotated screening output">
                </div>
                <?php endif; ?>
            </div>
            <div class="afya-report-grid">
                <div><span>Magnification</span><strong><?= htmlspecialchars(reportValue($report['magnification'])) ?></strong></div>
                <div><span>Field Number</span><strong><?= htmlspecialchars(reportValue($report['field_number'])) ?></strong></div>
                <div><span>Analyzed At</span><strong><?= reportDate($report['analysis_datetime']) ?></strong></div>
                <div><span>Model</span><strong><?= htmlspecialchars(reportValue($report['model_name']) . ' ' . reportValue($report['model_version'], '')) ?></strong></div>
                <div><span>Processing Time</span><strong><?= $report['inference_time_ms'] ? number_format((int) $report['inference_time_ms']) . ' ms' : 'Not recorded' ?></strong></div>
            </div>
        </section>

        <?php if (!empty($report['processing_notes'])): ?>
        <section class="afya-report-section">
            <h3>Interpretation</h3>
            <p class="afya-report-note"><?= nl2br(htmlspecialchars($report['processing_notes'])) ?></p>
        </section>
        <?php endif; ?>
    </section>
</div>

<?php include '../../includes/footer.php'; ?>
