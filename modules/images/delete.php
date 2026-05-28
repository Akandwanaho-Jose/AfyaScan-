<?php
/**
 * Delete Image - TB AI Validation Platform
 * Delete digitized slide image with confirmation
 */

$pageTitle = "Delete Image";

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
          WHERE i.image_id = ?";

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

// Handle deletion confirmation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_delete'])) {
    $delete_files = isset($_POST['delete_files']);

    // Begin transaction
    $conn->begin_transaction();

    try {
        // Delete related AI analyses first (if table exists and has records)
        $table_check = $conn->query("SHOW TABLES LIKE 'ai_results'");
        if ($table_check && $table_check->num_rows > 0) {
            $delete_analyses = "DELETE FROM ai_results WHERE slide_id = ?";
            $stmt = $conn->prepare($delete_analyses);
            if ($stmt) {
                $stmt->bind_param("i", $image['slide_id']);
                $stmt->execute();
                $stmt->close();
            }
        }

        // Delete the image record
        $delete_image = "DELETE FROM images WHERE image_id = ?";
        $stmt = $conn->prepare($delete_image);
        $stmt->bind_param("i", $image_id);
        $stmt->execute();
        $stmt->close();

        // Commit transaction
        $conn->commit();

        // Delete physical files if requested
        $file_deletion_message = '';
        if ($delete_files) {
            $files_deleted = [];
            $files_failed = [];

            // Delete main image file
            if (!empty($image['filepath'])) {
                $main_file_path = '../../' . $image['filepath'];
                if (file_exists($main_file_path)) {
                    if (unlink($main_file_path)) {
                        $files_deleted[] = 'main image';
                    } else {
                        $files_failed[] = 'main image';
                    }
                }
            }

            // Delete thumbnail file
            if (!empty($image['thumbnail_path'])) {
                $thumb_file_path = '../../' . $image['thumbnail_path'];
                if (file_exists($thumb_file_path)) {
                    if (unlink($thumb_file_path)) {
                        $files_deleted[] = 'thumbnail';
                    } else {
                        $files_failed[] = 'thumbnail';
                    }
                }
            }

            if (!empty($files_deleted)) {
                $file_deletion_message = ' Physical files deleted: ' . implode(', ', $files_deleted) . '.';
            }
            if (!empty($files_failed)) {
                $file_deletion_message .= ' Failed to delete: ' . implode(', ', $files_failed) . '.';
            }
        } else {
            $file_deletion_message = ' Physical files were preserved.';
        }

        $_SESSION['success_message'] = 'Image deleted successfully!' . $file_deletion_message;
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
                        <i class="fas fa-exclamation-triangle"></i> Delete Image
                    </h3>
                </div>

                <div class="card-body">
                    <div class="alert alert-danger">
                        <h5><i class="fas fa-exclamation-circle"></i> Warning!</h5>
                        <p class="mb-0">Are you sure you want to delete this image? This action <strong>cannot be undone</strong>.</p>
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

                    <!-- Deletion Form -->
                    <form method="POST">
                        <div class="card mb-3">
                            <div class="card-header">
                                <h6 class="mb-0">Deletion Options</h6>
                            </div>
                            <div class="card-body">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="delete_files" id="deleteFiles" checked>
                                    <label class="form-check-label" for="deleteFiles">
                                        <strong>Delete physical files from server</strong>
                                    </label>
                                    <small class="form-text text-muted d-block mt-1">
                                        <i class="fas fa-info-circle"></i>
                                        If unchecked, only the database record will be deleted. The physical image files will remain on the server.
                                    </small>
                                </div>

                                <?php if ($image['status'] != 'uploaded'): ?>
                                <div class="alert alert-warning mt-3 mb-0">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <strong>Additional Data Will Be Deleted:</strong>
                                    <ul class="mb-0 mt-2">
                                        <?php if ($image['overall_quality']): ?>
                                        <li>Quality assessment data</li>
                                        <?php endif; ?>
                                        <?php if ($image['status'] == 'ai_analyzed' || $image['status'] == 'reviewed'): ?>
                                        <li>AI-assisted screening results and annotated outputs</li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <input type="hidden" name="confirm_delete" value="1">

                        <div class="d-flex gap-2 justify-content-end">
                            <a href="view.php?id=<?= $image_id ?>" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                            <button type="submit" class="btn btn-danger"
                                    onclick="return confirm('Are you absolutely sure? This action cannot be undone!')">
                                <i class="fas fa-trash-alt"></i> Yes, Delete Image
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
