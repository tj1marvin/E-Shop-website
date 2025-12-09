<?php
/**
 * admin_notification_controller.php
 * Fetches data needed for displaying admin notifications,
 * primarily the count of unread customer messages.
 * This file is typically included in the admin dashboard or header template.
 */

// Enable error reporting (optional, but useful for development)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 1. Include dependencies
// These files must be included to access the database connection ($conn) 
// and the AdminMessagesModel class.
require_once __DIR__ . '/db_connection.php'; 
require_once __DIR__ . '/admin_messages_model.php'; 

// 2. Define the Admin User ID
// This must be consistent with how you identify the admin in the session.
// Defaulting to 1 if not set is a temporary measure for local testing.
$adminUserId = isset($_SESSION['admin_user_id']) ? (int)$_SESSION['admin_user_id'] : 2;

// Initialize the unread count variable
$unreadCount = 0;

// 3. Check for valid connection and admin ID before proceeding
if (isset($conn) && $adminUserId > 0) {
    try {
        // Instantiate the Model to access database methods
        $messageModel = new AdminMessagesModel($conn);
        
        // Call the method to get the unread message count
        // This replaces the old global function getUnreadMessageCount()
        $unreadCount = $messageModel->getUnreadMessageCount($adminUserId);
        
    } catch (Exception $e) {
        // Log the error if the model instantiation or method call fails
        error_log("Error fetching unread message count: " . $e->getMessage());
        $unreadCount = 0; // Ensure count remains 0 on failure
    }
}

// The variable $unreadCount is now ready to be used in your dashboard or header view.
?>
