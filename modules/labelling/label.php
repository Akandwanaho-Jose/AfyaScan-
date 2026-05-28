<?php
/**
 * TB AI Platform - Image Labeling Interface
 */

$pageTitle = "Label TB Image";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

if (!hasPermission('labelling', 'create')) {
    $_SESSION['error'] = "You don't have permission to label images.";
    header("Location: ../dashboard/index.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$image_id = isset($_GET['id']) ? intval($_GET['id']) : null;

function labelImageUrl($path) {
    return '/AI_TB/' . ltrim((string) $path, '/');
}

if ($image_id) {
    $stmt = $conn->prepare("
        SELECT
            i.image_id,
            i.filepath,
            i.thumbnail_path,
            i.field_number,
            i.magnification,
            i.overall_quality,
            s.slide_code,
            s.lab_number,
            s.sample_type,
            p.age,
            p.gender,
            l.label_id,
            l.label,
            l.grade,
            l.image_quality,
            l.labeling_confidence,
            l.bacilli_count,
            l.labeling_notes,
            l.verification_status as label_status
        FROM images i
        JOIN slides s ON i.slide_id = s.slide_id
        JOIN patients p ON s.patient_id = p.patient_id
        LEFT JOIN labels l ON i.image_id = l.image_id AND COALESCE(l.is_active, 1) = 1
        WHERE i.image_id = ? AND COALESCE(i.is_active, 1) = 1
    ");
    $stmt->bind_param("i", $image_id);
    $stmt->execute();
    $image = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} else {
    $stmt = $conn->prepare("
        SELECT
            i.image_id,
            i.filepath,
            i.thumbnail_path,
            i.field_number,
            i.magnification,
            i.overall_quality,
            s.slide_code,
            s.lab_number,
            s.sample_type,
            p.age,
            p.gender,
            NULL as label_id,
            NULL as label,
            NULL as grade,
            NULL as image_quality,
            NULL as labeling_confidence,
            NULL as bacilli_count,
            NULL as labeling_notes,
            NULL as label_status
        FROM images i
        JOIN slides s ON i.slide_id = s.slide_id
        JOIN patients p ON s.patient_id = p.patient_id
        LEFT JOIN labels l ON i.image_id = l.image_id AND COALESCE(l.is_active, 1) = 1
        WHERE l.label_id IS NULL AND COALESCE(i.is_active, 1) = 1
        ORDER BY i.uploaded_at ASC
        LIMIT 1
    ");
    $stmt->execute();
    $image = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if (!$image) {
    $_SESSION['info'] = "No unlabeled images are available right now.";
    header("Location: my-labels.php");
    exit;
}

$image_id = (int) $image['image_id'];

$stats = $conn->query("
    SELECT
        COUNT(*) as total_images,
        SUM(CASE WHEN l.label_id IS NOT NULL THEN 1 ELSE 0 END) as labeled_images,
        SUM(CASE WHEN l.verification_status = 'pending' THEN 1 ELSE 0 END) as pending_review,
        SUM(CASE WHEN l.verification_status = 'approved' THEN 1 ELSE 0 END) as approved_images
    FROM images i
    LEFT JOIN labels l ON i.image_id = l.image_id AND COALESCE(l.is_active, 1) = 1
    WHERE COALESCE(i.is_active, 1) = 1
")->fetch_assoc();

$progress_percent = (int) (($stats['total_images'] ?? 0) > 0
    ? round((($stats['labeled_images'] ?? 0) / $stats['total_images']) * 100)
    : 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $label = sanitize($_POST['afb_detected'] ?? '');
    $grade = sanitize($_POST['afb_grade'] ?? 'negative');
    $image_quality = sanitize($_POST['image_quality'] ?? '');
    $labeling_confidence = sanitize($_POST['labeling_confidence'] ?? '');
    $bacilli_count = isset($_POST['bacilli_count']) && $_POST['bacilli_count'] !== '' ? intval($_POST['bacilli_count']) : null;
    $notes = sanitize($_POST['notes'] ?? '');
    $action = sanitize($_POST['action'] ?? 'save_draft');

    $verification_status = in_array($action, ['submit_review', 'save_and_next'], true) ? 'pending' : 'needs_review';

    $conn->begin_transaction();

    try {
        $check_stmt = $conn->prepare("SELECT label_id, verification_status FROM labels WHERE image_id = ?");
        $check_stmt->bind_param("i", $image_id);
        $check_stmt->execute();
        $existing = $check_stmt->get_result()->fetch_assoc();
        $check_stmt->close();

        if ($existing) {
            $stmt = $conn->prepare("
                UPDATE labels
                SET label = ?,
                    grade = ?,
                    image_quality = ?,
                    labeling_confidence = ?,
                    bacilli_count = ?,
                    labeling_notes = ?,
                    verification_status = ?,
                    is_active = 1,
                    updated_at = CURRENT_TIMESTAMP
                WHERE label_id = ?
            ");
            $stmt->bind_param(
                "ssssissi",
                $label,
                $grade,
                $image_quality,
                $labeling_confidence,
                $bacilli_count,
                $notes,
                $verification_status,
                $existing['label_id']
            );
            $stmt->execute();
            $stmt->close();
        } else {
            $stmt = $conn->prepare("
                INSERT INTO labels (
                    image_id, label, grade, image_quality, labeling_confidence,
                    bacilli_count, labeling_notes, labeled_by, verification_status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param(
                "issssisis",
                $image_id,
                $label,
                $grade,
                $image_quality,
                $labeling_confidence,
                $bacilli_count,
                $notes,
                $user_id,
                $verification_status
            );
            $stmt->execute();
            $stmt->close();
        }

        $conn->commit();

        if ($action === 'save_and_next') {
            $_SESSION['success'] = "Label saved. Loading the next image.";
            header("Location: label.php");
        } elseif ($action === 'submit_review') {
            $_SESSION['success'] = "Label submitted for review.";
            header("Location: my-labels.php");
        } else {
            $_SESSION['success'] = "Draft saved.";
            header("Location: my-labels.php");
        }
        exit;
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error'] = "Error saving label: " . $e->getMessage();
    }
}

$existing_label = [
    'label' => $image['label'] ?? '',
    'grade' => $image['grade'] ?? 'negative',
    'image_quality' => $image['image_quality'] ?? '',
    'labeling_confidence' => $image['labeling_confidence'] ?? '',
    'bacilli_count' => $image['bacilli_count'] ?? '',
    'notes' => $image['labeling_notes'] ?? ''
];

require_once '../../includes/header.php';
?>

<div class="container-fluid mt-4 tb-workflow-shell">
    <section class="tb-page-hero">
        <div class="tb-page-hero__eyebrow">
            <i class="fas fa-tag"></i>
            Label Image
        </div>
        <h2><?= htmlspecialchars($image['slide_code']) ?> | Field <?= (int) $image['field_number'] ?></h2>
        <p>
            Lab Number <?= htmlspecialchars($image['lab_number'] ?: 'Not recorded') ?>, <?= htmlspecialchars($image['sample_type']) ?> sample,
            <?= htmlspecialchars($image['magnification']) ?> magnification.
        </p>
        <div class="tb-page-hero__actions">
            <a href="unlabeled-images.php" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left"></i> Back to Queue
            </a>
            <a href="my-labels.php" class="btn btn-outline-secondary">
                <i class="fas fa-pen-to-square"></i> My Labels
            </a>
        </div>
    </section>

    <section class="tb-kpi-grid">
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['total_images'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">Total images</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['labeled_images'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">Labeled images</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['pending_review'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">Pending review</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= $progress_percent ?>%</div>
            <div class="tb-kpi-card__label">Queue progress</div>
        </div>
    </section>

    <section class="tb-panel">
        <div class="tb-panel__header">
            <h4>Label This Image</h4>
            <?php if (!empty($image['label_status'])): ?>
            <span class="tb-status-pill tb-status-pill--warning">
                Current status: <?= ucfirst(str_replace('_', ' ', $image['label_status'])) ?>
            </span>
            <?php endif; ?>
        </div>
        <div class="tb-panel__body">
            <div class="tb-review-grid">
                <div>
                    <img src="<?= htmlspecialchars(labelImageUrl($image['filepath'])) ?>" alt="TB slide field" class="tb-review-image" onerror="this.src='/AI_TB/assets/images/no-image.png';">
                    <div class="tb-detail-list mt-3">
                        <div class="tb-detail-item">
                            <strong>Lab Number</strong>
                            <span><?= htmlspecialchars($image['lab_number'] ?: 'Not recorded') ?></span>
                        </div>
                        <div class="tb-detail-item">
                            <strong>Age / Sex</strong>
                            <span><?= htmlspecialchars((string) ($image['age'] ?? '')) ?> / <?= htmlspecialchars((string) ($image['gender'] ?? '')) ?></span>
                        </div>
                        <div class="tb-detail-item">
                            <strong>Slide</strong>
                            <span><?= htmlspecialchars($image['slide_code']) ?></span>
                        </div>
                        <div class="tb-detail-item">
                            <strong>Image quality from upload</strong>
                            <span><?= htmlspecialchars((string) ($image['overall_quality'] ?? 'Not recorded')) ?></span>
                        </div>
                    </div>
                </div>

                <div>
                    <form method="POST" id="labelForm" class="d-grid gap-4">
                        <div>
                            <label class="form-label fw-semibold">AFB detected?</label>
                            <div class="d-grid gap-2">
                                <label class="tb-image-card__body border rounded-4">
                                    <input type="radio" name="afb_detected" value="positive" <?= $existing_label['label'] === 'positive' ? 'checked' : '' ?> required>
                                    <span class="ms-2">Positive</span>
                                </label>
                                <label class="tb-image-card__body border rounded-4">
                                    <input type="radio" name="afb_detected" value="negative" <?= $existing_label['label'] === 'negative' ? 'checked' : '' ?> required>
                                    <span class="ms-2">Negative</span>
                                </label>
                            </div>
                        </div>

                        <div id="gradeSection">
                            <label class="form-label fw-semibold">AFB grade</label>
                            <select name="afb_grade" class="form-select">
                                <option value="negative" <?= $existing_label['grade'] === 'negative' ? 'selected' : '' ?>>Negative</option>
                                <option value="scanty" <?= $existing_label['grade'] === 'scanty' ? 'selected' : '' ?>>Scanty</option>
                                <option value="1+" <?= $existing_label['grade'] === '1+' ? 'selected' : '' ?>>1+</option>
                                <option value="2+" <?= $existing_label['grade'] === '2+' ? 'selected' : '' ?>>2+</option>
                                <option value="3+" <?= $existing_label['grade'] === '3+' ? 'selected' : '' ?>>3+</option>
                            </select>
                        </div>

                        <div>
                            <label class="form-label fw-semibold">Image quality assessment</label>
                            <select name="image_quality" class="form-select" required>
                                <option value="">Choose quality</option>
                                <option value="good" <?= $existing_label['image_quality'] === 'good' ? 'selected' : '' ?>>Good</option>
                                <option value="fair" <?= $existing_label['image_quality'] === 'fair' ? 'selected' : '' ?>>Fair</option>
                                <option value="poor" <?= $existing_label['image_quality'] === 'poor' ? 'selected' : '' ?>>Poor</option>
                            </select>
                        </div>

                        <div>
                            <label class="form-label fw-semibold">Confidence</label>
                            <select name="labeling_confidence" class="form-select" required>
                                <option value="">Choose confidence</option>
                                <option value="high" <?= $existing_label['labeling_confidence'] === 'high' ? 'selected' : '' ?>>High</option>
                                <option value="medium" <?= $existing_label['labeling_confidence'] === 'medium' ? 'selected' : '' ?>>Medium</option>
                                <option value="low" <?= $existing_label['labeling_confidence'] === 'low' ? 'selected' : '' ?>>Low</option>
                            </select>
                        </div>

                        <div>
                            <label class="form-label fw-semibold">Bacilli count</label>
                            <input type="number" name="bacilli_count" min="0" class="form-control" value="<?= htmlspecialchars((string) $existing_label['bacilli_count']) ?>" placeholder="Optional">
                        </div>

                        <div>
                            <label class="form-label fw-semibold">Notes</label>
                            <textarea name="notes" rows="4" class="form-control" placeholder="Optional comments"><?= htmlspecialchars((string) $existing_label['notes']) ?></textarea>
                        </div>

                        <div class="d-grid gap-2">
                            <button type="submit" name="action" value="save_draft" class="btn btn-outline-secondary">
                                <i class="fas fa-save"></i> Save Draft
                            </button>
                            <button type="submit" name="action" value="submit_review" class="btn btn-success">
                                <i class="fas fa-paper-plane"></i> Submit for Review
                            </button>
                            <button type="submit" name="action" value="save_and_next" class="btn btn-primary">
                                <i class="fas fa-forward"></i> Save and Load Next Image
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>
</div>

<script>
function updateGradeSection() {
    const selected = document.querySelector('input[name="afb_detected"]:checked');
    const gradeSection = document.getElementById('gradeSection');
    const gradeSelect = document.querySelector('select[name="afb_grade"]');

    if (selected && selected.value === 'positive') {
        gradeSection.style.display = 'block';
    } else {
        gradeSection.style.display = 'none';
        gradeSelect.value = 'negative';
    }
}

document.querySelectorAll('input[name="afb_detected"]').forEach((radio) => {
    radio.addEventListener('change', updateGradeSection);
});

updateGradeSection();
</script>

<?php require_once '../../includes/footer.php'; ?>
