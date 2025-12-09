<?php
// PHP Setup and Admin Access Check
// ---------------------------------

// Check if a session has already been started before calling session_start()
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Check for 'admin' role. If not admin, redirect.
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: user_dashboard.php");
    exit;
}

// Database Connection
$host = 'localhost';
$db = 'E_Shop';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];
try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// 1. Get Order ID from URL
$order_id = $_GET['order_id'] ?? null;
if (!$order_id || !is_numeric($order_id)) {
    // If no valid ID is provided, redirect back to the orders list
    header("Location: admin_order_management.php");
    exit;
}

$order = null;
$items = [];
$error_message = '';

// --- UI Styling Helper Functions ---
function getStatusClass($status, $type) {
    $status_upper = strtoupper($status);
    switch ($status_upper) {
        case 'PAID':
        case 'DELIVERED':
        case 'COMPLETED':
            return 'bg-success';
        case 'PROCESSING':
            return 'bg-info';
        case 'SHIPPED':
            return 'bg-primary';
        case 'PENDING':
            return $type === 'payment' ? 'bg-warning text-dark' : 'bg-secondary';
        case 'FAILED':
        case 'CANCELLED':
        case 'REFUNDED':
            return 'bg-danger';
        default:
            return 'bg-light text-dark';
    }
}

try {
    // 2. Fetch Main Order Details with User Information
    $sql_order = "SELECT 
                    o.*, 
                    u.username AS customer_username,
                    u.first_name,
                    u.last_name,
                    u.email
                  FROM orders o
                  LEFT JOIN users u ON o.user_id = u.id
                  WHERE o.order_id = ?";

    $stmt_order = $pdo->prepare($sql_order);
    $stmt_order->execute([$order_id]);
    $order = $stmt_order->fetch();

    if (!$order) {
        $error_message = "Order #{$order_id} not found.";
    } else {
        // 3. Fetch Order Items with Product Details
        $sql_items = "SELECT 
                        oi.quantity, 
                        oi.price_at_purchase, 
                        oi.price, 
                        p.name AS product_name,
                        p.product_slug AS sku
                      FROM order_items oi
                      JOIN products p ON oi.product_id = p.product_id
                      WHERE oi.order_id = ?";
        $stmt_items = $pdo->prepare($sql_items);
        $stmt_items->execute([$order_id]);
        $items = $stmt_items->fetchAll();
    }

} catch (PDOException $e) {
    $error_message = "Error fetching order details: " . $e->getMessage(); 
}

include 'includes/header.php'; 
?>

