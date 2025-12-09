<?php
// This file is now correctly set up to use your external db_connection.php file.
require_once 'db_connection.php';

// Check if a session has already been started before calling session_start()
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Check if the database connection is valid before proceeding
if (!isset($conn) || $conn->connect_error) {
    die("Error: Database connection failed. Please check your 'db_connection.php' file.");
}

// Check if the user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}

// Check if the user has the 'admin' role. If not, redirect them.
if ($_SESSION['user_role'] !== 'admin') {
    header("Location: user_dashboard.php");
    exit;
}

// 1. Define Admin ID for all subsequent queries/controllers
$admin_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0; 

// --- FETCH COUNT (Via Controller) ---
// Set the session variable the controller relies on for the admin ID.
$_SESSION['admin_user_id'] = $admin_id; 
// Include the notification controller to get the dynamic count.
// The controller fetches the data and sets the variable $unreadCount.
require_once 'admin_notification_controller.php';
// $unreadCount is now available
// ------------------------------------

/**
 * Helper function to format timestamp into a readable "time ago" string.
 * @param string $datetime The timestamp string (e.g., 'YYYY-MM-DD HH:MM:SS')
 * @return string The formatted time string.
 */
function time_ago($datetime) {
    $timestamp = strtotime($datetime);
    $diff = time() - $timestamp;

    if ($diff < 60) return $diff . ' seconds ago';
    if ($diff < 3600) return floor($diff / 60) . ' minutes ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hours ago';
    if ($diff < 604800) return floor($diff / 86400) . ' days ago';
    return date('M j, Y', $timestamp);
}

// --- FETCH UNREAD MESSAGE LIST FOR PREVIEW ---
$unreadMessages = []; // Initialize array for message previews
$previewLimit = 3;

if ($admin_id > 0 && isset($conn)) {
    // SQL to fetch latest unread messages with sender names
    $sql = "
        SELECT 
            m.message_content,
            m.timestamp,
            u.first_name,
            u.last_name
        FROM 
            messages m
        JOIN 
            users u ON m.sender_id = u.user_id
        WHERE 
            m.receiver_id = ? AND m.is_read = 0
        ORDER BY 
            m.timestamp DESC
        LIMIT 
            ?
    ";
    
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("ii", $admin_id, $previewLimit); 
        
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                // Shorten message content for preview
                $content_preview = htmlspecialchars($row['message_content']);
                if (strlen($content_preview) > 50) {
                    $content_preview = substr($content_preview, 0, 47) . '...';
                }
                
                $unreadMessages[] = [
                    'sender_name' => htmlspecialchars($row['first_name'] . ' ' . $row['last_name']),
                    'content_preview' => $content_preview,
                    'recency' => time_ago($row['timestamp'])
                ];
            }
        } else {
            error_log("Error executing message list query: " . $stmt->error);
        }
        $stmt->close();
    } else {
        error_log("Error preparing message list query: " . $conn->error);
    }
}
// --- END UNREAD MESSAGE LIST FETCH LOGIC ---


// User is an authenticated admin, so we can display the dashboard.
// Use a fallback value if the session variable is not set to prevent "Undefined index" notices.
$first_name = isset($_SESSION['first_name']) ? $_SESSION['first_name'] : 'Admin';
$user_email = isset($_SESSION['email']) ? $_SESSION['email'] : 'admin@example.com';
$user_role = isset($_SESSION['user_role']) ? $_SESSION['user_role'] : 'admin';

// Handle profile picture path - Note: PHP logic is kept but image display is removed in the HTML below.
$profile_pic_path = isset($_SESSION['profile_pic']) && !empty($_SESSION['profile_pic']) 
    ? $_SESSION['profile_pic'] 
    : 'assets/img/profile/default_profile.png';

// Clean up absolute paths (common issue with file uploads)
// Remove Mac/Linux XAMPP absolute path
$profile_pic_path = str_replace('/Applications/XAMPP/xamppfiles/htdocs/E_Shop/', '', $profile_pic_path);
// Remove Windows XAMPP absolute path
$profile_pic_path = str_replace('C:\\xampp\\htdocs\\E_Shop\\', '', $profile_pic_path);
$profile_pic_path = str_replace('C:/xampp/htdocs/E_Shop/', '', $profile_pic_path);
// Fix Windows backslashes
$profile_pic_path = str_replace('\\', '/', $profile_pic_path);

