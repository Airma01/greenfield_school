<?php
require_once '../auth/auth_check.php';
require_once '../config/db.php';

$title = "Edit Teacher";
$active_menu = "teachers";

// Get teacher ID from URL
$teacher_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$teacher_id) {
    $_SESSION['error'] = "No teacher ID provided!";
    header("Location: teachers.php");
    exit();
}

// Fetch teacher data
$sql = "SELECT * FROM teachers WHERE teacher_id = ? AND is_active = 1";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error'] = "Teacher not found or inactive!";
    header("Location: teachers.php");
    exit();
}

$teacher = $result->fetch_assoc();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check which form was submitted
    if (isset($_POST['update_profile'])) {
        // Update profile information
        $first_name = $_POST['first_name'];
        $last_name = $_POST['last_name'];
        $email = $_POST['email'];
        $phone = $_POST['phone'];
        $gender = $_POST['gender'];
        $date_of_birth = $_POST['date_of_birth'];
        $address = $_POST['address'];
        $qualification = $_POST['qualification'];
        $subject_specialization = $_POST['subject_specialization'];
        $date_joined = $_POST['date_joined'];
        
        // Check if email already exists for another teacher
        $email_check_sql = "SELECT teacher_id FROM teachers WHERE email = ? AND teacher_id != ?";
        $email_check_stmt = $conn->prepare($email_check_sql);
        $email_check_stmt->bind_param("si", $email, $teacher_id);
        $email_check_stmt->execute();
        $email_check_result = $email_check_stmt->get_result();
        
        if ($email_check_result->num_rows > 0) {
            $_SESSION['error'] = "Email already exists for another teacher!";
        } else {
            // Update query
            $update_sql = "UPDATE teachers SET 
                first_name = ?, 
                last_name = ?, 
                email = ?, 
                phone = ?, 
                gender = ?, 
                date_of_birth = ?, 
                address = ?, 
                qualification = ?, 
                subject_specialization = ?, 
                date_joined = ? 
                WHERE teacher_id = ?";
            
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param("ssssssssssi", 
                $first_name, $last_name, $email, $phone, 
                $gender, $date_of_birth, $address, 
                $qualification, $subject_specialization, 
                $date_joined, $teacher_id);
            
            if ($update_stmt->execute()) {
                $_SESSION['success'] = "Teacher profile updated successfully!";
                // Refresh teacher data
                $stmt->execute();
                $result = $stmt->get_result();
                $teacher = $result->fetch_assoc();
            } else {
                $_SESSION['error'] = "Error updating teacher: " . $conn->error;
            }
        }
    }
    
    // Handle password change
    if (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Validate passwords
        if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
            $_SESSION['error'] = "All password fields are required!";
        } elseif ($new_password !== $confirm_password) {
            $_SESSION['error'] = "New password and confirmation password do not match!";
        } elseif (strlen($new_password) < 6) {
            $_SESSION['error'] = "New password must be at least 6 characters long!";
        } else {
            // Verify current password
            if (password_verify($current_password, $teacher['password_hash'])) {
                // Update password
                $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $password_sql = "UPDATE teachers SET password_hash = ? WHERE teacher_id = ?";
                $password_stmt = $conn->prepare($password_sql);
                $password_stmt->bind_param("si", $new_password_hash, $teacher_id);
                
                if ($password_stmt->execute()) {
                    $_SESSION['success'] = "Password changed successfully!";
                    // Refresh teacher data
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $teacher = $result->fetch_assoc();
                } else {
                    $_SESSION['error'] = "Error changing password: " . $conn->error;
                }
            } else {
                $_SESSION['error'] = "Current password is incorrect!";
            }
        }
    }
    
    // Handle reset password (admin reset to default)
    if (isset($_POST['reset_password'])) {
        // Generate default password (first name + last name in lowercase)
        $default_password = strtolower($teacher['first_name'] . $teacher['last_name']);
        $default_password_hash = password_hash($default_password, PASSWORD_DEFAULT);
        
        $reset_sql = "UPDATE teachers SET password_hash = ? WHERE teacher_id = ?";
        $reset_stmt = $conn->prepare($reset_sql);
        $reset_stmt->bind_param("si", $default_password_hash, $teacher_id);
        
        if ($reset_stmt->execute()) {
            $_SESSION['success'] = "Password reset successfully! Default password: " . $default_password;
            // Refresh teacher data
            $stmt->execute();
            $result = $stmt->get_result();
            $teacher = $result->fetch_assoc();
        } else {
            $_SESSION['error'] = "Error resetting password: " . $conn->error;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Teacher - Greenfield School</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary-color: #4361ee;
            --secondary-color: #3a0ca3;
            --accent-color: #7209b7;
            --success-color: #4cc9f0;
            --warning-color: #f72585;
            --light-bg: #f8f9fa;
            --dark-text: #2b2d42;
            --light-text: #8d99ae;
        }
        
        body {
            font-family: 'Roboto', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            color: var(--dark-text);
        }
        
        .navbar-brand {
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
            font-size: 1.8rem;
            color: var(--primary-color) !important;
        }
        
        .sidebar {
            background: linear-gradient(180deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            min-height: 100vh;
            box-shadow: 3px 0 10px rgba(0,0,0,0.1);
        }
        
        .sidebar .nav-link {
            color: rgba(255,255,255,0.8);
            padding: 12px 20px;
            margin: 5px 15px;
            border-radius: 10px;
            transition: all 0.3s ease;
        }
        
        .sidebar .nav-link:hover {
            background: rgba(255,255,255,0.1);
            color: white;
            transform: translateX(5px);
        }
        
        .sidebar .nav-link.active {
            background: rgba(255,255,255,0.2);
            color: white;
            font-weight: 500;
        }
        
        .sidebar .nav-link i {
            width: 25px;
            text-align: center;
            margin-right: 10px;
        }
        
        .main-content {
            padding: 20px;
        }
        
        .dashboard-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border: none;
            margin-bottom: 25px;
        }
        
        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.12);
        }
        
        .card-header-custom {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: white;
            border-radius: 15px 15px 0 0 !important;
            padding: 20px 25px;
            border: none;
        }
        
        .btn-custom-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: white;
            border: none;
            padding: 10px 25px;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .btn-custom-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(67, 97, 238, 0.3);
            color: white;
        }
        
        .btn-custom-secondary {
            background: linear-gradient(135deg, #6c757d, #495057);
            color: white;
            border: none;
            padding: 10px 25px;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .btn-custom-success {
            background: linear-gradient(135deg, #00b09b, #96c93d);
            color: white;
            border: none;
            padding: 10px 25px;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .btn-custom-danger {
            background: linear-gradient(135deg, #ff416c, #ff4b2b);
            color: white;
            border: none;
            padding: 10px 25px;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .form-control-custom {
            border-radius: 10px;
            border: 2px solid #e0e0e0;
            padding: 12px 15px;
            transition: all 0.3s ease;
        }
        
        .form-control-custom:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.25rem rgba(67, 97, 238, 0.25);
        }
        
        .form-label-custom {
            font-weight: 500;
            color: var(--dark-text);
            margin-bottom: 8px;
        }
        
        .required:after {
            content: " *";
            color: #dc3545;
        }
        
        .page-title {
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
            color: var(--dark-text);
            margin-bottom: 25px;
            position: relative;
            padding-bottom: 15px;
        }
        
        .page-title:after {
            content: '';
            position: absolute;
            left: 0;
            bottom: 0;
            width: 60px;
            height: 4px;
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            border-radius: 2px;
        }
        
        .alert-custom {
            border-radius: 10px;
            border: none;
            padding: 15px 20px;
            margin-bottom: 20px;
        }
        
        .teacher-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid white;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }
        
        .avatar-upload {
            position: relative;
            display: inline-block;
        }
        
        .avatar-upload input[type="file"] {
            display: none;
        }
        
        .avatar-upload-label {
            position: absolute;
            bottom: 5px;
            right: 5px;
            background: var(--primary-color);
            color: white;
            width: 35px;
            height: 35px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .avatar-upload-label:hover {
            background: var(--secondary-color);
            transform: scale(1.1);
        }
        
        .password-strength {
            height: 5px;
            border-radius: 3px;
            margin-top: 5px;
            transition: all 0.3s ease;
        }
        
        .password-weak {
            background-color: #dc3545;
            width: 33%;
        }
        
        .password-medium {
            background-color: #ffc107;
            width: 66%;
        }
        
        .password-strong {
            background-color: #28a745;
            width: 100%;
        }
        
        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: var(--light-text);
        }
        
        .password-input-group {
            position: relative;
        }
        
        .tab-content {
            padding: 20px 0;
        }
        
        .nav-tabs-custom {
            border-bottom: 2px solid #e0e0e0;
        }
        
        .nav-tabs-custom .nav-link {
            border: none;
            color: var(--light-text);
            font-weight: 500;
            padding: 12px 25px;
            border-radius: 10px 10px 0 0;
            margin-right: 5px;
        }
        
        .nav-tabs-custom .nav-link:hover {
            color: var(--primary-color);
            background-color: rgba(67, 97, 238, 0.05);
        }
        
        .nav-tabs-custom .nav-link.active {
            color: var(--primary-color);
            background-color: white;
            border-bottom: 3px solid var(--primary-color);
        }
        
        @media (max-width: 768px) {
            .sidebar {
                min-height: auto;
            }
            
            .main-content {
                padding: 15px;
            }
            
            .dashboard-card {
                padding: 20px;
            }
            
            .nav-tabs-custom .nav-link {
                padding: 10px 15px;
                font-size: 0.9rem;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-school me-2"></i>
                Greenfield School
            </a>
            
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user-circle me-1"></i>
                            <?php echo $_SESSION['full_name'] ?? 'Admin'; ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="dashboard.php"><i class="fas fa-tachometer-alt me-2"></i> Dashboard</a></li>
                            <li><a class="dropdown-item" href="#"><i class="fas fa-cog me-2"></i> Settings</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="../auth/logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Container -->
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-lg-2 col-md-3 sidebar d-none d-md-block">
                <div class="pt-4">
                    <div class="text-center mb-4">
                        <div class="text-white fw-bold fs-5">Admin Panel</div>
                        <small class="text-white-50">Student Management System</small>
                    </div>
                    
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt"></i>
                                <span>Dashboard</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="students.php">
                                <i class="fas fa-users"></i>
                                <span>Students</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="enroll_students.php">
                                <i class="fas fa-user-plus"></i>
                                <span>Enroll Student</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="teachers.php">
                                <i class="fas fa-chalkboard-teacher"></i>
                                <span>Teachers</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="classes.php">
                                <i class="fas fa-door-open"></i>
                                <span>Classes</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="subjects.php">
                                <i class="fas fa-book"></i>
                                <span>Subjects</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="promotion_management.php">
                                <i class="fas fa-graduation-cap"></i>
                                <span>Promotions</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="view_reports.php">
                                <i class="fas fa-chart-bar"></i>
                                <span>Reports</span>
                            </a>
                        </li>
                        <li class="nav-item mt-4">
                            <a class="nav-link" href="../auth/logout.php">
                                <i class="fas fa-sign-out-alt"></i>
                                <span>Logout</span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Mobile Sidebar Toggle Button -->
            <button class="btn btn-primary d-md-none position-fixed bottom-0 end-0 m-3 rounded-circle" 
                    style="width: 60px; height: 60px; z-index: 1000;" 
                    data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar">
                <i class="fas fa-bars"></i>
            </button>

            <!-- Mobile Sidebar (Offcanvas) -->
            <div class="offcanvas offcanvas-start" tabindex="-1" id="mobileSidebar">
                <div class="offcanvas-header">
                    <h5 class="offcanvas-title">
                        <i class="fas fa-school me-2"></i>
                        Greenfield School
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
                </div>
                <div class="offcanvas-body">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>
                                Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="students.php">
                                <i class="fas fa-users me-2"></i>
                                Students
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="enroll_students.php">
                                <i class="fas fa-user-plus me-2"></i>
                                Enroll Student
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="teachers.php">
                                <i class="fas fa-chalkboard-teacher me-2"></i>
                                Teachers
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="classes.php">
                                <i class="fas fa-door-open me-2"></i>
                                Classes
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="subjects.php">
                                <i class="fas fa-book me-2"></i>
                                Subjects
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="promotion_management.php">
                                <i class="fas fa-graduation-cap me-2"></i>
                                Promotions
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="view_reports.php">
                                <i class="fas fa-chart-bar me-2"></i>
                                Reports
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-lg-10 col-md-9 main-content">
                <!-- Page Header -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h1 class="page-title h3 mb-0">Edit Teacher</h1>
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb">
                                <li class="breadcrumb-item"><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                                <li class="breadcrumb-item"><a href="teachers.php"><i class="fas fa-chalkboard-teacher"></i> Teachers</a></li>
                                <li class="breadcrumb-item active">Edit</li>
                            </ol>
                        </nav>
                    </div>
                    <a href="teachers.php" class="btn btn-custom-secondary">
                        <i class="fas fa-arrow-left me-2"></i>Back to Teachers
                    </a>
                </div>

                <!-- Success/Error Messages -->
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-custom alert-dismissible fade show" role="alert">
                        <div class="d-flex align-items-center">
                            <i class="fas fa-check-circle me-3 fs-4"></i>
                            <div><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-custom alert-dismissible fade show" role="alert">
                        <div class="d-flex align-items-center">
                            <i class="fas fa-exclamation-circle me-3 fs-4"></i>
                            <div><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <!-- Teacher Profile Card -->
                <div class="dashboard-card">
                    <div class="row mb-4">
                        <!-- Profile Picture -->
                        <div class="col-md-3 text-center">
                            <?php
                            $profile_pic = !empty($teacher['profile_picture']) && $teacher['profile_picture'] != 'default.png' 
                                ? '../uploads/teachers/profile_pictures/' . $teacher['profile_picture']
                                : 'https://ui-avatars.com/api/?name=' . urlencode($teacher['first_name'] . '+' . $teacher['last_name']) . '&background=' . ($teacher['gender'] == 'Female' ? 'f8bbd0' : 'bbdefb') . '&color=333&size=400';
                            ?>
                            <img src="<?php echo $profile_pic; ?>" 
                                 class="teacher-avatar mb-3" 
                                 alt="<?php echo htmlspecialchars($teacher['first_name']); ?>">
                            
                            <h5><?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name']); ?></h5>
                            <p class="text-muted">
                                <i class="fas fa-id-card me-1"></i>
                                <?php echo htmlspecialchars($teacher['teacher_code']); ?>
                            </p>
                        </div>
                        
                        <!-- Quick Info -->
                        <div class="col-md-9">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="detail-box">
                                        <div class="detail-label">Email</div>
                                        <div class="detail-value">
                                            <i class="fas fa-envelope me-2 text-primary"></i>
                                            <?php echo htmlspecialchars($teacher['email']); ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="detail-box">
                                        <div class="detail-label">Status</div>
                                        <div class="detail-value">
                                            <span class="badge bg-success">
                                                <i class="fas fa-check-circle me-1"></i> Active
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="detail-box">
                                        <div class="detail-label">Last Updated</div>
                                        <div class="detail-value">
                                            <i class="fas fa-clock me-2 text-info"></i>
                                            <?php echo date('M d, Y', strtotime($teacher['created_at'])); ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tabs Navigation -->
                    <ul class="nav nav-tabs nav-tabs-custom" id="teacherTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="profile-tab" data-bs-toggle="tab" data-bs-target="#profile" type="button" role="tab">
                                <i class="fas fa-user-edit me-2"></i>Edit Profile
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="password-tab" data-bs-toggle="tab" data-bs-target="#password" type="button" role="tab">
                                <i class="fas fa-key me-2"></i>Change Password
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="reset-tab" data-bs-toggle="tab" data-bs-target="#reset" type="button" role="tab">
                                <i class="fas fa-redo me-2"></i>Reset Password
                            </button>
                        </li>
                    </ul>

                    <!-- Tab Content -->
                    <div class="tab-content" id="teacherTabsContent">
                        <!-- Profile Tab -->
                        <div class="tab-pane fade show active" id="profile" role="tabpanel">
                            <form method="POST" action="" enctype="multipart/form-data">
                                <input type="hidden" name="update_profile" value="1">
                                
                                <div class="row">
                                    <!-- Left Column - Personal Information -->
                                    <div class="col-md-6">
                                        <h5 class="mb-3 text-primary"><i class="fas fa-user me-2"></i>Personal Information</h5>
                                        
                                        <div class="mb-3">
                                            <label class="form-label-custom required">First Name</label>
                                            <input type="text" class="form-control form-control-custom" 
                                                   name="first_name" 
                                                   value="<?php echo htmlspecialchars($teacher['first_name']); ?>" 
                                                   required>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label-custom required">Last Name</label>
                                            <input type="text" class="form-control form-control-custom" 
                                                   name="last_name" 
                                                   value="<?php echo htmlspecialchars($teacher['last_name']); ?>" 
                                                   required>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label-custom required">Email</label>
                                            <input type="email" class="form-control form-control-custom" 
                                                   name="email" 
                                                   value="<?php echo htmlspecialchars($teacher['email']); ?>" 
                                                   required>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label-custom">Phone Number</label>
                                            <input type="tel" class="form-control form-control-custom" 
                                                   name="phone" 
                                                   value="<?php echo htmlspecialchars($teacher['phone'] ?? ''); ?>">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label-custom required">Gender</label>
                                            <select class="form-control form-control-custom" name="gender" required>
                                                <option value="Male" <?php echo ($teacher['gender'] == 'Male') ? 'selected' : ''; ?>>Male</option>
                                                <option value="Female" <?php echo ($teacher['gender'] == 'Female') ? 'selected' : ''; ?>>Female</option>
                                                <option value="Other" <?php echo ($teacher['gender'] == 'Other') ? 'selected' : ''; ?>>Other</option>
                                            </select>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label-custom">Date of Birth</label>
                                            <input type="date" class="form-control form-control-custom" 
                                                   name="date_of_birth" 
                                                   value="<?php echo $teacher['date_of_birth'] ? htmlspecialchars($teacher['date_of_birth']) : ''; ?>">
                                        </div>
                                    </div>
                                    
                                    <!-- Right Column - Professional Information -->
                                    <div class="col-md-6">
                                        <h5 class="mb-3 text-primary"><i class="fas fa-briefcase me-2"></i>Professional Information</h5>
                                        
                                        <div class="mb-3">
                                            <label class="form-label-custom">Teacher Code</label>
                                            <input type="text" class="form-control form-control-custom" 
                                                   value="<?php echo htmlspecialchars($teacher['teacher_code']); ?>" 
                                                   disabled readonly>
                                            <small class="text-muted">Auto-generated teacher code</small>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label-custom">Qualification</label>
                                            <input type="text" class="form-control form-control-custom" 
                                                   name="qualification" 
                                                   value="<?php echo htmlspecialchars($teacher['qualification'] ?? ''); ?>" 
                                                   placeholder="e.g., B.Sc, M.Sc, PhD">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label-custom">Subject Specialization</label>
                                            <input type="text" class="form-control form-control-custom" 
                                                   name="subject_specialization" 
                                                   value="<?php echo htmlspecialchars($teacher['subject_specialization'] ?? ''); ?>" 
                                                   placeholder="e.g., Mathematics, Physics, Biology">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label-custom">Date Joined</label>
                                            <input type="date" class="form-control form-control-custom" 
                                                   name="date_joined" 
                                                   value="<?php echo $teacher['date_joined'] ? htmlspecialchars($teacher['date_joined']) : ''; ?>">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label-custom">Address</label>
                                            <textarea class="form-control form-control-custom" 
                                                      name="address" 
                                                      rows="3"><?php echo htmlspecialchars($teacher['address'] ?? ''); ?></textarea>
                                        </div>
                                        
                                        <!-- Profile Picture Upload -->
                                        <div class="mb-4">
                                            <label class="form-label-custom">Profile Picture</label>
                                            <div class="text-center mb-3">
                                                <div class="avatar-upload">
                                                    <img src="<?php echo $profile_pic; ?>" 
                                                         class="teacher-avatar mb-2" 
                                                         alt="<?php echo htmlspecialchars($teacher['first_name']); ?>"
                                                         id="profilePreview">
                                                    <label for="profile_picture" class="avatar-upload-label">
                                                        <i class="fas fa-camera"></i>
                                                    </label>
                                                    <input type="file" class="form-control form-control-custom" 
                                                           id="profile_picture" 
                                                           name="profile_picture" 
                                                           accept="image/*">
                                                </div>
                                                <small class="text-muted">Click camera icon to change photo</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Form Buttons -->
                                <div class="row mt-4">
                                    <div class="col-md-12">
                                        <div class="d-flex justify-content-between">
                                            <button type="reset" class="btn btn-custom-secondary">
                                                <i class="fas fa-redo me-2"></i>Reset Form
                                            </button>
                                            <button type="submit" class="btn btn-custom-success">
                                                <i class="fas fa-save me-2"></i>Update Profile
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>

                        <!-- Change Password Tab -->
                        <div class="tab-pane fade" id="password" role="tabpanel">
                            <form method="POST" action="">
                                <input type="hidden" name="change_password" value="1">
                                
                                <div class="row">
                                    <div class="col-md-8 offset-md-2">
                                        <h5 class="mb-4 text-primary"><i class="fas fa-key me-2"></i>Change Password</h5>
                                        
                                        <div class="mb-4">
                                            <div class="alert alert-info alert-custom">
                                                <div class="d-flex align-items-center">
                                                    <i class="fas fa-info-circle me-3 fs-4"></i>
                                                    <div>
                                                        <strong>Password Requirements:</strong>
                                                        <ul class="mb-0 mt-2">
                                                            <li>At least 6 characters long</li>
                                                            <li>Should contain letters and numbers</li>
                                                            <li>Should not be easily guessable</li>
                                                        </ul>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label-custom required">Current Password</label>
                                            <div class="password-input-group">
                                                <input type="password" class="form-control form-control-custom" 
                                                       name="current_password" 
                                                       id="currentPassword"
                                                       required
                                                       placeholder="Enter current password">
                                                <span class="password-toggle" onclick="togglePassword('currentPassword')">
                                                    <i class="fas fa-eye"></i>
                                                </span>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label-custom required">New Password</label>
                                            <div class="password-input-group">
                                                <input type="password" class="form-control form-control-custom" 
                                                       name="new_password" 
                                                       id="newPassword"
                                                       required
                                                       placeholder="Enter new password"
                                                       onkeyup="checkPasswordStrength(this.value)">
                                                <span class="password-toggle" onclick="togglePassword('newPassword')">
                                                    <i class="fas fa-eye"></i>
                                                </span>
                                            </div>
                                            <div id="passwordStrength" class="password-strength"></div>
                                            <small class="text-muted" id="passwordHint"></small>
                                        </div>
                                        
                                        <div class="mb-4">
                                            <label class="form-label-custom required">Confirm New Password</label>
                                            <div class="password-input-group">
                                                <input type="password" class="form-control form-control-custom" 
                                                       name="confirm_password" 
                                                       id="confirmPassword"
                                                       required
                                                       placeholder="Confirm new password">
                                                <span class="password-toggle" onclick="togglePassword('confirmPassword')">
                                                    <i class="fas fa-eye"></i>
                                                </span>
                                            </div>
                                            <div id="passwordMatch" class="mt-2"></div>
                                        </div>
                                        
                                        <!-- Form Buttons -->
                                        <div class="row mt-4">
                                            <div class="col-md-12">
                                                <div class="d-flex justify-content-between">
                                                    <button type="reset" class="btn btn-custom-secondary">
                                                        <i class="fas fa-redo me-2"></i>Clear
                                                    </button>
                                                    <button type="submit" class="btn btn-custom-primary">
                                                        <i class="fas fa-key me-2"></i>Change Password
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>

                        <!-- Reset Password Tab -->
                        <div class="tab-pane fade" id="reset" role="tabpanel">
                            <form method="POST" action="">
                                <input type="hidden" name="reset_password" value="1">
                                
                                <div class="row">
                                    <div class="col-md-8 offset-md-2">
                                        <h5 class="mb-4 text-primary"><i class="fas fa-redo me-2"></i>Reset Password to Default</h5>
                                        
                                        <div class="mb-4">
                                            <div class="alert alert-warning alert-custom">
                                                <div class="d-flex align-items-center">
                                                    <i class="fas fa-exclamation-triangle me-3 fs-4"></i>
                                                    <div>
                                                        <strong>Warning:</strong> This will reset the teacher's password to the default password.
                                                        The default password is: <strong><?php echo strtolower($teacher['first_name'] . $teacher['last_name']); ?></strong>
                                                        <br><br>
                                                        <strong>Note:</strong> The teacher will be notified to change their password after first login.
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-4 text-center">
                                            <div class="detail-box">
                                                <div class="detail-label">Teacher Name</div>
                                                <div class="detail-value">
                                                    <i class="fas fa-user me-2"></i>
                                                    <?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name']); ?>
                                                </div>
                                            </div>
                                            
                                            <div class="detail-box">
                                                <div class="detail-label">Teacher Code</div>
                                                <div class="detail-value">
                                                    <i class="fas fa-id-card me-2"></i>
                                                    <?php echo htmlspecialchars($teacher['teacher_code']); ?>
                                                </div>
                                            </div>
                                            
                                            <div class="detail-box">
                                                <div class="detail-label">Default Password Will Be</div>
                                                <div class="detail-value">
                                                    <i class="fas fa-key me-2"></i>
                                                    <code><?php echo strtolower($teacher['first_name'] . $teacher['last_name']); ?></code>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-4">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" id="confirmReset" required>
                                                <label class="form-check-label" for="confirmReset">
                                                    I confirm that I want to reset this teacher's password to the default password.
                                                    The teacher will need to change their password after first login.
                                                </label>
                                            </div>
                                        </div>
                                        
                                        <!-- Form Buttons -->
                                        <div class="row mt-4">
                                            <div class="col-md-12">
                                                <div class="d-flex justify-content-between">
                                                    <a href="#profile" class="btn btn-custom-secondary" data-bs-toggle="tab">
                                                        <i class="fas fa-times me-2"></i>Cancel
                                                    </a>
                                                    <button type="submit" class="btn btn-custom-danger" id="resetBtn" disabled>
                                                        <i class="fas fa-redo me-2"></i>Reset Password
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    
    <script>
        // Preview profile picture before upload
        document.getElementById('profile_picture').addEventListener('change', function(e) {
            const reader = new FileReader();
            reader.onload = function(e) {
                document.getElementById('profilePreview').src = e.target.result;
            }
            reader.readAsDataURL(e.target.files[0]);
        });
        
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
        
        // Check password strength
        function checkPasswordStrength(password) {
            const strengthBar = document.getElementById('passwordStrength');
            const hint = document.getElementById('passwordHint');
            const confirmField = document.getElementById('confirmPassword');
            const matchIndicator = document.getElementById('passwordMatch');
            
            let strength = 0;
            let hintText = '';
            
            // Check length
            if (password.length >= 6) strength++;
            else hintText = 'Password should be at least 6 characters. ';
            
            // Check for mixed case
            if (password.match(/([a-z].*[A-Z])|([A-Z].*[a-z])/)) strength++;
            else hintText += 'Add both uppercase and lowercase letters. ';
            
            // Check for numbers
            if (password.match(/([0-9])/)) strength++;
            else hintText += 'Include at least one number. ';
            
            // Check for special characters
            if (password.match(/([!,%,&,@,#,$,^,*,?,_,~])/)) strength++;
            else hintText += 'Consider adding special characters for stronger password. ';
            
            // Update strength bar
            strengthBar.className = 'password-strength';
            if (strength === 0) {
                strengthBar.classList.add('password-weak');
                hintText = 'Very weak password';
            } else if (strength < 3) {
                strengthBar.classList.add('password-medium');
                hintText = 'Medium strength password';
            } else {
                strengthBar.classList.add('password-strong');
                hintText = 'Strong password';
            }
            
            // Update hint
            document.getElementById('passwordHint').textContent = hintText;
            
            // Check password match
            if (confirmField.value !== '') {
                checkPasswordMatch();
            }
        }
        
        // Check if passwords match
        function checkPasswordMatch() {
            const password = document.getElementById('newPassword').value;
            const confirm = document.getElementById('confirmPassword').value;
            const matchIndicator = document.getElementById('passwordMatch');
            
            if (confirm === '') {
                matchIndicator.innerHTML = '';
                return;
            }
            
            if (password === confirm) {
                matchIndicator.innerHTML = '<span class="text-success"><i class="fas fa-check-circle me-1"></i> Passwords match</span>';
            } else {
                matchIndicator.innerHTML = '<span class="text-danger"><i class="fas fa-times-circle me-1"></i> Passwords do not match</span>';
            }
        }
        
        // Enable/disable reset button based on checkbox
        document.getElementById('confirmReset').addEventListener('change', function() {
            document.getElementById('resetBtn').disabled = !this.checked;
        });
        
        // Form validation for profile tab
        $(document).ready(function() {
            // Profile form validation
            $('form input[name="update_profile"]').closest('form').submit(function(e) {
                const firstName = $('input[name="first_name"]').val().trim();
                const lastName = $('input[name="last_name"]').val().trim();
                const email = $('input[name="email"]').val().trim();
                
                if (!firstName || !lastName || !email) {
                    e.preventDefault();
                    alert('Please fill in all required fields (marked with *)');
                    return false;
                }
                
                // Email validation
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(email)) {
                    e.preventDefault();
                    alert('Please enter a valid email address');
                    return false;
                }
            });
            
            // Password form validation
            $('form input[name="change_password"]').closest('form').submit(function(e) {
                const currentPass = $('input[name="current_password"]').val().trim();
                const newPass = $('input[name="new_password"]').val().trim();
                const confirmPass = $('input[name="confirm_password"]').val().trim();
                
                if (!currentPass || !newPass || !confirmPass) {
                    e.preventDefault();
                    alert('Please fill in all password fields');
                    return false;
                }
                
                if (newPass !== confirmPass) {
                    e.preventDefault();
                    alert('New password and confirmation password do not match');
                    return false;
                }
                
                if (newPass.length < 6) {
                    e.preventDefault();
                    alert('New password must be at least 6 characters long');
                    return false;
                }
            });
            
            // Set up password match checking
            $('#confirmPassword').on('keyup', checkPasswordMatch);
            $('#newPassword').on('keyup', checkPasswordMatch);
        });
        
        // Tab handling
        document.addEventListener('DOMContentLoaded', function() {
            const hash = window.location.hash;
            if (hash) {
                const tab = new bootstrap.Tab(document.querySelector(hash + '-tab'));
                tab.show();
            }
        });
    </script>
</body>
</html>