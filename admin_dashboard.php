<?php
// PHP Setup and Admin Access Check
// ---------------------------------
// 1. MUST BE FIRST: Handles session and role check for admin access.
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    // If not logged in or not admin, redirect
    header("Location: login.php");
    exit;
}

// Database Connection (using PDO for security)
$host = 'localhost';
$db = 'E_Shop';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// --- UI Styling Helper Functions ---
function getStatusClass($status) {
    $status_upper = strtoupper($status);
    switch ($status_upper) {
        case 'PAID':
        case 'DELIVERED':
        case 'COMPLETED':
            return 'bg-success';
        case 'PROCESSING':
            return 'bg-info';
        case 'SHIPPED':
            return 'bg-primary';
        case 'PENDING':
            return 'bg-warning text-dark';
        case 'CANCELLED':
        case 'FAILED':
            return 'bg-danger';
        default:
            return 'bg-secondary';
    }
}

// --- Data Fetching ---
$dashboard_data = [
    'total_revenue' => 0,
    'total_orders' => 0,
    'total_users' => 0,
    'total_products' => 0,
    'pending_orders' => 0,
];
$monthly_revenue = [];
$recent_orders = [];
$top_products = [];
$error_message = '';

try {
    // 1. Fetch Total Revenue
    $stmt_revenue = $pdo->query("SELECT SUM(total_amount) AS total_revenue FROM orders WHERE payment_status = 'PAID'");
    $dashboard_data['total_revenue'] = $stmt_revenue->fetchColumn() ?: 0;

    // 2. Fetch Total Orders
    $stmt_orders = $pdo->query("SELECT COUNT(order_id) AS total_orders FROM orders");
    $dashboard_data['total_orders'] = $stmt_orders->fetchColumn() ?: 0;

    // 3. Fetch Total Users
    $stmt_users = $pdo->query("SELECT COUNT(id) AS total_users FROM users");
    $dashboard_data['total_users'] = $stmt_users->fetchColumn() ?: 0;

    // 4. Fetch Total Products
    $stmt_products = $pdo->query("SELECT COUNT(product_id) AS total_products FROM products");
    $dashboard_data['total_products'] = $stmt_products->fetchColumn() ?: 0;
    
    // 5. Fetch Pending/Processing Orders (Action Required Count)
    $stmt_pending = $pdo->query("SELECT COUNT(order_id) AS pending_orders FROM orders WHERE status IN ('PENDING', 'PROCESSING')");
    $dashboard_data['pending_orders'] = $stmt_pending->fetchColumn() ?: 0;

    // 6. Fetch Monthly Revenue for Chart (Last 6 months)
    $sql_monthly_revenue = "
        SELECT 
            DATE_FORMAT(order_date, '%Y-%m') AS order_month,
            SUM(total_amount) AS monthly_total
        FROM orders
        WHERE 
            payment_status = 'PAID' 
            AND order_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY 
            order_month
        ORDER BY 
            order_month ASC
    ";
    $stmt_monthly = $pdo->query($sql_monthly_revenue);
    $monthly_revenue_raw = $stmt_monthly->fetchAll();
    
    // Prepare data structure and calculate max revenue for scaling the chart
    $max_revenue = 0;
    foreach ($monthly_revenue_raw as $row) {
        $monthly_revenue[$row['order_month']] = (float)$row['monthly_total'];
        if ((float)$row['monthly_total'] > $max_revenue) {
            $max_revenue = (float)$row['monthly_total'];
        }
    }
    // Set a minimum max revenue to avoid division by zero
    $max_revenue = max($max_revenue, 1); 

    // 7. Fetch Recent Orders (Limit 5 for Timeline)
    $sql_recent = "SELECT 
                    o.order_id, 
                    o.total_amount, 
                    o.status, 
                    o.order_date,
                    u.username
                   FROM orders o
                   LEFT JOIN users u ON o.user_id = u.id
                   ORDER BY o.order_date DESC
                   LIMIT 5";
    $stmt_recent = $pdo->query($sql_recent);
    $recent_orders = $stmt_recent->fetchAll();

    // 8. Fetch Top 5 Products by Quantity Sold
    $sql_top_products = "SELECT
                            p.name AS product_name,
                            SUM(oi.quantity) AS total_quantity_sold
                        FROM
                            order_items oi
                        JOIN
                            products p ON oi.product_id = p.product_id
                        GROUP BY
                            p.name
                        ORDER BY
                            total_quantity_sold DESC
                        LIMIT 5";
    $stmt_top_products = $pdo->query($sql_top_products);
    $top_products = $stmt_top_products->fetchAll();

} catch (PDOException $e) {
    $error_message = "Error fetching dashboard data: " . $e->getMessage();
}

