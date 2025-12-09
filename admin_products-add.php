<?php
session_start();

// Check if the user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}

// Check if the user has the 'admin' role. If not, redirect them.
if ($_SESSION['user_role'] !== 'admin') {
    header("Location: user_dashboard.php");
    exit;
}

// Database connection 
$host = 'localhost';
$db = 'E_Shop';
$user = 'root'; // Assuming default XAMPP username
$pass = '';     // Assuming default XAMPP password is empty

// --- Initialize Variables ---
$success_message = '';
$error_message = '';
$categories = [];
$brands = [];
$form_data = [
    'name' => '', 
    'description' => '', 
    'price' => '', 
    'sale_price' => '', 
    'stock_quantity' => 0, 
    'category_id' => '', 
    'brand_id' => '', 
    'status' => 'active', 
    'is_featured' => 0
];

// Attempt MySQLi Connection
$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    $error_message = "Database connection failed: " . $conn->connect_error;
    // Critical failure, stop execution
    die("Connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");


// --- Helper Function to Create URL-friendly Slugs ---
function slugify($text) {
    // This function remains but the output variable ($slug) is no longer bound to the SQL.
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    $text = strtolower($text);
    $text = preg_replace('~-+~', '-', $text);
    $text = trim($text, '-');

    if (empty($text)) {
        return 'n-a';
    }
    return $text;
}


// --- Fetch Categories and Brands for Dropdowns ---

// Fetch Categories
$result_cat = $conn->query("SELECT category_id, name FROM categories ORDER BY name ASC");
if ($result_cat) {
    while ($row = $result_cat->fetch_assoc()) {
        $categories[] = $row;
    }
} else {
    $error_message = "Could not fetch categories: " . $conn->error;
}

// Fetch Brands
$result_brand = $conn->query("SELECT brand_id, name FROM brands ORDER BY name ASC");
if ($result_brand) {
    while ($row = $result_brand->fetch_assoc()) {
        $brands[] = $row;
    }
} else {
    // Append error message if one already exists
    $error_message .= (!empty($error_message) ? " | " : "") . "Could not fetch brands: " . $conn->error;
}

// --- Image Upload Helper Function ---
// Handles both single file (for primary image) and multiple files (for additional images)
function handle_upload($file_array, $upload_dir, &$error_message) {
    $allowed_extensions = array('jpg', 'jpeg', 'png', 'webp');
    $uploaded_paths = [];

    // Ensure upload directory exists
    if (!is_dir($upload_dir)) {
        if (!mkdir($upload_dir, 0777, true)) {
            $error_message = "Error creating upload directory. Check permissions.";
            return [];
        }
    }
    
    // Normalize file array structure for iteration (handles single or multiple files)
    $files_to_process = [];
    if (is_array($file_array['name'])) {
        foreach ($file_array['name'] as $index => $name) {
            $files_to_process[] = [
                'name' => $name,
                'tmp_name' => $file_array['tmp_name'][$index],
                'error' => $file_array['error'][$index],
            ];
        }
    } else {
        // Only process if a file was actually provided for a single input
        if ($file_array['error'] !== UPLOAD_ERR_NO_FILE) {
             $files_to_process[] = [
                'name' => $file_array['name'],
                'tmp_name' => $file_array['tmp_name'],
                'error' => $file_array['error'],
            ];
        }
    }

    foreach ($files_to_process as $file) {
        if ($file['error'] == UPLOAD_ERR_OK) {
            $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if (in_array($file_extension, $allowed_extensions)) {
                $new_file_name = uniqid('img_', true) . '.' . $file_extension;
                $image_path = $upload_dir . $new_file_name;

                if (move_uploaded_file($file['tmp_name'], $image_path)) {
                    $uploaded_paths[] = $image_path;
                } else {
                    $error_message = "Error uploading file: Failed to move uploaded file.";
                }
            }
        } elseif ($file['error'] != UPLOAD_ERR_NO_FILE) {
             // Catch other upload errors (e.g., file size too large)
             $error_message = "File upload error: Code " . $file['error'];
        }
    }
    return $uploaded_paths;
}


