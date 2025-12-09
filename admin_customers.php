<?php
session_start();

// Check if the user is logged in and is an admin
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

// --- Database Connection ---
$host = 'localhost';
$db = 'E_Shop';
$user = 'root'; 
$pass = '';

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

// --- Initialization ---
$users = [];
$error_message = $_SESSION['error_message'] ?? '';
$success_message = $_SESSION['success_message'] ?? '';
unset($_SESSION['error_message'], $_SESSION['success_message']);

// --- Pagination, Sorting, and Search Setup ---
$limit = 10; // Items per page
$page = isset($_GET['page']) && is_numeric($_GET['page']) && $_GET['page'] > 0 ? (int)$_GET['page'] : 1;

// Search parameters
$search_term = isset($_GET['search']) ? trim($_GET['search']) : '';
$where_clause = '';
$bind_values = []; // Array to hold values for bind_param (without types)
$bind_types = ''; // String to hold types for bind_param

if (!empty($search_term)) {
    // Construct WHERE clause to search across multiple fields
    $search_like = "%" . $search_term . "%";
    $where_clause = " WHERE username LIKE ? OR first_name LIKE ? OR last_name LIKE ? OR email LIKE ?";
    $bind_types = "ssss";
    $bind_values = [$search_like, $search_like, $search_like, $search_like];
}

// Sorting parameters
$valid_sorts = ['id', 'username', 'email', 'user_role', 'created_at', 'last_login', 'is_active'];
$sort_by = isset($_GET['sort']) && in_array($_GET['sort'], $valid_sorts) ? $_GET['sort'] : 'created_at';
$sort_order = isset($_GET['order']) && strtoupper($_GET['order']) === 'ASC' ? 'ASC' : 'DESC';
$order_clause = " ORDER BY {$sort_by} {$sort_order}";

// --- Helper Functions for URL Generation and Sorting Icons ---

/**
 * Generates URL query parameters while preserving existing ones.
 * @param array $exclude Keys to exclude from the resulting query string.
 * @return string The formatted query string, ready for appending to a URL.
 */
function getUrlParams($exclude = []) {
    $params = $_GET;
    foreach ($exclude as $key) {
        unset($params[$key]);
    }
    return http_build_query($params);
}

/**
 * Generates the URL for a sort link, toggling ASC/DESC order.
 */
function getSortLink($column, $current_sort, $current_order) {
    $new_order = ($current_sort === $column && $current_order === 'ASC') ? 'DESC' : 'ASC';
    $params = getUrlParams(['sort', 'order', 'page']);
    $url = "admin_customers.php?sort={$column}&order={$new_order}" . (!empty($params) ? "&{$params}" : '');
    return $url;
}

/**
 * Gets the Bootstrap icon for the current sort column and order.
 */
function getSortIcon($column, $current_sort, $current_order) {
    if ($current_sort === $column) {
        return $current_order === 'ASC' ? '<i class="bi bi-sort-up-alt ms-1"></i>' : '<i class="bi bi-sort-down-alt ms-1"></i>';
    }
    return '';
}

// --- Handle DELETE Request ---
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $user_id_to_delete = (int)$_GET['id'];
    
    // Prevent accidental deletion of the current admin user
    if ($user_id_to_delete === $_SESSION['user_id']) {
        $_SESSION['error_message'] = "You cannot delete your own admin account.";
    } else if ($user_id_to_delete > 0) {
        
        $sql = "DELETE FROM users WHERE id = ?";
        $stmt = $conn->prepare($sql);
        
        if ($stmt === false) {
             $_SESSION['error_message'] = "Database error (Delete Prepare failed): " . $conn->error;
        } else {
            $stmt->bind_param("i", $user_id_to_delete);
            if ($stmt->execute()) {
                $_SESSION['success_message'] = "User ID #{$user_id_to_delete} deleted successfully.";
            } else {
                $_SESSION['error_message'] = "Error deleting user: " . $stmt->error;
            }
            $stmt->close();
        }
    } else {
        $_SESSION['error_message'] = "Invalid user ID for deletion.";
    }
    
    // Redirect back to the current page with existing parameters
    $redirect_url = "admin_customers.php?" . getUrlParams(['action', 'id']);
    header("Location: " . $redirect_url);
    exit;
}

