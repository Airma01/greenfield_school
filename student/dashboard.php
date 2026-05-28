<?php
// student/dashboard.php - MODERN STUDENT DASHBOARD WITH BOOTSTRAP IMAGE STYLING
session_start();

// Check if user is logged in and is a student
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../config/db.php';

$student_id = $_SESSION['user_id'];
$student_name = $_SESSION['full_name'] ?? 'Student';
$student_code = $_SESSION['student_code'] ?? '';
$gender = $_SESSION['gender'] ?? 'Male';

// Get student's profile picture
$profile_pic_sql = "SELECT profile_picture, first_name, last_name FROM students WHERE student_id = ?";
$profile_pic_stmt = $conn->prepare($profile_pic_sql);
$profile_pic_stmt->bind_param("i", $student_id);
$profile_pic_stmt->execute();
$profile_pic_result = $profile_pic_stmt->get_result();
$student_profile_data = $profile_pic_result->fetch_assoc();
$profile_picture = $student_profile_data['profile_picture'] ?? 'default.png';
$first_name = $student_profile_data['first_name'] ?? '';
$last_name = $student_profile_data['last_name'] ?? '';
$profile_pic_stmt->close();

// Function to get profile picture path
function getProfilePicturePath($filename, $student_id, $first_name, $last_name) {
    // Check multiple possible locations
    $possible_locations = [
        'uploads/students/profile_pictures/' . $filename,
        '../uploads/students/profile_pictures/' . $filename,
        'assets/uploads/students/profile_pictures/' . $filename,
        '../assets/uploads/students/profile_pictures/' . $filename,
        'uploads/students/' . $filename,
        '../uploads/students/' . $filename,
        'assets/uploads/students/' . $filename,
        '../assets/uploads/students/' . $filename
    ];
    
    // Check absolute paths too
    $absolute_paths = [
        '/opt/lampp/htdocs/greenfield_school/uploads/students/profile_pictures/' . $filename,
        '/opt/lampp/htdocs/greenfield_school/assets/uploads/students/profile_pictures/' . $filename
    ];
    
    // Check all possible locations
    foreach ($possible_locations as $location) {
        if (file_exists($location)) {
            return $location;
        }
    }
    
    // Check absolute paths
    foreach ($absolute_paths as $location) {
        if (file_exists($location)) {
            // Convert to relative path for web display
            return str_replace('/opt/lampp/htdocs/greenfield_school/', '../', $location);
        }
    }
    
    // If not found, return null to show initials
    return null;
}

// Get profile picture URL or initials
if ($profile_picture !== 'default.png' && !empty($profile_picture)) {
    $profile_pic_path = getProfilePicturePath($profile_picture, $student_id, $first_name, $last_name);
    $show_image = ($profile_pic_path !== null);
} else {
    $show_image = false;
    $profile_pic_path = null;
}

// Generate initials
$initials = '';
if (!empty($first_name) && !empty($last_name)) {
    $initials = strtoupper(substr($first_name, 0, 1) . substr($last_name, 0, 1));
} elseif (!empty($first_name)) {
    $initials = strtoupper(substr($first_name, 0, 1));
} else {
    $initials = 'S';
}

// Get current academic year
function getCurrentAcademicYear() {
    $current_month = date('n');
    $current_year = date('Y');
    
    if ($current_month >= 9) {
        return $current_year . '-' . ($current_year + 1);
    } else {
        return ($current_year - 1) . '-' . $current_year;
    }
}

$current_year = getCurrentAcademicYear();
$selected_year = isset($_GET['year']) ? $_GET['year'] : $current_year;

// Get student's current class and details
$student_details_sql = "SELECT 
    s.*, 
    cs.class_id, 
    c.class_name, 
    c.grade, 
    c.stream,
    cs.academic_year,
    cs.enrollment_status
FROM students s 
LEFT JOIN class_students cs ON s.student_id = cs.student_id 
    AND cs.academic_year = ? 
    AND cs.enrollment_status = 'Active'
LEFT JOIN classes c ON cs.class_id = c.class_id
WHERE s.student_id = ?";

$student_details_stmt = $conn->prepare($student_details_sql);
$student_details_stmt->bind_param("si", $selected_year, $student_id);
$student_details_stmt->execute();
$student_details_result = $student_details_stmt->get_result();
$student_data = $student_details_result->fetch_assoc();

