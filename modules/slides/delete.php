<?php
/**
 * Delete/Archive Specimen - AfyaScan AI
 */

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();
requirePermission('slides', 'delete');

$slide_id = intval(get('id'));

if (empty($slide_id)) {
    $_SESSION['error_message'] = "Invalid specimen ID.";
    redirect('list.php');
}

// Fetch slide info for confirmation and audit
$stmt = $conn->prepare("SELECT slide_code, slide_id FROM slides WHERE slide_id = ?");
$stmt->bind_param("i", $slide_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = "Specimen not found.";
    redirect('list.php');
}

$slide = $result->fetch_assoc();
$stmt->close();

// Check if slide has related data
$has_images = $conn->query("SELECT COUNT(*) as cnt FROM images WHERE slide_id = $slide_id")->fetch_assoc()['cnt'] > 0;
$has_microscopy = $conn->query("SELECT COUNT(*) as cnt FROM microscopy_results WHERE slide_id = $slide_id")->fetch_assoc()['cnt'] > 0;
$has_ai = $conn->query("SELECT COUNT(*) as cnt FROM ai_results WHERE slide_id = $slide_id")->fetch_assoc()['cnt'] > 0;

// If confirmation is requested
if (isPost() && post('confirm') == 'yes') {
    $delete_type = post('delete_type', 'soft'); // soft or hard

    try {
        $conn->begin_transaction();

        if ($delete_type == 'hard') {
            // Hard delete - remove all related data first (cascade)

            // Delete AI results
            $conn->query("DELETE FROM ai_results WHERE slide_id = $slide_id");

            // Delete microscopy results
            $conn->query("DELETE FROM microscopy_results WHERE slide_id = $slide_id");

            // Delete adjudication results
            $conn->query("DELETE FROM adjudication_results WHERE slide_id = $slide_id");

            // Delete images
            $conn->query("DELETE FROM images WHERE slide_id = $slide_id");

            // Delete slide
            $stmt = $conn->prepare("DELETE FROM slides WHERE slide_id = ?");
            $stmt->bind_param("i", $slide_id);
            $stmt->execute();

            $message = "Specimen {$slide['slide_code']} and all related data have been permanently deleted.";

        } else {
            // Soft delete - preserve data while removing the specimen from the active workflow.
            $stmt = $conn->prepare("UPDATE slides
                                   SET is_active = 0,
                                       status = 'excluded',
                                       exclusion_reason = 'Deleted by user',
                                       updated_at = NOW()
                                   WHERE slide_id = ?");
            $stmt->bind_param("i", $slide_id);
            $stmt->execute();

            $message = "Specimen {$slide['slide_code']} has been archived and removed from the active workflow.";
        }

        // Log activity
        logActivity($conn, 'delete_slide', 'slides', $slide_id, $slide, null);

        $conn->commit();

        $_SESSION['success_message'] = $message;
        redirect('list.php');

    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error_message'] = "Error deleting specimen: " . $e->getMessage();
        redirect('list.php');
    }
}

include '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">Specimen archive</div>
            <h1>Archive Specimen</h1>
            <p>Preserve records by archiving whenever possible. Permanent deletion removes linked images and results.</p>
        </div>
        <div class="afya-command-actions">
            <a href="view.php?id=<?= (int) $slide_id ?>" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left"></i> Back to Specimen
            </a>
        </div>
    </section>

    <form method="POST" id="deleteForm" class="afya-form-shell">
        <input type="hidden" name="confirm" value="yes">

        <div class="afya-form-main">
            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Specimen Information</h2>
                        <p>Confirm the record before choosing an archive or deletion action.</p>
                    </div>
                </div>
                <div class="afya-detail-grid">
                    <div><span>Specimen Code</span><strong><?= htmlspecialchars($slide['slide_code']) ?></strong></div>
                    <div><span>Images</span><strong><?= $has_images ? 'Linked' : 'None recorded' ?></strong></div>
                    <div><span>Microscopy Results</span><strong><?= $has_microscopy ? 'Linked' : 'None recorded' ?></strong></div>
                    <div><span>AI-Assisted Results</span><strong><?= $has_ai ? 'Linked' : 'None recorded' ?></strong></div>
                </div>
            </section>

            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Choose Action</h2>
                        <p>Archive keeps the record available for audit and future restoration.</p>
                    </div>
                </div>
                <div class="afya-choice-list">
                    <label class="afya-choice">
                        <input type="radio" name="delete_type" id="soft_delete" value="soft" checked>
                        <span>
                            <strong>Archive specimen</strong>
                            <small>Preserve data and remove this specimen from the active workflow.</small>
                        </span>
                    </label>
                    <label class="afya-choice">
                        <input type="radio" name="delete_type" id="hard_delete" value="hard">
                        <span>
                            <strong>Permanent delete</strong>
                            <small>Remove the specimen and all linked images, microscopy results, and AI-assisted screening results.</small>
                        </span>
                    </label>
                </div>

                <div class="alert alert-danger m-3" id="hardDeleteWarning" style="display: none;">
                    <i class="fas fa-triangle-exclamation"></i>
                    Permanent deletion cannot be recovered.
                </div>
            </section>
        </div>

        <aside class="afya-form-side">
            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Confirm Action</h2>
                    </div>
                </div>
                <div class="afya-side-actions">
                    <button type="submit" class="btn btn-warning" id="deleteButton">
                        <i class="fas fa-box-archive"></i> <span id="deleteButtonText">Archive Specimen</span>
                    </button>
                    <a href="view.php?id=<?= (int) $slide_id ?>" class="btn btn-outline-primary">Cancel</a>
                </div>
            </section>
        </aside>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const softDeleteRadio = document.getElementById('soft_delete');
    const hardDeleteRadio = document.getElementById('hard_delete');
    const hardDeleteWarning = document.getElementById('hardDeleteWarning');
    const deleteButton = document.getElementById('deleteButton');
    const deleteButtonText = document.getElementById('deleteButtonText');
    const deleteForm = document.getElementById('deleteForm');

    function updateUI() {
        if (hardDeleteRadio.checked) {
            hardDeleteWarning.style.display = 'block';
            deleteButton.classList.remove('btn-warning');
            deleteButton.classList.add('btn-danger');
            deleteButtonText.textContent = 'Permanently Delete';
        } else {
            hardDeleteWarning.style.display = 'none';
            deleteButton.classList.remove('btn-danger');
            deleteButton.classList.add('btn-warning');
            deleteButtonText.textContent = 'Archive Specimen';
        }
    }

    softDeleteRadio.addEventListener('change', updateUI);
    hardDeleteRadio.addEventListener('change', updateUI);

    deleteForm.addEventListener('submit', function(e) {
        if (hardDeleteRadio.checked) {
            const confirmed = confirm(
                'Permanent deletion\n\n' +
                'Are you absolutely sure you want to permanently delete this specimen and ALL related data?\n\n' +
                'This action CANNOT be undone!'
            );
            if (!confirmed) {
                e.preventDefault();
                return false;
            }
        } else {
            const confirmed = confirm(
                'Archive this specimen?\n\n' +
                'The specimen will be removed from the active workflow but data will be preserved.'
            );
            if (!confirmed) {
                e.preventDefault();
                return false;
            }
        }
    });

    updateUI();
});
</script>

<?php include '../../includes/footer.php'; ?>
