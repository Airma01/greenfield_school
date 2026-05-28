<?php
// teacher/enter_marks.php - FIXED FOR BOTH CLASS_TEACHER AND SUBJECT_TEACHER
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

// Get selected academic year from URL or session
$current_year = isset($_GET['academic_year']) ? $_GET['academic_year'] : 
               (isset($_SESSION['current_academic_year']) ? $_SESSION['current_academic_year'] : '2024-2025');

// Save in session for consistency
$_SESSION['current_academic_year'] = $current_year;

// Get ALL academic years this teacher is assigned to (from both roles)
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
if ($academic_years_query) {
    while($row = mysqli_fetch_assoc($academic_years_query)) {
        $academic_years[] = $row['academic_year'];
    }
}

// If teacher has no assignments yet, show default year
if (empty($academic_years)) {
    $academic_years = ['2024-2025'];
    $current_year = '2024-2025';
}

// Check if current year exists in teacher's assignments
if (!in_array($current_year, $academic_years)) {
    $current_year = $academic_years[0];
    $_SESSION['current_academic_year'] = $current_year;
    header("Location: enter_marks.php?academic_year=" . $current_year);
    exit();
}

$error = '';
$success = '';

// Get teacher's assigned classes for CURRENT year (from BOTH roles)
$classes_query = mysqli_query($conn,
    "(SELECT DISTINCT c.class_id, c.class_name, c.grade, c.stream, 'class_teacher' as role
      FROM class_teachers ct
      JOIN classes c ON ct.class_id = c.class_id
      WHERE ct.teacher_id = $teacher_id 
      AND ct.academic_year = '$current_year')
     UNION
     (SELECT DISTINCT c.class_id, c.class_name, c.grade, c.stream, 'subject_teacher' as role
      FROM class_subjects cs
      JOIN classes c ON cs.class_id = c.class_id
      WHERE cs.teacher_id = $teacher_id 
      AND cs.academic_year = '$current_year')
     ORDER BY grade, class_name"
);

$selected_class_id = isset($_GET['class_id']) ? intval($_GET['class_id']) : null;
$selected_subject_id = isset($_GET['subject_id']) ? intval($_GET['subject_id']) : null;
$selected_semester = isset($_GET['semester']) ? $_GET['semester'] : 'Semester 1';
$students = [];
$subject_info = null;
$class_info = null;
$cumulative_data = [];
$subjects_list = [];

