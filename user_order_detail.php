<?php
// user_order_detail.php

// Start the session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include the header file, which handles session and database connection ($conn)
require_once 'includes/user_header.php';

// Check if the user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
// Get and validate the order ID from the URL
$order_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$order_data = null;
$order_items = [];
$error_message = '';

if (!isset($conn) || $conn->connect_error) {
    $error_message = "Database connection failed: " . $conn->connect_error;
} elseif (!$order_id) {
    $error_message = "Invalid order ID provided. Please return to your order history.";
} else {
    // --- 1. Fetch Order Details (SECURITY: MUST match both order_id and user_id) ---
    // NOTE: Removed 'shipping_address' and 'payment_method' from the SELECT list 
    // to fix the "Unknown column" error reported by the user.
    $order_sql = "SELECT order_id, order_date, total_amount, status 
                  FROM orders 
                  WHERE order_id = ? AND user_id = ?";
    
    if ($stmt = $conn->prepare($order_sql)) {
        $stmt->bind_param("ii", $order_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $order_data = $result->fetch_assoc();
        $stmt->close();

        if (!$order_data) {
            $error_message = "Order not found or you do not have permission to view this order.";
        }
    } else {
        $error_message = "Database error fetching order details: " . $conn->error;
    }

    // --- 2. Fetch Order Items if order details were successful ---
    // Assumes 'order_items' table has: order_id, product_id, quantity, price_at_purchase
    // Joins with 'products' to get name and image.
    if ($order_data) {
        $items_sql = "SELECT oi.quantity, oi.price_at_purchase, p.product_id, p.name, p.image 
                      FROM order_items oi
                      JOIN products p ON oi.product_id = p.product_id
                      WHERE oi.order_id = ?";
        
        if ($stmt = $conn->prepare($items_sql)) {
            $stmt->bind_param("i", $order_id);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $order_items[] = $row;
            }
            $stmt->close();
        } else {
            $error_message = "Database error fetching order items: " . $conn->error;
        }
    }
}
?>

