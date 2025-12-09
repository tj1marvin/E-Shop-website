<?php
// Start the session if it hasn't been started yet
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if the user is logged in, if not, redirect to the login page
if (!isset($_SESSION['user_id'])) {
    // Redirect to the login page if not logged in
    header("Location: login.php");
    exit();
}

// Include the database connection file
require_once 'db_connection.php';

$user_id = $_SESSION['user_id'];
$user_first_name = '';
$username = '';
$profile_pic = 'assets/user_profile/default_profile.png'; 

// Fetch user details from the database
// Using a prepared statement to prevent SQL injection
$sql = "SELECT first_name, profile_pic, username FROM users WHERE id = ?";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $user_data = $result->fetch_assoc();
        $user_first_name = htmlspecialchars($user_data['first_name']);
        $username = htmlspecialchars($user_data['username']);
        
        // Use the fetched profile picture path if it exists and is a valid file
        // NOTE: In production, consider checking file path security and not relying solely on file_exists for publicly served images.
        if (!empty($user_data['profile_pic']) && file_exists($user_data['profile_pic'])) {
            $profile_pic = $user_data['profile_pic'];
        }
    }
    $stmt->close();
} else {
    // Log the error for debugging
    error_log("Failed to prepare statement for user details: " . $conn->error);
}

// Get the total number of items in the cart from the session
$cart_count = 0;
if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    $cart_count = count($_SESSION['cart']);
}

// =================================================================
// UPDATED: Fetch UNREAD message count for the current user
// Using 'messages' table and 'receiver_id' column, matching application structure
// =================================================================
$unread_message_count = 0;
$sql_messages = "SELECT COUNT(*) AS unread_count FROM messages WHERE receiver_id = ? AND is_read = 0";
$stmt_messages = $conn->prepare($sql_messages);

if ($stmt_messages) {
    $stmt_messages->bind_param("i", $user_id);
    $stmt_messages->execute();
    $result_messages = $stmt_messages->get_result();
    
    if ($result_messages->num_rows > 0) {
        $message_data = $result_messages->fetch_assoc();
        $unread_message_count = (int)$message_data['unread_count'];
    }
    $stmt_messages->close();
} else {
    // Log the error for debugging
    error_log("Failed to prepare statement for message count: " . $conn->error);
}
// =================================================================
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <meta name="description" content="" />
    <meta name="author" content="" />
    <title>User Dashboard - E-shop</title>
    <!-- Favicon-->
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico" />
    <!-- Bootstrap icons-->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.5.0/font/bootstrap-icons.css" rel="stylesheet" />
    <!-- Core theme CSS (includes Bootstrap)-->
    <link href="css/styles.css" rel="stylesheet" />
    <style>
        .profile-img {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            object-fit: cover;
            margin-right: 10px;
        }
        /* Custom style for the message badge to make it stand out */
        .message-badge {
            background-color: #dc3545 !important; /* Bootstrap Danger Red */
        }
    </style>
</head>
<body>
    <!-- Navigation-->
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container px-4 px-lg-5">
            <a class="navbar-brand" href="user_dashboard.php">E-shop</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent" aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
            <div class="collapse navbar-collapse" id="navbarSupportedContent">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-4">
                    <li class="nav-item"><a class="nav-link active" aria-current="page" href="user_dashboard.php">Home</a></li>
                    <li class="nav-item"><a class="nav-link" href="#!">About</a></li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" id="navbarDropdown" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Shop</a>
                        <ul class="dropdown-menu" aria-labelledby="navbarDropdown">
                            <li><a class="dropdown-item" href="user_dashboard.php">All Products</a></li>
                            <li><hr class="dropdown-divider" /></li>
                            <li><a class="dropdown-item" href="#!">Popular Items</a></li>
                            <li><a class="dropdown-item" href="#!">New Arrivals</a></li>
                        </ul>
                    </li>
                </ul>
                <!-- FIX: Added search form -->
                <form class="d-flex me-4" action="user_search_results.php" method="GET">
                    <input class="form-control me-2" type="search" name="search_query" placeholder="Search products..." aria-label="Search">
                    <button class="btn btn-outline-success" type="submit">Search</button>
                </form>

                <!-- NEW: Message/Inbox Link with Unread Count -->
                <a href="user_messages.php" class="btn btn-outline-primary me-2">
                    <i class="bi-envelope-fill me-1"></i>
                    Inbox
                    <?php if ($unread_message_count > 0): ?>
                        <span class="badge message-badge text-white ms-1 rounded-pill">
                            <?php echo $unread_message_count; ?>
                        </span>
                    <?php endif; ?>
                </a>

                <a href="user_profile.php" class="d-flex me-4 align-items-center text-decoration-none text-dark">
                    <img src="<?php echo htmlspecialchars($profile_pic); ?>" alt="Profile Picture" class="profile-img">
                    <span class="navbar-text">
                        Hello, <?php echo $user_first_name; ?>
                    </span>
                </a>
                <a href="user_cart.php" class="btn btn-outline-dark me-2">
                    <i class="bi-cart-fill me-1"></i>
                    Cart
                    <span class="badge bg-dark text-white ms-1 rounded-pill"><?php echo $cart_count; ?></span>
                </a>
                <a class="btn btn-outline-danger" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>
