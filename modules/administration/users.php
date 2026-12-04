<?php
// KG Certified Audit Firm - User Management (modules/administration/users.php)
require_once __DIR__ . '/../../includes/access_control.php';
kg_require_permission('users', 'view');

global $conn;
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$escape = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$currentUserId = (int)kg_current_user_id();

$currentStmt = $conn->prepare(
    'SELECT u.user_id, u.role_id, r.role_name
     FROM users u LEFT JOIN roles r ON r.role_id = u.role_id
     WHERE u.user_id = ? LIMIT 1'
);
$currentStmt->execute([$currentUserId]);
$currentUser = $currentStmt->fetch(PDO::FETCH_ASSOC);

if (!$currentUser) {
    http_response_code(403);
    exit('Your user account could not be verified.');
}

$isAdministrator = strtolower(trim((string)($currentUser['role_name'] ?? ''))) === 'administrator';

if (empty($_SESSION['kg_csrf_token'])) {
    $_SESSION['kg_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['kg_csrf_token'];

$flash = $_SESSION['kg_users_flash'] ?? null;
unset($_SESSION['kg_users_flash']);

function kg_users_redirect(string $message, string $type = 'success', ?int $editId = null): never
{
    $_SESSION['kg_users_flash'] = ['message' => $message, 'type' => $type];
    $url = '/modules/administration/users.php' . ($editId !== null ? '?edit=' . $editId : '');
    header('Location: ' . $url);
    exit;
}

function kg_users_log(PDO $conn, int $userId, string $action, string $description): void
{
    try {
        $stmt = $conn->prepare(
            'INSERT INTO audit_logs (user_id, action, description, ip_address)
             VALUES (:user_id, :action, :description, :ip)'
        );
        $stmt->execute([
            ':user_id'     => $userId,
            ':action'      => $action,
            ':description' => $description,
            ':ip'          => substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45),
        ]);
    } catch (Throwable $e) {
        error_log('KG User Management Log Error: ' . $e->getMessage());
    }
}

function kg_users_has_other_active_admin(PDO $conn, int $targetId): bool
{
    $stmt = $conn->prepare(
        "SELECT COUNT(*) FROM users u
         INNER JOIN roles r ON r.role_id = u.role_id
         WHERE r.role_name = 'Administrator' AND u.status = 'Active' AND u.user_id <> ?"
    );
    $stmt->execute([$targetId]);
    return (int)$stmt->fetchColumn() > 0;
}

function kg_users_fetch_role(PDO $conn, int $roleId): ?array
{
    $stmt = $conn->prepare('SELECT role_id, role_name FROM roles WHERE role_id = ? LIMIT 1');
    $stmt->execute([$roleId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function kg_users_email_exists(PDO $conn, string $email, ?int $excludeId = null): bool
{
    $sql = 'SELECT 1 FROM users WHERE email = ?' . ($excludeId !== null ? ' AND user_id <> ?' : '') . ' LIMIT 1';
    $stmt = $conn->prepare($sql);
    $stmt->execute($excludeId !== null ? [$email, $excludeId] : [$email]);
    return (bool)$stmt->fetchColumn();
}

function kg_users_assert_admin_assignment(array $role, bool $isAdmin): void
{
    if (strtolower((string)$role['role_name']) === 'administrator' && !$isAdmin) {
        http_response_code(403);
        exit('Only an Administrator may assign the Administrator role.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($postedToken) || !hash_equals($csrfToken, $postedToken)) {
        kg_users_redirect('Your security token expired. Please try again.', 'danger');
    }

    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'create') {
        if (!kg_has_permission('users', 'create')) {
            http_response_code(403);
            exit('You do not have permission to create users.');
        }

        $firstName = trim((string)($_POST['first_name'] ?? ''));
        $lastName  = trim((string)($_POST['last_name'] ?? ''));
        $email     = strtolower(trim((string)($_POST['email'] ?? '')));
        $password  = (string)($_POST['password'] ?? '');
        $roleId    = filter_var($_POST['role_id'] ?? null, FILTER_VALIDATE_INT);

        if ($firstName === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$roleId) {
            kg_users_redirect('Please provide a valid first name, email and role.', 'danger');
        }
        if (strlen($firstName) > 100 || strlen($lastName) > 100 || strlen($email) > 150) {
            kg_users_redirect('One or more fields exceed the permitted length.', 'danger');
        }
        if (strlen($password) < 12) {
            kg_users_redirect('The initial password must contain at least 12 characters.', 'danger');
        }

        $selectedRole = kg_users_fetch_role($conn, $roleId);
        if (!$selectedRole) {
            kg_users_redirect('The selected role does not exist.', 'danger');
        }
        kg_users_assert_admin_assignment($selectedRole, $isAdministrator);

        if (kg_users_email_exists($conn, $email)) {
            kg_users_redirect('This email address is already registered.', 'danger');
        }

        try {
            $conn->beginTransaction();
            $stmt = $conn->prepare(
                "INSERT INTO users (role_id, first_name, last_name, email, password, status)
                 VALUES (?, ?, ?, ?, ?, 'Active')"
            );
            $stmt->execute([
                $roleId,
                $firstName,
                $lastName !== '' ? $lastName : null,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
            ]);
            $newUserId = (int)$conn->lastInsertId();
            kg_users_log($conn, $currentUserId, 'USER_CREATED', "Created user account #{$newUserId}: {$email}");
            $conn->commit();
            kg_users_redirect('New user account created successfully.');
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log('KG User Creation Error: ' . $e->getMessage());
            kg_users_redirect('Unable to create the user account. Please check the server error log.', 'danger');
        }
    } elseif ($action === 'update') {
        if (!kg_has_permission('users', 'edit')) {
            http_response_code(403);
            exit('You do not have permission to edit users.');
        }

        $targetId    = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
        $firstName   = trim((string)($_POST['first_name'] ?? ''));
        $lastName    = trim((string)($_POST['last_name'] ?? ''));
        $email       = strtolower(trim((string)($_POST['email'] ?? '')));
        $roleId      = filter_var($_POST['role_id'] ?? null, FILTER_VALIDATE_INT);
        $newPassword = (string)($_POST['password'] ?? '');

        if (!$targetId || $firstName === '' || !$roleId || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            kg_users_redirect('Please complete all required fields correctly.', 'danger', $targetId ?: null);
        }
        if (strlen($firstName) > 100 || strlen($lastName) > 100 || strlen($email) > 150) {
            kg_users_redirect('One or more fields exceed the permitted length.', 'danger', $targetId);
        }
        if ($targetId === $currentUserId) {
            kg_users_redirect('Use your own profile settings to change your personal details.', 'warning');
        }

        $targetStmt = $conn->prepare(
            'SELECT u.user_id, u.role_id, u.status, r.role_name
             FROM users u LEFT JOIN roles r ON r.role_id = u.role_id
             WHERE u.user_id = ? LIMIT 1'
        );
        $targetStmt->execute([$targetId]);
        $target = $targetStmt->fetch(PDO::FETCH_ASSOC);
        if (!$target) {
            kg_users_redirect('User account not found.', 'danger');
        }

        $selectedRole = kg_users_fetch_role($conn, $roleId);
        if (!$selectedRole) {
            kg_users_redirect('Selected role does not exist.', 'danger', $targetId);
        }
        kg_users_assert_admin_assignment($selectedRole, $isAdministrator);

        $wasActiveAdmin = $target['status'] === 'Active' && strtolower((string)($target['role_name'] ?? '')) === 'administrator';
        $willRemainActiveAdmin = $target['status'] === 'Active' && strtolower((string)$selectedRole['role_name']) === 'administrator';
        if ($wasActiveAdmin && !$willRemainActiveAdmin && !kg_users_has_other_active_admin($conn, $targetId)) {
            kg_users_redirect('You cannot remove the last active Administrator.', 'danger', $targetId);
        }

        if (kg_users_email_exists($conn, $email, $targetId)) {
            kg_users_redirect('This email address is already used by another account.', 'danger', $targetId);
        }

        if ($newPassword !== '' && strlen($newPassword) < 12) {
            kg_users_redirect('A new password must contain at least 12 characters.', 'danger', $targetId);
        }

        try {
            $conn->beginTransaction();
            $updatePass = $newPassword !== '';
            $sql = 'UPDATE users SET first_name = ?, last_name = ?, email = ?, role_id = ?'
                . ($updatePass ? ', password = ?' : '')
                . ' WHERE user_id = ?';
            $params = [$firstName, $lastName !== '' ? $lastName : null, $email, $roleId];
            if ($updatePass) {
                $params[] = password_hash($newPassword, PASSWORD_DEFAULT);
            }
            $params[] = $targetId;

            $conn->prepare($sql)->execute($params);
            kg_users_log($conn, $currentUserId, 'USER_UPDATED', "Updated user account #{$targetId}: {$email}");
            $conn->commit();
            kg_users_redirect('User account updated successfully.');
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log('KG User Update Error: ' . $e->getMessage());
            kg_users_redirect('Unable to update the user account.', 'danger', $targetId);
        }
    } elseif ($action === 'toggle_status') {
        if (!kg_has_permission('users', 'edit')) {
            http_response_code(403);
            exit('You do not have permission to change account status.');
        }

        $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$targetId) {
            kg_users_redirect('Invalid user account.', 'danger');
        }
        if ($targetId === $currentUserId) {
            kg_users_redirect('You cannot deactivate your own account.', 'warning');
        }

        try {
            $conn->beginTransaction();
            $targetStmt = $conn->prepare(
                'SELECT u.user_id, u.status, r.role_name
                 FROM users u LEFT JOIN roles r ON r.role_id = u.role_id
                 WHERE u.user_id = ? FOR UPDATE'
            );
            $targetStmt->execute([$targetId]);
            $target = $targetStmt->fetch(PDO::FETCH_ASSOC);
            if (!$target) {
                $conn->rollBack();
                kg_users_redirect('User account not found.', 'danger');
            }

            $newStatus = $target['status'] === 'Active' ? 'Inactive' : 'Active';
            if (
                $target['status'] === 'Active' &&
                strtolower((string)($target['role_name'] ?? '')) === 'administrator' &&
                !kg_users_has_other_active_admin($conn, $targetId)
            ) {
                $conn->rollBack();
                kg_users_redirect('You cannot deactivate the last active Administrator.', 'danger');
            }

            $conn->prepare('UPDATE users SET status = ? WHERE user_id = ?')->execute([$newStatus, $targetId]);
            kg_users_log($conn, $currentUserId, 'USER_STATUS_CHANGED', "Changed user account #{$targetId} status to {$newStatus}");
            $conn->commit();
            kg_users_redirect("User account status changed to {$newStatus}.");
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log('KG User Status Error: ' . $e->getMessage());
            kg_users_redirect('Unable to change account status.', 'danger');
        }
    } else {
        http_response_code(400);
        exit('Invalid user management action.');
    }
}

$roles = $conn->query('SELECT role_id, role_name, description FROM roles ORDER BY role_id ASC')->fetchAll(PDO::FETCH_ASSOC);

$search = trim((string)($_GET['q'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));

$sql = 'SELECT u.user_id, u.first_name, u.last_name, u.email, u.status, u.created_at, u.role_id, r.role_name
        FROM users u LEFT JOIN roles r ON r.role_id = u.role_id
        WHERE 1 = 1';
$params = [];

if ($search !== '') {
    $sql .= ' AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR r.role_name LIKE ?)';
    $term = '%' . $search . '%';
    array_push($params, $term, $term, $term, $term);
}
if (in_array($statusFilter, ['Active', 'Inactive'], true)) {
    $sql .= ' AND u.status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY u.user_id DESC';

$listStmt = $conn->prepare($sql);
$listStmt->execute($params);
$users = $listStmt->fetchAll(PDO::FETCH_ASSOC);

$counts = $conn->query(
    "SELECT COUNT(*) AS total_u,
            SUM(status = 'Active') AS active_u,
            SUM(status = 'Inactive') AS inactive_u
     FROM users"
)->fetch(PDO::FETCH_ASSOC);
$totalUsers = (int)($counts['total_u'] ?? 0);
$activeUsers = (int)($counts['active_u'] ?? 0);
$inactiveUsers = (int)($counts['inactive_u'] ?? 0);

$editUser = null;
$editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
if ($editId) {
    if (!kg_has_permission('users', 'edit')) {
        http_response_code(403);
        exit('You do not have permission to edit users.');
    }
    if ($editId === $currentUserId) {
        kg_users_redirect('Use your profile settings to update your own account.');
    }
    $editStmt = $conn->prepare(
        'SELECT user_id, first_name, last_name, email, role_id, status FROM users WHERE user_id = ? LIMIT 1'
    );
    $editStmt->execute([$editId]);
    $editUser = $editStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

$pageTitle = 'User Management';
require_once __DIR__ . '/../../includes/header-1.php';

$canCreate = kg_has_permission('users', 'create');
$canEdit = kg_has_permission('users', 'edit');
?>

<style>
    .kg-users-page { color: #24364b; }
    .kg-users-heading { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; margin-bottom: 25px; }
    .kg-users-heading h2 { color: #142b49; font-size: 23px; font-weight: 800; margin: 0; }
    .kg-users-heading p { color: #8390a0; font-size: 12px; margin: 6px 0 0; }
    .kg-user-stat { background: #fff; border: 1px solid #e8edf3; border-radius: 10px; padding: 20px; height: 100%; box-shadow: 0 3px 12px rgba(20,43,73,.025); }
    .kg-user-stat small { display: block; color: #8491a1; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; }
    .kg-user-stat strong { display: block; color: #142b49; font-size: 27px; margin-top: 8px; }
    .kg-user-panel { background: #fff; border: 1px solid #e8edf3; border-radius: 10px; padding: 23px; margin-bottom: 23px; box-shadow: 0 3px 12px rgba(20,43,73,.025); }
    .kg-user-panel h5 { color: #142b49; font-weight: 800; font-size: 15px; margin-bottom: 20px; }
    .kg-user-panel .form-label { color: #536276; font-size: 12px; font-weight: 700; }
    .kg-user-panel .form-control, .kg-user-panel .form-select { min-height: 42px; border-color: #dfe5ed; border-radius: 6px; font-size: 13px; }
    .kg-user-panel .form-control:focus, .kg-user-panel .form-select:focus { border-color: #c49a45; box-shadow: 0 0 0 3px rgba(196,154,69,.12); }
    .kg-user-table { font-size: 12px; vertical-align: middle; min-width: 780px; }
    .kg-user-table thead th { background: #f6f8fb; color: #637185; font-size: 10px; text-transform: uppercase; letter-spacing: .5px; padding: 14px 12px; white-space: nowrap; }
    .kg-user-table tbody td { padding: 13px 12px; border-color: #edf0f4; }
    .kg-user-name { color: #142b49; font-weight: 700; }
    .kg-user-email { color: #8490a0; font-size: 11px; }
    .kg-role-badge { display: inline-block; padding: 5px 9px; border-radius: 20px; background: #eef2f8; color: #344d6b; font-size: 10px; font-weight: 700; }
    .kg-status-active { background: #e8f7ee; color: #18834b; }
    .kg-status-inactive { background: #fff0ed; color: #c23c2c; }
    .kg-user-action { display: flex; gap: 6px; align-items: center; }
    .kg-user-action .btn { font-size: 11px; white-space: nowrap; }
    .kg-user-search { display: flex; gap: 9px; flex-wrap: wrap; }
    .kg-user-search .form-control, .kg-user-search .form-select { min-height: 40px; font-size: 12px; }
    .kg-user-empty { text-align: center; padding: 45px 15px; color: #8793a2; }
    @media (max-width: 600px) {
        .kg-user-panel { padding: 16px; }
        .kg-users-heading h2 { font-size: 20px; }
    }
</style>

<div class="kg-users-page">
    <div class="kg-users-heading">
        <div>
            <h2>User Management</h2>
            <p>Manage staff accounts, access roles and account status.</p>
        </div>
        <div>
            <span class="kg-role-badge"><i class="bi bi-shield-lock me-1"></i>Administrator Control</span>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= $escape($flash['type']) ?> alert-dismissible fade show">
            <?= $escape($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="kg-user-stat"><small>Total Registered Users</small><strong><?= number_format($totalUsers) ?></strong></div>
        </div>
        <div class="col-12 col-md-4">
            <div class="kg-user-stat"><small>Active Accounts</small><strong><?= number_format($activeUsers) ?></strong></div>
        </div>
        <div class="col-12 col-md-4">
            <div class="kg-user-stat"><small>Inactive Accounts</small><strong><?= number_format($inactiveUsers) ?></strong></div>
        </div>
    </div>

    <?php if ($canCreate || ($canEdit && $editUser)): ?>
        <div class="kg-user-panel">
            <h5><i class="bi bi-person-plus me-2"></i><?= $editUser ? 'Edit User Account' : 'Register New User' ?></h5>
            <form method="POST" action="/modules/administration/users.php">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <input type="hidden" name="action" value="<?= $editUser ? 'update' : 'create' ?>">
                <?php if ($editUser): ?>
                    <input type="hidden" name="user_id" value="<?= (int)$editUser['user_id'] ?>">
                <?php endif; ?>

                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label">First Name *</label>
                        <input type="text" name="first_name" class="form-control" maxlength="100"
                               value="<?= $escape($editUser['first_name'] ?? '') ?>" required>
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label">Last Name</label>
                        <input type="text" name="last_name" class="form-control" maxlength="100"
                               value="<?= $escape($editUser['last_name'] ?? '') ?>">
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label">Email Address *</label>
                        <input type="email" name="email" class="form-control" maxlength="150"
                               value="<?= $escape($editUser['email'] ?? '') ?>" required>
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label"><?= $editUser ? 'New Password (optional)' : 'Initial Password *' ?></label>
                        <input type="password" name="password" class="form-control" minlength="12"
                               autocomplete="new-password" <?= $editUser ? '' : 'required' ?>>
                        <small class="text-muted">
                            <?= $editUser ? 'Leave blank to keep the existing password.' : 'Minimum 12 characters.' ?>
                        </small>
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label">Assign User Role *</label>
                        <select name="role_id" class="form-select" required>
                            <option value="">Select a role</option>
                            <?php foreach ($roles as $role): ?>
                                <?php if (strtolower((string)$role['role_name']) !== 'administrator' || $isAdministrator): ?>
                                    <option value="<?= (int)$role['role_id'] ?>"
                                        <?= (isset($editUser['role_id']) && (int)$editUser['role_id'] === (int)$role['role_id']) ? 'selected' : '' ?>>
                                        <?= $escape($role['role_name']) ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2 mt-4">
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-check-circle me-1"></i><?= $editUser ? 'Save Changes' : 'Create User Account' ?>
                    </button>
                    <?php if ($editUser): ?>
                        <a href="/modules/administration/users.php" class="btn btn-light border px-4">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <div class="kg-user-panel">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
            <h5 class="mb-0"><i class="bi bi-people me-2"></i>Registered Users</h5>
            <span class="text-muted small"><?= count($users) ?> account(s) displayed</span>
        </div>

        <form method="GET" action="/modules/administration/users.php" class="kg-user-search mb-4">
            <input type="text" name="q" class="form-control" style="max-width:280px"
                   placeholder="Search name, email or role..." value="<?= $escape($search) ?>">
            <select name="status" class="form-select" style="max-width:160px">
                <option value="">All Statuses</option>
                <option value="Active" <?= $statusFilter === 'Active' ? 'selected' : '' ?>>Active</option>
                <option value="Inactive" <?= $statusFilter === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
            <button type="submit" class="btn btn-primary btn-sm px-3"><i class="bi bi-search me-1"></i> Search</button>
            <a href="/modules/administration/users.php" class="btn btn-light border btn-sm px-3">Reset</a>
        </form>

        <div class="table-responsive">
            <table class="table kg-user-table mb-0">
                <thead>
                    <tr>
                        <th>User ID</th>
                        <th>User Details</th>
                        <th>Assigned Role</th>
                        <th>Status</th>
                        <th>Registered</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$users): ?>
                    <tr>
                        <td colspan="6">
                            <div class="kg-user-empty"><i class="bi bi-people fs-2 d-block mb-2"></i>No user accounts found.</div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($users as $user): ?>
                        <?php
                        $isSelf = (int)$user['user_id'] === $currentUserId;
                        $isActive = $user['status'] === 'Active';
                        $fullName = trim((string)$user['first_name'] . ' ' . (string)($user['last_name'] ?? ''));
                        ?>
                        <tr>
                            <td>#<?= (int)$user['user_id'] ?></td>
                            <td>
                                <div class="kg-user-name"><?= $escape($fullName) ?></div>
                                <div class="kg-user-email"><?= $escape($user['email']) ?></div>
                            </td>
                            <td><span class="kg-role-badge"><?= $escape($user['role_name'] ?? 'Unassigned') ?></span></td>
                            <td>
                                <span class="kg-role-badge <?= $isActive ? 'kg-status-active' : 'kg-status-inactive' ?>">
                                    <?= $escape($user['status']) ?>
                                </span>
                            </td>
                            <td><?= $escape($user['created_at'] ?? '') ?></td>
                            <td>
                                <div class="kg-user-action">
                                    <?php if ($canEdit && !$isSelf): ?>
                                        <a href="/modules/administration/users.php?edit=<?= (int)$user['user_id'] ?>"
                                           class="btn btn-outline-primary btn-sm">Edit</a>
                                        <form method="POST" action="/modules/administration/users.php" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="user_id" value="<?= (int)$user['user_id'] ?>">
                                            <button type="submit"
                                                    class="btn btn-outline-<?= $isActive ? 'warning' : 'success' ?> btn-sm">
                                                <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                            </button>
                                        </form>
                                    <?php elseif ($isSelf): ?>
                                        <span class="text-muted small">Current Session</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>