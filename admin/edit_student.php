<?php
require_once '../auth/auth_check.php';
require_once '../config/db.php';

$title = "Edit Student";
$active_menu = "students";

// Get student ID from URL
$student_id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
if (!$student_id) {
    $_SESSION['error'] = "Invalid student ID";
    header("Location: students.php");
    exit();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $errors = [];
    
    // Basic validation
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $gender = $_POST['gender'] ?? '';
    $date_of_birth = $_POST['date_of_birth'] ?? '';
    $address = trim($_POST['address'] ?? '');
    $parent_name = trim($_POST['parent_name'] ?? '');
    $parent_phone = trim($_POST['parent_phone'] ?? '');
    $parent_email = trim($_POST['parent_email'] ?? '');
    
    // Validation
    if (empty($first_name)) $errors[] = "First name is required";
    if (empty($last_name)) $errors[] = "Last name is required";
    if (empty($email)) $errors[] = "Email is required";
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email format";
    
    // Check if email already exists for another student
    if (empty($errors)) {
        $email_check_sql = "SELECT student_id FROM students WHERE email = ? AND student_id != ?";
        $email_check_stmt = $conn->prepare($email_check_sql);
        $email_check_stmt->bind_param("si", $email, $student_id);
        $email_check_stmt->execute();
        $email_check_result = $email_check_stmt->get_result();
        
        if ($email_check_result->num_rows > 0) {
            $errors[] = "Email already exists for another student";
        }
    }
    
    // Handle password update if provided
    $password_hash = null;
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    if (!empty($password)) {
        if (strlen($password) < 6) {
            $errors[] = "Password must be at least 6 characters long";
        } elseif ($password !== $confirm_password) {
            $errors[] = "Passwords do not match";
        } else {
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
        }
    }
    
    if (empty($errors)) {
        try {
            // Start transaction
            $conn->begin_transaction();
            
            // Update basic student info
            if ($password_hash) {
                $update_sql = "UPDATE students SET 
                              first_name = ?, last_name = ?, email = ?, phone = ?, 
                              gender = ?, date_of_birth = ?, address = ?, 
                              parent_name = ?, parent_phone = ?, parent_email = ?,
                              password_hash = ?
                              WHERE student_id = ?";
                $stmt = $conn->prepare($update_sql);
                $stmt->bind_param("sssssssssssi", 
                    $first_name, $last_name, $email, $phone,
                    $gender, $date_of_birth, $address,
                    $parent_name, $parent_phone, $parent_email,
                    $password_hash, $student_id
                );
            } else {
                $update_sql = "UPDATE students SET 
                              first_name = ?, last_name = ?, email = ?, phone = ?, 
                              gender = ?, date_of_birth = ?, address = ?, 
                              parent_name = ?, parent_phone = ?, parent_email = ?
                              WHERE student_id = ?";
                $stmt = $conn->prepare($update_sql);
                $stmt->bind_param("ssssssssssi", 
                    $first_name, $last_name, $email, $phone,
                    $gender, $date_of_birth, $address,
                    $parent_name, $parent_phone, $parent_email,
                    $student_id
                );
            }
            
            if (!$stmt->execute()) {
                throw new Exception("Error updating student: " . $stmt->error);
            }
            
            // Handle profile picture upload
            if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] != 4) {
                // Try multiple upload directories
                $upload_dirs = [
                    '../uploads/students/profile_pictures/',
                    'uploads/students/profile_pictures/',
                    dirname(__FILE__) . '/../uploads/students/profile_pictures/',
                    dirname(__FILE__) . '/uploads/students/profile_pictures/',
                    '../../uploads/students/profile_pictures/',
                    '../uploads/students/',
                    'uploads/students/'
                ];
                
                $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/jpg'];
                $max_size = 2 * 1024 * 1024; // 2MB
                $file_type = $_FILES['profile_picture']['type'];
                $file_size = $_FILES['profile_picture']['size'];
                
                if (!in_array($file_type, $allowed_types)) {
                    throw new Exception("Invalid file type. Only JPG, PNG, and GIF are allowed.");
                }
                
                if ($file_size > $max_size) {
                    throw new Exception("File size too large. Maximum 2MB allowed.");
                }
                
                // Try to find a writable directory
                $upload_dir = null;
                foreach ($upload_dirs as $dir) {
                    if (!file_exists($dir)) {
                        // Try to create directory
                        if (@mkdir($dir, 0777, true)) {
                            $upload_dir = $dir;
                            break;
                        }
                    } else {
                        // Check if writable
                        if (is_writable($dir)) {
                            $upload_dir = $dir;
                            break;
                        }
                    }
                }
                
                if (!$upload_dir) {
                    throw new Exception("Cannot find a writable upload directory.");
                }
                
                // Get old picture to delete later
                $old_picture_sql = "SELECT profile_picture FROM students WHERE student_id = ?";
                $old_picture_stmt = $conn->prepare($old_picture_sql);
                $old_picture_stmt->bind_param("i", $student_id);
                $old_picture_stmt->execute();
                $old_picture_result = $old_picture_stmt->get_result();
                $old_picture_data = $old_picture_result->fetch_assoc();
                $old_picture = $old_picture_data['profile_picture'] ?? '';
                
                // Generate unique filename
                $timestamp = time();
                $file_extension = strtolower(pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION));
                $filename = "student_" . $student_id . "_" . $timestamp . "." . $file_extension;
                $filepath = $upload_dir . $filename;
                
                if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $filepath)) {
                    // Update profile picture in database
                    $update_pic_sql = "UPDATE students SET profile_picture = ? WHERE student_id = ?";
                    $update_pic_stmt = $conn->prepare($update_pic_sql);
                    $update_pic_stmt->bind_param("si", $filename, $student_id);
                    
                    if (!$update_pic_stmt->execute()) {
                        throw new Exception("Error updating profile picture");
                    }
                    
                    // Delete old picture if it exists and is not default
                    if ($old_picture && $old_picture != 'default.png') {
                        // Try to delete from all possible locations
                        foreach ($upload_dirs as $dir) {
                            $old_filepath = $dir . $old_picture;
                            if (file_exists($old_filepath)) {
                                @unlink($old_filepath);
                            }
                        }
                    }
                } else {
                    throw new Exception("Error uploading profile picture");
                }
            }
            
            // Handle document uploads
            if (!empty($_FILES['documents']['name'][0])) {
                $upload_dirs = [
                    '../uploads/students/documents/',
                    'uploads/students/documents/',
                    dirname(__FILE__) . '/../uploads/students/documents/',
                    dirname(__FILE__) . '/uploads/students/documents/',
                    '../../uploads/students/documents/'
                ];
                
                $max_size = 5 * 1024 * 1024; // 5MB
                $allowed_doc_types = [
                    'application/pdf',
                    'image/jpeg', 'image/png', 'image/gif',
                    'application/msword',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'application/vnd.ms-excel',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                ];
                
                // Try to find a writable directory
                $upload_dir = null;
                foreach ($upload_dirs as $dir) {
                    if (!file_exists($dir)) {
                        // Try to create directory
                        if (@mkdir($dir, 0777, true)) {
                            $upload_dir = $dir;
                            break;
                        }
                    } else {
                        // Check if writable
                        if (is_writable($dir)) {
                            $upload_dir = $dir;
                            break;
                        }
                    }
                }
                
                if (!$upload_dir) {
                    throw new Exception("Cannot find a writable upload directory for documents.");
                }
                
                foreach ($_FILES['documents']['name'] as $index => $name) {
                    if ($_FILES['documents']['error'][$index] == 0) {
                        $file_tmp = $_FILES['documents']['tmp_name'][$index];
                        $file_type = $_FILES['documents']['type'][$index];
                        $file_size = $_FILES['documents']['size'][$index];
                        
                        // Validate file
                        if (!in_array($file_type, $allowed_doc_types)) {
                            throw new Exception("Invalid document type for: " . $name);
                        }
                        
                        if ($file_size > $max_size) {
                            throw new Exception("File too large for: " . $name . ". Maximum 5MB allowed.");
                        }
                        
                        // Generate unique filename
                        $timestamp = time() . "_" . $index;
                        $file_extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                        $filename = "doc_" . $student_id . "_" . $timestamp . "." . $file_extension;
                        $filepath = $upload_dir . $filename;
                        
                        if (move_uploaded_file($file_tmp, $filepath)) {
                            // Insert document record
                            $doc_sql = "INSERT INTO student_documents 
                                       (student_id, document_type, document_name, file_path, file_size) 
                                       VALUES (?, ?, ?, ?, ?)";
                            $doc_stmt = $conn->prepare($doc_sql);
                            
                            // Determine document type from name or use generic
                            $doc_type = pathinfo($name, PATHINFO_FILENAME);
                            $doc_type = strlen($doc_type) > 50 ? substr($doc_type, 0, 50) : $doc_type;
                            
                            $doc_stmt->bind_param("isssi", $student_id, $doc_type, $name, $filename, $file_size);
                            
                            if (!$doc_stmt->execute()) {
                                throw new Exception("Error saving document record for: " . $name);
                            }
                        }
                    }
                }
            }
            
            // Commit transaction
            $conn->commit();
            
            $_SESSION['success'] = "Student updated successfully!";
            header("Location: view_student.php?id=" . $student_id);
            exit();
            
        } catch (Exception $e) {
            $conn->rollback();
            $errors[] = $e->getMessage();
        }
    }
}

