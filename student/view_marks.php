<?php
// student/view_marks.php - UNIVERSITY TRANSCRIPT STYLE UI WITH ACCORDIONS
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session
session_start();

// Include authentication
require_once '../auth/auth_check.php';
require_once '../config/db.php';

// Check if user is logged in and is a student
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

$student_id = $_SESSION['user_id'];
$student_name = $_SESSION['full_name'] ?? 'Student';
$student_code = $_SESSION['student_code'] ?? '';
$gender = $_SESSION['gender'] ?? 'Male';
$profile_picture = $_SESSION['profile_picture'] ?? 'default.png';

// Get current class information
$current_class_sql = "SELECT c.grade, c.stream, cs.academic_year, c.class_name
                     FROM class_students cs 
                     JOIN classes c ON cs.class_id = c.class_id 
                     WHERE cs.student_id = ? AND cs.enrollment_status = 'Active' 
                     ORDER BY cs.academic_year DESC LIMIT 1";
$current_class_stmt = $conn->prepare($current_class_sql);
$current_class_stmt->bind_param("i", $student_id);
$current_class_stmt->execute();
$current_class_result = $current_class_stmt->get_result();
$current_class = $current_class_result->fetch_assoc();

$current_grade = $current_class['grade'] ?? 0;
$current_stream = $current_class['stream'] ?? 'None';
$current_year = $current_class['academic_year'] ?? '2025-2026';
$current_class_name = $current_class['class_name'] ?? '';

// Get selected academic year from URL or default to all
$selected_year = isset($_GET['year']) ? $_GET['year'] : 'all';

// Get ALL academic years for this student
$all_years_sql = "SELECT DISTINCT cs.academic_year 
                  FROM class_students cs 
                  WHERE cs.student_id = ? 
                  ORDER BY cs.academic_year DESC";
$all_years_stmt = $conn->prepare($all_years_sql);
$all_years_stmt->bind_param("i", $student_id);
$all_years_stmt->execute();
$all_years_result = $all_years_stmt->get_result();

// Store all academic years
$all_academic_years = [];
while ($year_row = $all_years_result->fetch_assoc()) {
    $all_academic_years[] = $year_row['academic_year'];
}

// Get marks for ALL academic years with semester breakdown
if ($selected_year === 'all') {
    $marks_sql = "SELECT sm.*, s.subject_name, c.class_name, cs.academic_year, c.grade,
                  COALESCE(sm.assignment, 0) as assignment,
                  COALESCE(sm.midterm, 0) as midterm,
                  COALESCE(sm.final, 0) as final,
                  (COALESCE(sm.assignment, 0) + COALESCE(sm.midterm, 0) + COALESCE(sm.final, 0)) as total_score,
                  ROUND((COALESCE(sm.assignment, 0) + COALESCE(sm.midterm, 0) + COALESCE(sm.final, 0)) / 3, 2) as average_score
                  FROM student_marks sm
                  JOIN subjects s ON sm.subject_id = s.subject_id
                  JOIN classes c ON sm.class_id = c.class_id
                  JOIN class_students cs ON sm.student_id = cs.student_id AND sm.class_id = cs.class_id
                  WHERE sm.student_id = ?
                  ORDER BY sm.academic_year DESC, 
                           FIELD(sm.semester, 'Semester 1', 'Semester 2'),
                           s.subject_name";
    $marks_stmt = $conn->prepare($marks_sql);
    $marks_stmt->bind_param("i", $student_id);
} else {
    $marks_sql = "SELECT sm.*, s.subject_name, c.class_name, cs.academic_year, c.grade,
                  COALESCE(sm.assignment, 0) as assignment,
                  COALESCE(sm.midterm, 0) as midterm,
                  COALESCE(sm.final, 0) as final,
                  (COALESCE(sm.assignment, 0) + COALESCE(sm.midterm, 0) + COALESCE(sm.final, 0)) as total_score,
                  ROUND((COALESCE(sm.assignment, 0) + COALESCE(sm.midterm, 0) + COALESCE(sm.final, 0)) / 3, 2) as average_score
                  FROM student_marks sm
                  JOIN subjects s ON sm.subject_id = s.subject_id
                  JOIN classes c ON sm.class_id = c.class_id
                  JOIN class_students cs ON sm.student_id = cs.student_id AND sm.class_id = cs.class_id
                  WHERE sm.student_id = ? AND sm.academic_year = ?
                  ORDER BY FIELD(sm.semester, 'Semester 1', 'Semester 2'),
                           s.subject_name";
    $marks_stmt = $conn->prepare($marks_sql);
    $marks_stmt->bind_param("is", $student_id, $selected_year);
}
$marks_stmt->execute();
$marks_result = $marks_stmt->get_result();

