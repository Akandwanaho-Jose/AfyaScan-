<?php
/**
 * Upload Microscopy Images - AfyaScan AI
 */

$pageTitle = "Upload Microscopy Images";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

if (!hasPermission('images', 'create')) {
    $_SESSION['error_message'] = 'You do not have permission to upload images.';
    header('Location: list.php');
    exit();
}

$preselected_slide_id = intval($_GET['slide_id'] ?? 0);

$slides_query = "SELECT s.slide_id, s.slide_code, s.lab_number, p.first_name, p.surname, p.patient_number
                 FROM slides s
                 LEFT JOIN patients p ON s.patient_id = p.patient_id
                 WHERE s.status != 'excluded'
                 ORDER BY s.created_at DESC";
$slides = $conn->query($slides_query);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $slide_id = intval($_POST['slide_id'] ?? 0);
    $magnification = sanitize($_POST['magnification'] ?? '');
    $field_number = intval($_POST['field_number'] ?? 0);
    $notes = sanitize($_POST['notes'] ?? '');

    $errors = [];

    if ($slide_id <= 0) {
        $errors[] = 'Please select a specimen.';
    }

    if ($magnification === '') {
        $errors[] = 'Please specify magnification.';
    }

    if (!isset($_FILES['images']) || empty($_FILES['images']['name'][0])) {
        $errors[] = 'Please select at least one image to upload.';
    }

    if (!$errors) {
        $upload_dir = '../../uploads/slides/originals/';
        $thumbnail_dir = '../../uploads/slides/thumbnails/';

        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }

        if (!file_exists($thumbnail_dir)) {
            mkdir($thumbnail_dir, 0755, true);
        }

        $uploaded_count = 0;
        $failed_count = 0;
        $total_files = count($_FILES['images']['name']);

        for ($i = 0; $i < $total_files; $i++) {
            if ($_FILES['images']['error'][$i] !== UPLOAD_ERR_OK) {
                $failed_count++;
                continue;
            }

            $tmp_name = $_FILES['images']['tmp_name'][$i];
            $original_name = $_FILES['images']['name'][$i];
            $file_size = $_FILES['images']['size'][$i];
            $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/tiff'];
            $file_type = mime_content_type($tmp_name);

            if (!in_array($file_type, $allowed_types, true) || $file_size > 50 * 1024 * 1024) {
                $failed_count++;
                continue;
            }

            $extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
            $filename = 'IMG_' . time() . '_' . uniqid() . '.' . $extension;
            $filepath = $upload_dir . $filename;

            if (!move_uploaded_file($tmp_name, $filepath)) {
                $failed_count++;
                continue;
            }

            $image_info = getimagesize($filepath);
            $width = $image_info[0] ?? 0;
            $height = $image_info[1] ?? 0;

            $thumbnail_filename = 'thumb_' . $filename;
            $thumbnail_path = $thumbnail_dir . $thumbnail_filename;
            generateThumbnail($filepath, $thumbnail_path, 300, 300);

            $stmt = $conn->prepare("INSERT INTO images
                (slide_id, filename, filepath, thumbnail_path, file_size_bytes,
                 image_format, width_px, height_px, magnification, field_number,
                 status, uploaded_by, notes, uploaded_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'uploaded', ?, ?, NOW())");

            $relative_path = 'uploads/slides/originals/' . $filename;
            $relative_thumb = 'uploads/slides/thumbnails/' . $thumbnail_filename;
            $current_user_id = $_SESSION['user_id'];

            $stmt->bind_param(
                "isssisiiisis",
                $slide_id,
                $filename,
                $relative_path,
                $relative_thumb,
                $file_size,
                $extension,
                $width,
                $height,
                $magnification,
                $field_number,
                $current_user_id,
                $notes
            );

            if ($stmt->execute()) {
                $uploaded_count++;
            } else {
                $failed_count++;
                unlink($filepath);
                if (file_exists($thumbnail_path)) {
                    unlink($thumbnail_path);
                }
            }
            $stmt->close();
        }

        if ($uploaded_count > 0) {
            $_SESSION['success_message'] = "$uploaded_count image(s) uploaded successfully.";
            if ($failed_count > 0) {
                $_SESSION['success_message'] .= " $failed_count file(s) could not be uploaded.";
            }
            header('Location: list.php?slide_id=' . $slide_id);
            exit();
        }

        $_SESSION['error_message'] = "Failed to upload images. Please check file type and size.";
    } else {
        $_SESSION['error_message'] = implode('<br>', $errors);
    }
}

require_once '../../includes/header.php';
?>

