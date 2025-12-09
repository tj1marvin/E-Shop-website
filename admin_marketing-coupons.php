<?php
// Include the header file, which typically handles the database connection and user authentication.
require_once 'includes/header.php';

// Check if the database connection is valid before proceeding.
if (!isset($conn) || $conn->connect_error) {
    die("Error: Database connection failed. Please check your 'includes/header.php' file.");
}

$message = '';
$msg_type = '';

// --- PHP Logic for Handling Form Submissions and Deletions ---

// Handle adding a new promotion/coupon.
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_promotion'])) {
    // Get and sanitize form data.
    $promotion_code = trim($_POST['promotion_code']);
    $description = trim($_POST['description']);
    $discount_type = trim($_POST['discount_type']);
    $discount_value = trim($_POST['discount_value']);
    $start_date = trim($_POST['start_date']);
    $end_date = trim($_POST['end_date']);

    // Basic server-side validation.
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
                $message = "Promotion added successfully!";
                $msg_type = "success";
            } else {
                $message = "Error adding promotion: " . $stmt->error;
                $msg_type = "danger";
            }
            $stmt->close();
        } else {
            $message = "Database error: " . $conn->error;
            $msg_type = "danger";
        }
    }
}

// Handle deleting a promotion/coupon.
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id']) && is_numeric($_GET['id'])) {
    $promotion_id = $_GET['id'];
    
    // Use a prepared statement to safely delete the record.
    $sql = "DELETE FROM promotions WHERE id = ?";
    $stmt = $conn->prepare($sql);
    
    if ($stmt) {
        $stmt->bind_param("i", $promotion_id);
        if ($stmt->execute()) {
            $message = "Promotion deleted successfully!";
            $msg_type = "success";
        } else {
            $message = "Error deleting promotion: " . $stmt->error;
            $msg_type = "danger";
        }
        $stmt->close();
    } else {
        $message = "Database error: " . $conn->error;
        $msg_type = "danger";
    }
}

// Fetch all existing promotions/coupons from the database.
$sql = "SELECT * FROM promotions ORDER BY created_at DESC";
$result = $conn->query($sql);

?>

<!-- Main content container -->
<main class="container-fluid py-4">
    <div class="row">
        <div class="col-12 text-center mb-4">
            <h2 class="display-5">Marketing Coupons</h2>
            <p class="lead">Manage and create new discount coupons for your store.</p>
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

    <div class="row">
        <!-- Section for adding a new promotion -->
        <div class="col-lg-4 mb-4">
            <div class="card shadow rounded-4 border-0">
                <div class="card-header bg-primary text-white text-center rounded-top-4">
                    <h5 class="mb-0">Add New Promotion</h5>
                </div>
                <div class="card-body">
                    <form action="admin_marketing-coupons.php" method="POST">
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
                        <div class="d-grid">
                            <button type="submit" name="add_promotion" class="btn btn-primary btn-lg">Add Promotion</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Section for displaying existing promotions -->
        <div class="col-lg-8">
            <div class="card shadow rounded-4 border-0">
                <div class="card-header bg-info text-white text-center rounded-top-4">
                    <h5 class="mb-0">Existing Promotions</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr class="bg-light">
                                    <th scope="col">ID</th>
                                    <th scope="col">Code</th>
                                    <th scope="col">Description</th>
                                    <th scope="col">Discount</th>
                                    <th scope="col">Start Date</th>
                                    <th scope="col">End Date</th>
                                    <th scope="col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($result->num_rows > 0): ?>
                                    <?php while($row = $result->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($row['id']); ?></td>
                                            <td><?php echo htmlspecialchars($row['promotion_code']); ?></td>
                                            <td><?php echo htmlspecialchars($row['description']); ?></td>
                                            <td>
                                                <?php 
                                                    if ($row['discount_type'] === 'percentage') {
                                                        echo htmlspecialchars($row['discount_value']) . '%';
                                                    } else {
                                                        echo '$' . htmlspecialchars($row['discount_value']);
                                                    }
                                                ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($row['start_date']); ?></td>
                                            <td><?php echo htmlspecialchars($row['end_date']); ?></td>
                                            <td>
                                                <a href="admin_marketing-coupons-edit.php?id=<?php echo htmlspecialchars($row['id']); ?>" class="btn btn-sm btn-outline-info me-1">Edit</a>
                                                <a href="admin_marketing-coupons.php?action=delete&id=<?php echo htmlspecialchars($row['id']); ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to delete this promotion?');">Delete</a>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-4">No promotions found.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php
// Include the footer file.
require_once 'includes/footer.php';
?>