// --- Handle POST Request (Add New Product ONLY) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // 1. Collect and sanitize inputs
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $price = (float)$_POST['price'];
    
    $sale_price = isset($_POST['sale_price']) && $_POST['sale_price'] !== '' ? (float)$_POST['sale_price'] : NULL;
    
    $stock_quantity = (int)$_POST['stock_quantity'];
    $category_id = (int)$_POST['category_id'];
    $brand_id = (int)$_POST['brand_id'];
    
    $slug = slugify($name); // Still generate slug, even if not stored in the main table
    
    $status = $_POST['status']; // e.g., 'active' or 'inactive'
    $is_featured = isset($_POST['is_featured']) ? 1 : 0;
    
    $last_modified_by = $_SESSION['user_id'] ?? 1; 

    // Store form data back in case of error
    $form_data = array_merge($form_data, $_POST);
    $form_data['is_featured'] = $is_featured;

    // Basic Validation
    if (empty($name) || empty($price) || empty($stock_quantity)) {
        $error_message = "Product Name, Price, and Stock Quantity are required.";
    } 

    // --- 2. Image Upload Handling (Primary and Additional) ---
    $upload_dir = 'uploads/';
    $primary_image_path = NULL;
    $additional_image_paths = [];
    
    // Process Primary Image (Required for products.image column)
    if (isset($_FILES['image'])) {
        $primary_uploads = handle_upload($_FILES['image'], $upload_dir, $error_message);
        $primary_image_path = $primary_uploads[0] ?? NULL;
    }

    // Process up to 4 Additional Images
    if (isset($_FILES['additional_images'])) {
        $additional_image_paths = handle_upload($_FILES['additional_images'], $upload_dir, $error_message);
        // We only want up to 4 additional images
        $additional_image_paths = array_slice($additional_image_paths, 0, 4); 
    }
    
    // 3. Database Insertion (Product)
    if (empty($error_message)) {
        
        // This SQL query has 11 placeholders, matching your table structure
        $sql = "INSERT INTO products 
                (name, description, price, sale_price, stock_quantity, category_id, brand_id, status, is_featured, image, last_modified_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $conn->prepare($sql);
        
        if ($stmt === false) {
            $error_message = "Database error (Prepare failed). Check your table and column names: " . $conn->error;
        } else {
            
            // CORRECT BINDING STRING: ssddiiisiis (11 types for 11 variables)
            // s:name, s:description, d:price, d:sale_price, i:stock_quantity, i:category_id, 
            // i:brand_id, s:status, i:is_featured, s:image, i:last_modified_by
            
            $bind_success = $stmt->bind_param("ssddiiisiis", 
                $name, 
                $description, 
                $price, 
                $sale_price, 
                $stock_quantity, 
                $category_id, 
                $brand_id, 
                $status, // This is correctly 's' (string) now, fixing the '0' issue
                $is_featured, 
                $primary_image_path, 
                $last_modified_by
            ); 

            if ($bind_success && $stmt->execute()) {
                
                // --- 4. Database Insertion (Additional Images - Including Primary) ---
                $product_id = $conn->insert_id;
                
                // Prepare all image paths for insertion into the product_images table
                $all_image_paths = [];
                
                // 1. Primary image: Saved to product_images with is_main = 1
                if ($primary_image_path) {
                     $all_image_paths[] = ['path' => $primary_image_path, 'is_main' => 1];
                }
                
                // 2. Secondary images: Saved to product_images with is_main = 0
                foreach ($additional_image_paths as $path) {
                    $all_image_paths[] = ['path' => $path, 'is_main' => 0];
                }

                if (!empty($all_image_paths)) {
                    
                    $image_sql = "INSERT INTO product_images (product_id, image_path, is_main, sort_order) VALUES (?, ?, ?, ?)";
                    $image_stmt = $conn->prepare($image_sql);

                    if ($image_stmt === false) {
                        $_SESSION['warning_message'] = "Product created, but secondary image table insertion failed: " . $conn->error;
                    } else {
                        $sort_order = 1;
                        foreach ($all_image_paths as $img) {
                            $is_main = $img['is_main'];
                            $path = $img['path'];
                            
                            $image_stmt->bind_param("isii", $product_id, $path, $is_main, $sort_order);
                            if (!$image_stmt->execute()) {
                                $_SESSION['warning_message'] = "Product created, but image $sort_order failed to link: " . $image_stmt->error;
                            }
                            $sort_order++;
                        }
                        $image_stmt->close();
                    }
                }
                
                // Success: Redirect
                $_SESSION['success_message'] = "New product and its images added successfully!";
                $stmt->close();
                // Close connection before redirect
                $conn->close(); 
                header("Location: admin_products-list.php");
                exit;
            } else {
                $error_message = "Error executing statement: " . $stmt->error;
                $stmt->close();
            }
        }
    }
} 
// Handle session messages 
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['warning_message'])) {
    $error_message .= (!empty($error_message) ? " | " : "") . $_SESSION['warning_message'];
    unset($_SESSION['warning_message']);
}

