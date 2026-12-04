
<?php

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
ini_set('log_errors', '1');
error_reporting(E_ALL);
// ======================================================
// HAB AUDIT ERP - USER MANAGEMENT
// ======================================================
require_once __DIR__ . '/../../includes/auth.php';
require_admin();
require_once __DIR__ . '/../../config/database.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$error = $success = '';
$editUser = null;

// ======================================================
// CSRF TOKEN
// ======================================================

if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token']) ||
    $_SESSION['csrf_token'] === ''
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

   $token = $_SESSION['csrf_token'];
// LOAD ROLES

$roles = $conn->query("SELECT role_id, role_name FROM roles ORDER BY role_name")->fetchAll(PDO::FETCH_ASSOC);

// ======================================================
// PROCESS FORMS
// ======================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
       if (empty($_POST['csrf_token'])) {
    error_log("HAB ERP: CSRF token missing from submitted form.");
    throw new Exception("Security token missing. Please refresh the page.");
}

if (!hash_equals($token, (string)$_POST['csrf_token'])) {
    error_log("HAB ERP: CSRF token mismatch.");
    error_log("Session ID: " . session_id());
    error_log("Session token fingerprint: " . hash('sha256', $token));
    error_log("Submitted token fingerprint: " . hash('sha256', (string)$_POST['csrf_token']));

    throw new Exception("Security token mismatch. Please refresh the page.");
}

        $action = $_POST['action'] ?? '';

        // CREATE USER
        // ======================================================
