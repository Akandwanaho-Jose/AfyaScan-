<?php
/**
 * TB AI Platform - Unlabeled Images Queue
 */

$pageTitle = "Label Queue";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

if (!hasPermission('labelling', 'create')) {
    $_SESSION['error'] = "You don't have permission to label images.";
    header("Location: ../dashboard/index.php");
    exit;
}

$user_id = getCurrentUserId();

function queueImageUrl($path) {
    return '/AI_TB/' . ltrim((string) $path, '/');
}

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 24;
$offset = ($page - 1) * $per_page;

$slide_filter = isset($_GET['slide']) ? sanitize($_GET['slide']) : '';
$lab_number_filter = isset($_GET['lab_number']) ? sanitize($_GET['lab_number']) : '';
$quality_filter = isset($_GET['quality']) ? sanitize($_GET['quality']) : '';

$where_conditions = ["l.label_id IS NULL", "COALESCE(i.is_active, 1) = 1"];
$params = [];
$types = "";

if ($slide_filter !== '') {
    $where_conditions[] = "s.slide_code LIKE ?";
    $params[] = '%' . $slide_filter . '%';
    $types .= "s";
}

if ($lab_number_filter !== '') {
    $where_conditions[] = "s.lab_number LIKE ?";
    $params[] = '%' . $lab_number_filter . '%';
    $types .= "s";
}

if ($quality_filter && in_array($quality_filter, ['excellent', 'good', 'acceptable', 'poor'], true)) {
    $where_conditions[] = "i.overall_quality = ?";
    $params[] = $quality_filter;
    $types .= "s";
}

$where_clause = implode(" AND ", $where_conditions);

$count_sql = "
    SELECT COUNT(*) as total
    FROM images i
    LEFT JOIN labels l ON i.image_id = l.image_id AND COALESCE(l.is_active, 1) = 1
    JOIN slides s ON i.slide_id = s.slide_id
    JOIN patients p ON s.patient_id = p.patient_id
    WHERE $where_clause
