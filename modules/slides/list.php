<?php
/**
 * Specimen Registry - AfyaScan AI
 */

$pageTitle = "Specimen Registry";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

$records_per_page = 20;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $records_per_page;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$sample_type_filter = isset($_GET['sample_type']) ? trim($_GET['sample_type']) : '';
$sample_quality_filter = isset($_GET['sample_quality']) ? trim($_GET['sample_quality']) : '';
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';
$date_from = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';

$where_clauses = ["COALESCE(s.is_active, 1) = 1"];
$params = [];
$types = '';

if (!empty($search)) {
    $search = sanitize($search);
    $where_clauses[] = "(s.slide_code LIKE ? OR s.lab_number LIKE ?
                        OR p.patient_number LIKE ? OR p.first_name LIKE ? OR p.surname LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, $search_param]);
    $types .= 'sssss';
}

if (!empty($sample_type_filter)) {
    $sample_type_filter = sanitize($sample_type_filter);
    $where_clauses[] = "s.sample_type = ?";
    $params[] = $sample_type_filter;
    $types .= 's';
}

if (!empty($sample_quality_filter)) {
    $sample_quality_filter = sanitize($sample_quality_filter);
    $where_clauses[] = "s.sample_quality = ?";
    $params[] = $sample_quality_filter;
    $types .= 's';
}

