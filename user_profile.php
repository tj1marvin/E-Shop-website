<?php
// Start the session (session is typically started in user_header.php, but good practice to check)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include the header file, which handles session, database connection, and user info
// This file is assumed to define the database connection variable: $conn
require_once 'includes/user_header.php';

// Check if the user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}

// NOTE: We assume the user's ID column in the database is named 'id'
$user_id = $_SESSION['user_id']; 
$success_message = '';
$error_message = '';
$profile_pic_path = '';

// Check for database connection readiness
if (!isset($conn) || $conn->connect_error) {
    // If the database connection failed, we should stop execution gracefully after the header include
    // Since we are past the header, we can just show an error message.
    $error_message = "Database connection failed: " . $conn->connect_error;
}

// --- 0. Initial Data Fetch ---
$user_data = [];
if (empty($error_message)) {
    // Fetch user data again to ensure the form is populated with the latest information
    $stmt = $conn->prepare("SELECT id, first_name, last_name, email, phone, address, profile_pic, password FROM users WHERE id = ?");
    if ($stmt === false) {
        $error_message = "Database Error (Initial Fetch): Could not prepare statement. Check if all columns exist in the 'users' table.";
    } else {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $user_data = $result->fetch_assoc() ?? [];
        $stmt->close();
    }
}
    
// Set current profile picture path
$default_pic = 'assets/user_profile/default.png';
$profile_pic_path = !empty($user_data['profile_pic']) ? $user_data['profile_pic'] : $default_pic;


// --- 1. Handle Form Submission for Profile Update ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_profile'])) {

    // Get and sanitize form data
    $new_first_name = filter_input(INPUT_POST, 'first_name', FILTER_SANITIZE_SPECIAL_CHARS);
    $new_last_name = filter_input(INPUT_POST, 'last_name', FILTER_SANITIZE_SPECIAL_CHARS);
    $new_email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
    $new_phone = filter_input(INPUT_POST, 'phone', FILTER_SANITIZE_SPECIAL_CHARS);
    $new_address = filter_input(INPUT_POST, 'address', FILTER_SANITIZE_SPECIAL_CHARS);

    // Use the existing profile path unless a new file is uploaded successfully
    $current_pic_path_to_save = $profile_pic_path;

    // Handle profile picture upload
    if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] == UPLOAD_ERR_OK) {
        $upload_dir = 'assets/user_profile/';

        // Check if the upload directory exists and is writable (Crucial step!)
        if (!is_dir($upload_dir)) {
            // Attempt to create the directory if it doesn't exist
            if (!mkdir($upload_dir, 0777, true)) {
                $error_message = "Upload directory does not exist and could not be created.";
            }
        } elseif (!is_writable($upload_dir)) {
            $error_message = "The upload directory is not writable. Check folder permissions.";
        }

        if (empty($error_message)) {
            $file_name = basename($_FILES['profile_pic']['name']);
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            $allowed_exts = ['jpg', 'jpeg', 'png', 'gif'];

            // Check if the file extension is allowed
            if (in_array($file_ext, $allowed_exts)) {
                // Create a unique filename to avoid conflicts
                $new_file_name = uniqid('profile_', true) . '.' . $file_ext;
                $upload_path = $upload_dir . $new_file_name;

                // Move the uploaded file to the target directory
                if (move_uploaded_file($_FILES['profile_pic']['tmp_name'], $upload_path)) {
                    // Success: Set the new path to be saved to the database
                    $current_pic_path_to_save = $upload_path;
                    // Optional: Delete old picture if it's not the default one
                    if (!empty($user_data['profile_pic']) && $user_data['profile_pic'] !== $default_pic && file_exists($user_data['profile_pic'])) {
                        // @unlink($user_data['profile_pic']);
                    }
                } else {
                    $error_message = "Failed to upload the profile picture.";
                }
            } else {
                $error_message = "Invalid file type. Only JPG, JPEG, PNG, and GIF are allowed.";
            }
        }
    }


    // Update the database only if there were no file upload errors
    if (empty($error_message)) {
        $stmt = $conn->prepare("UPDATE users SET first_name=?, last_name=?, email=?, phone=?, address=?, profile_pic=? WHERE id=?");
        
        if ($stmt === false) {
             $error_message = "Database Error (Update Profile): Could not prepare statement. " . $conn->error;
        } else {
            $stmt->bind_param("ssssssi", $new_first_name, $new_last_name, $new_email, $new_phone, $new_address, $current_pic_path_to_save, $user_id);

            if ($stmt->execute()) {
                $success_message = "Profile updated successfully!";
                
                // Refresh $user_data and session variables
                $user_data['first_name'] = $new_first_name;
                $user_data['last_name'] = $new_last_name;
                $user_data['email'] = $new_email;
                $user_data['phone'] = $new_phone;
                $user_data['address'] = $new_address;
                $user_data['profile_pic'] = $current_pic_path_to_save;

                $_SESSION['first_name'] = $new_first_name;
                $_SESSION['profile_pic'] = $current_pic_path_to_save; 
                // Update the visible path immediately
                $profile_pic_path = $current_pic_path_to_save;

            } else {
                $error_message = "Error executing profile update: " . $stmt->error;
            }
            $stmt->close();
        }
    }
}

