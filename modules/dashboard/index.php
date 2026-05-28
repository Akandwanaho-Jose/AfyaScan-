<?php
/**
 * Dashboard - AfyaScan AI
 * Public health screening operations dashboard.
 */

$pageTitle = "AfyaScan AI Dashboard";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';
require_once '../../includes/ai_analysis_helpers.php';

requireLogin();

$username = $_SESSION['username'] ?? $_SESSION['user_name'] ?? $_SESSION['name'] ?? 'User';

function dashboardScalar(mysqli $conn, string $sql, $default = 0) {
    $result = $conn->query($sql);
    if (!$result) {
        error_log("Dashboard query failed: " . $conn->error . " | SQL: " . $sql);
        return $default;
    }

    $row = $result->fetch_assoc();
    return $row ? ($row['cnt'] ?? $row['value'] ?? $default) : $default;
}

function dashboardKeyCounts(mysqli $conn, string $sql, string $keyColumn, string $countColumn = 'cnt'): array {
    $result = $conn->query($sql);
    if (!$result) {
        error_log("Dashboard grouped query failed: " . $conn->error . " | SQL: " . $sql);
        return [];
    }

    $items = [];
    while ($row = $result->fetch_assoc()) {
        $items[(string) ($row[$keyColumn] ?? 'Unknown')] = (int) ($row[$countColumn] ?? 0);
    }
    return $items;
}

function dashboardReportUrl(string $reportType, array $filters, string $format = 'html'): string {
    $query = array_filter($filters, fn($value) => $value !== '' && $value !== null);
    $query['report'] = $reportType;
    $query['format'] = $format;
    return '../reports/operations.php?' . http_build_query($query);
}

$today = date('Y-m-d');
$sevenDaysAgo = date('Y-m-d', strtotime('-6 days'));

$filters = [
    'start_date' => get('start_date', ''),
    'end_date' => get('end_date', ''),
    'district' => get('district', ''),
    'facility' => get('facility', ''),
    'outcome' => get('outcome', ''),
    'review_status' => get('review_status', ''),
];

