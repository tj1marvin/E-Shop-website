<?php
// Configuration for the database connection
// !!! IMPORTANT: CHANGE THESE VALUES FOR YOUR PRODUCTION ENVIRONMENT !!!
$servername = "localhost";
$db_username = "root";
$db_password = "";
$dbname = "E_Shop";

// Create a connection to the database
$conn = new mysqli($servername, $db_username, $db_password, $dbname);

// Check the connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}


// You can now use the $conn variable in any file that includes this one.
?>
