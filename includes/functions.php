<?php
/**
 * Helper Functions
 * TB AI Validation Platform - Mbarara Regional Referral Hospital
 * Common utility functions used across the application
 */

// ========================================
// BASIC INPUT HANDLING
// ========================================

/**
 * Sanitize user input to prevent SQL injection and XSS attacks
 * @param mixed $data The input data to sanitize (string or array)
 * @return mixed Sanitized data
 */
function sanitize($data) {
    if (is_array($data)) {
        return array_map('sanitize', $data);
    }

    if ($data === null) {
        return null;
    }

    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');

    return $data;
}

/**
 * Check if request is POST method
 * @return bool True if POST request
 */
function isPost() {
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

/**
 * Get POST data safely
 * @param string $key The POST key to retrieve
 * @param mixed $default Default value if key doesn't exist
 * @return mixed The POST value or default
 */
function post($key, $default = '') {
    return isset($_POST[$key]) ? $_POST[$key] : $default;
}

/**
 * Get GET data safely
 * @param string $key The GET key to retrieve
 * @param mixed $default Default value if key doesn't exist
 * @return mixed The GET value or default
 */
function get($key, $default = '') {
    return isset($_GET[$key]) ? $_GET[$key] : $default;
}

/**
 * Redirect to another page
 * @param string $url URL to redirect to
 */
function redirect($url) {
    header("Location: " . $url);
    exit();
}

// ========================================
// VALIDATION FUNCTIONS
// ========================================

/**
 * Validate email format
 * @param string $email Email address to validate
 * @return bool True if valid email
 */
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate phone number (Uganda format)
 * Accepts: +256700123456, 0700123456, 256700123456
 * @param string $phone Phone number to validate
 * @return bool True if valid
 */
function isValidPhone($phone) {
    $phone = preg_replace('/[\s\-]/', '', $phone);
    $patterns = [
        '/^\+256[7][0-9]{8}$/',
        '/^0[7][0-9]{8}$/',
        '/^256[7][0-9]{8}$/'
    ];

    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $phone)) {
            return true;
        }
    }

    return false;
}

/**
 * Validate file upload
 * @param array $file The $_FILES array element
 * @param array $allowedTypes Allowed MIME types
 * @param int $maxSize Maximum file size in bytes
 * @return array ['success' => bool, 'error' => string]
 */
function validateFileUpload($file, $allowedTypes = [], $maxSize = 10485760) {
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['success' => false, 'error' => 'No file uploaded'];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'File upload error: ' . $file['error']];
    }

    if ($file['size'] > $maxSize) {
        $maxSizeMB = $maxSize / (1024 * 1024);
        return ['success' => false, 'error' => "File too large. Maximum size: {$maxSizeMB}MB"];
    }

    if (!empty($allowedTypes)) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mimeType, $allowedTypes)) {
            return ['success' => false, 'error' => 'Invalid file type'];
        }
    }

    return ['success' => true, 'error' => null];
}

// ========================================
// DATE & TIME FUNCTIONS
// ========================================


/**
 * Helper Functions
 * TB AI Validation Platform - Mbarara Regional Referral Hospital
 * Common utility functions used across the application
 */

// ... (your existing functions) ...

// ========================================
// DATE & TIME FUNCTIONS
// ========================================

/**
 * Format date for display
 * @param string $date Date string from database
 * @return string Formatted date (e.g., "Jan 15, 2025")
 */
function formatDate($date) {
    if (empty($date) || $date === '0000-00-00') {
        return 'N/A';
    }
    return date('M d, Y', strtotime($date));
}

/**
 * Format datetime for display
 * @param string $datetime Datetime string from database
 * @return string Formatted datetime (e.g., "Jan 15, 2025 14:30")
 */
function formatDateTime($datetime) {
    if (empty($datetime) || $datetime === '0000-00-00 00:00:00') {
        return 'N/A';
    }
    return date('M d, Y H:i', strtotime($datetime));
}

/**
 * Calculates the time elapsed since a given datetime string.
 * @param string $datetime The datetime string (e.g., from database)
 * @return string Human-readable time difference (e.g., "5 minutes ago", "yesterday", "2 months ago")
 */
