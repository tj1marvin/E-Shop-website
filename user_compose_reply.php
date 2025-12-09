<?php
// Start the session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include the database connection file
require_once 'db_connection.php';

// Check if the user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$reply_to_id = $_GET['reply_to'] ?? null;
$error_message = '';
$success_message = '';
$original_message = null;
$prefill_subject = '';
$prefill_body = '';

// --- 1. Fetch Original Message for Context and Recipient ID ---

if (!isset($conn) || $conn->connect_error) {
    $error_message = "Database connection is unavailable.";
} elseif (!$reply_to_id || !is_numeric($reply_to_id)) {
    $error_message = "Invalid or missing message ID for reply.";
} else {
    // Fetch the original message and ensure it belongs to the current user
    $sql_fetch = "
        SELECT 
            m.message_text, m.sender_id,
            CONCAT(u.first_name, ' ', u.last_name) AS sender_name
        FROM 
            messages m 
        JOIN
            users u ON m.sender_id = u.id
        WHERE 
            m.id = ? AND m.receiver_id = ?";
    
    $stmt_fetch = $conn->prepare($sql_fetch);

    if ($stmt_fetch) {
        $stmt_fetch->bind_param("ii", $reply_to_id, $user_id);
        $stmt_fetch->execute();
        $result_fetch = $stmt_fetch->get_result();

        if ($result_fetch->num_rows === 1) {
            $original_message = $result_fetch->fetch_assoc();
            
            // Auto-generate reply body with citation and 'RE:' subject
            $original_text_preview = trim(substr($original_message['message_text'], 0, 75));

            $prefill_subject = "RE: " . $original_text_preview;
            if (strlen($original_message['message_text']) > 75) {
                $prefill_subject .= '...';
            }

            $prefill_body = "\n\n---\nOriginal Message from " . 
                            htmlspecialchars($original_message['sender_name']) . 
                            ":\n" . htmlspecialchars($original_message['message_text']);

        } else {
            $error_message = "Original message not found or you cannot reply to it.";
        }
        $stmt_fetch->close();
    } else {
        $error_message = "Database error while loading original message.";
        error_log("Failed to prepare statement for fetching message: " . $conn->error);
    }
}

// --- 2. Handle Reply Form Submission ---

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $original_message) {
    $reply_text = trim($_POST['reply_text'] ?? '');
    $recipient_id = $original_message['sender_id']; // The sender of the original message is the recipient of the reply

    if (empty($reply_text)) {
        $error_message = "Reply message cannot be empty.";
    } elseif ($recipient_id == $user_id) {
        // Prevent user from replying to themselves
        $error_message = "You cannot send a message to yourself.";
    } else {
        // Prepare the message text (combining subject and body is usually done 
        // if the database only has one text field, as is the case here).
        // For simplicity, we'll just send the user's typed reply text.
        
        $sql_insert = "INSERT INTO messages (sender_id, receiver_id, message_text, sent_at, is_read) VALUES (?, ?, ?, NOW(), 0)";
        $stmt_insert = $conn->prepare($sql_insert);

        if ($stmt_insert) {
            // 'iis' for sender_id (int), receiver_id (int), message_text (string)
            $stmt_insert->bind_param("iis", $user_id, $recipient_id, $reply_text);
            
            if ($stmt_insert->execute()) {
                $_SESSION['success_message'] = "Your reply has been successfully sent to " . htmlspecialchars($original_message['sender_name']) . ".";
                // Redirect back to the inbox or message detail
                header("Location: user_messages.php");
                exit();
            } else {
                $error_message = "Error sending your message: " . $conn->error;
            }
            $stmt_insert->close();
        } else {
            $error_message = "Internal error: Failed to prepare submission.";
            error_log("SQL Prepare Error on INSERT: " . $conn->error);
        }
    }
}


// Include the user header file (which contains the opening HTML tags and navbar)
require_once 'includes/user_header.php';
?>

<!-- ================================================================= -->
<!-- Compose Reply View -->
<!-- ================================================================= -->

<div class="container py-5">
    <div class="row">
        <div class="col-12 col-lg-8 mx-auto">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2 class="mb-0">Compose Reply</h2>
                <a href="user_messages.php" class="btn btn-outline-secondary rounded-pill">
                    <i class="bi-arrow-left me-1"></i> Back to Inbox
                </a>
            </div>

            <!-- Display status messages -->
            <?php if (!empty($success_message)): ?>
                <div class="alert alert-success alert-dismissible fade show rounded" role="alert">
                    <strong>Success!</strong> <?= htmlspecialchars($success_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger alert-dismissible fade show rounded" role="alert">
                    <strong>Error!</strong> <?= htmlspecialchars($error_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if ($original_message): ?>
                <div class="card p-4 rounded-3 shadow-lg">
                    <h5 class="mb-3 text-primary">Replying to: 
                        <span class="fw-semibold text-dark"><?= htmlspecialchars($original_message['sender_name'] ?: 'Admin') ?></span>
                    </h5>
                    <p class="text-muted">Original Subject: 
                        <span class="fw-normal"><?= htmlspecialchars($prefill_subject) ?></span>
                    </p>
                    
                    <form method="POST" action="user_compose_reply.php?reply_to=<?= htmlspecialchars($reply_to_id) ?>">
                        
                        <div class="mb-3">
                            <label for="reply_text" class="form-label fw-bold">Your Reply:</label>
                            <textarea class="form-control rounded-3" id="reply_text" name="reply_text" rows="8" required autofocus><?= htmlspecialchars($prefill_body) ?></textarea>
                            <div class="form-text">Your message will be sent to <?= htmlspecialchars($original_message['sender_name'] ?: 'Admin') ?>.</div>
                        </div>
                        
                        <button type="submit" class="btn btn-primary btn-lg rounded-pill px-4">
                            <i class="bi-send-fill me-2"></i> Send Reply
                        </button>
                    </form>
                </div>
            <?php else: ?>
                <div class="alert alert-info rounded" role="alert">
                    Cannot compose a reply. Check the URL parameters.
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<?php
// Include the user footer file
require_once 'includes/user_footer.php';
?>
