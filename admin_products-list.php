<?php
session_start();

// Check if the user is logged in and is an admin
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

// --- Database Connection (Using assumed details) ---
$host = 'localhost';
$db = 'E_Shop';
$user = 'root'; 
$pass = '';

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

// --- Initialization ---
$message = isset($_GET['message']) ? urldecode($_GET['message']) : '';
$products = [];
$categories = [];

// Fetch all categories for quick lookup (for display)
$cat_result = $conn->query("SELECT category_id, name FROM categories");
if ($cat_result) {
    while ($row = $cat_result->fetch_assoc()) {
        $categories[$row['category_id']] = $row['name'];
    }
}

// --- Configuration for List View ---
$limit = 10; // Products per page
$total_products = 0;
$total_pages = 1;

// --- Input Handling: Search, Sort, Pagination ---
$page = isset($_GET['page']) && is_numeric($_GET['page']) && $_GET['page'] > 0 ? (int)$_GET['page'] : 1;
$search_term = isset($_GET['search']) ? trim($_GET['search']) : '';
$sort_column = isset($_GET['sort']) && in_array($_GET['sort'], ['product_id', 'name', 'price', 'stock_quantity', 'status']) ? $_GET['sort'] : 'product_id';
$sort_order = isset($_GET['order']) && in_array(strtoupper($_GET['order']), ['ASC', 'DESC']) ? strtoupper($_GET['order']) : 'DESC';
$offset = ($page - 1) * $limit;

// Prepare URL parameters for use in links
$url_params = http_build_query([
    'search' => $search_term,
    'sort' => $sort_column,
    'order' => $sort_order,
]);


// --- Handle DELETE Request ---
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $product_id_to_delete = (int)$_GET['id'];
    
    // 1. Get the image path to delete the file
    $sql_get_image = "SELECT image FROM products WHERE product_id = ?";
    $stmt_img = $conn->prepare($sql_get_image);
    $stmt_img->bind_param("i", $product_id_to_delete);
    $stmt_img->execute();
    $result_img = $stmt_img->get_result();

    $image_to_delete = null;
    if ($row_img = $result_img->fetch_assoc()) {
        $image_to_delete = $row_img['image'];
    }
    $stmt_img->close();
    
    // 2. Delete the record
    $sql_delete = "DELETE FROM products WHERE product_id = ?";
    $stmt_delete = $conn->prepare($sql_delete);
    $stmt_delete->bind_param("i", $product_id_to_delete);

    if ($stmt_delete->execute()) {
        if (!empty($image_to_delete) && file_exists($image_to_delete)) {
            unlink($image_to_delete);
        }
        $message = "Product deleted successfully.";
    } else {
        $message = "Error deleting product: " . $conn->error;
    }
    $stmt_delete->close();
    
    // Redirect back to the list page with updated message
    header("Location: admin_products-list.php?message=" . urlencode($message) . "&" . $url_params);
    exit;
}

// --- Dynamic Query Building for List ---

// Build WHERE clause for Search
$where_clause = '';
if (!empty($search_term)) {
    // Sanitize the search term for LIKE query
    $safe_search = "%" . $conn->real_escape_string($search_term) . "%";
    $where_clause = " WHERE name LIKE '{$safe_search}' OR description LIKE '{$safe_search}' ";
}

// 1. Get Total Products (for pagination)
$sql_total = "SELECT COUNT(*) AS total FROM products" . $where_clause;
$result_total = $conn->query($sql_total);
if ($result_total) {
    $row_total = $result_total->fetch_assoc();
    $total_products = $row_total['total'];
    $total_pages = ceil($total_products / $limit);
}

// Ensure current page is valid
if ($page > $total_pages && $total_pages > 0) {
    $page = $total_pages;
    $offset = ($page - 1) * $limit;
} elseif ($total_pages == 0) {
    $page = 1;
    $offset = 0;
}

// 2. Fetch Filtered, Sorted, and Paginated Products
if ($total_products > 0) {
    $sql_fetch_list = "SELECT product_id, name, price, stock_quantity, category_id, status, image 
                      FROM products
                      " . $where_clause . "
                      ORDER BY {$sort_column} {$sort_order}
                      LIMIT {$limit} OFFSET {$offset}";

    $result_list = $conn->query($sql_fetch_list);
    if ($result_list) {
        while ($row = $result_list->fetch_assoc()) {
            $products[] = $row;
        }
    } else {
        $message = "Database Error: Could not fetch product list.";
    }
}

$conn->close();

// --- Helper Functions for Sorting Links ---
function get_sort_link($column, $current_sort_column, $current_sort_order, $search_term) {
    $new_order = 'ASC';
    $arrow = '';

    if ($column == $current_sort_column) {
        $new_order = ($current_sort_order == 'ASC') ? 'DESC' : 'ASC';
        $arrow = ($current_sort_order == 'ASC') ? '<i class="bi bi-arrow-up"></i>' : '<i class="bi bi-arrow-down"></i>';
    }

    $href = '?' . http_build_query([
        'search' => $search_term,
        'sort' => $column,
        'order' => $new_order
    ]);
    
    return [
        'href' => $href,
        'arrow' => $arrow,
    ];
}