// Get student data
$sql = "SELECT * FROM students WHERE student_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error'] = "Student not found!";
    header("Location: students.php");
    exit();
}

$student = $result->fetch_assoc();

// Get existing documents
$documents_sql = "SELECT * FROM student_documents WHERE student_id = ? ORDER BY uploaded_at DESC";
$documents_stmt = $conn->prepare($documents_sql);
$documents_stmt->bind_param("i", $student_id);
$documents_stmt->execute();
$documents_result = $documents_stmt->get_result();

// Determine profile picture URL
$current_picture = 'default.png';
if (!empty($student['profile_picture']) && $student['profile_picture'] != 'default.png') {
    $profile_paths = [
        '../../uploads/students/profile_pictures/' . $student['profile_picture'],
        '../../assets/uploads/students/profile_pictures/' . $student['profile_picture'],
        '../../uploads/' . $student['profile_picture'],
        '../../assets/uploads/' . $student['profile_picture'],
        '../uploads/students/profile_pictures/' . $student['profile_picture'],
        'uploads/students/profile_pictures/' . $student['profile_picture']
    ];
    
    foreach ($profile_paths as $path) {
        if (file_exists($path)) {
            $current_picture = $path;
            break;
        }
    }
} else {
    $current_picture = 'https://ui-avatars.com/api/?name=' . urlencode($student['first_name'] . '+' . $student['last_name']) . 
                      '&background=' . ($student['gender'] == 'Female' ? 'f8bbd0' : 'bbdefb') . '&color=333&size=400';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title; ?> - Greenfield School</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    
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
            --card-shadow: 0 4px 20px rgba(0,0,0,0.08);
        }
        
        body {
            font-family: 'Roboto', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            color: var(--dark-text);
        }
        
        .main-content {
            padding: 20px;
        }
        
        .page-header {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: var(--card-shadow);
            margin-bottom: 30px;
        }
        
        .card-custom {
            background: white;
            border-radius: 15px;
            box-shadow: var(--card-shadow);
            border: none;
            margin-bottom: 25px;
            transition: transform 0.3s ease;
        }
        
        .card-custom:hover {
            transform: translateY(-5px);
        }
        
        .card-header-custom {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: white;
            border-radius: 15px 15px 0 0 !important;
            padding: 20px 25px;
            border: none;
        }
        
        .form-label {
            font-weight: 600;
            color: var(--dark-text);
            margin-bottom: 8px;
        }
        
        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid #e0e0e0;
            padding: 12px 15px;
            transition: all 0.3s ease;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.25rem rgba(67, 97, 238, 0.25);
        }
        
        .btn-primary-custom {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .btn-primary-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(67, 97, 238, 0.3);
        }
        
        .profile-picture-container {
            text-align: center;
            padding: 20px;
        }
        
        .profile-picture {
            width: 200px;
            height: 200px;
            border-radius: 50%;
            object-fit: cover;
            border: 5px solid white;
            box-shadow: 0 5px 20px rgba(0,0,0,0.2);
            margin-bottom: 20px;
        }
        
        .file-upload-wrapper {
            position: relative;
            overflow: hidden;
            display: inline-block;
        }
        
        .file-upload-btn {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: white;
            padding: 10px 25px;
            border-radius: 8px;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .file-upload-btn:hover {
            background: linear-gradient(135deg, var(--accent-color), var(--primary-color));
        }
        
        .file-upload-input {
            position: absolute;
            left: 0;
            top: 0;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }
        
        .document-card {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 10px;
            border-left: 4px solid var(--primary-color);
        }
        
        .alert-custom {
            border-radius: 10px;
            border: none;
            box-shadow: 0 3px 15px rgba(0,0,0,0.1);
        }
        
        .required-field::after {
            content: " *";
            color: #dc3545;
        }
        
        .info-box {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            border-left: 4px solid var(--primary-color);
        }
        
        .info-label {
            font-size: 0.85rem;
            color: var(--light-text);
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 5px;
        }
        
        .info-value {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--dark-text);
        }
        
        .badge-status {
            font-size: 0.8rem;
            padding: 5px 12px;
            border-radius: 20px;
        }
        
        @media (max-width: 768px) {
            .profile-picture {
                width: 150px;
                height: 150px;
            }
            
            .main-content {
                padding: 15px;
            }
        }
        
        .tab-content {
            padding: 20px;
            background: white;
            border-radius: 0 0 15px 15px;
        }
        
        .nav-tabs-custom {
            border-bottom: 2px solid #dee2e6;
        }
        
        .nav-tabs-custom .nav-link {
            border: none;
            border-radius: 10px 10px 0 0;
            padding: 12px 25px;
            margin-right: 5px;
            color: var(--light-text);
            font-weight: 500;
            background: #f8f9fa;
        }
        
        .nav-tabs-custom .nav-link.active {
            background: white;
            color: var(--primary-color);
            border-bottom: 3px solid var(--primary-color);
        }
    </style>