// Try to find the image in possible locations
$possible_paths = [
    $profile_pic_path,
    'assets/user_profile/' . basename($profile_pic_path),
    'assets/img/profile/' . basename($profile_pic_path),
    'assets/img/profile/default_profile.png',
    'assets/user_profile/default_profile.png'
];

$found = false;
foreach ($possible_paths as $path) {
    if (!empty($path) && file_exists($path)) {
        $profile_pic_path = $path;
        $found = true;
        break;
    }
}

// If no file found, use default
if (!$found) {
    $profile_pic_path = 'assets/img/profile/default_profile.png';
}

// Example for other system notifications (you would use a controller/model for this)
$systemAlertCount = 18;

?>
<!doctype html>
<html lang="en">

<head>
  <!-- Required Meta Tags -->
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Document Title, Description, and Author -->
  <title>Admin Console - E-shop</title>
  <meta name="description" content="E-shop Admin Dashboard.">
  <meta name="author" content="BootstrapBrain Logo">

  <!-- Favicon and Touch Icons -->
  <link rel="icon" type="image/png" sizes="512x512" href="./assets/favicon/favicon-512x512.png">

  <!-- Google Fonts Files -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@100;200;300;400;500;600;700;800;900&display=swap" rel="stylesheet">

  <!-- CSS Files -->
  <link rel="stylesheet" href="./assets/css/console-bsb.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/jsvectormap/dist/css/jsvectormap.min.css">
  
</head>

