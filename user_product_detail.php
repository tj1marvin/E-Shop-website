<?php
// Start the session at the very top, ensuring headers are not yet sent.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// NOTE: We rely on 'includes/user_header.php' to eventually include 'db_connection.php' 
// and define $conn. We cannot use $conn here, so the POST block must be session-only 
// (which it currently is for cart logic).

// --- 1. Handle "Add to Cart" or "Buy Now" form submission ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    $product_id_to_add = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;
    $quantity = isset($_POST['quantity']) ? intval($_POST['quantity']) : 1;
    
    // Default redirect location (back to the current product page)
    $redirect_url = "user_product_detail.php?id=" . $product_id_to_add;

    // Check if the user is logged in
    if (!isset($_SESSION['user_id'])) {
        $_SESSION['error_message'] = "Please log in to add items to your cart.";
        header("Location: login.php");
        exit();
    }

    // Process cart addition
    if ($product_id_to_add > 0 && $quantity > 0) {
        
        // Initialize the cart in the session if it doesn't exist
        if (!isset($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }

        // Add or update the product quantity in the cart session
        if (isset($_SESSION['cart'][$product_id_to_add])) {
            $_SESSION['cart'][$product_id_to_add] += $quantity;
        } else {
            $_SESSION['cart'][$product_id_to_add] = $quantity;
        }

        // Check if the "Buy Now" button was clicked (Buy Now immediately redirects to cart)
        if (isset($_POST['buy_now'])) {
            $_SESSION['success_message'] = "Product added to cart! Redirecting to checkout.";
            $redirect_url = "user_cart.php";
        } else {
            // Must have been 'Add to Cart', so redirect back to product page
            $_SESSION['success_message'] = "Product added to cart!";
        }
    } else {
        $_SESSION['error_message'] = "Invalid product or quantity.";
    }

    // Final redirection to prevent form resubmission on refresh
    header("Location: " . $redirect_url);
    exit();
}
// --- END POST HANDLING ---

// Include the header file, which also handles session, database connection, and user info
// This is now safe because all redirects have already been attempted.
include 'includes/user_header.php';

// Check if a product ID is provided in the URL
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    // If no ID or an invalid ID is provided, redirect to the dashboard
    header("Location: user_dashboard.php");
    exit();
}

// Sanitize the product ID to prevent SQL injection
$product_id = intval($_GET['id']);

// Fetch the specific product from the database
$stmt = $conn->prepare("SELECT product_id, name, description, price, image, sale_price FROM products WHERE product_id = ?");
$stmt->bind_param("i", $product_id);
$stmt->execute();
$result = $stmt->get_result();
$product = $result->fetch_assoc();
$stmt->close();

// Check if a product was found
if (!$product) {
    echo "<div class='container py-5'><div class='alert alert-warning rounded'>Product not found.</div></div>";
    include 'includes/user_footer.php';
    exit();
}

// Check if the product is already in the user's wishlist
$is_in_wishlist = false;
if (isset($_SESSION['user_id'])) {
    $wishlist_sql = "SELECT * FROM wishlist WHERE user_id = ? AND product_id = ?";
    $wishlist_stmt = $conn->prepare($wishlist_sql);
    $wishlist_stmt->bind_param("ii", $_SESSION['user_id'], $product_id);
    $wishlist_stmt->execute();
    $wishlist_result = $wishlist_stmt->get_result();
    if ($wishlist_result->num_rows > 0) {
        $is_in_wishlist = true;
    }
}

$product_name = htmlspecialchars($product['name']);
$product_description = htmlspecialchars($product['description']);
$product_price = htmlspecialchars($product['price']);
$product_image = htmlspecialchars($product['image']);
$sale_price = $product['sale_price'];

// Fetch a few related products, excluding the current one
$related_products = [];
$related_sql = "SELECT product_id, name, description, price, image, sale_price FROM products WHERE product_id != ? ORDER BY RAND() LIMIT 4";
$stmt_related = $conn->prepare($related_sql);
$stmt_related->bind_param("i", $product_id);
$stmt_related->execute();
$related_result = $stmt_related->get_result();
while ($row = $related_result->fetch_assoc()) {
    $related_products[] = $row;
}
$stmt_related->close();

