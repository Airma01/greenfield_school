<?php
require_once '../auth/auth_check.php';
require_once '../config/db.php';

$title = "Student Management";
$active_menu = "students";

// Handle delete operation
if (isset($_GET['delete_id'])) {
    $student_id = $_GET['delete_id'];
    
    // Check if student exists
    $check_sql = "SELECT student_id FROM students WHERE student_id = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("i", $student_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        // Soft delete (update is_active flag)
        $delete_sql = "UPDATE students SET is_active = 0 WHERE student_id = ?";
        $delete_stmt = $conn->prepare($delete_sql);
        $delete_stmt->bind_param("i", $student_id);
        
        if ($delete_stmt->execute()) {
            $_SESSION['success'] = "Student deactivated successfully!";
        } else {
            $_SESSION['error'] = "Error deactivating student: " . $conn->error;
        }
    } else {
        $_SESSION['error'] = "Student not found!";
    }
    
    header("Location: students.php");
    exit();
}

// Search and filter functionality
$search = isset($_GET['search']) ? $_GET['search'] : '';
$grade = isset($_GET['grade']) ? $_GET['grade'] : '';
$year = isset($_GET['year']) ? $_GET['year'] : '';

// Build query for active students
$sql = "SELECT s.*, cs.academic_year, c.grade 
        FROM students s 
        LEFT JOIN class_students cs ON s.student_id = cs.student_id 
        LEFT JOIN classes c ON cs.class_id = c.class_id 
        WHERE s.is_active = 1";

$params = [];
$types = "";

if (!empty($search)) {
    $sql .= " AND (s.first_name LIKE ? OR s.last_name LIKE ? OR s.student_code LIKE ? OR s.email LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term]);
    $types .= "ssss";
}

if (!empty($grade)) {
    $sql .= " AND c.grade = ?";
    $params[] = $grade;
    $types .= "i";
}

if (!empty($year)) {
    $sql .= " AND cs.academic_year = ?";
    $params[] = $year;
    $types .= "s";
}

$sql .= " GROUP BY s.student_id ORDER BY s.student_id DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

// Get unique academic years and grades for filters
$years_sql = "SELECT DISTINCT academic_year FROM class_students ORDER BY academic_year DESC";
$years_result = $conn->query($years_sql);

