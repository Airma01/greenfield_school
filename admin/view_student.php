<?php
require_once '../auth/auth_check.php';
require_once '../config/db.php';

$title = "Student Academic History";
$active_menu = "students";

// Get student ID from URL
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: students.php");
    exit();
}

$student_id = $_GET['id'];

// Get student basic information
$student_sql = "SELECT * FROM students WHERE student_id = ? AND is_active = 1";
$student_stmt = $conn->prepare($student_sql);
$student_stmt->bind_param("i", $student_id);
$student_stmt->execute();
$student_result = $student_stmt->get_result();

if ($student_result->num_rows === 0) {
    $_SESSION['error'] = "Student not found!";
    header("Location: students.php");
    exit();
}

$student = $student_result->fetch_assoc();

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

// Get selected academic year from URL or default to all
$selected_year = isset($_GET['year']) ? $_GET['year'] : 'all';

// Get marks for ALL academic years with semester breakdown
if ($selected_year === 'all') {
    $marks_sql = "SELECT sm.*, s.subject_name, c.class_name, cs.academic_year, c.grade,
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

// Get semester-wise averages with ranking within the SAME CLASS
$semester_avg_sql = "WITH all_student_semester_avg AS (
    SELECT 
        sm.academic_year,
        sm.semester,
        sm.class_id,
        sm.student_id,
        ROUND(AVG(COALESCE(sm.assignment, 0) + COALESCE(sm.midterm, 0) + COALESCE(sm.final, 0)), 2) as semester_avg
    FROM student_marks sm
    GROUP BY sm.academic_year, sm.semester, sm.class_id, sm.student_id
    HAVING COUNT(sm.subject_id) >= 3
),
class_student_counts AS (
    SELECT 
        academic_year,
        semester,
        class_id,
        COUNT(DISTINCT student_id) as total_students_in_class
    FROM all_student_semester_avg
    GROUP BY academic_year, semester, class_id
)
SELECT 
    ssa.academic_year,
    ssa.semester,
    ssa.class_id,
    ssa.student_id,
    ssa.semester_avg,
    c.class_name,
    c.grade,
    csc.total_students_in_class,
    (SELECT COUNT(*) + 1 
     FROM all_student_semester_avg ssa2 
     WHERE ssa2.academic_year = ssa.academic_year 
       AND ssa2.semester = ssa.semester 
       AND ssa2.class_id = ssa.class_id 
       AND ssa2.semester_avg > ssa.semester_avg) as class_rank
FROM all_student_semester_avg ssa
JOIN classes c ON ssa.class_id = c.class_id
JOIN class_student_counts csc ON ssa.academic_year = csc.academic_year 
    AND ssa.semester = csc.semester 
    AND ssa.class_id = csc.class_id
WHERE ssa.student_id = ?
ORDER BY ssa.academic_year DESC, ssa.semester";

