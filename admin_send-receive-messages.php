<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chat with Admin & User</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&display=swap');
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f3f4f6;
        }
    </style>
</head>
<body class="bg-gray-100 p-4 min-h-screen flex items-center justify-center">

<div class="w-full max-w-2xl bg-white rounded-lg shadow-xl overflow-hidden flex flex-col h-[80vh]">
    <header class="bg-indigo-600 text-white p-4 shadow-md flex items-center justify-between">
        <h1 class="text-xl font-semibold">Public Chat</h1>
        <div id="user-info" class="text-xs opacity-80"></div>
    </header>

    <main id="chat-container" class="flex-grow p-4 overflow-y-auto space-y-4">
        <!-- Messages will be injected here -->
        <div class="text-center text-gray-400 mt-8" id="loading-indicator">Loading messages...</div>
    </main>

    <form id="message-form" class="bg-white p-4 border-t border-gray-200 flex space-x-2">
        <input type="text" id="message-input" placeholder="Type your message..." required
               class="flex-grow rounded-full border border-gray-300 py-2 px-4 focus:outline-none focus:ring-2 focus:ring-indigo-500">
        <button type="submit"
                class="bg-indigo-600 text-white rounded-full p-3 hover:bg-indigo-700 transition duration-300 ease-in-out transform hover:scale-105 shadow-md">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
            </svg>
        </button>
    </form>
</div>

<script type="module">
    // Firebase and Firestore imports
    import { initializeApp } from "https://www.gstatic.com/firebasejs/11.6.1/firebase-app.js";
    import { getAuth, signInAnonymously, signInWithCustomToken, onAuthStateChanged } from "https://www.gstatic.com/firebasejs/11.6.1/firebase-auth.js";
    import { getFirestore, collection, addDoc, query, orderBy, onSnapshot, serverTimestamp } from "https://www.gstatic.com/firebasejs/11.6.1/firebase-firestore.js";

    // Global variables provided by the environment
    const appId = typeof __app_id !== 'undefined' ? __app_id : 'default-app-id';
    const firebaseConfig = JSON.parse(typeof __firebase_config !== 'undefined' ? __firebase_config : '{}');
    const initialAuthToken = typeof __initial_auth_token !== 'undefined' ? __initial_auth_token : null;

    // Firebase Initialization
    let app, auth, db;
    let userId = null;
    const chatContainer = document.getElementById('chat-container');
    const messageForm = document.getElementById('message-form');
    const messageInput = document.getElementById('message-input');
    const loadingIndicator = document.getElementById('loading-indicator');
    const userInfoDiv = document.getElementById('user-info');

    // Function to render a single message
    const renderMessage = (message, isOwnMessage) => {
        const messageClass = isOwnMessage ? 'bg-indigo-500 text-white rounded-br-none ml-auto' : 'bg-gray-200 text-gray-800 rounded-bl-none';
        const alignmentClass = isOwnMessage ? 'items-end' : 'items-start';

        const messageElement = `
            <div class="flex flex-col ${alignmentClass}">
                <div class="text-xs text-gray-500 mb-1">${message.senderId}</div>
                <div class="max-w-xs px-4 py-2 rounded-xl shadow-md ${messageClass} break-words">
                    ${message.text}
                </div>
            </div>
        `;
        chatContainer.innerHTML += messageElement;
    };

    // Main application setup
    const initializeAppAndAuth = async () => {
        try {
            app = initializeApp(firebaseConfig);
            auth = getAuth(app);
            db = getFirestore(app);

            // Log debug information for Firestore
            // setLogLevel('debug');

            onAuthStateChanged(auth, async (user) => {
                if (user) {
                    userId = user.uid;
                    userInfoDiv.textContent = `User ID: ${userId}`;
                    loadingIndicator.style.display = 'none';

                    // Setup real-time listener for messages
                    const messagesRef = collection(db, `artifacts/${appId}/public/data/messages`);
                    const q = query(messagesRef, orderBy('timestamp'));

                    onSnapshot(q, (snapshot) => {
                        chatContainer.innerHTML = ''; // Clear previous messages
                        snapshot.forEach((doc) => {
                            const message = doc.data();
                            const isOwnMessage = message.senderId === userId;
                            renderMessage(message, isOwnMessage);
                        });
                        chatContainer.scrollTop = chatContainer.scrollHeight; // Auto-scroll to bottom
                    }, (error) => {
                        console.error("Error fetching messages: ", error);
                        // Implement a custom modal for error messages if needed.
                    });

                    // Handle message form submission
                    messageForm.addEventListener('submit', async (e) => {
                        e.preventDefault();
                        const messageText = messageInput.value.trim();

                        if (messageText) {
                            try {
                                await addDoc(messagesRef, {
                                    text: messageText,
                                    senderId: userId,
                                    timestamp: serverTimestamp()
                                });
                                messageInput.value = ''; // Clear the input field
                            } catch (error) {
                                console.error("Error sending message: ", error);
                                // Handle error
                            }
                        }
                    });

                } else {
                    // Sign in with custom token or anonymously
                    try {
                        if (initialAuthToken) {
                            await signInWithCustomToken(auth, initialAuthToken);
                        } else {
                            await signInAnonymously(auth);
                        }
                    } catch (error) {
                        console.error("Error signing in: ", error);
                        loadingIndicator.textContent = 'Failed to load chat. Please try again later.';
                    }
                }
            });

        } catch (error) {
            console.error("Firebase initialization failed: ", error);
            loadingIndicator.textContent = 'Failed to load chat. Please check configuration.';
        }
    };

    window.onload = initializeAppAndAuth;

</script>
</body>
</html>

