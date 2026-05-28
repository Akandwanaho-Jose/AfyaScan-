<?php
/**
 * TB AI Platform - Edit Label
 * Edit existing label (for drafts and rejected labels only)
 *
 * Features:
 * - Pre-filled form with existing label data
 * - Can edit only needs_review or rejected labels
 * - Ownership verification
 * - Same interface as label.php but for editing
 */

$pageTitle = "Edit Label";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permission
if (!hasPermission('labelling', 'update')) {
    $_SESSION['error'] = "You don't have permission to edit labels.";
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
        l.image_quality,
        l.labeling_confidence,
        l.bacilli_count,
        l.verification_status,
        l.labeled_by,
        l.labeling_notes,
        i.filepath,
        i.field_number,
        i.magnification,
        s.slide_id,
        s.slide_code,
        s.sample_type,
        p.patient_number
    FROM labels l
    JOIN images i ON l.image_id = i.image_id
    JOIN slides s ON i.slide_id = s.slide_id
    JOIN patients p ON s.patient_id = p.patient_id
    WHERE l.label_id = ?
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

// Check ownership
if ($label['labeled_by'] != $user_id && !hasPermission('labelling', 'delete')) {
    $_SESSION['error'] = "You can only edit your own labels.";
    header("Location: my-labels.php");
    exit;
}

// Check status (can only edit needs_review or rejected)
$allowed_statuses = ['needs_review', 'rejected'];
if (!in_array($label['verification_status'], $allowed_statuses)) {
    $_SESSION['error'] = "Cannot edit labels that are pending review or approved. Current status: " . $label['verification_status'];
    header("Location: my-labels.php");
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $afb_label = sanitize($_POST['afb_detected']); // positive/negative
    $grade = sanitize($_POST['afb_grade']);
    $image_quality = sanitize($_POST['image_quality']);
    $labeling_confidence = sanitize($_POST['labeling_confidence']);
    $bacilli_count = isset($_POST['bacilli_count']) ? intval($_POST['bacilli_count']) : null;
    $notes = sanitize($_POST['notes']);
    $action = sanitize($_POST['action']); // 'save_draft' or 'submit_review'

    // Determine new verification status
    if ($action === 'submit_review') {
        $verification_status = 'pending';
    } else {
        $verification_status = 'needs_review';
    }

    $conn->begin_transaction();

    try {
        $stmt = $conn->prepare("
            UPDATE labels
            SET label = ?,
                grade = ?,
                image_quality = ?,
                labeling_confidence = ?,
                bacilli_count = ?,
                labeling_notes = ?,
                verification_status = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE label_id = ?
        ");
        $stmt->bind_param("ssssissi",
            $afb_label, $grade, $image_quality, $labeling_confidence,
            $bacilli_count, $notes, $verification_status, $label_id
        );

        $stmt->execute();
        $conn->commit();

        $success_msg = ($verification_status === 'pending')
            ? "Label updated and submitted for review!"
            : "Label updated successfully.";

        $_SESSION['success'] = $success_msg;
        header("Location: my-labels.php");
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error'] = "Error updating label: " . $e->getMessage();
    }
}

require_once '../../includes/header.php';
?>

<style>
.image-container {
    position: relative;
    background: #000;
    border-radius: 8px;
    overflow: hidden;
    max-height: 500px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.image-container img {
    max-width: 100%;
    max-height: 500px;
    cursor: zoom-in;
}

.zoom-controls {
    position: absolute;
    top: 10px;
    right: 10px;
    background: rgba(0,0,0,0.7);
    border-radius: 5px;
    padding: 5px;
}

.zoom-controls button {
    background: #fff;
    border: none;
    padding: 5px 10px;
    margin: 0 2px;
    cursor: pointer;
    border-radius: 3px;
}

.form-section {
    background: #f8f9fa;
    padding: 20px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.form-section h5 {
    color: #495057;
    margin-bottom: 15px;
    font-weight: 600;
}

.grade-selector, .quality-selector {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(100px, 1fr));
    gap: 10px;
}

.grade-option, .quality-option {
    position: relative;
}

.grade-option input[type="radio"],
.quality-option input[type="radio"] {
    display: none;
}

.grade-option label,
.quality-option label {
    display: block;
    padding: 15px;
    background: white;
    border: 2px solid #dee2e6;
    border-radius: 8px;
    text-align: center;
    cursor: pointer;
    transition: all 0.3s;
}

.grade-option input[type="radio"]:checked + label,
.quality-option input[type="radio"]:checked + label {
    background: #007bff;
    color: white;
    border-color: #007bff;
    font-weight: bold;
}

.grade-option label:hover,
.quality-option label:hover {
    border-color: #007bff;
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

.action-buttons {
    display: flex;
    gap: 10px;
    margin-top: 20px;
}

.action-buttons button {
    flex: 1;
    padding: 12px;
    font-size: 16px;
    font-weight: 600;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.3s;
}

.edit-info-banner {
    background: #fff3cd;
    border: 1px solid #ffc107;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}
</style>

<div class="container-fluid">

    <!-- Edit Info Banner -->
    <div class="edit-info-banner">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h5 class="mb-0">
                    <i class="fas fa-edit"></i> Editing Label #<?php echo $label_id; ?>
                </h5>
                <small>
                    Status: <strong><?php echo ucfirst(str_replace('_', ' ', $label['verification_status'])); ?></strong> |
                    Make your changes and submit for review again
                </small>
            </div>
            <div class="col-md-4 text-right">
                <a href="my-labels.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-arrow-left"></i> Cancel
                </a>
                <a href="delete-label.php?id=<?php echo $label_id; ?>" class="btn btn-danger btn-sm">
                    <i class="fas fa-trash"></i> Delete
                </a>
            </div>
        </div>
    </div>

    <div class="row">

        <!-- Image Display -->
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header bg-warning">
                    <h5 class="mb-0">
                        <i class="fas fa-microscope"></i>
                        <?php echo htmlspecialchars($label['patient_number']); ?> -
                        <?php echo htmlspecialchars($label['slide_code']); ?>
                        (Field <?php echo $label['field_number']; ?>)
                    </h5>
                </div>
                <div class="card-body">
                    <div class="image-container" id="imageContainer">
                        <img src="<?php echo htmlspecialchars($label['image_path']); ?>"
                             alt="Slide Image"
                             id="slideImage">
                        <div class="zoom-controls">
                            <button onclick="zoomIn()" title="Zoom In">
                                <i class="fas fa-search-plus"></i>
                            </button>
                            <button onclick="zoomOut()" title="Zoom Out">
                                <i class="fas fa-search-minus"></i>
                            </button>
                            <button onclick="resetZoom()" title="Reset">
                                <i class="fas fa-undo"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Edit Form -->
        <div class="col-lg-5">
            <form method="POST" id="editForm">

                <!-- AFB Detection Section -->
                <div class="form-section">
                    <h5><i class="fas fa-bacteria"></i> AFB Detection</h5>

                    <label class="font-weight-bold">AFB Detected?</label>
                    <div class="quality-selector mb-3">
                        <div class="quality-option">
                            <input type="radio" name="afb_detected" id="afb_positive" value="positive"
                                   <?php echo $label['label'] == 'positive' ? 'checked' : ''; ?> required>
                            <label for="afb_positive">
                                <i class="fas fa-check-circle"></i><br>Positive
                            </label>
                        </div>
                        <div class="quality-option">
                            <input type="radio" name="afb_detected" id="afb_negative" value="negative"
                                   <?php echo $label['label'] == 'negative' ? 'checked' : ''; ?> required>
                            <label for="afb_negative">
                                <i class="fas fa-times-circle"></i><br>Negative
                            </label>
                        </div>
                    </div>

                    <div id="gradeSection" style="display: <?php echo $label['label'] == 'positive' ? 'block' : 'none'; ?>;">
                        <label class="font-weight-bold">AFB Grade (WHO/IUATLD)</label>
                        <div class="grade-selector mb-3">
                            <div class="grade-option">
                                <input type="radio" name="afb_grade" id="grade_neg" value="negative"
                                       <?php echo $label['grade'] == 'negative' ? 'checked' : ''; ?>>
                                <label for="grade_neg">Negative</label>
                            </div>
                            <div class="grade-option">
                                <input type="radio" name="afb_grade" id="grade_scanty" value="scanty"
                                       <?php echo $label['grade'] == 'scanty' ? 'checked' : ''; ?>>
                                <label for="grade_scanty">Scanty<br><small>(1-9 AFB)</small></label>
                            </div>
                            <div class="grade-option">
                                <input type="radio" name="afb_grade" id="grade_1plus" value="1+"
                                       <?php echo $label['grade'] == '1+' ? 'checked' : ''; ?>>
                                <label for="grade_1plus">1+<br><small>(10-99 AFB)</small></label>
                            </div>
                            <div class="grade-option">
                                <input type="radio" name="afb_grade" id="grade_2plus" value="2+"
                                       <?php echo $label['grade'] == '2+' ? 'checked' : ''; ?>>
                                <label for="grade_2plus">2+<br><small>(1-10/field)</small></label>
                            </div>
                            <div class="grade-option">
                                <input type="radio" name="afb_grade" id="grade_3plus" value="3+"
                                       <?php echo $label['grade'] == '3+' ? 'checked' : ''; ?>>
                                <label for="grade_3plus">3+<br><small>(>10/field)</small></label>
                            </div>
                        </div>

                        <label class="font-weight-bold">Bacilli Count (Optional)</label>
                        <input type="number" class="form-control" name="bacilli_count" min="0"
                               placeholder="Enter actual bacilli count"
                               value="<?php echo $label['bacilli_count'] ?? ''; ?>">
                    </div>
                </div>

                <!-- Image Quality Section -->
                <div class="form-section">
                    <h5><i class="fas fa-star"></i> Image Quality Assessment</h5>
                    <div class="quality-selector">
                        <div class="quality-option">
                            <input type="radio" name="image_quality" id="quality_good" value="good"
                                   <?php echo $label['image_quality'] == 'good' ? 'checked' : ''; ?> required>
                            <label for="quality_good">
                                <i class="fas fa-smile"></i><br>Good
                            </label>
                        </div>
                        <div class="quality-option">
                            <input type="radio" name="image_quality" id="quality_fair" value="fair"
                                   <?php echo $label['image_quality'] == 'fair' ? 'checked' : ''; ?> required>
                            <label for="quality_fair">
                                <i class="fas fa-meh"></i><br>Fair
                            </label>
                        </div>
                        <div class="quality-option">
                            <input type="radio" name="image_quality" id="quality_poor" value="poor"
                                   <?php echo $label['image_quality'] == 'poor' ? 'checked' : ''; ?> required>
                            <label for="quality_poor">
                                <i class="fas fa-frown"></i><br>Poor
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Labeling Confidence Section -->
                <div class="form-section">
                    <h5><i class="fas fa-tachometer-alt"></i> Labeling Confidence</h5>
                    <div class="quality-selector">
                        <div class="quality-option">
                            <input type="radio" name="labeling_confidence" id="conf_high" value="high"
                                   <?php echo $label['labeling_confidence'] == 'high' ? 'checked' : ''; ?> required>
                            <label for="conf_high">
                                <i class="fas fa-check-double"></i><br>High
                            </label>
                        </div>
                        <div class="quality-option">
                            <input type="radio" name="labeling_confidence" id="conf_medium" value="medium"
                                   <?php echo $label['labeling_confidence'] == 'medium' ? 'checked' : ''; ?> required>
                            <label for="conf_medium">
                                <i class="fas fa-check"></i><br>Medium
                            </label>
                        </div>
                        <div class="quality-option">
                            <input type="radio" name="labeling_confidence" id="conf_low" value="low"
                                   <?php echo $label['labeling_confidence'] == 'low' ? 'checked' : ''; ?> required>
                            <label for="conf_low">
                                <i class="fas fa-question"></i><br>Low
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Notes Section -->
                <div class="form-section">
                    <h5><i class="fas fa-comment"></i> Notes</h5>
                    <textarea class="form-control" name="notes" rows="3"
                              placeholder="Additional observations or comments..."><?php echo htmlspecialchars($label['labeling_notes']); ?></textarea>
                </div>

                <!-- Action Buttons -->
                <div class="action-buttons">
                    <button type="submit" name="action" value="save_draft" class="btn btn-secondary">
                        <i class="fas fa-save"></i> Save Draft
                    </button>
                    <button type="submit" name="action" value="submit_review" class="btn btn-success">
                        <i class="fas fa-paper-plane"></i> Update & Submit
                    </button>
                </div>

            </form>
        </div>
    </div>
</div>

<script>
// Zoom functionality
let zoomLevel = 1;
const slideImage = document.getElementById('slideImage');

function zoomIn() {
    zoomLevel = Math.min(zoomLevel + 0.5, 3);
    slideImage.style.transform = `scale(${zoomLevel})`;
}

function zoomOut() {
    zoomLevel = Math.max(zoomLevel - 0.5, 1);
    slideImage.style.transform = `scale(${zoomLevel})`;
}

function resetZoom() {
    zoomLevel = 1;
    slideImage.style.transform = `scale(1)`;
}

// Toggle grade section based on AFB detection
document.querySelectorAll('input[name="afb_detected"]').forEach(radio => {
    radio.addEventListener('change', function() {
        const gradeSection = document.getElementById('gradeSection');
        if (this.value === 'positive') {
            gradeSection.style.display = 'block';
            document.querySelectorAll('input[name="afb_grade"]').forEach(r => r.required = true);
        } else {
            gradeSection.style.display = 'none';
            document.getElementById('grade_neg').checked = true;
            document.querySelectorAll('input[name="afb_grade"]').forEach(r => r.required = false);
        }
    });
});

// Form validation
document.getElementById('editForm').addEventListener('submit', function(e) {
    const afbDetected = document.querySelector('input[name="afb_detected"]:checked');
    const imageQuality = document.querySelector('input[name="image_quality"]:checked');
    const confidence = document.querySelector('input[name="labeling_confidence"]:checked');

    if (!afbDetected || !imageQuality || !confidence) {
        e.preventDefault();
        alert('Please complete all required fields.');
        return false;
    }

    if (afbDetected.value === 'positive') {
        const afbGrade = document.querySelector('input[name="afb_grade"]:checked');
        if (!afbGrade) {
            e.preventDefault();
            alert('Please select AFB grade for positive detection.');
            return false;
        }
    }
});
</script>

<?php require_once '../../includes/footer.php'; ?>