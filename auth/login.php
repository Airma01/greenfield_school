<?php
// auth/login.php
session_start();
require_once '../config/db.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = escape($conn, $_POST['email']);
    $password = $_POST['password'];
    $role = escape($conn, $_POST['role']);
    
    // Validate inputs
    if (empty($email) || empty($password) || empty($role)) {
        $error = "All fields are required!";
    } else {
        // Determine table and ID field based on role
        $table = '';
        $id_field = '';
        
        if ($role == 'admin') {
            $table = 'admins';
            $id_field = 'admin_id';
        } elseif ($role == 'teacher') {
            $table = 'teachers';
            $id_field = 'teacher_id';
        } elseif ($role == 'student') {
            $table = 'students';
            $id_field = 'student_id';
        } else {
            $error = "Invalid role selected!";
        }
        
        if (!$error) {
            // Query database
            $sql = "SELECT * FROM $table WHERE email = '$email'";
            
            // Add active status check for teacher and student
            if ($role == 'teacher' || $role == 'student') {
                $sql .= " AND is_active = 1";
            }
            
            $result = mysqli_query($conn, $sql);
            
            if ($result && mysqli_num_rows($result) == 1) {
                $user = mysqli_fetch_assoc($result);
                
                // Verify password
                if (password_verify($password, $user['password_hash'])) {
                    // Set session variables
                    $_SESSION['user_id'] = $user[$id_field];
                    $_SESSION['role'] = $role;
                    $_SESSION['email'] = $user['email'];
                    
                    // Set full name based on role
                    if ($role == 'admin') {
                        $_SESSION['full_name'] = $user['full_name'];
                    } else {
                        $_SESSION['full_name'] = $user['first_name'] . ' ' . $user['last_name'];
                    }
                    
                    // Set specific codes
                    if ($role == 'teacher') {
                        $_SESSION['teacher_code'] = $user['teacher_code'];
                    } elseif ($role == 'student') {
                        $_SESSION['student_code'] = $user['student_code'];
                    }
                    
                    // Redirect to dashboard
                    header("Location: ../$role/dashboard.php");
                    exit();
                } else {
                    $error = "Invalid email or password!";
                }
            } else {
                $error = "Invalid email or password!";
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
    <title>Login - Greenfield School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="bg-light">
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card shadow">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0">Greenfield School - Login</h4>
                    </div>
                    <div class="card-body">
                        <?php if ($error): ?>
                            <div class="alert alert-danger"><?php echo $error; ?></div>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                            <div class="alert alert-success"><?php echo $success; ?></div>
                        <?php endif; ?>
                        
                        <form method="POST" action="">
                            <div class="mb-3">
                                <label for="email" class="form-label">Email Address</label>
                                <input type="email" class="form-control" id="email" name="email" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="password" class="form-label">Password</label>
                                <input type="password" class="form-control" id="password" name="password" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="role" class="form-label">Login As</label>
                                <select class="form-control" id="role" name="role" required>
                                    <option value="">Select Role</option>
                                    <option value="admin">Administrator</option>
                                    <option value="teacher">Teacher</option>
                                    <option value="student">Student</option>
                                </select>
                            </div>
                            
                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary">Login</button>
                            </div>
                        </form>
                    </div>
                    <div class="card-footer text-center">
                        <small>Greenfield School Management System</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php mysqli_close($conn); ?>