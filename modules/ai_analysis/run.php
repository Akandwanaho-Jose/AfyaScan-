<?php
/**
 * Run AI-Assisted Screening
 */

$pageTitle = "Run AI Screening";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';
require_once '../../includes/ai_analysis_helpers.php';

requireLogin();
requirePermission('ai_analysis', 'create');

$imageId = (int) ($_GET['image_id'] ?? $_POST['image_id'] ?? 0);
$image = $imageId > 0 ? fetchImageForAiAnalysis($conn, $imageId) : null;

if (!$image) {
    $_SESSION['error'] = 'Select a valid image before running AI-assisted screening.';
    header('Location: /AI_TB/modules/images/list.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentUserId = getCurrentUserId();

    logActivity($conn, 'ai_analysis_started', 'image', (int) $image['image_id'], null, [
        'slide_id' => (int) $image['slide_id'],
        'filename' => $image['filename']
    ]);

    $inferenceResult = runAfyaScanInference($image);

    if (!$inferenceResult['success']) {
        logActivity($conn, 'ai_analysis_failed', 'image', (int) $image['image_id'], null, [
            'slide_id' => (int) $image['slide_id'],
            'failure_type' => $inferenceResult['failure_type'] ?? 'unknown',
            'message' => $inferenceResult['message']
        ]);

        $_SESSION['error'] = $inferenceResult['message'];
        header('Location: /AI_TB/modules/images/view.php?id=' . $image['image_id']);
        exit;
    }

    $saveResult = saveAfyaScanAiAnalysis($conn, $image, $inferenceResult['report'], $currentUserId);

    if ($saveResult['success']) {
        logActivity($conn, 'ai_analysis_succeeded', 'ai_analysis', (int) $saveResult['result_id'], null, [
            'image_id' => (int) $image['image_id'],
            'slide_id' => (int) $image['slide_id'],
            'analysis_id' => (int) $saveResult['analysis_id'],
            'total_bacilli' => (int) ($inferenceResult['report']['total_bacilli'] ?? 0),
            'smear_grade' => $inferenceResult['report']['smear_grade'] ?? null
        ]);

        $_SESSION['success'] = $saveResult['message'];
    } else {
        logActivity($conn, 'ai_analysis_failed', 'image', (int) $image['image_id'], null, [
            'slide_id' => (int) $image['slide_id'],
            'failure_type' => 'save_failed',
            'message' => $saveResult['message']
        ]);

        $_SESSION['error'] = $saveResult['message'];
    }

    header('Location: /AI_TB/modules/images/view.php?id=' . $image['image_id']);
    exit;
}

$runtimeStatus = validateAfyaScanAiRuntime();

require_once '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">AI-assisted screening</div>
            <h1>Run Screening</h1>
            <p>Run preliminary AI-assisted screening on the selected microscopy image and save outputs for laboratory review.</p>
        </div>
        <div class="afya-command-actions">
            <a href="/AI_TB/modules/images/view.php?id=<?= (int) $image['image_id'] ?>" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left"></i> Back to Image
            </a>
            <a href="/AI_TB/modules/ai_analysis/list.php" class="btn btn-outline-primary">
                <i class="fas fa-list"></i> AI Workspace
            </a>
        </div>
    </section>

    <section class="afya-profile-grid">
        <div class="afya-profile-main">
            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Selected Image</h2>
                        <p>Confirm the microscopy field before running AI-assisted screening.</p>
                    </div>
                </div>
                <div class="afya-run-preview">
                    <img src="/AI_TB/<?= htmlspecialchars($image['filepath']) ?>" alt="<?= htmlspecialchars($image['filename']) ?>">
                    <div class="afya-detail-grid">
                        <div><span>Specimen</span><strong><?= htmlspecialchars($image['slide_code']) ?></strong></div>
                        <div><span>Lab Number</span><strong><?= htmlspecialchars($image['lab_number'] ?: 'Not recorded') ?></strong></div>
                        <div><span>Field</span><strong><?= (int) $image['field_number'] ?: 'Not recorded' ?></strong></div>
                        <div><span>Image File</span><strong><?= htmlspecialchars($image['filename']) ?></strong></div>
                    </div>
                </div>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Screening Pipeline</h2>
                        <p>The runtime creates an annotated image, JSON report, and structured result for review.</p>
                    </div>
                </div>
                <div class="afya-pipeline-grid">
                    <div>
                        <i class="fas fa-shield-alt"></i>
                        <strong>Domain Gate</strong>
                        <span>Checks that the input resembles a microscopy image.</span>
                    </div>
                    <div>
                        <i class="fas fa-bacteria"></i>
                        <strong>YOLO Detector</strong>
                        <span>Detects bacilli candidates and overlap categories.</span>
                    </div>
                    <div>
                        <i class="fas fa-chart-simple"></i>
                        <strong>Screening Summary</strong>
                        <span>Stores counts, grade, interpretation, and timing.</span>
                    </div>
                    <div>
                        <i class="fas fa-clipboard-check"></i>
                        <strong>Lab Review</strong>
                        <span>Reviewer accepts, corrects, or rejects the AI-assisted output.</span>
                    </div>
                </div>
            </div>
        </div>

        <aside class="afya-profile-side">
            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div><h2>Runtime Status</h2></div>
                </div>
                <div class="afya-runtime-state <?= $runtimeStatus['success'] ? 'is-ready' : 'is-warning' ?>">
                    <i class="fas fa-<?= $runtimeStatus['success'] ? 'check-circle' : 'triangle-exclamation' ?>"></i>
                    <strong><?= $runtimeStatus['success'] ? 'Ready' : 'Needs attention' ?></strong>
                    <span><?= htmlspecialchars($runtimeStatus['message']) ?></span>
                </div>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div><h2>Run Action</h2></div>
                </div>
                <form method="post" class="afya-side-actions">
                    <input type="hidden" name="image_id" value="<?= (int) $image['image_id'] ?>">
                    <button type="submit" class="btn btn-primary" <?= empty($runtimeStatus['success']) ? 'disabled' : '' ?>>
                        <i class="fas fa-play"></i> Run AI-Assisted Screening
                    </button>
                    <a href="/AI_TB/modules/images/view.php?id=<?= (int) $image['image_id'] ?>" class="btn btn-outline-primary">Cancel</a>
                </form>
            </div>

            <div class="afya-panel">
                <div class="afya-panel__header">
                    <div><h2>Use</h2></div>
                </div>
                <div class="afya-check-list">
                    <div class="afya-check-item is-complete">
                        <i class="fas fa-image"></i>
                        <span>Uses the existing uploaded image.</span>
                    </div>
                    <div class="afya-check-item is-complete">
                        <i class="fas fa-database"></i>
                        <span>Saves into existing AI tables.</span>
                    </div>
                    <div class="afya-check-item is-muted">
                        <i class="fas fa-user-check"></i>
                        <span>Requires laboratory review after screening.</span>
                    </div>
                </div>
            </div>
        </aside>
    </section>
</div>

<?php require_once '../../includes/footer.php'; ?>
