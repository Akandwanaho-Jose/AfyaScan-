<?php
/**
 * AfyaScan AI - Administrative Operations Dashboard
 */

$pageTitle = "Administrative Dashboard";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();
requireAdmin();

$username = getCurrentUserName();
$today = date('Y-m-d');
$thirtyDaysAgo = date('Y-m-d', strtotime('-29 days'));

function adminScalar(mysqli $conn, string $sql, $default = 0) {
    $result = $conn->query($sql);
    if (!$result) {
        error_log("Admin dashboard query failed: " . $conn->error . " | SQL: " . $sql);
        return $default;
    }

    $row = $result->fetch_assoc();
    return $row ? ($row['cnt'] ?? $row['value'] ?? $default) : $default;
}

function adminRows(mysqli $conn, string $sql): array {
    $result = $conn->query($sql);
    if (!$result) {
        error_log("Admin dashboard grouped query failed: " . $conn->error . " | SQL: " . $sql);
        return [];
    }

    return $result->fetch_all(MYSQLI_ASSOC);
}

function adminKeyCounts(mysqli $conn, string $sql, string $keyColumn, string $countColumn = 'cnt'): array {
    $items = [];
    foreach (adminRows($conn, $sql) as $row) {
        $items[(string) ($row[$keyColumn] ?? 'Unknown')] = (int) ($row[$countColumn] ?? 0);
    }
    return $items;
}

function adminPercent($part, $total): string {
    return $total > 0 ? number_format(($part / $total) * 100, 1) . '%' : '0.0%';
}

$stats = [
    'active_patients' => (int) adminScalar($conn, "SELECT COUNT(*) AS cnt FROM patients WHERE COALESCE(is_active, 1) = 1"),
    'districts' => (int) adminScalar($conn, "SELECT COUNT(DISTINCT NULLIF(TRIM(district), '')) AS cnt FROM patients WHERE COALESCE(is_active, 1) = 1"),
    'facilities' => (int) adminScalar($conn, "SELECT COUNT(DISTINCT NULLIF(TRIM(hospital), '')) AS cnt FROM patients WHERE COALESCE(is_active, 1) = 1"),
    'specimens' => (int) adminScalar($conn, "SELECT COUNT(*) AS cnt FROM slides WHERE COALESCE(is_active, 1) = 1"),
    'images' => (int) adminScalar($conn, "SELECT COUNT(*) AS cnt FROM images WHERE COALESCE(is_active, 1) = 1"),
    'ai_screenings' => (int) adminScalar($conn, "SELECT COUNT(*) AS cnt FROM ai_results WHERE inference_failed = 0"),
    'failed_screenings' => (int) adminScalar($conn, "SELECT COUNT(*) AS cnt FROM ai_results WHERE inference_failed = 1"),
    'suspected_tb' => (int) adminScalar($conn, "SELECT COUNT(*) AS cnt FROM ai_results WHERE inference_failed = 0 AND prediction = 'positive'"),
    'pending_ai_reviews' => (int) adminScalar($conn, "SELECT COUNT(*) AS cnt FROM ai_results WHERE COALESCE(NULLIF(review_status, ''), 'Pending') IN ('Pending', 'pending')"),
    'reviewed_ai_results' => (int) adminScalar($conn, "SELECT COUNT(*) AS cnt FROM ai_results WHERE COALESCE(NULLIF(review_status, ''), '') NOT IN ('', 'Pending', 'pending')"),
    'reports_ready' => (int) adminScalar($conn, "SELECT COUNT(*) AS cnt FROM ai_results WHERE json_report_path IS NOT NULL AND json_report_path != ''"),
    'active_users' => (int) adminScalar($conn, "SELECT COUNT(*) AS cnt FROM users WHERE is_active = 1"),
    'recent_users' => (int) adminScalar($conn, "SELECT COUNT(*) AS cnt FROM users WHERE is_active = 1 AND last_login >= DATE_SUB(NOW(), INTERVAL 7 DAY)"),
    'pending_labels' => (int) adminScalar($conn, "SELECT COUNT(*) AS cnt FROM labels WHERE verification_status IN ('pending', 'needs_review')"),
];

$reviewCompletion = adminPercent($stats['reviewed_ai_results'], $stats['ai_screenings']);
$screeningYield = adminPercent($stats['suspected_tb'], $stats['ai_screenings']);
$reportCoverage = adminPercent($stats['reports_ready'], $stats['ai_screenings']);

