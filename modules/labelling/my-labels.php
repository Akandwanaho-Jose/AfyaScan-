<?php
/**
 * TB AI Platform - My Labels
 */

$pageTitle = "My Labels";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

$user_id = $_SESSION['user_id'];

function myLabelImageUrl($path) {
    return '/AI_TB/' . ltrim((string) $path, '/');
}

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : '';
$label_filter = isset($_GET['label']) ? sanitize($_GET['label']) : '';
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';

$where_conditions = ["l.labeled_by = ?", "COALESCE(l.is_active, 1) = 1"];
$params = [$user_id];
$types = "i";

if ($status_filter && in_array($status_filter, ['pending', 'needs_review', 'approved', 'rejected'], true)) {
    $where_conditions[] = "l.verification_status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

if ($label_filter && in_array($label_filter, ['positive', 'negative'], true)) {
    $where_conditions[] = "l.label = ?";
    $params[] = $label_filter;
    $types .= "s";
}

if ($search !== '') {
    $where_conditions[] = "(p.patient_number LIKE ? OR s.slide_code LIKE ? OR s.lab_number LIKE ?)";
    $search_value = '%' . $search . '%';
    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;
    $types .= "sss";
}

$where_clause = implode(" AND ", $where_conditions);

$count_sql = "
    SELECT COUNT(*) as total
    FROM labels l
    JOIN images i ON l.image_id = i.image_id
    JOIN slides s ON i.slide_id = s.slide_id
    JOIN patients p ON s.patient_id = p.patient_id
    WHERE $where_clause
";
$stmt = $conn->prepare($count_sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$total_records = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
$stmt->close();

$total_pages = max(1, (int) ceil($total_records / $per_page));

$sql = "
    SELECT
        l.label_id,
        l.image_id,
        l.label,
        l.grade,
        l.image_quality,
        l.bacilli_count,
        l.labeling_confidence,
        l.verification_status,
        l.labeled_at,
        l.verified_at,
        i.filepath,
        i.thumbnail_path,
        i.field_number,
        s.slide_code,
        s.lab_number,
        u.username as verified_by_name
    FROM labels l
    JOIN images i ON l.image_id = i.image_id
    JOIN slides s ON i.slide_id = s.slide_id
    JOIN patients p ON s.patient_id = p.patient_id
    LEFT JOIN users u ON l.verified_by = u.user_id
    WHERE $where_clause
    ORDER BY l.labeled_at DESC
    LIMIT ? OFFSET ?
";
$stmt = $conn->prepare($sql);
$query_params = $params;
$query_types = $types . "ii";
$query_params[] = $per_page;
$query_params[] = $offset;
$stmt->bind_param($query_types, ...$query_params);
$stmt->execute();
$labels = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stats_stmt = $conn->prepare("
    SELECT
        COUNT(*) as total,
        SUM(CASE WHEN verification_status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN verification_status = 'approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN verification_status = 'rejected' THEN 1 ELSE 0 END) as rejected
    FROM labels
    WHERE labeled_by = ? AND COALESCE(is_active, 1) = 1
");
$stats_stmt->bind_param("i", $user_id);
$stats_stmt->execute();
$stats = $stats_stmt->get_result()->fetch_assoc();
$stats_stmt->close();

require_once '../../includes/header.php';
?>

<div class="container-fluid mt-4 tb-workflow-shell">
    <section class="tb-page-hero">
        <div class="tb-page-hero__eyebrow">
            <i class="fas fa-pen-to-square"></i>
            My Labels
        </div>
        <h2>Your Submitted Label Work</h2>
        <p>
            Track what you have labeled, what is waiting for review, and what needs revision. Use the label queue for new work and return here to monitor status.
        </p>
        <div class="tb-page-hero__actions">
            <a href="unlabeled-images.php" class="btn btn-primary">
                <i class="fas fa-list-check"></i> Open Label Queue
            </a>
            <a href="gallery.php" class="btn btn-outline-primary">
                <i class="fas fa-images"></i> Approved Gallery
            </a>
        </div>
    </section>

    <section class="tb-kpi-grid">
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['total'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">Total labels</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['pending'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">Pending review</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['approved'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">Approved</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['rejected'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">Rejected</div>
        </div>
    </section>

    <section class="tb-panel">
        <div class="tb-panel__header">
            <h4>Filter My Labels</h4>
        </div>
        <div class="tb-panel__body">
            <form method="GET" class="tb-filter-grid">
                <div>
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">All statuses</option>
                        <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="needs_review" <?= $status_filter === 'needs_review' ? 'selected' : '' ?>>Draft</option>
                        <option value="approved" <?= $status_filter === 'approved' ? 'selected' : '' ?>>Approved</option>
                        <option value="rejected" <?= $status_filter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                    </select>
                </div>
                <div>
                    <label class="form-label">Label</label>
                    <select name="label" class="form-select">
                        <option value="">All labels</option>
                        <option value="positive" <?= $label_filter === 'positive' ? 'selected' : '' ?>>Positive</option>
                        <option value="negative" <?= $label_filter === 'negative' ? 'selected' : '' ?>>Negative</option>
                    </select>
                </div>
                <div>
                    <label class="form-label">Search</label>
                    <input type="text" name="search" class="form-control" value="<?= htmlspecialchars($search) ?>" placeholder="Lab number or slide">
                </div>
                <div class="d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary w-100">Apply</button>
                    <a href="my-labels.php" class="btn btn-outline-secondary w-100">Reset</a>
                </div>
            </form>
        </div>
    </section>

    <section class="tb-panel">
        <div class="tb-panel__header">
            <h4><?= number_format($total_records) ?> matching label<?= $total_records === 1 ? '' : 's' ?></h4>
        </div>
        <div class="tb-panel__body">
            <?php if (!$labels): ?>
                <div class="text-center py-5">
                    <i class="fas fa-tags fa-3x mb-3 text-muted"></i>
                    <h5>No labels found</h5>
                    <p class="mb-3">You have not created any labels matching the current filters.</p>
                    <a href="unlabeled-images.php" class="btn btn-primary">Start Labelling</a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Preview</th>
                                <th>Lab Number</th>
                                <th>Slide / Field</th>
                                <th>Label</th>
                                <th>Quality</th>
                                <th>Status</th>
                                <th>Labeled</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($labels as $label): ?>
                                <?php $preview = myLabelImageUrl($label['thumbnail_path'] ?: $label['filepath']); ?>
                                <tr>
                                    <td>
                                        <img src="<?= htmlspecialchars($preview) ?>" alt="Preview" style="width:72px;height:72px;object-fit:cover;border-radius:12px;" onerror="this.src='/AI_TB/assets/images/no-image.png';">
                                    </td>
                                    <td><?= htmlspecialchars($label['lab_number'] ?: 'Not recorded') ?></td>
                                    <td>
                                        <?= htmlspecialchars($label['slide_code']) ?> | Field <?= (int) $label['field_number'] ?>
                                        <?php if (!empty($label['lab_number'])): ?>
                                        <br><small><?= htmlspecialchars($label['lab_number']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="tb-status-pill <?= $label['label'] === 'positive' ? 'tb-status-pill--danger' : 'tb-status-pill--success' ?>">
                                            <?= strtoupper($label['label']) ?>
                                        </span>
                                        <?php if ($label['grade']): ?>
                                        <br><small><?= htmlspecialchars($label['grade']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= $label['image_quality'] ? ucfirst($label['image_quality']) : '-' ?></td>
                                    <td>
                                        <?php
                                        $status_class = [
                                            'pending' => 'tb-status-pill--warning',
                                            'needs_review' => 'tb-status-pill--info',
                                            'approved' => 'tb-status-pill--success',
                                            'rejected' => 'tb-status-pill--danger'
                                        ][$label['verification_status']] ?? 'tb-status-pill--info';
                                        ?>
                                        <span class="tb-status-pill <?= $status_class ?>">
                                            <?= ucfirst(str_replace('_', ' ', $label['verification_status'])) ?>
                                        </span>
                                        <?php if (!empty($label['verified_at'])): ?>
                                        <br><small><?= htmlspecialchars($label['verified_by_name'] ?? 'Reviewer') ?>, <?= date('d M Y', strtotime($label['verified_at'])) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= date('d M Y H:i', strtotime($label['labeled_at'])) ?></td>
                                    <td>
                                        <a href="label.php?id=<?= (int) $label['image_id'] ?>" class="btn btn-sm btn-outline-primary">
                                            View
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                    <div class="tb-pagination">
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <a href="?<?= htmlspecialchars(http_build_query(array_filter([
                                'page' => $i,
                                'status' => $status_filter,
                                'label' => $label_filter,
                                'search' => $search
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