if ($selected_class_id && $selected_subject_id) {
    // Verify teacher has access to this class-subject combination in CURRENT year
    // Check BOTH class_teachers AND class_subjects
    $verify_query = mysqli_query($conn,
        "(SELECT class_id FROM class_teachers 
          WHERE teacher_id = $teacher_id 
          AND class_id = $selected_class_id 
          AND academic_year = '$current_year')
         UNION
         (SELECT class_id FROM class_subjects 
          WHERE teacher_id = $teacher_id 
          AND class_id = $selected_class_id 
          AND subject_id = $selected_subject_id
          AND academic_year = '$current_year')"
    );
    
    if (!$verify_query || mysqli_num_rows($verify_query) == 0) {
        $error = "You are not assigned to teach this subject in this class for academic year $current_year.";
        $selected_class_id = $selected_subject_id = null;
    } else {
        // Get all subjects for this class that teacher is assigned to in CURRENT year
        $subjects_list_query = mysqli_query($conn,
            "SELECT DISTINCT s.subject_id, s.subject_name, s.subject_code,
                    CASE 
                        WHEN cs.teacher_id = $teacher_id THEN 'Assigned to you'
                        WHEN ct.teacher_id = $teacher_id THEN 'As class teacher'
                        ELSE 'Not assigned'
                    END as assignment_status
             FROM subjects s
             LEFT JOIN class_subjects cs ON s.subject_id = cs.subject_id 
                AND cs.class_id = $selected_class_id
                AND cs.academic_year = '$current_year'
                AND cs.teacher_id = $teacher_id
             LEFT JOIN class_teachers ct ON ct.class_id = $selected_class_id
                AND ct.academic_year = '$current_year'
                AND ct.teacher_id = $teacher_id
             WHERE EXISTS (
                 SELECT 1 FROM class_subjects cs2 
                 WHERE cs2.class_id = $selected_class_id 
                 AND cs2.subject_id = s.subject_id
                 AND cs2.academic_year = '$current_year'
             )
             ORDER BY s.subject_name"
        );
        
        if ($subjects_list_query) {
            while ($subject = mysqli_fetch_assoc($subjects_list_query)) {
                $subjects_list[] = $subject;
            }
        }
        
        // Get subject information
        $subject_query = mysqli_query($conn,
            "SELECT subject_name, subject_code FROM subjects WHERE subject_id = $selected_subject_id"
        );
        if ($subject_query) {
            $subject_info = mysqli_fetch_assoc($subject_query);
        }
        
        // Get class information
        $class_query = mysqli_query($conn,
            "SELECT class_name, grade, stream FROM classes WHERE class_id = $selected_class_id"
        );
        if ($class_query) {
            $class_info = mysqli_fetch_assoc($class_query);
        }
        
        // Get students in this class for CURRENT year
        $students_query = mysqli_query($conn,
            "SELECT s.student_id, s.student_code, s.first_name, s.last_name
             FROM class_students cs
             JOIN students s ON cs.student_id = s.student_id
             WHERE cs.class_id = $selected_class_id 
             AND cs.academic_year = '$current_year'
             AND cs.enrollment_status = 'Active'
             ORDER BY s.first_name"
        );
        
        if ($students_query) {
            while ($student = mysqli_fetch_assoc($students_query)) {
                // Check if marks already exist
                $marks_query = mysqli_query($conn,
                    "SELECT assignment, midterm, final, remarks 
                     FROM student_marks 
                     WHERE student_id = {$student['student_id']} 
                     AND subject_id = $selected_subject_id 
                     AND class_id = $selected_class_id
                     AND semester = '$selected_semester'
                     AND academic_year = '$current_year'"
                );
                
                $assignment = null;
                $midterm = null;
                $final = null;
                $remarks = '';
                
                if ($marks_query && mysqli_num_rows($marks_query) > 0) {
                    $marks = mysqli_fetch_assoc($marks_query);
                    $assignment = $marks['assignment'];
                    $midterm = $marks['midterm'];
                    $final = $marks['final'];
                    $remarks = $marks['remarks'];
                }
                
                $students[] = [
                    'student_id' => $student['student_id'],
                    'student_code' => $student['student_code'],
                    'full_name' => $student['first_name'] . ' ' . $student['last_name'],
                    'assignment' => $assignment,
                    'midterm' => $midterm,
                    'final' => $final,
                    'remarks' => $remarks
                ];
            }
        }
        
        // Get cumulative data for this subject (both semesters)
        $cumulative_query = mysqli_query($conn,
            "SELECT sm.student_id, 
                    AVG(COALESCE(sm.assignment, 0) + COALESCE(sm.midterm, 0) + COALESCE(sm.final, 0)) as cumulative_avg,
                    COUNT(sm.semester) as semesters_count
             FROM student_marks sm
             WHERE sm.subject_id = $selected_subject_id 
             AND sm.class_id = $selected_class_id
             AND sm.academic_year = '$current_year'
             GROUP BY sm.student_id"
        );
        
        if ($cumulative_query) {
            while ($row = mysqli_fetch_assoc($cumulative_query)) {
                $cumulative_data[$row['student_id']] = [
                    'cumulative_avg' => round($row['cumulative_avg'], 2),
                    'semesters_count' => $row['semesters_count']
                ];
            }
        }
    }
} elseif ($selected_class_id) {
    // Get subjects for dropdown
    $subjects_list_query = mysqli_query($conn,
        "SELECT DISTINCT s.subject_id, s.subject_name, s.subject_code,
                CASE 
                    WHEN cs.teacher_id = $teacher_id THEN 'Assigned to you'
                    WHEN ct.teacher_id = $teacher_id THEN 'As class teacher'
                    ELSE 'Not assigned'
                END as assignment_status
         FROM subjects s
         LEFT JOIN class_subjects cs ON s.subject_id = cs.subject_id 
            AND cs.class_id = $selected_class_id
            AND cs.academic_year = '$current_year'
            AND cs.teacher_id = $teacher_id
         LEFT JOIN class_teachers ct ON ct.class_id = $selected_class_id
            AND ct.academic_year = '$current_year'
            AND ct.teacher_id = $teacher_id
         WHERE EXISTS (
             SELECT 1 FROM class_subjects cs2 
             WHERE cs2.class_id = $selected_class_id 
             AND cs2.subject_id = s.subject_id
             AND cs2.academic_year = '$current_year'
         )
         ORDER BY s.subject_name"
    );
    
    if ($subjects_list_query) {
        while ($subject = mysqli_fetch_assoc($subjects_list_query)) {
            $subjects_list[] = $subject;
        }
    }
}