</head>
<body>
    <!-- Include Header -->
    <?php include '../includes/header.php'; ?>
    <?php include '../includes/navbar.php'; ?>

    <div class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="h3 mb-0">
                        <i class="fas fa-user-edit me-2"></i>
                        Edit Student: <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>
                    </h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                            <li class="breadcrumb-item"><a href="students.php">Students</a></li>
                            <li class="breadcrumb-item"><a href="view_student.php?id=<?php echo $student_id; ?>"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></a></li>
                            <li class="breadcrumb-item active">Edit</li>
                        </ol>
                    </nav>
                </div>
                <div class="col-md-4 text-end">
                    <a href="view_student.php?id=<?php echo $student_id; ?>" class="btn btn-secondary btn-lg">
                        <i class="fas fa-arrow-left me-2"></i>Back to Details
                    </a>
                </div>
            </div>
        </div>

        <!-- Error Messages -->
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger alert-custom alert-dismissible fade show" role="alert">
                <div class="d-flex align-items-center">
                    <i class="fas fa-exclamation-triangle fa-2x me-3"></i>
                    <div>
                        <h5 class="mb-1">Please fix the following errors:</h5>
                        <ul class="mb-0">
                            <?php foreach ($errors as $error): ?>
                                <li><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <form method="POST" action="" enctype="multipart/form-data" id="editStudentForm">
            <div class="row">
                <!-- Left Column - Forms -->
                <div class="col-lg-8">
                    <!-- Navigation Tabs -->
                    <ul class="nav nav-tabs nav-tabs-custom mb-4" id="editStudentTab" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="personal-tab" data-bs-toggle="tab" 
                                    data-bs-target="#personal" type="button" role="tab">
                                <i class="fas fa-user me-2"></i>Personal Info
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="parents-tab" data-bs-toggle="tab" 
                                    data-bs-target="#parents" type="button" role="tab">
                                <i class="fas fa-users me-2"></i>Parents Info
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="security-tab" data-bs-toggle="tab" 
                                    data-bs-target="#security" type="button" role="tab">
                                <i class="fas fa-lock me-2"></i>Security
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="documents-tab" data-bs-toggle="tab" 
                                    data-bs-target="#documents" type="button" role="tab">
                                <i class="fas fa-file-alt me-2"></i>Documents
                            </button>
                        </li>
                    </ul>

                    <!-- Tab Content -->
                    <div class="tab-content" id="editStudentTabContent">
                        <!-- Personal Information Tab -->
                        <div class="tab-pane fade show active" id="personal" role="tabpanel">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="first_name" class="form-label required-field">First Name</label>
                                    <input type="text" class="form-control" id="first_name" name="first_name" 
                                           value="<?php echo htmlspecialchars($student['first_name']); ?>" required>
                                    <div class="invalid-feedback">Please enter first name</div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="last_name" class="form-label required-field">Last Name</label>
                                    <input type="text" class="form-control" id="last_name" name="last_name" 
                                           value="<?php echo htmlspecialchars($student['last_name']); ?>" required>
                                    <div class="invalid-feedback">Please enter last name</div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="email" class="form-label required-field">Email Address</label>
                                    <input type="email" class="form-control" id="email" name="email" 
                                           value="<?php echo htmlspecialchars($student['email']); ?>" required>
                                    <div class="invalid-feedback">Please enter a valid email</div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="phone" class="form-label">Phone Number</label>
                                    <input type="tel" class="form-control" id="phone" name="phone" 
                                           value="<?php echo htmlspecialchars($student['phone'] ?? ''); ?>"
                                           pattern="[0-9+\s\-\(\)]{10,}">
                                    <div class="invalid-feedback">Please enter a valid phone number</div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="gender" class="form-label required-field">Gender</label>
                                    <select class="form-select" id="gender" name="gender" required>
                                        <option value="">Select Gender</option>
                                        <option value="Male" <?php echo ($student['gender'] == 'Male') ? 'selected' : ''; ?>>Male</option>
                                        <option value="Female" <?php echo ($student['gender'] == 'Female') ? 'selected' : ''; ?>>Female</option>
                                        <option value="Other" <?php echo ($student['gender'] == 'Other') ? 'selected' : ''; ?>>Other</option>
                                    </select>
                                    <div class="invalid-feedback">Please select gender</div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="date_of_birth" class="form-label">Date of Birth</label>
                                    <input type="date" class="form-control" id="date_of_birth" name="date_of_birth" 
                                           value="<?php echo $student['date_of_birth'] ? date('Y-m-d', strtotime($student['date_of_birth'])) : ''; ?>"
                                           max="<?php echo date('Y-m-d'); ?>">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="address" class="form-label">Address</label>
                                <textarea class="form-control" id="address" name="address" rows="3"><?php echo htmlspecialchars($student['address'] ?? ''); ?></textarea>
                            </div>
                        </div>

                        <!-- Parents Information Tab -->
                        <div class="tab-pane fade" id="parents" role="tabpanel">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="parent_name" class="form-label">Parent/Guardian Name</label>
                                    <input type="text" class="form-control" id="parent_name" name="parent_name" 
                                           value="<?php echo htmlspecialchars($student['parent_name'] ?? ''); ?>">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="parent_phone" class="form-label">Parent Phone</label>
                                    <input type="tel" class="form-control" id="parent_phone" name="parent_phone" 
                                           value="<?php echo htmlspecialchars($student['parent_phone'] ?? ''); ?>"
                                           pattern="[0-9+\s\-\(\)]{10,}">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="parent_email" class="form-label">Parent Email</label>
                                <input type="email" class="form-control" id="parent_email" name="parent_email" 
                                       value="<?php echo htmlspecialchars($student['parent_email'] ?? ''); ?>">
                            </div>
                        </div>

                        <!-- Security Tab -->
                        <div class="tab-pane fade" id="security" role="tabpanel">
                            <div class="alert alert-info alert-custom">
                                <i class="fas fa-info-circle me-2"></i>
                                <strong>Note:</strong> Leave password fields blank to keep current password
                            </div>
                            
                            <div class="mb-3">
                                <label for="password" class="form-label">New Password</label>
                                <input type="password" class="form-control" id="password" name="password" 
                                       minlength="6"
                                       placeholder="Enter new password (minimum 6 characters)">
                                <div class="form-text">Password must be at least 6 characters long</div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="confirm_password" class="form-label">Confirm New Password</label>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                                       placeholder="Confirm new password">
                                <div class="invalid-feedback" id="password-error">Passwords do not match</div>
                            </div>
                        </div>

                        <!-- Documents Tab -->
                        <div class="tab-pane fade" id="documents" role="tabpanel">
                            <!-- Existing Documents -->
                            <?php if ($documents_result->num_rows > 0): ?>
                                <div class="mb-4">
                                    <h6 class="mb-3">Existing Documents</h6>
                                    <div class="row">
                                        <?php while ($doc = $documents_result->fetch_assoc()): 
                                            $file_extension = strtolower(pathinfo($doc['document_name'], PATHINFO_EXTENSION));
                                            $icon_class = 'fa-file';
                                            $bg_class = 'bg-secondary';
                                            
                                            if ($file_extension == 'pdf') {
                                                $icon_class = 'fa-file-pdf';
                                                $bg_class = 'bg-danger';
                                            } elseif (in_array($file_extension, ['jpg', 'jpeg', 'png', 'gif'])) {
                                                $icon_class = 'fa-file-image';
                                                $bg_class = 'bg-success';
                                            } elseif (in_array($file_extension, ['doc', 'docx'])) {
                                                $icon_class = 'fa-file-word';
                                                $bg_class = 'bg-primary';
                                            } elseif (in_array($file_extension, ['xls', 'xlsx'])) {
                                                $icon_class = 'fa-file-excel';
                                                $bg_class = 'bg-success';
                                            }
                                        ?>
                                            <div class="col-md-4 mb-3">
                                                <div class="document-card">
                                                    <div class="d-flex align-items-center mb-2">
                                                        <div class="<?php echo $bg_class; ?> text-white rounded-circle p-2 me-3">
                                                            <i class="fas <?php echo $icon_class; ?>"></i>
                                                        </div>
                                                        <div class="flex-grow-1">
                                                            <h6 class="mb-0 text-truncate" title="<?php echo htmlspecialchars($doc['document_name']); ?>">
                                                                <?php echo htmlspecialchars($doc['document_name']); ?>
                                                            </h6>
                                                            <small class="text-muted">
                                                                <?php echo date('M d, Y', strtotime($doc['uploaded_at'])); ?>
                                                            </small>
                                                        </div>
                                                    </div>
                                                    <div class="d-flex justify-content-between">
                                                        <small class="text-muted">
                                                            <?php echo round($doc['file_size'] / 1024, 2); ?> KB
                                                        </small>
                                                        <a href="../../uploads/students/documents/<?php echo basename($doc['file_path']); ?>" 
                                                           target="_blank" class="btn btn-sm btn-outline-primary">
                                                            <i class="fas fa-download"></i>
                                                        </a>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endwhile; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- Upload New Documents -->
                            <div class="mb-3">
                                <label for="documents" class="form-label">Upload New Documents</label>
                                <div class="file-upload-wrapper">
                                    <button type="button" class="file-upload-btn w-100">
                                        <i class="fas fa-cloud-upload-alt me-2"></i>Choose Files
                                    </button>
                                    <input type="file" class="file-upload-input" id="documents" name="documents[]" multiple
                                           accept=".pdf,.jpg,.jpeg,.png,.gif,.doc,.docx,.xls,.xlsx">
                                </div>
                                <div class="form-text">
                                    Max file size: 5MB each. Supported: PDF, JPG, PNG, GIF, DOC, DOCX, XLS, XLSX
                                </div>
                                <div id="fileList" class="mt-3"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column - Profile Picture and Info -->
                <div class="col-lg-4">
                    <!-- Profile Picture Card -->
                    <div class="card-custom">
                        <div class="card-header-custom text-center">
                            <h5 class="mb-0">Profile Picture</h5>
                        </div>
                        <div class="profile-picture-container">
                            <img id="profilePreview" src="<?php echo $current_picture; ?>" 
                                 alt="Profile Picture" class="profile-picture">
                            
                            <div class="file-upload-wrapper">
                                <button type="button" class="file-upload-btn">
                                    <i class="fas fa-camera me-2"></i>Change Photo
                                </button>
                                <input type="file" class="file-upload-input" id="profile_picture" name="profile_picture" 
                                       accept="image/*" onchange="previewImage(this)">
                            </div>
                            <div class="form-text mt-2">
                                JPG, PNG, GIF up to 2MB
                            </div>
                        </div>
                    </div>

                    <!-- Student Information Card -->
                    <div class="card-custom">
                        <div class="card-header-custom">
                            <h5 class="mb-0">System Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="info-box">
                                <div class="info-label">Student Code</div>
                                <div class="info-value">
                                    <i class="fas fa-id-card me-2 text-primary"></i>
                                    <?php echo htmlspecialchars($student['student_code']); ?>
                                </div>
                            </div>
                            
                            <div class="info-box">
                                <div class="info-label">Admission Date</div>
                                <div class="info-value">
                                    <i class="fas fa-calendar-alt me-2 text-primary"></i>
                                    <?php echo date('M d, Y', strtotime($student['admission_date'])); ?>
                                </div>
                            </div>
                            
                            <div class="info-box">
                                <div class="info-label">Account Created</div>
                                <div class="info-value">
                                    <i class="fas fa-clock me-2 text-primary"></i>
                                    <?php echo date('M d, Y H:i', strtotime($student['created_at'])); ?>
                                </div>
                            </div>
                            
                            <div class="info-box">
                                <div class="info-label">Account Status</div>
                                <div class="info-value">
                                    <span class="badge badge-status bg-success">
                                        <i class="fas fa-check-circle me-1"></i> Active
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Action Buttons Card -->
                    <div class="card-custom">
                        <div class="card-body">
                            <button type="submit" class="btn btn-primary-custom w-100 mb-3">
                                <i class="fas fa-save me-2"></i>Update Student
                            </button>
                            <a href="view_student.php?id=<?php echo $student_id; ?>" class="btn btn-outline-secondary w-100">
                                <i class="fas fa-times me-2"></i>Cancel
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- Bootstrap Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Form validation
        (function() {
            'use strict';
            
            const form = document.getElementById('editStudentForm');
            const password = document.getElementById('password');
            const confirmPassword = document.getElementById('confirm_password');
            const passwordError = document.getElementById('password-error');
            
            // Password matching validation
            function validatePassword() {
                if (password.value && confirmPassword.value && password.value !== confirmPassword.value) {
                    confirmPassword.classList.add('is-invalid');
                    passwordError.style.display = 'block';
                    return false;
                } else {
                    confirmPassword.classList.remove('is-invalid');
                    passwordError.style.display = 'none';
                    return true;
                }
            }
            
            password.addEventListener('input', validatePassword);
            confirmPassword.addEventListener('input', validatePassword);
            
            // Form submission validation
            form.addEventListener('submit', function(event) {
                if (!form.checkValidity()) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                
                if (!validatePassword()) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                
                form.classList.add('was-validated');
            }, false);
        })();
        
        // Profile picture preview
        function previewImage(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    document.getElementById('profilePreview').src = e.target.result;
                }
                
                reader.readAsDataURL(input.files[0]);
            }
        }
        
        // File list display for multiple file upload
        document.getElementById('documents').addEventListener('change', function(e) {
            const fileList = document.getElementById('fileList');
            fileList.innerHTML = '';
            
            if (this.files.length > 0) {
                const list = document.createElement('div');
                list.className = 'list-group';
                
                Array.from(this.files).forEach((file, index) => {
                    const item = document.createElement('div');
                    item.className = 'list-group-item list-group-item-action';
                    item.innerHTML = `
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <i class="fas fa-file me-2"></i>
                                <span>${file.name}</span>
                            </div>
                            <small class="text-muted">${(file.size / 1024).toFixed(2)} KB</small>
                        </div>
                    `;
                    list.appendChild(item);
                });
                
                fileList.appendChild(list);
            }
        });
        
        // Initialize tooltips
        const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]');
        const tooltipList = [...tooltipTriggerList].map(tooltipTriggerEl => new bootstrap.Tooltip(tooltipTriggerEl));
    </script>
</body>
</html>
<?php 
// Close database connection
$conn->close();
?>