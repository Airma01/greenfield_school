<?php
// config/db.php
// Database connection for Greenfield School Management System

$host = 'localhost';
$username = 'root';
$password = '';
$database = 'greenfield_school';

// Create connection
$conn = mysqli_connect($host, $username, $password, $database);

// Check connection
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
    
}

// Set charset to UTF-8
mysqli_set_charset($conn, "utf8mb4");

// Function to escape input
function escape($conn, $data) {
    return mysqli_real_escape_string($conn, $data);
}
?>