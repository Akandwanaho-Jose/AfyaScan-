<?php
/**
 * AfyaScan AI - Operational Reports
 */

$pageTitle = "Operational Reports";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

function reportCleanDate($value): string {
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value) ? (string) $value : '';
}

function reportDateFilter(array $filters, string $column): string {
    $parts = [];
    if ($filters['start_date'] !== '') {
        $parts[] = "{$column} >= '" . $filters['start_date'] . " 00:00:00'";
    }
    if ($filters['end_date'] !== '') {
        $parts[] = "{$column} <= '" . $filters['end_date'] . " 23:59:59'";
    }
    return $parts ? ' AND ' . implode(' AND ', $parts) : '';
}

function reportRows(mysqli $conn, string $sql): array {
    $result = $conn->query($sql);
    if (!$result) {
        error_log("Operational report query failed: " . $conn->error . " | SQL: " . $sql);
        return [];
    }
    return $result->fetch_all(MYSQLI_ASSOC);
}

function reportDownloadCsv(string $filename, array $columns, array $rows): void {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $output = fopen('php://output', 'w');
    fputcsv($output, array_values($columns));
    foreach ($rows as $row) {
        $line = [];
        foreach (array_keys($columns) as $key) {
            $line[] = $row[$key] ?? '';
        }
        fputcsv($output, $line);
    }
    fclose($output);
    exit;
}

$allowedReports = ['activity', 'district', 'facility', 'suspected_tb', 'pending_review'];
$report = in_array(get('report', 'activity'), $allowedReports, true) ? get('report', 'activity') : 'activity';
$format = get('format', 'html') === 'csv' ? 'csv' : 'html';

$filters = [
    'start_date' => reportCleanDate(get('start_date', '')),
    'end_date' => reportCleanDate(get('end_date', '')),
    'district' => get('district', ''),
    'facility' => get('facility', ''),
    'outcome' => in_array(get('outcome', ''), ['positive', 'negative', 'indeterminate'], true) ? get('outcome', '') : '',
    'review_status' => in_array(get('review_status', ''), ['Pending', 'Reviewed', 'Approved', 'Rejected'], true) ? get('review_status', '') : '',
];

$patientFilters = ["COALESCE(p.is_active, 1) = 1"];
if ($filters['district'] !== '') {
    if ($filters['district'] === 'Not recorded') {
        $patientFilters[] = "(p.district IS NULL OR TRIM(p.district) = '')";
    } else {
        $patientFilters[] = "p.district = '" . $conn->real_escape_string($filters['district']) . "'";
    }
}
if ($filters['facility'] !== '') {
    if ($filters['facility'] === 'Not recorded') {
        $patientFilters[] = "(p.hospital IS NULL OR TRIM(p.hospital) = '')";
    } else {
        $patientFilters[] = "p.hospital = '" . $conn->real_escape_string($filters['facility']) . "'";
    }
}
$patientWhere = implode(' AND ', $patientFilters);
$analysisDateFilter = reportDateFilter($filters, 'ar.analysis_datetime');
$patientDateFilter = reportDateFilter($filters, 'p.created_at');
$outcomeFilter = $filters['outcome'] !== '' ? " AND ar.prediction = '" . $conn->real_escape_string($filters['outcome']) . "'" : '';
$reviewFilter = $filters['review_status'] !== '' ? " AND COALESCE(NULLIF(ar.review_status, ''), 'Pending') = '" . $conn->real_escape_string($filters['review_status']) . "'" : '';

