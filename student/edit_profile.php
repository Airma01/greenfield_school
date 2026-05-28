<?php
// student/edit_profile.php - FIXED VERSION
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once '../auth/auth_check.php';
require_once '../config/db.php';

// Check if user is logged in and is a student
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

$student_id = $_SESSION['user_id'];
$message = '';
$error = '';
$student = [];
$profile_picture_path = '';

// Get student information
$student_query = mysqli_query($conn,
    "SELECT s.student_id, s.student_code, s.first_name, s.last_name, s.email, s.phone, 
            s.gender, s.date_of_birth, s.address, s.parent_name, s.parent_phone, s.parent_email,
            s.admission_date, s.profile_picture
     FROM students s
     WHERE s.student_id = $student_id
     LIMIT 1"
);

if ($student_query && mysqli_num_rows($student_query) > 0) {
    $student = mysqli_fetch_assoc($student_query);
    
    // Get current profile picture path
    if (!empty($student['profile_picture']) && $student['profile_picture'] != 'default.png') {
        // Check if the profile picture exists in multiple possible locations
        $filename = $student['profile_picture'];
        
        // Define possible locations based on your folder structure
        $possible_locations = [
            '../uploads/students/profile_pictures/' . $filename,
            '../assets/uploads/students/profile_pictures/' . $filename,
            '../uploads/students/' . $filename,
            '../assets/uploads/students/' . $filename,
            'uploads/students/profile_pictures/' . $filename,
            'assets/uploads/students/profile_pictures/' . $filename
        ];
        
        // Check each location
        foreach ($possible_locations as $location) {
            if (file_exists($location)) {
                $profile_picture_path = $location;
                break;
            }
        }
        
        // If not found in any location, use default
        if (empty($profile_picture_path)) {
            $profile_picture_path = 'default.png';
        }
    } else {
        $profile_picture_path = 'default.png';
    }
} else {
    $error = "Student information not found.";
}

