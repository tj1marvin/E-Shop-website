<?php
session_start();

// --- Configuration Constants ---
define('DB_HOST', 'localhost');
define('DB_DB', 'E_Shop');
define('DB_USER', 'root'); 
define('DB_PASS', '');
define('UPLOAD_DIR', 'uploads/');
// Set maximum allowed file size for a single file (e.g., 2MB)
define('MAX_FILE_SIZE', 2 * 1024 * 1024); 
$allowed_extensions = ['jpg', 'jpeg', 'png', 'webp'];

// Check if the user is logged in and is an admin
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

// Ensure an ID is passed to edit
if (!isset($_GET['id']) || empty($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: admin_products-list.php?message=" . urlencode("Error: No product ID provided for editing."));
    exit;
}

// --- Database Connection ---
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_DB);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

// --- Initialization ---
$product_id = (int)$_GET['id'];
$product = null;
$categories = [];
$brands = [];
$error_message = '';
$success_message = '';

// --- Fetch Categories for Dropdowns ---
$result_cat = $conn->query("SELECT category_id, name FROM categories ORDER BY name ASC");
if ($result_cat) {
    while ($row = $result_cat->fetch_assoc()) {
        $categories[] = $row;
    }
    $result_cat->free();
}

// --- Fetch Brands for Dropdowns ---
$result_brand = $conn->query("SELECT brand_id, name FROM brands ORDER BY name ASC");
if ($result_brand) {
    while ($row = $result_brand->fetch_assoc()) {
        $brands[] = $row;
    }
    $result_brand->free();
}

/**
 * Function to fetch current product data, including the new 'other_images' column.
 */
function fetchProductData($conn, $product_id) {
    // NOTE: SELECT * is used, which is fine as MySQL ignores columns in the result set if they are not requested.
    $sql_fetch = "SELECT * FROM products WHERE product_id = ?";
    $stmt_fetch = $conn->prepare($sql_fetch);
    if (!$stmt_fetch) {
        error_log("Prepare failed: " . $conn->error);
        return null;
    }
    $stmt_fetch->bind_param("i", $product_id);
    $stmt_fetch->execute();
    $result = $stmt_fetch->get_result();
    $product_data = $result->fetch_assoc();
    $stmt_fetch->close();
    
    // Decode supplementary images from JSON string to array
    if ($product_data && isset($product_data['other_images'])) {
        $product_data['other_images_array'] = json_decode($product_data['other_images'], true) ?? [];
    } else {
        $product_data['other_images_array'] = [];
    }

    return $product_data;
}

/**
 * Handles the upload of a single file.
 * @return string|false The path to the uploaded file, or false on failure.
 */
function handleSingleFileUpload($file, $allowed_extensions) {
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] === 0) {
        return false; // No file uploaded or upload error occurred
    }

    if ($file['size'] > MAX_FILE_SIZE) {
        // Log error, but rely on form's main $error_message for user feedback
        error_log("File size exceeds limit: " . $file['name']);
        return false;
    }

    $file_tmp_path = $file['tmp_name'];
    $file_name = $file['name'];
    $file_extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    
    if (!in_array($file_extension, $allowed_extensions)) {
        error_log("Invalid file type: " . $file_name);
        return false;
    }

    $upload_dir = UPLOAD_DIR;
    // CRITICAL: Ensure upload directory exists
    if (!is_dir($upload_dir)) {
        if (!mkdir($upload_dir, 0777, true)) {
            error_log("Error creating upload directory: " . $upload_dir);
            return false;
        }
    }
    
    // Generate a cryptographically secure unique name
    $new_file_name = bin2hex(random_bytes(16)) . '.' . $file_extension;
    $new_image_path = $upload_dir . $new_file_name;

    if (move_uploaded_file($file_tmp_path, $new_image_path)) {
        return $new_image_path;
    } else {
        error_log("Error moving uploaded file: " . $file_name);
        return false;
    }
}


