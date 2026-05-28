<?php
require_once '../config/db.php';
require_once '../auth/auth_check.php';

// Check if user is admin
if ($_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

$error = '';
$success = '';

// Get all available academic years from classes
$year_sql = "SELECT DISTINCT academic_year FROM classes ORDER BY academic_year DESC";
$year_result = $conn->query($year_sql);
$academic_years = [];
while ($row = $year_result->fetch_assoc()) {
    $academic_years[] = $row['academic_year'];
}

// Set default year (current or most recent)
$current_year = !empty($academic_years) ? $academic_years[0] : '2024-2025';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['enroll_students'])) {
        $class_id = $_POST['class_id'];
        $student_ids = $_POST['student_ids'] ?? [];
        $academic_year = $_POST['academic_year'] ?? $current_year;
        
        if (empty($class_id)) {
            $error = "Please select a class.";
        } elseif (empty($student_ids)) {
            $error = "Please select at least one student.";
        } else {
            try {
                $conn->begin_transaction();
                
                $enrolled_count = 0;
                $already_enrolled = 0;
                
                foreach ($student_ids as $student_id) {
                    // Check if student is already enrolled in THIS class for this academic year
                    $check_sql = "SELECT * FROM class_students 
                                 WHERE student_id = ? AND class_id = ? AND academic_year = ?";
                    $check_stmt = $conn->prepare($check_sql);
                    $check_stmt->bind_param("iis", $student_id, $class_id, $academic_year);
                    $check_stmt->execute();
                    $check_result = $check_stmt->get_result();
                    
                    if ($check_result->num_rows > 0) {
                        $already_enrolled++;
                        continue; // Skip, already enrolled in this class
                    }
                    
                    // Enroll student
                    $enroll_sql = "INSERT INTO class_students 
                                  (class_id, student_id, academic_year, enrollment_date, enrollment_status) 
                                  VALUES (?, ?, ?, CURDATE(), 'Active')";
                    $enroll_stmt = $conn->prepare($enroll_sql);
                    $enroll_stmt->bind_param("iis", $class_id, $student_id, $academic_year);
                    
                    if ($enroll_stmt->execute()) {
                        $enrolled_count++;
                    }
                }
                
                $conn->commit();
                
                if ($enrolled_count > 0) {
                    $success = "Successfully enrolled $enrolled_count student(s) to the class.";
                }
                if ($already_enrolled > 0) {
                    if ($error) $error .= "<br>";
                    $error .= $already_enrolled . " student(s) were already enrolled in this class.";
                }
                
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Error: " . $e->getMessage();
            }
        }
    }
}