<body>

  <!-- Header -->
  <header id="header" class="bg-white border-bottom border-light-subtle sticky-top bsb-tpl-header-sticky">
    <nav class="navbar navbar-expand-md bsb-navbar-3 bsb-tpl-navbar-sticky" data-bsb-sticky-target="#header">
      <div class="container">
        <ul class="navbar-nav">
          <li class="nav-item me-3">
            <a class="nav-link" href="#!" data-bs-toggle="offcanvas" data-bs-target="#bsbSidebar1" aria-controls="bsbSidebar1">
              <i class="bi-filter-left fs-3 lh-1"></i>
            </a>
          </li>
        </ul>
        <a class="navbar-brand" href="admin_dashboard.php">
          <img src="./assets/img/branding/console-logo.svg" class="bsb-tpl-logo" alt="BootstrapBrain Logo">
        </a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#bsbNavbar" aria-controls="bsbNavbar" aria-label="Toggle Navigation">
          <i class="bi bi-three-dots"></i>
        </button>
        <div class="collapse navbar-collapse" id="bsbNavbar">
          <ul class="navbar-nav bsb-dropdown-menu-responsive ms-auto align-items-center">
            <li class="nav-item dropdown">
              <a class="nav-link dropdown-toggle bsb-dropdown-toggle-caret-disable" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="position-relative">
                  <i class="bi bi-search"></i>
                </span>
              </a>
              <div class="dropdown-menu dropdown-menu-md-end bsb-dropdown-animation bsb-fadeIn">
                <form class="row g-1 px-3 py-2 align-items-center">
                  <div class="col-8">
                    <label class="visually-hidden" for="inputSearchNavbar">Search</label>
                    <input type="text" class="form-control" id="inputSearchNavbar">
                  </div>
                  <div class="col-4">
                    <button type="submit" class="btn btn-primary">Search</button>
                  </div>
                </form>
              </div>
            </li>
            <li class="nav-item dropdown">
              <a class="nav-link dropdown-toggle bsb-dropdown-toggle-caret-disable" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="position-relative">
                  <i class="bi bi-globe"></i>
                </span>
              </a>
              <div class="dropdown-menu dropdown-menu-md-end bsb-dropdown-sm bsb-dropdown-animation bsb-fadeIn">
                <div>
                  <h6 class="dropdown-header fs-7 text-center">Multilingual</h6>
                </div>
                <div>
                  <hr class="dropdown-divider mb-0">
                </div>
                <div class="list-group list-group-flush">
                  <a href="#!" class="list-group-item list-group-item-action" aria-current="true">
                    <div class="row g-0 align-items-center">
                      <div class="col-2">
                        <img src="./assets/img/translation/flag-img-1.svg" class="img-fluid rounded-pill" alt="Arabic">
                      </div>
                      <div class="col-10">
                        <div class="ps-3">
                          <div class="fs-7">Arabic</div>
                        </div>
                      </div>
                    </div>
                  </a>
                  <a href="#!" class="list-group-item list-group-item-action" aria-current="true">
                    <div class="row g-0 align-items-center">
                      <div class="col-2">
                        <img src="./assets/img/translation/flag-img-2.svg" class="img-fluid rounded-pill" alt="Chinese">
                      </div>
                      <div class="col-10">
                        <div class="ps-3">
                          <div class="fs-7">Chinese</div>
                        </div>
                      </div>
                    </div>
                  </a>
                  <a href="#!" class="list-group-item list-group-item-action active" aria-current="true">
                    <div class="row g-0 align-items-center">
                      <div class="col-2">
                        <img src="./assets/img/translation/flag-img-3.svg" class="img-fluid rounded-pill" alt="English">
                      </div>
                      <div class="col-10">
                        <div class="ps-3">
                          <div class="fs-7">English</div>
                        </div>
                      </div>
                    </div>
                  </a>
                  <a href="#!" class="list-group-item list-group-item-action" aria-current="true">
                    <div class="row g-0 align-items-center">
                      <div class="col-2">
                        <img src="./assets/img/translation/flag-img-4.svg" class="img-fluid rounded-pill" alt="French">
                      </div>
                      <div class="col-10">
                        <div class="ps-3">
                          <div class="fs-7">French</div>
                        </div>
                      </div>
                    </div>
                  </a>
                </div>
                <div>
                  <hr class="dropdown-divider mt-0">
                </div>
                <div>
                  <a class="dropdown-item fs-7 text-center" href="#!">See All Languages</a>
                </div>
              </div>
            </li>
            <li class="nav-item dropdown">
              <a class="nav-link dropdown-toggle bsb-dropdown-toggle-caret-disable" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="position-relative pt-1">
                  <i class="bi bi-chat-left"></i>
                  <!-- Dynamic message count from the new logic: $unreadCount is set by admin_notification_controller.php -->
                  <?php if ($unreadCount > 0): ?>
                  <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-accent">
                    <?php echo $unreadCount; ?>
                    <span class="visually-hidden">New Chats</span>
                  </span>
                  <?php endif; ?>
                </span>
              </a>
              <div class="dropdown-menu dropdown-menu-md-end bsb-dropdown-animation bsb-fadeIn">
                <div>
                  <!-- Use $unreadCount here -->
                  <h6 class="dropdown-header fs-7 text-center"><?php echo $unreadCount; ?> New Messages</h6>
                </div>
                <div>
                  <hr class="dropdown-divider mb-0">
                </div>
                <!-- Dynamic Message List -->
                <div class="list-group list-group-flush">
                    <?php if (count($unreadMessages) > 0): ?>
                        <?php foreach ($unreadMessages as $message): ?>
                            <!-- NOTE: Linking to admin_messages.php is recommended for viewing the message thread -->
                            <a href="admin_messages.php" class="list-group-item list-group-item-action" aria-current="true">
                                <div class="row g-0 align-items-center">
                                    <div class="col-2 d-flex justify-content-center align-items-center">
                                        <i class="bi bi-person-circle fs-5 text-primary"></i>
                                    </div>
                                    <div class="col-10">
                                        <div class="ps-3">
                                            <!-- Sender Name -->
                                            <div class="text-dark fw-bold"><?= $message['sender_name'] ?></div>
                                            <!-- Message Preview -->
                                            <div class="text-secondary mt-1 fs-7"><?= $message['content_preview'] ?></div>
                                            <!-- Recency/Time Ago -->
                                            <div class="text-secondary mt-1 fs-8 text-end"><?= $message['recency'] ?></div>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="list-group-item text-center text-secondary py-3 fs-7">You have no new messages.</div>
                    <?php endif; ?>
                </div>
                <!-- End Dynamic Message List -->
                <div>
                  <hr class="dropdown-divider mt-0">
                </div>
                <div>
                  <a class="dropdown-item fs-7 text-center" href="admin_messages.php">See All Messages</a>
                </div>
              </div>
            </li>
            <li class="nav-item dropdown">
              <a class="nav-link dropdown-toggle bsb-dropdown-toggle-caret-disable" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="position-relative pt-1">
                  <i class="bi bi-bell"></i>
                  <span class="p-1 bg-accent border border-light rounded-circle position-absolute top-0 start-100 translate-middle">
                    <span class="visually-hidden">New Notifications</span>
                  </span>
                </span>
              </a>
              <ul class="dropdown-menu dropdown-menu-md-end bsb-dropdown-animation bsb-fadeIn">
                <li>
                  <h6 class="dropdown-header fs-7 text-center"><?php echo $systemAlertCount; ?> System Alerts</h6>
                </li>
                <li>
                  <hr class="dropdown-divider">
                </li>
                <li>
                  <a class="dropdown-item d-flex align-items-center" href="#!">
                    <span>
                      <i class="bi bi-envelope-fill me-2"></i>
                      <span class="fs-7">New Messages</span>
                    </span>
                    <span class="fs-7 ms-auto text-secondary">5 mins</span>
                  </a>
                </li>
                <li>
                  <hr class="dropdown-divider">
                </li>
                <li>
                  <a class="dropdown-item d-flex align-items-center" href="#!">
                    <span>
                      <i class="bi bi-person-fill me-2"></i>
                      <span class="fs-7">Friend Requests</span>
                    </span>
                    <span class="fs-7 ms-auto text-secondary">17 hours</span>
                </li>
                <li>
                  <hr class="dropdown-divider">
                </li>
                <li>
                  <a class="dropdown-item d-flex align-items-center" href="#!">
                    <span>
                      <i class="bi bi-file-earmark-fill me-2"></i>
                      <span class="fs-7">New Reports</span>
                    </span>
                    <span class="fs-7 ms-auto text-secondary">3 days</span>
                  </a>
                </li>
                <li>
                  <hr class="dropdown-divider">
                </li>
                <li><a class="dropdown-item fs-7 text-center" href="#!">See All Notifications</a></li>
              </ul>
            </li>
            <li class="nav-item dropdown">
              <a class="nav-link dropdown-toggle bsb-dropdown-toggle-caret-disable" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-person-circle fs-3 lh-1"></i>
              </a>
              <ul class="dropdown-menu dropdown-menu-md-end bsb-dropdown-animation bsb-fadeIn">
                <li>
                  <h6 class="dropdown-header fs-7 text-center">Welcome, <?php echo htmlspecialchars($first_name); ?></h6>
                </li>
                <li>
                  <hr class="dropdown-divider">
                </li>
                <li>
                  <a class="dropdown-item" aria-current="true">
                    <div class="row g-0 align-items-center">
                      <div class="col-12 text-center">
                        <div class="ps-3">
                          <div class="text-secondary mt-1 fs-7"><?php echo ucfirst(htmlspecialchars($user_role)); ?> Account</div>
                          <div class="text-secondary mt-1 fs-7"><?php echo htmlspecialchars($user_email); ?></div>
                        </div>
                      </div>
                    </div>
                  </a>
                </li>
                <li>
                  <hr class="dropdown-divider">
                </li>
                <li>
                  <a class="dropdown-item" href="admin_profile.php">
                    <span>
                      <i class="bi bi-person-fill me-2"></i>
                      <span class="fs-7">View Profile</span>
                    </span>
                  </a>
                </li>
                <li>
                  <a class="dropdown-item" href="#!">
                    <span>
                      <i class="bi bi-bell-fill me-2"></i>
                      <span class="fs-7">Notifications</span>
                    </span>
                  </a>
                </li>
                <li>
                  <hr class="dropdown-divider">
                </li>
                <li>
                  <a class="dropdown-item" href="#!">
                    <span>
                      <i class="bi bi-gear-fill me-2"></i>
                      <span class="fs-7">Settings & Privacy</span>
                    </span>
                  </a>
                </li>
                <li>
                  <a class="dropdown-item" href="#!">
                    <span>
                      <i class="bi bi-question-circle-fill me-2"></i>
                      <span class="fs-7">Help Center</span>
                    </span>
                  </a>
                </li>
                <li>
                  <hr class="dropdown-divider">
                </li>
                <li>
                  <a class="dropdown-item text-center" href="logout.php">
                    <span>
                      <span class="fs-7">Log Out</span>
                    </span>
                  </a>
                </li>
              </ul>
            </li>
          </ul>
        </div>
      </div>
    </nav>
  </header>