// --- Fetch Total Count for Pagination ---
$count_sql = "SELECT COUNT(id) AS total FROM users" . $where_clause;
$count_stmt = $conn->prepare($count_sql);

if ($count_stmt === false) {
     $error_message .= " Error preparing count statement: " . $conn->error;
} else {
    if (!empty($search_term)) {
        // Bind search parameters for count query
        // The spread operator (...) works for non-reference values in bind_param in recent PHP versions (>=5.6)
        $count_stmt->bind_param($bind_types, ...$bind_values);
    }
    $count_stmt->execute();
    $count_result = $count_stmt->get_result()->fetch_assoc();
    $total_records = (int)$count_result['total'];
    $count_stmt->close();
}

$total_pages = ceil($total_records / $limit);
// Adjust page number if it's out of bounds
$page = max(1, min($page, $total_pages > 0 ? $total_pages : 1));
$offset = ($page - 1) * $limit;

// --- Fetch Paginated, Filtered, and Sorted Users (READ Operation) ---
$sql_fetch = "SELECT id, username, first_name, last_name, email, user_role, is_active, created_at, last_login, profile_pic FROM users" 
             . $where_clause 
             . $order_clause 
             . " LIMIT ? OFFSET ?";

$stmt_fetch = $conn->prepare($sql_fetch);

if ($stmt_fetch === false) {
    $error_message .= " Error preparing fetch statement: " . $conn->error;
} else {
    // Construct final binding array and types (including search, limit, and offset)
    $final_bind_values = array_merge($bind_values, [$limit, $offset]);
    $final_bind_types = $bind_types . "ii"; 

    // Create array of references for call_user_func_array for binding
    // This is necessary for bind_param when parameters are dynamic
    $bind_refs = [$final_bind_types];
    foreach ($final_bind_values as $key => $value) {
        $bind_refs[] = &$final_bind_values[$key];
    }
    
    // Bind parameters using call_user_func_array
    if (call_user_func_array([$stmt_fetch, 'bind_param'], $bind_refs)) {
        if ($stmt_fetch->execute()) {
            $result = $stmt_fetch->get_result();
            while ($row = $result->fetch_assoc()) {
                $users[] = $row;
            }
        } else {
            $error_message .= " Error executing fetch statement: " . $stmt_fetch->error;
        }
    } else {
        $error_message .= " Error binding fetch parameters: " . $stmt_fetch->error;
    }
    $stmt_fetch->close();
}

$conn->close();

// Include the header view
include 'includes/header.php';
?>

