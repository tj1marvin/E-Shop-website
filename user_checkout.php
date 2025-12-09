<?php
// Start the session to manage the shopping cart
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
$message = $_SESSION['message'] ?? '';
unset($_SESSION['message']); // Clear the message after displaying it

// --- Cart Management Logic ---
// This section handles actions like removing a product or clearing the cart
// based on parameters in the URL.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action'])) {
    if ($_GET['action'] === 'remove' && isset($_GET['product_id'])) {
        $product_id_to_remove = $_GET['product_id'];
        if (isset($_SESSION['cart'][$product_id_to_remove])) {
            unset($_SESSION['cart'][$product_id_to_remove]);
            $_SESSION['message'] = "Item removed from cart.";
        }
    } elseif ($_GET['action'] === 'clear') {
        unset($_SESSION['cart']);
        $_SESSION['message'] = "Your cart has been cleared.";
    }
    // Redirect to the same page to prevent re-submission on refresh
    header("Location: user_checkout.php");
    exit();
}

// --- Placeholder for a real shopping cart ---
// This dummy data will be used if the cart is empty or not yet created.
if (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) {
    $_SESSION['cart'] = [
        'product_id_1' => ['quantity' => 2, 'name' => 'Sample Product A', 'price' => 25.50],
        'product_id_2' => ['quantity' => 1, 'name' => 'Sample Product B', 'price' => 75.00],
        'product_id_3' => ['quantity' => 4, 'name' => 'Sample Product C', 'price' => 12.00],
    ];
}
// --- End of placeholder ---

// Include the user header file, which contains the opening HTML, head, and body tags.
require_once 'includes/user_header.php';
?>

<!-- Breadcrumb -->
<section class="py-3 py-md-4 py-xl-5 bg-light">
    <div class="container">
        <div class="row">
            <div class="col-12">
                <h1 class="h4">Checkout</h1>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb m-0 fs-7">
                        <li class="breadcrumb-item"><a class="link-primary text-decoration-none" href="index.php">Home</a></li>
                        <li class="breadcrumb-item">Cart</li>
                        <li class="breadcrumb-item active" aria-current="page">Checkout</li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>
</section>

<!-- Checkout Section -->
<section class="py-3 py-md-4 py-xl-5 bg-white">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-12 col-lg-9 col-xl-8 col-xxl-7">
                <div class="card shadow-lg p-4 mb-5">
                    <h2 class="h3 fw-bold text-dark mb-4">Your Shopping Cart</h2>

                    <?php if (empty($_SESSION['cart'])): ?>
                        <div class="alert alert-warning rounded" role="alert">
                            Your cart is empty.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th scope="col" class="text-uppercase">Product</th>
                                        <th scope="col" class="text-uppercase text-center">Quantity</th>
                                        <th scope="col" class="text-uppercase text-end">Price</th>
                                        <th scope="col" class="text-uppercase text-end">Amount</th>
                                        <th scope="col" class="text-uppercase text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="table-group-divider">
                                    <?php
                                    $total_amount = 0;
                                    foreach ($_SESSION['cart'] as $product_id => $item):
                                        $item_amount = $item['quantity'] * $item['price'];
                                        $total_amount += $item_amount;
                                    ?>
                                        <tr>
                                            <td><?= htmlspecialchars($item['name']) ?></td>
                                            <td class="text-center"><?= htmlspecialchars($item['quantity']) ?></td>
                                            <td class="text-end">$<?= htmlspecialchars(number_format($item['price'], 2)) ?></td>
                                            <td class="text-end">$<?= htmlspecialchars(number_format($item_amount, 2)) ?></td>
                                            <td class="text-end">
                                                <!-- Link to remove a single item from the cart -->
                                                <a href="user_checkout.php?action=remove&product_id=<?= htmlspecialchars($product_id) ?>" class="btn btn-danger btn-sm rounded-pill" aria-label="Remove item">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr>
                                        <th scope="row" colspan="4" class="text-uppercase text-end">Total</th>
                                        <td class="text-end fw-bold">$<?= htmlspecialchars(number_format($total_amount, 2)) ?></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="row mt-4">
                            <div class="col-12 d-flex justify-content-between">
                                <!-- Link to clear the entire cart -->
                                <a href="user_checkout.php?action=clear" class="btn btn-outline-danger rounded-pill">
                                    <i class="bi bi-x-circle-fill"></i> Clear Cart
                                </a>
                                <!-- Form to proceed to checkout -->
                                <form action="user_process_order.php" method="POST">
                                    <button type="submit" class="btn btn-primary rounded-pill">
                                        <i class="bi bi-credit-card-fill"></i> Proceed to Checkout
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>
            </div>
        </div>
    </div>
</section>

<?php
// Include the user footer file, which contains the closing body and html tags.
require_once 'includes/user_footer.php';
?>
