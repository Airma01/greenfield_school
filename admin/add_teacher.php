<?php
// admin/add_teacher.php - ENHANCED VERSION WITH DEFAULT PASSWORD
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session
session_start();

// Check if admin is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

// Include database connection
require_once '../config/db.php';

$error = '';
$success = '';
$use_default_password = true; // Default to using 1234

// Get available subjects for specialization dropdown
$subjects_query = mysqli_query($conn, 
    "SELECT subject_id, subject_name, subject_code 
     FROM subjects 
     ORDER BY subject_name"
);

$available_subjects = [];
if ($subjects_query) {
    while ($subject_row = mysqli_fetch_assoc($subjects_query)) {
        $available_subjects[] = $subject_row;
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Get form data
    $first_name = mysqli_real_escape_string($conn, $_POST['first_name'] ?? '');
    $last_name = mysqli_real_escape_string($conn, $_POST['last_name'] ?? '');
    $email = mysqli_real_escape_string($conn, $_POST['email'] ?? '');
    $phone = mysqli_real_escape_string($conn, $_POST['phone'] ?? '');
    $gender = mysqli_real_escape_string($conn, $_POST['gender'] ?? '');
    $date_of_birth = mysqli_real_escape_string($conn, $_POST['date_of_birth'] ?? '');
    $address = mysqli_real_escape_string($conn, $_POST['address'] ?? '');
    $qualification = mysqli_real_escape_string($conn, $_POST['qualification'] ?? '');
    $subject_specialization = mysqli_real_escape_string($conn, $_POST['subject_specialization'] ?? '');
    $date_joined = mysqli_real_escape_string($conn, $_POST['date_joined'] ?? '');
    
    // Password handling
    $use_default_password = isset($_POST['use_default_password']) ? true : false;
    $password = '';
    $confirm_password = '';
    
    if (!$use_default_password) {
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
    }
    
    // Basic validation
    $required_fields = ['first_name', 'last_name', 'email', 'gender', 'date_joined'];
    $missing_fields = [];
    
    foreach ($required_fields as $field) {
        if (empty($_POST[$field])) {
            $missing_fields[] = ucfirst(str_replace('_', ' ', $field));
        }
    }
    
    if (!empty($missing_fields)) {
        $error = "Missing required fields: " . implode(', ', $missing_fields);
    } elseif (!$use_default_password && $password !== $confirm_password) {
        $error = "Passwords do not match!";
    } elseif (!$use_default_password && strlen($password) < 8) {
        $error = "Password must be at least 8 characters long!";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format!";
    } else {
        // Check if email already exists
        $check_email = mysqli_query($conn, "SELECT teacher_id FROM teachers WHERE email = '$email'");
        if ($check_email && mysqli_num_rows($check_email) > 0) {
            $error = "Email already exists!";
        } else {
            // Use default password 1234 or custom password
            $password_to_hash = $use_default_password ? '1234' : $password;
            $password_hash = password_hash($password_to_hash, PASSWORD_DEFAULT);
            
            // Insert teacher
            $sql = "INSERT INTO teachers 
                    (first_name, last_name, email, phone, gender, date_of_birth, 
                     address, qualification, subject_specialization, date_joined, password_hash) 
                    VALUES 
                    ('$first_name', '$last_name', '$email', '$phone', '$gender', 
                     '$date_of_birth', '$address', '$qualification', '$subject_specialization', 
                     '$date_joined', '$password_hash')";
            
            if (mysqli_query($conn, $sql)) {
                $teacher_id = mysqli_insert_id($conn);
                
                // Get generated teacher code
                $teacher_code_query = mysqli_query($conn, 
                    "SELECT teacher_code FROM teachers WHERE teacher_id = $teacher_id"
                );
                $teacher_data = mysqli_fetch_assoc($teacher_code_query);
                
                // Prepare success message
                $default_password_note = $use_default_password ? 
                    "Default password <strong>1234</strong> has been set." : 
                    "Custom password has been set.";
                
                $success = "Teacher added successfully!<br>
                           <strong>Teacher Code:</strong> " . $teacher_data['teacher_code'] . "<br>
                           <strong>Login Email:</strong> " . htmlspecialchars($email) . "<br>
                           " . $default_password_note . "<br>
                           <small class='text-muted'>Teacher can change password after first login.</small>";
                
                // Reset form except for checkbox state
                $use_default_password = true;
                
            } else {
                $error = "Error adding teacher: " . mysqli_error($conn);
            }
        }
    }
}

// Get statistics for the dashboard
$total_teachers = 0;
$active_teachers = 0;
$new_teachers_today = 0;

$stats_query = mysqli_query($conn, 
    "SELECT 
        (SELECT COUNT(*) FROM teachers) as total,
        (SELECT COUNT(*) FROM teachers WHERE is_active = 1) as active,
        (SELECT COUNT(*) FROM teachers WHERE DATE(created_at) = CURDATE()) as new_today"
);

if ($stats_query && mysqli_num_rows($stats_query) > 0) {
    $stats = mysqli_fetch_assoc($stats_query);
    $total_teachers = $stats['total'];
    $active_teachers = $stats['active'];
    $new_teachers_today = $stats['new_today'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Teacher - Greenfield School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        :root {
            --primary-color: #4361ee;
            --secondary-color: #3f37c9;
            --success-color: #4cc9f0;
            --light-bg: #f8f9fa;
            --card-shadow: 0 10px 20px rgba(0,0,0,0.1);
            --gradient-primary: linear-gradient(135deg, #4361ee 0%, #3a0ca3 100%);
        }
        
        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
        }
        
        .teacher-form-container {
            max-width: 1000px;
            margin: 0 auto;
        }
        
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: var(--card-shadow);
            background: white;
            margin-bottom: 30px;
        }
        
        .card-header {
            background: var(--gradient-primary);
            color: white;
            border-radius: 15px 15px 0 0 !important;
            padding: 20px;
            font-weight: 600;
            border: none;
        }
        
        .form-section {
            background: var(--light-bg);
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            border-left: 4px solid var(--primary-color);
        }
        
        .form-section h5 {
            color: var(--primary-color);
            margin-bottom: 20px;
            font-weight: 600;
        }
        
        .form-label {
            font-weight: 500;
            color: #495057;
            margin-bottom: 8px;
        }
        
        .form-control, .form-select {
            border: 2px solid #e9ecef;
            border-radius: 8px;
            padding: 12px 15px;
            transition: all 0.3s ease;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(67, 97, 238, 0.25);
        }
        
        .required-field::after {
            content: " *";
            color: #dc3545;
        }
        
        .stats-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            box-shadow: var(--card-shadow);
            transition: transform 0.3s ease;
            height: 100%;
        }
        
        .stats-card:hover {
            transform: translateY(-5px);
        }
        
        .stats-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin: 0 auto 15px;
            color: white;
        }
        
        .stats-icon-1 { background: linear-gradient(135deg, #4361ee 0%, #3a0ca3 100%); }
        .stats-icon-2 { background: linear-gradient(135deg, #4cc9f0 0%, #4895ef 100%); }
        .stats-icon-3 { background: linear-gradient(135deg, #f72585 0%, #b5179e 100%); }
        
        .floating-btn {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: var(--gradient-primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            box-shadow: 0 10px 25px rgba(67, 97, 238, 0.4);
            z-index: 1000;
            text-decoration: none;
            transition: all 0.3s ease;
        }
        
        .floating-btn:hover {
            transform: scale(1.1);
            color: white;
        }
        
        .alert-custom {
            border-radius: 10px;
            border: none;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .success-box {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            border: 2px solid #10b981;
            border-radius: 12px;
            padding: 25px;
            margin: 20px 0;
        }
        
        .note-box {
            background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
            border: 2px solid #0ea5e9;
            border-radius: 12px;
            padding: 20px;
            margin: 20px 0;
        }
        
        .password-box {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            border: 2px solid #f59e0b;
            border-radius: 12px;
            padding: 20px;
            margin: 20px 0;
        }
        
        .password-toggle-section {
            background: white;
            border: 2px dashed #e9ecef;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .qualification-select {
            max-width: 300px;
        }
        
        .specialization-tag {
            display: inline-block;
            background: #e9ecef;
            padding: 5px 12px;
            border-radius: 20px;
            margin: 3px;
            font-size: 14px;
        }
        
        @media (max-width: 768px) {
            .teacher-form-container {
                padding: 15px;
            }
            
            .form-section {
                padding: 15px;
            }
            
            .stats-card {
                margin-bottom: 15px;
            }
            
            .qualification-select {
                max-width: 100%;
            }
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
                <span class="navbar-text text-white me-3">
                    <i class="fas fa-user-shield me-2"></i>
                    <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Admin'); ?>
                </span>
                <a class="btn btn-outline-light btn-sm me-2" href="dashboard.php">
                    <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                </a>
                <a class="btn btn-light btn-sm" href="../auth/logout.php">
                    <i class="fas fa-sign-out-alt me-1"></i> Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="container teacher-form-container mt-4">
        <!-- Statistics Row -->
        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <div class="stats-card">
                    <div class="stats-icon stats-icon-1">
                        <i class="fas fa-chalkboard-teacher"></i>
                    </div>
                    <h3 class="mb-2"><?php echo $total_teachers; ?></h3>
                    <h6 class="text-muted">Total Teachers</h6>
                </div>
            </div>
            <div class="col-md-4 mb-3">
                <div class="stats-card">
                    <div class="stats-icon stats-icon-2">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <h3 class="mb-2"><?php echo $active_teachers; ?></h3>
                    <h6 class="text-muted">Active Teachers</h6>
                </div>
            </div>
            <div class="col-md-4 mb-3">
                <div class="stats-card">
                    <div class="stats-icon stats-icon-3">
                        <i class="fas fa-user-plus"></i>
                    </div>
                    <h3 class="mb-2"><?php echo $new_teachers_today; ?></h3>
                    <h6 class="text-muted">New Today</h6>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h4 class="mb-0"><i class="fas fa-chalkboard-teacher me-2"></i> Add New Teacher</h4>
                <a href="dashboard.php" class="btn btn-light btn-sm">
                    <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
                </a>
            </div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger alert-custom alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i>
                        <?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($success): ?>
                    <div class="success-box">
                        <div class="d-flex align-items-start">
                            <i class="fas fa-check-circle fa-2x text-success me-3"></i>
                            <div>
                                <h5 class="text-success mb-3">Teacher Added Successfully!</h5>
                                <p class="mb-2"><?php echo $success; ?></p>
                                <div class="mt-3">
                                    <a href="add_teacher.php" class="btn btn-success me-2">
                                        <i class="fas fa-plus-circle me-1"></i> Add Another Teacher
                                    </a>
                                    <a href="dashboard.php" class="btn btn-primary">
                                        <i class="fas fa-tachometer-alt me-1"></i> Go to Dashboard
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
                
                <!-- Password Information -->
                <div class="password-box">
                    <div class="d-flex align-items-start">
                        <i class="fas fa-key fa-2x text-warning me-3"></i>
                        <div>
                            <h6 class="text-warning mb-2">Password Settings</h6>
                            <p class="mb-2"><strong>Default Password:</strong> 1234 (Recommended for new teachers)</p>
                            <ul class="mb-0">
                                <li>Teachers will use default password <strong>1234</strong> for first login</li>
                                <li>Teachers can change their password after logging in</li>
                                <li>For security, teachers should change their password immediately</li>
                                <li>Use custom password only for special cases</li>
                            </ul>
                        </div>
                    </div>
                </div>
                
                <!-- Information Note -->
                <div class="note-box">
                    <div class="d-flex align-items-start">
                        <i class="fas fa-info-circle fa-2x text-info me-3"></i>
                        <div>
                            <h6 class="text-info mb-2">Important Information</h6>
                            <ul class="mb-0">
                                <li>Teacher code will be auto-generated after submission</li>
                                <li>Subject assignment can be done later from "Assign Subject" page</li>
                                <li>All fields marked with * are required</li>
                                <li>Teacher can login using email and default password 1234</li>
                            </ul>
                        </div>
                    </div>
                </div>
                
                <!-- Teacher Form -->
                <form method="POST" action="" id="teacherForm" class="<?php echo $success ? 'd-none' : ''; ?>">
                    <!-- Personal Information Section -->
                    <div class="form-section">
                        <h5><i class="fas fa-user-circle me-2"></i> Personal Information</h5>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label required-field">First Name</label>
                                <input type="text" class="form-control" name="first_name" 
                                       value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>" 
                                       required placeholder="Enter first name">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label required-field">Last Name</label>
                                <input type="text" class="form-control" name="last_name" 
                                       value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>" 
                                       required placeholder="Enter last name">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label required-field">Email Address</label>
                                <input type="email" class="form-control" name="email" 
                                       value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" 
                                       required placeholder="teacher@example.com">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Phone Number</label>
                                <input type="tel" class="form-control" name="phone" 
                                       value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>" 
                                       placeholder="+1234567890">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label required-field">Gender</label>
                                <select class="form-select" name="gender" required>
                                    <option value="">Select Gender</option>
                                    <option value="Male" <?php echo (($_POST['gender'] ?? '') == 'Male') ? 'selected' : ''; ?>>Male</option>
                                    <option value="Female" <?php echo (($_POST['gender'] ?? '') == 'Female') ? 'selected' : ''; ?>>Female</option>
                                    <option value="Other" <?php echo (($_POST['gender'] ?? '') == 'Other') ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Date of Birth</label>
                                <input type="date" class="form-control" name="date_of_birth" 
                                       value="<?php echo htmlspecialchars($_POST['date_of_birth'] ?? ''); ?>">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label required-field">Date Joined</label>
                                <input type="date" class="form-control" name="date_joined" 
                                       value="<?php echo htmlspecialchars($_POST['date_joined'] ?? date('Y-m-d')); ?>" 
                                       required>
                            </div>
                            
                            <div class="col-12 mb-3">
                                <label class="form-label">Address</label>
                                <textarea class="form-control" name="address" rows="3" 
                                          placeholder="Enter complete address"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Professional Information -->
                    <div class="form-section">
                        <h5><i class="fas fa-graduation-cap me-2"></i> Professional Information</h5>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Qualification</label>
                                <select class="form-select qualification-select" name="qualification">
                                    <option value="">Select Highest Qualification</option>
                                    <option value="PhD" <?php echo (($_POST['qualification'] ?? '') == 'PhD') ? 'selected' : ''; ?>>PhD</option>
                                    <option value="Masters" <?php echo (($_POST['qualification'] ?? '') == 'Masters') ? 'selected' : ''; ?>>Masters Degree</option>
                                    <option value="Bachelors" <?php echo (($_POST['qualification'] ?? '') == 'Bachelors') ? 'selected' : ''; ?>>Bachelors Degree</option>
                                    <option value="Diploma" <?php echo (($_POST['qualification'] ?? '') == 'Diploma') ? 'selected' : ''; ?>>Diploma</option>
                                    <option value="Certificate" <?php echo (($_POST['qualification'] ?? '') == 'Certificate') ? 'selected' : ''; ?>>Certificate</option>
                                    <option value="Other" <?php echo (($_POST['qualification'] ?? '') == 'Other') ? 'selected' : ''; ?>>Other</option>
                                </select>
                                <small class="text-muted">Or type custom qualification</small>
                                <input type="text" class="form-control mt-2" name="qualification_custom" 
                                       placeholder="Custom qualification (if not in list)"
                                       value="<?php echo (isset($_POST['qualification']) && !in_array($_POST['qualification'], ['PhD', 'Masters', 'Bachelors', 'Diploma', 'Certificate', 'Other'])) ? htmlspecialchars($_POST['qualification']) : ''; ?>">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Subject Specialization</label>
                                <?php if (!empty($available_subjects)): ?>
                                    <select class="form-select" name="subject_specialization">
                                        <option value="">Select Primary Subject</option>
                                        <?php foreach($available_subjects as $subject): ?>
                                            <option value="<?php echo htmlspecialchars($subject['subject_name']); ?>"
                                                <?php echo (($_POST['subject_specialization'] ?? '') == $subject['subject_name']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($subject['subject_name']); ?> (<?php echo $subject['subject_code']; ?>)
                                            </option>
                                        <?php endforeach; ?>
                                        <option value="Other" <?php echo (($_POST['subject_specialization'] ?? '') == 'Other') ? 'selected' : ''; ?>>Other</option>
                                    </select>
                                <?php else: ?>
                                    <input type="text" class="form-control" name="subject_specialization" 
                                           value="<?php echo htmlspecialchars($_POST['subject_specialization'] ?? ''); ?>" 
                                           placeholder="Enter subject specialization">
                                <?php endif; ?>
                                <small class="text-muted">Primary teaching subject</small>
                            </div>
                        </div>
                        
                        <!-- Popular Subjects Quick Select -->
                        <?php if (!empty($available_subjects)): ?>
                        <div class="mt-3">
                            <label class="form-label">Quick Select Common Subjects:</label>
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                <?php 
                                $common_subjects = ['Mathematics', 'English', 'Physics', 'Chemistry', 'Biology', 'History', 'Geography'];
                                foreach($common_subjects as $common_subject): 
                                    $found = false;
                                    foreach($available_subjects as $subject) {
                                        if (stripos($subject['subject_name'], $common_subject) !== false) {
                                            $found = true;
                                            break;
                                        }
                                    }
                                    if ($found):
                                ?>
                                <button type="button" class="btn btn-sm btn-outline-primary" 
                                        onclick="setSpecialization('<?php echo htmlspecialchars($subject['subject_name']); ?>')">
                                    <?php echo $common_subject; ?>
                                </button>
                                <?php endif; endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Password Settings -->
                    <div class="form-section">
                        <h5><i class="fas fa-lock me-2"></i> Account Settings</h5>
                        
                        <div class="password-toggle-section">
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" 
                                       name="use_default_password" 
                                       id="useDefaultPassword" 
                                       value="1" 
                                       <?php echo $use_default_password ? 'checked' : ''; ?>>
                                <label class="form-check-label fw-bold" for="useDefaultPassword">
                                    <i class="fas fa-check-circle text-success me-2"></i>
                                    Use Default Password (1234)
                                </label>
                                <small class="form-text text-muted d-block">
                                    Recommended: Teacher will use "1234" as initial password and can change it after first login.
                                </small>
                            </div>
                        </div>
                        
                        <div id="customPasswordSection" class="<?php echo $use_default_password ? 'd-none' : ''; ?>">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label required-field">Custom Password</label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" name="password" 
                                               id="password" 
                                               placeholder="Enter custom password (min 8 chars)"
                                               <?php echo !$use_default_password ? 'required' : ''; ?>>
                                        <button class="btn btn-outline-secondary" type="button" 
                                                onclick="togglePassword('password')">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                    <small class="text-muted">Only use custom password for special cases</small>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label class="form-label required-field">Confirm Password</label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" name="confirm_password" 
                                               id="confirm_password" 
                                               placeholder="Confirm custom password"
                                               <?php echo !$use_default_password ? 'required' : ''; ?>>
                                        <button class="btn btn-outline-secondary" type="button" 
                                                onclick="togglePassword('confirm_password')">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Form Actions -->
                    <div class="d-flex justify-content-between mt-4">
                        <button type="submit" class="btn btn-primary btn-lg px-5">
                            <i class="fas fa-plus-circle me-2"></i> Add Teacher
                        </button>
                        <button type="reset" class="btn btn-outline-secondary btn-lg px-5" onclick="resetForm()">
                            <i class="fas fa-redo me-2"></i> Reset Form
                        </button>
                        <a href="dashboard.php" class="btn btn-secondary btn-lg px-5">
                            <i class="fas fa-times me-2"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Quick Links Card -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-external-link-alt me-2"></i> Quick Actions</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3 mb-3">
                        <a href="assign_subject.php" class="btn btn-outline-primary w-100">
                            <i class="fas fa-book me-2"></i> Assign Subjects
                        </a>
                    </div>
                    <div class="col-md-3 mb-3">
                        <a href="view_teachers.php" class="btn btn-outline-info w-100">
                            <i class="fas fa-list me-2"></i> View All Teachers
                        </a>
                    </div>
                    <div class="col-md-3 mb-3">
                        <a href="add_student.php" class="btn btn-outline-success w-100">
                            <i class="fas fa-user-plus me-2"></i> Add Student
                        </a>
                    </div>
                    <div class="col-md-3 mb-3">
                        <a href="add_class.php" class="btn btn-outline-warning w-100">
                            <i class="fas fa-users me-2"></i> Add Class
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Floating Action Button -->
    <a href="dashboard.php" class="floating-btn">
        <i class="fas fa-home"></i>
    </a>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Toggle password visibility
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const icon = field.nextElementSibling.querySelector('i');
            
            if (field.type === 'password') {
                field.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                field.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }
        
        // Toggle custom password section
        document.getElementById('useDefaultPassword').addEventListener('change', function() {
            const customPasswordSection = document.getElementById('customPasswordSection');
            const passwordField = document.getElementById('password');
            const confirmPasswordField = document.getElementById('confirm_password');
            
            if (this.checked) {
                customPasswordSection.classList.add('d-none');
                passwordField.required = false;
                confirmPasswordField.required = false;
                passwordField.value = '';
                confirmPasswordField.value = '';
            } else {
                customPasswordSection.classList.remove('d-none');
                passwordField.required = true;
                confirmPasswordField.required = true;
            }
        });
        
        // Set subject specialization from quick select
        function setSpecialization(subjectName) {
            const selectElement = document.querySelector('select[name="subject_specialization"]');
            if (selectElement) {
                selectElement.value = subjectName;
            } else {
                // If it's an input field
                const inputElement = document.querySelector('input[name="subject_specialization"]');
                if (inputElement) {
                    inputElement.value = subjectName;
                }
            }
            
            // Show feedback
            const feedback = document.createElement('div');
            feedback.className = 'alert alert-success alert-dismissible fade show mt-2';
            feedback.innerHTML = `
                <i class="fas fa-check-circle me-2"></i>
                Subject set to: ${subjectName}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            
            const container = document.querySelector('select[name="subject_specialization"], input[name="subject_specialization"]').closest('.mb-3');
            container.appendChild(feedback);
            
            // Auto-dismiss after 3 seconds
            setTimeout(() => {
                feedback.classList.remove('show');
                setTimeout(() => feedback.remove(), 150);
            }, 3000);
        }
        
        // Handle custom qualification
        document.querySelector('input[name="qualification_custom"]').addEventListener('input', function() {
            const selectElement = document.querySelector('select[name="qualification"]');
            if (this.value.trim() !== '') {
                selectElement.value = 'Other';
            }
        });
        
        // Form validation
        document.getElementById('teacherForm').addEventListener('submit', function(e) {
            const useDefaultPassword = document.getElementById('useDefaultPassword').checked;
            
            if (!useDefaultPassword) {
                const password = document.getElementById('password').value;
                const confirmPassword = document.getElementById('confirm_password').value;
                
                // Check if passwords match
                if (password !== confirmPassword) {
                    e.preventDefault();
                    alert('Passwords do not match!');
                    document.getElementById('password').focus();
                    return false;
                }
                
                // Check password length
                if (password.length < 8) {
                    e.preventDefault();
                    alert('Password must be at least 8 characters long!');
                    document.getElementById('password').focus();
                    return false;
                }
            }
            
            // Validate email format
            const email = document.querySelector('input[name="email"]').value;
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(email)) {
                e.preventDefault();
                alert('Please enter a valid email address!');
                return false;
            }
            
            return true;
        });
        
        // Reset form function
        function resetForm() {
            document.getElementById('useDefaultPassword').checked = true;
            document.getElementById('customPasswordSection').classList.add('d-none');
            document.getElementById('password').required = false;
            document.getElementById('confirm_password').required = false;
            
            // Clear custom qualification
            document.querySelector('input[name="qualification_custom"]').value = '';
        }
        
        // Set default date joined to today
        document.addEventListener('DOMContentLoaded', function() {
            const dateJoinedField = document.querySelector('input[name="date_joined"]');
            if (dateJoinedField && !dateJoinedField.value) {
                dateJoinedField.valueAsDate = new Date();
            }
            
            // Set max date for date of birth (must be at least 21 years old for teacher)
            const dobField = document.querySelector('input[name="date_of_birth"]');
            if (dobField) {
                const maxDate = new Date();
                maxDate.setFullYear(maxDate.getFullYear() - 21);
                dobField.max = maxDate.toISOString().split('T')[0];
            }
        });
    </script>
</body>
</html>
<?php mysqli_close($conn); ?>