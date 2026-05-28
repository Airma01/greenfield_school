<?php
// admin/assign_class_teacher.php - FIXED VERSION WITH ACADEMIC YEARS
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../config/db.php';

$error = '';
$success = '';
$current_year = isset($_GET['academic_year']) ? $_GET['academic_year'] : '2024-2025';

// Get all academic years from classes
$academic_years_query = mysqli_query($conn, 
    "SELECT DISTINCT academic_year FROM classes ORDER BY academic_year DESC"
);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $class_id = intval($_POST['class_id'] ?? 0);
    $subject_teachers = $_POST['subject_teachers'] ?? [];
    
    if ($class_id <= 0) {
        $error = "Please select a class!";
    } else {
        // Get class academic year
        $class_year_query = mysqli_query($conn,
            "SELECT academic_year FROM classes WHERE class_id = $class_id"
        );
        $class_year = mysqli_fetch_assoc($class_year_query);
        $class_academic_year = $class_year['academic_year'];
        
        // Start transaction
        mysqli_begin_transaction($conn);
        
        try {
            // DON'T delete existing subjects - only update teacher assignments
            foreach ($subject_teachers as $subject_id => $teacher_id) {
                $subject_id = intval($subject_id);
                $teacher_id = intval($teacher_id);
                
                if ($subject_id > 0) {
                    if ($teacher_id > 0) {
                        // Check if subject already assigned to this class
                        $check_query = mysqli_query($conn,
                            "SELECT id FROM class_subjects 
                             WHERE class_id = $class_id 
                             AND subject_id = $subject_id 
                             AND academic_year = '$class_academic_year'"
                        );
                        
                        if (mysqli_num_rows($check_query) > 0) {
                            // Update existing assignment with teacher
                            mysqli_query($conn, 
                                "UPDATE class_subjects 
                                 SET teacher_id = $teacher_id 
                                 WHERE class_id = $class_id 
                                 AND subject_id = $subject_id 
                                 AND academic_year = '$class_academic_year'"
                            );
                        } else {
                            // Insert new assignment with teacher
                            mysqli_query($conn, 
                                "INSERT INTO class_subjects (class_id, subject_id, teacher_id, academic_year) 
                                 VALUES ($class_id, $subject_id, $teacher_id, '$class_academic_year')"
                            );
                        }
                    } else {
                        // Remove teacher assignment but keep subject
                        mysqli_query($conn, 
                            "UPDATE class_subjects 
                             SET teacher_id = NULL 
                             WHERE class_id = $class_id 
                             AND subject_id = $subject_id 
                             AND academic_year = '$class_academic_year'"
                        );
                    }
                }
            }
            
            mysqli_commit($conn);
            $success = "Teachers assigned successfully to class!";
            
            // Refresh to show updated data
            header("Location: assign_class_teacher.php?class_id=" . $class_id . "&academic_year=" . $current_year . "&success=1");
            exit();
            
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $error = "Error assigning teachers: " . mysqli_error($conn);
        }
    }
}

// Get selected class ID from URL or form
$selected_class_id = isset($_GET['class_id']) ? intval($_GET['class_id']) : 0;

// Get all classes for current academic year
$classes_result = mysqli_query($conn, 
    "SELECT class_id, class_name, grade, stream, academic_year 
     FROM classes 
     WHERE academic_year = '$current_year'
     ORDER BY grade, class_name"
);

$classes = [];
while($row = mysqli_fetch_assoc($classes_result)) {
    $classes[] = $row;
}

// Get all subjects for selected class
$subjects = [];
$class_info = null;

