<?php
/**
 * Archive Image - TB AI Validation Platform
 * Archive digitized slide image with confirmation.
 */

$pageTitle = "Archive Image";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permission
if (!hasPermission('images', 'delete')) {
    $_SESSION['error_message'] = 'You do not have permission to delete images.';
    header('Location: list.php');
    exit();
}

// Get image ID
$image_id = intval($_GET['id'] ?? 0);

if ($image_id <= 0) {
    $_SESSION['error_message'] = 'Invalid image ID.';
    header('Location: list.php');
    exit();
}

// Fetch image details
$query = "SELECT i.*, s.slide_code, p.first_name, p.surname
          FROM images i
          LEFT JOIN slides s ON i.slide_id = s.slide_id
          LEFT JOIN patients p ON s.patient_id = p.patient_id
          WHERE i.image_id = ? AND COALESCE(i.is_active, 1) = 1";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $image_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = 'Image not found.';
    header('Location: list.php');
    exit();
}

$image = $result->fetch_assoc();
$stmt->close();

// Check if user has permission to delete
$current_user_id = $_SESSION['user_id'];
$is_admin = in_array($_SESSION['role'] ?? '', ['admin', 'super_admin']);

if (!$is_admin && $image['uploaded_by'] != $current_user_id) {
    $_SESSION['error_message'] = 'You do not have permission to delete this image.';
    header('Location: view.php?id=' . $image_id);
    exit();
}

// Handle archive confirmation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_delete'])) {
    $conn->begin_transaction();

    try {
        $delete_image = "UPDATE images SET is_active = 0, updated_at = NOW() WHERE image_id = ?";
        $stmt = $conn->prepare($delete_image);
        $stmt->bind_param("i", $image_id);
        $stmt->execute();
        $stmt->close();

        $conn->commit();
        logActivity($conn, 'archive_image', 'image', $image_id, $image, null);

        $_SESSION['success_message'] = 'Image archived successfully. Linked labels, AI outputs, reports, and files were preserved for audit history.';
        header('Location: list.php');
        exit();

    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();

        $_SESSION['error_message'] = 'Failed to delete image: ' . $e->getMessage();
        header('Location: view.php?id=' . $image_id);
        exit();
    }
}

require_once '../../includes/header.php';
?>

<div class="container mt-4">
    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="../dashboard/index.php">Dashboard</a></li>
            <li class="breadcrumb-item"><a href="list.php">Images</a></li>
            <li class="breadcrumb-item"><a href="view.php?id=<?= $image_id ?>">Image #<?= $image_id ?></a></li>
            <li class="breadcrumb-item active">Delete</li>
        </ol>
    </nav>

    <!-- Delete Confirmation -->
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card border-danger">
                <div class="card-header bg-danger text-white text-center">
                    <h3 class="mb-0">
                        <i class="fas fa-box-archive"></i> Archive Image
                    </h3>
                </div>

                <div class="card-body">
                    <div class="alert alert-danger">
                        <h5><i class="fas fa-info-circle"></i> Confirm Archive</h5>
                        <p class="mb-0">This removes the image from active lists while preserving linked labels, AI outputs, reports, and files for audit history.</p>
                    </div>

                    <!-- Image Preview -->
                    <div class="card mb-3">
                        <div class="card-header">
                            <h5 class="mb-0">Image Preview</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-4 text-center">
                                    <img src="/AI_TB/<?= htmlspecialchars($image['thumbnail_path'] ?? $image['filepath']) ?>"
                                         alt="Image to delete"
                                         class="img-thumbnail"
                                         style="max-width: 100%; max-height: 200px;">
                                </div>
                                <div class="col-md-8">
                                    <table class="table table-sm">
                                        <tr>
                                            <th width="30%">Image ID:</th>
                                            <td>#<?= $image['image_id'] ?></td>
                                        </tr>
                                        <tr>
                                            <th>Slide:</th>
                                            <td><?= htmlspecialchars($image['slide_code']) ?></td>
                                        </tr>
                                        <tr>
                                            <th>Patient:</th>
                                            <td><?= htmlspecialchars($image['first_name'] . ' ' . $image['surname']) ?></td>
                                        </tr>
                                        <tr>
                                            <th>File Name:</th>
                                            <td><?= htmlspecialchars($image['filename']) ?></td>
                                        </tr>
                                        <tr>
                                            <th>File Size:</th>
                                            <td><?= formatFileSize($image['file_size_bytes']) ?></td>
                                        </tr>
                                        <tr>
                                            <th>Magnification:</th>
                                            <td><?= htmlspecialchars($image['magnification']) ?></td>
                                        </tr>
                                        <tr>
                                            <th>Status:</th>
                                            <td>
                                                <span class="badge bg-secondary">
                                                    <?= ucfirst(str_replace('_', ' ', $image['status'])) ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th>Upload Date:</th>
                                            <td><?= date('M d, Y H:i', strtotime($image['uploaded_at'])) ?></td>
                                        </tr>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Archive Form -->
                    <form method="POST">
                        <input type="hidden" name="confirm_delete" value="1">

                        <div class="d-flex gap-2 justify-content-end">
                            <a href="view.php?id=<?= $image_id ?>" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                            <button type="submit" class="btn btn-danger"
                                    onclick="return confirm('Archive this image? Linked review and AI records will be preserved.')">
                                <i class="fas fa-box-archive"></i> Archive Image
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
// Helper function if not in functions.php
if (!function_exists('formatFileSize')) {
    function formatFileSize($bytes) {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        } elseif ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        } elseif ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        } else {
            return $bytes . ' bytes';
        }
    }
}

require_once '../../includes/footer.php';
?>
