<?php
// teacher/dashboard.php - UPDATED VERSION FOR MULTIPLE ACADEMIC YEARS
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session
session_start();

// Check if teacher is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'teacher') {
    header("Location: ../auth/login.php");
    exit();
}

// Include database connection
require_once '../config/db.php';

$teacher_id = $_SESSION['user_id'];

// Get selected academic year from URL parameter or session
$current_year = isset($_GET['academic_year']) ? $_GET['academic_year'] : 
                (isset($_SESSION['current_academic_year']) ? $_SESSION['current_academic_year'] : '2024-2025');
$_SESSION['current_academic_year'] = $current_year; // Save in session

// Get teacher information
$teacher_query = mysqli_query($conn, 
    "SELECT teacher_code, first_name, last_name, email, subject_specialization 
     FROM teachers 
     WHERE teacher_id = $teacher_id"
);

if (!$teacher_query) {
    die("Error fetching teacher info: " . mysqli_error($conn));
}

$teacher = mysqli_fetch_assoc($teacher_query);

if (!$teacher) {
    die("Teacher not found!");
}

// Get ALL academic years this teacher is assigned to (from both class_teachers AND class_subjects)
$academic_years_query = mysqli_query($conn,
    "(SELECT DISTINCT ct.academic_year 
      FROM class_teachers ct
      WHERE ct.teacher_id = $teacher_id)
     UNION
     (SELECT DISTINCT cs.academic_year 
      FROM class_subjects cs
      WHERE cs.teacher_id = $teacher_id)
     ORDER BY academic_year DESC"
);

$academic_years = [];
if ($academic_years_query && mysqli_num_rows($academic_years_query) > 0) {
    while($row = mysqli_fetch_assoc($academic_years_query)) {
        $academic_years[] = $row['academic_year'];
    }
} else {
    // If teacher has no assignments yet, show default year
    $academic_years = ['2024-2025'];
}

// Check if current year exists in teacher's assignments, if not, set to first available year
if (!in_array($current_year, $academic_years)) {
    $current_year = $academic_years[0];
    $_SESSION['current_academic_year'] = $current_year;
    header("Location: dashboard.php?academic_year=" . $current_year);
    exit();
}

// Get assigned classes for CURRENT selected academic year (from class_teachers)
$assigned_classes_query = mysqli_query($conn,
    "SELECT DISTINCT c.class_id, c.class_name, c.grade, c.stream,
            (SELECT COUNT(*) FROM class_students cs 
             WHERE cs.class_id = c.class_id 
             AND cs.academic_year = '$current_year'
             AND cs.enrollment_status = 'Active') as student_count
     FROM class_teachers ct
     JOIN classes c ON ct.class_id = c.class_id
     WHERE ct.teacher_id = $teacher_id 
     AND ct.academic_year = '$current_year'
     ORDER BY c.grade, c.class_name"
);

// Get subjects assigned to this teacher for CURRENT year (from class_subjects)
$assigned_subjects_query = mysqli_query($conn,
    "SELECT DISTINCT s.subject_id, s.subject_name, s.subject_code, 
            c.class_name, c.class_id,
            (SELECT COUNT(DISTINCT cs.student_id) 
             FROM class_students cs 
             WHERE cs.class_id = c.class_id 
             AND cs.academic_year = '$current_year'
             AND cs.enrollment_status = 'Active') as total_students,
            (SELECT COUNT(DISTINCT sm.student_id) 
             FROM student_marks sm 
             WHERE sm.subject_id = s.subject_id 
             AND sm.class_id = c.class_id 
             AND sm.academic_year = '$current_year'
             AND sm.semester = 'Semester 1') as marked_students_sem1,
            (SELECT COUNT(DISTINCT sm.student_id) 
             FROM student_marks sm 
             WHERE sm.subject_id = s.subject_id 
             AND sm.class_id = c.class_id 
             AND sm.academic_year = '$current_year'
             AND sm.semester = 'Semester 2') as marked_students_sem2
     FROM class_subjects cs
     JOIN subjects s ON cs.subject_id = s.subject_id
     JOIN classes c ON cs.class_id = c.class_id
     WHERE cs.teacher_id = $teacher_id 
     AND cs.academic_year = '$current_year'
     ORDER BY c.class_name, s.subject_name"
);