<main id="main">
    <!-- Breadcrumb -->
    <section class="py-3 py-md-4 py-xl-5 bg-white border-bottom">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <h1 class="h3 fw-bold">Order Details #<?php echo htmlspecialchars($order_id); ?></h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb m-0 fs-7">
                            <li class="breadcrumb-item"><a class="link-primary text-decoration-none" href="admin_dashboard.php">Dashboard</a></li>
                            <li class="breadcrumb-item"><a class="link-primary text-decoration-none" href="admin_order_management.php">Orders</a></li>
                            <li class="breadcrumb-item active" aria-current="page">#<?php echo htmlspecialchars($order_id); ?></li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>
    </section>

    <!-- Order Detail Section -->
    <section class="pb-5 pt-3 bg-light">
        <div class="container">
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger" role="alert">
                    <i class="bi bi-x-octagon-fill me-2"></i><?= htmlspecialchars($error_message) ?>
                    <div class="mt-2 small">
                        <a href="admin_order_management.php" class="alert-link text-danger fw-bold">Return to Order List</a>
                    </div>
                </div>
            <?php elseif ($order): ?>
                <div class="row g-4">
                    <!-- Column 1: Status & Customer Info -->
                    <div class="col-lg-4">
                        <div class="card border-0 shadow-sm mb-4">
                            <div class="card-body">
                                <h5 class="card-title text-primary fw-bold">Order Summary</h5>
                                <p class="card-subtitle mb-3 text-muted small">Placed on: <?php echo date('M d, Y H:i', strtotime($order['order_date'])); ?></p>
                                
                                <ul class="list-group list-group-flush small">
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        Total Amount: 
                                        <span class="fw-bold fs-5 text-success">$<?php echo number_format((float)($order['total_amount'] ?? 0), 2); ?></span>
                                    </li>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        Order Status:
                                        <span class="badge rounded-pill <?php echo getStatusClass($order['status'] ?? 'Pending', 'order'); ?> fs-6">
                                            <?php echo htmlspecialchars($order['status'] ?? 'Pending'); ?>
                                        </span>
                                    </li>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        Payment Status:
                                        <span class="badge rounded-pill <?php echo getStatusClass($order['payment_status'] ?? 'Pending', 'payment'); ?> fs-6">
                                            <?php echo htmlspecialchars($order['payment_status'] ?? 'Pending'); ?>
                                        </span>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <div class="card border-0 shadow-sm">
                            <div class="card-body">
                                <h5 class="card-title text-primary fw-bold mb-3">Customer Details</h5>
                                <p class="mb-1">
                                    <i class="bi bi-person-circle me-2"></i> 
                                    <span class="fw-bold">
                                        <?php 
                                        $full_name = trim(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? ''));
                                        echo htmlspecialchars($full_name ?: 'N/A'); 
                                        ?>
                                    </span>
                                </p>
                                <p class="mb-1 text-muted small">
                                    <i class="bi bi-person-badge me-2"></i>
                                    Username: <?php echo htmlspecialchars($order['customer_username'] ?? 'N/A'); ?>
                                </p>
                                <p class="mb-1">
                                    <i class="bi bi-envelope me-2"></i> 
                                    <a href="mailto:<?php echo htmlspecialchars($order['email'] ?? ''); ?>" class="text-decoration-none small">
                                        <?php echo htmlspecialchars($order['email'] ?? 'N/A'); ?>
                                    </a>
                                </p>
                                <hr class="my-3">
                                
                                <h6 class="text-muted small mb-2">Shipping Address</h6>
                                <address class="small mb-0">
                                    <?php if (!empty($order['shipping_address'])): ?>
                                        <?php echo nl2br(htmlspecialchars($order['shipping_address'])); ?>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic">
                                            <i class="bi bi-info-circle me-1"></i> No shipping address on record
                                        </span>
                                    <?php endif; ?>
                                </address>
                            </div>
                        </div>
                    </div>

                    <!-- Column 2: Order Items and Tracking -->
                    <div class="col-lg-8">
                        <div class="card border-0 shadow-sm mb-4">
                            <div class="card-body">
                                <h5 class="card-title text-primary fw-bold">Items Purchased</h5>
                                <?php if (empty($items)): ?>
                                    <p class="text-muted fst-italic">No items found for this order.</p>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-sm align-middle mb-0">
                                            <thead>
                                                <tr>
                                                    <th scope="col">Product</th>
                                                    <th scope="col">SKU</th>
                                                    <th scope="col" class="text-end">Price</th>
                                                    <th scope="col" class="text-center">Qty</th>
                                                    <th scope="col" class="text-end">Subtotal</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php 
                                                $subtotal = 0; 
                                                foreach ($items as $item): 
                                                    // Use price_at_purchase if available, otherwise fall back to price
                                                    $unit_price = $item['price_at_purchase'] ?? $item['price'] ?? 0;
                                                    $line_total = $item['quantity'] * $unit_price;
                                                    $subtotal += $line_total;
                                                ?>
                                                <tr>
                                                    <td class="small"><?php echo htmlspecialchars($item['product_name']); ?></td>
                                                    <td class="text-muted small"><?php echo htmlspecialchars($item['sku'] ?? 'N/A'); ?></td>
                                                    <td class="text-end small">$<?php echo number_format($unit_price, 2); ?></td>
                                                    <td class="text-center small"><?php echo htmlspecialchars($item['quantity']); ?></td>
                                                    <td class="text-end fw-bold small">$<?php echo number_format($line_total, 2); ?></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                            <tfoot>
                                                <tr>
                                                    <td colspan="4" class="text-end fw-bold">Subtotal:</td>
                                                    <td class="text-end fw-bold">$<?php echo number_format($subtotal, 2); ?></td>
                                                </tr>
                                                <tr class="table-light">
                                                    <td colspan="4" class="text-end fw-bold">Order Total:</td>
                                                    <td class="text-end fw-bold text-success">$<?php echo number_format((float)($order['total_amount'] ?? $subtotal), 2); ?></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Tracking Information -->
                        <div class="card border-0 shadow-sm">
                            <div class="card-body">
                                <h5 class="card-title text-primary fw-bold">Shipping & Tracking</h5>
                                <div class="row">
                                    <div class="col-md-6 mb-3 mb-md-0">
                                        <p class="mb-1 small text-muted">Shipping Carrier:</p>
                                        <p class="fs-6 fw-bold"><?php echo htmlspecialchars($order['shipping_carrier'] ?? 'Not Specified'); ?></p>
                                    </div>
                                    <div class="col-md-6">
                                        <p class="mb-1 small text-muted">Tracking Number:</p>
                                        <p class="fs-6 fw-bold">
                                            <?php if (!empty($order['tracking_number'])): ?>
                                                <?php echo htmlspecialchars($order['tracking_number']); ?> 
                                                <i class="bi bi-box-seam ms-1 text-info"></i>
                                            <?php else: ?>
                                                <span class="text-muted fst-italic">Awaiting shipment</span>
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                </div>
                                <p class="text-end small text-muted mt-2 mb-0">
                                    Last updated: <?php echo date('M d, Y H:i', strtotime($order['updated_at'] ?? $order['order_date'])); ?>
                                </p>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="mt-4">
                            <a href="admin_order_management.php" class="btn btn-secondary">
                                <i class="bi bi-arrow-left me-2"></i>Back to Orders
                            </a>
                            <a href="admin_order_edit.php?order_id=<?php echo $order_id; ?>" class="btn btn-primary">
                                <i class="bi bi-pencil-square me-2"></i>Edit Order
                            </a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>
</main>

<?php
include 'includes/footer.php';
?>