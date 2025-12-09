<?php
// Include the header, which handles session and database connection
include 'includes/user_header.php';

// Check if a search query exists
$search_query = isset($_GET['search_query']) ? $_GET['search_query'] : '';
$product_found = false;

?>

<!-- Section to display search results -->
<section class="py-5">
    <div class="container px-4 px-lg-5 mt-5">
        <h2>Search Results for "<?php echo htmlspecialchars($search_query); ?>"</h2>
        <div class="row gx-4 gx-lg-5 row-cols-2 row-cols-md-3 row-cols-xl-4 justify-content-center">
            <?php
            // Only perform a search if the query is not empty
            if (!empty($search_query)) {
                // Use a prepared statement to search for products
                $sql = "SELECT product_id, name, price, image, sale_price FROM products WHERE name LIKE ? OR description LIKE ? ORDER BY name ASC";
                $stmt = $conn->prepare($sql);
                $search_param = '%' . $search_query . '%';
                $stmt->bind_param("ss", $search_param, $search_param);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows > 0) {
                    $product_found = true;
                    while($row = $result->fetch_assoc()) {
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
                }
                $stmt->close();
            }

            if (!$product_found) {
                echo "<div class='col-12 text-center'><p>No products found matching your search.</p></div>";
            }
            ?>
        </div>
    </div>
</section>

<?php
// Include the footer file
include 'includes/user_footer.php';
// Close the database connection
$conn->close();
?>