// Get semester-wise averages with proper ranking within class
$semester_avg_sql = "WITH student_semester_avg AS (
    SELECT 
        sm.academic_year COLLATE utf8mb4_unicode_ci as academic_year,
        sm.semester,
        sm.class_id,
        sm.student_id,
        ROUND(AVG(COALESCE(sm.assignment, 0) + COALESCE(sm.midterm, 0) + COALESCE(sm.final, 0)), 2) as semester_avg
    FROM student_marks sm
    WHERE sm.academic_year COLLATE utf8mb4_unicode_ci IN (
        SELECT DISTINCT academic_year COLLATE utf8mb4_unicode_ci 
        FROM class_students 
        WHERE student_id = ?
    )
    GROUP BY sm.academic_year, sm.semester, sm.class_id, sm.student_id
    HAVING COUNT(sm.subject_id) >= 3
),
class_rankings AS (
    SELECT 
        ssa.academic_year,
        ssa.semester,
        ssa.class_id,
        ssa.student_id,
        ssa.semester_avg,
        ROW_NUMBER() OVER (
            PARTITION BY ssa.academic_year, ssa.semester, ssa.class_id 
            ORDER BY ssa.semester_avg DESC
        ) as class_rank,
        COUNT(*) OVER (
            PARTITION BY ssa.academic_year, ssa.semester, ssa.class_id
        ) as total_students_in_class
    FROM student_semester_avg ssa
)
SELECT cr.*, c.class_name, c.grade
FROM class_rankings cr
JOIN classes c ON cr.class_id = c.class_id
WHERE cr.student_id = ?
ORDER BY cr.academic_year DESC, cr.semester";

$semester_avg_stmt = $conn->prepare($semester_avg_sql);
$semester_avg_stmt->bind_param("ii", $student_id, $student_id);
$semester_avg_stmt->execute();
$semester_avg_result = $semester_avg_stmt->get_result();

// Store semester rankings
$semester_rankings = [];
while ($rank = $semester_avg_result->fetch_assoc()) {
    $key = $rank['academic_year'] . '_' . $rank['semester'];
    $semester_rankings[$key] = $rank;
}

// Get overall statistics for ALL years
$overall_stats_sql = "WITH subject_scores AS (
    SELECT 
        (COALESCE(sm.assignment, 0) + COALESCE(sm.midterm, 0) + COALESCE(sm.final, 0)) as total_score,
        sm.academic_year,
        sm.subject_id,
        sm.semester
    FROM student_marks sm
    WHERE sm.student_id = ?
),
semester_scores AS (
    SELECT 
        academic_year,
        semester,
        ROUND(AVG(total_score), 2) as semester_avg
    FROM subject_scores
    GROUP BY academic_year, semester
)
SELECT 
    COUNT(DISTINCT academic_year) as total_years,
    COUNT(DISTINCT subject_id) as total_subjects,
    ROUND(AVG(total_score), 2) as overall_avg,
    ROUND(MAX(total_score), 2) as best_score,
    ROUND(MIN(total_score), 2) as worst_score,
    COUNT(DISTINCT semester) as total_semesters,
    (SELECT ROUND(AVG(semester_avg), 2) FROM semester_scores) as avg_semester_score
FROM subject_scores";
$overall_stats_stmt = $conn->prepare($overall_stats_sql);
$overall_stats_stmt->bind_param("i", $student_id);
$overall_stats_stmt->execute();
$overall_stats_result = $overall_stats_stmt->get_result();
$overall_stats = $overall_stats_result->fetch_assoc();