// Count total students in all assigned classes/subjects for CURRENT year
$total_students_query = mysqli_query($conn,
    "(SELECT COUNT(DISTINCT cs.student_id) as count
      FROM class_students cs
      JOIN class_teachers ct ON cs.class_id = ct.class_id
      WHERE ct.teacher_id = $teacher_id
      AND cs.academic_year = '$current_year'
      AND cs.enrollment_status = 'Active')
     UNION
     (SELECT COUNT(DISTINCT cs2.student_id) as count
      FROM class_students cs2
      JOIN class_subjects css ON cs2.class_id = css.class_id
      WHERE css.teacher_id = $teacher_id
      AND cs2.academic_year = '$current_year'
      AND cs2.enrollment_status = 'Active')"
);

$total_students = 0;
if ($total_students_query) {
    while($row = mysqli_fetch_assoc($total_students_query)) {
        $total_students += $row['count'];
    }
}

// Get today's attendance summary for CURRENT year
$today = date('Y-m-d');
$todays_attendance_query = mysqli_query($conn,
    "(SELECT COUNT(*) as count
      FROM attendance a
      JOIN class_teachers ct ON a.class_id = ct.class_id
      WHERE ct.teacher_id = $teacher_id
      AND a.academic_year = '$current_year'
      AND a.attendance_date = '$today'
      AND a.status IN ('Present', 'Late'))
     UNION
     (SELECT COUNT(*) as count
      FROM attendance a
      JOIN class_subjects cs ON a.class_id = cs.class_id
      WHERE cs.teacher_id = $teacher_id
      AND a.academic_year = '$current_year'
      AND a.attendance_date = '$today'
      AND a.status IN ('Present', 'Late'))"
);

$todays_present = 0;
if ($todays_attendance_query) {
    while($row = mysqli_fetch_assoc($todays_attendance_query)) {
        $todays_present += $row['count'];
    }
}

// Get pending marks to enter (subjects with incomplete marks)
$pending_marks_query = mysqli_query($conn,
    "SELECT s.subject_name, c.class_name, 'Semester 1' as semester, cs.subject_id, cs.class_id
     FROM class_subjects cs
     JOIN subjects s ON cs.subject_id = s.subject_id
     JOIN classes c ON cs.class_id = c.class_id
     WHERE cs.teacher_id = $teacher_id 
     AND cs.academic_year = '$current_year'
     AND EXISTS (
         SELECT 1 FROM class_students cls 
         WHERE cls.class_id = cs.class_id 
         AND cls.academic_year = '$current_year'
         AND cls.enrollment_status = 'Active'
     )
     AND NOT EXISTS (
         SELECT 1 FROM student_marks sm
         WHERE sm.subject_id = cs.subject_id
         AND sm.class_id = cs.class_id
         AND sm.academic_year = '$current_year'
         AND sm.semester = 'Semester 1'
     )
     UNION
     SELECT s.subject_name, c.class_name, 'Semester 2' as semester, cs.subject_id, cs.class_id
     FROM class_subjects cs
     JOIN subjects s ON cs.subject_id = s.subject_id
     JOIN classes c ON cs.class_id = c.class_id
     WHERE cs.teacher_id = $teacher_id 
     AND cs.academic_year = '$current_year'
     AND EXISTS (
         SELECT 1 FROM class_students cls 
         WHERE cls.class_id = cs.class_id 
         AND cls.academic_year = '$current_year'
         AND cls.enrollment_status = 'Active'
     )
     AND NOT EXISTS (
         SELECT 1 FROM student_marks sm
         WHERE sm.subject_id = cs.subject_id
         AND sm.class_id = cs.class_id
         AND sm.academic_year = '$current_year'
         AND sm.semester = 'Semester 2'
     )"
);

