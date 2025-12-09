<?php
// Start the session if it hasn't been started yet
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include the database connection file
require_once 'db_connection.php';

// Check if the user is logged in, if not, redirect to the login page
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Check if the request method is POST, ensuring the script is not accessed directly via GET
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: user_cart.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Check if the cart is empty
if (empty($_SESSION['cart'])) {
    $_SESSION['message'] = "Your cart is empty. Please add items to place an order.";
    header("Location: user_cart.php");
    exit();
}

// Begin a database transaction to ensure atomicity
$conn->begin_transaction();

try {
    // 1. Calculate the total amount of the order
    $total_amount = 0;
    foreach ($_SESSION['cart'] as $item) {
        // Use sale_price if available, otherwise use the regular price
        $price = $item['sale_price'] ?? $item['price'];
        $total_amount += $price * $item['quantity'];
    }

    // 2. Insert the new order into the 'orders' table
    $sql_order = "INSERT INTO orders (user_id, order_date, total_amount, status) VALUES (?, NOW(), ?, 'Pending')";
    $stmt_order = $conn->prepare($sql_order);
    $stmt_order->bind_param("id", $user_id, $total_amount);
    $stmt_order->execute();
    $order_id = $conn->insert_id;
    $stmt_order->close();

    // 3. Insert each cart item into the 'order_items' table
    $sql_item = "INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)";
    $stmt_item = $conn->prepare($sql_item);

    foreach ($_SESSION['cart'] as $item) {
        $product_id = $item['product_id'];
        $quantity = $item['quantity'];
        $price = $item['sale_price'] ?? $item['price'];

        $stmt_item->bind_param("iiid", $order_id, $product_id, $quantity, $price);
        $stmt_item->execute();
    }

    // Close the statement
    $stmt_item->close();

    // 4. Commit the transaction if everything was successful
    $conn->commit();

    // 5. Clear the cart and set a success message
    unset($_SESSION['cart']);
    $_SESSION['message'] = "Order #{$order_id} has been placed successfully!";
    header("Location: user_orders.php"); // Redirect to the user's order history page
    exit();

} catch (mysqli_sql_exception $e) {
    // An error occurred, roll back the transaction
    $conn->rollback();
    $_SESSION['message'] = "An error occurred while placing your order. Please try again. " . $e->getMessage();
    header("Location: user_cart.php");
    exit();
} finally {
    // Close the database connection
    $conn->close();
}
?>
