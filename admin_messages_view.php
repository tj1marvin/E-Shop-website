<?php
/**
 * admin_messages_view.php
 * Renders the HTML interface for the admin message panel.
 * Expects variables: $users, $selectedUser, $messages, $adminUserId
 */

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Messages</title>
    <!-- Load Tailwind CSS from CDN for styling -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            background-color: #f3f4f6;
            font-family: 'Inter', sans-serif;
        }
        .container {
            /* Full height to contain the chat window */
            max-width: 1200px; 
        }
        .h-screen-chat {
            /* Calculate height for a good chat window size, minus some margin */
            height: calc(100vh - 40px);
        }
        .message-container {
            /* Ensure the message box is scrollable and fills the space */
            flex-grow: 1;
        }
        .chat-bubble {
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body class="antialiased">
    <div class="container mx-auto p-4 flex flex-col h-screen-chat">
        
        <h1 class="text-3xl font-extrabold text-gray-900 mb-6 border-b pb-2">
            Customer Support Chat <a href="admin_dashboard.php">Back</a>
            <span class="text-sm font-normal text-gray-500 ml-2"> (Admin ID: <?php echo $adminUserId; ?>)</span>
        </h1>

        <div class="flex flex-col md:flex-row flex-grow bg-white rounded-xl shadow-2xl overflow-hidden">
            <!-- Sidebar for User List -->
            <div class="w-full md:w-1/4 bg-gray-50 border-r border-gray-200 p-4 overflow-y-auto">
                <h2 class="text-xl font-bold mb-4 text-center text-gray-800">Conversation Partners</h2>
                <ul>
                    <?php foreach ($users as $user): ?>
                        <li class="mb-2">
                            <!-- Link to load conversation in the controller -->
                            <a href="?user_id=<?php echo htmlspecialchars($user['id']); ?>" 
                               class="block p-3 rounded-lg transition duration-300 ease-in-out hover:bg-blue-100 flex justify-between items-center 
                                   <?php echo ($selectedUser && $selectedUser['id'] == $user['id']) ? 'bg-blue-200 font-semibold border-l-4 border-blue-600' : ''; ?>">
                                <span class="text-gray-700 truncate"><?php echo htmlspecialchars($user['username']); ?></span>
                                <!-- Note: Unread message count badge is not implemented in this version, but would go here -->
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <!-- Main Content Area for Messages -->
            <div class="w-full md:w-3/4 flex flex-col">
                <?php if ($selectedUser): ?>
                    <!-- Chat Header -->
                    <div class="p-4 border-b border-gray-200 bg-white">
                        <h2 class="text-xl font-bold text-gray-800">
                            Chat with <span class="text-blue-600"><?php echo htmlspecialchars($selectedUser['username']); ?></span>
                        </h2>
                    </div>
                    
                    <!-- Messages Display Area -->
                    <div class="message-container p-6 overflow-y-auto flex flex-col" id="message-container">
                        <?php foreach ($messages as $message): ?>
                            <?php 
                                // Check if the sender is the current admin user
                                $isSender = ($message['sender_id'] == $adminUserId);
                                
                                // Apply conditional styling
                                $alignmentClass = $isSender ? 'ml-auto' : 'mr-auto';
                                $bgColorClass = $isSender ? 'bg-blue-600 text-white' : 'bg-gray-200 text-gray-800';
                            ?>
                            <div class="flex mb-4 <?php echo $isSender ? 'justify-end' : 'justify-start'; ?>">
                                <div class="chat-bubble p-3 rounded-xl max-w-xs md:max-w-md <?php echo $alignmentClass; ?> <?php echo $bgColorClass; ?>">
                                    <p class="text-sm"><?php echo htmlspecialchars($message['message_text']); ?></p>
                                    <span class="block text-xs mt-1 opacity-80 text-right">
                                        <?php 
                                            // Using 'created_at' which is aliased from 'sent_at' in the Model
                                            echo htmlspecialchars(date('M j, Y, g:i a', strtotime($message['created_at']))); 
                                        ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Message Input Form -->
                    <div class="p-4 border-t border-gray-200 bg-white">
                        <form action="admin_messages_controller.php" method="POST" class="flex items-center">
                            <input type="hidden" name="receiver_id" value="<?php echo htmlspecialchars($selectedUser['id']); ?>">
                            <input type="text" name="message_text" placeholder="Type a message..." 
                                   class="flex-1 rounded-full px-4 py-2 border border-gray-300 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors" 
                                   required>
                            <button type="submit" name="send_message" 
                                    class="ml-2 bg-blue-500 text-white rounded-full p-3 hover:bg-blue-600 transition-colors duration-200 shadow-md">
                                <!-- Send icon -->
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                                </svg>
                            </button>
                        </form>
                    </div>

                <?php else: ?>
                    <div class="flex-1 flex items-center justify-center text-gray-400 text-xl">
                        <p>← Please select a customer from the list to view the chat.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
        // Scroll the message container to the bottom on page load.
        document.addEventListener('DOMContentLoaded', function() {
            const messageContainer = document.getElementById('message-container');
            if (messageContainer) {
                messageContainer.scrollTop = messageContainer.scrollHeight;
            }
        });
    </script>
</body>
</html>
