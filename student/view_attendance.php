<?php
// student/view_attendance.php - UNIVERSITY TRANSCRIPT STYLE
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

if (!$current_class) {
    // Try to get any class (active or inactive)
    $any_class_sql = "SELECT c.grade, c.stream, cs.academic_year, c.class_name
                     FROM class_students cs 
                     JOIN classes c ON cs.class_id = c.class_id 
                     WHERE cs.student_id = ?
                     ORDER BY cs.academic_year DESC LIMIT 1";
    $any_class_stmt = $conn->prepare($any_class_sql);
    $any_class_stmt->bind_param("i", $student_id);
    $any_class_stmt->execute();
    $any_class_result = $any_class_stmt->get_result();
    $current_class = $any_class_result->fetch_assoc();
    
    if (!$current_class) {
        die("<div class='alert alert-danger'>You are not enrolled in any class. Please contact administration.</div>");
    }
}

$current_grade = $current_class['grade'] ?? 0;
$current_stream = $current_class['stream'] ?? 'None';
$current_year = $current_class['academic_year'] ?? '2025-2026';
$current_class_name = $current_class['class_name'] ?? '';

// Get selected parameters from URL
$selected_year = isset($_GET['year']) ? $_GET['year'] : $current_year;
$selected_month = isset($_GET['month']) ? (int)$_GET['month'] : date('n');
$selected_subject = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : 'all';

// Get ALL academic years for this student from attendance records
$all_years_sql = "SELECT DISTINCT academic_year 
                  FROM attendance 
                  WHERE student_id = ? 
                  UNION
                  SELECT DISTINCT academic_year 
                  FROM class_students 
                  WHERE student_id = ? 
                  ORDER BY academic_year DESC";
$all_years_stmt = $conn->prepare($all_years_sql);
$all_years_stmt->bind_param("ii", $student_id, $student_id);
$all_years_stmt->execute();
$all_years_result = $all_years_stmt->get_result();

// Store all academic years
$all_academic_years = [];
while ($year_row = $all_years_result->fetch_assoc()) {
    $all_academic_years[] = $year_row['academic_year'];
}
if (empty($all_academic_years)) {
    $all_academic_years[] = $current_year;
}

// Get subjects for this student
$subjects_sql = "SELECT DISTINCT s.subject_id, s.subject_name, s.subject_code
                FROM attendance a
                JOIN subjects s ON a.subject_id = s.subject_id
                WHERE a.student_id = ? 
                AND a.academic_year = ?
                ORDER BY s.subject_name";
$subjects_stmt = $conn->prepare($subjects_sql);
$subjects_stmt->bind_param("is", $student_id, $selected_year);
$subjects_stmt->execute();
$subjects_result = $subjects_stmt->get_result();

// Get attendance summary for selected year
$attendance_summary_sql = "SELECT 
    COUNT(CASE WHEN status = 'Present' THEN 1 END) as present,
    COUNT(CASE WHEN status = 'Absent' THEN 1 END) as absent,
    COUNT(CASE WHEN status = 'Late' THEN 1 END) as late,
    COUNT(CASE WHEN status = 'Excused' THEN 1 END) as excused,
    COUNT(*) as total
    FROM attendance 
    WHERE student_id = ? AND academic_year = ?";
    
if ($selected_subject != 'all') {
    $attendance_summary_sql .= " AND subject_id = ?";
    $summary_stmt = $conn->prepare($attendance_summary_sql);
    $summary_stmt->bind_param("isi", $student_id, $selected_year, $selected_subject);
} else {
    $summary_stmt = $conn->prepare($attendance_summary_sql);
    $summary_stmt->bind_param("is", $student_id, $selected_year);
}
$summary_stmt->execute();
$attendance_summary_result = $summary_stmt->get_result();
$attendance_summary = $attendance_summary_result->fetch_assoc();

if (!$attendance_summary) {
    $attendance_summary = [
        'present' => 0,
        'absent' => 0,
        'late' => 0,
        'excused' => 0,
        'total' => 0
    ];
}

$attendance_rate = $attendance_summary['total'] > 0 ? 
    round(($attendance_summary['present'] / $attendance_summary['total']) * 100, 2) : 0;

// Get monthly breakdown for selected year
$monthly_sql = "SELECT 
    MONTH(attendance_date) as month_num,
    COUNT(CASE WHEN status = 'Present' THEN 1 END) as present,
    COUNT(CASE WHEN status = 'Absent' THEN 1 END) as absent,
    COUNT(CASE WHEN status = 'Late' THEN 1 END) as late,
    COUNT(CASE WHEN status = 'Excused' THEN 1 END) as excused,
    COUNT(*) as total
    FROM attendance 
    WHERE student_id = ? AND academic_year = ?";
    