// Handle marks submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_marks'])) {
    $class_id = intval($_POST['class_id']);
    $subject_id = intval($_POST['subject_id']);
    $semester = mysqli_real_escape_string($conn, $_POST['semester']);
    $academic_year = mysqli_real_escape_string($conn, $_POST['academic_year']);
    
    // Verify teacher access (BOTH roles) for THIS academic year
    $verify_query = mysqli_query($conn,
        "(SELECT class_id FROM class_teachers 
          WHERE teacher_id = $teacher_id 
          AND class_id = $class_id 
          AND academic_year = '$academic_year')
         UNION
         (SELECT class_id FROM class_subjects 
          WHERE teacher_id = $teacher_id 
          AND class_id = $class_id 
          AND subject_id = $subject_id
          AND academic_year = '$academic_year')"
    );
    
    if ($verify_query && mysqli_num_rows($verify_query) > 0) {
        $success_count = 0;
        $error_count = 0;
        
        if (isset($_POST['marks'])) {
            foreach ($_POST['marks'] as $student_id => $mark_data) {
                $student_id = intval($student_id);
                $assignment = isset($mark_data['assignment']) && $mark_data['assignment'] !== '' ? floatval($mark_data['assignment']) : null;
                $midterm = isset($mark_data['midterm']) && $mark_data['midterm'] !== '' ? floatval($mark_data['midterm']) : null;
                $final = isset($mark_data['final']) && $mark_data['final'] !== '' ? floatval($mark_data['final']) : null;
                $remarks = isset($mark_data['remarks']) ? mysqli_real_escape_string($conn, $mark_data['remarks']) : '';
                
                // Validate marks (0-100)
                $valid = true;
                if ($assignment !== null && ($assignment < 0 || $assignment > 100)) {
                    $valid = false;
                }
                if ($midterm !== null && ($midterm < 0 || $midterm > 100)) {
                    $valid = false;
                }
                if ($final !== null && ($final < 0 || $final > 100)) {
                    $valid = false;
                }
                
                if (!$valid) {
                    $error_count++;
                    continue;
                }
                
                // Check if marks already exist
                $check_query = mysqli_query($conn,
                    "SELECT mark_id FROM student_marks 
                     WHERE student_id = $student_id 
                     AND subject_id = $subject_id 
                     AND class_id = $class_id
                     AND semester = '$semester'
                     AND academic_year = '$academic_year'"
                );
                
                if ($check_query && mysqli_num_rows($check_query) > 0) {
                    // Update existing
                    $assignment_sql = $assignment !== null ? $assignment : 'NULL';
                    $midterm_sql = $midterm !== null ? $midterm : 'NULL';
                    $final_sql = $final !== null ? $final : 'NULL';
                    
                    $sql = "UPDATE student_marks 
                            SET assignment = $assignment_sql,
                                midterm = $midterm_sql,
                                final = $final_sql,
                                remarks = '$remarks',
                                entered_by = $teacher_id,
                                entered_date = NOW()
                            WHERE student_id = $student_id 
                            AND subject_id = $subject_id 
                            AND class_id = $class_id
                            AND semester = '$semester'
                            AND academic_year = '$academic_year'";
                } else {
                    // Insert new
                    $assignment_sql = $assignment !== null ? $assignment : 'NULL';
                    $midterm_sql = $midterm !== null ? $midterm : 'NULL';
                    $final_sql = $final !== null ? $final : 'NULL';
                    
                    $sql = "INSERT INTO student_marks 
                            (student_id, subject_id, class_id, semester, 
                             assignment, midterm, final, academic_year, 
                             entered_by, remarks) 
                            VALUES ($student_id, $subject_id, $class_id, '$semester',
                                    $assignment_sql, $midterm_sql, $final_sql,
                                    '$academic_year', $teacher_id, '$remarks')";
                }
                
                if (mysqli_query($conn, $sql)) {
                    $success_count++;
                } else {
                    $error_count++;
                }
            }
            
            if ($error_count == 0) {
                $success = "Marks recorded successfully for $success_count students for $academic_year.";
            } else {
                $error = "Marks recorded for $success_count students, but $error_count failed for $academic_year.";
            }
        } else {
            $error = "No marks data submitted.";
        }
    } else {
        $error = "Unauthorized access to this class/subject for academic year $academic_year.";
    }
    
    // Refresh page
    header("Location: enter_marks.php?academic_year=$academic_year&class_id=$class_id&subject_id=$subject_id&semester=$semester");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enter Marks - School System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body {
            background: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .academic-year-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .card-header {
            background: linear-gradient(135deg, #4361ee 0%, #3a0ca3 100%);
            color: white;
            border-radius: 10px 10px 0 0 !important;
            padding: 15px 20px;
        }
        .year-badge {
            background: rgba(255,255,255,0.2);
            padding: 5px 15px;
            border-radius: 20px;
            margin: 0 5px;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-block;
            text-decoration: none;
            color: white;
        }
        .year-badge:hover, .year-badge.active {
            background: rgba(255,255,255,0.4);
            transform: scale(1.05);
            text-decoration: none;
            color: white;
        }
        .subject-header {
            background: linear-gradient(135deg, #4cc9f0 0%, #4895ef 100%);
            color: white;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .mark-input {
            width: 100px;
            text-align: center;
            font-weight: bold;
        }
        .total-cell {
            font-weight: bold;
            font-size: 1.1em;
        }
        .cumulative-cell {
            background-color: #f8f9fa;
            font-weight: bold;
        }
        .summary-box {
            background: white;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
            margin-top: 20px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        .table-hover tbody tr:hover {
            background-color: rgba(67, 97, 238, 0.05);
        }
        .badge-assigned {
            background: linear-gradient(135deg, #4cc9f0 0%, #4895ef 100%);
        }
        .badge-class-teacher {
            background: linear-gradient(135deg, #7209b7 0%, #3a0ca3 100%);
        }
        .teacher-role-badge {
            font-size: 0.7em;
            margin-left: 5px;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-chalkboard-teacher me-2"></i> Teacher Portal
            </a>
            <div class="navbar-nav ms-auto">
                <div class="dropdown me-3">
                    <button class="btn btn-light dropdown-toggle" type="button" id="yearDropdown" data-bs-toggle="dropdown">
                        <i class="fas fa-calendar-alt me-1"></i> <?php echo $current_year; ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <?php foreach ($academic_years as $year): ?>
                            <li>
                                <a class="dropdown-item <?php echo ($year == $current_year) ? 'active' : ''; ?>" 
                                   href="enter_marks.php?academic_year=<?php echo $year; ?>">
                                    <?php echo $year; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <a class="btn btn-light btn-sm me-2" href="dashboard.php?academic_year=<?php echo $current_year; ?>">
                    <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                </a>
                <a class="btn btn-outline-light btn-sm" href="../auth/logout.php">
                    <i class="fas fa-sign-out-alt me-1"></i> Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="container">
        <!-- Academic Year Header -->
        <div class="academic-year-header">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h4 class="mb-2"><i class="fas fa-edit me-2"></i> Enter Student Marks</h4>
                    <p class="mb-0">Academic Year: <strong><?php echo $current_year; ?></strong></p>
                </div>
                <div class="col-md-6 text-end">
                    <div class="d-flex flex-wrap justify-content-end">
                        <?php foreach ($academic_years as $year): ?>
                            <a href="enter_marks.php?academic_year=<?php echo $year; ?>" 
                               class="year-badge mb-1 <?php echo ($year == $current_year) ? 'active' : ''; ?>">
                                <?php echo $year; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header">
                        <h4 class="mb-0"><i class="fas fa-edit me-2"></i> Enter Student Marks for <?php echo $current_year; ?></h4>
                        <p class="mb-0 mt-1 small">You can enter marks for classes where you are either class teacher or assigned subject teacher</p>
                    </div>
                    <div class="card-body">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="fas fa-exclamation-circle me-2"></i>
                                <?php echo $error; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="fas fa-check-circle me-2"></i>
                                <?php echo $success; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Class and Subject Selection Form -->
                        <form method="GET" action="" class="row mb-4">
                            <input type="hidden" name="academic_year" value="<?php echo $current_year; ?>">
                            
                            <div class="col-md-4 mb-3">
                                <label class="form-label fw-bold">
                                    <i class="fas fa-chalkboard me-1"></i> Select Class
                                    <span class="text-muted small">(Assigned to you)</span>
                                </label>
                                <select class="form-control" name="class_id" required onchange="this.form.submit()">
                                    <option value="">Select Class</option>
                                    <?php 
                                    if ($classes_query && mysqli_num_rows($classes_query) > 0) {
                                        mysqli_data_seek($classes_query, 0);
                                        while($class = mysqli_fetch_assoc($classes_query)) {
                                            $selected = $selected_class_id == $class['class_id'] ? 'selected' : '';
                                            $role_badge = $class['role'] == 'class_teacher' ? 
                                                '<span class="badge bg-purple teacher-role-badge">Class Teacher</span>' : 
                                                '<span class="badge badge-assigned teacher-role-badge">Subject Teacher</span>';
                                            echo '<option value="' . $class['class_id'] . '" ' . $selected . '>';
                                            echo htmlspecialchars($class['class_name'] . ' - Grade ' . $class['grade']);
                                            if ($class['stream'] != 'None') {
                                                echo ' (' . $class['stream'] . ')';
                                            }
                                            echo ' ' . $role_badge;
                                            echo '</option>';
                                        }
                                        mysqli_data_seek($classes_query, 0);
                                    } else {
                                        echo '<option value="" disabled>No classes assigned for ' . $current_year . '</option>';
                                    }
                                    ?>
                                </select>
                                <small class="text-muted">
                                    <i class="fas fa-info-circle"></i> Shows classes where you are either class teacher or subject teacher
                                </small>
                            </div>
                            
                            <div class="col-md-4 mb-3">
                                <label class="form-label fw-bold">
                                    <i class="fas fa-book me-1"></i> Select Subject
                                </label>
                                <select class="form-control" name="subject_id" required 
                                        <?php echo !$selected_class_id ? 'disabled' : ''; ?>
                                        onchange="this.form.submit()">
                                    <option value="">Select Subject</option>
                                    <?php 
                                    if ($selected_class_id && count($subjects_list) > 0) {
                                        foreach ($subjects_list as $subject) {
                                            $selected = $selected_subject_id == $subject['subject_id'] ? 'selected' : '';
                                            $disabled = ($subject['assignment_status'] == 'Not assigned') ? 'disabled' : '';
                                            $badge = '';
                                            if ($subject['assignment_status'] == 'Assigned to you') {
                                                $badge = '<span class="badge badge-assigned ms-1">Directly Assigned</span>';
                                            } elseif ($subject['assignment_status'] == 'As class teacher') {
                                                $badge = '<span class="badge bg-purple ms-1">Class Teacher Access</span>';
                                            }
                                            echo '<option value="' . $subject['subject_id'] . '" ' . $selected . ' ' . $disabled . '>';
                                            echo htmlspecialchars($subject['subject_name'] . ' (' . $subject['subject_code'] . ')');
                                            echo $badge;
                                            echo '</option>';
                                        }
                                    } elseif ($selected_class_id) {
                                        echo '<option value="" disabled>No subjects available for this class in ' . $current_year . '</option>';
                                    }
                                    ?>
                                </select>
                                <small class="text-muted">
                                    <i class="fas fa-info-circle"></i> Only shows subjects you have access to teach
                                </small>
                            </div>
                            
                            <div class="col-md-3 mb-3">
                                <label class="form-label fw-bold">
                                    <i class="fas fa-calendar me-1"></i> Semester
                                </label>
                                <select class="form-control" name="semester" required onchange="this.form.submit()">
                                    <option value="Semester 1" <?php echo $selected_semester == 'Semester 1' ? 'selected' : ''; ?>>Semester 1</option>
                                    <option value="Semester 2" <?php echo $selected_semester == 'Semester 2' ? 'selected' : ''; ?>>Semester 2</option>
                                </select>
                            </div>
                            
                            <div class="col-md-1 mb-3 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-sync-alt"></i>
                                </button>
                            </div>
                        </form>
                        
                        <?php if ($selected_class_id && $selected_subject_id && count($students) > 0): ?>
                        <!-- Subject Information Header -->
                        <div class="subject-header mb-4">
                            <div class="row align-items-center">
                                <div class="col-md-8">
                                    <h3 class="mb-1">
                                        <i class="fas fa-book me-2"></i>
                                        <?php echo htmlspecialchars($subject_info['subject_name']); ?>
                                        <small>(<?php echo htmlspecialchars($subject_info['subject_code']); ?>)</small>
                                    </h3>
                                    <p class="mb-0">
                                        <i class="fas fa-users me-1"></i>
                                        <?php echo htmlspecialchars($class_info['class_name']); ?> - Grade <?php echo $class_info['grade']; ?>
                                        <?php if ($class_info['stream'] != 'None'): ?>
                                            (<?php echo $class_info['stream']; ?> Stream)
                                        <?php endif; ?>
                                        |
                                        <i class="fas fa-calendar-alt me-1"></i>
                                        <?php echo $selected_semester; ?> |
                                        <i class="fas fa-user-graduate me-1"></i>
                                        <?php echo count($students); ?> Students |
                                        <i class="fas fa-calendar me-1"></i>
                                        <?php echo $current_year; ?>
                                    </p>
                                </div>
                                <div class="col-md-4 text-end">
                                    <!-- Check teacher's role for this class -->
                                    <?php 
                                    $role_query = mysqli_query($conn,
                                        "SELECT 'class_teacher' as role FROM class_teachers 
                                         WHERE teacher_id = $teacher_id 
                                         AND class_id = $selected_class_id 
                                         AND academic_year = '$current_year'
                                         UNION
                                         SELECT 'subject_teacher' as role FROM class_subjects 
                                         WHERE teacher_id = $teacher_id 
                                         AND class_id = $selected_class_id 
                                         AND subject_id = $selected_subject_id
                                         AND academic_year = '$current_year'"
                                    );
                                    
                                    $teacher_role = 'Subject Teacher';
                                    if ($role_query) {
                                        $roles = [];
                                        while($role = mysqli_fetch_assoc($role_query)) {
                                            $roles[] = $role['role'];
                                        }
                                        if (in_array('class_teacher', $roles) && in_array('subject_teacher', $roles)) {
                                            $teacher_role = 'Class & Subject Teacher';
                                        } elseif (in_array('class_teacher', $roles)) {
                                            $teacher_role = 'Class Teacher';
                                        } else {
                                            $teacher_role = 'Subject Teacher';
                                        }
                                    }
                                    ?>
                                    <span class="badge bg-light text-dark p-2">
                                        <i class="fas fa-user-tie me-1"></i> <?php echo $teacher_role; ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Marks Entry Form -->
                        <form method="POST" action="" id="marksForm">
                            <input type="hidden" name="class_id" value="<?php echo $selected_class_id; ?>">
                            <input type="hidden" name="subject_id" value="<?php echo $selected_subject_id; ?>">
                            <input type="hidden" name="semester" value="<?php echo $selected_semester; ?>">
                            <input type="hidden" name="academic_year" value="<?php echo $current_year; ?>">
                            
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th width="5%">#</th>
                                            <th width="15%">Student Code</th>
                                            <th width="25%">Full Name</th>
                                            <th width="12%">Assignment<br><small>(0-100)</small></th>
                                            <th width="12%">Midterm<br><small>(0-100)</small></th>
                                            <th width="12%">Final<br><small>(0-100)</small></th>
                                            <th width="14%">Total<br><small>(0-300)</small></th>
                                            <th width="15%">Cumulative Avg<br><small><?php echo $current_year; ?></small></th>
                                            <th width="20%">Remarks</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $class_total_sum = 0;
                                        $class_student_count = 0;
                                        $class_cumulative_sum = 0;
                                        $class_cumulative_count = 0;
                                        ?>
                                        <?php foreach ($students as $index => $student): 
                                            $assignment = $student['assignment'] !== null ? $student['assignment'] : 0;
                                            $midterm = $student['midterm'] !== null ? $student['midterm'] : 0;
                                            $final = $student['final'] !== null ? $student['final'] : 0;
                                            $total = $assignment + $midterm + $final;
                                            
                                            $has_marks = $student['assignment'] !== null || $student['midterm'] !== null || $student['final'] !== null;
                                            
                                            $cumulative_avg = isset($cumulative_data[$student['student_id']]) ? 
                                                $cumulative_data[$student['student_id']]['cumulative_avg'] : null;
                                            $semesters_count = isset($cumulative_data[$student['student_id']]) ? 
                                                $cumulative_data[$student['student_id']]['semesters_count'] : 0;
                                            
                                            if ($has_marks) {
                                                $class_total_sum += $total;
                                                $class_student_count++;
                                            }
                                            if ($cumulative_avg !== null) {
                                                $class_cumulative_sum += $cumulative_avg;
                                                $class_cumulative_count++;
                                            }
                                            
                                            $total_color = 'text-dark';
                                            if ($has_marks) {
                                                if ($total >= 240) {
                                                    $total_color = 'text-success';
                                                } elseif ($total >= 180) {
                                                    $total_color = 'text-info';
                                                } elseif ($total >= 120) {
                                                    $total_color = 'text-warning';
                                                } else {
                                                    $total_color = 'text-danger';
                                                }
                                            }
                                            
                                            $cumulative_color = 'text-secondary';
                                            if ($cumulative_avg !== null) {
                                                if ($cumulative_avg >= 80) {
                                                    $cumulative_color = 'text-success';
                                                } elseif ($cumulative_avg >= 60) {
                                                    $cumulative_color = 'text-info';
                                                } elseif ($cumulative_avg >= 40) {
                                                    $cumulative_color = 'text-warning';
                                                } else {
                                                    $cumulative_color = 'text-danger';
                                                }
                                            }
                                        ?>
                                        <tr>
                                            <td class="text-center"><?php echo $index + 1; ?></td>
                                            <td>
                                                <span class="badge bg-primary"><?php echo htmlspecialchars($student['student_code']); ?></span>
                                            </td>
                                            <td><?php echo htmlspecialchars($student['full_name']); ?></td>
                                            <td>
                                                <input type="number" class="form-control form-control-sm mark-input" 
                                                       name="marks[<?php echo $student['student_id']; ?>][assignment]" 
                                                       value="<?php echo $student['assignment'] !== null ? $student['assignment'] : ''; ?>"
                                                       min="0" max="100" step="0.01"
                                                       placeholder="--">
                                            </td>
                                            <td>
                                                <input type="number" class="form-control form-control-sm mark-input" 
                                                       name="marks[<?php echo $student['student_id']; ?>][midterm]" 
                                                       value="<?php echo $student['midterm'] !== null ? $student['midterm'] : ''; ?>"
                                                       min="0" max="100" step="0.01"
                                                       placeholder="--">
                                            </td>
                                            <td>
                                                <input type="number" class="form-control form-control-sm mark-input" 
                                                       name="marks[<?php echo $student['student_id']; ?>][final]" 
                                                       value="<?php echo $student['final'] !== null ? $student['final'] : ''; ?>"
                                                       min="0" max="100" step="0.01"
                                                       placeholder="--">
                                            </td>
                                            <td class="total-cell text-center <?php echo $total_color; ?>">
                                                <?php if ($has_marks): ?>
                                                <strong><?php echo $total; ?></strong>
                                                <br>
                                                <small class="<?php echo $total_color; ?>">
                                                    (<?php echo round(($total / 300) * 100, 1); ?>%)
                                                </small>
                                                <?php else: ?>
                                                <span class="text-muted">--</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="cumulative-cell text-center <?php echo $cumulative_color; ?>">
                                                <?php if ($cumulative_avg !== null): ?>
                                                <strong><?php echo $cumulative_avg; ?>%</strong>
                                                <br>
                                                <small class="text-muted">
                                                    <?php echo $semesters_count; ?> semester<?php echo $semesters_count > 1 ? 's' : ''; ?>
                                                    (<?php echo $current_year; ?>)
                                                </small>
                                                <?php else: ?>
                                                <span class="text-muted">No data</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <input type="text" class="form-control form-control-sm" 
                                                       name="marks[<?php echo $student['student_id']; ?>][remarks]" 
                                                       value="<?php echo htmlspecialchars($student['remarks']); ?>"
                                                       placeholder="Comments...">
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <!-- Class Summary -->
                            <div class="summary-box">
                                <div class="row">
                                    <div class="col-md-6">
                                        <h5><i class="fas fa-chart-bar me-2"></i> <?php echo $selected_semester; ?> Summary (<?php echo $current_year; ?>)</h5>
                                        <div class="row mt-3">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <small class="text-muted">Average Total Score</small>
                                                    <h3 class="text-primary">
                                                        <?php echo $class_student_count > 0 ? round($class_total_sum / $class_student_count, 1) : '0'; ?>
                                                    </h3>
                                                    <small>Out of 300 possible</small>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <small class="text-muted">Students with Marks</small>
                                                    <h3 class="text-success">
                                                        <?php echo $class_student_count; ?>/<?php echo count($students); ?>
                                                    </h3>
                                                    <small>
                                                        <?php echo round(($class_student_count / count($students)) * 100, 1); ?>% completed
                                                    </small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <h5><i class="fas fa-chart-line me-2"></i> Cumulative Performance (<?php echo $current_year; ?>)</h5>
                                        <div class="row mt-3">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <small class="text-muted">Cumulative Average</small>
                                                    <h3 class="text-info">
                                                        <?php echo $class_cumulative_count > 0 ? round($class_cumulative_sum / $class_cumulative_count, 1) : '0'; ?>%
                                                    </h3>
                                                    <small>Across all semesters</small>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <small class="text-muted">Progress Status</small>
                                                    <div class="progress mt-2" style="height: 20px;">
                                                        <?php 
                                                        $progress_percentage = $class_cumulative_count > 0 ? 
                                                            round(($class_cumulative_sum / $class_cumulative_count), 1) : 0;
                                                        $progress_percentage = min(100, $progress_percentage);
                                                        ?>
                                                        <div class="progress-bar bg-success progress-bar-striped" 
                                                             style="width: <?php echo $progress_percentage; ?>%">
                                                            <strong><?php echo $progress_percentage; ?>%</strong>
                                                        </div>
                                                    </div>
                                                    <small>Overall performance for <?php echo $current_year; ?></small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Action Buttons -->
                            <div class="d-flex justify-content-between mt-4">
                                <div>
                                    <button type="submit" name="submit_marks" class="btn btn-success btn-lg px-4">
                                        <i class="fas fa-save me-2"></i> Save All Marks for <?php echo $current_year; ?>
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary btn-lg px-4" onclick="clearAllMarks()">
                                        <i class="fas fa-eraser me-2"></i> Clear All
                                    </button>
                                </div>
                                <div>
                                    <a href="dashboard.php?academic_year=<?php echo $current_year; ?>" class="btn btn-secondary btn-lg px-4">
                                        <i class="fas fa-times me-2"></i> Back to Dashboard
                                    </a>
                                </div>
                            </div>
                        </form>
                        <?php elseif ($selected_class_id && $selected_subject_id): ?>
                        <div class="alert alert-warning text-center py-4">
                            <i class="fas fa-users-slash fa-3x mb-3"></i>
                            <h4>No Active Students Found</h4>
                            <p class="mb-0">There are no active students enrolled in this class for academic year <?php echo $current_year; ?>.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Enable subject dropdown when class is selected
        document.addEventListener('DOMContentLoaded', function() {
            const classSelect = document.querySelector('select[name="class_id"]');
            const subjectSelect = document.querySelector('select[name="subject_id"]');
            
            if (classSelect && subjectSelect) {
                classSelect.addEventListener('change', function() {
                    if (this.value) {
                        subjectSelect.disabled = false;
                    } else {
                        subjectSelect.disabled = true;
                        subjectSelect.value = '';
                    }
                });
            }
            
            // Validate mark inputs
            document.querySelectorAll('.mark-input').forEach(input => {
                input.addEventListener('change', function() {
                    let value = parseFloat(this.value);
                    if (isNaN(value)) return;
                    
                    if (value < 0) {
                        this.value = 0;
                    } else if (value > 100) {
                        this.value = 100;
                    }
                    
                    // Update total calculation
                    updateRowTotal(this);
                });
                
                input.addEventListener('input', function() {
                    updateRowTotal(this);
                });
            });
            
            // Calculate initial totals
            document.querySelectorAll('.mark-input').forEach(input => {
                updateRowTotal(input);
            });
        });
        
        // Update row total
        function updateRowTotal(inputElement) {
            const row = inputElement.closest('tr');
            const assignmentInput = row.querySelector('input[name*="[assignment]"]');
            const midtermInput = row.querySelector('input[name*="[midterm]"]');
            const finalInput = row.querySelector('input[name*="[final]"]');
            const totalCell = row.querySelector('.total-cell');
            
            let assignment = assignmentInput.value ? parseFloat(assignmentInput.value) : 0;
            let midterm = midtermInput.value ? parseFloat(midtermInput.value) : 0;
            let final = finalInput.value ? parseFloat(finalInput.value) : 0;
            
            let total = assignment + midterm + final;
            let percentage = (total / 300) * 100;
            
            // Update total cell
            if (assignmentInput.value || midtermInput.value || finalInput.value) {
                totalCell.innerHTML = `<strong>${total}</strong><br><small>(${percentage.toFixed(1)}%)</small>`;
                
                // Update color based on total
                totalCell.className = 'total-cell text-center ';
                if (total >= 240) {
                    totalCell.classList.add('text-success');
                } else if (total >= 180) {
                    totalCell.classList.add('text-info');
                } else if (total >= 120) {
                    totalCell.classList.add('text-warning');
                } else {
                    totalCell.classList.add('text-danger');
                }
            } else {
                totalCell.innerHTML = '<span class="text-muted">--</span>';
                totalCell.className = 'total-cell text-center text-muted';
            }
        }
        
        // Clear all marks
        function clearAllMarks() {
            if (!confirm('This will clear all marks in the form. Continue?')) {
                return;
            }
            
            document.querySelectorAll('.mark-input').forEach(input => {
                input.value = '';
                updateRowTotal(input);
            });
            
            // Clear remarks too
            document.querySelectorAll('input[name*="[remarks]"]').forEach(input => {
                input.value = '';
            });
            
            alert('All marks cleared! Remember to save changes.');
        }
        
        // Form validation before submission
        document.getElementById('marksForm').addEventListener('submit', function(e) {
            let invalidFound = false;
            let errorMessages = [];
            
            document.querySelectorAll('.mark-input').forEach(input => {
                if (input.value) {
                    let value = parseFloat(input.value);
                    if (isNaN(value) || value < 0 || value > 100) {
                        invalidFound = true;
                        input.classList.add('is-invalid');
                        errorMessages.push(`Invalid mark in ${input.closest('tr').cells[2].textContent}`);
                    } else {
                        input.classList.remove('is-invalid');
                    }
                }
            });
            
            if (invalidFound) {
                e.preventDefault();
                alert('Some marks are invalid. Please check marks between 0-100.\n\n' + errorMessages.join('\n'));
            }
        });
    </script>
</body>
</html>
<?php 
if (isset($conn)) {
    mysqli_close($conn);
}
?>