<?php
require_once '../auth/auth_check.php';
require_once '../config/db.php';

if (!isset($_GET['id']) || empty($_GET['id'])) {
    die("Student ID not provided");
}

$student_id = $_GET['id'];

// Get student info
$sql = "SELECT * FROM students WHERE student_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
$student = $result->fetch_assoc();

echo "<h3>Debug Profile Picture for: " . htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) . "</h3>";
echo "<p>Student ID: " . $student_id . "</p>";
echo "<p>Profile Picture Field: " . htmlspecialchars($student['profile_picture']) . "</p>";

// Try different paths
$possible_paths = [
    '../../uploads/students/profile_pictures/' . $student['profile_picture'],
    '../uploads/students/profile_pictures/' . $student['profile_picture'],
    'uploads/students/profile_pictures/' . $student['profile_picture'],
    '../../' . $student['profile_picture'],
    '../' . $student['profile_picture'],
    $student['profile_picture'],
];

echo "<h4>Checking Paths:</h4>";
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Path</th><th>File Exists</th><th>Readable</th><th>Full Server Path</th></tr>";

foreach ($possible_paths as $path) {
    $full_path = realpath($path);
    $exists = file_exists($path);
    $readable = is_readable($path);
    
    echo "<tr>";
    echo "<td>" . htmlspecialchars($path) . "</td>";
    echo "<td>" . ($exists ? "✅ Yes" : "❌ No") . "</td>";
    echo "<td>" . ($readable ? "✅ Yes" : "❌ No") . "</td>";
    echo "<td>" . ($full_path ? htmlspecialchars($full_path) : "N/A") . "</td>";
    echo "</tr>";
}
echo "</table>";

// Check uploads directory permissions
echo "<h4>Directory Permissions:</h4>";
$upload_dirs = [
    '../../uploads/',
    '../../uploads/students/',
    '../../uploads/students/profile_pictures/',
    '../uploads/',
    '../uploads/students/',
    '../uploads/students/profile_pictures/',
    'uploads/',
    'uploads/students/',
    'uploads/students/profile_pictures/',
];

echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Directory</th><th>Exists</th><th>Writable</th><th>Permissions</th></tr>";

foreach ($upload_dirs as $dir) {
    if (file_exists($dir)) {
        $writable = is_writable($dir);
        $perms = substr(sprintf('%o', fileperms($dir)), -4);
        echo "<tr>";
        echo "<td>" . htmlspecialchars($dir) . "</td>";
        echo "<td>✅ Yes</td>";
        echo "<td>" . ($writable ? "✅ Yes" : "❌ No") . "</td>";
        echo "<td>" . $perms . "</td>";
        echo "</tr>";
    } else {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($dir) . "</td>";
        echo "<td>❌ No</td>";
        echo "<td>N/A</td>";
        echo "<td>N/A</td>";
        echo "</tr>";
    }
}
echo "</table>";

// Try to list files in profile pictures directory
echo "<h4>Files in Profile Pictures Directory:</h4>";
$profile_dir = '../../uploads/students/profile_pictures/';
if (is_dir($profile_dir)) {
    $files = scandir($profile_dir);
    echo "<pre>";
    print_r($files);
    echo "</pre>";
} else {
    echo "Directory not found: " . htmlspecialchars($profile_dir);
}

// Test current directory
echo "<h4>Current Directory Info:</h4>";
echo "<p>Current file: " . __FILE__ . "</p>";
echo "<p>Current dir: " . __DIR__ . "</p>";
echo "<p>Document root: " . $_SERVER['DOCUMENT_ROOT'] . "</p>";

// Generate avatar URL as fallback
$gender_color = $student['gender'] == 'Female' ? 'f8bbd0' : 'bbdefb';
$avatar_url = 'https://ui-avatars.com/api/?name=' . 
               urlencode($student['first_name'] . '+' . $student['last_name']) . 
               '&background=' . $gender_color . '&color=333&size=400&bold=true';
echo "<h4>Fallback Avatar URL:</h4>";
echo "<p>" . htmlspecialchars($avatar_url) . "</p>";
echo "<img src='" . $avatar_url . "' width='100' height='100'>";
?>