// Handle year selection via GET (when changing year)
if (isset($_GET['academic_year']) && !empty($_GET['academic_year'])) {
    $current_year = $_GET['academic_year'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enroll Students - Greenfield School</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .alert {
            padding: 10px;
            margin: 10px 0;
            border-radius: 4px;
        }
        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        .card {
            background: white;
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .form-group {
            margin-bottom: 15px;
        }
        .form-control {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        .form-row {
            display: flex;
            gap: 15px;
            margin-bottom: 15px;
        }
        .form-row .form-group {
            flex: 1;
        }
        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
        .btn-primary {
            background-color: #007bff;
            color: white;
        }
        .btn-secondary {
            background-color: #6c757d;
            color: white;
        }
        .btn-success {
            background-color: #28a745;
            color: white;
        }
        .btn-warning {
            background-color: #ffc107;
            color: #212529;
        }
        .table {
            width: 100%;
            border-collapse: collapse;
        }
        .table th, .table td {
            border: 1px solid #ddd;
            padding: 8px;
            text-align: left;
        }
        .table th {
            background-color: #f8f9fa;
        }
        .students-list {
            max-height: 300px;
            overflow-y: auto;
            border: 1px solid #ddd;
            padding: 10px;
            border-radius: 4px;
            margin-bottom: 15px;
        }
        .student-item {
            padding: 5px 0;
            border-bottom: 1px solid #eee;
        }
        .student-item:last-child {
            border-bottom: none;
        }
        .year-selector {
            display: flex;
            gap: 10px;
            align-items: center;
            margin-bottom: 20px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        .year-selector label {
            font-weight: bold;
        }
        .tab-container {
            margin-bottom: 20px;
        }
        .tab-buttons {
            display: flex;
            gap: 5px;
            border-bottom: 2px solid #dee2e6;
        }
        .tab-btn {
            padding: 10px 20px;
            background: #f8f9fa;
            border: none;
            border-radius: 8px 8px 0 0;
            cursor: pointer;
            font-weight: 500;
        }
        .tab-btn.active {
            background: #007bff;
            color: white;
        }
        .tab-content {
            display: none;
            padding: 20px;
            background: white;
            border: 1px solid #dee2e6;
            border-top: none;
        }
        .tab-content.active {
            display: block;
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    <?php include '../includes/navbar.php'; ?>
    
    <div class="container">
        <h2>Enroll Students to Classes</h2>
        
        <!-- Academic Year Selector -->
        <div class="year-selector">
            <label>Academic Year:</label>
            <select id="yearSelector" class="form-control" style="width: auto;">
                <?php foreach ($academic_years as $year): ?>
                    <option value="<?php echo $year; ?>" <?php echo ($year == $current_year) ? 'selected' : ''; ?>>
                        <?php echo $year; ?>
                    </option>
                <?php endforeach; ?>
                <?php if (empty($academic_years)): ?>
                    <option value="2024-2025" selected>2024-2025</option>
                <?php endif; ?>
            </select>
            <a href="add_class.php" class="btn btn-warning">Manage Classes</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <!-- Tab Container -->
        <div class="tab-container">
            <div class="tab-buttons">
                <button class="tab-btn active" onclick="showTab('enrollTab')">Enroll Students</button>
                <button class="tab-btn" onclick="showTab('viewTab')">View Enrollments</button>
                <button class="tab-btn" onclick="showTab('manageTab')">Manage Enrollments</button>
            </div>
            
            <!-- Tab 1: Enroll Students -->
            <div id="enrollTab" class="tab-content active">
                <div class="card">
                    <h3>1. Select Academic Year and Class</h3>
                    <form method="POST" id="enrollForm">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="academic_year">Academic Year</label>
                                <select name="academic_year" id="academic_year" required class="form-control">
                                    <?php foreach ($academic_years as $year): ?>
                                        <option value="<?php echo $year; ?>" <?php echo ($year == $current_year) ? 'selected' : ''; ?>>
                                            <?php echo $year; ?>
                                        </option>
                                    <?php endforeach; ?>
                                    <?php if (empty($academic_years)): ?>
                                        <option value="2024-2025" selected>2024-2025</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="class_id">Select Class</label>
                                <select name="class_id" id="class_id" required class="form-control">
                                    <option value="">Select Class</option>
                                    <?php
                                    // Get classes for selected academic year
                                    $class_sql = "SELECT c.*, t.first_name, t.last_name 
                                                  FROM classes c 
                                                  LEFT JOIN teachers t ON c.class_teacher_id = t.teacher_id 
                                                  WHERE c.academic_year = ? 
                                                  ORDER BY c.grade, c.class_name";
                                    $class_stmt = $conn->prepare($class_sql);
                                    $class_stmt->bind_param("s", $current_year);
                                    $class_stmt->execute();
                                    $class_result = $class_stmt->get_result();
                                    
                                    if ($class_result->num_rows > 0):
                                        while ($class = $class_result->fetch_assoc()): ?>
                                            <option value="<?php echo $class['class_id']; ?>">
                                                <?php echo $class['class_name']; ?> - Grade <?php echo $class['grade']; ?>
                                                <?php if ($class['stream'] != 'None'): ?>
                                                    (<?php echo $class['stream']; ?>)
                                                <?php endif; ?>
                                                <?php if ($class['first_name']): ?>
                                                    - Teacher: <?php echo $class['first_name'] . ' ' . $class['last_name']; ?>
                                                <?php endif; ?>
                                            </option>
                                        <?php endwhile;
                                    else: ?>
                                        <option value="" disabled>No classes found for <?php echo $current_year; ?></option>
                                    <?php endif; ?>
                                </select>
                            </div>
                        </div>
                        
                        <h3>2. Select Students</h3>
                        <?php
                        // Get available students for selected year
                        $available_students = [];
                        if (!empty($current_year)) {
                            $student_sql = "SELECT s.* 
                                            FROM students s 
                                            WHERE s.is_active = 1 
                                            AND s.student_id NOT IN (
                                                SELECT cs.student_id 
                                                FROM class_students cs 
                                                WHERE cs.academic_year = ?
                                            )
                                            ORDER BY s.first_name, s.last_name";
                            $student_stmt = $conn->prepare($student_sql);
                            $student_stmt->bind_param("s", $current_year);
                            $student_stmt->execute();
                            $student_result = $student_stmt->get_result();
                            
                            while ($row = $student_result->fetch_assoc()) {
                                $available_students[] = $row;
                            }
                        }
                        ?>
                        
                        <p>Available Students (Not enrolled for <?php echo $current_year; ?>)</p>
                        
                        <?php if (empty($available_students)): ?>
                            <div class="alert alert-error">
                                No available students to enroll. All active students are already enrolled for <?php echo $current_year; ?>.
                            </div>
                        <?php else: ?>
                            <div class="form-group">
                                <label>
                                    <input type="checkbox" id="selectAll"> <strong>Select All Students</strong>
                                </label>
                            </div>
                            
                            <div class="students-list">
                                <?php foreach ($available_students as $student): ?>
                                    <div class="student-item">
                                        <label>
                                            <input type="checkbox" 
                                                   name="student_ids[]" 
                                                   value="<?php echo $student['student_id']; ?>" 
                                                   class="student-checkbox">
                                            <strong><?php echo $student['student_code']; ?></strong> - 
                                            <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>
                                            (<?php echo $student['gender']; ?>)
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <p id="selectedCount">Selected: 0 student(s)</p>
                            
                            <div class="form-group">
                                <button type="submit" name="enroll_students" class="btn btn-success">Enroll Selected Students</button>
                            </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
            
            <!-- Tab 2: View Enrollments -->
            <div id="viewTab" class="tab-content">
                <div class="card">
                    <h3>Current Enrollments (All Academic Years)</h3>
                    <?php
                    // Get enrollments for all years
                    $enrollments_sql = "SELECT c.academic_year, c.class_name, c.grade, c.stream, c.capacity,
                                               COUNT(cs.student_id) as enrolled_count,
                                               GROUP_CONCAT(CONCAT(s.student_code, ' - ', s.first_name, ' ', s.last_name) 
                                                           ORDER BY s.first_name SEPARATOR '<br>') as student_names
                                        FROM classes c
                                        LEFT JOIN class_students cs ON c.class_id = cs.class_id AND cs.academic_year = c.academic_year
                                        LEFT JOIN students s ON cs.student_id = s.student_id
                                        GROUP BY c.class_id, c.academic_year
                                        ORDER BY c.academic_year DESC, c.grade, c.class_name";
                    $enrollments_result = $conn->query($enrollments_sql);
                    
                    if ($enrollments_result->num_rows > 0):
                        $current_year_group = null;
                        while ($row = $enrollments_result->fetch_assoc()):
                            if ($current_year_group != $row['academic_year']):
                                if ($current_year_group !== null) echo '</tbody></table><br>';
                                $current_year_group = $row['academic_year'];
                    ?>
                                <h4>Academic Year: <?php echo $row['academic_year']; ?></h4>
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Class</th>
                                            <th>Grade</th>
                                            <th>Stream</th>
                                            <th>Enrolled</th>
                                            <th>Capacity</th>
                                            <th>Students</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                            <?php endif; ?>
                            <tr>
                                <td><?php echo $row['class_name']; ?></td>
                                <td>Grade <?php echo $row['grade']; ?></td>
                                <td><?php echo $row['stream']; ?></td>
                                <td><?php echo $row['enrolled_count']; ?></td>
                                <td><?php echo $row['capacity']; ?></td>
                                <td>
                                    <?php if (!empty($row['student_names'])): ?>
                                        <?php echo $row['student_names']; ?>
                                    <?php else: ?>
                                        <em>No students enrolled</em>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody></table>
                    <?php else: ?>
                        <p>No enrollments found in the system.</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Tab 3: Manage Enrollments -->
            <div id="manageTab" class="tab-content">
                <div class="card">
                    <h3>Manage Student Enrollments</h3>
                    <form method="GET" action="">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="manage_year">Select Academic Year</label>
                                <select name="academic_year" id="manage_year" class="form-control" onchange="this.form.submit()">
                                    <option value="">All Years</option>
                                    <?php foreach ($academic_years as $year): ?>
                                        <option value="<?php echo $year; ?>" <?php echo (isset($_GET['academic_year']) && $_GET['academic_year'] == $year) ? 'selected' : ''; ?>>
                                            <?php echo $year; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </form>
                    
                    <?php
                    // Get enrollments for management
                    $manage_year = isset($_GET['academic_year']) ? $_GET['academic_year'] : '';
                    $manage_sql = "SELECT cs.*, s.student_code, s.first_name, s.last_name, 
                                          c.class_name, c.grade, c.academic_year
                                   FROM class_students cs
                                   JOIN students s ON cs.student_id = s.student_id
                                   JOIN classes c ON cs.class_id = c.class_id
                                   WHERE cs.enrollment_status = 'Active'";
                    
                    if (!empty($manage_year)) {
                        $manage_sql .= " AND cs.academic_year = ?";
                    }
                    
                    $manage_sql .= " ORDER BY cs.academic_year DESC, c.grade, c.class_name, s.first_name";
                    
                    $manage_stmt = $conn->prepare($manage_sql);
                    if (!empty($manage_year)) {
                        $manage_stmt->bind_param("s", $manage_year);
                    }
                    $manage_stmt->execute();
                    $manage_result = $manage_stmt->get_result();
                    
                    if ($manage_result->num_rows > 0): ?>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Academic Year</th>
                                    <th>Class</th>
                                    <th>Student</th>
                                    <th>Enrollment Date</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($enrollment = $manage_result->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo $enrollment['academic_year']; ?></td>
                                        <td><?php echo $enrollment['class_name']; ?> (Grade <?php echo $enrollment['grade']; ?>)</td>
                                        <td><?php echo $enrollment['student_code']; ?> - <?php echo $enrollment['first_name'] . ' ' . $enrollment['last_name']; ?></td>
                                        <td><?php echo $enrollment['enrollment_date']; ?></td>
                                        <td><?php echo $enrollment['enrollment_status']; ?></td>
                                        <td>
                                            <button class="btn btn-warning btn-sm" onclick="changeStatus(<?php echo $enrollment['id']; ?>)">Change Status</button>
                                            <button class="btn btn-danger btn-sm" onclick="removeEnrollment(<?php echo $enrollment['id']; ?>)">Remove</button>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p>No enrollments found.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <script>
    // Tab functionality
    function showTab(tabId) {
        // Hide all tabs
        document.querySelectorAll('.tab-content').forEach(tab => {
            tab.classList.remove('active');
        });
        document.querySelectorAll('.tab-btn').forEach(btn => {
            btn.classList.remove('active');
        });
        
        // Show selected tab
        document.getElementById(tabId).classList.add('active');
        event.target.classList.add('active');
    }
    
    // Year selector
    document.getElementById('yearSelector').addEventListener('change', function() {
        const year = this.value;
        window.location.href = `enroll_students.php?academic_year=${year}`;
    });
    
    // Select all functionality
    document.getElementById('selectAll')?.addEventListener('change', function() {
        const checkboxes = document.querySelectorAll('.student-checkbox');
        checkboxes.forEach(checkbox => {
            checkbox.checked = this.checked;
        });
        updateSelectedCount();
    });
    
    function updateSelectedCount() {
        const checkboxes = document.querySelectorAll('.student-checkbox:checked');
        document.getElementById('selectedCount').textContent = `Selected: ${checkboxes.length} student(s)`;
    }
    
    // Update count when checkboxes change
    document.addEventListener('change', function(e) {
        if (e.target.classList.contains('student-checkbox')) {
            updateSelectedCount();
        }
    });
    
    // Initialize
    document.addEventListener('DOMContentLoaded', function() {
        updateSelectedCount();
    });
    
    // Manage enrollment functions
    function changeStatus(enrollmentId) {
        const newStatus = prompt('Enter new status (Active, Transferred, Graduated, Left):');
        if (newStatus && ['Active', 'Transferred', 'Graduated', 'Left'].includes(newStatus)) {
            window.location.href = `manage_enrollment.php?action=status&id=${enrollmentId}&status=${newStatus}`;
        }
    }
    
    function removeEnrollment(enrollmentId) {
        if (confirm('Are you sure you want to remove this enrollment?')) {
            window.location.href = `manage_enrollment.php?action=remove&id=${enrollmentId}`;
        }
    }
    </script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>