// Update session with latest data
if ($student_data) {
    $_SESSION['full_name'] = $student_data['first_name'] . ' ' . $student_data['last_name'];
    $_SESSION['student_code'] = $student_data['student_code'];
    $_SESSION['gender'] = $student_data['gender'];
    $student_name = $_SESSION['full_name'];
    $student_code = $_SESSION['student_code'];
}

$class_id = $student_data['class_id'] ?? null;

// Get all academic years for dropdown
$years_query = $conn->query("SELECT DISTINCT academic_year FROM class_students WHERE student_id = $student_id ORDER BY academic_year DESC");
$academic_years = [];
while ($row = $years_query->fetch_assoc()) {
    $academic_years[] = $row['academic_year'];
}
if (empty($academic_years)) {
    $academic_years = [$current_year];
}

// Get overall statistics
$stats_sql = "WITH semester_scores AS (
    SELECT 
        academic_year,
        semester,
        AVG(COALESCE(assignment, 0) + COALESCE(midterm, 0) + COALESCE(final, 0)) as semester_avg
    FROM student_marks 
    WHERE student_id = ?
    GROUP BY academic_year, semester
)
SELECT 
    COUNT(DISTINCT academic_year) as total_years,
    COUNT(DISTINCT semester) as total_semesters,
    ROUND(AVG(semester_avg), 2) as overall_avg,
    ROUND(MAX(semester_avg), 2) as best_avg,
    ROUND(MIN(semester_avg), 2) as worst_avg
FROM semester_scores";

$stats_stmt = $conn->prepare($stats_sql);
$stats_stmt->bind_param("i", $student_id);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();

// Get current year averages and rank
if ($class_id) {
    $current_year_sql = "WITH student_avgs AS (
        SELECT 
            student_id,
            ROUND(AVG(COALESCE(assignment, 0) + COALESCE(midterm, 0) + COALESCE(final, 0)), 2) as yearly_avg
        FROM student_marks 
        WHERE academic_year = ?
        AND class_id = ?
        GROUP BY student_id
    )
    SELECT 
        sa.student_id,
        sa.yearly_avg,
        ROW_NUMBER() OVER (ORDER BY sa.yearly_avg DESC) as rank_position,
        COUNT(*) OVER () as total_students
    FROM student_avgs sa
    WHERE sa.student_id = ?";
    
    $current_rank_stmt = $conn->prepare($current_year_sql);
    $current_rank_stmt->bind_param("sii", $selected_year, $class_id, $student_id);
    $current_rank_stmt->execute();
    $current_rank_result = $current_rank_stmt->get_result();
    $current_rank = $current_rank_result->fetch_assoc();
} else {
    $current_rank = null;
}

// Get attendance summary
$attendance_sql = "SELECT 
    COUNT(*) as total_days,
    COUNT(CASE WHEN status = 'Present' THEN 1 END) as present_days,
    COUNT(CASE WHEN status = 'Absent' THEN 1 END) as absent_days,
    ROUND((COUNT(CASE WHEN status = 'Present' THEN 1 END) / COUNT(*)) * 100, 2) as attendance_rate
    FROM attendance 
    WHERE student_id = ? 
    AND academic_year = ?";

$attendance_stmt = $conn->prepare($attendance_sql);
$attendance_stmt->bind_param("is", $student_id, $selected_year);
$attendance_stmt->execute();
$attendance_result = $attendance_stmt->get_result();
$attendance = $attendance_result->fetch_assoc();

// Get year-wise performance for chart
$performance_sql = "SELECT 
    academic_year,
    ROUND(AVG(COALESCE(assignment, 0) + COALESCE(midterm, 0) + COALESCE(final, 0)), 2) as yearly_avg
    FROM student_marks 
    WHERE student_id = ?
    GROUP BY academic_year
    ORDER BY academic_year";

$performance_stmt = $conn->prepare($performance_sql);
$performance_stmt->bind_param("i", $student_id);
$performance_stmt->execute();
$performance_result = $performance_stmt->get_result();

$performance_data = [];
while ($row = $performance_result->fetch_assoc()) {
    $performance_data[] = $row;
}

// Get subject performance for current year
$subject_sql = "SELECT 
    s.subject_name,
    AVG(COALESCE(sm.assignment, 0) + COALESCE(sm.midterm, 0) + COALESCE(sm.final, 0)) as subject_avg
    FROM student_marks sm
    JOIN subjects s ON sm.subject_id = s.subject_id
    WHERE sm.student_id = ?
    AND sm.academic_year = ?
    GROUP BY s.subject_name
    ORDER BY subject_avg DESC
    LIMIT 8";