$reportMeta = [
    'activity' => [
        'title' => 'Screening Activity Report',
        'description' => 'Operational volume across patients, specimens, microscopy images, AI-assisted screenings, laboratory review, and generated reports.',
        'columns' => [
            'metric' => 'Metric',
            'value' => 'Value',
            'notes' => 'Notes',
        ],
    ],
    'district' => [
        'title' => 'District Coverage Report',
        'description' => 'District-level coverage, screening activity, suspected TB support, review completion, and report readiness.',
        'columns' => [
            'district' => 'District',
            'patients' => 'Patients',
            'specimens' => 'Specimens',
            'images' => 'Images',
            'screenings' => 'AI-Assisted Screenings',
            'suspected_tb' => 'Suspected TB Support',
            'pending_reviews' => 'Pending Reviews',
            'reports' => 'Reports Ready',
        ],
    ],
    'facility' => [
        'title' => 'Facility Performance Report',
        'description' => 'Facility-level workload, screening throughput, laboratory review status, and report readiness.',
        'columns' => [
            'facility' => 'Facility',
            'districts' => 'Districts',
            'patients' => 'Patients',
            'specimens' => 'Specimens',
            'screenings' => 'AI-Assisted Screenings',
            'reviewed' => 'Reviewed Results',
            'pending_reviews' => 'Pending Reviews',
            'reports' => 'Reports Ready',
        ],
    ],
    'suspected_tb' => [
        'title' => 'Suspected TB Screening Summary',
        'description' => 'Preliminary AI-assisted screening support records where the output indicates suspected TB support.',
        'columns' => [
            'analysis_datetime' => 'Screening Date',
            'district' => 'District',
            'facility' => 'Facility',
            'slide_code' => 'Specimen',
            'lab_number' => 'Lab Number',
            'patient_number' => 'Patient Number',
            'predicted_grade' => 'Smear Grade',
            'predicted_bacilli_count' => 'Bacilli Count',
            'review_status' => 'Review Status',
        ],
    ],
    'pending_review' => [
        'title' => 'Pending Review Report',
        'description' => 'AI-assisted screening results that still require laboratory review.',
        'columns' => [
            'analysis_datetime' => 'Screening Date',
            'district' => 'District',
            'facility' => 'Facility',
            'slide_code' => 'Specimen',
            'lab_number' => 'Lab Number',
            'patient_number' => 'Patient Number',
            'prediction_label' => 'Screening Output',
            'predicted_grade' => 'Smear Grade',
        ],
    ],
];

