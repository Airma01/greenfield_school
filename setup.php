<?php
// setup_admin.php
// Run this script once to create an admin user

require_once 'config/db.php';

// Check if admin table exists and is empty
$check_admin = mysqli_query($conn, "SELECT COUNT(*) as count FROM admins");
$result = mysqli_fetch_assoc($check_admin);

if ($result['count'] == 0) {
    // Create default admin
    $username = 'airma';
    $full_name = 'System Administrator';
    $email = 'airma@greenfield.edu.et';
    $password = 'airma@24'; // Default password
    
    // Hash the password
    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    
    $sql = "INSERT INTO admins (username, password_hash, full_name, email) 
            VALUES ('$username', '$password_hash', '$full_name', '$email')";
    
    if (mysqli_query($conn, $sql)) {
        echo "Admin user created successfully!<br>";
        echo "Username: $username<br>";
        echo "Email: $email<br>";
        echo "Password: $password<br>";
        echo "<strong>IMPORTANT: Change this password after first login!</strong>";
    } else {
        echo "Error creating admin: " . mysqli_error($conn);
    }
} else {
    echo "Admin users already exist in the database.";
}

mysqli_close($conn);
?>