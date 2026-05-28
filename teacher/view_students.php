<?php
// teacher/view_students.php - FIXED VERSION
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
$current_year = '2024-2025';

// Get teacher's assigned classes
$classes_query = mysqli_query($conn,
    "SELECT DISTINCT c.class_id, c.class_name, c.grade, c.stream
     FROM class_teachers ct
     JOIN classes c ON ct.class_id = c.class_id
     WHERE ct.teacher_id = $teacher_id 
     AND ct.academic_year = '$current_year'
     ORDER BY c.grade, c.class_name"
);

$selected_class_id = isset($_GET['class_id']) ? intval($_GET['class_id']) : null;
$students = [];
$class_info = null;

if ($selected_class_id) {
    // Verify teacher has access to this class
    $verify_query = mysqli_query($conn,
        "SELECT class_id FROM class_teachers 
         WHERE teacher_id = $teacher_id 
         AND class_id = $selected_class_id 
         AND academic_year = '$current_year'"
    );
    
    if (!$verify_query || mysqli_num_rows($verify_query) == 0) {
        $error = "You are not assigned to this class.";
        $selected_class_id = null;
    } else {
        // Get class information
        $class_info_query = mysqli_query($conn,
            "SELECT class_name, grade, stream FROM classes WHERE class_id = $selected_class_id"
        );
        if ($class_info_query) {
            $class_info = mysqli_fetch_assoc($class_info_query);
        }
        
        // Get students in this class
        $students_query = mysqli_query($conn,
            "SELECT s.student_id, s.student_code, s.first_name, s.last_name, 
                    s.email, s.phone, s.gender, s.date_of_birth,
                    cs.enrollment_date, cs.enrollment_status
             FROM class_students cs
             JOIN students s ON cs.student_id = s.student_id
             WHERE cs.class_id = $selected_class_id 
             AND cs.academic_year = '$current_year'
             AND cs.enrollment_status = 'Active'
             ORDER BY s.first_name"
        );
        
        if ($students_query) {
            while ($student = mysqli_fetch_assoc($students_query)) {
                // Get attendance summary
                $attendance_query = mysqli_query($conn,
                    "SELECT 
                        COUNT(CASE WHEN status = 'Present' THEN 1 END) as present,
                        COUNT(CASE WHEN status = 'Absent' THEN 1 END) as absent,
                        COUNT(CASE WHEN status = 'Late' THEN 1 END) as late,
                        COUNT(CASE WHEN status = 'Excused' THEN 1 END) as excused,
                        COUNT(*) as total
                     FROM attendance 
                     WHERE student_id = {$student['student_id']} 
                     AND academic_year = '$current_year' 
                     AND class_id = $selected_class_id"
                );
                
                $attendance = $attendance_query ? mysqli_fetch_assoc($attendance_query) : [];
                $attendance_rate = isset($attendance['total']) && $attendance['total'] > 0 ? 
                    round(($attendance['present'] / $attendance['total']) * 100, 2) : 0;
                
                // Get marks summary
                $marks_query = mysqli_query($conn,
                    "SELECT 
                        AVG((COALESCE(assignment, 0) + COALESCE(midterm, 0) + COALESCE(final, 0)) / 
                            GREATEST(
                                CASE WHEN assignment IS NOT NULL THEN 1 ELSE 0 END +
                                CASE WHEN midterm IS NOT NULL THEN 1 ELSE 0 END +
                                CASE WHEN final IS NOT NULL THEN 1 ELSE 0 END,
                                1
                            )) as average_marks
                     FROM student_marks 
                     WHERE student_id = {$student['student_id']} 
                     AND academic_year = '$current_year'
                     AND class_id = $selected_class_id"
                );
                
                $marks = $marks_query ? mysqli_fetch_assoc($marks_query) : [];
                $average_marks = isset($marks['average_marks']) ? round($marks['average_marks'], 2) : 'N/A';
                
                $students[] = [
                    'student_id' => $student['student_id'],
                    'student_code' => $student['student_code'],
                    'first_name' => $student['first_name'],
                    'last_name' => $student['last_name'],
                    'full_name' => $student['first_name'] . ' ' . $student['last_name'],
                    'email' => $student['email'],
                    'phone' => $student['phone'],
                    'gender' => $student['gender'],
                    'date_of_birth' => $student['date_of_birth'],
                    'enrollment_date' => $student['enrollment_date'],
                    'attendance_present' => $attendance['present'] ?? 0,
                    'attendance_absent' => $attendance['absent'] ?? 0,
                    'attendance_late' => $attendance['late'] ?? 0,
                    'attendance_excused' => $attendance['excused'] ?? 0,
                    'attendance_total' => $attendance['total'] ?? 0,
                    'attendance_rate' => $attendance_rate,
                    'average_marks' => $average_marks
                ];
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
    <title>View Students - Greenfield School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .attendance-good { color: #28a745; }
        .attendance-fair { color: #ffc107; }
        .attendance-poor { color: #dc3545; }
        .marks-good { color: #28a745; }
        .marks-fair { color: #17a2b8; }
        .marks-poor { color: #dc3545; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-success mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-chalkboard-teacher me-2"></i> Teacher Portal
            </a>
            <div class="navbar-nav ms-auto">
                <a class="btn btn-light btn-sm" href="dashboard.php">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
                <a class="btn btn-outline-light btn-sm ms-2" href="../auth/logout.php">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0"><i class="fas fa-user-graduate"></i> View Students</h4>
                    </div>
                    <div class="card-body">
                        <!-- Class Selection Form -->
                        <form method="GET" action="" class="row mb-4">
                            <div class="col-md-8 mb-3">
                                <label class="form-label">Select Class</label>
                                <select class="form-control" name="class_id" required>
                                    <option value="">Select Class</option>
                                    <?php if ($classes_query): 
                                        while($class = mysqli_fetch_assoc($classes_query)): 
                                            $selected = $selected_class_id == $class['class_id'] ? 'selected' : '';
                                    ?>
                                    <option value="<?php echo $class['class_id']; ?>" <?php echo $selected; ?>>
                                        <?php echo htmlspecialchars($class['class_name'] . 
                                            ' - Grade ' . $class['grade'] . 
                                            ($class['stream'] != 'None' ? ' ' . $class['stream'] : '')); ?>
                                    </option>
                                    <?php 
                                        endwhile; 
                                        mysqli_data_seek($classes_query, 0);
                                    endif; 
                                    ?>
                                </select>
                            </div>
                            
                            <div class="col-md-4 mb-3 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-search"></i> Load Students
                                </button>
                            </div>
                        </form>
                        
                        <?php if ($selected_class_id && $class_info): ?>
                        <div class="alert alert-info mb-4">
                            <h5>
                                <i class="fas fa-chalkboard"></i> Class: <?php echo htmlspecialchars($class_info['class_name']); ?>
                            </h5>
                            <p class="mb-0">
                                <i class="fas fa-graduation-cap"></i> Grade: <?php echo $class_info['grade']; ?> | 
                                <i class="fas fa-stream"></i> Stream: <?php echo $class_info['stream'] != 'None' ? $class_info['stream'] : 'N/A'; ?> | 
                                <i class="fas fa-users"></i> Total Students: <?php echo count($students); ?>
                            </p>
                        </div>
                        
                        <?php if (count($students) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead class="table-dark">
                                    <tr>
                                        <th>#</th>
                                        <th>Student Code</th>
                                        <th>Full Name</th>
                                        <th>Contact</th>
                                        <th>Attendance</th>
                                        <th>Avg. Marks</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($students as $index => $student): 
                                        // Determine attendance color
                                        $attendance_class = 'attendance-poor';
                                        if ($student['attendance_rate'] >= 90) {
                                            $attendance_class = 'attendance-good';
                                        } elseif ($student['attendance_rate'] >= 75) {
                                            $attendance_class = 'attendance-fair';
                                        }
                                        
                                        // Determine marks color
                                        $marks_class = 'text-muted';
                                        if ($student['average_marks'] !== 'N/A') {
                                            if ($student['average_marks'] >= 80) {
                                                $marks_class = 'marks-good';
                                            } elseif ($student['average_marks'] >= 60) {
                                                $marks_class = 'marks-fair';
                                            } else {
                                                $marks_class = 'marks-poor';
                                            }
                                        }
                                    ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($student['student_code']); ?></strong>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($student['full_name']); ?><br>
                                            <small class="text-muted">
                                                <?php echo $student['gender']; ?> | 
                                                DOB: <?php echo $student['date_of_birth'] ? $student['date_of_birth'] : 'N/A'; ?>
                                            </small>
                                        </td>
                                        <td>
                                            <a href="mailto:<?php echo htmlspecialchars($student['email']); ?>" class="text-decoration-none">
                                                <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($student['email']); ?>
                                            </a><br>
                                            <small class="text-muted">
                                                <i class="fas fa-phone"></i> <?php echo $student['phone'] ? htmlspecialchars($student['phone']) : 'N/A'; ?>
                                            </small>
                                        </td>
                                        <td>
                                            <span class="<?php echo $attendance_class; ?>">
                                                <strong><?php echo $student['attendance_rate']; ?>%</strong>
                                            </span><br>
                                            <small class="text-muted">
                                                P:<?php echo $student['attendance_present']; ?> |
                                                A:<?php echo $student['attendance_absent']; ?> |
                                                L:<?php echo $student['attendance_late']; ?>
                                            </small>
                                        </td>
                                        <td>
                                            <?php if ($student['average_marks'] !== 'N/A'): ?>
                                            <span class="<?php echo $marks_class; ?>">
                                                <strong><?php echo $student['average_marks']; ?>%</strong>
                                            </span>
                                            <?php else: ?>
                                            <span class="text-muted">N/A</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <a href="mark_attendance.php?class_id=<?php echo $selected_class_id; ?>&date=<?php echo date('Y-m-d'); ?>" 
                                                   class="btn btn-outline-primary" title="Mark Attendance">
                                                    <i class="fas fa-clipboard-check"></i>
                                                </a>
                                                <a href="enter_marks.php?class_id=<?php echo $selected_class_id; ?>" 
                                                   class="btn btn-outline-success" title="Enter Marks">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Summary Statistics -->
                        <div class="row mt-4">
                            <div class="col-md-12">
                                <div class="card">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fas fa-chart-bar"></i> Class Summary</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-3">
                                                <div class="card bg-light">
                                                    <div class="card-body text-center">
                                                        <h6>Total Students</h6>
                                                        <h4><?php echo count($students); ?></h4>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="col-md-3">
                                                <div class="card bg-light">
                                                    <div class="card-body text-center">
                                                        <h6>Avg. Attendance</h6>
                                                        <h4>
                                                            <?php 
                                                            $total_attendance_rate = 0;
                                                            $count_with_attendance = 0;
                                                            foreach ($students as $student) {
                                                                if ($student['attendance_total'] > 0) {
                                                                    $total_attendance_rate += $student['attendance_rate'];
                                                                    $count_with_attendance++;
                                                                }
                                                            }
                                                            echo $count_with_attendance > 0 ? 
                                                                round($total_attendance_rate / $count_with_attendance, 2) . '%' : 'N/A';
                                                            ?>
                                                        </h4>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="col-md-3">
                                                <div class="card bg-light">
                                                    <div class="card-body text-center">
                                                        <h6>Avg. Marks</h6>
                                                        <h4>
                                                            <?php 
                                                            $total_marks = 0;
                                                            $count_with_marks = 0;
                                                            foreach ($students as $student) {
                                                                if ($student['average_marks'] !== 'N/A') {
                                                                    $total_marks += $student['average_marks'];
                                                                    $count_with_marks++;
                                                                }
                                                            }
                                                            echo $count_with_marks > 0 ? 
                                                                round($total_marks / $count_with_marks, 2) . '%' : 'N/A';
                                                            ?>
                                                        </h4>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="col-md-3">
                                                <div class="card bg-light">
                                                    <div class="card-body text-center">
                                                        <h6>Gender Distribution</h6>
                                                        <h6>
                                                            <?php 
                                                            $male_count = 0;
                                                            $female_count = 0;
                                                            $other_count = 0;
                                                            
                                                            foreach ($students as $student) {
                                                                if ($student['gender'] == 'Male') {
                                                                    $male_count++;
                                                                } elseif ($student['gender'] == 'Female') {
                                                                    $female_count++;
                                                                } else {
                                                                    $other_count++;
                                                                }
                                                            }
                                                            
                                                            echo "M: $male_count | F: $female_count";
                                                            if ($other_count > 0) {
                                                                echo " | O: $other_count";
                                                            }
                                                            ?>
                                                        </h6>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <?php else: ?>
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i> No active students found in this class.
                        </div>
                        <?php endif; ?>
                        
                        <?php elseif ($selected_class_id): ?>
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i> Class information not found.
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/js/all.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Export student list as CSV
        function exportStudents() {
            var table = document.querySelector('table');
            var rows = table.querySelectorAll('tr');
            var csv = [];
            
            for (var i = 0; i < rows.length; i++) {
                var row = [], cols = rows[i].querySelectorAll('td, th');
                
                for (var j = 0; j < cols.length; j++) {
                    // Remove action buttons from export
                    if (j !== cols.length - 1) {
                        row.push(cols[j].innerText);
                    }
                }
                
                csv.push(row.join(","));
            }
            
            // Download CSV file
            var csvFile = new Blob([csv.join("\n")], {type: "text/csv"});
            var downloadLink = document.createElement("a");
            downloadLink.download = "students_<?php echo $class_info['class_name'] ?? 'list'; ?>.csv";
            downloadLink.href = window.URL.createObjectURL(csvFile);
            downloadLink.style.display = "none";
            document.body.appendChild(downloadLink);
            downloadLink.click();
            document.body.removeChild(downloadLink);
        }
        
        // Add export button if there are students
        document.addEventListener('DOMContentLoaded', function() {
            if (document.querySelector('tbody tr')) {
                var exportBtn = document.createElement('button');
                exportBtn.className = 'btn btn-info btn-sm mt-3';
                exportBtn.innerHTML = '<i class="fas fa-download"></i> Export as CSV';
                exportBtn.onclick = exportStudents;
                
                var cardBody = document.querySelector('.card-body');
                cardBody.appendChild(exportBtn);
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