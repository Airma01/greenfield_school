<?php
require_once '../auth/auth_check.php';
require_once '../config/db.php';

$title = "View Teacher Details";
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

// Get classes taught by this teacher
$classes_sql = "SELECT c.*, ct.academic_year 
                FROM classes c 
                JOIN class_teachers ct ON c.class_id = ct.class_id 
                WHERE ct.teacher_id = ? 
                ORDER BY ct.academic_year DESC, c.grade";
$classes_stmt = $conn->prepare($classes_sql);
$classes_stmt->bind_param("i", $teacher_id);
$classes_stmt->execute();
$classes_result = $classes_stmt->get_result();

// Get subjects taught by this teacher
$subjects_sql = "SELECT s.*, cs.academic_year, c.class_name 
                 FROM subjects s 
                 JOIN class_subjects cs ON s.subject_id = cs.subject_id 
                 JOIN classes c ON cs.class_id = c.class_id 
                 WHERE cs.teacher_id = ? 
                 ORDER BY cs.academic_year DESC";
$subjects_stmt = $conn->prepare($subjects_sql);
$subjects_stmt->bind_param("i", $teacher_id);
$subjects_stmt->execute();
$subjects_result = $subjects_stmt->get_result();

// Count students taught by this teacher
$students_sql = "SELECT COUNT(DISTINCT cs.student_id) as student_count
                 FROM class_students cs
                 JOIN class_subjects csub ON cs.class_id = csub.class_id AND cs.academic_year = csub.academic_year
                 WHERE csub.teacher_id = ?";