function timeAgo($datetime) {
    if (empty($datetime) || $datetime === '0000-00-00 00:00:00') {
        return 'N/A';
    }

    $timestamp = strtotime($datetime);
    $diff = time() - $timestamp;

    if ($diff < 1) {
        return 'just now';
    }

    $periods = array(
        31536000 => 'year',
        2592000 => 'month',
        604800 => 'week',
        86400 => 'day',
        3600 => 'hour',
        60 => 'minute',
        1 => 'second'
    );

    foreach ($periods as $secs => $str) {
        $d = $diff / $secs;
        if ($d >= 1) {
            $r = round($d);
            return $r . ' ' . $str . ($r > 1 ? 's' : '') . ' ago';
        }
    }
    return 'just now';
}


/**
 * Calculate age from date of birth
 * @param string $dateOfBirth Date of birth (YYYY-MM-DD)
 * @return int Age in years
 */
function calculateAge($dateOfBirth) {
    if (empty($dateOfBirth)) {
        return 0;
    }
    $dob = new DateTime($dateOfBirth);
    $now = new DateTime();
    $age = $now->diff($dob)->y;
    return $age;
}





// ========================================
// FILE HANDLING FUNCTIONS
// ========================================

/**
 * Generate unique filename for uploads
 * @param string $originalName Original filename
 * @return string Unique filename with extension
 */
function generateFileName($originalName) {
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $uniqueName = uniqid() . '_' . time() . '.' . $extension;
    return $uniqueName;
}

/**
 * Get file size in human-readable format
 * @param int $bytes File size in bytes
 * @return string Formatted size (e.g., "2.5 MB")
 */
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

/**
 * Generate thumbnail from image
 * @param string $source Source image path
 * @param string $destination Destination thumbnail path
 * @param int $max_width Maximum width
 * @param int $max_height Maximum height
 * @return bool Success or failure
 */
function generateThumbnail($source, $destination, $max_width = 300, $max_height = 300) {
    if (!file_exists($source)) {
        return false;
    }

    $imageInfo = @getimagesize($source);
    if (!$imageInfo) {
        return false;
    }

    $width = $imageInfo[0];
    $height = $imageInfo[1];
    $mime = $imageInfo['mime'];

    $ratio = min($max_width / $width, $max_height / $height);
    $new_width = round($width * $ratio);
    $new_height = round($height * $ratio);

    switch ($mime) {
        case 'image/jpeg':
        case 'image/jpg':
            $sourceImage = @imagecreatefromjpeg($source);
            break;
        case 'image/png':
            $sourceImage = @imagecreatefrompng($source);
            break;
        case 'image/gif':
            $sourceImage = @imagecreatefromgif($source);
            break;
        default:
            copy($source, $destination);
            return true;
    }

    if (!$sourceImage) {
        return false;
    }

    $thumb = imagecreatetruecolor($new_width, $new_height);

    if ($mime == 'image/png') {
        imagealphablending($thumb, false);
        imagesavealpha($thumb, true);
        $transparent = imagecolorallocatealpha($thumb, 255, 255, 255, 127);
        imagefilledrectangle($thumb, 0, 0, $new_width, $new_height, $transparent);
    }

    imagecopyresampled($thumb, $sourceImage, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
    $result = imagejpeg($thumb, $destination, 85);

    imagedestroy($sourceImage);
    imagedestroy($thumb);

    return $result;
}

// ========================================
// TB-SPECIFIC HELPER FUNCTIONS
// ========================================

/**
 * Generate study slide code
 * Format: MRRH-TB-YYYY-#### (e.g., MRRH-TB-2025-0001)
 * @param mysqli $conn Database connection
 * @return string Generated slide code
 */
function generateSlideCode($conn) {
    $year = date('Y');
    $prefix = "MRRH-TB-{$year}-";

    // Get the highest slide_id to generate next number
    $query = "SELECT slide_id FROM slides ORDER BY slide_id DESC LIMIT 1";
    $result = $conn->query($query);

    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $newNumber = $row['slide_id'] + 1;
    } else {
        $newNumber = 1;
    }

    return $prefix . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
}

