<?php
/**
 * AfyaScan AI - Reports Console
 */

$pageTitle = "Reports Console";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

if (!hasPermission('reports', 'read')) {
    $_SESSION['error'] = "You don't have permission to view reports.";
    header('Location: /AI_TB/modules/dashboard/index.php');
    exit;
}

function reportsConsoleUrl(string $reportType, array $filters, string $format = 'html'): string {
    $query = array_filter($filters, fn($value) => $value !== '' && $value !== null);
    $query['report'] = $reportType;
    $query['format'] = $format;
    return 'operations.php?' . http_build_query($query);
}

function reportsConsoleKeyCounts(mysqli $conn, string $sql, string $keyColumn, string $countColumn = 'cnt'): array {
    $result = $conn->query($sql);
    if (!$result) {
        error_log("Reports console query failed: " . $conn->error . " | SQL: " . $sql);
        return [];
    }

    $items = [];
    while ($row = $result->fetch_assoc()) {
        $items[(string) ($row[$keyColumn] ?? 'Unknown')] = (int) ($row[$countColumn] ?? 0);
    }
    return $items;
}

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
if (!in_array($filters['outcome'], ['', 'positive', 'negative', 'indeterminate'], true)) {
    $filters['outcome'] = '';
}
if (!in_array($filters['review_status'], ['', 'Pending', 'Reviewed', 'Approved', 'Rejected'], true)) {
    $filters['review_status'] = '';
}

$districtOptions = reportsConsoleKeyCounts(
    $conn,
    "SELECT COALESCE(NULLIF(TRIM(district), ''), 'Not recorded') AS district, COUNT(*) AS cnt
     FROM patients
     WHERE COALESCE(is_active, 1) = 1
     GROUP BY COALESCE(NULLIF(TRIM(district), ''), 'Not recorded')
     ORDER BY district",
    'district'
);
$facilityOptions = reportsConsoleKeyCounts(
    $conn,
    "SELECT COALESCE(NULLIF(TRIM(hospital), ''), 'Not recorded') AS facility, COUNT(*) AS cnt
     FROM patients
     WHERE COALESCE(is_active, 1) = 1
     GROUP BY COALESCE(NULLIF(TRIM(hospital), ''), 'Not recorded')
     ORDER BY facility",
    'facility'
);

$reportCards = [
    [
        'type' => 'activity',
        'icon' => 'fa-chart-line',
        'title' => 'Screening Activity',
        'copy' => 'Volume across patients, specimens, images, AI-assisted screenings, review, and reports.',
    ],
    [
        'type' => 'district',
        'icon' => 'fa-map-location-dot',
        'title' => 'District Coverage',
        'copy' => 'District-level coverage, suspected TB support, pending reviews, and report readiness.',
    ],
    [
        'type' => 'facility',
        'icon' => 'fa-hospital',
        'title' => 'Facility Performance',
        'copy' => 'Facility workload, screening throughput, review completion, and reporting readiness.',
    ],
    [
        'type' => 'suspected_tb',
        'icon' => 'fa-notes-medical',
        'title' => 'Suspected TB Summary',
        'copy' => 'Preliminary AI-assisted screening support list for follow-up and surveillance review.',
    ],
    [
        'type' => 'pending_review',
        'icon' => 'fa-clipboard-check',
        'title' => 'Pending Review',
        'copy' => 'AI-assisted screening results still waiting for laboratory review.',
    ],
];

