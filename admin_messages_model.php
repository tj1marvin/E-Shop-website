<?php
/**
 * admin_messages_model.php
 * Handles all database operations for the admin chat feature.
 */

class AdminMessagesModel {
    private mysqli $conn;

    public function __construct(mysqli $conn) {
        $this->conn = $conn;
    }

    /**
     * Fetches all users who have participated in a conversation with the admin.
     * This query is complex as it also fetches the customer's name for the sidebar list.
     * In a simple implementation, this might just fetch all users from the 'users' table.
     * @param int $adminId The ID of the currently logged-in admin.
     * @return array List of conversation partners.
     */
    public function getConversationPartners(int $adminId): array {
        // NOTE: The previous complex query for fetching partners and unread counts is
        // condensed here to a simpler list of all users for the MVC structure provided.
        // For a more robust app, use the complex query from the previous attempt.
        $sql = "SELECT id, username, first_name FROM users WHERE id != ? ORDER BY id ASC";
        
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $partners = [];
        while ($row = $result->fetch_assoc()) {
            // Determine display name
            $name = htmlspecialchars($row['first_name'] ?? $row['username'] ?? 'User #' . $row['id']);
            $partners[] = [
                'id' => (int)$row['id'],
                'username' => $name, // Use name for consistency
            ];
        }
        $stmt->close();
        return $partners;
    }

    /**
     * Retrieves all messages between the admin and a specified customer.
     * @param int $adminId The ID of the admin user.
     * @param int $userId The ID of the customer user.
     * @return array List of message records.
     */
    public function getMessagesForUser(int $adminId, int $userId): array {
        $sql = "
            SELECT sender_id, receiver_id, message_text, sent_at 
            FROM messages
            WHERE (sender_id = ? AND receiver_id = ?) 
               OR (sender_id = ? AND receiver_id = ?)
            ORDER BY sent_at ASC
        ";
        
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('iiii', $adminId, $userId, $userId, $adminId);
        $stmt->execute();
        $result = $stmt->get_result();
        $messages = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        
        // IMPORTANT: Renaming 'sent_at' to 'created_at' to match the variable name used in the View
        foreach ($messages as $key => $message) {
            $messages[$key]['created_at'] = $message['sent_at'];
            unset($messages[$key]['sent_at']);
        }
        
        return $messages;
    }

    /**
     * Marks all unread messages from a customer to the admin as read.
     * @param int $userId The ID of the customer.
     * @param int $adminId The ID of the admin.
     */
    public function markMessagesAsRead(int $userId, int $adminId): void {
        // Assuming 'is_read' is the column name in the 'messages' table.
        $sql = "UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('ii', $userId, $adminId);
        $stmt->execute();
        $stmt->close();
    }

    /**
     * Inserts a new message record into the database.
     * @param int $senderId The ID of the sender (admin).
     * @param int $receiverId The ID of the receiver (customer).
     * @param string $messageText The content of the message.
     * @return bool True on success, false on failure.
     */
    public function sendMessage(int $senderId, int $receiverId, string $messageText): bool {
        if (empty($messageText) || $receiverId <= 0) {
            return false;
        }
        // Using sent_at, which should default to CURRENT_TIMESTAMP in the DB schema
        $sql = "INSERT INTO messages (sender_id, receiver_id, message_text) VALUES (?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('iis', $senderId, $receiverId, $messageText);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }
    
    /**
     * Counts the number of messages sent to the admin that have not been read.
     * @param int $adminId The ID of the currently logged-in admin.
     * @return int The count of unread messages.
     */
    public function getUnreadMessageCount(int $adminId): int {
        // SQL query to count all rows where the message is for the admin and is_read is 0 (unread).
        $sql = "SELECT COUNT(*) AS unread_count FROM messages WHERE receiver_id = ? AND is_read = 0";
        
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result && $row = $result->fetch_assoc()) {
            $stmt->close();
            return (int)$row['unread_count'];
        }
        
        $stmt->close();
        return 0;
    }
}
?>
