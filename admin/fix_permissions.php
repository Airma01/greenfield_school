<?php
// fix_permissions.php - Run this once to fix file permissions

echo "<h3>Fixing File Permissions for Greenfield School</h3>";

$base_dir = dirname(__FILE__);
$uploads_dir = $base_dir . '/uploads/';

echo "Base directory: " . $base_dir . "<br>";
echo "Uploads directory: " . $uploads_dir . "<br><br>";

if (!file_exists($uploads_dir)) {
    echo "❌ Uploads directory doesn't exist!<br>";
    exit;
}

// Fix permissions for uploads directory and all subdirectories/files
function fixPermissions($dir) {
    $items = scandir($dir);
    
    foreach ($items as $item) {
        if ($item == '.' || $item == '..') continue;
        
        $path = $dir . $item;
        
        if (is_dir($path)) {
            // Fix directory permissions
            if (chmod($path, 0755)) {
                echo "✓ Set directory permissions to 755: " . $path . "<br>";
            } else {
                echo "❌ Failed to set permissions for: " . $path . "<br>";
            }
            
            // Recursively fix subdirectories
            fixPermissions($path . '/');
        } else {
            // Fix file permissions
            if (chmod($path, 0644)) {
                echo "✓ Set file permissions to 644: " . $path . "<br>";
            } else {
                echo "❌ Failed to set permissions for: " . $path . "<br>";
            }
        }
    }
}

// Run permission fix
fixPermissions($uploads_dir);

echo "<br><h4>✅ Permission fix completed!</h4>";
echo "Now test your profile pictures at: <a href='admin/view_student.php?id=1'>View Student Page</a>";
?>