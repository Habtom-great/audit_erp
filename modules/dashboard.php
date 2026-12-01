

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

<?php
session_start();

// ===============================
// SECURITY CHECK
// ===============================
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$full_name = $_SESSION['full_name'] ?? 'User';
$email     = $_SESSION['email'] ?? '';
$role      = $_SESSION['role'] ?? 'User';

require_once 'config/database.php';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Audit ERP Dashboard</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">

    <style>
        body {
            background: #f5f7fb;
        }

        .navbar {
            background: linear-gradient(135deg, #0f172a, #1e293b);
        }

        .sidebar-box {
            background: #fff;
            border-radius: 12px;
            padding: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }

        .card-box {
            border: none;
            border-radius: 15px;
            box-shadow: 0 8px 20px rgba(0,0,0,0.06);
            transition: 0.3s;
        }

        .card-box:hover {
            transform: translateY(-3px);
        }

        .stat-icon {
            font-size: 30px;
            opacity: 0.8;
        }

        .welcome-title {
            font-size: 22px;
            font-weight: 700;
        }
    </style>
</head>

<body>

<!-- ================= NAVBAR ================= -->
<nav class="navbar navbar-dark px-4 py-3">
    <a class="navbar-brand fw-bold" href="#">
        <i class="bi bi-shield-check"></i> Audit ERP System
    </a>

    <div class="text-white small">
        Welcome, <b><?= htmlspecialchars($full_name) ?></b> |
        Role: <b><?= htmlspecialchars($role) ?></b>
    </div>

    <a href="logout.php" class="btn btn-danger btn-sm">
        <i class="bi bi-box-arrow-right"></i> Logout
    </a>
</nav>

<!-- ================= MAIN CONTENT ================= -->
<div class="container-fluid mt-4">

    <div class="row">

        <!-- LEFT INFO PANEL -->
        <div class="col-md-3">

            <div class="sidebar-box">

                <h6 class="fw-bold mb-3">User Profile</h6>

                <p class="mb-1"><strong>Name:</strong><br><?= htmlspecialchars($full_name) ?></p>
                <p class="mb-1"><strong>Email:</strong><br><?= htmlspecialchars($email) ?></p>
                <p class="mb-0"><strong>Role:</strong><br><?= htmlspecialchars($role) ?></p>

            </div>

        </div>

        <!-- MAIN DASHBOARD -->
        <div class="col-md-9">

            <!-- WELCOME -->
            <div class="card card-box p-4 mb-3">

                <div class="welcome-title">
                    Welcome to Audit ERP Dashboard
                </div>

                <p class="text-muted mb-0">
                    Manage audits, clients, engagements, risks, findings, and reports from one place.
                </p>

            </div>

            <!-- STATS -->
            <div class="row g-3">

                <div class="col-md-3">
                    <div class="card card-box p-3 text-center">
                        <div class="stat-icon text-primary">
                            <i class="bi bi-people"></i>
                        </div>
                        <h5 class="mt-2">Clients</h5>
                        <small class="text-muted">Manage all clients</small>
                    </div>
                </div>

                <div class="col-md-3">
    <a href="/Audit_ERP/modules/engagements/engagements.php"
       class="text-decoration-none text-dark">

        <div class="card card-box p-3 text-center">

            <div class="stat-icon text-success">
                <i class="bi bi-briefcase"></i>
            </div>

            <h5 class="mt-2">Engagements</h5>

            <small class="text-muted">
                Audit assignments
            </small>

        </div>

    </a>
</div>
                <div class="col-md-3">
                    <div class="card card-box p-3 text-center">
                        <div class="stat-icon text-warning">
                            <i class="bi bi-exclamation-triangle"></i>
                        </div>
                        <h5 class="mt-2">Findings</h5>
                        <small class="text-muted">Audit issues</small>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="card card-box p-3 text-center">
                        <div class="stat-icon text-danger">
                            <i class="bi bi-graph-up"></i>
                        </div>
                        <h5 class="mt-2">Reports</h5>
                        <small class="text-muted">Audit reports</small>
                    </div>
                </div>

            </div>

        </div>

    </div>

</div>

</body>
</html>