// --- 2. Handle Form Submission for Password Change ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    // Verify current password (using the password hash fetched in the initial query: $user_data['password'])
    if (password_verify($current_password, $user_data['password'] ?? '')) {
        if ($new_password === $confirm_password) {
            // Check for minimum password length
            if (strlen($new_password) < 8) {
                 $error_message = "New password must be at least 8 characters long.";
            } else {
                // Hash the new password
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");

                if ($stmt === false) {
                    $error_message = "Database Error (Change Password): Could not prepare statement. " . $conn->error;
                } else {
                    $stmt->bind_param("si", $hashed_password, $user_id);
                    if ($stmt->execute()) {
                        $success_message = "Password changed successfully!";
                        // Update the stored hash in $user_data for consecutive password changes
                        $user_data['password'] = $hashed_password; 
                    } else {
                        $error_message = "Error executing password change: " . $stmt->error;
                    }
                    $stmt->close();
                }
            }
        } else {
            $error_message = "New password and confirmation password do not match.";
        }
    } else {
        $error_message = "Incorrect current password.";
    }
}


// --- 3. Fetch Wishlist Data ---
$wishlist_products = [];
if (empty($error_message)) {
    $wishlist_sql = "SELECT p.product_id, p.name, p.price, p.image, p.sale_price, w.date_added
                     FROM wishlist w 
                     JOIN products p ON w.product_id = p.product_id 
                     WHERE w.user_id = ?
                     ORDER BY w.date_added DESC";
    
    if ($wishlist_stmt = $conn->prepare($wishlist_sql)) {
        $wishlist_stmt->bind_param("i", $user_id);
        $wishlist_stmt->execute();
        $wishlist_result = $wishlist_stmt->get_result();
        while ($row = $wishlist_result->fetch_assoc()) {
            $wishlist_products[] = $row;
        }
        $wishlist_stmt->close();
    } else {
        $error_message = "Error preparing wishlist query: " . $conn->error;
    }
}


// --- 4. Fetch Order History Data ---
// Assumes orders table with order_id, order_date, total_amount, status
$orders_history = [];
if (empty($error_message)) {
    $orders_sql = "SELECT order_id, order_date, total_amount, status FROM orders WHERE user_id = ? ORDER BY order_date DESC";

    if ($orders_stmt = $conn->prepare($orders_sql)) {
        $orders_stmt->bind_param("i", $user_id);
        $orders_stmt->execute();
        $orders_result = $orders_stmt->get_result();

        while ($order = $orders_result->fetch_assoc()) {
            $orders_history[] = $order;
        }
        $orders_stmt->close();
    } else {
        $error_message = "Error preparing orders query. Ensure 'orders' table exists: " . $conn->error;
    }
}


