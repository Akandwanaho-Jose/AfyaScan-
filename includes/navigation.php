<?php
/**
 * Navigation Bar - AfyaScan AI
 */

$current_module = basename(dirname($_SERVER['PHP_SELF']));
$user_role = getCurrentUserRole() ?? 'guest';
$current_user_name = getCurrentUserName();
$user_initials = strtoupper(substr(trim((string) $current_user_name), 0, 1) ?: 'U');
?>

<nav class="navbar navbar-expand-lg sticky-top afya-topbar">
    <div class="container-fluid px-4">
        <a class="navbar-brand afya-brand" href="/AI_TB/modules/dashboard/index.php" aria-label="AfyaScan AI Dashboard">
            <div class="brand-icon">
                <i class="fas fa-microscope"></i>
            </div>
            <div class="brand-copy">
                <div class="brand-title">AfyaScan AI</div>
                <div class="brand-subtitle">Community Screening Platform</div>
            </div>
        </a>

        <button class="navbar-toggler afya-nav-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-label="Toggle navigation">
            <i class="fas fa-bars"></i>
        </button>

        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav tb-nav-primary mx-auto">
                <li class="nav-item">
                    <a class="nav-link <?= $current_module === 'dashboard' ? 'active' : '' ?>" href="/AI_TB/modules/dashboard/index.php">
                        <i class="fas fa-th-large"></i>
                        <span>Dashboard</span>
                    </a>
                </li>

                <?php if (hasPermission('patients', 'read')): ?>
                <li class="nav-item">
                    <a class="nav-link <?= $current_module === 'patients' ? 'active' : '' ?>" href="/AI_TB/modules/patients/list.php">
                        <i class="fas fa-users"></i>
                        <span>Patients</span>
                    </a>
                </li>
                <?php endif; ?>

                <?php if (hasPermission('slides', 'read')): ?>
                <li class="nav-item">
                    <a class="nav-link <?= $current_module === 'slides' ? 'active' : '' ?>" href="/AI_TB/modules/slides/list.php">
                        <i class="fas fa-vial"></i>
                        <span>Specimens</span>
                    </a>
                </li>
                <?php endif; ?>

                <?php if (hasPermission('images', 'read')): ?>
                <li class="nav-item">
                    <a class="nav-link <?= $current_module === 'images' ? 'active' : '' ?>" href="/AI_TB/modules/images/list.php">
                        <i class="fas fa-images"></i>
                        <span>Images</span>
                    </a>
                </li>
                <?php endif; ?>

                <?php if (hasPermission('ai_analysis', 'read')): ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= $current_module === 'ai_analysis' ? 'active' : '' ?>" href="#" id="aiDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-robot"></i>
                        <span>AI Screening</span>
                    </a>
                    <ul class="dropdown-menu border-0 shadow-sm" aria-labelledby="aiDropdown">
                        <li>
                            <a class="dropdown-item" href="/AI_TB/modules/ai_analysis/list.php">
                                <i class="fas fa-table-columns fa-fw me-2"></i> Screening Workspace
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="/AI_TB/modules/ai_analysis/queue.php">
                                <i class="fas fa-list-check fa-fw me-2"></i> Screening Queue
                            </a>
                        </li>
                    </ul>
                </li>
                <?php endif; ?>

                <?php if (hasPermission('reports', 'read')): ?>
                <li class="nav-item">
                    <a class="nav-link <?= $current_module === 'reports' ? 'active' : '' ?>" href="/AI_TB/modules/reports/console.php">
                        <i class="fas fa-chart-line"></i>
                        <span>Reports</span>
                    </a>
                </li>
                <?php endif; ?>

                <?php if (hasPermission('labelling', 'read')): ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= $current_module === 'labelling' ? 'active' : '' ?>" href="#" id="labellingDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-tags"></i>
                        <span>Quality Tools</span>
                    </a>
                    <ul class="dropdown-menu border-0 shadow-sm" aria-labelledby="labellingDropdown">
                        <li>
                            <a class="dropdown-item" href="/AI_TB/modules/labelling/unlabeled-images.php">
                                <i class="fas fa-list-check fa-fw me-2"></i> Image Label Queue
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="/AI_TB/modules/labelling/my-labels.php">
                                <i class="fas fa-pen-to-square fa-fw me-2"></i> My Image Labels
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="/AI_TB/modules/labelling/gallery.php">
                                <i class="fas fa-images fa-fw me-2"></i> Reviewed Image Library
                            </a>
                        </li>
                        <?php if (canExportLabels()): ?>
                        <li>
                            <a class="dropdown-item" href="/AI_TB/modules/labelling/export-dataset.php">
                                <i class="fas fa-file-arrow-down fa-fw me-2"></i> Model Data Export
                            </a>
                        </li>
                        <?php endif; ?>
                        <?php if (canReviewLabels()): ?>
                        <li>
                            <a class="dropdown-item" href="/AI_TB/modules/labelling/review-labels.php">
                                <i class="fas fa-check-double fa-fw me-2"></i> Review Image Labels
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
            </ul>

            <ul class="navbar-nav ms-auto tb-nav-utility">
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle tb-user-chip" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="tb-user-avatar"><?= htmlspecialchars($user_initials) ?></span>
                        <span class="tb-user-meta">
                            <span><?= htmlspecialchars($current_user_name) ?></span>
                            <small><?= htmlspecialchars(getRoleName($user_role)) ?></small>
                        </span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-sm" aria-labelledby="userDropdown">
                        <li><a class="dropdown-item" href="/AI_TB/modules/dashboard/index.php"><i class="fas fa-home fa-fw me-2"></i> Home</a></li>
                        <?php if (hasPermission('users', 'read')): ?>
                        <li>
                            <a class="dropdown-item" href="/AI_TB/modules/admin/users/list.php">
                                <i class="fas fa-users-cog fa-fw me-2"></i> Manage Users
                            </a>
                        </li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item logout-link" href="/AI_TB/modules/authentication/logout.php">
                                <i class="fas fa-sign-out-alt fa-fw me-2"></i> Logout
                            </a>
                        </li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>

<?php if ($current_module !== 'dashboard'): ?>
<nav aria-label="breadcrumb" class="breadcrumb-nav">
    <div class="container-fluid px-4">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item">
                <a href="/AI_TB/modules/dashboard/index.php">
                    <i class="fas fa-home"></i> Home
                </a>
            </li>
            <?php
            $module_names = [
                'patients' => 'Patients',
                'slides' => 'Specimens',
                'images' => 'Microscopy Images',
                'ai_analysis' => 'AI Screening',
                'reports' => 'Reports',
                'labelling' => 'Quality Tools',
                'admin' => 'Administration'
            ];
            $module_name = $module_names[$current_module] ?? ucfirst(str_replace('_', ' ', $current_module));
            ?>
            <li class="breadcrumb-item active"><?= $module_name ?></li>
        </ol>
    </div>
</nav>
<?php endif; ?>