?>

<style>
.wishlist-btn {
    font-size: 1.5rem;
    cursor: pointer;
    color: #ced4da;
    transition: color 0.3s ease;
}

.wishlist-btn.active {
    color: #dc3545; /* Red for active state */
}

.wishlist-btn:hover {
    color: #dc3545;
}

#status-message {
    position: fixed;
    top: 20px;
    right: 20px;
    z-index: 1050;
    transition: opacity 0.5s ease-in-out;
}
</style>

<div class="container py-5">
    <div class="row">
        <div class="col-12">
            <!-- Display success and error messages -->
            <?php
            // The logic to display messages from $_SESSION is kept below the header, as it involves output.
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

            <div class="card p-4 mb-4 rounded-3 shadow-sm">
                <div class="row gx-4 gx-lg-5 align-items-center">
                    <div class="col-md-6">
                        <img class="img-fluid rounded-3 mb-5 mb-md-0" src="<?php echo $product_image; ?>" alt="<?php echo $product_name; ?>" />
                    </div>
                    <div class="col-md-6">
                        <h1 class="display-5 fw-bolder"><?php echo $product_name; ?></h1>
                        <div class="fs-5 mb-5">
                            <?php if ($sale_price !== null) : ?>
                                <span class="text-muted text-decoration-line-through">$<?php echo $product_price; ?></span>
                                <span class="ms-2">$<?php echo $sale_price; ?></span>
                            <?php else : ?>
                                <span>$<?php echo $product_price; ?></span>
                            <?php endif; ?>
                        </div>
                        <p class="lead"><?php echo $product_description; ?></p>
                        <!-- Form action removed query string as it's handled via POST and hidden input -->
                        <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="POST" class="d-flex align-items-center">
                            <input class="form-control text-center me-3 rounded-pill" id="inputQuantity" name="quantity" type="number" value="1" min="1" style="max-width: 5rem" />
                            <input type="hidden" name="product_id" value="<?php echo $product_id; ?>" />
                            
                            <!-- Buttons for Add to Cart and Buy Now -->
                            <div class="d-flex me-3">
                                <button class="btn btn-outline-dark me-2 rounded-pill px-4" name="add_to_cart" type="submit">
                                    <i class="bi-cart-fill me-1"></i>
                                    Add to cart
                                </button>
                                <button class="btn btn-dark rounded-pill px-4" name="buy_now" type="submit">
                                    <i class="bi-bag-check me-1"></i>
                                    Buy Now
                                </button>
                            </div>

                            <!-- Wishlist button -->
                            <span id="wishlist-btn" class="wishlist-btn <?php echo $is_in_wishlist ? 'active' : ''; ?>"
                                data-product-id="<?php echo $product_id; ?>"
                                data-is-in-wishlist="<?php echo $is_in_wishlist ? 'true' : 'false'; ?>">
                                <i class="bi <?php echo $is_in_wishlist ? 'bi-heart-fill' : 'bi-heart'; ?>"></i>
                            </span>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Toast message for status updates -->
<div id="status-message" class="toast align-items-center text-white bg-success border-0 rounded" role="alert" aria-live="assertive" aria-atomic="true">
    <div class="d-flex">
        <div id="status-text" class="toast-body"></div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
    </div>
</div>


