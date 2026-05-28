<?php
// admin/add_class.php - FIXED VERSION WITH DYNAMIC ACADEMIC YEARS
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

$error = '';
$success = '';

// Get teachers for dropdown
$teachers_result = mysqli_query($conn, "SELECT teacher_id, teacher_code, first_name, last_name FROM teachers WHERE is_active = 1");
if (!$teachers_result) {
    $error = "Error fetching teachers: " . mysqli_error($conn);
}

// Get existing academic years from database - FIXED VERSION
// Method 1: Get from classes table
$academic_years_result = mysqli_query($conn, "SELECT DISTINCT academic_year FROM classes WHERE academic_year IS NOT NULL");

$existing_years = [];
if ($academic_years_result && mysqli_num_rows($academic_years_result) > 0) {
    while($row = mysqli_fetch_assoc($academic_years_result)) {
        $existing_years[] = $row['academic_year'];
    }
}

// Method 2: Get from student_marks table separately and merge
$academic_years_result2 = mysqli_query($conn, "SELECT DISTINCT academic_year FROM student_marks WHERE academic_year IS NOT NULL");
if ($academic_years_result2 && mysqli_num_rows($academic_years_result2) > 0) {
    while($row = mysqli_fetch_assoc($academic_years_result2)) {
        $year = $row['academic_year'];
        if (!in_array($year, $existing_years)) {
            $existing_years[] = $year;
        }
    }
}

// Method 3: Get from class_students table separately and merge
$academic_years_result3 = mysqli_query($conn, "SELECT DISTINCT academic_year FROM class_students WHERE academic_year IS NOT NULL");
if ($academic_years_result3 && mysqli_num_rows($academic_years_result3) > 0) {
    while($row = mysqli_fetch_assoc($academic_years_result3)) {
        $year = $row['academic_year'];
        if (!in_array($year, $existing_years)) {
            $existing_years[] = $year;
        }
    }
}

// Method 4: Get from class_teachers table separately and merge
$academic_years_result4 = mysqli_query($conn, "SELECT DISTINCT academic_year FROM class_teachers WHERE academic_year IS NOT NULL");
if ($academic_years_result4 && mysqli_num_rows($academic_years_result4) > 0) {
    while($row = mysqli_fetch_assoc($academic_years_result4)) {
        $year = $row['academic_year'];
        if (!in_array($year, $existing_years)) {
            $existing_years[] = $year;
        }
    }
}

// Generate academic years (current year and next 5 years)
function generateAcademicYears() {
    $current_year = date('Y');
    $next_year = $current_year + 1;
    $years = [];
    
    // Add current academic year
    $years[] = ($current_year - 1) . '-' . $current_year; // Previous year if we're in second half
    $years[] = $current_year . '-' . $next_year; // Current academic year
    
    // Add next 5 years
    for ($i = 1; $i <= 5; $i++) {
        $years[] = ($current_year + $i) . '-' . ($next_year + $i);
    }
    
    // Add existing years from database
    global $existing_years;
    if (!empty($existing_years)) {
        foreach ($existing_years as $year) {
            if (!in_array($year, $years)) {
                $years[] = $year;
            }
        }
    }
    
    // Sort years in descending order
    usort($years, function($a, $b) {
        $a_start = intval(explode('-', $a)[0]);
        $b_start = intval(explode('-', $b)[0]);
        return $b_start - $a_start;
    });
    
    return $years;
}

