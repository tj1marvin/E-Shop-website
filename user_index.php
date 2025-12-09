<?php
// Include the header file, which also handles session, database connection, and user info
include 'includes/user_header.php';

// Pagination variables
$products_per_page = 8;
$current_page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($current_page - 1) * $products_per_page;

// Count total products for pagination
$total_products_sql = "SELECT COUNT(*) FROM products";
$total_products_result = $conn->query($total_products_sql);
$total_products = $total_products_result->fetch_row()[0];
$total_pages = ceil($total_products / $products_per_page);

?>

        <!-- Section-->
        <section class="py-5">
            <div class="container px-4 px-lg-5 mt-5">
                <!-- User Dashboard and Info -->
                <div class="row mb-5">
                    <div class="col-lg-12">
                        <h2>Your Account</h2>
                        <div class="card p-4">
                            <div class="row">
                                <div class="col-md-3 text-center">
                                    <img src="<?php echo htmlspecialchars($profile_pic); ?>" alt="Profile Picture" class="img-fluid rounded-circle mb-3" style="width: 150px; height: 150px; object-fit: cover;">
                                    <h5><?php echo $user_first_name; ?></h5>
                                    <small class="text-muted">@<?php echo htmlspecialchars($username); ?></small>
                                </div>
                                <div class="col-md-9">
                                    <h4>Account Overview</h4>
                                    <p>Here you can view your recent orders, manage your profile, and update your account settings.</p>
                                    <div class="d-flex flex-wrap gap-3">
                                        <a href="user_orders.php" class="btn btn-warning rounded-pill px-4">My Orders</a>
                                        <a href="user_profile.php" class="btn btn-secondary rounded-pill px-4">Edit Profile</a>
                                        <a href="user_Wishlist.php" class="btn btn-secondary rounded-pill px-4">My Wishlist</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <h2>Popular Products</h2>
                <div class="row gx-4 gx-lg-5 row-cols-2 row-cols-md-3 row-cols-xl-4 justify-content-center">
                    <?php
                    // Fetch products from the database with pagination
                    $products_sql = "SELECT product_id, name, price, image, sale_price FROM products ORDER BY product_id DESC LIMIT $products_per_page OFFSET $offset";
                    $products_result = $conn->query($products_sql);
                    
                    if ($products_result) { // Check if query was successful
                        if ($products_result->num_rows > 0) {
                            // Output data of each row
                            while($row = $products_result->fetch_assoc()) {
                                $product_id = htmlspecialchars($row['product_id']);
                                $product_name = htmlspecialchars($row['name']);
                                $product_price = htmlspecialchars($row['price']);
                                $product_image = htmlspecialchars($row['image']);
                                $sale_price = $row['sale_price'];
                                ?>
                                <div class="col mb-5">
                                    <div class="card h-100">
                                        <?php if ($sale_price !== null) : ?>
                                            <!-- Sale badge-->
                                            <div class="badge bg-dark text-white position-absolute" style="top: 0.5rem; right: 0.5rem">Sale</div>
                                        <?php endif; ?>
                                        <!-- Product image-->
                                        <a href="user_product_detail.php?id=<?php echo $product_id; ?>">
                                            <img class="card-img-top" src="<?php echo $product_image; ?>" alt="<?php echo $product_name; ?>" />
                                        </a>
                                        <!-- Product details-->
                                        <div class="card-body p-4">
                                            <div class="text-center">
                                                <!-- Product name-->
                                                <h5 class="fw-bolder"><?php echo $product_name; ?></h5>
                                                <!-- Product price-->
                                                <?php if ($sale_price !== null) : ?>
                                                    <span class="text-muted text-decoration-line-through">$<?php echo $product_price; ?></span>
                                                    $<?php echo htmlspecialchars($sale_price); ?>
                                                <?php else : ?>
                                                    $<?php echo $product_price; ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                        <?php
                            }
                        } else {
                            echo "<p class='text-center'>No products available yet.</p>";
                        }
                    } else {
                        // Handle query execution error
                        echo "<p class='text-center'>Error fetching products: " . $conn->error . "</p>";
                    }
                    ?>
                </div>

                <!-- Pagination links -->
                <nav aria-label="Product pagination">
                    <ul class="pagination justify-content-center">
                        <!-- Previous page link -->
                        <li class="page-item <?php echo ($current_page <= 1) ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $current_page - 1; ?>" tabindex="-1" aria-disabled="true">Previous</a>
                        </li>
                        
                        <!-- Page number links -->
                        <?php for ($i = 1; $i <= $total_pages; $i++) : ?>
                            <li class="page-item <?php echo ($i == $current_page) ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                        
                        <!-- Next page link -->
                        <li class="page-item <?php echo ($current_page >= $total_pages) ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $current_page + 1; ?>">Next</a>
                        </li>
                    </ul>
                </nav>
            </div>
        </section>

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
// Close the database connection at the very end of the script
$conn->close();
?>
