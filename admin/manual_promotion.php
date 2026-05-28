<?php
// admin/manual_promotion.php - WORKING VERSION
session_start();
require_once '../auth/auth_check.php';
require_once '../config/db.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

// Get student_id from URL
$student_id = isset($_GET['student_id']) ? intval($_GET['student_id']) : 0;

// Get all available academic years from database
$year_query = mysqli_query($conn, 
    "SELECT DISTINCT academic_year 
     FROM classes 
     WHERE academic_year IS NOT NULL AND academic_year != ''
     ORDER BY academic_year DESC"
);

$available_years = [];
while ($row = mysqli_fetch_assoc($year_query)) {
    $available_years[] = $row['academic_year'];
}

// Get selected academic year from GET or use default
$selected_year = $_GET['academic_year'] ?? $available_years[0] ?? date('Y') . '-' . (date('Y') + 1);

// Function to calculate next academic year
function calculateNextYear($current_year) {
    if (preg_match('/(\d{4})-(\d{4})/', $current_year, $matches)) {
        $start = (int)$matches[1];
        $end = (int)$matches[2];
        return ($start + 1) . '-' . ($end + 1);
    }
    return (date('Y') + 1) . '-' . (date('Y') + 2);
}

$current_year = $selected_year;
$next_year = calculateNextYear($current_year);

// ======================================================================
// GET STUDENT INFORMATION
// ======================================================================
$student_query = mysqli_query($conn,
    "SELECT s.*, c.class_id, c.class_name, c.grade, c.stream,
            cs.academic_year, cs.id as enrollment_id
     FROM students s
     LEFT JOIN class_students cs ON s.student_id = cs.student_id
     LEFT JOIN classes c ON cs.class_id = c.class_id
     WHERE s.student_id = $student_id 
     AND cs.academic_year = '$current_year'
     AND cs.enrollment_status = 'Active'
     LIMIT 1"
);

$student = mysqli_fetch_assoc($student_query);

// Get promotion record
$promotion_query = mysqli_query($conn,
    "SELECT * FROM student_promotions 
     WHERE student_id = $student_id 
     AND from_year = '$current_year'"
);
$promotion = mysqli_fetch_assoc($promotion_query);

$next_grade = ($student ? (($student['grade'] == 12) ? 'GRADUATE' : $student['grade'] + 1) : 0);