if ($report === 'activity') {
    $rows = [
        [
            'metric' => 'Patients registered',
            'value' => (int) ($conn->query("SELECT COUNT(*) AS cnt FROM patients p WHERE {$patientWhere}{$patientDateFilter}")->fetch_assoc()['cnt'] ?? 0),
            'notes' => 'Active patient records in selected scope',
        ],
        [
            'metric' => 'Specimens created',
            'value' => (int) ($conn->query("SELECT COUNT(*) AS cnt FROM slides s JOIN patients p ON s.patient_id = p.patient_id WHERE {$patientWhere}" . reportDateFilter($filters, 's.created_at'))->fetch_assoc()['cnt'] ?? 0),
            'notes' => 'Registered TB microscopy specimens',
        ],
        [
            'metric' => 'Microscopy images uploaded',
            'value' => (int) ($conn->query("SELECT COUNT(*) AS cnt FROM images i JOIN slides s ON i.slide_id = s.slide_id JOIN patients p ON s.patient_id = p.patient_id WHERE {$patientWhere}" . reportDateFilter($filters, 'i.uploaded_at'))->fetch_assoc()['cnt'] ?? 0),
            'notes' => 'Uploaded fields available for review or screening',
        ],
        [
            'metric' => 'AI-assisted screenings',
            'value' => (int) ($conn->query("SELECT COUNT(*) AS cnt FROM ai_results ar JOIN slides s ON ar.slide_id = s.slide_id JOIN patients p ON s.patient_id = p.patient_id WHERE ar.inference_failed = 0 AND {$patientWhere}{$analysisDateFilter}{$outcomeFilter}{$reviewFilter}")->fetch_assoc()['cnt'] ?? 0),
            'notes' => 'Completed preliminary screening support runs',
        ],
        [
            'metric' => 'Suspected TB support records',
            'value' => (int) ($conn->query("SELECT COUNT(*) AS cnt FROM ai_results ar JOIN slides s ON ar.slide_id = s.slide_id JOIN patients p ON s.patient_id = p.patient_id WHERE ar.inference_failed = 0 AND ar.prediction = 'positive' AND {$patientWhere}{$analysisDateFilter}{$reviewFilter}")->fetch_assoc()['cnt'] ?? 0),
            'notes' => 'Preliminary screening support only',
        ],
        [
            'metric' => 'Pending laboratory reviews',
            'value' => (int) ($conn->query("SELECT COUNT(*) AS cnt FROM ai_results ar JOIN slides s ON ar.slide_id = s.slide_id JOIN patients p ON s.patient_id = p.patient_id WHERE COALESCE(NULLIF(ar.review_status, ''), 'Pending') IN ('Pending', 'pending') AND {$patientWhere}{$analysisDateFilter}{$outcomeFilter}")->fetch_assoc()['cnt'] ?? 0),
            'notes' => 'Results waiting for human review',
        ],
    ];
} elseif ($report === 'district') {
    $rows = reportRows($conn, "
        SELECT
            COALESCE(NULLIF(TRIM(p.district), ''), 'Not recorded') AS district,
            COUNT(DISTINCT p.patient_id) AS patients,
            COUNT(DISTINCT s.slide_id) AS specimens,
            COUNT(DISTINCT i.image_id) AS images,
            COUNT(DISTINCT CASE WHEN ar.inference_failed = 0 THEN ar.result_id END) AS screenings,
            COUNT(DISTINCT CASE WHEN ar.inference_failed = 0 AND ar.prediction = 'positive' THEN ar.result_id END) AS suspected_tb,
            COUNT(DISTINCT CASE WHEN COALESCE(NULLIF(ar.review_status, ''), 'Pending') IN ('Pending', 'pending') THEN ar.result_id END) AS pending_reviews,
            COUNT(DISTINCT CASE WHEN ar.json_report_path IS NOT NULL AND ar.json_report_path != '' THEN ar.result_id END) AS reports
        FROM patients p
        LEFT JOIN slides s ON p.patient_id = s.patient_id
        LEFT JOIN images i ON s.slide_id = i.slide_id
        LEFT JOIN ai_results ar ON s.slide_id = ar.slide_id{$analysisDateFilter}{$outcomeFilter}{$reviewFilter}
        WHERE {$patientWhere}{$patientDateFilter}
        GROUP BY COALESCE(NULLIF(TRIM(p.district), ''), 'Not recorded')
        ORDER BY patients DESC, screenings DESC
    ");
} elseif ($report === 'facility') {
    $rows = reportRows($conn, "
        SELECT
            COALESCE(NULLIF(TRIM(p.hospital), ''), 'Not recorded') AS facility,
            COUNT(DISTINCT p.district) AS districts,
            COUNT(DISTINCT p.patient_id) AS patients,
            COUNT(DISTINCT s.slide_id) AS specimens,
            COUNT(DISTINCT CASE WHEN ar.inference_failed = 0 THEN ar.result_id END) AS screenings,
            COUNT(DISTINCT CASE WHEN COALESCE(NULLIF(ar.review_status, ''), '') NOT IN ('', 'Pending', 'pending') THEN ar.result_id END) AS reviewed,
            COUNT(DISTINCT CASE WHEN COALESCE(NULLIF(ar.review_status, ''), 'Pending') IN ('Pending', 'pending') THEN ar.result_id END) AS pending_reviews,
            COUNT(DISTINCT CASE WHEN ar.json_report_path IS NOT NULL AND ar.json_report_path != '' THEN ar.result_id END) AS reports
        FROM patients p
        LEFT JOIN slides s ON p.patient_id = s.patient_id
        LEFT JOIN ai_results ar ON s.slide_id = ar.slide_id{$analysisDateFilter}{$outcomeFilter}{$reviewFilter}
        WHERE {$patientWhere}{$patientDateFilter}
        GROUP BY COALESCE(NULLIF(TRIM(p.hospital), ''), 'Not recorded')
        ORDER BY patients DESC, screenings DESC
    ");
} elseif ($report === 'suspected_tb') {
    $rows = reportRows($conn, "
        SELECT
            ar.analysis_datetime,
            COALESCE(NULLIF(TRIM(p.district), ''), 'Not recorded') AS district,
            COALESCE(NULLIF(TRIM(p.hospital), ''), 'Not recorded') AS facility,
            s.slide_code,
            s.lab_number,
            p.patient_number,
            COALESCE(NULLIF(ar.predicted_grade, ''), 'N/A') AS predicted_grade,
            COALESCE(ar.predicted_bacilli_count, 0) AS predicted_bacilli_count,
            COALESCE(NULLIF(ar.review_status, ''), 'Pending') AS review_status
        FROM ai_results ar
        JOIN slides s ON ar.slide_id = s.slide_id
        JOIN patients p ON s.patient_id = p.patient_id
        WHERE ar.inference_failed = 0 AND ar.prediction = 'positive' AND {$patientWhere}{$analysisDateFilter}{$reviewFilter}
        ORDER BY ar.analysis_datetime DESC
    ");
} else {
    $rows = reportRows($conn, "
        SELECT
            ar.analysis_datetime,
            COALESCE(NULLIF(TRIM(p.district), ''), 'Not recorded') AS district,
            COALESCE(NULLIF(TRIM(p.hospital), ''), 'Not recorded') AS facility,
            s.slide_code,
            s.lab_number,
            p.patient_number,
            CASE WHEN ar.prediction = 'positive' THEN 'Suspected TB support' ELSE CONCAT(UCASE(LEFT(ar.prediction, 1)), SUBSTRING(ar.prediction, 2)) END AS prediction_label,
            COALESCE(NULLIF(ar.predicted_grade, ''), 'N/A') AS predicted_grade
        FROM ai_results ar
        JOIN slides s ON ar.slide_id = s.slide_id
        JOIN patients p ON s.patient_id = p.patient_id
        WHERE COALESCE(NULLIF(ar.review_status, ''), 'Pending') IN ('Pending', 'pending') AND {$patientWhere}{$analysisDateFilter}{$outcomeFilter}
        ORDER BY ar.analysis_datetime DESC
    ");
}

$meta = $reportMeta[$report];

if ($format === 'csv') {
    reportDownloadCsv('afyascan_' . $report . '_' . date('Y-m-d') . '.csv', $meta['columns'], $rows);
}

require_once '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">Operational report</div>
            <h1><?= htmlspecialchars($meta['title']) ?></h1>
            <p><?= htmlspecialchars($meta['description']) ?></p>
        </div>
        <div class="afya-command-actions">
            <a href="/AI_TB/modules/dashboard/index.php?<?= htmlspecialchars(http_build_query(array_filter($filters))) ?>" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left"></i> Dashboard
            </a>
            <a href="?<?= htmlspecialchars(http_build_query(array_filter($filters + ['report' => $report, 'format' => 'csv']))) ?>" class="btn btn-success">
                <i class="fas fa-file-csv"></i> CSV
            </a>
            <button type="button" class="btn btn-primary" onclick="window.print()">
                <i class="fas fa-print"></i> Print
            </button>
        </div>
    </section>

    <section class="afya-panel">
        <div class="afya-panel__header">
            <div>
                <h2>Selected Scope</h2>
                <p>
                    Date: <?= htmlspecialchars($filters['start_date'] ?: 'Start') ?> to <?= htmlspecialchars($filters['end_date'] ?: 'Today') ?> |
                    District: <?= htmlspecialchars($filters['district'] ?: 'All') ?> |
                    Facility: <?= htmlspecialchars($filters['facility'] ?: 'All') ?> |
                    Outcome: <?= htmlspecialchars($filters['outcome'] ?: 'All') ?> |
                    Review: <?= htmlspecialchars($filters['review_status'] ?: 'All') ?>
                </p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table afya-table align-middle">
                <thead>
                    <tr>
                        <?php foreach ($meta['columns'] as $label): ?>
                        <th><?= htmlspecialchars($label) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($rows): ?>
                        <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php foreach (array_keys($meta['columns']) as $key): ?>
                            <td><?= htmlspecialchars((string) ($row[$key] ?? '')) ?></td>
                            <?php endforeach; ?>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?= count($meta['columns']) ?>" class="text-center text-muted py-4">
                                No records match the selected report scope.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php require_once '../../includes/footer.php'; ?>
