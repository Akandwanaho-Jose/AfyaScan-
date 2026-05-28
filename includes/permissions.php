<?php
/**
 * Role-Based Access Control (RBAC) Functions
 * TB AI Validation Platform - Mbarara Regional Referral Hospital
 * Defines permissions for each user role in the system
 * Note: hasRole() is already defined in session.php
 *
 * UPDATED: Added 'labelling' module for image annotation workflow
 */

// Global permissions array - TB AI Platform Roles
// Roles: admin, researcher, technician, microscopist, viewer
$ROLE_PERMISSIONS = [
    'admin' => [
        'patients' => ['create', 'read', 'update', 'delete'],
        'specimens' => ['create', 'read', 'update', 'delete'],
        'slides' => ['create', 'read', 'update', 'delete'],
        'microscopy' => ['create', 'read', 'update', 'delete', 'adjudicate'],
        'images' => ['create', 'read', 'update', 'delete'],
        'labelling' => ['create', 'read', 'update', 'delete', 'adjudicate', 'export'],
        'ai_analysis' => ['create', 'read', 'update', 'delete', 'configure'],
        'adjudication' => ['create', 'read', 'update', 'delete'],
        'users' => ['create', 'read', 'update', 'delete'],
        'reports' => ['read', 'export'],
        'quality_control' => ['create', 'read', 'update'],
        'system' => ['manage']
    ],
    'microscopist' => [
        'patients' => ['read'],
        'specimens' => ['read'],
        'slides' => ['read', 'update'],
        'microscopy' => ['create', 'read', 'update'],
        'images' => ['read'],
        'labelling' => ['create', 'read', 'update', 'adjudicate'],
        'ai_analysis' => ['read'],
        'adjudication' => ['read', 'update'],
        'reports' => ['read', 'export'],
        'quality_control' => ['read']
    ],
    'technician' => [
        'patients' => ['create', 'read', 'update'],
        'specimens' => ['create', 'read', 'update'],
        'slides' => ['create', 'read', 'update'],
        'microscopy' => ['read'],
        'images' => ['create', 'read', 'update'],
        'labelling' => ['create', 'read', 'update'],
        'ai_analysis' => ['read'],
        'reports' => ['read'],
        'quality_control' => ['create', 'read']
    ],
    'researcher' => [
        'patients' => ['read'],
        'specimens' => ['read'],
        'slides' => ['read'],
        'microscopy' => ['read'],
        'images' => ['read'],
        'labelling' => ['read', 'export'],
        'ai_analysis' => ['read'],
        'adjudication' => ['read'],
        'reports' => ['read', 'export'],
        'quality_control' => ['read']
    ],
    'viewer' => [
        'patients' => ['read'],
        'specimens' => ['read'],
        'slides' => ['read'],
        'microscopy' => ['read'],
        'images' => ['read'],
        'labelling' => ['read'],
        'ai_analysis' => ['read'],
        'reports' => ['read']
    ]
];

/**
 * Check if current user is admin (Super Admin)
 * @return bool
 */
function isAdmin() {
    return hasRole('admin');
}

/**
 * Check if user has permission for a module action
 * @param string $module Module name (e.g., 'patients', 'slides', 'microscopy', 'labelling')
 * @param string $action Action name (e.g., 'create', 'read', 'update', 'delete', 'adjudicate', 'export')
 * @return bool
 */
function hasPermission($module, $action) {
    global $ROLE_PERMISSIONS;

    if (!isLoggedIn()) {
        return false;
    }

    $role = getCurrentUserRole();

    if (!$role) {
        return false;
    }

    // Admin has all permissions
    if ($role === 'admin') {
        return true;
    }

    // Check if role has permission for this module and action
    if (isset($ROLE_PERMISSIONS[$role][$module])) {
        return in_array($action, $ROLE_PERMISSIONS[$role][$module]);
    }

    return false;
}

