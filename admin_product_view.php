<?php
session_start();

// Check if the user is logged in and is an admin
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

// Database connection details
$host = 'localhost';
$db = 'E_Shop';
$user = 'root'; 
$pass = '';     

// Attempt MySQLi Connection
$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    // Critical failure
    die("Connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");


$product = null;
$product_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($product_id > 0) {
    // --- Fetch Product Details ---
    // The query includes JOINs for category and brand names.
    $sql = "SELECT p.*, 
            c.name AS category_name, 
            b.name AS brand_name 
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.category_id
            LEFT JOIN brands b ON p.brand_id = b.brand_id
            WHERE p.product_id = ?";
            
    $stmt = $conn->prepare($sql);

    // CRITICAL ERROR CHECK: If prepare fails, it returns false.
    if ($stmt === false) {
        error_log("SQL Prepare Error (Product Details): " . $conn->error);
        $_SESSION['message'] = "Database error: Failed to prepare product query. Check tables.";
        header("Location: admin_products-list.php");
        exit;
    }
            
    // 'i' specifies the variable type is integer
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $product = $result->fetch_assoc();
    }
    $stmt->close();
}

// If product not found or ID is missing, redirect back to the product list
if (!$product) {
    // Ensure message is set only if a product ID was actually passed
    if ($product_id > 0) {
        $_SESSION['message'] = "Product ID {$product_id} not found.";
    }
    // Corrected redirect file name
    header("Location: admin_products-list.php");
    exit;
}

// Fetch the name of the user who last modified the product (assuming a 'users' table)
$last_modifier_name = "N/A (ID: " . htmlspecialchars($product['last_modified_by']) . ")";
if ($product['last_modified_by']) {
    $sql_user = "SELECT username FROM users WHERE user_id = ?";
    $stmt_user = $conn->prepare($sql_user);
    
    if ($stmt_user === false) {
        error_log("SQL Prepare Error (User Lookup): " . $conn->error);
    } else {
        $stmt_user->bind_param("i", $product['last_modified_by']);
        $stmt_user->execute();
        $result_user = $stmt_user->get_result();
        if ($row_user = $result_user->fetch_assoc()) {
            $last_modifier_name = htmlspecialchars($row_user['username']);
        }
        $stmt_user->close();
    }
}
$conn->close();

// --- Utility Functions for Display ---
function format_price($price) {
    return '$' . number_format($price, 2);
}

function get_status_badge($status) {
    $status = strtolower($status);
    $class = 'bg-secondary text-white';
    if ($status === 'active') {
        $class = 'bg-success-subtle text-success';
    } elseif ($status === 'inactive') {
        $class = 'bg-warning-subtle text-warning-emphasis';
    } elseif ($status === 'archived') {
        $class = 'bg-danger-subtle text-danger-emphasis';
    }
    return '<span class="badge rounded-pill ' . $class . '">' . ucwords($status) . '</span>';
}

function get_stock_badge($stock) {
    $class = 'bg-success-subtle text-success';
    if ($stock < 10) {
        $class = 'bg-warning-subtle text-warning-emphasis'; 
    } elseif ($stock == 0) {
        $class = 'bg-danger-subtle text-danger-emphasis';
    }
    return '<span class="badge rounded-pill ' . $class . '">' . htmlspecialchars($stock) . ' units</span>';
}


include 'includes/header.php'; // Assumed to load Bootstrap 5 and Icons
?>