if ($selected_subject != 'all') {
    $monthly_sql .= " AND subject_id = ?";
}
$monthly_sql .= " GROUP BY MONTH(attendance_date)
    ORDER BY month_num";

if ($selected_subject != 'all') {
    $monthly_stmt = $conn->prepare($monthly_sql);
    $monthly_stmt->bind_param("isi", $student_id, $selected_year, $selected_subject);
} else {
    $monthly_stmt = $conn->prepare($monthly_sql);
    $monthly_stmt->bind_param("is", $student_id, $selected_year);
}
$monthly_stmt->execute();
$monthly_result = $monthly_stmt->get_result();

$monthly_data = [];
while ($month = $monthly_result->fetch_assoc()) {
    $monthly_data[$month['month_num']] = $month;
}

// Get detailed attendance records
$details_sql = "SELECT 
    a.attendance_date,
    a.status,
    a.remarks,
    a.recorded_at,
    s.subject_name,
    CONCAT(t.first_name, ' ', t.last_name) as teacher_name,
    DAYNAME(a.attendance_date) as day_name
    FROM attendance a
    LEFT JOIN subjects s ON a.subject_id = s.subject_id
    LEFT JOIN teachers t ON a.recorded_by = t.teacher_id
    WHERE a.student_id = ? AND a.academic_year = ?";
    
if ($selected_subject != 'all') {
    $details_sql .= " AND a.subject_id = ?";
}

if ($selected_month != 'all') {
    $details_sql .= " AND MONTH(a.attendance_date) = ?";
}

$details_sql .= " ORDER BY a.attendance_date DESC";

if ($selected_subject != 'all' && $selected_month != 'all') {
    $details_stmt = $conn->prepare($details_sql);
    $details_stmt->bind_param("isii", $student_id, $selected_year, $selected_subject, $selected_month);
} elseif ($selected_subject != 'all') {
    $details_stmt = $conn->prepare($details_sql);
    $details_stmt->bind_param("isi", $student_id, $selected_year, $selected_subject);
} elseif ($selected_month != 'all') {
    $details_stmt = $conn->prepare($details_sql);
    $details_stmt->bind_param("isi", $student_id, $selected_year, $selected_month);
} else {
    $details_stmt = $conn->prepare($details_sql);
    $details_stmt->bind_param("is", $student_id, $selected_year);
}
$details_stmt->execute();
$details_result = $details_stmt->get_result();

// Get months for dropdown
$months = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
];

// Get overall statistics for ALL years
$overall_stats_sql = "WITH yearly_stats AS (
    SELECT 
        academic_year,
        COUNT(CASE WHEN status = 'Present' THEN 1 END) as present,
        COUNT(CASE WHEN status = 'Absent' THEN 1 END) as absent,
        COUNT(CASE WHEN status = 'Late' THEN 1 END) as late,
        COUNT(CASE WHEN status = 'Excused' THEN 1 END) as excused,
        COUNT(*) as total
    FROM attendance 
    WHERE student_id = ?
    GROUP BY academic_year
)
SELECT 
    COUNT(DISTINCT academic_year) as total_years,
    SUM(present) as total_present,
    SUM(absent) as total_absent,
    SUM(late) as total_late,
    SUM(excused) as total_excused,
    SUM(total) as total_days,
    ROUND((SUM(present) / SUM(total)) * 100, 2) as overall_attendance_rate
FROM yearly_stats";

$overall_stats_stmt = $conn->prepare($overall_stats_sql);
$overall_stats_stmt->bind_param("i", $student_id);
$overall_stats_stmt->execute();
$overall_stats_result = $overall_stats_stmt->get_result();
$overall_stats = $overall_stats_result->fetch_assoc();

if (!$overall_stats) {
    $overall_stats = [
        'total_years' => 0,
        'total_present' => 0,
        'total_absent' => 0,
        'total_late' => 0,
        'total_excused' => 0,
        'total_days' => 0,
        'overall_attendance_rate' => 0
    ];
}