/**
 * Require specific permission (redirect if not authorized)
 * @param string $module Module name
 * @param string $action Action name
 * @param string $redirect Redirect URL if unauthorized
 */
function requirePermission($module, $action, $redirect = '/AI_TB/modules/dashboard/index.php') {
    if (!hasPermission($module, $action)) {
        $_SESSION['error_message'] = "You don't have permission to $action $module.";
        header("Location: $redirect");
        exit;
    }
}

/**
 * Require admin role
 * @param string $redirect Redirect URL if not admin
 */
function requireAdmin($redirect = '/AI_TB/modules/dashboard/index.php') {
    if (!isAdmin()) {
        $_SESSION['error_message'] = "Administrator access required.";
        header("Location: $redirect");
        exit;
    }
}

/**
 * Quick permission check functions
 */
function canCreate($module) {
    return hasPermission($module, 'create');
}

function canRead($module) {
    return hasPermission($module, 'read');
}

function canUpdate($module) {
    return hasPermission($module, 'update');
}

function canDelete($module) {
    return hasPermission($module, 'delete');
}

function canAdjudicate() {
    return hasPermission('microscopy', 'adjudicate') || hasPermission('adjudication', 'update');
}

function canExport($module) {
    return hasPermission($module, 'export');
}

function canConfigureAI() {
    return hasPermission('ai_analysis', 'configure');
}

/**
 * Labelling-specific permission helper functions
 * Added for image annotation workflow
 */

/**
 * Check if user can label/annotate images
 * @return bool
 */
function canLabel() {
    return hasPermission('labelling', 'create');
}

/**
 * Check if user can view labels
 * @return bool
 */
function canViewLabels() {
    return hasPermission('labelling', 'read');
}

/**
 * Check if user can edit their own labels
 * @return bool
 */
function canEditLabels() {
    return hasPermission('labelling', 'update');
}

/**
 * Check if user can delete labels
 * @return bool
 */
function canDeleteLabels() {
    return hasPermission('labelling', 'delete');
}

/**
 * Check if user can review/approve labels
 * @return bool
 */
function canReviewLabels() {
    return hasPermission('labelling', 'adjudicate');
}

/**
 * Check if user can export labels for ML training
 * @return bool
 */
function canExportLabels() {
    return hasPermission('labelling', 'export');
}

/**
 * Get user-friendly role name
 * @param string $role Role code
 * @return string Friendly name
 */
function getRoleName($role) {
    $roles = [
        'admin' => 'Super Administrator',
        'microscopist' => 'Microscopist',
        'technician' => 'Lab Technician',
        'researcher' => 'Researcher/Data Analyst',
        'viewer' => 'Viewer'
    ];

    return $roles[$role] ?? ucfirst(str_replace('_', ' ', $role));
}

/**
 * Get role badge color for UI
 * @param string $role Role code
 * @return string Hex color code
 */
function getRoleBadgeColor($role) {
    $colors = [
        'admin' => '#e74c3c',           // Red
        'microscopist' => '#3498db',    // Blue
        'technician' => '#2ecc71',      // Green
        'researcher' => '#9b59b6',      // Purple
        'viewer' => '#95a5a6'           // Gray
    ];

    return $colors[$role] ?? '#7f8c8d';
}

/**
 * Get all available roles
 * @return array
 */
function getAllRoles() {
    return [
        'admin' => 'Super Administrator',
        'microscopist' => 'Microscopist',
        'technician' => 'Lab Technician',
        'researcher' => 'Researcher/Data Analyst',
        'viewer' => 'Viewer'
    ];
}

/**
 * Display role badge HTML
 * @param string $role Role code
 * @return string HTML badge
 */
function displayRoleBadge($role) {
    $name = getRoleName($role);
    $color = getRoleBadgeColor($role);

    return "<span style='display: inline-block; padding: 4px 12px; background: $color; color: white; border-radius: 12px; font-size: 12px; font-weight: 600;'>$name</span>";
}


?>