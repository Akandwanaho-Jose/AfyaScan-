<?php
/**
 * Patient Registry - AfyaScan AI
 * Display patients with search and filter options.
 */

$pageTitle = "Patients - AfyaScan AI";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

$search = trim(get('search', ''));
$hiv_filter = trim(get('hiv_status', ''));

$query = "SELECT patient_id, patient_number, first_name, surname, age, sex, hiv_status,
          contact_number, district, hospital, ip_number, op_number, created_at
          FROM patients
          WHERE is_active = 1";

if (!empty($search)) {
    $safe_search = sanitize($search);
    $query .= " AND (first_name LIKE '%{$safe_search}%'
                 OR surname LIKE '%{$safe_search}%'
                 OR patient_number LIKE '%{$safe_search}%'
                 OR contact_number LIKE '%{$safe_search}%'
                 OR ip_number LIKE '%{$safe_search}%'
                 OR op_number LIKE '%{$safe_search}%'
                 OR district LIKE '%{$safe_search}%')";
}

if (!empty($hiv_filter)) {
    $safe_hiv_filter = sanitize($hiv_filter);
    $query .= " AND hiv_status = '{$safe_hiv_filter}'";
}

$query .= " ORDER BY patient_id DESC";
$result = $conn->query($query);

$hiv_counts = [
    'positive' => 0,
    'negative' => 0,
    'unknown' => 0
];

$count_query = "SELECT hiv_status, COUNT(*) as count FROM patients WHERE is_active = 1 GROUP BY hiv_status";
$count_result = $conn->query($count_query);
if ($count_result) {
    while ($row = $count_result->fetch_assoc()) {
        $status = $row['hiv_status'] ?: 'unknown';
        if (array_key_exists($status, $hiv_counts)) {
            $hiv_counts[$status] = (int) $row['count'];
        }
    }
}

$total_patients = array_sum($hiv_counts);
$shown_patients = $result ? $result->num_rows : 0;
$active_filters = !empty($search) || !empty($hiv_filter);

