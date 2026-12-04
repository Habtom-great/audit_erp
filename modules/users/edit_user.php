<?php
require_once __DIR__ . '/users_common.php';

$error = '';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    users_redirect('users_list.php');
}

$stmt = $conn->prepare('SELECT first_name, last_name, email, role_id FROM users WHERE user_id = ? LIMIT 1');
$stmt->execute([$id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user) {
    users_redirect('users_list.php');
}

$first_name = (string)$user['first_name'];
$last_name  = (string)$user['last_name'];
$email      = (string)$user['email'];
$role_id    = (string)$user['role_id'];
$currentUserId = (int)($_SESSION['user_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        users_verify_csrf();

        if ((int)($_POST['user_id'] ?? 0) !== $id) {
            throw new RuntimeException('Invalid user request.');
        }

        $first_name = trim($_POST['first_name'] ?? '');
        $last_name  = trim($_POST['last_name'] ?? '');
        $email      = trim($_POST['email'] ?? '');
        $role_id    = (string)($_POST['role_id'] ?? '');
        $password   = $_POST['password'] ?? '';
        $confirm    = $_POST['confirm_password'] ?? '';

        if ($first_name === '' || $email === '' || $role_id === '') {
            throw new RuntimeException('Complete all required fields.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid email address.');
        }
        if (!ctype_digit($role_id)) {
            throw new RuntimeException('Invalid user role.');
        }

        $roleStmt = $conn->prepare('SELECT role_name FROM roles WHERE role_id = ? LIMIT 1');
        $roleStmt->execute([$role_id]);
        $selectedRole = $roleStmt->fetch(PDO::FETCH_ASSOC);
        if (!$selectedRole) {
            throw new RuntimeException('Selected role does not exist.');
        }

        if ($id === $currentUserId && $selectedRole['role_name'] !== 'Administrator') {
            throw new RuntimeException('You cannot remove your own Administrator role.');
        }

        $emailStmt = $conn->prepare('SELECT 1 FROM users WHERE email = ? AND user_id != ? LIMIT 1');
        $emailStmt->execute([$email, $id]);
        if ($emailStmt->fetchColumn()) {
            throw new RuntimeException('Email address is already registered.');
        }

        $updatePassword = ($password !== '' || $confirm !== '');
        if ($updatePassword) {
            if (strlen($password) < 12) {
                throw new RuntimeException('Password must contain at least 12 characters.');
            }
            if ($password !== $confirm) {
                throw new RuntimeException('Passwords do not match.');
            }
        }

        $sql = 'UPDATE users SET first_name = ?, last_name = ?, email = ?, role_id = ?'
            . ($updatePassword ? ', password = ?' : '')
            . ' WHERE user_id = ?';

        $params = [$first_name, $last_name, $email, (int)$role_id];
        if ($updatePassword) {
            $params[] = password_hash($password, PASSWORD_DEFAULT);
        }
        $params[] = $id;

        $updateStmt = $conn->prepare($sql);
        $updateStmt->execute($params);

        users_redirect('users_list.php?updated=1');
    } catch (PDOException $e) {
        error_log('Edit User Error: ' . $e->getMessage());
        $error = 'Unable to update user. Please try again.';
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }
}

$roles = $conn->query('SELECT role_id, role_name FROM roles ORDER BY role_name')->fetchAll(PDO::FETCH_ASSOC);
$token = users_csrf_token();

require_once __DIR__ . '/../../includes/header-1.php';
require_once __DIR__ . '/../../includes/sidebar-1.php';
?>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0">Edit User</h4>
        <a href="users_list.php" class="btn btn-sm btn-secondary">Back to Users</a>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger py-2"><?= users_escape($error) ?></div>
    <?php endif; ?>

    <div class="card shadow-sm" style="max-width:700px; margin:0 auto;">
        <div class="card-body p-3">
            <form method="POST" action="edit_user.php?id=<?= $id ?>">
                <input type="hidden" name="csrf_token" value="<?= users_escape($token) ?>">
                <input type="hidden" name="user_id" value="<?= $id ?>">

                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label mb-1">First Name *</label>
                        <input type="text" name="first_name" class="form-control form-control-sm"
                               value="<?= users_escape($first_name) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label mb-1">Last Name</label>
                        <input type="text" name="last_name" class="form-control form-control-sm"
                               value="<?= users_escape($last_name) ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label mb-1">Email Address *</label>
                        <input type="email" name="email" class="form-control form-control-sm"
                               value="<?= users_escape($email) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label mb-1">User Role *</label>
                        <select name="role_id" class="form-select form-select-sm" required>
                            <?php foreach ($roles as $role): ?>
                                <option value="<?= users_escape((string)$role['role_id']) ?>"
                                    <?= $role_id === (string)$role['role_id'] ? 'selected' : '' ?>>
                                    <?= users_escape((string)$role['role_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label mb-1">New Password</label>
                        <div class="input-group input-group-sm">
                            <input type="password" name="password" id="password" class="form-control"
                                   minlength="12" autocomplete="new-password">
                            <button type="button" class="btn btn-outline-secondary d-flex align-items-center"
                                    onclick="togglePassword('password', this)" aria-label="Toggle password visibility">
                                <svg class="icon-eye" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                </svg>
                                <svg class="icon-eye-off d-none" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                                    <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                                    <line x1="1" y1="1" x2="23" y2="23"></line>
                                </svg>
                            </button>
                        </div>
                        <small class="text-muted">Leave blank to keep current password.</small>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label mb-1">Confirm New Password</label>
                        <div class="input-group input-group-sm">
                            <input type="password" name="confirm_password" id="confirm_password" class="form-control"
                                   minlength="12" autocomplete="new-password">
                            <button type="button" class="btn btn-outline-secondary d-flex align-items-center"
                                    onclick="togglePassword('confirm_password', this)" aria-label="Toggle confirm password visibility">
                                <svg class="icon-eye" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                </svg>
                                <svg class="icon-eye-off d-none" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                                    <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                                    <line x1="1" y1="1" x2="23" y2="23"></line>
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="mt-3">
                    <button type="submit" class="btn btn-sm btn-primary">Save Changes</button>
                    <a href="users_list.php" class="btn btn-sm btn-light">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function togglePassword(id, button) {
    const input = document.getElementById(id);
    const eyeOpen = button.querySelector('.icon-eye');
    const eyeOff = button.querySelector('.icon-eye-off');
    if (!input || !eyeOpen || !eyeOff) return;

    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    eyeOpen.classList.toggle('d-none', show);
    eyeOff.classList.toggle('d-none', !show);
}
</script>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>