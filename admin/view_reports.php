<?php
// admin/view_reports.php - UPDATED with Dynamic Academic Year and Correct Calculations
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

// Function to determine current academic year
function getCurrentAcademicYear() {
    $current_month = date('n'); // 1-12
    $current_year = date('Y');
    
    // Academic year: Typically runs from September to August
    if ($current_month >= 9) {
        $start_year = $current_year;
        $end_year = $current_year + 1;
    } else {
        $start_year = $current_year - 1;
        $end_year = $current_year;
    }
    
    return $start_year . '-' . $end_year;
}

// Function to determine grade
function determineGrade($average) {
    if ($average >= 90) return 'A+';
    if ($average >= 80) return 'A';
    if ($average >= 70) return 'B+';
    if ($average >= 60) return 'B';
    if ($average >= 50) return 'C+';
    if ($average >= 40) return 'C';
    if ($average >= 30) return 'D';
    return 'F';
}

// Get available academic years from database
$years_query = mysqli_query($conn,
    "SELECT DISTINCT academic_year 
     FROM (
         SELECT academic_year FROM classes 
         UNION 
         SELECT academic_year FROM student_marks 
         UNION 
         SELECT academic_year FROM class_students
     ) AS years 
     WHERE academic_year IS NOT NULL AND academic_year != ''
     ORDER BY academic_year DESC"
);

$available_years = [];
while ($row = mysqli_fetch_assoc($years_query)) {
    $available_years[] = $row['academic_year'];
}

// If no years in database, create current and next year
if (empty($available_years)) {
    $current_year = date('Y');
    $available_years[] = ($current_year - 1) . '-' . $current_year;
    $available_years[] = $current_year . '-' . ($current_year + 1);
}

// Get selected parameters
$selected_year = isset($_GET['academic_year']) ? mysqli_real_escape_string($conn, $_GET['academic_year']) : 
                 ($available_years[0] ?? getCurrentAcademicYear());
$selected_class = isset($_GET['class_id']) ? intval($_GET['class_id']) : null;
$selected_semester = isset($_GET['semester']) ? mysqli_real_escape_string($conn, $_GET['semester']) : 'Semester 1';

// Get all classes for selected academic year
$classes_query = mysqli_query($conn,
    "SELECT c.class_id, c.class_name, c.grade, c.stream, 
            t.first_name, t.last_name
     FROM classes c
     LEFT JOIN teachers t ON c.class_teacher_id = t.teacher_id
     WHERE c.academic_year = '$selected_year'
     ORDER BY c.grade, c.class_name"
);

$classes = [];
while ($row = mysqli_fetch_assoc($classes_query)) {
    $classes[] = $row;
}

$reports = [];
$class_info = null;
$students_data = [];