$academic_years = generateAcademicYears();
$current_academic_year = date('Y') . '-' . (date('Y') + 1);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Get and sanitize form data
    $class_name = mysqli_real_escape_string($conn, trim($_POST['class_name'] ?? ''));
    $grade = isset($_POST['grade']) ? intval($_POST['grade']) : 0;
    $stream = mysqli_real_escape_string($conn, trim($_POST['stream'] ?? 'None'));
    $academic_year = mysqli_real_escape_string($conn, trim($_POST['academic_year'] ?? ''));
    $class_teacher_id = !empty($_POST['class_teacher_id']) ? intval($_POST['class_teacher_id']) : null;
    $capacity = isset($_POST['capacity']) ? intval($_POST['capacity']) : 40;
    
    // Validation
    if (empty($class_name)) {
        $error = "Class name is required!";
    } elseif ($grade < 9 || $grade > 12) {
        $error = "Grade must be between 9 and 12!";
    } elseif (empty($academic_year)) {
        $error = "Academic year is required!";
    } elseif (!preg_match('/^\d{4}-\d{4}$/', $academic_year)) {
        $error = "Academic year must be in format YYYY-YYYY!";
    } elseif (($grade == 11 || $grade == 12) && ($stream != 'Natural' && $stream != 'Social')) {
        $error = "Stream must be 'Natural' or 'Social' for grades 11 and 12!";
    } else {
        // Check if class already exists
        $check_sql = "SELECT class_id FROM classes WHERE class_name = '$class_name' AND academic_year = '$academic_year'";
        $check_result = mysqli_query($conn, $check_sql);
        
        if (!$check_result) {
            $error = "Database error: " . mysqli_error($conn);
        } elseif (mysqli_num_rows($check_result) > 0) {
            $error = "Class '$class_name' already exists for academic year '$academic_year'!";
        } else {
            // Prepare SQL for insertion
            if ($class_teacher_id) {
                $sql = "INSERT INTO classes (class_name, grade, stream, academic_year, class_teacher_id, capacity) 
                        VALUES ('$class_name', $grade, '$stream', '$academic_year', $class_teacher_id, $capacity)";
            } else {
                $sql = "INSERT INTO classes (class_name, grade, stream, academic_year, capacity) 
                        VALUES ('$class_name', $grade, '$stream', '$academic_year', $capacity)";
            }
            
            // Execute query
            if (mysqli_query($conn, $sql)) {
                $class_id = mysqli_insert_id($conn);
                
                // Also add to class_teachers table if class teacher is assigned
                if ($class_teacher_id) {
                    $insert_sql = "INSERT INTO class_teachers (class_id, teacher_id, academic_year) 
                                   VALUES ($class_id, $class_teacher_id, '$academic_year')";
                    mysqli_query($conn, $insert_sql);
                }
                
                $success = "Class added successfully! Class ID: $class_id";
                
                // Clear form if needed
                if (!isset($_GET['keep_form'])) {
                    unset($_POST);
                }
            } else {
                $error = "Error adding class: " . mysqli_error($conn);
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
    <title>Add Class - Greenfield School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .card {
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .required:after {
            content: " *";
            color: red;
        }
        .academic-year-option {
            padding: 8px 12px;
        }
        .current-year {
            background-color: #e7f5ff;
            font-weight: bold;
        }
        .existing-year {
            background-color: #f8f9fa;
        }
        .future-year {
            background-color: #fff;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-school me-2"></i> Greenfield School
            </a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text text-white me-3">
                    <i class="fas fa-user-circle"></i> <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Admin'); ?>
                </span>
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
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0"><i class="fas fa-plus-circle"></i> Add New Class</h4>
                    </div>
                    <div class="card-body">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <strong>Error!</strong> <?php echo $error; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <strong>Success!</strong> <?php echo $success; ?>
                                <div class="mt-2">
                                    <a href="add_class.php?keep_form=1" class="btn btn-sm btn-success">
                                        <i class="fas fa-plus me-1"></i> Add Another Class
                                    </a>
                                    <a href="classes.php" class="btn btn-sm btn-info">
                                        <i class="fas fa-list me-1"></i> View All Classes
                                    </a>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="" id="addClassForm">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="class_name" class="form-label required">Class Name</label>
                                    <input type="text" class="form-control" id="class_name" name="class_name" 
                                           placeholder="e.g., Grade 9A, Grade 11 Natural B" required
                                           value="<?php echo isset($_POST['class_name']) ? htmlspecialchars($_POST['class_name']) : ''; ?>">
                                    <div class="form-text">Format: Grade [Number][Stream][Section]</div>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="grade" class="form-label required">Grade</label>
                                    <select class="form-control" id="grade" name="grade" required>
                                        <option value="">Select Grade</option>
                                        <option value="9" <?php echo (isset($_POST['grade']) && $_POST['grade'] == 9) ? 'selected' : ''; ?>>Grade 9</option>
                                        <option value="10" <?php echo (isset($_POST['grade']) && $_POST['grade'] == 10) ? 'selected' : ''; ?>>Grade 10</option>
                                        <option value="11" <?php echo (isset($_POST['grade']) && $_POST['grade'] == 11) ? 'selected' : ''; ?>>Grade 11</option>
                                        <option value="12" <?php echo (isset($_POST['grade']) && $_POST['grade'] == 12) ? 'selected' : ''; ?>>Grade 12</option>
                                    </select>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="stream" class="form-label">Stream</label>
                                    <select class="form-control" id="stream" name="stream">
                                        <option value="None" <?php echo (isset($_POST['stream']) && $_POST['stream'] == 'None') ? 'selected' : ''; ?>>None</option>
                                        <option value="Natural" <?php echo (isset($_POST['stream']) && $_POST['stream'] == 'Natural') ? 'selected' : ''; ?>>Natural</option>
                                        <option value="Social" <?php echo (isset($_POST['stream']) && $_POST['stream'] == 'Social') ? 'selected' : ''; ?>>Social</option>
                                    </select>
                                    <div class="form-text" id="streamHelp">Required for grades 11-12 only</div>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="academic_year" class="form-label required">Academic Year</label>
                                    <select class="form-control" id="academic_year" name="academic_year" required>
                                        <option value="">Select Academic Year</option>
                                        <?php foreach ($academic_years as $year): 
                                            $is_current = ($year == $current_academic_year);
                                            $is_existing = in_array($year, $existing_years);
                                            $option_class = '';
                                            if ($is_current) {
                                                $option_class = 'current-year';
                                            } elseif ($is_existing) {
                                                $option_class = 'existing-year';
                                            }
                                            
                                            $selected = (isset($_POST['academic_year']) && $_POST['academic_year'] == $year) || 
                                                       (!isset($_POST['academic_year']) && $is_current);
                                        ?>
                                        <option value="<?php echo $year; ?>" 
                                                <?php echo $selected ? 'selected' : ''; ?>
                                                class="<?php echo $option_class; ?> academic-year-option">
                                            <?php echo $year; ?>
                                            <?php if ($is_current): ?> (Current)<?php endif; ?>
                                            <?php if ($is_existing && !$is_current): ?> (Existing)<?php endif; ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text">
                                        <span class="text-primary">● Blue</span> = Current year | 
                                        <span class="text-secondary">● Gray</span> = Existing in database |
                                        <span class="text-dark">● Black</span> = Future years
                                    </div>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="class_teacher_id" class="form-label">Class Teacher (Optional)</label>
                                    <select class="form-control" id="class_teacher_id" name="class_teacher_id">
                                        <option value="">Select Teacher</option>
                                        <?php 
                                        if ($teachers_result && mysqli_num_rows($teachers_result) > 0) {
                                            mysqli_data_seek($teachers_result, 0);
                                            while($teacher = mysqli_fetch_assoc($teachers_result)): 
                                                $selected = (isset($_POST['class_teacher_id']) && $_POST['class_teacher_id'] == $teacher['teacher_id']) ? 'selected' : '';
                                        ?>
                                        <option value="<?php echo $teacher['teacher_id']; ?>" <?php echo $selected; ?>>
                                            <?php echo htmlspecialchars($teacher['teacher_code'] . ' - ' . $teacher['first_name'] . ' ' . $teacher['last_name']); ?>
                                        </option>
                                        <?php 
                                            endwhile; 
                                        } else {
                                            echo '<option value="" disabled>No teachers available</option>';
                                        }
                                        ?>
                                    </select>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="capacity" class="form-label">Class Capacity</label>
                                    <input type="number" class="form-control" id="capacity" name="capacity" 
                                           min="10" max="60" value="<?php echo isset($_POST['capacity']) ? $_POST['capacity'] : 40; ?>">
                                    <div class="form-text">Maximum number of students (default: 40)</div>
                                </div>
                            </div>
                            
                            <div class="d-flex justify-content-between mt-4">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save"></i> Add Class
                                </button>
                                <div>
                                    <button type="button" class="btn btn-outline-secondary" onclick="clearForm()">
                                        <i class="fas fa-eraser"></i> Clear Form
                                    </button>
                                    <a href="dashboard.php" class="btn btn-secondary ms-2">
                                        <i class="fas fa-times"></i> Cancel
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Help Section -->
                <div class="card mt-4">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-info-circle"></i> Class Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <h6>Class Naming Guidelines:</h6>
                                <ul>
                                    <li><strong>Grades 9-10 (No Stream):</strong> Grade 9A, Grade 9B, Grade 10A, etc.</li>
                                    <li><strong>Grades 11-12 (With Stream):</strong> Grade 11 Natural A, Grade 12 Social B, etc.</li>
                                </ul>
                            </div>
                            <div class="col-md-6">
                                <h6>Academic Year Information:</h6>
                                <ul>
                                    <li><strong>Current Year:</strong> <?php echo $current_academic_year; ?> (Highlighted in blue)</li>
                                    <li><strong>Existing Years:</strong> Years already in use in the system</li>
                                    <li><strong>Future Years:</strong> Upcoming academic years</li>
                                    <li><strong>Format:</strong> YYYY-YYYY (e.g., 2024-2025)</li>
                                </ul>
                            </div>
                        </div>
                        <div class="alert alert-info mt-3">
                            <i class="fas fa-lightbulb me-2"></i>
                            <strong>Tip:</strong> Academic year runs from September to June. 
                            Example: 2024-2025 means September 2024 to June 2025.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/js/all.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Update stream requirement based on grade selection
        document.getElementById('grade').addEventListener('change', function() {
            var grade = this.value;
            var streamSelect = document.getElementById('stream');
            var streamHelp = document.getElementById('streamHelp');
            
            if (grade == 11 || grade == 12) {
                // Grades 11-12 require stream selection
                streamSelect.required = true;
                streamSelect.innerHTML = `
                    <option value="">Select Stream</option>
                    <option value="Natural">Natural</option>
                    <option value="Social">Social</option>
                `;
                streamHelp.innerHTML = '<span class="text-danger">Required for grades 11-12</span>';
                streamHelp.className = 'form-text text-danger';
            } else {
                // Grades 9-10 don't require stream
                streamSelect.required = false;
                streamSelect.innerHTML = `
                    <option value="None" selected>None</option>
                    <option value="Natural">Natural</option>
                    <option value="Social">Social</option>
                `;
                streamHelp.innerHTML = 'Optional for grades 9-10';
                streamHelp.className = 'form-text';
            }
        });
        
        // Form validation
        document.getElementById('addClassForm').addEventListener('submit', function(e) {
            var grade = document.getElementById('grade').value;
            var stream = document.getElementById('stream').value;
            var academicYear = document.getElementById('academic_year').value;
            
            // Validate academic year format
            if (!/^\d{4}-\d{4}$/.test(academicYear)) {
                e.preventDefault();
                alert('Please select a valid academic year in format YYYY-YYYY.');
                document.getElementById('academic_year').focus();
                return false;
            }
            
            // Validate stream for grades 11-12
            if ((grade == 11 || grade == 12) && !stream) {
                e.preventDefault();
                alert('Please select a stream for grades 11 and 12.');
                document.getElementById('stream').focus();
                return false;
            }
            
            return true;
        });
        
        // Auto-generate class name suggestion
        document.addEventListener('DOMContentLoaded', function() {
            var gradeSelect = document.getElementById('grade');
            var streamSelect = document.getElementById('stream');
            var classNameInput = document.getElementById('class_name');
            
            function updateClassNameSuggestion() {
                var grade = gradeSelect.value;
                var stream = streamSelect.value;
                
                if (grade && grade >= 9 && grade <= 12) {
                    var suggestion = 'Grade ' + grade;
                    
                    if (stream && stream !== 'None' && (grade == 11 || grade == 12)) {
                        suggestion += ' ' + stream + ' A';
                    } else if (grade == 11 || grade == 12) {
                        suggestion += ' [Select Stream] A';
                    } else {
                        suggestion += 'A';
                    }
                    
                    if (!classNameInput.value) {
                        classNameInput.placeholder = 'e.g., ' + suggestion;
                    }
                }
            }
            
            gradeSelect.addEventListener('change', updateClassNameSuggestion);
            streamSelect.addEventListener('change', updateClassNameSuggestion);
            
            // Initial suggestion
            updateClassNameSuggestion();
        });
        
        // Add custom academic year option
        function addCustomAcademicYear() {
            var customYear = prompt('Enter custom academic year (YYYY-YYYY):', '<?php echo date("Y") . "-" . (date("Y") + 1); ?>');
            
            if (customYear && /^\d{4}-\d{4}$/.test(customYear)) {
                var select = document.getElementById('academic_year');
                var option = document.createElement('option');
                option.value = customYear;
                option.textContent = customYear + ' (Custom)';
                option.className = 'future-year academic-year-option';
                option.selected = true;
                
                // Insert before the last option (if any)
                select.insertBefore(option, select.options[1]);
                alert('Custom academic year added: ' + customYear);
            } else if (customYear) {
                alert('Invalid format! Please use YYYY-YYYY format.');
            }
        }
        
        // Clear form function
        function clearForm() {
            if (confirm('Are you sure you want to clear the form?')) {
                document.getElementById('addClassForm').reset();
                document.getElementById('class_name').placeholder = 'e.g., Grade 9A, Grade 11 Natural B';
                document.getElementById('streamHelp').innerHTML = 'Required for grades 11-12 only';
                document.getElementById('streamHelp').className = 'form-text';
            }
        }
        
        // Add button to add custom academic year
        document.addEventListener('DOMContentLoaded', function() {
            var yearSelect = document.getElementById('academic_year');
            var addYearBtn = document.createElement('button');
            addYearBtn.type = 'button';
            addYearBtn.className = 'btn btn-sm btn-outline-primary mt-2';
            addYearBtn.innerHTML = '<i class="fas fa-plus me-1"></i> Add Custom Year';
            addYearBtn.onclick = addCustomAcademicYear;
            
            yearSelect.parentNode.appendChild(addYearBtn);
        });
    </script>
</body>
</html>
<?php 
if (isset($conn)) {
    mysqli_close($conn);
}
?>