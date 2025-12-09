<?php
// Start the session to manage the shopping cart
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

// Check if the cart is empty
if (empty($_SESSION['cart'])) {
    $_SESSION['message'] = "Your cart is empty. Please add items to your cart before checking out.";
    header("Location: user_checkout.php");
    exit();
}

try {
    // Start a transaction to ensure data integrity
    $pdo->beginTransaction();

    // 1. Calculate the total amount
    $total_amount = 0;
    foreach ($_SESSION['cart'] as $item) {
        $total_amount += $item['quantity'] * $item['price'];
    }

    // 2. Insert a new record into the 'orders' table
    $sql_order = "INSERT INTO orders (user_id, order_date, total_amount) VALUES (?, NOW(), ?)";
    $stmt_order = $pdo->prepare($sql_order);
    $stmt_order->execute([$user_id, $total_amount]);
    $order_id = $pdo->lastInsertId();

    // 3. Insert each item into the 'order_items' table
    $sql_items = "INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)";
    $stmt_items = $pdo->prepare($sql_items);

    foreach ($_SESSION['cart'] as $product_id => $item) {
        $stmt_items->execute([$order_id, $product_id, $item['quantity'], $item['price']]);
    }

    // 4. Commit the transaction if all operations were successful
    $pdo->commit();

    // 5. Clear the shopping cart from the session
    unset($_SESSION['cart']);

    // 6. Set a success message and redirect to the orders history page
    $_SESSION['message'] = "Order #{$order_id} has been placed successfully!";
    header("Location: user_orders.php");
    exit();

} catch (Exception $e) {
    // 7. Rollback the transaction on error
    $pdo->rollBack();

    // 8. Set an error message and redirect back to the checkout page
    $_SESSION['message'] = "There was an error processing your order. Please try again.";
    error_log("Order processing failed: " . $e->getMessage()); // Log the error for debugging
    header("Location: user_checkout.php");
    exit();
}
