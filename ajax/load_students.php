<?php
require_once '../config/db.php';
require_once '../auth/auth_check.php';

// Check if user is admin
if ($_SESSION['role'] !== 'admin') {
    die("Access denied.");
}

$current_year = '2024-2025'; // Should match the main file

if (!isset($_GET['class_id'])) {
    die("Class ID required.");
}

$class_id = intval($_GET['class_id']);

// Get available students (not enrolled in any class for current academic year)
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

if ($student_result->num_rows > 0) {
    while ($student = $student_result->fetch_assoc()): ?>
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
    <?php endwhile;
} else {
    echo '<p>No available students to enroll. All students are already enrolled for ' . $current_year . '.</p>';
}
?>