// ======================================================================
// FIXED PROMOTION PROCESSING - SIMPLE AND WORKING
// ======================================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['process_promotion'])) {
    $action = $_POST['action'];
    $to_class_id = isset($_POST['to_class_id']) ? intval($_POST['to_class_id']) : 0;
    $notes = mysqli_real_escape_string($conn, $_POST['notes']);
    
    $form_year = $_POST['academic_year'] ?? $current_year;
    $form_next_year = calculateNextYear($form_year);
    
    if ($action == 'promote' && $to_class_id > 0 && $next_grade != 'GRADUATE') {
        
        // STEP 1: Get class name for confirmation
        $class_info = mysqli_query($conn, "SELECT class_name FROM classes WHERE class_id = $to_class_id");
        $class_row = mysqli_fetch_assoc($class_info);
        $class_name = $class_row['class_name'] ?? 'Unknown';
        
        // STEP 2: Check if student is already enrolled in next year's class
        $check_sql = "SELECT * FROM class_students 
                      WHERE student_id = $student_id 
                      AND academic_year = '$form_next_year' 
                      AND enrollment_status = 'Active'";
        $check_result = mysqli_query($conn, $check_sql);
        
        if (mysqli_num_rows($check_result) > 0) {
            // Update existing enrollment
            $update_sql = "UPDATE class_students 
                          SET class_id = $to_class_id,
                              enrollment_date = CURDATE()
                          WHERE student_id = $student_id 
                          AND academic_year = '$form_next_year'";
            
            if (mysqli_query($conn, $update_sql)) {
                $enrollment_action = "updated";
            } else {
                $_SESSION['error'] = "Failed to update enrollment: " . mysqli_error($conn);
                header("Location: promotion_management.php?academic_year=" . urlencode($form_year));
                exit();
            }
        } else {
            // Insert new enrollment - SIMPLE DIRECT INSERT
            $insert_sql = "INSERT INTO class_students 
                          (class_id, student_id, academic_year, enrollment_date, enrollment_status) 
                          VALUES ($to_class_id, $student_id, '$form_next_year', CURDATE(), 'Active')";
            
            if (mysqli_query($conn, $insert_sql)) {
                $enrollment_action = "created new";
                $insert_id = mysqli_insert_id($conn);
            } else {
                $_SESSION['error'] = "Failed to insert enrollment: " . mysqli_error($conn) . "<br>SQL: " . $insert_sql;
                header("Location: promotion_management.php?academic_year=" . urlencode($form_year));
                exit();
            }
        }
        
        // STEP 3: Update current enrollment status
        $update_current = "UPDATE class_students 
                          SET enrollment_status = 'Transferred'
                          WHERE student_id = $student_id 
                          AND academic_year = '$form_year'
                          AND enrollment_status = 'Active'";
        mysqli_query($conn, $update_current);
        
        // STEP 4: Update or create promotion record
        if ($promotion) {
            $update_promo = "UPDATE student_promotions 
                            SET status = 'Promoted', 
                                to_class_id = $to_class_id,
                                to_year = '$form_next_year',
                                to_grade = $next_grade,
                                promoted_by = {$_SESSION['user_id']},
                                notes = '$notes',
                                promotion_date = CURDATE()
                            WHERE student_id = $student_id 
                            AND from_year = '$form_year'";
        } else {
            $update_promo = "INSERT INTO student_promotions 
                            (student_id, from_grade, to_grade, from_class_id, to_class_id,
                             from_year, to_year, average_score, status, promoted_by, notes, promotion_date)
                            VALUES ($student_id, {$student['grade']}, $next_grade, {$student['class_id']}, $to_class_id,
                            '$form_year', '$form_next_year', 0, 'Promoted', {$_SESSION['user_id']}, '$notes', CURDATE())";
        }
        mysqli_query($conn, $update_promo);
        
        $_SESSION['success'] = "✅ PROMOTION SUCCESSFUL!<br>
                               • Student: {$student['first_name']} {$student['last_name']}<br>
                               • From: $form_year (Grade {$student['grade']})<br>
                               • To: $form_next_year (Grade $next_grade)<br>
                               • Class: $class_name (ID: $to_class_id)<br>
                               • Enrollment: $enrollment_action in class_students table";
        
    } elseif ($action == 'retain') {
        // Mark as retained
        $update_retain = "UPDATE student_promotions 
                         SET status = 'Retained',
                             promoted_by = {$_SESSION['user_id']},
                             notes = '$notes',
                             promotion_date = CURDATE()
                         WHERE student_id = $student_id 
                         AND from_year = '$form_year'";
        mysqli_query($conn, $update_retain);
        
        $_SESSION['success'] = "📌 Student marked as retained for $form_year.";
        
    } elseif ($action == 'graduate' && $next_grade == 'GRADUATE') {
        // Mark as graduated
        mysqli_query($conn,
            "UPDATE class_students 
             SET enrollment_status = 'Graduated'
             WHERE student_id = $student_id 
             AND academic_year = '$form_year'"
        );
        
        mysqli_query($conn,
            "UPDATE student_promotions 
             SET status = 'Graduated',
                 promoted_by = {$_SESSION['user_id']},
                 notes = '$notes',
                 promotion_date = CURDATE()
             WHERE student_id = $student_id 
             AND from_year = '$form_year'"
        );
        
        $_SESSION['success'] = "🎓 Student marked as graduated from $form_year!";
    }
    
    header("Location: promotion_management.php?academic_year=" . urlencode($form_year));
    exit();
}

// ======================================================================
// GET AVAILABLE CLASSES FOR NEXT YEAR
// ======================================================================
if ($next_grade != 'GRADUATE' && $student) {
    $classes_query = mysqli_query($conn,
        "SELECT c.*, 
                (SELECT COUNT(*) FROM class_students cs2 
                 WHERE cs2.class_id = c.class_id 
                 AND cs2.academic_year = '$next_year'
                 AND cs2.enrollment_status = 'Active') as current_enrollment
         FROM classes c
         WHERE c.grade = $next_grade 
         AND c.academic_year = '$next_year'
         ORDER BY c.stream, c.class_name"
    );
} else {
    $classes_query = false;
}

