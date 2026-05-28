<?php
/**
 * Labeled Images - View All Labels
 * TB AI Validation Platform - MRRH
 *
 * Shows ALL labeled images in the system (not restricted to user's own)
 * Features:
 * - Filter by status, label type, user
 * - Grid view with thumbnails
 * - Quick actions (view, edit, review)
 * - Statistics overview
 */

$pageTitle = "Labeled Images";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permission
if (!hasPermission('labelling', 'read')) {
    $_SESSION['error'] = "You don't have permission to view labeled images.";
    header("Location: ../dashboard/index.php");
    exit;
}

$user_id = getCurrentUserId();
$user_role = getCurrentUserRole();

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 24; // Grid layout
$offset = ($page - 1) * $per_page;

// Filters
$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : '';
$label_filter = isset($_GET['label']) ? sanitize($_GET['label']) : '';
$user_filter = isset($_GET['user']) ? intval($_GET['user']) : 0;
$grade_filter = isset($_GET['grade']) ? sanitize($_GET['grade']) : '';
$quality_filter = isset($_GET['quality']) ? sanitize($_GET['quality']) : '';
$confidence_filter = isset($_GET['confidence']) ? sanitize($_GET['confidence']) : '';
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';

// Build WHERE clause
$where_conditions = ["1=1"]; // Always true, for easier appending
$params = [];
$types = "";

