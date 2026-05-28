<?php
// admin/promotion_management.php - UPDATED with Dynamic Academic Year Support
session_start();
require_once '../auth/auth_check.php';
require_once '../config/db.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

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

// Default to current year if available, else most recent
$current_year = $_GET['academic_year'] ?? $available_years[0] ?? date('Y') . '-' . (date('Y') + 1);
$next_year = calculateNextYear($current_year);

// Handle form actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Get year from form if provided
    $form_year = $_POST['academic_year'] ?? $current_year;
    
    if (isset($_POST['check_eligibility'])) {
        // Check eligibility for all students
        checkEligibility($conn, $form_year, calculateNextYear($form_year));
    } elseif (isset($_POST['bulk_promote'])) {
        // Bulk promote eligible students
        bulkPromoteStudents($conn, $form_year, calculateNextYear($form_year));
    } elseif (isset($_POST['auto_promote_all'])) {
        // Redirect to auto promotion
        header("Location: manual_promotion.php?auto_promote_all=1&academic_year=" . $form_year);
        exit();
    }
}

// Function to calculate next academic year
function calculateNextYear($current_year) {
    if (preg_match('/(\d{4})-(\d{4})/', $current_year, $matches)) {
        $start = (int)$matches[1];
        $end = (int)$matches[2];
        return ($start + 1) . '-' . ($end + 1);
    }
    // Fallback: increment by one year
    return (date('Y') + 1) . '-' . (date('Y') + 2);
}

// Function to check eligibility
function checkEligibility($conn, $current_year, $next_year) {
    // Clear previous eligibility records for this year
    mysqli_query($conn, 
        "DELETE FROM student_promotions 
         WHERE from_year = '$current_year' 
         AND (status = 'Eligible' OR status = 'Retained')"
    );
    
    // Get all students with active enrollment for this academic year
    $students_query = mysqli_query($conn,
        "SELECT DISTINCT s.student_id, s.first_name, s.last_name, s.student_code,
                c.class_id, c.class_name, c.grade, c.stream,
                cs.academic_year
         FROM students s
         JOIN class_students cs ON s.student_id = cs.student_id
         JOIN classes c ON cs.class_id = c.class_id
         WHERE cs.academic_year = '$current_year'
         AND cs.enrollment_status = 'Active'
         AND c.grade BETWEEN 9 AND 12
         AND s.is_active = 1"
    );
    
    $processed = 0;
    $errors = 0;
    
    while ($student = mysqli_fetch_assoc($students_query)) {
        $student_id = $student['student_id'];
        $grade = $student['grade'];
        $class_id = $student['class_id'];
        
        // Calculate average score for this academic year
        $avg_query = mysqli_query($conn,
            "SELECT AVG(COALESCE(sm.assignment, 0)) as average_score,
                    COUNT(DISTINCT sm.subject_id) as subject_count
             FROM student_marks sm
             WHERE sm.student_id = $student_id
             AND sm.academic_year = '$current_year'
             AND sm.assignment IS NOT NULL"
        );
        
        if ($avg_query && mysqli_num_rows($avg_query) > 0) {
            $avg_data = mysqli_fetch_assoc($avg_query);
            $average = $avg_data['subject_count'] > 0 ? round($avg_data['average_score'], 2) : 0;
        } else {
            $average = 0;
        }
        
        // Determine next grade (Grade 12 graduates)
        $next_grade = ($grade == 12) ? 'GRADUATE' : $grade + 1;
        
        // Determine status based on average
        if ($average >= 50) {
            $status = ($grade == 12) ? 'Graduated' : 'Eligible';
        } else {
            $status = 'Retained';
        }
        
        // Check if promotion record already exists
        $check_query = mysqli_query($conn,
            "SELECT * FROM student_promotions 
             WHERE student_id = $student_id 
             AND from_year = '$current_year'"
        );
        
        mysqli_begin_transaction($conn);
        try {
            if (mysqli_num_rows($check_query) == 0) {
                // Insert into promotions table
                $result = mysqli_query($conn,
                    "INSERT INTO student_promotions 
                     (student_id, from_grade, to_grade, from_class_id, from_year, to_year, 
                      average_score, status, promotion_date)
                     VALUES ($student_id, $grade, '$next_grade', $class_id, 
                     '$current_year', '$next_year', $average, '$status', CURDATE())"
                );
            } else {
                // Update existing record
                $result = mysqli_query($conn,
                    "UPDATE student_promotions 
                     SET average_score = $average,
                         status = '$status',
                         to_grade = '$next_grade',
                         to_year = '$next_year',
                         promotion_date = CURDATE()
                     WHERE student_id = $student_id 
                     AND from_year = '$current_year'"
                );
            }
            
            if ($result) {
                mysqli_commit($conn);
                $processed++;
            } else {
                mysqli_rollback($conn);
                $errors++;
            }
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $errors++;
            error_log("Error processing student $student_id: " . $e->getMessage());
        }
    }
    
    if ($errors > 0) {
        $_SESSION['warning'] = "Eligibility check completed with $errors errors. $processed students processed.";
    } else {
        $_SESSION['success'] = "Eligibility check completed! $processed students processed.";
    }
    
    header("Location: promotion_management.php?academic_year=" . urlencode($current_year));
    exit();
}

