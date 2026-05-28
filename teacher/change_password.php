<?php
session_start();

// Include database configuration
require_once __DIR__ . '/../config/db.php';

// Check if teacher is logged in
// Try different session variable names that might be used in your system
if (!isset($_SESSION['user_id']) && !isset($_SESSION['teacher_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

// Get teacher ID from session
$teacher_id = $_SESSION['user_id'] ?? $_SESSION['teacher_id'] ?? 0;

$success_message = '';
$error_message = '';

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Validate inputs
    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $error_message = "<strong>Error!</strong> All fields are required!";
    } elseif ($new_password !== $confirm_password) {
        $error_message = "<strong>Error!</strong> New passwords do not match!";
    } elseif (strlen($new_password) < 8) {
        $error_message = "<strong>Error!</strong> New password must be at least 8 characters long!";
    } else {
        // Get current password hash from database
        $query = "SELECT password_hash FROM teachers WHERE teacher_id = ?";
        $stmt = mysqli_prepare($conn, $query);
        mysqli_stmt_bind_param($stmt, "i", $teacher_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if (mysqli_num_rows($result) === 1) {
            $teacher = mysqli_fetch_assoc($result);
            
            // Verify current password
            if (password_verify($current_password, $teacher['password_hash'])) {
                // Hash new password
                $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                
                // Update password in database
                $update_query = "UPDATE teachers SET password_hash = ? WHERE teacher_id = ?";
                $update_stmt = mysqli_prepare($conn, $update_query);
                mysqli_stmt_bind_param($update_stmt, "si", $new_password_hash, $teacher_id);
                
                if (mysqli_stmt_execute($update_stmt)) {
                    $success_message = "<strong>Success!</strong> Your password has been changed successfully!";
                    
                    // Clear form fields
                    $_POST = array();
                } else {
                    $error_message = "<strong>Error!</strong> Failed to update password. Please try again.";
                }
                mysqli_stmt_close($update_stmt);
            } else {
                $error_message = "<strong>Error!</strong> Current password is incorrect!";
            }
        } else {
            $error_message = "<strong>Error!</strong> Teacher not found!";
        }
        mysqli_stmt_close($stmt);
    }
}

// Get teacher info for display
$teacher_info = [];
$info_query = "SELECT first_name, last_name, email FROM teachers WHERE teacher_id = ?";
$info_stmt = mysqli_prepare($conn, $info_query);
mysqli_stmt_bind_param($info_stmt, "i", $teacher_id);
mysqli_stmt_execute($info_stmt);
$info_result = mysqli_stmt_get_result($info_stmt);
if (mysqli_num_rows($info_result) === 1) {
    $teacher_info = mysqli_fetch_assoc($info_result);
}
mysqli_stmt_close($info_stmt);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - GREENFIELD SCHOOL</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Custom CSS -->
    <style>
        :root {
            --primary-color: #4a6fa5;
            --secondary-color: #166088;
            --accent-color: #4fc3a1;
            --light-bg: #f8f9fa;
            --card-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            --transition: all 0.3s ease;
        }
        
        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding-top: 20px;
        }
        
        .security-container {
            max-width: 800px;
            margin: 0 auto;
        }
        
        .security-card {
            background: white;
            border-radius: 20px;
            box-shadow: var(--card-shadow);
            overflow: hidden;
            margin-bottom: 30px;
        }
        
        .security-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        
        .security-icon {
            font-size: 3rem;
            margin-bottom: 15px;
            background: rgba(255, 255, 255, 0.2);
            width: 80px;
            height: 80px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
        }
        
        .user-info-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: var(--card-shadow);
            border-left: 5px solid var(--accent-color);
        }
        
        .form-label {
            font-weight: 600;
            color: #333;
            margin-bottom: 8px;
        }
        
        .form-control {
            border: 2px solid #e1e5eb;
            border-radius: 10px;
            padding: 12px 15px;
            transition: var(--transition);
        }
        
        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(74, 111, 165, 0.25);
        }
        
        .input-group-text {
            background-color: #f8f9fa;
            border: 2px solid #e1e5eb;
            cursor: pointer;
        }
        
        .password-strength {
            height: 6px;
            border-radius: 3px;
            margin-top: 8px;
            background: #e9ecef;
            overflow: hidden;
        }
        
        .strength-meter {
            height: 100%;
            width: 0%;
            transition: width 0.3s ease;
            border-radius: 3px;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            border: none;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: var(--transition);
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(74, 111, 165, 0.4);
        }
        
        .btn-outline-secondary {
            border-radius: 10px;
            padding: 12px 25px;
            font-weight: 600;
        }
        
        .alert-custom {
            border-radius: 12px;
            border: none;
            padding: 15px 20px;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
            color: #155724;
            border-left: 5px solid #28a745;
        }
        
        .alert-danger {
            background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
            color: #721c24;
            border-left: 5px solid #dc3545;
        }
        
        .security-tips {
            background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
            border-radius: 15px;
            padding: 25px;
            margin-top: 30px;
            border-left: 5px solid #2196f3;
        }
        
        .back-link {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 20px;
        }
        
        .back-link:hover {
            color: var(--secondary-color);
        }
        
        .info-item {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 10px;
            color: #555;
        }
        
        .info-item i {
            color: var(--primary-color);
            width: 20px;
        }
        
        @media (max-width: 768px) {
            .security-header {
                padding: 20px;
            }
            
            .security-icon {
                width: 70px;
                height: 70px;
                font-size: 2.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="container py-4">
        <!-- Back Button -->
        <a href="dashboard.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
        
        <div class="security-container">
            <!-- User Information -->
            <div class="user-info-card">
                <h5 class="mb-3" style="color: #333;">
                    <i class="fas fa-user-shield me-2"></i>Teacher Account Security
                </h5>
                <div class="row">
                    <div class="col-md-6">
                        <div class="info-item">
                            <i class="fas fa-user"></i>
                            <span><strong>Name:</strong> 
                                <?php 
                                if (isset($teacher_info['first_name']) && isset($teacher_info['last_name'])) {
                                    echo htmlspecialchars($teacher_info['first_name'] . ' ' . $teacher_info['last_name']);
                                } else {
                                    echo 'N/A';
                                }
                                ?>
                            </span>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="info-item">
                            <i class="fas fa-envelope"></i>
                            <span><strong>Email:</strong> 
                                <?php 
                                if (isset($teacher_info['email'])) {
                                    echo htmlspecialchars($teacher_info['email']);
                                } else {
                                    echo 'N/A';
                                }
                                ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Password Change Card -->
            <div class="security-card">
                <!-- Header -->
                <div class="security-header">
                    <div class="security-icon">
                        <i class="fas fa-key"></i>
                    </div>
                    <h3 class="mb-2">Change Password</h3>
                    <p class="mb-0 opacity-90">Secure your account with a new password</p>
                </div>

                <!-- Body -->
                <div class="card-body p-4 p-md-5">
                    <?php if ($success_message): ?>
                        <div class="alert alert-success alert-custom alert-dismissible fade show" role="alert">
                            <?php echo $success_message; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($error_message): ?>
                        <div class="alert alert-danger alert-custom alert-dismissible fade show" role="alert">
                            <?php echo $error_message; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="change_password.php" id="passwordForm">
                        <!-- Current Password -->
                        <div class="mb-4">
                            <label for="current_password" class="form-label">
                                <i class="fas fa-lock me-1"></i> Current Password
                            </label>
                            <div class="input-group">
                                <input type="password" 
                                       class="form-control" 
                                       id="current_password" 
                                       name="current_password" 
                                       required 
                                       placeholder="Enter your current password">
                                <button class="btn btn-outline-secondary" type="button" id="toggleCurrentPassword">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <!-- New Password -->
                        <div class="mb-4">
                            <label for="new_password" class="form-label">
                                <i class="fas fa-key me-1"></i> New Password
                            </label>
                            <div class="input-group">
                                <input type="password" 
                                       class="form-control" 
                                       id="new_password" 
                                       name="new_password" 
                                       required 
                                       placeholder="Enter new password (min. 8 characters)"
                                       minlength="8">
                                <button class="btn btn-outline-secondary" type="button" id="toggleNewPassword">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div class="password-strength mt-2">
                                <div class="strength-meter" id="passwordStrength"></div>
                            </div>
                            <small class="text-muted mt-1 d-block">
                                Password strength: <span id="strengthText" class="fw-bold">None</span>
                            </small>
                        </div>

                        <!-- Confirm Password -->
                        <div class="mb-4">
                            <label for="confirm_password" class="form-label">
                                <i class="fas fa-key me-1"></i> Confirm New Password
                            </label>
                            <div class="input-group">
                                <input type="password" 
                                       class="form-control" 
                                       id="confirm_password" 
                                       name="confirm_password" 
                                       required 
                                       placeholder="Confirm your new password">
                                <button class="btn btn-outline-secondary" type="button" id="toggleConfirmPassword">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div class="mt-2" id="passwordMatch"></div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="d-flex justify-content-between mt-5">
                            <a href="dashboard.php" class="btn btn-outline-secondary px-4">
                                <i class="fas fa-times me-2"></i>Cancel
                            </a>
                            <button type="submit" class="btn btn-primary px-4">
                                <i class="fas fa-save me-2"></i>Update Password
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Security Tips -->
            <div class="security-tips">
                <h6 class="mb-3"><i class="fas fa-lightbulb me-2"></i>Password Security Guidelines</h6>
                <div class="row">
                    <div class="col-md-6">
                        <ul class="list-unstyled">
                            <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i>Minimum 8 characters</li>
                            <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i>Mix of uppercase & lowercase</li>
                            <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i>Include numbers & symbols</li>
                        </ul>
                    </div>
                    <div class="col-md-6">
                        <ul class="list-unstyled">
                            <li class="mb-2"><i class="fas fa-times-circle text-danger me-2"></i>Avoid personal information</li>
                            <li class="mb-2"><i class="fas fa-times-circle text-danger me-2"></i>Don't reuse old passwords</li>
                            <li class="mb-2"><i class="fas fa-shield-alt text-info me-2"></i>Change password regularly</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>

    <!-- JavaScript for enhanced functionality -->
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Password visibility toggle
        const toggleButtons = {
            'toggleCurrentPassword': 'current_password',
            'toggleNewPassword': 'new_password',
            'toggleConfirmPassword': 'confirm_password'
        };

        for (const [btnId, inputId] of Object.entries(toggleButtons)) {
            const button = document.getElementById(btnId);
            if (button) {
                button.addEventListener('click', function() {
                    const input = document.getElementById(inputId);
                    const icon = this.querySelector('i');
                    
                    if (input.type === 'password') {
                        input.type = 'text';
                        icon.classList.remove('fa-eye');
                        icon.classList.add('fa-eye-slash');
                    } else {
                        input.type = 'password';
                        icon.classList.remove('fa-eye-slash');
                        icon.classList.add('fa-eye');
                    }
                });
            }
        }

        // Password strength indicator
        const newPasswordInput = document.getElementById('new_password');
        const strengthBar = document.getElementById('passwordStrength');
        const strengthText = document.getElementById('strengthText');

        if (newPasswordInput && strengthBar && strengthText) {
            newPasswordInput.addEventListener('input', function() {
                const password = this.value;
                let strength = 0;
                let color = '#dc3545';
                let text = 'Weak';

                // Check password strength
                if (password.length >= 8) strength++;
                if (/[A-Z]/.test(password)) strength++;
                if (/[a-z]/.test(password)) strength++;
                if (/[0-9]/.test(password)) strength++;
                if (/[^A-Za-z0-9]/.test(password)) strength++;

                // Update strength bar
                const width = strength * 20;
                strengthBar.style.width = width + '%';

                // Update colors and text
                if (strength >= 4) {
                    color = '#28a745';
                    text = 'Strong';
                } else if (strength >= 3) {
                    color = '#ffc107';
                    text = 'Medium';
                } else if (strength >= 2) {
                    color = '#fd7e14';
                    text = 'Fair';
                }

                strengthBar.style.backgroundColor = color;
                strengthText.textContent = text;
                strengthText.style.color = color;
            });
        }

        // Password match checker
        const confirmPasswordInput = document.getElementById('confirm_password');
        
        function checkPasswordMatch() {
            if (!newPasswordInput || !confirmPasswordInput) return;
            
            const newPass = newPasswordInput.value;
            const confirmPass = confirmPasswordInput.value;
            const matchDiv = document.getElementById('passwordMatch');
            
            if (!matchDiv) return;
            
            if (confirmPass === '') {
                matchDiv.innerHTML = '';
                return;
            }
            
            if (newPass === confirmPass) {
                matchDiv.innerHTML = '<small class="text-success"><i class="fas fa-check-circle me-1"></i>Passwords match</small>';
            } else {
                matchDiv.innerHTML = '<small class="text-danger"><i class="fas fa-times-circle me-1"></i>Passwords do not match</small>';
            }
        }

        if (newPasswordInput && confirmPasswordInput) {
            newPasswordInput.addEventListener('input', checkPasswordMatch);
            confirmPasswordInput.addEventListener('input', checkPasswordMatch);
        }

        // Form validation
        const passwordForm = document.getElementById('passwordForm');
        if (passwordForm) {
            passwordForm.addEventListener('submit', function(e) {
                if (!newPasswordInput || !confirmPasswordInput) return;
                
                const newPass = newPasswordInput.value;
                const confirmPass = confirmPasswordInput.value;
                
                if (newPass !== confirmPass) {
                    e.preventDefault();
                    alert('Passwords do not match! Please make sure both passwords are the same.');
                    return false;
                }
                
                if (newPass.length < 8) {
                    e.preventDefault();
                    alert('Password must be at least 8 characters long!');
                    return false;
                }
            });
        }
    });
    </script>
</body>
</html>