require_once '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">Monitoring and reporting</div>
            <h1>Reports Console</h1>
            <p>
                Generate operational reports for district monitoring, facility performance,
                suspected TB screening support, and review follow-up.
            </p>
        </div>
        <div class="afya-command-actions">
            <a href="/AI_TB/modules/dashboard/index.php" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left"></i> Dashboard
            </a>
            <button type="submit" form="reportsConsoleFilter" class="btn btn-primary">
                <i class="fas fa-filter"></i> Apply Scope
            </button>
        </div>
    </section>

    <section class="afya-panel afya-filter-panel afya-report-console--smart">
        <div class="afya-panel__header">
            <div>
                <h2>Report Scope</h2>
                <p>Select the reporting scope once, then open or export any report below.</p>
            </div>
            <span class="afya-filter-badge"><i class="fas fa-sliders"></i> Shared Filters</span>
        </div>
        <form method="GET" id="reportsConsoleFilter" class="afya-report-filter">
            <div class="afya-filter-control afya-filter-control--date">
                <i class="fas fa-calendar-days"></i>
                <label>Date range</label>
                <div class="afya-date-range">
                    <input type="date" name="start_date" class="form-control" value="<?= htmlspecialchars($filters['start_date']) ?>" aria-label="Start date">
                    <span>to</span>
                    <input type="date" name="end_date" class="form-control" value="<?= htmlspecialchars($filters['end_date']) ?>" aria-label="End date">
                </div>
            </div>
            <div class="afya-filter-control">
                <i class="fas fa-map-location-dot"></i>
                <label for="district">District</label>
                <select id="district" name="district" class="form-select">
                    <option value="">All districts</option>
                    <?php foreach (array_keys($districtOptions) as $district): ?>
                    <option value="<?= htmlspecialchars($district) ?>" <?= $filters['district'] === $district ? 'selected' : '' ?>>
                        <?= htmlspecialchars($district) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="afya-filter-control">
                <i class="fas fa-hospital"></i>
                <label for="facility">Facility</label>
                <select id="facility" name="facility" class="form-select">
                    <option value="">All facilities</option>
                    <?php foreach (array_keys($facilityOptions) as $facility): ?>
                    <option value="<?= htmlspecialchars($facility) ?>" <?= $filters['facility'] === $facility ? 'selected' : '' ?>>
                        <?= htmlspecialchars($facility) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="afya-filter-control">
                <i class="fas fa-chart-pie"></i>
                <label for="outcome">Screening outcome</label>
                <select id="outcome" name="outcome" class="form-select">
                    <option value="">All outcomes</option>
                    <option value="positive" <?= $filters['outcome'] === 'positive' ? 'selected' : '' ?>>Suspected TB support</option>
                    <option value="negative" <?= $filters['outcome'] === 'negative' ? 'selected' : '' ?>>Low suspicion</option>
                    <option value="indeterminate" <?= $filters['outcome'] === 'indeterminate' ? 'selected' : '' ?>>Indeterminate</option>
                </select>
            </div>
            <div class="afya-filter-control">
                <i class="fas fa-clipboard-check"></i>
                <label for="review_status">Review status</label>
                <select id="review_status" name="review_status" class="form-select">
                    <option value="">All review states</option>
                    <option value="Pending" <?= $filters['review_status'] === 'Pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="Reviewed" <?= $filters['review_status'] === 'Reviewed' ? 'selected' : '' ?>>Reviewed</option>
                    <option value="Approved" <?= $filters['review_status'] === 'Approved' ? 'selected' : '' ?>>Approved</option>
                    <option value="Rejected" <?= $filters['review_status'] === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
                </select>
            </div>
            <div class="afya-report-filter__actions">
                <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Apply</button>
                <a href="console.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </section>

    <section class="afya-report-library">
        <?php foreach ($reportCards as $card): ?>
        <article class="afya-report-card">
            <div class="afya-report-card__icon">
                <i class="fas <?= htmlspecialchars($card['icon']) ?>"></i>
            </div>
            <div>
                <h2><?= htmlspecialchars($card['title']) ?></h2>
                <p><?= htmlspecialchars($card['copy']) ?></p>
            </div>
            <div class="afya-report-card__actions">
                <a href="<?= htmlspecialchars(reportsConsoleUrl($card['type'], $filters)) ?>" class="btn btn-primary btn-sm">
                    Open
                </a>
                <a href="<?= htmlspecialchars(reportsConsoleUrl($card['type'], $filters, 'csv')) ?>" class="btn btn-outline-primary btn-sm">
                    CSV
                </a>
            </div>
        </article>
        <?php endforeach; ?>
    </section>
</div>

<?php require_once '../../includes/footer.php'; ?>