$pending_marks_count = 0;
$pending_marks = [];
if ($pending_marks_query) {
    while($row = mysqli_fetch_assoc($pending_marks_query)) {
        $pending_marks[] = $row;
        $pending_marks_count++;
    }
}

// Get teacher's combined assignments count
$class_count = 0;
if ($assigned_classes_query) {
    $class_count = mysqli_num_rows($assigned_classes_query);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Dashboard - Greenfield School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: Arial, sans-serif;
        }
        .navbar {
            background-color: #28a745;
        }
        .card {
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        .stat-card {
            color: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .academic-year-selector {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
        }
        .year-badge {
            background: rgba(255,255,255,0.2);
            padding: 5px 10px;
            border-radius: 20px;
            margin: 0 5px;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-block;
        }
        .year-badge:hover, .year-badge.active {
            background: rgba(255,255,255,0.4);
            transform: scale(1.05);
        }
        .subject-progress {
            height: 6px;
            margin-top: 5px;
            border-radius: 3px;
        }
        .assignment-type {
            font-size: 0.8em;
            padding: 2px 6px;
            border-radius: 3px;
        }
        .assignment-class {
            background-color: #e3f2fd;
        }
        .assignment-subject {
            background-color: #f3e5f5;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-success mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-chalkboard-teacher me-2"></i>
                Teacher Dashboard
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
                    <?php if ($class_count > 0 || mysqli_num_rows($assigned_subjects_query) > 0): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="mark_attendance.php?academic_year=<?php echo $current_year; ?>">
                            <i class="fas fa-clipboard-check"></i> Attendance
                        </a>
                    </li>

                    <li class="nav-item">
                    <a class="nav-link text-primary fw-bold" href="change_password.php">
                        <i class="fas fa-key me-1"></i> Change Password
                         </a>
                    </li>
                    
                    <li class="nav-item">
                        <a class="nav-link" href="enter_marks.php?academic_year=<?php echo $current_year; ?>">
                            <i class="fas fa-edit"></i> Marks
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="view_students.php?academic_year=<?php echo $current_year; ?>">
                            <i class="fas fa-user-graduate"></i> Students
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
                <div class="navbar-nav">
                    <div class="dropdown me-3">
                        <button class="btn btn-light dropdown-toggle" type="button" id="yearDropdown" data-bs-toggle="dropdown">
                            <i class="fas fa-calendar-alt"></i> <?php echo $current_year; ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <?php foreach ($academic_years as $year): ?>
                                <li>
                                    <a class="dropdown-item <?php echo ($year == $current_year) ? 'active' : ''; ?>" 
                                       href="dashboard.php?academic_year=<?php echo $year; ?>">
                                        <?php echo $year; ?>
                                        <?php if ($year == $current_year): ?>
                                            <span class="badge bg-success float-end">Current</span>
                                        <?php endif; ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <span class="navbar-text text-white me-3">
                        <i class="fas fa-user-circle"></i> <?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name']); ?>
                    </span>
                    <a class="btn btn-light btn-sm" href="../auth/logout.php">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <div class="container">
        <!-- Academic Year Selector -->
        <div class="academic-year-selector">
            <h5 class="mb-3"><i class="fas fa-calendar-alt"></i> Select Academic Year</h5>
            <div class="d-flex flex-wrap">
                <?php foreach ($academic_years as $year): ?>
                    <a href="dashboard.php?academic_year=<?php echo $year; ?>" 
                       class="year-badge <?php echo ($year == $current_year) ? 'active' : ''; ?>">
                        <?php echo $year; ?>
                        <?php if ($year == $current_year): ?>
                            <span class="badge bg-light text-dark ms-1">Current</span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <small class="mt-2 d-block">
                <i class="fas fa-info-circle"></i> You are assigned to <?php echo count($academic_years); ?> academic year(s)
            </small>
        </div>

        <!-- Welcome Header -->
        <div class="card mb-4">
            <div class="card-body">
                <div class="row">
                    <div class="col-md-8">
                        <h2 class="mb-2">Welcome, <?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name']); ?>!</h2>
                        <p class="text-muted mb-0">
                            <i class="fas fa-id-card"></i> Teacher Code: <?php echo htmlspecialchars($teacher['teacher_code']); ?> | 
                            <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($teacher['email']); ?> | 
                            <i class="fas fa-book"></i> Specialization: <?php echo htmlspecialchars($teacher['subject_specialization'] ?? 'Not specified'); ?>
                        </p>
                        <p class="text-muted mt-2">
                            <i class="fas fa-calendar"></i> Viewing data for: <strong><?php echo $current_year; ?></strong>
                        </p>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="bg-success text-white p-3 rounded d-inline-block">
                            <h5 class="mb-0">Active Academic Year</h5>
                            <h3 class="mb-0"><?php echo $current_year; ?></h3>
                            <small>Assigned by Admin</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stat-card bg-primary">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Class Teacher</h6>
                            <h2>
                                <?php echo $class_count; ?>
                            </h2>
                            <small>Classes in <?php echo $current_year; ?></small>
                        </div>
                        <i class="fas fa-chalkboard-teacher fa-3x"></i>
                    </div>
                    <?php if ($class_count > 0): ?>
                    <a href="view_students.php?academic_year=<?php echo $current_year; ?>&view=classes" class="text-white text-decoration-none small">
                        <i class="fas fa-eye"></i> View My Classes
                    </a>
                    <?php else: ?>
                    <span class="text-white-50 text-decoration-none small">
                        <i class="fas fa-info-circle"></i> Not assigned as class teacher
                    </span>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card bg-info">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Assigned Subjects</h6>
                            <h2>
                                <?php 
                                $subject_count = $assigned_subjects_query ? mysqli_num_rows($assigned_subjects_query) : 0;
                                echo $subject_count;
                                ?>
                            </h2>
                            <small>In <?php echo $current_year; ?></small>
                        </div>
                        <i class="fas fa-book fa-3x"></i>
                    </div>
                    <?php if ($subject_count > 0): ?>
                    <a href="enter_marks.php?academic_year=<?php echo $current_year; ?>" class="text-white text-decoration-none small">
                        <i class="fas fa-edit"></i> Manage Subjects
                    </a>
                    <?php else: ?>
                    <span class="text-white-50 text-decoration-none small">
                        <i class="fas fa-info-circle"></i> No subjects assigned
                    </span>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card bg-warning text-dark">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Pending Marks</h6>
                            <h2><?php echo $pending_marks_count; ?></h2>
                            <small>To enter for <?php echo $current_year; ?></small>
                        </div>
                        <i class="fas fa-edit fa-3x"></i>
                    </div>
                    <?php if ($pending_marks_count > 0): ?>
                    <a href="enter_marks.php?academic_year=<?php echo $current_year; ?>" class="text-dark text-decoration-none small">
                        <i class="fas fa-edit"></i> Enter Marks Now
                    </a>
                    <?php else: ?>
                    <span class="text-dark text-decoration-none small">
                        <i class="fas fa-check-circle"></i> All caught up!
                    </span>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card bg-success">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-title">Total Students</h6>
                            <h2><?php echo $total_students; ?></h2>
                            <small>In <?php echo $current_year; ?></small>
                        </div>
                        <i class="fas fa-users fa-3x"></i>
                    </div>
                    <?php if ($total_students > 0): ?>
                    <a href="view_students.php?academic_year=<?php echo $current_year; ?>" class="text-white text-decoration-none small">
                        <i class="fas fa-list"></i> View All Students
                    </a>
                    <?php else: ?>
                    <span class="text-white-50 text-decoration-none small">
                        <i class="fas fa-info-circle"></i> No students assigned
                    </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="card">
            <div class="card-header bg-success text-white">
                <h4 class="mb-0"><i class="fas fa-bolt"></i> Quick Actions for <?php echo $current_year; ?></h4>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php if ($class_count > 0 || mysqli_num_rows($assigned_subjects_query) > 0): ?>
                    <div class="col-md-3 mb-3">
                        <a href="mark_attendance.php?academic_year=<?php echo $current_year; ?>" class="card h-100 text-decoration-none border-primary">
                            <div class="card-body text-center">
                                <div class="mb-3">
                                    <i class="fas fa-clipboard-check fa-3x text-primary"></i>
                                </div>
                                <h6 class="card-title">Mark Attendance</h6>
                                <p class="card-text text-muted small">Record attendance for today</p>
                                <?php if ($class_count > 0): ?>
                                <span class="badge bg-primary assignment-class"><?php echo $class_count; ?> classes</span>
                                <?php endif; ?>
                                <?php if (mysqli_num_rows($assigned_subjects_query) > 0): ?>
                                <span class="badge bg-info assignment-subject"><?php echo mysqli_num_rows($assigned_subjects_query); ?> subjects</span>
                                <?php endif; ?>
                            </div>
                        </a>
                    </div>
                    
                    <div class="col-md-3 mb-3">
                        <a href="enter_marks.php?academic_year=<?php echo $current_year; ?>" class="card h-100 text-decoration-none border-warning">
                            <div class="card-body text-center">
                                <div class="mb-3">
                                    <i class="fas fa-edit fa-3x text-warning"></i>
                                </div>
                                <h6 class="card-title">Enter Marks</h6>
                                <p class="card-text text-muted small">Enter student marks</p>
                                <span class="badge bg-warning"><?php echo $pending_marks_count; ?> pending</span>
                            </div>
                        </a>
                    </div>
                    
                    <div class="col-md-3 mb-3">
                        <a href="view_students.php?academic_year=<?php echo $current_year; ?>" class="card h-100 text-decoration-none border-info">
                            <div class="card-body text-center">
                                <div class="mb-3">
                                    <i class="fas fa-user-graduate fa-3x text-info"></i>
                                </div>
                                <h6 class="card-title">View Students</h6>
                                <p class="card-text text-muted small">View student lists</p>
                                <span class="badge bg-info"><?php echo $total_students; ?> students</span>
                            </div>
                        </a>
                    </div>
                    <?php endif; ?>
                    
                    <div class="col-md-3 mb-3">
                        <a href="dashboard.php?academic_year=<?php echo $current_year; ?>" class="card h-100 text-decoration-none border-secondary">
                            <div class="card-body text-center">
                                <div class="mb-3">
                                    <i class="fas fa-history fa-3x text-secondary"></i>
                                </div>
                                <h6 class="card-title">Year History</h6>
                                <p class="card-text text-muted small">Switch academic years</p>
                                <span class="badge bg-secondary"><?php echo count($academic_years); ?> years</span>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- My Assignments -->
        <div class="row mt-4">
            <!-- Class Teacher Assignments -->
            <?php if ($class_count > 0): ?>
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-chalkboard-teacher"></i> Class Teacher Assignments</h5>
                        <small>You are assigned as class teacher for these classes</small>
                    </div>
                    <div class="card-body">
                        <div class="list-group">
                            <?php 
                            mysqli_data_seek($assigned_classes_query, 0);
                            while($class = mysqli_fetch_assoc($assigned_classes_query)): 
                            ?>
                            <a href="view_students.php?class_id=<?php echo $class['class_id']; ?>&academic_year=<?php echo $current_year; ?>" 
                               class="list-group-item list-group-item-action">
                                <div class="d-flex w-100 justify-content-between">
                                    <h6 class="mb-1"><?php echo htmlspecialchars($class['class_name']); ?></h6>
                                    <span class="badge bg-primary">Class Teacher</span>
                                </div>
                                <p class="mb-1">
                                    Grade <?php echo $class['grade']; ?> | 
                                    Stream: <?php echo $class['stream'] != 'None' ? $class['stream'] : 'General'; ?> |
                                    Students: <?php echo $class['student_count']; ?>
                                </p>
                                <small class="text-muted">
                                    <i class="fas fa-calendar"></i> <?php echo $current_year; ?>
                                </small>
                            </a>
                            <?php endwhile; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Subject Teacher Assignments -->
            <?php 
            $subject_count = $assigned_subjects_query ? mysqli_num_rows($assigned_subjects_query) : 0;
            if ($subject_count > 0): 
            ?>
            <div class="col-md-<?php echo ($class_count > 0) ? '6' : '12'; ?>">
                <div class="card">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-book"></i> Subject Teacher Assignments</h5>
                        <small>You are assigned to teach these subjects</small>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Subject</th>
                                        <th>Class</th>
                                        <th>Marks Progress</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    mysqli_data_seek($assigned_subjects_query, 0);
                                    while($subject = mysqli_fetch_assoc($assigned_subjects_query)): 
                                        // Calculate progress
                                        $sem1_progress = $subject['total_students'] > 0 ? 
                                            round(($subject['marked_students_sem1'] / $subject['total_students']) * 100) : 0;
                                        $sem2_progress = $subject['total_students'] > 0 ? 
                                            round(($subject['marked_students_sem2'] / $subject['total_students']) * 100) : 0;
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($subject['subject_name']); ?></strong><br>
                                            <small class="text-muted"><?php echo htmlspecialchars($subject['subject_code']); ?></small>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($subject['class_name']); ?><br>
                                            <small class="text-muted"><?php echo $subject['total_students']; ?> students</small>
                                        </td>
                                        <td>
                                            <small>Sem 1: <?php echo $sem1_progress; ?>%</small>
                                            <div class="progress subject-progress">
                                                <div class="progress-bar bg-primary" style="width: <?php echo $sem1_progress; ?>%"></div>
                                            </div>
                                            <small>Sem 2: <?php echo $sem2_progress; ?>%</small>
                                            <div class="progress subject-progress">
                                                <div class="progress-bar bg-success" style="width: <?php echo $sem2_progress; ?>%"></div>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if ($class_count == 0 && $subject_count == 0): ?>
            <div class="col-md-12">
                <div class="alert alert-warning">
                    <h5><i class="fas fa-exclamation-triangle"></i> No Assignments Found</h5>
                    <p>You have not been assigned to any classes or subjects for the academic year <strong><?php echo $current_year; ?></strong>.</p>
                    <p class="mb-0">Please contact the school administrator to get assigned to classes or subjects.</p>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Pending Tasks -->
        <?php if ($pending_marks_count > 0): ?>
        <div class="card mt-4">
            <div class="card-header bg-warning">
                <h5 class="mb-0"><i class="fas fa-exclamation-circle"></i> Pending Tasks</h5>
                <small>Action required for <?php echo $current_year; ?></small>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Subject</th>
                                <th>Class</th>
                                <th>Semester</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pending_marks as $task): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($task['subject_name']); ?></td>
                                <td><?php echo htmlspecialchars($task['class_name']); ?></td>
                                <td>
                                    <span class="badge bg-<?php echo $task['semester'] == 'Semester 1' ? 'primary' : 'success'; ?>">
                                        <?php echo $task['semester']; ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="enter_marks.php?subject_id=<?php echo $task['subject_id']; ?>&class_id=<?php echo $task['class_id']; ?>&academic_year=<?php echo $current_year; ?>&semester=<?php echo urlencode($task['semester']); ?>" 
                                       class="btn btn-sm btn-warning">
                                        <i class="fas fa-edit"></i> Enter Marks
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Teaching History -->
        <div class="card mt-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-history"></i> My Teaching History</h5>
                <small>All academic years you've been assigned to</small>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Academic Year</th>
                                <th>As Class Teacher</th>
                                <th>As Subject Teacher</th>
                                <th>Total Students</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($academic_years as $year): 
                                // Get detailed stats for each year
                                $year_stats_query = mysqli_query($conn,
                                    "SELECT 
                                        (SELECT COUNT(DISTINCT ct.class_id) 
                                         FROM class_teachers ct
                                         WHERE ct.teacher_id = $teacher_id 
                                         AND ct.academic_year = '$year') as class_teacher_count,
                                        (SELECT COUNT(DISTINCT cs.subject_id) 
                                         FROM class_subjects cs
                                         WHERE cs.teacher_id = $teacher_id 
                                         AND cs.academic_year = '$year') as subject_teacher_count,
                                        ((SELECT COUNT(DISTINCT cs.student_id) 
                                          FROM class_students cs
                                          JOIN class_teachers ct ON cs.class_id = ct.class_id
                                          WHERE ct.teacher_id = $teacher_id
                                          AND cs.academic_year = '$year'
                                          AND cs.enrollment_status = 'Active') +
                                         (SELECT COUNT(DISTINCT cs2.student_id) 
                                          FROM class_students cs2
                                          JOIN class_subjects css ON cs2.class_id = css.class_id
                                          WHERE css.teacher_id = $teacher_id
                                          AND cs2.academic_year = '$year'
                                          AND cs2.enrollment_status = 'Active')) as student_count"
                                );
                                
                                $year_stats = $year_stats_query ? mysqli_fetch_assoc($year_stats_query) : 
                                             ['class_teacher_count' => 0, 'subject_teacher_count' => 0, 'student_count' => 0];
                            ?>
                            <tr <?php echo ($year == $current_year) ? 'class="table-success"' : ''; ?>>
                                <td>
                                    <strong><?php echo $year; ?></strong>
                                </td>
                                <td>
                                    <?php if ($year_stats['class_teacher_count'] > 0): ?>
                                        <span class="badge bg-primary"><?php echo $year_stats['class_teacher_count']; ?> classes</span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($year_stats['subject_teacher_count'] > 0): ?>
                                        <span class="badge bg-info"><?php echo $year_stats['subject_teacher_count']; ?> subjects</span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($year_stats['student_count'] > 0): ?>
                                        <span class="badge bg-success"><?php echo $year_stats['student_count']; ?> students</span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($year == $current_year): ?>
                                        <span class="badge bg-success">Current</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Past</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="dashboard.php?academic_year=<?php echo $year; ?>" 
                                       class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-eye"></i> View
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="alert alert-info mt-3">
                    <i class="fas fa-info-circle"></i> 
                    <strong>Note:</strong> You can only access academic years that you have been assigned to by the school administrator.
                    If you need access to additional years, please contact the administrator.
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="bg-dark text-white mt-5 py-3">
        <div class="container">
            <div class="row">
                <div class="col-md-6">
                    <h6>Teacher Portal - Greenfield School</h6>
                    <p class="mb-0">Current Academic Year: <?php echo $current_year; ?></p>
                    <p class="mb-0 small">
                        Teacher: <?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name']); ?>
                        (<?php echo htmlspecialchars($teacher['teacher_code']); ?>)
                    </p>
                    <p class="mb-0 small">
                        Assigned Academic Years: <?php echo count($academic_years); ?>
                    </p>
                </div>
                <div class="col-md-6 text-end">
                    <p class="mb-0">
                        <i class="fas fa-calendar-alt"></i> 
                        <?php echo date('F j, Y'); ?> | 
                        <i class="fas fa-clock"></i> 
                        <?php echo date('h:i A'); ?>
                    </p>
                    <p class="mb-0 small">
                        <i class="fas fa-info-circle"></i> 
                        All assignments are managed by school administration
                    </p>
                </div>
            </div>
        </div>
    </footer>

    <!-- Scripts -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/js/all.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-refresh dashboard every 15 minutes
        setTimeout(function() {
            window.location.reload();
        }, 900000);
        
        // Show notification for pending tasks
        document.addEventListener('DOMContentLoaded', function() {
            <?php if ($pending_marks_count > 0): ?>
            setTimeout(function() {
                if (confirm('You have <?php echo $pending_marks_count; ?> pending marks to enter for <?php echo $current_year; ?>.\n\nWould you like to go to the marks entry page now?')) {
                    window.location.href = 'enter_marks.php?academic_year=<?php echo $current_year; ?>';
                }
            }, 2000);
            <?php endif; ?>
            
            <?php if ($class_count == 0 && mysqli_num_rows($assigned_subjects_query) == 0): ?>
            setTimeout(function() {
                alert('No assignments found for <?php echo $current_year; ?>. Please contact the school administrator to get assigned to classes or subjects.');
            }, 1000);
            <?php endif; ?>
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