<?php
// auth/auth_check.php - FIXED VERSION
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and has the required role
function check_auth($required_role = null) {
    // Check if session variables exist
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        $_SESSION['redirect_url'] = $_SERVER['REQUEST_URI'] ?? '';
        header("Location: login.php");
        exit();
    }
    
    // Check if user has the required role
    if ($required_role && $_SESSION['role'] !== $required_role) {
        // Redirect to appropriate dashboard
        $role = $_SESSION['role'];
        header("Location: ../$role/dashboard.php");
        exit();
    }
    
    return array(
        'id' => $_SESSION['user_id'],
        'role' => $_SESSION['role'],
        'full_name' => $_SESSION['full_name'] ?? '',
        'email' => $_SESSION['email'] ?? ''
    );
}

// Simple function to get current user info - RENAMED to avoid conflict
function get_session_user() {  // CHANGED FROM get_current_user()
    if (isset($_SESSION['user_id'])) {
        return array(
            'id' => $_SESSION['user_id'],
            'role' => $_SESSION['role'],
            'full_name' => $_SESSION['full_name'] ?? '',
            'email' => $_SESSION['email'] ?? '',
            'teacher_code' => $_SESSION['teacher_code'] ?? '',
            'student_code' => $_SESSION['student_code'] ?? ''
        );
    }
    return null;
}

// Function to check if user is logged in
function is_logged_in() {
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

// Function to get user role
function get_user_role() {
    return $_SESSION['role'] ?? null;
}

// Function to logout
function logout_user() {
    $_SESSION = array();
    session_destroy();
    header("Location: login.php");
    exit();
}
?>