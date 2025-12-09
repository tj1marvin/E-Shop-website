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

// Handle AJAX POST requests for quantity updates
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] === 'update_quantity') {
    $product_id = intval($_POST['product_id']);
    $new_quantity = intval($_POST['quantity']);

    if ($new_quantity > 0) {
        $_SESSION['cart'][$product_id] = $new_quantity;
    } else {
        unset($_SESSION['cart'][$product_id]);
    }
    
    // Recalculate cart total
    $cart_total = 0;
    $cart_products = [];
    if (!empty($_SESSION['cart'])) {
        $product_ids_in_cart = array_keys($_SESSION['cart']);
        $placeholders = implode(',', array_fill(0, count($product_ids_in_cart), '?'));
        $sql = "SELECT product_id, price, sale_price FROM products WHERE product_id IN ($placeholders)";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $types = str_repeat('i', count($product_ids_in_cart));
            $stmt->bind_param($types, ...$product_ids_in_cart);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result) {
                while ($product = $result->fetch_assoc()) {
                    $product_id = $product['product_id'];
                    $quantity = $_SESSION['cart'][$product_id];
                    $price = $product['sale_price'] !== null ? $product['sale_price'] : $product['price'];
                    $subtotal = $price * $quantity;
                    $cart_total += $subtotal;
                    $cart_products[$product_id] = [
                        'subtotal' => $subtotal,
                        'quantity' => $quantity
                    ];
                }
            }
            $stmt->close();
        }
    }

    // Send JSON response
    header('Content-Type: application/json');
    echo json_encode([
        'cart_total' => number_format($cart_total, 2),
        'products' => $cart_products
    ]);
    exit();
}

// Handle form submissions for checkout or immediate buy
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // --- Handle immediate "Buy Now" logic for a single product ---
    if (isset($_POST['buy_now'])) {
        $product_id = intval($_POST['product_id']);
        $quantity = intval($_POST['quantity']);
        
        if ($quantity <= 0) {
            $_SESSION['error_message'] = "Quantity must be at least 1.";
            header("Location: user_cart.php");
            exit();
        }

        // Start a database transaction
        $conn->begin_transaction();
        try {
            // Get product price
            $sql_price = "SELECT price, sale_price FROM products WHERE product_id = ?";
            $stmt_price = $conn->prepare($sql_price);
            $stmt_price->bind_param("i", $product_id);
            $stmt_price->execute();
            $result_price = $stmt_price->get_result();
            $product_info = $result_price->fetch_assoc();
            $price = $product_info['sale_price'] !== null ? $product_info['sale_price'] : $product_info['price'];
            $total_amount = $price * $quantity;

            // Insert a new order
            $user_id = $_SESSION['user_id'];
            $status = 'Pending';
            $sql_order = "INSERT INTO orders (user_id, total_amount, status) VALUES (?, ?, ?)";
            $stmt_order = $conn->prepare($sql_order);
            $stmt_order->bind_param("ids", $user_id, $total_amount, $status);
            $stmt_order->execute();
            $order_id = $stmt_order->insert_id;

            // --- FIXED: Insert into new 'price_at_purchase' column
            $sql_item = "INSERT INTO order_items (order_id, product_id, quantity, price, price_at_purchase) VALUES (?, ?, ?, ?, ?)";
            $stmt_item = $conn->prepare($sql_item);
            $stmt_item->bind_param("iiidd", $order_id, $product_id, $quantity, $price, $price);
            $stmt_item->execute();

            $conn->commit();
            
            // Remove the item from the session cart
            if(isset($_SESSION['cart'][$product_id])) {
                 unset($_SESSION['cart'][$product_id]);
            }
            $_SESSION['success_message'] = "Your order for the selected item has been placed successfully! Order ID: " . $order_id;
            header("Location: user_orders.php");
            exit();

        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['error_message'] = "Error placing order: " . $e->getMessage();
            header("Location: user_cart.php");
            exit();
        }
    }

    // --- Handle removing a single product from the cart ---
    if (isset($_POST['remove_from_cart'])) {
        $product_id = intval($_POST['product_id']);
        
        if(isset($_SESSION['cart'][$product_id])) {
             unset($_SESSION['cart'][$product_id]);
             $_SESSION['success_message'] = "Product removed from your cart.";
        } else {
             $_SESSION['error_message'] = "Product was not found in your cart.";
        }

        // Redirect to prevent form resubmission
        header("Location: user_cart.php");
        exit();
    }
    
    // --- Start: Standard Checkout Logic (for the whole cart) ---
    if (isset($_POST['checkout'])) {
        if (empty($_SESSION['cart'])) {
            $_SESSION['error_message'] = "Your cart is empty. Please add products to check out.";
            header("Location: user_cart.php");
            exit();
        }
        
        $conn->begin_transaction();
        
        try {
            $product_ids_in_cart = array_keys($_SESSION['cart']);
            $placeholders = implode(',', array_fill(0, count($product_ids_in_cart), '?'));
            $sql_total = "SELECT product_id, price, sale_price FROM products WHERE product_id IN ($placeholders)";
            $stmt_total = $conn->prepare($sql_total);
            $types = str_repeat('i', count($product_ids_in_cart));
            $stmt_total->bind_param($types, ...$product_ids_in_cart);
            $stmt_total->execute();
            $result_total = $stmt_total->get_result();

            $total_amount = 0;
            while ($product_price = $result_total->fetch_assoc()) {
                $product_id = $product_price['product_id'];
                $quantity = $_SESSION['cart'][$product_id];
                $price = $product_price['sale_price'] !== null ? $product_price['sale_price'] : $product_price['price'];
                $total_amount += $price * $quantity;
            }
            $stmt_total->close();

            $user_id = $_SESSION['user_id'];
            $status = 'Pending';
            $sql_order = "INSERT INTO orders (user_id, total_amount, status) VALUES (?, ?, ?)";
            $stmt_order = $conn->prepare($sql_order);
            $stmt_order->bind_param("ids", $user_id, $total_amount, $status);
            $stmt_order->execute();
            $order_id = $stmt_order->insert_id;
            
            foreach ($_SESSION['cart'] as $product_id => $quantity) {
                $sql_item_price = "SELECT price, sale_price FROM products WHERE product_id = ?";
                $stmt_price = $conn->prepare($sql_item_price);
                $stmt_price->bind_param("i", $product_id);
                $stmt_price->execute();
                $result_price = $stmt_price->get_result();
                $product_info = $result_price->fetch_assoc();
                $price = $product_info['sale_price'] !== null ? $product_info['sale_price'] : $product_info['price'];
                
                // --- FIXED: Insert into new 'price_at_purchase' column
                $sql_item = "INSERT INTO order_items (order_id, product_id, quantity, price, price_at_purchase) VALUES (?, ?, ?, ?, ?)";
                $stmt_item = $conn->prepare($sql_item);
                $stmt_item->bind_param("iiidd", $order_id, $product_id, $quantity, $price, $price);
                $stmt_item->execute();
            }
            
            $conn->commit();
            
            unset($_SESSION['cart']);
            $_SESSION['success_message'] = "Your order has been placed successfully! Order ID: " . $order_id;
            header("Location: user_orders.php");
            exit();

        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['error_message'] = "There was an error processing your order. Please try again. " . $e->getMessage();
            header("Location: user_cart.php");
            exit();
        }
    }
}

