<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

session_start();

require_once __DIR__ . '/database.php';
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$error = "";

// ======================================================
// REDIRECT IF ALREADY LOGGED IN
// ======================================================
if (isset($_SESSION['user_id'])) {
    header("Location: modules/dashboard/index.php");
    exit();
}

// ======================================================
// LOGIN PROCESS
// ======================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = "Please enter your email and password.";
    } else {
        try {
            // FETCH USER AND ROLE DETAILS
            $stmt = $conn->prepare("
                SELECT u.user_id, u.first_name, u.last_name, u.email,
                       u.password, u.status, r.role_name
                FROM users u
                LEFT JOIN roles r ON u.role_id = r.role_id
                WHERE u.email = ? LIMIT 1
            ");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // VALIDATE USER CREDENTIALS
            if (!$user || !password_verify($password, $user['password'])) {
                $error = "Invalid email or password.";
            } elseif ($user['status'] !== 'Active') {
                $error = "Account is inactive. Please contact the administrator.";
            } elseif (empty($user['role_name'])) {
                $error = "No role assigned. Contact the administrator.";
            } else {
                // SUCCESSFUL LOGIN
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['full_name'] = trim($user['first_name'] . ' ' . ($user['last_name'] ?? ''));
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = $user['role_name'];
                $_SESSION['logged_in'] = true;
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                header("Location: modules/dashboard/index.php");
                exit();
            }
        } catch (PDOException $e) {
            error_log("HAB Audit ERP Login Error: " . $e->getMessage());
            $error = "System error. Please contact the administrator.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title> KG Certified Audit Firm  | Login</title>

<!-- BOOTSTRAP AND ICONS -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

<!-- LOGIN PAGE STYLING -->
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Poppins',sans-serif;background:linear-gradient(rgba(15,32,39,.90),rgba(32,58,67,.90)),url('assets/images/bg.jpg');background-size:cover;background-position:center;min-height:100vh;display:flex;justify-content:center;align-items:center;padding:20px}
.login-container{width:100%;max-width:450px}
.login-card{border:none;border-radius:20px;overflow:hidden;background:#fff;box-shadow:0 15px 40px rgba(0,0,0,.25)}
.login-header{background:linear-gradient(135deg,#0f2027,#203a43,#2c5364);color:#fff;text-align:center;padding:35px 25px}
.login-header .logo-icon{font-size:60px;margin-bottom:10px}
.login-header h2{font-weight:700;margin-bottom:5px}
.login-header p{margin:0;opacity:.9;font-size:14px}
.login-body{padding:35px}
.form-label{font-weight:500;margin-bottom:8px}
.input-group-text{background:#f1f3f5;border-right:none}
.form-control{height:50px;border-left:none;border-radius:0}
.form-control:focus{box-shadow:none;border-color:#ced4da}
.input-group{border:1px solid #ced4da;border-radius:10px;overflow:hidden}
.password-toggle{background:#f1f3f5;border:0;color:#495057;padding:0 16px}
.password-toggle:hover{background:#e2e6ea;color:#203a43}
.btn-login{height:50px;border:none;border-radius:10px;font-weight:600;font-size:16px;background:linear-gradient(135deg,#0f2027,#203a43,#2c5364);transition:.3s}
.btn-login:hover{transform:translateY(-1px);opacity:.95}
.system-footer{text-align:center;margin-top:20px;font-size:13px;color:#777}
.version-badge{background:#f1f3f5;color:#555;padding:5px 12px;border-radius:20px;font-size:12px;display:inline-block;margin-top:10px}
@media(max-width:576px){.login-body{padding:25px}.login-header{padding:25px}}
</style>
</head>

<body>
<div class="login-container">
<div class="card login-card">

<!-- LOGIN HEADER -->
<div class="login-header">
<div class="logo-icon"><i class="bi bi-shield-lock-fill"></i></div>
<h2> KG Certified Audit Firm </h2>
<p>Secure Enterprise Resource Planning Platform</p>
<div class="version-badge">Version 1.0</div>
</div>

<!-- LOGIN BODY -->
<div class="login-body">

<!-- ERROR MESSAGE -->
<?php if (!empty($error)): ?>
<div class="alert alert-danger alert-dismissible fade show">
<i class="bi bi-exclamation-triangle-fill"></i>
<?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<!-- LOGIN FORM -->
<form method="POST" autocomplete="on">

<!-- EMAIL ADDRESS -->
<div class="mb-4">
<label class="form-label" for="email">Email Address</label>
<div class="input-group">
<span class="input-group-text"><i class="bi bi-envelope-fill"></i></span>
<input type="email" id="email" name="email" class="form-control" placeholder="Enter your email address" autocomplete="username" required>
</div>
</div>

<!-- PASSWORD WITH SHOW/HIDE OPTION -->
<div class="mb-4">
<label class="form-label" for="password">Password</label>
<div class="input-group">
<span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
<input type="password" id="password" name="password" class="form-control" placeholder="Enter your password" autocomplete="current-password" required>
<button type="button" class="password-toggle" id="togglePassword" aria-label="Show password" title="Show password">
<i class="bi bi-eye" id="passwordIcon"></i>
</button>
</div>
</div>

<!-- REMEMBER ME AND FORGOT PASSWORD -->
<div class="d-flex justify-content-between align-items-center mb-4">
<div class="form-check">
<input class="form-check-input" type="checkbox" id="remember">
<label class="form-check-label" for="remember">Remember Me</label>
</div>
<a href="forgot_password.php" class="text-decoration-none">Forgot Password?</a>
</div>

<!-- LOGIN BUTTON -->
<div class="d-grid">
<button type="submit" name="login" class="btn btn-primary btn-login">
<i class="bi bi-box-arrow-in-right"></i> Login to System
</button>
</div>
</form>

<!-- SYSTEM FOOTER -->
<div class="system-footer">
© <?= date('Y') ?> HAB Audit ERP. All Rights Reserved.
</div>

</div>
</div>
</div>

<!-- PASSWORD VISIBILITY SCRIPT -->
<script>
document.getElementById('togglePassword').addEventListener('click', function () {
    const password = document.getElementById('password');
    const icon = document.getElementById('passwordIcon');
    const isHidden = password.type === 'password';

    password.type = isHidden ? 'text' : 'password';
    icon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';

    this.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
    this.setAttribute('title', isHidden ? 'Hide password' : 'Show password');
});
</script>

<!-- BOOTSTRAP JAVASCRIPT -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