include 'includes/header.php'; // Assumed to load Bootstrap 5 and Icons
?>

<style>
/* Custom styles to match the modern "Console" look */
.widget-card {
    border-radius: 12px;
}
.img-placeholder {
    width: 64px;
    height: 64px;
    background-color: #e9ecef;
    color: #6c757d;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    border-radius: 6px;
    font-size: 12px;
}
/* Style for Stock Badge */
.badge-stock-green {
    background-color: #e5f7ed;
    color: #007c4b;
    font-weight: 600;
    padding: 0.35em 0.65em;
}
/* Style for Status Active Badge */
.badge-status-active {
    background-color: #e6f0ff;
    color: #005ce6;
    font-weight: 600;
    padding: 0.35em 0.65em;
}
.table-hover tbody tr:hover {
    background-color: #f8f9fa;
}
/* Compact, icon-only action buttons */
.action-icon-btn {
    padding: 0.375rem 0.5rem;
    line-height: 1;
    font-size: 0.875rem;
}
/* Clean header font style */
.console-header {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
}
</style>


  <!-- Main Content -->
  <main id="main" class="console-header">

    <!-- Section - Product Management Header -->
    <section class="py-3 py-md-4 py-xl-5 bg-white border-bottom">
      <div class="container">
        <div class="row">
          <div class="col-12">
            <h1 class="h3 fw-bold">Product Catalog</h1>
            <nav aria-label="breadcrumb">
              <ol class="breadcrumb m-0 fs-7">
                <li class="breadcrumb-item"><a class="link-secondary text-decoration-none" href="admin_dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item active" aria-current="page">Products List</li>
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
              <div class="alert alert-info alert-dismissible fade show widget-card" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
              </div>
            <?php endif; ?>

            <!-- Product List Card -->
            <div class="card widget-card border-light shadow-sm bg-white mt-4">
              <div class="card-header p-4 border-light-subtle d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <h5 class="card-title widget-card-title m-0 fw-semibold">All Products (<?php echo $total_products; ?>)</h5>
                
                <!-- Search and Add New Product -->
                <div class="d-flex gap-3 w-100 w-md-auto">
                    <!-- Search Form -->
                    <form method="GET" action="admin_products-list.php" class="d-flex flex-grow-1" role="search">
                        <input type="text" name="search" class="form-control me-2" placeholder="Search by name or description..." value="<?php echo htmlspecialchars($search_term); ?>" aria-label="Search">
                        <!-- Preserve current sort/order when searching -->
                        <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort_column); ?>">
                        <input type="hidden" name="order" value="<?php echo htmlspecialchars($sort_order); ?>">
                        <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-search"></i></button>
                    </form>

                    <!-- Add New Product Button -->
                    <a href="admin_products-add.php" class="btn btn-primary d-flex align-items-center flex-shrink-0" title="Add New Product">
                        <i class="bi bi-plus me-1"></i>
                        Add New
                    </a>
                </div>

              </div>
              <div class="card-body p-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <!-- ID Column (Sortable) -->
                                <th scope="col" style="width: 5%">
                                    <?php $link = get_sort_link('product_id', $sort_column, $sort_order, $search_term); ?>
                                    <a href="<?php echo $link['href']; ?>" class="text-decoration-none text-dark fw-bold">ID <?= $link['arrow'] ?></a>
                                </th>
                                <th scope="col" style="width: 10%">Image</th>
                                
                                <!-- Name Column (Sortable) -->
                                <th scope="col" style="width: 25%">
                                    <?php $link = get_sort_link('name', $sort_column, $sort_order, $search_term); ?>
                                    <a href="<?php echo $link['href']; ?>" class="text-decoration-none text-dark fw-bold">Name <?= $link['arrow'] ?></a>
                                </th>
                                
                                <th scope="col" style="width: 15%">Category</th>
                                
                                <!-- Price Column (Sortable) -->
                                <th scope="col" style="width: 10%">
                                    <?php $link = get_sort_link('price', $sort_column, $sort_order, $search_term); ?>
                                    <a href="<?php echo $link['href']; ?>" class="text-decoration-none text-dark fw-bold">Price <?= $link['arrow'] ?></a>
                                </th>
                                
                                <!-- Stock Column (Sortable) -->
                                <th scope="col" style="width: 10%">
                                    <?php $link = get_sort_link('stock_quantity', $sort_column, $sort_order, $search_term); ?>
                                    <a href="<?php echo $link['href']; ?>" class="text-decoration-none text-dark fw-bold">Stock <?= $link['arrow'] ?></a>
                                </th>

                                <!-- Status Column (Sortable) -->
                                <th scope="col" style="width: 10%">
                                    <?php $link = get_sort_link('status', $sort_column, $sort_order, $search_term); ?>
                                    <a href="<?php echo $link['href']; ?>" class="text-decoration-none text-dark fw-bold">Status <?= $link['arrow'] ?></a>
                                </th>
                                
                                <th scope="col" style="width: 15%">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($products)): ?>
                                <?php foreach($products as $row): 
                                    $category_display = $categories[$row['category_id']] ?? "ID: " . htmlspecialchars($row['category_id']);

                                    // Determine stock badge style
                                    $stock_badge_class = 'badge-stock-green';
                                    if ($row['stock_quantity'] < 10 && $row['stock_quantity'] > 0) {
                                        $stock_badge_class = 'bg-warning text-dark'; 
                                    } elseif ($row['stock_quantity'] <= 0) {
                                        $stock_badge_class = 'bg-danger text-white';
                                    }
                                    
                                    // Determine status badge style
                                    $status_badge_class = 'badge-status-active';
                                    if ($row['status'] == 'inactive') {
                                        $status_badge_class = 'bg-warning text-dark';
                                    } elseif ($row['status'] == 'archived') {
                                        $status_badge_class = 'bg-danger text-white';
                                    }
                                ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($row['product_id']); ?></td>
                                        <td>
                                            <?php if ($row['image'] && file_exists($row['image'])): ?>
                                                <img src="<?php echo htmlspecialchars($row['image']); ?>?v=<?php echo time(); ?>" alt="<?php echo htmlspecialchars($row['name']); ?>" class="img-fluid rounded" style="max-width: 64px; height: 64px; object-fit: cover;">
                                            <?php else: ?>
                                                <div class="img-placeholder">N/A</div>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['name']); ?></td>
                                        <td><?php echo htmlspecialchars($category_display); ?></td>
                                        <td>$<?php echo number_format($row['price'], 2); ?></td>
                                        <td>
                                            <span class="badge rounded-pill <?php echo $stock_badge_class; ?>">
                                                <?php echo htmlspecialchars($row['stock_quantity']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge rounded-pill <?php echo $status_badge_class; ?>">
                                                <?php echo ucwords(htmlspecialchars($row['status'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-2">
                                                <!-- View Button (Eye Icon) -->
                                                <a href="admin_product_view.php?id=<?php echo htmlspecialchars($row['product_id']); ?>" class="btn btn-sm btn-info action-icon-btn" title="View Product">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                <!-- Edit Button (Pencil Icon) -->
                                                <a href="admin_product_edit.php?id=<?php echo htmlspecialchars($row['product_id']); ?>" class="btn btn-sm btn-warning action-icon-btn" title="Edit Product">
                                                    <i class="bi bi-pencil"></i>
                                                </a>
                                                <!-- Delete Button (Trash Icon) -->
                                                <a href="?action=delete&id=<?php echo htmlspecialchars($row['product_id']); ?>&<?php echo $url_params; ?>" onclick="return confirm('Are you sure you want to delete product #<?php echo htmlspecialchars($row['product_id']); ?>?');" class="btn btn-sm btn-danger action-icon-btn" title="Delete Product">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center">No products found matching your criteria.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination Controls -->
                <div class="d-flex justify-content-between align-items-center mt-4">
                    <small class="text-muted">
                        Showing <?php echo min($total_products, $offset + 1); ?> to <?php echo min($total_products, $offset + $limit); ?> of <?php echo $total_products; ?> entries.
                    </small>
                    
                    <nav aria-label="Page navigation">
                        <ul class="pagination pagination-sm m-0">
                            <!-- Previous Page Link -->
                            <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page - 1; ?>&<?php echo $url_params; ?>">Previous</a>
                            </li>

                            <?php for($i = 1; $i <= $total_pages; $i++): ?>
                                <?php 
                                    // Logic to show a limited range of pages around the current one
                                    $show_page = false;
                                    if ($i == $page || $i <= 2 || $i > $total_pages - 2 || ($i >= $page - 1 && $i <= $page + 1)) {
                                        $show_page = true;
                                    }
                                    
                                    if ($show_page):
                                ?>
                                <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>&<?php echo $url_params; ?>"><?php echo $i; ?></a>
                                </li>
                                <?php 
                                    // Add ellipses
                                    elseif (($i == $page - 2 && $page > 3) || ($i == $page + 2 && $page < $total_pages - 2)):
                                ?>
                                <li class="page-item disabled"><span class="page-link">...</span></li>
                                <?php endif; ?>
                            <?php endfor; ?>

                            <!-- Next Page Link -->
                            <li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page + 1; ?>&<?php echo $url_params; ?>">Next</a>
                            </li>
                        </ul>
                    </nav>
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

<?php include 'includes/footer.php'; ?>
