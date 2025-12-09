<?php
// Include the header file, which handles authentication and the database connection.
require_once 'includes/header.php';

// Check if the database connection is valid before proceeding.
if (!isset($conn) || $conn->connect_error) {
    die("Error: Database connection failed. Please check your 'includes/header.php' file.");
}

// --- PHP Logic for Handling Promotion Management ---

/**
 * Checks if the 'promotions' table exists and creates it if not.
 * @param mysqli $conn The database connection.
 */
function ensurePromotionsTableExists($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS promotions (
        id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        promotion_code VARCHAR(255) NOT NULL UNIQUE,
        description TEXT NOT NULL,
        discount_type ENUM('percentage', 'fixed') NOT NULL,
        discount_value DECIMAL(10, 2) NOT NULL,
        start_date DATETIME NOT NULL,
        end_date DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    if (!$conn->query($sql)) {
        // Log the error but don't stop the script.
        error_log("Error creating promotions table: " . $conn->error);
    }
}

// Ensure the table exists before any other operations.
ensurePromotionsTableExists($conn);

$message = '';
$msg_type = '';

// Handle the form submission for a new promotion
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['create_promotion'])) {
    $promotion_code = $_POST['promotion_code'];
    $description = $_POST['description'];
    $discount_type = $_POST['discount_type'];
    $discount_value = $_POST['discount_value'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];

    // Basic server-side validation
    if (empty($promotion_code) || empty($description) || empty($discount_value) || empty($start_date) || empty($end_date)) {
        $message = "All fields are required.";
        $msg_type = "danger";
    } else {
        // Use a prepared statement to prevent SQL injection.
        $sql = "INSERT INTO promotions (promotion_code, description, discount_type, discount_value, start_date, end_date) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        
        if ($stmt) {
            $stmt->bind_param("sssdss", $promotion_code, $description, $discount_type, $discount_value, $start_date, $end_date);
            if ($stmt->execute()) {
                $message = "New promotion created successfully!";
                $msg_type = "success";
            } else {
                $message = "Error creating promotion: " . $stmt->error;
                $msg_type = "danger";
            }
            $stmt->close();
        } else {
            $message = "Database error: " . $conn->error;
            $msg_type = "danger";
        }
    }
}

// Fetch existing promotions to display them in a table
$promotions = [];
$sql = "SELECT * FROM promotions ORDER BY created_at DESC";
$result = $conn->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $promotions[] = $row;
    }
}
?>

<!-- Main content container -->
<main class="container py-4">
    <div class="row">
        <div class="col-12 text-center mb-4">
            <h2 class="display-5">Marketing & Promotions</h2>
            <p class="lead">Create and manage your sales campaigns and customer communications.</p>
        </div>
    </div>

    <!-- Message display area -->
    <?php if ($message): ?>
        <div class="row">
            <div class="col-md-8 mx-auto">
                <div class="alert alert-<?php echo htmlspecialchars($msg_type); ?> alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- Card for creating new promotions -->
        <div class="col-lg-5">
            <div class="card shadow rounded-4 border-0">
                <div class="card-header bg-primary text-white text-center rounded-top-4">
                    <h5 class="mb-0">Create New Promotion</h5>
                </div>
                <div class="card-body">
                    <form action="admin_marketing-promotions.php" method="POST">
                        <div class="mb-3">
                            <label for="promotion_code" class="form-label">Promotion Code</label>
                            <input type="text" class="form-control" id="promotion_code" name="promotion_code" required>
                        </div>
                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3" required></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="discount_type" class="form-label">Discount Type</label>
                            <select class="form-select" id="discount_type" name="discount_type" required>
                                <option value="percentage">Percentage</option>
                                <option value="fixed">Fixed Amount</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="discount_value" class="form-label">Discount Value</label>
                            <input type="number" class="form-control" id="discount_value" name="discount_value" step="0.01" required>
                        </div>
                        <div class="mb-3">
                            <label for="start_date" class="form-label">Start Date</label>
                            <input type="datetime-local" class="form-control" id="start_date" name="start_date" required>
                        </div>
                        <div class="mb-3">
                            <label for="end_date" class="form-label">End Date</label>
                            <input type="datetime-local" class="form-control" id="end_date" name="end_date" required>
                        </div>
                        <div class="d-grid gap-2">
                            <button type="submit" name="create_promotion" class="btn btn-primary btn-lg">Create Promotion</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Card for existing promotions -->
        <div class="col-lg-7">
            <div class="card shadow rounded-4 border-0">
                <div class="card-header bg-dark text-white text-center rounded-top-4">
                    <h5 class="mb-0">Existing Promotions</h5>
                </div>
                <div class="card-body">
                    <?php if (!empty($promotions)): ?>
                        <div class="table-responsive">
                            <table class="table table-striped table-hover mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th>Code</th>
                                        <th>Description</th>
                                        <th>Discount</th>
                                        <th>Active</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($promotions as $promo): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($promo['promotion_code']); ?></td>
                                            <td><?php echo htmlspecialchars($promo['description']); ?></td>
                                            <td>
                                                <?php 
                                                    echo htmlspecialchars($promo['discount_value']);
                                                    echo $promo['discount_type'] === 'percentage' ? '%' : ' USD'; 
                                                ?>
                                            </td>
                                            <td>
                                                <?php
                                                $now = new DateTime();
                                                $endDate = new DateTime($promo['end_date']);
                                                if ($endDate > $now) {
                                                    echo '<span class="badge bg-success">Active</span>';
                                                } else {
                                                    echo '<span class="badge bg-secondary">Expired</span>';
                                                }
                                                ?>
                                            </td>
                                            <td>
                                                <a href="admin_marketing-promotions-edit.php?id=<?php echo htmlspecialchars($promo['id']); ?>" class="btn btn-sm btn-outline-info">Edit</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-center text-muted m-0">No promotions found. Create one using the form on the left.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<?php
// Include the footer file
require_once 'includes/footer.php';
?>