/**
 * Get WHO/IUATLD AFB grading options
 * @return array Grade options
 */
function getAfbGradeOptions() {
    return [
        'negative' => 'Negative (0 AFB/100 fields)',
        'scanty' => 'Scanty (1-9 AFB/100 fields)',
        '1+' => '1+ (10-99 AFB/100 fields)',
        '2+' => '2+ (1-10 AFB/field in 50 fields)',
        '3+' => '3+ (>10 AFB/field in 20 fields)'
    ];
}

/**
 * Get AFB grade description
 * @param string $grade Grade code
 * @return string Description
 */
function getAfbGradeDescription($grade) {
    $grades = getAfbGradeOptions();
    return $grades[$grade] ?? 'Unknown';
}

/**
 * Get sample quality options (TB study specific)
 * @return array Quality options
 */
function getSampleQualityOptions() {
    return [
        'excellent' => 'Excellent - Clear, uniform staining',
        'good' => 'Good - Clear, minor variations',
        'fair' => 'Fair - Some artifacts or uneven staining',
        'poor' => 'Poor - Unacceptable for analysis'
    ];
}

/**
 * Get sample type options (TB study specific)
 * @return array Sample types
 */
function getSampleTypeOptions() {
    return [
        'sputum' => 'Sputum (Spontaneous)',
        'induced_sputum' => 'Induced Sputum',
        'gastric_aspirate' => 'Gastric Aspirate',
        'other' => 'Other'
    ];
}

/**
 * Get HIV status options
 * @return array HIV status options
 */
function getHivStatusOptions() {
    return [
        'positive' => 'HIV Positive',
        'negative' => 'HIV Negative',
        'unknown' => 'Unknown'
    ];
}

/**
 * Get staining method options
 * @return array Staining methods
 */
function getStainingMethodOptions() {
    return [
        'ziehl_neelsen' => 'Ziehl-Neelsen (ZN)',
        'auramine' => 'Auramine-Rhodamine',
        'other' => 'Other'
    ];
}

/**
 * Get slide status options
 * @return array Status options
 */
function getSlideStatusOptions() {
    return [
        'pending' => 'Pending',
        'digitized' => 'Digitized',
        'analyzed' => 'AI Analyzed',
        'reviewed' => 'Reviewed',
        'adjudicated' => 'Adjudicated',
        'excluded' => 'Excluded from Study'
    ];
}

/**
 * Get AI model prediction badge HTML
 * @param string $prediction Prediction (positive/negative/indeterminate)
 * @param float $confidence Confidence score (0-1)
 * @return string HTML badge
 */
function getAiPredictionBadge($prediction, $confidence = null) {
    $colors = [
        'positive' => 'danger',
        'negative' => 'success',
        'indeterminate' => 'warning'
    ];

    $color = $colors[$prediction] ?? 'secondary';
    $label = ucfirst($prediction);

    if ($confidence !== null) {
        $confidencePercent = round($confidence * 100, 1);
        $label .= " ({$confidencePercent}%)";
    }

    return "<span class='badge bg-{$color}'>{$label}</span>";
}

/**
 * Get microscopy result badge HTML
 * @param string $grade AFB grade
 * @return string HTML badge
 */
function getMicroscopyResultBadge($grade) {
    $colors = [
        'negative' => 'success',
        'scanty' => 'info',
        '1+' => 'warning',
        '2+' => 'danger',
        '3+' => 'danger'
    ];

    $color = $colors[$grade] ?? 'secondary';
    $label = strtoupper($grade);

    return "<span class='badge bg-{$color}'>{$label}</span>";
}

/**
 * Check if slide requires adjudication (discordant results)
 * @param string $microscopicResult Microscopy result
 * @param string $aiResult AI prediction
 * @return bool True if adjudication needed
 */