// Handle profile picture upload
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] != 4) {
    // Try multiple upload directories
    $upload_dirs = [
        '../uploads/students/profile_pictures/',
        '../assets/uploads/students/profile_pictures/',
        'uploads/students/profile_pictures/',
        'assets/uploads/students/profile_pictures/',
        dirname(__FILE__) . '/../uploads/students/profile_pictures/',
        dirname(__FILE__) . '/../assets/uploads/students/profile_pictures/'
    ];
    
    $upload_success = false;
    $upload_dir = '';
    $destination = '';
    
    // Find a writable directory
    foreach ($upload_dirs as $dir) {
        // Ensure we have an absolute path
        if (!strpos($dir, dirname(__FILE__)) && !file_exists($dir)) {
            $absolute_dir = dirname(__FILE__) . '/' . $dir;
        } else {
            $absolute_dir = $dir;
        }
        
        // Check if directory exists or try to create it
        if (!is_dir($absolute_dir)) {
            @mkdir($absolute_dir, 0755, true);
        }
        
        if (is_dir($absolute_dir) && is_writable($absolute_dir)) {
            $upload_dir = $absolute_dir;
            break;
        }
    }
    
    // If no writable directory found, try to use the current script directory
    if (empty($upload_dir)) {
        $script_dir = dirname(__FILE__);
        $upload_dir = $script_dir . '/../uploads/students/profile_pictures/';
        @mkdir($upload_dir, 0755, true);
    }
    
    $file_name = $_FILES['profile_picture']['name'];
    $file_tmp = $_FILES['profile_picture']['tmp_name'];
    $file_size = $_FILES['profile_picture']['size'];
    $file_error = $_FILES['profile_picture']['error'];
    
    // Check for upload errors
    if ($file_error === UPLOAD_ERR_OK) {
        // Validate file type by extension
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        
        if (!in_array($file_ext, $allowed_extensions)) {
            $error = "Only JPG, JPEG, PNG, and GIF files are allowed.";
        }
        // Validate file size (max 5MB)
        elseif ($file_size > 5 * 1024 * 1024) {
            $error = "File size must be less than 5MB.";
        }
        else {
            // Generate unique filename
            $unique_name = 'student_' . $student_id . '_' . time() . '.' . $file_ext;
            $destination = $upload_dir . $unique_name;
            
            // Move uploaded file
            if (move_uploaded_file($file_tmp, $destination)) {
                // Update database with relative path
                $relative_path = basename($upload_dir) . '/' . $unique_name;
                
                // Try to store just the filename in database (as per your current format)
                $update_query = mysqli_query($conn,
                    "UPDATE students SET profile_picture = '$unique_name' WHERE student_id = $student_id"
                );
                
                if ($update_query) {
                    $message = "Profile picture updated successfully!";
                    
                    // Delete old profile picture if it exists and is not default
                    if (!empty($student['profile_picture']) && $student['profile_picture'] != 'default.png') {
                        // Try to delete from multiple possible locations
                        $old_file_locations = [
                            '../uploads/students/profile_pictures/' . $student['profile_picture'],
                            '../assets/uploads/students/profile_pictures/' . $student['profile_picture'],
                            'uploads/students/profile_pictures/' . $student['profile_picture'],
                            'assets/uploads/students/profile_pictures/' . $student['profile_picture'],
                            dirname(__FILE__) . '/../uploads/students/profile_pictures/' . $student['profile_picture'],
                            dirname(__FILE__) . '/../assets/uploads/students/profile_pictures/' . $student['profile_picture']
                        ];
                        
                        foreach ($old_file_locations as $old_location) {
                            if (file_exists($old_location)) {
                                @unlink($old_location);
                                break;
                            }
                        }
                    }
                    
                    // Update the current profile picture path
                    $profile_picture_path = basename($upload_dir) . '/' . $unique_name;
                    $student['profile_picture'] = $unique_name;
                    $upload_success = true;
                } else {
                    $error = "Failed to update profile picture in database.";
                    // Delete the uploaded file since database update failed
                    @unlink($destination);
                }
            } else {
                $error = "Failed to upload file. Please check file permissions.";
            }
        }
    } else {
        $upload_errors = [
            UPLOAD_ERR_INI_SIZE => 'File is too large (server limit).',
            UPLOAD_ERR_FORM_SIZE => 'File is too large (form limit).',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded.',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
            UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the file upload.'
        ];
        $error = $upload_errors[$file_error] ?? 'Unknown upload error.';
    }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
    $old_password = mysqli_real_escape_string($conn, $_POST['old_password'] ?? '');
    $new_password = mysqli_real_escape_string($conn, $_POST['new_password'] ?? '');
    $confirm_password = mysqli_real_escape_string($conn, $_POST['confirm_password'] ?? '');
    
    // Validate inputs
    if (empty($old_password) || empty($new_password) || empty($confirm_password)) {
        $error = "All password fields are required.";
    } elseif ($new_password !== $confirm_password) {
        $error = "New password and confirmation password do not match.";
    } elseif (strlen($new_password) < 6) {
        $error = "New password must be at least 6 characters long.";
    } else {
        // Get current password hash
        $current_pass_query = mysqli_query($conn,
            "SELECT password_hash FROM students WHERE student_id = $student_id LIMIT 1"
        );
        
        if ($current_pass_query && mysqli_num_rows($current_pass_query) > 0) {
            $current_pass_data = mysqli_fetch_assoc($current_pass_query);
            $current_hash = $current_pass_data['password_hash'] ?? '';
            
            // Check if password is hashed or plain (for backward compatibility)
            if (password_verify($old_password, $current_hash)) {
                // Update password with hashed version
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $update_query = mysqli_query($conn,
                    "UPDATE students SET password_hash = '$hashed_password' WHERE student_id = $student_id"
                );
                
                if ($update_query) {
                    $message = "Password changed successfully!";
                    // Clear form fields
                    $_POST = [];
                } else {
                    $error = "Failed to update password. Please try again.";
                }
            } elseif ($old_password === $current_hash) {
                // For backward compatibility with plain text passwords
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $update_query = mysqli_query($conn,
                    "UPDATE students SET password_hash = '$hashed_password' WHERE student_id = $student_id"
                );
                
                if ($update_query) {
                    $message = "Password changed successfully!";
                    $_POST = [];
                } else {
                    $error = "Failed to update password. Please try again.";
                }
            } else {
                $error = "Old password is incorrect.";
            }
        } else {
            $error = "Unable to verify current password.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile - Greenfield School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .profile-container {
            max-width: 900px;
            margin: 30px auto;
            padding: 20px;
        }
        .card {
            margin-bottom: 20px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            border: none;
            border-radius: 10px;
        }
        .card-header {
            font-weight: bold;
            border-radius: 10px 10px 0 0 !important;
            padding: 15px 20px;
        }
        .password-requirements {
            font-size: 0.85rem;
            color: #6c757d;
            margin-top: 5px;
        }
        .profile-info {
            background: linear-gradient(135deg, #e7f1ff 0%, #d0e3ff 100%);
            border: 2px solid #0d6efd;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        .info-label {
            font-weight: 600;
            color: #495057;
            margin-bottom: 5px;
        }
        .info-value {
            color: #212529;
            padding: 8px 0;
            border-bottom: 1px solid #dee2e6;
        }
        .info-value:last-child {
            border-bottom: none;
        }
        .password-input-group {
            position: relative;
        }
        .password-toggle {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #6c757d;
            cursor: pointer;
        }
        .password-toggle:hover {
            color: #0d6efd;
        }
        .password-strength {
            height: 5px;
            margin-top: 5px;
            border-radius: 3px;
            overflow: hidden;
            width: 0%;
            transition: width 0.3s, background-color 0.3s;
        }
        .profile-picture-section {
            text-align: center;
            padding: 20px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        .profile-avatar {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            border: 5px solid #0d6efd;
            margin: 0 auto 20px;
            overflow: hidden;
            background-size: cover;
            background-position: center;
            background-color: #e9ecef;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 60px;
            color: #6c757d;
        }
        .profile-avatar-text {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #0d6efd 0%, #0b5ed7 100%);
            color: white;
            font-size: 60px;
            font-weight: bold;
        }
        .file-input-wrapper {
            position: relative;
            overflow: hidden;
            display: inline-block;
            margin: 10px 0;
        }
        .file-input-wrapper input[type=file] {
            position: absolute;
            left: 0;
            top: 0;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }
        .file-input-label {
            display: inline-block;
            padding: 8px 20px;
            background: #0d6efd;
            color: white;
            border-radius: 5px;
            cursor: pointer;
            transition: background-color 0.3s;
        }
        .file-input-label:hover {
            background: #0b5ed7;
        }
        .current-picture-info {
            font-size: 0.9rem;
            color: #6c757d;
            margin-top: 10px;
        }
        .preview-container {
            margin: 15px 0;
            text-align: center;
        }
        .preview-image {
            max-width: 200px;
            max-height: 200px;
            border-radius: 10px;
            border: 2px solid #dee2e6;
            display: none;
        }
        .upload-status {
            margin-top: 10px;
            padding: 10px;
            border-radius: 5px;
        }
        .upload-status.error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .upload-status.success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-school me-2"></i> Greenfield School
            </a>
            <div class="navbar-nav ms-auto">
                <a class="btn btn-light btn-sm me-2" href="dashboard.php">
                    <i class="fas fa-home me-1"></i> Dashboard
                </a>
                <a class="btn btn-outline-light btn-sm" href="../auth/logout.php">
                    <i class="fas fa-sign-out-alt me-1"></i> Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="profile-container">
        <h2 class="mb-4"><i class="fas fa-user-edit me-2"></i> Edit Profile</h2>
        
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i> <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i> <?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <!-- Profile Picture Upload Section -->
        <div class="profile-picture-section">
            <h5 class="mb-4"><i class="fas fa-camera me-2"></i> Profile Picture</h5>
            
            <div class="profile-avatar" id="profileAvatarDisplay">
                <?php if ($profile_picture_path != 'default.png' && file_exists($profile_picture_path)): ?>
                    <img src="<?php echo htmlspecialchars($profile_picture_path); ?>" 
                         alt="Profile Picture" 
                         style="width: 100%; height: 100%; object-fit: cover;">
                <?php else: ?>
                    <div class="profile-avatar-text">
                        <?php 
                        $first_letter = isset($student['first_name'][0]) ? strtoupper($student['first_name'][0]) : 'S';
                        echo $first_letter;
                        ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <form method="POST" action="" enctype="multipart/form-data" id="pictureForm">
                <div class="file-input-wrapper">
                    <button type="button" class="file-input-label" onclick="document.getElementById('profile_picture').click()">
                        <i class="fas fa-upload me-2"></i> Choose New Picture
                    </button>
                    <input type="file" id="profile_picture" name="profile_picture" accept="image/*" 
                           onchange="previewImage(this)" style="display: none;">
                </div>
                
                <div class="preview-container">
                    <img id="imagePreview" class="preview-image" alt="Image preview">
                </div>
                
                <div class="current-picture-info">
                    <?php if (!empty($student['profile_picture']) && $student['profile_picture'] != 'default.png'): ?>
                        <div class="mb-2">
                            Current file: <?php echo htmlspecialchars($student['profile_picture']); ?>
                        </div>
                    <?php endif; ?>
                    <small>Allowed: JPG, JPEG, PNG, GIF (Max 5MB)</small>
                    <div class="upload-status success mt-2" style="display: none;" id="uploadSuccess">
                        <i class="fas fa-check-circle me-1"></i> Ready to upload
                    </div>
                </div>
                
                <div class="mt-3">
                    <button type="submit" class="btn btn-primary" id="uploadButton" disabled>
                        <i class="fas fa-save me-2"></i> Update Picture
                    </button>
                    <button type="button" class="btn btn-secondary" onclick="resetPictureForm()">
                        <i class="fas fa-undo me-2"></i> Cancel
                    </button>
                </div>
            </form>
        </div>
        
        <!-- Profile Information Display (Read-only) -->
        <?php if (!empty($student)): ?>
        <div class="profile-info">
            <h5 class="mb-4"><i class="fas fa-user-circle me-2"></i> Student Information</h5>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <div class="info-label">Full Name</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></div>
                </div>
                <div class="col-md-6 mb-3">
                    <div class="info-label">Student Code</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['student_code']); ?></div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-6 mb-3">
                    <div class="info-label">Email</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['email']); ?></div>
                </div>
                <div class="col-md-6 mb-3">
                    <div class="info-label">Phone</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['phone']); ?></div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-6 mb-3">
                    <div class="info-label">Gender</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['gender']); ?></div>
                </div>
                <div class="col-md-6 mb-3">
                    <div class="info-label">Date of Birth</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['date_of_birth']); ?></div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-12 mb-3">
                    <div class="info-label">Address</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['address']); ?></div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-6 mb-3">
                    <div class="info-label">Parent/Guardian Name</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['parent_name']); ?></div>
                </div>
                <div class="col-md-6 mb-3">
                    <div class="info-label">Parent Phone</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['parent_phone']); ?></div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-6 mb-3">
                    <div class="info-label">Parent Email</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['parent_email']); ?></div>
                </div>
                <div class="col-md-6 mb-3">
                    <div class="info-label">Admission Date</div>
                    <div class="info-value"><?php echo htmlspecialchars($student['admission_date']); ?></div>
                </div>
            </div>
            
            <div class="alert alert-info mt-3 mb-0">
                <i class="fas fa-info-circle me-2"></i>
                <strong>Note:</strong> Profile information can only be updated by school administrators. 
                Please contact the administration office if you need to update your personal details.
            </div>
        </div>
        <?php else: ?>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle me-2"></i>
                Unable to load student information. Please contact the administration.
            </div>
        <?php endif; ?>
        
        <!-- Change Password Card -->
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="fas fa-lock me-2"></i> Change Password</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="" id="passwordForm">
                    <input type="hidden" name="change_password" value="1">
                    
                    <div class="mb-3">
                        <label for="old_password" class="form-label">Old Password *</label>
                        <div class="password-input-group">
                            <input type="password" class="form-control" id="old_password" name="old_password" required
                                   value="<?php echo htmlspecialchars($_POST['old_password'] ?? ''); ?>">
                            <button type="button" class="password-toggle" onclick="togglePassword('old_password')">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="new_password" class="form-label">New Password *</label>
                        <div class="password-input-group">
                            <input type="password" class="form-control" id="new_password" name="new_password" required
                                   value="<?php echo htmlspecialchars($_POST['new_password'] ?? ''); ?>"
                                   oninput="checkPasswordStrength()">
                            <button type="button" class="password-toggle" onclick="togglePassword('new_password')">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div class="password-requirements">
                            <small>Password must be at least 6 characters long. Include uppercase, lowercase, numbers, and special characters for a stronger password.</small>
                        </div>
                        <div id="passwordStrength" class="password-strength"></div>
                        <small id="strengthText" class="text-muted"></small>
                    </div>
                    
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label">Confirm New Password *</label>
                        <div class="password-input-group">
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" required
                                   value="<?php echo htmlspecialchars($_POST['confirm_password'] ?? ''); ?>">
                            <button type="button" class="password-toggle" onclick="togglePassword('confirm_password')">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="d-flex justify-content-between">
                        <button type="submit" name="change_password" class="btn btn-primary">
                            <i class="fas fa-key me-2"></i> Change Password
                        </button>
                        <button type="reset" class="btn btn-secondary" onclick="clearPasswordFields()">
                            <i class="fas fa-undo me-2"></i> Clear
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <div class="mt-4 text-center">
            <a href="dashboard.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-2"></i> Back to Dashboard
            </a>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Toggle password visibility
        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            const toggleBtn = input.nextElementSibling;
            const icon = toggleBtn.querySelector('i');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.className = 'fas fa-eye-slash';
            } else {
                input.type = 'password';
                icon.className = 'fas fa-eye';
            }
        }
        
        // Check password strength
        function checkPasswordStrength() {
            const password = document.getElementById('new_password').value;
            const strengthBar = document.getElementById('passwordStrength');
            const strengthText = document.getElementById('strengthText');
            
            let strength = 0;
            let text = '';
            let color = '';
            
            // Length check
            if (password.length >= 6) strength += 20;
            if (password.length >= 8) strength += 20;
            
            // Complexity checks
            if (/[A-Z]/.test(password)) strength += 20;
            if (/[a-z]/.test(password)) strength += 20;
            if (/[0-9]/.test(password)) strength += 20;
            if (/[^A-Za-z0-9]/.test(password)) strength += 20;
            
            // Ensure strength doesn't exceed 100
            strength = Math.min(strength, 100);
            
            // Set strength level
            if (strength === 0) {
                text = '';
                color = 'transparent';
            } else if (strength < 40) {
                text = 'Weak';
                color = '#dc3545';
            } else if (strength < 70) {
                text = 'Medium';
                color = '#ffc107';
            } else {
                text = 'Strong';
                color = '#28a745';
            }
            
            // Update UI
            strengthBar.style.width = strength + '%';
            strengthBar.style.backgroundColor = color;
            strengthText.textContent = text;
            strengthText.style.color = color;
        }
        
        // Clear password fields
        function clearPasswordFields() {
            document.getElementById('old_password').value = '';
            document.getElementById('new_password').value = '';
            document.getElementById('confirm_password').value = '';
            document.getElementById('passwordStrength').style.width = '0%';
            document.getElementById('strengthText').textContent = '';
        }
        
        // Preview image before upload
        function previewImage(input) {
            const preview = document.getElementById('imagePreview');
            const uploadButton = document.getElementById('uploadButton');
            const uploadSuccess = document.getElementById('uploadSuccess');
            const file = input.files[0];
            
            if (file) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                    uploadButton.disabled = false;
                    uploadSuccess.style.display = 'block';
                }
                
                reader.readAsDataURL(file);
            } else {
                preview.style.display = 'none';
                uploadButton.disabled = true;
                uploadSuccess.style.display = 'none';
            }
        }
        
        // Reset picture form
        function resetPictureForm() {
            document.getElementById('profile_picture').value = '';
            document.getElementById('imagePreview').style.display = 'none';
            document.getElementById('uploadButton').disabled = true;
            document.getElementById('uploadSuccess').style.display = 'none';
        }
        
        // Form validation for password form
        document.getElementById('passwordForm').addEventListener('submit', function(e) {
            const oldPass = document.getElementById('old_password').value;
            const newPass = document.getElementById('new_password').value;
            const confirmPass = document.getElementById('confirm_password').value;
            
            if (!oldPass || !newPass || !confirmPass) {
                e.preventDefault();
                alert('Please fill in all password fields.');
                return false;
            }
            
            if (newPass !== confirmPass) {
                e.preventDefault();
                alert('New password and confirmation password do not match.');
                return false;
            }
            
            if (newPass.length < 6) {
                e.preventDefault();
                alert('New password must be at least 6 characters long.');
                return false;
            }
            
            return true;
        });
        
        // Form validation for picture form
        document.getElementById('pictureForm').addEventListener('submit', function(e) {
            const fileInput = document.getElementById('profile_picture');
            
            if (fileInput.files.length === 0) {
                e.preventDefault();
                alert('Please select a picture to upload.');
                return false;
            }
            
            const file = fileInput.files[0];
            const maxSize = 5 * 1024 * 1024; // 5MB
            
            if (file.size > maxSize) {
                e.preventDefault();
                alert('File size must be less than 5MB.');
                return false;
            }
            
            // Check file type by extension
            const allowedExtensions = ['jpg', 'jpeg', 'png', 'gif'];
            const fileName = file.name.toLowerCase();
            const fileExt = fileName.substring(fileName.lastIndexOf('.') + 1);
            
            if (!allowedExtensions.includes(fileExt)) {
                e.preventDefault();
                alert('Only JPG, JPEG, PNG, and GIF files are allowed.');
                return false;
            }
            
            // Show loading state
            const uploadButton = document.getElementById('uploadButton');
            uploadButton.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Uploading...';
            uploadButton.disabled = true;
            
            return true;
        });
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            checkPasswordStrength();
            
            // Check if there's already a file selected (after form submission with error)
            const fileInput = document.getElementById('profile_picture');
            if (fileInput.files.length > 0) {
                previewImage(fileInput);
            }
        });
    </script>
</body>
</html>
<?php 
// Close database connection
if (isset($conn)) {
    mysqli_close($conn);
}
?>