if ($status_filter && in_array($status_filter, ['pending', 'needs_review', 'approved', 'rejected'])) {
    $where_conditions[] = "l.verification_status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

if ($label_filter && in_array($label_filter, ['positive', 'negative'])) {
    $where_conditions[] = "l.label = ?";
    $params[] = $label_filter;
    $types .= "s";
}

if ($user_filter > 0) {
    $where_conditions[] = "l.labeled_by = ?";
    $params[] = $user_filter;
    $types .= "i";
}

if ($grade_filter && in_array($grade_filter, ['negative', 'scanty', '1+', '2+', '3+'])) {
    $where_conditions[] = "l.grade = ?";
    $params[] = $grade_filter;
    $types .= "s";
}

if ($quality_filter && in_array($quality_filter, ['good', 'fair', 'poor'])) {
    $where_conditions[] = "l.image_quality = ?";
    $params[] = $quality_filter;
    $types .= "s";
}

if ($confidence_filter && in_array($confidence_filter, ['high', 'medium', 'low'])) {
    $where_conditions[] = "l.labeling_confidence = ?";
    $params[] = $confidence_filter;
    $types .= "s";
}

if ($search) {
    $where_conditions[] = "(p.patient_number LIKE ? OR s.slide_code LIKE ? OR u.username LIKE ?)";
    $search_param = "%{$search}%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "sss";
}

$where_clause = implode(" AND ", $where_conditions);

// Count total
$count_sql = "
    SELECT COUNT(*) as total
    FROM labels l
    JOIN images i ON l.image_id = i.image_id
    JOIN slides s ON i.slide_id = s.slide_id
    JOIN patients p ON s.patient_id = p.patient_id
    JOIN users u ON l.labeled_by = u.user_id
    WHERE {$where_clause}
";

$stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$total_records = $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

$total_pages = ceil($total_records / $per_page);

// Get labeled images
$sql = "
    SELECT
        l.label_id,
        l.label,
        l.grade,
        l.image_quality,
        l.labeling_confidence,
        l.verification_status,
        l.labeled_at,
        l.verified_at,
        l.bacilli_count,
        i.image_id,
        i.filename,
        i.filepath,
        i.thumbnail_path,
        i.field_number,
        i.magnification,
        i.overall_quality,
        s.slide_id,
        s.slide_code,
        s.sample_type,
        p.patient_id,
        p.patient_number,
        u.username as labeled_by_name,
        u.first_name,
        u.last_name,
        u.role as labeler_role,
        v.username as verified_by_name,
        v.first_name as verifier_first_name,
        v.last_name as verifier_last_name
    FROM labels l
    JOIN images i ON l.image_id = i.image_id
    JOIN slides s ON i.slide_id = s.slide_id
    JOIN patients p ON s.patient_id = p.patient_id
    JOIN users u ON l.labeled_by = u.user_id
    LEFT JOIN users v ON l.verified_by = v.user_id
    WHERE {$where_clause}
    ORDER BY l.labeled_at DESC
    LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($sql);
$params[] = $per_page;
$params[] = $offset;
$types .= "ii";

$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$labels = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get users list for filter
$users_list = $conn->query("
    SELECT DISTINCT u.user_id, u.username, u.first_name, u.last_name, u.role
    FROM users u
    JOIN labels l ON u.user_id = l.labeled_by
    WHERE u.is_active = 1
    ORDER BY u.first_name, u.last_name
");

// Get statistics
$stats = [
    'total_labeled' => $conn->query("SELECT COUNT(*) as cnt FROM labels")->fetch_assoc()['cnt'] ?? 0,
    'pending' => $conn->query("SELECT COUNT(*) as cnt FROM labels WHERE verification_status = 'pending'")->fetch_assoc()['cnt'] ?? 0,
    'needs_review' => $conn->query("SELECT COUNT(*) as cnt FROM labels WHERE verification_status = 'needs_review'")->fetch_assoc()['cnt'] ?? 0,
    'approved' => $conn->query("SELECT COUNT(*) as cnt FROM labels WHERE verification_status = 'approved'")->fetch_assoc()['cnt'] ?? 0,
    'rejected' => $conn->query("SELECT COUNT(*) as cnt FROM labels WHERE verification_status = 'rejected'")->fetch_assoc()['cnt'] ?? 0,
    'positive' => $conn->query("SELECT COUNT(*) as cnt FROM labels WHERE label = 'positive'")->fetch_assoc()['cnt'] ?? 0,
    'negative' => $conn->query("SELECT COUNT(*) as cnt FROM labels WHERE label = 'negative'")->fetch_assoc()['cnt'] ?? 0,
];

require_once '../../includes/header.php';
?>

<style>
.labeled-images-page {
    padding: 20px;
}

.stats-overview {
    background: white;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 25px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
}

.stat-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
    margin-top: 15px;
}

.stat-box {
    text-align: center;
    padding: 15px;
    background: #f8f9fa;
    border-radius: 8px;
    transition: all 0.3s;
}

.stat-box:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

.stat-number {
    font-size: 2rem;
    font-weight: bold;
    display: block;
    margin-bottom: 5px;
}

.stat-label {
    font-size: 0.85rem;
    color: #6c757d;
    text-transform: uppercase;
    font-weight: 600;
}

.stat-pending { color: #ffc107; }
.stat-needs-review { color: #ff9800; }
.stat-approved { color: #28a745; }
.stat-rejected { color: #dc3545; }
.stat-positive { color: #dc3545; }
.stat-negative { color: #28a745; }

.filters-card {
    background: white;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 25px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
}

.image-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.image-card {
    background: white;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    transition: all 0.3s ease;
    position: relative;
}

.image-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.15);
}

.image-container {
    position: relative;
    width: 100%;
    height: 220px;
    background: #f8f9fa;
    overflow: hidden;
}

.image-container img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.3s;
}

.image-card:hover .image-container img {
    transform: scale(1.05);
}

.label-badge {
    position: absolute;
    top: 10px;
    left: 10px;
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 700;
    text-transform: uppercase;
    backdrop-filter: blur(10px);
    box-shadow: 0 2px 8px rgba(0,0,0,0.2);
}

.label-positive { background: rgba(220, 53, 69, 0.95); color: white; }
.label-negative { background: rgba(40, 167, 69, 0.95); color: white; }

.status-badge {
    position: absolute;
    top: 10px;
    right: 10px;
    padding: 4px 10px;
    border-radius: 15px;
    font-size: 0.7rem;
    font-weight: 600;
    text-transform: uppercase;
    backdrop-filter: blur(10px);
}

.status-pending { background: rgba(108, 117, 125, 0.9); color: white; }
.status-needs_review { background: rgba(255, 193, 7, 0.9); color: #333; }
.status-approved { background: rgba(40, 167, 69, 0.9); color: white; }
.status-rejected { background: rgba(220, 53, 69, 0.9); color: white; }

.grade-badge {
    position: absolute;
    bottom: 10px;
    left: 10px;
    padding: 4px 10px;
    border-radius: 15px;
    font-size: 0.75rem;
    font-weight: 700;
    background: rgba(220, 53, 69, 0.95);
    color: white;
}

.image-info {
    padding: 15px;
}

.image-title {
    font-weight: 600;
    font-size: 1rem;
    margin-bottom: 5px;
    color: #2d3748;
}

.image-subtitle {
    font-size: 0.85rem;
    color: #718096;
    margin-bottom: 10px;
}

.label-details {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 8px;
    margin-bottom: 12px;
    padding: 10px;
    background: #f8f9fa;
    border-radius: 6px;
    font-size: 0.8rem;
}

.detail-item {
    display: flex;
    justify-content: space-between;
}

.detail-label {
    color: #6c757d;
    font-weight: 500;
}

.detail-value {
    font-weight: 600;
    color: #2d3748;
}

.labeler-info {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px;
    background: #e9ecef;
    border-radius: 6px;
    font-size: 0.8rem;
    margin-bottom: 10px;
}

.role-badge {
    padding: 2px 8px;
    border-radius: 10px;
    font-size: 0.65rem;
    font-weight: 600;
    text-transform: uppercase;
}

.role-admin { background: #dc3545; color: white; }
.role-microscopist { background: #007bff; color: white; }
.role-technician { background: #28a745; color: white; }
.role-researcher { background: #6f42c1; color: white; }
.role-viewer { background: #6c757d; color: white; }

.action-buttons {
    display: flex;
    gap: 5px;
}

.action-btn {
    flex: 1;
    padding: 8px;
    border-radius: 6px;
    text-align: center;
    font-size: 0.85rem;
    font-weight: 600;
    transition: all 0.2s;
    text-decoration: none;
    display: inline-block;
}

.btn-view {
    background: #007bff;
    color: white;
}

.btn-view:hover {
    background: #0056b3;
    color: white;
}

.btn-edit {
    background: #17a2b8;
    color: white;
}

.btn-edit:hover {
    background: #117a8b;
    color: white;
}

.btn-review {
    background: #ffc107;
    color: #333;
}

.btn-review:hover {
    background: #e0a800;
}

.empty-state {
    text-align: center;
    padding: 80px 20px;
}

.empty-state-icon {
    font-size: 80px;
    color: #dee2e6;
    margin-bottom: 20px;
}

.pagination {
    justify-content: center;
    margin-top: 30px;
}

@media (max-width: 768px) {
    .image-grid {
        grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    }

    .stat-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}
</style>

<div class="labeled-images-page">

    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2><i class="fas fa-check-circle"></i> Labeled Images</h2>
            <p class="text-muted mb-0">View and manage all labeled images in the system</p>
        </div>
        <a href="unlabeled-images.php" class="btn btn-primary">
            <i class="fas fa-tags"></i> Label More Images
        </a>
    </div>

    <!-- Statistics Overview -->
    <div class="stats-overview">
        <h5 class="mb-0"><i class="fas fa-chart-bar"></i> Overview Statistics</h5>
        <div class="stat-grid">
            <div class="stat-box">
                <span class="stat-number"><?= number_format($stats['total_labeled']) ?></span>
                <span class="stat-label">Total Labels</span>
            </div>
            <div class="stat-box">
                <span class="stat-number stat-pending"><?= number_format($stats['pending']) ?></span>
                <span class="stat-label">Pending</span>
            </div>
            <div class="stat-box">
                <span class="stat-number stat-needs-review"><?= number_format($stats['needs_review']) ?></span>
                <span class="stat-label">Needs Review</span>
            </div>
            <div class="stat-box">
                <span class="stat-number stat-approved"><?= number_format($stats['approved']) ?></span>
                <span class="stat-label">Approved</span>
            </div>
            <div class="stat-box">
                <span class="stat-number stat-rejected"><?= number_format($stats['rejected']) ?></span>
                <span class="stat-label">Rejected</span>
            </div>
            <div class="stat-box">
                <span class="stat-number stat-positive"><?= number_format($stats['positive']) ?></span>
                <span class="stat-label">AFB Positive</span>
            </div>
            <div class="stat-box">
                <span class="stat-number stat-negative"><?= number_format($stats['negative']) ?></span>
                <span class="stat-label">AFB Negative</span>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="filters-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0"><i class="fas fa-filter"></i> Filter Labels</h5>
            <a href="labeled-images.php" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-times"></i> Clear All Filters
            </a>
        </div>

        <form method="GET" class="row g-3">
            <!-- Search -->
            <div class="col-md-12">
                <input type="text" name="search" class="form-control"
                       placeholder="Search by patient number, slide code, or username..."
                       value="<?= htmlspecialchars($search) ?>">
            </div>

            <!-- Status Filter -->
            <div class="col-md-3">
                <label class="form-label"><i class="fas fa-flag"></i> Status</label>
                <select name="status" class="form-select">
                    <option value="">All Statuses</option>
                    <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="needs_review" <?= $status_filter === 'needs_review' ? 'selected' : '' ?>>Needs Review</option>
                    <option value="approved" <?= $status_filter === 'approved' ? 'selected' : '' ?>>Approved</option>
                    <option value="rejected" <?= $status_filter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                </select>
            </div>

            <!-- Label Type Filter -->
            <div class="col-md-3">
                <label class="form-label"><i class="fas fa-tag"></i> Label Type</label>
                <select name="label" class="form-select">
                    <option value="">All Labels</option>
                    <option value="positive" <?= $label_filter === 'positive' ? 'selected' : '' ?>>AFB Positive</option>
                    <option value="negative" <?= $label_filter === 'negative' ? 'selected' : '' ?>>AFB Negative</option>
                </select>
            </div>

            <!-- Grade Filter -->
            <div class="col-md-3">
                <label class="form-label"><i class="fas fa-layer-group"></i> Grade</label>
                <select name="grade" class="form-select">
                    <option value="">All Grades</option>
                    <option value="negative" <?= $grade_filter === 'negative' ? 'selected' : '' ?>>Negative</option>
                    <option value="scanty" <?= $grade_filter === 'scanty' ? 'selected' : '' ?>>Scanty</option>
                    <option value="1+" <?= $grade_filter === '1+' ? 'selected' : '' ?>>1+</option>
                    <option value="2+" <?= $grade_filter === '2+' ? 'selected' : '' ?>>2+</option>
                    <option value="3+" <?= $grade_filter === '3+' ? 'selected' : '' ?>>3+</option>
                </select>
            </div>

            <!-- User Filter -->
            <div class="col-md-3">
                <label class="form-label"><i class="fas fa-user"></i> Labeled By</label>
                <select name="user" class="form-select">
                    <option value="0">All Users</option>
                    <?php while ($u = $users_list->fetch_assoc()): ?>
                        <option value="<?= $u['user_id'] ?>" <?= $user_filter == $u['user_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($u['first_name'] . ' ' . $u['last_name']) ?> (<?= $u['role'] ?>)
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>

            <!-- Quality Filter -->
            <div class="col-md-4">
                <label class="form-label"><i class="fas fa-star"></i> Image Quality</label>
                <select name="quality" class="form-select">
                    <option value="">All Qualities</option>
                    <option value="good" <?= $quality_filter === 'good' ? 'selected' : '' ?>>Good</option>
                    <option value="fair" <?= $quality_filter === 'fair' ? 'selected' : '' ?>>Fair</option>
                    <option value="poor" <?= $quality_filter === 'poor' ? 'selected' : '' ?>>Poor</option>
                </select>
            </div>

            <!-- Confidence Filter -->
            <div class="col-md-4">
                <label class="form-label"><i class="fas fa-tachometer-alt"></i> Confidence</label>
                <select name="confidence" class="form-select">
                    <option value="">All Confidence Levels</option>
                    <option value="high" <?= $confidence_filter === 'high' ? 'selected' : '' ?>>High</option>
                    <option value="medium" <?= $confidence_filter === 'medium' ? 'selected' : '' ?>>Medium</option>
                    <option value="low" <?= $confidence_filter === 'low' ? 'selected' : '' ?>>Low</option>
                </select>
            </div>

            <!-- Submit -->
            <div class="col-md-4 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="fas fa-search"></i> Apply Filters
                </button>
            </div>
        </form>
    </div>

    <!-- Results Header -->
    <?php if (!empty($labels)): ?>
    <div class="row mb-3">
        <div class="col-12">
            <h5>
                <i class="fas fa-images"></i>
                Showing <?= count($labels) ?> of <?= number_format($total_records) ?> labeled images
                <?php if ($page > 1): ?>
                    (Page <?= $page ?> of <?= $total_pages ?>)
                <?php endif; ?>
            </h5>
        </div>
    </div>
    <?php endif; ?>

    <!-- Image Grid -->
    <?php if (empty($labels)): ?>
        <div class="empty-state">
            <div class="empty-state-icon">
                <i class="fas fa-search"></i>
            </div>
            <h3>No Labeled Images Found</h3>
            <p class="text-muted">
                <?php if ($status_filter || $label_filter || $user_filter || $search): ?>
                    No images match your current filters. Try adjusting your search criteria.
                <?php else: ?>
                    No images have been labeled yet.
                <?php endif; ?>
            </p>
            <a href="unlabeled-images.php" class="btn btn-primary mt-3">
                <i class="fas fa-tags"></i> Start Labeling Images
            </a>
        </div>
    <?php else: ?>
        <div class="image-grid">
            <?php foreach ($labels as $label): ?>
                <div class="image-card">
                    <!-- Image Container -->
                    <div class="image-container">
                        <?php
                        $img_src = !empty($label['thumbnail_path']) ?
                                   '../../' . ltrim($label['thumbnail_path'], '/') :
                                   '../../' . ltrim($label['filepath'], '/');
                        ?>
                        <img src="<?= htmlspecialchars($img_src) ?>"
                             alt="Field <?= $label['field_number'] ?>"
                             onerror="this.src='../../assets/images/no-image.png';">

                        <!-- Label Badge -->
                        <div class="label-badge label-<?= $label['label'] ?>">
                            <i class="fas fa-<?= $label['label'] == 'positive' ? 'plus' : 'minus' ?>-circle"></i>
                            <?= strtoupper($label['label']) ?>
                        </div>

                        <!-- Status Badge -->
                        <div class="status-badge status-<?= $label['verification_status'] ?>">
                            <?= ucfirst(str_replace('_', ' ', $label['verification_status'])) ?>
                        </div>

                        <!-- Grade Badge (for positive) -->
                        <?php if ($label['label'] == 'positive' && $label['grade']): ?>
                            <div class="grade-badge">
                                Grade: <?= $label['grade'] ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Image Info -->
                    <div class="image-info">
                        <div class="image-title">
                            <i class="fas fa-user"></i>
                            <?= htmlspecialchars($label['patient_number']) ?>
                        </div>
                        <div class="image-subtitle">
                            <i class="fas fa-microscope"></i> <?= htmlspecialchars($label['slide_code']) ?>
                            | Field <?= $label['field_number'] ?>
                        </div>

                        <!-- Label Details -->
                        <div class="label-details">
                            <?php if ($label['image_quality']): ?>
                            <div class="detail-item">
                                <span class="detail-label">Quality:</span>
                                <span class="detail-value"><?= ucfirst($label['image_quality']) ?></span>
                            </div>
                            <?php endif; ?>

                            <?php if ($label['labeling_confidence']): ?>
                            <div class="detail-item">
                                <span class="detail-label">Confidence:</span>
                                <span class="detail-value"><?= ucfirst($label['labeling_confidence']) ?></span>
                            </div>
                            <?php endif; ?>

                            <?php if ($label['bacilli_count']): ?>
                            <div class="detail-item">
                                <span class="detail-label">Bacilli:</span>
                                <span class="detail-value"><?= $label['bacilli_count'] ?></span>
                            </div>
                            <?php endif; ?>

                            <div class="detail-item">
                                <span class="detail-label">Labeled:</span>
                                <span class="detail-value"><?= date('M d, Y', strtotime($label['labeled_at'])) ?></span>
                            </div>
                        </div>

                        <!-- Labeler Info -->
                        <div class="labeler-info">
                            <i class="fas fa-user-tag"></i>
                            <span><?= htmlspecialchars($label['first_name'] . ' ' . $label['last_name']) ?></span>
                            <span class="role-badge role-<?= $label['labeler_role'] ?>">
                                <?= $label['labeler_role'] ?>
                            </span>
                        </div>

                        <!-- Verifier Info (if verified) -->
                        <?php if ($label['verified_by_name']): ?>
                        <div class="labeler-info" style="background: #d4edda;">
                            <i class="fas fa-check-circle text-success"></i>
                            <span>Verified by <?= htmlspecialchars($label['verifier_first_name'] . ' ' . $label['verifier_last_name']) ?></span>
                            <br>
                            <small class="text-muted"><?= date('M d, Y', strtotime($label['verified_at'])) ?></small>
                        </div>
                        <?php endif; ?>

                        <!-- Action Buttons -->
                        <div class="action-buttons">
                            <a href="label.php?id=<?= $label['image_id'] ?>" class="action-btn btn-view">
                                <i class="fas fa-eye"></i> View
                            </a>

                            <?php if ($label['verification_status'] == 'pending' && $label['labeled_by'] == $user_id): ?>
                                <a href="edit-label.php?id=<?= $label['label_id'] ?>" class="action-btn btn-edit">
                                    <i class="fas fa-edit"></i> Edit
                                </a>
                            <?php endif; ?>

                            <?php if (canReviewLabels() && in_array($label['verification_status'], ['pending', 'needs_review'])): ?>
                                <a href="review-labels.php?id=<?= $label['label_id'] ?>" class="action-btn btn-review">
                                    <i class="fas fa-check-double"></i> Review
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <nav aria-label="Page navigation">
            <ul class="pagination">
                <?php if ($page > 1): ?>
                <li class="page-item">
                    <a class="page-link" href="?page=1&status=<?= urlencode($status_filter) ?>&label=<?= urlencode($label_filter) ?>&user=<?= $user_filter ?>&grade=<?= urlencode($grade_filter) ?>&quality=<?= urlencode($quality_filter) ?>&confidence=<?= urlencode($confidence_filter) ?>&search=<?= urlencode($search) ?>">
                        <i class="fas fa-angle-double-left"></i>
                    </a>
                </li>
                <li class="page-item">
                    <a class="page-link" href="?page=<?= ($page-1) ?>&status=<?= urlencode($status_filter) ?>&label=<?= urlencode($label_filter) ?>&user=<?= $user_filter ?>&grade=<?= urlencode($grade_filter) ?>&quality=<?= urlencode($quality_filter) ?>&confidence=<?= urlencode($confidence_filter) ?>&search=<?= urlencode($search) ?>">
                        <i class="fas fa-angle-left"></i> Previous
                    </a>
                </li>
                <?php endif; ?>

                <?php
                $start_page = max(1, $page - 2);
                $end_page = min($total_pages, $page + 2);

                for ($i = $start_page; $i <= $end_page; $i++):
                ?>
                <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                    <a class="page-link" href="?page=<?= $i ?>&status=<?= urlencode($status_filter) ?>&label=<?= urlencode($label_filter) ?>&user=<?= $user_filter ?>&grade=<?= urlencode($grade_filter) ?>&quality=<?= urlencode($quality_filter) ?>&confidence=<?= urlencode($confidence_filter) ?>&search=<?= urlencode($search) ?>">
                        <?= $i ?>
                    </a>
                </li>
                <?php endfor; ?>

                <?php if ($page < $total_pages): ?>
                <li class="page-item">
                    <a class="page-link" href="?page=<?= ($page+1) ?>&status=<?= urlencode($status_filter) ?>&label=<?= urlencode($label_filter) ?>&user=<?= $user_filter ?>&grade=<?= urlencode($grade_filter) ?>&quality=<?= urlencode($quality_filter) ?>&confidence=<?= urlencode($confidence_filter) ?>&search=<?= urlencode($search) ?>">
                        Next <i class="fas fa-angle-right"></i>
                    </a>
                </li>
                <li class="page-item">
                    <a class="page-link" href="?page=<?= $total_pages ?>&status=<?= urlencode($status_filter) ?>&label=<?= urlencode($label_filter) ?>&user=<?= $user_filter ?>&grade=<?= urlencode($grade_filter) ?>&quality=<?= urlencode($quality_filter) ?>&confidence=<?= urlencode($confidence_filter) ?>&search=<?= urlencode($search) ?>">
                        <i class="fas fa-angle-double-right"></i>
                    </a>
                </li>
                <?php endif; ?>
            </ul>

            <div class="text-center text-muted">
                <small>
                    Showing images <?= (($page - 1) * $per_page) + 1 ?>
                    to <?= min($page * $per_page, $total_records) ?>
                    of <?= number_format($total_records) ?>
                </small>
            </div>
        </nav>
        <?php endif; ?>
    <?php endif; ?>

</div>

<?php require_once '../../includes/footer.php'; ?>