// --- Handle POST Request (Update Product) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['product_id'])) {
    
    $product_id = (int)$_POST['product_id'];

    // 1. Fetch original data
    $original_product = fetchProductData($conn, $product_id);
    if (!$original_product) {
        $conn->close();
        header("Location: admin_products-list.php?message=" . urlencode("Error: Product with ID {$product_id} not found during update attempt."));
        exit;
    }

    // 2. Sanitize and validate inputs
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $price = isset($_POST['price']) && $_POST['price'] !== '' ? (float)$_POST['price'] : 0.00;
    $sale_price = isset($_POST['sale_price']) && $_POST['sale_price'] !== '' ? (float)$_POST['sale_price'] : NULL; 
    $stock_quantity = isset($_POST['stock_quantity']) && $_POST['stock_quantity'] !== '' ? (int)$_POST['stock_quantity'] : 0;
    $category_id = isset($_POST['category_id']) && $_POST['category_id'] !== '' ? (int)$_POST['category_id'] : NULL;
    $brand_id = isset($_POST['brand_id']) && $_POST['brand_id'] !== '' ? (int)$_POST['brand_id'] : NULL;
    $valid_statuses = ['active', 'inactive', 'archived'];
    $status = (isset($_POST['status']) && in_array($_POST['status'], $valid_statuses)) ? $_POST['status'] : 'active';
    $is_featured = isset($_POST['is_featured']) ? 1 : 0;
    $last_modified_by = $_SESSION['user_id'] ?? 0;
    
    $current_main_image = $original_product['image'] ?? null;
    $current_other_images_array = $original_product['other_images_array'] ?? [];
    
    // Validation
    if (empty($name)) {
        $error_message = "Product Name is required.";
    } elseif ($price <= 0) {
        $error_message = "Price must be greater than 0.";
    } elseif ($sale_price !== NULL && $sale_price >= $price) {
         $error_message = "Sale Price ($" . number_format($sale_price, 2) . ") must be strictly less than the regular Price ($" . number_format($price, 2) . ").";
    }

    // 3. --- Handle Main Image Upload (Replacement) ---
    $main_image_path = $current_main_image; 
    $old_main_image_to_delete = null;
    $new_main_image_uploaded_successfully = false; 

    // Process main image file if no validation errors yet
    if (empty($error_message) && isset($_FILES['image'])) {
        $uploaded_path = handleSingleFileUpload($_FILES['image'], $allowed_extensions);
        
        if ($uploaded_path) {
            $main_image_path = $uploaded_path;
            $new_main_image_uploaded_successfully = true;
            
            // Mark old image for deletion only if a new one was uploaded
            if ($current_main_image && file_exists($current_main_image)) {
                $old_main_image_to_delete = $current_main_image; 
            }
        } elseif ($_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
             $error_message = "Failed to upload main image. Check file size and type.";
             $main_image_path = $current_main_image; 
        }
    }
    
    // 4. --- Handle Supplementary Images (Retention, Deletion, and New Upload) ---
    $paths_to_keep = [];
    $files_to_delete = [];

    // 4A. Retention/Deletion of existing images
    // Get the list of paths the user explicitly checked to KEEP
    $images_to_keep_post = isset($_POST['existing_other_images_keep']) && is_array($_POST['existing_other_images_keep']) 
        ? $_POST['existing_other_images_keep'] 
        : [];

    // Iterate over all currently stored paths
    foreach ($current_other_images_array as $original_path) {
        if (in_array($original_path, $images_to_keep_post)) {
            // Keep the path if it was checked
            $paths_to_keep[] = $original_path;
        } else {
            // Delete the file if it was unchecked (and the file exists)
            if ($original_path && file_exists($original_path)) {
                $files_to_delete[] = $original_path;
            }
        }
    }
    
    $final_other_images_array = $paths_to_keep; // Start with retained images
    $new_other_images_paths = [];

    // 4B. Process new supplementary uploads (Append)
    if (empty($error_message) && isset($_FILES['other_images'])) {
        $files = $_FILES['other_images'];
        
        for ($i = 0; $i < count($files['name']); $i++) {
            if (!isset($files['tmp_name'][$i])) continue; 
            
            $file_data = [
                'name' => $files['name'][$i],
                'type' => $files['type'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'error' => $files['error'][$i],
                'size' => $files['size'][$i],
            ];
            
            $uploaded_path = handleSingleFileUpload($file_data, $allowed_extensions);
            
            if ($uploaded_path) {
                $new_other_images_paths[] = $uploaded_path;
            } elseif ($file_data['error'] !== UPLOAD_ERR_NO_FILE) {
                 $error_message = "Failed to upload supplementary image '{$file_data['name']}'. Check file size and type.";
                 $new_other_images_paths = [];
                 break; 
            }
        }
    }
    
    // 4C. Combine and Clean up
    if (empty($error_message)) {
        // 1. Delete files marked for deletion
        $deleted_count = 0;
        foreach ($files_to_delete as $path) {
            if (unlink($path)) {
                $deleted_count++;
            }
        }
        
        // 2. Combine retained images and new uploads
        $final_other_images_array = array_merge($final_other_images_array, $new_other_images_paths);
        
        // Update success message if files were deleted
        if ($deleted_count > 0) {
            $success_message = "Product updated successfully. ({$deleted_count} supplementary image(s) removed).";
        }

    } else {
        // If there was an error, clean up new uploads and revert to original list
        foreach ($new_other_images_paths as $path) {
            if (file_exists($path)) {
                unlink($path);
            }
        }
        // If upload failed, revert the displayed array to the original list of paths
        // We do this to show the correct state if the user tries to fix and resubmit
        $final_other_images_array = $current_other_images_array; 
    }

    // Encode the final array back to JSON string
    $final_other_images_json = json_encode($final_other_images_array);
    
    
    // 5. Database Update
    if (empty($error_message)) {
        
        // Build the SQL query dynamically based on whether MAIN image was uploaded
        if ($new_main_image_uploaded_successfully) {
            $sql = "UPDATE products SET 
                    name=?, description=?, price=?, sale_price=?, stock_quantity=?, 
                    category_id=?, brand_id=?, status=?, is_featured=?, 
                    image=?, other_images=?, updated_at=NOW(), last_modified_by=?
                    WHERE product_id=?"; 
        } else {
            // Note: The `image` column is not listed, so its value remains unchanged
            $sql = "UPDATE products SET 
                    name=?, description=?, price=?, sale_price=?, stock_quantity=?, 
                    category_id=?, brand_id=?, status=?, is_featured=?, 
                    other_images=?, updated_at=NOW(), last_modified_by=?
                    WHERE product_id=?"; 
        }

        $stmt = $conn->prepare($sql);
        
        if ($stmt === false) {
            $error_message = "Database error (Prepare failed). Check your table and column names: " . $conn->error;
        } else {
            
            if ($new_main_image_uploaded_successfully) {
                // With image: s, s, d, d, i, i, i, s, i, s, s, i, i (13 types)
                $stmt->bind_param("ssddiiisisssii", 
                    $name, 
                    $description, 
                    $price, 
                    $sale_price, 
                    $stock_quantity, 
                    $category_id, 
                    $brand_id, 
                    $status, 
                    $is_featured, 
                    $main_image_path, // New path
                    $final_other_images_json,
                    $last_modified_by, 
                    $product_id
                );
            } else {
                // Without new main image: s, s, d, d, i, i, i, s, i, s, i, i (12 types)
                $stmt->bind_param("ssddiiisisii", 
                    $name, 
                    $description, 
                    $price, 
                    $sale_price, 
                    $stock_quantity, 
                    $category_id, 
                    $brand_id, 
                    $status, 
                    $is_featured, 
                    $final_other_images_json, // Only binding other_images
                    $last_modified_by, 
                    $product_id
                );
            }
            
            if ($stmt->execute()) {
                // Success: Delete the old main image file if a new one was uploaded
                if ($old_main_image_to_delete && file_exists($old_main_image_to_delete)) {
                    if (!unlink($old_main_image_to_delete)) {
                        error_log("Failed to delete old main image: " . $old_main_image_to_delete);
                    }
                }
                
                // Redirect to prevent form resubmission
                $_SESSION['success_message'] = $success_message ?: "Product ID #{$product_id} updated successfully!";
                $stmt->close();
                $conn->close();
                header("Location: admin_products-list.php");
                exit;
            } else {
                $error_message = "Error executing statement: " . $stmt->error;
                $stmt->close();
                
                // CRITICAL: Clean up newly uploaded files on DB failure
                if ($new_main_image_uploaded_successfully && file_exists($main_image_path)) {
                    unlink($main_image_path);
                }
                foreach ($new_other_images_paths as $path) {
                    if (file_exists($path)) {
                        unlink($path);
                    }
                }
            }
        }
    }
    
    // --- Re-fetch data for displaying form with error messages if update failed ---
    if ($product === null) {
        $product = $original_product;
    } 
    // Overwrite with submitted data to preserve user input in case of an error
    $product['name'] = $name;
    $product['description'] = $description;
    $product['price'] = $price;
    $product['sale_price'] = $sale_price;
    $product['stock_quantity'] = $stock_quantity;
    $product['category_id'] = $category_id;
    $product['brand_id'] = $brand_id;
    $product['status'] = $status;
    $product['is_featured'] = $is_featured;
    $product['image'] = $main_image_path; // Keep path for display
    // Update the array we display on the form based on calculated retention/new uploads
    $product['other_images_array'] = $final_other_images_array; 
}

