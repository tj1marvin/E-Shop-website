<?php
// Start the session if it hasn't been started yet
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include the database connection file
require_once 'db_connection.php';

// Check if the user is logged in. If not, redirect to the login page.
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Handle form submissions to manage the wishlist
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Handle adding selected products from the wishlist to the cart
    if (isset($_POST['add_selected_to_cart']) && isset($_POST['selected_products'])) {
        $selected_products = $_POST['selected_products'];
        $added_count = 0;

        foreach ($selected_products as $product_id) {
            $product_id = intval($product_id);
            if ($product_id > 0) {
                // Add the product to the cart session, with a default quantity of 1
                $_SESSION['cart'][$product_id] = isset($_SESSION['cart'][$product_id]) ? $_SESSION['cart'][$product_id] + 1 : 1;
                $added_count++;

                // Remove the item from the wishlist after adding it to the cart
                $sql_delete = "DELETE FROM wishlist WHERE user_id = ? AND product_id = ?";
                $stmt_delete = $conn->prepare($sql_delete);
                if ($stmt_delete) {
                    $stmt_delete->bind_param("ii", $user_id, $product_id);
                    $stmt_delete->execute();
                    $stmt_delete->close();
                }
            }
        }
        
        if ($added_count > 0) {
             $_SESSION['success_message'] = "Successfully added " . $added_count . " product(s) to your cart!";
        } else {
             $_SESSION['error_message'] = "No products were selected to be added to the cart.";
        }
    }

    // Handle removing selected products from the wishlist
    if (isset($_POST['remove_selected_from_wishlist']) && isset($_POST['selected_products'])) {
        $selected_products = $_POST['selected_products'];
        $removed_count = 0;

        // Create a string of placeholders for the IN clause
        $placeholders = implode(',', array_fill(0, count($selected_products), '?'));

        $sql_delete = "DELETE FROM wishlist WHERE user_id = ? AND product_id IN ($placeholders)";
        $stmt_delete = $conn->prepare($sql_delete);

        // Bind the user_id and then the product IDs
        if ($stmt_delete) {
            $types = "i" . str_repeat("i", count($selected_products));
            $params = array_merge([$types, $user_id], $selected_products);
            $stmt_delete->bind_param(...$params);

            if ($stmt_delete->execute()) {
                $removed_count = $stmt_delete->affected_rows;
                $_SESSION['success_message'] = "Successfully removed " . $removed_count . " product(s) from your wishlist.";
            } else {
                $_SESSION['error_message'] = "Failed to remove products. Please try again.";
            }
            $stmt_delete->close();
        } else {
            $_SESSION['error_message'] = "Database error. Failed to prepare statement.";
        }
    }


    // Handle adding a single product from wishlist to cart
    if (isset($_POST['add_to_cart_single'])) {
        $product_id = intval($_POST['product_id']);
        
        // Add the product to the cart session, with a default quantity of 1
        $_SESSION['cart'][$product_id] = isset($_SESSION['cart'][$product_id]) ? $_SESSION['cart'][$product_id] + 1 : 1;
        $_SESSION['success_message'] = "Product added to your cart!";

        // Optionally, remove the item from the wishlist after adding it to the cart
        $sql = "DELETE FROM wishlist WHERE user_id = ? AND product_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $user_id, $product_id);
        $stmt->execute();
        $stmt->close();
    }

    // Handle removing a single product from the wishlist
    if (isset($_POST['remove_from_wishlist_single'])) {
        $product_id = intval($_POST['product_id']);

        $sql = "DELETE FROM wishlist WHERE user_id = ? AND product_id = ?";
        $stmt = $conn->prepare($sql);
        
        if ($stmt) {
            $stmt->bind_param("ii", $user_id, $product_id);
            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Product removed from your wishlist.";
            } else {
                $_SESSION['error_message'] = "Failed to remove product. Please try again.";
            }
            $stmt->close();
        } else {
            $_SESSION['error_message'] = "Database error. Failed to prepare statement.";
        }
    }

    // Redirect to prevent form resubmission on page refresh
    header("Location: user_wishlist.php");
    exit();
}

// --- Fetch the user's wishlist items from the database ---
$wishlist_items = [];
$sql = "SELECT p.product_id, p.name, p.price, p.sale_price, p.image 
        FROM wishlist w
        JOIN products p ON w.product_id = p.product_id
        WHERE w.user_id = ?";
        
