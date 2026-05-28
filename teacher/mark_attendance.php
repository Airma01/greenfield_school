<?php
// teacher/mark_attendance.php - DAILY ATTENDANCE FOR TEACHER'S SUBJECTS ONLY
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'teacher') {
    header("Location: ../auth/login.php");
    exit();
}

require_once __DIR__ . '/../config/db.php';

$teacher_id = $_SESSION['user_id'];
$teacher_name = $_SESSION['full_name'] ?? 'Teacher';
$current_year = isset($_GET['academic_year']) ? mysqli_real_escape_string($conn, $_GET['academic_year']) : '2025-2026';
$selected_class_id = isset($_GET['class_id']) ? intval($_GET['class_id']) : null;
$attendance_date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

// Get classes where this teacher teaches subjects
$classes_query = mysqli_query($conn,
    "SELECT DISTINCT c.class_id, c.class_name, c.grade, c.stream
     FROM class_subjects cs
     JOIN classes c ON cs.class_id = c.class_id
     WHERE cs.teacher_id = $teacher_id 
     AND cs.academic_year = '$current_year'
     AND c.academic_year = '$current_year'
     ORDER BY c.grade, c.class_name"
);

// Get subjects taught by this teacher for selected class
$subjects = [];
if ($selected_class_id) {
    $subjects_query = mysqli_query($conn,
        "SELECT DISTINCT s.subject_id, s.subject_name, s.subject_code
         FROM class_subjects cs
         JOIN subjects s ON cs.subject_id = s.subject_id
         WHERE cs.teacher_id = $teacher_id 
         AND cs.class_id = $selected_class_id
         AND cs.academic_year = '$current_year'
         ORDER BY s.subject_name"
    );
    
    while ($subject = mysqli_fetch_assoc($subjects_query)) {
        $subjects[$subject['subject_id']] = $subject;
    }
}

// Get class info
$class_info = null;
if ($selected_class_id) {
    $class_query = mysqli_query($conn,
        "SELECT class_name, grade, stream FROM classes WHERE class_id = $selected_class_id"
    );
    if ($class_query && $class = mysqli_fetch_assoc($class_query)) {
        $class_info = $class;
    }
}

