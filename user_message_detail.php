<?php
// Start the session if it hasn't been started yet
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include the database connection file. $conn should be established here.
require_once 'db_connection.php';

// Check if the user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$message = null;
$message_id = $_GET['id'] ?? null;
$error = '';

// CRITICAL CHECK: Ensure the database connection is still valid before proceeding.
if (!isset($conn) || $conn->connect_error) {
    // If $conn is not set or has an error, stop here and show the error.
    $error = "Database connection is unavailable. Please check your db_connection.php file.";
} elseif (!$message_id || !is_numeric($message_id)) {
    $error = "Invalid message ID provided.";
} else {
    // --- 1. Fetch the message details and ensure it belongs to the user ---
    // IMPORTANT: We also need to fetch the sender_id (Admin's ID) for the reply link.
    $sql_fetch = "
        SELECT 
            m.id, 
            m.message_text, 
            m.sent_at, 
            m.is_read,
            m.sender_id, /* ADDED: Fetch sender ID for reply target */
            CONCAT(u.first_name, ' ', u.last_name) AS sender_name
        FROM 
            messages m 
        JOIN
            users u ON m.sender_id = u.id
        WHERE 
            m.id = ? AND m.receiver_id = ?";
    
    $stmt_fetch = $conn->prepare($sql_fetch);

    if ($stmt_fetch) {
        $stmt_fetch->bind_param("ii", $message_id, $user_id);
        $stmt_fetch->execute();
        $result_fetch = $stmt_fetch->get_result();

        if ($result_fetch->num_rows === 1) {
            $message = $result_fetch->fetch_assoc();
            
            // --- 2. Mark the message as read if it hasn't been already ---
            if ($message['is_read'] == 0) {
                $sql_update = "UPDATE messages SET is_read = 1 WHERE id = ? AND receiver_id = ?";
                $stmt_update = $conn->prepare($sql_update);
                if ($stmt_update) {
                    $stmt_update->bind_param("ii", $message_id, $user_id);
                    $stmt_update->execute();
                    $stmt_update->close();
                } else {
                    error_log("Failed to prepare statement for marking message as read: " . $conn->error);
                }
            }
        } else {
            // Message not found or does not belong to the user
            $error = "Message not found or you do not have permission to view it.";
        }
        $stmt_fetch->close();
    } else {
        $error = "Failed to prepare message retrieval query. Connection may be invalid.";
        error_log("Failed to prepare statement for fetching message: " . $conn->error);
    }
}

// Include the user header file (which contains the opening HTML tags and navbar)
require_once 'includes/user_header.php';
?>

<!-- ================================================================= -->
<!-- User Message Detail View -->
<!-- ================================================================= -->

<div class="container py-5">
    <div class="row">
        <div class="col-12 col-lg-8 mx-auto">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2 class="mb-0">Message Details</h2>
                <a href="user_messages.php" class="btn btn-outline-secondary rounded-pill">
                    <i class="bi-arrow-left me-1"></i> Back to Inbox
                </a>
            </div>

            <?php if ($error): ?>
                <!-- Display error message if the message could not be fetched -->
                <div class="alert alert-danger rounded" role="alert">
                    <i class="bi-exclamation-triangle-fill me-2"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php elseif ($message): ?>
                <!-- Display the message details -->
                <div class="card p-5 rounded-3 shadow-lg">
                    
                    <?php 
                        $subject_raw = trim(substr($message['message_text'], 0, 75));
                        $subject = htmlspecialchars($subject_raw);
                        if (strlen($message['message_text']) > 75) {
                            $subject .= '...';
                        }
                    ?>
                    <h1 class="card-title mb-4 fw-bold">
                        <?= $subject ?: '(No Subject)' ?>
                    </h1>

                    <div class="d-flex justify-content-between align-items-center mb-4 border-bottom pb-3">
                        <div>
                            <p class="mb-0 text-muted">
                                From: <span class="fw-semibold text-dark"><?= htmlspecialchars($message['sender_name'] ?: 'System') ?></span>
                            </p>
                        </div>
                        <div>
                            <p class="mb-0 text-muted">
                                Date: <?= htmlspecialchars(date('F j, Y, g:i A', strtotime($message['sent_at']))) ?>
                            </p>
                        </div>
                    </div>

                    <div class="card-body px-0 pt-0">
                        <!-- Use nl2br to convert newlines in the database content to HTML breaks -->
                        <div class="message-content fs-5" style="line-height: 1.8;">
                            <?= nl2br(htmlspecialchars($message['message_text'])) ?>
                        </div>
                    </div>

                    <div class="mt-4 pt-3 border-top d-flex justify-content-end">
                        <!-- NEW: Reply Button -->
                        <a href="user_compose_reply.php?reply_to=<?= $message['id'] ?>" class="btn btn-primary rounded-pill me-2">
                            <i class="bi-reply-fill me-1"></i> Reply to <?= htmlspecialchars($message['sender_name'] ?: 'Admin') ?>
                        </a>

                        <a href="user_messages.php" class="btn btn-secondary rounded-pill">
                            <i class="bi-arrow-left me-1"></i> Back to Inbox
                        </a>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<?php
// Include the user footer file
require_once 'includes/user_footer.php';
?>
