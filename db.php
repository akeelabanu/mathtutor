<?php
// Configuration for the Database
$servername = "localhost";
$db_username = "root"; // Assuming 'root' as per your provided code
$db_password = "";      // Assuming no password as per your provided code
$database = "tuition_system"; // Consistent database name used throughout

// Create connection
$conn = new mysqli($servername, $db_username, $db_password, $database);

// Check connection
if ($conn->connect_error) {
    // Stop execution and display error if connection fails
    die("DB Connection Failed: " . $conn->connect_error);
}

// Optionally set character set
$conn->set_charset("utf8mb4");

// Start session if it hasn't been started already
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>