<?php
/**
 * TB AI Platform - Export Reviewed Model Data
 */

$pageTitle = "Model Data Export";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();
requirePermission('labelling', 'export');

function tbExportImageAbsolutePath($relativePath) {
    $cleanPath = ltrim((string) $relativePath, '/\\');
    return realpath(__DIR__ . '/../../' . $cleanPath);
}

function tbExportImageWebPath($relativePath) {
    return '/AI_TB/' . ltrim((string) $relativePath, '/');
}

function tbDeleteDirectory($dir) {
    if (!file_exists($dir)) {
        return true;
    }
    if (!is_dir($dir)) {
        return unlink($dir);
    }
    foreach (scandir($dir) as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        if (!tbDeleteDirectory($dir . DIRECTORY_SEPARATOR . $item)) {
            return false;
        }
    }
    return rmdir($dir);
}

function tbZipRelativePath($baseDir, $filePath) {
    $normalizedBase = rtrim(str_replace('\\', '/', realpath($baseDir) ?: $baseDir), '/');
    $normalizedFile = str_replace('\\', '/', $filePath);

    if (strpos($normalizedFile, $normalizedBase . '/') === 0) {
        return substr($normalizedFile, strlen($normalizedBase) + 1);
    }

    return basename($normalizedFile);
}

function tbBuildExportFilename(array $row, $counter) {
    $extension = pathinfo($row['filename'], PATHINFO_EXTENSION) ?: 'jpg';
    $safeLabel = strtolower(str_replace('+', 'plus', $row['label']));
    $safeGrade = $row['grade'] ? strtolower(str_replace('+', 'plus', $row['grade'])) : 'ungraded';
    return $safeLabel . '_' . $safeGrade . '_' . sprintf('%05d', $counter) . '.' . $extension;
}