$semester_avg_stmt = $conn->prepare($semester_avg_sql);
$semester_avg_stmt->bind_param("i", $student_id);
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
    <title><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?> - Academic Transcript</title>
    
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
        
        .grade-cell {
            text-align: center;
            font-weight: 600;
        }
        
        .average-cell {
            text-align: center;
            font-weight: 500;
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
        
        .percentage-excellent { color: #00b09b; font-weight: bold; }
        .percentage-good { color: #28a745; font-weight: bold; }
        .percentage-average { color: #ffc107; font-weight: bold; }
        .percentage-fair { color: #fd7e14; font-weight: bold; }
        .percentage-poor { color: #dc3545; font-weight: bold; }
        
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
            .no-print, .navbar, .sidebar, .print-section-btn, .accordion-button, .year-filter-section {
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
        
        .rank-badge {
            background: linear-gradient(135deg, #ffd700, #ffa500);
            color: #333;
            padding: 5px 12px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 12px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .rank-silver {
            background: linear-gradient(135deg, #c0c0c0, #a9a9a9);
        }
        
        .rank-bronze {
            background: linear-gradient(135deg, #cd7f32, #8b4513);
        }
        
        .rank-other {
            background: linear-gradient(135deg, #4361ee, #3a0ca3);
            color: white;
        }
        
        .class-rank-info {
            background: rgba(67, 97, 238, 0.1);
            padding: 10px 15px;
            border-radius: 8px;
            margin-bottom: 15px;
            font-size: 14px;
        }
        
        .percentage-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 5px;
        }
    </style>
</head>
<body>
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

    <!-- Navigation Bar -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm no-print">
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
                            <li><a class="dropdown-item" href="students.php"><i class="fas fa-users me-2"></i> Students</a></li>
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
            <div class="col-lg-2 col-md-3 sidebar d-none d-md-block no-print">
                <div class="pt-4">
                    <div class="text-center mb-4">
                        <div class="text-white fw-bold fs-5">Admin Panel</div>
                        <small class="text-white-50">Academic Transcript</small>
                    </div>
                    
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt"></i>
                                <span>Dashboard</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="students.php">
                                <i class="fas fa-users"></i>
                                <span>Students</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="teachers.php">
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
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-lg-10 col-md-9 main-content" id="academicHistory">
                <!-- Page Header -->
                <div class="d-flex justify-content-between align-items-center mb-4 no-print">
                    <div>
                        <h1 class="page-title h3 mb-0">Academic Transcript</h1>
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb">
                                <li class="breadcrumb-item"><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                                <li class="breadcrumb-item"><a href="students.php">Students</a></li>
                                <li class="breadcrumb-item active"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></li>
                            </ol>
                        </nav>
                    </div>
                    <div class="btn-group">
                        <a href="students.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left me-2"></i>Back to List
                        </a>
                        <a href="edit_student.php?id=<?php echo $student_id; ?>" class="btn btn-warning">
                            <i class="fas fa-edit me-2"></i>Edit
                        </a>
                        <button onclick="generateCompletePDF()" class="btn btn-success">
                            <i class="fas fa-file-pdf me-2"></i>Export Complete PDF
                        </button>
                    </div>
                </div>

                <!-- Student Profile Card -->
                <div class="dashboard-card">
                    <div class="student-profile-section">
                        <div>
                            <?php
                            // Get profile picture path
                            $profile_picture = $student['profile_picture'];
                            $profile_url = '';
                            
                            if (!empty($profile_picture) && $profile_picture != 'default.png') {
                                // Try multiple locations
                                $possible_locations = [
                                    'uploads/students/profile_pictures/' . $profile_picture,
                                    '../uploads/students/profile_pictures/' . $profile_picture,
                                    '../../uploads/students/profile_pictures/' . $profile_picture,
                                    'uploads/students/' . $profile_picture,
                                    '../uploads/students/' . $profile_picture,
                                    '../../uploads/students/' . $profile_picture
                                ];
                                
                                $found = false;
                                foreach ($possible_locations as $location) {
                                    if (file_exists($location)) {
                                        $profile_url = $location;
                                        $found = true;
                                        break;
                                    }
                                }
                                
                                if (!$found) {
                                    // Use gender-based avatar from UI Avatars
                                    $gender_color = $student['gender'] == 'Female' ? 'f8bbd0' : 'bbdefb';
                                    $profile_url = 'https://ui-avatars.com/api/?name=' . 
                                                   urlencode($student['first_name'] . '+' . $student['last_name']) . 
                                                   '&background=' . $gender_color . '&color=333&size=400&bold=true';
                                }
                            } else {
                                // Use gender-based avatar from UI Avatars
                                $gender_color = $student['gender'] == 'Female' ? 'f8bbd0' : 'bbdefb';
                                $profile_url = 'https://ui-avatars.com/api/?name=' . 
                                               urlencode($student['first_name'] . '+' . $student['last_name']) . 
                                               '&background=' . $gender_color . '&color=333&size=400&bold=true';
                            }
                            ?>
                            
                            <img src="<?php echo $profile_url; ?>" 
                                 class="profile-image" 
                                 alt="<?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>"
                                 onerror="this.src='https://ui-avatars.com/api/?name=<?php echo urlencode($student["first_name"] . '+' . $student["last_name"]); ?>&background=bbdefb&color=333&size=400&bold=true'">
                        </div>
                        
                        <div style="flex: 1;">
                            <h2 class="student-name"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></h2>
                            <div class="student-code">
                                <i class="fas fa-id-card me-2"></i><?php echo htmlspecialchars($student['student_code']); ?>
                            </div>
                            
                            <div class="info-grid">
                                <div class="info-item">
                                    <div class="info-icon">
                                        <i class="fas fa-envelope"></i>
                                    </div>
                                    <div class="info-label">Email:</div>
                                    <div class="info-value"><?php echo htmlspecialchars($student['email']); ?></div>
                                </div>
                                
                                <div class="info-item">
                                    <div class="info-icon">
                                        <i class="fas fa-phone"></i>
                                    </div>
                                    <div class="info-label">Phone:</div>
                                    <div class="info-value"><?php echo !empty($student['phone']) ? htmlspecialchars($student['phone']) : 'Not provided'; ?></div>
                                </div>
                                
                                <div class="info-item">
                                    <div class="info-icon">
                                        <i class="fas fa-venus-mars"></i>
                                    </div>
                                    <div class="info-label">Gender:</div>
                                    <div class="info-value"><?php echo htmlspecialchars($student['gender']); ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Year Filter Section -->
                    <div class="year-filter-section no-print">
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <span class="fw-bold">Filter by Academic Year:</span>
                            <div class="btn-group flex-wrap">
                                <a href="?id=<?php echo $student_id; ?>&year=all" 
                                   class="btn <?php echo $selected_year === 'all' ? 'btn-primary' : 'btn-outline-primary'; ?>">
                                    <i class="fas fa-layer-group me-2"></i>All Years
                                </a>
                                <?php foreach ($all_academic_years as $year): ?>
                                    <a href="?id=<?php echo $student_id; ?>&year=<?php echo $year; ?>" 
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
                    
                    // Functions for percentage color coding (REMOVED letter grades)
                    function getPercentageColor($percentage) {
                        if ($percentage >= 90) return 'percentage-excellent';
                        if ($percentage >= 80) return 'percentage-good';
                        if ($percentage >= 70) return 'percentage-average';
                        if ($percentage >= 60) return 'percentage-fair';
                        return 'percentage-poor';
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
                                                            <?php
                                                            $rank_class = 'rank-other';
                                                            if ($semester_ranking['class_rank'] == 1) $rank_class = 'rank-badge';
                                                            elseif ($semester_ranking['class_rank'] == 2) $rank_class = 'rank-silver';
                                                            elseif ($semester_ranking['class_rank'] == 3) $rank_class = 'rank-bronze';
                                                            ?>
                                                            <span class="ms-3 <?php echo $rank_class; ?>">
                                                                <i class="fas fa-trophy me-1"></i>
                                                                Class Rank: #<?php echo $semester_ranking['class_rank']; ?>
                                                            </span>
                                                        <?php endif; ?>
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
                                                                        <p class="mb-1"><strong>Student Name:</strong> <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></p>
                                                                        <p class="mb-1"><strong>Student ID:</strong> <?php echo htmlspecialchars($student['student_code']); ?></p>
                                                                        <p class="mb-1"><strong>Gender:</strong> <?php echo htmlspecialchars($student['gender']); ?></p>
                                                                    </div>
                                                                    <div class="col-md-6 text-end">
                                                                        <p class="mb-1"><strong>Academic Year:</strong> <?php echo $year; ?></p>
                                                                        <p class="mb-1"><strong>Grade & Class:</strong> Grade <?php echo $grade; ?> - <?php echo htmlspecialchars($class_name); ?></p>
                                                                        <?php if ($semester_ranking): ?>
                                                                            <p class="mb-1"><strong>Class Rank:</strong> #<?php echo $semester_ranking['class_rank']; ?> out of <?php echo $semester_ranking['total_students_in_class']; ?></p>
                                                                            <p class="mb-1"><strong>Semester Average:</strong> <?php echo number_format($semester_ranking['semester_avg'], 2); ?></p>
                                                                        <?php endif; ?>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            
                                                            <!-- Class Ranking Information -->
                                                            <?php if ($semester_ranking): ?>
                                                            <div class="class-rank-info">
                                                                <div class="d-flex align-items-center justify-content-between">
                                                                    <div>
                                                                        <i class="fas fa-chart-line me-2"></i>
                                                                        <strong>Class Ranking Details:</strong>
                                                                    </div>
                                                                    <div>
                                                                        <?php 
                                                                        $rank_percentage = ($semester_ranking['class_rank'] / $semester_ranking['total_students_in_class']) * 100;
                                                                        if ($rank_percentage <= 10) {
                                                                            echo '<span class="badge bg-success">Top 10%</span>';
                                                                        } elseif ($rank_percentage <= 25) {
                                                                            echo '<span class="badge bg-info">Top 25%</span>';
                                                                        } elseif ($rank_percentage <= 50) {
                                                                            echo '<span class="badge bg-warning">Top 50%</span>';
                                                                        }
                                                                        ?>
                                                                    </div>
                                                                </div>
                                                                <div class="mt-2">
                                                                    <small class="text-muted">
                                                                        This student is ranked <strong>#<?php echo $semester_ranking['class_rank']; ?></strong> 
                                                                        out of <strong><?php echo $semester_ranking['total_students_in_class']; ?></strong> students 
                                                                        in <strong><?php echo htmlspecialchars($class_name); ?></strong> 
                                                                        for the <?php echo strtolower($semester); ?> of <?php echo $year; ?>.
                                                                    </small>
                                                                </div>
                                                            </div>
                                                            <?php endif; ?>
                                                            
                                                            <!-- Marks Table -->
                                                            <table class="marks-table">
                                                                <thead>
                                                                    <tr>
                                                                        <th width="40%">SUBJECT</th>
                                                                        <th width="15%" class="text-center">ASSIGNMENT</th>
                                                                        <th width="15%" class="text-center">MIDTERM</th>
                                                                        <th width="15%" class="text-center">FINAL</th>
                                                                        <th width="15%" class="text-center">TOTAL & PERCENTAGE</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    <?php foreach ($semester_data['subjects'] as $subject): 
                                                                        $assignment = $subject['assignment'] ?? 0;
                                                                        $midterm = $subject['midterm'] ?? 0;
                                                                        $final = $subject['final'] ?? 0;
                                                                        $total_score = $subject['total_score'];
                                                                        $percentage_score = ($total_score / 300) * 100;
                                                                        
                                                                        $percentage_color = getPercentageColor($percentage_score);
                                                                    ?>
                                                                        <tr>
                                                                            <td class="subject-cell">
                                                                                <strong><?php echo htmlspecialchars($subject['subject_name']); ?></strong>
                                                                            </td>
                                                                            <td class="score-cell">
                                                                                <span class="fw-bold"><?php echo $assignment; ?></span>
                                                                            </td>
                                                                            <td class="score-cell">
                                                                                <span class="fw-bold"><?php echo $midterm; ?></span>
                                                                            </td>
                                                                            <td class="score-cell">
                                                                                <span class="fw-bold"><?php echo $final; ?></span>
                                                                            </td>
                                                                            <td class="score-cell">
                                                                                <span class="fw-bold"><?php echo number_format($total_score, 2); ?></span>
                                                                                <br>
                                                                                <small class="<?php echo $percentage_color; ?>">
                                                                                    <?php echo number_format($percentage_score, 2); ?>%
                                                                                </small>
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
                                                                    <?php 
                                                                    $avg_percentage = ($semester_average / 300) * 100;
                                                                    $semester_percentage_color = getPercentageColor($avg_percentage);
                                                                    ?>
                                                                    <span class="ms-3 <?php echo $semester_percentage_color; ?>">
                                                                        (<?php echo number_format($avg_percentage, 2); ?>%)
                                                                    </span>
                                                                </div>
                                                                <div>
                                                                    <?php if ($semester_ranking): ?>
                                                                        <div class="text-end">
                                                                            <div class="badge bg-info text-white mb-1">
                                                                                <i class="fas fa-trophy me-1"></i>
                                                                                Rank: #<?php echo $semester_ranking['class_rank']; ?>
                                                                            </div>
                                                                            <div>
                                                                                <small class="text-muted">
                                                                                    of <?php echo $semester_ranking['total_students_in_class']; ?> in <?php echo htmlspecialchars($class_name); ?>
                                                                                </small>
                                                                            </div>
                                                                        </div>
                                                                    <?php endif; ?>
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
                            text-align: left;
                        }
                        .marks-table th {
                            background-color: #f8f9fa;
                            font-weight: bold;
                        }
                        .class-rank-info {
                            background-color: #f0f8ff;
                            padding: 10px;
                            margin: 15px 0;
                            border-radius: 5px;
                            border-left: 4px solid #4361ee;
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

        // Generate complete PDF
        function generateCompletePDF() {
            showLoading('Generating Complete Academic History PDF...');
            
            const element = document.getElementById('academicHistory');
            const options = {
                margin: [10, 10, 10, 10],
                filename: '<?php echo $student["student_code"]; ?>_Complete_Academic_History.pdf',
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { 
                    scale: 2,
                    useCORS: true,
                    logging: true,
                    allowTaint: true
                },
                jsPDF: { 
                    unit: 'mm', 
                    format: 'a4', 
                    orientation: 'portrait' 
                },
                pagebreak: { mode: ['avoid-all', 'css', 'legacy'] }
            };
            
            html2pdf().set(options).from(element).save().then(() => {
                hideLoading();
            }).catch((error) => {
                hideLoading();
                alert('Error generating PDF: ' + error.message);
            });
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
$all_years_stmt->close();
$marks_stmt->close();
$semester_avg_stmt->close();
$overall_stats_stmt->close();
$student_stmt->close();

if (isset($conn)) {
    $conn->close();
}
?>