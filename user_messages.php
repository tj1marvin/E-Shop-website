<?php
// Start the session if it hasn't been started yet
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include the database connection file
require_once 'db_connection.php';

// Check if the user is logged in (Assuming $_SESSION['user_id'] holds the users.id)
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
// Fetch status messages from session and clear them
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message']);
unset($_SESSION['error_message']); 

// --- Message Management Logic (Controller Actions) ---
$action = $_GET['action'] ?? 'list';
$message_id = $_GET['id'] ?? null;

// Function to update the read status of a message
function update_message_status($conn, $message_id, $user_id, $status, $action_name) {
    // FIX: Using correct table (messages) and column (receiver_id)
    $sql_update = "UPDATE messages SET is_read = ? WHERE id = ? AND receiver_id = ?";
    $stmt_update = $conn->prepare($sql_update);
    if ($stmt_update) {
        // 'iii' for is_read (tinyint), message_id (int), user_id (int)
        $stmt_update->bind_param("iii", $status, $message_id, $user_id);
        $stmt_update->execute();
        if ($stmt_update->affected_rows > 0) {
            $_SESSION['success_message'] = "Message #{$message_id} marked as {$action_name}.";
        } else {
            $_SESSION['error_message'] = "Could not change status for message #{$message_id}. It may have already been {$action_name}.";
        }
        $stmt_update->close();
    } else {
        error_log("SQL Prepare Error in update_message_status: " . $conn->error);
        $_SESSION['error_message'] = "Internal error while preparing to update message status.";
    }
}

if ($message_id) {
    if ($action === 'mark_read') {
        update_message_status($conn, $message_id, $user_id, 1, 'read');
        header("Location: user_messages.php");
        exit();
    } elseif ($action === 'mark_unread') {
        update_message_status($conn, $message_id, $user_id, 0, 'unread');
        header("Location: user_messages.php");
        exit();
    }
}


// --- Data Fetching for List View ---

// FIX: JOIN the users table to get the sender's name (first_name and last_name).
// FIX: Use correct table (messages), recipient column (receiver_id), and date column (sent_at).
$sql_messages = "
    SELECT 
        m.id, 
        m.message_text, 
        m.sent_at, 
        m.is_read, 
        CONCAT(u.first_name, ' ', u.last_name) AS sender_name
    FROM 
        messages m
    JOIN
        users u ON m.sender_id = u.id
    WHERE 
        m.receiver_id = ? 
    ORDER BY 
        m.sent_at DESC
";
$stmt_messages = $conn->prepare($sql_messages);

$messages = [];

// FIX: Added error check here to prevent the 'bind_param on bool' error
if ($stmt_messages === false) {
    // If preparation failed, log the error and set a user-friendly message
    error_log("SQL Prepare Error: " . $conn->error);
    $error_message = "Internal error: Could not load messages due to a database issue.";
} else {
    $stmt_messages->bind_param("i", $user_id);
    $stmt_messages->execute();
    $result_messages = $stmt_messages->get_result();

    while ($message = $result_messages->fetch_assoc()) {
        $messages[] = $message;
    }

    $stmt_messages->close();
}

// NOTE: Connection MUST NOT be closed here, as user_header.php needs it!
// $conn->close();

// Include the user header file (which contains the opening HTML tags and navbar)
require_once 'includes/user_header.php';
?>

<!-- ================================================================= -->
<!-- User Messages View -->
<!-- ================================================================= -->

<div class="container py-5">
    <div class="row">
        <div class="col-12 col-lg-10 mx-auto">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2 class="mb-0">My Inbox</h2>
                <span class="text-muted fs-5"><?= count($messages) ?> Total Messages</span>
            </div>

            <!-- Display status messages -->
            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show rounded" role="alert">
                    <strong>Success!</strong> <?= htmlspecialchars($success_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show rounded" role="alert">
                    <strong>Error!</strong> <?= htmlspecialchars($error_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($messages)): ?>
                <?php foreach ($messages as $message): ?>
                    <?php 
                        $is_unread = $message['is_read'] == 0;
                        // Use Bootstrap classes to make unread messages stand out
                        $card_class = $is_unread ? 'border-start border-4 border-primary shadow-lg bg-light' : 'shadow-sm';
                        $text_weight = $is_unread ? 'fw-bold' : 'fw-normal';
                        
                        // FIX: Create a subject from the first part of the message_text (max 75 characters)
                        $subject = htmlspecialchars(trim(substr($message['message_text'], 0, 75)));
                        if (strlen($message['message_text']) > 75) {
                            $subject .= '...';
                        }
                    ?>
                    <div class="card p-4 mb-3 rounded-3 <?= $card_class ?>">
                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center">
                            
                            <!-- Message Info -->
                            <div class="flex-grow-1 overflow-hidden me-md-3">
                                <!-- Subject Link to Detail View -->
                                <a href="user_message_detail.php?id=<?= $message['id'] ?>" class="text-decoration-none text-dark">
                                    <h5 class="mb-1 text-truncate <?= $text_weight ?>">
                                        <?= $subject ?: '(No Subject)' ?>
                                    </h5>
                                </a>
                                <small class="text-muted d-block">
                                    <span class="<?= $text_weight ?>">
                                        <?= $is_unread ? 'NEW' : 'Read' ?>
                                    </span> 
                                    <span class="mx-2">|</span>
                                    From: <span class="fw-semibold"><?= htmlspecialchars($message['sender_name'] ?: 'System Admin') ?></span> 
                                    <span class="mx-2 d-none d-md-inline">|</span> 
                                    Date: <?= htmlspecialchars(date('M j, Y H:i', strtotime($message['sent_at']))) ?>
                                </small>
                            </div>

                            <!-- Actions -->
                            <div class="mt-3 mt-md-0 d-flex flex-shrink-0 align-items-center">
                                <a href="user_message_detail.php?id=<?= $message['id'] ?>" class="btn btn-primary btn-sm rounded-pill px-3 me-2">
                                    <i class="bi-eye me-1"></i> View
                                </a>
                                
                                <?php if ($is_unread): ?>
                                    <a href="user_messages.php?action=mark_read&id=<?= $message['id'] ?>" class="btn btn-outline-success btn-sm rounded-pill px-3">
                                        Mark Read
                                    </a>
                                <?php else: ?>
                                    <a href="user_messages.php?action=mark_unread&id=<?= $message['id'] ?>" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                                        Mark Unread
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="alert alert-info rounded" role="alert">
                    <i class="bi-info-circle me-2"></i> Your inbox is empty. No messages found.
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<?php
// Include the user footer file
require_once 'includes/user_footer.php';
?>
