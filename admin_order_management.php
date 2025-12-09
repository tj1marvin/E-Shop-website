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
$orders = [];
$total_records = 0; // Initialized to prevent Notice: Undefined variable
$total_pages = 1;   // Initialized to prevent Notice: Undefined variable
$error_message = $_SESSION['error_message'] ?? '';
$success_message = $_SESSION['success_message'] ?? '';
unset($_SESSION['error_message'], $_SESSION['success_message']);

// --- Order Status Options ---
$order_statuses = ['PENDING', 'PROCESSING', 'SHIPPED', 'DELIVERED', 'CANCELLED'];
$payment_statuses = ['PENDING', 'PAID', 'FAILED', 'REFUNDED'];

// --- Helper Functions for URL Generation and Sorting Icons ---
function getUrlParams($exclude = []) {
    $params = $_GET;
    foreach ($exclude as $key) {
        unset($params[$key]);
    }
    return http_build_query($params);
}

function getSortLink($column, $current_sort, $current_order) {
    $new_order = ($current_sort === $column && $current_order === 'ASC') ? 'DESC' : 'ASC';
    $params = getUrlParams(['sort', 'order', 'page']);
    $url = "admin_order_management.php?sort={$column}&order={$new_order}" . (!empty($params) ? "&{$params}" : '');
    return $url;
}

function getSortIcon($column, $current_sort, $current_order) {
    if ($current_sort === $column) {
        return $current_order === 'ASC' ? '<i class="bi bi-sort-up-alt ms-1"></i>' : '<i class="bi bi-sort-down-alt ms-1"></i>';
    }
    return '';
}

// --- Handle POST Request (Update Order Details) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_order') {
    $order_id = (int)($_POST['order_id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $payment_status = $_POST['payment_status'] ?? '';
    $tracking_number = trim($_POST['tracking_number']) ?: NULL;
    $shipping_carrier = trim($_POST['shipping_carrier']) ?: NULL;

    if ($order_id > 0 && in_array($status, $order_statuses) && in_array($payment_status, $payment_statuses)) {
        
        $sql = "UPDATE orders SET status = ?, payment_status = ?, tracking_number = ?, shipping_carrier = ?, updated_at = NOW() WHERE order_id = ?";
        $stmt = $conn->prepare($sql);

        if ($stmt === false) {
            $_SESSION['error_message'] = "Database error (Prepare failed): " . $conn->error;
        } else {
            $stmt->bind_param("ssssi", $status, $payment_status, $tracking_number, $shipping_carrier, $order_id);
            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Order #{$order_id} updated successfully.";
            } else {
                $_SESSION['error_message'] = "Error updating order: " . $stmt->error;
            }
            $stmt->close();
        }
    } else {
        $_SESSION['error_message'] = "Invalid input for order update.";
    }

    // Redirect back to the current page with existing parameters
    $redirect_url = "admin_order_management.php?" . getUrlParams(['action', 'order_id']);
    header("Location: " . $redirect_url);
    exit;
}

// --- Pagination, Sorting, and Search Setup ---
$limit = 10;
$page = isset($_GET['page']) && is_numeric($_GET['page']) && $_GET['page'] > 0 ? (int)$_GET['page'] : 1;

$search_term = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';

$where_clause = '';
$bind_values = [];
$bind_types = '';
$current_param_index = 0;

// Build dynamic WHERE clause array
$conditions = [];
$current_bind_values = [];
$current_bind_types = '';

// 1. Status Filter
if (!empty($status_filter) && in_array(strtoupper($status_filter), $order_statuses)) {
    $conditions[] = "o.status = ?";
    $current_bind_values[] = strtoupper($status_filter);
    $current_bind_types .= 's';
}

// 2. Search Term
if (!empty($search_term)) {
    $search_like = "%" . $search_term . "%";
    $conditions[] = "(o.order_id = ? OR o.tracking_number LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.username LIKE ?)";
    $current_bind_values[] = (int)$search_term;
    $current_bind_values[] = $search_like;
    $current_bind_values[] = $search_like;
    $current_bind_values[] = $search_like;
    $current_bind_values[] = $search_like;
    $current_bind_types .= 'issss';
}

if (!empty($conditions)) {
    $where_clause = " WHERE " . implode(' AND ', $conditions);
    $bind_values = $current_bind_values;
    $bind_types = $current_bind_types;
}