<!-- Related items section-->
<?php if (!empty($related_products)) : ?>
    <section class="py-5 bg-light">
        <div class="container px-4 px-lg-5 mt-5">
            <h2 class="fw-bolder mb-4">Related products</h2>
            <div class="row gx-4 gx-lg-5 row-cols-2 row-cols-md-3 row-cols-xl-4 justify-content-center">
                <?php foreach ($related_products as $related_product) : ?>
                    <div class="col mb-5">
                        <div class="card h-100 rounded-3 shadow-sm">
                            <!-- Product image-->
                            <a href="user_product_detail.php?id=<?php echo htmlspecialchars($related_product['product_id']); ?>">
                                <img class="card-img-top rounded-3" src="<?php echo htmlspecialchars($related_product['image']); ?>" alt="<?php echo htmlspecialchars($related_product['name']); ?>" />
                            </a>
                            <!-- Product details-->
                            <div class="card-body p-4">
                                <div class="text-center">
                                    <!-- Product name-->
                                    <h5 class="fw-bolder"><?php echo htmlspecialchars($related_product['name']); ?></h5>
                                    <!-- Product price-->
                                    <?php if ($related_product['sale_price'] !== null) : ?>
                                        <span class="text-muted text-decoration-line-through me-2">$<?php echo htmlspecialchars($related_product['price']); ?></span>
                                        $<?php echo htmlspecialchars($related_product['sale_price']); ?>
                                    <?php else : ?>
                                        $<?php echo htmlspecialchars($related_product['price']); ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <!-- Product actions-->
                            <div class="card-footer p-4 pt-0 border-top-0 bg-transparent">
                                <div class="text-center d-flex justify-content-between">
                                    <a class="btn btn-outline-dark rounded-pill px-4 mt-auto" href="user_product_detail.php?id=<?php echo htmlspecialchars($related_product['product_id']); ?>">View Details</a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>

<?php
// Include the footer file
include 'includes/user_footer.php';
$conn->close();
?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const wishlistBtn = document.getElementById('wishlist-btn');
    const statusToast = document.getElementById('status-message');
    const statusText = document.getElementById('status-text');

    if (wishlistBtn) {
        wishlistBtn.addEventListener('click', function() {
            // Check if user is logged in before making AJAX call
            // Since we can't check PHP session state directly in JS,
            // we'll rely on the server response, but a quick client-side check is better 
            // if you have a JS variable indicating login status. Assuming for now, the PHP redirect is enough.

            const productId = this.dataset.productId;
            const isInWishlist = this.dataset.isInWishlist === 'true';

            // Send an AJAX request to the server
            fetch('user_add_to_wishlist.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `product_id=${productId}&action=${isInWishlist ? 'remove' : 'add'}`
            })
            .then(response => {
                // Ensure the response is ok before trying to parse JSON
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                // *** This is the line likely failing if the PHP output is corrupted ***
                return response.json(); 
            })
            .then(data => {
                // Update the UI based on the response
                if (data.success) {
                    if (data.action === 'added') {
                        wishlistBtn.dataset.isInWishlist = 'true';
                        wishlistBtn.querySelector('i').classList.remove('bi-heart');
                        wishlistBtn.querySelector('i').classList.add('bi-heart-fill');
                        statusToast.classList.remove('bg-danger');
                        statusToast.classList.add('bg-success');
                    } else if (data.action === 'removed') {
                        wishlistBtn.dataset.isInWishlist = 'false';
                        wishlistBtn.querySelector('i').classList.remove('bi-heart-fill');
                        wishlistBtn.querySelector('i').classList.add('bi-heart');
                        statusToast.classList.remove('bg-success');
                        statusToast.classList.add('bg-danger');
                    }
                    // Show a toast message with the server's response
                    statusText.textContent = data.message;
                    const toast = new bootstrap.Toast(statusToast, {
                        delay: 3000
                    });
                    toast.show();
                } else {
                    // Handle failure (e.g., if user wasn't logged in when making the request)
                    statusText.textContent = data.message || "Action failed.";
                    statusToast.classList.remove('bg-success');
                    statusToast.classList.add('bg-danger');
                    const toast = new bootstrap.Toast(statusToast, {
                        delay: 3000
                    });
                    toast.show();
                }
            })
            .catch(error => {
                // Log the error for detailed debugging
                console.error('Wishlist AJAX Error (Likely Corrupted JSON):', error); 
                statusText.textContent = "An error occurred. Please try again.";
                statusToast.classList.remove('bg-success');
                statusToast.classList.add('bg-danger');
                const toast = new bootstrap.Toast(statusToast, {
                    delay: 3000
                });
                toast.show();
            });
        });
    }
});
</script>
