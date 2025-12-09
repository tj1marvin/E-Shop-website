<?php
// Include the header file, which handles authentication and the database connection.
require_once 'includes/header.php';

// Check if the database connection is valid before proceeding.
if (!isset($conn) || $conn->connect_error) {
    die("Error: Database connection failed. Please check your 'includes/header.php' file.");
}

$message = '';
$msg_type = '';
$promotion = null;

// --- PHP Logic for Handling Promotion Editing ---

// Check for the promotion ID in the URL.
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    // Redirect back to the main promotions page if no valid ID is provided.
    header("Location: admin_marketing-promotions.php");
    exit();
}

$promotion_id = $_GET['id'];

// Handle form submission for updating the promotion.
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_promotion'])) {
    $promotion_code = $_POST['promotion_code'];
    $description = $_POST['description'];
    $discount_type = $_POST['discount_type'];
    $discount_value = $_POST['discount_value'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];

    // Basic server-side validation.
    if (empty($promotion_code) || empty($description) || empty($discount_value) || empty($start_date) || empty($end_date)) {
        $message = "All fields are required.";
        $msg_type = "danger";
    } else {
        // Use a prepared statement for the update query.
        $sql = "UPDATE promotions SET promotion_code = ?, description = ?, discount_type = ?, discount_value = ?, start_date = ?, end_date = ? WHERE id = ?";
        $stmt = $conn->prepare($sql);
        
        if ($stmt) {
            $stmt->bind_param("sssdssi", $promotion_code, $description, $discount_type, $discount_value, $start_date, $end_date, $promotion_id);
            if ($stmt->execute()) {
                $message = "Promotion updated successfully!";
                $msg_type = "success";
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

// Fetch the promotion data to populate the form.
$sql = "SELECT * FROM promotions WHERE id = ?";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("i", $promotion_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $promotion = $result->fetch_assoc();
    } else {
        $message = "Promotion not found.";
        $msg_type = "warning";
    }
    $stmt->close();
} else {
    $message = "Database error: " . $conn->error;
    $msg_type = "danger";
}

?>

<!-- Main content container -->
<main class="container py-4">
    <div class="row">
        <div class="col-12 text-center mb-4">
            <h2 class="display-5">Edit Promotion</h2>
            <p class="lead">Update the details for an existing promotion.</p>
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

    <div class="row justify-content-center">
        <div class="col-lg-7">
            <?php if ($promotion): ?>
                <div class="card shadow rounded-4 border-0">
                    <div class="card-header bg-info text-white text-center rounded-top-4">
                        <h5 class="mb-0">Editing: <?php echo htmlspecialchars($promotion['promotion_code']); ?></h5>
                    </div>
                    <div class="card-body">
                        <form action="admin_marketing-promotions-edit.php?id=<?php echo htmlspecialchars($promotion['id']); ?>" method="POST">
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
                                    <option value="percentage" <?php echo $promotion['discount_type'] === 'percentage' ? 'selected' : ''; ?>>Percentage</option>
                                    <option value="fixed" <?php echo $promotion['discount_type'] === 'fixed' ? 'selected' : ''; ?>>Fixed Amount</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="discount_value" class="form-label">Discount Value</label>
                                <input type="number" class="form-control" id="discount_value" name="discount_value" step="0.01" value="<?php echo htmlspecialchars($promotion['discount_value']); ?>" required>
                            </div>
                            <div class="mb-3">
                                <label for="start_date" class="form-label">Start Date</label>
                                <input type="datetime-local" class="form-control" id="start_date" name="start_date" value="<?php echo htmlspecialchars(str_replace(' ', 'T', $promotion['start_date'])); ?>" required>
                            </div>
                            <div class="mb-3">
                                <label for="end_date" class="form-label">End Date</label>
                                <input type="datetime-local" class="form-control" id="end_date" name="end_date" value="<?php echo htmlspecialchars(str_replace(' ', 'T', $promotion['end_date'])); ?>" required>
                            </div>
                            <div class="d-grid gap-2">
                                <button type="submit" name="update_promotion" class="btn btn-info btn-lg">Update Promotion</button>
                                <a href="admin_marketing-promotions.php" class="btn btn-secondary btn-lg">Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-warning text-center" role="alert">
                    <h4 class="alert-heading">Promotion Not Found!</h4>
                    <p>The promotion you are trying to edit does not exist.</p>
                    <a href="admin_marketing-promotions.php" class="btn btn-secondary mt-2">Go Back to Promotions</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<?php
// Include the footer file
require_once 'includes/footer.php';
?>
