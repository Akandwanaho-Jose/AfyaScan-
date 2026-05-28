<?php
/**
 * User Management List
 * TB AI Validation Platform - MRRH
 * Displays a list of all users, with options to filter, search, and manage them.
 */

$pageTitle = "Manage Users";

require_once '../../../config/database.php';
require_once '../../../config/session.php';
require_once '../../../includes/functions.php';

requireLogin();
requireAdmin(); // Only admins can access this page

// Get current user ID for logging or displaying own profile link
$current_user_id = getCurrentUserId();

// ========================================
// FILTERS AND SEARCH
// ========================================

$search_query = get('search', '');
$filter_role = get('role', 'all'); // 'all', 'admin', 'researcher', etc.
$filter_status = get('status', 'all'); // 'all', 'active', 'inactive'

// ========================================
// PAGINATION
// ========================================
$limit = 10; // Number of users per page
$page = get('page', 1);
$offset = ($page - 1) * $limit;

// Base query for users
$sql = "SELECT user_id, username, email, first_name, last_name, role, is_active, created_at, last_login FROM users WHERE 1=1";
$params = [];
$types = "";

// Apply search filter
if (!empty($search_query)) {
    $sql .= " AND (username LIKE ? OR email LIKE ? OR first_name LIKE ? OR last_name LIKE ?)";
    $searchTerm = '%' . $search_query . '%';
    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
    $types .= "ssss";
}

// Apply role filter
if ($filter_role !== 'all') {
    $sql .= " AND role = ?";
    $params[] = $filter_role;
    $types .= "s";
}

// Apply status filter
if ($filter_status !== 'all') {
    $sql .= " AND is_active = ?";
    $params[] = ($filter_status === 'active' ? 1 : 0);
    $types .= "i";
}

// Get total number of users for pagination without limit
$count_sql = str_replace(
    "SELECT user_id, username, email, first_name, last_name, role, is_active, created_at, last_login FROM users",
    "SELECT COUNT(*) FROM users",
    $sql
);

$stmt_count = $conn->prepare($count_sql);
if ($stmt_count === FALSE) {
    error_log("Failed to prepare count statement: " . $conn->error);
    $total_users = 0;
} else {
    if (!empty($params)) {
        $stmt_count->bind_param($types, ...$params);
    }
    $stmt_count->execute();
    $result_count = $stmt_count->get_result();
    $total_users = $result_count->fetch_row()[0];
    $stmt_count->close();
}

$total_pages = ceil($total_users / $limit);

// Add ordering and limit for the actual data query
$sql .= " ORDER BY created_at DESC LIMIT ?, ?";
$params[] = $offset;
$params[] = $limit;
$types .= "ii";

$stmt = $conn->prepare($sql);

if ($stmt === FALSE) {
    die("Failed to prepare statement: " . $conn->error);
}

// Dynamically bind parameters
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$users_result = $stmt->get_result();
$users = $users_result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

require_once '../../../includes/header.php';
?>