// Ensure $user_data fields are safely accessible even if initial fetch failed
$first_name = htmlspecialchars($user_data['first_name'] ?? '');
$last_name = htmlspecialchars($user_data['last_name'] ?? '');
$email = htmlspecialchars($user_data['email'] ?? '');
$phone = htmlspecialchars($user_data['phone'] ?? '');
$address = htmlspecialchars($user_data['address'] ?? '');
?>

<style>
/* Custom style for the profile tab buttons */
.nav-pills .nav-link {
    color: #495057; /* Dark text */
    border-radius: 0.5rem;
    padding: 0.75rem 1.25rem;
    transition: all 0.3s ease;
}
.nav-pills .nav-link.active, 
.nav-pills .nav-link:hover {
    background-color: #0d6efd; /* Primary color */
    color: #fff;
    font-weight: 600;
}
</style>

<div class="container py-5">
    <div class="row">
        <div class="col-12">
            <h2 class="mb-4 fw-bold text-center text-md-start">Your Account Dashboard</h2>
            
            <!-- Success/Error Messages -->
            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show rounded" role="alert">
                    <?php echo $success_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show rounded" role="alert">
                    <?php echo $error_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="card p-4 rounded-3 shadow-lg">
                <div class="row">
                    <!-- Sidebar Navigation (Tabs) -->
                    <div class="col-md-3 mb-4 mb-md-0">
                        <div class="text-center mb-4">
                            <!-- Display current profile picture -->
                            <img src="<?php echo htmlspecialchars($profile_pic_path); ?>" 
                                 alt="Profile Picture" 
                                 class="img-fluid rounded-circle mb-2 border border-3 border-dark" 
                                 style="width: 100px; height: 100px; object-fit: cover;"
                                 onerror="this.onerror=null; this.src='assets/user_profile/default.png';"
                            >
                            <h5 class="fw-bold"><?php echo $first_name . ' ' . $last_name; ?></h5>
                        </div>

                        <ul class="nav nav-pills flex-column" id="profileTabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active w-100 mb-2" id="profile-tab" data-bs-toggle="pill" data-bs-target="#profile" type="button" role="tab" aria-controls="profile" aria-selected="true">
                                    <i class="bi bi-person-circle me-2"></i>Profile Settings
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link w-100 mb-2" id="wishlist-tab" data-bs-toggle="pill" data-bs-target="#wishlist" type="button" role="tab" aria-controls="wishlist" aria-selected="false">
                                    <i class="bi bi-heart-fill me-2"></i>Wishlist (<?php echo count($wishlist_products); ?>)
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link w-100 mb-2" id="orders-tab" data-bs-toggle="pill" data-bs-target="#orders" type="button" role="tab" aria-controls="orders" aria-selected="false">
                                    <i class="bi bi-box-seam me-2"></i>Order History (<?php echo count($orders_history); ?>)
                                </button>
                            </li>
                        </ul>
                    </div>

                    <!-- Tab Content -->
                    <div class="col-md-9">
                        <div class="tab-content" id="profileTabsContent">
                            
                            <!-- 1. PROFILE SETTINGS TAB -->
                            <div class="tab-pane fade show active" id="profile" role="tabpanel" aria-labelledby="profile-tab">
                                <h4 class="mb-4 border-bottom pb-2">Profile & Security</h4>
                                
                                <!-- Profile Update Form -->
                                <div class="card p-4 rounded-3 mb-4 border-0 bg-light">
                                    <h5 class="mb-3 text-primary"><i class="bi bi-pencil-square me-2"></i>Edit Information</h5>
                                    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="update_profile" value="1">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label for="first_name" class="form-label">First Name</label>
                                                <input type="text" class="form-control rounded-pill" id="first_name" name="first_name" value="<?php echo $first_name; ?>" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="last_name" class="form-label">Last Name</label>
                                                <input type="text" class="form-control rounded-pill" id="last_name" name="last_name" value="<?php echo $last_name; ?>" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="email" class="form-label">Email</label>
                                                <input type="email" class="form-control rounded-pill" id="email" name="email" value="<?php echo $email; ?>" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="phone" class="form-label">Phone Number</label>
                                                <input type="tel" class="form-control rounded-pill" id="phone" name="phone" value="<?php echo $phone; ?>">
                                            </div>
                                            <div class="col-12">
                                                <label for="address" class="form-label">Address</label>
                                                <input type="text" class="form-control rounded-pill" id="address" name="address" value="<?php echo $address; ?>">
                                            </div>
                                            <div class="col-12">
                                                <label for="profile_pic" class="form-label">Profile Picture (JPG, PNG, GIF)</label>
                                                <input class="form-control rounded-pill" type="file" id="profile_pic" name="profile_pic">
                                            </div>
                                            <div class="col-12 mt-4">
                                                <button type="submit" class="btn btn-primary rounded-pill px-5 shadow-sm">Update Profile</button>
                                            </div>
                                        </div>
                                    </form>
                                </div>

                                <!-- Change Password Form -->
                                <div class="card p-4 rounded-3 border-0 bg-light">
                                    <h5 class="mb-3 text-danger"><i class="bi bi-shield-lock-fill me-2"></i>Change Password</h5>
                                    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="POST">
                                        <input type="hidden" name="change_password" value="1">
                                        <div class="row g-3">
                                            <div class="col-12">
                                                <label for="current_password" class="form-label">Current Password</label>
                                                <input type="password" class="form-control rounded-pill" id="current_password" name="current_password" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="new_password" class="form-label">New Password (Min 8 chars)</label>
                                                <input type="password" class="form-control rounded-pill" id="new_password" name="new_password" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="confirm_password" class="form-label">Confirm New Password</label>
                                                <input type="password" class="form-control rounded-pill" id="confirm_password" name="confirm_password" required>
                                            </div>
                                            <div class="col-12 mt-4">
                                                <button type="submit" class="btn btn-danger rounded-pill px-5 shadow-sm">Change Password</button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <!-- 2. WISHLIST TAB -->
                            <div class="tab-pane fade" id="wishlist" role="tabpanel" aria-labelledby="wishlist-tab">
                                <h4 class="mb-4 border-bottom pb-2">Your Wishlist</h4>
                                <?php if (empty($wishlist_products)): ?>
                                    <div class="alert alert-info rounded text-center py-4">
                                        <i class="bi bi-heart-break fs-3 mb-2"></i>
                                        <p class="mb-0">Your wishlist is empty. Start browsing and saving your favorites!</p>
                                        <a href="user_dashboard.php" class="btn btn-outline-primary mt-3 rounded-pill">Shop Now</a>
                                    </div>
                                <?php else: ?>
                                    <div class="row g-4">
                                        <?php foreach ($wishlist_products as $product): ?>
                                            <div class="col-12 col-md-6">
                                                <div class="card h-100 shadow-sm rounded-3">
                                                    <div class="row g-0">
                                                        <div class="col-4">
                                                            <a href="user_product_detail.php?id=<?php echo htmlspecialchars($product['product_id']); ?>">
                                                                <img src="<?php echo htmlspecialchars($product['image']); ?>" class="img-fluid rounded-start h-100" style="object-fit: cover;" alt="<?php echo htmlspecialchars($product['name']); ?>">
                                                            </a>
                                                        </div>
                                                        <div class="col-8">
                                                            <div class="card-body d-flex flex-column justify-content-between">
                                                                <div>
                                                                    <h5 class="card-title fw-bold">
                                                                        <a href="user_product_detail.php?id=<?php echo htmlspecialchars($product['product_id']); ?>" class="text-dark text-decoration-none">
                                                                            <?php echo htmlspecialchars($product['name']); ?>
                                                                        </a>
                                                                    </h5>
                                                                    <p class="card-text mb-2">
                                                                        <?php if ($product['sale_price'] !== null): ?>
                                                                            <span class="text-muted text-decoration-line-through me-2">$<?php echo htmlspecialchars($product['price']); ?></span>
                                                                            <span class="fw-bold text-danger">$<?php echo htmlspecialchars($product['sale_price']); ?></span>
                                                                        <?php else: ?>
                                                                            <span class="fw-bold text-primary">$<?php echo htmlspecialchars($product['price']); ?></span>
                                                                        <?php endif; ?>
                                                                    </p>
                                                                </div>
                                                                <small class="text-muted">Added: <?php echo date('M d, Y', strtotime($product['date_added'])); ?></small>
                                                                <!-- This button should typically use AJAX/Form to remove the item -->
                                                                <a href="user_product_detail.php?id=<?php echo htmlspecialchars($product['product_id']); ?>" class="btn btn-sm btn-outline-primary mt-2 rounded-pill">View Product</a>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- 3. ORDER HISTORY TAB -->
                            <div class="tab-pane fade" id="orders" role="tabpanel" aria-labelledby="orders-tab">
                                <h4 class="mb-4 border-bottom pb-2">Your Orders</h4>
                                <?php if (empty($orders_history)): ?>
                                    <div class="alert alert-warning rounded text-center py-4">
                                        <i class="bi bi-bag-x fs-3 mb-2"></i>
                                        <p class="mb-0">You have no previous orders yet.</p>
                                        <a href="user_dashboard.php" class="btn btn-outline-success mt-3 rounded-pill">Start Shopping</a>
                                    </div>
                                <?php else: ?>
                                    <ul class="list-group">
                                        <?php foreach ($orders_history as $order): ?>
                                            <?php
                                                // Dynamic badge class based on status (Fixed for PHP versions < 8.0)
                                                $status_class = 'bg-secondary'; // Default class
                                                switch (strtolower($order['status'])) {
                                                    case 'delivered':
                                                        $status_class = 'bg-success';
                                                        break;
                                                    case 'shipped':
                                                        $status_class = 'bg-primary';
                                                        break;
                                                    case 'processing':
                                                        $status_class = 'bg-warning text-dark';
                                                        break;
                                                    case 'cancelled':
                                                        $status_class = 'bg-danger';
                                                        break;
                                                }
                                            ?>
                                            <li class="list-group-item d-flex justify-content-between align-items-center mb-3 rounded-3 shadow-sm p-4">
                                                <div class="d-flex flex-column flex-md-row justify-content-between w-100">
                                                    <!-- Order Details -->
                                                    <div class="me-md-4 mb-2 mb-md-0">
                                                        <h6 class="mb-1 fw-bold text-dark">Order #<?php echo htmlspecialchars($order['order_id']); ?></h6>
                                                        <p class="mb-1 text-muted small">Date: <?php echo date('M d, Y', strtotime($order['order_date'])); ?></p>
                                                        <p class="mb-0 fw-bold text-primary">Total: $<?php echo number_format(htmlspecialchars($order['total_amount']), 2); ?></p>
                                                    </div>
                                                    
                                                    <!-- Status and Actions -->
                                                    <div class="d-flex align-items-center">
                                                        <span class="badge <?php echo $status_class; ?> rounded-pill px-3 py-2 me-3">
                                                            <?php echo htmlspecialchars(ucfirst($order['status'])); ?>
                                                        </span>
                                                        <!-- Assuming an order_detail.php page exists -->
                                                        <a href="user_order_detail.php?id=<?php echo htmlspecialchars($order['order_id']); ?>" class="btn btn-sm btn-outline-dark rounded-pill">View Details</a>
                                                    </div>
                                                </div>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
// Include the footer file
require_once 'includes/user_footer.php';
// Close the database connection at the very end of the script
$conn->close();
?>
