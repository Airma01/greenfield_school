<?php
// admin/get_student_subjects.php
require_once '../config/db.php';

$student_id = isset($_GET['student_id']) ? intval($_GET['student_id']) : 0;
$academic_year = isset($_GET['academic_year']) ? mysqli_real_escape_string($conn, $_GET['academic_year']) : '';
$semester = isset($_GET['semester']) ? mysqli_real_escape_string($conn, $_GET['semester']) : '';
$class_id = isset($_GET['class_id']) ? intval($_GET['class_id']) : 0;

if ($student_id > 0 && !empty($academic_year) && !empty($semester) && $class_id > 0) {
    $query = mysqli_query($conn,
        "SELECT sm.*, s.subject_name, s.subject_code 
         FROM student_marks sm 
         JOIN subjects s ON sm.subject_id = s.subject_id 
         WHERE sm.student_id = $student_id 
         AND sm.academic_year = '$academic_year' 
         AND sm.semester = '$semester' 
         AND sm.class_id = $class_id 
         ORDER BY s.subject_name"
    );
    
    if (mysqli_num_rows($query) > 0) {
        echo '<table class="table table-bordered">';
        echo '<thead class="table-light"><tr><th>Subject</th><th>Code</th><th>Assignment</th><th>Midterm</th><th>Final</th><th>Total</th><th>%</th></tr></thead>';
        echo '<tbody>';
        
        $overall_total = 0;
        $subject_count = 0;
        
        while ($subject = mysqli_fetch_assoc($query)) {
            $assignment = $subject['assignment'] ?? 0;
            $midterm = $subject['midterm'] ?? 0;
            $final = $subject['final'] ?? 0;
            $total = $assignment + $midterm + $final;
            $percentage = round(($total / 100) * 100, 1);
            $overall_total += $total;
            $subject_count++;
            
            echo '<tr>';
            echo '<td>' . htmlspecialchars($subject['subject_name']) . '</td>';
            echo '<td><code>' . htmlspecialchars($subject['subject_code']) . '</code></td>';
            echo '<td>' . $assignment . '</td>';
            echo '<td>' . $midterm . '</td>';
            echo '<td>' . $final . '</td>';
            echo '<td><strong>' . $total . '</strong></td>';
            echo '<td><strong>' . $percentage . '%</strong></td>';
            echo '</tr>';
        }
        
        $overall_percentage = $subject_count > 0 ? round(($overall_total / ($subject_count * 100)) * 100, 2) : 0;
        
        echo '<tr class="table-primary">';
        echo '<td colspan="5" class="text-end"><strong>Overall Total:</strong></td>';
        echo '<td><strong>' . $overall_total . '</strong></td>';
        echo '<td><strong>' . $overall_percentage . '%</strong></td>';
        echo '</tr>';
        
        echo '</tbody></table>';
        
        echo '<div class="alert alert-info mt-3">';
        echo '<h6><i class="fas fa-calculator"></i> Calculation Summary:</h6>';
        echo '<p>Subjects: ' . $subject_count . '<br>';
        echo 'Total Score: ' . $overall_total . ' out of ' . ($subject_count * 100) . '<br>';
        echo 'Average: ' . $overall_percentage . '%</p>';
        echo '</div>';
    } else {
        echo '<div class="alert alert-info">No subject marks found for this student.</div>';
    }
} else {
    echo '<div class="alert alert-danger">Invalid parameters.</div>';
}
?>