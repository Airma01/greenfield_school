<?php
// admin/dashboard.php - WITH PROMOTION SYSTEM INTEGRATION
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

// Get admin info
$admin_id = $_SESSION['user_id'];
$admin_info = mysqli_query($conn, "SELECT full_name, email FROM admins WHERE admin_id = $admin_id");

if (!$admin_info) {
    die("Error fetching admin info: " . mysqli_error($conn));
}

$admin = mysqli_fetch_assoc($admin_info);

if (!$admin) {
    die("Admin user not found!");
}

// Get counts for dashboard
$current_year = '2024-2025';
$next_year = '2025-2026';

// Total Students
$result = mysqli_query($conn, "SELECT COUNT(*) as total FROM students WHERE is_active = 1");
$row = mysqli_fetch_assoc($result);
$counts['students'] = $row ? $row['total'] : 0;

// Total Teachers
$result = mysqli_query($conn, "SELECT COUNT(*) as total FROM teachers WHERE is_active = 1");
$row = mysqli_fetch_assoc($result);
$counts['teachers'] = $row ? $row['total'] : 0;

// Total Classes
$result = mysqli_query($conn, "SELECT COUNT(*) as total FROM classes WHERE academic_year = '$current_year'");
$row = mysqli_fetch_assoc($result);
$counts['classes'] = $row ? $row['total'] : 0;

// Total Subjects
$result = mysqli_query($conn, "SELECT COUNT(*) as total FROM subjects");
$row = mysqli_fetch_assoc($result);
$counts['subjects'] = $row ? $row['total'] : 0;

// Promotion Statistics
$promotion_stats = mysqli_query($conn,
    "SELECT 
        COUNT(CASE WHEN to_grade = 'GRADUATE' AND status = 'Eligible' THEN 1 END) as graduates,
        COUNT(CASE WHEN status = 'Eligible' AND to_grade != 'GRADUATE' THEN 1 END) as eligible,
        COUNT(CASE WHEN status = 'Promoted' AND from_year = '$current_year' THEN 1 END) as promoted
     FROM student_promotions 
     WHERE from_year = '$current_year'"
);

$promo_stats = mysqli_fetch_assoc($promotion_stats) ?: ['graduates' => 0, 'eligible' => 0, 'promoted' => 0];
$total_eligible = $promo_stats['graduates'] + $promo_stats['eligible'];

// Recent Activities (Get real data)
$recent_students = mysqli_query($conn,
    "SELECT s.first_name, s.last_name, s.student_code, s.created_at
     FROM students s
     WHERE s.is_active = 1
     ORDER BY s.created_at DESC
     LIMIT 3"
);

$recent_teachers = mysqli_query($conn,
    "SELECT t.first_name, t.last_name, t.teacher_code, t.created_at
     FROM teachers t
     WHERE t.is_active = 1
     ORDER BY t.created_at DESC
     LIMIT 3"
);

// Class distribution
$class_distribution = mysqli_query($conn,
    "SELECT grade, COUNT(*) as count
     FROM classes 
     WHERE academic_year = '$current_year'
     GROUP BY grade
     ORDER BY grade"
);

