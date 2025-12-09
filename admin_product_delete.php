<?php
/**
 * Admin Product Delete Page
 *
 * This PHP file handles the deletion of a product. It expects a product ID
 * via the URL query string and "deletes" the corresponding product from our
 * simulated data. It then redirects back to the product list page.
 *
 * NOTE: For a real-world application, you would replace the simulated data
 * and redirection with secure database operations and session messages.
 */

// --- SIMULATED DATABASE CONNECTION AND DATA HANDLING ---
// In a real application, you would connect to a database and perform a DELETE query.
$products = [
    1 => [
        'id' => 1,
        'name' => 'Laptop',
        'description' => 'A powerful laptop for professional use.',
        'price' => 1200.00
    ],
    2 => [
        'id' => 2,
        'name' => 'Wireless Mouse',
        'description' => 'Ergonomic wireless mouse with long battery life.',
        'price' => 25.50
    ],
    3 => [
        'id' => 3,
        'name' => 'Mechanical Keyboard',
        'description' => 'A keyboard with satisfying tactile feedback.',
        'price' => 85.99
    ],
    4 => [
        'id' => 4,
        'name' => '4K Monitor',
        'description' => 'Ultra-sharp display for gaming and design.',
        'price' => 350.75
    ],
];

// Check if an ID was passed in the URL
if (isset($_GET['id'])) {
    $productId = (int)$_GET['id'];
    
    // Check if the product exists in our simulated data
    if (isset($products[$productId])) {
        // In a real application, you would run a database query here.
        // Example: DELETE FROM products WHERE id = ?
        
        // We will "delete" the product by unsetting it from our array
        unset($products[$productId]);
        
        // Redirect to the product list page with a success message
        header('Location: admin_products-list.php?status=success&message=Product deleted successfully.');
        exit;
    } else {
        // Product not found, redirect with an error
        header('Location: admin_products-list.php?status=error&message=Product not found.');
        exit;
    }
} else {
    // ID was not provided, redirect with an error
    header('Location: admin_products-list.php?status=error&message=No product ID specified for deletion.');
    exit;
}
