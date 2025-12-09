<?php
// CRITICAL: Ensure session is started for admin_messages.php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// =================================================================
// USER'S PROVIDED MYSQLI CONNECTION LOGIC
// =================================================================
$servername = "localhost";
$db_username = "root";
$db_password = "";
$dbname = "E_Shop";

// Create a connection to the database
$conn = new mysqli($servername, $db_username, $db_password, $dbname);

// Check the connection
if ($conn->connect_error) {
    error_log("MySQLi Connection Error: " . $conn->connect_error);
    die("Database connection failed. Please check your credentials.");
}

// Set charset
$conn->set_charset("utf8mb4");

/**
 * Service class for all message and user operations related to the admin chat.
 * ADAPTED TO USE MySQLi CONNECTION OBJECT ($conn)
 */
class MessageService {
    private mysqli $conn;

    public function __construct(mysqli $conn) {
        $this->conn = $conn;
    }

    /**
     * Fetches the list of conversation partners with the admin.
     */
    public function getConversationPartners(int $adminId): array {
        // Query to find partners, latest message, and unread count, ordered by latest activity.
        $sql = "
            SELECT 
                t1.partner_id,
                t2.first_name,
                t2.username,
                (
                    SELECT message_text 
                    FROM messages 
                    WHERE (sender_id = t1.partner_id AND receiver_id = ?) 
                       OR (sender_id = ? AND receiver_id = t1.partner_id) 
                    ORDER BY sent_at DESC 
                    LIMIT 1
                ) AS last_message,
                (
                    SELECT sent_at
                    FROM messages 
                    WHERE (sender_id = t1.partner_id AND receiver_id = ?) 
                       OR (sender_id = ? AND receiver_id = t1.partner_id) 
                    ORDER BY sent_at DESC 
                    LIMIT 1
                ) AS last_sent_at,
                (
                    SELECT COUNT(*) 
                    FROM messages 
                    WHERE sender_id = t1.partner_id AND receiver_id = ? AND is_read = 0
                ) AS unread_count
            FROM (
                SELECT DISTINCT 
                    CASE 
                        WHEN sender_id = ? THEN receiver_id 
                        ELSE sender_id 
                    END AS partner_id
                FROM messages
                WHERE sender_id = ? OR receiver_id = ?
            ) AS t1
            LEFT JOIN users t2 ON t1.partner_id = t2.id
            WHERE t1.partner_id != ? -- Exclude admin talking to themselves
            ORDER BY last_sent_at DESC
        ";
        
        $stmt = $this->conn->prepare($sql);
        // Bind 9 integer parameters for the admin ID
        $stmt->bind_param('iiiiiiiii', 
            $adminId, $adminId, 
            $adminId, $adminId, 
            $adminId, 
            $adminId, 
            $adminId, $adminId, 
            $adminId
        );
        $stmt->execute();
        $result = $stmt->get_result();
        
        $partners = [];
        while ($row = $result->fetch_assoc()) {
            // Determine display name
            $name = htmlspecialchars($row['first_name'] ?? $row['username'] ?? 'User #' . $row['partner_id']);

            $partners[] = [
                'id' => (int)$row['partner_id'],
                'name' => $name,
                'last_message' => htmlspecialchars($row['last_message'] ?? 'Start a conversation...'),
                'unread_count' => (int)$row['unread_count'],
            ];
        }
        $stmt->close();
        return $partners;
    }


    /**
     * Get all messages between the admin and a specific user.
     */
    public function getMessagesForUser(int $adminId, int $userId): array {
        $sql = "
            SELECT sender_id, message_text, sent_at
            FROM messages
            WHERE (sender_id = ? AND receiver_id = ?) 
               OR (sender_id = ? AND receiver_id = ?)
            ORDER BY sent_at ASC
        ";
        
        $stmt = $this->conn->prepare($sql);
        // Bind parameters: i = integer
        $stmt->bind_param('iiii', $adminId, $userId, $userId, $adminId);
        $stmt->execute();
        $result = $stmt->get_result();
        $messages = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        
        return $messages;
    }

    /**
     * Mark messages from a user to the admin as read.
     */
    public function markMessagesAsRead(int $userId, int $adminId): void {
        $sql = "UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('ii', $userId, $adminId);
        $stmt->execute();
        $stmt->close();
    }

    /**
     * Send a new message from the admin to a user.
     */
    public function sendMessage(int $senderId, int $receiverId, string $messageText): bool {
        if (empty($messageText) || $receiverId <= 0) {
            return false;
        }
        $sql = "INSERT INTO messages (sender_id, receiver_id, message_text) VALUES (?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        // Bind parameters: i = integer, i = integer, s = string
        $stmt->bind_param('iis', $senderId, $receiverId, $messageText);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }
}
?>