";
$stmt = $conn->prepare($count_sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$total_records = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
$stmt->close();

$total_pages = max(1, (int) ceil($total_records / $per_page));

$sql = "
    SELECT
        i.image_id,
        i.filepath,
        i.thumbnail_path,
        i.field_number,
        i.magnification,
        i.overall_quality,
        i.uploaded_at,
        s.slide_code,
        s.lab_number
    FROM images i
    LEFT JOIN labels l ON i.image_id = l.image_id AND COALESCE(l.is_active, 1) = 1
    JOIN slides s ON i.slide_id = s.slide_id
    JOIN patients p ON s.patient_id = p.patient_id
    WHERE $where_clause
    ORDER BY i.uploaded_at DESC
    LIMIT ? OFFSET ?
";
$stmt = $conn->prepare($sql);
$query_params = $params;
$query_types = $types . "ii";
$query_params[] = $per_page;
$query_params[] = $offset;
$stmt->bind_param($query_types, ...$query_params);
$stmt->execute();
$images = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stats = [
    'total_unlabeled' => $total_records,
    'excellent_quality' => $conn->query("
        SELECT COUNT(*) as cnt
        FROM images i
        LEFT JOIN labels l ON i.image_id = l.image_id AND COALESCE(l.is_active, 1) = 1
        WHERE l.label_id IS NULL AND COALESCE(i.is_active, 1) = 1 AND i.overall_quality = 'excellent'
    ")->fetch_assoc()['cnt'] ?? 0,
    'my_labels_today' => $conn->query("
        SELECT COUNT(*) as cnt
        FROM labels
        WHERE labeled_by = {$user_id} AND COALESCE(is_active, 1) = 1 AND DATE(labeled_at) = CURDATE()
    ")->fetch_assoc()['cnt'] ?? 0,
    'pending_review' => $conn->query("
        SELECT COUNT(*) as cnt
        FROM labels
        WHERE verification_status = 'pending' AND COALESCE(is_active, 1) = 1
    ")->fetch_assoc()['cnt'] ?? 0
];

require_once '../../includes/header.php';
?>

<div class="container-fluid mt-4 tb-workflow-shell">
    <section class="tb-page-hero">
        <div class="tb-page-hero__eyebrow">
            <i class="fas fa-list-check"></i>
            Label Queue
        </div>
        <h2>Unlabeled TB Images Ready for Review</h2>
        <p>
            This queue only shows images that do not yet have a label. Pick any image, label it, and send it forward to the reviewer stage.
        </p>
        <div class="tb-page-hero__actions">
            <a href="my-labels.php" class="btn btn-outline-primary">
                <i class="fas fa-pen-to-square"></i> My Labels
            </a>
            <a href="gallery.php" class="btn btn-primary">
                <i class="fas fa-images"></i> Approved Gallery
            </a>
        </div>
    </section>

    <section class="tb-kpi-grid">
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format($stats['total_unlabeled']) ?></div>
            <div class="tb-kpi-card__label">Unlabeled images</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format($stats['excellent_quality']) ?></div>
            <div class="tb-kpi-card__label">Excellent quality images</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format($stats['my_labels_today']) ?></div>
            <div class="tb-kpi-card__label">Your labels today</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format($stats['pending_review']) ?></div>
            <div class="tb-kpi-card__label">Pending reviewer approvals</div>
        </div>
    </section>

    <section class="tb-panel">
        <div class="tb-panel__header">
            <h4>Filter Queue</h4>
        </div>
        <div class="tb-panel__body">
            <form method="GET" class="tb-filter-grid">
                <div>
                    <label class="form-label">Lab number</label>
                    <input type="text" name="lab_number" class="form-control" value="<?= htmlspecialchars($lab_number_filter) ?>" placeholder="Laboratory number">
                </div>
                <div>
                    <label class="form-label">Slide code</label>
                    <input type="text" name="slide" class="form-control" value="<?= htmlspecialchars($slide_filter) ?>" placeholder="Slide code">
                </div>
                <div>
                    <label class="form-label">Image quality</label>
                    <select name="quality" class="form-select">
                        <option value="">All qualities</option>
                        <option value="excellent" <?= $quality_filter === 'excellent' ? 'selected' : '' ?>>Excellent</option>
                        <option value="good" <?= $quality_filter === 'good' ? 'selected' : '' ?>>Good</option>
                        <option value="acceptable" <?= $quality_filter === 'acceptable' ? 'selected' : '' ?>>Acceptable</option>
                        <option value="poor" <?= $quality_filter === 'poor' ? 'selected' : '' ?>>Poor</option>
                    </select>
                </div>
                <div class="d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary w-100">Apply</button>
                    <a href="unlabeled-images.php" class="btn btn-outline-secondary w-100">Reset</a>
                </div>
            </form>
        </div>
    </section>

    <section class="tb-panel">
        <div class="tb-panel__header">
            <h4><?= number_format($total_records) ?> image<?= $total_records === 1 ? '' : 's' ?> ready to label</h4>
        </div>
        <div class="tb-panel__body">
            <?php if (!$images): ?>
                <div class="text-center py-5">
                    <i class="fas fa-check-circle fa-3x mb-3 text-success"></i>
                    <h5>No unlabeled images found</h5>
                    <p class="mb-0">Everything in the current filter scope has already been labeled.</p>
                </div>
            <?php else: ?>
                <div class="tb-gallery-grid">
                    <?php foreach ($images as $image): ?>
                        <?php $preview = queueImageUrl($image['thumbnail_path'] ?: $image['filepath']); ?>
                        <article class="tb-image-card">
                            <div class="tb-image-card__media">
                                <img src="<?= htmlspecialchars($preview) ?>" alt="Queue image" onerror="this.src='/AI_TB/assets/images/no-image.png';">
                            </div>
                            <div class="tb-image-card__body">
                                <div class="d-flex justify-content-between gap-2 align-items-start">
                                    <div>
                                        <h6 class="mb-1"><?= htmlspecialchars($image['lab_number'] ?: 'Lab number missing') ?></h6>
                                        <p class="mb-0"><?= htmlspecialchars($image['slide_code']) ?> | Field <?= (int) $image['field_number'] ?></p>
                                    </div>
                                    <span class="tb-status-pill tb-status-pill--info">
                                        <?= ucfirst($image['overall_quality']) ?>
                                    </span>
                                </div>
                                <div class="tb-image-card__meta">
                                    <span><?= htmlspecialchars($image['magnification']) ?></span>
                                    <span><?= timeAgo($image['uploaded_at']) ?></span>
                                </div>
                                <a href="label.php?id=<?= (int) $image['image_id'] ?>" class="btn btn-primary w-100 mt-3">
                                    <i class="fas fa-tag"></i> Label This Image
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <?php if ($total_pages > 1): ?>
                    <div class="tb-pagination">
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <a href="?<?= htmlspecialchars(http_build_query(array_filter([
                                'page' => $i,
                                'lab_number' => $lab_number_filter,
                                'slide' => $slide_filter,
                                'quality' => $quality_filter
                            ]))) ?>" class="<?= $i === $page ? 'active' : '' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php require_once '../../includes/footer.php'; ?>
