<?php
// Include the header file, which handles authentication and the database connection.
require_once 'includes/header.php';

// Check if a form has been submitted for adding a new category.
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_category'])) {
    // Sanitize and get the category name from the form
    $category_name = trim($_POST['category_name']);

    // Check if the category name is not empty
    if (!empty($category_name)) {
        // Use a prepared statement to securely insert the new category
        $stmt = $conn->prepare("INSERT INTO categories (name) VALUES (?)");
        $stmt->bind_param("s", $category_name);

        if ($stmt->execute()) {
            // Success message
            $_SESSION['message'] = "Category added successfully!";
            $_SESSION['msg_type'] = "success";
        } else {
            // Error message
            $_SESSION['message'] = "Error adding category: " . $stmt->error;
            $_SESSION['msg_type'] = "danger";
        }
        $stmt->close();
    } else {
        $_SESSION['message'] = "Category name cannot be empty.";
        $_SESSION['msg_type'] = "warning";
    }
}

// Check for a delete request
if (isset($_GET['delete'])) {
    // Get the category ID to delete.
    $id = $_GET['delete'];

    // Use a prepared statement to securely delete the category
    $stmt = $conn->prepare("DELETE FROM categories WHERE category_id = ?");
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        $_SESSION['message'] = "Category deleted successfully!";
        $_SESSION['msg_type'] = "success";
    } else {
        $_SESSION['message'] = "Error deleting category: " . $stmt->error;
        $_SESSION['msg_type'] = "danger";
    }
    $stmt->close();
}

// Check for an edit/update request
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_category'])) {
    // Get and sanitize the new category name and ID.
    $id = $_POST['category_id'];
    $new_name = trim($_POST['new_category_name']);

    if (!empty($new_name)) {
        // Use a prepared statement to securely update the category
        $stmt = $conn->prepare("UPDATE categories SET name = ? WHERE category_id = ?");
        $stmt->bind_param("si", $new_name, $id);

        if ($stmt->execute()) {
            $_SESSION['message'] = "Category updated successfully!";
            $_SESSION['msg_type'] = "success";
        } else {
            $_SESSION['message'] = "Error updating category: " . $stmt->error;
            $_SESSION['msg_type'] = "danger";
        }
        $stmt->close();
    } else {
        $_SESSION['message'] = "New category name cannot be empty.";
        $_SESSION['msg_type'] = "warning";
    }
}

// Fetch all categories from the database for display
$sql = "SELECT category_id, name FROM categories ORDER BY name ASC";
$result = $conn->query($sql);

// Check if the query was successful before proceeding
if ($result) {
?>

<main class="container py-4">
    <div class="row">
        <div class="col-md-10 mx-auto">
            <h2 class="mb-4 text-center">Manage Categories</h2>
            <?php
            // Display session messages
            if (isset($_SESSION['message'])) {
                echo "<div class='alert alert-" . $_SESSION['msg_type'] . "'>" . $_SESSION['message'] . "</div>";
                unset($_SESSION['message']);
                unset($_SESSION['msg_type']);
            }
            ?>
        </div>
    </div>
    
    <!-- Add New Category Form -->
    <div class="row mb-4">
        <div class="col-md-10 mx-auto">
            <div class="card shadow">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Add New Category</h5>
                </div>
                <div class="card-body">
                    <form action="admin_categories.php" method="POST">
                        <div class="input-group">
                            <input type="text" class="form-control" name="category_name" placeholder="Enter category name" required>
                            <button class="btn btn-primary" type="submit" name="add_category">Add</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Existing Categories Grid -->
    <div class="row">
        <div class="col-md-10 mx-auto">
            <h3 class="mb-3">Existing Categories</h3>
            <?php if ($result->num_rows > 0): ?>
                <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 g-4">
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <div class="col">
                            <div class="card h-100 shadow-sm border-0">
                                <div class="card-body d-flex flex-column">
                                    <h5 class="card-title text-center mb-3">
                                        <?php echo htmlspecialchars($row['name']); ?>
                                    </h5>
                                    <!-- Edit and Delete Buttons -->
                                    <div class="mt-auto d-flex justify-content-center">
                                        <!-- Form for updating the category -->
                                        <form action="admin_categories.php" method="POST" class="d-flex align-items-center me-2">
                                            <input type="hidden" name="category_id" value="<?php echo htmlspecialchars($row['category_id']); ?>">
                                            <input type="text" class="form-control form-control-sm me-2" name="new_category_name" value="<?php echo htmlspecialchars($row['name']); ?>" required style="max-width: 150px;">
                                            <button type="submit" name="update_category" class="btn btn-sm btn-success">
                                                <i class="bi bi-pencil-square"></i> Update
                                            </button>
                                        </form>
                                        <!-- Delete button -->
                                        <a href="admin_categories.php?delete=<?php echo htmlspecialchars($row['category_id']); ?>" 
                                           class="btn btn-sm btn-danger"
                                           onclick="return confirm('Are you sure you want to delete this category?');">
                                            <i class="bi bi-trash"></i> Delete
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            <?php else: ?>
                <p class="text-center">No categories found.</p>
            <?php endif; ?>
        </div>
    </div>
</main>

<?php
} else {
    // If the query failed, show an error message.
    echo "<div class='alert alert-danger text-center'><strong>Error:</strong> Failed to fetch categories. Please ensure the `categories` table exists in your database.</div>";
    echo "<p class='text-center mt-3'>Database Error: " . $conn->error . "</p>";
}

// Include the footer file
require_once 'includes/footer.php';
?>