function tbFetchApprovedDatasetRows(mysqli $conn) {
    $sql = "
        SELECT
            l.label_id,
            l.label,
            l.grade,
            l.image_quality,
            l.bacilli_count,
            l.labeling_confidence,
            l.labeling_notes,
            l.dataset_split,
            l.labeled_at,
            l.verified_at,
            i.image_id,
            i.filename,
            i.filepath,
            i.thumbnail_path,
            i.image_format,
            i.width_px,
            i.height_px,
            i.magnification,
            i.overall_quality,
            i.field_number,
            s.slide_id,
            s.slide_code,
            s.lab_number,
            s.sample_type,
            s.sample_quality,
            s.staining_method,
            s.collection_date,
            p.patient_id,
            p.age,
            p.gender,
            p.sex,
            p.hiv_status,
            p.district,
            u1.username AS labeled_by_username,
            u2.username AS verified_by_username
        FROM labels l
        JOIN images i ON l.image_id = i.image_id
        JOIN slides s ON i.slide_id = s.slide_id
        JOIN patients p ON s.patient_id = p.patient_id
        LEFT JOIN users u1 ON l.labeled_by = u1.user_id
        LEFT JOIN users u2 ON l.verified_by = u2.user_id
        WHERE l.verification_status = 'approved' AND COALESCE(l.is_active, 1) = 1
        ORDER BY l.verified_at DESC, l.label_id DESC
    ";

    $result = $conn->query($sql);
    return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

function tbApprovedDatasetStats(mysqli $conn) {
    return $conn->query("
        SELECT
            COUNT(*) as total_approved,
            SUM(CASE WHEN l.label = 'positive' THEN 1 ELSE 0 END) as positive_count,
            SUM(CASE WHEN l.label = 'negative' THEN 1 ELSE 0 END) as negative_count,
            SUM(CASE WHEN l.grade = 'scanty' THEN 1 ELSE 0 END) as scanty_count,
            SUM(CASE WHEN l.grade = '1+' THEN 1 ELSE 0 END) as grade_1_count,
            SUM(CASE WHEN l.grade = '2+' THEN 1 ELSE 0 END) as grade_2_count,
            SUM(CASE WHEN l.grade = '3+' THEN 1 ELSE 0 END) as grade_3_count,
            COUNT(DISTINCT s.slide_id) as total_slides,
            COUNT(DISTINCT s.lab_number) as total_lab_numbers,
            AVG(CASE
                WHEN l.image_quality = 'good' THEN 3
                WHEN l.image_quality = 'fair' THEN 2
                WHEN l.image_quality = 'poor' THEN 1
                ELSE NULL
            END) as quality_score_avg
        FROM labels l
        JOIN images i ON l.image_id = i.image_id
        JOIN slides s ON i.slide_id = s.slide_id
        WHERE l.verification_status = 'approved'
    ")->fetch_assoc();
}

$dataset_rows = tbFetchApprovedDatasetRows($conn);
$stats = tbApprovedDatasetStats($conn);

foreach ($dataset_rows as $index => &$dataset_row) {
    $dataset_row['export_filename'] = tbBuildExportFilename($dataset_row, $index + 1);
}
unset($dataset_row);

$label_distribution = $conn->query("
    SELECT label, COUNT(*) as count
    FROM labels
    WHERE verification_status = 'approved' AND COALESCE(is_active, 1) = 1
    GROUP BY label
    ORDER BY count DESC
")->fetch_all(MYSQLI_ASSOC);

$grade_distribution = $conn->query("
    SELECT COALESCE(grade, 'ungraded') as grade_bucket, COUNT(*) as count
    FROM labels
    WHERE verification_status = 'approved' AND COALESCE(is_active, 1) = 1
    GROUP BY COALESCE(grade, 'ungraded')
    ORDER BY count DESC
")->fetch_all(MYSQLI_ASSOC);

if (isset($_GET['format'])) {
    $format = sanitize($_GET['format']);

    if (!$dataset_rows) {
        $_SESSION['error'] = 'No approved labels are available for export yet.';
        header('Location: export-dataset.php');
        exit;
    }

    if ($format === 'csv') {
        logActivity($conn, 'export_dataset', 'dataset', 0, null, ['format' => 'csv', 'records' => count($dataset_rows)]);

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="tb_approved_dataset_' . date('Y-m-d') . '.csv"');

        $output = fopen('php://output', 'w');
        fputcsv($output, [
            'export_filename',
            'image_id',
            'source_filename',
            'image_path',
            'label',
            'grade',
            'image_quality',
            'labeling_confidence',
            'bacilli_count',
            'field_number',
            'magnification',
            'slide_code',
            'lab_number',
            'sample_type',
            'sample_quality',
            'staining_method',
            'collection_date',
            'patient_age',
            'patient_sex',
            'hiv_status',
            'district',
            'dataset_split',
            'labeled_by',
            'labeled_at',
            'approved_by',
            'approved_at',
            'labeling_notes'
        ]);

        foreach ($dataset_rows as $row) {
            fputcsv($output, [
                $row['export_filename'],
                $row['image_id'],
                $row['filename'],
                $row['filepath'],
                $row['label'],
                $row['grade'],
                $row['image_quality'],
                $row['labeling_confidence'],
                $row['bacilli_count'],
                $row['field_number'],
                $row['magnification'],
                $row['slide_code'],
                $row['lab_number'],
                $row['sample_type'],
                $row['sample_quality'],
                $row['staining_method'],
                $row['collection_date'],
                $row['age'],
                $row['sex'] ?: $row['gender'],
                $row['hiv_status'],
                $row['district'],
                $row['dataset_split'],
                $row['labeled_by_username'],
                $row['labeled_at'],
                $row['verified_by_username'],
                $row['verified_at'],
                $row['labeling_notes']
            ]);
        }

        fclose($output);
        exit;
    }

    if ($format === 'json') {
        logActivity($conn, 'export_dataset', 'dataset', 0, null, ['format' => 'json', 'records' => count($dataset_rows)]);

        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="tb_approved_dataset_' . date('Y-m-d') . '.json"');

        $payload = [
            'exported_at' => date('c'),
            'dataset_name' => 'TB Approved Label Dataset',
                'record_count' => count($dataset_rows),
                'deidentification' => [
                    'patient_names_included' => false,
                    'primary_identifier' => 'lab_number'
                ],
                'filename_policy' => 'export_filename matches the copied image filename used in the ZIP dataset package',
                'label_schema' => [
                    'label' => ['positive', 'negative'],
                    'grade' => ['negative', 'scanty', '1+', '2+', '3+'],
                'image_quality' => ['good', 'fair', 'poor'],
                'labeling_confidence' => ['high', 'medium', 'low']
            ],
            'records' => []
        ];

        foreach ($dataset_rows as $row) {
            $payload['records'][] = [
                'export_filename' => $row['export_filename'],
                'image_id' => (int) $row['image_id'],
                'source_filename' => $row['filename'],
                'image_path' => $row['filepath'],
                'label' => $row['label'],
                'grade' => $row['grade'],
                'image_quality' => $row['image_quality'],
                'labeling_confidence' => $row['labeling_confidence'],
                'bacilli_count' => $row['bacilli_count'],
                'field_number' => $row['field_number'],
                'magnification' => $row['magnification'],
                'dimensions' => [
                    'width_px' => $row['width_px'],
                    'height_px' => $row['height_px']
                ],
                'slide' => [
                    'slide_id' => (int) $row['slide_id'],
                    'slide_code' => $row['slide_code'],
                    'lab_number' => $row['lab_number'],
                    'sample_type' => $row['sample_type'],
                    'sample_quality' => $row['sample_quality'],
                    'staining_method' => $row['staining_method'],
                    'collection_date' => $row['collection_date']
                ],
                'patient_context' => [
                    'age' => $row['age'],
                    'sex' => $row['sex'] ?: $row['gender'],
                    'hiv_status' => $row['hiv_status'],
                    'district' => $row['district']
                ],
                'review' => [
                    'dataset_split' => $row['dataset_split'],
                    'labeled_by' => $row['labeled_by_username'],
                    'labeled_at' => $row['labeled_at'],
                    'approved_by' => $row['verified_by_username'],
                    'approved_at' => $row['verified_at'],
                    'notes' => $row['labeling_notes']
                ]
            ];
        }

        echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($format === 'complete') {
        if (!class_exists('ZipArchive')) {
            $_SESSION['error'] = 'ZIP export is not available because ZipArchive is not enabled in PHP.';
            header('Location: export-dataset.php');
            exit;
        }

        $timestamp = date('Y-m-d_His');
        $exportRoot = __DIR__ . '/../../exports';
        $workingDir = $exportRoot . '/tb_dataset_' . $timestamp;
        $imagesDir = $workingDir . '/images';

        if (!is_dir($exportRoot) && !mkdir($exportRoot, 0755, true)) {
            $_SESSION['error'] = 'Failed to create the export directory.';
            header('Location: export-dataset.php');
            exit;
        }

        mkdir($workingDir, 0755, true);
        mkdir($imagesDir, 0755, true);

        $metadataCsvPath = $workingDir . '/metadata.csv';
        $metadataCsv = fopen($metadataCsvPath, 'w');
        fputcsv($metadataCsv, [
            'export_filename',
            'image_id',
            'label',
            'grade',
            'image_quality',
            'labeling_confidence',
            'bacilli_count',
            'field_number',
            'magnification',
            'slide_code',
            'lab_number',
            'sample_type',
            'sample_quality',
            'staining_method',
            'collection_date',
            'patient_age',
            'patient_sex',
            'hiv_status',
            'district',
            'dataset_split',
            'labeled_by',
            'labeled_at',
            'approved_by',
            'approved_at',
            'labeling_notes'
        ]);

        $metadataJsonRecords = [];
        $copiedCount = 0;
        $missingFiles = [];
        $counter = 1;

        foreach ($dataset_rows as $row) {
            $sourcePath = tbExportImageAbsolutePath($row['filepath']);
            $exportFilename = $row['export_filename'];
            $destinationPath = $imagesDir . '/' . $exportFilename;

            if ($sourcePath && file_exists($sourcePath) && copy($sourcePath, $destinationPath)) {
                $copiedCount++;

                fputcsv($metadataCsv, [
                    $exportFilename,
                    $row['image_id'],
                    $row['label'],
                    $row['grade'],
                    $row['image_quality'],
                    $row['labeling_confidence'],
                    $row['bacilli_count'],
                    $row['field_number'],
                    $row['magnification'],
                    $row['slide_code'],
                    $row['lab_number'],
                    $row['sample_type'],
                    $row['sample_quality'],
                    $row['staining_method'],
                    $row['collection_date'],
                    $row['age'],
                    $row['sex'] ?: $row['gender'],
                    $row['hiv_status'],
                    $row['district'],
                    $row['dataset_split'],
                    $row['labeled_by_username'],
                    $row['labeled_at'],
                    $row['verified_by_username'],
                    $row['verified_at'],
                    $row['labeling_notes']
                ]);

                $metadataJsonRecords[] = [
                    'export_filename' => $exportFilename,
                    'image_id' => (int) $row['image_id'],
                    'label' => $row['label'],
                    'grade' => $row['grade'],
                    'image_quality' => $row['image_quality'],
                    'labeling_confidence' => $row['labeling_confidence'],
                    'bacilli_count' => $row['bacilli_count'],
                    'field_number' => $row['field_number'],
                    'magnification' => $row['magnification'],
                    'slide_code' => $row['slide_code'],
                    'lab_number' => $row['lab_number'],
                    'sample_type' => $row['sample_type'],
                    'sample_quality' => $row['sample_quality'],
                    'staining_method' => $row['staining_method'],
                    'collection_date' => $row['collection_date'],
                    'patient_age' => $row['age'],
                    'patient_sex' => $row['sex'] ?: $row['gender'],
                    'hiv_status' => $row['hiv_status'],
                    'district' => $row['district'],
                    'dataset_split' => $row['dataset_split'],
                    'labeled_by' => $row['labeled_by_username'],
                    'labeled_at' => $row['labeled_at'],
                    'approved_by' => $row['verified_by_username'],
                    'approved_at' => $row['verified_at'],
                    'labeling_notes' => $row['labeling_notes']
                ];
            } else {
                $missingFiles[] = $row['filename'] . ' (' . $row['filepath'] . ')';
            }

            $counter++;
        }

        fclose($metadataCsv);

        if ($copiedCount === 0) {
            tbDeleteDirectory($workingDir);
            $_SESSION['error'] = 'No image files could be copied into the export package.';
            header('Location: export-dataset.php');
            exit;
        }

        file_put_contents(
            $workingDir . '/metadata.json',
            json_encode(
                [
                    'exported_at' => date('c'),
                    'record_count' => $copiedCount,
                    'missing_files' => $missingFiles,
                    'records' => $metadataJsonRecords
                ],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
            )
        );

        $readme = [];
        $readme[] = 'TB APPROVED TRAINING DATASET';
        $readme[] = '===========================';
        $readme[] = '';
        $readme[] = 'Exported at: ' . date('Y-m-d H:i:s');
        $readme[] = 'Approved images exported: ' . $copiedCount;
        $readme[] = 'Missing image files: ' . count($missingFiles);
        $readme[] = '';
        $readme[] = 'DATASET POLICY';
        $readme[] = '--------------';
        $readme[] = '- Only approved labels are included.';
        $readme[] = '- Patient names are not included.';
        $readme[] = '- Lab number is the primary specimen identifier.';
        $readme[] = '';
        $readme[] = 'LABEL SCHEMA';
        $readme[] = '------------';
        $readme[] = '- label: positive | negative';
        $readme[] = '- grade: negative | scanty | 1+ | 2+ | 3+';
        $readme[] = '- image_quality: good | fair | poor';
        $readme[] = '- labeling_confidence: high | medium | low';
        $readme[] = '';
        $readme[] = 'FILES';
        $readme[] = '-----';
        $readme[] = '- images/: copied field images';
        $readme[] = '- metadata.csv: flat training metadata';
        $readme[] = '- metadata.json: structured metadata';
        $readme[] = '- README.txt: this file';
        $readme[] = '';
        $readme[] = 'FILENAME MATCHING';
        $readme[] = '-----------------';
        $readme[] = '- export_filename in metadata.csv and metadata.json matches the actual filename in images/.';
        $readme[] = '- source_filename is preserved only for traceability back to the original upload.';
        if ($missingFiles) {
            $readme[] = '';
            $readme[] = 'MISSING FILES';
            $readme[] = '-------------';
            foreach ($missingFiles as $missingFile) {
                $readme[] = '- ' . $missingFile;
            }
        }

        file_put_contents($workingDir . '/README.txt', implode(PHP_EOL, $readme) . PHP_EOL);

        $zipFilename = 'tb_approved_dataset_' . $timestamp . '.zip';
        $zipPath = $exportRoot . '/' . $zipFilename;
        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            tbDeleteDirectory($workingDir);
            $_SESSION['error'] = 'Failed to create the ZIP archive.';
            header('Location: export-dataset.php');
            exit;
        }

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($workingDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($files as $file) {
            $filePath = $file->getRealPath();
            $relativePath = tbZipRelativePath($workingDir, $filePath);
            $zip->addFile($filePath, $relativePath);
        }

        $zip->close();
        tbDeleteDirectory($workingDir);

        logActivity($conn, 'export_dataset', 'dataset', 0, null, ['format' => 'complete', 'records' => $copiedCount, 'filename' => $zipFilename]);

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $zipFilename . '"');
        header('Content-Length: ' . filesize($zipPath));
        readfile($zipPath);
        unlink($zipPath);
        exit;
    }
}

require_once '../../includes/header.php';
?>

<div class="container-fluid mt-4 tb-workflow-shell">
    <section class="tb-page-hero">
        <div class="tb-page-hero__eyebrow">
            <i class="fas fa-file-arrow-down"></i>
            Quality Tools
        </div>
        <h2>Reviewed Data Export for Model Improvement</h2>
        <p>
            Export de-identified, reviewer-approved microscopy images for AI model improvement. This area is separate from patient screening reports and does not include patient names.
        </p>
        <div class="tb-page-hero__actions">
            <a href="gallery.php" class="btn btn-outline-primary">
                <i class="fas fa-images"></i> Reviewed Image Library
            </a>
            <a href="?format=complete" class="btn btn-success">
                <i class="fas fa-file-archive"></i> Download Complete Package
            </a>
        </div>
    </section>

    <section class="tb-kpi-grid">
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['total_approved'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">Reviewed images</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['total_slides'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">Slides represented</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= number_format((int) ($stats['positive_count'] ?? 0)) ?></div>
            <div class="tb-kpi-card__label">AFB positive labels</div>
        </div>
        <div class="tb-kpi-card">
            <div class="tb-kpi-card__value"><?= $stats['quality_score_avg'] ? number_format((float) $stats['quality_score_avg'], 1) . '/3' : 'N/A' ?></div>
            <div class="tb-kpi-card__label">Average label quality</div>
        </div>
    </section>

    <?php if (!$dataset_rows): ?>
        <section class="tb-panel">
            <div class="tb-panel__body text-center py-5">
                <i class="fas fa-circle-exclamation fa-3x mb-3 text-warning"></i>
                <h4>No reviewed labels available</h4>
                <p class="mb-0">Review labels first, then return here to export model-improvement data.</p>
            </div>
        </section>
    <?php else: ?>
        <section class="tb-panel">
            <div class="tb-panel__header">
                <h4>Export Composition</h4>
            </div>
            <div class="tb-panel__body">
                <div class="row g-3">
                    <div class="col-lg-6">
                        <div class="tb-feature-card tb-feature-card--primary">
                            <div class="tb-feature-card__icon"><i class="fas fa-shield-alt"></i></div>
                            <div>
                                <h6>De-identification Standard</h6>
                                <p class="mb-0">Patient names are excluded. Lab number, specimen code, field number, and reviewed label metadata are preserved for traceability.</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="tb-feature-card tb-feature-card--success">
                            <div class="tb-feature-card__icon"><i class="fas fa-check-double"></i></div>
                            <div>
                                <h6>Reviewed Scope</h6>
                                <p class="mb-0">Only labels approved by a reviewer are exported, keeping this package separate from routine patient screening records.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-4 mt-1">
                    <div class="col-lg-6">
                        <h5 class="mb-3">Label Distribution</h5>
                        <div class="tb-snapshot-list">
                            <?php foreach ($label_distribution as $row): ?>
                            <div class="tb-snapshot-item">
                                <div class="tb-snapshot-item__icon"><i class="fas fa-bacteria"></i></div>
                                <div class="tb-snapshot-item__body">
                                    <div class="tb-snapshot-item__count"><?= number_format((int) $row['count']) ?></div>
                                    <div class="tb-snapshot-item__label"><?= strtoupper($row['label']) ?></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <h5 class="mb-3">Grade Distribution</h5>
                        <div class="tb-snapshot-list">
                            <?php foreach ($grade_distribution as $row): ?>
                            <div class="tb-snapshot-item">
                                <div class="tb-snapshot-item__icon"><i class="fas fa-layer-group"></i></div>
                                <div class="tb-snapshot-item__body">
                                    <div class="tb-snapshot-item__count"><?= number_format((int) $row['count']) ?></div>
                                    <div class="tb-snapshot-item__label"><?= strtoupper($row['grade_bucket']) ?></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="tb-panel">
            <div class="tb-panel__header">
                <h4>Export Formats</h4>
            </div>
            <div class="tb-panel__body">
                <div class="row g-4">
                    <div class="col-lg-4">
                        <div class="tb-focus-tile h-100">
                            <div class="tb-focus-tile__title">Complete Package</div>
                            <p>Includes reviewed image files, metadata files, and a README describing the TB label schema.</p>
                            <a href="?format=complete" class="btn btn-success w-100">
                                <i class="fas fa-file-archive"></i> Download Package
                            </a>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="tb-focus-tile h-100">
                            <div class="tb-focus-tile__title">CSV Metadata</div>
                            <p>Flat metadata export for spreadsheet review, ETL jobs, or model-improvement manifests.</p>
                            <a href="?format=csv" class="btn btn-primary w-100">
                                <i class="fas fa-file-csv"></i> Download CSV
                            </a>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="tb-focus-tile h-100">
                            <div class="tb-focus-tile__title">JSON Metadata</div>
                            <p>Structured metadata export for Python pipelines, notebooks, APIs, or registry integrations.</p>
                            <a href="?format=json" class="btn btn-outline-primary w-100">
                                <i class="fas fa-file-code"></i> Download JSON
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="tb-panel">
            <div class="tb-panel__header">
                <h4>Preview of Exported Records</h4>
            </div>
            <div class="tb-panel__body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Preview</th>
                                <th>Export Filename</th>
                                <th>Lab Number</th>
                                <th>Slide / Field</th>
                                <th>Label</th>
                                <th>Grade</th>
                                <th>Quality</th>
                                <th>Approved</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($dataset_rows, 0, 12) as $row): ?>
                            <tr>
                                <td>
                                    <img src="<?= htmlspecialchars(tbExportImageWebPath($row['thumbnail_path'] ?: $row['filepath'])) ?>" alt="Export preview" style="width:72px;height:72px;object-fit:cover;border-radius:12px;" onerror="this.src='/AI_TB/assets/images/no-image.png';">
                                </td>
                                <td><code><?= htmlspecialchars($row['export_filename']) ?></code></td>
                                <td><?= htmlspecialchars($row['lab_number'] ?: 'Not recorded') ?></td>
                                <td><?= htmlspecialchars($row['slide_code']) ?> | Field <?= (int) $row['field_number'] ?></td>
                                <td><?= strtoupper($row['label']) ?></td>
                                <td><?= htmlspecialchars($row['grade'] ?: 'N/A') ?></td>
                                <td><?= htmlspecialchars(ucfirst($row['image_quality'] ?: 'N/A')) ?></td>
                                <td><?= date('d M Y H:i', strtotime($row['verified_at'])) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (count($dataset_rows) > 12): ?>
                <p class="text-muted mb-0">Showing 12 of <?= number_format(count($dataset_rows)) ?> reviewed records in this preview.</p>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
</div>

<?php require_once '../../includes/footer.php'; ?>