<!-- Sidebar -->
  <aside class="bsb-sidebar-1 offcanvas offcanvas-start" tabindex="-1" id="bsbSidebar1" aria-labelledby="bsbSidebarLabel1">
    <div class="offcanvas-header">
      <a class="sidebar-brand" href="admin_dashboard.php">
        <img src="./assets/img/branding/console-logo.svg" id="bsbSidebarLabel1" class="bsb-tpl-logo" alt="BootstrapBrain Logo">
      </a>
      <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body pt-0">
      <hr class="sidebar-divider mb-3">
      <ul class="navbar-nav">
        <!-- Dashboard -->
        <li class="nav-item">
          <a class="nav-link p-3 rounded" href="admin_dashboard.php">
            <div class="nav-link-icon text-primary">
              <i class="bi bi-grid-1x2-fill"></i>
            </div>
            <span class="nav-link-text fw-bold">Dashboard</span>
          </a>
        </li>
        <li class="nav-item mt-3">
          <h6 class="py-1 text-secondary text-uppercase fs-7">E-commerce</h6>
        </li>

        <!-- Product Management -->
        <li class="nav-item">
          <a class="nav-link p-3" data-bs-toggle="collapse" href="#productExamples" role="button" aria-expanded="false" aria-controls="productExamples">
            <div class="nav-link-icon text-primary">
              <i class="bi bi-box-seam"></i>
            </div>
            <span class="nav-link-text fw-bold">Products</span>
          </a>
          <div class="collapse" id="productExamples">
            <ul class="nav flex-column ms-4">
              <li class="nav-item">
                <a class="nav-link link-secondary" href="admin_products-list.php">
                  <div class="nav-link-icon text-primary-emphasis">
                    <i class="bi bi-arrow-right-short"></i>
                  </div>
                  <span class="nav-link-text">All Products</span>
                </a>
              </li>
              <li class="nav-item">
                <a class="nav-link link-secondary" href="admin_products-add.php">
                  <div class="nav-link-icon text-primary-emphasis">
                    <i class="bi bi-arrow-right-short"></i>
                  </div>
                  <span class="nav-link-text">Add New Product</span>
                </a>
              </li>
              <li class="nav-item">
                <a class="nav-link link-secondary" href="admin_categories.php">
                  <div class="nav-link-icon text-primary-emphasis">
                    <i class="bi bi-arrow-right-short"></i>
                  </div>
                  <span class="nav-link-text">Categories</span>
                </a>
              </li>
            </ul>
          </div>
        </li>

        <!-- Order Management -->
        <li class="nav-item">
          <a class="nav-link p-3" data-bs-toggle="collapse" href="#orderExamples" role="button" aria-expanded="false" aria-controls="orderExamples">
            <div class="nav-link-icon text-primary">
              <i class="bi bi-card-list"></i>
            </div>
            <span class="nav-link-text fw-bold">Orders</span>
          </a>
          <div class="collapse" id="orderExamples">
            <ul class="nav flex-column ms-4">
              <li class="nav-item">
                <a class="nav-link link-secondary" href="admin_order_management.php">
                  <div class="nav-link-icon text-primary-emphasis">
                    <i class="bi bi-arrow-right-short"></i>
                  </div>
                  <span class="nav-link-text">All Orders</span>
                </a>
              </li>
              <li class="nav-item">
                <a class="nav-link link-secondary" href="admin_orders-pending.php">
                  <div class="nav-link-icon text-primary-emphasis">
                    <i class="bi bi-arrow-right-short"></i>
                  </div>
                  <span class="nav-link-text">Pending Orders</span>
                </a>
              </li>
              <li class="nav-item">
                <a class="nav-link link-secondary" href="admin_orders-shipped.php">
                  <div class="nav-link-icon text-primary-emphasis">
                    <i class="bi bi-arrow-right-short"></i>
                  </div>
                  <span class="nav-link-text">Shipped Orders</span>
                </a>
              </li>
            </ul>
          </div>
        </li>

        <!-- Customer Management -->
        <li class="nav-item">
          <a class="nav-link p-3" href="admin_customers.php">
            <div class="nav-link-icon text-primary">
              <i class="bi bi-people"></i>
            </div>
            <span class="nav-link-text fw-bold">Customers</span>
          </a>
        </li>

        <li class="nav-item mt-3">
          <h6 class="py-1 text-secondary text-uppercase fs-7">Reports & Marketing</h6>
        </li>

        <!-- Analytics -->
        <li class="nav-item">
          <a class="nav-link p-3" data-bs-toggle="collapse" href="#analyticsExamples" role="button" aria-expanded="false" aria-controls="analyticsExamples">
            <div class="nav-link-icon text-primary">
              <i class="bi bi-bar-chart-line-fill"></i>
            </div>
            <span class="nav-link-text fw-bold">Analytics</span>
          </a>
          <div class="collapse" id="analyticsExamples">
            <ul class="nav flex-column ms-4">
              <li class="nav-item">
                <a class="nav-link link-secondary" href="admin_analytics-sales.php">
                  <div class="nav-link-icon text-primary-emphasis">
                    <i class="bi bi-arrow-right-short"></i>
                  </div>
                  <span class="nav-link-text">Sales Reports</span>
                </a>
              </li>
              <li class="nav-item">
                <a class="nav-link link-secondary" href="admin_analytics-traffic.php">
                  <div class="nav-link-icon text-primary-emphasis">
                    <i class="bi bi-arrow-right-short"></i>
                  </div>
                  <span class="nav-link-text">Traffic Reports</span>
                </a>
              </li>
            </ul>
          </div>
        </li>

        <!-- Marketing -->
        <li class="nav-item">
          <a class="nav-link p-3" data-bs-toggle="collapse" href="#marketingExamples" role="button" aria-expanded="false" aria-controls="marketingExamples">
            <div class="nav-link-icon text-primary">
              <i class="bi bi-megaphone-fill"></i>
            </div>
            <span class="nav-link-text fw-bold">Marketing</span>
          </a>
          <div class="collapse" id="marketingExamples">
            <ul class="nav flex-column ms-4">
              <li class="nav-item">
                <a class="nav-link link-secondary" href="admin_marketing-promotions.php">
                  <div class="nav-link-icon text-primary-emphasis">
                    <i class="bi bi-arrow-right-short"></i>
                  </div>
                  <span class="nav-link-text">Promotions</span>
                </a>
              </li>
              <li class="nav-item">
                <a class="nav-link link-secondary" href="admin_marketing-coupons.php">
                  <div class="nav-link-icon text-primary-emphasis">
                    <i class="bi bi-arrow-right-short"></i>
                  </div>
                  <span class="nav-link-text">Coupons</span>
                </a>
              </li>
              <li class="nav-item">
                <a class="nav-link link-secondary" href="admin_marketing-newsletter.php">
                  <div class="nav-link-icon text-primary-emphasis">
                    <i class="bi bi-arrow-right-short"></i>
                  </div>
                  <span class="nav-link-text">Newsletter</span>
                </a>
              </li>
            </ul>
          </div>
        </li>

        <li class="nav-item mt-3">
          <h6 class="py-1 text-secondary text-uppercase fs-7">System</h6>
        </li>

        <!-- Site Settings -->
        <li class="nav-item">
          <a class="nav-link p-3" data-bs-toggle="collapse" href="#settingsExamples" role="button" aria-expanded="false" aria-controls="settingsExamples">
            <div class="nav-link-icon text-primary">
              <i class="bi bi-gear-fill"></i>
            </div>
            <span class="nav-link-text fw-bold">Settings</span>
          </a>
          <div class="collapse" id="settingsExamples">
            <ul class="nav flex-column ms-4">
              <li class="nav-item">
                <a class="nav-link link-secondary" href="admin_settings-general.php">
                  <div class="nav-link-icon text-primary-emphasis">
                    <i class="bi bi-arrow-right-short"></i>
                  </div>
                  <span class="nav-link-text">General Settings</span>
                </a>
              </li>
              <li class="nav-item">
                <a class="nav-link link-secondary" href="admin_settings-users.php">
                  <div class="nav-link-icon text-primary-emphasis">
                    <i class="bi bi-arrow-right-short"></i>
                  </div>
                  <span class="nav-link-text">Users & Roles</span>
                </a>
              </li>
            </ul>
          </div>
        </li>
      </ul>
      <hr class="sidebar-divider my-4">
      <div class="bg-light rounded-3 position-relative px-4 pt-5 pb-4 mt-7">
        <div class="bsb-w-80 bsb-h-80 d-flex align-items-center justify-content-center text-bg-primary border border-5 border-white rounded-circle position-absolute top-0 start-50 translate-middle">
          <i class="bi bi-rocket-takeoff lh-1 fs-3"></i>
        </div>
        <div class="text-center">
          <h3 class="h5">E-commerce Admin Dashboard</h3>
          <p class="fs-7">Manage your products, orders, and customers with ease.</p>
          <div class="d-grid m-0">
          </div>
        </div>
      </div>
    </div>
  </aside>
