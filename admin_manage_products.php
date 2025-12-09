<?php
session_start();

// Check if the user is logged in and is an admin
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

// Assumes you have a database connection file named 'db_config.php'
include 'db_connection.php';

// Initialize variables for the form
$product_id = null;
$name = '';
$description = '';
$price = '';
$stock_quantity = '';
$category_id = '';
$brand_id = '';
$product_slug = '';
$status = 'active';
$image = '';
$message = '';

// --- Handle DELETE Request ---
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $product_id_to_delete = mysqli_real_escape_string($conn, $_GET['id']);
    
    // First, get the image path to delete the file
    $sql_get_image = "SELECT image FROM products WHERE product_id = '$product_id_to_delete'";
    $result_img = mysqli_query($conn, $sql_get_image);
    if ($result_img && $row_img = mysqli_fetch_assoc($result_img)) {
        $image_to_delete = $row_img['image'];
    }
    
    $sql_delete = "DELETE FROM products WHERE product_id = '$product_id_to_delete'";
    if (mysqli_query($conn, $sql_delete)) {
        // Delete the image file from the server if it exists
        if (!empty($image_to_delete) && file_exists($image_to_delete)) {
            unlink($image_to_delete);
        }
        $message = "Product deleted successfully.";
    } else {
        $message = "Error deleting product: " . mysqli_error($conn);
    }
    header("Location: admin_manage_products.php?message=" . urlencode($message));
    exit;
}

// --- Handle EDIT Request (pre-populate form) ---
if (isset($_GET['action']) && $_GET['action'] == 'edit' && isset($_GET['id'])) {
    $product_id_to_edit = mysqli_real_escape_string($conn, $_GET['id']);
    $sql_fetch = "SELECT * FROM products WHERE product_id = '$product_id_to_edit'";
    $result = mysqli_query($conn, $sql_fetch);
    if ($row = mysqli_fetch_assoc($result)) {
        $product_id = $row['product_id'];
        $name = $row['name'];
        $description = $row['description'];
        $price = $row['price'];
        $stock_quantity = $row['stock_quantity'];
        $category_id = $row['category_id'];
        $brand_id = $row['brand_id'];
        $product_slug = $row['product_slug'];
        $status = $row['status'];
        $image = $row['image'];
    } else {
        $message = "Product not found.";
    }
}

// --- Handle POST Request (Add or Update) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $description = mysqli_real_escape_string($conn, $_POST['description']);
    $price = mysqli_real_escape_string($conn, $_POST['price']);
    $stock_quantity = mysqli_real_escape_string($conn, $_POST['stock_quantity']);
    $category_id = mysqli_real_escape_string($conn, $_POST['category_id']);
    $brand_id = mysqli_real_escape_string($conn, $_POST['brand_id']);
    $product_slug = mysqli_real_escape_string($conn, $_POST['product_slug']);
    $status = mysqli_real_escape_string($conn, $_POST['status']);
    $last_modified_by = $_SESSION['user_id'];
    
    // --- Image Upload Handling ---
    $image_path = null;
    if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] == UPLOAD_ERR_OK) {
        $file_tmp_path = $_FILES['product_image']['tmp_name'];
        $file_name = $_FILES['product_image']['name'];
        $file_extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        
        $allowed_extensions = array('jpg', 'jpeg', 'png');
        $upload_dir = 'uploads/';

        // Check and create the uploads directory if it doesn't exist
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        if (in_array($file_extension, $allowed_extensions)) {
            // Create a unique file name to prevent conflicts
            $new_file_name = uniqid('img_', true) . '.' . $file_extension;
            $image_path = $upload_dir . $new_file_name;

            if (!move_uploaded_file($file_tmp_path, $image_path)) {
                $message = "Error uploading file. Please check directory permissions.";
                $image_path = null;
            }
        } else {
            $message = "Invalid file type. Only JPG and PNG are allowed.";
        }
    }
    
    if (isset($_POST['product_id']) && !empty($_POST['product_id'])) {
        // Update existing product
        $product_id = mysqli_real_escape_string($conn, $_POST['product_id']);
        
        $sql = "UPDATE products SET
                name = '$name',
                description = '$description',
                price = '$price',
                stock_quantity = '$stock_quantity',
                category_id = '$category_id',
                brand_id = '$brand_id',
                product_slug = '$product_slug',
                status = '$status',
                updated_at = NOW(),
                last_modified_by = '$last_modified_by'";
        
        // Add image path to the update query only if a new file was uploaded
        if ($image_path) {
            $sql .= ", image = '$image_path'";
        }
        $sql .= " WHERE product_id = '$product_id'";
        
        if (mysqli_query($conn, $sql)) {
            $message = "Product updated successfully!";
        } else {
            $message = "Error updating product: " . mysqli_error($conn);
        }
    } else {
        // Add new product
        $sql = "INSERT INTO products (name, description, price, stock_quantity, category_id, brand_id, product_slug, status, image, created_at, last_modified_by)
                VALUES ('$name', '$description', '$price', '$stock_quantity', '$category_id', '$brand_id', '$product_slug', '$status', '$image_path', NOW(), '$last_modified_by')";
        if (mysqli_query($conn, $sql)) {
            $message = "New product added successfully!";
        } else {
            $message = "Error adding new product: " . mysqli_error($conn);
        }
    }
}