$students_stmt = $conn->prepare($students_sql);
$students_stmt->bind_param("i", $teacher_id);
$students_stmt->execute();
$students_result = $students_stmt->get_result();
$student_count = $students_result->fetch_assoc()['student_count'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Teacher - Greenfield School</title>
    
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
            padding: 25px;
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
        
        .teacher-profile-img {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            border: 5px solid white;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .info-item {
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .info-label {
            font-weight: 600;
            color: var(--primary-color);
            margin-bottom: 5px;
        }
        
        .info-value {
            color: var(--dark-text);
        }
        
        .badge-custom {
            padding: 8px 15px;
            border-radius: 20px;
            font-weight: 500;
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
        
        .stats-card {
            text-align: center;
            padding: 20px;
            border-radius: 15px;
            color: white;
            margin-bottom: 20px;
        }
        
        .stats-card i {
            font-size: 2.5rem;
            margin-bottom: 15px;
        }
        
        .stats-card .number {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .stats-card .label {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        .stats-card-1 { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .stats-card-2 { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); }
        .stats-card-3 { background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); }
        .stats-card-4 { background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%); }
        
        .detail-box {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
        }
        
        .detail-label {
            font-weight: 600;
            color: var(--primary-color);
            margin-bottom: 5px;
        }
        
        .detail-value {
            color: var(--dark-text);
            font-size: 1.1rem;
        }
        
        .icon-circle {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
        }
        
        .icon-circle-primary {
            background: rgba(67, 97, 238, 0.1);
            color: var(--primary-color);
        }
        
        .icon-circle-success {
            background: rgba(76, 201, 240, 0.1);
            color: var(--success-color);
        }
        
        .icon-circle-warning {
            background: rgba(247, 37, 133, 0.1);
            color: var(--warning-color);
        }
        
        .icon-circle-info {
            background: rgba(0, 114, 255, 0.1);
            color: #0072ff;
        }
        
        @media (max-width: 768px) {
            .sidebar {
                min-height: auto;
            }
            
            .main-content {
                padding: 15px;
            }
            
            .dashboard-card {
                padding: 15px;
            }
            
            .teacher-profile-img {
                width: 120px;
                height: 120px;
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
                        <h1 class="page-title h3 mb-0">Teacher Details</h1>
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb">
                                <li class="breadcrumb-item"><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                                <li class="breadcrumb-item"><a href="teachers.php"><i class="fas fa-chalkboard-teacher"></i> Teachers</a></li>
                                <li class="breadcrumb-item active">View Details</li>
                            </ol>
                        </nav>
                    </div>
                    <div class="btn-group">
                        <a href="teachers.php" class="btn btn-custom-secondary me-2">
                            <i class="fas fa-arrow-left me-2"></i>Back to Teachers
                        </a>
                        <a href="edit_teacher.php?id=<?php echo $teacher_id; ?>" class="btn btn-custom-primary">
                            <i class="fas fa-edit me-2"></i>Edit Teacher
                        </a>
                    </div>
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

                <!-- Teacher Statistics -->
                <div class="row mb-4">
                    <div class="col-md-3 col-sm-6">
                        <div class="stats-card stats-card-1">
                            <i class="fas fa-door-open"></i>
                            <div class="number"><?php echo $classes_result->num_rows; ?></div>
                            <div class="label">Classes Assigned</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <div class="stats-card stats-card-2">
                            <i class="fas fa-book"></i>
                            <div class="number"><?php echo $subjects_result->num_rows; ?></div>
                            <div class="label">Subjects Teaching</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <div class="stats-card stats-card-3">
                            <i class="fas fa-users"></i>
                            <div class="number"><?php echo $student_count; ?></div>
                            <div class="label">Students Teaching</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <div class="stats-card stats-card-4">
                            <i class="fas fa-calendar-alt"></i>
                            <div class="number">
                                <?php 
                                if ($teacher['date_joined']) {
                                    $joined = new DateTime($teacher['date_joined']);
                                    $now = new DateTime();
                                    $interval = $now->diff($joined);
                                    echo $interval->y;
                                } else {
                                    echo "N/A";
                                }
                                ?>
                            </div>
                            <div class="label">Years of Service</div>
                        </div>
                    </div>
                </div>

                <!-- Teacher Profile Card -->
                <div class="dashboard-card">
                    <div class="row">
                        <!-- Left Column - Profile Picture -->
                        <div class="col-md-4 text-center">
                            <?php
                            $profile_pic = !empty($teacher['profile_picture']) && $teacher['profile_picture'] != 'default.png' 
                                ? '../uploads/teachers/profile_pictures/' . $teacher['profile_picture']
                                : 'https://ui-avatars.com/api/?name=' . urlencode($teacher['first_name'] . '+' . $teacher['last_name']) . '&background=' . ($teacher['gender'] == 'Female' ? 'f8bbd0' : 'bbdefb') . '&color=333&size=400';
                            ?>
                            <img src="<?php echo $profile_pic; ?>" 
                                 class="teacher-profile-img mb-3" 
                                 alt="<?php echo htmlspecialchars($teacher['first_name']); ?>">
                            
                            <h3 class="mb-2"><?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name']); ?></h3>
                            <p class="text-muted mb-3">
                                <i class="fas fa-id-card me-1"></i>
                                <?php echo htmlspecialchars($teacher['teacher_code']); ?>
                            </p>
                            
                            <div class="mt-3">
                                <span class="badge bg-success badge-custom px-4 py-2">
                                    <i class="fas fa-check-circle me-1"></i> Active Teacher
                                </span>
                            </div>
                        </div>
                        
                        <!-- Right Column - Details -->
                        <div class="col-md-8">
                            <div class="row">
                                <!-- Personal Information -->
                                <div class="col-md-6">
                                    <h5 class="mb-3 text-primary"><i class="fas fa-user me-2"></i>Personal Information</h5>
                                    
                                    <div class="detail-box">
                                        <div class="detail-label">Full Name</div>
                                        <div class="detail-value"><?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name']); ?></div>
                                    </div>
                                    
                                    <div class="detail-box">
                                        <div class="detail-label">Email Address</div>
                                        <div class="detail-value">
                                            <i class="fas fa-envelope me-2 text-primary"></i>
                                            <?php echo htmlspecialchars($teacher['email']); ?>
                                        </div>
                                    </div>
                                    
                                    <div class="detail-box">
                                        <div class="detail-label">Phone Number</div>
                                        <div class="detail-value">
                                            <i class="fas fa-phone me-2 text-success"></i>
                                            <?php echo htmlspecialchars($teacher['phone'] ?? 'Not Provided'); ?>
                                        </div>
                                    </div>
                                    
                                    <div class="detail-box">
                                        <div class="detail-label">Gender</div>
                                        <div class="detail-value">
                                            <i class="fas fa-venus-mars me-2 text-info"></i>
                                            <?php echo htmlspecialchars($teacher['gender']); ?>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Professional Information -->
                                <div class="col-md-6">
                                    <h5 class="mb-3 text-primary"><i class="fas fa-briefcase me-2"></i>Professional Information</h5>
                                    
                                    <div class="detail-box">
                                        <div class="detail-label">Qualification</div>
                                        <div class="detail-value">
                                            <i class="fas fa-graduation-cap me-2 text-primary"></i>
                                            <?php echo htmlspecialchars($teacher['qualification'] ?? 'Not Specified'); ?>
                                        </div>
                                    </div>
                                    
                                    <div class="detail-box">
                                        <div class="detail-label">Specialization</div>
                                        <div class="detail-value">
                                            <i class="fas fa-book me-2 text-info"></i>
                                            <?php echo htmlspecialchars($teacher['subject_specialization'] ?? 'Not Specified'); ?>
                                        </div>
                                    </div>
                                    
                                    <div class="detail-box">
                                        <div class="detail-label">Date of Birth</div>
                                        <div class="detail-value">
                                            <i class="fas fa-birthday-cake me-2 text-warning"></i>
                                            <?php echo $teacher['date_of_birth'] ? date('F d, Y', strtotime($teacher['date_of_birth'])) : 'Not Provided'; ?>
                                        </div>
                                    </div>
                                    
                                    <div class="detail-box">
                                        <div class="detail-label">Date Joined</div>
                                        <div class="detail-value">
                                            <i class="fas fa-calendar-alt me-2 text-success"></i>
                                            <?php echo $teacher['date_joined'] ? date('F d, Y', strtotime($teacher['date_joined'])) : 'Not Provided'; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Address -->
                            <?php if (!empty($teacher['address'])): ?>
                            <div class="row mt-3">
                                <div class="col-12">
                                    <div class="detail-box">
                                        <div class="detail-label">Address</div>
                                        <div class="detail-value">
                                            <i class="fas fa-map-marker-alt me-2 text-danger"></i>
                                            <?php echo htmlspecialchars($teacher['address']); ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Account Information -->
                            <div class="row mt-3">
                                <div class="col-12">
                                    <h5 class="mb-3 text-primary"><i class="fas fa-user-cog me-2"></i>Account Information</h5>
                                    <div class="row">
                                        <div class="col-md-4">
                                            <div class="detail-box">
                                                <div class="detail-label">Teacher Code</div>
                                                <div class="detail-value">
                                                    <i class="fas fa-id-badge me-2 text-primary"></i>
                                                    <?php echo htmlspecialchars($teacher['teacher_code']); ?>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="detail-box">
                                                <div class="detail-label">Account Status</div>
                                                <div class="detail-value">
                                                    <i class="fas fa-user-check me-2 text-success"></i>
                                                    Active
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="detail-box">
                                                <div class="detail-label">Registered Since</div>
                                                <div class="detail-value">
                                                    <i class="fas fa-clock me-2 text-info"></i>
                                                    <?php echo date('M d, Y', strtotime($teacher['created_at'])); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Teaching Assignments -->
                <div class="row">
                    <!-- Classes Assigned -->
                    <div class="col-md-6">
                        <div class="dashboard-card">
                            <div class="card-header-custom d-flex justify-content-between align-items-center">
                                <h6 class="mb-0"><i class="fas fa-door-open me-2"></i>Classes Assigned</h6>
                                <span class="badge bg-light text-dark">
                                    <?php echo $classes_result->num_rows; ?> Class(es)
                                </span>
                            </div>
                            <div class="card-body">
                                <?php if ($classes_result->num_rows > 0): ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Class</th>
                                                    <th>Grade</th>
                                                    <th>Stream</th>
                                                    <th>Academic Year</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php 
                                                $classes_result->data_seek(0); // Reset pointer
                                                while ($class = $classes_result->fetch_assoc()): ?>
                                                    <tr>
                                                        <td>
                                                            <div class="d-flex align-items-center">
                                                                <div class="icon-circle icon-circle-primary">
                                                                    <i class="fas fa-door-open"></i>
                                                                </div>
                                                                <div>
                                                                    <strong><?php echo htmlspecialchars($class['class_name']); ?></strong>
                                                                    <div class="text-muted small">Capacity: <?php echo htmlspecialchars($class['capacity']); ?> students</div>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <span class="badge bg-info">
                                                                Grade <?php echo htmlspecialchars($class['grade']); ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <span class="badge bg-secondary">
                                                                <?php echo htmlspecialchars($class['stream']); ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <i class="fas fa-calendar me-1 text-success"></i>
                                                            <?php echo htmlspecialchars($class['academic_year']); ?>
                                                        </td>
                                                    </tr>
                                                <?php endwhile; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center py-5">
                                        <i class="fas fa-door-open fa-4x text-muted mb-3"></i>
                                        <h5 class="text-muted">No Classes Assigned</h5>
                                        <p class="text-muted">This teacher is not assigned to any classes yet</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Subjects Teaching -->
                    <div class="col-md-6">
                        <div class="dashboard-card">
                            <div class="card-header-custom d-flex justify-content-between align-items-center">
                                <h6 class="mb-0"><i class="fas fa-book me-2"></i>Subjects Teaching</h6>
                                <span class="badge bg-light text-dark">
                                    <?php echo $subjects_result->num_rows; ?> Subject(s)
                                </span>
                            </div>
                            <div class="card-body">
                                <?php if ($subjects_result->num_rows > 0): ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Subject</th>
                                                    <th>Code</th>
                                                    <th>Class</th>
                                                    <th>Academic Year</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php 
                                                $subjects_result->data_seek(0); // Reset pointer
                                                while ($subject = $subjects_result->fetch_assoc()): ?>
                                                    <tr>
                                                        <td>
                                                            <div class="d-flex align-items-center">
                                                                <div class="icon-circle icon-circle-success">
                                                                    <i class="fas fa-book"></i>
                                                                </div>
                                                                <div>
                                                                    <strong><?php echo htmlspecialchars($subject['subject_name']); ?></strong>
                                                                    <div class="text-muted small"><?php echo htmlspecialchars($subject['stream_applicable']); ?> stream</div>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <code><?php echo htmlspecialchars($subject['subject_code']); ?></code>
                                                        </td>
                                                        <td>
                                                            <span class="badge bg-primary">
                                                                <?php echo htmlspecialchars($subject['class_name'] ?? 'N/A'); ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <i class="fas fa-calendar me-1 text-success"></i>
                                                            <?php echo htmlspecialchars($subject['academic_year']); ?>
                                                        </td>
                                                    </tr>
                                                <?php endwhile; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center py-5">
                                        <i class="fas fa-book fa-4x text-muted mb-3"></i>
                                        <h5 class="text-muted">No Subjects Assigned</h5>
                                        <p class="text-muted">This teacher is not teaching any subjects yet</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="dashboard-card mt-4">
                    <div class="card-header-custom">
                        <h6 class="mb-0"><i class="fas fa-bolt me-2"></i>Quick Actions</h6>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3 col-sm-6 mb-3">
                                <a href="edit_teacher.php?id=<?php echo $teacher_id; ?>" class="btn btn-outline-primary w-100 py-3">
                                    <i class="fas fa-edit fa-2x mb-2"></i><br>
                                    Edit Teacher
                                </a>
                            </div>
                           
                            <div class="col-md-3 col-sm-6 mb-3">
                                <a href="teachers.php?delete_id=<?php echo $teacher_id; ?>" 
                                   class="btn btn-outline-danger w-100 py-3"
                                   onclick="return confirmDelete(<?php echo $teacher_id; ?>, '<?php echo addslashes($teacher['first_name'] . ' ' . $teacher['last_name']); ?>')">
                                    <i class="fas fa-trash fa-2x mb-2"></i><br>
                                    Deactivate
                                </a>
                            </div>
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
    
    <!-- SweetAlert2 for better confirmation dialogs -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script>
        // Enhanced delete confirmation with SweetAlert
        function confirmDelete(teacherId, teacherName) {
            Swal.fire({
                title: 'Are you sure?',
                html: `You are about to deactivate <strong>${teacherName}</strong><br><br>
                      <small class="text-muted">This will prevent the teacher from logging in but keep their records.</small>`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Yes, deactivate!',
                cancelButtonText: 'Cancel',
                reverseButtons: true,
                customClass: {
                    confirmButton: 'btn btn-danger',
                    cancelButton: 'btn btn-secondary'
                },
                buttonsStyling: false
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'teachers.php?delete_id=' + teacherId;
                } else {
                    return false;
                }
            });
            return false;
        }

        // Toast notification function
        function showToast(message, type = 'success') {
            const Toast = Swal.mixin({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true,
                didOpen: (toast) => {
                    toast.addEventListener('mouseenter', Swal.stopTimer)
                    toast.addEventListener('mouseleave', Swal.resumeTimer)
                }
            });

            Toast.fire({
                icon: type,
                title: message
            });
        }

        // Show success message if exists
        <?php if (isset($_SESSION['success']) || isset($_SESSION['error'])): ?>
            $(document).ready(function() {
                <?php if (isset($_SESSION['success'])): ?>
                    showToast('<?php echo addslashes($_SESSION['success']); ?>', 'success');
                <?php endif; ?>
                
                <?php if (isset($_SESSION['error'])): ?>
                    showToast('<?php echo addslashes($_SESSION['error']); ?>', 'error');
                <?php endif; ?>
            });
        <?php endif; ?>
    </script>
</body>
</html>