// Handle form submission - SAVE ATTENDANCE FOR TEACHER'S SUBJECTS
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_attendance'])) {
    $class_id = intval($_POST['class_id']);
    $attendance_date_post = mysqli_real_escape_string($conn, $_POST['attendance_date']);
    
    // Validate date (not future)
    if (strtotime($attendance_date_post) > strtotime(date('Y-m-d'))) {
        $_SESSION['error_message'] = "Cannot mark attendance for future dates!";
        header("Location: mark_attendance.php?academic_year=$current_year&class_id=$class_id&date=$attendance_date_post");
        exit();
    }
    
    // Verify teacher has permission for these subjects
    $subject_ids = [];
    if (isset($_POST['attendance']) && is_array($_POST['attendance'])) {
        // Get subject IDs from form data
        foreach ($_POST['attendance'] as $student_id => $subjects_data) {
            $subject_ids = array_merge($subject_ids, array_keys($subjects_data));
        }
        $subject_ids = array_unique($subject_ids);
        
        // Verify each subject is taught by this teacher
        foreach ($subject_ids as $subject_id) {
            $verify_query = mysqli_query($conn,
                "SELECT id FROM class_subjects 
                 WHERE teacher_id = $teacher_id 
                 AND class_id = $class_id 
                 AND subject_id = $subject_id
                 AND academic_year = '$current_year'"
            );
            
            if (!$verify_query || mysqli_num_rows($verify_query) == 0) {
                $_SESSION['error_message'] = "You are not authorized to mark attendance for all subjects!";
                header("Location: mark_attendance.php?academic_year=$current_year&class_id=$class_id&date=$attendance_date_post");
                exit();
            }
        }
    }
    
    $success_count = 0;
    $error_count = 0;
    
    // Start transaction
    mysqli_begin_transaction($conn);
    
    if (isset($_POST['attendance']) && is_array($_POST['attendance'])) {
        foreach ($_POST['attendance'] as $student_id => $subjects_data) {
            $student_id = intval($student_id);
            
            foreach ($subjects_data as $subject_id => $att_data) {
                $subject_id = intval($subject_id);
                $status = isset($att_data['status']) ? mysqli_real_escape_string($conn, trim($att_data['status'])) : '';
                $remarks = isset($att_data['remarks']) ? mysqli_real_escape_string($conn, trim($att_data['remarks'])) : '';
                
                // Skip if no status selected
                if (empty($status) || $status == '--') continue;
                
                // Check if attendance already exists
                $check_query = mysqli_query($conn,
                    "SELECT attendance_id FROM attendance 
                     WHERE student_id = $student_id 
                     AND attendance_date = '$attendance_date_post'
                     AND class_id = $class_id
                     AND subject_id = $subject_id"
                );
                
                if ($check_query && mysqli_num_rows($check_query) > 0) {
                    // Update existing
                    $row = mysqli_fetch_assoc($check_query);
                    $sql = "UPDATE attendance SET 
                            status = '$status', 
                            remarks = " . (!empty($remarks) ? "'$remarks'" : "NULL") . ",
                            recorded_by = $teacher_id,
                            recorded_at = NOW()
                            WHERE attendance_id = {$row['attendance_id']}";
                } else {
                    // Insert new
                    $sql = "INSERT INTO attendance 
                            (student_id, class_id, subject_id, attendance_date, 
                             status, recorded_by, academic_year, remarks, recorded_at) 
                            VALUES ($student_id, $class_id, $subject_id, '$attendance_date_post',
                                    '$status', $teacher_id, '$current_year', 
                                    " . (!empty($remarks) ? "'$remarks'" : "NULL") . ", NOW())";
                }
                
                if (mysqli_query($conn, $sql)) {
                    $success_count++;
                } else {
                    $error_count++;
                    error_log("Attendance save error: " . mysqli_error($conn));
                }
            }
        }
    }
    
    if ($error_count == 0) {
        mysqli_commit($conn);
        $_SESSION['success_message'] = "✅ Attendance saved for $success_count records!";
    } else {
        mysqli_rollback($conn);
        $_SESSION['error_message'] = "⚠️ Saved $success_count records, $error_count errors occurred.";
    }
    
    header("Location: mark_attendance.php?academic_year=$current_year&class_id=$class_id&date=$attendance_date_post");
    exit();
}

// Load students and their attendance for teacher's subjects
$students = [];
$attendance_records = [];

if ($selected_class_id && !empty($subjects)) {
    // Get active students
    $students_query = mysqli_query($conn,
        "SELECT s.student_id, s.student_code, s.first_name, s.last_name
         FROM class_students cs
         JOIN students s ON cs.student_id = s.student_id
         WHERE cs.class_id = $selected_class_id 
         AND cs.academic_year = '$current_year'
         AND cs.enrollment_status = 'Active'
         AND s.is_active = 1
         ORDER BY s.first_name"
    );
    
    while ($student = mysqli_fetch_assoc($students_query)) {
        $students[] = [
            'student_id' => $student['student_id'],
            'student_code' => $student['student_code'],
            'full_name' => $student['first_name'] . ' ' . $student['last_name'],
            'first_name' => $student['first_name']
        ];
    }
    
    // Get existing attendance records for teacher's subjects
    if (!empty($students) && !empty($subjects)) {
        $student_ids = array_column($students, 'student_id');
        $student_ids_str = implode(',', $student_ids);
        $subject_ids = array_keys($subjects);
        $subject_ids_str = implode(',', $subject_ids);
        
        $att_query = mysqli_query($conn,
            "SELECT student_id, subject_id, status, remarks 
             FROM attendance 
             WHERE student_id IN ($student_ids_str) 
             AND attendance_date = '$attendance_date'
             AND class_id = $selected_class_id
             AND subject_id IN ($subject_ids_str)"
        );
        
        while ($att = mysqli_fetch_assoc($att_query)) {
            $attendance_records[$att['student_id']][$att['subject_id']] = [
                'status' => $att['status'],
                'remarks' => $att['remarks']
            ];
        }
    }
}

