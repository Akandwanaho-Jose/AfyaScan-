<?php
/**
 * TB Slides List - AfyaScan AI
 * Display microscopy specimens for screening workflow support.
 */

$pageTitle = "Microscopy Specimens";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

// Get search and filter parameters
$search = get('search', '');
$sample_type_filter = get('sample_type', '');
$quality_filter = get('sample_quality', '');
$status_filter = get('status', '');
$smear_grade_filter = get('smear_grade', '');

// Build query
$query = "SELECT s.slide_id, s.slide_code, s.lab_number, s.collection_date, s.sample_type,
          s.sample_quality, s.staining_method, s.smear_grade, s.status,
          p.patient_number, p.first_name, p.surname, p.hiv_status
          FROM slides s
          INNER JOIN patients p ON s.patient_id = p.patient_id
          WHERE 1=1";

// Add search filter
if (!empty($search)) {
    $search = sanitize($search);
    $query .= " AND (s.slide_code LIKE '%{$search}%'
                 OR s.lab_number LIKE '%{$search}%'
                 OR p.patient_number LIKE '%{$search}%'
                 OR p.first_name LIKE '%{$search}%'
                 OR p.surname LIKE '%{$search}%')";
}

// Add filters
if (!empty($sample_type_filter)) {
    $sample_type_filter = sanitize($sample_type_filter);
    $query .= " AND s.sample_type = '{$sample_type_filter}'";
}

if (!empty($quality_filter)) {
    $quality_filter = sanitize($quality_filter);
    $query .= " AND s.sample_quality = '{$quality_filter}'";
}

if (!empty($status_filter)) {
    $status_filter = sanitize($status_filter);
    $query .= " AND s.status = '{$status_filter}'";
}

if (!empty($smear_grade_filter)) {
    $smear_grade_filter = sanitize($smear_grade_filter);
    $query .= " AND s.smear_grade = '{$smear_grade_filter}'";
}

$query .= " ORDER BY s.collection_date DESC, s.slide_id DESC";

$result = $conn->query($query);

// Get summary statistics
$stats_query = "SELECT
    COUNT(*) as total_slides,
    SUM(CASE WHEN sample_quality IN ('excellent', 'good') THEN 1 ELSE 0 END) as quality_slides,
    SUM(CASE WHEN smear_grade IN ('1+', '2+', '3+') THEN 1 ELSE 0 END) as positive_slides,
    SUM(CASE WHEN smear_grade = 'negative' THEN 1 ELSE 0 END) as negative_slides,
    SUM(CASE WHEN status = 'analyzed' THEN 1 ELSE 0 END) as analyzed_slides
FROM slides";
$stats = $conn->query($stats_query)->fetch_assoc();

require_once '../../includes/header.php';
?>