<div class="container py-5">
    <div class="row">
        <div class="col-12">
            <h2 class="mb-4 fw-bold">Order Details</h2>

            <!-- Error/Not Found Message -->
            <?php if ($error_message): ?>
                <div class="alert alert-danger rounded-3 p-4 text-center">
                    <i class="bi bi-x-octagon-fill fs-3 mb-2"></i>
                    <p class="mb-0"><?php echo $error_message; ?></p>
                    <a href="user_profile.php#orders" class="btn btn-danger mt-3 rounded-pill">Back to Order History</a>
                </div>
            <?php endif; ?>

            <?php if ($order_data): ?>
                <!-- Order Summary and Status -->
                <div class="card p-4 rounded-3 shadow-sm mb-4 bg-light">
                    <div class="d-flex justify-content-between align-items-start flex-column flex-md-row">
                        <div>
                            <h4 class="fw-bold text-primary">Order #<?php echo htmlspecialchars($order_data['order_id']); ?></h4>
                            <p class="text-muted mb-1">Placed on: <?php echo date('F d, Y \a\t h:i A', strtotime($order_data['order_date'])); ?></p>
                            <h5 class="fw-bold text-success mt-2">Total Paid: $<?php echo number_format(htmlspecialchars($order_data['total_amount']), 2); ?></h5>
                        </div>
                        
                        <?php
                            // Dynamic badge class based on status (Compatible with PHP < 8.0)
                            $status_class = 'bg-secondary';
                            $status_text = htmlspecialchars(ucfirst($order_data['status']));
                            switch (strtolower($order_data['status'])) {
                                case 'delivered':
                                    $status_class = 'bg-success';
                                    break;
                                case 'shipped':
                                    $status_class = 'bg-primary';
                                    break;
                                case 'processing':
                                    $status_class = 'bg-warning text-dark';
                                    break;
                                case 'cancelled':
                                    $status_class = 'bg-danger';
                                    break;
                            }
                        ?>
                        <span class="badge <?php echo $status_class; ?> fs-5 rounded-pill px-4 py-2 mt-3 mt-md-0">
                            <?php echo $status_text; ?>
                        </span>
                    </div>
                </div>

                <div class="row g-4">
                    <!-- Shipping and Payment Details -->
                    <div class="col-md-5">
                        <div class="card h-100 p-4 rounded-3 shadow-sm">
                            <h5 class="mb-3 text-dark"><i class="bi bi-truck-flatbed me-2"></i>Shipping & Payment</h5>
                            <hr>
                            
                            <h6 class="fw-bold mb-1">Shipping Address:</h6>
                            <p class="card-text mb-3">
                                <?php 
                                    // Use null coalescing to provide placeholder text if the database column is still missing
                                    echo nl2br(htmlspecialchars($order_data['shipping_address'] ?? 
                                    "Address data is unavailable. See database fix below.")); 
                                ?>
                            </p>

                            <h6 class="fw-bold mb-1">Payment Method:</h6>
                            <p class="card-text mb-0">
                                <?php 
                                    // Use null coalescing to provide placeholder text if the database column is still missing
                                    echo htmlspecialchars($order_data['payment_method'] ?? 
                                    "Payment data is unavailable. See database fix below."); 
                                ?>
                            </p>
                        </div>
                    </div>

                    <!-- Order Items List -->
                    <div class="col-md-7">
                        <div class="card h-100 p-4 rounded-3 shadow-sm">
                            <h5 class="mb-3 text-dark"><i class="bi bi-list-check me-2"></i>Items Ordered (<?php echo count($order_items); ?>)</h5>
                            <hr>
                            <ul class="list-group list-group-flush">
                                <?php $subtotal = 0; ?>
                                <?php foreach ($order_items as $item): 
                                    $item_total = $item['quantity'] * $item['price_at_purchase'];
                                    $subtotal += $item_total;
                                ?>
                                    <li class="list-group-item d-flex align-items-center p-3 border-bottom-0">
                                        <img src="<?php echo htmlspecialchars($item['image']); ?>" 
                                             alt="<?php echo htmlspecialchars($item['name']); ?>" 
                                             style="width: 50px; height: 50px; object-fit: cover;" 
                                             class="rounded me-3 border"
                                        >
                                        <div class="flex-grow-1">
                                            <a href="user_product_detail.php?id=<?php echo htmlspecialchars($item['product_id']); ?>" class="text-dark text-decoration-none fw-bold">
                                                <?php echo htmlspecialchars($item['name']); ?>
                                            </a>
                                            <p class="mb-0 text-muted small">
                                                Unit Price: $<?php echo number_format(htmlspecialchars($item['price_at_purchase']), 2); ?> &times; <?php echo htmlspecialchars($item['quantity']); ?>
                                            </p>
                                        </div>
                                        <span class="fw-bold text-end">$<?php echo number_format($item_total, 2); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>

                            <!-- Subtotal/Total Recap -->
                            <div class="border-top pt-3 mt-3">
                                <div class="d-flex justify-content-between fw-bold text-dark">
                                    <span>Order Subtotal:</span>
                                    <span>$<?php echo number_format($subtotal, 2); ?></span>
                                </div>
                                <div class="d-flex justify-content-between fw-bold text-primary fs-5 mt-2">
                                    <span>Grand Total:</span>
                                    <span>$<?php echo number_format(htmlspecialchars($order_data['total_amount']), 2); ?></span>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>

                <div class="mt-5 text-center">
                    <a href="user_profile.php#orders" class="btn btn-outline-secondary rounded-pill px-4">
                        <i class="bi bi-arrow-left me-2"></i>Back to Orders
                    </a>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<?php
// Include the footer file
require_once 'includes/user_footer.php';
// Close the database connection at the very end of the script
if (isset($conn)) {
    $conn->close();
}
?>
