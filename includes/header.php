<?php
/**
 * Common Header Template
 * AfyaScan AI
 * Included at the top of every page
 */

// Ensure session is started
require_once __DIR__ . '/../config/session.php';

// Set default page title if not defined
if (!isset($pageTitle)) {
    $pageTitle = 'AfyaScan AI';
}

// Get current page for active menu highlighting
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">

    <title><?php echo htmlspecialchars($pageTitle); ?></title>

    <meta name="description" content="AI-assisted TB screening workflow platform for laboratory review">
    <meta name="author" content="AfyaScan AI">
    <meta name="keywords" content="tuberculosis, TB, AI-assisted screening, sputum microscopy, laboratory workflow">

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- Custom Stylesheets -->
    <link rel="stylesheet" href="/AI_TB/assets/css/style.css">
    <link rel="stylesheet" href="/AI_TB/assets/css/forms.css">
    <link rel="stylesheet" href="/AI_TB/assets/css/tb-theme.css">

    <!-- Additional page-specific CSS can be added here -->
    <?php if (isset($extraCSS)): ?>
        <?php foreach ($extraCSS as $cssFile): ?>
            <link rel="stylesheet" href="<?php echo htmlspecialchars($cssFile); ?>">
        <?php endforeach; ?>
    <?php endif; ?>

</head>
<body>
    <div class="page-shell">
    <?php if (isLoggedIn()): ?>
        <!-- Include Navigation Bar -->
        <?php include __DIR__ . '/navigation.php'; ?>
    <?php endif; ?>

    <!-- Main Content Area -->
    <main class="main-content">
        <?php
        // Display session messages if any
        if (isset($_SESSION['success_message']) || isset($_SESSION['success'])) {
            $flash_success = $_SESSION['success_message'] ?? $_SESSION['success'];
            echo '<div class="container mt-3">
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle"></i> ' . htmlspecialchars($flash_success) . '
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                  </div>';
            unset($_SESSION['success_message']);
            unset($_SESSION['success']);
        }

        if (isset($_SESSION['error_message']) || isset($_SESSION['error'])) {
            $flash_error = $_SESSION['error_message'] ?? $_SESSION['error'];
            echo '<div class="container mt-3">
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle"></i> ' . htmlspecialchars($flash_error) . '
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                  </div>';
            unset($_SESSION['error_message']);
            unset($_SESSION['error']);
        }

        if (isset($_SESSION['info_message']) || isset($_SESSION['info'])) {
            $flash_info = $_SESSION['info_message'] ?? $_SESSION['info'];
            echo '<div class="container mt-3">
                    <div class="alert alert-info alert-dismissible fade show" role="alert">
                        <i class="fas fa-info-circle"></i> ' . htmlspecialchars($flash_info) . '
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                  </div>';
            unset($_SESSION['info_message']);
            unset($_SESSION['info']);
        }
        ?>

    <!-- Bootstrap JS Bundle (includes Popper) -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