// --- Fetch data for initial form load (GET request) or error re-display ---
if ($product === null) {
    $product = fetchProductData($conn, $product_id);
}

// Final check before rendering
if (!$product) {
    $conn->close();
    header("Location: admin_products-list.php?message=" . urlencode("Error: Product with ID {$product_id} not found."));
    exit;
}
$conn->close();

// Include the header view
include 'includes/header.php';
?>

<main id="main">
    <!-- Breadcrumb -->
    <section class="py-3 py-md-4 py-xl-5 bg-white border-bottom">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <h1 class="h3 fw-bold">Edit Product: #<?php echo htmlspecialchars($product['product_id']); ?> - <?php echo htmlspecialchars($product['name']); ?></h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb m-0 fs-7">
                            <li class="breadcrumb-item"><a class="link-primary text-decoration-none" href="admin_dashboard.php">Dashboard</a></li>
                            <li class="breadcrumb-item"><a class="link-primary text-decoration-none" href="admin_products-list.php">Products List</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Edit Product</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>
    </section>

    <!-- Product Edit Form Section -->
    <section class="pb-3 pb-md-4 pb-xl-5 bg-light">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="card border-light shadow-sm">
                        <div class="card-body p-4">
                            <h5 class="card-title mb-1">Update Product Details</h5>
                            <p class="text-muted mb-4">Modify the fields below and save your changes.</p>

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

                            <!-- Product Edit Form -->
                            <form action="admin_product_edit.php?id=<?php echo htmlspecialchars($product_id); ?>" method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="product_id" value="<?php echo htmlspecialchars($product_id); ?>">

                                <div class="row g-3">
                                    <!-- BASIC DETAILS SECTION -->
                                    <div class="col-12"><h6 class="border-bottom pb-2 pt-3">Basic Information</h6></div>
                                    
                                    <!-- Product Name -->
                                    <div class="col-12">
                                        <label for="name" class="form-label">Product Name <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="name" name="name" required value="<?php echo htmlspecialchars($product['name'] ?? ''); ?>">
                                    </div>

                                    <!-- Description -->
                                    <div class="col-12">
                                        <label for="description" class="form-label">Description</label>
                                        <textarea class="form-control" id="description" name="description" rows="5"><?php echo htmlspecialchars($product['description'] ?? ''); ?></textarea>
                                    </div>

                                    <!-- Price -->
                                    <div class="col-md-4">
                                        <label for="price" class="form-label">Price <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <span class="input-group-text">$</span>
                                            <input type="number" step="0.01" class="form-control" id="price" name="price" required value="<?php echo htmlspecialchars($product['price'] ?? ''); ?>">
                                        </div>
                                    </div>

                                    <!-- Sale Price -->
                                    <div class="col-md-4">
                                        <label for="sale_price" class="form-label">Sale Price</label>
                                        <div class="input-group">
                                            <span class="input-group-text">$</span>
                                            <input type="number" step="0.01" class="form-control" id="sale_price" name="sale_price" value="<?php echo htmlspecialchars($product['sale_price'] ?? ''); ?>">
                                        </div>
                                         <?php 
                                            // Using strpos() for compatibility
                                            if ($error_message && strpos($error_message, 'Sale Price') !== false): 
                                         ?>
                                             <small class="text-danger form-text"><?php echo htmlspecialchars($error_message); ?></small>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Stock Quantity -->
                                    <div class="col-md-4">
                                        <label for="stock_quantity" class="form-label">Stock Quantity <span class="text-danger">*</span></label>
                                        <input type="number" class="form-control" id="stock_quantity" name="stock_quantity" required value="<?php echo htmlspecialchars($product['stock_quantity'] ?? 0); ?>">
                                    </div>

                                    <!-- Category -->
                                    <div class="col-md-6">
                                        <label for="category_id" class="form-label">Category</label>
                                        <select class="form-select" id="category_id" name="category_id">
                                            <option value="">-- Select Category --</option>
                                            <?php foreach ($categories as $category): ?>
                                                <option value="<?php echo htmlspecialchars($category['category_id']); ?>"
                                                    <?php echo (int)($product['category_id'] ?? 0) === (int)$category['category_id'] ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($category['name']); ?>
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
                                                <option value="<?php echo htmlspecialchars($brand['brand_id']); ?>"
                                                    <?php echo (int)($product['brand_id'] ?? 0) === (int)$brand['brand_id'] ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($brand['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <!-- Status -->
                                    <div class="col-12 col-md-6 col-lg-4">
                                        <label for="status" class="form-label">Status <span class="text-danger">*</span></label>
                                        <select id="status" name="status" class="form-select" required>
                                            <option value="active" <?php echo (($product['status'] ?? 'active') === 'active') ? 'selected' : ''; ?>>Active</option>
                                            <option value="inactive" <?php echo (($product['status'] ?? '') === 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                                            <option value="archived" <?php echo (($product['status'] ?? '') === 'archived') ? 'selected' : ''; ?>>Archived</option>
                                        </select>
                                    </div>

                                    <!-- Featured Checkbox -->
                                    <div class="col-md-6 col-lg-4 d-flex align-items-center">
                                        <div class="form-check mt-3">
                                            <input class="form-check-input" type="checkbox" id="is_featured" name="is_featured" value="1" <?php echo ($product['is_featured'] ?? 0) ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="is_featured">
                                                Featured Product
                                            </label>
                                            <small class="form-text text-muted d-block">Check to display on the homepage.</small>
                                        </div>
                                    </div>
                                    
                                    <!-- IMAGE SECTION -->
                                    <div class="col-12"><h6 class="border-bottom pb-2 pt-4">Product Images</h6></div>
                                    
                                    <!-- Main Image Upload -->
                                    <div class="col-12 col-md-6">
                                        <label for="image" class="form-label">Update **Main** Product Image</label>
                                        <input type="file" class="form-control" id="image" name="image" accept="image/*">
                                        <small class="form-text text-muted">This replaces the current main image if a new file is selected.</small>
                                    </div>
                                    
                                    <!-- Current Main Image Display -->
                                    <div class="col-12 col-md-6">
                                        <label class="form-label">Current Main Image</label>
                                        <?php 
                                            $current_main_image_path = $product['image'] ?? null;
                                            $main_image_exists = $current_main_image_path && file_exists($current_main_image_path);
                                        ?>
                                        <?php if ($main_image_exists): ?>
                                            <div class="d-flex align-items-center gap-3">
                                                <img src="<?php echo htmlspecialchars($current_main_image_path); ?>?v=<?php echo time(); ?>" alt="Current Main Image" class="img-thumbnail rounded" style="max-width: 100px; height: 100px; object-fit: cover;">
                                                <small class="text-muted"><?php echo htmlspecialchars(basename($current_main_image_path)); ?></small>
                                            </div>
                                        <?php else: ?>
                                            <p class="text-warning">No current main image uploaded.</p>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Supplementary Images Upload -->
                                    <div class="col-12">
                                        <label for="other_images" class="form-label">Upload **Supplementary** Images</label>
                                        <input type="file" class="form-control" id="other_images" name="other_images[]" accept="image/*" multiple>
                                        <small class="form-text text-muted">Select multiple files. New images will be **added** to the existing gallery.</small>
                                    </div>
                                    
                                    <!-- Current Supplementary Images Display (Retention/Deletion) -->
                                    <div class="col-12">
                                        <label class="form-label">Existing Supplementary Images <span class="text-muted fw-normal">(Uncheck box to delete image)</span></label>
                                        <div class="d-flex flex-wrap gap-3" id="supplementary-image-grid">
                                            <?php 
                                                $other_images_array = $product['other_images_array'] ?? [];
                                                $found_supplementary = false;
                                                foreach ($other_images_array as $path): 
                                                    // Ensure the path is not empty
                                                    if (empty($path)) continue;
                                                    $found_supplementary = true;
                                                    $image_exists_on_server = file_exists($path);
                                                    // Apply a class to visually mark missing files or files marked for deletion
                                                    $item_classes = $image_exists_on_server ? '' : 'deleted-visual';
                                            ?>
                                                <div class="supplementary-image-item position-relative p-1 border rounded <?php echo $item_classes; ?>" title="Path: <?php echo htmlspecialchars($path); ?>">
                                                    <img src="<?php echo htmlspecialchars($path); ?>?v=<?php echo time(); ?>" 
                                                         alt="Supplementary Image" 
                                                         class="img-thumbnail rounded" 
                                                         style="width: 80px; height: 80px; object-fit: cover;">
                                                         
                                                    <!-- Checkbox for retention. Checked by default means KEEP it. -->
                                                    <input type="checkbox" 
                                                           name="existing_other_images_keep[]" 
                                                           value="<?php echo htmlspecialchars($path); ?>" 
                                                           checked 
                                                           class="form-check-input position-absolute top-0 end-0 m-1"
                                                           title="Keep this image"
                                                           onchange="this.closest('.supplementary-image-item').classList.toggle('deleted-visual', !this.checked);">
                                                    
                                                    <?php if (!$image_exists_on_server): ?>
                                                        <span class="badge bg-danger position-absolute top-50 start-50 translate-middle" style="pointer-events: none;">MISSING</span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                            
                                            <?php if (!$found_supplementary): ?>
                                                <p class="text-muted">No supplementary images currently stored.</p>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <!-- Submit Button -->
                                    <div class="col-12 mt-5">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-save me-2"></i>Update Product
                                        </button>
                                        <a href="admin_products-list.php" class="btn btn-secondary ms-2">
                                            <i class="bi bi-x-circle me-2"></i>Cancel
                                        </a>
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
/* Added bootstrap-like style to the form elements */
.form-control, .form-select {
    border-radius: 0.5rem;
}
.input-group .form-control {
    border-top-left-radius: 0;
    border-bottom-left-radius: 0;
}
.input-group .input-group-text {
    border-radius: 0.5rem 0 0 0.5rem;
    background-color: #e9ecef;
    border-right: none;
}
.form-text {
    font-size: 0.875em;
}
.alert {
    border-radius: 0.5rem;
}
.card {
    border-radius: 1rem;
}
/* Custom styles for image management */
.supplementary-image-item.deleted-visual img {
    opacity: 0.3;
    filter: grayscale(100%);
    transition: all 0.2s ease-in-out;
}
.supplementary-image-item.deleted-visual {
    border-color: #dc3545 !important;
}
.supplementary-image-item input[type="checkbox"] {
    cursor: pointer;
    background-color: white; /* Ensure checkbox is visible on image */
    border-color: #aaa;
}
</style>

<?php
// Include the footer view
include 'includes/footer.php';
?>
