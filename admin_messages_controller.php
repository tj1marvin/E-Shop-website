<?php
/**
 * admin_messages_controller.php
 * Handles user input and controls the flow between the Model and the View.
 */

// Enable error reporting
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Include dependencies
require_once __DIR__ . '/db_connection.php'; // Provides $conn
require_once __DIR__ . '/admin_messages_model.php';

// Instantiate the Model, passing the established database connection.
$model = new AdminMessagesModel($conn);

// --- Admin ID and Session Check ---
// IMPORTANT: Replace the placeholder ID (1) with your actual session logic.
$adminUserId = isset($_SESSION['admin_user_id']) ? (int)$_SESSION['admin_user_id'] : 2; 

if ($adminUserId === 0) {
    die("Authentication Error: Admin user ID is not set in session.");
}

// --- Handle Form Submissions (Sending a message) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    $receiverId = isset($_POST['receiver_id']) ? (int)$_POST['receiver_id'] : 0;
    $messageText = trim($_POST['message_text'] ?? '');
    
    if ($receiverId > 0 && !empty($messageText)) {
        $model->sendMessage($adminUserId, $receiverId, $messageText);
    }
    
    // Redirect to the same user's chat to prevent form resubmission
    header("Location: admin_messages_controller.php?user_id=" . $receiverId);
    exit;
}

// --- Fetch Data for the View ---

// 1. Get the list of all potential conversation partners (customers)
$users = $model->getConversationPartners($adminUserId);

// 2. Initialize variables for the selected chat view
$selectedUser = null;
$messages = [];
$selectedUserId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;

if ($selectedUserId > 0) {
    // A. Find the selected user details from the fetched list
    foreach ($users as $user) {
        if ($user['id'] === $selectedUserId) {
            $selectedUser = $user;
            break;
        }
    }
    
    // B. If a valid user is selected, fetch their message history
    if ($selectedUser) {
        $messages = $model->getMessagesForUser($adminUserId, $selectedUserId);
        
        // C. Mark all new messages from the customer as read
        $model->markMessagesAsRead($selectedUserId, $adminUserId);
        
        // D. Re-fetch user list immediately to update any unread count badge (though not implemented in this view yet)
        $users = $model->getConversationPartners($adminUserId);
    }
}

// --- Display the View ---
// Pass the prepared variables to the view file for rendering.
require_once __DIR__ . '/admin_messages_view.php';
?>