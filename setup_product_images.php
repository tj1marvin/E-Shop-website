<?php
require_once 'db_connection.php';

// SQL to create product_images table
$sql = "CREATE TABLE IF NOT EXISTS product_images (
    id INT PRIMARY KEY AUTO_INCREMENT,
    product_id INT NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    image_type ENUM('main', 'side', 'detail') NOT NULL DEFAULT 'side',
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
)";

if ($conn->query($sql) === TRUE) {
    echo "Product images table created successfully";
} else {
    echo "Error creating table: " . $conn->error;
}

$conn->close();
?>