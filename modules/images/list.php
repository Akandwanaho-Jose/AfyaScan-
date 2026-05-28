<?php
/**
 * Microscopy Image Registry - AfyaScan AI
 */

$pageTitle = "Microscopy Images";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

$filter_slide = intval($_GET['slide_id'] ?? 0);
$filter_status = sanitize($_GET['status'] ?? '');
$filter_quality = sanitize($_GET['quality'] ?? '');
$search = sanitize($_GET['search'] ?? '');

$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 12;
$offset = ($page - 1) * $per_page;

$where_conditions = ["COALESCE(i.is_active, 1) = 1"];
$params = [];
$param_types = '';

if ($filter_slide > 0) {
    $where_conditions[] = "i.slide_id = ?";
    $params[] = $filter_slide;
    $param_types .= 'i';
}

if ($filter_status !== '') {
    $where_conditions[] = "i.status = ?";
    $params[] = $filter_status;
    $param_types .= 's';
}

if ($filter_quality !== '') {
    $where_conditions[] = "i.overall_quality = ?";
    $params[] = $filter_quality;
    $param_types .= 's';
}

if ($search !== '') {
    $where_conditions[] = "(s.slide_code LIKE ? OR s.lab_number LIKE ? OR p.patient_number LIKE ? OR p.first_name LIKE ? OR p.surname LIKE ? OR i.filename LIKE ?)";
    $search_term = "%{$search}%";
    array_push($params, $search_term, $search_term, $search_term, $search_term, $search_term, $search_term);
    $param_types .= 'ssssss';
}

$where_clause = "WHERE " . implode(" AND ", $where_conditions);

$count_query = "SELECT COUNT(*) as total
                FROM images i
                LEFT JOIN slides s ON i.slide_id = s.slide_id
                LEFT JOIN patients p ON s.patient_id = p.patient_id
                {$where_clause}";

if ($params) {
    $count_stmt = $conn->prepare($count_query);
    $count_stmt->bind_param($param_types, ...$params);
    $count_stmt->execute();
    $total_records = (int) $count_stmt->get_result()->fetch_assoc()['total'];
    $count_stmt->close();
} else {
    $total_records = (int) $conn->query($count_query)->fetch_assoc()['total'];
}

$total_pages = (int) ceil($total_records / $per_page);

$query = "SELECT
            i.*,
            s.slide_code,
            s.lab_number,
            s.sample_type,
            p.first_name,
            p.surname,
            p.patient_number,
            u.username as uploaded_by_name,
            (SELECT COUNT(*) FROM ai_results ar WHERE ar.slide_id = i.slide_id AND ar.inference_failed = 0) as ai_result_count
          FROM images i
          LEFT JOIN slides s ON i.slide_id = s.slide_id
          LEFT JOIN patients p ON s.patient_id = p.patient_id
          LEFT JOIN users u ON i.uploaded_by = u.user_id
          {$where_clause}
          ORDER BY i.uploaded_at DESC
          LIMIT ? OFFSET ?";

$query_params = $params;
$query_types = $param_types . 'ii';
$query_params[] = $per_page;
$query_params[] = $offset;

$stmt = $conn->prepare($query);
$stmt->bind_param($query_types, ...$query_params);
$stmt->execute();
$images = $stmt->get_result();

$slides = $conn->query("SELECT slide_id, slide_code FROM slides WHERE COALESCE(is_active, 1) = 1 ORDER BY created_at DESC LIMIT 80");

$stats = [
    'total' => (int) $conn->query("SELECT COUNT(*) as cnt FROM images WHERE COALESCE(is_active, 1) = 1")->fetch_assoc()['cnt'],
    'uploaded' => (int) $conn->query("SELECT COUNT(*) as cnt FROM images WHERE COALESCE(is_active, 1) = 1 AND status = 'uploaded'")->fetch_assoc()['cnt'],
    'ready_for_ai' => (int) $conn->query("SELECT COUNT(*) as cnt FROM images WHERE COALESCE(is_active, 1) = 1 AND status IN ('ready_for_ai', 'ai_analyzed')")->fetch_assoc()['cnt'],
    'ai_analyzed' => (int) $conn->query("SELECT COUNT(*) as cnt FROM images WHERE COALESCE(is_active, 1) = 1 AND status = 'ai_analyzed'")->fetch_assoc()['cnt'],
];

$active_filters = $filter_slide > 0 || $filter_status !== '' || $filter_quality !== '' || $search !== '';

