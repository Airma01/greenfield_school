<?php
// admin/add_student.php - ENHANCED WITH 3 DOCUMENT FIELDS AND BETTER UI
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
$use_default_password = true;

// Define document types for better organization
$document_types = [
    'birth_certificate' => 'Birth Certificate',
    'report_card' => 'Previous Report Card',
    'transfer_letter' => 'Transfer Letter',
    'photo_id' => 'Photo ID',
    'medical_form' => 'Medical Form',
    'recommendation' => 'Recommendation Letter',
    'other' => 'Other Document'
];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Get form data
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    
    // Generate email
    $first_name_lower = strtolower(preg_replace('/[^a-zA-Z]/', '', $first_name));
    $email = $first_name_lower . '@greenfield.edu.et';
    
    if (!empty($_POST['email'])) {
        $custom_email = trim($_POST['email'] ?? '');
        if (filter_var($custom_email, FILTER_VALIDATE_EMAIL)) {
            $email = $custom_email;
        }
    }
    
    $phone = trim($_POST['phone'] ?? '');
    $gender = $_POST['gender'] ?? '';
    $date_of_birth = $_POST['date_of_birth'] ?? '';
    $address = trim($_POST['address'] ?? '');
    $parent_name = trim($_POST['parent_name'] ?? '');
    $parent_phone = trim($_POST['parent_phone'] ?? '');
    $parent_email = trim($_POST['parent_email'] ?? '');
    $admission_date = $_POST['admission_date'] ?? date('Y-m-d');
    
    // Get document types from form
    $document1_type = $_POST['document1_type'] ?? '';
    $document2_type = $_POST['document2_type'] ?? '';
    $document3_type = $_POST['document3_type'] ?? '';
    
    // Password handling
    $use_default_password = isset($_POST['use_default_password']) ? true : false;
    $password = '';
    $confirm_password = '';
    
    if (!$use_default_password) {
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
    }
    
    // Basic validation
    $errors = [];
    
    if (empty($first_name)) $errors[] = "First name is required";
    if (empty($last_name)) $errors[] = "Last name is required";
    if (empty($gender)) $errors[] = "Gender is required";
    if (empty($admission_date)) $errors[] = "Admission date is required";
    
    if (!$use_default_password) {
        if (strlen($password) < 6) {
            $errors[] = "Password must be at least 6 characters long";
        } elseif ($password !== $confirm_password) {
            $errors[] = "Passwords do not match";
        }
    }
    
    if ($parent_email && !filter_var($parent_email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid parent email format";
    }
    
    // Check if email already exists
    if (empty($errors)) {
        $check_email_sql = "SELECT student_id FROM students WHERE email = ?";
        $check_email_stmt = $conn->prepare($check_email_sql);
        $check_email_stmt->bind_param("s", $email);
        $check_email_stmt->execute();
        $check_email_result = $check_email_stmt->get_result();
        
        if ($check_email_result->num_rows > 0) {
            $errors[] = "Email already exists!";
        }
    }
    
    if (empty($errors)) {
        // ============================================
        // UPLOAD LOGIC FOR PROFILE PICTURE
        // ============================================
        $profile_picture = 'default.png';
        $profile_picture_uploaded = false;
        
        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] != 4) {
            $upload_dirs = [
                '../uploads/students/profile_pictures/',
                'uploads/students/profile_pictures/',
                dirname(__FILE__) . '/../uploads/students/profile_pictures/'
            ];
            
            $upload_success = false;
            $upload_dir = '';
            
            // Find a writable directory
            foreach ($upload_dirs as $dir) {
                if (!strpos($dir, dirname(__FILE__)) && !file_exists($dir)) {
                    $absolute_dir = dirname(__FILE__) . '/' . $dir;
                } else {
                    $absolute_dir = $dir;
                }
                
                if (!is_dir($absolute_dir)) {
                    @mkdir($absolute_dir, 0777, true);
                }
                
                if (is_dir($absolute_dir) && is_writable($absolute_dir)) {
                    $upload_dir = $absolute_dir;
                    break;
                }
            }
            
            if (empty($upload_dir)) {
                $script_dir = dirname(__FILE__);
                $upload_dir = $script_dir . '/../uploads/students/profile_pictures/';
                @mkdir($upload_dir, 0777, true);
            }
            
            $file_name = $_FILES['profile_picture']['name'];
            $file_tmp = $_FILES['profile_picture']['tmp_name'];
            $file_size = $_FILES['profile_picture']['size'];
            $file_error = $_FILES['profile_picture']['error'];
            
            if ($file_error === UPLOAD_ERR_OK) {
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                
                if (!in_array($file_ext, $allowed_extensions)) {
                    $errors[] = "Only JPG, JPEG, PNG, and GIF files are allowed for profile picture.";
                } elseif ($file_size > 2 * 1024 * 1024) {
                    $errors[] = "Profile picture must be less than 2MB.";
                } else {
                    $unique_name = 'student_' . time() . '_' . uniqid() . '.' . $file_ext;
                    $destination = $upload_dir . $unique_name;
                    
                    if (move_uploaded_file($file_tmp, $destination)) {
                        $profile_picture = $unique_name;
                        $profile_picture_uploaded = true;
                    } else {
                        $errors[] = "Failed to upload profile picture. Please check file permissions.";
                    }
                }
            } else if ($file_error != UPLOAD_ERR_NO_FILE) {
                $upload_errors = [
                    UPLOAD_ERR_INI_SIZE => 'Profile picture is too large (server limit).',
                    UPLOAD_ERR_FORM_SIZE => 'Profile picture is too large (form limit).',
                    UPLOAD_ERR_PARTIAL => 'Profile picture was only partially uploaded.',
                    UPLOAD_ERR_NO_FILE => 'No profile picture was uploaded.',
                    UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder.',
                    UPLOAD_ERR_CANT_WRITE => 'Failed to write profile picture to disk.',
                    UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the file upload.'
                ];
                $errors[] = $upload_errors[$file_error] ?? 'Unknown upload error for profile picture.';
            }
        }
        
        // ============================================
        // ENHANCED UPLOAD LOGIC FOR 3 DOCUMENT FIELDS
        // ============================================
        $uploaded_documents = [];
        
        // Process each document field separately
        $document_fields = [
            'document1' => ['type' => $document1_type, 'file' => 'document1_file'],
            'document2' => ['type' => $document2_type, 'file' => 'document2_file'],
            'document3' => ['type' => $document3_type, 'file' => 'document3_file']
        ];
        
        foreach ($document_fields as $doc_key => $doc_info) {
            $doc_type = $doc_info['type'];
            $file_field = $doc_info['file'];
            
            // Check if document was uploaded
            if (!empty($doc_type) && isset($_FILES[$file_field]) && $_FILES[$file_field]['error'] != 4) {
                
                // Try multiple upload directories for documents
                $doc_upload_dirs = [
                    '../uploads/students/documents/',
                    'uploads/students/documents/',
                    dirname(__FILE__) . '/../uploads/students/documents/'
                ];
                
                $doc_upload_dir = '';
                
                // Find a writable directory for documents
                foreach ($doc_upload_dirs as $dir) {
                    if (!strpos($dir, dirname(__FILE__)) && !file_exists($dir)) {
                        $absolute_dir = dirname(__FILE__) . '/' . $dir;
                    } else {
                        $absolute_dir = $dir;
                    }
                    
                    if (!is_dir($absolute_dir)) {
                        @mkdir($absolute_dir, 0777, true);
                    }
                    
                    if (is_dir($absolute_dir) && is_writable($absolute_dir)) {
                        $doc_upload_dir = $absolute_dir;
                        break;
                    }
                }
                
                if (empty($doc_upload_dir)) {
                    $script_dir = dirname(__FILE__);
                    $doc_upload_dir = $script_dir . '/../uploads/students/documents/';
                    @mkdir($doc_upload_dir, 0777, true);
                }
                
                if (empty($errors) && !empty($doc_upload_dir)) {
                    $allowed_doc_types = [
                        'application/pdf',
                        'image/jpeg', 'image/jpg', 'image/png', 'image/gif',
                        'application/msword',
                        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'application/vnd.ms-excel',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                    ];
                    $max_size = 5 * 1024 * 1024; // 5MB
                    
                    $file_name = $_FILES[$file_field]['name'];
                    $file_tmp = $_FILES[$file_field]['tmp_name'];
                    $file_type = $_FILES[$file_field]['type'];
                    $file_size = $_FILES[$file_field]['size'];
                    $file_error = $_FILES[$file_field]['error'];
                    
                    if ($file_error == 0) {
                        // Validate file type
                        if (!in_array($file_type, $allowed_doc_types)) {
                            $errors[] = "Invalid document type for: " . $file_name . " (Type: " . $file_type . ")";
                            break;
                        }
                        
                        // Validate file size
                        if ($file_size > $max_size) {
                            $errors[] = "Document '" . $file_name . "' is too large. Maximum 5MB allowed.";
                            break;
                        }
                        
                        // Generate unique filename
                        $timestamp = time();
                        $file_extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                        $filename = "doc_" . $timestamp . "_" . uniqid() . "." . $file_extension;
                        $filepath = $doc_upload_dir . $filename;
                        
                        // Move uploaded file
                        if (move_uploaded_file($file_tmp, $filepath)) {
                            $uploaded_documents[] = [
                                'name' => $file_name,
                                'filename' => $filename,
                                'type' => $doc_type,
                                'size' => $file_size,
                                'mime_type' => $file_type
                            ];
                        } else {
                            $errors[] = "Error uploading document: " . $file_name;
                            break;
                        }
                    } else if ($file_error != UPLOAD_ERR_NO_FILE) {
                        $upload_errors = [
                            UPLOAD_ERR_INI_SIZE => 'Document is too large (server limit).',
                            UPLOAD_ERR_FORM_SIZE => 'Document is too large (form limit).',
                            UPLOAD_ERR_PARTIAL => 'Document was only partially uploaded.',
                            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder.',
                            UPLOAD_ERR_CANT_WRITE => 'Failed to write document to disk.',
                            UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the file upload.'
                        ];
                        $errors[] = $upload_errors[$file_error] ?? 'Unknown upload error for document: ' . $file_name;
                    }
                } else {
                    $errors[] = "No writable directory found for documents.";
                }
            }
        }
        
        if (empty($errors)) {
            try {
                // Start transaction
                $conn->begin_transaction();
                
                // Set password
                $password_to_hash = $use_default_password ? '1234' : $password;
                $password_hash = password_hash($password_to_hash, PASSWORD_DEFAULT);
                
                // Insert student
                $insert_sql = "INSERT INTO students 
                              (first_name, last_name, email, phone, gender, date_of_birth, 
                               address, parent_name, parent_phone, parent_email, 
                               admission_date, password_hash, profile_picture) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                
                $stmt = $conn->prepare($insert_sql);
                $stmt->bind_param("sssssssssssss", 
                    $first_name, $last_name, $email, $phone,
                    $gender, $date_of_birth, $address,
                    $parent_name, $parent_phone, $parent_email,
                    $admission_date, $password_hash, $profile_picture
                );
                
                if (!$stmt->execute()) {
                    throw new Exception("Error adding student: " . $stmt->error);
                }
                
                $student_id = $stmt->insert_id;
                
                // Insert documents
                if (!empty($uploaded_documents)) {
                    foreach ($uploaded_documents as $document) {
                        $doc_sql = "INSERT INTO student_documents 
                                   (student_id, document_type, document_name, file_path, file_size, uploaded_at) 
                                   VALUES (?, ?, ?, ?, ?, NOW())";
                        $doc_stmt = $conn->prepare($doc_sql);
                        
                        $doc_stmt->bind_param("isssi", 
                            $student_id, 
                            $document['type'], 
                            $document['name'], 
                            $document['filename'], 
                            $document['size']
                        );
                        
                        if (!$doc_stmt->execute()) {
                            throw new Exception("Error saving document record for: " . $document['name']);
                        }
                    }
                }
                
                // Commit transaction
                $conn->commit();
                
                // Get student code
                $code_sql = "SELECT student_code FROM students WHERE student_id = ?";
                $code_stmt = $conn->prepare($code_sql);
                $code_stmt->bind_param("i", $student_id);
                $code_stmt->execute();
                $code_result = $code_stmt->get_result();
                $student_data = $code_result->fetch_assoc();
                
                // Prepare success message
                $default_password_note = $use_default_password ? 
                    "<strong>Default Password:</strong> 1234<br>" : 
                    "<strong>Custom Password:</strong> Set by admin<br>";
                
                $profile_pic_note = $profile_picture_uploaded ? 
                    "<strong>Profile Picture:</strong> Uploaded successfully<br>" : 
                    "<strong>Profile Picture:</strong> Using default image<br>";
                
                $documents_note = '';
                if (!empty($uploaded_documents)) {
                    $doc_count = count($uploaded_documents);
                    $doc_list = [];
                    foreach ($uploaded_documents as $doc) {
                        $doc_list[] = htmlspecialchars($doc['type']) . " (" . strtoupper(pathinfo($doc['name'], PATHINFO_EXTENSION)) . ")";
                    }
                    $documents_note = "<strong>Documents Uploaded:</strong> $doc_count file(s)<br>" . 
                                     implode("<br>", array_map(function($item) {
                                         return "&nbsp;&nbsp;&nbsp;&nbsp;• " . $item;
                                     }, $doc_list)) . "<br>";
                }
                
                $success = "
                <div class='success-summary'>
                    <h5 class='mb-3'><i class='fas fa-check-circle text-success me-2'></i>Student Added Successfully!</h5>
                    <div class='row'>
                        <div class='col-md-6'>
                            <div class='info-card mb-3'>
                                <h6>Student Details</h6>
                                <p class='mb-1'><strong>Name:</strong> " . htmlspecialchars($first_name . ' ' . $last_name) . "</p>
                                <p class='mb-1'><strong>Student Code:</strong> " . ($student_data['student_code'] ?? 'N/A') . "</p>
                                <p class='mb-1'><strong>Email:</strong> " . htmlspecialchars($email) . "</p>
                            </div>
                        </div>
                        <div class='col-md-6'>
                            <div class='info-card mb-3'>
                                <h6>Login Information</h6>
                                " . $default_password_note . "
                                <p><small class='text-muted'>Student can change password after first login</small></p>
                            </div>
                        </div>
                    </div>
                    <div class='row'>
                        <div class='col-md-6'>
                            <div class='info-card'>
                                <h6>Upload Summary</h6>
                                " . $profile_pic_note . "
                                " . $documents_note . "
                            </div>
                        </div>
                    </div>
                </div>";
                
                // Reset form
                $use_default_password = true;
                $_POST = [];
                
            } catch (Exception $e) {
                $conn->rollback();
                $error = $e->getMessage();
            }
        } else {
            $error = implode("<br>", $errors);
        }
    } else {
        $error = implode("<br>", $errors);
    }
}

