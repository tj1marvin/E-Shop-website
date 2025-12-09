<?php
// NOTE: db_connection.php should have already started the session
// if (session_status() == PHP_SESSION_NONE) { session_start(); }

// Simple example authentication check
// Customize this logic to check if the user is truly an admin (e.g., check a 'role' field in the session)
if (!isset($_SESSION['user_id'])) {
    // Redirect to login page if not authenticated
    header("Location: login.php"); 
    exit();
}
// Optionally check role
// if ($_SESSION['user_role'] !== 'admin') {
//     header("Location: unauthorized.php"); 
//     exit();
// }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Chat | E-Shop Dashboard</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" xintegrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <!-- Bootstrap Icons (used for the send button) -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        /* Custom styles to force the chat window height */
        .h-\[80vh\] {
            height: 80vh;
        }
        /* Custom scrollbar styling for better chat UX */
        #message-display::-webkit-scrollbar,
        #conversation-list::-webkit-scrollbar {
            width: 8px;
        }
        #message-display::-webkit-scrollbar-thumb,
        #conversation-list::-webkit-scrollbar-thumb {
            background-color: #ced4da;
            border-radius: 4px;
        }
    </style>
</head>
<body>
<!-- This is where your navigation/dashboard content would typically go -->
<div class="container-fluid">
