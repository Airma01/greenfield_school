<?php
// teacher/mark_attendance.php - FIXED WORKING VERSION
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'teacher') {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../config/db.php';

$teacher_id = $_SESSION['user_id'];
$current_year = isset($_GET['academic_year']) ? $_GET['academic_year'] : '2025-2026';
$_SESSION['current_academic_year'] = $current_year;

$error = '';
$success = '';

// Get teacher's subjects
$subjects_query = mysqli_query($conn,
    "SELECT DISTINCT cs.class_id, cs.subject_id, 
            c.class_name, c.grade, c.stream,
            s.subject_name, s.subject_code
     FROM class_subjects cs
     JOIN classes c ON cs.class_id = c.class_id
     JOIN subjects s ON cs.subject_id = s.subject_id
     WHERE cs.teacher_id = $teacher_id 
     AND cs.academic_year = '$current_year'
     ORDER BY c.grade, c.class_name, s.subject_name"
);

$selected_class_id = isset($_GET['class_id']) ? intval($_GET['class_id']) : null;
$selected_subject_id = isset($_GET['subject_id']) ? intval($_GET['subject_id']) : null;
$attendance_date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
$students = [];
$class_info = null;
$subject_info = null;

// Handle form submission FIRST
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_attendance'])) {
    $class_id = intval($_POST['class_id']);
    $subject_id = intval($_POST['subject_id']);
    $attendance_date_post = $_POST['attendance_date'];
    $academic_year = $_POST['academic_year'];
    
    // Debug: Log POST data
    error_log("POST Data: " . print_r($_POST, true));
    
    // Verify teacher has access
    $verify_query = mysqli_query($conn,
        "SELECT id FROM class_subjects 
         WHERE teacher_id = $teacher_id 
         AND class_id = $class_id 
         AND subject_id = $subject_id
         AND academic_year = '$academic_year'"
    );
    
    if ($verify_query && mysqli_num_rows($verify_query) > 0) {
        $success_count = 0;
        $error_count = 0;
        
        mysqli_autocommit($conn, false);
        
        if (isset($_POST['attendance']) && is_array($_POST['attendance'])) {
            foreach ($_POST['attendance'] as $student_id => $status_data) {
                $student_id = intval($student_id);
                $status = isset($status_data['status']) ? mysqli_real_escape_string($conn, trim($status_data['status'])) : '';
                $remarks = isset($status_data['remarks']) ? mysqli_real_escape_string($conn, trim($status_data['remarks'])) : '';
                
                if (empty($status)) {
                    continue; // Skip if no status selected
                }
                
                // Check if attendance exists
                $check_query = mysqli_query($conn,
                    "SELECT attendance_id FROM attendance 
                     WHERE student_id = $student_id 
                     AND attendance_date = '$attendance_date_post'
                     AND class_id = $class_id
                     AND subject_id = $subject_id
                     LIMIT 1"
                );
                
                if ($check_query && mysqli_num_rows($check_query) > 0) {
                    // Update existing record
                    $attendance_row = mysqli_fetch_assoc($check_query);
                    $attendance_id = $attendance_row['attendance_id'];
                    
                    $sql = "UPDATE attendance 
                            SET status = '$status', 
                                remarks = " . (empty($remarks) ? "NULL" : "'$remarks'") . ",
                                recorded_by = $teacher_id,
                                recorded_at = NOW(),
                                academic_year = '$academic_year'
                            WHERE attendance_id = $attendance_id";
                } else {
                    // Insert new record
                    $sql = "INSERT INTO attendance 
                            (student_id, class_id, subject_id, attendance_date, status, 
                             recorded_by, academic_year, remarks, recorded_at) 
                            VALUES ($student_id, $class_id, $subject_id, '$attendance_date_post', '$status', 
                                    $teacher_id, '$academic_year', " . (empty($remarks) ? "NULL" : "'$remarks'") . ", NOW())";
                }
                
                error_log("Executing SQL: " . $sql);
                
                if (mysqli_query($conn, $sql)) {
                    $success_count++;
                } else {
                    $error_count++;
                    error_log("SQL Error: " . mysqli_error($conn));
                }
            }
        }
        
        if ($error_count == 0) {
            mysqli_commit($conn);
            $_SESSION['success_message'] = "Attendance saved successfully for $success_count students!";
        } else {
            mysqli_rollback($conn);
            $_SESSION['error_message'] = "Error saving attendance for $error_count students.";
        }
        
        mysqli_autocommit($conn, true);
        
        // Redirect to show updated data
        header("Location: mark_attendance.php?academic_year=$academic_year&class_id=$class_id&subject_id=$subject_id&date=$attendance_date_post");
        exit();
    } else {
        $_SESSION['error_message'] = "You are not authorized to mark attendance for this subject.";
        header("Location: mark_attendance.php?academic_year=$current_year");
        exit();
    }
}

