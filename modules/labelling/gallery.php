<?php
/**
 * TB AI Platform - Reviewed Image Library
 */

$pageTitle = "Reviewed Image Library";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

if (!hasPermission('labelling', 'read')) {
    $_SESSION['error'] = "You don't have permission to view the gallery.";
    header("Location: ../dashboard/index.php");
    exit;
}

function galleryImageUrl($path) {
    return '/AI_TB/' . ltrim((string) $path, '/');
}

$view_mode = isset($_GET['view']) && $_GET['view'] === 'list' ? 'list' : 'grid';
$grade_filter = isset($_GET['grade']) ? sanitize($_GET['grade']) : '';
$quality_filter = isset($_GET['quality']) ? sanitize($_GET['quality']) : '';
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';

$records_per_page = $view_mode === 'grid' ? 24 : 15;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $records_per_page;

$where_clauses = ["l.verification_status = 'approved'", "COALESCE(l.is_active, 1) = 1"];
$params = [];
$param_types = '';

if ($grade_filter && in_array($grade_filter, ['negative', 'scanty', '1+', '2+', '3+'], true)) {
    $where_clauses[] = "l.grade = ?";
    $params[] = $grade_filter;
    $param_types .= 's';
}

if ($quality_filter && in_array($quality_filter, ['good', 'fair', 'poor'], true)) {
    $where_clauses[] = "l.image_quality = ?";
    $params[] = $quality_filter;
    $param_types .= 's';
}

if ($search !== '') {
    $where_clauses[] = "(s.lab_number LIKE ? OR s.slide_code LIKE ?)";
    $search_term = '%' . $search . '%';
    $params[] = $search_term;
    $params[] = $search_term;
    $param_types .= 'ss';
}

$where_sql = implode(' AND ', $where_clauses);

$count_sql = "SELECT COUNT(*) as total
              FROM labels l
              JOIN images i ON l.image_id = i.image_id
              JOIN slides s ON i.slide_id = s.slide_id
              JOIN patients p ON s.patient_id = p.patient_id
              WHERE $where_sql";
$count_stmt = $conn->prepare($count_sql);
if ($params) {
    $count_stmt->bind_param($param_types, ...$params);
}
$count_stmt->execute();
$total_records = (int) ($count_stmt->get_result()->fetch_assoc()['total'] ?? 0);
$total_pages = max(1, (int) ceil($total_records / $records_per_page));
$count_stmt->close();

$sql = "SELECT
            l.label_id,
            l.image_id,
            l.label,
            l.grade,
            l.image_quality,
            l.labeling_confidence,
            l.bacilli_count,
            l.verified_at,
            i.filepath,
            i.thumbnail_path,
            i.field_number,
            s.slide_code,
            s.lab_number,
            u1.username as labeler_username,
            u2.username as verifier_username
        FROM labels l
        JOIN images i ON l.image_id = i.image_id
        JOIN slides s ON i.slide_id = s.slide_id
        JOIN patients p ON s.patient_id = p.patient_id
        LEFT JOIN users u1 ON l.labeled_by = u1.user_id
        LEFT JOIN users u2 ON l.verified_by = u2.user_id
        WHERE $where_sql
        ORDER BY l.verified_at DESC
        LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$query_params = $params;