// Get statistics
$total_students = 0;
$active_students = 0;
$new_students_today = 0;

$stats_sql = "SELECT 
    (SELECT COUNT(*) FROM students) as total,
    (SELECT COUNT(*) FROM students WHERE is_active = 1) as active,
    (SELECT COUNT(*) FROM students WHERE DATE(created_at) = CURDATE()) as new_today";

$stats_stmt = $conn->prepare($stats_sql);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();

if ($stats_result->num_rows > 0) {
    $stats = $stats_result->fetch_assoc();
    $total_students = $stats['total'];
    $active_students = $stats['active'];
    $new_students_today = $stats['new_today'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Student - Greenfield School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #4361ee;
            --secondary-color: #3a0ca3;
            --success-color: #4cc9f0;
            --warning-color: #f72585;
            --light-bg: #f8f9fa;
            --card-shadow: 0 4px 20px rgba(0,0,0,0.08);
            --hover-shadow: 0 8px 30px rgba(0,0,0,0.12);
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            color: #333;
        }
        
        .main-content {
            padding: 25px;
            max-width: 1400px;
            margin: 0 auto;
        }
        
        .page-header {
            background: white;
            border-radius: 18px;
            padding: 30px;
            box-shadow: var(--card-shadow);
            margin-bottom: 35px;
            border-left: 6px solid var(--primary-color);
        }
        
        .card-custom {
            background: white;
            border-radius: 18px;
            box-shadow: var(--card-shadow);
            border: none;
            margin-bottom: 30px;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            overflow: hidden;
        }
        
        .card-custom:hover {
            transform: translateY(-5px);
            box-shadow: var(--hover-shadow);
        }
        
        .card-header-custom {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            border-radius: 18px 18px 0 0 !important;
            padding: 22px 30px;
            border: none;
            font-weight: 600;
            font-size: 1.1rem;
        }
        
        .card-body {
            padding: 30px;
        }
        
        .form-control, .form-select {
            border-radius: 12px;
            border: 2px solid #e0e0e0;
            padding: 14px 18px;
            font-size: 15px;
            transition: all 0.3s ease;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.3rem rgba(67, 97, 238, 0.15);
        }
        
        .form-label {
            font-weight: 600;
            margin-bottom: 10px;
            color: #444;
            font-size: 15px;
        }
        
        .btn-primary-custom {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            border: none;
            padding: 14px 35px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 16px;
            transition: all 0.3s ease;
        }
        
        .btn-primary-custom:hover {
            transform: translateY(-3px);
            box-shadow: 0 7px 25px rgba(67, 97, 238, 0.3);
        }
        
        .file-upload-wrapper {
            position: relative;
            overflow: hidden;
            display: inline-block;
            width: 100%;
        }
        
        .file-upload-btn {
            background: linear-gradient(135deg, #6c757d, #495057);
            color: white;
            padding: 14px 25px;
            border-radius: 12px;
            border: none;
            cursor: pointer;
            width: 100%;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .file-upload-btn:hover {
            background: linear-gradient(135deg, #495057, #343a40);
            transform: translateY(-2px);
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
        
        .stats-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            text-align: center;
            box-shadow: var(--card-shadow);
            height: 100%;
            border-top: 5px solid var(--primary-color);
            transition: transform 0.3s ease;
        }
        
        .stats-card:hover {
            transform: translateY(-5px);
        }
        
        .stats-icon {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            margin: 0 auto 20px;
            color: white;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .stats-icon-1 { background: linear-gradient(135deg, #4361ee 0%, #3a0ca3 100%); }
        .stats-icon-2 { background: linear-gradient(135deg, #4cc9f0 0%, #4895ef 100%); }
        .stats-icon-3 { background: linear-gradient(135deg, #f72585 0%, #b5179e 100%); }
        
        .preview-container {
            margin-top: 20px;
            text-align: center;
        }
        
        .preview-image {
            width: 220px;
            height: 220px;
            border-radius: 15px;
            border: 3px solid #dee2e6;
            object-fit: cover;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .document-card {
            background: #f8fafc;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            border-left: 5px solid var(--primary-color);
            transition: all 0.3s ease;
        }
        
        .document-card:hover {
            background: #f1f5f9;
            transform: translateX(5px);
        }
        
        .document-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            background: linear-gradient(135deg, #e3f2fd, #bbdefb);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            color: var(--primary-color);
            margin-right: 15px;
        }
        
        .document-list-item {
            background: white;
            border-radius: 10px;
            padding: 12px 15px;
            margin-bottom: 10px;
            border: 1px solid #e9ecef;
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: all 0.3s ease;
        }
        
        .document-list-item:hover {
            border-color: var(--primary-color);
            box-shadow: 0 3px 10px rgba(67, 97, 238, 0.1);
        }
        
        .required-field::after {
            content: " *";
            color: #dc3545;
            font-weight: bold;
        }
        
        .success-summary {
            background: white;
            border-radius: 18px;
            padding: 30px;
            box-shadow: var(--card-shadow);
            border-left: 6px solid #28a745;
        }
        
        .info-card {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            border: 1px solid #e9ecef;
        }
        
        .progress-circle {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: conic-gradient(var(--primary-color) 75%, #e9ecef 0);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
        }
        
        .progress-inner {
            width: 90px;
            height: 90px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 24px;
            color: var(--primary-color);
        }
        
        .section-title {
            color: var(--primary-color);
            font-weight: 600;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f0f0f0;
            font-size: 1.3rem;
        }
        
        .step-indicator {
            display: flex;
            align-items: center;
            margin-bottom: 30px;
        }
        
        .step {
            flex: 1;
            text-align: center;
            position: relative;
        }
        
        .step-number {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #e9ecef;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 10px;
            font-weight: bold;
            color: #6c757d;
        }
        
        .step.active .step-number {
            background: var(--primary-color);
            color: white;
        }
        
        .step:not(:last-child)::after {
            content: '';
            position: absolute;
            top: 20px;
            left: 60%;
            right: -40%;
            height: 2px;
            background: #e9ecef;
            z-index: -1;
        }
        
        @media (max-width: 768px) {
            .main-content {
                padding: 15px;
            }
            
            .page-header {
                padding: 20px;
            }
            
            .card-body {
                padding: 20px;
            }
            
            .preview-image {
                width: 150px;
                height: 150px;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-school me-2"></i> Greenfield School
            </a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text text-white me-3">
                    <i class="fas fa-user-shield me-2"></i>
                    <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Admin'); ?>
                </span>
                <a class="btn btn-outline-light btn-sm me-2" href="dashboard.php">
                    <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                </a>
                <a class="btn btn-light btn-sm" href="../auth/logout.php">
                    <i class="fas fa-sign-out-alt me-1"></i> Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="h3 mb-0">
                        <i class="fas fa-user-plus me-2"></i> Add New Student
                    </h1>
                    <p class="text-muted mb-0 mt-2">Add a new student to the school database with all required information</p>
                </div>
                <div class="col-md-4 text-end">
                    <a href="students.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left me-2"></i>Back to Students
                    </a>
                </div>
            </div>
        </div>

        <!-- Step Indicator -->
        <div class="step-indicator">
            <div class="step active">
                <div class="step-number">1</div>
                <div class="step-label">Personal Info</div>
            </div>
            <div class="step">
                <div class="step-number">2</div>
                <div class="step-label">Documents</div>
            </div>
            <div class="step">
                <div class="step-number">3</div>
                <div class="step-label">Review & Submit</div>
            </div>
        </div>

        <!-- Statistics Row -->
        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <div class="stats-card">
                    <div class="stats-icon stats-icon-1">
                        <i class="fas fa-users"></i>
                    </div>
                    <h3 class="mb-2"><?php echo $total_students; ?></h3>
                    <h6 class="text-muted">Total Students</h6>
                </div>
            </div>
            <div class="col-md-4 mb-3">
                <div class="stats-card">
                    <div class="stats-icon stats-icon-2">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <h3 class="mb-2"><?php echo $active_students; ?></h3>
                    <h6 class="text-muted">Active Students</h6>
                </div>
            </div>
            <div class="col-md-4 mb-3">
                <div class="stats-card">
                    <div class="stats-icon stats-icon-3">
                        <i class="fas fa-user-plus"></i>
                    </div>
                    <h3 class="mb-2"><?php echo $new_students_today; ?></h3>
                    <h6 class="text-muted">New Today</h6>
                </div>
            </div>
        </div>

        <!-- Error/Success Messages -->
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <div class="d-flex align-items-center">
                    <i class="fas fa-exclamation-triangle fa-2x me-3"></i>
                    <div>
                        <h5 class="mb-1">Error Adding Student</h5>
                        <p class="mb-0"><?php echo $error; ?></p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <?php echo $success; ?>
                <div class="mt-4">
                    <a href="add_student.php" class="btn btn-success me-2">
                        <i class="fas fa-plus-circle me-1"></i> Add Another Student
                    </a>
                    <a href="students.php" class="btn btn-primary">
                        <i class="fas fa-list me-1"></i> View All Students
                    </a>
                    <a href="view_student.php?id=<?php echo $student_id ?? ''; ?>" class="btn btn-outline-primary">
                        <i class="fas fa-eye me-1"></i> View Student Profile
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <!-- Student Form -->
        <form method="POST" action="" enctype="multipart/form-data" id="addStudentForm" class="<?php echo $success ? 'd-none' : ''; ?>">
            <div class="row">
                <!-- Left Column -->
                <div class="col-lg-8">
                    <!-- Personal Information -->
                    <div class="card-custom">
                        <div class="card-header-custom">
                            <h5 class="mb-0"><i class="fas fa-user me-2"></i> Personal Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6 mb-4">
                                    <label class="form-label required-field">First Name</label>
                                    <input type="text" class="form-control" name="first_name" 
                                           value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>" 
                                           required placeholder="Enter first name">
                                </div>
                                <div class="col-md-6 mb-4">
                                    <label class="form-label required-field">Last Name</label>
                                    <input type="text" class="form-control" name="last_name" 
                                           value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>" 
                                           required placeholder="Enter last name">
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-4">
                                    <label class="form-label">Email Address</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                        <input type="email" class="form-control" name="email" 
                                               value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                                               placeholder="Optional - Auto-generated if empty">
                                    </div>
                                    <small class="form-text text-muted">Will be generated as: firstname@greenfield.edu.et</small>
                                </div>
                                <div class="col-md-6 mb-4">
                                    <label class="form-label">Phone Number</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                        <input type="tel" class="form-control" name="phone" 
                                               value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>"
                                               placeholder="+251 XXX XXX XXX">
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-4">
                                    <label class="form-label required-field">Gender</label>
                                    <select class="form-select" name="gender" required>
                                        <option value="">Select Gender</option>
                                        <option value="Male" <?php echo (($_POST['gender'] ?? '') == 'Male') ? 'selected' : ''; ?>>Male</option>
                                        <option value="Female" <?php echo (($_POST['gender'] ?? '') == 'Female') ? 'selected' : ''; ?>>Female</option>
                                        <option value="Other" <?php echo (($_POST['gender'] ?? '') == 'Other') ? 'selected' : ''; ?>>Other</option>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-4">
                                    <label class="form-label">Date of Birth</label>
                                    <input type="date" class="form-control" name="date_of_birth" 
                                           value="<?php echo htmlspecialchars($_POST['date_of_birth'] ?? ''); ?>">
                                </div>
                            </div>

                            <div class="mb-4">
                                <label class="form-label">Address</label>
                                <textarea class="form-control" name="address" rows="3" 
                                          placeholder="Enter complete address"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Profile Picture -->
                    <div class="card-custom">
                        <div class="card-header-custom">
                            <h5 class="mb-0"><i class="fas fa-camera me-2"></i> Profile Picture</h5>
                        </div>
                        <div class="card-body">
                            <div class="row align-items-center">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <div class="file-upload-wrapper mb-3">
                                            <button type="button" class="file-upload-btn">
                                                <i class="fas fa-cloud-upload-alt me-2"></i>Choose Profile Picture
                                            </button>
                                            <input type="file" class="file-upload-input" name="profile_picture" 
                                                   accept="image/*" onchange="previewImage(this)">
                                        </div>
                                        <div class="form-text">
                                            <i class="fas fa-info-circle me-1"></i> JPG, PNG, GIF up to 2MB
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="preview-container">
                                        <img id="profilePreview" src="https://ui-avatars.com/api/?name=New+Student&background=4361ee&color=fff&size=200" 
                                             alt="Profile Preview" class="preview-image">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Documents - 3 Separate Fields -->
                    <div class="card-custom">
                        <div class="card-header-custom">
                            <h5 class="mb-0"><i class="fas fa-file-alt me-2"></i> Student Documents (Optional)</h5>
                        </div>
                        <div class="card-body">
                            <p class="text-muted mb-4">Upload up to 3 important documents (5MB each)</p>
                            
                            <!-- Document 1 -->
                            <div class="document-card">
                                <div class="row align-items-center">
                                    <div class="col-md-4 mb-3 mb-md-0">
                                        <div class="d-flex align-items-center">
                                            <div class="document-icon">
                                                <i class="fas fa-file-pdf"></i>
                                            </div>
                                            <div>
                                                <h6 class="mb-1">Document 1</h6>
                                                <small class="text-muted">Optional</small>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-8">
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label">Document Type</label>
                                                <select class="form-select" name="document1_type">
                                                    <option value="">Select Type</option>
                                                    <?php foreach ($document_types as $key => $type): ?>
                                                        <option value="<?php echo htmlspecialchars($type); ?>" 
                                                            <?php echo (($_POST['document1_type'] ?? '') == $type) ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($type); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Upload File</label>
                                                <div class="file-upload-wrapper">
                                                    <button type="button" class="file-upload-btn">
                                                        <i class="fas fa-upload me-1"></i> Choose File
                                                    </button>
                                                    <input type="file" class="file-upload-input" name="document1_file" 
                                                           accept=".pdf,.jpg,.jpeg,.png,.gif,.doc,.docx,.xls,.xlsx"
                                                           onchange="updateFileName(this, 'doc1FileName')">
                                                </div>
                                                <small id="doc1FileName" class="form-text text-muted">No file chosen</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Document 2 -->
                            <div class="document-card">
                                <div class="row align-items-center">
                                    <div class="col-md-4 mb-3 mb-md-0">
                                        <div class="d-flex align-items-center">
                                            <div class="document-icon">
                                                <i class="fas fa-file-word"></i>
                                            </div>
                                            <div>
                                                <h6 class="mb-1">Document 2</h6>
                                                <small class="text-muted">Optional</small>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-8">
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label">Document Type</label>
                                                <select class="form-select" name="document2_type">
                                                    <option value="">Select Type</option>
                                                    <?php foreach ($document_types as $key => $type): ?>
                                                        <option value="<?php echo htmlspecialchars($type); ?>" 
                                                            <?php echo (($_POST['document2_type'] ?? '') == $type) ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($type); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Upload File</label>
                                                <div class="file-upload-wrapper">
                                                    <button type="button" class="file-upload-btn">
                                                        <i class="fas fa-upload me-1"></i> Choose File
                                                    </button>
                                                    <input type="file" class="file-upload-input" name="document2_file" 
                                                           accept=".pdf,.jpg,.jpeg,.png,.gif,.doc,.docx,.xls,.xlsx"
                                                           onchange="updateFileName(this, 'doc2FileName')">
                                                </div>
                                                <small id="doc2FileName" class="form-text text-muted">No file chosen</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Document 3 -->
                            <div class="document-card">
                                <div class="row align-items-center">
                                    <div class="col-md-4 mb-3 mb-md-0">
                                        <div class="d-flex align-items-center">
                                            <div class="document-icon">
                                                <i class="fas fa-file-excel"></i>
                                            </div>
                                            <div>
                                                <h6 class="mb-1">Document 3</h6>
                                                <small class="text-muted">Optional</small>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-8">
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label">Document Type</label>
                                                <select class="form-select" name="document3_type">
                                                    <option value="">Select Type</option>
                                                    <?php foreach ($document_types as $key => $type): ?>
                                                        <option value="<?php echo htmlspecialchars($type); ?>" 
                                                            <?php echo (($_POST['document3_type'] ?? '') == $type) ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($type); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Upload File</label>
                                                <div class="file-upload-wrapper">
                                                    <button type="button" class="file-upload-btn">
                                                        <i class="fas fa-upload me-1"></i> Choose File
                                                    </button>
                                                    <input type="file" class="file-upload-input" name="document3_file" 
                                                           accept=".pdf,.jpg,.jpeg,.png,.gif,.doc,.docx,.xls,.xlsx"
                                                           onchange="updateFileName(this, 'doc3FileName')">
                                                </div>
                                                <small id="doc3FileName" class="form-text text-muted">No file chosen</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="alert alert-info mt-3">
                                <i class="fas fa-info-circle me-2"></i>
                                <strong>Accepted formats:</strong> PDF, JPG, PNG, GIF, DOC, DOCX, XLS, XLSX (Max 5MB each)
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column -->
                <div class="col-lg-4">
                    <!-- Parents Information -->
                    <div class="card-custom">
                        <div class="card-header-custom">
                            <h5 class="mb-0"><i class="fas fa-users me-2"></i> Parents/Guardian Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="mb-4">
                                <label class="form-label">Parent/Guardian Name</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-user-friends"></i></span>
                                    <input type="text" class="form-control" name="parent_name" 
                                           value="<?php echo htmlspecialchars($_POST['parent_name'] ?? ''); ?>"
                                           placeholder="Full name">
                                </div>
                            </div>
                            <div class="mb-4">
                                <label class="form-label">Parent Phone</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                    <input type="tel" class="form-control" name="parent_phone" 
                                           value="<?php echo htmlspecialchars($_POST['parent_phone'] ?? ''); ?>"
                                           placeholder="+251 XXX XXX XXX">
                                </div>
                            </div>
                            <div class="mb-4">
                                <label class="form-label">Parent Email</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                    <input type="email" class="form-control" name="parent_email" 
                                           value="<?php echo htmlspecialchars($_POST['parent_email'] ?? ''); ?>"
                                           placeholder="parent@email.com">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Admission & Password -->
                    <div class="card-custom">
                        <div class="card-header-custom">
                            <h5 class="mb-0"><i class="fas fa-calendar-alt me-2"></i> Admission & Password</h5>
                        </div>
                        <div class="card-body">
                            <div class="mb-4">
                                <label class="form-label required-field">Admission Date</label>
                                <input type="date" class="form-control" name="admission_date" 
                                       value="<?php echo htmlspecialchars($_POST['admission_date'] ?? date('Y-m-d')); ?>" 
                                       required>
                            </div>

                            <div class="mb-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" 
                                           name="use_default_password" 
                                           id="useDefaultPassword" 
                                           value="1" 
                                           <?php echo $use_default_password ? 'checked' : ''; ?>>
                                    <label class="form-check-label fw-bold">
                                        Use Default Password (1234)
                                    </label>
                                </div>
                                <small class="form-text text-muted">Student will be prompted to change password on first login</small>
                            </div>

                            <div id="customPasswordSection" class="<?php echo $use_default_password ? 'd-none' : ''; ?>">
                                <div class="mb-4">
                                    <label class="form-label">Custom Password</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-key"></i></span>
                                        <input type="password" class="form-control" name="password" 
                                               id="password"
                                               minlength="6"
                                               placeholder="Enter custom password">
                                    </div>
                                </div>
                                
                                <div class="mb-4">
                                    <label class="form-label">Confirm Password</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-key"></i></span>
                                        <input type="password" class="form-control" name="confirm_password" 
                                               id="confirm_password"
                                               placeholder="Confirm custom password">
                                    </div>
                                    <div class="invalid-feedback" id="password-error">Passwords do not match</div>
                                </div>
                            </div>
                            
                            <div class="alert alert-warning mt-4">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <strong>Important:</strong> Student credentials will be sent to the provided email
                            </div>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="card-custom">
                        <div class="card-body">
                            <button type="submit" class="btn btn-primary-custom w-100 mb-3">
                                <i class="fas fa-plus-circle me-2"></i>Add Student
                            </button>
                            <button type="reset" class="btn btn-outline-secondary w-100" onclick="resetForm()">
                                <i class="fas fa-redo me-2"></i>Reset Form
                            </button>
                            <div class="text-center mt-3">
                                <small class="text-muted">
                                    <i class="fas fa-clock me-1"></i> Takes about 30 seconds to process
                                </small>
                            </div>
                        </div>
                    </div>

                    <!-- Form Progress -->
                    <div class="card-custom">
                        <div class="card-body">
                            <h6 class="mb-3"><i class="fas fa-tasks me-2"></i> Form Completion</h6>
                            <div class="progress-circle">
                                <div class="progress-inner">
                                    <span id="completionPercent">0%</span>
                                </div>
                            </div>
                            <div class="text-center">
                                <small class="text-muted">Complete all required fields</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Toggle password section
        document.getElementById('useDefaultPassword').addEventListener('change', function() {
            const section = document.getElementById('customPasswordSection');
            if (this.checked) {
                section.classList.add('d-none');
                document.getElementById('password').required = false;
                document.getElementById('confirm_password').required = false;
            } else {
                section.classList.remove('d-none');
                document.getElementById('password').required = true;
                document.getElementById('confirm_password').required = true;
            }
            updateCompletion();
        });
        
        // Profile picture preview
        function previewImage(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('profilePreview').src = e.target.result;
                };
                reader.readAsDataURL(input.files[0]);
            }
            updateCompletion();
        }
        
        // Update file name display for documents
        function updateFileName(input, elementId) {
            const fileName = input.files[0] ? input.files[0].name : 'No file chosen';
            document.getElementById(elementId).textContent = fileName;
            updateCompletion();
        }
        
        // Form validation
        document.getElementById('addStudentForm').addEventListener('submit', function(e) {
            const useDefault = document.getElementById('useDefaultPassword').checked;
            
            // Password validation
            if (!useDefault) {
                const password = document.getElementById('password').value;
                const confirm = document.getElementById('confirm_password').value;
                
                if (password.length < 6) {
                    e.preventDefault();
                    showAlert('Password must be at least 6 characters', 'danger');
                    return false;
                }
                if (password !== confirm) {
                    e.preventDefault();
                    showAlert('Passwords do not match', 'danger');
                    return false;
                }
            }
            
            // File size validation
            const profilePic = document.querySelector('input[name="profile_picture"]');
            if (profilePic.files.length > 0) {
                const file = profilePic.files[0];
                if (file.size > 2 * 1024 * 1024) {
                    e.preventDefault();
                    showAlert('Profile picture must be less than 2MB', 'danger');
                    return false;
                }
            }
            
            // Document validation
            const documentFields = ['document1_file', 'document2_file', 'document3_file'];
            for (const field of documentFields) {
                const input = document.querySelector(`input[name="${field}"]`);
                if (input && input.files.length > 0) {
                    const file = input.files[0];
                    if (file.size > 5 * 1024 * 1024) {
                        e.preventDefault();
                        showAlert(`Document "${file.name}" must be less than 5MB`, 'danger');
                        return false;
                    }
                }
            }
            
            return true;
        });
        
        // Show alert
        function showAlert(message, type) {
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type} alert-dismissible fade show`;
            alertDiv.innerHTML = `
                <i class="fas fa-exclamation-circle me-2"></i>
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            document.querySelector('.main-content').insertBefore(alertDiv, document.querySelector('.main-content').firstChild);
            setTimeout(() => alertDiv.remove(), 5000);
        }
        
        // Reset form
        function resetForm() {
            document.getElementById('addStudentForm').reset();
            document.getElementById('useDefaultPassword').checked = true;
            document.getElementById('customPasswordSection').classList.add('d-none');
            document.getElementById('profilePreview').src = 'https://ui-avatars.com/api/?name=New+Student&background=4361ee&color=fff&size=200';
            ['doc1FileName', 'doc2FileName', 'doc3FileName'].forEach(id => {
                document.getElementById(id).textContent = 'No file chosen';
            });
            updateCompletion();
        }
        
        // Set default admission date
        document.addEventListener('DOMContentLoaded', function() {
            const admissionDateField = document.querySelector('input[name="admission_date"]');
            if (admissionDateField && !admissionDateField.value) {
                admissionDateField.valueAsDate = new Date();
            }
            
            // Add form change listeners for completion tracking
            const formElements = document.querySelectorAll('#addStudentForm input, #addStudentForm select, #addStudentForm textarea');
            formElements.forEach(element => {
                element.addEventListener('change', updateCompletion);
                element.addEventListener('input', updateCompletion);
            });
            
            updateCompletion(); // Initial calculation
        });
        
        // Calculate form completion percentage
        function updateCompletion() {
            const requiredFields = document.querySelectorAll('#addStudentForm [required]');
            let completed = 0;
            
            requiredFields.forEach(field => {
                if (field.type === 'checkbox' || field.type === 'radio') {
                    if (field.checked) completed++;
                } else if (field.value.trim() !== '') {
                    completed++;
                }
            });
            
            const total = requiredFields.length;
            const percentage = total > 0 ? Math.round((completed / total) * 100) : 0;
            
            // Update progress circle
            document.getElementById('completionPercent').textContent = percentage + '%';
            
            // Update progress circle visual
            const progressCircle = document.querySelector('.progress-circle');
            progressCircle.style.background = `conic-gradient(var(--primary-color) ${percentage}%, #e9ecef 0)`;
            
            // Update step indicator
            const steps = document.querySelectorAll('.step');
            if (percentage >= 66) {
                steps[2].classList.add('active');
                steps[1].classList.add('active');
            } else if (percentage >= 33) {
                steps[1].classList.add('active');
                steps[2].classList.remove('active');
            } else {
                steps[1].classList.remove('active');
                steps[2].classList.remove('active');
            }
        }
        
        // Auto-generate email based on first name
        document.querySelector('input[name="first_name"]').addEventListener('blur', function() {
            const emailField = document.querySelector('input[name="email"]');
            if (!emailField.value) {
                const firstName = this.value.toLowerCase().replace(/[^a-z]/g, '');
                if (firstName) {
                    emailField.value = firstName + '@greenfield.edu.et';
                    updateCompletion();
                }
            }
        });
    </script>
</body>
</html>
<?php 
// Close database connection
if (isset($conn)) {
    $conn->close();
}
?>