// Sorting parameters
$valid_sorts = ['o.order_id', 'o.order_date', 'o.total_amount', 'o.status', 'o.payment_status'];
$sort_by = isset($_GET['sort']) && in_array($_GET['sort'], $valid_sorts) ? $_GET['sort'] : 'o.order_date';
$sort_order = isset($_GET['order']) && strtoupper($_GET['order']) === 'ASC' ? 'ASC' : 'DESC';
$order_clause = " ORDER BY {$sort_by} {$sort_order}";

// --- Fetch Total Count for Pagination ---
$count_sql = "SELECT COUNT(o.order_id) AS total FROM orders o LEFT JOIN users u ON o.user_id = u.id" . $where_clause;
$count_stmt = $conn->prepare($count_sql);

if ($count_stmt === false) {
    $error_message .= " Error preparing count statement: " . $conn->error; 
} else {
    if (!empty($bind_values)) {
        $bind_refs = [$bind_types];
        foreach ($bind_values as $key => $value) {
            $bind_refs[] = &$bind_values[$key];
        }
        call_user_func_array([$count_stmt, 'bind_param'], $bind_refs);
    }
    $count_stmt->execute();
    $count_result = $count_stmt->get_result()->fetch_assoc();
    $total_records = (int)($count_result['total'] ?? 0);
    $count_stmt->close();
}

// Calculate total pages only if we successfully retrieved the total records
$total_pages = ceil($total_records / $limit);
$page = max(1, min($page, $total_pages > 0 ? $total_pages : 1));
$offset = ($page - 1) * $limit;

// --- Fetch Paginated, Filtered, and Sorted Orders (READ Operation) ---
$sql_fetch = "SELECT o.order_id, o.user_id, o.order_date, o.total_amount, o.status, o.payment_status, o.tracking_number, o.shipping_carrier, u.username, u.first_name, u.last_name, u.email 
              FROM orders o
              LEFT JOIN users u ON o.user_id = u.id"
             . $where_clause 
             . $order_clause 
             . " LIMIT ? OFFSET ?";

$stmt_fetch = $conn->prepare($sql_fetch);