$stmt = $conn->prepare($sql);

if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $wishlist_items[] = $row;
        }
    }
    $stmt->close();
} else {
    $_SESSION['error_message'] = "Failed to retrieve wishlist items from the database.";
}

// Include the user header file
include 'includes/user_header.php';
?>

<div class="container py-5">
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2 class="mb-0">My Wishlist</h2>
            </div>
            
            <?php
            // Display success and error messages
            if (isset($_SESSION['success_message'])) {
                echo '<div class="alert alert-success alert-dismissible fade show rounded" role="alert">' . $_SESSION['success_message'] . '
                      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                      </div>';
                unset($_SESSION['success_message']);
            }
            
            if (isset($_SESSION['error_message'])) {
                echo '<div class="alert alert-danger alert-dismissible fade show rounded" role="alert">' . $_SESSION['error_message'] . '
                      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                      </div>';
                unset($_SESSION['error_message']);
            }
            ?>

            <?php if (empty($wishlist_items)) : ?>
                <div class="alert alert-warning rounded" role="alert">
                    Your wishlist is empty.
                </div>
            <?php else : ?>
                <form method="POST" action="user_wishlist.php">
                    <?php foreach ($wishlist_items as $item) : ?>
                        <div class="card p-4 mb-4 rounded-3 shadow-sm">
                            <div class="d-flex align-items-center">
                                <!-- Checkbox for selection -->
                                <div class="form-check me-4">
                                    <input class="form-check-input" type="checkbox" name="selected_products[]" value="<?php echo $item['product_id']; ?>" id="product_<?php echo $item['product_id']; ?>" style="width: 25px; height: 25px;">
                                </div>
                                <img src="<?php echo htmlspecialchars($item['image']); ?>" class="img-fluid rounded-3 me-4" alt="<?php echo htmlspecialchars($item['name']); ?>" style="width: 80px; height: 80px; object-fit: cover;">
                                <div class="flex-grow-1">
                                    <h6 class="mb-0"><?php echo htmlspecialchars($item['name']); ?></h6>
                                    <small class="text-muted d-block">By Brand Name</small>
                                    <div class="d-flex align-items-center mt-1">
                                        <h6 class="mb-0">
                                            <?php if ($item['sale_price'] !== null) : ?>
                                                <span class="text-decoration-line-through text-muted me-2">$<?php echo htmlspecialchars(number_format($item['price'], 2)); ?></span>
                                                <span class="text-primary fw-bold">$<?php echo htmlspecialchars(number_format($item['sale_price'], 2)); ?></span>
                                            <?php else : ?>
                                                <span class="fw-bold">$<?php echo htmlspecialchars(number_format($item['price'], 2)); ?></span>
                                            <?php endif; ?>
                                        </h6>
                                    </div>
                                </div>
                                <div class="text-end ms-auto">
                                    <button class="btn btn-warning rounded-pill px-4 mb-2" type="submit" name="add_to_cart_single" value="<?php echo $item['product_id']; ?>">
                                        <i class="bi bi-cart-plus me-1"></i> Add to Cart
                                    </button>
                                    <button class="btn btn-outline-danger rounded-pill px-4" type="submit" name="remove_from_wishlist_single" value="<?php echo $item['product_id']; ?>">
                                        <i class="bi bi-trash me-1"></i> Remove
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <!-- Action buttons for selected items -->
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <button class="btn btn-primary rounded-pill px-4" type="submit" name="add_selected_to_cart">
                             <i class="bi bi-cart-plus me-1"></i> Add Selected to Cart
                        </button>
                        <button class="btn btn-danger rounded-pill px-4" type="submit" name="remove_selected_from_wishlist">
                            <i class="bi bi-trash me-1"></i> Remove Selected
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
   <!-- Floating Cart Button -->
        <div class="fixed-bottom p-4">
            <div class="d-flex justify-content-end">
                <a href="user_cart.php" class="btn btn-dark btn-lg rounded-circle shadow-lg d-flex align-items-center justify-content-center" style="width: 60px; height: 60px;">
                    <i class="bi-cart-fill fs-4"></i>
                     <span > <?php echo $cart_count; ?></span>
                </a>
            </div>
        </div>

<?php
// Include the footer file
include 'includes/user_footer.php';
$conn->close();
?>