require_once '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">Patient registry</div>
            <h1>Patients</h1>
            <p>
                Search, review, and manage patient records linked to specimen collection,
                microscopy images, AI-assisted screening, and laboratory review.
            </p>
        </div>
        <div class="afya-command-actions">
            <a href="../dashboard/index.php" class="btn btn-outline-primary">
                <i class="fas fa-chart-line"></i> Dashboard
            </a>
            <?php if (hasPermission('patients', 'create')): ?>
            <a href="add.php" class="btn btn-primary">
                <i class="fas fa-user-plus"></i> Add Patient
            </a>
            <?php endif; ?>
        </div>
    </section>

    <section class="afya-kpi-grid afya-kpi-grid--four">
        <a class="afya-kpi" href="list.php">
            <span class="afya-kpi__icon"><i class="fas fa-users"></i></span>
            <span class="afya-kpi__label">Total Patients</span>
            <strong><?= number_format($total_patients) ?></strong>
            <small>Active records</small>
        </a>
        <a class="afya-kpi" href="?hiv_status=positive">
            <span class="afya-kpi__icon afya-kpi__icon--red"><i class="fas fa-circle-exclamation"></i></span>
            <span class="afya-kpi__label">HIV Positive</span>
            <strong><?= number_format($hiv_counts['positive']) ?></strong>
            <small>Clinical context recorded</small>
        </a>
        <a class="afya-kpi" href="?hiv_status=negative">
            <span class="afya-kpi__icon afya-kpi__icon--green"><i class="fas fa-circle-check"></i></span>
            <span class="afya-kpi__label">HIV Negative</span>
            <strong><?= number_format($hiv_counts['negative']) ?></strong>
            <small>Clinical context recorded</small>
        </a>
        <a class="afya-kpi" href="?hiv_status=unknown">
            <span class="afya-kpi__icon afya-kpi__icon--amber"><i class="fas fa-circle-question"></i></span>
            <span class="afya-kpi__label">Unknown</span>
            <strong><?= number_format($hiv_counts['unknown']) ?></strong>
            <small>Needs completion</small>
        </a>
    </section>

    <?php if (isset($_SESSION['success_message'])): ?>
        <?php echo showSuccess($_SESSION['success_message']); ?>
        <?php unset($_SESSION['success_message']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['error_message'])): ?>
        <?php echo showError($_SESSION['error_message']); ?>
        <?php unset($_SESSION['error_message']); ?>
    <?php endif; ?>

    <section class="afya-panel">
        <div class="afya-panel__header">
            <div>
                <h2>Find Patients</h2>
                <p>Filter by patient identifier, contact details, district, or HIV status.</p>
            </div>
            <?php if ($active_filters): ?>
            <a href="list.php" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-rotate-left"></i> Clear
            </a>
            <?php endif; ?>
        </div>
        <form method="GET" action="" class="afya-filter-bar">
            <div class="afya-filter-field afya-filter-field--wide">
                <label for="search">Search</label>
                <input
                    type="text"
                    id="search"
                    name="search"
                    class="form-control"
                    placeholder="Name, patient number, phone, IP/OP, district"
                    value="<?= htmlspecialchars($search) ?>"
                >
            </div>

            <div class="afya-filter-field">
                <label for="hiv_status">HIV Status</label>
                <select id="hiv_status" name="hiv_status" class="form-select">
                    <option value="">All Statuses</option>
                    <option value="positive" <?= $hiv_filter === 'positive' ? 'selected' : '' ?>>Positive</option>
                    <option value="negative" <?= $hiv_filter === 'negative' ? 'selected' : '' ?>>Negative</option>
                    <option value="unknown" <?= $hiv_filter === 'unknown' ? 'selected' : '' ?>>Unknown</option>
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
                <h2>Patient Records</h2>
                <p>
                    Showing <?= number_format($shown_patients) ?> patient<?= $shown_patients === 1 ? '' : 's' ?>
                    <?php if ($active_filters): ?>matching the current filters<?php endif; ?>.
                </p>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table afya-table align-middle" data-sortable>
                <thead>
                    <tr>
                        <th data-sort>Patient</th>
                        <th data-sort>Age / Sex</th>
                        <th data-sort>HIV Status</th>
                        <th data-sort>District</th>
                        <th data-sort>Facility</th>
                        <th data-sort>Identifiers</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && $result->num_rows > 0): ?>
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <?php
                            $hiv_status = $row['hiv_status'] ?: 'unknown';
                            $hiv_class = [
                                'positive' => 'positive',
                                'negative' => 'negative',
                                'unknown' => 'indeterminate',
                            ][$hiv_status] ?? 'indeterminate';
                            ?>
                            <tr>
                                <td>
                                    <div class="afya-record-title">
                                        <strong><?= htmlspecialchars(trim($row['first_name'] . ' ' . $row['surname'])) ?></strong>
                                        <span><?= htmlspecialchars($row['patient_number'] ?: 'Patient number pending') ?></span>
                                    </div>
                                </td>
                                <td>
                                    <?= (int) $row['age'] ?> years
                                    <span class="text-muted">/ <?= htmlspecialchars(ucfirst($row['sex'])) ?></span>
                                </td>
                                <td>
                                    <span class="afya-pill afya-pill--<?= $hiv_class ?>">
                                        <?= htmlspecialchars(ucfirst($hiv_status)) ?>
                                    </span>
                                </td>
                                <td><?= htmlspecialchars($row['district'] ?: 'Not recorded') ?></td>
                                <td><?= htmlspecialchars($row['hospital'] ?: 'Not recorded') ?></td>
                                <td>
                                    <div class="afya-mini-stack">
                                        <?php if (!empty($row['ip_number']) && $row['ip_number'] !== '-'): ?>
                                            <span>IP: <?= htmlspecialchars($row['ip_number']) ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($row['op_number']) && $row['op_number'] !== '-'): ?>
                                            <span>OP: <?= htmlspecialchars($row['op_number']) ?></span>
                                        <?php endif; ?>
                                        <?php if ((empty($row['ip_number']) || $row['ip_number'] === '-') && (empty($row['op_number']) || $row['op_number'] === '-')): ?>
                                            <span class="text-muted">Not recorded</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="afya-row-actions">
                                        <a href="view.php?id=<?= (int) $row['patient_id'] ?>" class="btn btn-sm btn-outline-primary">
                                            View
                                        </a>
                                        <a href="edit.php?id=<?= (int) $row['patient_id'] ?>" class="btn btn-sm btn-outline-secondary">
                                            Edit
                                        </a>
                                        <?php if (hasPermission('patients', 'delete')): ?>
                                            <a href="delete.php?id=<?= (int) $row['patient_id'] ?>"
                                               class="btn btn-sm btn-outline-danger"
                                               onclick="return confirm('Archive this patient and linked workflow records? The records will be preserved for audit history.')">
                                                Archive
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7">
                                <div class="afya-empty-state">
                                    <i class="fas fa-user-plus"></i>
                                    <strong>No patients found</strong>
                                    <span>
                                        <?php if ($active_filters): ?>
                                            No records match the current filters.
                                        <?php else: ?>
                                            Register the first patient to begin a screening workflow.
                                        <?php endif; ?>
                                    </span>
                                    <?php if (!$active_filters && hasPermission('patients', 'create')): ?>
                                        <a href="add.php" class="btn btn-primary">Add Patient</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php require_once '../../includes/footer.php'; ?>