<div class="container">
    <div class="content-wrapper">
        <!-- Page Header -->
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
            <div>
                <h1>Microscopy Specimens</h1>
                <p style="color: #718096; margin-top: 0.5rem;">
                    Register, review, and track ZN-stained sputum specimens for AI-assisted TB screening support.
                </p>
            </div>
            <a href="add.php" class="btn btn-primary">+ Add TB Slide</a>
        </div>

        <!-- Study Progress Summary -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
            <div class="card" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 1.5rem;">
                <div style="font-size: 0.85rem; opacity: 0.9; margin-bottom: 0.5rem;">Total Slides</div>
                <div style="font-size: 2rem; font-weight: 700;">
                    <?php echo $stats['total_slides']; ?>
                </div>
                <div style="font-size: 0.75rem; opacity: 0.8; margin-top: 0.25rem;">
                    Screening workflow volume
                </div>
            </div>

            <div class="card" style="background: linear-gradient(135deg, #10B981 0%, #059669 100%); color: white; padding: 1.5rem;">
                <div style="font-size: 0.85rem; opacity: 0.9; margin-bottom: 0.5rem;">Quality Slides</div>
                <div style="font-size: 2rem; font-weight: 700;">
                    <?php echo $stats['quality_slides']; ?>
                </div>
                <div style="font-size: 0.75rem; opacity: 0.8; margin-top: 0.25rem;">Excellent + Good quality</div>
            </div>

            <div class="card" style="background: linear-gradient(135deg, #DC2626 0%, #991B1B 100%); color: white; padding: 1.5rem;">
                <div style="font-size: 0.85rem; opacity: 0.9; margin-bottom: 0.5rem;">AFB Positive</div>
                <div style="font-size: 2rem; font-weight: 700;">
                    <?php echo $stats['positive_slides']; ?>
                </div>
                <div style="font-size: 0.75rem; opacity: 0.8; margin-top: 0.25rem;">1+, 2+, 3+ grading</div>
            </div>

            <div class="card" style="background: linear-gradient(135deg, #F59E0B 0%, #D97706 100%); color: white; padding: 1.5rem;">
                <div style="font-size: 0.85rem; opacity: 0.9; margin-bottom: 0.5rem;">AI Analyzed</div>
                <div style="font-size: 2rem; font-weight: 700;">
                    <?php echo $stats['analyzed_slides']; ?>
                </div>
                <div style="font-size: 0.75rem; opacity: 0.8; margin-top: 0.25rem;">AI-assisted screening complete</div>
            </div>
        </div>

        <!-- Show success/error messages -->
        <?php if (isset($_SESSION['success_message'])): ?>
            <?php echo showSuccess($_SESSION['success_message']); ?>
            <?php unset($_SESSION['success_message']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error_message'])): ?>
            <?php echo showError($_SESSION['error_message']); ?>
            <?php unset($_SESSION['error_message']); ?>
        <?php endif; ?>

        <!-- Search and Filters -->
        <div class="card" style="margin-bottom: 1.5rem;">
            <form method="GET" action="" class="search-form">
                <div style="display: grid; grid-template-columns: 2fr 1fr 1fr 1fr 1fr auto; gap: 0.75rem; align-items: end;">
                    <div>
                        <label style="display: block; margin-bottom: 0.5rem; font-weight: 500; font-size: 0.9rem;">Search</label>
                        <input
                            type="text"
                            name="search"
                            class="form-control"
                            placeholder="Slide code, patient, lab number..."
                            value="<?php echo htmlspecialchars($search); ?>"
                        >
                    </div>

                    <div>
                        <label style="display: block; margin-bottom: 0.5rem; font-weight: 500; font-size: 0.9rem;">Sample Type</label>
                        <select name="sample_type" class="form-control">
                            <option value="">All Types</option>
                            <option value="sputum" <?php echo $sample_type_filter === 'sputum' ? 'selected' : ''; ?>>Sputum</option>
                            <option value="induced_sputum" <?php echo $sample_type_filter === 'induced_sputum' ? 'selected' : ''; ?>>Induced Sputum</option>
                            <option value="gastric_aspirate" <?php echo $sample_type_filter === 'gastric_aspirate' ? 'selected' : ''; ?>>Gastric Aspirate</option>
                        </select>
                    </div>

                    <div>
                        <label style="display: block; margin-bottom: 0.5rem; font-weight: 500; font-size: 0.9rem;">Quality</label>
                        <select name="sample_quality" class="form-control">
                            <option value="">All Qualities</option>
                            <option value="excellent" <?php echo $quality_filter === 'excellent' ? 'selected' : ''; ?>>Excellent</option>
                            <option value="good" <?php echo $quality_filter === 'good' ? 'selected' : ''; ?>>Good</option>
                            <option value="fair" <?php echo $quality_filter === 'fair' ? 'selected' : ''; ?>>Fair</option>
                            <option value="poor" <?php echo $quality_filter === 'poor' ? 'selected' : ''; ?>>Poor</option>
                        </select>
                    </div>

                    <div>
                        <label style="display: block; margin-bottom: 0.5rem; font-weight: 500; font-size: 0.9rem;">Smear Grade</label>
                        <select name="smear_grade" class="form-control">
                            <option value="">All Grades</option>
                            <option value="negative" <?php echo $smear_grade_filter === 'negative' ? 'selected' : ''; ?>>Negative</option>
                            <option value="scanty" <?php echo $smear_grade_filter === 'scanty' ? 'selected' : ''; ?>>Scanty</option>
                            <option value="1+" <?php echo $smear_grade_filter === '1+' ? 'selected' : ''; ?>>1+</option>
                            <option value="2+" <?php echo $smear_grade_filter === '2+' ? 'selected' : ''; ?>>2+</option>
                            <option value="3+" <?php echo $smear_grade_filter === '3+' ? 'selected' : ''; ?>>3+</option>
                        </select>
                    </div>

                    <div>
                        <label style="display: block; margin-bottom: 0.5rem; font-weight: 500; font-size: 0.9rem;">Status</label>
                        <select name="status" class="form-control">
                            <option value="">All Status</option>
                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="digitized" <?php echo $status_filter === 'digitized' ? 'selected' : ''; ?>>Digitized</option>
                            <option value="analyzed" <?php echo $status_filter === 'analyzed' ? 'selected' : ''; ?>>Analyzed</option>
                            <option value="reviewed" <?php echo $status_filter === 'reviewed' ? 'selected' : ''; ?>>Reviewed</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary">Filter</button>
                </div>

                <?php if (!empty($search) || !empty($sample_type_filter) || !empty($quality_filter) || !empty($status_filter) || !empty($smear_grade_filter)): ?>
                    <div style="margin-top: 0.75rem;">
                        <a href="list.php" class="btn btn-secondary btn-sm">Clear All Filters</a>
                    </div>
                <?php endif; ?>
            </form>
        </div>

        <!-- Slides Table -->
        <div class="table-responsive">
            <table data-sortable>
                <thead>
                    <tr>
                        <th data-sort>Slide Code</th>
                        <th data-sort>Patient</th>
                        <th data-sort>Collection Date</th>
                        <th data-sort>Sample Type</th>
                        <th data-sort>Quality</th>
                        <th data-sort>Smear Grade</th>
                        <th data-sort>Staining</th>
                        <th data-sort>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && $result->num_rows > 0): ?>
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <span style="font-family: monospace; font-weight: 600; color: #667eea;">
                                        <?php echo htmlspecialchars($row['slide_code']); ?>
                                    </span>
                                    <?php if (!empty($row['lab_number'])): ?>
                                        <br><span style="font-size: 0.75rem; color: #718096;">Lab: <?php echo htmlspecialchars($row['lab_number']); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['surname']); ?></strong>
                                    <br><span style="font-size: 0.75rem; color: #718096; font-family: monospace;">
                                        <?php echo htmlspecialchars($row['patient_number']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('Y-m-d', strtotime($row['collection_date'])); ?></td>
                                <td><?php echo ucfirst(str_replace('_', ' ', $row['sample_type'])); ?></td>
                                <td>
                                    <?php
                                    $quality_class = '';
                                    switch($row['sample_quality']) {
                                        case 'excellent':
                                            $quality_class = 'badge-success';
                                            break;
                                        case 'good':
                                            $quality_class = 'badge-success';
                                            break;
                                        case 'fair':
                                            $quality_class = 'badge-warning';
                                            break;
                                        case 'poor':
                                            $quality_class = 'badge-danger';
                                            break;
                                    }
                                    ?>
                                    <span class="badge <?php echo $quality_class; ?>">
                                        <?php echo ucfirst($row['sample_quality']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($row['smear_grade'])): ?>
                                        <?php
                                        $grade_class = '';
                                        switch($row['smear_grade']) {
                                            case 'negative':
                                                $grade_class = 'badge-success';
                                                break;
                                            case 'scanty':
                                                $grade_class = 'badge-warning';
                                                break;
                                            default:
                                                $grade_class = 'badge-danger';
                                        }
                                        ?>
                                        <span class="badge <?php echo $grade_class; ?>" style="font-weight: 700;">
                                            <?php echo strtoupper($row['smear_grade']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-secondary">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span style="font-size: 0.85rem;">
                                        <?php echo $row['staining_method'] === 'ziehl_neelsen' ? 'ZN' : ucfirst($row['staining_method']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php
                                    $status_class = '';
                                    switch($row['status']) {
                                        case 'pending':
                                            $status_class = 'badge-secondary';
                                            break;
                                        case 'digitized':
                                            $status_class = 'badge-info';
                                            break;
                                        case 'analyzed':
                                            $status_class = 'badge-success';
                                            break;
                                        case 'reviewed':
                                            $status_class = 'badge-primary';
                                            break;
                                        case 'excluded':
                                            $status_class = 'badge-danger';
                                            break;
                                    }
                                    ?>
                                    <span class="badge <?php echo $status_class; ?>">
                                        <?php echo ucfirst($row['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 0.5rem;">
                                        <a href="view.php?id=<?php echo $row['slide_id']; ?>"
                                           class="btn btn-sm btn-primary"
                                           title="View Details">
                                            View
                                        </a>
                                        <a href="edit.php?id=<?php echo $row['slide_id']; ?>"
                                           class="btn btn-sm btn-secondary"
                                           title="Edit Slide">
                                            Edit
                                        </a>
                                        <?php if (hasPermission('slides', 'delete')): ?>
                                            <a href="delete.php?id=<?php echo $row['slide_id']; ?>"
                                               class="btn btn-sm btn-danger"
                                               onclick="return confirm('Delete this TB slide?')"
                                               title="Delete Slide">
                                                Delete
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" style="text-align: center; padding: 3rem; color: #718096;">
                                <div>
                                    <strong>No TB slides found</strong>
                                    <p style="margin-top: 0.5rem;">
                                        <?php if (!empty($search) || !empty($sample_type_filter) || !empty($quality_filter) || !empty($status_filter)): ?>
                                            No slides match your search criteria
                                        <?php else: ?>
                                            Start by adding a microscopy specimen
                                        <?php endif; ?>
                                    </p>
                                    <?php if (empty($search) && empty($sample_type_filter)): ?>
                                        <a href="add.php" class="btn btn-primary" style="margin-top: 1rem;">Add First TB Slide</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Summary -->
        <?php if ($result && $result->num_rows > 0): ?>
            <div style="margin-top: 1.5rem; padding: 1rem; background: white; border-radius: 8px; text-align: center; color: #718096;">
                Showing <strong><?php echo $result->num_rows; ?></strong> slide(s)
                <?php
                $filters_active = [];
                if (!empty($search)) $filters_active[] = "search";
                if (!empty($sample_type_filter)) $filters_active[] = ucfirst($sample_type_filter);
                if (!empty($quality_filter)) $filters_active[] = ucfirst($quality_filter) . " quality";
                if (!empty($smear_grade_filter)) $filters_active[] = $smear_grade_filter . " grade";
                if (!empty($status_filter)) $filters_active[] = ucfirst($status_filter);

                if (!empty($filters_active)) {
                    echo " with filters: <strong>" . implode(", ", $filters_active) . "</strong>";
                }
                ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>