// Get current enrollment status
$current_enrollment = mysqli_query($conn,
    "SELECT cs.*, c.class_name 
     FROM class_students cs
     LEFT JOIN classes c ON cs.class_id = c.class_id
     WHERE cs.student_id = $student_id 
     AND cs.academic_year = '$current_year'
     AND cs.enrollment_status = 'Active'
     LIMIT 1"
);

$next_enrollment = mysqli_query($conn,
    "SELECT cs.*, c.class_name, c.grade 
     FROM class_students cs
     LEFT JOIN classes c ON cs.class_id = c.class_id
     WHERE cs.student_id = $student_id 
     AND cs.academic_year = '$next_year'
     AND cs.enrollment_status = 'Active'
     LIMIT 1"
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manual Student Promotion - Greenfield School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .promotion-header {
            background: linear-gradient(135deg, #4361ee 0%, #3a0ca3 100%);
            color: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .sql-debug {
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            padding: 10px;
            border-radius: 5px;
            margin: 10px 0;
            font-family: 'Courier New', monospace;
            font-size: 12px;
        }
        .db-action {
            padding: 10px;
            margin: 5px 0;
            border-radius: 5px;
            font-weight: bold;
        }
        .db-insert { background-color: #d4edda; color: #155724; border-left: 4px solid #28a745; }
        .db-update { background-color: #cce5ff; color: #004085; border-left: 4px solid #007bff; }
        .class-option {
            padding: 15px;
            margin-bottom: 10px;
            border: 2px solid #dee2e6;
            border-radius: 8px;
            transition: all 0.3s;
            cursor: pointer;
        }
        .class-option:hover {
            border-color: #4361ee;
            background-color: rgba(67, 97, 238, 0.05);
        }
        .class-option.selected {
            border-color: #198754;
            background-color: rgba(25, 135, 84, 0.05);
        }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>
    
    <div class="container-fluid mt-4">
        <!-- Academic Year Selector -->
        <div class="row mb-3">
            <div class="col-md-12">
                <div style="background: #4361ee; border-radius: 8px; padding: 10px;">
                    <form method="GET" class="row g-2 align-items-center">
                        <div class="col-auto">
                            <label class="col-form-label text-white">
                                <i class="fas fa-calendar-alt me-2"></i>Academic Year:
                            </label>
                        </div>
                        <div class="col-auto">
                            <select name="academic_year" class="form-select form-select-sm" onchange="this.form.submit()">
                                <?php foreach ($available_years as $year): ?>
                                <option value="<?php echo $year; ?>" <?php echo ($year == $current_year) ? 'selected' : ''; ?>>
                                    <?php echo $year; ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <input type="hidden" name="student_id" value="<?php echo $student_id; ?>">
                    </form>
                </div>
            </div>
        </div>
        
        <?php if ($student): ?>
        <!-- Success/Error Messages -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo str_replace("\n", "<br>", $_SESSION['success']); unset($_SESSION['success']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <!-- Student Header -->
        <div class="promotion-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h2>
                        <i class="fas fa-user-graduate me-2"></i>
                        Manual Student Promotion
                    </h2>
                    <p class="mb-0">
                        Processing: <strong><?php echo $current_year; ?></strong> → 
                        Next Year: <strong><?php echo $next_year; ?></strong>
                    </p>
                </div>
                <div class="col-md-4 text-end">
                    <a href="promotion_management.php?academic_year=<?php echo $current_year; ?>" 
                       class="btn btn-light">
                        <i class="fas fa-arrow-left me-2"></i> Back to Promotion List
                    </a>
                </div>
            </div>
        </div>
                
        <!-- Student Info -->
        <div class="row mb-3">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h6 class="mb-0">Current Enrollment (<?php echo $current_year; ?>)</h6>
                    </div>
                    <div class="card-body">
                        <table class="table table-sm">
                            <tr><th>Name:</th><td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td></tr>
                            <tr><th>Student Code:</th><td><?php echo htmlspecialchars($student['student_code']); ?></td></tr>
                            <tr><th>Current Class:</th><td><?php echo htmlspecialchars($student['class_name']); ?></td></tr>
                            <tr><th>Grade:</th><td>Grade <?php echo $student['grade']; ?></td></tr>
                            <tr><th>Stream:</th><td><?php echo $student['stream']; ?></td></tr>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h6 class="mb-0">Next Year (<?php echo $next_year; ?>)</h6>
                    </div>
                    <div class="card-body">
                        <table class="table table-sm">
                            <tr><th>Next Grade:</th><td><strong><?php echo ($next_grade == 'GRADUATE') ? 'GRADUATE' : "Grade $next_grade"; ?></strong></td></tr>
                            <tr><th>Next Year:</th><td><?php echo $next_year; ?></td></tr>
                            <tr><th>Current Status:</th>
                                <td>
                                    <?php if ($promotion): ?>
                                        <span class="badge bg-<?php echo ($promotion['status'] == 'Eligible') ? 'success' : 'warning'; ?>">
                                            <?php echo $promotion['status']; ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Not Processed</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr><th>Average Score:</th>
                                <td>
                                    <?php if ($promotion): ?>
                                        <strong class="<?php echo ($promotion['average_score'] >= 50) ? 'text-success' : 'text-danger'; ?>">
                                            <?php echo number_format($promotion['average_score'], 2); ?>
                                        </strong>
                                    <?php else: ?>
                                        <span class="text-muted">N/A</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Promotion Form -->
        <div class="card">
            <div class="card-header bg-warning">
                <h5 class="mb-0"><i class="fas fa-tasks me-2"></i> Promotion Actions</h5>
            </div>
            <div class="card-body">
                <form method="POST" id="promotionForm">
                    <input type="hidden" name="academic_year" value="<?php echo $current_year; ?>">
                    
                    <!-- Action Selection -->
                    <div class="mb-4">
                        <h6>Select Action:</h6>
                        <div class="row g-2">
                            <?php if ($next_grade != 'GRADUATE'): ?>
                            <div class="col-md-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="action" id="promote" value="promote" checked>
                                    <label class="form-check-label" for="promote">
                                        <strong>Promote to Grade <?php echo $next_grade; ?></strong><br>
                                        <small>Will insert new record in class_students table</small>
                                    </label>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <div class="col-md-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="action" id="retain" value="retain">
                                    <label class="form-check-label" for="retain">
                                        <strong>Retain in Grade <?php echo $student['grade']; ?></strong><br>
                                        <small>Stay in current grade</small>
                                    </label>
                                </div>
                            </div>
                            
                            <?php if ($next_grade == 'GRADUATE'): ?>
                            <div class="col-md-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="action" id="graduate" value="graduate" checked>
                                    <label class="form-check-label" for="graduate">
                                        <strong>Graduate</strong><br>
                                        <small>Complete Grade 12</small>
                                    </label>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Class Selection -->
                    <?php if ($next_grade != 'GRADUATE' && $classes_query && mysqli_num_rows($classes_query) > 0): ?>
                    <div class="mb-4" id="classSelectionSection">
                        <h6>Select Class for Next Year (<?php echo $next_year; ?>):</h6>
                        <div class="row g-3">
                            <?php while($class = mysqli_fetch_assoc($classes_query)): 
                                $available_seats = $class['capacity'] - $class['current_enrollment'];
                            ?>
                            <div class="col-md-6">
                                <div class="class-option" onclick="selectClass(<?php echo $class['class_id']; ?>)">
                                    <div class="form-check">
                                        <input class="form-check-input class-radio" type="radio" 
                                               name="to_class_id" id="class_<?php echo $class['class_id']; ?>" 
                                               value="<?php echo $class['class_id']; ?>"
                                               data-class-name="<?php echo htmlspecialchars($class['class_name']); ?>">
                                        <label class="form-check-label w-100" for="class_<?php echo $class['class_id']; ?>">
                                            <strong><?php echo htmlspecialchars($class['class_name']); ?></strong><br>
                                            <small>Stream: <?php echo $class['stream']; ?> | 
                                                   Seats: <?php echo $available_seats; ?> available<br>
                                                   ID: <?php echo $class['class_id']; ?>
                                            </small>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                    <?php elseif ($next_grade != 'GRADUATE'): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        No classes found for Grade <?php echo $next_grade; ?> in <?php echo $next_year; ?>!<br>
                        Please create classes first in <a href="add_class.php?grade=<?php echo $next_grade; ?>&year=<?php echo $next_year; ?>">Add Class</a>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Notes -->
                    <div class="mb-4">
                        <label for="notes" class="form-label">Notes</label>
                        <textarea class="form-control" id="notes" name="notes" rows="2" placeholder="Optional notes..."></textarea>
                    </div>
                    
                    <!-- Submit Button -->
                    <div class="text-center">
                        <button type="submit" name="process_promotion" class="btn btn-success btn-lg px-5">
                            <i class="fas fa-check-circle me-2"></i> Process Promotion
                        </button>
                        <a href="promotion_management.php?academic_year=<?php echo $current_year; ?>" 
                           class="btn btn-secondary ms-2">
                            Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Database Verification -->
        <div class="card mt-3">
            <div class="card-header bg-info text-white">
                <h6 class="mb-0"><i class="fas fa-search me-2"></i> Verify Database Records</h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-12">
                        <h6>Current class_students records:</h6>
                        <?php
                        $records = mysqli_query($conn,
                            "SELECT cs.*, c.class_name, c.academic_year 
                             FROM class_students cs
                             LEFT JOIN classes c ON cs.class_id = c.class_id
                             WHERE cs.student_id = $student_id
                             ORDER BY cs.academic_year DESC"
                        );
                        
                        if (mysqli_num_rows($records) > 0): ?>
                            <div style="max-height: 200px; overflow-y: auto;">
                                <table class="table table-sm table-bordered">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Class</th>
                                            <th>Year</th>
                                            <th>Status</th>
                                            <th>Date</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($rec = mysqli_fetch_assoc($records)): ?>
                                        <tr>
                                            <td><?php echo $rec['id']; ?></td>
                                            <td><?php echo $rec['class_name']; ?></td>
                                            <td><?php echo $rec['academic_year']; ?></td>
                                            <td><span class="badge bg-<?php echo ($rec['enrollment_status'] == 'Active') ? 'success' : 'info'; ?>">
                                                <?php echo $rec['enrollment_status']; ?>
                                            </span></td>
                                            <td><?php echo $rec['enrollment_date']; ?></td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="text-danger">No records in class_students table!</p>
                        <?php endif; ?>
                    </div>
                    
                </div>
            </div>
        </div>
        
        <?php else: ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-triangle me-2"></i>
            Student not found or not enrolled in <?php echo $current_year; ?>.
        </div>
        <?php endif; ?>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Class selection
        function selectClass(classId) {
            const radio = document.getElementById('class_' + classId);
            if (radio) {
                radio.checked = true;
                document.querySelectorAll('.class-option').forEach(opt => {
                    opt.classList.remove('selected');
                });
                radio.closest('.class-option').classList.add('selected');
            }
        }
        
        // Form validation
        document.getElementById('promotionForm').addEventListener('submit', function(e) {
            const action = document.querySelector('input[name="action"]:checked');
            
            if (!action) {
                e.preventDefault();
                alert('Please select an action!');
                return false;
            }
            
            if (action.value === 'promote') {
                const classSelected = document.querySelector('input[name="to_class_id"]:checked');
                if (!classSelected) {
                    e.preventDefault();
                    alert('Please select a class for next year!');
                    return false;
                }
                
                const className = classSelected.getAttribute('data-class-name') || 'the selected class';
                if (!confirm(`Are you sure you want to promote this student to ${className} for ${<?php echo json_encode($next_year); ?>}?`)) {
                    e.preventDefault();
                    return false;
                }
            }
            
            return true;
        });
        
        // Auto-select first class
        document.addEventListener('DOMContentLoaded', function() {
            const firstClass = document.querySelector('.class-radio');
            if (firstClass) {
                firstClass.checked = true;
                selectClass(firstClass.value);
            }
        });
    </script>
</body>
</html>