<div class="afya-registry">
    <section class="afya-command-header">
        <div>
            <div class="afya-eyebrow">Image upload</div>
            <h1>Upload Microscopy Images</h1>
            <p>Attach microscopy fields to an existing specimen. These images become the input for AI-assisted screening.</p>
        </div>
        <div class="afya-command-actions">
            <a href="list.php" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left"></i> Image Registry
            </a>
        </div>
    </section>

    <form method="POST" enctype="multipart/form-data" id="uploadForm" class="afya-form-shell">
        <div class="afya-form-main">
            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Specimen Link</h2>
                        <p>Select the specimen record these microscopy images belong to.</p>
                    </div>
                </div>
                <div class="afya-form-grid">
                    <div class="form-group afya-form-span-2">
                        <label>Select Specimen <span class="required">*</span></label>
                        <select name="slide_id" class="form-select" required>
                            <option value="">Select specimen</option>
                            <?php while ($slide = $slides->fetch_assoc()): ?>
                                <option value="<?= (int) $slide['slide_id'] ?>" <?= $preselected_slide_id === (int) $slide['slide_id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($slide['slide_code']) ?>
                                    <?= $slide['lab_number'] ? ' | Lab ' . htmlspecialchars($slide['lab_number']) : '' ?>
                                    <?= $slide['patient_number'] ? ' | ' . htmlspecialchars($slide['patient_number']) : '' ?>
                                    <?= trim(($slide['first_name'] ?? '') . ' ' . ($slide['surname'] ?? '')) ? ' | ' . htmlspecialchars(trim(($slide['first_name'] ?? '') . ' ' . ($slide['surname'] ?? ''))) : '' ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Magnification <span class="required">*</span></label>
                        <select name="magnification" class="form-select" required>
                            <option value="">Select magnification</option>
                            <option value="10x">10x</option>
                            <option value="20x">20x</option>
                            <option value="40x">40x</option>
                            <option value="100x oil">100x oil immersion</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Starting Field Number</label>
                        <input type="number" name="field_number" class="form-control" placeholder="Example: 1" min="0">
                        <span class="help-text">Use when multiple image fields are captured from the same specimen.</span>
                    </div>
                </div>
            </section>

            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Image Files</h2>
                        <p>Upload JPG, PNG, or TIFF microscopy image files.</p>
                    </div>
                </div>
                <div class="afya-form-grid">
                    <div class="form-group afya-form-span-2">
                        <label>Select Images <span class="required">*</span></label>
                        <input type="file" name="images[]" class="form-control"
                               accept="image/jpeg,image/jpg,image/png,image/tiff"
                               multiple required id="imageInput">
                        <span class="help-text">Maximum 50MB per image. TIFF or PNG is preferred when available.</span>
                    </div>
                    <div class="form-group afya-form-span-2">
                        <div id="imagePreview" class="afya-upload-preview" style="display: none;">
                            <div class="afya-upload-preview__header">
                                <strong>Selected files</strong>
                                <span id="fileCount"></span>
                            </div>
                            <div id="previewContainer" class="afya-upload-preview__grid"></div>
                        </div>
                    </div>
                    <div class="form-group afya-form-span-2">
                        <label>Notes</label>
                        <textarea name="notes" class="form-control" rows="4"
                                  placeholder="Focus, field selection, microscope setup, or preparation notes"></textarea>
                    </div>
                </div>
            </section>
        </div>

        <aside class="afya-form-side">
            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Upload Checklist</h2>
                    </div>
                </div>
                <div class="afya-check-list">
                    <div class="afya-check-item is-complete">
                        <i class="fas fa-vial"></i>
                        <span>Use the correct specimen record.</span>
                    </div>
                    <div class="afya-check-item is-muted">
                        <i class="fas fa-microscope"></i>
                        <span>Confirm focus and illumination before upload.</span>
                    </div>
                    <div class="afya-check-item is-muted">
                        <i class="fas fa-robot"></i>
                        <span>Run AI-assisted screening after images are saved.</span>
                    </div>
                </div>
            </section>

            <section class="afya-panel">
                <div class="afya-panel__header">
                    <div>
                        <h2>Save Images</h2>
                    </div>
                </div>
                <div class="afya-side-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-upload"></i> Upload Images
                    </button>
                    <a href="list.php" class="btn btn-outline-primary">Cancel</a>
                </div>
            </section>
        </aside>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const imageInput = document.getElementById('imageInput');
    const previewContainer = document.getElementById('previewContainer');
    const previewSection = document.getElementById('imagePreview');
    const fileCount = document.getElementById('fileCount');
    const uploadForm = document.getElementById('uploadForm');

    imageInput.addEventListener('change', function() {
        previewContainer.innerHTML = '';

        if (this.files.length === 0) {
            previewSection.style.display = 'none';
            return;
        }

        previewSection.style.display = 'block';
        fileCount.textContent = `${this.files.length} selected`;

        Array.from(this.files).forEach((file, index) => {
            const tile = document.createElement('div');
            tile.className = 'afya-upload-preview__tile';

            if (file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = function(event) {
                    tile.innerHTML = `
                        <img src="${event.target.result}" alt="">
                        <span>${index + 1}</span>
                        <small>${file.name}</small>
                    `;
                };
                reader.readAsDataURL(file);
            } else {
                tile.innerHTML = `<span>${index + 1}</span><small>${file.name}</small>`;
            }

            previewContainer.appendChild(tile);
        });
    });

    uploadForm.addEventListener('submit', function(e) {
        if (imageInput.files.length === 0) {
            e.preventDefault();
            alert('Please select at least one image to upload.');
            return false;
        }

        const oversized = Array.from(imageInput.files).some(file => file.size > 50 * 1024 * 1024);
        if (oversized) {
            e.preventDefault();
            alert('One or more files exceed the 50MB size limit.');
            return false;
        }

        const submitBtn = this.querySelector('button[type="submit"]');
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Uploading...';
    });
});
</script>

<?php require_once '../../includes/footer.php'; ?>
