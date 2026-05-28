<?php
/**
 * TB AI Platform - Delete Label
 * Handle label deletion with confirmation and permission checks
 *
 * Features:
 * - Confirmation page before deletion
 * - Permission validation
 * - Status checking (can only delete drafts)
 * - Ownership verification
 * - Soft delete option
 */

$pageTitle = "Delete Label";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permission
if (!hasPermission('labelling', 'update')) {
    $_SESSION['error'] = "You don't have permission to delete labels.";
    header("Location: my-labels.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$label_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$label_id) {
    $_SESSION['error'] = "Invalid label ID.";
    header("Location: my-labels.php");
    exit;
}

// Get label details
$stmt = $conn->prepare("
    SELECT
        l.label_id,
        l.image_id,
        l.label,
        l.grade,
        l.verification_status,
        l.labeled_by,
        l.labeled_at,
        i.filepath,
        i.field_number,
        s.slide_code,
        p.patient_number
    FROM labels l
    JOIN images i ON l.image_id = i.image_id
    JOIN slides s ON i.slide_id = s.slide_id
    JOIN patients p ON s.patient_id = p.patient_id
    WHERE l.label_id = ? AND COALESCE(l.is_active, 1) = 1
");
$stmt->bind_param("i", $label_id);
$stmt->execute();
$label = $stmt->get_result()->fetch_assoc();

// Check if label exists
if (!$label) {
    $_SESSION['error'] = "Label not found.";
    header("Location: my-labels.php");
    exit;
}

// Check ownership (can only delete own labels unless admin)
if ($label['labeled_by'] != $user_id && !hasPermission('labelling', 'delete')) {
    $_SESSION['error'] = "You can only delete your own labels.";
    header("Location: my-labels.php");
    exit;
}

// Check status (can only delete needs_review or rejected)
$allowed_statuses = ['needs_review', 'rejected'];
if (!in_array($label['verification_status'], $allowed_statuses)) {
    $_SESSION['error'] = "Cannot delete labels that are pending review or approved. Current status: " . $label['verification_status'];
    header("Location: my-labels.php");
    exit;
}

// Handle deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_delete'])) {
    $delete_method = sanitize($_POST['delete_method']); // 'soft' or 'hard'

    $conn->begin_transaction();

    try {
        if ($delete_method === 'hard' && hasPermission('labelling', 'delete')) {
            // Hard delete (admin only) - permanently remove
            $stmt = $conn->prepare("DELETE FROM labels WHERE label_id = ?");
            $stmt->bind_param("i", $label_id);
            $stmt->execute();

            $_SESSION['success'] = "Label permanently deleted.";

        } else {
            // Soft delete (default) - archive while preserving audit history.
            $stmt = $conn->prepare("
                UPDATE labels
                SET verification_status = 'rejected',
                    is_active = 0,
                    updated_at = CURRENT_TIMESTAMP
                WHERE label_id = ?
            ");
            $stmt->bind_param("i", $label_id);
            $stmt->execute();

            $_SESSION['success'] = "Label removed successfully.";
        }

        $conn->commit();

        // Redirect back
        header("Location: my-labels.php");
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error'] = "Error deleting label: " . $e->getMessage();
        header("Location: my-labels.php");
        exit;
    }
}

require_once '../../includes/header.php';
?>

<style>
.delete-confirmation {
    max-width: 800px;
    margin: 50px auto;
}

.warning-card {
    border: 3px solid #dc3545;
    border-radius: 10px;
    background: #fff5f5;
    padding: 30px;
}

.warning-icon {
    font-size: 64px;
    color: #dc3545;
    text-align: center;
    margin-bottom: 20px;
}

.label-preview {
    background: white;
    border: 1px solid #dee2e6;
    border-radius: 8px;
    padding: 20px;
    margin: 20px 0;
}

.preview-image {
    width: 100%;
    max-height: 300px;
    object-fit: contain;
    border-radius: 8px;
    border: 2px solid #dee2e6;
    margin-bottom: 15px;
}

.label-details {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
}

.detail-item {
    display: flex;
    justify-content: space-between;
    padding: 8px;
    background: #f8f9fa;
    border-radius: 5px;
}

.delete-options {
    margin: 20px 0;
    padding: 15px;
    background: #fff3cd;
    border: 1px solid #ffc107;
    border-radius: 8px;
}

.action-buttons {
    display: flex;
    gap: 10px;
    justify-content: center;
    margin-top: 20px;
}

.action-buttons button,
.action-buttons a {
    padding: 12px 30px;
    font-size: 16px;
    font-weight: 600;
    border-radius: 8px;
}
</style>

<div class="container delete-confirmation">

    <div class="warning-card">

        <div class="warning-icon">
            <i class="fas fa-exclamation-triangle"></i>
        </div>

        <h3 class="text-center mb-3">Confirm Label Deletion</h3>
        <p class="text-center text-muted">
            Are you sure you want to delete this label? This action cannot be undone.
        </p>

        <!-- Label Preview -->
        <div class="label-preview">
            <h5><i class="fas fa-microscope"></i> Label Preview</h5>

            <div class="row">
                <div class="col-md-6">
                    <img src="<?php echo htmlspecialchars($label['image_path']); ?>"
                         class="preview-image"
                         alt="Slide Image">
                </div>
                <div class="col-md-6">
                    <div class="label-details">
                        <div class="detail-item">
                            <strong>Patient:</strong>
                            <span><?php echo htmlspecialchars($label['patient_number']); ?></span>
                        </div>
                        <div class="detail-item">
                            <strong>Slide:</strong>
                            <span><?php echo htmlspecialchars($label['slide_code']); ?></span>
                        </div>
                        <div class="detail-item">
                            <strong>Field:</strong>
                            <span><?php echo $label['field_number']; ?></span>
                        </div>
                        <div class="detail-item">
                            <strong>AFB Result:</strong>
                            <span class="badge badge-<?php echo $label['label'] == 'positive' ? 'danger' : 'success'; ?>">
                                <?php echo strtoupper($label['label']); ?>
                            </span>
                        </div>
                        <?php if ($label['label'] == 'positive'): ?>
                        <div class="detail-item">
                            <strong>Grade:</strong>
                            <span class="badge badge-danger"><?php echo $label['grade']; ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="detail-item">
                            <strong>Status:</strong>
                            <span class="badge badge-secondary">
                                <?php echo ucfirst(str_replace('_', ' ', $label['verification_status'])); ?>
                            </span>
                        </div>
                        <div class="detail-item">
                            <strong>Labeled:</strong>
                            <span><?php echo date('M d, Y H:i', strtotime($label['labeled_at'])); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Delete Form -->
        <form method="POST" onsubmit="return confirmDeletion();">

            <!-- Delete Options (Admin Only) -->
            <?php if (hasPermission('labelling', 'delete')): ?>
            <div class="delete-options">
                <h6><i class="fas fa-cog"></i> Deletion Method (Admin Only)</h6>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="delete_method" id="soft_delete" value="soft" checked>
                    <label class="form-check-label" for="soft_delete">
                        <strong>Soft Delete</strong> - Mark as excluded (keeps record for audit)
                    </label>
                </div>
                <div class="form-check mt-2">
                    <input class="form-check-input" type="radio" name="delete_method" id="hard_delete" value="hard">
                    <label class="form-check-label" for="hard_delete">
                        <strong>Hard Delete</strong> - Permanently remove from database
                    </label>
                </div>
            </div>
            <?php else: ?>
            <input type="hidden" name="delete_method" value="soft">
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i>
                This label will be marked as excluded but kept in the database for audit purposes.
            </div>
            <?php endif; ?>

            <!-- Confirmation Checkbox -->
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="confirm_check" required>
                <label class="form-check-label" for="confirm_check">
                    <strong>I understand that this action cannot be undone</strong>
                </label>
            </div>

            <!-- Action Buttons -->
            <div class="action-buttons">
                <button type="submit" name="confirm_delete" value="1" class="btn btn-danger">
                    <i class="fas fa-trash"></i> Yes, Delete Label
                </button>
                <a href="my-labels.php" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancel
                </a>
            </div>

        </form>

    </div>

</div>

<script>
function confirmDeletion() {
    const checkbox = document.getElementById('confirm_check');

    if (!checkbox.checked) {
        alert('Please confirm that you understand this action cannot be undone.');
        return false;
    }

    <?php if (hasPermission('labelling', 'delete')): ?>
    const hardDelete = document.getElementById('hard_delete').checked;
    if (hardDelete) {
        return confirm('⚠️ WARNING: Hard delete will PERMANENTLY remove this label from the database.\n\nAre you absolutely sure?');
    }
    <?php endif; ?>

    return confirm('Are you sure you want to delete this label?');
}
</script>

<?php require_once '../../includes/footer.php'; ?>
