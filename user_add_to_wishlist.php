<?php
// Include the header file, which also handles session, database connection, and user info
include 'includes/user_header.php';

// Set the response header to JSON
header('Content-Type: application/json');

// Check if the request method is POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit();
}

// Check if the user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Please log in to manage your wishlist.']);
    exit();
}

// Get and sanitize the product_id and action
$user_id = intval($_SESSION['user_id']);
$product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;
$action = isset($_POST['action']) ? $_POST['action'] : '';

// Validate the inputs
if ($product_id <= 0 || ($action !== 'add' && $action !== 'remove')) {
    echo json_encode(['success' => false, 'message' => 'Invalid product or action provided.']);
    exit();
}

// Handle adding a product to the wishlist
if ($action === 'add') {
    try {
        // First, check if the product is already in the wishlist to prevent duplicates
        $check_sql = "SELECT COUNT(*) FROM wishlist WHERE user_id = ? AND product_id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("ii", $user_id, $product_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result()->fetch_row()[0];

        if ($check_result > 0) {
            echo json_encode(['success' => false, 'message' => 'This product is already in your wishlist.']);
        } else {
            // If not in wishlist, insert it
            $insert_sql = "INSERT INTO wishlist (user_id, product_id) VALUES (?, ?)";
            $insert_stmt = $conn->prepare($insert_sql);
            $insert_stmt->bind_param("ii", $user_id, $product_id);

            if ($insert_stmt->execute()) {
                echo json_encode(['success' => true, 'action' => 'added', 'message' => 'Product added to your wishlist!']);
            } else {
                throw new Exception("Error adding product to wishlist.");
            }
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to add product to wishlist.']);
    }

} elseif ($action === 'remove') { // Handle removing a product from the wishlist
    try {
        $delete_sql = "DELETE FROM wishlist WHERE user_id = ? AND product_id = ?";
        $delete_stmt = $conn->prepare($delete_sql);
        $delete_stmt->bind_param("ii", $user_id, $product_id);

        if ($delete_stmt->execute()) {
            echo json_encode(['success' => true, 'action' => 'removed', 'message' => 'Product removed from your wishlist.']);
        } else {
            throw new Exception("Error removing product from wishlist.");
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to remove product from wishlist.']);
    }
}

// It's good practice to close the database connection
$conn->close();
exit();