function requiresAdjudication($microscopicResult, $aiResult) {
    // Negative vs Positive discordance
    if ($microscopicResult === 'negative' && $aiResult === 'positive') {
        return true;
    }
    if (in_array($microscopicResult, ['scanty', '1+', '2+', '3+']) && $aiResult === 'negative') {
        return true;
    }
    return false;
}

// ========================================
// SECURITY FUNCTIONS
// ========================================

/**
 * Generate CSRF token for form protection
 * @return string CSRF token
 */
function generateCsrfToken() {
    if (!session_id()) {
        session_start();
    }
    $token = bin2hex(random_bytes(32));
    $_SESSION['csrf_token'] = $token;
    return $token;
}

/**
 * Verify CSRF token
 * @param string $token Token to verify
 * @return bool True if token is valid
 */
function verifyCsrfToken($token) {
    if (!session_id()) {
        session_start();
    }
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// ========================================
// AUDIT LOGGING
// ========================================

/**
 * Log activity to audit_logs table
 * @param mysqli $conn Database connection
 * @param string $action Action performed
 * @param string $entityType Type of entity (patient, slide, microscopy, ai_analysis, etc.)
 * @param int $entityId ID of the entity
 * @param array $oldValue Old values (optional)
 * @param array $newValue New values (optional)
 */
function logActivity($conn, $action, $entityType, $entityId, $oldValue = null, $newValue = null) {
    // Skip if no connection
    if (!$conn || !($conn instanceof mysqli)) {
        return;
    }

    // Get user ID if available
    $userId = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;

    // Get IP and user agent safely
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? 'unknown', 0, 255);

    // Try basic insert without old/new values (most common case)
    try {
        $stmt = $conn->prepare("INSERT INTO audit_logs
            (user_id, action, entity_type, entity_id, ip_address, user_agent)
            VALUES (?, ?, ?, ?, ?, ?)");

        if ($stmt) {
            $stmt->bind_param("ississ", $userId, $action, $entityType, $entityId, $ipAddress, $userAgent);
            $success = $stmt->execute();
            $stmt->close();

            if ($success) {
                return; // Success!
            }
        }
    } catch (mysqli_sql_exception $e) {
        // Log error but don't break application
        error_log("Audit log failed: " . $e->getMessage());
    }
}

// Note: getCurrentUserId() and getCurrentUserName() are defined in session.php

// ========================================
// DISPLAY HELPERS
// ========================================

/**
 * Display success alert message
 * @param string $message Success message to display
 * @return string HTML for success alert
 */
function showSuccess($message) {
    return '<div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle"></i> ' . htmlspecialchars($message) . '
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>';
}

/**
 * Display error alert message
 * @param string $message Error message to display
 * @return string HTML for error alert
 */
function showError($message) {
    return '<div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-circle"></i> ' . htmlspecialchars($message) . '
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>';
}

/**
 * Display info alert message
 * @param string $message Info message to display
 * @return string HTML for info alert
 */
function showInfo($message) {
    return '<div class="alert alert-info alert-dismissible fade show">
                <i class="fas fa-info-circle"></i> ' . htmlspecialchars($message) . '
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>';
}

/**
 * Display warning alert message
 * @param string $message Warning message to display
 * @return string HTML for warning alert
 */
function showWarning($message) {
    return '<div class="alert alert-warning alert-dismissible fade show">
                <i class="fas fa-exclamation-triangle"></i> ' . htmlspecialchars($message) . '
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>';
}

/**
 * Darken a hex color for gradient effects
 * @param string $hex Hex color code (e.g., #48bb78)
 * @return string Darkened hex color
 */
function darkenColor($hex) {
    $hex = ltrim($hex, '#');
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));
    $r = max(0, (int)($r * 0.8));
    $g = max(0, (int)($g * 0.8));
    $b = max(0, (int)($b * 0.8));
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}

/**
 * Truncate text to specific length
 * @param string $text Text to truncate
 * @param int $length Maximum length
 * @param string $suffix Suffix to add (default: '...')
 * @return string Truncated text
 */
function truncateText($text, $length = 100, $suffix = '...') {
    if (strlen($text) <= $length) {
        return $text;
    }
    return substr($text, 0, $length) . $suffix;
}
?>
