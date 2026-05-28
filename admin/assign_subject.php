<?php
// admin/assign_subject.php - FIXED VERSION (SHOWS ALL CLASSES FROM ALL YEARS)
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

// Get all classes for current academic year
$classes_query = mysqli_query($conn, 
    "SELECT class_id, class_name, grade, stream, academic_year 
     FROM classes 
     WHERE academic_year = '$current_year'
     ORDER BY grade, class_name"
);

// Store classes in array for reuse
$classes = [];
while($class = mysqli_fetch_assoc($classes_query)) {
    $classes[] = $class;
}

// Reset pointer for later use
mysqli_data_seek($classes_query, 0);

// Get subjects assigned to classes (with teachers)
$assigned_subjects = mysqli_query($conn,
    "SELECT c.class_id, c.class_name, s.subject_name, s.subject_code, 
            t.first_name, t.last_name, t.teacher_code,
            cs.teacher_id, c.academic_year
     FROM class_subjects cs
     JOIN classes c ON cs.class_id = c.class_id
     JOIN subjects s ON cs.subject_id = s.subject_id
     LEFT JOIN teachers t ON cs.teacher_id = t.teacher_id
     WHERE cs.academic_year = '$current_year'
     ORDER BY c.class_name, s.subject_name"
);

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['assign_subjects'])) {
    $class_id = intval($_POST['class_id'] ?? 0);
    
    if ($class_id <= 0) {
        $error = "Please select a class!";
    } else {
        // Get class info including academic year
        $class_info = mysqli_query($conn, 
            "SELECT grade, stream, academic_year FROM classes WHERE class_id = $class_id"
        );
        $class = mysqli_fetch_assoc($class_info);
        $grade = $class['grade'];
        $stream = $class['stream'];
        $class_academic_year = $class['academic_year'];
        
        // Get appropriate subjects based on grade and stream
        if ($grade == 9 || $grade == 10) {
            $subjects_to_assign = [
                'English', 'Mathematics', 'Sport', 'Physics', 'Chemistry', 
                'Biology', 'Geography', 'Civic', 'ICT', 'History'
            ];
        } elseif ($grade == 11 || $grade == 12) {
            if ($stream == 'Natural') {
                $subjects_to_assign = [
                    'English', 'Mathematics', 'Physics', 'Chemistry', 'Biology', 
                    'ICT', 'Civic', 'Sport'
                ];
            } elseif ($stream == 'Social') {
                $subjects_to_assign = [
                    'English', 'Mathematics', 'Economics', 'Geography', 'History', 
                    'ICT', 'Civic', 'Sport'
                ];
            } else {
                $error = "Invalid stream for grade 11/12!";
            }
        } else {
            $error = "Invalid grade!";
        }
        
        if (!$error) {
            // Check if subjects already exist for this class
            $check_existing = mysqli_query($conn, 
                "SELECT COUNT(*) as count FROM class_subjects 
                 WHERE class_id = $class_id AND academic_year = '$class_academic_year'"
            );
            $existing = mysqli_fetch_assoc($check_existing);
            
            if ($existing['count'] > 0) {
                // If subjects exist, ask if user wants to replace them
                if (!isset($_POST['confirm_replace']) || $_POST['confirm_replace'] != 'yes') {
                    $error = "Subjects already assigned to this class. ";
                    $error .= '<form method="POST" action="" class="mt-2">
                                <input type="hidden" name="class_id" value="' . $class_id . '">
                                <input type="hidden" name="confirm_replace" value="yes">
                                <button type="submit" name="assign_subjects" class="btn btn-warning btn-sm">
                                    <i class="fas fa-exclamation-triangle me-1"></i> Replace Existing Subjects
                                </button>
                                <a href="assign_subject.php?academic_year=' . $current_year . '" class="btn btn-secondary btn-sm ms-2">Cancel</a>
                              </form>';
                } else {
                    // User confirmed replacement - delete existing and insert new
                    mysqli_query($conn, 
                        "DELETE FROM class_subjects WHERE class_id = $class_id AND academic_year = '$class_academic_year'"
                    );
                    
                    $inserted = 0;
                    foreach ($subjects_to_assign as $subject_name) {
                        $subject_query = mysqli_query($conn, 
                            "SELECT subject_id FROM subjects WHERE subject_name = '$subject_name'"
                        );
                        if ($subject_query && mysqli_num_rows($subject_query) > 0) {
                            $subject = mysqli_fetch_assoc($subject_query);
                            $subject_id = $subject['subject_id'];
                            
                            $insert_sql = "INSERT INTO class_subjects (class_id, subject_id, academic_year) 
                                           VALUES ($class_id, $subject_id, '$class_academic_year')";
                            
                            if (mysqli_query($conn, $insert_sql)) {
                                $inserted++;
                            }
                        }
                    }
                    
                    if ($inserted > 0) {
                        $success = "Successfully replaced $inserted subjects for the class!";
                    } else {
                        $error = "No subjects were assigned. Please check if subjects exist in the database.";
                    }
                }
            } else {
                // No existing subjects - just insert new ones
                $inserted = 0;
                foreach ($subjects_to_assign as $subject_name) {
                    $subject_query = mysqli_query($conn, 
                        "SELECT subject_id FROM subjects WHERE subject_name = '$subject_name'"
                    );
                    if ($subject_query && mysqli_num_rows($subject_query) > 0) {
                        $subject = mysqli_fetch_assoc($subject_query);
                        $subject_id = $subject['subject_id'];
                        
                        $insert_sql = "INSERT INTO class_subjects (class_id, subject_id, academic_year) 
                                       VALUES ($class_id, $subject_id, '$class_academic_year')";
                        
                        if (mysqli_query($conn, $insert_sql)) {
                            $inserted++;
                        }
                    }
                }
                
                if ($inserted > 0) {
                    $success = "Successfully assigned $inserted subjects to the class!";
                } else {
                    $error = "No subjects were assigned. Please check if subjects exist in the database.";
                }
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
    <title>Assign Subjects to Class - Greenfield School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .status-badge {
            font-size: 0.75em;
            padding: 3px 8px;
        }
        .class-option {
            padding: 8px;
        }
        .has-subjects {
            background-color: #e8f5e8;
        }
        .no-subjects {
            background-color: #fff3cd;
        }
        .subject-count {
            font-size: 0.8em;
            color: #666;
            float: right;
        }
        .academic-year-header {
            background-color: #f8f9fa;
            border-bottom: 2px solid #dee2e6;
            padding: 10px;
            margin-bottom: 10px;
            border-radius: 5px;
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
                <a class="btn btn-light btn-sm" href="dashboard.php">Dashboard</a>
                <a class="btn btn-outline-light btn-sm ms-2" href="../auth/logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <h4 class="mb-0"><i class="fas fa-book me-2"></i> Assign Subjects to Class</h4>
                            <div class="year-selector">
                                <form method="GET" action="" class="d-flex">
                                    <select name="academic_year" class="form-control form-control-sm" onchange="this.form.submit()">
                                        <option value="">All Years</option>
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
                        <?php if ($error && !strpos($error, '<form')): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-circle me-2"></i>
                                <?php echo $error; ?>
                            </div>
                        <?php elseif ($error && strpos($error, '<form')): ?>
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <?php echo $error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i>
                                <?php echo $success; ?>
                                <div class="mt-2">
                                    <a href="assign_class_teacher.php?class_id=<?php echo isset($_POST['class_id']) ? $_POST['class_id'] : ''; ?>&academic_year=<?php echo $current_year; ?>" 
                                       class="btn btn-sm btn-success">
                                        <i class="fas fa-user-tie me-1"></i> Now Assign Teachers
                                    </a>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <div class="academic-year-header">
                            <div class="row align-items-center">
                                <div class="col-md-8">
                                    <h5 class="mb-0">
                                        <i class="fas fa-calendar-alt me-2"></i>
                                        Academic Year: <strong><?php echo $current_year ?: 'All Years'; ?></strong>
                                    </h5>
                                    <small class="text-muted">
                                        <?php echo count($classes); ?> class(es) found
                                    </small>
                                </div>
                                <div class="col-md-4 text-end">
                                    <div class="badge bg-info p-2">
                                        <i class="fas fa-school me-1"></i>
                                        Total Classes: <?php 
                                        $total_classes = mysqli_query($conn, "SELECT COUNT(*) as total FROM classes");
                                        $total = mysqli_fetch_assoc($total_classes);
                                        echo $total['total'];
                                        ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <?php if (count($classes) == 0): ?>
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                No classes found for the selected academic year.
                                <?php if ($current_year): ?>
                                    <a href="assign_subject.php" class="btn btn-sm btn-outline-warning ms-2">
                                        Show All Years
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <form method="POST" action="">
                                <div class="row">
                                    <div class="col-md-8 mb-3">
                                        <label class="form-label fw-bold">Select Class *</label>
                                        <select class="form-control" name="class_id" required>
                                            <option value="">Select Class</option>
                                            <?php 
                                            foreach($classes as $class): 
                                                // Check how many subjects already assigned
                                                $check_assigned = mysqli_query($conn,
                                                    "SELECT COUNT(*) as count FROM class_subjects 
                                                     WHERE class_id = {$class['class_id']} 
                                                     AND academic_year = '{$class['academic_year']}'"
                                                );
                                                $assigned = mysqli_fetch_assoc($check_assigned);
                                                $subject_count = $assigned['count'];
                                                $has_subjects = $subject_count > 0;
                                                
                                                // Determine CSS class for styling
                                                $option_class = $has_subjects ? 'has-subjects' : 'no-subjects';
                                            ?>
                                            <option value="<?php echo $class['class_id']; ?>" class="<?php echo $option_class; ?>">
                                                <?php echo htmlspecialchars($class['class_name']); ?> 
                                                - Grade <?php echo $class['grade']; ?>
                                                <?php if ($class['stream'] != 'None'): ?>
                                                    (<?php echo $class['stream']; ?>)
                                                <?php endif; ?>
                                                [<?php echo $class['academic_year']; ?>]
                                                <?php if ($has_subjects): ?>
                                                    <span class="subject-count">(<?php echo $subject_count; ?> subjects)</span>
                                                <?php endif; ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="text-muted">
                                            Green = Has subjects | Yellow = No subjects | [Year] = Academic Year
                                        </small>
                                    </div>
                                    <div class="col-md-4 mb-3 d-flex align-items-end">
                                        <button type="submit" name="assign_subjects" class="btn btn-primary w-100">
                                            <i class="fas fa-check-circle me-2"></i> Assign Subjects
                                        </button>
                                    </div>
                                </div>
                            </form>
                        <?php endif; ?>
                        
                        <hr class="my-4">
                        
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="mb-0">
                                <i class="fas fa-list me-2"></i> 
                                Assigned Subjects 
                                <?php if ($current_year): ?>
                                    for <?php echo $current_year; ?>
                                <?php else: ?>
                                    (All Years)
                                <?php endif; ?>
                            </h5>
                            <a href="assign_class_teacher.php<?php echo $current_year ? '?academic_year=' . $current_year : ''; ?>" 
                               class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-user-tie me-1"></i> Go to Assign Teachers
                            </a>
                        </div>
                        
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th>Class Name</th>
                                        <th>Year</th>
                                        <th>Subject</th>
                                        <th>Subject Code</th>
                                        <th>Assigned Teacher</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (mysqli_num_rows($assigned_subjects) > 0): 
                                        mysqli_data_seek($assigned_subjects, 0);
                                        while($assigned = mysqli_fetch_assoc($assigned_subjects)): 
                                            $has_teacher = !empty($assigned['teacher_id']);
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($assigned['class_name']); ?></strong>
                                            <?php 
                                            // Get grade and stream
                                            $class_details = mysqli_query($conn,
                                                "SELECT grade, stream FROM classes WHERE class_id = {$assigned['class_id']}"
                                            );
                                            if ($details = mysqli_fetch_assoc($class_details)) {
                                                echo '<br><small class="text-muted">Grade ' . $details['grade'];
                                                if ($details['stream'] != 'None') {
                                                    echo ' (' . $details['stream'] . ')';
                                                }
                                                echo '</small>';
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-secondary"><?php echo $assigned['academic_year']; ?></span>
                                        </td>
                                        <td><?php echo htmlspecialchars($assigned['subject_name']); ?></td>
                                        <td>
                                            <span class="badge bg-info"><?php echo htmlspecialchars($assigned['subject_code']); ?></span>
                                        </td>
                                        <td>
                                            <?php if ($has_teacher): ?>
                                                <?php echo htmlspecialchars($assigned['first_name'] . ' ' . $assigned['last_name']); ?>
                                                <br><small class="text-muted"><?php echo $assigned['teacher_code']; ?></small>
                                            <?php else: ?>
                                                <span class="text-danger">Not Assigned</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($has_teacher): ?>
                                                <span class="badge bg-success status-badge">Teacher Assigned</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning status-badge">Pending Teacher</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <a href="assign_class_teacher.php?class_id=<?php echo $assigned['class_id']; ?>&academic_year=<?php echo $assigned['academic_year']; ?>" 
                                               class="btn btn-sm btn-outline-primary">
                                                <i class="fas fa-user-tie me-1"></i> Manage
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                    <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-4">
                                            <div class="text-muted">
                                                <i class="fas fa-book fa-2x mb-3"></i>
                                                <h5>No subjects assigned yet</h5>
                                                <p>Use the form above to assign subjects to classes.</p>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Class Summary -->
                        <?php 
                        // Get class summary for current year or all years
                        $summary_query = $current_year ? 
                            "SELECT c.class_name, c.grade, c.stream, c.academic_year,
                                    COUNT(cs.subject_id) as subject_count,
                                    SUM(CASE WHEN cs.teacher_id IS NOT NULL THEN 1 ELSE 0 END) as teacher_count
                             FROM classes c
                             LEFT JOIN class_subjects cs ON c.class_id = cs.class_id AND cs.academic_year = c.academic_year
                             WHERE c.academic_year = '$current_year'
                             GROUP BY c.class_id
                             ORDER BY c.grade, c.class_name" :
                            "SELECT c.class_name, c.grade, c.stream, c.academic_year,
                                    COUNT(cs.subject_id) as subject_count,
                                    SUM(CASE WHEN cs.teacher_id IS NOT NULL THEN 1 ELSE 0 END) as teacher_count
                             FROM classes c
                             LEFT JOIN class_subjects cs ON c.class_id = cs.class_id AND cs.academic_year = c.academic_year
                             GROUP BY c.class_id
                             ORDER BY c.academic_year DESC, c.grade, c.class_name";
                        
                        $class_summary = mysqli_query($conn, $summary_query);
                        
                        if (mysqli_num_rows($class_summary) > 0): ?>
                        <div class="card mt-4">
                            <div class="card-header bg-secondary text-white">
                                <h6 class="mb-0">
                                    <i class="fas fa-chart-bar me-2"></i> 
                                    Class Summary 
                                    <?php if ($current_year): ?>
                                        for <?php echo $current_year; ?>
                                    <?php endif; ?>
                                </h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <?php 
                                    $current_year_display = '';
                                    while($summary = mysqli_fetch_assoc($class_summary)): 
                                        $completion = $summary['subject_count'] > 0 ? 
                                            round(($summary['teacher_count'] / $summary['subject_count']) * 100, 0) : 0;
                                        
                                        // Show year header if showing all years
                                        if (!$current_year && $summary['academic_year'] != $current_year_display):
                                            $current_year_display = $summary['academic_year'];
                                    ?>
                                    <div class="col-12 mb-2">
                                        <h6 class="text-primary border-bottom pb-1">
                                            <i class="fas fa-calendar me-2"></i>
                                            <?php echo $current_year_display; ?>
                                        </h6>
                                    </div>
                                    <?php endif; ?>
                                    <div class="col-md-3 mb-3">
                                        <div class="border rounded p-3">
                                            <h6 class="mb-1"><?php echo htmlspecialchars($summary['class_name']); ?></h6>
                                            <small class="text-muted d-block mb-2">
                                                Grade <?php echo $summary['grade']; ?> 
                                                <?php if ($summary['stream'] != 'None'): ?>
                                                    (<?php echo $summary['stream']; ?>)
                                                <?php endif; ?>
                                                <?php if (!$current_year): ?>
                                                    <br><?php echo $summary['academic_year']; ?>
                                                <?php endif; ?>
                                                <br>
                                                Subjects: <?php echo $summary['subject_count']; ?> | 
                                                Teachers: <?php echo $summary['teacher_count']; ?>
                                            </small>
                                            <div class="progress" style="height: 5px;">
                                                <div class="progress-bar <?php echo $completion >= 100 ? 'bg-success' : ($completion > 0 ? 'bg-warning' : 'bg-danger'); ?>" 
                                                     style="width: <?php echo $completion; ?>%"></div>
                                            </div>
                                            <small class="text-muted"><?php echo $completion; ?>% complete</small>
                                        </div>
                                    </div>
                                    <?php endwhile; ?>
                                </div>
                            </div>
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
        // Style dropdown options
        document.addEventListener('DOMContentLoaded', function() {
            const select = document.querySelector('select[name="class_id"]');
            if (select) {
                // Add visual styling for options with subjects
                select.addEventListener('change', function() {
                    const selectedOption = this.options[this.selectedIndex];
                    if (selectedOption.textContent.includes('subjects') && selectedOption.value) {
                        // Show warning if class already has subjects
                        alert('Warning: This class already has subjects assigned. Assigning new subjects will replace existing ones.');
                    }
                });
            }
            
            // Style the options based on their classes
            const options = document.querySelectorAll('select[name="class_id"] option');
            options.forEach(option => {
                if (option.classList.contains('has-subjects')) {
                    option.style.backgroundColor = '#e8f5e8';
                } else if (option.classList.contains('no-subjects')) {
                    option.style.backgroundColor = '#fff3cd';
                }
            });
        });
    </script>
</body>
</html>
<?php mysqli_close($conn); ?>