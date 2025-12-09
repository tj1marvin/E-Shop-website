<?php
// Start the session and include necessary files
session_start();
require_once 'db_connection.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

$product_id = isset($_GET['product_id']) ? intval($_GET['product_id']) : 0;
$success_message = '';
$error_message = '';

// Fetch product details
$product = null;
if ($product_id > 0) {
    $stmt = $conn->prepare("SELECT * FROM products WHERE product_id = ?");
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $product = $result->fetch_assoc();
    $stmt->close();
}

// Handle image upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_images'])) {
    $image_type = $_POST['image_type'] ?? 'side';
    $sort_order = $_POST['sort_order'] ?? 0;
    
    // Handle multiple file uploads
    $uploaded_files = $_FILES['product_images'];
    $upload_dir = 'uploads/products/';
    
    // Create upload directory if it doesn't exist
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    // Process each uploaded file
    for ($i = 0; $i < count($uploaded_files['name']); $i++) {
        if ($uploaded_files['error'][$i] === UPLOAD_ERR_OK) {
            $tmp_name = $uploaded_files['tmp_name'][$i];
            $name = basename($uploaded_files['name'][$i]);
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            
            // Validate file type
            $allowed_types = ['jpg', 'jpeg', 'png', 'gif'];
            if (!in_array($extension, $allowed_types)) {
                $error_message = "Invalid file type. Only JPG, JPEG, PNG, and GIF are allowed.";
                continue;
            }
            
            // Generate unique filename
            $new_filename = uniqid('product_' . $product_id . '_') . '.' . $extension;
            $file_path = $upload_dir . $new_filename;
            
            if (move_uploaded_file($tmp_name, $file_path)) {
                // Save image information to database
                $stmt = $conn->prepare("
                    INSERT INTO product_images (product_id, image_path, image_type, sort_order) 
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->bind_param("issi", $product_id, $file_path, $image_type, $sort_order);
                
                if ($stmt->execute()) {
                    $success_message = "Images uploaded successfully!";
                } else {
                    $error_message = "Error saving image information to database.";
                }
                $stmt->close();
            } else {
                $error_message = "Error uploading files.";
            }
        }
    }
}

// Handle image deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_image'])) {
    $image_id = intval($_POST['image_id']);
    
    // First get the image path
    $stmt = $conn->prepare("SELECT image_path FROM product_images WHERE id = ? AND product_id = ?");
    $stmt->bind_param("ii", $image_id, $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $image = $result->fetch_assoc();
    $stmt->close();
    
    if ($image) {
        // Delete the file if it exists
        if (file_exists($image['image_path'])) {
            unlink($image['image_path']);
        }
        
        // Delete from database
        $stmt = $conn->prepare("DELETE FROM product_images WHERE id = ? AND product_id = ?");
        $stmt->bind_param("ii", $image_id, $product_id);
        
        if ($stmt->execute()) {
            $success_message = "Image deleted successfully!";
        } else {
            $error_message = "Error deleting image.";
        }
        $stmt->close();
    }
}

// Fetch existing images
$images = [];
if ($product_id > 0) {
    $stmt = $conn->prepare("
        SELECT * FROM product_images 
        WHERE product_id = ? 
        ORDER BY image_type = 'main' DESC, sort_order ASC
    ");
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $images[] = $row;
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Product Images - Admin Dashboard</title>
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <style>
        .image-preview {
            width: 150px;
            height: 150px;
            object-fit: cover;
            margin: 5px;
        }
        .image-container {
            position: relative;
            display: inline-block;
        }
        .delete-button {
            position: absolute;
            top: 5px;
            right: 5px;
            background-color: rgba(255, 0, 0, 0.7);
            border: none;
            color: white;
            padding: 5px 10px;
            border-radius: 3px;
        }
    </style>
</head>
<body>

<div class="container my-5">
    <?php if ($product): ?>
        <h1>Manage Images for <?php echo htmlspecialchars($product['name']); ?></h1>
        
        <?php if ($success_message): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success_message); ?></div>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error_message); ?></div>
        <?php endif; ?>
        
        <!-- Upload Form -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0">Upload New Images</h5>
            </div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label for="product_images" class="form-label">Select Images</label>
                        <input type="file" class="form-control" id="product_images" 
                               name="product_images[]" multiple accept="image/*" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="image_type" class="form-label">Image Type</label>
                        <select class="form-select" id="image_type" name="image_type">
                            <option value="main">Main Image</option>
                            <option value="side" selected>Side View</option>
                            <option value="detail">Detail View</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label for="sort_order" class="form-label">Sort Order</label>
                        <input type="number" class="form-control" id="sort_order" 
                               name="sort_order" value="0" min="0">
                    </div>
                    
                    <button type="submit" name="upload_images" class="btn btn-primary">
                        Upload Images
                    </button>
                </form>
            </div>
        </div>
        
        <!-- Existing Images -->
        <div class="card">
            <div class="card-header">
                <h5 class="card-title mb-0">Current Images</h5>
            </div>
            <div class="card-body">
                <?php if (empty($images)): ?>
                    <p class="text-muted">No images uploaded yet.</p>
                <?php else: ?>
                    <div class="row">
                        <?php foreach ($images as $image): ?>
                            <div class="col-md-3 mb-3">
                                <div class="image-container">
                                    <img src="<?php echo htmlspecialchars($image['image_path']); ?>" 
                                         alt="Product Image" class="image-preview">
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="image_id" 
                                               value="<?php echo $image['id']; ?>">
                                        <button type="submit" name="delete_image" 
                                                class="delete-button" 
                                                onclick="return confirm('Are you sure you want to delete this image?')">
                                            ×
                                        </button>
                                    </form>
                                    <div class="mt-2">
                                        <small class="text-muted">
                                            Type: <?php echo ucfirst($image['image_type']); ?><br>
                                            Order: <?php echo $image['sort_order']; ?>
                                        </small>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="mt-3">
            <a href="admin_product_edit.php?id=<?php echo $product_id; ?>" 
               class="btn btn-secondary">Back to Edit Product</a>
        </div>
        
    <?php else: ?>
        <div class="alert alert-danger">Product not found.</div>
        <a href="admin_products-list.php" class="btn btn-secondary">Back to Products List</a>
    <?php endif; ?>
</div>

<script src="assets/js/bootstrap.bundle.min.js"></script>
</body>
</html>