$workflowCounts = [
    'Patients' => $stats['active_patients'],
    'Specimens' => $stats['specimens'],
    'Images' => $stats['images'],
    'Screened' => $stats['ai_screenings'],
    'Reviewed' => $stats['reviewed_ai_results'],
    'Reports' => $stats['reports_ready'],
];

$districtRows = adminRows($conn, "
    SELECT
        COALESCE(NULLIF(TRIM(p.district), ''), 'Not recorded') AS district,
        COUNT(DISTINCT p.patient_id) AS patients,
        COUNT(DISTINCT s.slide_id) AS specimens,
        COUNT(DISTINCT i.image_id) AS images,
        COUNT(DISTINCT CASE WHEN ar.inference_failed = 0 THEN ar.result_id END) AS screenings,
        COUNT(DISTINCT CASE WHEN ar.inference_failed = 0 AND ar.prediction = 'positive' THEN ar.result_id END) AS suspected_tb
    FROM patients p
    LEFT JOIN slides s ON p.patient_id = s.patient_id
    LEFT JOIN images i ON s.slide_id = i.slide_id
    LEFT JOIN ai_results ar ON s.slide_id = ar.slide_id
    WHERE COALESCE(p.is_active, 1) = 1
    GROUP BY COALESCE(NULLIF(TRIM(p.district), ''), 'Not recorded')
    ORDER BY patients DESC, screenings DESC
    LIMIT 8
");

$facilityRows = adminRows($conn, "
    SELECT
        COALESCE(NULLIF(TRIM(p.hospital), ''), 'Not recorded') AS facility,
        COUNT(DISTINCT p.patient_id) AS patients,
        COUNT(DISTINCT p.district) AS districts,
        COUNT(DISTINCT s.slide_id) AS specimens,
        COUNT(DISTINCT CASE WHEN ar.inference_failed = 0 THEN ar.result_id END) AS screenings,
        COUNT(DISTINCT CASE WHEN COALESCE(NULLIF(ar.review_status, ''), 'Pending') NOT IN ('Pending', 'pending') THEN ar.result_id END) AS reviewed
    FROM patients p
    LEFT JOIN slides s ON p.patient_id = s.patient_id
    LEFT JOIN ai_results ar ON s.slide_id = ar.slide_id
    WHERE COALESCE(p.is_active, 1) = 1
    GROUP BY COALESCE(NULLIF(TRIM(p.hospital), ''), 'Not recorded')
    ORDER BY patients DESC, screenings DESC
    LIMIT 8
");

$districtChartLabels = array_map(fn($row) => $row['district'], array_slice($districtRows, 0, 6));
$districtChartValues = array_map(fn($row) => (int) $row['patients'], array_slice($districtRows, 0, 6));
$facilityChartLabels = array_map(fn($row) => $row['facility'], array_slice($facilityRows, 0, 6));
$facilityChartValues = array_map(fn($row) => (int) $row['screenings'], array_slice($facilityRows, 0, 6));

$outcomeRaw = adminKeyCounts(
    $conn,
    "SELECT COALESCE(NULLIF(prediction, ''), 'indeterminate') AS prediction, COUNT(*) AS cnt
     FROM ai_results
     WHERE inference_failed = 0
     GROUP BY COALESCE(NULLIF(prediction, ''), 'indeterminate')",
    'prediction'
);
$outcomeCounts = [
    'Suspected TB' => $outcomeRaw['positive'] ?? 0,
    'Low suspicion' => $outcomeRaw['negative'] ?? 0,
    'Indeterminate' => $outcomeRaw['indeterminate'] ?? 0,
];

$reviewRaw = adminKeyCounts(
    $conn,
    "SELECT COALESCE(NULLIF(review_status, ''), 'Pending') AS review_status, COUNT(*) AS cnt
     FROM ai_results
     GROUP BY COALESCE(NULLIF(review_status, ''), 'Pending')",
    'review_status'
);
$reviewCounts = [
    'Pending' => ($reviewRaw['Pending'] ?? 0) + ($reviewRaw['pending'] ?? 0),
    'Reviewed' => ($reviewRaw['Reviewed'] ?? 0) + ($reviewRaw['reviewed'] ?? 0),
    'Approved' => ($reviewRaw['Approved'] ?? 0) + ($reviewRaw['approved'] ?? 0),
    'Rejected' => ($reviewRaw['Rejected'] ?? 0) + ($reviewRaw['rejected'] ?? 0),
];

$monthlyRaw = adminKeyCounts(
    $conn,
    "SELECT DATE(analysis_datetime) AS analysis_date, COUNT(*) AS cnt
     FROM ai_results
     WHERE analysis_datetime >= '{$thirtyDaysAgo} 00:00:00'
     GROUP BY DATE(analysis_datetime)
     ORDER BY analysis_date",
    'analysis_date'
);
$monthlyLabels = [];
$monthlyValues = [];
for ($i = 29; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-{$i} days"));
    if ($i % 5 === 0 || $i === 29 || $i === 0) {
        $monthlyLabels[] = date('M j', strtotime($date));
    } else {
        $monthlyLabels[] = '';
    }
    $monthlyValues[] = $monthlyRaw[$date] ?? 0;
}

$roleRows = adminRows($conn, "
    SELECT role, COUNT(*) AS total_users,
           SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_users,
           SUM(CASE WHEN last_login >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS active_7days
    FROM users
    GROUP BY role
    ORDER BY total_users DESC
");

$recentActivity = adminRows($conn, "
    SELECT al.action, al.entity_type, al.entity_id, al.created_at, u.username, u.first_name, u.last_name, u.role
    FROM audit_logs al
    LEFT JOIN users u ON al.user_id = u.user_id
    ORDER BY al.created_at DESC
    LIMIT 8
");

$pendingReviews = adminRows($conn, "
    SELECT ar.result_id, ar.slide_id, ar.prediction, ar.predicted_grade, ar.review_status, ar.analysis_datetime,
           s.slide_code, s.lab_number,
           COALESCE(NULLIF(TRIM(p.district), ''), 'Not recorded') AS district,
           COALESCE(NULLIF(TRIM(p.hospital), ''), 'Not recorded') AS facility
    FROM ai_results ar
    JOIN slides s ON ar.slide_id = s.slide_id
    LEFT JOIN patients p ON s.patient_id = p.patient_id
    WHERE COALESCE(NULLIF(ar.review_status, ''), 'Pending') IN ('Pending', 'pending')
    ORDER BY ar.analysis_datetime DESC
    LIMIT 6
");

$chartPayload = [
    'workflow' => ['labels' => array_keys($workflowCounts), 'values' => array_values($workflowCounts)],
    'outcomes' => ['labels' => array_keys($outcomeCounts), 'values' => array_values($outcomeCounts)],
    'reviews' => ['labels' => array_keys($reviewCounts), 'values' => array_values($reviewCounts)],
    'districts' => ['labels' => $districtChartLabels, 'values' => $districtChartValues],
    'facilities' => ['labels' => $facilityChartLabels, 'values' => $facilityChartValues],
    'trend' => ['labels' => $monthlyLabels, 'values' => $monthlyValues],
];

require_once '../../includes/header.php';
?>

<div class="afya-dashboard afya-admin-dashboard">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">Government-ready health systems oversight</div>
            <h1>Administrative Operations Dashboard</h1>
            <p>
                Welcome, <strong><?= htmlspecialchars($username) ?></strong>. Monitor district coverage, facility workload,
                AI-assisted TB screening activity, laboratory review readiness, and system accountability.
            </p>
        </div>
        <div class="afya-command-actions">
            <a href="/AI_TB/modules/admin/users/list.php" class="btn btn-outline-primary"><i class="fas fa-users-cog"></i> Manage Users</a>
            <a href="/AI_TB/modules/admin/audit-logs.php" class="btn btn-outline-primary"><i class="fas fa-clipboard-list"></i> Audit Logs</a>
            <a href="/AI_TB/modules/ai_analysis/list.php" class="btn btn-primary"><i class="fas fa-robot"></i> Screening Workspace</a>
        </div>
    </section>

    <section class="afya-kpi-grid afya-kpi-grid--four">
        <a class="afya-kpi" href="/AI_TB/modules/patients/list.php">
            <span class="afya-kpi__icon"><i class="fas fa-users"></i></span>
            <span class="afya-kpi__label">Patients Reached</span>
            <strong><?= number_format($stats['active_patients']) ?></strong>
            <small><?= number_format($stats['districts']) ?> districts | <?= number_format($stats['facilities']) ?> facilities</small>
        </a>
        <a class="afya-kpi" href="/AI_TB/modules/ai_analysis/list.php">
            <span class="afya-kpi__icon afya-kpi__icon--green"><i class="fas fa-robot"></i></span>
            <span class="afya-kpi__label">AI-Assisted Screenings</span>
            <strong><?= number_format($stats['ai_screenings']) ?></strong>
            <small><?= $screeningYield ?> suspected TB support rate</small>
        </a>
        <a class="afya-kpi afya-kpi--attention" href="/AI_TB/modules/ai_analysis/list.php">
            <span class="afya-kpi__icon afya-kpi__icon--amber"><i class="fas fa-clipboard-check"></i></span>
            <span class="afya-kpi__label">Review Queue</span>
            <strong><?= number_format($stats['pending_ai_reviews']) ?></strong>
            <small><?= $reviewCompletion ?> review completion</small>
        </a>
        <a class="afya-kpi" href="/AI_TB/modules/ai_analysis/list.php">
            <span class="afya-kpi__icon afya-kpi__icon--green"><i class="fas fa-file-medical"></i></span>
            <span class="afya-kpi__label">Report Readiness</span>
            <strong><?= $reportCoverage ?></strong>
            <small><?= number_format($stats['reports_ready']) ?> digital reports ready</small>
        </a>
    </section>

    <section class="afya-dashboard-grid">
        <div class="afya-panel afya-panel--wide">
            <div class="afya-panel__header">
                <div>
                    <h2>Screening Workflow Funnel</h2>
                    <p>End-to-end platform volume from registration to reporting.</p>
                </div>
            </div>
            <div class="afya-chart-wrap afya-chart-wrap--bar">
                <canvas id="workflowChart"></canvas>
            </div>
        </div>

        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>Preliminary Screening Outcomes</h2>
                    <p>AI-assisted screening support categories.</p>
                </div>
            </div>
            <div class="afya-chart-wrap">
                <canvas id="outcomeChart"></canvas>
            </div>
        </div>

        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>Laboratory Review Status</h2>
                    <p>Human review progress for AI-assisted outputs.</p>
                </div>
            </div>
            <div class="afya-chart-wrap">
                <canvas id="reviewChart"></canvas>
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
                    <p>AI-assisted screenings by facility.</p>
                </div>
            </div>
            <div class="afya-chart-wrap afya-chart-wrap--bar">
                <canvas id="facilityChart"></canvas>
            </div>
        </div>

        <div class="afya-panel afya-panel--wide">
            <div class="afya-panel__header">
                <div>
                    <h2>30-Day Screening Trend</h2>
                    <p>Recent AI-assisted screening throughput.</p>
                </div>
            </div>
            <div class="afya-chart-wrap afya-chart-wrap--bar">
                <canvas id="trendChart"></canvas>
            </div>
        </div>
    </section>

    <section class="afya-work-grid">
        <div class="afya-panel afya-panel--wide">
            <div class="afya-panel__header">
                <div>
                    <h2>District Monitoring</h2>
                    <p>Coverage, screening volume, and suspected TB support by district.</p>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table afya-table align-middle">
                    <thead>
                        <tr>
                            <th>District</th>
                            <th>Patients</th>
                            <th>Specimens</th>
                            <th>Images</th>
                            <th>Screenings</th>
                            <th>Suspected TB Support</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($districtRows): ?>
                            <?php foreach ($districtRows as $row): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($row['district']) ?></strong></td>
                                <td><?= number_format((int) $row['patients']) ?></td>
                                <td><?= number_format((int) $row['specimens']) ?></td>
                                <td><?= number_format((int) $row['images']) ?></td>
                                <td><?= number_format((int) $row['screenings']) ?></td>
                                <td><?= number_format((int) $row['suspected_tb']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No district data has been recorded yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>Platform Readiness</h2>
                    <p>Operational signals that matter for scale-up.</p>
                </div>
            </div>
            <div class="afya-list">
                <div class="afya-list-item">
                    <div><strong><?= number_format($stats['active_users']) ?></strong><span>Active system users</span></div>
                    <span class="afya-pill afya-pill--negative"><?= number_format($stats['recent_users']) ?> recent</span>
                </div>
                <div class="afya-list-item">
                    <div><strong><?= number_format($stats['failed_screenings']) ?></strong><span>Python/AI runtime failures</span></div>
                    <span class="afya-pill <?= $stats['failed_screenings'] > 0 ? 'afya-pill--indeterminate' : 'afya-pill--negative' ?>"><?= $stats['failed_screenings'] > 0 ? 'Attention' : 'Stable' ?></span>
                </div>
                <div class="afya-list-item">
                    <div><strong><?= number_format($stats['pending_labels']) ?></strong><span>Quality labels pending review</span></div>
                    <a href="/AI_TB/modules/labelling/review-labels.php" class="btn btn-sm btn-outline-primary">Open</a>
                </div>
                <div class="afya-list-item">
                    <div><strong><?= number_format($stats['reports_ready']) ?></strong><span>Screening reports generated</span></div>
                    <span class="afya-pill afya-pill--negative"><?= $reportCoverage ?></span>
                </div>
            </div>
        </div>
    </section>

    <section class="afya-work-grid">
        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>Facility Performance</h2>
                    <p>Facilities contributing to the screening network.</p>
                </div>
            </div>
            <div class="afya-list">
                <?php if ($facilityRows): ?>
                    <?php foreach ($facilityRows as $row): ?>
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
                    <h2>Pending AI Result Reviews</h2>
                    <p>Results waiting for laboratory review.</p>
                </div>
                <a href="/AI_TB/modules/ai_analysis/list.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="afya-list">
                <?php if ($pendingReviews): ?>
                    <?php foreach ($pendingReviews as $row): ?>
                    <div class="afya-list-item">
                        <div>
                            <strong><?= htmlspecialchars($row['slide_code']) ?></strong>
                            <span><?= htmlspecialchars($row['district']) ?> | <?= htmlspecialchars($row['facility']) ?></span>
                        </div>
                        <a href="/AI_TB/modules/slides/view.php?id=<?= (int) $row['slide_id'] ?>" class="btn btn-sm btn-primary">Review</a>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="afya-empty">No AI-assisted screening result is pending review.</div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="afya-work-grid">
        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>User Roles</h2>
                    <p>Human capacity available in the platform.</p>
                </div>
                <a href="/AI_TB/modules/admin/users/list.php" class="btn btn-sm btn-outline-primary">Manage</a>
            </div>
            <div class="afya-list">
                <?php foreach ($roleRows as $row): ?>
                <div class="afya-list-item">
                    <div>
                        <strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', $row['role']))) ?></strong>
                        <span><?= number_format((int) $row['active_7days']) ?> active in last 7 days</span>
                    </div>
                    <span class="afya-pill afya-pill--negative"><?= number_format((int) $row['active_users']) ?>/<?= number_format((int) $row['total_users']) ?> active</span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="afya-panel">
            <div class="afya-panel__header">
                <div>
                    <h2>Recent Audit Activity</h2>
                    <p>Traceability for system actions.</p>
                </div>
                <a href="/AI_TB/modules/admin/audit-logs.php" class="btn btn-sm btn-outline-primary">Open Logs</a>
            </div>
            <div class="afya-list">
                <?php if ($recentActivity): ?>
                    <?php foreach ($recentActivity as $row): ?>
                    <div class="afya-list-item">
                        <div>
                            <strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', $row['action']))) ?></strong>
                            <span>
                                <?= htmlspecialchars($row['first_name'] || $row['last_name'] ? trim($row['first_name'] . ' ' . $row['last_name']) : ($row['username'] ?: 'System')) ?>
                                | <?= htmlspecialchars($row['entity_type']) ?>
                            </span>
                        </div>
                        <small><?= timeAgo($row['created_at']) ?></small>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="afya-empty">No audit activity has been recorded yet.</div>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>

<script>
const afyaAdminCharts = <?= json_encode($chartPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const afyaAdminPalette = {
    blue: '#2563eb',
    teal: '#0f9f8f',
    green: '#16a34a',
    amber: '#d97706',
    red: '#dc2626',
    slate: '#475569',
    cyan: '#0891b2'
};

function setupAdminCanvas(canvas) {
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

function drawAdminEmpty(ctx, width, height) {
    ctx.fillStyle = '#64748b';
    ctx.textAlign = 'center';
    ctx.fillText('No data available yet', width / 2, height / 2);
}

function truncateAdminLabel(label, max = 14) {
    return label && label.length > max ? label.slice(0, max - 1) + '.' : label;
}

function drawAdminBarChart(id, labels, values, colors) {
    const canvas = document.getElementById(id);
    if (!canvas) return;
    const { ctx, width, height } = setupAdminCanvas(canvas);
    const numericValues = values.map(value => Number(value || 0));
    const max = Math.max(...numericValues, 0);
    if (!max) {
        drawAdminEmpty(ctx, width, height);
        return;
    }

    const margin = { top: 18, right: 16, bottom: 58, left: 36 };
    const plotWidth = width - margin.left - margin.right;
    const plotHeight = height - margin.top - margin.bottom;
    const gap = Math.max(6, Math.min(12, plotWidth / Math.max(labels.length, 1) * 0.12));
    const barWidth = Math.max(10, (plotWidth - gap * (labels.length - 1)) / labels.length);

    ctx.strokeStyle = '#e2e8f0';
    ctx.lineWidth = 1;
    for (let i = 0; i <= 3; i++) {
        const y = margin.top + (plotHeight / 3) * i;
        ctx.beginPath();
        ctx.moveTo(margin.left, y);
        ctx.lineTo(width - margin.right, y);
        ctx.stroke();
    }

    numericValues.forEach((value, index) => {
        const x = margin.left + index * (barWidth + gap);
        const barHeight = (value / max) * plotHeight;
        const y = margin.top + plotHeight - barHeight;
        ctx.fillStyle = Array.isArray(colors) ? colors[index % colors.length] : colors;
        ctx.beginPath();
        ctx.roundRect(x, y, barWidth, barHeight, 7);
        ctx.fill();
        ctx.fillStyle = '#0f2b43';
        ctx.textAlign = 'center';
        ctx.font = '700 11px "Segoe UI", Arial, sans-serif';
        ctx.fillText(value, x + barWidth / 2, y - 7);
        ctx.fillStyle = '#64748b';
        ctx.font = '10px "Segoe UI", Arial, sans-serif';
        ctx.fillText(truncateAdminLabel(labels[index], labels.length > 10 ? 7 : 14), x + barWidth / 2, height - 24);
    });
}

function drawAdminPieChart(id, labels, values, colors, donut = true) {
    const canvas = document.getElementById(id);
    if (!canvas) return;
    const { ctx, width, height } = setupAdminCanvas(canvas);
    const numericValues = values.map(value => Number(value || 0));
    const total = numericValues.reduce((sum, value) => sum + value, 0);
    if (!total) {
        drawAdminEmpty(ctx, width, height);
        return;
    }

    const radius = Math.min(width * 0.27, height * 0.34);
    const cx = width * 0.34;
    const cy = height * 0.47;
    let start = -Math.PI / 2;

    numericValues.forEach((value, index) => {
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
    let legendY = Math.max(36, cy - labels.length * 14);
    labels.forEach((label, index) => {
        ctx.fillStyle = colors[index % colors.length];
        ctx.beginPath();
        ctx.roundRect(legendX, legendY - 9, 12, 12, 3);
        ctx.fill();
        ctx.fillStyle = '#334155';
        ctx.textAlign = 'left';
        ctx.font = '12px "Segoe UI", Arial, sans-serif';
        ctx.fillText(`${truncateAdminLabel(label, 16)} (${numericValues[index]})`, legendX + 18, legendY + 1);
        legendY += 24;
    });
}

function renderAfyaAdminCharts() {
    const categoricalColors = [afyaAdminPalette.blue, afyaAdminPalette.teal, afyaAdminPalette.cyan, afyaAdminPalette.green, afyaAdminPalette.amber, afyaAdminPalette.slate];
    drawAdminBarChart('workflowChart', afyaAdminCharts.workflow.labels, afyaAdminCharts.workflow.values, categoricalColors);
    drawAdminPieChart('outcomeChart', afyaAdminCharts.outcomes.labels, afyaAdminCharts.outcomes.values, [afyaAdminPalette.red, afyaAdminPalette.green, afyaAdminPalette.amber], true);
    drawAdminPieChart('reviewChart', afyaAdminCharts.reviews.labels, afyaAdminCharts.reviews.values, [afyaAdminPalette.amber, afyaAdminPalette.blue, afyaAdminPalette.green, afyaAdminPalette.red], true);
    drawAdminBarChart('districtChart', afyaAdminCharts.districts.labels, afyaAdminCharts.districts.values, afyaAdminPalette.blue);
    drawAdminBarChart('facilityChart', afyaAdminCharts.facilities.labels, afyaAdminCharts.facilities.values, afyaAdminPalette.teal);
    drawAdminBarChart('trendChart', afyaAdminCharts.trend.labels, afyaAdminCharts.trend.values, afyaAdminPalette.green);
}

if (CanvasRenderingContext2D.prototype.roundRect) {
    renderAfyaAdminCharts();
    window.addEventListener('resize', () => {
        window.clearTimeout(window.afyaAdminChartResizeTimer);
        window.afyaAdminChartResizeTimer = window.setTimeout(renderAfyaAdminCharts, 180);
    });
}
</script>

<?php require_once '../../includes/footer.php'; ?>