if (!empty($status_filter)) {
    $status_filter = sanitize($status_filter);
    $where_clauses[] = "s.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

if (!empty($date_from)) {
    $where_clauses[] = "s.collection_date >= ?";
    $params[] = $date_from;
    $types .= 's';
}

if (!empty($date_to)) {
    $where_clauses[] = "s.collection_date <= ?";
    $params[] = $date_to;
    $types .= 's';
}

$where_sql = implode(' AND ', $where_clauses);

$count_sql = "SELECT COUNT(*) as total
              FROM slides s
              LEFT JOIN patients p ON s.patient_id = p.patient_id
              WHERE $where_sql";

try {
    $count_stmt = $conn->prepare($count_sql);
    if (!empty($params)) {
        $count_stmt->bind_param($types, ...$params);
    }
    $count_stmt->execute();
    $total_records = (int) $count_stmt->get_result()->fetch_assoc()['total'];
    $total_pages = (int) ceil($total_records / $records_per_page);
} catch (Exception $e) {
    error_log("Error counting specimens: " . $e->getMessage());
    $total_records = 0;
    $total_pages = 0;
}

$sql = "SELECT
            s.slide_id,
            s.slide_code,
            s.lab_number,
            s.patient_id,
            s.collection_date,
            s.staining_date,
            s.sample_type,
            s.sample_quality,
            s.staining_method,
            s.smear_grade,
            s.status,
            s.created_at,
            p.patient_number,
            p.first_name,
            p.surname,
            p.age,
            p.sex,
            p.hiv_status,
            CONCAT(COALESCE(p.first_name, ''), ' ', COALESCE(p.surname, '')) as patient_name,
            (SELECT COUNT(*) FROM images WHERE slide_id = s.slide_id AND COALESCE(is_active, 1) = 1) as image_count,
            (SELECT COUNT(*) FROM microscopy_results WHERE slide_id = s.slide_id) as reading_count,
            (SELECT COUNT(*) FROM ai_results WHERE slide_id = s.slide_id) as ai_count
        FROM slides s
        LEFT JOIN patients p ON s.patient_id = p.patient_id
        WHERE $where_sql
        ORDER BY s.created_at DESC
        LIMIT ? OFFSET ?";

try {
    $stmt = $conn->prepare($sql);
    $query_params = $params;
    $query_types = $types . 'ii';
    $query_params[] = $records_per_page;
    $query_params[] = $offset;
    $stmt->bind_param($query_types, ...$query_params);
    $stmt->execute();
    $slides = $stmt->get_result();
} catch (Exception $e) {
    error_log("Error fetching specimens: " . $e->getMessage());
    $slides = null;
}

$quality_counts = ['excellent' => 0, 'good' => 0, 'fair' => 0, 'poor' => 0];
$quality_result = $conn->query("SELECT sample_quality, COUNT(*) AS cnt FROM slides GROUP BY sample_quality");
if ($quality_result) {
    while ($row = $quality_result->fetch_assoc()) {
        if (isset($quality_counts[$row['sample_quality']])) {
            $quality_counts[$row['sample_quality']] = (int) $row['cnt'];
        }
    }
}

$status_counts = ['pending' => 0, 'digitized' => 0, 'analyzed' => 0, 'reviewed' => 0];
$status_result = $conn->query("SELECT status, COUNT(*) AS cnt FROM slides WHERE COALESCE(is_active, 1) = 1 GROUP BY status");
if ($status_result) {
    while ($row = $status_result->fetch_assoc()) {
        if (isset($status_counts[$row['status']])) {
            $status_counts[$row['status']] = (int) $row['cnt'];
        }
    }
}

$active_filters = !empty($search) || !empty($sample_type_filter) || !empty($sample_quality_filter) || !empty($status_filter) || !empty($date_from) || !empty($date_to);

function specimenRegistryDate($value, string $format = 'M j, Y'): string {
    if ($value === null || $value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
        return 'Not recorded';
    }

    $timestamp = strtotime((string) $value);
    if ($timestamp === false || (int) date('Y', $timestamp) < 1900) {
        return 'Not recorded';
    }

    return date($format, $timestamp);
}

include '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">Specimen registry</div>
            <h1>Specimens</h1>
            <p>
                Track specimen records, lab numbers, sample quality, microscopy images,
                and AI-assisted screening progress.
            </p>
        </div>
        <div class="afya-command-actions">
            <?php if (hasPermission('slides', 'create')): ?>
            <a href="add.php" class="btn btn-primary">
                <i class="fas fa-vial"></i> Register Specimen
            </a>
            <?php endif; ?>
            <a href="export.php?<?= http_build_query($_GET) ?>" class="btn btn-outline-primary">
                <i class="fas fa-file-export"></i> Export
            </a>
        </div>
    </section>

    <section class="afya-kpi-grid afya-kpi-grid--four">
        <a class="afya-kpi" href="list.php">
            <span class="afya-kpi__icon"><i class="fas fa-vial"></i></span>
            <span class="afya-kpi__label">Total Specimens</span>
            <strong><?= number_format($total_records) ?></strong>
            <small><?= $active_filters ? 'Matching filters' : 'Registered records' ?></small>
        </a>
        <a class="afya-kpi" href="?status=pending">
            <span class="afya-kpi__icon afya-kpi__icon--amber"><i class="fas fa-clock"></i></span>
            <span class="afya-kpi__label">Pending</span>
            <strong><?= number_format($status_counts['pending']) ?></strong>
            <small>Awaiting next step</small>
        </a>
        <a class="afya-kpi" href="?status=analyzed">
            <span class="afya-kpi__icon afya-kpi__icon--green"><i class="fas fa-robot"></i></span>
            <span class="afya-kpi__label">Analyzed</span>
            <strong><?= number_format($status_counts['analyzed']) ?></strong>
            <small>AI-assisted screening run</small>
        </a>
        <a class="afya-kpi" href="?sample_quality=poor">
            <span class="afya-kpi__icon afya-kpi__icon--red"><i class="fas fa-triangle-exclamation"></i></span>
            <span class="afya-kpi__label">Poor Quality</span>
            <strong><?= number_format($quality_counts['poor']) ?></strong>
            <small>Needs attention</small>
        </a>
    </section>

    <section class="afya-panel">
        <div class="afya-panel__header">
            <div>
                <h2>Find Specimens</h2>
                <p>Search by specimen, patient, lab number, quality, status, or collection date.</p>
            </div>
            <?php if ($active_filters): ?>
            <a href="list.php" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-rotate-left"></i> Clear
            </a>
            <?php endif; ?>
        </div>
        <form method="GET" id="filterForm" class="afya-filter-bar afya-filter-bar--specimens">
            <div class="afya-filter-field afya-filter-field--wide">
                <label for="search">Search</label>
                <input type="text" id="search" name="search" class="form-control"
                       placeholder="Specimen code, patient, or lab number"
                       value="<?= htmlspecialchars($search) ?>">
            </div>
            <div class="afya-filter-field">
                <label for="sample_type">Sample Type</label>
                <select id="sample_type" name="sample_type" class="form-select">
                    <option value="">All Types</option>
                    <option value="sputum" <?= $sample_type_filter == 'sputum' ? 'selected' : '' ?>>Sputum</option>
                    <option value="induced_sputum" <?= $sample_type_filter == 'induced_sputum' ? 'selected' : '' ?>>Induced Sputum</option>
                    <option value="gastric_aspirate" <?= $sample_type_filter == 'gastric_aspirate' ? 'selected' : '' ?>>Gastric Aspirate</option>
                    <option value="other" <?= $sample_type_filter == 'other' ? 'selected' : '' ?>>Other</option>
                </select>
            </div>
            <div class="afya-filter-field">
                <label for="sample_quality">Quality</label>
                <select id="sample_quality" name="sample_quality" class="form-select">
                    <option value="">All Qualities</option>
                    <option value="excellent" <?= $sample_quality_filter == 'excellent' ? 'selected' : '' ?>>Excellent</option>
                    <option value="good" <?= $sample_quality_filter == 'good' ? 'selected' : '' ?>>Good</option>
                    <option value="fair" <?= $sample_quality_filter == 'fair' ? 'selected' : '' ?>>Fair</option>
                    <option value="poor" <?= $sample_quality_filter == 'poor' ? 'selected' : '' ?>>Poor</option>
                </select>
            </div>
            <div class="afya-filter-field">
                <label for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All Statuses</option>
                    <option value="pending" <?= $status_filter == 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="digitized" <?= $status_filter == 'digitized' ? 'selected' : '' ?>>Digitized</option>
                    <option value="analyzed" <?= $status_filter == 'analyzed' ? 'selected' : '' ?>>Analyzed</option>
                    <option value="reviewed" <?= $status_filter == 'reviewed' ? 'selected' : '' ?>>Reviewed</option>
                    <option value="adjudicated" <?= $status_filter == 'adjudicated' ? 'selected' : '' ?>>Adjudicated</option>
                    <option value="excluded" <?= $status_filter == 'excluded' ? 'selected' : '' ?>>Excluded</option>
                </select>
            </div>
            <div class="afya-filter-field">
                <label for="date_from">From</label>
                <input type="date" id="date_from" name="date_from" class="form-control" value="<?= htmlspecialchars($date_from) ?>">
            </div>
            <div class="afya-filter-field">
                <label for="date_to">To</label>
                <input type="date" id="date_to" name="date_to" class="form-control" value="<?= htmlspecialchars($date_to) ?>">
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
                <h2>Specimen Records</h2>
                <p>Showing <?= number_format($slides ? $slides->num_rows : 0) ?> of <?= number_format($total_records) ?> specimen records.</p>
            </div>
        </div>

        <?php if ($slides && $slides->num_rows > 0): ?>
        <div class="table-responsive">
            <table class="table afya-table align-middle">
                <thead>
                    <tr>
                        <th>Specimen</th>
                        <th>Patient</th>
                        <th>Sample</th>
                        <th>Collection Date</th>
                        <th>Quality</th>
                        <th>Status</th>
                        <th>Progress</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($slide = $slides->fetch_assoc()): ?>
                    <tr>
                        <td>
                            <div class="afya-record-title">
                                <strong><?= htmlspecialchars($slide['slide_code'] ?? 'N/A') ?></strong>
                                <span><?= htmlspecialchars($slide['lab_number'] ?: 'Lab number pending') ?></span>
                            </div>
                        </td>
                        <td>
                            <?php if ($slide['patient_id']): ?>
                                <a href="../patients/view.php?id=<?= (int) $slide['patient_id'] ?>">
                                    <?= htmlspecialchars(trim($slide['patient_name']) ?: 'Unknown Patient') ?>
                                </a>
                                <div class="afya-mini-stack"><?= htmlspecialchars($slide['patient_number'] ?: 'No patient number') ?></div>
                            <?php else: ?>
                                <span class="text-muted">No patient assigned</span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars(ucwords(str_replace('_', ' ', $slide['sample_type'] ?? 'other'))) ?></td>
                        <td><?= specimenRegistryDate($slide['collection_date']) ?></td>
                        <td><span class="afya-status-chip"><?= htmlspecialchars(ucfirst($slide['sample_quality'] ?: 'Not recorded')) ?></span></td>
                        <td><span class="afya-status-chip"><?= htmlspecialchars(ucfirst($slide['status'] ?: 'Pending')) ?></span></td>
                        <td>
                            <div class="afya-mini-stack">
                                <span><i class="fas fa-image"></i> <?= (int) $slide['image_count'] ?> images</span>
                                <span><i class="fas fa-robot"></i> <?= (int) $slide['ai_count'] ?> AI results</span>
                            </div>
                        </td>
                        <td>
                            <div class="afya-row-actions">
                                <a href="view.php?id=<?= (int) $slide['slide_id'] ?>" class="btn btn-sm btn-outline-primary">View</a>
                                <?php if (hasPermission('slides', 'update')): ?>
                                    <a href="edit.php?id=<?= (int) $slide['slide_id'] ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <?php elseif ($slides === null): ?>
            <div class="alert alert-danger m-3">Unable to retrieve specimens. Please contact support.</div>
        <?php else: ?>
            <div class="afya-empty-state">
                <i class="fas fa-vial"></i>
                <strong>No specimens found</strong>
                <span><?= $active_filters ? 'No records match the current filters.' : 'Register the first specimen to continue the screening workflow.' ?></span>
                <?php if (!$active_filters && hasPermission('slides', 'create')): ?>
                    <a href="add.php" class="btn btn-primary">Register Specimen</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($total_pages > 1): ?>
    <nav class="tb-pagination" aria-label="Specimen pagination">
        <?php if ($page > 1): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">Previous</a>
        <?php endif; ?>
        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
            <a class="<?= $i == $page ? 'active' : '' ?>" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
        <?php endfor; ?>
        <?php if ($page < $total_pages): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">Next</a>
        <?php endif; ?>
    </nav>
    <?php endif; ?>
</div>

<?php include '../../includes/footer.php'; ?>