$subject_stmt = $conn->prepare($subject_sql);
$subject_stmt->bind_param("is", $student_id, $selected_year);
$subject_stmt->execute();
$subject_result = $subject_stmt->get_result();

$subject_data = [];
while ($row = $subject_result->fetch_assoc()) {
    $subject_data[] = $row;
}

// Get recent marks updates
$recent_marks_sql = "SELECT 
    s.subject_name,
    sm.assignment,
    sm.midterm,
    sm.final,
    sm.entered_date,
    CONCAT(t.first_name, ' ', t.last_name) as teacher_name
    FROM student_marks sm
    JOIN subjects s ON sm.subject_id = s.subject_id
    LEFT JOIN teachers t ON sm.entered_by = t.teacher_id
    WHERE sm.student_id = ?
    AND sm.academic_year = ?
    ORDER BY sm.entered_date DESC
    LIMIT 5";

$recent_marks_stmt = $conn->prepare($recent_marks_sql);
$recent_marks_stmt->bind_param("is", $student_id, $selected_year);
$recent_marks_stmt->execute();
$recent_marks_result = $recent_marks_stmt->get_result();

$recent_marks = [];
while ($row = $recent_marks_result->fetch_assoc()) {
    $recent_marks[] = $row;
}

// Get attendance trend (last 7 days)
$attendance_trend_sql = "SELECT 
    attendance_date,
    status
    FROM attendance 
    WHERE student_id = ? 
    AND academic_year = ?
    AND attendance_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    ORDER BY attendance_date DESC";

$attendance_trend_stmt = $conn->prepare($attendance_trend_sql);
$attendance_trend_stmt->bind_param("is", $student_id, $selected_year);
$attendance_trend_stmt->execute();
$attendance_trend_result = $attendance_trend_stmt->get_result();