$query_types = $param_types . 'ii';
$query_params[] = $records_per_page;
$query_params[] = $offset;
$stmt->bind_param($query_types, ...$query_params);
$stmt->execute();
$labels = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stats = $conn->query("
    SELECT
        COUNT(*) as total_approved,
        SUM(CASE WHEN label = 'positive' THEN 1 ELSE 0 END) as positive,
        SUM(CASE WHEN label = 'negative' THEN 1 ELSE 0 END) as negative,
        SUM(CASE WHEN image_quality = 'good' THEN 1 ELSE 0 END) as good_quality
    FROM labels
    WHERE verification_status = 'approved' AND COALESCE(is_active, 1) = 1
")->fetch_assoc();

$base_query = [
    'grade' => $grade_filter,
    'quality' => $quality_filter,
    'search' => $search
];

require_once '../../includes/header.php';
?>

<div class="container-fluid mt-4 tb-workflow-shell">
    <section class="tb-page-hero">
        <div class="tb-page-hero__eyebrow">
            <i class="fas fa-images"></i>
            Quality Tools
        </div>
        <h2>Reviewed Microscopy Image Library</h2>
        <p>
            This workspace contains microscopy images whose manual labels have been reviewed. It supports quality assurance and AI model improvement separately from patient screening reports.
        </p>
        <div class="tb-page-hero__actions">
            <a href="unlabeled-images.php" class="btn btn-outline-primary">
                <i class="fas fa-list-check"></i> Open Label Queue
            </a>
            <?php if (canExportLabels()): ?>
            <a href="export-dataset.php" class="btn btn-outline-success">
                <i class="fas fa-file-arrow-down"></i> Model Data Export
            </a>
            <?php endif; ?>
            <?php if (canReviewLabels()): ?>
            <a href="review-labels.php" class="btn btn-primary">
                <i class="fas fa-check-double"></i> Review Labels
            </a>
            <?php endif; ?>
        </div>
    </section>

    <section class="tb-kpi-grid">
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['total_approved'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">Reviewed labels</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['positive'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">AFB positive</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['negative'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">AFB negative</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['good_quality'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">Good quality approvals</div>
        </div>
    </section>

    <section class="tb-panel">
        <div class="tb-panel__header">
            <h4>Filter Gallery</h4>
            <div class="tb-workflow-header__actions">
                <a href="?<?= htmlspecialchars(http_build_query(array_filter($base_query + ['view' => 'grid']))) ?>" class="btn <?= $view_mode === 'grid' ? 'btn-primary' : 'btn-outline-primary' ?>">
                    <i class="fas fa-grip"></i> Grid
                </a>
                <a href="?<?= htmlspecialchars(http_build_query(array_filter($base_query + ['view' => 'list']))) ?>" class="btn <?= $view_mode === 'list' ? 'btn-primary' : 'btn-outline-primary' ?>">
                    <i class="fas fa-list"></i> List
                </a>
            </div>
        </div>
        <div class="tb-panel__body">
            <form method="GET" class="tb-filter-grid">
                <div>
                    <label class="form-label">Search lab number or slide</label>
                    <input type="text" name="search" class="form-control" value="<?= htmlspecialchars($search) ?>" placeholder="Lab number or slide code">
                </div>
                <div>
                    <label class="form-label">Grade</label>
                    <select name="grade" class="form-select">
                        <option value="">All grades</option>
                        <option value="negative" <?= $grade_filter === 'negative' ? 'selected' : '' ?>>Negative</option>
                        <option value="scanty" <?= $grade_filter === 'scanty' ? 'selected' : '' ?>>Scanty</option>
                        <option value="1+" <?= $grade_filter === '1+' ? 'selected' : '' ?>>1+</option>
                        <option value="2+" <?= $grade_filter === '2+' ? 'selected' : '' ?>>2+</option>
                        <option value="3+" <?= $grade_filter === '3+' ? 'selected' : '' ?>>3+</option>
                    </select>
                </div>
                <div>
                    <label class="form-label">Image quality</label>
                    <select name="quality" class="form-select">
                        <option value="">All qualities</option>
                        <option value="good" <?= $quality_filter === 'good' ? 'selected' : '' ?>>Good</option>
                        <option value="fair" <?= $quality_filter === 'fair' ? 'selected' : '' ?>>Fair</option>
                        <option value="poor" <?= $quality_filter === 'poor' ? 'selected' : '' ?>>Poor</option>
                    </select>
                </div>
                <div class="d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-filter"></i> Apply
                    </button>
                    <a href="gallery.php" class="btn btn-outline-secondary w-100">Reset</a>
                </div>
                <input type="hidden" name="view" value="<?= htmlspecialchars($view_mode) ?>">
            </form>
        </div>
    </section>

    <section class="tb-panel">
        <div class="tb-panel__header">
            <h4><?= number_format($total_records) ?> reviewed image<?= $total_records === 1 ? '' : 's' ?></h4>
        </div>
        <div class="tb-panel__body">
            <?php if (!$labels): ?>
                <div class="text-center py-5">
                    <i class="fas fa-images fa-3x mb-3 text-muted"></i>
                    <h5>No reviewed labels found</h5>
                    <p class="mb-0">Try adjusting the filters or review more submitted labels.</p>
                </div>
            <?php elseif ($view_mode === 'grid'): ?>
                <div class="tb-gallery-grid">
                    <?php foreach ($labels as $label): ?>
                        <?php $preview = galleryImageUrl($label['thumbnail_path'] ?: $label['filepath']); ?>
                        <?php $full = galleryImageUrl($label['filepath']); ?>
                        <article class="tb-image-card">
                            <div class="tb-image-card__media">
                                <img src="<?= htmlspecialchars($preview) ?>" alt="Approved TB field" onclick="window.open('<?= htmlspecialchars($full) ?>', '_blank')">
                            </div>
                            <div class="tb-image-card__body">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div>
                                        <h6 class="mb-1"><?= htmlspecialchars($label['lab_number'] ?: 'Lab number missing') ?></h6>
                                        <p class="mb-0"><?= htmlspecialchars($label['slide_code']) ?> | Field <?= (int) $label['field_number'] ?></p>
                                    </div>
                                    <span class="tb-status-pill <?= $label['label'] === 'positive' ? 'tb-status-pill--danger' : 'tb-status-pill--success' ?>">
                                        <?= strtoupper($label['label']) ?>
                                    </span>
                                </div>
                                <div class="d-flex flex-wrap gap-2 mt-3">
                                    <?php if ($label['grade']): ?>
                                    <span class="badge bg-light text-dark"><?= htmlspecialchars($label['grade']) ?></span>
                                    <?php endif; ?>
                                    <span class="badge bg-light text-dark"><?= ucfirst($label['image_quality']) ?> quality</span>
                                    <span class="badge bg-light text-dark"><?= ucfirst($label['labeling_confidence']) ?> confidence</span>
                                </div>
                                <div class="tb-image-card__meta">
                                    <span>Labeler: <?= htmlspecialchars($label['labeler_username'] ?? 'Unknown') ?></span>
                                    <span><?= date('d M Y', strtotime($label['verified_at'])) ?></span>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Preview</th>
                                <th>Lab Number</th>
                                <th>Slide</th>
                                <th>Label</th>
                                <th>Quality</th>
                                <th>Confidence</th>
                                <th>Approved</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($labels as $label): ?>
                                <?php $preview = galleryImageUrl($label['thumbnail_path'] ?: $label['filepath']); ?>
                                <?php $full = galleryImageUrl($label['filepath']); ?>
                                <tr>
                                    <td><img src="<?= htmlspecialchars($preview) ?>" alt="Preview" style="width:72px;height:72px;object-fit:cover;border-radius:12px;cursor:pointer;" onclick="window.open('<?= htmlspecialchars($full) ?>', '_blank')"></td>
                                    <td><?= htmlspecialchars($label['lab_number'] ?: 'Not recorded') ?></td>
                                    <td><?= htmlspecialchars($label['slide_code']) ?> | Field <?= (int) $label['field_number'] ?></td>
                                    <td>
                                        <span class="tb-status-pill <?= $label['label'] === 'positive' ? 'tb-status-pill--danger' : 'tb-status-pill--success' ?>">
                                            <?= strtoupper($label['label']) ?>
                                        </span>
                                    </td>
                                    <td><?= ucfirst($label['image_quality']) ?></td>
                                    <td><?= ucfirst($label['labeling_confidence']) ?></td>
                                    <td><?= date('d M Y H:i', strtotime($label['verified_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ($total_pages > 1): ?>
                <div class="tb-pagination">
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <a href="?<?= htmlspecialchars(http_build_query(array_filter($base_query + ['view' => $view_mode, 'page' => $i]))) ?>" class="<?= $i === $page ? 'active' : '' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php require_once '../../includes/footer.php'; ?>