// Attendance today
$today = date('Y-m-d');
$attendance_today = mysqli_query($conn,
    "SELECT 
        COUNT(CASE WHEN status = 'Present' THEN 1 END) as present,
        COUNT(CASE WHEN status = 'Absent' THEN 1 END) as absent,
        COUNT(CASE WHEN status = 'Late' THEN 1 END) as late,
        COUNT(*) as total
     FROM attendance 
     WHERE attendance_date = '$today'"
);
$attendance_data = mysqli_fetch_assoc($attendance_today) ?: ['present' => 0, 'absent' => 0, 'late' => 0, 'total' => 0];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Greenfield School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .navbar {
            background: linear-gradient(135deg, #3498db 0%, #2980b9 100%);
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .card {
            border-radius: 15px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            border: none;
            transition: transform 0.3s;
        }
        .card:hover {
            transform: translateY(-5px);
        }
        .stat-card {
            color: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            border: none;
        }
        .stat-card i {
            opacity: 0.8;
            font-size: 2.5rem;
        }
        .quick-action-btn {
            transition: all 0.3s;
            border-radius: 12px;
            border: 1px solid #e9ecef;
        }
        .quick-action-btn:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 15px rgba(0,0,0,0.1);
            text-decoration: none;
        }
        .badge-notification {
            position: absolute;
            top: -8px;
            right: -8px;
            font-size: 0.7rem;
        }
        .chart-container {
            position: relative;
            height: 300px;
            width: 100%;
        }
        .activity-item {
            border-left: 4px solid #3498db;
            padding-left: 15px;
            margin-bottom: 15px;
        }
        .grade-badge {
            padding: 5px 15px;
            border-radius: 20px;
            font-weight: 600;
        }
        .grade-9 { background: linear-gradient(135deg, #20c997 0%, #17a2b8 100%); color: white; }
        .grade-10 { background: linear-gradient(135deg, #0dcaf0 0%, #17a2b8 100%); color: white; }
        .grade-11 { background: linear-gradient(135deg, #6f42c1 0%, #9b59b6 100%); color: white; }
        .grade-12 { background: linear-gradient(135deg, #fd7e14 0%, #e74c3c 100%); color: white; }
        .nav-tabs .nav-link.active {
            background-color: #3498db;
            color: white;
            border-color: #3498db;
        }
        .progress {
            height: 10px;
            border-radius: 5px;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-school me-2"></i>
                <strong>Greenfield School</strong> - Admin Panel
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link active" href="dashboard.php">
                            <i class="fas fa-tachometer-alt"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="manageDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-users-cog"></i> Manage
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="add_teacher.php">
                                <i class="fas fa-user-plus text-primary"></i> Add Teacher
                            </a></li>
                            <li><a class="dropdown-item" href="add_student.php">
                                <i class="fas fa-user-graduate text-success"></i> Add Student
                            </a></li>
                            <li><a class="dropdown-item" href="add_class.php">
                                <i class="fas fa-plus-circle text-warning"></i> Add Class
                            </a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="assign_class_teacher.php">
                                <i class="fas fa-chalkboard-teacher text-info"></i> Assign Class Teacher
                            </a></li>
                            <li><a class="dropdown-item" href="assign_subject.php">
                                <i class="fas fa-book text-purple"></i> Assign Subjects
                            </a></li>
                            <li><a class="dropdown-item" href="enroll_students.php">
                                <i class="fas fa-user-plus text-secondary"></i> Enroll Student
                            </a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="promotion_management.php">
                                <i class="fas fa-user-graduate text-danger"></i> Student Promotions
                                <?php if ($total_eligible > 0): ?>
                                    <span class="badge bg-danger float-end"><?php echo $total_eligible; ?></span>
                                <?php endif; ?>
                            </a></li>
                        </ul>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="view_reports.php">
                            <i class="fas fa-chart-bar"></i> Reports
                        </a>
                    </li>
                    <?php if ($total_eligible > 0): ?>
                    <li class="nav-item">
                        <a class="nav-link text-warning" href="promotion_management.php">
                            <i class="fas fa-bell"></i>
                            <span class="badge bg-danger"><?php echo $total_eligible; ?></span>
                            Promotions
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
                <div class="navbar-nav">
                    <div class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle text-white" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user-circle me-1"></i>
                            <?php echo htmlspecialchars($admin['full_name']); ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="#">
                                <i class="fas fa-user me-2"></i> My Profile
                            </a></li>
                            <li><a class="dropdown-item" href="#">
                                <i class="fas fa-cog me-2"></i> Settings
                            </a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="../auth/logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i> Logout
                            </a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <!-- Welcome Header -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card bg-primary text-white">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <h2 class="mb-2">Welcome, <?php echo htmlspecialchars($admin['full_name']); ?>!</h2>
                                <p class="mb-0">
                                    <i class="fas fa-envelope me-1"></i> <?php echo htmlspecialchars($admin['email']); ?> | 
                                    <i class="fas fa-calendar me-1"></i> Academic Year: <?php echo $current_year; ?> | 
                                    <i class="fas fa-clock me-1"></i> <?php echo date('l, F j, Y'); ?>
                                </p>
                            </div>
                            <div class="col-md-4 text-end">
                                <div class="bg-white text-primary p-3 rounded d-inline-block">
                                    <h5 class="mb-0">System Status</h5>
                                    <h3 class="mb-0"><i class="fas fa-check-circle text-success"></i> Online</h3>
                                    <small class="text-muted">All systems operational</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-xl-2 col-md-4 col-sm-6">
                <div class="stat-card bg-primary">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Total Students</h6>
                            <h2><?php echo $counts['students']; ?></h2>
                            <small class="text-light opacity-75">Active students</small>
                        </div>
                        <i class="fas fa-users"></i>
                    </div>
                    <a href="add_student.php" class="text-white text-decoration-none small d-block mt-2">
                        <i class="fas fa-plus"></i> Add New
                    </a>
                </div>
            </div>
            
            <div class="col-xl-2 col-md-4 col-sm-6">
                <div class="stat-card bg-success">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Total Teachers</h6>
                            <h2><?php echo $counts['teachers']; ?></h2>
                            <small class="text-light opacity-75">Teaching staff</small>
                        </div>
                        <i class="fas fa-chalkboard-teacher"></i>
                    </div>
                    <a href="add_teacher.php" class="text-white text-decoration-none small d-block mt-2">
                        <i class="fas fa-plus"></i> Add New
                    </a>
                </div>
            </div>
            
            <div class="col-xl-2 col-md-4 col-sm-6">
                <div class="stat-card bg-warning">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Total Classes</h6>
                            <h2><?php echo $counts['classes']; ?></h2>
                            <small class="text-light opacity-75">Current year</small>
                        </div>
                        <i class="fas fa-school"></i>
                    </div>
                    <a href="add_class.php" class="text-white text-decoration-none small d-block mt-2">
                        <i class="fas fa-plus"></i> Add New
                    </a>
                </div>
            </div>
            
            <div class="col-xl-2 col-md-4 col-sm-6">
                <div class="stat-card bg-info">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Total Subjects</h6>
                            <h2><?php echo $counts['subjects']; ?></h2>
                            <small class="text-light opacity-75">Available courses</small>
                        </div>
                        <i class="fas fa-book"></i>
                    </div>
                    <a href="assign_subject.php" class="text-white text-decoration-none small d-block mt-2">
                        <i class="fas fa-cog"></i> Manage
                    </a>
                </div>
            </div>
            
            <div class="col-xl-2 col-md-4 col-sm-6">
                <div class="stat-card bg-danger">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Promotions</h6>
                            <h2><?php echo $total_eligible; ?></h2>
                            <small class="text-light opacity-75">
                                <?php echo $promo_stats['eligible']; ?> to promote<br>
                                <?php echo $promo_stats['graduates']; ?> to graduate
                            </small>
                        </div>
                        <i class="fas fa-user-graduate"></i>
                    </div>
                    <a href="promotion_management.php" class="text-white text-decoration-none small d-block mt-2">
                        <i class="fas fa-tasks"></i> Manage
                    </a>
                </div>
            </div>
            
            <div class="col-xl-2 col-md-4 col-sm-6">
                <div class="stat-card bg-secondary">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Today's Attendance</h6>
                            <h2><?php echo $attendance_data['present']; ?>/<?php echo $attendance_data['total']; ?></h2>
                            <small class="text-light opacity-75">Present students</small>
                        </div>
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div class="progress mt-2 bg-dark" style="height: 6px;">
                        <div class="progress-bar bg-success" 
                             style="width: <?php echo $attendance_data['total'] > 0 ? ($attendance_data['present']/$attendance_data['total'])*100 : 0; ?>%">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts and Quick Actions -->
        <div class="row mb-4">
            <!-- Quick Actions -->
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-bolt me-2"></i> Quick Actions</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3 col-6 mb-3">
                                <a href="add_teacher.php" class="card quick-action-btn text-decoration-none text-center p-3">
                                    <div class="mb-2">
                                        <i class="fas fa-user-plus fa-2x text-primary"></i>
                                    </div>
                                    <h6 class="mb-1">Add Teacher</h6>
                                    <small class="text-muted">New staff</small>
                                </a>
                            </div>
                            
                            <div class="col-md-3 col-6 mb-3">
                                <a href="add_student.php" class="card quick-action-btn text-decoration-none text-center p-3">
                                    <div class="mb-2">
                                        <i class="fas fa-user-graduate fa-2x text-success"></i>
                                    </div>
                                    <h6 class="mb-1">Add Student</h6>
                                    <small class="text-muted">New admission</small>
                                </a>
                            </div>
                            
                            <div class="col-md-3 col-6 mb-3">
                                <a href="add_class.php" class="card quick-action-btn text-decoration-none text-center p-3">
                                    <div class="mb-2">
                                        <i class="fas fa-plus-circle fa-2x text-warning"></i>
                                    </div>
                                    <h6 class="mb-1">Add Class</h6>
                                    <small class="text-muted">New class</small>
                                </a>
                            </div>
                            
                            <div class="col-md-3 col-6 mb-3">
                                <a href="promotion_management.php" class="card quick-action-btn text-decoration-none text-center p-3">
                                    <div class="mb-2">
                                        <i class="fas fa-user-graduate fa-2x text-danger"></i>
                                    </div>
                                    <h6 class="mb-1">Promotions</h6>
                                    <small class="text-muted">Manage promotions</small>
                                    <?php if ($total_eligible > 0): ?>
                                        <span class="badge bg-danger badge-notification"><?php echo $total_eligible; ?></span>
                                    <?php endif; ?>
                                </a>
                            </div>
                            
                            <div class="col-md-3 col-6 mb-3">
                                <a href="assign_class_teacher.php" class="card quick-action-btn text-decoration-none text-center p-3">
                                    <div class="mb-2">
                                        <i class="fas fa-chalkboard-teacher fa-2x text-info"></i>
                                    </div>
                                    <h6 class="mb-1">Assign Teachers</h6>
                                    <small class="text-muted">Class teachers</small>
                                </a>
                            </div>
                            
                            <div class="col-md-3 col-6 mb-3">
                                <a href="assign_subject.php" class="card quick-action-btn text-decoration-none text-center p-3">
                                    <div class="mb-2">
                                        <i class="fas fa-book fa-2x text-purple"></i>
                                    </div>
                                    <h6 class="mb-1">Assign Subjects</h6>
                                    <small class="text-muted">Course allocation</small>
                                </a>
                            </div>

                            <div class="col-md-3 col-6 mb-3">
                                <a href="enroll_students.php" class="card quick-action-btn text-decoration-none text-center p-3">
                                    <div class="mb-2">
                                        <i class="fas fa-user-plus fa-2x text-secondary"></i>
                                    </div>
                                    <h6 class="mb-1">Enroll Student</h6>
                                    <small class="text-muted">Class enrollment</small>
                                </a>
                            </div>

                             <div class="col-md-3 col-6 mb-3">
                                <a href="students.php" class="card quick-action-btn text-decoration-none text-center p-3">
                                    <div class="mb-2">
                                        <i class="fas fa-user-plus fa-2x text-secondary"></i>
                                    </div>
                                    <h6 class="mb-1">Student Managment</h6>
                                    <small class="text-muted">reading and update student data</small>
                                </a>
                            </div>

                              <div class="col-md-3 col-6 mb-3">
                                <a href="teachers.php" class="card quick-action-btn text-decoration-none text-center p-3">
                                    <div class="mb-2">
                                        <i class="fas fa-user-plus fa-2x text-secondary"></i>
                                    </div>
                                    <h6 class="mb-1">Teacher Managment</h6>
                                    <small class="text-muted">reading and update Teacher data</small>
                                </a>
                            </div>

                            <div class="col-md-3 col-6 mb-3">
                                <a href="view_reports.php" class="card quick-action-btn text-decoration-none text-center p-3">
                                    <div class="mb-2">
                                        <i class="fas fa-chart-bar fa-2x text-dark"></i>
                                    </div>
                                    <h6 class="mb-1">View Reports</h6>
                                    <small class="text-muted">Analytics</small>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Class Distribution Chart -->
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-chart-pie me-2"></i> Class Distribution</h5>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <canvas id="classChart"></canvas>
                        </div>
                        <div class="mt-3">
                            <?php while($class = mysqli_fetch_assoc($class_distribution)): ?>
                                <div class="d-flex justify-content-between mb-2">
                                    <span class="badge grade-<?php echo $class['grade']; ?> grade-badge">
                                        Grade <?php echo $class['grade']; ?>
                                    </span>
                                    <strong><?php echo $class['count']; ?> classes</strong>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Activity and System Info -->
        <div class="row">
            <!-- Recent Activity -->
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-history me-2"></i> Recent Activity</h5>
                    </div>
                    <div class="card-body">
                        <ul class="nav nav-tabs mb-3" id="activityTab" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="students-tab" data-bs-toggle="tab" data-bs-target="#students">
                                    Students
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="teachers-tab" data-bs-toggle="tab" data-bs-target="#teachers">
                                    Teachers
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="promotions-tab" data-bs-toggle="tab" data-bs-target="#promotions">
                                    Promotions
                                </button>
                            </li>
                        </ul>
                        
                        <div class="tab-content" id="activityTabContent">
                            <!-- Students Tab -->
                            <div class="tab-pane fade show active" id="students">
                                <?php while($student = mysqli_fetch_assoc($recent_students)): ?>
                                <div class="activity-item">
                                    <h6 class="mb-1">New Student Registered</h6>
                                    <p class="mb-1">
                                        <strong><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></strong>
                                        <span class="badge bg-secondary"><?php echo htmlspecialchars($student['student_code']); ?></span>
                                    </p>
                                    <small class="text-muted">
                                        <i class="fas fa-clock me-1"></i>
                                        <?php echo date('M j, Y', strtotime($student['created_at'])); ?>
                                    </small>
                                </div>
                                <?php endwhile; ?>
                                <?php if (mysqli_num_rows($recent_students) == 0): ?>
                                    <p class="text-muted text-center py-3">No recent student registrations</p>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Teachers Tab -->
                            <div class="tab-pane fade" id="teachers">
                                <?php while($teacher = mysqli_fetch_assoc($recent_teachers)): ?>
                                <div class="activity-item">
                                    <h6 class="mb-1">New Teacher Added</h6>
                                    <p class="mb-1">
                                        <strong><?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name']); ?></strong>
                                        <span class="badge bg-secondary"><?php echo htmlspecialchars($teacher['teacher_code']); ?></span>
                                    </p>
                                    <small class="text-muted">
                                        <i class="fas fa-clock me-1"></i>
                                        <?php echo date('M j, Y', strtotime($teacher['created_at'])); ?>
                                    </small>
                                </div>
                                <?php endwhile; ?>
                                <?php if (mysqli_num_rows($recent_teachers) == 0): ?>
                                    <p class="text-muted text-center py-3">No recent teacher additions</p>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Promotions Tab -->
                            <div class="tab-pane fade" id="promotions">
                                <?php
                                $recent_promotions = mysqli_query($conn,
                                    "SELECT sp.*, s.first_name, s.last_name, s.student_code
                                     FROM student_promotions sp
                                     JOIN students s ON sp.student_id = s.student_id
                                     WHERE sp.status IN ('Promoted', 'Eligible')
                                     ORDER BY sp.created_at DESC
                                     LIMIT 3"
                                );
                                ?>
                                <?php while($promo = mysqli_fetch_assoc($recent_promotions)): ?>
                                <div class="activity-item">
                                    <h6 class="mb-1">Promotion: Grade <?php echo $promo['from_grade']; ?> → 
                                        <?php echo $promo['to_grade'] == 'GRADUATE' ? 'GRADUATE' : 'Grade ' . $promo['to_grade']; ?>
                                    </h6>
                                    <p class="mb-1">
                                        <strong><?php echo htmlspecialchars($promo['first_name'] . ' ' . $promo['last_name']); ?></strong>
                                        <span class="badge bg-<?php echo $promo['status'] == 'Promoted' ? 'success' : 'info'; ?>">
                                            <?php echo $promo['status']; ?>
                                        </span>
                                    </p>
                                    <small class="text-muted">
                                        <i class="fas fa-chart-line me-1"></i>
                                        Average: <?php echo $promo['average_score']; ?> | 
                                        <i class="fas fa-calendar me-1"></i>
                                        <?php echo date('M j, Y', strtotime($promo['created_at'])); ?>
                                    </small>
                                </div>
                                <?php endwhile; ?>
                                <?php if (mysqli_num_rows($recent_promotions) == 0): ?>
                                    <p class="text-muted text-center py-3">No recent promotion activities</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- System Information -->
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i> System Information & Quick Stats</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="card bg-light mb-3">
                                    <div class="card-body">
                                        <h6>Academic Year Progress</h6>
                                        <?php
                                        // Calculate academic year progress (assuming July-June year)
                                        $start_date = strtotime('2024-07-01');
                                        $end_date = strtotime('2025-06-30');
                                        $today = time();
                                        $progress = (($today - $start_date) / ($end_date - $start_date)) * 100;
                                        $progress = min(100, max(0, $progress));
                                        ?>
                                        <div class="progress mb-2" style="height: 20px;">
                                            <div class="progress-bar progress-bar-striped bg-success progress-bar-animated" 
                                                 style="width: <?php echo $progress; ?>%">
                                                <?php echo round($progress, 1); ?>%
                                            </div>
                                        </div>
                                        <small class="text-muted">
                                            <?php echo date('M j, Y', $start_date); ?> - <?php echo date('M j, Y', $end_date); ?>
                                        </small>
                                    </div>
                                </div>
                                
                                <div class="card bg-light mb-3">
                                    <div class="card-body">
                                        <h6>Today's Summary</h6>
                                        <div class="d-flex justify-content-between mb-2">
                                            <span>Attendance:</span>
                                            <strong><?php echo $attendance_data['present']; ?>/<?php echo $attendance_data['total']; ?></strong>
                                        </div>
                                        <div class="d-flex justify-content-between mb-2">
                                            <span>Date:</span>
                                            <strong><?php echo date('F j, Y'); ?></strong>
                                        </div>
                                        <div class="d-flex justify-content-between">
                                            <span>Day:</span>
                                            <strong><?php echo date('l'); ?></strong>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <div class="card bg-light mb-3">
                                    <div class="card-body">
                                        <h6>System Status</h6>
                                        <ul class="list-group list-group-flush">
                                            <li class="list-group-item d-flex justify-content-between align-items-center border-0 px-0 py-2">
                                                PHP Version
                                                <span class="badge bg-primary"><?php echo phpversion(); ?></span>
                                            </li>
                                            <li class="list-group-item d-flex justify-content-between align-items-center border-0 px-0 py-2">
                                                Database
                                                <span class="badge bg-success">Connected</span>
                                            </li>
                                            <li class="list-group-item d-flex justify-content-between align-items-center border-0 px-0 py-2">
                                                Server Time
                                                <span><?php echo date('H:i:s'); ?></span>
                                            </li>
                                            <li class="list-group-item d-flex justify-content-between align-items-center border-0 px-0 py-2">
                                                Total Records
                                                <span class="badge bg-info"><?php echo array_sum($counts); ?></span>
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                                
                                <div class="card bg-light">
                                    <div class="card-body">
                                        <h6>Quick Links</h6>
                                        <div class="d-grid gap-2">
                                            <a href="promotion_management.php" class="btn btn-sm btn-danger">
                                                <i class="fas fa-user-graduate me-1"></i> Promotion Management
                                            </a>
                                            <a href="check_promotions.php" class="btn btn-sm btn-warning">
                                                <i class="fas fa-calculator me-1"></i> Check Eligibility
                                            </a>
                                            <a href="manual_promotion.php" class="btn btn-sm btn-primary">
                                                <i class="fas fa-user-edit me-1"></i> Manual Promotion
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Promotion Alert -->
        <?php if ($total_eligible > 0): ?>
        <div class="row mt-4">
            <div class="col-12">
                <div class="card border-danger">
                    <div class="card-header bg-danger text-white">
                        <h5 class="mb-0">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            Promotion Alert - Action Required
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-warning mb-0">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-1">There are <?php echo $total_eligible; ?> students pending promotion review!</h6>
                                    <p class="mb-0">
                                        <strong><?php echo $promo_stats['eligible']; ?> students</strong> are eligible for promotion to next grade.
                                        <strong><?php echo $promo_stats['graduates']; ?> students</strong> are eligible for graduation.
                                    </p>
                                </div>
                                <a href="promotion_management.php" class="btn btn-danger">
                                    <i class="fas fa-user-graduate me-2"></i> Review Promotions Now
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Footer -->
    <footer class="bg-dark text-white mt-5 py-3">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h6 class="mb-0">
                        <i class="fas fa-school me-2"></i> Greenfield School Management System
                    </h6>
                    <p class="mb-0 text-muted">© <?php echo date('Y'); ?> All rights reserved</p>
                </div>
                <div class="col-md-6 text-end">
                    <p class="mb-0">
                        <i class="fas fa-user-circle me-1"></i> 
                        Logged in as: <strong><?php echo htmlspecialchars($admin['full_name']); ?></strong> | 
                        <i class="fas fa-calendar me-1"></i> 
                        <?php echo $current_year; ?>
                    </p>
                </div>
            </div>
        </div>
    </footer>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Initialize Charts
        document.addEventListener('DOMContentLoaded', function() {
            // Class Distribution Chart
            const classCtx = document.getElementById('classChart').getContext('2d');
            const classChart = new Chart(classCtx, {
                type: 'doughnut',
                data: {
                    labels: ['Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'],
                    datasets: [{
                        data: [15, 18, 12, 10], // Example data - replace with real data
                        backgroundColor: [
                            '#20c997',
                            '#0dcaf0',
                            '#6f42c1',
                            '#fd7e14'
                        ],
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });

            // Auto-refresh dashboard every 10 minutes
            setTimeout(function() {
                window.location.reload();
            }, 600000); // 10 minutes

            // Tab functionality
            const triggerTabList = document.querySelectorAll('#activityTab button');
            triggerTabList.forEach(triggerEl => {
                const tabTrigger = new bootstrap.Tab(triggerEl);
                triggerEl.addEventListener('click', event => {
                    event.preventDefault();
                    tabTrigger.show();
                });
            });

            // Update time every minute
            function updateTime() {
                const now = new Date();
                document.querySelectorAll('.current-time').forEach(el => {
                    el.textContent = now.toLocaleTimeString();
                });
            }
            setInterval(updateTime, 60000);
            updateTime();
        });
    </script>
</body>
</html>
<?php 
// Close connections
if (isset($conn)) {
    mysqli_close($conn);
}
?>