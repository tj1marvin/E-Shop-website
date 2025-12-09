<?php
// Start the session if it hasn't been started yet
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include the database connection file
require_once 'db_connection.php';

// Check if the user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$message = $_SESSION['success_message'] ?? '';
unset($_SESSION['success_message']); // Clear the message after displaying it

// Include the user header file
require_once 'includes/user_header.php';
?>

<div class="container py-5">
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2 class="mb-0">My Orders</h2>
            </div>

            <!-- Display messages if they exist -->
            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show rounded" role="alert">
                    <strong>Success!</strong> <?= htmlspecialchars($message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php
            // Fetch all orders for the logged-in user, including the tracking_number
            $sql_orders = "SELECT order_id, order_date, total_amount, status, tracking_number FROM orders WHERE user_id = ? ORDER BY order_date DESC";
            $stmt_orders = $conn->prepare($sql_orders);
            $stmt_orders->bind_param("i", $user_id);
            $stmt_orders->execute();
            $result_orders = $stmt_orders->get_result();

            if ($result_orders->num_rows > 0) {
                while ($order = $result_orders->fetch_assoc()) {
                    $tracking_number = htmlspecialchars($order['tracking_number']);
                    $has_tracking = !empty($order['tracking_number']);
                    // Define a hypothetical tracking URL (you should replace this with a real courier link)
                    $tracking_url = "https://example-courier.com/track?id=" . urlencode($order['tracking_number']);
                    ?>
                    <div class="card p-4 mb-4 rounded-3 shadow-sm">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <h6 class="mb-0">Order #<?= htmlspecialchars($order['order_id']) ?></h6>
                                <small class="text-muted">Order Placed: <?= htmlspecialchars(date('M j, Y', strtotime($order['order_date']))) ?></small>
                                
                                <!-- NEW: Display Tracking Number if available -->
                                <?php if ($has_tracking): ?>
                                    <p class="mb-0 mt-1 small text-info">Tracking #: <strong><?= $tracking_number ?></strong></p>
                                <?php endif; ?>
                            </div>
                            <div>
                                <!-- NEW: Dynamic Track Order Button -->
                                <?php if ($has_tracking): ?>
                                    <a href="<?= $tracking_url ?>" target="_blank" class="btn btn-warning rounded-pill px-4" title="Track your package on the courier website">
                                        Track Order
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted small">Tracking info pending</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php
                        // Fetch items for the current order, including the product image
                        $sql_items = "SELECT oi.*, p.name, p.image FROM order_items oi JOIN products p ON oi.product_id = p.product_id WHERE oi.order_id = ?";
                        $stmt_items = $conn->prepare($sql_items);
                        if ($stmt_items === false) {
                            // Display SQL error gracefully
                            echo '<div class="alert alert-danger">Error fetching order items.</div>';
                            continue;
                        }
                        $stmt_items->bind_param("i", $order['order_id']);
                        $stmt_items->execute();
                        $result_items = $stmt_items->get_result();

                        while ($item = $result_items->fetch_assoc()) {
                            ?>
                            <div class="d-flex align-items-center border-top py-3">
                                <img src="<?= htmlspecialchars($item['image']) ?>" class="img-fluid rounded-3 me-4" alt="<?= htmlspecialchars($item['name']) ?>" style="width: 80px; height: 80px; object-fit: cover;">
                                <div class="flex-grow-1">
                                    <h6 class="mb-0"><?= htmlspecialchars($item['name']) ?></h6>
                                    <small class="text-muted d-block">By Brand Name</small>
                                    <div class="d-flex align-items-center mt-1">
                                        <small class="text-muted me-3">Size: S</small>
                                        <small class="text-muted me-3">Qty: <?= htmlspecialchars($item['quantity']) ?></small>
                                        <h6 class="mb-0">$<?= htmlspecialchars(number_format($item['price'], 2)) ?></h6>
                                    </div>
                                </div>
                                <div class="text-end ms-auto">
                                    <h6 class="mb-1">Status</h6>
                                    <p class="mb-0 text-warning"><?= htmlspecialchars($order['status']) ?></p>
                                    <h6 class="mb-1 mt-2">Delivery Expected</h6>
                                    <p class="mb-0 text-success"><?= htmlspecialchars(date('j F Y', strtotime('+7 days', strtotime($order['order_date'])))) ?></p>
                                </div>
                            </div>
                            <?php
                        }
                        $stmt_items->close();
                        ?>
                        <div class="d-flex justify-content-between align-items-center border-top pt-3 mt-3">
                            <a href="#" class="text-danger text-decoration-none">Cancel Order</a>
                            <p class="fw-bold mb-0">Order Total: $ <?= htmlspecialchars(number_format($order['total_amount'], 2)) ?></p>
                        </div>
                    </div>
                    <?php
                }
            } else {
                // Display a message if no orders are found
                ?>
                <div class="alert alert-warning rounded" role="alert">
                    You have not placed any orders yet.
                </div>
                <?php
            }
            $stmt_orders->close();
            // $conn->close(); // Closing connection moved to end if needed, but often done automatically or in a separate teardown file
            ?>
        </div>
    </div>
</div>

<?php
// Include the user footer file
require_once 'includes/user_footer.php';
?>