if ($selected_class) {
    // Get class information
    $class_info_result = mysqli_query($conn,
        "SELECT c.*, t.first_name, t.last_name 
         FROM classes c
         LEFT JOIN teachers t ON c.class_teacher_id = t.teacher_id
         WHERE c.class_id = $selected_class 
         AND c.academic_year = '$selected_year'"
    );
    
    if ($class_info_result && mysqli_num_rows($class_info_result) > 0) {
        $class_info = mysqli_fetch_assoc($class_info_result);
        
        // Get students in this class
        $students_query = mysqli_query($conn,
            "SELECT s.student_id, s.student_code, s.first_name, s.last_name
             FROM class_students cs
             JOIN students s ON cs.student_id = s.student_id
             WHERE cs.class_id = $selected_class 
             AND cs.academic_year = '$selected_year'
             AND cs.enrollment_status = 'Active'
             ORDER BY s.first_name, s.last_name"
        );
        
        if ($students_query) {
            while ($student = mysqli_fetch_assoc($students_query)) {
                $student_id = $student['student_id'];
                
                // Get marks for this student
                $marks_query = mysqli_query($conn,
                    "SELECT sm.*, s.subject_name, s.subject_code
                     FROM student_marks sm
                     JOIN subjects s ON sm.subject_id = s.subject_id
                     WHERE sm.student_id = $student_id
                     AND sm.class_id = $selected_class
                     AND sm.semester = '$selected_semester'
                     AND sm.academic_year = '$selected_year'
                     AND (sm.assignment IS NOT NULL OR sm.midterm IS NOT NULL OR sm.final IS NOT NULL)"
                );
                
                $course_totals = [];
                $subjects_with_marks = 0;
                $subject_details = [];
                
                if ($marks_query && mysqli_num_rows($marks_query) > 0) {
                    while ($mark = mysqli_fetch_assoc($marks_query)) {
                        $assignment = $mark['assignment'] ?? 0;
                        $midterm = $mark['midterm'] ?? 0;
                        $final = $mark['final'] ?? 0;
                        $course_total = $assignment + $midterm + $final;
                        
                        // Cap at 100% per course
                        $course_total = min($course_total, 100);
                        
                        $course_totals[] = $course_total;
                        $subjects_with_marks++;
                        
                        $subject_details[] = [
                            'subject_name' => $mark['subject_name'],
                            'assignment' => $assignment,
                            'midterm' => $midterm,
                            'final' => $final,
                            'total' => $course_total
                        ];
                    }
                }
                
                // Calculate average
                $average = 0;
                if ($subjects_with_marks > 0) {
                    $sum_of_totals = array_sum($course_totals);
                    $average = round($sum_of_totals / $subjects_with_marks, 2);
                }
                
                // Determine grade
                $grade = determineGrade($average);
                
                $reports[] = [
                    'student_id' => $student['student_id'],
                    'student_code' => $student['student_code'],
                    'full_name' => $student['first_name'] . ' ' . $student['last_name'],
                    'average' => $average,
                    'grade' => $grade,
                    'subjects_with_marks' => $subjects_with_marks,
                    'subject_details' => $subject_details,
                    'total_marks' => $subjects_with_marks > 0 ? array_sum($course_totals) : 0
                ];
            }
            
            // Sort by average (descending)
            usort($reports, function($a, $b) {
                return $b['average'] <=> $a['average'];
            });
            
            // Add ranks (handle ties)
            $rank = 1;
            $last_average = null;
            $actual_rank = 1;
            
            foreach ($reports as $index => &$report) {
                $current_average = $report['average'];
                
                if ($last_average !== null && abs($current_average - $last_average) > 0.01) {
                    $actual_rank = $index + 1;
                }
                
                $report['rank'] = $actual_rank;
                $last_average = $current_average;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Reports & Rankings - Greenfield School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .rank-1 { background-color: #fff3cd !important; }
        .rank-2 { background-color: #e2e3e5 !important; }
        .rank-3 { background-color: #f8d7da !important; }
        .rank-badge {
            display: inline-block;
            width: 30px;
            height: 30px;
            line-height: 30px;
            border-radius: 50%;
            text-align: center;
            font-weight: bold;
            color: white;
        }
        .rank-badge-1 { background: linear-gradient(135deg, #FFD700 0%, #FFA500 100%); color: #000; }
        .rank-badge-2 { background: linear-gradient(135deg, #C0C0C0 0%, #808080 100%); color: #000; }
        .rank-badge-3 { background: linear-gradient(135deg, #CD7F32 0%, #8B4513 100%); color: white; }
        .rank-badge-other { background-color: #6c757d; color: white; }
        
        .card-stat {
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            color: white;
            margin-bottom: 15px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .stat-1 { background: linear-gradient(135deg, #007bff 0%, #0056b3 100%); }
        .stat-2 { background: linear-gradient(135deg, #28a745 0%, #1e7e34 100%); }
        .stat-3 { background: linear-gradient(135deg, #17a2b8 0%, #117a8b 100%); }
        .stat-4 { background: linear-gradient(135deg, #6c757d 0%, #495057 100%); }
        
        .calculation-note {
            background-color: #e3f2fd;
            border-radius: 5px;
            padding: 10px;
            margin: 10px 0;
            border-left: 4px solid #2196f3;
        }
        
        .grade-A { color: #28a745; font-weight: bold; }
        .grade-B { color: #17a2b8; font-weight: bold; }
        .grade-C { color: #ffc107; font-weight: bold; }
        .grade-D { color: #fd7e14; font-weight: bold; }
        .grade-F { color: #dc3545; font-weight: bold; }
        
        .table-hover tbody tr:hover {
            background-color: rgba(0, 123, 255, 0.1);
        }
        
        .subject-details {
            background-color: #f8f9fa;
            padding: 10px;
            border-radius: 5px;
            margin-top: 5px;
            display: none;
        }
        
        .subject-details.show {
            display: block;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px;
            background-color: #f8f9fa;
            border-radius: 10px;
            margin: 20px 0;
        }
        
        .empty-state i {
            font-size: 4rem;
            color: #6c757d;
            margin-bottom: 20px;
        }
        
        .info-box {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            margin-bottom: 20px;
            border-left: 4px solid #007bff;
        }
        
        @media print {
            .no-print { display: none !important; }
            .card-stat { break-inside: avoid; }
            table { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0"><i class="fas fa-chart-bar me-2"></i> Student Reports & Rankings</h4>
                    </div>
                    <div class="card-body">
                        <!-- Filter Form -->
                        <div class="row mb-4">
                            <div class="col-md-12">
                                <form method="GET" action="" class="row">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label fw-bold"><i class="fas fa-calendar me-2"></i> Academic Year</label>
                                        <select class="form-control" name="academic_year" id="academic_year" required onchange="this.form.submit()">
                                            <option value="">Select Academic Year</option>
                                            <?php foreach($available_years as $year): 
                                                $selected = $selected_year == $year ? 'selected' : '';
                                            ?>
                                            <option value="<?php echo $year; ?>" <?php echo $selected; ?>>
                                                <?php echo $year; ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label fw-bold"><i class="fas fa-users me-2"></i> Select Class</label>
                                        <select class="form-control" name="class_id" id="class_id" required onchange="this.form.submit()">
                                            <option value="">Select Class</option>
                                            <?php if (!empty($classes)): ?>
                                                <?php foreach($classes as $class): 
                                                    $selected = $selected_class == $class['class_id'] ? 'selected' : '';
                                                    $stream_text = $class['stream'] != 'None' ? ' (' . $class['stream'] . ')' : '';
                                                ?>
                                                <option value="<?php echo $class['class_id']; ?>" <?php echo $selected; ?>>
                                                    <?php echo htmlspecialchars($class['class_name'] . ' - Grade ' . $class['grade'] . $stream_text); ?>
                                                </option>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <option value="" disabled>No classes found for <?php echo $selected_year; ?></option>
                                            <?php endif; ?>
                                        </select>
                                    </div>
                                    
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label fw-bold"><i class="fas fa-calendar-alt me-2"></i> Select Semester</label>
                                        <select class="form-control" name="semester" id="semester" required onchange="this.form.submit()">
                                            <option value="Semester 1" <?php echo $selected_semester == 'Semester 1' ? 'selected' : ''; ?>>Semester 1</option>
                                            <option value="Semester 2" <?php echo $selected_semester == 'Semester 2' ? 'selected' : ''; ?>>Semester 2</option>
                                        </select>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                        <?php if ($selected_class && $class_info): ?>
                            <?php if (count($reports) > 0): ?>
                                <!-- Class Information -->
                                <div class="info-box mb-4">
                                    <h5><i class="fas fa-school me-2"></i> Class Information</h5>
                                    <div class="row mt-2">
                                        <div class="col-md-3">
                                            <strong><i class="fas fa-users-class me-1"></i> Class:</strong> <?php echo htmlspecialchars($class_info['class_name']); ?>
                                        </div>
                                        <div class="col-md-2">
                                            <strong><i class="fas fa-graduation-cap me-1"></i> Grade:</strong> <?php echo $class_info['grade']; ?>
                                        </div>
                                        <div class="col-md-2">
                                            <strong><i class="fas fa-stream me-1"></i> Stream:</strong> <?php echo $class_info['stream'] != 'None' ? $class_info['stream'] : 'N/A'; ?>
                                        </div>
                                        <div class="col-md-2">
                                            <strong><i class="fas fa-calendar-alt me-1"></i> Semester:</strong> <?php echo $selected_semester; ?>
                                        </div>
                                        <div class="col-md-3">
                                            <strong><i class="fas fa-calendar me-1"></i> Academic Year:</strong> <?php echo $selected_year; ?>
                                        </div>
                                    </div>
                                    <?php if (!empty($class_info['first_name'])): ?>
                                    <div class="row mt-2">
                                        <div class="col-md-12">
                                            <strong><i class="fas fa-chalkboard-teacher me-1"></i> Class Teacher:</strong> 
                                            <?php echo htmlspecialchars($class_info['first_name'] . ' ' . $class_info['last_name']); ?>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Calculation Explanation -->
                                <div class="calculation-note mb-4">
                                    <h6><i class="fas fa-calculator me-2"></i> How Average is Calculated:</h6>
                                    <p><strong>For each subject:</strong> Total Score = Assignment + Midterm + Final (capped at 100)<br>
                                    <strong>Student Average:</strong> (Sum of all Subject Totals) ÷ (Number of Subjects)</p>
                                </div>
                                
                                <!-- Statistics Cards -->
                                <?php 
                                // Calculate statistics
                                $total_students = count($reports);
                                $top_student = $reports[0];
                                $sum_averages = 0;
                                $passed_students = 0;
                                $students_with_marks = 0;
                                
                                foreach ($reports as $report) {
                                    $sum_averages += $report['average'];
                                    if ($report['average'] >= 40) { // Pass mark is 40%
                                        $passed_students++;
                                    }
                                    if ($report['subjects_with_marks'] > 0) {
                                        $students_with_marks++;
                                    }
                                }
                                
                                $class_average = $total_students > 0 ? round($sum_averages / $total_students, 2) : 0;
                                $pass_rate = $total_students > 0 ? round(($passed_students / $total_students) * 100, 2) : 0;
                                ?>
                                
                                <div class="row mb-4">
                                    <div class="col-md-3">
                                        <div class="card-stat stat-1">
                                            <h6><i class="fas fa-trophy"></i> Top Student</h6>
                                            <h2><?php echo $top_student['average']; ?>%</h2>
                                            <p class="mb-0"><?php echo htmlspecialchars($top_student['full_name']); ?></p>
                                            <small>Rank: #<?php echo $top_student['rank']; ?></small>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-3">
                                        <div class="card-stat stat-2">
                                            <h6><i class="fas fa-chart-line"></i> Class Average</h6>
                                            <h2><?php echo $class_average; ?>%</h2>
                                            <p class="mb-0">
                                                <span class="grade-<?php echo determineGrade($class_average)[0]; ?>">
                                                    <?php echo determineGrade($class_average); ?>
                                                </span>
                                            </p>
                                            <small><?php echo $students_with_marks; ?> students with marks</small>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-3">
                                        <div class="card-stat stat-3">
                                            <h6><i class="fas fa-check-circle"></i> Pass Rate</h6>
                                            <h2><?php echo $pass_rate; ?>%</h2>
                                            <p class="mb-0"><?php echo $passed_students; ?> of <?php echo $total_students; ?> students</p>
                                            <small>Pass Mark: 40%</small>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-3">
                                        <div class="card-stat stat-4">
                                            <h6><i class="fas fa-user-friends"></i> Total Students</h6>
                                            <h2><?php echo $total_students; ?></h2>
                                            <p class="mb-0">Active students in class</p>
                                            <small>With academic records</small>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Main Rankings Table -->
                                <div class="table-responsive">
                                    <table class="table table-hover table-striped">
                                        <thead class="table-dark">
                                            <tr>
                                                <th width="80">Rank</th>
                                                <th width="120">Student Code</th>
                                                <th>Full Name</th>
                                                <th width="120">Average Score</th>
                                                <th width="80">Grade</th>
                                                <th width="120">Total Marks</th>
                                                <th width="120">Subjects</th>
                                                <th width="100" class="no-print">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($reports as $report): 
                                                $grade_class = 'grade-' . $report['grade'][0];
                                            ?>
                                            <tr class="<?php echo $report['rank'] <= 3 ? 'rank-' . $report['rank'] : ''; ?>">
                                                <td>
                                                    <?php if ($report['rank'] <= 3): ?>
                                                    <div class="rank-badge rank-badge-<?php echo $report['rank']; ?>">
                                                        <?php echo $report['rank']; ?>
                                                    </div>
                                                    <?php else: ?>
                                                    <div class="rank-badge rank-badge-other">
                                                        <?php echo $report['rank']; ?>
                                                    </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <code><?php echo htmlspecialchars($report['student_code']); ?></code>
                                                </td>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($report['full_name']); ?></strong>
                                                </td>
                                                <td class="<?php echo $grade_class; ?>">
                                                    <strong style="font-size: 1.2em;"><?php echo $report['average']; ?>%</strong>
                                                </td>
                                                <td>
                                                    <span class="badge <?php echo $grade_class; ?> p-2">
                                                        <?php echo $report['grade']; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <small class="text-muted">Out of <?php echo $report['subjects_with_marks'] * 100; ?></small><br>
                                                    <strong><?php echo $report['total_marks']; ?></strong>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info">
                                                        <?php echo $report['subjects_with_marks']; ?> Subjects
                                                    </span>
                                                </td>
                                                <td class="no-print">
                                                    <button type="button" class="btn btn-sm btn-outline-primary view-subjects" 
                                                            data-student-id="<?php echo $report['student_id']; ?>"
                                                            data-student-name="<?php echo htmlspecialchars($report['full_name']); ?>">
                                                        <i class="fas fa-eye"></i> View
                                                    </button>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                
                                <!-- Export Buttons -->
                                <div class="mt-4 text-center no-print">
                                    <button class="btn btn-success" onclick="window.print()">
                                        <i class="fas fa-print me-2"></i> Print Report
                                    </button>
                                    <button class="btn btn-info" onclick="exportToExcel()">
                                        <i class="fas fa-file-excel me-2"></i> Export to Excel
                                    </button>
                                </div>
                                
                            <?php else: ?>
                                <!-- Empty State -->
                                <div class="empty-state">
                                    <i class="fas fa-chart-line"></i>
                                    <h4>No Marks Recorded Yet</h4>
                                    <p class="text-muted mb-3">
                                        There are no marks recorded for 
                                        <strong><?php echo $selected_semester; ?></strong> in 
                                        <strong><?php echo $selected_year; ?></strong> for class 
                                        <strong><?php echo htmlspecialchars($class_info['class_name']); ?></strong>.
                                    </p>
                                    
                                    <div class="alert alert-info mt-3">
                                        <h6><i class="fas fa-info-circle me-2"></i> Class Information:</h6>
                                        <div class="row mt-2">
                                            <div class="col-md-3">
                                                <strong>Class:</strong> <?php echo htmlspecialchars($class_info['class_name']); ?>
                                            </div>
                                            <div class="col-md-3">
                                                <strong>Grade:</strong> <?php echo $class_info['grade']; ?>
                                            </div>
                                            <div class="col-md-3">
                                                <strong>Stream:</strong> <?php echo $class_info['stream'] != 'None' ? $class_info['stream'] : 'N/A'; ?>
                                            </div>
                                            <div class="col-md-3">
                                                <strong>Year:</strong> <?php echo $selected_year; ?>
                                            </div>
                                        </div>
                                        <?php if (!empty($class_info['first_name'])): ?>
                                        <div class="row mt-2">
                                            <div class="col-md-12">
                                                <strong>Class Teacher:</strong> <?php echo htmlspecialchars($class_info['first_name'] . ' ' . $class_info['last_name']); ?>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <p class="mt-4">
                                        <strong>Available academic years with data:</strong><br>
                                        <?php echo implode(', ', $available_years); ?>
                                    </p>
                                    
                                    <p class="mt-3">
                                        <a href="../teacher/index.php" class="btn btn-primary">
                                            <i class="fas fa-chalkboard-teacher me-2"></i> Go to Teacher Portal to Add Marks
                                        </a>
                                        <a href="enroll_students.php" class="btn btn-success">
                                            <i class="fas fa-user-plus me-2"></i> Enroll Students
                                        </a>
                                    </p>
                                </div>
                            <?php endif; ?>
                        <?php elseif ($selected_class): ?>
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-circle me-2"></i>
                                Class not found for <?php echo $selected_year; ?>.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Subject Details Modal -->
    <div class="modal fade" id="subjectModal" tabindex="-1" aria-labelledby="subjectModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="subjectModalLabel">Subject Details</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="subjectModalBody">
                    Loading subject details...
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // View subject details
        document.addEventListener('DOMContentLoaded', function() {
            const viewButtons = document.querySelectorAll('.view-subjects');
            const modal = new bootstrap.Modal(document.getElementById('subjectModal'));
            
            viewButtons.forEach(button => {
                button.addEventListener('click', function() {
                    const studentId = this.getAttribute('data-student-id');
                    const studentName = this.getAttribute('data-student-name');
                    
                    document.getElementById('subjectModalLabel').textContent = 'Subject Details - ' + studentName;
                    
                    // Show loading
                    document.getElementById('subjectModalBody').innerHTML = `
                        <div class="text-center py-4">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2">Loading subject details...</p>
                        </div>
                    `;
                    
                    // Load subject details via AJAX
                    fetch(`get_student_subjects.php?student_id=${studentId}&academic_year=<?php echo $selected_year; ?>&semester=<?php echo $selected_semester; ?>&class_id=<?php echo $selected_class; ?>`)
                        .then(response => response.text())
                        .then(data => {
                            document.getElementById('subjectModalBody').innerHTML = data;
                        })
                        .catch(error => {
                            document.getElementById('subjectModalBody').innerHTML = `
                                <div class="alert alert-danger">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    Error loading subject details. Please try again.
                                </div>
                            `;
                        });
                    
                    modal.show();
                });
            });
        });
        
        // Export to Excel
        function exportToExcel() {
            // Create CSV content
            let csvContent = "data:text/csv;charset=utf-8,";
            csvContent += "Rank,Student Code,Full Name,Average Score,Grade,Total Marks,Subjects\n";
            
            <?php foreach ($reports as $report): ?>
            csvContent += "<?php echo $report['rank']; ?>,<?php echo $report['student_code']; ?>,<?php echo htmlspecialchars($report['full_name']); ?>,<?php echo $report['average']; ?>%,<?php echo $report['grade']; ?>,<?php echo $report['total_marks']; ?>,<?php echo $report['subjects_with_marks']; ?>\n";
            <?php endforeach; ?>
            
            // Create download link
            const encodedUri = encodeURI(csvContent);
            const link = document.createElement("a");
            link.setAttribute("href", encodedUri);
            link.setAttribute("download", "student_report_<?php echo $class_info['class_name'] ?? ''; ?>_<?php echo $selected_year; ?>_<?php echo $selected_semester; ?>.csv");
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }
    </script>
</body>
</html>
<?php mysqli_close($conn); ?>