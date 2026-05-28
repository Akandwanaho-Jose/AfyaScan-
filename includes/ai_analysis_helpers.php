<?php
/**
 * AI analysis helpers
 * AI-assisted screening integration helpers.
 */

function aiTablesAvailable(mysqli $conn) {
    $requiredTables = ['ai_results', 'ai_analyses'];

    foreach ($requiredTables as $table) {
        $result = $conn->query("SHOW TABLES LIKE '{$table}'");
        if (!$result || $result->num_rows === 0) {
            return false;
        }
    }

    return true;
}

function aiTableColumnExists(mysqli $conn, $table, $column) {
    $stmt = $conn->prepare("
        SELECT COUNT(*) as cnt
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
    ");

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    return (int) ($row['cnt'] ?? 0) > 0;
}

function aiTableColumnIsAutoIncrement(mysqli $conn, $table, $column) {
    $stmt = $conn->prepare("
        SELECT EXTRA
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
        LIMIT 1
    ");

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    return stripos((string) ($row['EXTRA'] ?? ''), 'auto_increment') !== false;
}

function ensureAiAutoIncrementPrimaryKey(mysqli $conn, $table, $primaryKey) {
    if (aiTableColumnIsAutoIncrement($conn, $table, $primaryKey)) {
        return ['success' => true];
    }

    $zeroResult = $conn->query("SELECT COUNT(*) AS cnt FROM {$table} WHERE {$primaryKey} = 0");
    $hasZeroId = $zeroResult && (int) ($zeroResult->fetch_assoc()['cnt'] ?? 0) > 0;

    if ($hasZeroId) {
        $maxResult = $conn->query("SELECT COALESCE(MAX(NULLIF({$primaryKey}, 0)), 0) + 1 AS next_id FROM {$table}");
        $nextId = $maxResult ? (int) ($maxResult->fetch_assoc()['next_id'] ?? 1) : 1;
        if (!$conn->query("UPDATE {$table} SET {$primaryKey} = {$nextId} WHERE {$primaryKey} = 0")) {
            return [
                'success' => false,
                'message' => "Could not repair {$table}.{$primaryKey}: " . $conn->error
            ];
        }
    }

    if (!$conn->query("ALTER TABLE {$table} MODIFY {$primaryKey} INT(11) NOT NULL AUTO_INCREMENT")) {
        return [
            'success' => false,
            'message' => "Could not enable auto-increment on {$table}.{$primaryKey}: " . $conn->error
        ];
    }

    return ['success' => true];
}

function ensureAfyaScanAiSchema(mysqli $conn) {
    if (!aiTablesAvailable($conn)) {
        return [
            'success' => false,
            'message' => 'AI analysis tables are not available in the current database.'
        ];
    }

    foreach ([
        ['table' => 'ai_analyses', 'key' => 'analysis_id'],
        ['table' => 'ai_results', 'key' => 'result_id'],
    ] as $primaryKeyCheck) {
        $keyStatus = ensureAiAutoIncrementPrimaryKey($conn, $primaryKeyCheck['table'], $primaryKeyCheck['key']);
        if (!$keyStatus['success']) {
            return $keyStatus;
        }
    }

    $columns = [
        'review_status' => "ALTER TABLE ai_results ADD COLUMN review_status VARCHAR(30) NOT NULL DEFAULT 'Pending' AFTER error_message",
        'reviewed_by' => "ALTER TABLE ai_results ADD COLUMN reviewed_by INT NULL AFTER review_status",
        'reviewed_at' => "ALTER TABLE ai_results ADD COLUMN reviewed_at DATETIME NULL AFTER reviewed_by",
        'review_decision' => "ALTER TABLE ai_results ADD COLUMN review_decision VARCHAR(40) NULL AFTER reviewed_at",
        'review_notes' => "ALTER TABLE ai_results ADD COLUMN review_notes TEXT NULL AFTER review_decision",
        'corrected_grade' => "ALTER TABLE ai_results ADD COLUMN corrected_grade VARCHAR(20) NULL AFTER review_notes",
        'corrected_bacilli_count' => "ALTER TABLE ai_results ADD COLUMN corrected_bacilli_count INT NULL AFTER corrected_grade",
        'json_report_path' => "ALTER TABLE ai_results ADD COLUMN json_report_path TEXT NULL AFTER annotated_image_path",
    ];

    foreach ($columns as $column => $sql) {
        if (!aiTableColumnExists($conn, 'ai_results', $column)) {
            if (!$conn->query($sql)) {
                return [
                    'success' => false,
                    'message' => 'Could not update AI result schema: ' . $conn->error
                ];
            }
        }
    }

    return ['success' => true, 'message' => 'AI result schema is ready.'];
}

function fetchImageForAiAnalysis(mysqli $conn, $imageId) {
    $sql = "
        SELECT
            i.image_id,
            i.slide_id,
            i.filename,
            i.filepath,
            i.field_number,
            s.slide_code,
            s.lab_number,
            s.status AS slide_status
        FROM images i
        JOIN slides s ON i.slide_id = s.slide_id
        WHERE i.image_id = ?
        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $imageId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    return $row;
}

function fetchRecentAiResults(mysqli $conn, $limit = 20) {
    if (!$conn->query("SHOW TABLES LIKE 'ai_results'")->num_rows) {
        return [];
    }

    ensureAfyaScanAiSchema($conn);

    $limit = max(1, (int) $limit);
    $sql = "
        SELECT
            ar.result_id,
            ar.slide_id,
            ar.model_name,
            ar.model_version,
            ar.analysis_datetime,
            ar.prediction,
            ar.confidence_score,
            ar.predicted_grade,
            ar.detections_json,
            ar.review_decision,
            ar.corrected_grade,
            ar.corrected_bacilli_count,
            ar.inference_time_ms,
            ar.review_status,
            ar.reviewed_at,
            s.slide_code,
            s.lab_number,
            (
                SELECT i.image_id
                FROM images i
                WHERE i.slide_id = s.slide_id
                ORDER BY i.uploaded_at DESC, i.image_id DESC
                LIMIT 1
            ) AS image_id
        FROM ai_results ar
        JOIN slides s ON ar.slide_id = s.slide_id
        ORDER BY ar.analysis_datetime DESC, ar.result_id DESC
        LIMIT {$limit}
    ";

    $result = $conn->query($sql);
    if (!$result) {
        return [];
    }

    return $result->fetch_all(MYSQLI_ASSOC);
}

function parseAiDetectionsPayload(array $aiResult) {
    $payload = json_decode((string) ($aiResult['detections_json'] ?? ''), true);
    return is_array($payload) ? $payload : [];
}

function summarizeAiDetectionConfidence(array $aiResult) {
    $payload = parseAiDetectionsPayload($aiResult);
    $detections = $payload['detections'] ?? [];

    if (!is_array($detections) || count($detections) === 0) {
        return [
            'count' => 0,
            'highest' => null,
            'average' => null,
            'range' => 'No detections'
        ];
    }

    $confidences = [];
    foreach ($detections as $detection) {
        if (isset($detection['confidence']) && is_numeric($detection['confidence'])) {
            $confidences[] = max(0.0, min(1.0, (float) $detection['confidence']));
        }
    }

    if (!$confidences) {
        return [
            'count' => count($detections),
            'highest' => null,
            'average' => null,
            'range' => 'Not recorded'
        ];
    }

    $highest = max($confidences);
    $lowest = min($confidences);
    $average = array_sum($confidences) / count($confidences);

    return [
        'count' => count($confidences),
        'highest' => $highest,
        'average' => $average,
        'range' => number_format($lowest * 100, 1) . '% - ' . number_format($highest * 100, 1) . '%'
    ];
}

function formatAiConfidencePercent($value) {
    if ($value === null || $value === '') {
        return 'Not recorded';
    }

    return number_format(((float) $value) * 100, 1) . '%';
}

function normalizeAiReviewStatus($status) {
    $status = trim((string) $status);
    $allowed = ['Pending', 'Reviewed', 'Approved', 'Rejected'];

    foreach ($allowed as $option) {
        if (strcasecmp($status, $option) === 0) {
            return $option;
        }
    }

    return 'Pending';
}

function normalizeAiReviewDecision($decision) {
    $decision = trim((string) $decision);
    $allowed = ['Accept AI Output', 'Correct AI Output', 'Reject AI Output'];

    foreach ($allowed as $option) {
        if (strcasecmp($decision, $option) === 0) {
            return $option;
        }
    }

    return null;
}

function normalizeAiSmearGrade($grade) {
    $grade = trim((string) $grade);
    if ($grade === '') {
        return null;
    }

    $allowed = ['negative', 'scanty', '1+', '2+', '3+'];
    foreach ($allowed as $option) {
        if (strcasecmp($grade, $option) === 0) {
            return $option;
        }
    }

    return null;
}

function updateAfyaScanAiReviewStatus(mysqli $conn, $resultId, $reviewStatus, $userId, array $reviewData = []) {
    $schema = ensureAfyaScanAiSchema($conn);
    if (!$schema['success']) {
        return $schema;
    }

    $resultId = (int) $resultId;
    $reviewStatus = normalizeAiReviewStatus($reviewStatus);
    $reviewDecision = normalizeAiReviewDecision($reviewData['review_decision'] ?? null);
    $reviewNotes = trim((string) ($reviewData['review_notes'] ?? ''));
    $correctedGrade = normalizeAiSmearGrade($reviewData['corrected_grade'] ?? null);
    $correctedBacilliCount = null;

    if (isset($reviewData['corrected_bacilli_count']) && trim((string) $reviewData['corrected_bacilli_count']) !== '') {
        $correctedBacilliCount = max(0, (int) $reviewData['corrected_bacilli_count']);
    }

    if ($reviewStatus !== 'Pending' && $reviewDecision === null) {
        return [
            'success' => false,
            'message' => 'Choose a laboratory review decision before saving.'
        ];
    }

    if ($reviewDecision === 'Correct AI Output' && $correctedGrade === null && $correctedBacilliCount === null) {
        return [
            'success' => false,
            'message' => 'Add a corrected smear grade or bacilli count before saving a correction.'
        ];
    }

    if ($reviewDecision === 'Reject AI Output' && $reviewNotes === '') {
        return [
            'success' => false,
            'message' => 'Add a review note explaining why the AI-assisted output was rejected.'
        ];
    }

    if ($reviewStatus === 'Pending') {
        $reviewDecision = null;
        $reviewNotes = '';
        $correctedGrade = null;
        $correctedBacilliCount = null;
    }

    $reviewedBy = $reviewStatus === 'Pending' ? null : (int) $userId;
    $reviewedAt = $reviewStatus === 'Pending' ? null : date('Y-m-d H:i:s');

    $stmt = $conn->prepare("
        UPDATE ai_results
        SET review_status = ?,
            reviewed_by = ?,
            reviewed_at = ?,
            review_decision = ?,
            review_notes = ?,
            corrected_grade = ?,
            corrected_bacilli_count = ?
        WHERE result_id = ?
    ");

    if (!$stmt) {
        return [
            'success' => false,
            'message' => 'Could not prepare AI review update.'
        ];
    }

    $stmt->bind_param(
        'sissssii',
        $reviewStatus,
        $reviewedBy,
        $reviewedAt,
        $reviewDecision,
        $reviewNotes,
        $correctedGrade,
        $correctedBacilliCount,
        $resultId
    );
    $stmt->execute();
    $affectedRows = $stmt->affected_rows;
    $stmt->close();

    if ($affectedRows < 0) {
        return [
            'success' => false,
            'message' => 'AI review status could not be updated.'
        ];
    }

    logActivity($conn, 'ai_result_reviewed', 'ai_analysis', $resultId, null, [
        'review_status' => $reviewStatus,
        'review_decision' => $reviewDecision,
        'corrected_grade' => $correctedGrade,
        'corrected_bacilli_count' => $correctedBacilliCount,
        'review_notes' => $reviewNotes,
        'reviewed_by' => $reviewedBy,
        'reviewed_at' => $reviewedAt
    ]);

    return [
        'success' => true,
        'message' => 'AI-assisted screening review saved.',
        'review_status' => $reviewStatus
    ];
}

function afyaScanAiRuntimeConfig() {
    $baseDir = dirname(__DIR__);

    return [
        'base_dir' => $baseDir,
        'python_script' => $baseDir . DIRECTORY_SEPARATOR . 'ai_runtime' . DIRECTORY_SEPARATOR . 'python' . DIRECTORY_SEPARATOR . 'run_inference.py',
        'domain_gate_script' => $baseDir . DIRECTORY_SEPARATOR . 'ai_runtime' . DIRECTORY_SEPARATOR . 'python' . DIRECTORY_SEPARATOR . 'predict_domain_gate.py',
        'model_path' => $baseDir . DIRECTORY_SEPARATOR . 'ai_runtime' . DIRECTORY_SEPARATOR . 'models' . DIRECTORY_SEPARATOR . 'best.pt',
        'domain_model_path' => $baseDir . DIRECTORY_SEPARATOR . 'ai_runtime' . DIRECTORY_SEPARATOR . 'models' . DIRECTORY_SEPARATOR . 'domain_gate.pt',
        'annotated_dir' => $baseDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'ai_analysis' . DIRECTORY_SEPARATOR . 'annotated',
        'report_dir' => $baseDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'ai_analysis' . DIRECTORY_SEPARATOR . 'reports',
        'annotated_web_prefix' => 'uploads/ai_analysis/annotated/',
        'report_web_prefix' => 'uploads/ai_analysis/reports/',
        'model_name' => 'ensemble',
        'model_version' => 'yolo-bacilli-v1',
        'classification_threshold' => 0.25,
    ];
}

function ensureAfyaScanAiRuntimeDirectories() {
    $config = afyaScanAiRuntimeConfig();

    foreach ([$config['annotated_dir'], $config['report_dir']] as $directory) {
        if (!is_dir($directory) && !mkdir($directory, 0775, true)) {
            return [
                'success' => false,
                'message' => 'Could not create AI output directory: ' . $directory
            ];
        }
    }

    return ['success' => true, 'message' => 'AI output directories are ready.'];
}

function getAfyaScanPythonExecutable() {
    $candidates = [
        'C:\\Users\\Joetech\\AppData\\Local\\Programs\\Python\\Python312\\python.exe',
        'C:\\Users\\Joetech\\AppData\\Local\\Programs\\Python\\Python311\\python.exe',
        'C:\\Python312\\python.exe',
        'C:\\Python311\\python.exe',
        'python',
    ];

    foreach ($candidates as $candidate) {
        if ($candidate === 'python' || is_file($candidate)) {
            return $candidate;
        }
    }

    return 'python';
}

function validateAfyaScanAiRuntime() {
    $config = afyaScanAiRuntimeConfig();
    $directoryCheck = ensureAfyaScanAiRuntimeDirectories();

    if (!$directoryCheck['success']) {
        return $directoryCheck;
    }

    $requiredFiles = [
        'Python inference script' => $config['python_script'],
        'YOLO bacilli model' => $config['model_path'],
        'Domain gate model' => $config['domain_model_path'],
    ];

    foreach ($requiredFiles as $label => $path) {
        if (!is_file($path)) {
            return [
                'success' => false,
                'message' => $label . ' is missing at: ' . $path
            ];
        }
    }

    return ['success' => true, 'message' => 'AI runtime is available.'];
}

function resolveAfyaScanImagePath($relativePath) {
    $cleanPath = ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $relativePath), DIRECTORY_SEPARATOR);
    $absolutePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . $cleanPath;
    $realPath = realpath($absolutePath);

    return ($realPath && is_file($realPath)) ? $realPath : null;
}

function afyaScanAbsolutePathToWebPath($absolutePath, $prefixDirectory, $webPrefix) {
    $realPath = realpath((string) $absolutePath);
    $realPrefix = realpath((string) $prefixDirectory);

    if (!$realPath || !$realPrefix) {
        return null;
    }

    $normalizedPath = str_replace('\\', '/', $realPath);
    $normalizedPrefix = rtrim(str_replace('\\', '/', $realPrefix), '/') . '/';

    if (strpos($normalizedPath, $normalizedPrefix) !== 0) {
        return null;
    }

    return rtrim($webPrefix, '/') . '/' . basename($normalizedPath);
}

function findAfyaScanCreatedJsonReport($directory, array $existingReports) {
    $files = glob($directory . DIRECTORY_SEPARATOR . '*.json');
    if ($files === false || empty($files)) {
        return null;
    }

    $existingLookup = array_fill_keys($existingReports, true);
    $newFiles = [];

    foreach ($files as $file) {
        $realPath = realpath($file);
        if (!$realPath) {
            continue;
        }

        if (!isset($existingLookup[$realPath])) {
            $newFiles[$realPath] = filemtime($realPath) ?: 0;
        }
    }

    if (!empty($newFiles)) {
        arsort($newFiles);
        return array_key_first($newFiles);
    }

    usort($files, function ($a, $b) {
        return (filemtime($b) ?: 0) <=> (filemtime($a) ?: 0);
    });

    return $files[0] ?? null;
}

function runAfyaScanInference(array $image) {
    $runtimeCheck = validateAfyaScanAiRuntime();
    if (!$runtimeCheck['success']) {
        return [
            'success' => false,
            'message' => $runtimeCheck['message'],
            'failure_type' => 'runtime_missing'
        ];
    }

    $config = afyaScanAiRuntimeConfig();
    $imagePath = resolveAfyaScanImagePath($image['filepath'] ?? '');

    if (!$imagePath) {
        return [
            'success' => false,
            'message' => 'The stored microscopy image file could not be found.',
            'failure_type' => 'missing_image'
        ];
    }

    if (function_exists('set_time_limit')) {
        @set_time_limit(0);
    }

    $existingReports = glob($config['report_dir'] . DIRECTORY_SEPARATOR . '*.json');
    $existingReports = $existingReports === false ? [] : array_filter(array_map('realpath', $existingReports));
    $pythonExecutable = getAfyaScanPythonExecutable();

    $command = '"' . $pythonExecutable . '" '
        . escapeshellarg($config['python_script']) . ' '
        . '--image ' . escapeshellarg($imagePath) . ' '
        . '--model ' . escapeshellarg($config['model_path']) . ' '
        . '--output_dir ' . escapeshellarg($config['annotated_dir']) . ' '
        . '--report_dir ' . escapeshellarg($config['report_dir']) . ' '
        . '--conf ' . escapeshellarg((string) $config['classification_threshold']) . ' 2>&1';

    $outputLines = [];
    $exitCode = 0;
    exec($command, $outputLines, $exitCode);
    $outputText = trim(implode(PHP_EOL, $outputLines));

    if ($exitCode !== 0) {
        $isDomainRejected = stripos($outputText, 'DOMAIN_REJECTED:') !== false;

        return [
            'success' => false,
            'message' => $isDomainRejected
                ? 'The image was rejected by AI-assisted screening because it does not appear to be a valid TB smear microscopy image.'
                : 'AI-assisted screening could not complete. Please check the model runtime and try again.',
            'failure_type' => $isDomainRejected ? 'domain_rejected' : 'python_failed',
            'exec_output' => $outputText,
            'exec_command' => $command
        ];
    }

    $jsonPath = findAfyaScanCreatedJsonReport($config['report_dir'], $existingReports);
    if (!$jsonPath) {
        return [
            'success' => false,
            'message' => 'AI-assisted screening completed, but no JSON report was generated.',
            'failure_type' => 'missing_report',
            'exec_output' => $outputText,
            'exec_command' => $command
        ];
    }

    $jsonContent = file_get_contents($jsonPath);
    if ($jsonContent === false) {
        return [
            'success' => false,
            'message' => 'The AI JSON report could not be read.',
            'failure_type' => 'unreadable_report',
            'json_report_path' => $jsonPath,
            'exec_output' => $outputText,
            'exec_command' => $command
        ];
    }

    $report = json_decode($jsonContent, true);
    if (!is_array($report)) {
        return [
            'success' => false,
            'message' => 'The AI JSON report was malformed.',
            'failure_type' => 'malformed_report',
            'json_report_path' => $jsonPath,
            'exec_output' => $outputText,
            'exec_command' => $command
        ];
    }

    $annotatedPath = $report['annotated_image'] ?? null;
    $annotatedWebPath = $annotatedPath
        ? afyaScanAbsolutePathToWebPath($annotatedPath, $config['annotated_dir'], $config['annotated_web_prefix'])
        : null;

    if (!$annotatedWebPath) {
        return [
            'success' => false,
            'message' => 'AI-assisted screening completed, but the annotated output image was not found.',
            'failure_type' => 'missing_annotated_output',
            'json_report_path' => $jsonPath,
            'exec_output' => $outputText,
            'exec_command' => $command
        ];
    }

    $report['json_report_path'] = $jsonPath;
    $report['json_report_web_path'] = afyaScanAbsolutePathToWebPath($jsonPath, $config['report_dir'], $config['report_web_prefix']);
    $report['annotated_image_web_path'] = $annotatedWebPath;
    $report['exec_output'] = $outputText;
    $report['exec_command'] = $command;

    return [
        'success' => true,
        'message' => 'AI-assisted screening completed successfully.',
        'report' => $report
    ];
}

function normalizeAfyaScanSmearGrade($grade) {
    $grade = strtolower(trim((string) $grade));
    $allowed = ['negative', 'scanty', '1+', '2+', '3+'];

    if (in_array($grade, $allowed, true)) {
        return $grade;
    }

    return null;
}

function calculateAfyaScanInferenceTimeMs(array $report) {
    if (!isset($report['timing_ms']) || !is_array($report['timing_ms'])) {
        return null;
    }

    $total = 0.0;
    foreach ($report['timing_ms'] as $value) {
        if (is_numeric($value)) {
            $total += (float) $value;
        }
    }

    return $total > 0 ? (int) round($total) : null;
}

function saveAfyaScanAiAnalysis(mysqli $conn, array $image, array $report, $userId = null) {
    if (!aiTablesAvailable($conn)) {
        return [
            'success' => false,
            'message' => 'AI analysis tables are not available in the current database.'
        ];
    }

    $schemaStatus = ensureAfyaScanAiSchema($conn);
    if (!$schemaStatus['success']) {
        return $schemaStatus;
    }

    $config = afyaScanAiRuntimeConfig();
    $totalBacilli = (int) ($report['total_bacilli'] ?? 0);
    $prediction = $totalBacilli > 0 ? 'positive' : 'negative';
    $domainConfidence = isset($report['domain_gate']['confidence']) ? (float) $report['domain_gate']['confidence'] : 0.0;
    $confidence = max(0.0, min(1.0, $domainConfidence ?: 0.5));
    $smearGrade = normalizeAfyaScanSmearGrade($report['smear_grade'] ?? null);
    $inferenceTimeMs = calculateAfyaScanInferenceTimeMs($report);
    $detectionsJson = json_encode([
        'detections' => $report['detections'] ?? [],
        'class_counts' => $report['class_counts'] ?? [],
        'non_overlap_count' => (int) ($report['non_overlap_count'] ?? 0),
        'overlap_count' => (int) ($report['overlap_count'] ?? 0),
        'raw_smear_grade' => $report['smear_grade'] ?? null,
        'timing_ms' => $report['timing_ms'] ?? null,
        'json_report_path' => $report['json_report_web_path'] ?? null,
        'domain_gate' => $report['domain_gate'] ?? null,
    ]);
    $notes = trim((string) ($report['interpretation'] ?? ''));
    $reviewNote = trim((string) ($report['review_note'] ?? ''));
    if ($reviewNote !== '') {
        $notes .= ($notes !== '' ? PHP_EOL : '') . 'Review note: ' . $reviewNote;
    }

    $conn->begin_transaction();

    try {
        $analysisSql = "
            INSERT INTO ai_analyses (
                image_id,
                model_name,
                model_version,
                prediction,
                confidence_score,
                predicted_grade,
                predicted_bacilli_count,
                detections_json,
                processing_time_ms,
                classification_threshold,
                preprocessing_steps,
                annotated_image_path,
                notes
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                prediction = VALUES(prediction),
                confidence_score = VALUES(confidence_score),
                predicted_grade = VALUES(predicted_grade),
                predicted_bacilli_count = VALUES(predicted_bacilli_count),
                detections_json = VALUES(detections_json),
                processing_time_ms = VALUES(processing_time_ms),
                classification_threshold = VALUES(classification_threshold),
                preprocessing_steps = VALUES(preprocessing_steps),
                annotated_image_path = VALUES(annotated_image_path),
                notes = VALUES(notes),
                analyzed_at = CURRENT_TIMESTAMP,
                analysis_id = LAST_INSERT_ID(analysis_id)
        ";
        $analysisStmt = $conn->prepare($analysisSql);
        if (!$analysisStmt) {
            throw new RuntimeException('Failed to prepare ai_analyses insert.');
        }

        $preprocessingSteps = json_encode([
            'domain_gate_classifier',
            'yolo_bacilli_detection',
            'annotated_output_generation',
            'json_report_generation'
        ]);
        $annotatedImagePath = $report['annotated_image_web_path'] ?? null;
        $imageId = (int) $image['image_id'];
        $slideId = (int) $image['slide_id'];
        $modelName = $config['model_name'];
        $modelVersion = $config['model_version'];
        $classificationThreshold = (float) $config['classification_threshold'];
        $analyzedBy = $userId !== null ? (int) $userId : null;

        $analysisStmt->bind_param(
            'isssdsisidsss',
            $imageId,
            $modelName,
            $modelVersion,
            $prediction,
            $confidence,
            $smearGrade,
            $totalBacilli,
            $detectionsJson,
            $inferenceTimeMs,
            $classificationThreshold,
            $preprocessingSteps,
            $annotatedImagePath,
            $notes
        );
        $analysisStmt->execute();
        $analysisId = $analysisStmt->insert_id;
        $analysisStmt->close();

        $resultSql = "
            INSERT INTO ai_results (
                slide_id,
                model_name,
                model_version,
                prediction,
                confidence_score,
                predicted_grade,
                predicted_bacilli_count,
                processing_notes,
                detections_json,
                annotated_image_path,
                classification_threshold,
                postprocessing_applied,
                postprocessing_description,
                preprocessing_steps,
                inference_time_ms,
                analyzed_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                analysis_datetime = CURRENT_TIMESTAMP,
                prediction = VALUES(prediction),
                confidence_score = VALUES(confidence_score),
                predicted_grade = VALUES(predicted_grade),
                predicted_bacilli_count = VALUES(predicted_bacilli_count),
                processing_notes = VALUES(processing_notes),
                detections_json = VALUES(detections_json),
                annotated_image_path = VALUES(annotated_image_path),
                classification_threshold = VALUES(classification_threshold),
                postprocessing_applied = VALUES(postprocessing_applied),
                postprocessing_description = VALUES(postprocessing_description),
                preprocessing_steps = VALUES(preprocessing_steps),
                inference_time_ms = VALUES(inference_time_ms),
                analyzed_by = VALUES(analyzed_by),
                inference_failed = 0,
                error_message = NULL,
                result_id = LAST_INSERT_ID(result_id)
        ";
        $resultStmt = $conn->prepare($resultSql);
        if (!$resultStmt) {
            throw new RuntimeException('Failed to prepare ai_results insert.');
        }

        $postprocessingDescription = 'AI-assisted screening summary generated from YOLO detections. This is preliminary screening support only.';
        $resultStmt->bind_param(
            'isssdsisssdssii',
            $slideId,
            $modelName,
            $modelVersion,
            $prediction,
            $confidence,
            $smearGrade,
            $totalBacilli,
            $notes,
            $detectionsJson,
            $annotatedImagePath,
            $classificationThreshold,
            $postprocessingDescription,
            $preprocessingSteps,
            $inferenceTimeMs,
            $analyzedBy
        );
        $resultStmt->execute();
        $resultId = $resultStmt->insert_id;
        $resultStmt->close();

        $jsonReportPath = $report['json_report_web_path'] ?? null;
        $reviewStatus = 'Pending';
        $metadataStmt = $conn->prepare("
            UPDATE ai_results
            SET review_status = ?,
                reviewed_by = NULL,
                reviewed_at = NULL,
                review_decision = NULL,
                review_notes = NULL,
                corrected_grade = NULL,
                corrected_bacilli_count = NULL,
                json_report_path = ?
            WHERE result_id = ?
        ");
        if ($metadataStmt) {
            $metadataStmt->bind_param('ssi', $reviewStatus, $jsonReportPath, $resultId);
            $metadataStmt->execute();
            $metadataStmt->close();
        }

        $statusStmt = $conn->prepare("UPDATE images SET status = 'ai_analyzed' WHERE image_id = ?");
        if ($statusStmt) {
            $statusStmt->bind_param('i', $imageId);
            $statusStmt->execute();
            $statusStmt->close();
        }

        $conn->commit();

        return [
            'success' => true,
            'message' => 'AI-assisted screening result saved successfully.',
            'analysis_id' => $analysisId,
            'result_id' => $resultId
        ];
    } catch (Throwable $e) {
        $conn->rollback();

        return [
            'success' => false,
            'message' => 'AI-assisted screening result could not be saved: ' . $e->getMessage()
        ];
    }
}