// Check if the cart is not empty and populate the products array
$cart_products = [];
$cart_total = 0;

if (!empty($_SESSION['cart'])) {
    $product_ids_in_cart = array_keys($_SESSION['cart']);
    $placeholders = implode(',', array_fill(0, count($product_ids_in_cart), '?'));

    $sql = "SELECT product_id, name, price, image, sale_price FROM products WHERE product_id IN ($placeholders)";
    $stmt = $conn->prepare($sql);
    
    if ($stmt) {
        $types = str_repeat('i', count($product_ids_in_cart));
        $stmt->bind_param($types, ...$product_ids_in_cart);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result && $result->num_rows > 0) {
            while ($product = $result->fetch_assoc()) {
                $product_id = $product['product_id'];
                $product['quantity'] = $_SESSION['cart'][$product_id];
                $price = $product['sale_price'] !== null ? $product['sale_price'] : $product['price'];
                $product['subtotal'] = $price * $product['quantity'];
                $cart_total += $product['subtotal'];
                $cart_products[] = $product;
            }
        }
        $stmt->close();
    } else {
        $_SESSION['error_message'] = "Failed to prepare product details query.";
    }
}

// Include the user header file
include 'includes/user_header.php';
?>

<div class="container py-5">
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2 class="mb-0">Your Shopping Cart</h2>
                <a href="user_dashboard.php" class="btn btn-outline-dark rounded-pill"><i class="bi-arrow-left me-2"></i>Continue Shopping</a>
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
            
            if (empty($cart_products)) : ?>
                <div class="alert alert-warning rounded" role="alert">
                    Your cart is empty.
                </div>
            <?php else : ?>
                <!-- Cart items section -->
                <div class="cart-items">
                    <?php foreach ($cart_products as $item) : ?>
                        <div class="card p-4 mb-4 rounded-3 shadow-sm">
                            <div class="d-flex flex-column flex-md-row align-items-center">
                                <img src="<?php echo htmlspecialchars($item['image']); ?>" class="img-fluid rounded-3 me-md-4 mb-3 mb-md-0" alt="<?php echo htmlspecialchars($item['name']); ?>" style="width: 80px; height: 80px; object-fit: cover;">
                                <div class="flex-grow-1 text-center text-md-start">
                                    <h6 class="mb-0 fw-bold"><?php echo htmlspecialchars($item['name']); ?></h6>
                                    <small class="text-muted d-block">By Brand Name</small>
                                    <div class="d-flex align-items-center justify-content-center justify-content-md-start mt-1">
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
                                <div class="text-center text-md-end ms-md-auto mt-3 mt-md-0">
                                    <h6 class="mb-2 fw-bold">Subtotal: <span class="subtotal-display" data-product-id="<?php echo $item['product_id']; ?>">$<?php echo number_format($item['subtotal'], 2); ?></span></h6>
                                    <div class="d-flex flex-column flex-md-row align-items-center">
                                        <div class="input-group input-group-sm mb-2 mb-md-0 me-md-2" style="width: 120px;">
                                            <input type="number" name="quantity" class="form-control text-center rounded-pill quantity-input" data-product-id="<?php echo $item['product_id']; ?>" data-price="<?php echo ($item['sale_price'] !== null ? $item['sale_price'] : $item['price']); ?>" value="<?php echo $item['quantity']; ?>" min="0">
                                        </div>
                                        <form method="POST" action="user_cart.php" class="me-2">
                                            <input type="hidden" name="product_id" value="<?php echo $item['product_id']; ?>">
                                            <input type="hidden" name="quantity" class="single-buy-quantity-input" value="<?php echo $item['quantity']; ?>">
                                            <button class="btn btn-warning rounded-pill px-4" type="submit" name="buy_now">
                                                <i class="bi-bag me-1"></i> Buy Now
                                            </button>
                                        </form>
                                        <form method="POST" action="user_cart.php">
                                            <input type="hidden" name="product_id" value="<?php echo $item['product_id']; ?>">
                                            <button class="btn btn-outline-danger rounded-pill px-4" type="submit" name="remove_from_cart">
                                                <i class="bi-trash me-1"></i> Remove
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Cart total and checkout section -->
                <div class="row justify-content-end mt-4">
                    <div class="col-lg-5">
                        <div class="card p-4 rounded-3 shadow-sm">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="fw-bold mb-0">Total:</h5>
                                <h4 class="fw-bolder mb-0" id="cart-total-display">$<?php echo number_format($cart_total, 2); ?></h4>
                            </div>
                            <!-- Form for checkout -->
                            <form method="POST" action="user_cart.php">
                                <input type="hidden" name="checkout" value="1">
                                <button type="submit" class="btn btn-dark btn-lg w-100 rounded-pill">Proceed to Checkout</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const quantityInputs = document.querySelectorAll('.quantity-input');
    const totalDisplay = document.getElementById('cart-total-display');

    quantityInputs.forEach(input => {
        input.addEventListener('change', async (e) => {
            const productId = e.target.dataset.productId;
            const newQuantity = parseInt(e.target.value);
            const productPrice = parseFloat(e.target.dataset.price);

            // Update subtotal display for the single item
            const subtotalDisplay = document.querySelector(`.subtotal-display[data-product-id="${productId}"]`);
            if (subtotalDisplay) {
                const newSubtotal = newQuantity * productPrice;
                subtotalDisplay.textContent = `$${newSubtotal.toFixed(2)}`;
            }
            
            // Update the hidden input for the "Buy Now" form
            const buyNowForm = e.target.closest('.d-flex').querySelector('form');
            if (buyNowForm) {
                 const buyNowQuantityInput = buyNowForm.querySelector('.single-buy-quantity-input');
                 if (buyNowQuantityInput) {
                     buyNowQuantityInput.value = newQuantity;
                 }
            }


            // Send an AJAX request to update the session cart on the server
            const formData = new FormData();
            formData.append('action', 'update_quantity');
            formData.append('product_id', productId);
            formData.append('quantity', newQuantity);

            try {
                const response = await fetch('user_cart.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();
                
                // Update the total cart display
                if (data.cart_total) {
                    totalDisplay.textContent = `$${data.cart_total}`;
                }

                // If a quantity is set to 0, the product is removed from the cart.
                // Visually remove the card from the page.
                if (newQuantity === 0) {
                    const productCard = e.target.closest('.card');
                    if (productCard) {
                        productCard.remove();
                    }
                    if (document.querySelectorAll('.cart-items .card').length === 0) {
                        location.reload(); // Reload to show the empty cart message
                    }
                }

            } catch (error) {
                console.error('Error updating cart:', error);
            }
        });
    });
});
</script>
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