// --- Fetch all products to display in the table ---
$sql_fetch_all = "SELECT * FROM products ORDER BY created_at DESC";
$all_products = mysqli_query($conn, $sql_fetch_all);

include 'includes/header.php';
?>


  <!-- Main -->
  <main id="main">

    <!-- Section - Bootstrap Brain Component -->
    <section class="py-3 py-md-4 py-xl-5 bg-light">
      <div class="container">
        <div class="row">
          <div class="col-12">
            <h1 class="h4">Manage Products</h1>
            <nav aria-label="breadcrumb">
              <ol class="breadcrumb m-0 fs-7">
                <li class="breadcrumb-item"><a class="link-primary text-decoration-none" href="admin_dashboard.php">Home</a></li>
                <li class="breadcrumb-item active" aria-current="page">Manage Products</li>
              </ol>
            </nav>
          </div>
        </div>
      </div>
    </section>
    
    <section class="pb-3 pb-md-4 pb-xl-5 bg-light">
      <div class="container">
        <div class="row gy-3 gy-md-4">
          <div class="col-12">
             <!-- Notification Message -->
            <?php if (!empty($message)): ?>
              <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
              </div>
            <?php endif; ?>
            <div class="card widget-card border-light shadow-sm bg-white">
              <div class="card-header p-4 border-light-subtle">
                <h5 class="card-title widget-card-title m-0"><?php echo $product_id ? 'Edit Product' : 'Add New Product'; ?></h5>
              </div>
              <div class="card-body p-4">
                <!-- Product Management Form -->
                <form method="POST" action="admin_manage_products.php" enctype="multipart/form-data">
                    <input type="hidden" name="product_id" value="<?php echo htmlspecialchars($product_id); ?>">

                    <div class="row gy-3">
                        <div class="col-12 col-md-6 col-lg-4">
                            <label for="name" class="form-label">Name</label>
                            <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($name); ?>" required class="form-control">
                        </div>
                        <div class="col-12 col-md-6 col-lg-4">
                            <label for="price" class="form-label">Price</label>
                            <input type="number" id="price" name="price" value="<?php echo htmlspecialchars($price); ?>" step="0.01" required class="form-control">
                        </div>
                        <div class="col-12 col-md-6 col-lg-4">
                            <label for="stock_quantity" class="form-label">Stock Quantity</label>
                            <input type="number" id="stock_quantity" name="stock_quantity" value="<?php echo htmlspecialchars($stock_quantity); ?>" required class="form-control">
                        </div>
                        <div class="col-12 col-md-6 col-lg-4">
                            <label for="category_id" class="form-label">Category ID</label>
                            <input type="number" id="category_id" name="category_id" value="<?php echo htmlspecialchars($category_id); ?>" class="form-control">
                        </div>
                        <div class="col-12 col-md-6 col-lg-4">
                            <label for="brand_id" class="form-label">Brand ID</label>
                            <input type="number" id="brand_id" name="brand_id" value="<?php echo htmlspecialchars($brand_id); ?>" class="form-control">
                        </div>
                        <div class="col-12 col-md-6 col-lg-4">
                            <label for="product_slug" class="form-label">Product Slug</label>
                            <input type="text" id="product_slug" name="product_slug" value="<?php echo htmlspecialchars($product_slug); ?>" required class="form-control">
                        </div>
                        <div class="col-12 col-md-6 col-lg-4">
                            <label for="status" class="form-label">Status</label>
                            <select id="status" name="status" class="form-select">
                                <option value="active" <?php echo ($status == 'active') ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo ($status == 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                                <option value="archived" <?php echo ($status == 'archived') ? 'selected' : ''; ?>>Archived</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-6 col-lg-4">
                            <label for="product_image" class="form-label">Product Image (JPG or PNG)</label>
                            <input type="file" id="product_image" name="product_image" accept=".jpg, .jpeg, .png" class="form-control">
                        </div>
                        <div class="col-12">
                            <label for="description" class="form-label">Description</label>
                            <textarea id="description" name="description" rows="3" required class="form-control"><?php echo htmlspecialchars($description); ?></textarea>
                        </div>
                    </div>
                    
                    <!-- Submit Button -->
                    <div class="d-flex justify-content-end mt-4">
                        <button type="submit" class="btn btn-primary">
                            <?php echo $product_id ? 'Update Product' : 'Add Product'; ?>
                        </button>
                    </div>
                </form>
              </div>
            </div>
            
            <div class="card widget-card border-light shadow-sm bg-white mt-4">
              <div class="card-header p-4 border-light-subtle">
                <h5 class="card-title widget-card-title m-0">Existing Products</h5>
              </div>
              <div class="card-body p-4">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <th scope="col">Image</th>
                                <th scope="col">Name</th>
                                <th scope="col">Price</th>
                                <th scope="col">Stock</th>
                                <th scope="col">Status</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($all_products) > 0): ?>
                                <?php while($row = mysqli_fetch_assoc($all_products)): ?>
                                    <tr>
                                        <td>
                                            <?php if ($row['image']): ?>
                                                <img src="<?php echo htmlspecialchars($row['image']); ?>" alt="<?php echo htmlspecialchars($row['name']); ?>" class="img-fluid rounded" style="max-width: 64px; height: 64px; object-fit: cover;">
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['name']); ?></td>
                                        <td>$<?php echo htmlspecialchars($row['price']); ?></td>
                                        <td><?php echo htmlspecialchars($row['stock_quantity']); ?></td>
                                        <td>
                                            <span class="badge rounded-pill <?php echo ($row['status'] == 'active') ? 'bg-success' : (($row['status'] == 'inactive') ? 'bg-warning' : 'bg-danger'); ?>">
                                                <?php echo htmlspecialchars($row['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-2">
                                                <a href="?action=edit&id=<?php echo htmlspecialchars($row['product_id']); ?>" class="btn btn-sm btn-primary">Edit</a>
                                                <a href="?action=delete&id=<?php echo htmlspecialchars($row['product_id']); ?>" onclick="return confirm('Are you sure you want to delete this product?');" class="btn btn-sm btn-danger">Delete</a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center">No products found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
  </main>

  <!-- Javascript Files -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" xintegrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
  <script src="./assets/js/console-bsb.js"></script>

<?php include 'includes/footer.php'; ?>