// Close connection if it's still open and we are about to output HTML
if (isset($conn) && $conn->ping()) {
    $conn->close();
}

// Include the header view
include 'includes/header.php';
?>

<main id="main">
    <!-- Breadcrumb -->
    <section class="py-3 py-md-4 py-xl-5 bg-light">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <h1 class="h4">Add New Product</h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb m-0 fs-7">
                            <li class="breadcrumb-item"><a class="link-primary text-decoration-none" href="admin_dashboard.php">Dashboard</a></li>
                            <li class="breadcrumb-item"><a class="link-primary text-decoration-none" href="admin_products-list.php">Products</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Add</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>
    </section>

    <!-- Product Add Form Section -->
    <section class="pb-3 pb-md-4 pb-xl-5 bg-light">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="card border-light shadow-sm">
                        <div class="card-body p-4">
                            <h5 class="card-title mb-1">Add Product Details</h5>
                            <p class="text-muted mb-4">Fill out the form below to create a new product.</p>

                            <!-- Feedback Messages -->
                            <?php if (!empty($success_message)): ?>
                                <div class="alert alert-success" role="alert">
                                    <?= htmlspecialchars($success_message) ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($error_message)): ?>
                                <div class="alert alert-danger" role="alert">
                                    <?= htmlspecialchars($error_message) ?>
                                </div>
                            <?php endif; ?>

                            <!-- Product Add Form -->
                            <form action="admin_products-add.php" method="POST" enctype="multipart/form-data">
                                <div class="row g-3">
                                    <!-- Product Name -->
                                    <div class="col-12">
                                        <label for="name" class="form-label">Product Name <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="name" name="name" required value="<?= htmlspecialchars($form_data['name'] ?? '') ?>">
                                    </div>
                                    
                                    <!-- Description -->
                                    <div class="col-12">
                                        <label for="description" class="form-label">Description</label>
                                        <textarea class="form-control" id="description" name="description" rows="5"><?= htmlspecialchars($form_data['description'] ?? '') ?></textarea>
                                    </div>

                                    <!-- Price -->
                                    <div class="col-md-6">
                                        <label for="price" class="form-label">Price <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <span class="input-group-text">$</span>
                                            <input type="number" step="0.01" class="form-control" id="price" name="price" required value="<?= htmlspecialchars($form_data['price'] ?? '') ?>">
                                        </div>
                                    </div>

                                    <!-- Sale Price -->
                                    <div class="col-md-6">
                                        <label for="sale_price" class="form-label">Sale Price</label>
                                        <div class="input-group">
                                            <span class="input-group-text">$</span>
                                            <input type="number" step="0.01" class="form-control" id="sale_price" name="sale_price" value="<?= htmlspecialchars($form_data['sale_price'] ?? '') ?>">
                                            <small class="form-text w-100">Leave blank if no sale.</small>
                                        </div>
                                    </div>

                                    <!-- Stock Quantity -->
                                    <div class="col-md-6">
                                        <label for="stock_quantity" class="form-label">Stock Quantity <span class="text-danger">*</span></label>
                                        <input type="number" class="form-control" id="stock_quantity" name="stock_quantity" required value="<?= htmlspecialchars($form_data['stock_quantity'] ?? 0) ?>">
                                    </div>

                                    <!-- Category -->
                                    <div class="col-md-6">
                                        <label for="category_id" class="form-label">Category</label>
                                        <select class="form-select" id="category_id" name="category_id">
                                            <option value="">-- Select Category --</option>
                                            <?php foreach ($categories as $category): ?>
                                                <option value="<?= htmlspecialchars($category['category_id']) ?>"
                                                    <?= (int)($form_data['category_id'] ?? 0) === (int)$category['category_id'] ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($category['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    
                                    <!-- Brand -->
                                    <div class="col-md-6">
                                        <label for="brand_id" class="form-label">Brand</label>
                                        <select class="form-select" id="brand_id" name="brand_id">
                                            <option value="">-- Select Brand --</option>
                                            <?php foreach ($brands as $brand): ?>
                                                <option value="<?= htmlspecialchars($brand['brand_id']) ?>"
                                                    <?= (int)($form_data['brand_id'] ?? 0) === (int)$brand['brand_id'] ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($brand['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>


                                    <!-- Status -->
                                    <div class="col-md-6">
                                        <label for="status" class="form-label">Status</label>
                                        <select class="form-select" id="status" name="status">
                                            <?php $current_status = $form_data['status'] ?? 'active'; ?>
                                            <option value="active" <?= $current_status === 'active' ? 'selected' : '' ?>>Active</option>
                                            <option value="inactive" <?= $current_status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                            <option value="archived" <?= $current_status === 'archived' ? 'selected' : '' ?>>Archived</option>
                                        </select>
                                    </div>

                                    <!-- Primary Image Upload -->
                                    <div class="col-md-6">
                                        <label for="image" class="form-label">Primary Product Image</label>
                                        <input type="file" class="form-control" id="image" name="image" accept="image/*">
                                        <small class="form-text text-muted">This will be the main image shown in product listings.</small>
                                    </div>
                                    
                                    <!-- Additional Image Upload (Up to 4 more) -->
                                    <div class="col-12">
                                        <label for="additional_images" class="form-label">Additional Product Images (Up to 4)</label>
                                        <input type="file" class="form-control" id="additional_images" name="additional_images[]" multiple max="4" accept="image/*">
                                        <small class="form-text text-muted">Select up to 4 more images for the product gallery. Total of 5 images.</small>
                                    </div>

                                    <!-- Featured Checkbox -->
                                    <div class="col-md-6 d-flex align-items-center">
                                        <div class="form-check mt-3">
                                            <input class="form-check-input" type="checkbox" id="is_featured" name="is_featured" value="1" <?= ($form_data['is_featured'] ?? 0) ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="is_featured">
                                                Featured Product
                                            </label>
                                            <small class="form-text text-muted d-block">Check to display on the homepage.</small>
                                        </div>
                                    </div>

                                    <!-- Submit Button -->
                                    <div class="col-12 mt-4">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-plus-circle me-2"></i>Add Product
                                        </button>
                                        <a href="admin_products-list.php" class="btn btn-secondary ms-2">Cancel</a>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<style>
.form-control, .form-select {
    border-radius: 0.5rem;
}
.input-group .form-control {
    border-top-left-radius: 0;
    border-bottom-left-radius: 0;
}
.input-group .input-group-text {
    border-radius: 0.5rem 0 0 0.5rem;
}
.form-text {
    font-size: 0.875em;
}
</style>

<?php
// Include the footer view
include 'includes/footer.php';
?>
