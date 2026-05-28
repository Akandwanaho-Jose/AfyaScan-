<?php
/**
 * AI Screening Workspace - AfyaScan AI
 */

$pageTitle = "AI Screening";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';
require_once '../../includes/ai_analysis_helpers.php';

requireLogin();
requirePermission('ai_analysis', 'read');

$schemaStatus = ensureAfyaScanAiSchema($conn);
$results = fetchRecentAiResults($conn, 30);

function aiScalar(mysqli $conn, string $sql): int {
    $result = $conn->query($sql);
    if (!$result) {
        return 0;
    }
    $row = $result->fetch_assoc();
    return (int) ($row['cnt'] ?? 0);
}

$stats = [
    'screenings' => aiScalar($conn, "SELECT COUNT(*) AS cnt FROM ai_results WHERE inference_failed = 0"),
    'pending_review' => aiScalar($conn, "SELECT COUNT(*) AS cnt FROM ai_results WHERE COALESCE(review_status, 'Pending') IN ('', 'Pending', 'pending')"),
    'suspected_support' => aiScalar($conn, "SELECT COUNT(*) AS cnt FROM ai_results WHERE inference_failed = 0 AND prediction = 'positive'"),
    'ready_images' => aiScalar($conn, "SELECT COUNT(*) AS cnt FROM images WHERE status IN ('uploaded', 'quality_checked', 'ready_for_ai')"),
];