if ($selected_class_id > 0) {
    // Get class info including academic year
    $class_info_result = mysqli_query($conn, 
        "SELECT class_name, grade, stream, academic_year 
         FROM classes 
         WHERE class_id = $selected_class_id"
    );
    $class_info = mysqli_fetch_assoc($class_info_result);
    
    // Get subjects ALREADY ASSIGNED to this class from class_subjects table
    $subjects_query = "
        SELECT DISTINCT s.subject_id, s.subject_name, s.subject_code
        FROM class_subjects cs
        JOIN subjects s ON cs.subject_id = s.subject_id
        WHERE cs.class_id = $selected_class_id
        AND cs.academic_year = '{$class_info['academic_year']}'
        ORDER BY s.subject_name
    ";
    
    $subjects_result = mysqli_query($conn, $subjects_query);
    if (!$subjects_result) {
        $error = "Query error: " . mysqli_error($conn);
    } else {
        while($row = mysqli_fetch_assoc($subjects_result)) {
            $subjects[] = $row;
        }
        
        // If no subjects found in class_subjects, get subjects from subjects table based on grade/stream
        if (count($subjects) == 0) {
            $grade = $class_info['grade'] ?? 0;
            $stream = $class_info['stream'] ?? 'None';
            
            if ($grade == 9 || $grade == 10) {
                $subjects_query = "SELECT s.subject_id, s.subject_name, s.subject_code 
                                  FROM subjects s 
                                  WHERE (s.grade_range = '9-10' OR s.grade_range LIKE '%$grade%')
                                  AND s.stream_applicable IN ('All', 'None')
                                  ORDER BY s.subject_name";
            } elseif ($grade == 11 || $grade == 12) {
                if ($stream == 'Natural') {
                    $subjects_query = "SELECT s.subject_id, s.subject_name, s.subject_code 
                                      FROM subjects s 
                                      WHERE (s.grade_range = '11-N' OR s.grade_range = '11-12')
                                      AND s.stream_applicable IN ('All', 'Natural', 'None')
                                      ORDER BY s.subject_name";
                } elseif ($stream == 'Social') {
                    $subjects_query = "SELECT s.subject_id, s.subject_name, s.subject_code 
                                      FROM subjects s 
                                      WHERE (s.grade_range = '11-S' OR s.grade_range = '11-12')
                                      AND s.stream_applicable IN ('All', 'Social', 'None')
                                      ORDER BY s.subject_name";
                } else {
                    $subjects_query = "SELECT s.subject_id, s.subject_name, s.subject_code 
                                      FROM subjects s 
                                      WHERE (s.grade_range = '11-N' OR s.grade_range = '11-S' OR s.grade_range = '11-12')
                                      AND s.stream_applicable IN ('All', 'None')
                                      ORDER BY s.subject_name";
                }
            }
            
            $subjects_result = mysqli_query($conn, $subjects_query);
            if ($subjects_result) {
                while($row = mysqli_fetch_assoc($subjects_result)) {
                    $subjects[] = $row;
                }
            }
        }
    }
    
    // Get currently assigned teachers for this class
    $current_assignments = [];
    $assignments_result = mysqli_query($conn,
        "SELECT cs.subject_id, cs.teacher_id, 
                t.teacher_code, t.first_name, t.last_name
         FROM class_subjects cs
         LEFT JOIN teachers t ON cs.teacher_id = t.teacher_id
         WHERE cs.class_id = $selected_class_id 
         AND cs.academic_year = '{$class_info['academic_year']}'"
    );
    
    while($row = mysqli_fetch_assoc($assignments_result)) {
        $current_assignments[$row['subject_id']] = $row;
    }
}

// FIXED LINE 206: Get all teachers - check what columns exist in your teachers table
// First, let's check what columns exist in the teachers table
$check_columns = mysqli_query($conn, "SHOW COLUMNS FROM teachers");
$teacher_columns = [];
while($col = mysqli_fetch_assoc($check_columns)) {
    $teacher_columns[] = $col['Field'];
}

