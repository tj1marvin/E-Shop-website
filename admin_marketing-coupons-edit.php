<?php
// Include the header file for database connection and other common includes.
require_once 'includes/header.php';

// Check for a valid database connection.
if (!isset($conn) || $conn->connect_error) {
    die("Error: Database connection failed. Please check your 'includes/header.php' file.");
}

$message = '';
$msg_type = '';
$promotion = null;
$promotion_id = null;

// --- PHP Logic for Fetching and Updating the Promotion ---

// Handle the GET request to fetch the promotion's data for editing.
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $promotion_id = $_GET['id'];
    $sql = "SELECT * FROM promotions WHERE id = ?";
    $stmt = $conn->prepare($sql);
    
    if ($stmt) {
        $stmt->bind_param("i", $promotion_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $promotion = $result->fetch_assoc();
        } else {
            // Redirect if the promotion ID is not found.
            header("Location: admin_marketing-coupons.php");
            exit;
        }
        $stmt->close();
    } else {
        die("Error preparing statement: " . $conn->error);
    }
} else {
    // Redirect if no ID is provided in the URL.
    header("Location: admin_marketing-coupons.php");
    exit;
}

// Handle the POST request for updating the promotion.
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_promotion'])) {
    // Get and sanitize form data.
    $promotion_id = $_POST['id'];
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
        // Prepare the SQL statement for updating the record.
        $sql = "UPDATE promotions SET promotion_code = ?, description = ?, discount_type = ?, discount_value = ?, start_date = ?, end_date = ? WHERE id = ?";
        $stmt = $conn->prepare($sql);
        
        if ($stmt) {
            $stmt->bind_param("sssdssi", $promotion_code, $description, $discount_type, $discount_value, $start_date, $end_date, $promotion_id);
            if ($stmt->execute()) {
                $message = "Promotion updated successfully!";
                $msg_type = "success";
                // Re-fetch the updated data to display on the page.
                $sql_select = "SELECT * FROM promotions WHERE id = ?";
                $stmt_select = $conn->prepare($sql_select);
                $stmt_select->bind_param("i", $promotion_id);
                $stmt_select->execute();
                $result_select = $stmt_select->get_result();
                $promotion = $result_select->fetch_assoc();
                $stmt_select->close();
            } else {
                $message = "Error updating promotion: " . $stmt->error;
                $msg_type = "danger";
            }
            $stmt->close();
        } else {
            $message = "Database error: " . $conn->error;
            $msg_type = "danger";
        }
    }
}

?>

<!-- Main content container -->
<main class="container-fluid py-4">
    <div class="row">
        <div class="col-12 text-center mb-4">
            <h2 class="display-5">Edit Marketing Coupon</h2>
            <p class="lead">Update the details of the selected promotion.</p>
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
        <div class="col-lg-6 mx-auto mb-4">
            <div class="card shadow rounded-4 border-0">
                <div class="card-header bg-primary text-white text-center rounded-top-4">
                    <h5 class="mb-0">Editing Promotion: <?php echo htmlspecialchars($promotion['promotion_code']); ?></h5>
                </div>
                <div class="card-body">
                    <form action="admin_marketing-coupons-edit.php?id=<?php echo htmlspecialchars($promotion['id']); ?>" method="POST">
                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($promotion['id']); ?>">
                        
                        <div class="mb-3">
                            <label for="promotion_code" class="form-label">Promotion Code</label>
                            <input type="text" class="form-control" id="promotion_code" name="promotion_code" value="<?php echo htmlspecialchars($promotion['promotion_code']); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3" required><?php echo htmlspecialchars($promotion['description']); ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="discount_type" class="form-label">Discount Type</label>
                            <select class="form-select" id="discount_type" name="discount_type" required>
                                <option value="percentage" <?php if($promotion['discount_type'] == 'percentage') echo 'selected'; ?>>Percentage</option>
                                <option value="fixed" <?php if($promotion['discount_type'] == 'fixed') echo 'selected'; ?>>Fixed Amount</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="discount_value" class="form-label">Discount Value</label>
                            <input type="number" class="form-control" id="discount_value" name="discount_value" step="0.01" value="<?php echo htmlspecialchars($promotion['discount_value']); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="start_date" class="form-label">Start Date</label>
                            <input type="datetime-local" class="form-control" id="start_date" name="start_date" value="<?php echo date('Y-m-d\TH:i', strtotime($promotion['start_date'])); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="end_date" class="form-label">End Date</label>
                            <input type="datetime-local" class="form-control" id="end_date" name="end_date" value="<?php echo date('Y-m-d\TH:i', strtotime($promotion['end_date'])); ?>" required>
                        </div>
                        <div class="d-grid gap-2 d-md-flex justify-content-md-end mt-4">
                            <a href="admin_marketing-coupons.php" class="btn btn-secondary me-md-2">Cancel</a>
                            <button type="submit" name="update_promotion" class="btn btn-primary">Update Promotion</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>

<?php
// Include the footer file.
require_once 'includes/footer.php';
?>