$readyImages = $conn->query("
    SELECT
        i.image_id,
        i.field_number,
        i.filename,
        i.status,
        i.uploaded_at,
        s.slide_code,
        s.lab_number,
        p.patient_number,
        CONCAT(COALESCE(p.first_name, ''), ' ', COALESCE(p.surname, '')) AS patient_name
    FROM images i
    JOIN slides s ON i.slide_id = s.slide_id
    LEFT JOIN patients p ON s.patient_id = p.patient_id
    WHERE i.status IN ('uploaded', 'quality_checked', 'ready_for_ai')
    ORDER BY i.uploaded_at DESC, i.image_id DESC
    LIMIT 10
");

$pendingReviews = $conn->query("
    SELECT
        ar.result_id,
        ar.slide_id,
        ar.prediction,
        ar.confidence_score,
        ar.predicted_grade,
        ar.predicted_bacilli_count,
        ar.detections_json,
        ar.analysis_datetime,
        s.slide_code,
        s.lab_number,
        (
            SELECT i.image_id
            FROM images i
            WHERE i.slide_id = ar.slide_id
            ORDER BY i.uploaded_at DESC, i.image_id DESC
            LIMIT 1
        ) AS image_id
    FROM ai_results ar
    JOIN slides s ON ar.slide_id = s.slide_id
    WHERE COALESCE(ar.review_status, 'Pending') IN ('', 'Pending', 'pending')
    ORDER BY ar.analysis_datetime DESC, ar.result_id DESC
    LIMIT 10
");

function aiWorkspaceDate($value, string $format = 'M j, Y H:i'): string {
    if ($value === null || $value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
        return 'Not recorded';
    }

    $timestamp = strtotime((string) $value);
    if ($timestamp === false || (int) date('Y', $timestamp) < 1900) {
        return 'Not recorded';
    }

    return date($format, $timestamp);
}

function aiPredictionLabel($prediction): string {
    if ($prediction === 'positive') {
        return 'Suspected TB support';
    }
    return ucfirst((string) $prediction);
}

require_once '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">AI-assisted screening</div>
            <h1>AI Screening Workspace</h1>
            <p>Run preliminary microscopy image screening, monitor saved results, and complete laboratory review.</p>
        </div>
        <div class="afya-command-actions">
            <a href="/AI_TB/modules/images/list.php" class="btn btn-outline-primary">
                <i class="fas fa-images"></i> Browse Images
            </a>
        </div>
    </section>

    <?php if (!$schemaStatus['success']): ?>
        <div class="alert alert-warning"><?= htmlspecialchars($schemaStatus['message']) ?></div>
    <?php endif; ?>

    <section class="afya-kpi-grid afya-kpi-grid--four">
        <div class="afya-kpi">
            <span class="afya-kpi__icon"><i class="fas fa-robot"></i></span>
            <span class="afya-kpi__label">Screenings</span>
            <strong><?= number_format($stats['screenings']) ?></strong>
            <small>Saved AI-assisted outputs</small>
        </div>
        <div class="afya-kpi">
            <span class="afya-kpi__icon afya-kpi__icon--amber"><i class="fas fa-clipboard-check"></i></span>
            <span class="afya-kpi__label">Pending Review</span>
            <strong><?= number_format($stats['pending_review']) ?></strong>
            <small>Awaiting lab review</small>
        </div>
        <div class="afya-kpi">
            <span class="afya-kpi__icon afya-kpi__icon--red"><i class="fas fa-triangle-exclamation"></i></span>
            <span class="afya-kpi__label">Suspected Support</span>
            <strong><?= number_format($stats['suspected_support']) ?></strong>
            <small>Preliminary positive support</small>
        </div>
        <div class="afya-kpi">
            <span class="afya-kpi__icon afya-kpi__icon--green"><i class="fas fa-image"></i></span>
            <span class="afya-kpi__label">Images Ready</span>
            <strong><?= number_format($stats['ready_images']) ?></strong>
            <small>Available for screening</small>
        </div>
    </section>

    <section class="afya-work-grid">
        <div class="afya-panel afya-panel--wide">
            <div class="afya-panel__header">
                <div>
                    <h2>Pending Laboratory Review</h2>
                    <p>AI-assisted screening outputs that need reviewer confirmation.</p>
                </div>
            </div>
            <?php if ($pendingReviews && $pendingReviews->num_rows > 0): ?>
            <div class="table-responsive">
                <table class="table afya-table align-middle">
                    <thead>
                        <tr>
                            <th>Specimen</th>
                            <th>Screening Result</th>
                            <th>Grade</th>
                            <th>Total Bacilli</th>
                            <th>Detection Confidence</th>
                            <th>Run Date</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($review = $pendingReviews->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <div class="afya-record-title">
                                    <strong><?= htmlspecialchars($review['slide_code']) ?></strong>
                                    <span><?= htmlspecialchars($review['lab_number'] ?: 'Lab number pending') ?></span>
                                </div>
                            </td>
                            <td><span class="afya-pill afya-pill--<?= htmlspecialchars($review['prediction']) ?>"><?= htmlspecialchars(aiPredictionLabel($review['prediction'])) ?></span></td>
                            <td><?= htmlspecialchars($review['predicted_grade'] ?: 'N/A') ?></td>
                            <td><?= number_format((int) ($review['predicted_bacilli_count'] ?? 0)) ?></td>
                            <?php $reviewDetectionConfidence = summarizeAiDetectionConfidence($review); ?>
                            <td>
                                <?= $reviewDetectionConfidence['highest'] !== null ? formatAiConfidencePercent($reviewDetectionConfidence['highest']) : 'No detections' ?>
                                <div class="afya-mini-stack"><span><?= htmlspecialchars($reviewDetectionConfidence['range']) ?></span></div>
                            </td>
                            <td><?= aiWorkspaceDate($review['analysis_datetime']) ?></td>
                            <td>
                                <a href="/AI_TB/modules/images/view.php?id=<?= (int) $review['image_id'] ?>" class="btn btn-sm btn-outline-primary">Review</a>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <div class="afya-empty-state">
                    <i class="fas fa-clipboard-check"></i>
                    <strong>No pending AI reviews</strong>
                    <span>New AI-assisted screening results will appear here for laboratory review.</span>
                </div>
            <?php endif; ?>
        </div>

        <aside class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>Images Ready</h2>
                    <p>Recent microscopy images available for screening.</p>
                </div>
            </div>
            <?php if ($readyImages && $readyImages->num_rows > 0): ?>
                <div class="afya-queue-list">
                    <?php while ($image = $readyImages->fetch_assoc()): ?>
                    <div class="afya-queue-item">
                        <div>
                            <strong><?= htmlspecialchars($image['slide_code']) ?></strong>
                            <span><?= htmlspecialchars(trim($image['patient_name']) ?: ($image['patient_number'] ?: 'Patient not recorded')) ?></span>
                            <small><?= htmlspecialchars(ucwords(str_replace('_', ' ', $image['status']))) ?> | <?= aiWorkspaceDate($image['uploaded_at'], 'M j') ?></small>
                        </div>
                        <?php if (hasPermission('ai_analysis', 'create')): ?>
                            <a href="/AI_TB/modules/ai_analysis/run.php?image_id=<?= (int) $image['image_id'] ?>" class="btn btn-sm btn-primary">Run</a>
                        <?php endif; ?>
                    </div>
                    <?php endwhile; ?>
                </div>
            <?php else: ?>
                <div class="afya-empty-state">
                    <i class="fas fa-image"></i>
                    <strong>No ready images</strong>
                    <span>Upload microscopy images to begin screening.</span>
                </div>
            <?php endif; ?>
        </aside>
    </section>

    <section class="afya-panel">
        <div class="afya-panel__header">
            <div>
                <h2>Recent Screening Results</h2>
                <p>Latest saved AI-assisted screening outputs and review decisions.</p>
            </div>
        </div>
        <?php if ($results): ?>
        <div class="table-responsive">
            <table class="table afya-table align-middle">
                <thead>
                    <tr>
                        <th>Specimen</th>
                        <th>Screening Result</th>
                        <th>Grade</th>
                        <th>Detection Confidence</th>
                        <th>Review</th>
                        <th>Decision</th>
                        <th>Model</th>
                        <th>Run Time</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($results as $result): ?>
                    <tr>
                        <td>
                            <div class="afya-record-title">
                                <strong><a href="/AI_TB/modules/slides/view.php?id=<?= (int) $result['slide_id'] ?>"><?= htmlspecialchars($result['slide_code']) ?></a></strong>
                                <span><?= htmlspecialchars($result['lab_number'] ?: 'Lab number pending') ?></span>
                            </div>
                        </td>
                        <td><span class="afya-pill afya-pill--<?= htmlspecialchars($result['prediction']) ?>"><?= htmlspecialchars(aiPredictionLabel($result['prediction'])) ?></span></td>
                        <td>
                            <?= htmlspecialchars($result['predicted_grade'] ?: 'N/A') ?>
                            <?php if (!empty($result['corrected_grade'])): ?>
                                <div class="afya-mini-stack"><span>Corrected: <?= htmlspecialchars($result['corrected_grade']) ?></span></div>
                            <?php endif; ?>
                        </td>
                        <?php $resultDetectionConfidence = summarizeAiDetectionConfidence($result); ?>
                        <td>
                            <?= $resultDetectionConfidence['highest'] !== null ? formatAiConfidencePercent($resultDetectionConfidence['highest']) : 'No detections' ?>
                            <div class="afya-mini-stack"><span><?= htmlspecialchars($resultDetectionConfidence['range']) ?></span></div>
                        </td>
                        <td><?= htmlspecialchars(normalizeAiReviewStatus($result['review_status'] ?? 'Pending')) ?></td>
                        <td>
                            <?= htmlspecialchars($result['review_decision'] ?: 'Not reviewed') ?>
                            <?php if ($result['corrected_bacilli_count'] !== null): ?>
                                <div class="afya-mini-stack"><span><?= number_format((int) $result['corrected_bacilli_count']) ?> corrected bacilli</span></div>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($result['model_name']) ?> <span class="text-muted"><?= htmlspecialchars($result['model_version']) ?></span></td>
                        <td><?= (int) $result['inference_time_ms'] ?> ms</td>
                        <td>
                            <a href="/AI_TB/modules/reports/screening.php?result_id=<?= (int) $result['result_id'] ?><?= !empty($result['image_id']) ? '&image_id=' . (int) $result['image_id'] : '' ?>" class="btn btn-sm btn-primary">
                                Report
                            </a>
                            <?php if (!empty($result['image_id'])): ?>
                                <a href="/AI_TB/modules/images/view.php?id=<?= (int) $result['image_id'] ?>" class="btn btn-sm btn-outline-primary">
                                    View
                                </a>
                            <?php else: ?>
                                <a href="/AI_TB/modules/slides/view.php?id=<?= (int) $result['slide_id'] ?>" class="btn btn-sm btn-outline-primary">
                                    View
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="afya-empty-state">
                <i class="fas fa-robot"></i>
                <strong>No screening results yet</strong>
                <span>Run AI-assisted screening on an uploaded microscopy image to begin.</span>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require_once '../../includes/footer.php'; ?>
