<?php
/**
 * TB AI Platform - Review Labels
 */

$pageTitle = "Review Labels";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

if (!hasPermission('labelling', 'adjudicate')) {
    $_SESSION['error'] = "You don't have permission to review labels.";
    header("Location: ../dashboard/index.php");
    exit;
}

$user_id = $_SESSION['user_id'];

function reviewImageUrl($path) {
    return '/AI_TB/' . ltrim((string) $path, '/');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['label_id'])) {
    $label_id = intval($_POST['label_id']);
    $action = sanitize($_POST['action']);
    $review_notes = sanitize($_POST['review_notes'] ?? '');

    $conn->begin_transaction();

    try {
        if ($action === 'approve') {
            $stmt = $conn->prepare("
                UPDATE labels
                SET verification_status = 'approved',
                    verified_by = ?,
                    verified_at = CURRENT_TIMESTAMP
                WHERE label_id = ? AND verification_status = 'pending' AND COALESCE(is_active, 1) = 1
            ");
            $stmt->bind_param("ii", $user_id, $label_id);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) {
                throw new Exception("This label could not be approved. It may already have been reviewed.");
            }
            $stmt->close();
            logActivity($conn, 'approve_label', 'label', $label_id, null, ['verification_status' => 'approved']);
            $_SESSION['success'] = "Label approved successfully.";
        } elseif ($action === 'reject') {
            if ($review_notes === '') {
                throw new Exception("Please provide feedback when rejecting a label.");
            }

            $stmt = $conn->prepare("
                UPDATE labels
                SET verification_status = 'rejected',
                    verified_by = ?,
                    verified_at = CURRENT_TIMESTAMP,
                    labeling_notes = CONCAT(COALESCE(labeling_notes, ''), '\n\n[REVIEWER FEEDBACK]: ', ?)
                WHERE label_id = ? AND verification_status = 'pending' AND COALESCE(is_active, 1) = 1
            ");
            $stmt->bind_param("isi", $user_id, $review_notes, $label_id);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) {
                throw new Exception("This label could not be rejected. It may already have been reviewed.");
            }
            $stmt->close();
            logActivity($conn, 'reject_label', 'label', $label_id, null, ['verification_status' => 'rejected']);
            $_SESSION['success'] = "Label rejected and feedback recorded.";
        }

        $conn->commit();
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error'] = "Error: " . $e->getMessage();
    }

    header("Location: review-labels.php");
    exit;
}

$records_per_page = 8;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $records_per_page;

$count_stmt = $conn->prepare("SELECT COUNT(*) as total FROM labels WHERE verification_status = 'pending' AND COALESCE(is_active, 1) = 1");
$count_stmt->execute();
$total_records = (int) ($count_stmt->get_result()->fetch_assoc()['total'] ?? 0);
$count_stmt->close();
$total_pages = max(1, (int) ceil($total_records / $records_per_page));

