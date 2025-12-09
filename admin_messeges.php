<?php

class AdminMessagesModel {
    private $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Get all users with the 'customer' role.
     * @return array
     */
    public function getCustomers(): array {
        $stmt = $this->pdo->prepare("SELECT id, username FROM users WHERE user_role = 'customer'");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get all messages between the admin and a specific user.
     * @param int $adminId
     * @param int $userId
     * @return array
     */
    public function getMessagesForUser(int $adminId, int $userId): array {
        $stmt = $this->pdo->prepare("
            SELECT id, sender_id, message_text, sent_at, is_read
            FROM messages
            WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)
            ORDER BY sent_at ASC
        ");
        $stmt->execute([$adminId, $userId, $userId, $adminId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Mark messages from a user to the admin as read.
     * @param int $userId
     * @param int $adminId
     * @return void
     */
    public function markMessagesAsRead(int $userId, int $adminId): void {
        $stmt = $this->pdo->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ?");
        $stmt->execute([$userId, $adminId]);
    }

    /**
     * Send a new message from the admin to a user.
     * @param int $senderId
     * @param int $receiverId
     * @param string $messageText
     * @return bool
     */
    public function sendMessage(int $senderId, int $receiverId, string $messageText): bool {
        if (empty($messageText) || !$receiverId) {
            return false;
        }
        $stmt = $this->pdo->prepare("INSERT INTO messages (sender_id, receiver_id, message_text) VALUES (?, ?, ?)");
        return $stmt->execute([$senderId, $receiverId, $messageText]);
    }
}