// Get current date for transcript
$current_date = date('n/j/Y g:i:s A');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($student_name); ?> - Academic Transcript</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    
    <!-- html2pdf for PDF generation -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    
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
            --border-color: #dee2e6;
        }
        
        body {
            font-family: 'Roboto', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            color: var(--dark-text);
            padding-top: 70px;
        }
        
        /* Navigation Bar - Previous Style */
        .navbar-brand {
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
            font-size: 1.8rem;
            color: var(--primary-color) !important;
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
        
        .student-profile-section {
            display: flex;
            align-items: center;
            gap: 25px;
            padding-bottom: 20px;
            border-bottom: 1px solid var(--border-color);
            margin-bottom: 20px;
        }
        
        .profile-image {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid var(--primary-color);
            box-shadow: 0 4px 15px rgba(67, 97, 238, 0.3);
        }
        
        .student-name {
            font-family: 'Poppins', sans-serif;
            font-size: 28px;
            font-weight: 600;
            color: var(--dark-text);
            margin-bottom: 5px;
        }
        
        .student-code {
            font-size: 16px;
            color: var(--primary-color);
            font-weight: 500;
            margin-bottom: 15px;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .info-item {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .info-icon {
            color: var(--primary-color);
            font-size: 16px;
            width: 20px;
        }
        
        .info-label {
            font-weight: 500;
            color: #666;
            min-width: 120px;
        }
        
        .info-value {
            font-weight: 600;
            color: var(--dark-text);
        }
        
        .accordion-button {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color)) !important;
            color: white !important;
            font-weight: 600;
            border: none !important;
            padding: 15px 20px !important;
            font-size: 16px;
        }
        
        .accordion-button:not(.collapsed) {
            box-shadow: none !important;
            background: linear-gradient(135deg, var(--secondary-color), var(--primary-color)) !important;
        }
        
        .accordion-button::after {
            filter: brightness(0) invert(1);
        }
        
        .accordion-item {
            border: none !important;
            margin-bottom: 15px;
            border-radius: 10px !important;
            overflow: hidden;
            box-shadow: 0 3px 10px rgba(0,0,0,0.08);
        }
        
        .accordion-body {
            padding: 0 !important;
        }
        
        .transcript-container {
            background: white;
            padding: 30px;
            margin-bottom: 20px;
            position: relative;
        }
        
        .printable-header {
            text-align: center;
            padding-bottom: 20px;
            border-bottom: 2px solid var(--primary-color);
            margin-bottom: 25px;
        }
        
        .school-name-print {
            font-family: 'Poppins', sans-serif;
            font-size: 28px;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 5px;
        }
        
        .office-name-print {
            font-size: 16px;
            font-weight: 500;
            color: var(--secondary-color);
            margin-bottom: 10px;
        }
        
        .program-name-print {
            font-size: 18px;
            font-weight: 600;
            color: var(--dark-text);
            margin-bottom: 15px;
        }
        
        .marks-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        
        .marks-table th {
            background: #f8f9fa;
            padding: 12px 15px;
            text-align: left;
            font-weight: 600;
            border-bottom: 2px solid var(--border-color);
            color: #495057;
            font-family: 'Poppins', sans-serif;
            font-size: 14px;
        }
        
        .marks-table td {
            padding: 12px 15px;
            border-bottom: 1px solid var(--border-color);
            vertical-align: middle;
            font-size: 14px;
        }
        
        .marks-table tr:hover {
            background-color: rgba(67, 97, 238, 0.05);
        }
        
        .subject-cell {
            font-weight: 500;
        }
        
        .score-cell {
            text-align: center;
            font-weight: 500;
        }
        
        .average-cell {
            text-align: center;
            font-weight: 500;
        }
        
        .marks-breakdown {
            display: flex;
            gap: 15px;
            justify-content: center;
            margin-top: 5px;
        }
        
        .mark-item {
            padding: 3px 8px;
            background: #f8f9fa;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .assignment-mark {
            border-left: 3px solid #4cc9f0;
        }
        
        .midterm-mark {
            border-left: 3px solid #f72585;
        }
        
        .final-mark {
            border-left: 3px solid #4361ee;
        }
        
        .status-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            min-width: 100px;
        }
        
        .status-completed {
            background: linear-gradient(135deg, #4cc9f0, #4361ee);
            color: white;
        }
        
        .status-inprogress {
            background: linear-gradient(135deg, #f72585, #ff6b6b);
            color: white;
        }
        
        .letter-grade-a { color: #00b09b; font-weight: bold; }
        .letter-grade-b { color: #28a745; font-weight: bold; }
        .letter-grade-c { color: #ffc107; font-weight: bold; }
        .letter-grade-d { color: #fd7e14; font-weight: bold; }
        .letter-grade-f { color: #dc3545; font-weight: bold; }
        
        .semester-footer {
            background: rgba(67, 97, 238, 0.1);
            padding: 15px;
            border-top: 1px solid var(--border-color);
            font-weight: 600;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .print-section-btn {
            position: absolute;
            top: 20px;
            right: 20px;
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 5px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
        }
        
        .print-section-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
        }
        
        .year-filter-section {
            background: var(--light-bg);
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .summary-section {
            padding: 25px;
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border-radius: 10px;
            margin-top: 20px;
        }
        
        .summary-title {
            font-family: 'Poppins', sans-serif;
            font-size: 20px;
            font-weight: 600;
            color: var(--dark-text);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }
        
        .summary-item {
            background: white;
            padding: 20px;
            border-radius: 10px;
            text-align: center;
            box-shadow: 0 3px 10px rgba(0,0,0,0.08);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border: 1px solid var(--border-color);
        }
        
        .summary-item:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.12);
        }
        
        .summary-icon {
            font-size: 24px;
            color: var(--primary-color);
            margin-bottom: 10px;
        }
        
        .summary-value {
            font-size: 28px;
            font-weight: 700;
            color: var(--primary-color);
            margin: 10px 0;
        }
        
        .summary-label {
            font-size: 14px;
            color: #666;
            font-weight: 500;
        }
        
        .footer-note {
            padding: 20px;
            background: white;
            border-radius: 10px;
            font-size: 12px;
            color: #666;
            line-height: 1.6;
            margin-top: 20px;
        }
        
        @media print {
            .no-print, .navbar, .print-section-btn, .accordion-button, .year-filter-section {
                display: none !important;
            }
            
            body {
                background: white !important;
                padding: 0 !important;
            }
            
            .transcript-container {
                box-shadow: none !important;
                margin: 0 !important;
                padding: 20px !important;
                page-break-inside: avoid;
            }
            
            .accordion-item {
                border: 1px solid #ddd !important;
                margin-bottom: 20px;
            }
            
            .accordion-collapse {
                display: block !important;
                height: auto !important;
            }
        }
        
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 9999;
            display: none;
            justify-content: center;
            align-items: center;
        }
        
        .loading-content {
            background: white;
            padding: 30px;
            border-radius: 10px;
            text-align: center;
            box-shadow: 0 5px 20px rgba(0,0,0,0.3);
        }
        
        /* Add responsive design */
        @media (max-width: 768px) {
            .student-profile-section {
                flex-direction: column;
                text-align: center;
                gap: 15px;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
                gap: 10px;
            }
            
            .info-item {
                justify-content: center;
            }
            
            .summary-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 15px;
            }
            
            .marks-table {
                display: block;
                overflow-x: auto;
            }
            
            .profile-image {
                width: 100px;
                height: 100px;
            }
            
            .student-name {
                font-size: 24px;
            }
            
            .marks-breakdown {
                flex-direction: column;
                gap: 5px;
            }
        }
        
        @media (max-width: 576px) {
            .summary-grid {
                grid-template-columns: 1fr;
            }
            
            .summary-item {
                padding: 15px;
            }
            
            .summary-value {
                font-size: 24px;
            }
            
            .marks-table th, .marks-table td {
                padding: 8px 10px;
                font-size: 13px;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation Bar - Previous Style -->
    <nav class="navbar navbar-expand-lg navbar-dark fixed-top" style="background: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%);">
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
                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php">
                            <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="view_marks.php">
                            <i class="fas fa-chart-bar me-1"></i> Academic History
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="view_attendance.php">
                            <i class="fas fa-calendar-check me-1"></i> Attendance
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="edit_profile.php">
                            <i class="fas fa-user-edit me-1"></i> Profile
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-warning" href="../auth/logout.php">
                            <i class="fas fa-sign-out-alt me-1"></i> Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-content">
            <div class="spinner-border text-primary mb-3" style="width: 3rem; height: 3rem;" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <h4 id="loadingMessage">Generating PDF...</h4>
            <p class="text-muted mt-2">Please wait</p>
        </div>
    </div>

    <!-- Main Content -->
    <div class="container-fluid main-content">
        <!-- Student Profile Card -->
        <div class="dashboard-card">
            <div class="student-profile-section">
                <div>
                    <?php
                    // Try multiple profile picture locations
                    function findProfilePicture($profile_picture) {
                        $locations = [
                            '../uploads/students/profile_pictures/' . $profile_picture,
                            'uploads/students/profile_pictures/' . $profile_picture,
                            '../../uploads/students/profile_pictures/' . $profile_picture,
                            '../uploads/students/' . $profile_picture,
                            'uploads/students/' . $profile_picture,
                            '../../uploads/students/' . $profile_picture,
                            'assets/uploads/students/profile_pictures/' . $profile_picture,
                            '../assets/uploads/students/profile_pictures/' . $profile_picture
                        ];
                        
                        foreach ($locations as $location) {
                            if (file_exists($location) && $profile_picture !== 'default.png') {
                                return $location;
                            }
                        }
                        return false;
                    }
                    
                    $profile_path = findProfilePicture($profile_picture);
                    if (!$profile_path || $profile_picture === 'default.png') {
                        $gender_color = $gender == 'Female' ? 'f8bbd0' : 'bbdefb';
                        $profile_img = "https://ui-avatars.com/api/?name=" . urlencode($student_name) . "&background={$gender_color}&color=333&size=400&bold=true";
                    } else {
                        $profile_img = $profile_path;
                    }
                    ?>
                    <img src="<?php echo $profile_img; ?>" 
                         class="profile-image" 
                         alt="<?php echo htmlspecialchars($student_name); ?>"
                         onerror="this.src='https://ui-avatars.com/api/?name=<?php echo urlencode($student_name); ?>&background=bbdefb&color=333&size=400&bold=true'">
                </div>
                
                <div style="flex: 1;">
                    <h2 class="student-name"><?php echo htmlspecialchars($student_name); ?></h2>
                    <div class="student-code">
                        <i class="fas fa-id-card me-2"></i><?php echo htmlspecialchars($student_code); ?>
                    </div>
                    
                    <div class="info-grid">
                        <div class="info-item">
                            <div class="info-icon">
                                <i class="fas fa-graduation-cap"></i>
                            </div>
                            <div class="info-label">Current Grade:</div>
                            <div class="info-value">Grade <?php echo $current_grade; ?></div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-icon">
                                <i class="fas fa-users-class"></i>
                            </div>
                            <div class="info-label">Current Class:</div>
                            <div class="info-value"><?php echo htmlspecialchars($current_class_name); ?></div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-icon">
                                <i class="fas fa-stream"></i>
                            </div>
                            <div class="info-label">Stream:</div>
                            <div class="info-value"><?php echo $current_stream === 'None' ? 'General' : $current_stream; ?></div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Year Filter Section -->
            <div class="year-filter-section no-print">
                <div class="d-flex align-items-center gap-3 mb-2">
                    <span class="fw-bold">Filter by Academic Year:</span>
                    <div class="btn-group flex-wrap">
                        <a href="?year=all" 
                           class="btn <?php echo $selected_year === 'all' ? 'btn-primary' : 'btn-outline-primary'; ?>">
                            <i class="fas fa-layer-group me-2"></i>All Years
                        </a>
                        <?php foreach ($all_academic_years as $year): ?>
                            <a href="?year=<?php echo $year; ?>" 
                               class="btn <?php echo $selected_year === $year ? 'btn-primary' : 'btn-outline-primary'; ?>">
                                <?php echo $year; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <small class="text-muted">
                    <i class="fas fa-info-circle me-1"></i>
                    Click on each semester accordion to view detailed marks. Each semester can be printed individually.
                </small>
            </div>
        </div>

        <?php if ($marks_result->num_rows > 0): ?>
            <?php 
            // Organize marks by year and semester
            $marks_by_year_semester = [];
            
            while ($mark = $marks_result->fetch_assoc()) {
                $year = $mark['academic_year'];
                $semester = $mark['semester'];
                $key = $year . '_' . $semester;
                
                if (!isset($marks_by_year_semester[$key])) {
                    $marks_by_year_semester[$key] = [
                        'year' => $year,
                        'semester' => $semester,
                        'grade' => $mark['grade'],
                        'class_name' => $mark['class_name'],
                        'subjects' => [],
                        'total_sum' => 0,
                        'subject_count' => 0
                    ];
                }
                $marks_by_year_semester[$key]['subjects'][] = $mark;
                $marks_by_year_semester[$key]['total_sum'] += $mark['total_score'];
                $marks_by_year_semester[$key]['subject_count']++;
            }
            
            // Function to determine status
            function getStatus($assignment, $midterm, $final) {
                if ($assignment !== null && $midterm !== null && $final !== null) {
                    return ['status' => 'Completed', 'class' => 'status-completed'];
                } else {
                    return ['status' => 'In Progress', 'class' => 'status-inprogress'];
                }
            }
            
            // Group by academic year
            $years_data = [];
            foreach ($marks_by_year_semester as $key => $semester_data) {
                $year = $semester_data['year'];
                if (!isset($years_data[$year])) {
                    $years_data[$year] = [];
                }
                $years_data[$year][] = $semester_data;
            }
            
            // Create accordion for each academic year
            $accordion_index = 0;
            foreach ($years_data as $year => $semesters): 
                $first_semester = $semesters[0];
                $grade = $first_semester['grade'];
                $class_name = $first_semester['class_name'];
                $accordion_id = "yearAccordion{$accordion_index}";
            ?>
                
                <div class="accordion" id="accordion<?php echo $accordion_index; ?>">
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" 
                                    data-bs-target="#<?php echo $accordion_id; ?>" aria-expanded="false" 
                                    aria-controls="<?php echo $accordion_id; ?>">
                                <i class="fas fa-calendar-alt me-2"></i>
                                Academic Year: <?php echo $year; ?>
                                <span class="ms-3">
                                    Grade <?php echo $grade; ?> - <?php echo htmlspecialchars($class_name); ?>
                                </span>
                                <span class="badge bg-light text-dark ms-2">
                                    <?php echo count($semesters); ?> <?php echo count($semesters) == 1 ? 'Semester' : 'Semesters'; ?>
                                </span>
                            </button>
                        </h2>
                        <div id="<?php echo $accordion_id; ?>" class="accordion-collapse collapse" 
                             data-bs-parent="#accordion<?php echo $accordion_index; ?>">
                            <div class="accordion-body p-0">
                                
                                <?php foreach ($semesters as $semester_index => $semester_data): 
                                    $semester = $semester_data['semester'];
                                    $semester_average = $semester_data['subject_count'] > 0 ? 
                                        $semester_data['total_sum'] / $semester_data['subject_count'] : 0;
                                    
                                    // Get ranking for this semester
                                    $ranking_key = $year . '_' . $semester;
                                    $semester_ranking = $semester_rankings[$ranking_key] ?? null;
                                    
                                    $accordion_semester_id = "semesterAccordion{$accordion_index}_{$semester_index}";
                                ?>
                                
                                <div class="accordion" id="innerAccordion<?php echo $accordion_index; ?>">
                                    <div class="accordion-item" style="margin: 15px; border-radius: 8px;">
                                        <h2 class="accordion-header">
                                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" 
                                                    data-bs-target="#<?php echo $accordion_semester_id; ?>" 
                                                    aria-expanded="false" aria-controls="<?php echo $accordion_semester_id; ?>"
                                                    style="background: linear-gradient(135deg, #3a0ca3, #4361ee); padding: 12px 20px;">
                                                <i class="fas fa-calendar me-2"></i>
                                                <?php echo strtoupper($semester); ?>
                                                <?php if ($semester_ranking): ?>
                                                    <span class="ms-3 badge bg-light text-dark">
                                                        Class Rank: #<?php echo $semester_ranking['class_rank']; ?>
                                                    </span>
                                                <?php endif; ?>
                                                <span class="badge bg-info ms-2">
                                                    <?php echo $semester_data['subject_count']; ?> Subjects
                                                </span>
                                            </button>
                                        </h2>
                                        <div id="<?php echo $accordion_semester_id; ?>" class="accordion-collapse collapse" 
                                             data-bs-parent="#innerAccordion<?php echo $accordion_index; ?>">
                                            <div class="accordion-body p-0">
                                                
                                                <!-- Printable Semester Transcript -->
                                                <div class="transcript-container" id="printableSection<?php echo $accordion_index; ?>_<?php echo $semester_index; ?>">
                                                    <button class="print-section-btn no-print" 
                                                            onclick="printSemesterSection(<?php echo $accordion_index; ?>, <?php echo $semester_index; ?>)">
                                                        <i class="fas fa-print"></i> Print This Semester
                                                    </button>
                                                    
                                                    <!-- Printable Header -->
                                                    <div class="printable-header">
                                                        <h1 class="school-name-print">GREENFIELD SCHOOL</h1>
                                                        <div class="office-name-print">OFFICE OF THE REGISTRAR</div>
                                                        <div class="program-name-print">
                                                            ACADEMIC TRANSCRIPT - <?php echo strtoupper($semester); ?>
                                                        </div>
                                                        
                                                        <div class="row mt-4">
                                                            <div class="col-md-6 text-start">
                                                                <p class="mb-1"><strong>Student Name:</strong> <?php echo htmlspecialchars($student_name); ?></p>
                                                                <p class="mb-1"><strong>Student ID:</strong> <?php echo htmlspecialchars($student_code); ?></p>
                                                                <p class="mb-1"><strong>Date Printed:</strong> <?php echo $current_date; ?></p>
                                                            </div>
                                                            <div class="col-md-6 text-end">
                                                                <p class="mb-1"><strong>Academic Year:</strong> <?php echo $year; ?></p>
                                                                <p class="mb-1"><strong>Grade & Class:</strong> Grade <?php echo $grade; ?> - <?php echo htmlspecialchars($class_name); ?></p>
                                                                <?php if ($semester_ranking): ?>
                                                                    <p class="mb-1"><strong>Class Rank:</strong> #<?php echo $semester_ranking['class_rank']; ?> of <?php echo $semester_ranking['total_students_in_class']; ?></p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    
                                                    <!-- Marks Table -->
                                                    <table class="marks-table">
                                                        <thead>
                                                            <tr>
                                                                <th width="40%">COURSE TITLE</th>
                                                                <th width="20%" class="text-center">ASSIGNMENT</th>
                                                                <th width="20%" class="text-center">MIDTERM</th>
                                                                <th width="20%" class="text-center">FINAL</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php foreach ($semester_data['subjects'] as $subject): 
                                                                $assignment = $subject['assignment'] ?? 0;
                                                                $midterm = $subject['midterm'] ?? 0;
                                                                $final = $subject['final'] ?? 0;
                                                                $total_score = $subject['total_score'];
                                                                $average_score = $subject['average_score'];
                                                                $percentage_score = ($total_score / 300) * 100;
                                                                
                                                                $status = getStatus($subject['assignment'], $subject['midterm'], $subject['final']);
                                                            ?>
                                                                <tr>
                                                                    <td class="subject-cell">
                                                                        <strong><?php echo htmlspecialchars($subject['subject_name']); ?></strong>
                                                                        <div class="text-muted small">
                                                                            Total: <?php echo number_format($total_score, 2); ?> | 
                                                                            Avg: <?php echo number_format($average_score, 2); ?> | 
                                                                            <?php echo number_format($percentage_score, 2); ?>%
                                                                        </div>
                                                                    </td>
                                                                    <td class="score-cell">
                                                                        <span class="fw-bold"><?php echo $assignment > 0 ? number_format($assignment, 1) : 'N/A'; ?></span>
                                                                    </td>
                                                                    <td class="score-cell">
                                                                        <span class="fw-bold"><?php echo $midterm > 0 ? number_format($midterm, 1) : 'N/A'; ?></span>
                                                                    </td>
                                                                    <td class="score-cell">
                                                                        <span class="fw-bold"><?php echo $final > 0 ? number_format($final, 1) : 'N/A'; ?></span>
                                                                    </td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        </tbody>
                                                    </table>
                                                    
                                                    <!-- Semester Footer -->
                                                    <div class="semester-footer">
                                                        <div>
                                                            <i class="fas fa-chart-line me-2"></i>
                                                            <?php echo $semester; ?> Average: 
                                                            <strong class="ms-2"><?php echo number_format($semester_average, 2); ?></strong>
                                                        </div>
                                                        <div>
                                                            Total Marks: 
                                                            <strong class="ms-2"><?php echo number_format($semester_data['total_sum'], 2); ?></strong>
                                                        </div>
                                                    </div>
                                                    
                                                    <!-- Footer Note for Print -->
                                                    <div class="footer-note mt-3">
                                                        <p><strong>Note:</strong> This academic transcript was generated electronically from the official Greenfield School Student Management System on <?php echo $current_date; ?>.</p>
                                                        <p>It does not require a physical signature. For verification, please contact the Registrar's Office.</p>
                                                    </div>
                                                </div>
                                                
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <?php endforeach; ?>
                                
                            </div>
                        </div>
                    </div>
                </div>
                
            <?php 
                $accordion_index++;
            endforeach; ?>
            
        <?php else: ?>
            <div class="dashboard-card">
                <div class="text-center py-5">
                    <i class="fas fa-book fa-3x text-muted mb-3"></i>
                    <h5 class="text-muted">No Academic Records Found</h5>
                    <p class="text-muted">
                        No marks recorded for 
                        <?php echo $selected_year === 'all' ? 'any academic year' : 'academic year ' . $selected_year; ?>
                    </p>
                    <?php if ($selected_year !== 'all'): ?>
                        <a href="?year=all" class="btn btn-primary mt-3">
                            <i class="fas fa-layer-group me-2"></i>View All Years
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Overall Summary -->
        <?php if ($overall_stats && $overall_stats['total_years'] > 0): ?>
        <div class="summary-section">
            <h5 class="summary-title">
                <i class="fas fa-chart-bar"></i>OVERALL ACADEMIC SUMMARY
            </h5>
            
            <div class="summary-grid">
                <div class="summary-item">
                    <div class="summary-icon">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div class="summary-value"><?php echo $overall_stats['total_years']; ?></div>
                    <div class="summary-label">ACADEMIC YEARS</div>
                </div>
                
                <div class="summary-item">
                    <div class="summary-icon">
                        <i class="fas fa-book"></i>
                    </div>
                    <div class="summary-value"><?php echo $overall_stats['total_subjects']; ?></div>
                    <div class="summary-label">TOTAL SUBJECTS</div>
                </div>
                
                <div class="summary-item">
                    <div class="summary-icon">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <div class="summary-value"><?php echo number_format($overall_stats['overall_avg'], 2); ?></div>
                    <div class="summary-label">OVERALL AVERAGE</div>
                </div>
                
                <div class="summary-item">
                    <div class="summary-icon">
                        <i class="fas fa-star"></i>
                    </div>
                    <div class="summary-value"><?php echo number_format($overall_stats['best_score'], 2); ?></div>
                    <div class="summary-label">BEST SCORE</div>
                </div>
                
                <div class="summary-item">
                    <div class="summary-icon">
                        <i class="fas fa-layer-group"></i>
                    </div>
                    <div class="summary-value"><?php echo $overall_stats['total_semesters']; ?></div>
                    <div class="summary-label">SEMESTERS</div>
                </div>
                
                <div class="summary-item">
                    <div class="summary-icon">
                        <i class="fas fa-trophy"></i>
                    </div>
                    <div class="summary-value"><?php echo number_format($overall_stats['avg_semester_score'], 2); ?></div>
                    <div class="summary-label">SEMESTER AVG</div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Footer Note -->
        <div class="footer-note">
            <p><strong>Note:</strong> This academic transcript was generated electronically from the official Greenfield School Student Management System on <?php echo $current_date; ?>.</p>
            <p>It does not require a physical signature. For verification, please contact the Registrar's Office or send a request to <a href="mailto:registrar@greenfield.edu.et">registrar@greenfield.edu.et</a>.</p>
            <p class="text-center mt-3 fw-bold" style="color: var(--primary-color);">--- END OF TRANSCRIPT ---</p>
        </div>
    </div>

    <!-- Bootstrap Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Show loading overlay
        function showLoading(message) {
            document.getElementById('loadingMessage').textContent = message || 'Loading...';
            document.getElementById('loadingOverlay').style.display = 'flex';
        }

        // Hide loading overlay
        function hideLoading() {
            document.getElementById('loadingOverlay').style.display = 'none';
        }

        // Print individual semester section
        function printSemesterSection(yearIndex, semesterIndex) {
            showLoading('Preparing semester transcript for printing...');
            
            const element = document.getElementById(`printableSection${yearIndex}_${semesterIndex}`);
            const originalDisplay = element.style.display;
            
            // Show the element
            element.style.display = 'block';
            
            // Clone the element for printing
            const printElement = element.cloneNode(true);
            
            // Remove print buttons from the clone
            const printButtons = printElement.querySelectorAll('.print-section-btn, .no-print');
            printButtons.forEach(btn => btn.remove());
            
            // Create a new window for printing
            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Semester Transcript - Print</title>
                    <style>
                        body {
                            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                            margin: 20px;
                            color: #333;
                        }
                        .transcript-container {
                            background: white;
                            padding: 20px;
                            max-width: 1000px;
                            margin: 0 auto;
                        }
                        .printable-header {
                            text-align: center;
                            padding-bottom: 20px;
                            border-bottom: 2px solid #4361ee;
                            margin-bottom: 20px;
                        }
                        .school-name-print {
                            font-size: 24px;
                            font-weight: bold;
                            color: #4361ee;
                            margin-bottom: 5px;
                        }
                        .marks-table {
                            width: 100%;
                            border-collapse: collapse;
                            margin: 20px 0;
                        }
                        .marks-table th, .marks-table td {
                            padding: 10px;
                            border: 1px solid #ddd;
                            text-align: center;
                        }
                        .marks-table th {
                            background-color: #f8f9fa;
                            font-weight: bold;
                        }
                        .subject-cell {
                            text-align: left;
                        }
                        .semester-footer {
                            background-color: #f8f9fa;
                            padding: 15px;
                            margin-top: 20px;
                            border-top: 1px solid #ddd;
                            font-weight: bold;
                            display: flex;
                            justify-content: space-between;
                        }
                        .footer-note {
                            margin-top: 30px;
                            padding-top: 20px;
                            border-top: 1px solid #ddd;
                            font-size: 11px;
                            color: #666;
                        }
                        @media print {
                            body { margin: 0; padding: 10px; }
                            .transcript-container { box-shadow: none; }
                            @page { margin: 0.5in; }
                        }
                    </style>
                </head>
                <body>
                    ${printElement.innerHTML}
                </body>
                </html>
            `);
            
            printWindow.document.close();
            
            // Wait for content to load
            setTimeout(() => {
                printWindow.focus();
                printWindow.print();
                printWindow.close();
                hideLoading();
                
                // Restore original display
                element.style.display = originalDisplay;
            }, 500);
        }

        // Auto-expand accordion based on URL hash
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            const yearParam = urlParams.get('year');
            
            // If viewing a specific year, open that accordion
            if (yearParam && yearParam !== 'all') {
                const accordionButtons = document.querySelectorAll('.accordion-button');
                accordionButtons.forEach(button => {
                    if (button.textContent.includes(yearParam)) {
                        setTimeout(() => {
                            button.click();
                        }, 300);
                    }
                });
            }
            
            // Add animation to summary cards
            const summaryItems = document.querySelectorAll('.summary-item');
            summaryItems.forEach((item, index) => {
                item.style.opacity = '0';
                item.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    item.style.transition = 'all 0.5s ease';
                    item.style.opacity = '1';
                    item.style.transform = 'translateY(0)';
                }, index * 100);
            });
            
            // Auto-expand first accordion if only one year
            if (document.querySelectorAll('.accordion-item').length === 1) {
                setTimeout(() => {
                    const firstAccordion = document.querySelector('.accordion-button');
                    if (firstAccordion) firstAccordion.click();
                }, 500);
            }
        });

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl + P to print current open section
            if (e.ctrlKey && e.key === 'p') {
                e.preventDefault();
                const openAccordion = document.querySelector('.accordion-collapse.show');
                if (openAccordion) {
                    const printBtn = openAccordion.querySelector('.print-section-btn');
                    if (printBtn) {
                        const onclickAttr = printBtn.getAttribute('onclick');
                        if (onclickAttr) {
                            const match = onclickAttr.match(/printSemesterSection\((\d+),\s*(\d+)\)/);
                            if (match) {
                                printSemesterSection(parseInt(match[1]), parseInt(match[2]));
                            }
                        }
                    }
                }
            }
        });
    </script>
</body>
</html>
<?php 
// Close all statements and connections
if (isset($all_years_stmt)) $all_years_stmt->close();
if (isset($marks_stmt)) $marks_stmt->close();
if (isset($semester_avg_stmt)) $semester_avg_stmt->close();
if (isset($overall_stats_stmt)) $overall_stats_stmt->close();
if (isset($current_class_stmt)) $current_class_stmt->close();

if (isset($conn)) {
    $conn->close();
}
?>