// Check for session messages
if (isset($_SESSION['success_message'])) {
    $success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $error = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// Load students if class and subject are selected
if ($selected_class_id && $selected_subject_id) {
    // Verify teacher access
    $verify_query = mysqli_query($conn,
        "SELECT cs.id, c.class_name, c.grade, c.stream, s.subject_name, s.subject_code
         FROM class_subjects cs
         JOIN classes c ON cs.class_id = c.class_id
         JOIN subjects s ON cs.subject_id = s.subject_id
         WHERE cs.teacher_id = $teacher_id 
         AND cs.class_id = $selected_class_id 
         AND cs.subject_id = $selected_subject_id
         AND cs.academic_year = '$current_year'"
    );
    
    if ($verify_query && mysqli_num_rows($verify_query) > 0) {
        $assignment = mysqli_fetch_assoc($verify_query);
        $class_info = [
            'class_name' => $assignment['class_name'],
            'grade' => $assignment['grade'],
            'stream' => $assignment['stream']
        ];
        $subject_info = [
            'subject_name' => $assignment['subject_name'],
            'subject_code' => $assignment['subject_code']
        ];
        
        // Get active students
        $students_query = mysqli_query($conn,
            "SELECT s.student_id, s.student_code, s.first_name, s.last_name
             FROM class_students cs
             JOIN students s ON cs.student_id = s.student_id
             WHERE cs.class_id = $selected_class_id 
             AND cs.academic_year = '$current_year'
             AND cs.enrollment_status = 'Active'
             ORDER BY s.first_name, s.last_name"
        );
        
        if ($students_query) {
            while ($student = mysqli_fetch_assoc($students_query)) {
                // Check existing attendance
                $attendance_query = mysqli_query($conn,
                    "SELECT status, remarks 
                     FROM attendance 
                     WHERE student_id = {$student['student_id']} 
                     AND attendance_date = '$attendance_date'
                     AND class_id = $selected_class_id
                     AND subject_id = $selected_subject_id"
                );
                
                $attendance_status = '';
                $attendance_remarks = '';
                
                if ($attendance_query && mysqli_num_rows($attendance_query) > 0) {
                    $attendance = mysqli_fetch_assoc($attendance_query);
                    $attendance_status = $attendance['status'];
                    $attendance_remarks = $attendance['remarks'];
                }
                
                $students[] = [
                    'student_id' => $student['student_id'],
                    'student_code' => $student['student_code'],
                    'full_name' => $student['first_name'] . ' ' . $student['last_name'],
                    'attendance_status' => $attendance_status,
                    'attendance_remarks' => $attendance_remarks
                ];
            }
        }
    } else {
        $error = "You are not assigned to teach this subject in the selected class.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mark Attendance</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f8f9fa; padding: 20px; }
        .debug-info { background: #f0f0f0; padding: 10px; margin: 10px 0; border-radius: 5px; font-size: 12px; }
        .debug-info h6 { margin-top: 0; }
        .table th { background: #f8f9fa; }
        .alert { margin-bottom: 20px; }
    </style>
</head>
<body>
    <div class="container">
        <h2 class="mb-4">Mark Subject Attendance</h2>
        
        <!-- Debug Info -->
        <div class="debug-info">
            <h6>Debug Information</h6>
            <div class="row">
                <div class="col-md-3"><strong>Teacher ID:</strong> <?php echo $teacher_id; ?></div>
                <div class="col-md-3"><strong>Academic Year:</strong> <?php echo $current_year; ?></div>
                <div class="col-md-3"><strong>Selected Class:</strong> <?php echo $selected_class_id ?: 'None'; ?></div>
                <div class="col-md-3"><strong>Selected Subject:</strong> <?php echo $selected_subject_id ?: 'None'; ?></div>
            </div>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <!-- Selection Form -->
        <div class="card mb-4">
            <div class="card-header">Select Class, Subject and Date</div>
            <div class="card-body">
                <form method="GET" action="" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Academic Year</label>
                        <select name="academic_year" class="form-select">
                            <option value="2025-2026" <?php echo $current_year == '2025-2026' ? 'selected' : ''; ?>>2025-2026</option>
                            <option value="2026-2027" <?php echo $current_year == '2026-2027' ? 'selected' : ''; ?>>2026-2027</option>
                            <option value="2027-2028" <?php echo $current_year == '2027-2028' ? 'selected' : ''; ?>>2027-2028</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Class</label>
                        <select name="class_id" class="form-select" id="classSelect">
                            <option value="">Select Class</option>
                            <?php 
                            if ($subjects_query && mysqli_num_rows($subjects_query) > 0) {
                                mysqli_data_seek($subjects_query, 0);
                                $classes = [];
                                while($row = mysqli_fetch_assoc($subjects_query)) {
                                    if (!isset($classes[$row['class_id']])) {
                                        $classes[$row['class_id']] = $row;
                                    }
                                }
                                foreach ($classes as $class) {
                                    $selected = $selected_class_id == $class['class_id'] ? 'selected' : '';
                                    echo '<option value="' . $class['class_id'] . '" ' . $selected . '>';
                                    echo htmlspecialchars($class['class_name'] . ' - Grade ' . $class['grade']);
                                    if ($class['stream'] != 'None') echo ' (' . $class['stream'] . ')';
                                    echo '</option>';
                                }
                                mysqli_data_seek($subjects_query, 0);
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Subject</label>
                        <select name="subject_id" class="form-select" id="subjectSelect" <?php echo !$selected_class_id ? 'disabled' : ''; ?>>
                            <option value="">Select Subject</option>
                            <?php 
                            if ($selected_class_id && $subjects_query) {
                                mysqli_data_seek($subjects_query, 0);
                                while($row = mysqli_fetch_assoc($subjects_query)) {
                                    if ($row['class_id'] == $selected_class_id) {
                                        $selected = $selected_subject_id == $row['subject_id'] ? 'selected' : '';
                                        echo '<option value="' . $row['subject_id'] . '" ' . $selected . '>';
                                        echo htmlspecialchars($row['subject_name'] . ' (' . $row['subject_code'] . ')');
                                        echo '</option>';
                                    }
                                }
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Date</label>
                        <input type="date" name="date" class="form-control" value="<?php echo $attendance_date; ?>" max="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="col-md-1 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">Load</button>
                    </div>
                </form>
            </div>
        </div>
        
        <?php if ($selected_class_id && $selected_subject_id && !empty($students)): ?>
        <!-- Attendance Form -->
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0">
                    <?php if ($class_info && $subject_info): ?>
                        <i class="fas fa-book me-2"></i>
                        <?php echo htmlspecialchars($subject_info['subject_name']); ?> - 
                        <?php echo htmlspecialchars($class_info['class_name']); ?> 
                        (Grade <?php echo $class_info['grade']; ?>)
                    <?php endif; ?>
                </h5>
                <p class="mb-0 mt-1">
                    <i class="fas fa-calendar-day me-1"></i>
                    <?php echo date('F j, Y', strtotime($attendance_date)); ?>
                </p>
            </div>
            <div class="card-body">
                <form method="POST" action="" id="attendanceForm">
                    <input type="hidden" name="class_id" value="<?php echo $selected_class_id; ?>">
                    <input type="hidden" name="subject_id" value="<?php echo $selected_subject_id; ?>">
                    <input type="hidden" name="attendance_date" value="<?php echo $attendance_date; ?>">
                    <input type="hidden" name="academic_year" value="<?php echo $current_year; ?>">
                    
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead class="table-light">
                                <tr>
                                    <th width="5%">#</th>
                                    <th width="15%">Student Code</th>
                                    <th width="30%">Student Name</th>
                                    <th width="25%">Attendance Status</th>
                                    <th width="25%">Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $index => $student): ?>
                                <tr>
                                    <td class="text-center"><?php echo $index + 1; ?></td>
                                    <td>
                                        <span class="badge bg-secondary"><?php echo htmlspecialchars($student['student_code']); ?></span>
                                    </td>
                                    <td><?php echo htmlspecialchars($student['full_name']); ?></td>
                                    <td>
                                        <?php if ($student['attendance_status']): ?>
                                            <div class="mb-1">
                                                <span class="badge 
                                                    <?php 
                                                    switch($student['attendance_status']) {
                                                        case 'Present': echo 'bg-success'; break;
                                                        case 'Absent': echo 'bg-danger'; break;
                                                        case 'Late': echo 'bg-warning'; break;
                                                        case 'Excused': echo 'bg-info'; break;
                                                    }
                                                    ?>">
                                                    <?php echo $student['attendance_status']; ?>
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                        <select name="attendance[<?php echo $student['student_id']; ?>][status]" class="form-control form-control-sm">
                                            <option value="">-- Select Status --</option>
                                            <option value="Present" <?php echo $student['attendance_status'] == 'Present' ? 'selected' : ''; ?>>Present</option>
                                            <option value="Absent" <?php echo $student['attendance_status'] == 'Absent' ? 'selected' : ''; ?>>Absent</option>
                                            <option value="Late" <?php echo $student['attendance_status'] == 'Late' ? 'selected' : ''; ?>>Late</option>
                                            <option value="Excused" <?php echo $student['attendance_status'] == 'Excused' ? 'selected' : ''; ?>>Excused</option>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" name="attendance[<?php echo $student['student_id']; ?>][remarks]" 
                                               class="form-control form-control-sm" 
                                               value="<?php echo htmlspecialchars($student['attendance_remarks']); ?>"
                                               placeholder="Optional">
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="d-flex justify-content-between mt-4">
                        <div>
                            <button type="submit" name="submit_attendance" class="btn btn-success btn-lg">
                                <i class="fas fa-save me-2"></i> Save Attendance
                            </button>
                            <button type="button" class="btn btn-warning btn-lg ms-2" onclick="markAll('Present')">
                                <i class="fas fa-check me-2"></i> Mark All Present
                            </button>
                        </div>
                        <div>
                            <a href="dashboard.php" class="btn btn-secondary btn-lg">
                                <i class="fas fa-times me-2"></i> Cancel
                            </a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        <?php elseif ($selected_class_id && $selected_subject_id): ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle me-2"></i>
            No active students found in this class for academic year <?php echo $current_year; ?>.
        </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Enable subject dropdown when class is selected
        document.getElementById('classSelect').addEventListener('change', function() {
            const subjectSelect = document.getElementById('subjectSelect');
            if (this.value) {
                subjectSelect.disabled = false;
            } else {
                subjectSelect.disabled = true;
                subjectSelect.selectedIndex = 0;
            }
        });
        
        // Mark all students with specified status
        function markAll(status) {
            if (confirm('Mark all students as ' + status + '?')) {
                document.querySelectorAll('select[name^="attendance"]').forEach(select => {
                    select.value = status;
                });
            }
        }
        
        // Form validation
        document.getElementById('attendanceForm').addEventListener('submit', function(e) {
            let emptyCount = 0;
            let emptyNames = [];
            
            this.querySelectorAll('select[name^="attendance"]').forEach((select, index) => {
                if (!select.value) {
                    emptyCount++;
                    const row = select.closest('tr');
                    const nameCell = row.querySelector('td:nth-child(3)');
                    emptyNames.push(nameCell.textContent.trim());
                }
            });
            
            if (emptyCount > 0) {
                e.preventDefault();
                const message = emptyCount + ' student(s) have no attendance status selected.\n\n' +
                               'Students: ' + emptyNames.slice(0, 3).join(', ') + 
                               (emptyNames.length > 3 ? '...' : '') + '\n\n' +
                               'These students will be skipped. Continue?';
                
                if (!confirm(message)) {
                    return false;
                }
            }
            
            // Show loading
            const submitBtn = this.querySelector('button[name="submit_attendance"]');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Saving...';
            submitBtn.disabled = true;
            
            setTimeout(() => {
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            }, 3000);
            
            return true;
        });
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Set max date to today
            const dateInput = document.querySelector('input[name="date"]');
            if (dateInput) {
                const today = new Date().toISOString().split('T')[0];
                dateInput.max = today;
                if (!dateInput.value) {
                    dateInput.value = today;
                }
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