// Get current date for transcript
$current_date = date('F j, Y g:i A');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($student_name); ?> - Attendance Record</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <!-- html2pdf for PDF generation -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    
    <style>
        :root {
            --present-color: #28a745;
            --absent-color: #dc3545;
            --late-color: #ffc107;
            --excused-color: #17a2b8;
            --primary-color: #4361ee;
            --secondary-color: #3a0ca3;
            --light-bg: #f8f9fa;
            --dark-text: #2b2d42;
            --border-color: #dee2e6;
        }
        
        body {
            font-family: 'Roboto', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            color: var(--dark-text);
            padding-top: 70px;
        }
        
        /* Navigation Bar */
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
            transition: transform 0.3s ease;
            border: none;
            margin-bottom: 25px;
        }
        
        .dashboard-card:hover {
            transform: translateY(-3px);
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
        
        .year-filter-section {
            background: var(--light-bg);
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .transcript-container {
            background: white;
            padding: 30px;
            margin-bottom: 20px;
            position: relative;
            border-radius: 10px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.1);
        }
        
        .printable-header {
            text-align: center;
            padding-bottom: 20px;
            border-bottom: 3px solid var(--primary-color);
            margin-bottom: 25px;
        }
        
        .school-name-print {
            font-family: 'Poppins', sans-serif;
            font-size: 32px;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 5px;
            letter-spacing: 1px;
        }
        
        .office-name-print {
            font-size: 16px;
            font-weight: 500;
            color: var(--secondary-color);
            margin-bottom: 10px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .program-name-print {
            font-size: 20px;
            font-weight: 600;
            color: var(--dark-text);
            margin-bottom: 15px;
            text-transform: uppercase;
        }
        
        .attendance-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
            font-size: 14px;
        }
        
        .attendance-table th {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 12px 15px;
            text-align: left;
            font-weight: 600;
            border: none;
            font-family: 'Poppins', sans-serif;
        }
        
        .attendance-table td {
            padding: 12px 15px;
            border-bottom: 1px solid var(--border-color);
            vertical-align: middle;
        }
        
        .attendance-table tr:hover {
            background-color: rgba(67, 97, 238, 0.05);
        }
        
        .status-badge {
            display: inline-block;
            padding: 6px 15px;
            border-radius: 25px;
            font-size: 12px;
            font-weight: 600;
            min-width: 100px;
            text-align: center;
            letter-spacing: 0.5px;
        }
        
        .status-present {
            background: linear-gradient(135deg, var(--present-color), #20c997);
            color: white;
        }
        
        .status-absent {
            background: linear-gradient(135deg, var(--absent-color), #e83e8c);
            color: white;
        }
        
        .status-late {
            background: linear-gradient(135deg, var(--late-color), #fd7e14);
            color: #212529;
        }
        
        .status-excused {
            background: linear-gradient(135deg, var(--excused-color), #17a2b8);
            color: white;
        }
        
        .attendance-footer {
            background: rgba(67, 97, 238, 0.1);
            padding: 20px;
            border-top: 2px solid var(--border-color);
            font-weight: 600;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-radius: 0 0 10px 10px;
        }
        
        .print-section-btn {
            position: absolute;
            top: 20px;
            right: 20px;
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(67, 97, 238, 0.3);
        }
        
        .print-section-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(67, 97, 238, 0.4);
        }
        
        .chart-container {
            position: relative;
            height: 300px;
            margin: 20px 0;
        }
        
        .summary-section {
            padding: 25px;
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border-radius: 15px;
            margin-top: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .summary-title {
            font-family: 'Poppins', sans-serif;
            font-size: 24px;
            font-weight: 600;
            color: var(--dark-text);
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 12px;
            position: relative;
            padding-bottom: 10px;
        }
        
        .summary-title::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 60px;
            height: 3px;
            background: var(--primary-color);
            border-radius: 2px;
        }
        
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 25px;
        }
        
        .summary-item {
            background: white;
            padding: 25px;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
            border: 2px solid transparent;
            position: relative;
            overflow: hidden;
        }
        
        .summary-item::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
        }
        
        .summary-item.present::before { background: var(--present-color); }
        .summary-item.absent::before { background: var(--absent-color); }
        .summary-item.late::before { background: var(--late-color); }
        .summary-item.excused::before { background: var(--excused-color); }
        
        .summary-item:hover {
            transform: translateY(-8px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.15);
        }
        
        .summary-icon {
            font-size: 30px;
            margin-bottom: 15px;
        }
        
        .summary-item.present .summary-icon { color: var(--present-color); }
        .summary-item.absent .summary-icon { color: var(--absent-color); }
        .summary-item.late .summary-icon { color: var(--late-color); }
        .summary-item.excused .summary-icon { color: var(--excused-color); }
        
        .summary-value {
            font-size: 36px;
            font-weight: 800;
            margin: 10px 0;
            font-family: 'Poppins', sans-serif;
        }
        
        .summary-item.present .summary-value { color: var(--present-color); }
        .summary-item.absent .summary-value { color: var(--absent-color); }
        .summary-item.late .summary-value { color: var(--late-color); }
        .summary-item.excused .summary-value { color: var(--excused-color); }
        
        .summary-label {
            font-size: 16px;
            color: #666;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .percentage-display {
            font-size: 48px;
            font-weight: 800;
            text-align: center;
            margin: 30px 0;
            font-family: 'Poppins', sans-serif;
        }
        
        .percentage-display.excellent { color: var(--present-color); }
        .percentage-display.good { color: #17a2b8; }
        .percentage-display.warning { color: var(--late-color); }
        .percentage-display.poor { color: var(--absent-color); }
        
        .monthly-chart-container {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.7);
            z-index: 9999;
            display: none;
            justify-content: center;
            align-items: center;
            backdrop-filter: blur(5px);
        }
        
        .loading-content {
            background: white;
            padding: 40px;
            border-radius: 15px;
            text-align: center;
            box-shadow: 0 10px 40px rgba(0,0,0,0.3);
            animation: pulse 1.5s ease-in-out infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }
        
        .month-nav {
            background: white;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
        }
        
        .month-btn {
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .month-btn.active {
            background: var(--primary-color);
            color: white;
            box-shadow: 0 4px 10px rgba(67, 97, 238, 0.3);
        }
        
        .month-btn:hover:not(.active) {
            background: rgba(67, 97, 238, 0.1);
            transform: translateY(-2px);
        }
        
        .footer-note {
            padding: 25px;
            background: white;
            border-radius: 12px;
            font-size: 13px;
            color: #666;
            line-height: 1.7;
            margin-top: 30px;
            border-left: 4px solid var(--primary-color);
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }
        
        @media print {
            .no-print, .navbar, .print-section-btn, .year-filter-section, 
            .month-nav, .summary-section, .monthly-chart-container, 
            .btn-group, .dropdown {
                display: none !important;
            }
            
            body {
                background: white !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            
            .main-content {
                padding: 10px !important;
                margin: 0 !important;
            }
            
            .transcript-container {
                box-shadow: none !important;
                margin: 0 !important;
                padding: 20px !important;
                page-break-inside: avoid;
                border: 1px solid #ddd !important;
            }
            
            .attendance-table {
                border: 1px solid #ddd !important;
            }
            
            .attendance-table th {
                background: #f8f9fa !important;
                color: #333 !important;
            }
            
            .footer-note {
                margin-top: 20px;
                padding: 15px;
                border: 1px solid #ddd;
            }
        }
        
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
            
            .attendance-table {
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
            
            .print-section-btn {
                position: relative;
                top: 0;
                right: 0;
                margin-bottom: 15px;
                width: 100%;
                justify-content: center;
            }
        }
        
        @media (max-width: 576px) {
            .summary-grid {
                grid-template-columns: 1fr;
            }
            
            .summary-item {
                padding: 20px;
            }
            
            .summary-value {
                font-size: 32px;
            }
            
            .percentage-display {
                font-size: 36px;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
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
                        <a class="nav-link" href="view_marks.php">
                            <i class="fas fa-chart-bar me-1"></i> Academic History
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="view_attendance.php">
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
            <h4 id="loadingMessage" class="fw-bold mb-2">Generating PDF...</h4>
            <p class="text-muted">Please wait while we prepare your attendance record</p>
            <div class="progress mt-3" style="height: 6px;">
                <div class="progress-bar progress-bar-striped progress-bar-animated" style="width: 100%"></div>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="container-fluid main-content">
        <!-- Student Profile Card -->
        <div class="dashboard-card">
            <div class="student-profile-section">
                <div>
                    <?php
                    // Function to find profile picture
                    function findProfilePicture($profile_picture) {
                        $locations = [
                            '../uploads/students/profile_pictures/' . $profile_picture,
                            'uploads/students/profile_pictures/' . $profile_picture,
                            '../../uploads/students/profile_pictures/' . $profile_picture,
                            '../uploads/students/' . $profile_picture,
                            'uploads/students/' . $profile_picture,
                            '../../uploads/students/' . $profile_picture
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
            
            <!-- Filter Section -->
            <div class="year-filter-section no-print">
                <form method="GET" action="" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Academic Year</label>
                        <select name="year" class="form-select" onchange="this.form.submit()">
                            <?php foreach ($all_academic_years as $year): ?>
                                <option value="<?php echo $year; ?>" 
                                    <?php echo $selected_year == $year ? 'selected' : ''; ?>>
                                    <?php echo $year; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Subject</label>
                        <select name="subject_id" class="form-select" onchange="this.form.submit()">
                            <option value="all" <?php echo $selected_subject == 'all' ? 'selected' : ''; ?>>All Subjects</option>
                            <?php while ($subject = $subjects_result->fetch_assoc()): ?>
                                <option value="<?php echo $subject['subject_id']; ?>"
                                    <?php echo $selected_subject == $subject['subject_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($subject['subject_name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Month</label>
                        <select name="month" class="form-select" onchange="this.form.submit()">
                            <option value="all" <?php echo $selected_month == 'all' ? 'selected' : ''; ?>>All Months</option>
                            <?php foreach ($months as $num => $name): ?>
                                <option value="<?php echo $num; ?>" 
                                    <?php echo $selected_month == $num ? 'selected' : ''; ?>>
                                    <?php echo $name; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-3 d-flex align-items-end">
                        <a href="view_attendance.php" class="btn btn-outline-primary w-100">
                            <i class="fas fa-redo me-2"></i>Reset Filters
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Attendance Summary -->
        <div class="summary-section">
            <h5 class="summary-title">
                <i class="fas fa-chart-pie"></i>ATTENDANCE SUMMARY - <?php echo $selected_year; ?>
                <?php if ($selected_subject != 'all'): ?>
                    <span class="badge bg-primary ms-2">Subject Filtered</span>
                <?php endif; ?>
            </h5>
            
            <div class="text-center mb-4">
                <div class="percentage-display 
                    <?php echo $attendance_rate >= 90 ? 'excellent' : 
                        ($attendance_rate >= 80 ? 'good' : 
                        ($attendance_rate >= 70 ? 'warning' : 'poor')); ?>">
                    <?php echo $attendance_rate; ?>%
                </div>
                <p class="text-muted fw-bold">OVERALL ATTENDANCE RATE</p>
                <div class="progress mx-auto" style="height: 10px; max-width: 400px;">
                    <div class="progress-bar 
                        <?php echo $attendance_rate >= 90 ? 'bg-success' : 
                            ($attendance_rate >= 80 ? 'bg-info' : 
                            ($attendance_rate >= 70 ? 'bg-warning' : 'bg-danger')); ?>" 
                        style="width: <?php echo $attendance_rate; ?>%">
                    </div>
                </div>
            </div>
            
            <div class="summary-grid">
                <div class="summary-item present">
                    <div class="summary-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="summary-value"><?php echo $attendance_summary['present']; ?></div>
                    <div class="summary-label">PRESENT DAYS</div>
                </div>
                
                <div class="summary-item absent">
                    <div class="summary-icon">
                        <i class="fas fa-times-circle"></i>
                    </div>
                    <div class="summary-value"><?php echo $attendance_summary['absent']; ?></div>
                    <div class="summary-label">ABSENT DAYS</div>
                </div>
                
                <div class="summary-item late">
                    <div class="summary-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="summary-value"><?php echo $attendance_summary['late']; ?></div>
                    <div class="summary-label">LATE ARRIVALS</div>
                </div>
                
                <div class="summary-item excused">
                    <div class="summary-icon">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <div class="summary-value"><?php echo $attendance_summary['excused']; ?></div>
                    <div class="summary-label">EXCUSED ABSENCES</div>
                </div>
            </div>
        </div>

        <!-- Monthly Chart -->
        <?php if (count($monthly_data) > 0): ?>
        <div class="monthly-chart-container">
            <h5 class="summary-title mb-4">
                <i class="fas fa-chart-line"></i>MONTHLY ATTENDANCE TREND - <?php echo $selected_year; ?>
            </h5>
            <div class="chart-container">
                <canvas id="monthlyChart"></canvas>
            </div>
        </div>
        <?php endif; ?>

        <!-- Monthly Navigation -->
        <div class="month-nav no-print">
            <div class="d-flex flex-wrap gap-2">
                <a href="?year=<?php echo $selected_year; ?>&month=all&subject_id=<?php echo $selected_subject; ?>" 
                   class="btn btn-sm month-btn <?php echo $selected_month == 'all' ? 'active' : 'btn-outline-primary'; ?>">
                    All Months
                </a>
                <?php for ($i = 1; $i <= 12; $i++): 
                    $has_data = isset($monthly_data[$i]);
                ?>
                    <a href="?year=<?php echo $selected_year; ?>&month=<?php echo $i; ?>&subject_id=<?php echo $selected_subject; ?>" 
                       class="btn btn-sm month-btn 
                           <?php echo $selected_month == $i ? 'active' : ($has_data ? 'btn-outline-primary' : 'btn-outline-secondary'); ?>
                           <?php echo !$has_data ? 'disabled' : ''; ?>">
                        <?php echo substr($months[$i], 0, 3); ?>
                    </a>
                <?php endfor; ?>
            </div>
        </div>

        <!-- Attendance Transcript -->
        <div class="transcript-container" id="attendanceTranscript">
            <button class="print-section-btn no-print" onclick="printAttendanceTranscript()">
                <i class="fas fa-print"></i> Print Attendance Record
            </button>
            
            <!-- Printable Header -->
            <div class="printable-header">
                <h1 class="school-name-print">GREENFIELD SCHOOL</h1>
                <div class="office-name-print">ATTENDANCE RECORD OFFICE</div>
                <div class="program-name-print">
                    ATTENDANCE TRANSCRIPT - ACADEMIC YEAR <?php echo $selected_year; ?>
                </div>
                
                <div class="row mt-4">
                    <div class="col-md-6 text-start">
                        <p class="mb-1"><strong>Student Name:</strong> <?php echo htmlspecialchars($student_name); ?></p>
                        <p class="mb-1"><strong>Student ID:</strong> <?php echo htmlspecialchars($student_code); ?></p>
                        <p class="mb-1"><strong>Date Printed:</strong> <?php echo $current_date; ?></p>
                        <?php if ($selected_subject != 'all'): ?>
                            <p class="mb-1"><strong>Subject:</strong> <?php 
                                mysqli_data_seek($subjects_result, 0);
                                while ($subject = $subjects_result->fetch_assoc()) {
                                    if ($subject['subject_id'] == $selected_subject) {
                                        echo htmlspecialchars($subject['subject_name']);
                                        break;
                                    }
                                }
                            ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-6 text-end">
                        <p class="mb-1"><strong>Academic Year:</strong> <?php echo $selected_year; ?></p>
                        <p class="mb-1"><strong>Grade & Class:</strong> Grade <?php echo $current_grade; ?> - <?php echo htmlspecialchars($current_class_name); ?></p>
                        <p class="mb-1"><strong>Overall Attendance:</strong> <?php echo $attendance_rate; ?>%</p>
                    </div>
                </div>
            </div>
            
            <!-- Attendance Table -->
            <?php if ($details_result->num_rows > 0): ?>
                <table class="attendance-table">
                    <thead>
                        <tr>
                            <th width="15%">DATE</th>
                            <th width="10%">DAY</th>
                            <?php if ($selected_subject == 'all'): ?>
                                <th width="20%">SUBJECT</th>
                            <?php endif; ?>
                            <th width="15%">STATUS</th>
                            <th width="25%">REMARKS</th>
                            <th width="15%">RECORDED BY</th>
                            <th width="10%">TIME</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($record = $details_result->fetch_assoc()): 
                            $date = new DateTime($record['attendance_date']);
                            $day_name = $record['day_name'];
                            $formatted_date = $date->format('M j, Y');
                            
                            // Determine status class
                            $status_class = 'status-' . strtolower($record['status']);
                        ?>
                            <tr>
                                <td class="fw-medium"><?php echo $formatted_date; ?></td>
                                <td>
                                    <span class="badge bg-light text-dark">
                                        <?php echo $day_name; ?>
                                    </span>
                                </td>
                                <?php if ($selected_subject == 'all'): ?>
                                    <td><?php echo htmlspecialchars($record['subject_name'] ?? 'General'); ?></td>
                                <?php endif; ?>
                                <td>
                                    <span class="status-badge <?php echo $status_class; ?>">
                                        <i class="fas fa-<?php 
                                            switch($record['status']) {
                                                case 'Present': echo 'check-circle'; break;
                                                case 'Absent': echo 'times-circle'; break;
                                                case 'Late': echo 'clock'; break;
                                                case 'Excused': echo 'user-check'; break;
                                            }
                                        ?> me-1"></i>
                                        <?php echo $record['status']; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($record['remarks'])): ?>
                                        <span class="text-muted">
                                            <?php echo htmlspecialchars($record['remarks']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic">No remarks</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <small class="text-muted">
                                        <?php echo htmlspecialchars($record['teacher_name'] ?? 'System'); ?>
                                    </small>
                                </td>
                                <td>
                                    <small class="text-muted">
                                        <?php echo date('g:i A', strtotime($record['recorded_at'])); ?>
                                    </small>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
                
                <!-- Footer Statistics -->
                <div class="attendance-footer">
                    <div>
                        <i class="fas fa-chart-pie me-2"></i>
                        Total Records: <strong><?php echo $attendance_summary['total']; ?></strong>
                    </div>
                    <div>
                        Attendance Rate: 
                        <strong class="ms-2 <?php 
                            echo $attendance_rate >= 90 ? 'text-success' : 
                                ($attendance_rate >= 80 ? 'text-info' : 
                                ($attendance_rate >= 70 ? 'text-warning' : 'text-danger'));
                        ?>">
                            <?php echo $attendance_rate; ?>%
                        </strong>
                    </div>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                    <h4 class="text-muted">No Attendance Records Found</h4>
                    <p class="text-muted mb-4">
                        No attendance records found for the selected criteria.
                    </p>
                </div>
            <?php endif; ?>
            
            <!-- Footer Note for Print -->
            <div class="footer-note mt-3">
                <p><strong>Note:</strong> This attendance transcript was generated electronically from the official Greenfield School Student Management System on <?php echo $current_date; ?>.</p>
                <p>It does not require a physical signature. For verification, please contact the Attendance Office at <a href="mailto:attendance@greenfield.edu.et">attendance@greenfield.edu.et</a>.</p>
                <p class="text-center mt-3 fw-bold" style="color: var(--primary-color);">--- END OF ATTENDANCE TRANSCRIPT ---</p>
            </div>
        </div>

        <!-- Overall Statistics -->
        <?php if ($overall_stats['total_years'] > 0): ?>
        <div class="summary-section">
            <h5 class="summary-title">
                <i class="fas fa-history"></i>CAREER ATTENDANCE STATISTICS
            </h5>
            
            <div class="row">
                <div class="col-md-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <h6 class="card-title fw-bold text-primary mb-4">
                                <i class="fas fa-calendar-alt me-2"></i>Overall Summary
                            </h6>
                            <div class="row">
                                <div class="col-6 mb-3">
                                    <div class="text-center">
                                        <h2 class="fw-bold text-primary"><?php echo $overall_stats['total_years']; ?></h2>
                                        <small class="text-muted">ACADEMIC YEARS</small>
                                    </div>
                                </div>
                                <div class="col-6 mb-3">
                                    <div class="text-center">
                                        <h2 class="fw-bold text-success"><?php echo $overall_stats['total_days']; ?></h2>
                                        <small class="text-muted">TOTAL DAYS</small>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="text-center">
                                        <h2 class="fw-bold" style="color: #20c997;"><?php echo $overall_stats['total_present']; ?></h2>
                                        <small class="text-muted">PRESENT DAYS</small>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="text-center">
                                        <h2 class="fw-bold text-danger"><?php echo $overall_stats['total_absent']; ?></h2>
                                        <small class="text-muted">ABSENT DAYS</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <h6 class="card-title fw-bold text-primary mb-4">
                                <i class="fas fa-percentage me-2"></i>Performance Metrics
                            </h6>
                            <div class="text-center py-3">
                                <h1 class="display-4 fw-bold 
                                    <?php echo $overall_stats['overall_attendance_rate'] >= 90 ? 'text-success' : 
                                        ($overall_stats['overall_attendance_rate'] >= 80 ? 'text-info' : 
                                        ($overall_stats['overall_attendance_rate'] >= 70 ? 'text-warning' : 'text-danger')); ?>">
                                    <?php echo $overall_stats['overall_attendance_rate']; ?>%
                                </h1>
                                <p class="text-muted mb-0">CAREER ATTENDANCE RATE</p>
                            </div>
                            <div class="progress" style="height: 8px;">
                                <div class="progress-bar 
                                    <?php echo $overall_stats['overall_attendance_rate'] >= 90 ? 'bg-success' : 
                                        ($overall_stats['overall_attendance_rate'] >= 80 ? 'bg-info' : 
                                        ($overall_stats['overall_attendance_rate'] >= 70 ? 'bg-warning' : 'bg-danger')); ?>" 
                                    style="width: <?php echo $overall_stats['overall_attendance_rate']; ?>%">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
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

        // Print attendance transcript
        function printAttendanceTranscript() {
            showLoading('Preparing attendance transcript for printing...');
            
            const element = document.getElementById('attendanceTranscript');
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
                    <title>Attendance Transcript - Print</title>
                    <style>
                        body {
                            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                            margin: 0;
                            padding: 20px;
                            color: #333;
                        }
                        .transcript-container {
                            background: white;
                            padding: 20px;
                        }
                        .printable-header {
                            text-align: center;
                            padding-bottom: 20px;
                            border-bottom: 3px solid #4361ee;
                            margin-bottom: 20px;
                        }
                        .school-name-print {
                            font-size: 24px;
                            font-weight: bold;
                            color: #4361ee;
                        }
                        .attendance-table {
                            width: 100%;
                            border-collapse: collapse;
                            margin: 20px 0;
                        }
                        .attendance-table th {
                            background: #f8f9fa;
                            color: #333;
                            padding: 10px;
                            border: 1px solid #ddd;
                        }
                        .attendance-table td {
                            padding: 10px;
                            border: 1px solid #ddd;
                        }
                        .status-badge {
                            padding: 5px 10px;
                            border-radius: 15px;
                            font-size: 12px;
                            font-weight: bold;
                        }
                        .status-present { background: #28a745; color: white; }
                        .status-absent { background: #dc3545; color: white; }
                        .status-late { background: #ffc107; color: #212529; }
                        .status-excused { background: #17a2b8; color: white; }
                        .attendance-footer {
                            background: #f8f9fa;
                            padding: 15px;
                            margin-top: 20px;
                            border-top: 1px solid #ddd;
                            font-weight: bold;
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

        // Generate PDF
        function generateAttendancePDF() {
            showLoading('Generating PDF attendance transcript...');
            
            const element = document.getElementById('attendanceTranscript');
            const options = {
                margin: [10, 10, 10, 10],
                filename: `Attendance_Transcript_<?php echo $student_code; ?>_<?php echo date('Y-m-d'); ?>.pdf`,
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { 
                    scale: 2,
                    useCORS: true
                },
                jsPDF: { 
                    unit: 'mm', 
                    format: 'a4', 
                    orientation: 'portrait' 
                }
            };
            
            // Temporarily hide print button
            const printBtn = element.querySelector('.print-section-btn');
            const originalDisplay = printBtn ? printBtn.style.display : '';
            if (printBtn) printBtn.style.display = 'none';
            
            html2pdf().set(options).from(element).save().then(() => {
                hideLoading();
                if (printBtn) printBtn.style.display = originalDisplay;
            }).catch((error) => {
                hideLoading();
                if (printBtn) printBtn.style.display = originalDisplay;
                alert('Error generating PDF: ' + error.message);
            });
        }

        // Initialize Chart.js
        document.addEventListener('DOMContentLoaded', function() {
            <?php if (count($monthly_data) > 0): ?>
                const monthlyData = <?php echo json_encode($monthly_data); ?>;
                const months = <?php echo json_encode($months); ?>;
                
                const monthLabels = [];
                const presentData = [];
                const absentData = [];
                const lateData = [];
                const excusedData = [];
                
                for (let i = 1; i <= 12; i++) {
                    monthLabels.push(months[i].substring(0, 3));
                    
                    if (monthlyData[i]) {
                        presentData.push(monthlyData[i].present);
                        absentData.push(monthlyData[i].absent);
                        lateData.push(monthlyData[i].late);
                        excusedData.push(monthlyData[i].excused);
                    } else {
                        presentData.push(0);
                        absentData.push(0);
                        lateData.push(0);
                        excusedData.push(0);
                    }
                }
                
                const ctx = document.getElementById('monthlyChart').getContext('2d');
                new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: monthLabels,
                        datasets: [
                            {
                                label: 'Present',
                                data: presentData,
                                backgroundColor: 'rgba(40, 167, 69, 0.8)',
                                borderColor: 'rgb(40, 167, 69)',
                                borderWidth: 1
                            },
                            {
                                label: 'Absent',
                                data: absentData,
                                backgroundColor: 'rgba(220, 53, 69, 0.8)',
                                borderColor: 'rgb(220, 53, 69)',
                                borderWidth: 1
                            },
                            {
                                label: 'Late',
                                data: lateData,
                                backgroundColor: 'rgba(255, 193, 7, 0.8)',
                                borderColor: 'rgb(255, 193, 7)',
                                borderWidth: 1
                            },
                            {
                                label: 'Excused',
                                data: excusedData,
                                backgroundColor: 'rgba(23, 162, 184, 0.8)',
                                borderColor: 'rgb(23, 162, 184)',
                                borderWidth: 1
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'top',
                                labels: {
                                    font: {
                                        family: 'Poppins',
                                        size: 12
                                    },
                                    padding: 20
                                }
                            },
                            tooltip: {
                                mode: 'index',
                                intersect: false
                            }
                        },
                        scales: {
                            x: {
                                stacked: true,
                                grid: {
                                    display: false
                                },
                                ticks: {
                                    font: {
                                        family: 'Roboto',
                                        size: 11
                                    }
                                }
                            },
                            y: {
                                stacked: true,
                                beginAtZero: true,
                                ticks: {
                                    font: {
                                        family: 'Roboto',
                                        size: 11
                                    }
                                },
                                grid: {
                                    color: 'rgba(0,0,0,0.05)'
                                }
                            }
                        },
                        interaction: {
                            intersect: false,
                            mode: 'index'
                        }
                    }
                });
            <?php endif; ?>
            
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
            
            // Keyboard shortcuts
            document.addEventListener('keydown', function(e) {
                // Ctrl + P to print
                if (e.ctrlKey && e.key === 'p') {
                    e.preventDefault();
                    printAttendanceTranscript();
                }
                // Ctrl + S to save as PDF
                if (e.ctrlKey && e.key === 's') {
                    e.preventDefault();
                    generateAttendancePDF();
                }
            });
        });
    </script>
</body>
</html>
<?php 
// Close all statements and connections
if (isset($all_years_stmt)) $all_years_stmt->close();
if (isset($current_class_stmt)) $current_class_stmt->close();
if (isset($any_class_stmt)) $any_class_stmt->close();
if (isset($subjects_stmt)) $subjects_stmt->close();
if (isset($summary_stmt)) $summary_stmt->close();
if (isset($monthly_stmt)) $monthly_stmt->close();
if (isset($details_stmt)) $details_stmt->close();
if (isset($overall_stats_stmt)) $overall_stats_stmt->close();

if (isset($conn)) {
    $conn->close();
}
?>