if ($filters['start_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['start_date'])) {
    $filters['start_date'] = '';
}
if ($filters['end_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['end_date'])) {
    $filters['end_date'] = '';
}

$safeDistrict = $conn->real_escape_string($filters['district']);
$safeFacility = $conn->real_escape_string($filters['facility']);
$safeOutcome = in_array($filters['outcome'], ['positive', 'negative', 'indeterminate'], true) ? $filters['outcome'] : '';
$safeReview = in_array($filters['review_status'], ['Pending', 'Reviewed', 'Approved', 'Rejected'], true) ? $filters['review_status'] : '';
$filters['outcome'] = $safeOutcome;
$filters['review_status'] = $safeReview;

$patientFilters = ["COALESCE(p.is_active, 1) = 1"];
if ($safeDistrict !== '') {
    $patientFilters[] = "p.district = '{$safeDistrict}'";
}
if ($safeFacility !== '') {
    $patientFilters[] = "p.hospital = '{$safeFacility}'";
}
$patientWhere = implode(' AND ', $patientFilters);

function dashboardDateFilter(array $filters, string $column): string {
    $conditions = [];
    if ($filters['start_date'] !== '') {
        $conditions[] = "{$column} >= '" . $filters['start_date'] . " 00:00:00'";
    }
    if ($filters['end_date'] !== '') {
        $conditions[] = "{$column} <= '" . $filters['end_date'] . " 23:59:59'";
    }
    return $conditions ? ' AND ' . implode(' AND ', $conditions) : '';
}

$patientDateFilter = dashboardDateFilter($filters, 'p.created_at');
$slideDateFilter = dashboardDateFilter($filters, 's.created_at');
$imageDateFilter = dashboardDateFilter($filters, 'i.uploaded_at');
$analysisDateFilter = dashboardDateFilter($filters, 'ar.analysis_datetime');
$labelDateFilter = dashboardDateFilter($filters, 'l.labeled_at');
$outcomeFilter = $safeOutcome !== '' ? " AND ar.prediction = '" . $conn->real_escape_string($safeOutcome) . "'" : '';
$reviewFilter = $safeReview !== '' ? " AND COALESCE(NULLIF(ar.review_status, ''), 'Pending') = '" . $conn->real_escape_string($safeReview) . "'" : '';

$districtOptions = dashboardKeyCounts(
    $conn,
    "SELECT COALESCE(NULLIF(TRIM(district), ''), 'Not recorded') AS district, COUNT(*) AS cnt
     FROM patients
     WHERE COALESCE(is_active, 1) = 1
     GROUP BY COALESCE(NULLIF(TRIM(district), ''), 'Not recorded')
     ORDER BY district",
    'district'
);
$facilityOptions = dashboardKeyCounts(
    $conn,
    "SELECT COALESCE(NULLIF(TRIM(hospital), ''), 'Not recorded') AS facility, COUNT(*) AS cnt
     FROM patients
     WHERE COALESCE(is_active, 1) = 1
     GROUP BY COALESCE(NULLIF(TRIM(hospital), ''), 'Not recorded')
     ORDER BY facility",
    'facility'
);

$stats = [
    'patients' => (int) dashboardScalar($conn, "SELECT COUNT(*) AS cnt FROM patients p WHERE {$patientWhere}{$patientDateFilter}"),
    'districts' => (int) dashboardScalar($conn, "SELECT COUNT(DISTINCT NULLIF(TRIM(p.district), '')) AS cnt FROM patients p WHERE {$patientWhere}{$patientDateFilter}"),
    'facilities' => (int) dashboardScalar($conn, "SELECT COUNT(DISTINCT NULLIF(TRIM(p.hospital), '')) AS cnt FROM patients p WHERE {$patientWhere}{$patientDateFilter}"),
    'specimens' => (int) dashboardScalar($conn, "SELECT COUNT(*) AS cnt FROM slides s JOIN patients p ON s.patient_id = p.patient_id WHERE {$patientWhere}{$slideDateFilter}"),
    'images' => (int) dashboardScalar($conn, "SELECT COUNT(*) AS cnt FROM images i JOIN slides s ON i.slide_id = s.slide_id JOIN patients p ON s.patient_id = p.patient_id WHERE {$patientWhere}{$imageDateFilter}"),
    'ai_screenings' => (int) dashboardScalar($conn, "SELECT COUNT(*) AS cnt FROM ai_results ar JOIN slides s ON ar.slide_id = s.slide_id JOIN patients p ON s.patient_id = p.patient_id WHERE ar.inference_failed = 0 AND {$patientWhere}{$analysisDateFilter}{$outcomeFilter}{$reviewFilter}"),
    'suspected_support' => (int) dashboardScalar($conn, "SELECT COUNT(*) AS cnt FROM ai_results ar JOIN slides s ON ar.slide_id = s.slide_id JOIN patients p ON s.patient_id = p.patient_id WHERE ar.inference_failed = 0 AND ar.prediction = 'positive' AND {$patientWhere}{$analysisDateFilter}{$reviewFilter}"),
    'pending_ai_reviews' => (int) dashboardScalar($conn, "SELECT COUNT(*) AS cnt FROM ai_results ar JOIN slides s ON ar.slide_id = s.slide_id JOIN patients p ON s.patient_id = p.patient_id WHERE COALESCE(NULLIF(ar.review_status, ''), 'Pending') IN ('Pending', 'pending') AND {$patientWhere}{$analysisDateFilter}{$outcomeFilter}"),
    'reports_generated' => (int) dashboardScalar($conn, "SELECT COUNT(*) AS cnt FROM ai_results ar JOIN slides s ON ar.slide_id = s.slide_id JOIN patients p ON s.patient_id = p.patient_id WHERE ar.json_report_path IS NOT NULL AND ar.json_report_path != '' AND {$patientWhere}{$analysisDateFilter}{$outcomeFilter}{$reviewFilter}"),
    'ready_images' => (int) dashboardScalar($conn, "SELECT COUNT(*) AS cnt FROM images i JOIN slides s ON i.slide_id = s.slide_id JOIN patients p ON s.patient_id = p.patient_id WHERE i.status IN ('uploaded', 'quality_checked', 'ready_for_ai') AND {$patientWhere}{$imageDateFilter}"),
    'pending_annotations' => (int) dashboardScalar($conn, "SELECT COUNT(*) AS cnt FROM labels l JOIN images i ON l.image_id = i.image_id JOIN slides s ON i.slide_id = s.slide_id JOIN patients p ON s.patient_id = p.patient_id WHERE l.verification_status = 'pending' AND COALESCE(l.is_active, 1) = 1 AND {$patientWhere}{$labelDateFilter}"),
];

$reviewedAiResults = (int) dashboardScalar($conn, "SELECT COUNT(*) AS cnt FROM ai_results ar JOIN slides s ON ar.slide_id = s.slide_id JOIN patients p ON s.patient_id = p.patient_id WHERE COALESCE(NULLIF(ar.review_status, ''), '') NOT IN ('', 'Pending', 'pending') AND {$patientWhere}{$analysisDateFilter}{$outcomeFilter}");
$reviewCompletion = $stats['ai_screenings'] > 0 ? number_format(($reviewedAiResults / $stats['ai_screenings']) * 100, 1) . '%' : '0.0%';
$screeningYield = $stats['ai_screenings'] > 0 ? number_format(($stats['suspected_support'] / $stats['ai_screenings']) * 100, 1) . '%' : '0.0%';

$workflowCounts = [
    'Patients' => $stats['patients'],
    'Specimens' => $stats['specimens'],
    'Images' => $stats['images'],
    'AI Screening' => $stats['ai_screenings'],
    'Lab Review' => $reviewedAiResults,
    'Reports' => $stats['reports_generated'],
];

$outcomeCounts = dashboardKeyCounts(
    $conn,
    "SELECT ar.prediction, COUNT(*) AS cnt
     FROM ai_results ar
     JOIN slides s ON ar.slide_id = s.slide_id
     JOIN patients p ON s.patient_id = p.patient_id
     WHERE ar.inference_failed = 0 AND {$patientWhere}{$analysisDateFilter}{$reviewFilter}
     GROUP BY ar.prediction",
    'prediction'
);
$screeningOutcomes = [
    'Suspected TB support' => $outcomeCounts['positive'] ?? 0,
    'Low suspicion' => $outcomeCounts['negative'] ?? 0,
    'Indeterminate' => $outcomeCounts['indeterminate'] ?? 0,
];

$reviewCountsRaw = dashboardKeyCounts(
    $conn,
    "SELECT COALESCE(NULLIF(ar.review_status, ''), 'Pending') AS review_status, COUNT(*) AS cnt
     FROM ai_results ar
     JOIN slides s ON ar.slide_id = s.slide_id
     JOIN patients p ON s.patient_id = p.patient_id
     WHERE {$patientWhere}{$analysisDateFilter}{$outcomeFilter}
     GROUP BY COALESCE(NULLIF(ar.review_status, ''), 'Pending')",
    'review_status'
);
$reviewStatusCounts = [
    'Pending' => ($reviewCountsRaw['Pending'] ?? 0) + ($reviewCountsRaw['pending'] ?? 0),
    'Reviewed' => ($reviewCountsRaw['Reviewed'] ?? 0) + ($reviewCountsRaw['reviewed'] ?? 0),
    'Approved' => ($reviewCountsRaw['Approved'] ?? 0) + ($reviewCountsRaw['approved'] ?? 0),
    'Rejected' => ($reviewCountsRaw['Rejected'] ?? 0) + ($reviewCountsRaw['rejected'] ?? 0),
];

$qualityRaw = dashboardKeyCounts(
    $conn,
    "SELECT COALESCE(NULLIF(s.sample_quality, ''), 'Not recorded') AS sample_quality, COUNT(*) AS cnt
     FROM slides s
     JOIN patients p ON s.patient_id = p.patient_id
     WHERE {$patientWhere}{$slideDateFilter}
     GROUP BY COALESCE(NULLIF(s.sample_quality, ''), 'Not recorded')",
    'sample_quality'
);
$specimenQuality = [
    'Excellent' => $qualityRaw['excellent'] ?? 0,
    'Good' => $qualityRaw['good'] ?? 0,
    'Fair' => $qualityRaw['fair'] ?? 0,
    'Poor' => $qualityRaw['poor'] ?? 0,
    'Not recorded' => $qualityRaw['Not recorded'] ?? 0,
];

$uploadTrendRaw = dashboardKeyCounts(
    $conn,
    "SELECT DATE(i.uploaded_at) AS upload_date, COUNT(*) AS cnt
     FROM images i
     JOIN slides s ON i.slide_id = s.slide_id
     JOIN patients p ON s.patient_id = p.patient_id
     WHERE i.uploaded_at >= '{$sevenDaysAgo} 00:00:00' AND {$patientWhere}{$imageDateFilter}
     GROUP BY DATE(i.uploaded_at)
     ORDER BY upload_date",
    'upload_date'
);
$uploadTrendLabels = [];
$uploadTrendValues = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-{$i} days"));
    $uploadTrendLabels[] = date('M j', strtotime($date));
    $uploadTrendValues[] = $uploadTrendRaw[$date] ?? 0;
}

$districtRows = $conn->query("
    SELECT
        COALESCE(NULLIF(TRIM(p.district), ''), 'Not recorded') AS district,
        COUNT(DISTINCT p.patient_id) AS patients,
        COUNT(DISTINCT s.slide_id) AS specimens,
        COUNT(DISTINCT CASE WHEN ar.inference_failed = 0 THEN ar.result_id END) AS screenings,
        COUNT(DISTINCT CASE WHEN ar.inference_failed = 0 AND ar.prediction = 'positive' THEN ar.result_id END) AS suspected_tb
    FROM patients p
    LEFT JOIN slides s ON p.patient_id = s.patient_id
    LEFT JOIN ai_results ar ON s.slide_id = ar.slide_id
    WHERE {$patientWhere}{$patientDateFilter}
    GROUP BY COALESCE(NULLIF(TRIM(p.district), ''), 'Not recorded')
    ORDER BY patients DESC, screenings DESC
    LIMIT 3
");

$facilityRows = $conn->query("
    SELECT
        COALESCE(NULLIF(TRIM(p.hospital), ''), 'Not recorded') AS facility,
        COUNT(DISTINCT p.patient_id) AS patients,
        COUNT(DISTINCT s.slide_id) AS specimens,
        COUNT(DISTINCT CASE WHEN ar.inference_failed = 0 THEN ar.result_id END) AS screenings
    FROM patients p
    LEFT JOIN slides s ON p.patient_id = s.patient_id
    LEFT JOIN ai_results ar ON s.slide_id = ar.slide_id
    WHERE {$patientWhere}{$patientDateFilter}
    GROUP BY COALESCE(NULLIF(TRIM(p.hospital), ''), 'Not recorded')
    ORDER BY patients DESC, screenings DESC
    LIMIT 3
");

$districtChartRows = [];
if ($districtRows) {
    while ($row = $districtRows->fetch_assoc()) {
        $districtChartRows[] = $row;
    }
}

$facilityChartRows = [];
if ($facilityRows) {
    while ($row = $facilityRows->fetch_assoc()) {
        $facilityChartRows[] = $row;
    }
}

$readyImages = $conn->query("
    SELECT i.image_id, i.field_number, i.status, i.uploaded_at, s.slide_code, s.lab_number,
           p.patient_number, CONCAT(COALESCE(p.first_name, ''), ' ', COALESCE(p.surname, '')) AS patient_name
    FROM images i
    JOIN slides s ON i.slide_id = s.slide_id
    LEFT JOIN patients p ON s.patient_id = p.patient_id
    WHERE i.status IN ('uploaded', 'quality_checked', 'ready_for_ai') AND {$patientWhere}{$imageDateFilter}
    ORDER BY i.uploaded_at DESC
    LIMIT 3
");

$pendingReviews = $conn->query("
    SELECT ar.result_id, ar.slide_id, ar.prediction, ar.predicted_grade, ar.confidence_score, ar.analysis_datetime,
           s.slide_code, s.lab_number, p.patient_number
    FROM ai_results ar
    JOIN slides s ON ar.slide_id = s.slide_id
    LEFT JOIN patients p ON s.patient_id = p.patient_id
    WHERE COALESCE(ar.review_status, 'Pending') IN ('Pending', 'pending', '') AND {$patientWhere}{$analysisDateFilter}{$outcomeFilter}
    ORDER BY ar.analysis_datetime DESC
    LIMIT 6
");

$recentScreenings = $conn->query("
    SELECT ar.result_id, ar.slide_id, ar.prediction, ar.predicted_grade, ar.confidence_score,
           ar.detections_json, ar.review_status, ar.analysis_datetime, ar.inference_time_ms,
           s.slide_code, p.patient_number
    FROM ai_results ar
    JOIN slides s ON ar.slide_id = s.slide_id
    LEFT JOIN patients p ON s.patient_id = p.patient_id
    WHERE {$patientWhere}{$analysisDateFilter}{$outcomeFilter}{$reviewFilter}
    ORDER BY ar.analysis_datetime DESC
    LIMIT 8
");

$chartPayload = [
    'workflow' => [
        'labels' => array_keys($workflowCounts),
        'values' => array_values($workflowCounts),
    ],
    'outcomes' => [
        'labels' => array_keys($screeningOutcomes),
        'values' => array_values($screeningOutcomes),
    ],
    'reviews' => [
        'labels' => array_keys($reviewStatusCounts),
        'values' => array_values($reviewStatusCounts),
    ],
    'uploads' => [
        'labels' => $uploadTrendLabels,
        'values' => $uploadTrendValues,
    ],
    'quality' => [
        'labels' => array_keys($specimenQuality),
        'values' => array_values($specimenQuality),
    ],
    'districts' => [
        'labels' => array_map(fn($row) => $row['district'], $districtChartRows),
        'values' => array_map(fn($row) => (int) $row['patients'], $districtChartRows),
    ],
    'facilities' => [
        'labels' => array_map(fn($row) => $row['facility'], $facilityChartRows),
        'values' => array_map(fn($row) => (int) $row['screenings'], $facilityChartRows),
    ],
];

include '../../includes/header.php';
?>

<div class="afya-dashboard">
    <section class="afya-command-header afya-command-header--executive">
        <div>
            <div class="afya-eyebrow">Community health screening operations</div>
            <h1>AfyaScan AI Dashboard</h1>
            <p>
                Welcome back, <strong><?= htmlspecialchars($username) ?></strong>. Monitor TB screening activity,
                AI-assisted preliminary results, laboratory review, and reporting readiness from one workspace.
            </p>
        </div>
        <div class="afya-command-summary">
            <div>
                <i class="fas fa-map-location-dot"></i>
                <span>Districts</span>
                <strong><?= number_format($stats['districts']) ?></strong>
            </div>
            <div>
                <i class="fas fa-hospital"></i>
                <span>Facilities</span>
                <strong><?= number_format($stats['facilities']) ?></strong>
            </div>
        </div>
        <div class="afya-command-actions">
            <?php if (hasPermission('patients', 'create')): ?>
            <a href="../patients/add.php" class="btn btn-primary"><i class="fas fa-user-plus"></i> Add Patient</a>
            <?php endif; ?>
            <?php if (hasPermission('slides', 'create')): ?>
            <a href="../slides/add.php" class="btn btn-outline-primary"><i class="fas fa-vial"></i> Register Specimen</a>
            <?php endif; ?>
            <?php if (hasPermission('images', 'create')): ?>
            <a href="../images/upload.php" class="btn btn-outline-primary"><i class="fas fa-upload"></i> Upload Images</a>
            <?php endif; ?>
            <?php if (hasPermission('reports', 'read')): ?>
            <a href="../reports/console.php" class="btn btn-outline-primary"><i class="fas fa-chart-line"></i> Reports Console</a>
            <?php endif; ?>
        </div>
    </section>

    <section class="afya-kpi-grid">
        <a class="afya-kpi" href="../patients/list.php">
            <span class="afya-kpi__icon"><i class="fas fa-users"></i></span>
            <span class="afya-kpi__label">Patients</span>
            <strong><?= number_format($stats['patients']) ?></strong>
            <small><?= number_format($stats['districts']) ?> districts reached</small>
        </a>
        <a class="afya-kpi" href="../slides/list.php">
            <span class="afya-kpi__icon"><i class="fas fa-vial"></i></span>
            <span class="afya-kpi__label">Specimens</span>
            <strong><?= number_format($stats['specimens']) ?></strong>
            <small>Registered slides</small>
        </a>
        <a class="afya-kpi" href="../images/list.php">
            <span class="afya-kpi__icon"><i class="fas fa-images"></i></span>
            <span class="afya-kpi__label">Microscopy Images</span>
            <strong><?= number_format($stats['images']) ?></strong>
            <small><?= number_format($stats['ready_images']) ?> ready for screening</small>
        </a>
        <a class="afya-kpi" href="../ai_analysis/list.php">
            <span class="afya-kpi__icon afya-kpi__icon--green"><i class="fas fa-robot"></i></span>
            <span class="afya-kpi__label">AI Screenings</span>
            <strong><?= number_format($stats['ai_screenings']) ?></strong>
            <small><?= $screeningYield ?> suspected TB support rate</small>
        </a>
        <a class="afya-kpi afya-kpi--attention" href="../ai_analysis/list.php">
            <span class="afya-kpi__icon afya-kpi__icon--amber"><i class="fas fa-clipboard-check"></i></span>
            <span class="afya-kpi__label">Pending Reviews</span>
            <strong><?= number_format($stats['pending_ai_reviews']) ?></strong>
            <small><?= $reviewCompletion ?> review completion</small>
        </a>
    </section>

    <section class="afya-insight-strip">
        <div>
            <span class="afya-insight-icon"><i class="fas fa-microscope"></i></span>
            <div>
                <span>Operational Focus</span>
                <strong><?= number_format($stats['ready_images']) ?></strong>
                <small>images ready for AI-assisted screening</small>
            </div>
        </div>
        <div>
            <span class="afya-insight-icon afya-insight-icon--green"><i class="fas fa-file-circle-check"></i></span>
            <div>
                <span>Reporting Readiness</span>
                <strong><?= number_format($stats['reports_generated']) ?></strong>
                <small>smart screening reports available</small>
            </div>
        </div>
        <div>
            <span class="afya-insight-icon afya-insight-icon--amber"><i class="fas fa-tags"></i></span>
            <div>
                <span>Quality Workbench</span>
                <strong><?= number_format($stats['pending_annotations']) ?></strong>
                <small>image labels pending reviewer action</small>
            </div>
        </div>
    </section>

    <section class="afya-dashboard-grid">
        <div class="afya-panel afya-panel--wide">
            <div class="afya-panel__header">
                <div>
                    <h2>Screening Workflow Funnel</h2>
                    <p>Patient registration through review and reporting.</p>
                </div>
            </div>
            <div class="afya-chart-wrap afya-chart-wrap--bar">
                <canvas id="workflowChart"></canvas>
            </div>
        </div>

        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>Screening Outcomes</h2>
                    <p>Preliminary AI-assisted result distribution.</p>
                </div>
            </div>
            <div class="afya-chart-wrap">
                <canvas id="outcomeChart"></canvas>
            </div>
        </div>

        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>District Coverage</h2>
                    <p>Patient records grouped by district.</p>
                </div>
            </div>
            <div class="afya-chart-wrap afya-chart-wrap--bar">
                <canvas id="districtChart"></canvas>
            </div>
        </div>

        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>Facility Screening Load</h2>
                    <p>AI-assisted screenings grouped by facility.</p>
                </div>
            </div>
            <div class="afya-chart-wrap afya-chart-wrap--bar">
                <canvas id="facilityChart"></canvas>
            </div>
        </div>

        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>Review Status</h2>
                    <p>Laboratory review progress.</p>
                </div>
            </div>
            <div class="afya-chart-wrap">
                <canvas id="reviewChart"></canvas>
            </div>
        </div>

        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>Image Upload Trend</h2>
                    <p>Microscopy images uploaded in the last 7 days.</p>
                </div>
            </div>
            <div class="afya-chart-wrap afya-chart-wrap--bar">
                <canvas id="uploadChart"></canvas>
            </div>
        </div>

        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>Specimen Quality</h2>
                    <p>Recorded sample quality mix.</p>
                </div>
            </div>
            <div class="afya-chart-wrap">
                <canvas id="qualityChart"></canvas>
            </div>
        </div>
    </section>

    <section class="afya-work-grid">
        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>District Monitoring</h2>
                    <p>Coverage and suspected TB support signals.</p>
                </div>
            </div>
            <div class="afya-list">
                <?php if ($districtChartRows): ?>
                    <?php foreach ($districtChartRows as $row): ?>
                    <div class="afya-list-item">
                        <div>
                            <strong><?= htmlspecialchars($row['district']) ?></strong>
                            <span><?= number_format((int) $row['patients']) ?> patients | <?= number_format((int) $row['specimens']) ?> specimens</span>
                        </div>
                        <span class="afya-pill afya-pill--indeterminate"><?= number_format((int) $row['suspected_tb']) ?> suspected</span>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="afya-empty">No district data has been recorded yet.</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>Facility Activity</h2>
                    <p>Facilities contributing screening records.</p>
                </div>
            </div>
            <div class="afya-list">
                <?php if ($facilityChartRows): ?>
                    <?php foreach ($facilityChartRows as $row): ?>
                    <div class="afya-list-item">
                        <div>
                            <strong><?= htmlspecialchars($row['facility']) ?></strong>
                            <span><?= number_format((int) $row['patients']) ?> patients | <?= number_format((int) $row['specimens']) ?> specimens</span>
                        </div>
                        <span class="afya-pill afya-pill--negative"><?= number_format((int) $row['screenings']) ?> screened</span>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="afya-empty">No facility data has been recorded yet.</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>Screening Queue Preview</h2>
                    <p>Latest images waiting for AI-assisted screening.</p>
                </div>
                <a href="../ai_analysis/queue.php" class="btn btn-sm btn-outline-primary">Open Queue</a>
            </div>
            <div class="afya-list">
                <?php if ($readyImages && $readyImages->num_rows > 0): ?>
                    <?php while ($image = $readyImages->fetch_assoc()): ?>
                    <div class="afya-list-item">
                        <div>
                            <strong><?= htmlspecialchars($image['slide_code']) ?></strong>
                            <span><?= htmlspecialchars($image['patient_number'] ?: 'Patient pending') ?> | Field <?= (int) $image['field_number'] ?></span>
                        </div>
                        <a href="../ai_analysis/run.php?image_id=<?= (int) $image['image_id'] ?>" class="btn btn-sm btn-primary">Run</a>
                    </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="afya-empty">No images are currently queued for screening.</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>Pending Laboratory Review</h2>
                    <p>AI-assisted outputs waiting for human review.</p>
                </div>
                <a href="../ai_analysis/list.php" class="btn btn-sm btn-outline-primary">Open</a>
            </div>
            <div class="afya-list">
                <?php if ($pendingReviews && $pendingReviews->num_rows > 0): ?>
                    <?php while ($review = $pendingReviews->fetch_assoc()): ?>
                    <div class="afya-list-item">
                        <div>
                            <strong><?= htmlspecialchars($review['slide_code']) ?></strong>
                            <span>
                                <?= htmlspecialchars($review['patient_number'] ?: 'Patient pending') ?> |
                                <?= $review['prediction'] === 'positive' ? 'Suspected TB support' : ucfirst($review['prediction']) ?>
                            </span>
                        </div>
                        <a href="../slides/view.php?id=<?= (int) $review['slide_id'] ?>" class="btn btn-sm btn-outline-primary">Review</a>
                    </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="afya-empty">No AI-assisted screening results are pending review.</div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="afya-panel">
        <div class="afya-panel__header">
            <div>
                <h2>Recent Screening Activity</h2>
                <p>Latest AI-assisted screening outputs and review states.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table afya-table align-middle">
                <thead>
                    <tr>
                        <th>Specimen</th>
                        <th>Patient</th>
                        <th>Screening Result</th>
                        <th>Grade</th>
                        <th>Detection Confidence</th>
                        <th>Review</th>
                        <th>Time</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($recentScreenings && $recentScreenings->num_rows > 0): ?>
                        <?php while ($item = $recentScreenings->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <a href="../slides/view.php?id=<?= (int) $item['slide_id'] ?>">
                                    <?= htmlspecialchars($item['slide_code']) ?>
                                </a>
                            </td>
                            <td><?= htmlspecialchars($item['patient_number'] ?: 'Not recorded') ?></td>
                            <td>
                                <span class="afya-pill afya-pill--<?= htmlspecialchars($item['prediction']) ?>">
                                    <?= $item['prediction'] === 'positive' ? 'Suspected TB support' : ucfirst($item['prediction']) ?>
                                </span>
                            </td>
                            <td><?= htmlspecialchars($item['predicted_grade'] ?: 'N/A') ?></td>
                            <?php $dashboardDetectionConfidence = summarizeAiDetectionConfidence($item); ?>
                            <td>
                                <?= $dashboardDetectionConfidence['highest'] !== null ? formatAiConfidencePercent($dashboardDetectionConfidence['highest']) : 'No detections' ?>
                                <div class="afya-mini-stack"><span><?= htmlspecialchars($dashboardDetectionConfidence['range']) ?></span></div>
                            </td>
                            <td><?= htmlspecialchars($item['review_status'] ?: 'Pending') ?></td>
                            <td><?= date('M j, H:i', strtotime($item['analysis_datetime'])) ?></td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                No AI-assisted screening activity has been recorded yet.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<script>
const afyaCharts = <?= json_encode($chartPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const afyaPalette = {
    blue: '#2563eb',
    teal: '#0f9f8f',
    green: '#16a34a',
    amber: '#d97706',
    red: '#dc2626',
    slate: '#475569',
    softBlue: 'rgba(37, 99, 235, 0.12)',
};

function setupCanvas(canvas) {
    const rect = canvas.parentElement.getBoundingClientRect();
    const pixelRatio = window.devicePixelRatio || 1;
    canvas.width = Math.max(320, rect.width) * pixelRatio;
    canvas.height = Math.max(220, rect.height) * pixelRatio;
    canvas.style.width = '100%';
    canvas.style.height = '100%';
    const ctx = canvas.getContext('2d');
    ctx.setTransform(pixelRatio, 0, 0, pixelRatio, 0, 0);
    ctx.clearRect(0, 0, rect.width, rect.height);
    ctx.font = '12px "Segoe UI", Arial, sans-serif';
    return { ctx, width: rect.width, height: rect.height };
}

function drawEmpty(ctx, width, height) {
    ctx.fillStyle = '#64748b';
    ctx.textAlign = 'center';
    ctx.fillText('No data available yet', width / 2, height / 2);
}

function drawBarChart(id, labels, values, colors) {
    const canvas = document.getElementById(id);
    if (!canvas) {
        return;
    }
    const { ctx, width, height } = setupCanvas(canvas);
    const max = Math.max(...values, 0);
    if (!max) {
        drawEmpty(ctx, width, height);
        return;
    }

    const margin = { top: 18, right: 16, bottom: 54, left: 36 };
    const plotWidth = width - margin.left - margin.right;
    const plotHeight = height - margin.top - margin.bottom;
    const gap = 12;
    const barWidth = Math.max(16, (plotWidth - gap * (values.length - 1)) / values.length);

    ctx.strokeStyle = '#e2e8f0';
    ctx.lineWidth = 1;
    for (let i = 0; i <= 3; i++) {
        const y = margin.top + (plotHeight / 3) * i;
        ctx.beginPath();
        ctx.moveTo(margin.left, y);
        ctx.lineTo(width - margin.right, y);
        ctx.stroke();
    }

    values.forEach((value, index) => {
        const x = margin.left + index * (barWidth + gap);
        const barHeight = (value / max) * plotHeight;
        const y = margin.top + plotHeight - barHeight;
        ctx.fillStyle = Array.isArray(colors) ? colors[index % colors.length] : colors;
        ctx.beginPath();
        ctx.roundRect(x, y, barWidth, barHeight, 7);
        ctx.fill();
        ctx.fillStyle = '#0f2b43';
        ctx.textAlign = 'center';
        ctx.font = '700 12px "Segoe UI", Arial, sans-serif';
        ctx.fillText(value, x + barWidth / 2, y - 7);
        ctx.fillStyle = '#64748b';
        ctx.font = '11px "Segoe UI", Arial, sans-serif';
        const label = labels[index].length > 12 ? labels[index].slice(0, 11) + '.' : labels[index];
        ctx.fillText(label, x + barWidth / 2, height - 22);
    });
}

function drawPieChart(id, labels, values, colors, donut = false) {
    const canvas = document.getElementById(id);
    if (!canvas) {
        return;
    }
    const { ctx, width, height } = setupCanvas(canvas);
    const total = values.reduce((sum, value) => sum + Number(value || 0), 0);
    if (!total) {
        drawEmpty(ctx, width, height);
        return;
    }

    const radius = Math.min(width * 0.28, height * 0.34);
    const cx = width * 0.35;
    const cy = height * 0.47;
    let start = -Math.PI / 2;

    values.forEach((value, index) => {
        const angle = (value / total) * Math.PI * 2;
        ctx.beginPath();
        ctx.moveTo(cx, cy);
        ctx.arc(cx, cy, radius, start, start + angle);
        ctx.closePath();
        ctx.fillStyle = colors[index % colors.length];
        ctx.fill();
        start += angle;
    });

    if (donut) {
        ctx.beginPath();
        ctx.arc(cx, cy, radius * 0.58, 0, Math.PI * 2);
        ctx.fillStyle = '#ffffff';
        ctx.fill();
        ctx.fillStyle = '#0f2b43';
        ctx.textAlign = 'center';
        ctx.font = '800 18px "Segoe UI", Arial, sans-serif';
        ctx.fillText(total, cx, cy + 6);
    }

    const legendX = width * 0.62;
    let legendY = Math.max(38, cy - labels.length * 15);
    labels.forEach((label, index) => {
        ctx.fillStyle = colors[index % colors.length];
        ctx.beginPath();
        ctx.roundRect(legendX, legendY - 9, 12, 12, 3);
        ctx.fill();
        ctx.fillStyle = '#334155';
        ctx.textAlign = 'left';
        ctx.font = '12px "Segoe UI", Arial, sans-serif';
        ctx.fillText(`${label} (${values[index]})`, legendX + 18, legendY + 1);
        legendY += 24;
    });
}

function renderAfyaCharts() {
    drawBarChart('workflowChart', afyaCharts.workflow.labels, afyaCharts.workflow.values, [afyaPalette.blue, afyaPalette.teal, '#38bdf8', afyaPalette.green, afyaPalette.amber, '#64748b']);
    drawPieChart('outcomeChart', afyaCharts.outcomes.labels, afyaCharts.outcomes.values, [afyaPalette.red, afyaPalette.green, afyaPalette.amber], true);
    drawPieChart('reviewChart', afyaCharts.reviews.labels, afyaCharts.reviews.values, [afyaPalette.amber, afyaPalette.blue, afyaPalette.green, afyaPalette.red], true);
    drawBarChart('districtChart', afyaCharts.districts.labels, afyaCharts.districts.values, afyaPalette.blue);
    drawBarChart('facilityChart', afyaCharts.facilities.labels, afyaCharts.facilities.values, afyaPalette.teal);
    drawBarChart('uploadChart', afyaCharts.uploads.labels, afyaCharts.uploads.values, afyaPalette.teal);
    drawPieChart('qualityChart', afyaCharts.quality.labels, afyaCharts.quality.values, [afyaPalette.blue, afyaPalette.green, afyaPalette.amber, afyaPalette.red, afyaPalette.slate], false);
}

if (CanvasRenderingContext2D.prototype.roundRect) {
    renderAfyaCharts();
    window.addEventListener('resize', () => {
        window.clearTimeout(window.afyaChartResizeTimer);
        window.afyaChartResizeTimer = window.setTimeout(renderAfyaCharts, 180);
    });
}
</script>

<?php include '../../includes/footer.php'; ?>
