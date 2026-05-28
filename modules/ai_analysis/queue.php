<?php
/**
 * AI Screening Queue - AfyaScan AI
 */

$pageTitle = "Screening Queue";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();
requirePermission('ai_analysis', 'read');

$search = trim(get('search', ''));
$statusFilter = get('status', '');
$districtFilter = get('district', '');
$facilityFilter = get('facility', '');
$page = max(1, (int) get('page', 1));
$perPage = 18;
$offset = ($page - 1) * $perPage;

if (!in_array($statusFilter, ['', 'uploaded', 'quality_checked', 'ready_for_ai'], true)) {
    $statusFilter = '';
}

$where = ["i.status IN ('uploaded', 'quality_checked', 'ready_for_ai')"];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = "(s.slide_code LIKE ? OR s.lab_number LIKE ? OR p.patient_number LIKE ? OR i.filename LIKE ?)";
    $term = '%' . $search . '%';
    array_push($params, $term, $term, $term, $term);
    $types .= 'ssss';
}

if ($statusFilter !== '') {
    $where[] = "i.status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

if ($districtFilter !== '') {
    if ($districtFilter === 'Not recorded') {
        $where[] = "(p.district IS NULL OR TRIM(p.district) = '')";
    } else {
        $where[] = "p.district = ?";
        $params[] = $districtFilter;
        $types .= 's';
    }
}

if ($facilityFilter !== '') {
    if ($facilityFilter === 'Not recorded') {
        $where[] = "(p.hospital IS NULL OR TRIM(p.hospital) = '')";
    } else {
        $where[] = "p.hospital = ?";
        $params[] = $facilityFilter;
        $types .= 's';
    }
}

$whereSql = implode(' AND ', $where);

$countSql = "
    SELECT COUNT(*) AS total
    FROM images i
    JOIN slides s ON i.slide_id = s.slide_id
    LEFT JOIN patients p ON s.patient_id = p.patient_id
    WHERE {$whereSql}
";
$countStmt = $conn->prepare($countSql);
if ($params) {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$totalRecords = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
$countStmt->close();
$totalPages = max(1, (int) ceil($totalRecords / $perPage));

$sql = "
    SELECT
        i.image_id,
        i.field_number,
        i.filename,
        i.thumbnail_path,
        i.filepath,
        i.status,
        i.uploaded_at,
        i.magnification,
        s.slide_code,
        s.lab_number,
        p.patient_number,
        COALESCE(NULLIF(TRIM(p.district), ''), 'Not recorded') AS district,
        COALESCE(NULLIF(TRIM(p.hospital), ''), 'Not recorded') AS facility,
        CONCAT(COALESCE(p.first_name, ''), ' ', COALESCE(p.surname, '')) AS patient_name
    FROM images i
    JOIN slides s ON i.slide_id = s.slide_id
    LEFT JOIN patients p ON s.patient_id = p.patient_id
    WHERE {$whereSql}
    ORDER BY i.uploaded_at DESC, i.image_id DESC
    LIMIT ? OFFSET ?
";
$stmt = $conn->prepare($sql);
$queryParams = $params;
$queryTypes = $types . 'ii';
$queryParams[] = $perPage;
$queryParams[] = $offset;
$stmt->bind_param($queryTypes, ...$queryParams);
$stmt->execute();
$queueImages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stats = [
    'total_ready' => (int) ($conn->query("SELECT COUNT(*) AS cnt FROM images WHERE status IN ('uploaded', 'quality_checked', 'ready_for_ai')")->fetch_assoc()['cnt'] ?? 0),
    'ready_for_ai' => (int) ($conn->query("SELECT COUNT(*) AS cnt FROM images WHERE status = 'ready_for_ai'")->fetch_assoc()['cnt'] ?? 0),
    'uploaded' => (int) ($conn->query("SELECT COUNT(*) AS cnt FROM images WHERE status = 'uploaded'")->fetch_assoc()['cnt'] ?? 0),
    'quality_checked' => (int) ($conn->query("SELECT COUNT(*) AS cnt FROM images WHERE status = 'quality_checked'")->fetch_assoc()['cnt'] ?? 0),
];

$districtOptions = $conn->query("
    SELECT COALESCE(NULLIF(TRIM(district), ''), 'Not recorded') AS district
    FROM patients
    GROUP BY COALESCE(NULLIF(TRIM(district), ''), 'Not recorded')
    ORDER BY district
");
$facilityOptions = $conn->query("
    SELECT COALESCE(NULLIF(TRIM(hospital), ''), 'Not recorded') AS facility
    FROM patients
    GROUP BY COALESCE(NULLIF(TRIM(hospital), ''), 'Not recorded')
    ORDER BY facility
");

function queueImageUrl($path): string {
    return '/AI_TB/' . ltrim((string) $path, '/');
}

require_once '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">AI-assisted screening queue</div>
            <h1>Images Ready for Screening</h1>
            <p>Manage microscopy images waiting for preliminary AI-assisted screening without crowding the main dashboard.</p>
        </div>
        <div class="afya-command-actions">
            <a href="/AI_TB/modules/dashboard/index.php" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left"></i> Dashboard
            </a>
            <a href="/AI_TB/modules/images/upload.php" class="btn btn-primary">
                <i class="fas fa-upload"></i> Upload Images
            </a>
        </div>
    </section>

    <section class="afya-kpi-grid afya-kpi-grid--four">
        <div class="afya-kpi">
            <span class="afya-kpi__icon"><i class="fas fa-images"></i></span>
            <span class="afya-kpi__label">Ready Queue</span>
            <strong><?= number_format($stats['total_ready']) ?></strong>
            <small>Images awaiting screening</small>
        </div>
        <div class="afya-kpi">
            <span class="afya-kpi__icon afya-kpi__icon--green"><i class="fas fa-robot"></i></span>
            <span class="afya-kpi__label">Ready for AI</span>
            <strong><?= number_format($stats['ready_for_ai']) ?></strong>
            <small>Marked ready</small>
        </div>
        <div class="afya-kpi">
            <span class="afya-kpi__icon"><i class="fas fa-cloud-arrow-up"></i></span>
            <span class="afya-kpi__label">Uploaded</span>
            <strong><?= number_format($stats['uploaded']) ?></strong>
            <small>Fresh uploads</small>
        </div>
        <div class="afya-kpi">
            <span class="afya-kpi__icon afya-kpi__icon--amber"><i class="fas fa-check-double"></i></span>
            <span class="afya-kpi__label">Quality Checked</span>
            <strong><?= number_format($stats['quality_checked']) ?></strong>
            <small>Checked before screening</small>
        </div>
    </section>

    <section class="afya-panel">
        <div class="afya-panel__header">
            <div>
                <h2>Queue Filters</h2>
                <p>Find images by specimen, patient, facility, district, or queue status.</p>
            </div>
        </div>
        <form method="GET" class="afya-filter-bar afya-filter-bar--queue">
            <div class="afya-filter-field">
                <label for="search">Search</label>
                <input id="search" type="text" name="search" class="form-control" value="<?= htmlspecialchars($search) ?>" placeholder="Specimen, lab number, patient, filename">
            </div>
            <div class="afya-filter-field">
                <label for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    <option value="uploaded" <?= $statusFilter === 'uploaded' ? 'selected' : '' ?>>Uploaded</option>
                    <option value="quality_checked" <?= $statusFilter === 'quality_checked' ? 'selected' : '' ?>>Quality checked</option>
                    <option value="ready_for_ai" <?= $statusFilter === 'ready_for_ai' ? 'selected' : '' ?>>Ready for AI</option>
                </select>
            </div>
            <div class="afya-filter-field">
                <label for="district">District</label>
                <select id="district" name="district" class="form-select">
                    <option value="">All districts</option>
                    <?php while ($row = $districtOptions->fetch_assoc()): ?>
                    <option value="<?= htmlspecialchars($row['district']) ?>" <?= $districtFilter === $row['district'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($row['district']) ?>
                    </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="afya-filter-field">
                <label for="facility">Facility</label>
                <select id="facility" name="facility" class="form-select">
                    <option value="">All facilities</option>
                    <?php while ($row = $facilityOptions->fetch_assoc()): ?>
                    <option value="<?= htmlspecialchars($row['facility']) ?>" <?= $facilityFilter === $row['facility'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($row['facility']) ?>
                    </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="afya-filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Apply</button>
                <a href="queue.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </section>

    <section class="afya-panel">
        <div class="afya-panel__header">
            <div>
                <h2><?= number_format($totalRecords) ?> queue image<?= $totalRecords === 1 ? '' : 's' ?></h2>
                <p>Showing <?= number_format(count($queueImages)) ?> image<?= count($queueImages) === 1 ? '' : 's' ?> on this page.</p>
            </div>
        </div>
        <?php if ($queueImages): ?>
        <div class="afya-image-registry-grid">
            <?php foreach ($queueImages as $image): ?>
            <?php $preview = queueImageUrl($image['thumbnail_path'] ?: $image['filepath']); ?>
            <article class="afya-image-card">
                <a class="afya-image-card__media" href="/AI_TB/modules/images/view.php?id=<?= (int) $image['image_id'] ?>">
                    <img src="<?= htmlspecialchars($preview) ?>" alt="Microscopy image" onerror="this.src='/AI_TB/assets/images/no-image.png';">
                </a>
                <div class="afya-image-card__body">
                    <div class="afya-image-card__topline">
                        <span class="afya-pill afya-pill--indeterminate"><?= htmlspecialchars(str_replace('_', ' ', ucfirst($image['status']))) ?></span>
                    </div>
                    <h3>
                        <a href="/AI_TB/modules/images/view.php?id=<?= (int) $image['image_id'] ?>">
                            <?= htmlspecialchars($image['slide_code']) ?>
                        </a>
                    </h3>
                    <div class="afya-mini-stack">
                        <span><?= htmlspecialchars($image['lab_number'] ?: 'Lab number missing') ?> | Field <?= (int) $image['field_number'] ?></span>
                        <span><?= htmlspecialchars($image['patient_number'] ?: 'Patient pending') ?></span>
                        <span><?= htmlspecialchars($image['district']) ?> | <?= htmlspecialchars($image['facility']) ?></span>
                    </div>
                </div>
                <div class="afya-image-card__actions">
                    <a href="/AI_TB/modules/ai_analysis/run.php?image_id=<?= (int) $image['image_id'] ?>" class="btn btn-primary btn-sm">
                        <i class="fas fa-play"></i> Run
                    </a>
                    <a href="/AI_TB/modules/images/view.php?id=<?= (int) $image['image_id'] ?>" class="btn btn-outline-primary btn-sm">
                        View
                    </a>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php if ($totalPages > 1): ?>
        <div class="tb-pagination">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <?php
                    $query = array_filter([
                        'page' => $i,
                        'search' => $search,
                        'status' => $statusFilter,
                        'district' => $districtFilter,
                        'facility' => $facilityFilter,
                    ]);
                ?>
                <a href="?<?= htmlspecialchars(http_build_query($query)) ?>" class="<?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
        <?php else: ?>
            <div class="afya-empty-state">
                <i class="fas fa-check-circle"></i>
                <strong>No images are waiting for screening</strong>
                <span>Try changing the filters or upload new microscopy images.</span>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require_once '../../includes/footer.php'; ?>