// Build query based on available columns
if (in_array('is_active', $teacher_columns)) {
    $teachers_query = "SELECT teacher_id, teacher_code, first_name, last_name 
                      FROM teachers 
                      WHERE is_active = 1 
                      ORDER BY first_name, last_name";
} elseif (in_array('status', $teacher_columns)) {
    $teachers_query = "SELECT teacher_id, teacher_code, first_name, last_name 
                      FROM teachers 
                      WHERE status = 'active' 
                      ORDER BY first_name, last_name";
} else {
    // If no status column exists, get all teachers
    $teachers_query = "SELECT teacher_id, teacher_code, first_name, last_name 
                      FROM teachers 
                      ORDER BY first_name, last_name";
}

$teachers_result = mysqli_query($conn, $teachers_query);
if (!$teachers_result) {
    $error = "Error loading teachers: " . mysqli_error($conn);
    $teachers = [];
} else {
    $teachers = [];
    while($row = mysqli_fetch_assoc($teachers_result)) {
        $teachers[] = $row;
    }
}

// Check for success message
if (isset($_GET['success']) && $_GET['success'] == 1) {
    $success = "Teachers assigned successfully to class!";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assign Teachers to Class - Greenfield School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .teacher-select {
            width: 100%;
        }
        .debug-info {
            background: #f8f9fa;
            padding: 15px;
            border-left: 4px solid #007bff;
            margin-bottom: 20px;
            border-radius: 5px;
        }
        .year-badge {
            font-size: 0.8em;
        }
        .no-subjects-alert {
            border: 2px dashed #dc3545;
            padding: 30px;
            text-align: center;
            border-radius: 10px;
            margin: 20px 0;
        }
        .academic-year-header {
            background: linear-gradient(135deg, #6c757d 0%, #495057 100%);
            color: white;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .year-selector {
            max-width: 200px;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">
                <i class="fas fa-school me-2"></i> Greenfield School
            </a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text text-white me-3">
                    Admin: <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Admin'); ?>
                </span>
                <a class="btn btn-light btn-sm me-2" href="dashboard.php">Dashboard</a>
                <a class="btn btn-outline-light btn-sm" href="../auth/logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <h4 class="mb-0"><i class="fas fa-user-tie me-2"></i> Assign Teachers to Class</h4>
                            <div class="year-selector">
                                <form method="GET" action="" class="d-flex">
                                    <input type="hidden" name="class_id" value="<?php echo $selected_class_id; ?>">
                                    <select name="academic_year" class="form-control form-control-sm" onchange="this.form.submit()">
                                        <?php 
                                        mysqli_data_seek($academic_years_query, 0);
                                        while($year = mysqli_fetch_assoc($academic_years_query)): ?>
                                            <option value="<?php echo $year['academic_year']; ?>" 
                                                <?php echo $current_year == $year['academic_year'] ? 'selected' : ''; ?>>
                                                <?php echo $year['academic_year']; ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if ($error): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-circle me-2"></i>
                                <?php echo $error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i>
                                <?php echo $success; ?>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Debug: Show teacher table columns -->
                        <?php if (isset($_GET['debug'])): ?>
                        <div class="alert alert-info">
                            <h6>Teacher Table Columns:</h6>
                            <ul>
                                <?php foreach($teacher_columns as $col): ?>
                                    <li><?php echo $col; ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <p>Query used: <?php echo htmlspecialchars($teachers_query); ?></p>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Academic Year Header -->
                        <div class="academic-year-header">
                            <div class="row align-items-center">
                                <div class="col-md-8">
                                    <h5 class="mb-0">
                                        <i class="fas fa-calendar-alt me-2"></i>
                                        Academic Year: <strong><?php echo $current_year; ?></strong>
                                    </h5>
                                    <small>Select a class to assign teachers</small>
                                </div>
                                <div class="col-md-4 text-end">
                                    <a href="assign_subject.php?academic_year=<?php echo $current_year; ?>" 
                                       class="btn btn-sm btn-light">
                                        <i class="fas fa-book me-1"></i> Manage Subjects
                                    </a>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Debug Info -->
                        <?php if ($selected_class_id > 0 && $class_info): ?>
                        <div class="debug-info">
                            <div class="row">
                                <div class="col-md-8">
                                    <h5 class="mb-2">
                                        <i class="fas fa-chalkboard-teacher me-2"></i>
                                        <?php echo htmlspecialchars($class_info['class_name']); ?>
                                    </h5>
                                    <p class="mb-1">
                                        <strong>Grade:</strong> <?php echo $class_info['grade']; ?> |
                                        <strong>Stream:</strong> <?php echo $class_info['stream']; ?> |
                                        <strong>Year:</strong> <?php echo $class_info['academic_year']; ?>
                                    </p>
                                    <p class="mb-0">
                                        <strong>Subjects Found:</strong> <?php echo count($subjects); ?> |
                                        <strong>Teachers Available:</strong> <?php echo count($teachers); ?>
                                    </p>
                                </div>
                                <div class="col-md-4 text-end">
                                    <a href="assign_subject.php?class_id=<?php echo $selected_class_id; ?>&academic_year=<?php echo $current_year; ?>" 
                                       class="btn btn-sm btn-warning">
                                        <i class="fas fa-plus-circle me-1"></i> Add More Subjects
                                    </a>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Step 1: Select Class -->
                        <div class="mb-4">
                            <h5><i class="fas fa-chalkboard me-2"></i> Step 1: Select Class</h5>
                            <form method="GET" action="" class="row g-3">
                                <input type="hidden" name="academic_year" value="<?php echo $current_year; ?>">
                                <div class="col-md-8">
                                    <select name="class_id" class="form-control" onchange="this.form.submit()">
                                        <option value="">Select a class...</option>
                                        <?php foreach($classes as $class): 
                                            // Check if class has subjects
                                            $has_subjects_query = mysqli_query($conn,
                                                "SELECT COUNT(*) as count FROM class_subjects 
                                                 WHERE class_id = {$class['class_id']} 
                                                 AND academic_year = '{$class['academic_year']}'"
                                            );
                                            $has_subjects = mysqli_fetch_assoc($has_subjects_query)['count'] > 0;
                                        ?>
                                            <option value="<?php echo $class['class_id']; ?>" 
                                                <?php echo ($selected_class_id == $class['class_id']) ? 'selected' : ''; ?>
                                                <?php echo !$has_subjects ? 'disabled' : ''; ?>>
                                                <?php echo htmlspecialchars($class['class_name'] . 
                                                    ' - Grade ' . $class['grade'] . 
                                                    ($class['stream'] != 'None' ? ' ' . $class['stream'] : '')); ?>
                                                [<?php echo $class['academic_year']; ?>]
                                                <?php if (!$has_subjects): ?>
                                                    (No subjects)
                                                <?php endif; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="text-muted">
                                        Classes without subjects are disabled. Use "Assign Subjects to Class" first.
                                    </small>
                                </div>
                                <div class="col-md-4">
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="fas fa-search me-2"></i> Load Subjects
                                    </button>
                                </div>
                            </form>
                        </div>
                        
                        <?php if ($selected_class_id > 0 && $class_info): ?>
                            <?php if (count($subjects) > 0): ?>
                            <!-- Step 2: Assign Teachers -->
                            <div class="mt-4">
                                <h5><i class="fas fa-user-tie me-2"></i> Step 2: Assign Teachers to Subjects</h5>
                                
                                <form method="POST" action="" id="teacherForm">
                                    <input type="hidden" name="class_id" value="<?php echo $selected_class_id; ?>">
                                    
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead class="table-light">
                                                <tr>
                                                    <th width="5%">#</th>
                                                    <th width="25%">Subject</th>
                                                    <th width="15%">Subject Code</th>
                                                    <th width="40%">Assign Teacher</th>
                                                    <th width="15%">Current Teacher</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach($subjects as $index => $subject): 
                                                    $current_teacher = $current_assignments[$subject['subject_id']] ?? null;
                                                    $has_teacher = $current_teacher && $current_teacher['teacher_id'];
                                                ?>
                                                <tr>
                                                    <td><?php echo $index + 1; ?></td>
                                                    <td>
                                                        <strong><?php echo htmlspecialchars($subject['subject_name']); ?></strong>
                                                    </td>
                                                    <td>
                                                        <span class="badge bg-info"><?php echo htmlspecialchars($subject['subject_code']); ?></span>
                                                    </td>
                                                    <td>
                                                        <select name="subject_teachers[<?php echo $subject['subject_id']; ?>]" 
                                                                class="form-control teacher-select">
                                                            <option value="">-- Select Teacher --</option>
                                                            <?php foreach($teachers as $teacher): ?>
                                                                <option value="<?php echo $teacher['teacher_id']; ?>"
                                                                    <?php echo ($has_teacher && $current_teacher['teacher_id'] == $teacher['teacher_id']) ? 'selected' : ''; ?>>
                                                                    <?php echo htmlspecialchars(
                                                                        $teacher['teacher_code'] . ' - ' . 
                                                                        $teacher['first_name'] . ' ' . 
                                                                        $teacher['last_name']
                                                                    ); ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                    <td>
                                                        <?php if ($has_teacher): ?>
                                                            <span class="text-success">
                                                                <i class="fas fa-check-circle"></i>
                                                                <?php echo htmlspecialchars(
                                                                    $current_teacher['first_name'] . ' ' . 
                                                                    $current_teacher['last_name']
                                                                ); ?>
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="text-warning">
                                                                <i class="fas fa-times-circle"></i> Not assigned
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between mt-4">
                                        <div>
                                            <button type="submit" class="btn btn-success btn-lg">
                                                <i class="fas fa-save me-2"></i> Save Teacher Assignments
                                            </button>
                                            <button type="button" class="btn btn-outline-warning btn-lg ms-2" onclick="clearAllTeachers()">
                                                <i class="fas fa-eraser me-2"></i> Clear All
                                            </button>
                                        </div>
                                        <div>
                                            <a href="assign_class_teacher.php?academic_year=<?php echo $current_year; ?>" 
                                               class="btn btn-secondary btn-lg">
                                                <i class="fas fa-times me-2"></i> Select Different Class
                                            </a>
                                        </div>
                                    </div>
                                    
                                    <div class="alert alert-info mt-3">
                                        <i class="fas fa-info-circle me-2"></i>
                                        <strong>Note:</strong> This will only update teacher assignments. Subjects will not be removed.
                                    </div>
                                </form>
                            </div>
                            <?php else: ?>
                            <!-- No Subjects Alert -->
                            <div class="no-subjects-alert">
                                <i class="fas fa-book fa-3x text-danger mb-3"></i>
                                <h4>No Subjects Found for This Class</h4>
                                <p class="mb-3">This class has no subjects assigned yet. You need to assign subjects first before assigning teachers.</p>
                                <div class="d-flex justify-content-center gap-3">
                                    <a href="assign_subject.php?class_id=<?php echo $selected_class_id; ?>&academic_year=<?php echo $class_info['academic_year']; ?>" 
                                       class="btn btn-primary">
                                        <i class="fas fa-plus-circle me-2"></i> Assign Subjects First
                                    </a>
                                    <a href="assign_class_teacher.php?academic_year=<?php echo $current_year; ?>" 
                                       class="btn btn-secondary">
                                        <i class="fas fa-arrow-left me-2"></i> Select Different Class
                                    </a>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- View Current Assignments -->
                            <?php if (count($subjects) > 0): ?>
                            <hr class="my-4">
                            <div class="mt-4">
                                <h5><i class="fas fa-list me-2"></i> Current Teacher Assignments</h5>
                                <?php
                                $current_class_assignments = mysqli_query($conn,
                                    "SELECT cs.subject_id, cs.teacher_id,
                                            s.subject_name, s.subject_code,
                                            t.teacher_code, t.first_name, t.last_name
                                     FROM class_subjects cs
                                     JOIN subjects s ON cs.subject_id = s.subject_id
                                     LEFT JOIN teachers t ON cs.teacher_id = t.teacher_id
                                     WHERE cs.class_id = $selected_class_id 
                                     AND cs.academic_year = '{$class_info['academic_year']}'
                                     ORDER BY s.subject_name"
                                );
                                
                                if (mysqli_num_rows($current_class_assignments) > 0): ?>
                                    <div class="table-responsive">
                                        <table class="table table-striped table-sm">
                                            <thead>
                                                <tr>
                                                    <th>Subject</th>
                                                    <th>Subject Code</th>
                                                    <th>Assigned Teacher</th>
                                                    <th>Teacher Code</th>
                                                    <th>Status</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php while($assignment = mysqli_fetch_assoc($current_class_assignments)): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($assignment['subject_name']); ?></td>
                                                    <td><?php echo htmlspecialchars($assignment['subject_code']); ?></td>
                                                    <td>
                                                        <?php if ($assignment['teacher_id']): ?>
                                                            <?php echo htmlspecialchars($assignment['first_name'] . ' ' . $assignment['last_name']); ?>
                                                        <?php else: ?>
                                                            <span class="text-danger">Not assigned</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($assignment['teacher_id']): ?>
                                                            <?php echo htmlspecialchars($assignment['teacher_code']); ?>
                                                        <?php else: ?>
                                                            --
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($assignment['teacher_id']): ?>
                                                            <span class="badge bg-success">Assigned</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-warning">Pending</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <?php endwhile; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="alert alert-info mt-2">
                                        <i class="fas fa-info-circle me-2"></i>
                                        Total: <?php echo mysqli_num_rows($current_class_assignments); ?> subject(s) | 
                                        <?php 
                                        $assigned_count = mysqli_query($conn,
                                            "SELECT COUNT(*) as count FROM class_subjects 
                                             WHERE class_id = $selected_class_id 
                                             AND academic_year = '{$class_info['academic_year']}'
                                             AND teacher_id IS NOT NULL"
                                        );
                                        $assigned = mysqli_fetch_assoc($assigned_count);
                                        echo $assigned['count']; ?> with teachers
                                    </div>
                                <?php else: ?>
                                    <p class="text-muted">No teachers assigned yet for this class.</p>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            
                        <?php elseif ($selected_class_id > 0): ?>
                            <div class="alert alert-warning mt-3">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                Class not found or doesn't belong to the selected academic year.
                            </div>
                        <?php elseif (count($classes) == 0): ?>
                            <div class="alert alert-warning mt-3">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                No classes found for academic year <?php echo $current_year; ?>.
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
        // Auto-submit form when class is selected
        document.querySelector('select[name="class_id"]').addEventListener('change', function() {
            if(this.value) {
                this.form.submit();
            }
        });
        
        // Clear all teacher selections
        function clearAllTeachers() {
            if (confirm('Are you sure you want to clear all teacher assignments? This will set all subjects to "Not assigned".')) {
                document.querySelectorAll('.teacher-select').forEach(select => {
                    select.value = '';
                });
            }
        }
        
        // Form validation
        document.getElementById('teacherForm')?.addEventListener('submit', function(e) {
            let emptyCount = 0;
            let emptySubjects = [];
            
            document.querySelectorAll('.teacher-select').forEach((select, index) => {
                if (!select.value) {
                    emptyCount++;
                    const subjectName = select.closest('tr').querySelector('strong').textContent;
                    emptySubjects.push(subjectName);
                }
            });
            
            if (emptyCount > 0) {
                e.preventDefault();
                let message = 'Warning: ' + emptyCount + ' subject(s) do not have teachers assigned:\n\n';
                emptySubjects.forEach((subject, i) => {
                    message += (i + 1) + '. ' + subject + '\n';
                });
                message += '\nDo you want to continue anyway?';
                
                if (!confirm(message)) {
                    return;
                }
            }
        });
    </script>
</body>
</html>
<?php mysqli_close($conn); ?>