<style>
/* Custom styles to match the modern "Console" look */
.widget-card {
    border-radius: 12px;
}
.img-container {
    height: 300px; /* Fixed height for image area */
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    background-color: #f8f9fa;
    border-radius: 8px;
}
.product-image {
    max-height: 100%;
    width: auto;
    object-fit: contain;
}
.detail-label {
    font-weight: 600;
    color: #6c757d;
    font-size: 0.9rem;
}
.detail-value {
    font-size: 1rem;
    color: #212529;
    word-break: break-word;
}
.console-header {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
}
</style>


  <!-- Main Content -->
  <main id="main" class="console-header">

    <!-- Section - Product View Header -->
    <section class="py-3 py-md-4 py-xl-5 bg-white border-bottom">
      <div class="container">
        <div class="row">
          <div class="col-12 d-flex justify-content-between align-items-center">
            <div>
              <h1 class="h3 fw-bold"><?php echo htmlspecialchars($product['name']); ?></h1>
              <nav aria-label="breadcrumb">
                <ol class="breadcrumb m-0 fs-7">
                  <li class="breadcrumb-item"><a class="link-secondary text-decoration-none" href="admin_dashboard.php">Dashboard</a></li>
                  <!-- Corrected link to the list page -->
                  <li class="breadcrumb-item"><a class="link-secondary text-decoration-none" href="admin_products-list.php">Products List</a></li>
                  <li class="breadcrumb-item active" aria-current="page">Product ID: <?php echo $product_id; ?></li>
                </ol>
              </nav>
            </div>
            
            <!-- Action Buttons -->
            <div class="d-flex gap-2">
                <!-- Corrected link for Edit -->
                <a href="admin_products-list.php?action=edit&id=<?php echo $product_id; ?>" class="btn btn-warning">
                    <i class="bi bi-pencil me-1"></i> Edit Product
                </a>
                <!-- Corrected link for Delete -->
                <a href="admin_products-list.php?action=delete&id=<?php echo $product_id; ?>" onclick="return confirm('WARNING: Are you sure you want to delete this product?');" class="btn btn-danger">
                    <i class="bi bi-trash me-1"></i> Delete
                </a>
            </div>
          </div>
        </div>
      </div>
    </section>
    
    <section class="pb-5 pt-4 bg-light">
      <div class="container">
        <div class="row gy-4">
          
          <!-- Column 1: Image and Key Details -->
          <div class="col-12 col-lg-4">
            <div class="card widget-card border-light shadow-sm bg-white">
              <div class="card-body p-4">
                
                <!-- Product Image -->
                <div class="img-container mb-4">
                    <?php 
                    // Use a relative path from the web root, not file_exists which often fails on file systems.
                    // The path is expected to be 'uploads/...'
                    if ($product['image']): 
                    ?>
                        <img src="<?php echo htmlspecialchars($product['image']); ?>?v=<?php echo time(); ?>" 
                             alt="<?php echo htmlspecialchars($product['name']); ?>" 
                             class="product-image rounded">
                    <?php else: ?>
                        <div class="text-center text-secondary">
                            <i class="bi bi-image" style="font-size: 4rem;"></i>
                            <p class="mt-2">No Image Available</p>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Price and Stock -->
                <div class="d-flex justify-content-between align-items-center mb-3 border-bottom pb-3">
                    <div class="detail-label">Price</div>
                    <div class="detail-value fw-bold fs-4 text-primary"><?php echo format_price($product['price']); ?></div>
                </div>
                
                <div class="d-flex justify-content-between align-items-center mb-3 border-bottom pb-3">
                    <div class="detail-label">Current Stock</div>
                    <div class="detail-value"><?php echo get_stock_badge($product['stock_quantity']); ?></div>
                </div>

                 <div class="d-flex justify-content-between align-items-center mb-0">
                    <div class="detail-label">Status</div>
                    <div class="detail-value"><?php echo get_status_badge($product['status']); ?></div>
                </div>

              </div>
            </div>
          </div>

          <!-- Column 2: Product Information and History -->
          <div class="col-12 col-lg-8">
            
            <!-- General Info Card -->
            <div class="card widget-card border-light shadow-sm bg-white mb-4">
              <div class="card-header p-4 border-light-subtle">
                <h5 class="card-title m-0 fw-semibold">Product Information</h5>
              </div>
              <div class="card-body p-4">
                <div class="row gy-3">
                    <div class="col-12 col-md-6">
                        <div class="detail-label">Product ID</div>
                        <div class="detail-value"><?php echo htmlspecialchars($product['product_id']); ?></div>
                    </div>
                    <!-- The product_slug field was removed based on your last schema -->
                    <div class="col-12 col-md-6">
                        <div class="detail-label">Featured</div>
                        <div class="detail-value">
                            <?php if ($product['is_featured']): ?>
                                <span class="badge bg-primary text-white">Yes</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">No</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="detail-label">Category</div>
                        <div class="detail-value"><?php echo htmlspecialchars($product['category_name'] ?: "ID: {$product['category_id']}"); ?></div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="detail-label">Brand</div>
                        <div class="detail-value"><?php echo htmlspecialchars($product['brand_name'] ?: "ID: {$product['brand_id']}"); ?></div>
                    </div>
                    
                    <!-- Sale Price Detail -->
                    <?php if ($product['sale_price'] && $product['sale_price'] < $product['price']): ?>
                    <div class="col-12 col-md-6">
                        <div class="detail-label text-danger">Sale Price</div>
                        <div class="detail-value text-danger fw-bold fs-5"><?php echo format_price($product['sale_price']); ?></div>
                    </div>
                    <?php endif; ?>
                    
                </div>
              </div>
            </div>

            <!-- Description Card -->
            <div class="card widget-card border-light shadow-sm bg-white mb-4">
              <div class="card-header p-4 border-light-subtle">
                <h5 class="card-title m-0 fw-semibold">Description</h5>
              </div>
              <div class="card-body p-4">
                <p class="text-muted m-0" style="white-space: pre-wrap;"><?php echo htmlspecialchars($product['description']); ?></p>
              </div>
            </div>

            <!-- Audit Trail Card -->
            <div class="card widget-card border-light shadow-sm bg-white">
              <div class="card-header p-4 border-light-subtle">
                <h5 class="card-title m-0 fw-semibold">Audit Trail</h5>
              </div>
              <div class="card-body p-4">
                <div class="row gy-3">
                    <div class="col-12 col-md-6">
                        <div class="detail-label">Created At</div>
                        <div class="detail-value"><?php echo date('Y-m-d H:i:s', strtotime($product['created_at'])); ?></div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="detail-label">Last Updated At</div>
                        <div class="detail-value"><?php echo $product['updated_at'] ? date('Y-m-d H:i:s', strtotime($product['updated_at'])) : 'N/A'; ?></div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="detail-label">Last Modified By</div>
                        <div class="detail-value"><?php echo $last_modifier_name; ?></div>
                    </div>
                </div>
              </div>
            </div>
            
          </div>

        </div>
      </div>
    </section>

  </main>


<?php include 'includes/footer.php'; ?>
