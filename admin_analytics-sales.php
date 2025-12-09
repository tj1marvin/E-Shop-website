<?php
// Include the header file. We assume this file handles session start,
// user authentication (checking for admin role), and loads necessary assets.
include 'includes/header.php';

// --- PDO Database Connection Setup (Replicating setup from previous admin files) ---

// Database Configuration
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
    // If connection fails, display a fatal error and stop execution
    die("<h1>Database Connection Failed</h1><p>Error: " . $e->getMessage() . "</p>");
}


// --- PHP Logic for Fetching Sales Data (Updated to use PDO) ---

/**
 * Calculates total sales for the last 30 days.
 * @param PDO $pdo The database connection object.
 * @return string The total sales amount formatted as a string.
 */
function getTotalSalesLast30Days(PDO $pdo): string {
    // We assume 'orders' table has an 'order_date' or 'created_at' column. Using 'order_date' for consistency.
    $sql = "SELECT SUM(oi.price_at_purchase * oi.quantity) as total_sales
            FROM order_items oi
            JOIN orders o ON oi.order_id = o.order_id
            WHERE o.order_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
    
    try {
        $stmt = $pdo->query($sql);
        $row = $stmt->fetch();
        return number_format($row['total_sales'] ?? 0, 2);
    } catch (PDOException $e) {
        error_log("Analytics Error: " . $e->getMessage());
        return '0.00';
    }
}

/**
 * Retrieves the top 5 selling products by quantity.
 * @param PDO $pdo The database connection object.
 * @return array An array of top products.
 */
function getTopSellingProducts(PDO $pdo): array {
    $sql = "SELECT p.name, SUM(oi.quantity) as total_quantity_sold
            FROM order_items oi
            JOIN products p ON oi.product_id = p.product_id
            GROUP BY p.name
            ORDER BY total_quantity_sold DESC
            LIMIT 5";

    try {
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Analytics Error: " . $e->getMessage());
        return [];
    }
}

/**
 * Retrieves the most recent orders with customer information.
 * @param PDO $pdo The database connection object.
 * @return array An array of recent orders.
 */
function getRecentOrders(PDO $pdo): array {
    // Grouping by non-aggregated columns is required for standard SQL compliance
    $sql = "SELECT o.order_id, u.username, o.order_date, SUM(oi.price_at_purchase * oi.quantity) as total_order_amount
            FROM orders o
            JOIN users u ON o.user_id = u.id
            JOIN order_items oi ON o.order_id = oi.order_id
            GROUP BY o.order_id, u.username, o.order_date
            ORDER BY o.order_date DESC
            LIMIT 10";

    try {
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Analytics Error: " . $e->getMessage());
        return [];
    }
}

// Fetch all the data for the dashboard
$total_sales_30_days = getTotalSalesLast30Days($pdo);
$top_products = getTopSellingProducts($pdo);
$recent_orders = getRecentOrders($pdo);

?>

<!-- Main content container (Bootstrap 5) -->
<main class="container py-4">
    <div class="row">
        <div class="col-12 text-center mb-4">
            <h2 class="display-5 text-success fw-bold">Sales Analytics Dashboard</h2>
            <p class="lead text-muted">Insights into your E-Shop performance.</p>
        </div>
    </div>
    
    <div class="row g-4 mb-4">
        <!-- Card for Total Sales -->
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 shadow border-0 rounded-4 bg-light-subtle">
                <div class="card-body d-flex flex-column justify-content-center text-center">
                    <h5 class="card-title text-muted text-uppercase fw-bold">Total Sales (Last 30 Days)</h5>
                    <div class="mt-2">
                         <span class="display-4 fw-bolder text-primary">$<?php echo htmlspecialchars($total_sales_30_days); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card for Top Selling Products -->
        <div class="col-md-6 col-lg-8">
            <div class="card h-100 shadow border-0 rounded-4">
                <div class="card-header bg-primary text-white text-center rounded-top-4">
                    <h5 class="mb-0">Top 5 Selling Products</h5>
                </div>
                <div class="card-body p-0">
                    <?php if (!empty($top_products)): ?>
                        <ul class="list-group list-group-flush rounded-bottom-4">
                            <?php foreach ($top_products as $index => $product): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center <?php echo $index === 0 ? 'fw-bold bg-warning-subtle' : ''; ?>">
                                    <?php echo htmlspecialchars($product['name']); ?>
                                    <span class="badge bg-primary rounded-pill p-2"><?php echo htmlspecialchars($product['total_quantity_sold']); ?> sold</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="text-center text-muted m-3">No product sales data available.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card shadow border-0 rounded-4">
                <div class="card-header bg-dark text-white text-center rounded-top-4">
                    <h5 class="mb-0">Recent Orders (Last 10)</h5>
                </div>
                <div class="card-body p-0">
                    <?php if (!empty($recent_orders)): ?>
                        <div class="table-responsive">
                            <table class="table table-striped table-hover mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th>Order ID</th>
                                        <th>Customer</th>
                                        <th>Date</th>
                                        <th>Total Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_orders as $order): ?>
                                        <tr>
                                            <td class="fw-bold text-info">#<?php echo htmlspecialchars($order['order_id']); ?></td>
                                            <td><?php echo htmlspecialchars($order['username']); ?></td>
                                            <td><?php echo htmlspecialchars(date("Y-m-d", strtotime($order['order_date']))); ?></td>
                                            <td class="fw-semibold text-end">$<?php echo htmlspecialchars(number_format($order['total_order_amount'], 2)); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-center text-muted m-3">No recent orders found.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<?php
// Include the footer file
include 'includes/footer.php';
?>
