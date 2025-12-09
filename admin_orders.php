<?php
// Check for admin session
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Check for 'admin' role. If not admin, redirect.
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: user_dashboard.php");
    exit;
}

// Database Connection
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

$orders = [];
$error_message = '';

// Helper function to create status badges
function getStatusBadge($status) {
    $status_lower = strtolower($status);
    $class = 'badge bg-secondary';
    switch ($status_lower) {
        case 'pending':
            $class = 'bg-warning text-dark';
            break;
        case 'processing':
            $class = 'bg-info text-dark';
            break;
        case 'shipped':
            $class = 'bg-primary';
            break;
        case 'completed':
            $class = 'bg-success';
            break;
        case 'cancelled':
            $class = 'bg-danger';
            break;
    }
    return "<span class='badge {$class}'>" . htmlspecialchars($status) . "</span>";
}

try {
    // UPDATED SQL QUERY:
    // 1. SELECTs all columns from orders (o.*)
    // 2. Joins the users table (u)
    // 3. Selects the username and aliases it as customer_username
    $sql = "SELECT 
                o.*, 
                u.username AS customer_username 
            FROM orders o
            JOIN users u ON o.user_id = u.id
            ORDER BY o.order_date DESC";
            
    $stmt = $pdo->query($sql);
    $orders = $stmt->fetchAll();

} catch (PDOException $e) {
    $error_message = "Error fetching orders: " . $e->getMessage();
}
?>

<?php include 'includes/header.php'; ?>

<main id="main">
    <!-- Breadcrumb -->
    <section class="py-3 py-md-4 py-xl-5 bg-light">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <h1 class="h4">Order Management</h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb m-0 fs-7">
                            <li class="breadcrumb-item"><a class="link-primary text-decoration-none" href="admin_dashboard.php">Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Orders</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>
    </section>

    <!-- Orders Table Section -->
    <section class="pb-5 bg-light">
        <div class="container">
            <div class="card border-light shadow-sm">
                <div class="card-body p-4">
                    <h5 class="card-title mb-4">All Customer Orders (<?= count($orders) ?>)</h5>
                    
                    <?php if (!empty($error_message)): ?>
                        <div class="alert alert-danger" role="alert">
                            <?= htmlspecialchars($error_message) ?>
                        </div>
                    <?php elseif (empty($orders)): ?>
                        <div class="alert alert-info" role="alert">
                            No orders have been placed yet.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-striped align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th scope="col">Order ID</th>
                                        <th scope="col">Customer</th>
                                        <th scope="col">Date</th>
                                        <th scope="col">Total</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($orders as $order): ?>
                                        <tr>
                                            <th scope="row">#<?= htmlspecialchars($order['order_id']) ?></th>
                                            
                                            <!-- UPDATED: Display customer_username instead of user_id -->
                                            <td><?= htmlspecialchars($order['customer_username']) ?></td>

                                            <td><?= date('Y-m-d', strtotime(htmlspecialchars($order['order_date']))) ?></td>
                                            <td>$<?= number_format(htmlspecialchars($order['total_amount']), 2) ?></td>
                                            <td><?= getStatusBadge($order['status']) ?></td>
                                            <td>
                                                <a href="admin_order_view.php?order_id=<?= htmlspecialchars($order['order_id']) ?>" class="btn btn-sm btn-outline-info" title="View Details">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-eye-fill" viewBox="0 0 16 16">
                                                        <path d="M10.5 8a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0"/>
                                                        <path d="M0 8s3-5.5 8-5.5S16 8 16 8s-3 5.5-8 5.5S0 8 0 8m8 3.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7"/>
                                                    </svg>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</main>

<style>
/* Custom styling for better look */
.card {
    border-radius: 1rem;
}
</style>

<?php include 'includes/footer.php'; ?>