$grades_sql = "SELECT DISTINCT grade FROM classes ORDER BY grade";
$grades_result = $conn->query($grades_sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Management - Greenfield School</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    
    <!-- DataTables CSS -->
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
    
    <style>
        :root {
            --primary-color: #4361ee;
            --secondary-color: #3a0ca3;
            --accent-color: #7209b7;
            --success-color: #4cc9f0;
            --warning-color: #f72585;
            --light-bg: #f8f9fa;
            --dark-text: #2b2d42;
            --light-text: #8d99ae;
        }
        
        body {
            font-family: 'Roboto', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            color: var(--dark-text);
        }
        
        .navbar-brand {
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
            font-size: 1.8rem;
            color: var(--primary-color) !important;
        }
        
        .sidebar {
            background: linear-gradient(180deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            min-height: 100vh;
            box-shadow: 3px 0 10px rgba(0,0,0,0.1);
        }
        
        .sidebar .nav-link {
            color: rgba(255,255,255,0.8);
            padding: 12px 20px;
            margin: 5px 15px;
            border-radius: 10px;
            transition: all 0.3s ease;
        }
        
        .sidebar .nav-link:hover {
            background: rgba(255,255,255,0.1);
            color: white;
            transform: translateX(5px);
        }
        
        .sidebar .nav-link.active {
            background: rgba(255,255,255,0.2);
            color: white;
            font-weight: 500;
        }
        
        .sidebar .nav-link i {
            width: 25px;
            text-align: center;
            margin-right: 10px;
        }
        
        .main-content {
            padding: 20px;
        }
        
        .dashboard-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border: none;
            margin-bottom: 25px;
        }
        
        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.12);
        }
        
        .card-header-custom {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: white;
            border-radius: 15px 15px 0 0 !important;
            padding: 20px 25px;
            border: none;
        }
        
        .btn-custom-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: white;
            border: none;
            padding: 10px 25px;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .btn-custom-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(67, 97, 238, 0.3);
            color: white;
        }
        
        .btn-custom-success {
            background: linear-gradient(135deg, #00b09b, #96c93d);
            color: white;
            border: none;
            border-radius: 10px;
            transition: all 0.3s ease;
        }
        
        .btn-custom-danger {
            background: linear-gradient(135deg, #ff416c, #ff4b2b);
            color: white;
            border: none;
            border-radius: 10px;
            transition: all 0.3s ease;
        }
        
        .btn-custom-warning {
            background: linear-gradient(135deg, #f7971e, #ffd200);
            color: white;
            border: none;
            border-radius: 10px;
            transition: all 0.3s ease;
        }
        
        .btn-custom-info {
            background: linear-gradient(135deg, #00c6ff, #0072ff);
            color: white;
            border: none;
            border-radius: 10px;
            transition: all 0.3s ease;
        }
        
        .action-btn {
            width: 40px;
            height: 40px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin: 2px;
            border-radius: 10px;
        }
        
        .table-custom {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .table-custom thead {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
        }
        
        .table-custom th {
            border: none;
            padding: 15px;
            font-weight: 500;
        }
        
        .table-custom tbody tr {
            transition: all 0.3s ease;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .table-custom tbody tr:hover {
            background-color: rgba(67, 97, 238, 0.05);
            transform: translateX(5px);
        }
        
        .table-custom tbody td {
            padding: 15px;
            vertical-align: middle;
            border: none;
        }
        
        .badge-custom {
            padding: 8px 15px;
            border-radius: 20px;
            font-weight: 500;
        }
        
        .search-box {
            position: relative;
        }
        
        .search-box .form-control {
            padding-left: 45px;
            border-radius: 10px;
            border: 2px solid #e0e0e0;
            transition: all 0.3s ease;
        }
        
        .search-box .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.25rem rgba(67, 97, 238, 0.25);
        }
        
        .search-box i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--light-text);
        }
        
        .filter-dropdown {
            border-radius: 10px;
            border: 2px solid #e0e0e0;
            transition: all 0.3s ease;
        }
        
        .filter-dropdown:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.25rem rgba(67, 97, 238, 0.25);
        }
        
        .student-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid white;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .alert-custom {
            border-radius: 10px;
            border: none;
            padding: 15px 20px;
            margin-bottom: 20px;
        }
        
        .page-title {
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
            color: var(--dark-text);
            margin-bottom: 25px;
            position: relative;
            padding-bottom: 15px;
        }
        
        .page-title:after {
            content: '';
            position: absolute;
            left: 0;
            bottom: 0;
            width: 60px;
            height: 4px;
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            border-radius: 2px;
        }
        
        .stats-card {
            text-align: center;
            padding: 20px;
            border-radius: 15px;
            color: white;
            margin-bottom: 20px;
        }
        
        .stats-card i {
            font-size: 2.5rem;
            margin-bottom: 15px;
        }
        
        .stats-card .number {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .stats-card .label {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        .stats-card-1 { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .stats-card-2 { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); }
        .stats-card-3 { background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); }
        .stats-card-4 { background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%); }
        
        .pagination-custom .page-link {
            border-radius: 10px;
            margin: 0 5px;
            border: none;
            color: var(--primary-color);
        }
        
        .pagination-custom .page-item.active .page-link {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: white;
        }
        
        @media (max-width: 768px) {
            .sidebar {
                min-height: auto;
            }
            
            .main-content {
                padding: 15px;
            }
            
            .dashboard-card {
                padding: 15px;
            }
            
            .action-btn {
                width: 35px;
                height: 35px;
                margin: 1px;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-school me-2"></i>
                Greenfield School
            </a>
            
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user-circle me-1"></i>
                            <?php echo $_SESSION['full_name'] ?? 'Admin'; ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="dashboard.php"><i class="fas fa-tachometer-alt me-2"></i> Dashboard</a></li>
                            <li><a class="dropdown-item" href="#"><i class="fas fa-cog me-2"></i> Settings</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="../auth/logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Container -->
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-lg-2 col-md-3 sidebar d-none d-md-block">
                <div class="pt-4">
                    <div class="text-center mb-4">
                        <div class="text-white fw-bold fs-5">Admin Panel</div>
                        <small class="text-white-50">Student Management System</small>
                    </div>
                    
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt"></i>
                                <span>Dashboard</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="students.php">
                                <i class="fas fa-users"></i>
                                <span>Students</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="enroll_students.php">
                                <i class="fas fa-user-plus"></i>
                                <span>Enroll Student</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="teachers.php">
                                <i class="fas fa-chalkboard-teacher"></i>
                                <span>Teachers</span>
                            </a>
                        </li>
                       
                        <li class="nav-item mt-4">
                            <a class="nav-link" href="../auth/logout.php">
                                <i class="fas fa-sign-out-alt"></i>
                                <span>Logout</span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Mobile Sidebar Toggle Button -->
            <button class="btn btn-primary d-md-none position-fixed bottom-0 end-0 m-3 rounded-circle" 
                    style="width: 60px; height: 60px; z-index: 1000;" 
                    data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar">
                <i class="fas fa-bars"></i>
            </button>

            <!-- Mobile Sidebar (Offcanvas) -->
            <div class="offcanvas offcanvas-start" tabindex="-1" id="mobileSidebar">
                <div class="offcanvas-header">
                    <h5 class="offcanvas-title">
                        <i class="fas fa-school me-2"></i>
                        Greenfield School
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
                </div>
                <div class="offcanvas-body">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>
                                Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="students.php">
                                <i class="fas fa-users me-2"></i>
                                Students
                            </a>
                        </li>
                       
                        <li class="nav-item">
                            <a class="nav-link" href="teachers.php">
                                <i class="fas fa-chalkboard-teacher me-2"></i>
                                Teachers
                            </a>
                        </li>
                       
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-lg-10 col-md-9 main-content">
                <!-- Page Header -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h1 class="page-title h3 mb-0">Student Management</h1>
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb">
                                <li class="breadcrumb-item"><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                                <li class="breadcrumb-item active">Students</li>
                            </ol>
                        </nav>
                    </div>
                    <a href="enroll_students.php" class="btn btn-custom-primary">
                        <i class="fas fa-plus me-2"></i>Enroll New Student
                    </a>
                </div>

                <!-- Quick Stats -->
                <div class="row mb-4">
                    <?php
                    // Get statistics
                    $stats_sql = "SELECT 
                        COUNT(*) as total_students,
                        COUNT(CASE WHEN gender = 'Male' THEN 1 END) as male_students,
                        COUNT(CASE WHEN gender = 'Female' THEN 1 END) as female_students,
                        COUNT(CASE WHEN grade = 12 THEN 1 END) as graduating_students
                    FROM students s 
                    LEFT JOIN class_students cs ON s.student_id = cs.student_id 
                    LEFT JOIN classes c ON cs.class_id = c.class_id 
                    WHERE s.is_active = 1";
                    
                    $stats_result = $conn->query($stats_sql);
                    $stats = $stats_result->fetch_assoc();
                    ?>
                    
                    <div class="col-md-3 col-sm-6">
                        <div class="stats-card stats-card-1">
                            <i class="fas fa-users"></i>
                            <div class="number"><?php echo $stats['total_students']; ?></div>
                            <div class="label">Total Students</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <div class="stats-card stats-card-2">
                            <i class="fas fa-male"></i>
                            <div class="number"><?php echo $stats['male_students']; ?></div>
                            <div class="label">Male Students</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <div class="stats-card stats-card-3">
                            <i class="fas fa-female"></i>
                            <div class="number"><?php echo $stats['female_students']; ?></div>
                            <div class="label">Female Students</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <div class="stats-card stats-card-4">
                            <i class="fas fa-graduation-cap"></i>
                            <div class="number"><?php echo $stats['graduating_students']; ?></div>
                            <div class="label">Graduating This Year</div>
                        </div>
                    </div>
                </div>

                <!-- Success/Error Messages -->
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-custom alert-dismissible fade show" role="alert">
                        <div class="d-flex align-items-center">
                            <i class="fas fa-check-circle me-3 fs-4"></i>
                            <div><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-custom alert-dismissible fade show" role="alert">
                        <div class="d-flex align-items-center">
                            <i class="fas fa-exclamation-circle me-3 fs-4"></i>
                            <div><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <!-- Search and Filter Card -->
                <div class="dashboard-card">
                    <div class="card-header-custom">
                        <h6 class="mb-0"><i class="fas fa-search me-2"></i>Search & Filter Students</h6>
                    </div>
                    <div class="card-body">
                        <form method="GET" action="">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <div class="search-box">
                                        <i class="fas fa-search"></i>
                                        <input type="text" class="form-control" name="search" 
                                               placeholder="Search by name, code, or email" 
                                               value="<?php echo htmlspecialchars($search); ?>">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <select class="form-select filter-dropdown" name="grade">
                                        <option value="">All Grades</option>
                                        <?php while ($grade_row = $grades_result->fetch_assoc()): ?>
                                            <option value="<?php echo $grade_row['grade']; ?>"
                                                <?php echo ($grade == $grade_row['grade']) ? 'selected' : ''; ?>>
                                                Grade <?php echo $grade_row['grade']; ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <select class="form-select filter-dropdown" name="year">
                                        <option value="">All Academic Years</option>
                                        <?php while ($year_row = $years_result->fetch_assoc()): ?>
                                            <option value="<?php echo $year_row['academic_year']; ?>"
                                                <?php echo ($year == $year_row['academic_year']) ? 'selected' : ''; ?>>
                                                <?php echo $year_row['academic_year']; ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-custom-primary w-100">
                                        <i class="fas fa-filter me-2"></i>Filter
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Students Table Card -->
                <div class="dashboard-card">
                    <div class="card-header-custom d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="fas fa-list me-2"></i>All Students</h6>
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-user-graduate me-1"></i>
                            <?php echo $result->num_rows; ?> Student(s)
                        </span>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-custom table-hover" id="studentsTable">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Student Details</th>
                                        <th>Contact</th>
                                        <th>Academic Info</th>
                                        <th>Status</th>
                                        <th class="text-center">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($result->num_rows > 0): ?>
                                        <?php $counter = 1; ?>
                                        <?php while ($row = $result->fetch_assoc()): ?>
                                            <tr>
                                                <td><?php echo $counter++; ?></td>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <?php
                                                        $profile_pic = !empty($row['profile_picture']) && $row['profile_picture'] != 'default.png' 
                                                            ? '../uploads/students/profile_pictures/' . $row['profile_picture']
                                                            : 'https://ui-avatars.com/api/?name=' . urlencode($row['first_name'] . '+' . $row['last_name']) . '&background=' . ($row['gender'] == 'Female' ? 'f8bbd0' : 'bbdefb') . '&color=333&size=100';
                                                        ?>
                                                        <img src="<?php echo $profile_pic; ?>" 
                                                             class="student-avatar me-3" 
                                                             alt="<?php echo htmlspecialchars($row['first_name']); ?>">
                                                        <div>
                                                            <h6 class="mb-1"><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?></h6>
                                                            <small class="text-muted">
                                                                <i class="fas fa-id-card me-1"></i>
                                                                <?php echo htmlspecialchars($row['student_code']); ?>
                                                            </small>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="mb-1">
                                                        <i class="fas fa-envelope me-2 text-primary"></i>
                                                        <?php echo htmlspecialchars($row['email']); ?>
                                                    </div>
                                                    <div>
                                                        <i class="fas fa-phone me-2 text-success"></i>
                                                        <?php echo htmlspecialchars($row['phone'] ?? 'N/A'); ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="mb-1">
                                                        <span class="badge bg-info badge-custom">
                                                            <i class="fas fa-graduation-cap me-1"></i>
                                                            <?php echo $row['grade'] ? 'Grade ' . $row['grade'] : 'Not Assigned'; ?>
                                                        </span>
                                                    </div>
                                                    <div>
                                                        <span class="badge bg-secondary">
                                                            <i class="fas fa-calendar me-1"></i>
                                                            <?php echo htmlspecialchars($row['academic_year'] ?? 'N/A'); ?>
                                                        </span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="mb-1">
                                                        <?php if ($row['grade']): ?>
                                                            <span class="badge bg-success">
                                                                <i class="fas fa-check-circle me-1"></i> Active
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge bg-warning">
                                                                <i class="fas fa-exclamation-triangle me-1"></i> Pending
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <small class="text-muted">
                                                        Joined: <?php echo date('M d, Y', strtotime($row['admission_date'])); ?>
                                                    </small>
                                                </td>
                                                <td class="text-center">
                                                    <div class="btn-group" role="group">
                                                        <a href="view_student.php?id=<?php echo $row['student_id']; ?>" 
                                                           class="btn btn-custom-info action-btn" title="View Details">
                                                            <i class="fas fa-eye"></i>
                                                        </a>
                                                        <a href="edit_student.php?id=<?php echo $row['student_id']; ?>" 
                                                           class="btn btn-custom-warning action-btn" title="Edit Student">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        
                                                    
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center py-5">
                                                <div class="empty-state">
                                                    <i class="fas fa-users fa-4x text-muted mb-3"></i>
                                                    <h5 class="text-muted">No Students Found</h5>
                                                    <p class="text-muted">Try adjusting your search or filter criteria</p>
                                                    <a href="students.php" class="btn btn-primary mt-2">
                                                        <i class="fas fa-redo me-2"></i>Reset Filters
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Pagination (if needed) -->
                <?php if ($result->num_rows > 10): ?>
                    <nav aria-label="Page navigation" class="mt-4">
                        <ul class="pagination pagination-custom justify-content-center">
                            <li class="page-item disabled">
                                <a class="page-link" href="#" tabindex="-1">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            </li>
                            <li class="page-item active"><a class="page-link" href="#">1</a></li>
                            <li class="page-item"><a class="page-link" href="#">2</a></li>
                            <li class="page-item"><a class="page-link" href="#">3</a></li>
                            <li class="page-item">
                                <a class="page-link" href="#">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Bootstrap Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    
    <!-- DataTables -->
    <script type="text/javascript" charset="utf8" src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
    <script type="text/javascript" charset="utf8" src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
    
    <!-- SweetAlert2 for better confirmation dialogs -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script>
        // Initialize DataTable
        $(document).ready(function() {
            $('#studentsTable').DataTable({
                "pageLength": 10,
                "lengthMenu": [[5, 10, 25, 50, -1], [5, 10, 25, 50, "All"]],
                "language": {
                    "search": "_INPUT_",
                    "searchPlaceholder": "Search students...",
                    "lengthMenu": "Show _MENU_ students",
                    "info": "Showing _START_ to _END_ of _TOTAL_ students",
                    "infoEmpty": "No students available",
                    "paginate": {
                        "first": "First",
                        "last": "Last",
                        "next": "Next",
                        "previous": "Previous"
                    }
                },
                "order": [[0, "asc"]]
            });
        });

        // Enhanced delete confirmation with SweetAlert
        function confirmDelete(studentId, studentName) {
            Swal.fire({
                title: 'Are you sure?',
                html: `You are about to deactivate <strong>${studentName}</strong><br><br>
                      <small class="text-muted">This will prevent the student from logging in but keep their academic records.</small>`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Yes, deactivate!',
                cancelButtonText: 'Cancel',
                reverseButtons: true,
                customClass: {
                    confirmButton: 'btn btn-danger',
                    cancelButton: 'btn btn-secondary'
                },
                buttonsStyling: false
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'students.php?delete_id=' + studentId;
                }
            });
        }

        // Toast notification function
        function showToast(message, type = 'success') {
            const Toast = Swal.mixin({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true,
                didOpen: (toast) => {
                    toast.addEventListener('mouseenter', Swal.stopTimer)
                    toast.addEventListener('mouseleave', Swal.resumeTimer)
                }
            });

            Toast.fire({
                icon: type,
                title: message
            });
        }

        // Show success message if exists
        <?php if (isset($_SESSION['success']) || isset($_SESSION['error'])): ?>
            $(document).ready(function() {
                <?php if (isset($_SESSION['success'])): ?>
                    showToast('<?php echo addslashes($_SESSION['success']); ?>', 'success');
                <?php endif; ?>
                
                <?php if (isset($_SESSION['error'])): ?>
                    showToast('<?php echo addslashes($_SESSION['error']); ?>', 'error');
                <?php endif; ?>
            });
        <?php endif; ?>
    </script>
</body>
</html>