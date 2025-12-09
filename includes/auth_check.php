<?php
// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 1. Check if the user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}

// 2. Check user role. If not 'admin', redirect.
if ($_SESSION['user_role'] !== 'admin') {
    header("Location: user_dashboard.php");
    exit;
}

// Include database connection now that security checks are done.
// Note: db_connection.php must contain minimal content and no whitespace outside PHP tags.
require_once 'db_connection.php';
require_once 'admin_notification_controller.php';

// User is confirmed and authenticated.
// Fallbacks for display variables
$first_name = $_SESSION['first_name'] ?? 'Admin';
$user_email = $_SESSION['email'] ?? 'admin@example.com';
$user_role = $_SESSION['user_role'] ?? 'admin';
$systemAlertCount = 18; // Example hardcoded value
$unreadMessageCount = $unreadMessageCount ?? 0; // Assuming this is set in admin_notification_controller.php

/**
 * Image Path Handling: Simplifies the profile picture path logic.
 * We rely on the stored session path but ensure a default fallback URL.
 */
$profile_pic_path = $_SESSION['profile_pic'] ?? 'assets/img/profile/default_profile.png';

// Clean up absolute server paths which cause image reloading issues in the browser
$profile_pic_path = str_replace([
    '/Applications/XAMPP/xamppfiles/htdocs/E_Shop/', 
    'C:\\xampp\\htdocs\\E_Shop\\', 
    'C:/xampp/htdocs/E_Shop/',
    '\\', // Fix backslashes
], ['', '', '', '/'], $profile_pic_path);

// Ensure a valid default is always used if the path is empty
if (empty($profile_pic_path)) {
    $profile_pic_path = 'assets/img/profile/default_profile.png';
}

// Make the variables available globally to the header
$_SESSION['__PROFILE_PIC_PATH'] = $profile_pic_path;
$_SESSION['__FIRST_NAME'] = $first_name;
$_SESSION['__USER_EMAIL'] = $user_email;
$_SESSION['__USER_ROLE'] = $user_role;
$_SESSION['__SYSTEM_ALERTS'] = $systemAlertCount;
$_SESSION['__UNREAD_MESSAGES'] = $unreadMessageCount;

// The database connection ($conn) should be available globally after this point.
?>