if ($stmt_fetch === false) {
    $error_message .= " Error preparing fetch statement: " . $conn->error;
} else {
    // Construct final binding array and types (including search/filter, limit, and offset)
    $final_bind_values = array_merge($bind_values, [$limit, $offset]);
    $final_bind_types = $bind_types . "ii"; 

    $bind_refs = [$final_bind_types];
    foreach ($final_bind_values as $key => $value) {
        $bind_refs[] = &$final_bind_values[$key];
    }
    
    if (call_user_func_array([$stmt_fetch, 'bind_param'], $bind_refs)) {
        if ($stmt_fetch->execute()) {
            $result = $stmt_fetch->get_result();
            while ($row = $result->fetch_assoc()) {
                $orders[] = $row;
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


// --- UI Styling Helpers ---
function getStatusClass($status, $type) {
    switch ($status) {
        case 'PAID':
        case 'DELIVERED':
            return 'bg-success';
        case 'PROCESSING':
            return 'bg-info';
        case 'SHIPPED':
            return 'bg-primary';
        case 'PENDING':
            return $type === 'payment' ? 'bg-warning' : 'bg-secondary';
        case 'FAILED':
        case 'CANCELLED':
        case 'REFUNDED':
            return 'bg-danger';
        default:
            return 'bg-light text-dark';
    }
}

// Include the header view (Assuming includes/header.php exists)
include 'includes/header.php'; 

// Title for the breadcrumb based on the filter
$page_title = empty($status_filter) ? 'Order Management' : ucfirst(strtolower($status_filter)) . ' Orders';
?>

<main id="main">
    <!-- Breadcrumb -->
    <section class="py-3 py-md-4 py-xl-5 bg-white border-bottom">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <h1 class="h3 fw-bold"><?php echo htmlspecialchars($page_title); ?></h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb m-0 fs-7">
                            <li class="breadcrumb-item"><a class="link-primary text-decoration-none" href="admin_dashboard.php">Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Orders</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>
    </section>

    <!-- Order List Section -->
    <section class="pb-3 pb-md-4 pb-xl-5 bg-light">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="card border-light shadow-sm">
                        <div class="card-body p-4">
                            <h5 class="card-title mb-3">All Orders (<?php echo $total_records; ?> Found)</h5>
                            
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
                            <form action="admin_order_management.php" method="GET" class="mb-4">
                                <input type="hidden" name="status" value="<?php echo htmlspecialchars($status_filter); ?>">
                                <div class="input-group">
                                    <input type="search" class="form-control" placeholder="Search by Order ID, Customer Name, or Tracking Number..." name="search" value="<?php echo htmlspecialchars($search_term); ?>">
                                    <button class="btn btn-outline-secondary" type="submit">
                                        <i class="bi bi-search"></i>
                                    </button>
                                    <?php if (!empty($search_term) || !empty($status_filter)): ?>
                                        <a href="admin_order_management.php?<?php echo getUrlParams(['search', 'status']); ?>" class="btn btn-outline-danger" title="Clear Search/Filter">
                                            <i class="bi bi-x-lg"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </form>
                            
                            <?php if ($total_records === 0): ?>
                                <div class="alert alert-info text-center" role="alert">
                                    No orders found matching your criteria.
                                </div>
                            <?php endif; ?>

                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th>
                                                <a href="<?php echo getSortLink('o.order_id', $sort_by, $sort_order); ?>" class="text-decoration-none text-dark">
                                                    Order ID<?php echo getSortIcon('o.order_id', $sort_by, $sort_order); ?>
                                                </a>
                                            </th>
                                            <th>
                                                <a href="<?php echo getSortLink('o.order_date', $sort_by, $sort_order); ?>" class="text-decoration-none text-dark">
                                                    Date<?php echo getSortIcon('o.order_date', $sort_by, $sort_order); ?>
                                                </a>
                                            </th>
                                            <th>Customer</th>
                                            <th>
                                                <a href="<?php echo getSortLink('o.total_amount', $sort_by, $sort_order); ?>" class="text-decoration-none text-dark">
                                                    Total<?php echo getSortIcon('o.total_amount', $sort_by, $sort_order); ?>
                                                </a>
                                            </th>
                                            <th>
                                                <a href="<?php echo getSortLink('o.payment_status', $sort_by, $sort_order); ?>" class="text-decoration-none text-dark">
                                                    Payment<?php echo getSortIcon('o.payment_status', $sort_by, $sort_order); ?>
                                                </a>
                                            </th>
                                            <th>
                                                <a href="<?php echo getSortLink('o.status', $sort_by, $sort_order); ?>" class="text-decoration-none text-dark">
                                                    Order Status<?php echo getSortIcon('o.status', $sort_by, $sort_order); ?>
                                                </a>
                                            </th>
                                            <th>Tracking</th>
                                            <th class="text-center">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($orders)): ?>
                                            <tr>
                                                <td colspan="8" class="text-center text-muted">No orders found.</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($orders as $order): ?>
                                            <tr>
                                                <td class="fw-bold">
                                                    <a href="admin_order_view.php?order_id=<?php echo htmlspecialchars($order['order_id']); ?>" class="text-decoration-none text-dark">
                                                        #<?php echo htmlspecialchars($order['order_id']); ?>
                                                    </a>
                                                </td>
                                                <td><?php echo date('Y-m-d H:i', strtotime($order['order_date'])); ?></td>
                                                <td>
                                                    <a href="admin_customer_view.php?id=<?php echo htmlspecialchars($order['user_id'] ?? ''); ?>" class="text-decoration-none">
                                                        <?php echo htmlspecialchars($order['first_name'] . ' ' . $order['last_name'] ?? 'N/A'); ?>
                                                    </a>
                                                    <div class="text-muted small"><?php echo htmlspecialchars($order['username'] ?? 'Guest'); ?></div>
                                                </td>
                                                <td class="fw-bold">$<?php echo number_format((float)($order['total_amount'] ?? 0), 2); ?></td>
                                                <td>
                                                    <span class="badge <?php echo getStatusClass($order['payment_status'] ?? '', 'payment'); ?>">
                                                        <?php echo htmlspecialchars($order['payment_status'] ?? 'N/A'); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge <?php echo getStatusClass($order['status'] ?? '', 'order'); ?>">
                                                        <?php echo htmlspecialchars($order['status'] ?? 'N/A'); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ($order['tracking_number']): ?>
                                                        <div class="small fw-bold"><?php echo htmlspecialchars($order['shipping_carrier']); ?></div>
                                                        <span class="text-muted small">#<?php echo htmlspecialchars($order['tracking_number']); ?></span>
                                                    <?php else: ?>
                                                        <span class="text-muted small">N/A</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center">
                                                    <button type="button" class="btn btn-sm btn-outline-primary" 
                                                            data-bs-toggle="collapse" 
                                                            data-bs-target="#edit-form-<?php echo htmlspecialchars($order['order_id']); ?>" 
                                                            aria-expanded="false" 
                                                            aria-controls="edit-form-<?php echo htmlspecialchars($order['order_id']); ?>">
                                                        <i class="bi bi-pencil"></i> Edit
                                                    </button>
                                                </td>
                                            </tr>
                                            <!-- Detailed Edit Row (Collapsible) -->
                                            <tr class="collapse" id="edit-form-<?php echo htmlspecialchars($order['order_id']); ?>">
                                                <td colspan="8" class="p-3 bg-white border-bottom border-top">
                                                    <form action="admin_order_management.php?<?php echo getUrlParams([]); ?>" method="POST">
                                                        <input type="hidden" name="action" value="update_order">
                                                        <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($order['order_id']); ?>">
                                                        
                                                        <div class="row g-2 align-items-end">
                                                            <div class="col-md-3">
                                                                <label class="form-label small fw-bold">Order Status</label>
                                                                <select name="status" class="form-select form-select-sm">
                                                                    <?php foreach ($order_statuses as $s): ?>
                                                                        <option value="<?php echo $s; ?>" <?php echo ($order['status'] == $s) ? 'selected' : ''; ?>>
                                                                            <?php echo ucfirst(strtolower($s)); ?>
                                                                        </option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                            <div class="col-md-3">
                                                                <label class="form-label small fw-bold">Payment Status</label>
                                                                <select name="payment_status" class="form-select form-select-sm">
                                                                    <?php foreach ($payment_statuses as $p): ?>
                                                                        <option value="<?php echo $p; ?>" <?php echo ($order['payment_status'] == $p) ? 'selected' : ''; ?>>
                                                                            <?php echo ucfirst(strtolower($p)); ?>
                                                                        </option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                            <div class="col-md-3">
                                                                <label class="form-label small fw-bold">Tracking #</label>
                                                                <input type="text" name="tracking_number" class="form-control form-control-sm" placeholder="Tracking Number" value="<?php echo htmlspecialchars($order['tracking_number'] ?? ''); ?>">
                                                            </div>
                                                            <div class="col-md-2">
                                                                <label class="form-label small fw-bold">Carrier</label>
                                                                <input type="text" name="shipping_carrier" class="form-control form-control-sm" placeholder="e.g., FedEx" value="<?php echo htmlspecialchars($order['shipping_carrier'] ?? ''); ?>">
                                                            </div>
                                                            <div class="col-md-1">
                                                                <button type="submit" class="btn btn-sm btn-success w-100">Save</button>
                                                            </div>
                                                        </div>
                                                    </form>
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
                                            <a class="page-link" href="admin_order_management.php?page=<?php echo $page - 1; ?>&<?php echo getUrlParams(['page']); ?>" aria-label="Previous">
                                                <span aria-hidden="true">&laquo;</span>
                                            </a>
                                        </li>
                                        
                                        <!-- Page Numbers -->
                                        <?php 
                                            $start_page = max(1, $page - 2);
                                            $end_page = min($total_pages, $page + 2);
                                            
                                            if ($start_page > 1) { echo '<li class="page-item"><a class="page-link" href="admin_order_management.php?page=1&' . getUrlParams(['page']) . '">1</a></li>'; }
                                            if ($start_page > 2) { echo '<li class="page-item disabled"><span class="page-link">...</span></li>'; }
                                            
                                            for ($i = $start_page; $i <= $end_page; $i++):
                                        ?>
                                            <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                                <a class="page-link" href="admin_order_management.php?page=<?php echo $i; ?>&<?php echo getUrlParams(['page']); ?>"><?php echo $i; ?></a>
                                            </li>
                                        <?php 
                                            endfor; 
                                            
                                            if ($end_page < $total_pages - 1) { echo '<li class="page-item disabled"><span class="page-link">...</span></li>'; }
                                            if ($end_page < $total_pages) { echo '<li class="page-item"><a class="page-link" href="admin_order_management.php?page=' . $total_pages . '&' . getUrlParams(['page']) . '">' . $total_pages . '</a></li>'; }
                                        ?>
                                        
                                        <!-- Next Button -->
                                        <li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                                            <a class="page-link" href="admin_order_management.php?page=<?php echo $page + 1; ?>&<?php echo getUrlParams(['page']); ?>" aria-label="Next">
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
/* Basic styling for the table headers/inputs */
.form-control, .form-select, .btn {
    border-radius: 0.5rem;
}
.table thead th a {
    white-space: nowrap;
}
.input-group > .form-control {
    border-top-right-radius: 0;
    border-bottom-right-radius: 0;
}
.input-group > .btn {
    border-radius: 0.5rem;
    margin-left: -1px; 
}
.input-group > .btn:first-of-type {
    border-top-left-radius: 0;
    border-bottom-left-radius: 0;
    margin-left: 0;
}
</style>

<?php
// Include the footer view (Assuming includes/footer.php exists)
include 'includes/footer.php';
?>