// Reset query pointers
if ($classes_query) mysqli_data_seek($classes_query, 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daily Attendance - My Subjects</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        body {
            background-color: #f8f9fa;
            padding-top: 20px;
        }
        .card {
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        .table th {
            background-color: #f8f9fa;
            font-weight: 600;
        }
        .attendance-select {
            min-width: 100px;
        }
        .subject-column {
            background-color: #f8f9fa;
            text-align: center;
            font-weight: 600;
            white-space: nowrap;
        }
        .student-info {
            background-color: #fff;
            position: sticky;
            left: 0;
            white-space: nowrap;
        }
        .table-responsive {
            overflow-x: auto;
        }
        .status-present { 
            background-color: #d1e7dd !important; 
            color: #0f5132 !important; 
            border-color: #badbcc !important;
        }
        .status-absent { 
            background-color: #f8d7da !important; 
            color: #842029 !important;
            border-color: #f5c2c7 !important;
        }
        .status-late { 
            background-color: #fff3cd !important; 
            color: #664d03 !important;
            border-color: #ffecb5 !important;
        }
        .status-excused { 
            background-color: #cff4fc !important; 
            color: #055160 !important;
            border-color: #b6effb !important;
        }
        .quick-actions {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        .date-info {
            background-color: #e7f1ff;
            padding: 10px 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        .teacher-info {
            background-color: #d4edda;
            padding: 10px 15px;
            border-radius: 5px;
            margin-bottom: 10px;
        }
        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: #6c757d;
        }
        .empty-state i {
            font-size: 48px;
            margin-bottom: 20px;
            color: #adb5bd;
        }
        @media print {
            .no-print {
                display: none !important;
            }
            .table th, .table td {
                border: 1px solid #dee2e6 !important;
            }
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <h4 class="mb-0">📅 Daily Attendance - My Subjects</h4>
                            <div class="text-end">
                                <small><?php echo htmlspecialchars($teacher_name); ?></small><br>
                                <small>Teacher</small>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (isset($_SESSION['success_message'])): ?>
                            <div class="alert alert-success alert-dismissible fade show">
                                <i class="bi bi-check-circle me-2"></i>
                                <?= $_SESSION['success_message'] ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                            <?php unset($_SESSION['success_message']); ?>
                        <?php endif; ?>
                        
                        <?php if (isset($_SESSION['error_message'])): ?>
                            <div class="alert alert-danger alert-dismissible fade show">
                                <i class="bi bi-exclamation-triangle me-2"></i>
                                <?= $_SESSION['error_message'] ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                            <?php unset($_SESSION['error_message']); ?>
                        <?php endif; ?>
                        
                        <!-- Teacher Info -->
                        <div class="teacher-info no-print">
                            <div class="row">
                                <div class="col-md-6">
                                    <h5><i class="bi bi-person-badge me-2"></i><?php echo htmlspecialchars($teacher_name); ?></h5>
                                    <p class="mb-0">You can mark attendance only for subjects you teach</p>
                                </div>
                                <div class="col-md-6 text-end">
                                    <a href="dashboard.php" class="btn btn-outline-primary btn-sm">
                                        <i class="bi bi-house-door me-1"></i> Dashboard
                                    </a>
                                    <a href="view_students.php" class="btn btn-outline-secondary btn-sm ms-2">
                                        <i class="bi bi-people me-1"></i> View Students
                                    </a>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Filter Form -->
                        <div class="no-print">
                            <form method="GET" class="row g-3 mb-4">
                                <div class="col-md-3">
                                    <label class="form-label">Academic Year</label>
                                    <select name="academic_year" class="form-select">
                                        <option value="2025-2026" <?= $current_year == '2025-2026' ? 'selected' : '' ?>>2025-2026</option>
                                        <option value="2026-2027" <?= $current_year == '2026-2027' ? 'selected' : '' ?>>2026-2027</option>
                                        <option value="2027-2028" <?= $current_year == '2027-2028' ? 'selected' : '' ?>>2027-2028</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Class</label>
                                    <select name="class_id" class="form-select" required>
                                        <option value="">Select Class</option>
                                        <?php while($class = mysqli_fetch_assoc($classes_query)): ?>
                                            <option value="<?= $class['class_id'] ?>" <?= $selected_class_id == $class['class_id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($class['class_name']) ?> (Grade <?= $class['grade'] ?>)
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Date</label>
                                    <input type="date" name="date" class="form-control" 
                                           value="<?= $attendance_date ?>" 
                                           max="<?= date('Y-m-d') ?>" 
                                           required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">&nbsp;</label>
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="bi bi-search me-1"></i> Load Attendance
                                    </button>
                                </div>
                            </form>
                        </div>
                        
                        <?php if ($selected_class_id && !empty($subjects) && !empty($students)): ?>
                        <!-- Date Info -->
                        <div class="date-info">
                            <div class="row">
                                <div class="col-md-6">
                                    <h5><?= htmlspecialchars($class_info['class_name']) ?></h5>
                                    <p class="mb-0">
                                        <strong>Grade:</strong> <?= $class_info['grade'] ?> | 
                                        <strong>Stream:</strong> <?= $class_info['stream'] ?>
                                    </p>
                                </div>
                                <div class="col-md-6 text-end">
                                    <h5><?= date('l, F j, Y', strtotime($attendance_date)) ?></h5>
                                    <p class="mb-0">
                                        <strong>Students:</strong> <?= count($students) ?> | 
                                        <strong>My Subjects:</strong> <?= count($subjects) ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Quick Actions -->
                        <div class="quick-actions no-print">
                            <div class="row align-items-center">
                                <div class="col-md-6">
                                    <div class="btn-group">
                                        <button type="button" class="btn btn-outline-success btn-sm" onclick="markAll('Present')">
                                            <i class="bi bi-check-circle me-1"></i> Mark All Present
                                        </button>
                                        <button type="button" class="btn btn-outline-danger btn-sm" onclick="markAll('Absent')">
                                            <i class="bi bi-x-circle me-1"></i> Mark All Absent
                                        </button>
                                        <button type="button" class="btn btn-outline-warning btn-sm" onclick="markAll('Late')">
                                            <i class="bi bi-clock-history me-1"></i> Mark All Late
                                        </button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="clearAll()">
                                            <i class="bi bi-eraser me-1"></i> Clear All
                                        </button>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="text-end">
                                        <small class="text-muted">
                                            <span class="badge bg-success me-2">Present</span>
                                            <span class="badge bg-danger me-2">Absent</span>
                                            <span class="badge bg-warning me-2">Late</span>
                                            <span class="badge bg-info">Excused</span>
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Attendance Form -->
                        <form method="POST" id="attendanceForm">
                            <input type="hidden" name="class_id" value="<?= $selected_class_id ?>">
                            <input type="hidden" name="attendance_date" value="<?= $attendance_date ?>">
                            
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="student-info">#</th>
                                            <th class="student-info">Code</th>
                                            <th class="student-info">Student Name</th>
                                            <?php foreach($subjects as $subject): ?>
                                            <th class="subject-column">
                                                <?= htmlspecialchars($subject['subject_name']) ?><br>
                                                <small class="text-muted"><?= $subject['subject_code'] ?></small>
                                            </th>
                                            <?php endforeach; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($students as $i => $student): ?>
                                        <tr>
                                            <td class="student-info"><?= $i+1 ?></td>
                                            <td class="student-info"><?= htmlspecialchars($student['student_code']) ?></td>
                                            <td class="student-info"><?= htmlspecialchars($student['full_name']) ?></td>
                                            
                                            <?php foreach($subjects as $subject_id => $subject): 
                                                $att_status = $attendance_records[$student['student_id']][$subject_id]['status'] ?? '';
                                                $att_remarks = $attendance_records[$student['student_id']][$subject_id]['remarks'] ?? '';
                                            ?>
                                            <td>
                                                <select name="attendance[<?= $student['student_id'] ?>][<?= $subject_id ?>][status]" 
                                                        class="form-select form-select-sm attendance-select status-<?= $att_status ?>" 
                                                        onchange="updateStatusColor(this)">
                                                    <option value="">-- Select --</option>
                                                    <option value="Present" <?= $att_status == 'Present' ? 'selected' : '' ?>>Present</option>
                                                    <option value="Absent" <?= $att_status == 'Absent' ? 'selected' : '' ?>>Absent</option>
                                                    <option value="Late" <?= $att_status == 'Late' ? 'selected' : '' ?>>Late</option>
                                                    <option value="Excused" <?= $att_status == 'Excused' ? 'selected' : '' ?>>Excused</option>
                                                </select>
                                                
                                                <input type="text" 
                                                       name="attendance[<?= $student['student_id'] ?>][<?= $subject_id ?>][remarks]" 
                                                       class="form-control form-control-sm mt-1" 
                                                       placeholder="Remarks (optional)" 
                                                       value="<?= htmlspecialchars($att_remarks) ?>"
                                                       style="font-size: 11px;">
                                            </td>
                                            <?php endforeach; ?>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <div class="mt-4 text-center no-print">
                                <button type="submit" name="submit_attendance" class="btn btn-success btn-lg px-5">
                                    <i class="bi bi-save me-2"></i> Save Attendance
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-lg px-5 ms-3" onclick="window.print()">
                                    <i class="bi bi-printer me-2"></i> Print
                                </button>
                            </div>
                        </form>
                        
                        <script>
                        // Update select color based on status
                        function updateStatusColor(select) {
                            select.className = 'form-select form-select-sm attendance-select';
                            if (select.value) {
                                select.classList.add('status-' + select.value.toLowerCase());
                            }
                        }
                        
                        // Initialize status colors on load
                        document.addEventListener('DOMContentLoaded', function() {
                            document.querySelectorAll('.attendance-select').forEach(select => {
                                if (select.value) {
                                    select.classList.add('status-' + select.value.toLowerCase());
                                }
                            });
                        });
                        
                        // Mark all students for all subjects with a status
                        function markAll(status) {
                            if (confirm(`Mark all students as ${status} for all your subjects?`)) {
                                document.querySelectorAll('.attendance-select').forEach(select => {
                                    select.value = status;
                                    updateStatusColor(select);
                                });
                            }
                        }
                        
                        // Clear all selections
                        function clearAll() {
                            if (confirm('Clear all attendance selections?')) {
                                document.querySelectorAll('.attendance-select').forEach(select => {
                                    select.value = '';
                                    select.className = 'form-select form-select-sm attendance-select';
                                });
                                document.querySelectorAll('input[type="text"]').forEach(input => {
                                    input.value = '';
                                });
                            }
                        }
                        
                        // Form submit confirmation
                        document.getElementById('attendanceForm').addEventListener('submit', function(e) {
                            if (!confirm('Save attendance for all students?')) {
                                e.preventDefault();
                            }
                        });
                        
                        // Keyboard shortcuts
                        document.addEventListener('keydown', function(e) {
                            // Ctrl+S to save
                            if (e.ctrlKey && e.key === 's') {
                                e.preventDefault();
                                document.querySelector('button[name="submit_attendance"]').click();
                            }
                        });
                        </script>
                        
                        <?php elseif ($selected_class_id && empty($subjects)): ?>
                        <div class="empty-state">
                            <i class="bi bi-book"></i>
                            <h4>No Subjects Assigned</h4>
                            <p>You are not teaching any subjects in this class for <?= $current_year ?>.</p>
                            <p class="text-muted">Please contact the administrator to get assigned subjects.</p>
                        </div>
                        <?php elseif ($selected_class_id && empty($students)): ?>
                        <div class="empty-state">
                            <i class="bi bi-people"></i>
                            <h4>No Students Found</h4>
                            <p>No active students found in this class for <?= $current_year ?>.</p>
                        </div>
                        <?php elseif (!$selected_class_id): ?>
                        <div class="empty-state">
                            <i class="bi bi-calendar-check"></i>
                            <h4>Select Class and Date</h4>
                            <p>Please select a class and date to mark attendance.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="card-footer text-muted text-center no-print">
                        <small>© <?= date('Y') ?> Greenfield School - Teacher Attendance System</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>