// Function for bulk promotion
function bulkPromoteStudents($conn, $current_year, $next_year) {
    // Get all eligible students for this academic year
    $eligible_query = mysqli_query($conn,
        "SELECT sp.*, s.first_name, s.last_name, s.student_code,
                c.class_name as from_class, c.stream,
                c2.class_name as to_class
         FROM student_promotions sp
         JOIN students s ON sp.student_id = s.student_id
         JOIN classes c ON sp.from_class_id = c.class_id
         LEFT JOIN classes c2 ON sp.to_class_id = c2.class_id
         WHERE sp.status IN ('Eligible', 'Eligible for Promotion')
         AND sp.from_year = '$current_year'
         AND sp.to_grade != 'GRADUATE'
         AND NOT EXISTS (
             SELECT 1 FROM class_students cs2 
             WHERE cs2.student_id = sp.student_id 
             AND cs2.academic_year = '$next_year'
             AND cs2.enrollment_status = 'Active'
         )"
    );
    
    $promoted = 0;
    $errors = 0;
    
    while ($promotion = mysqli_fetch_assoc($eligible_query)) {
        $student_id = $promotion['student_id'];
        $next_grade = $promotion['to_grade'];
        
        // Find appropriate class for next grade in the next academic year
        $class_query = mysqli_query($conn,
            "SELECT c.class_id, c.class_name, c.capacity,
                    (SELECT COUNT(*) FROM class_students cs2 
                     WHERE cs2.class_id = c.class_id 
                     AND cs2.academic_year = '$next_year') as current_enrollment
             FROM classes c
             WHERE c.grade = $next_grade 
             AND c.academic_year = '$next_year'
             AND (c.stream = '{$promotion['stream']}' OR c.stream = 'None')
             AND c.capacity > (
                 SELECT COUNT(*) FROM class_students cs2 
                 WHERE cs2.class_id = c.class_id 
                 AND cs2.academic_year = '$next_year'
             )
             ORDER BY (c.capacity - current_enrollment) DESC
             LIMIT 1"
        );
        
        if ($class_query && mysqli_num_rows($class_query) > 0) {
            $next_class = mysqli_fetch_assoc($class_query);
            $to_class_id = $next_class['class_id'];
            
            // Start transaction
            mysqli_begin_transaction($conn);
            
            try {
                // Update current enrollment status
                mysqli_query($conn,
                    "UPDATE class_students 
                     SET enrollment_status = CASE 
                        WHEN (SELECT grade FROM classes WHERE class_id = class_students.class_id) = 12 
                        THEN 'Graduated' 
                        ELSE 'Promoted' 
                     END
                     WHERE student_id = $student_id 
                     AND academic_year = '$current_year'"
                );
                
                // Create new enrollment for next year
                mysqli_query($conn,
                    "INSERT INTO class_students (class_id, student_id, academic_year, 
                     enrollment_date, enrollment_status)
                     VALUES ($to_class_id, $student_id, '$next_year', 
                     CURDATE(), 'Active')"
                );
                
                // Update promotion record
                mysqli_query($conn,
                    "UPDATE student_promotions 
                     SET status = 'Promoted', 
                         to_class_id = $to_class_id,
                         promoted_by = {$_SESSION['user_id']},
                         to_year = '$next_year'
                     WHERE student_id = $student_id 
                     AND from_year = '$current_year'"
                );
                
                mysqli_commit($conn);
                $promoted++;
                
            } catch (Exception $e) {
                mysqli_rollback($conn);
                $errors++;
                error_log("Error promoting student $student_id: " . $e->getMessage());
            }
        } else {
            $errors++;
            error_log("No available class found for student $student_id, grade $next_grade, year $next_year");
        }
    }
    
    if ($errors > 0) {
        $_SESSION['warning'] = "Bulk promotion completed with $errors errors. $promoted students promoted successfully.";
    } else {
        $_SESSION['success'] = "Bulk promotion completed! $promoted students promoted successfully.";
    }
    
    header("Location: promotion_management.php?academic_year=" . urlencode($current_year));
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Promotion Management - Greenfield School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Your existing styles remain the same */
        .grade-badge {
            font-size: 0.9rem;
            padding: 5px 10px;
            border-radius: 15px;
            margin: 0 2px;
        }
        .grade-9 { background-color: #20c997; color: white; }
        .grade-10 { background-color: #0dcaf0; color: white; }
        .grade-11 { background-color: #6f42c1; color: white; }
        .grade-12 { background-color: #fd7e14; color: white; }
        .graduate { background-color: #198754; color: white; }
        .retained { background-color: #dc3545; color: white; }
        .eligible { background-color: #198754; color: white; }
        .promoted { background-color: #0d6efd; color: white; }
        .graduated { background-color: #6f42c1; color: white; }
        
        .filter-tabs .nav-link {
            border-radius: 0;
            padding: 10px 20px;
        }
        .filter-tabs .nav-link.active {
            background-color: #0d6efd;
            color: white;
        }
        
        .stats-card {
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            text-align: center;
            color: white;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        
        .stats-card:hover {
            transform: translateY(-5px);
        }
        
        .stats-card i {
            font-size: 2.5rem;
            margin-bottom: 10px;
        }
        
        .stats-card h4 {
            font-size: 2rem;
            margin-bottom: 5px;
        }
        
        .action-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            border-left: 5px solid #0d6efd;
        }
        
        .action-card h5 {
            color: #0d6efd;
            margin-bottom: 15px;
        }
        
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .bg-promoted { background-color: #198754; color: white; }
        .bg-eligible { background-color: #20c997; color: white; }
        .bg-retained { background-color: #dc3545; color: white; }
        .bg-graduated { background-color: #6f42c1; color: white; }
        .bg-pending { background-color: #6c757d; color: white; }
        
        .table-hover tbody tr:hover {
            background-color: rgba(13, 110, 253, 0.05);
        }
        
        .year-selector {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>
    
    <div class="container-fluid mt-4">
        <!-- Academic Year Selector -->
        <div class="row mb-3">
            <div class="col-md-12">
                <div class="year-selector">
                    <form method="GET" class="row g-3 align-items-center">
                        <div class="col-md-3">
                            <label for="academic_year" class="form-label fw-bold">
                                <i class="fas fa-calendar-alt me-2"></i>Select Academic Year:
                            </label>
                        </div>
                        <div class="col-md-6">
                            <select name="academic_year" id="academic_year" 
                                    class="form-select form-select-lg" 
                                    onchange="this.form.submit()">
                                <?php foreach ($available_years as $year): ?>
                                <option value="<?php echo $year; ?>" 
                                    <?php echo ($year == $current_year) ? 'selected' : ''; ?>>
                                    <?php echo $year; ?>
                                </option>
                                <?php endforeach; ?>
                                <?php if (!in_array(date('Y') . '-' . (date('Y') + 1), $available_years)): ?>
                                <option value="<?php echo date('Y') . '-' . (date('Y') + 1); ?>">
                                    <?php echo date('Y') . '-' . (date('Y') + 1); ?> (Current)
                                </option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <a href="add_class.php" class="btn btn-outline-primary">
                                <i class="fas fa-plus me-2"></i>Add New Year
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <div class="row mb-4">
            <div class="col-md-12">
                <h2><i class="fas fa-user-graduate me-2"></i> Student Promotion Management</h2>
                <p class="text-muted">
                    Academic Year: <strong><?php echo $current_year; ?></strong> → 
                    Next Year: <strong><?php echo $next_year; ?></strong>
                </p>
            </div>
        </div>
        
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['warning'])): ?>
            <div class="alert alert-warning alert-dismissible fade show">
                <?php echo $_SESSION['warning']; unset($_SESSION['warning']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <!-- Statistics Cards -->
        <div class="row mb-4">
            <?php
            // Get promotion statistics for selected academic year
            $stats_query = mysqli_query($conn,
                "SELECT 
                    COUNT(CASE WHEN status IN ('Eligible', 'Eligible for Promotion') THEN 1 END) as eligible,
                    COUNT(CASE WHEN status = 'Promoted' THEN 1 END) as promoted,
                    COUNT(CASE WHEN status = 'Retained' THEN 1 END) as retained,
                    COUNT(CASE WHEN status = 'Graduated' THEN 1 END) as graduated,
                    COUNT(CASE WHEN status IS NULL OR status = '' THEN 1 END) as pending
                 FROM student_promotions 
                 WHERE from_year = '$current_year'"
            );
            $stats = mysqli_fetch_assoc($stats_query);
            
            // Get total active students for selected academic year
            $total_query = mysqli_query($conn,
                "SELECT COUNT(*) as total 
                 FROM class_students 
                 WHERE academic_year = '$current_year'
                 AND enrollment_status = 'Active'"
            );
            $total = mysqli_fetch_assoc($total_query)['total'];
            ?>
            
            <div class="col-md-2">
                <div class="stats-card bg-primary">
                    <h4><?php echo $total; ?></h4>
                    <p>Total Students</p>
                    <i class="fas fa-users"></i>
                </div>
            </div>
            
            <div class="col-md-2">
                <div class="stats-card bg-success">
                    <h4><?php echo $stats['eligible'] ?? 0; ?></h4>
                    <p>Eligible</p>
                    <i class="fas fa-check-circle"></i>
                </div>
            </div>
            
            <div class="col-md-2">
                <div class="stats-card bg-info">
                    <h4><?php echo $stats['promoted'] ?? 0; ?></h4>
                    <p>Promoted</p>
                    <i class="fas fa-user-graduate"></i>
                </div>
            </div>
            
            <div class="col-md-2">
                <div class="stats-card bg-warning">
                    <h4><?php echo $stats['retained'] ?? 0; ?></h4>
                    <p>Retained</p>
                    <i class="fas fa-redo"></i>
                </div>
            </div>
            
            <div class="col-md-2">
                <div class="stats-card bg-purple" style="background-color: #6f42c1;">
                    <h4><?php echo $stats['graduated'] ?? 0; ?></h4>
                    <p>Graduated</p>
                    <i class="fas fa-graduation-cap"></i>
                </div>
            </div>
            
            <div class="col-md-2">
                <div class="stats-card bg-secondary">
                    <h4><?php echo $stats['pending'] ?? 0; ?></h4>
                    <p>Pending</p>
                    <i class="fas fa-clock"></i>
                </div>
            </div>
        </div>
        
        <!-- Action Cards -->
        <div class="row mb-4">
            <div class="col-md-12">
                <div class="action-card">
                    <h5><i class="fas fa-cogs me-2"></i> Promotion Actions for <?php echo $current_year; ?></h5>
                    <form method="POST" class="row">
                        <!-- Hidden field to pass academic year -->
                        <input type="hidden" name="academic_year" value="<?php echo $current_year; ?>">
                        
                        <div class="col-md-3 mb-3">
                            <div class="d-grid">
                                <button type="submit" name="check_eligibility" class="btn btn-warning btn-lg"
                                        onclick="return confirm('Check eligibility for <?php echo $current_year; ?>?')">
                                    <i class="fas fa-search me-2"></i> Check Eligibility
                                </button>
                                <small class="text-muted mt-1">Analyze all students for <?php echo $current_year; ?></small>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="d-grid">
                                <button type="submit" name="bulk_promote" class="btn btn-success btn-lg"
                                        onclick="return confirm('Promote all eligible students from <?php echo $current_year; ?> to <?php echo $next_year; ?>?')">
                                    <i class="fas fa-users me-2"></i> Bulk Promote
                                </button>
                                <small class="text-muted mt-1">Promote all eligible students</small>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="d-grid">
                                <a href="manual_promotion.php?academic_year=<?php echo $current_year; ?>" 
                                   class="btn btn-primary btn-lg">
                                    <i class="fas fa-user-edit me-2"></i> Manual Promotion
                                </a>
                                <small class="text-muted mt-1">Individual student promotion</small>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="d-grid">
                                <button type="submit" name="auto_promote_all" class="btn btn-danger btn-lg"
                                        onclick="return confirm('This will process ALL students for <?php echo $current_year; ?> automatically. Continue?')">
                                    <i class="fas fa-bolt me-2"></i> Auto Promote All
                                </button>
                                <small class="text-muted mt-1">Fully automatic promotion</small>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <!-- Filter Tabs -->
        <ul class="nav nav-tabs filter-tabs mb-3" id="promotionTab" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="all-tab" data-bs-toggle="tab" data-bs-target="#all" type="button">
                    All Students
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="eligible-tab" data-bs-toggle="tab" data-bs-target="#eligible" type="button">
                    Eligible <span class="badge bg-success"><?php echo $stats['eligible'] ?? 0; ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="promoted-tab" data-bs-toggle="tab" data-bs-target="#promoted" type="button">
                    Promoted <span class="badge bg-info"><?php echo $stats['promoted'] ?? 0; ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="retained-tab" data-bs-toggle="tab" data-bs-target="#retained" type="button">
                    Retained <span class="badge bg-warning"><?php echo $stats['retained'] ?? 0; ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="graduate-tab" data-bs-toggle="tab" data-bs-target="#graduate" type="button">
                    Graduated <span class="badge bg-purple"><?php echo $stats['graduated'] ?? 0; ?></span>
                </button>
            </li>
        </ul>
        
        <!-- Tab Content -->
        <div class="tab-content" id="promotionTabContent">
            <!-- All Students Tab -->
            <div class="tab-pane fade show active" id="all">
                <?php displayPromotionTable($conn, $current_year, 'all'); ?>
            </div>
            
            <!-- Eligible Tab -->
            <div class="tab-pane fade" id="eligible">
                <?php displayPromotionTable($conn, $current_year, 'eligible'); ?>
            </div>
            
            <!-- Promoted Tab -->
            <div class="tab-pane fade" id="promoted">
                <?php displayPromotionTable($conn, $current_year, 'promoted'); ?>
            </div>
            
            <!-- Retained Tab -->
            <div class="tab-pane fade" id="retained">
                <?php displayPromotionTable($conn, $current_year, 'retained'); ?>
            </div>
            
            <!-- Graduate Tab -->
            <div class="tab-pane fade" id="graduate">
                <?php displayPromotionTable($conn, $current_year, 'graduate'); ?>
            </div>
        </div>
        
        <!-- Promotion Guidelines -->
        <div class="row mt-4">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header bg-light">
                        <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i> Promotion Guidelines for <?php echo $current_year; ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="alert alert-success">
                                    <h6><i class="fas fa-check-circle me-2"></i> Promotion Criteria</h6>
                                    <ul class="mb-0">
                                        <li>Average score ≥ 50 = Eligible for promotion</li>
                                        <li>Grade 12 students with average ≥ 50 = Graduated</li>
                                        <li>Stream is maintained when possible</li>
                                        <li><strong>Year:</strong> <?php echo $current_year; ?> → <?php echo $next_year; ?></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="alert alert-warning">
                                    <h6><i class="fas fa-exclamation-triangle me-2"></i> Retention Criteria</h6>
                                    <ul class="mb-0">
                                        <li>Average score < 50 = Retained in same grade</li>
                                        <li>No marks recorded = Cannot be evaluated</li>
                                        <li>Insufficient attendance = May affect promotion</li>
                                        <li>Retained students stay in <?php echo $current_year; ?></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="alert alert-info">
                                    <h6><i class="fas fa-school me-2"></i> Process Flow</h6>
                                    <ul class="mb-0">
                                        <li>1. Select Academic Year (top of page)</li>
                                        <li>2. Check Eligibility (Analyzes all students)</li>
                                        <li>3. Review Results (Verify before promoting)</li>
                                        <li>4. Process Promotion (Automatic or Manual)</li>
                                        <li>5. Verify Outcomes (Check for errors)</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Tab functionality
        document.addEventListener('DOMContentLoaded', function() {
            const tabEl = document.querySelector('#promotionTab');
            if (tabEl) {
                const tab = new bootstrap.Tab(tabEl.querySelector('.nav-link.active'));
            }
        });
    </script>
</body>
</html>

<?php
// Function to display promotion table
function displayPromotionTable($conn, $current_year, $filter = 'all') {
    $where_clause = "WHERE sp.from_year = '$current_year'";
    
    switch ($filter) {
        case 'eligible':
            $where_clause .= " AND sp.status IN ('Eligible', 'Eligible for Promotion')";
            break;
        case 'promoted':
            $where_clause .= " AND sp.status = 'Promoted'";
            break;
        case 'retained':
            $where_clause .= " AND sp.status = 'Retained'";
            break;
        case 'graduate':
            $where_clause .= " AND sp.status = 'Graduated'";
            break;
    }
    
    $query = mysqli_query($conn,
        "SELECT sp.*, s.first_name, s.last_name, s.student_code,
                c.class_name as from_class, c.grade as from_grade, c.stream,
                c2.class_name as to_class,
                (SELECT COUNT(*) FROM student_marks sm 
                 WHERE sm.student_id = s.student_id 
                 AND sm.academic_year = '$current_year') as marks_count
         FROM student_promotions sp
         JOIN students s ON sp.student_id = s.student_id
         JOIN classes c ON sp.from_class_id = c.class_id
         LEFT JOIN classes c2 ON sp.to_class_id = c2.class_id
         $where_clause
         ORDER BY c.grade DESC, sp.average_score DESC, s.last_name, s.first_name"
    );
    
    if (mysqli_num_rows($query) > 0) {
        ?>
        <div class="table-responsive">
            <table class="table table-hover table-striped">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Student</th>
                        <th>Current Class (<?php echo $current_year; ?>)</th>
                        <th>Average</th>
                        <th>Status</th>
                        <th>Next Grade/Class (<?php echo calculateNextYear($current_year); ?>)</th>
                        <th>Marks</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $counter = 1;
                    while ($row = mysqli_fetch_assoc($query)): 
                        $grade_class = "grade-" . $row['from_grade'];
                    ?>
                    <tr>
                        <td><?php echo $counter++; ?></td>
                        <td>
                            <div><strong><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?></strong></div>
                            <small class="text-muted"><?php echo htmlspecialchars($row['student_code']); ?></small>
                        </td>
                        <td>
                            <span class="badge <?php echo $grade_class; ?> grade-badge">
                                Grade <?php echo $row['from_grade']; ?>
                            </span>
                            <?php echo htmlspecialchars($row['from_class']); ?>
                            <?php if($row['stream'] != 'None'): ?>
                                <br><small class="text-muted"><?php echo $row['stream']; ?> Stream</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if($row['marks_count'] > 0): ?>
                                <span class="fw-bold <?php echo $row['average_score'] >= 50 ? 'text-success' : 'text-danger'; ?>">
                                    <?php echo number_format($row['average_score'], 2); ?>
                                </span>
                            <?php else: ?>
                                <span class="text-muted">No marks</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php 
                            $status_class = '';
                            switch($row['status']) {
                                case 'Eligible':
                                case 'Eligible for Promotion':
                                    $status_class = 'bg-eligible';
                                    break;
                                case 'Promoted':
                                    $status_class = 'bg-promoted';
                                    break;
                                case 'Retained':
                                    $status_class = 'bg-retained';
                                    break;
                                case 'Graduated':
                                    $status_class = 'bg-graduated';
                                    break;
                                default:
                                    $status_class = 'bg-pending';
                            }
                            ?>
                            <span class="status-badge <?php echo $status_class; ?>">
                                <?php echo $row['status']; ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($row['to_grade'] == 'GRADUATE'): ?>
                                <span class="badge graduated grade-badge">GRADUATE</span>
                            <?php else: ?>
                                <span class="badge grade-<?php echo $row['to_grade']; ?> grade-badge">
                                    Grade <?php echo $row['to_grade']; ?>
                                </span>
                                <?php if ($row['to_class']): ?>
                                    <br><small><?php echo htmlspecialchars($row['to_class']); ?></small>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if($row['marks_count'] > 0): ?>
                                <span class="badge bg-info"><?php echo $row['marks_count']; ?> subjects</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">No marks</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="btn-group btn-group-sm" role="group">
                                <?php if (in_array($row['status'], ['Eligible', 'Eligible for Promotion'])): ?>
                                    <a href="manual_promotion.php?student_id=<?php echo $row['student_id']; ?>&academic_year=<?php echo $current_year; ?>" 
                                       class="btn btn-primary" title="Process Promotion">
                                        <i class="fas fa-arrow-up"></i>
                                    </a>
                                <?php elseif ($row['status'] == 'Retained'): ?>
                                    <a href="manual_promotion.php?student_id=<?php echo $row['student_id']; ?>&academic_year=<?php echo $current_year; ?>" 
                                       class="btn btn-warning" title="Review Retention">
                                        <i class="fas fa-redo"></i>
                                    </a>
                                <?php elseif ($row['status'] == 'Promoted'): ?>
                                    <span class="text-success" title="Already Promoted">
                                        <i class="fas fa-check-circle"></i>
                                    </span>
                                <?php elseif ($row['status'] == 'Graduated'): ?>
                                    <span class="text-purple" title="Graduated">
                                        <i class="fas fa-graduation-cap"></i>
                                    </span>
                                <?php endif; ?>
                                
                                <a href="../admin/view_reports.php?student_id=<?php echo $row['student_id']; ?>&academic_year=<?php echo $current_year; ?>" 
                                   class="btn btn-info" title="View Details">
                                    <i class="fas fa-eye"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <?php
    } else {
        echo '<div class="alert alert-info">No promotion records found for ' . $current_year . ' with this filter.</div>';
    }
}
?>