$stmt = $conn->prepare("
    SELECT
        l.label_id,
        l.image_id,
        l.label,
        l.grade,
        l.image_quality,
        l.labeling_confidence,
        l.bacilli_count,
        l.labeled_at,
        l.labeling_notes,
        i.filepath,
        i.thumbnail_path,
        i.field_number,
        s.slide_code,
        s.lab_number,
        u.username as labeler_username,
        CONCAT(u.first_name, ' ', u.last_name) as labeler_name
    FROM labels l
    JOIN images i ON l.image_id = i.image_id
    JOIN slides s ON i.slide_id = s.slide_id
    JOIN patients p ON s.patient_id = p.patient_id
    JOIN users u ON l.labeled_by = u.user_id
    WHERE l.verification_status = 'pending' AND COALESCE(l.is_active, 1) = 1
    ORDER BY l.labeled_at ASC
    LIMIT ? OFFSET ?
");
$stmt->bind_param("ii", $records_per_page, $offset);
$stmt->execute();
$pending_labels = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stats_stmt = $conn->prepare("
    SELECT
        SUM(CASE WHEN verification_status = 'pending' THEN 1 ELSE 0 END) as total_pending,
        SUM(CASE WHEN verification_status = 'approved' AND verified_by = ? THEN 1 ELSE 0 END) as approved_by_me,
        SUM(CASE WHEN verification_status = 'rejected' AND verified_by = ? THEN 1 ELSE 0 END) as rejected_by_me
    FROM labels
    WHERE COALESCE(is_active, 1) = 1
");
$stats_stmt->bind_param("ii", $user_id, $user_id);
$stats_stmt->execute();
$stats = $stats_stmt->get_result()->fetch_assoc();
$stats_stmt->close();

require_once '../../includes/header.php';
?>

<div class="container-fluid mt-4 tb-workflow-shell">
    <section class="tb-page-hero">
        <div class="tb-page-hero__eyebrow">
            <i class="fas fa-check-double"></i>
            Review Queue
        </div>
        <h2>Approve or Return Submitted Labels</h2>
        <p>
            Super administrators and reviewers can validate submitted labels here. Approved work goes to the final gallery, while rejected work returns with feedback.
        </p>
        <div class="tb-page-hero__actions">
            <a href="gallery.php" class="btn btn-outline-primary">
                <i class="fas fa-images"></i> Approved Gallery
            </a>
            <a href="unlabeled-images.php" class="btn btn-primary">
                <i class="fas fa-list-check"></i> Label Queue
            </a>
        </div>
    </section>

    <section class="tb-kpi-grid">
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['total_pending'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">Pending review</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['approved_by_me'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">Approved by you</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['rejected_by_me'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">Rejected by you</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format($total_records) ?></div>
            <div class="tb-kpi-card__label">Items on this queue</div>
        </div>
    </section>

    <section class="tb-panel">
        <div class="tb-panel__header">
            <h4>Pending labels</h4>
        </div>
        <div class="tb-panel__body">
            <?php if (!$pending_labels): ?>
                <div class="text-center py-5">
                    <i class="fas fa-check-circle fa-3x mb-3 text-success"></i>
                    <h5>No pending labels</h5>
                    <p class="mb-0">Everything submitted so far has been reviewed.</p>
                </div>
            <?php else: ?>
                <div class="d-grid gap-4">
                    <?php foreach ($pending_labels as $label): ?>
                        <?php $full = reviewImageUrl($label['filepath']); ?>
                        <?php $preview = reviewImageUrl($label['thumbnail_path'] ?: $label['filepath']); ?>
                        <article class="tb-review-card">
                            <div class="tb-review-card__body">
                                <div class="tb-review-grid">
                                    <div>
                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                                            <div>
                                                <h5 class="mb-1"><?= htmlspecialchars($label['lab_number'] ?: 'Lab number missing') ?></h5>
                                                <p class="mb-0"><?= htmlspecialchars($label['slide_code']) ?> | Field <?= (int) $label['field_number'] ?></p>
                                            </div>
                                            <span class="tb-status-pill <?= $label['label'] === 'positive' ? 'tb-status-pill--danger' : 'tb-status-pill--success' ?>">
                                                <?= strtoupper($label['label']) ?>
                                            </span>
                                        </div>
                                        <img src="<?= htmlspecialchars($preview) ?>" alt="Pending review image" class="tb-review-image" onclick="window.open('<?= htmlspecialchars($full) ?>', '_blank')">
                                    </div>
                                    <div>
                                        <div class="tb-detail-list mb-4">
                                            <div class="tb-detail-item">
                                                <strong>Labeler</strong>
                                                <span><?= htmlspecialchars($label['labeler_name'] ?: $label['labeler_username']) ?></span>
                                            </div>
                                            <div class="tb-detail-item">
                                                <strong>Submitted</strong>
                                                <span><?= date('d M Y H:i', strtotime($label['labeled_at'])) ?></span>
                                            </div>
                                            <div class="tb-detail-item">
                                                <strong>Grade</strong>
                                                <span><?= $label['grade'] ? htmlspecialchars($label['grade']) : 'N/A' ?></span>
                                            </div>
                                            <div class="tb-detail-item">
                                                <strong>Bacilli count</strong>
                                                <span><?= $label['bacilli_count'] !== null ? number_format((int) $label['bacilli_count']) : 'N/A' ?></span>
                                            </div>
                                            <div class="tb-detail-item">
                                                <strong>Image quality</strong>
                                                <span><?= ucfirst($label['image_quality']) ?></span>
                                            </div>
                                            <div class="tb-detail-item">
                                                <strong>Confidence</strong>
                                                <span><?= ucfirst($label['labeling_confidence']) ?></span>
                                            </div>
                                            <?php if (!empty($label['labeling_notes'])): ?>
                                            <div class="tb-detail-item">
                                                <strong>Notes</strong>
                                                <span><?= nl2br(htmlspecialchars($label['labeling_notes'])) ?></span>
                                            </div>
                                            <?php endif; ?>
                                        </div>

                                        <form method="POST" class="d-grid gap-3" onsubmit="return confirmReview(event);">
                                            <input type="hidden" name="label_id" value="<?= (int) $label['label_id'] ?>">
                                            <div>
                                                <label class="form-label">Reviewer feedback</label>
                                                <textarea name="review_notes" class="form-control" rows="4" placeholder="Required when rejecting. Optional when approving."></textarea>
                                            </div>
                                            <div class="d-flex gap-2">
                                                <button type="submit" name="action" value="approve" class="btn btn-success flex-fill">
                                                    <i class="fas fa-check"></i> Approve
                                                </button>
                                                <button type="submit" name="action" value="reject" class="btn btn-danger flex-fill">
                                                    <i class="fas fa-rotate-left"></i> Reject
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <?php if ($total_pages > 1): ?>
                    <div class="tb-pagination">
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <a href="?page=<?= $i ?>" class="<?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
</div>

<script>
function confirmReview(event) {
    const action = event.submitter.value;
    const notes = event.target.querySelector('textarea[name="review_notes"]').value.trim();

    if (action === 'reject' && notes === '') {
        alert('Please provide feedback before rejecting this label.');
        return false;
    }

    return confirm(action === 'approve'
        ? 'Approve this label and publish it to the approved gallery?'
        : 'Reject this label and return it with feedback?');
}
</script>

<?php require_once '../../includes/footer.php'; ?>