function imageRegistryDate($value, string $format = 'M j, Y H:i'): string {
    if ($value === null || $value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
        return 'Not recorded';
    }

    $timestamp = strtotime((string) $value);
    if ($timestamp === false || (int) date('Y', $timestamp) < 1900) {
        return 'Not recorded';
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

require_once '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">Microscopy image registry</div>
            <h1>Microscopy Images</h1>
            <p>Review uploaded microscopy fields, quality status, specimen links, and AI-assisted screening readiness.</p>
        </div>
        <div class="afya-command-actions">
            <?php if (hasPermission('images', 'create')): ?>
            <a href="upload.php" class="btn btn-primary">
                <i class="fas fa-upload"></i> Upload Images
            </a>
            <?php endif; ?>
        </div>
    </section>

    <section class="afya-kpi-grid afya-kpi-grid--four">
        <a class="afya-kpi" href="list.php">
            <span class="afya-kpi__icon"><i class="fas fa-images"></i></span>
            <span class="afya-kpi__label">Total Images</span>
            <strong><?= number_format($stats['total']) ?></strong>
            <small><?= $active_filters ? 'All platform images' : 'Uploaded fields' ?></small>
        </a>
        <a class="afya-kpi" href="?status=uploaded">
            <span class="afya-kpi__icon afya-kpi__icon--amber"><i class="fas fa-cloud-arrow-up"></i></span>
            <span class="afya-kpi__label">Uploaded</span>
            <strong><?= number_format($stats['uploaded']) ?></strong>
            <small>Awaiting next step</small>
        </a>
        <a class="afya-kpi" href="?status=ready_for_ai">
            <span class="afya-kpi__icon afya-kpi__icon--green"><i class="fas fa-robot"></i></span>
            <span class="afya-kpi__label">Ready</span>
            <strong><?= number_format($stats['ready_for_ai']) ?></strong>
            <small>Ready or analyzed</small>
        </a>
        <a class="afya-kpi" href="?status=ai_analyzed">
            <span class="afya-kpi__icon"><i class="fas fa-chart-line"></i></span>
            <span class="afya-kpi__label">Screened</span>
            <strong><?= number_format($stats['ai_analyzed']) ?></strong>
            <small>AI-assisted screening run</small>
        </a>
    </section>

    <section class="afya-panel">
        <div class="afya-panel__header">
            <div>
                <h2>Find Images</h2>
                <p>Search by specimen, lab number, patient, file name, quality, or processing status.</p>
            </div>
            <?php if ($active_filters): ?>
            <a href="list.php" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-rotate-left"></i> Clear
            </a>
            <?php endif; ?>
        </div>
        <form method="GET" class="afya-filter-bar afya-filter-bar--images">
            <div class="afya-filter-field afya-filter-field--wide">
                <label for="search">Search</label>
                <input type="text" id="search" name="search" class="form-control"
                       placeholder="Specimen, patient, lab number, or file"
                       value="<?= htmlspecialchars($search) ?>">
            </div>
            <div class="afya-filter-field">
                <label for="slide_id">Specimen</label>
                <select id="slide_id" name="slide_id" class="form-select">
                    <option value="">All Specimens</option>
                    <?php while ($slide = $slides->fetch_assoc()): ?>
                        <option value="<?= (int) $slide['slide_id'] ?>" <?= $filter_slide === (int) $slide['slide_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($slide['slide_code']) ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="afya-filter-field">
                <label for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All Statuses</option>
                    <option value="uploaded" <?= $filter_status === 'uploaded' ? 'selected' : '' ?>>Uploaded</option>
                    <option value="quality_checked" <?= $filter_status === 'quality_checked' ? 'selected' : '' ?>>Quality Checked</option>
                    <option value="ready_for_ai" <?= $filter_status === 'ready_for_ai' ? 'selected' : '' ?>>Ready for AI</option>
                    <option value="ai_analyzed" <?= $filter_status === 'ai_analyzed' ? 'selected' : '' ?>>AI Analyzed</option>
                    <option value="reviewed" <?= $filter_status === 'reviewed' ? 'selected' : '' ?>>Reviewed</option>
                </select>
            </div>
            <div class="afya-filter-field">
                <label for="quality">Quality</label>
                <select id="quality" name="quality" class="form-select">
                    <option value="">All Quality</option>
                    <option value="excellent" <?= $filter_quality === 'excellent' ? 'selected' : '' ?>>Excellent</option>
                    <option value="good" <?= $filter_quality === 'good' ? 'selected' : '' ?>>Good</option>
                    <option value="acceptable" <?= $filter_quality === 'acceptable' ? 'selected' : '' ?>>Acceptable</option>
                    <option value="poor" <?= $filter_quality === 'poor' ? 'selected' : '' ?>>Poor</option>
                    <option value="reject" <?= $filter_quality === 'reject' ? 'selected' : '' ?>>Reject</option>
                </select>
            </div>
            <div class="afya-filter-actions">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-filter"></i> Apply
                </button>
            </div>
        </form>
    </section>

    <section class="afya-panel">
        <div class="afya-panel__header">
            <div>
                <h2>Image Records</h2>
                <p>Showing <?= number_format($images ? $images->num_rows : 0) ?> of <?= number_format($total_records) ?> matching image records.</p>
            </div>
        </div>

        <?php if ($images && $images->num_rows > 0): ?>
        <div class="afya-image-registry-grid">
            <?php while ($image = $images->fetch_assoc()): ?>
                <?php $thumb = $image['thumbnail_path'] ?: $image['filepath']; ?>
                <article class="afya-image-card">
                    <a href="view.php?id=<?= (int) $image['image_id'] ?>" class="afya-image-card__media">
                        <img src="/AI_TB/<?= htmlspecialchars($thumb) ?>"
                             alt="<?= htmlspecialchars($image['filename']) ?>"
                             onerror="this.style.display='none'; this.nextElementSibling.style.display='grid';">
                        <span style="display:none;"><i class="fas fa-image"></i></span>
                    </a>
                    <div class="afya-image-card__body">
                        <div class="afya-image-card__topline">
                            <span class="afya-status-chip"><?= htmlspecialchars(imageStatusLabel($image['status'] ?: 'uploaded')) ?></span>
                            <?php if (!empty($image['overall_quality'])): ?>
                                <span class="afya-status-chip"><?= htmlspecialchars(ucfirst($image['overall_quality'])) ?></span>
                            <?php endif; ?>
                        </div>
                        <h3>
                            <a href="view.php?id=<?= (int) $image['image_id'] ?>">
                                <?= htmlspecialchars($image['slide_code'] ?: 'Unlinked specimen') ?>
                            </a>
                        </h3>
                        <div class="afya-mini-stack">
                            <span><i class="fas fa-user"></i> <?= htmlspecialchars(trim(($image['first_name'] ?? '') . ' ' . ($image['surname'] ?? '')) ?: 'Patient not recorded') ?></span>
                            <span><i class="fas fa-microscope"></i> <?= htmlspecialchars($image['magnification'] ?: 'Magnification not recorded') ?><?= $image['field_number'] ? ' | Field ' . (int) $image['field_number'] : '' ?></span>
                            <span><i class="fas fa-clock"></i> <?= imageRegistryDate($image['uploaded_at']) ?></span>
                            <span><i class="fas fa-robot"></i> <?= (int) $image['ai_result_count'] ?> AI-assisted result<?= (int) $image['ai_result_count'] === 1 ? '' : 's' ?></span>
                        </div>
                    </div>
                    <div class="afya-image-card__actions">
                        <a href="view.php?id=<?= (int) $image['image_id'] ?>" class="btn btn-sm btn-outline-primary">View</a>
                        <?php if (hasPermission('labelling', 'create') && $image['status'] === 'ready_for_ai'): ?>
                            <a href="../labelling/label.php?id=<?= (int) $image['image_id'] ?>" class="btn btn-sm btn-outline-success">Label</a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endwhile; ?>
        </div>
        <?php else: ?>
            <div class="afya-empty-state">
                <i class="fas fa-images"></i>
                <strong>No images found</strong>
                <span><?= $active_filters ? 'No image records match the current filters.' : 'Upload microscopy images to begin AI-assisted screening.' ?></span>
                <?php if (hasPermission('images', 'create')): ?>
                    <a href="upload.php" class="btn btn-primary">Upload Images</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($total_pages > 1): ?>
    <nav class="tb-pagination" aria-label="Image pagination">
        <?php if ($page > 1): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">Previous</a>
        <?php endif; ?>
        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
            <a class="<?= $i === $page ? 'active' : '' ?>" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
        <?php endfor; ?>
        <?php if ($page < $total_pages): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">Next</a>
        <?php endif; ?>
    </nav>
    <?php endif; ?>
</div>

<?php require_once '../../includes/footer.php'; ?>