$attendance_trend = [];
while ($row = $attendance_trend_result->fetch_assoc()) {
    $attendance_trend[] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard - Greenfield School</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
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
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            color: var(--dark-text);
        }
        
        .sidebar {
            width: 260px;
            background: linear-gradient(180deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            min-height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            z-index: 100;
            box-shadow: 3px 0 15px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
        }
        
        .sidebar-header {
            padding: 25px 20px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .sidebar-header h3 {
            color: white;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .sidebar-header p {
            color: rgba(255,255,255,0.8);
            font-size: 0.9rem;
        }
        
        .nav-links {
            padding: 20px 0;
        }
        
        .nav-links a {
            display: flex;
            align-items: center;
            padding: 15px 25px;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
        }
        
        .nav-links a:hover, 
        .nav-links a.active {
            background: rgba(255,255,255,0.1);
            color: white;
            border-left-color: var(--accent-color);
        }
        
        .nav-links a i {
            width: 24px;
            margin-right: 15px;
            font-size: 1.2rem;
        }
        
        .main-content {
            margin-left: 260px;
            padding: 25px;
            transition: all 0.3s ease;
        }
        
        .top-bar {
            background: white;
            border-radius: 15px;
            padding: 15px 25px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .page-title h1 {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 5px;
            color: var(--dark-text);
        }
        
        .page-title p {
            color: var(--light-text);
            margin-bottom: 0;
        }
        
        .welcome-card {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(67, 97, 238, 0.3);
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            transition: transform 0.3s ease;
            height: 100%;
            border: none;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-bottom: 20px;
            color: white;
        }
        
        .stat-icon-1 { background: linear-gradient(135deg, #4361ee, #7209b7); }
        .stat-icon-2 { background: linear-gradient(135deg, #4cc9f0, #4895ef); }
        .stat-icon-3 { background: linear-gradient(135deg, #f72585, #b5179e); }
        .stat-icon-4 { background: linear-gradient(135deg, #00b09b, #96c93d); }
        
        .stat-value {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 10px;
        }
        
        .stat-label {
            color: var(--light-text);
            font-size: 0.9rem;
            margin-bottom: 5px;
        }
        
        .chart-container {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            margin-bottom: 30px;
        }
        
        .chart-container h4 {
            margin-bottom: 20px;
            font-weight: 600;
        }
        
        .profile-info-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            margin-bottom: 30px;
        }
        
        .profile-header {
            display: flex;
            align-items: center;
            margin-bottom: 25px;
        }
        
        .profile-info-item {
            padding: 15px 0;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .profile-info-item:last-child {
            border-bottom: none;
        }
        
        .info-label {
            color: var(--light-text);
            font-size: 0.9rem;
            margin-bottom: 5px;
        }
        
        .info-value {
            font-weight: 500;
            font-size: 1.1rem;
        }
        
        .subject-progress {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }
        
        .progress-bar-custom {
            height: 10px;
            border-radius: 5px;
            background: #e9ecef;
            margin-top: 10px;
            overflow: hidden;
        }
        
        .progress-bar-fill {
            height: 100%;
            border-radius: 5px;
            background: linear-gradient(90deg, #4361ee, #7209b7);
        }
        
        .recent-marks-card, .attendance-trend-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }
        
        .marks-item, .attendance-item {
            padding: 15px;
            border-bottom: 1px solid #eee;
            transition: background 0.3s ease;
        }
        
        .marks-item:hover, .attendance-item:hover {
            background: #f8f9fa;
        }
        
        .marks-item:last-child, .attendance-item:last-child {
            border-bottom: none;
        }
        
        .marks-subject {
            font-weight: 500;
            margin-bottom: 5px;
        }
        
        .marks-scores {
            display: flex;
            gap: 15px;
            font-size: 0.9rem;
        }
        
        .score-label {
            color: var(--light-text);
        }
        
        .academic-year-selector {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
        }
        
        .attendance-status {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 8px;
        }
        
        .attendance-present { background: #28a745; }
        .attendance-absent { background: #dc3545; }
        .attendance-late { background: #ffc107; }
        .attendance-excused { background: #6c757d; }
        
        @media (max-width: 992px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
        }
        
        .menu-toggle {
            display: none;
            background: var(--primary-color);
            color: white;
            border: none;
            width: 40px;
            height: 40px;
            border-radius: 10px;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }
        
        @media (max-width: 992px) {
            .menu-toggle {
                display: flex;
            }
        }
        
        .grade-circle {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: conic-gradient(#4361ee 0% <?php echo min(($stats['overall_avg'] ?? 0) / 3, 100); ?>%, #e9ecef <?php echo min(($stats['overall_avg'] ?? 0) / 3, 100); ?>% 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            position: relative;
        }
        
        .grade-circle::before {
            content: '';
            position: absolute;
            width: 60px;
            height: 60px;
            background: white;
            border-radius: 50%;
        }
        
        .grade-value {
            position: relative;
            z-index: 1;
            font-size: 1.8rem;
            font-weight: bold;
            color: var(--primary-color);
        }
        
        .quick-links {
            display: flex;
            gap: 15px;
            margin-top: 20px;
        }
        
        .quick-link {
            flex: 1;
            background: rgba(255,255,255,0.2);
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            text-decoration: none;
            color: white;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
        }
        
        .quick-link:hover {
            background: rgba(255,255,255,0.3);
            transform: translateY(-3px);
            color: white;
        }
        
        .quick-link i {
            font-size: 2rem;
            margin-bottom: 10px;
        }
        
        .badge-present { background: #28a745; }
        .badge-absent { background: #dc3545; }
        .badge-late { background: #ffc107; }
        .badge-excused { background: #6c757d; }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h3><i class="fas fa-school me-2"></i> Greenfield School</h3>
            <p>Student Portal</p>
        </div>
        <div class="nav-links">
            <a href="dashboard.php" class="active">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
            <a href="view_marks.php">
                <i class="fas fa-chart-bar"></i>
                <span>Academic History</span>
            </a>
            <a href="view_attendance.php">
                <i class="fas fa-calendar-check"></i>
                <span>Attendance</span>
            </a>
            <a href="edit_profile.php">
                <i class="fas fa-user-edit"></i>
                <span>Edit Profile</span>
            </a>
            <a href="../auth/logout.php">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Bar -->
        <div class="top-bar">
            <div class="d-flex align-items-center">
                <button class="menu-toggle me-3" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
                <div class="page-title">
                    <h1>Student Dashboard</h1>
                    <p>Welcome back, <?php echo htmlspecialchars($student_name); ?>!</p>
                </div>
            </div>
            <div class="d-flex align-items-center">
                <!-- User profile with Bootstrap avatar -->
                <div class="d-flex align-items-center me-3">
                    <div class="position-relative" style="cursor: pointer;" onclick="location.href='edit_profile.php'">
                        <?php if ($show_image && $profile_pic_path): ?>
                            <!-- Image avatar -->
                            <img src="<?php echo htmlspecialchars($profile_pic_path); ?>" 
                                 alt="Profile Picture"
                                 class="rounded-circle border border-3 border-primary"
                                 style="width: 60px; height: 60px; object-fit: cover;"
                                 onerror="this.onerror=null; this.src='data:image/svg+xml;charset=UTF-8,%3Csvg%20width%3D%2260%22%20height%3D%2260%22%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%3E%3Ccircle%20cx%3D%2230%22%20cy%3D%2230%22%20r%3D%2230%22%20fill%3D%22%234361ee%22%2F%3E%3Ctext%20x%3D%2230%22%20y%3D%2235%22%20font-size%3D%2220%22%20text-anchor%3D%22middle%22%20fill%3D%22white%22%3E<?php echo htmlspecialchars($initials); ?>%3C%2Ftext%3E%3C%2Fsvg%3E'">
                            <!-- Camera overlay -->
                            <div class="position-absolute top-50 start-50 translate-middle bg-dark bg-opacity-50 rounded-circle p-2 opacity-0" 
                                 style="width: 60px; height: 60px; transition: opacity 0.3s;">
                                <i class="fas fa-camera text-white position-absolute top-50 start-50 translate-middle"></i>
                            </div>
                        <?php else: ?>
                            <!-- Initials avatar with Bootstrap -->
                            <div class="rounded-circle border border-3 border-primary d-flex align-items-center justify-content-center bg-primary text-white"
                                 style="width: 60px; height: 60px; font-size: 1.2rem; font-weight: bold;">
                                <?php echo htmlspecialchars($initials); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="ms-3">
                        <div class="fw-bold"><?php echo htmlspecialchars($student_name); ?></div>
                        <small class="text-muted"><?php echo htmlspecialchars($student_code); ?></small>
                    </div>
                </div>
                <a href="edit_profile.php" class="btn btn-sm btn-outline-primary">
                    <i class="fas fa-camera me-1"></i> Update Photo
                </a>
            </div>
        </div>

        <!-- Welcome Card -->
        <div class="welcome-card">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h2 class="mb-3">Welcome to Your Dashboard!</h2>
                    <p class="mb-4">Track your academic progress, view marks, check attendance, and update your profile information.</p>
                    <div class="quick-links">
                        <a href="view_marks.php" class="quick-link">
                            <i class="fas fa-chart-line"></i>
                            <div>View Marks</div>
                        </a>
                        <a href="view_attendance.php" class="quick-link">
                            <i class="fas fa-calendar-alt"></i>
                            <div>Attendance</div>
                        </a>
                        <a href="edit_profile.php" class="quick-link">
                            <i class="fas fa-user-cog"></i>
                            <div>Update Profile</div>
                        </a>
                    </div>
                </div>
                <div class="col-md-4 text-center">
                    <div class="grade-circle">
                        <div class="grade-value"><?php echo number_format($stats['overall_avg'] ?? 0, 1); ?></div>
                    </div>
                    <h5 class="text-white">Overall Average</h5>
                    <p class="text-white opacity-75 mb-0"><?php echo $stats['total_years'] ?? 0; ?> Academic Years</p>
                </div>
            </div>
        </div>

        <!-- Academic Year Selector -->
        <div class="academic-year-selector">
            <h6 class="mb-3">Select Academic Year:</h6>
            <div class="btn-group" role="group">
                <?php foreach($academic_years as $year): ?>
                    <a href="?year=<?php echo urlencode($year); ?>" 
                       class="btn <?php echo $selected_year == $year ? 'btn-primary' : 'btn-outline-primary'; ?>">
                        <?php echo htmlspecialchars($year); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-6 col-lg-3 mb-4">
                <div class="stat-card">
                    <div class="stat-icon stat-icon-1">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <div class="stat-value"><?php echo number_format($stats['overall_avg'] ?? 0, 2); ?></div>
                    <div class="stat-label">OVERALL AVERAGE</div>
                    <small class="text-muted">Based on <?php echo $stats['total_semesters'] ?? 0; ?> semesters</small>
                </div>
            </div>
            <div class="col-md-6 col-lg-3 mb-4">
                <div class="stat-card">
                    <div class="stat-icon stat-icon-2">
                        <i class="fas fa-trophy"></i>
                    </div>
                    <?php if ($current_rank && $current_rank['rank_position']): ?>
                        <div class="stat-value">#<?php echo $current_rank['rank_position']; ?></div>
                        <div class="stat-label">CLASS RANK</div>
                        <small class="text-muted">Out of <?php echo $current_rank['total_students']; ?> students</small>
                    <?php else: ?>
                        <div class="stat-value">N/A</div>
                        <div class="stat-label">CLASS RANK</div>
                        <small class="text-muted">No ranking data</small>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-md-6 col-lg-3 mb-4">
                <div class="stat-card">
                    <div class="stat-icon stat-icon-3">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div class="stat-value"><?php echo $attendance['attendance_rate'] ?? 0; ?>%</div>
                    <div class="stat-label">ATTENDANCE RATE</div>
                    <small class="text-muted"><?php echo $attendance['present_days'] ?? 0; ?> of <?php echo $attendance['total_days'] ?? 0; ?> days</small>
                </div>
            </div>
            <div class="col-md-6 col-lg-3 mb-4">
                <div class="stat-card">
                    <div class="stat-icon stat-icon-4">
                        <i class="fas fa-graduation-cap"></i>
                    </div>
                    <?php if ($student_data && $student_data['grade']): ?>
                        <div class="stat-value"><?php echo $student_data['grade']; ?></div>
                        <div class="stat-label">CURRENT GRADE</div>
                        <small class="text-muted">Class: <?php echo htmlspecialchars($student_data['class_name'] ?? 'Not Assigned'); ?></small>
                    <?php else: ?>
                        <div class="stat-value">N/A</div>
                        <div class="stat-label">CURRENT GRADE</div>
                        <small class="text-muted">No class assigned</small>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Profile and Charts Row -->
        <div class="row mb-4">
            <!-- Student Profile Card -->
            <div class="col-lg-4 mb-4">
                <div class="profile-info-card">
                    <h4 class="mb-4"><i class="fas fa-user-circle me-2"></i> Student Profile</h4>
                    <div class="profile-header mb-4">
                        <div class="position-relative me-3" style="cursor: pointer;" onclick="location.href='edit_profile.php'">
                            <?php if ($show_image && $profile_pic_path): ?>
                                <!-- Image avatar -->
                                <img src="<?php echo htmlspecialchars($profile_pic_path); ?>" 
                                     alt="Profile Picture"
                                     class="rounded-circle border border-3 border-primary"
                                     style="width: 100px; height: 100px; object-fit: cover;"
                                     onerror="this.onerror=null; this.src='data:image/svg+xml;charset=UTF-8,%3Csvg%20width%3D%22100%22%20height%3D%22100%22%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%3E%3Ccircle%20cx%3D%2250%22%20cy%3D%2250%22%20r%3D%2250%22%20fill%3D%22%234361ee%22%2F%3E%3Ctext%20x%3D%2250%22%20y%3D%2255%22%20font-size%3D%2235%22%20text-anchor%3D%22middle%22%20fill%3D%22white%22%3E<?php echo htmlspecialchars($initials); ?>%3C%2Ftext%3E%3C%2Fsvg%3E'">
                                <!-- Camera overlay -->
                                <div class="position-absolute top-50 start-50 translate-middle bg-dark bg-opacity-50 rounded-circle p-3 opacity-0" 
                                     style="width: 100px; height: 100px; transition: opacity 0.3s;">
                                    <i class="fas fa-camera text-white position-absolute top-50 start-50 translate-middle fs-4"></i>
                                </div>
                            <?php else: ?>
                                <!-- Initials avatar with Bootstrap -->
                                <div class="rounded-circle border border-3 border-primary d-flex align-items-center justify-content-center bg-primary text-white"
                                     style="width: 100px; height: 100px; font-size: 2.5rem; font-weight: bold;">
                                    <?php echo htmlspecialchars($initials); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div>
                            <h5 class="mb-1"><?php echo htmlspecialchars($student_name); ?></h5>
                            <p class="text-muted mb-2"><?php echo htmlspecialchars($student_code); ?></p>
                            <a href="edit_profile.php" class="btn btn-primary btn-sm">
                                <i class="fas fa-edit me-1"></i> Edit Profile
                            </a>
                        </div>
                    </div>
                    
                    <div class="profile-info-item">
                        <div class="info-label">Email</div>
                        <div class="info-value"><?php echo htmlspecialchars($student_data['email'] ?? 'Not Available'); ?></div>
                    </div>
                    
                    <div class="profile-info-item">
                        <div class="info-label">Phone</div>
                        <div class="info-value"><?php echo htmlspecialchars($student_data['phone'] ?? 'Not Available'); ?></div>
                    </div>
                    
                    <div class="profile-info-item">
                        <div class="info-label">Gender</div>
                        <div class="info-value"><?php echo htmlspecialchars($student_data['gender'] ?? 'Not Available'); ?></div>
                    </div>
                    
                    <div class="profile-info-item">
                        <div class="info-label">Date of Birth</div>
                        <div class="info-value"><?php echo $student_data['date_of_birth'] ? date('M d, Y', strtotime($student_data['date_of_birth'])) : 'Not Available'; ?></div>
                    </div>
                    
                    <div class="profile-info-item">
                        <div class="info-label">Admission Date</div>
                        <div class="info-value"><?php echo $student_data['admission_date'] ? date('M d, Y', strtotime($student_data['admission_date'])) : 'Not Available'; ?></div>
                    </div>
                    
                    <div class="profile-info-item">
                        <div class="info-label">Address</div>
                        <div class="info-value"><?php echo htmlspecialchars($student_data['address'] ?? 'Not Available'); ?></div>
                    </div>
                </div>
            </div>
            
            <!-- Yearly Performance Chart -->
            <div class="col-lg-8 mb-4">
                <div class="chart-container">
                    <h4 class="mb-4"><i class="fas fa-chart-line me-2"></i> Yearly Performance Trend</h4>
                    <canvas id="yearlyChart" height="250"></canvas>
                </div>
            </div>
        </div>

        <!-- Bottom Row -->
        <div class="row">
            <!-- Recent Marks Updates -->
            <div class="col-lg-6 mb-4">
                <div class="recent-marks-card">
                    <h4 class="mb-4"><i class="fas fa-clipboard-list me-2"></i> Recent Marks Updates</h4>
                    <?php if (!empty($recent_marks)): ?>
                        <?php foreach($recent_marks as $mark): ?>
                            <div class="marks-item">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div class="marks-subject"><?php echo htmlspecialchars($mark['subject_name']); ?></div>
                                    <small class="text-muted">
                                        <?php echo date('M d, Y', strtotime($mark['entered_date'])); ?>
                                    </small>
                                </div>
                                <div class="marks-scores">
                                    <div>
                                        <span class="score-label">Assignment:</span>
                                        <span class="fw-bold"><?php echo $mark['assignment'] ?? 'N/A'; ?></span>
                                    </div>
                                    <div>
                                        <span class="score-label">Midterm:</span>
                                        <span class="fw-bold"><?php echo $mark['midterm'] ?? 'N/A'; ?></span>
                                    </div>
                                    <div>
                                        <span class="score-label">Final:</span>
                                        <span class="fw-bold"><?php echo $mark['final'] ?? 'N/A'; ?></span>
                                    </div>
                                </div>
                                <?php if ($mark['teacher_name']): ?>
                                    <small class="text-muted mt-2 d-block">
                                        <i class="fas fa-chalkboard-teacher me-1"></i>
                                        Entered by: <?php echo htmlspecialchars($mark['teacher_name']); ?>
                                    </small>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <div class="text-center mt-3">
                            <a href="view_marks.php" class="btn btn-outline-primary btn-sm">
                                <i class="fas fa-eye me-1"></i> View All Marks
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="fas fa-clipboard-list fa-3x text-muted mb-3"></i>
                            <p class="text-muted">No recent marks updates</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Attendance Trend -->
            <div class="col-lg-6 mb-4">
                <div class="attendance-trend-card">
                    <h4 class="mb-4"><i class="fas fa-calendar-alt me-2"></i> Recent Attendance (Last 7 Days)</h4>
                    <?php if (!empty($attendance_trend)): ?>
                        <?php foreach($attendance_trend as $attendance_day): ?>
                            <div class="attendance-item">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <span class="attendance-status 
                                            attendance-<?php echo strtolower($attendance_day['status']); ?>"></span>
                                        <span class="fw-bold"><?php echo htmlspecialchars($attendance_day['status']); ?></span>
                                    </div>
                                    <div>
                                        <span class="text-muted">
                                            <?php echo date('D, M d, Y', strtotime($attendance_day['attendance_date'])); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <div class="text-center mt-3">
                            <a href="view_attendance.php" class="btn btn-outline-primary btn-sm">
                                <i class="fas fa-calendar me-1"></i> View Full Attendance
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="fas fa-calendar-alt fa-3x text-muted mb-3"></i>
                            <p class="text-muted">No recent attendance records</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Mobile menu toggle
        document.getElementById('menuToggle').addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('active');
        });

        // Yearly Performance Chart
        document.addEventListener('DOMContentLoaded', function() {
            const yearlyCtx = document.getElementById('yearlyChart').getContext('2d');
            
            <?php
            $chart_labels = [];
            $chart_data = [];
            foreach($performance_data as $data) {
                $chart_labels[] = $data['academic_year'];
                $chart_data[] = $data['yearly_avg'];
            }
            ?>
            
            const yearlyChart = new Chart(yearlyCtx, {
                type: 'line',
                data: {
                    labels: <?php echo json_encode($chart_labels); ?>,
                    datasets: [{
                        label: 'Yearly Average',
                        data: <?php echo json_encode($chart_data); ?>,
                        borderColor: '#4361ee',
                        backgroundColor: 'rgba(67, 97, 238, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.3,
                        pointRadius: 6,
                        pointBackgroundColor: '#4361ee',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: 300,
                            ticks: {
                                callback: function(value) {
                                    return value;
                                }
                            },
                            grid: {
                                color: 'rgba(0,0,0,0.05)'
                            },
                            title: {
                                display: true,
                                text: 'Average Score'
                            }
                        },
                        x: {
                            grid: {
                                color: 'rgba(0,0,0,0.05)'
                            },
                            title: {
                                display: true,
                                text: 'Academic Year'
                            }
                        }
                    }
                }
            });

            // Add animations to stat cards
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    card.style.transition = 'all 0.5s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 200);
            });
            
            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', function(event) {
                const sidebar = document.getElementById('sidebar');
                const menuToggle = document.getElementById('menuToggle');
                
                if (window.innerWidth <= 992 && 
                    !sidebar.contains(event.target) && 
                    !menuToggle.contains(event.target) && 
                    sidebar.classList.contains('active')) {
                    sidebar.classList.remove('active');
                }
            });
            
            // Add hover effect for profile pictures with overlay
            document.querySelectorAll('.position-relative[onclick*="edit_profile"]').forEach(container => {
                const overlay = container.querySelector('.bg-dark');
                if (overlay) {
                    container.addEventListener('mouseenter', function() {
                        overlay.classList.remove('opacity-0');
                    });
                    container.addEventListener('mouseleave', function() {
                        overlay.classList.add('opacity-0');
                    });
                }
            });
            
            // Handle image errors - fallback to SVG initials
            document.querySelectorAll('img').forEach(img => {
                img.addEventListener('error', function() {
                    if (this.src.includes('uploads/') || this.src.includes('profile_pictures/')) {
                        const initials = '<?php echo htmlspecialchars($initials); ?>';
                        const size = this.style.width || '60px';
                        const isLarge = size.includes('100');
                        const fontSize = isLarge ? '35' : '20';
                        const circleSize = isLarge ? '100' : '60';
                        
                        this.src = `data:image/svg+xml;charset=UTF-8,<svg width="${circleSize}" height="${circleSize}" xmlns="http://www.w3.org/2000/svg"><circle cx="${circleSize/2}" cy="${circleSize/2}" r="${circleSize/2}" fill="#4361ee"/><text x="${circleSize/2}" y="${parseInt(circleSize/2) + 5}" font-size="${fontSize}" text-anchor="middle" fill="white">${initials}</text></svg>`;
                        this.style.objectFit = 'cover';
                    }
                });
            });
        });
    </script>
</body>
</html>
<?php 
// Close statements
$to_close = [
    'student_details_stmt', 'stats_stmt', 'current_rank_stmt', 
    'attendance_stmt', 'performance_stmt', 'subject_stmt',
    'recent_marks_stmt', 'attendance_trend_stmt'
];

foreach ($to_close as $stmt_name) {
    if (isset($$stmt_name)) {
        $$stmt_name->close();
    }
}

if (isset($conn)) {
    $conn->close();
}
?>