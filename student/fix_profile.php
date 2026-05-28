<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../config/db.php';

$student_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'reset') {
    // Reset profile picture to default
    $update_sql = "UPDATE students SET profile_picture = 'default.png' WHERE student_id = ?";
    $update_stmt = $conn->prepare($update_sql);
    $update_stmt->bind_param("i", $student_id);
    
    if ($update_stmt->execute()) {
        $message = "Profile picture reset to default successfully!";
        $success = true;
    } else {
        $message = "Failed to reset profile picture!";
        $success = false;
    }
    $update_stmt->close();
    
    header("Location: dashboard.php?message=" . urlencode($message) . "&success=" . $success);
    exit();
}
?>