<div class="container-fluid mt-4 admin-dashboard">
    <div class="row mb-4">
        <div class="col-md-8">
            <h2><i class="fas fa-users-cog"></i> Manage Users</h2>
            <p class="text-muted">View, filter, search, and manage user accounts.</p>
        </div>
        <div class="col-md-4 text-end">
            <a href="add.php" class="btn btn-primary">
                <i class="fas fa-user-plus"></i> Add New User
            </a>
        </div>
    </div>

    <!-- Filter and Search Form -->
    <div class="section-card mb-4">
        <form action="list.php" method="GET" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label for="search" class="form-label">Search Users</label>
                <input type="text" class="form-control" id="search" name="search" placeholder="Username, Email, Name" value="<?= htmlspecialchars($search_query) ?>">
            </div>
            <div class="col-md-3">
                <label for="role" class="form-label">Filter by Role</label>
                <select class="form-select" id="role" name="role">
                    <option value="all" <?= $filter_role == 'all' ? 'selected' : '' ?>>All Roles</option>
                    <?php
                    $roles = ['admin', 'researcher', 'technician', 'microscopist', 'viewer'];
                    foreach ($roles as $role_option) {
                        echo '<option value="' . $role_option . '" ' . ($filter_role == $role_option ? 'selected' : '') . '>' . ucfirst($role_option) . '</option>';
                    }
                    ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="status" class="form-label">Filter by Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="all" <?= $filter_status == 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="active" <?= $filter_status == 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $filter_status == 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100"><i class="fas fa-filter"></i> Apply Filters</button>
            </div>
        </form>
    </div>

    <div class="section-card">
        <h3 class="section-title">
            <i class="fas fa-list"></i> User List
            <span class="badge bg-secondary"><?= $total_users ?></span>
        </h3>

        <?php if (!empty($users)): ?>
            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Username</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Last Login</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td><?= htmlspecialchars($user['user_id']) ?></td>
                                <td><?= htmlspecialchars($user['username']) ?></td>
                                <td><?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?></td>
                                <td><?= htmlspecialchars($user['email']) ?></td>
                                <td>
                                    <span class="user-role-badge role-<?= htmlspecialchars($user['role']) ?>">
                                        <?= htmlspecialchars(ucfirst($user['role'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($user['is_active']): ?>
                                        <span class="badge bg-success"><i class="fas fa-circle"></i> Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger"><i class="fas fa-circle"></i> Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= $user['last_login'] ? timeAgo($user['last_login']) : 'Never' ?>
                                </td>
                                <td>
                                    <a href="edit.php?id=<?= $user['user_id'] ?>" class="btn btn-sm btn-info me-1" title="Edit User">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <button type="button" class="btn btn-sm btn-danger delete-user-btn" data-user-id="<?= $user['user_id'] ?>" data-username="<?= htmlspecialchars($user['username']) ?>" title="Delete User">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <nav aria-label="Page navigation for users">
                    <ul class="pagination justify-content-center">
                        <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $page - 1 ?>&search=<?= htmlspecialchars($search_query) ?>&role=<?= htmlspecialchars($filter_role) ?>&status=<?= htmlspecialchars($filter_status) ?>">Previous</a>
                        </li>
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?= ($page == $i) ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?>&search=<?= htmlspecialchars($search_query) ?>&role=<?= htmlspecialchars($filter_role) ?>&status=<?= htmlspecialchars($filter_status) ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $page + 1 ?>&search=<?= htmlspecialchars($search_query) ?>&role=<?= htmlspecialchars($filter_role) ?>&status=<?= htmlspecialchars($filter_status) ?>">Next</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>

        <?php else: ?>
            <div class="alert alert-info text-center py-4">
                <i class="fas fa-info-circle"></i> No users found matching your criteria.
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Delete User Modal -->
<div class="modal fade" id="deleteUserModal" tabindex="-1" aria-labelledby="deleteUserModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="deleteUserModalLabel">Confirm User Deletion</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                Are you sure you want to delete user "<strong id="modalUsername"></strong>" (ID: <strong id="modalUserId"></strong>)?
                This action cannot be undone.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form action="delete.php" method="POST" class="d-inline">
                    <input type="hidden" name="user_id" id="deleteUserId">
                    <button type="submit" class="btn btn-danger">Delete User</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var deleteUserModal = document.getElementById('deleteUserModal');
    deleteUserModal.addEventListener('show.bs.modal', function (event) {
        var button = event.relatedTarget;
        var userId = button.getAttribute('data-user-id');
        var username = button.getAttribute('data-username');

        var modalTitle = deleteUserModal.querySelector('#modalUsername');
        var modalBodyId = deleteUserModal.querySelector('#modalUserId');
        var inputUserId = deleteUserModal.querySelector('#deleteUserId');

        modalTitle.textContent = username;
        modalBodyId.textContent = userId;
        inputUserId.value = userId;
    });
});
</script>


<?php require_once '../../../includes/footer.php'; ?>