// PROCESS FORMS
// ======================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (empty($_POST['csrf_token'])) {
            error_log("HAB ERP: CSRF token missing.");
            throw new Exception("Security token missing. Please refresh the page.");
        }

        if (!hash_equals($token, (string)$_POST['csrf_token'])) {
            error_log("HAB ERP: CSRF token mismatch.");
            error_log("Session ID: " . session_id());
            error_log("Session token fingerprint: " . hash('sha256', $token));
            error_log("Submitted token fingerprint: " . hash('sha256', (string)$_POST['csrf_token']));
            throw new Exception("Security token mismatch. Please refresh the page.");
        }

        $action = $_POST['action'] ?? '';

        // CREATE USER
        if ($action === 'create') {
            $first = trim($_POST['first_name'] ?? '');
            $last = trim($_POST['last_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $role = filter_var($_POST['role_id'] ?? '', FILTER_VALIDATE_INT);
            $pass = $_POST['password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';

            if (!$first || !$email || !$role || !$pass || !$confirm)
                throw new Exception("Complete all required fields.");
            if (!filter_var($email, FILTER_VALIDATE_EMAIL))
                throw new Exception("Invalid email address.");
            if (strlen($pass) < 12)
                throw new Exception("Password must contain at least 12 characters.");
            if ($pass !== $confirm)
                throw new Exception("Passwords do not match.");

            $check = $conn->prepare("SELECT role_id FROM roles WHERE role_id=?");
            $check->execute([$role]);
            if (!$check->fetchColumn()) throw new Exception("Invalid role selected.");

            $check = $conn->prepare("SELECT user_id FROM users WHERE email=?");
            $check->execute([$email]);
            if ($check->fetchColumn()) throw new Exception("Email already registered.");

            $stmt = $conn->prepare("INSERT INTO users (role_id,first_name,last_name,email,password,status) VALUES (?,?,?,?,?,'Active')");
            $stmt->execute([$role,$first,$last ?: null,$email,password_hash($pass,PASSWORD_DEFAULT)]);
            header("Location: create_user.php?created=1");
            exit();
        }

        // EDIT USER AND OPTIONAL PASSWORD RENEWAL
        elseif ($action === 'update') {
            $id = filter_var($_POST['user_id'] ?? '', FILTER_VALIDATE_INT);
            $first = trim($_POST['first_name'] ?? '');
            $last = trim($_POST['last_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $role = filter_var($_POST['role_id'] ?? '', FILTER_VALIDATE_INT);
            $pass = $_POST['password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';

            if (!$id || !$first || !$email || !$role)
                throw new Exception("Complete all required fields.");
            if (!filter_var($email, FILTER_VALIDATE_EMAIL))
                throw new Exception("Invalid email address.");

            $check = $conn->prepare("SELECT user_id,role_id FROM users WHERE user_id=?");
            $check->execute([$id]);
            $oldUser = $check->fetch(PDO::FETCH_ASSOC);
            if (!$oldUser) throw new Exception("User not found.");

            $check = $conn->prepare("SELECT role_name FROM roles WHERE role_id=?");
            $check->execute([$role]);
            $newRole = $check->fetchColumn();
            if (!$newRole) throw new Exception("Invalid role selected.");

            // PREVENT SELF-DEMOTION
            if ((int)$id === (int)$_SESSION['user_id']) {
                $check = $conn->prepare("SELECT role_name FROM roles WHERE role_id=?");
                $check->execute([$oldUser['role_id']]);
                if (strtolower((string)$check->fetchColumn()) === 'administrator' && strtolower($newRole) !== 'administrator')
                    throw new Exception("You cannot remove your own Administrator role.");
            }

            // CHECK DUPLICATE EMAIL
            $check = $conn->prepare("SELECT user_id FROM users WHERE email=? AND user_id<>?");
            $check->execute([$email,$id]);
            if ($check->fetchColumn()) throw new Exception("Email already belongs to another user.");

            if ($pass !== '' || $confirm !== '') {
                if (strlen($pass) < 12) throw new Exception("New password must contain at least 12 characters.");
                if ($pass !== $confirm) throw new Exception("Passwords do not match.");

                $stmt = $conn->prepare("UPDATE users SET first_name=?,last_name=?,email=?,role_id=?,password=? WHERE user_id=?");
                $stmt->execute([$first,$last ?: null,$email,$role,password_hash($pass,PASSWORD_DEFAULT),$id]);
            } else {
                $stmt = $conn->prepare("UPDATE users SET first_name=?,last_name=?,email=?,role_id=? WHERE user_id=?");
                $stmt->execute([$first,$last ?: null,$email,$role,$id]);
            }

            header("Location: create_user.php?updated=1");
            exit();
        }

        // ACTIVATE / DEACTIVATE USER
        elseif ($action === 'status') {
            $id = filter_var($_POST['user_id'] ?? '', FILTER_VALIDATE_INT);
            $status = $_POST['status'] ?? '';

            if (!$id || !in_array($status,['Active','Inactive'],true))
                throw new Exception("Invalid account status.");
            if ((int)$id === (int)$_SESSION['user_id'] && $status === 'Inactive')
                throw new Exception("You cannot deactivate your own account.");

            $check = $conn->prepare("SELECT user_id FROM users WHERE user_id=?");
            $check->execute([$id]);
            if (!$check->fetchColumn()) throw new Exception("User not found.");

            $stmt = $conn->prepare("UPDATE users SET status=? WHERE user_id=?");
            $stmt->execute([$status,$id]);
            header("Location: create_user.php?status=1");
            exit();
        } else {
            throw new Exception("Invalid action.");
        }

    } catch (PDOException $e) {
        error_log("HAB Audit ERP: ".$e->getMessage());
        $error = "Database error. Please check the system error log.";
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Redirect after either type of successful update
header("Location: create_user.php?updated=1");
exit();
        // EDIT USER AND OPTIONAL PASSWORD RENEWAL
        elseif ($action === 'update') {
            $id = filter_var($_POST['user_id'] ?? '', FILTER_VALIDATE_INT);
            $first = trim($_POST['first_name'] ?? '');
            $last = trim($_POST['last_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $role = filter_var($_POST['role_id'] ?? '', FILTER_VALIDATE_INT);
            $pass = $_POST['password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';

            if (!$id || !$first || !$email || !$role)
                throw new Exception("Complete all required fields.");
            if (!filter_var($email,FILTER_VALIDATE_EMAIL))
                throw new Exception("Invalid email address.");

            $check = $conn->prepare("SELECT user_id,role_id FROM users WHERE user_id=?");
            $check->execute([$id]);
            $oldUser = $check->fetch(PDO::FETCH_ASSOC);
            if (!$oldUser) throw new Exception("User not found.");

            $check = $conn->prepare("SELECT role_name FROM roles WHERE role_id=?");
            $check->execute([$role]);
            $newRole = $check->fetchColumn();
            if (!$newRole) throw new Exception("Invalid role selected.");

            // PREVENT SELF-DEMOTION
            if ((int)$id === (int)$_SESSION['user_id']) {
                $check = $conn->prepare("SELECT role_name FROM roles WHERE role_id=?");
                $check->execute([$oldUser['role_id']]);
                if (strtolower((string)$check->fetchColumn()) === 'administrator' &&
                    strtolower($newRole) !== 'administrator')
                    throw new Exception("You cannot remove your own Administrator role.");
            }

            // CHECK DUPLICATE EMAIL
            $check = $conn->prepare("SELECT user_id FROM users WHERE email=? AND user_id<>?");
            $check->execute([$email,$id]);
            if ($check->fetchColumn()) throw new Exception("Email already belongs to another user.");

            if ($pass !== '' || $confirm !== '') {
                if (strlen($pass) < 12) throw new Exception("New password must contain at least 12 characters.");
                if ($pass !== $confirm) throw new Exception("Passwords do not match.");

                $stmt = $conn->prepare("UPDATE users SET first_name=?,last_name=?,email=?,role_id=?,password=? WHERE user_id=?");
                $stmt->execute([$first,$last ?: null,$email,$role,password_hash($pass,PASSWORD_DEFAULT),$id]);
                $success = "User details and password updated successfully.";
                header("Location: create_user.php?updated=1");
                      exit();
            } else {
                $stmt = $conn->prepare("UPDATE users SET first_name=?,last_name=?,email=?,role_id=? WHERE user_id=?");
                $stmt->execute([$first,$last ?: null,$email,$role,$id]);
                $success = "User details updated successfully.";
            }
        }

        // ACTIVATE / DEACTIVATE USER
        elseif ($action === 'status') {
            $id = filter_var($_POST['user_id'] ?? '', FILTER_VALIDATE_INT);
            $status = $_POST['status'] ?? '';

            if (!$id || !in_array($status,['Active','Inactive'],true))
                throw new Exception("Invalid account status.");
            if ((int)$id === (int)$_SESSION['user_id'] && $status === 'Inactive')
                throw new Exception("You cannot deactivate your own account.");

            $check = $conn->prepare("SELECT user_id FROM users WHERE user_id=?");
            $check->execute([$id]);
            if (!$check->fetchColumn()) throw new Exception("User not found.");

            $stmt = $conn->prepare("UPDATE users SET status=? WHERE user_id=?");
            $stmt->execute([$status,$id]);
            $success = "Account status updated.";
        } else {
            throw new Exception("Invalid action.");
        }

        

    } catch (PDOException $e) {
        error_log("HAB Audit ERP: ".$e->getMessage());
        $error = "Database error. Please check the system error log.";
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// ======================================================
// LOAD EDIT USER
// ======================================================
$editId = filter_input(INPUT_GET,'edit',FILTER_VALIDATE_INT);
if ($editId) {
    $stmt = $conn->prepare("SELECT user_id,first_name,last_name,email,role_id FROM users WHERE user_id=?");
    $stmt->execute([$editId]);
    $editUser = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$editUser) $error = "Selected user not found.";
}

// LOAD REGISTERED USERS
$users = $conn->query("
    SELECT u.user_id,u.first_name,u.last_name,u.email,u.status,u.created_at,r.role_name
    FROM users u LEFT JOIN roles r ON u.role_id=r.role_id
    ORDER BY u.user_id DESC
")->fetchAll(PDO::FETCH_ASSOC);

// PAGE HEADER
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.user-panel{
    background:#fff;
    border:1px solid #e9edf2;
    border-radius:8px;
    padding:12px;
    margin-bottom:12px;
    box-shadow:0 2px 6px #00000008;
}
.user-title{font-size:19px;font-weight:700;color:#263445}
.form-label{font-size:12px;font-weight:600;margin-bottom:3px;color:#435166}
.form-control,.form-select{
    font-size:13px;
    height:34px;
    padding:5px 9px;
    border-radius:5px;
}
.input-group .form-control{border-radius:5px 0 0 5px}
.password-toggle{
    font-size:11px;
    min-width:52px;
    padding:4px 7px;
}
.table th,.table td{font-size:12px;padding:6px;vertical-align:middle}
.section-label{font-size:12px;font-weight:700;color:#64748b}
</style>

<div class="container-fluid">
<div class="row">
<?php require_once __DIR__ . '/../../includes/sidebar-1.php'; ?>

<div class="col-md-10 p-3">

<!-- PAGE HEADER -->
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="user-title mb-1">User Management</h4>
        <small class="text-muted">Create, edit and manage system users.</small>
    </div>
    <a href="/audit_erp/modules/dashboard/index.php" class="btn btn-sm btn-outline-secondary">← Dashboard</a>
</div>

<!-- ALERTS -->
<?php if ($success): ?><div class="alert alert-success py-2"><?= htmlspecialchars($success) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<!-- CREATE / EDIT FORM -->
<div class="user-panel">
    <h6 class="mb-3 fw-bold">
        <?= $editUser ? '✎ Edit User' : '+ Create New User' ?>
    </h6>

    <form method="POST" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
        <input type="hidden" name="action" value="<?= $editUser ? 'update' : 'create' ?>">
        <?php if ($editUser): ?>
            <input type="hidden" name="user_id" value="<?= (int)$editUser['user_id'] ?>">
        <?php endif; ?>

        <div class="row g-2">

            <div class="col-md-4">
                <label class="form-label">First Name *</label>
                <input type="text" name="first_name" class="form-control" required value="<?= htmlspecialchars($editUser['first_name'] ?? '') ?>">
            </div>

            <div class="col-md-4">
                <label class="form-label">Last Name</label>
                <input type="text" name="last_name" class="form-control" value="<?= htmlspecialchars($editUser['last_name'] ?? '') ?>">
            </div>

            <div class="col-md-4">
                <label class="form-label">Email Address *</label>
                <input type="email" name="email" class="form-control" required value="<?= htmlspecialchars($editUser['email'] ?? '') ?>">
            </div>

            <div class="col-md-4">
                <label class="form-label">User Role *</label>
                <select name="role_id" class="form-select" required>
                    <option value="">Select Role</option>
                    <?php foreach ($roles as $r): ?>
                    <option value="<?= (int)$r['role_id'] ?>" <?= (($editUser['role_id'] ?? '') == $r['role_id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($r['role_name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- CREATE PASSWORD FIELDS -->
            <?php if (!$editUser): ?>
            <div class="col-md-4">
                <label class="form-label">Password *</label>
                <div class="input-group">
                    <input type="password" name="password" id="create_password" class="form-control" minlength="12" autocomplete="new-password" required>
                    <button type="button" class="btn btn-outline-secondary password-toggle" onclick="togglePassword('create_password',this)">View</button>
                </div>
            </div>

            <div class="col-md-4">
                <label class="form-label">Confirm Password *</label>
                <div class="input-group">
                    <input type="password" name="confirm_password" id="create_confirm" class="form-control" minlength="12" autocomplete="new-password" required>
                    <button type="button" class="btn btn-outline-secondary password-toggle" onclick="togglePassword('create_confirm',this)">View</button>
                </div>
            </div>
            <?php endif; ?>

            <!-- EDIT / RENEW PASSWORD FIELDS -->
            <?php if ($editUser): ?>
            <div class="col-12 mt-2">
                <hr class="my-1">
                <div class="section-label">CHANGE PASSWORD</div>
                <small class="text-muted">Leave both fields blank to keep the existing password.</small>
            </div>

            <div class="col-md-4">
                <label class="form-label">New Password</label>
                <div class="input-group">
                    <input type="password" name="password" id="edit_password" class="form-control" minlength="12" autocomplete="new-password">
                    <button type="button" class="btn btn-outline-secondary password-toggle" onclick="togglePassword('edit_password',this)">View</button>
                </div>
            </div>

            <div class="col-md-4">
                <label class="form-label">Confirm New Password</label>
                <div class="input-group">
                    <input type="password" name="confirm_password" id="edit_confirm" class="form-control" minlength="12" autocomplete="new-password">
                    <button type="button" class="btn btn-outline-secondary password-toggle" onclick="togglePassword('edit_confirm',this)">View</button>
                </div>
            </div>
            <?php endif; ?>

        </div>

        <!-- FORM BUTTONS -->
        <div class="mt-3 d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-primary px-3">
                <?= $editUser ? 'Save Changes' : 'Create User' ?>
            </button>
            <?php if ($editUser): ?>
                <a href="create_user.php" class="btn btn-sm btn-light border">Cancel</a>
            <?php else: ?>
                <button type="reset" class="btn btn-sm btn-light border">Clear</button>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- REGISTERED USERS TABLE -->
<div class="user-panel">
    <h6 class="fw-bold mb-3">Registered Users</h6>
    <div class="table-responsive">
        <table class="table table-bordered table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th>#</th><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Created</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($users): foreach ($users as $i => $u): ?>
                <tr>
                    <td><?= $i+1 ?></td>
                    <td><?= htmlspecialchars(trim($u['first_name'].' '.$u['last_name'])) ?></td>
                    <td><?= htmlspecialchars($u['email']) ?></td>
                    <td><?= htmlspecialchars($u['role_name'] ?? 'Unassigned') ?></td>
                    <td>
                        <span class="badge <?= $u['status'] === 'Active' ? 'bg-success' : 'bg-secondary' ?>">
                            <?= htmlspecialchars($u['status'] ?? 'Inactive') ?>
                        </span>
                    </td>
                    <td><?= htmlspecialchars($u['created_at'] ?? '') ?></td>
                    <td>
                        <div class="d-flex gap-1 flex-wrap">
                            <a href="create_user.php?edit=<?= (int)$u['user_id'] ?>" class="btn btn-sm btn-primary">Edit</a>
                            <?php if ((int)$u['user_id'] !== (int)$_SESSION['user_id']): ?>
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                <input type="hidden" name="action" value="status">
                                <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                                <input type="hidden" name="status" value="<?= $u['status'] === 'Active' ? 'Inactive' : 'Active' ?>">
                                <button type="submit" class="btn btn-sm <?= $u['status'] === 'Active' ? 'btn-outline-danger' : 'btn-outline-success' ?>" onclick="return confirm('Change this account status?')">
                                    <?= $u['status'] === 'Active' ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; else: ?>
                <tr><td colspan="7" class="text-center text-muted">No registered users found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</div>
</div>
</div>

<!-- WORKING VIEW / HIDE PASSWORD SCRIPT -->
<script>
function togglePassword(fieldId, button) {
    const input = document.getElementById(fieldId);
    if (!input) return;

    const visible = input.type === 'password';
    input.type = visible ? 'text' : 'password';
    button.textContent = visible ? 'Hide' : 'View';
    button.setAttribute('aria-label', visible ? 'Hide password' : 'View password');
    button.setAttribute('title', visible ? 'Hide password' : 'View password');
}
</script>
<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>