<main id="main">
    <!-- Breadcrumb -->
    <section class="py-3 py-md-4 py-xl-5 bg-white border-bottom">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <h1 class="h3 fw-bold">Manage Customers & Users</h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb m-0 fs-7">
                            <li class="breadcrumb-item"><a class="link-primary text-decoration-none" href="admin_dashboard.php">Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Users</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>
    </section>

    <!-- User List Section -->
    <section class="pb-3 pb-md-4 pb-xl-5 bg-light">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="card border-light shadow-sm">
                        <div class="card-body p-4">
                            <h5 class="card-title mb-3">All Registered Users (<?php echo $total_records; ?> Found)</h5>
                            
                            <!-- Feedback Messages -->
                            <?php if (!empty($success_message)): ?>
                                <div class="alert alert-success" role="alert">
                                    <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($success_message) ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($error_message)): ?>
                                <div class="alert alert-danger" role="alert">
                                    <i class="bi bi-x-octagon-fill me-2"></i><?= htmlspecialchars($error_message) ?>
                                </div>
                            <?php endif; ?>

                            <!-- Search Form -->
                            <form action="admin_customers.php" method="GET" class="mb-4">
                                <div class="input-group">
                                    <input type="search" class="form-control" placeholder="Search by name, username, or email..." name="search" value="<?php echo htmlspecialchars($search_term); ?>">
                                    <button class="btn btn-outline-secondary" type="submit">
                                        <i class="bi bi-search"></i>
                                    </button>
                                    <?php if (!empty($search_term)): ?>
                                        <a href="admin_customers.php?<?php echo getUrlParams(['search']); ?>" class="btn btn-outline-danger" title="Clear Search">
                                            <i class="bi bi-x-lg"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </form>
                            
                            <?php if ($total_records === 0): ?>
                                <div class="alert alert-info text-center" role="alert">
                                    No users match your search criteria.
                                </div>
                            <?php endif; ?>

                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <!-- ID -->
                                            <th>
                                                <a href="<?php echo getSortLink('id', $sort_by, $sort_order); ?>" class="text-decoration-none text-dark">
                                                    ID<?php echo getSortIcon('id', $sort_by, $sort_order); ?>
                                                </a>
                                            </th>
                                            <!-- User (Name/Username) -->
                                            <th>
                                                <a href="<?php echo getSortLink('username', $sort_by, $sort_order); ?>" class="text-decoration-none text-dark">
                                                    User<?php echo getSortIcon('username', $sort_by, $sort_order); ?>
                                                </a>
                                            </th>
                                            <!-- Email -->
                                            <th>
                                                <a href="<?php echo getSortLink('email', $sort_by, $sort_order); ?>" class="text-decoration-none text-dark">
                                                    Email<?php echo getSortIcon('email', $sort_by, $sort_order); ?>
                                                </a>
                                            </th>
                                            <!-- Role -->
                                            <th>
                                                <a href="<?php echo getSortLink('user_role', $sort_by, $sort_order); ?>" class="text-decoration-none text-dark">
                                                    Role<?php echo getSortIcon('user_role', $sort_by, $sort_order); ?>
                                                </a>
                                            </th>
                                            <!-- Status -->
                                            <th>
                                                <a href="<?php echo getSortLink('is_active', $sort_by, $sort_order); ?>" class="text-decoration-none text-dark">
                                                    Status<?php echo getSortIcon('is_active', $sort_by, $sort_order); ?>
                                                </a>
                                            </th>
                                            <!-- Joined / Last Login -->
                                            <th>
                                                <a href="<?php echo getSortLink('created_at', $sort_by, $sort_order); ?>" class="text-decoration-none text-dark">
                                                    Joined / Last Login<?php echo getSortIcon('created_at', $sort_by, $sort_order); ?>
                                                </a>
                                            </th>
                                            <th class="text-center">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($users)): ?>
                                            <tr>
                                                <td colspan="7" class="text-center text-muted">No users found.</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($users as $user): 
                                                $is_current_admin = $user['id'] === $_SESSION['user_id'];
                                                $status_class = $user['is_active'] ? 'badge bg-success' : 'badge bg-danger';
                                                $status_text = $user['is_active'] ? 'Active' : 'Inactive';
                                                $role_class = $user['user_role'] === 'admin' ? 'badge bg-primary' : 'badge bg-secondary';
                                            ?>
                                            <tr>
                                                <td>#<?php echo htmlspecialchars($user['id']); ?></td>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <?php 
                                                            $img_src = ($user['profile_pic'] && file_exists($user['profile_pic'])) ? htmlspecialchars($user['profile_pic']) : 'https://placehold.co/40x40/adb5bd/ffffff?text=U';
                                                        ?>
                                                        <img src="<?php echo $img_src; ?>" alt="Profile" class="rounded-circle me-2" style="width: 40px; height: 40px; object-fit: cover;">
                                                        <div>
                                                            <div class="fw-bold"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></div>
                                                            <div class="text-muted small">@<?php echo htmlspecialchars($user['username']); ?></div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td><?php echo htmlspecialchars($user['email']); ?></td>
                                                <td><span class="<?php echo $role_class; ?>"><?php echo htmlspecialchars(ucfirst($user['user_role'])); ?></span></td>
                                                <td><span class="<?php echo $status_class; ?>"><?php echo $status_text; ?></span></td>
                                                <td>
                                                    <div class="small text-muted">Joined: <?php echo date('Y-m-d', strtotime($user['created_at'])); ?></div>
                                                    <div class="small text-muted">Login: <?php echo $user['last_login'] ? date('Y-m-d H:i', strtotime($user['last_login'])) : 'Never'; ?></div>
                                                </td>
                                                <td class="text-center">
                                                    <a href="admin_customer_view.php?id=<?php echo htmlspecialchars($user['id']); ?>" class="btn btn-sm btn-outline-primary me-1" title="View/Edit Details">
                                                        <i class="bi bi-eye"></i> View
                                                    </a>
                                                    <?php if (!$is_current_admin): ?>
                                                        <a href="admin_customers.php?action=delete&id=<?php echo htmlspecialchars($user['id']); ?>&<?php echo getUrlParams(['action', 'id']); ?>" 
                                                           class="btn btn-sm btn-outline-danger" 
                                                           onclick="return confirm('WARNING: Are you sure you want to permanently delete user ID #<?php echo htmlspecialchars($user['id']); ?> (<?php echo htmlspecialchars($user['username']); ?>)?');"
                                                           title="Delete User">
                                                            <i class="bi bi-trash"></i>
                                                        </a>
                                                    <?php else: ?>
                                                        <button class="btn btn-sm btn-secondary disabled" title="Cannot delete yourself">
                                                            <i class="bi bi-slash-circle"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <!-- Pagination Controls -->
                            <?php if ($total_pages > 1): ?>
                                <nav aria-label="Page navigation">
                                    <ul class="pagination justify-content-center mt-4">
                                        <!-- Previous Button -->
                                        <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                                            <a class="page-link" href="admin_customers.php?page=<?php echo $page - 1; ?>&<?php echo getUrlParams(['page']); ?>" aria-label="Previous">
                                                <span aria-hidden="true">&laquo;</span>
                                            </a>
                                        </li>
                                        
                                        <!-- Page Numbers -->
                                        <?php 
                                            // Determine a sensible range of pages to show (e.g., current page, plus 2 either side)
                                            $start_page = max(1, $page - 2);
                                            $end_page = min($total_pages, $page + 2);
                                            
                                            if ($start_page > 1) { echo '<li class="page-item"><a class="page-link" href="admin_customers.php?page=1&' . getUrlParams(['page']) . '">1</a></li>'; }
                                            if ($start_page > 2) { echo '<li class="page-item disabled"><span class="page-link">...</span></li>'; }
                                            
                                            for ($i = $start_page; $i <= $end_page; $i++):
                                        ?>
                                            <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                                <a class="page-link" href="admin_customers.php?page=<?php echo $i; ?>&<?php echo getUrlParams(['page']); ?>"><?php echo $i; ?></a>
                                            </li>
                                        <?php 
                                            endfor; 
                                            
                                            if ($end_page < $total_pages - 1) { echo '<li class="page-item disabled"><span class="page-link">...</span></li>'; }
                                            if ($end_page < $total_pages) { echo '<li class="page-item"><a class="page-link" href="admin_customers.php?page=' . $total_pages . '&' . getUrlParams(['page']) . '">' . $total_pages . '</a></li>'; }
                                        ?>
                                        
                                        <!-- Next Button -->
                                        <li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                                            <a class="page-link" href="admin_customers.php?page=<?php echo $page + 1; ?>&<?php echo getUrlParams(['page']); ?>" aria-label="Next">
                                                <span aria-hidden="true">&raquo;</span>
                                            </a>
                                        </li>
                                    </ul>
                                </nav>
                            <?php endif; ?>
                            
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<style>
.form-control, .form-select, .btn {
    border-radius: 0.5rem;
}
.input-group > .form-control {
    border-top-right-radius: 0;
    border-bottom-right-radius: 0;
}
.input-group > .btn {
    border-radius: 0.5rem;
    margin-left: -1px; /* Overlap border */
}
.input-group > .btn:first-of-type {
    border-top-left-radius: 0;
    border-bottom-left-radius: 0;
    margin-left: 0;
}
</style>

<?php
// Include the footer view
include 'includes/footer.php';
?>