// 2. NOW SAFE TO INCLUDE: Starts the HTML and uses the variables.
include 'includes/header.php'; 

?>

<!-- Main Content for the Admin Dashboard -->
<main id="main">

  <!-- Breadcrumb -->
  <section class="py-3 py-md-4 py-xl-5 bg-white border-bottom">
    <div class="container">
      <div class="row">
        <div class="col-12">
          <h1 class="h4 fw-bold text-primary">eCommerce Dashboard</h1>
          <nav aria-label="breadcrumb">
            <ol class="breadcrumb m-0 fs-7">
              <li class="breadcrumb-item"><a class="link-primary text-decoration-none" href="admin_dashboard.php">Home</a></li>
              <li class="breadcrumb-item active" aria-current="page">Dashboard</li>
            </ol>
          </nav>
        </div>
      </div>
    </div>
  </section>

  <!-- Section - KPI Cards (Revenue, Orders, Users, Products) -->
  <section class="pb-3 pb-md-4 pb-xl-5 bg-light">
    <div class="container">
      <?php if (!empty($error_message)): ?>
          <div class="alert alert-danger my-3" role="alert">
              <i class="bi bi-x-octagon-fill me-2"></i><?= htmlspecialchars($error_message) ?>
          </div>
      <?php endif; ?>
      <div class="row gy-3 gy-md-4">
        
        <!-- Card 1: Sales (Total Revenue) -->
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="card widget-card border-light shadow-sm h-100">
            <div class="card-body p-4">
              <div class="row">
                <div class="col-8">
                  <h5 class="card-title widget-card-title mb-3 text-muted">Total Revenue</h5>
                  <h4 class="card-subtitle text-success m-0 fw-bold">$<?php echo number_format($dashboard_data['total_revenue'], 2); ?></h4>
                </div>
                <div class="col-4">
                  <div class="d-flex justify-content-end">
                    <div class="lh-1 text-white bg-primary rounded-circle p-3 d-flex align-items-center justify-content-center">
                      <i class="bi bi-currency-dollar fs-4"></i>
                    </div>
                  </div>
                </div>
              </div>
              <div class="row">
                <div class="col-12">
                  <div class="d-flex align-items-center mt-3">
                    <span class="fs-7 mb-0 text-secondary">Total amount from paid orders</span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Card 2: Orders (Total Count + Pending Status) -->
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="card widget-card border-light shadow-sm h-100">
            <div class="card-body p-4">
              <div class="row">
                <div class="col-8">
                  <h5 class="card-title widget-card-title mb-3 text-muted">Total Orders</h5>
                  <h4 class="card-subtitle text-body-secondary m-0 fw-bold"><?php echo number_format($dashboard_data['total_orders']); ?></h4>
                </div>
                <div class="col-4">
                  <div class="d-flex justify-content-end">
                    <div class="lh-1 text-white bg-info rounded-circle p-3 d-flex align-items-center justify-content-center">
                      <i class="bi bi-cart fs-4"></i>
                    </div>
                  </div>
                </div>
              </div>
              <div class="row">
                <div class="col-12">
                  <div class="d-flex align-items-center mt-3">
                     <?php if ($dashboard_data['pending_orders'] > 0): ?>
                        <a href="admin_order_management.php?status=PROCESSING" class="fs-7 mb-0 text-danger fw-bold text-decoration-none">
                            <i class="bi bi-exclamation-circle-fill me-1"></i><?php echo number_format($dashboard_data['pending_orders']); ?> Orders to Process
                        </a>
                     <?php else: ?>
                        <a href="admin_order_management.php" class="fs-7 mb-0 text-primary fw-bold text-decoration-none">No pending orders</a>
                     <?php endif; ?>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
        
        <!-- Card 3: Users (Total Users) -->
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="card widget-card border-light shadow-sm h-100">
            <div class="card-body p-4">
              <div class="row">
                <div class="col-8">
                  <h5 class="card-title widget-card-title mb-3 text-muted">Registered Users</h5>
                  <h4 class="card-subtitle text-body-secondary m-0 fw-bold"><?php echo number_format($dashboard_data['total_users']); ?></h4>
                </div>
                <div class="col-4">
                  <div class="d-flex justify-content-end">
                    <div class="lh-1 text-white bg-success rounded-circle p-3 d-flex align-items-center justify-content-center">
                      <i class="bi bi-person-fill fs-4"></i>
                    </div>
                  </div>
                </div>
              </div>
              <div class="row">
                <div class="col-12">
                  <div class="d-flex align-items-center mt-3">
                    <span class="fs-7 mb-0 text-secondary">Total customer accounts registered</span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
        
        <!-- Card 4: Products (Total Products) -->
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="card widget-card border-light shadow-sm h-100">
            <div class="card-body p-4">
              <div class="row">
                <div class="col-8">
                  <h5 class="card-title widget-card-title mb-3 text-muted">Total Products</h5>
                  <h4 class="card-subtitle text-body-secondary m-0 fw-bold"><?php echo number_format($dashboard_data['total_products']); ?></h4>
                </div>
                <div class="col-4">
                  <div class="d-flex justify-content-end">
                    <div class="lh-1 text-white bg-warning text-dark rounded-circle p-3 d-flex align-items-center justify-content-center">
                      <i class="bi bi-box-seam fs-4"></i>
                    </div>
                  </div>
                </div>
              </div>
              <div class="row">
                <div class="col-12">
                  <div class="d-flex align-items-center mt-3">
                    <a href="admin_products-list.php" class="fs-7 mb-0 text-primary fw-bold text-decoration-none">Manage Inventory <i class="bi bi-arrow-right"></i></a>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

      </div>
    </div>
  </section>

  <!-- Section - Monthly Revenue Chart and Other Data Tables -->
  <section class="pb-3 pb-md-4 pb-xl-5 bg-light">
    <div class="container">
      <div class="row gy-3 gy-md-4">
        
        <!-- Monthly Revenue Chart Card (New Graph) -->
        <div class="col-12 col-lg-6 col-xl-7">
          <div class="card widget-card border-light shadow-sm h-100">
            <div class="card-body p-4">
              <h5 class="card-title widget-card-title mb-4 fw-bold text-primary">Monthly Revenue Overview (Last 6 Months)</h5>
              
              <?php if (empty($monthly_revenue)): ?>
                  <p class="text-muted fst-italic">Not enough paid orders in the last 6 months to generate a chart.</p>
              <?php else: ?>
                  <div class="chart-container" style="height: 300px; display: flex; flex-direction: column; justify-content: flex-end; padding-bottom: 1rem;">
                      <div class="d-flex align-items-end flex-grow-1" style="border-bottom: 1px solid #ccc; ">
                          <?php foreach ($monthly_revenue as $month => $total): 
                              $percentage = ($total / $max_revenue) * 100;
                              $month_label = date('M', strtotime($month . '-01'));
                              $revenue_formatted = number_format($total, 0);
                          ?>
                              <div class="text-center mx-2" style="flex-grow: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%;">
                                  <!-- Bar -->
                                  <div 
                                      class="bg-primary rounded-top shadow-sm" 
                                      data-bs-toggle="tooltip" 
                                      data-bs-placement="top" 
                                      title="$<?php echo $revenue_formatted; ?> in <?php echo $month_label; ?>"
                                      style="width: 70%; height: <?php echo $percentage; ?>%; transition: height 0.5s ease; cursor: pointer;"
                                  ></div>
                                  <!-- Label -->
                                  <span class="small text-muted mt-1" style="font-size: 0.75rem;"><?php echo $month_label; ?></span>
                              </div>
                          <?php endforeach; ?>
                      </div>
                      <div class="small text-end text-muted mt-2">Max Revenue: $<?php echo number_format($max_revenue, 0); ?></div>
                  </div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <!-- Recent Orders (Timeline/Transaction View) - Moved to fill remaining space -->
        <div class="col-12 col-lg-6 col-xl-5">
          <div class="card widget-card border-light shadow-sm h-100">
            <div class="card-body p-4">
              <h5 class="card-title widget-card-title mb-4 fw-bold text-primary">Recent Order Activity</h5>
              
              <?php if (empty($recent_orders)): ?>
                  <p class="text-muted fst-italic">No recent orders to display.</p>
              <?php else: ?>
                  <ul class="list-group list-group-flush small">
                      <?php foreach ($recent_orders as $order): ?>
                          <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                              <div>
                                  <a href="admin_order_view.php?order_id=<?php echo $order['order_id']; ?>" class="fw-bold text-decoration-none text-body">
                                      Order #<?php echo htmlspecialchars($order['order_id']); ?>
                                  </a> 
                                  <span class="text-muted small"> (<?php echo htmlspecialchars($order['username'] ?? 'Guest'); ?>)</span>
                                  <div class="small mt-1">
                                      <span class="badge <?php echo getStatusClass($order['status']); ?> rounded-pill text-uppercase me-2">
                                          <?php echo htmlspecialchars($order['status']); ?>
                                      </span>
                                      <span class="text-secondary"><?php echo date('M d, H:i', strtotime($order['order_date'])); ?></span>
                                  </div>
                              </div>
                              <span class="fw-bold text-success">$<?php echo number_format((float)$order['total_amount'], 2); ?></span>
                          </li>
                      <?php endforeach; ?>
                  </ul>
                  <div class="text-center mt-3 pt-2 border-top">
                      <a href="admin_order_management.php" class="small text-primary fw-bold text-decoration-none">
                          View All Orders <i class="bi bi-arrow-right"></i>
                      </a>
                  </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Section - Top Products (New dedicated section at the bottom) -->
  <section class="pb-3 pb-md-4 pb-xl-5 bg-light">
    <div class="container">
        <div class="row">
            <div class="col-12">
                <div class="card widget-card border-light shadow-sm h-100">
                    <div class="card-body p-4">
                        <h5 class="card-title widget-card-title mb-4 fw-bold text-primary">Top 5 Best Selling Products</h5>
          
                        <?php if (empty($top_products)): ?>
                            <p class="text-muted fst-italic">No product sales data available yet. Ensure `products` and `order_items` tables are populated.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th scope="col" style="width: 5%;">#</th>
                                            <th scope="col">Product Name</th>
                                            <th scope="col" class="text-end" style="width: 15%;">Units Sold</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $rank = 1; foreach ($top_products as $product): ?>
                                        <tr>
                                            <th scope="row" class="text-muted"><?php echo $rank++; ?></th>
                                            <td class="fw-semibold"><?php echo htmlspecialchars($product['product_name']); ?></td>
                                            <td class="text-end fw-bold text-primary"><?php echo number_format($product['total_quantity_sold']); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
  </section>
</main>

<?php 
include 'includes/footer.php'; 
?>

<script>
    // Initialize Bootstrap tooltips for the chart bars on page load
    document.addEventListener('DOMContentLoaded', function () {
        const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]')
        const tooltipList = [...tooltipTriggerList].map(tooltipTriggerEl => new bootstrap.Tooltip(tooltipTriggerEl))
    });
</script>
