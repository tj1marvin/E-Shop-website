<?php
// Include the header file for database connection and other common includes.
require_once 'includes/header.php';

// Check for a valid database connection.
if (!isset($conn) || $conn->connect_error) {
    die("Error: Database connection failed. Please check your 'includes/header.php' file.");
}

$message = '';
$msg_type = '';

// --- PHP Logic for Sending Emails ---

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['send_newsletter'])) {
    $subject = trim($_POST['subject']);
    $body = trim($_POST['body']);

    // Basic server-side validation.
    if (empty($subject) || empty($body)) {
        $message = "Subject and body cannot be empty.";
        $msg_type = "danger";
    } else {
        // Fetch all newsletter subscriber emails from the database.
        $sql = "SELECT email FROM newsletter_subscribers";
        $result = $conn->query($sql);
        
        // Check if the query was successful before trying to use the result.
        if ($result) {
            if ($result->num_rows > 0) {
                $to_emails = [];
                while ($row = $result->fetch_assoc()) {
                    $to_emails[] = $row['email'];
                }
                
                $to = implode(",", $to_emails); // Create a comma-separated list of emails.
                
                // Set up headers for the email.
                $headers = 'From: your-email@example.com' . "\r\n" .
                           'Reply-To: your-email@example.com' . "\r\n" .
                           'Content-type: text/html; charset=UTF-8' . "\r\n" .
                           'X-Mailer: PHP/' . phpversion();
    
                // Note: This is a basic mail() function call. For production, consider using a dedicated email library (like PHPMailer or SwiftMailer) and an SMTP server for better reliability and delivery.
                if (mail($to, $subject, $body, $headers)) {
                    $message = "Newsletter sent successfully to all subscribers!";
                    $msg_type = "success";
                } else {
                    $message = "Failed to send the newsletter. Please check your server's mail configuration.";
                    $msg_type = "danger";
                }
            } else {
                $message = "No subscribers found to send the newsletter to.";
                $msg_type = "info";
            }
        } else {
             $message = "Database query failed: " . $conn->error;
             $msg_type = "danger";
        }
    }
}

// --- PHP Logic for Deleting a Subscriber ---
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id']) && is_numeric($_GET['id'])) {
    $subscriber_id = $_GET['id'];
    
    // Use a prepared statement for safe deletion.
    $sql = "DELETE FROM newsletter_subscribers WHERE id = ?";
    $stmt = $conn->prepare($sql);
    
    if ($stmt) {
        $stmt->bind_param("i", $subscriber_id);
        if ($stmt->execute()) {
            $message = "Subscriber deleted successfully!";
            $msg_type = "success";
        } else {
            $message = "Error deleting subscriber: " . $stmt->error;
            $msg_type = "danger";
        }
        $stmt->close();
    } else {
        $message = "Database error: " . $conn->error;
        $msg_type = "danger";
    }
}


// Fetch all existing newsletter subscribers.
$sql = "SELECT * FROM newsletter_subscribers ORDER BY subscribed_at DESC";
$result = $conn->query($sql);

?>

<!-- Main content container -->
<main class="container-fluid py-4">
    <div class="row">
        <div class="col-12 text-center mb-4">
            <h2 class="display-5">Newsletter Management</h2>
            <p class="lead">Manage your list of subscribers and send out newsletters.</p>
        </div>
    </div>

    <!-- Message display area -->
    <?php if ($message): ?>
        <div class="row">
            <div class="col-md-8 mx-auto">
                <div class="alert alert-<?php echo htmlspecialchars($msg_type); ?> alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="row">
        <!-- Section for sending a newsletter -->
        <div class="col-lg-4 mb-4">
            <div class="card shadow rounded-4 border-0">
                <div class="card-header bg-primary text-white text-center rounded-top-4">
                    <h5 class="mb-0">Send New Newsletter</h5>
                </div>
                <div class="card-body">
                    <form action="admin_marketing-newsletter.php" method="POST">
                        <div class="mb-3">
                            <label for="subject" class="form-label">Subject</label>
                            <input type="text" class="form-control" id="subject" name="subject" required>
                        </div>
                        <div class="mb-3">
                            <label for="body" class="form-label">Email Content</label>
                            <textarea class="form-control" id="body" name="body" rows="8" required></textarea>
                        </div>
                        <div class="d-grid">
                            <button type="submit" name="send_newsletter" class="btn btn-primary btn-lg">Send Newsletter</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Section for displaying existing subscribers -->
        <div class="col-lg-8">
            <div class="card shadow rounded-4 border-0">
                <div class="card-header bg-info text-white text-center rounded-top-4">
                    <h5 class="mb-0">Newsletter Subscribers</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr class="bg-light">
                                    <th scope="col">ID</th>
                                    <th scope="col">Email</th>
                                    <th scope="col">Subscription Date</th>
                                    <th scope="col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                // Re-run the query and handle potential failure again.
                                $sql_subscribers = "SELECT * FROM newsletter_subscribers ORDER BY subscribed_at DESC";
                                $result_subscribers = $conn->query($sql_subscribers);
                                
                                if ($result_subscribers && $result_subscribers->num_rows > 0): ?>
                                    <?php while($row = $result_subscribers->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($row['id']); ?></td>
                                            <td><?php echo htmlspecialchars($row['email']); ?></td>
                                            <td><?php echo htmlspecialchars($row['subscribed_at']); ?></td>
                                            <td>
                                                <a href="admin_marketing-newsletter.php?action=delete&id=<?php echo htmlspecialchars($row['id']); ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to delete this subscriber?');">Delete</a>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="text-center py-4">
                                            <?php echo ($result_subscribers) ? "No subscribers found." : "Error fetching subscribers."; ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php
// Include the footer file.
require_once 'includes/footer.php';
?>
