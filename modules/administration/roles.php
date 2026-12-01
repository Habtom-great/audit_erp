
<?php
// ==========================================================
// KG CERTIFIED AUDIT FIRM
// ROLE MANAGEMENT MODULE
// Smarter Auditing. Stronger Assurance.
// ==========================================================

require_once __DIR__ . '/../../includes/access_control.php';

kg_require_permission('roles', 'view');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

global $conn;

$pageTitle = 'Role Management';

if (!isset($_SESSION['kg_csrf_token'])) {
    $_SESSION['kg_csrf_token'] = bin2hex(random_bytes(32));
}

function kg_roles_escape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function kg_roles_redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function kg_roles_log(PDO $conn, string $action, string $description): void
{
    try {
        $stmt = $conn->prepare("
            INSERT INTO audit_logs
                (user_id, action, description, ip_address, created_at)
            VALUES
                (:user_id, :action, :description, :ip, NOW())
        ");

        $stmt->execute([
            ':user_id' => $_SESSION['user_id'] ?? null,
            ':action' => $action,
            ':description' => $description,
            ':ip' => $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    } catch (Throwable $e) {
        error_log('KG Role Management log error: ' . $e->getMessage());
    }
}

function kg_roles_is_protected(string $roleName): bool
{
    return in_array(
        strtolower(trim($roleName)),
        ['administrator', 'audit manager', 'auditor'],
        true
    );
}

function kg_roles_require_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['kg_csrf_token'] ?? '', $token)
    ) {
        throw new RuntimeException('Invalid security token. Please refresh the page and try again.');
    }
}

// ==========================================================
// CURRENT USER
// ==========================================================

$currentUserId = (int)($_SESSION['user_id'] ?? 0);

$stmt = $conn->prepare("
    SELECT u.role_id, r.role_name
    FROM users u
    LEFT JOIN roles r ON r.role_id = u.role_id
    WHERE u.user_id = ?
    LIMIT 1
");
$stmt->execute([$currentUserId]);
$currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

$isAdministrator = strtolower(
    (string)($currentUser['role_name'] ?? '')
) === 'administrator';

// ==========================================================
// PERMISSIONS
// ==========================================================

$canCreate = kg_has_permission('roles', 'create');
$canEdit = kg_has_permission('roles', 'edit');
$canDelete = kg_has_permission('roles', 'delete');
$canManagePermissions = kg_has_permission('permissions', 'manage');

$successMessage = '';
$errorMessage = '';

// ==========================================================
// PROCESS ACTIONS
// ==========================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {
        kg_roles_require_csrf();

        $action = $_POST['action'] ?? '';

        // --------------------------------------------------
        // CREATE ROLE
        // --------------------------------------------------

        if ($action === 'create') {

            if (!$canCreate || !$isAdministrator) {
                throw new RuntimeException('You are not authorised to create roles.');
            }

            $roleName = trim($_POST['role_name'] ?? '');
            $description = trim($_POST['description'] ?? '');

            if ($roleName === '') {
                throw new RuntimeException('Role name is required.');
            }

            if (strlen($roleName) > 100) {
                throw new RuntimeException('Role name cannot exceed 100 characters.');
            }

            $stmt = $conn->prepare("
                SELECT role_id
                FROM roles
                WHERE LOWER(role_name) = LOWER(?)
                LIMIT 1
            ");
            $stmt->execute([$roleName]);

            if ($stmt->fetch()) {
                throw new RuntimeException('This role already exists.');
            }

            $stmt = $conn->prepare("
                INSERT INTO roles (role_name, description)
                VALUES (?, ?)
            ");
            $stmt->execute([
                $roleName,
                $description !== '' ? $description : null
            ]);

            $newRoleId = (int)$conn->lastInsertId();

            kg_roles_log(
                $conn,
                'ROLE_CREATED',
                "Created role: {$roleName}"
            );

            kg_roles_redirect(
                'roles.php?role_id=' . $newRoleId . '&success=created'
            );
        }

        // --------------------------------------------------
        // UPDATE ROLE DETAILS
        // --------------------------------------------------

        elseif ($action === 'update') {

            if (!$canEdit || !$isAdministrator) {
                throw new RuntimeException('You are not authorised to edit roles.');
            }

            $roleId = (int)($_POST['role_id'] ?? 0);
            $roleName = trim($_POST['role_name'] ?? '');
            $description = trim($_POST['description'] ?? '');

            if ($roleId <= 0 || $roleName === '') {
                throw new RuntimeException('Valid role information is required.');
            }

            if (strlen($roleName) > 100) {
                throw new RuntimeException('Role name cannot exceed 100 characters.');
            }

            $stmt = $conn->prepare("
                SELECT role_name
                FROM roles
                WHERE role_id = ?
                LIMIT 1
            ");
            $stmt->execute([$roleId]);
            $oldRole = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$oldRole) {
                throw new RuntimeException('The selected role does not exist.');
            }

            if (
                kg_roles_is_protected($oldRole['role_name']) &&
                strcasecmp($oldRole['role_name'], $roleName) !== 0
            ) {
                throw new RuntimeException(
                    'The name of a built-in system role cannot be changed.'
                );
            }

            if (
                strcasecmp($roleName, 'Administrator') === 0 &&
                strcasecmp($oldRole['role_name'], 'Administrator') !== 0
            ) {
                throw new RuntimeException(
                    'The Administrator role name is reserved.'
                );
            }

            $stmt = $conn->prepare("
                SELECT role_id
                FROM roles
                WHERE LOWER(role_name) = LOWER(?)
                  AND role_id <> ?
                LIMIT 1
            ");
            $stmt->execute([$roleName, $roleId]);

            if ($stmt->fetch()) {
                throw new RuntimeException('Another role already uses this name.');
            }

            $stmt = $conn->prepare("
                UPDATE roles
                SET role_name = ?, description = ?
                WHERE role_id = ?
            ");
            $stmt->execute([
                $roleName,
                $description !== '' ? $description : null,
                $roleId
            ]);

            kg_roles_log(
                $conn,
                'ROLE_UPDATED',
                "Updated role: {$roleName} (ID: {$roleId})"
            );

            kg_roles_redirect(
                'roles.php?role_id=' . $roleId . '&success=updated'
            );
        }

        // --------------------------------------------------
        // SAVE ROLE PERMISSIONS
        // --------------------------------------------------

        elseif ($action === 'save_permissions') {

            if (!$canManagePermissions || !$isAdministrator) {
                throw new RuntimeException(
                    'You are not authorised to manage role permissions.'
                );
            }

            $roleId = (int)($_POST['role_id'] ?? 0);

            $stmt = $conn->prepare("
                SELECT role_name
                FROM roles
                WHERE role_id = ?
                LIMIT 1
            ");
            $stmt->execute([$roleId]);
            $selectedRole = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$selectedRole) {
                throw new RuntimeException('The selected role does not exist.');
            }

            if (kg_roles_is_protected($selectedRole['role_name']) &&
                strtolower($selectedRole['role_name']) === 'administrator') {
                throw new RuntimeException(
                    'Administrator permissions are protected to prevent system lockout.'
                );
            }

            $selectedPermissions = $_POST['permissions'] ?? [];

            if (!is_array($selectedPermissions)) {
                throw new RuntimeException('Invalid permission selection.');
            }

            $selectedPermissions = array_values(array_unique(
                array_filter(
                    array_map('intval', $selectedPermissions),
                    fn($id) => $id > 0
                )
            ));

            $conn->beginTransaction();

            // Remove previous role permissions.
            $stmt = $conn->prepare("
                DELETE FROM erp_role_permissions
                WHERE role_id = ?
            ");
            $stmt->execute([$roleId]);

            // Insert selected permissions only if they exist.
            if (!empty($selectedPermissions)) {

                $placeholders = implode(
                    ',',
                    array_fill(0, count($selectedPermissions), '?')
                );

                $stmt = $conn->prepare("
                    SELECT permission_id
                    FROM erp_permissions
                    WHERE permission_id IN ($placeholders)
                ");
                $stmt->execute($selectedPermissions);

                $validPermissionIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

                $insert = $conn->prepare("
                    INSERT INTO erp_role_permissions
                        (role_id, permission_id)
                    VALUES (?, ?)
                ");

                foreach ($validPermissionIds as $permissionId) {
                    $insert->execute([
                        $roleId,
                        (int)$permissionId
                    ]);
                }
            }

            $conn->commit();

            kg_roles_log(
                $conn,
                'ROLE_PERMISSIONS_UPDATED',
                "Updated permissions for {$selectedRole['role_name']} (ID: {$roleId})"
            );

            kg_roles_redirect(
                'roles.php?role_id=' . $roleId . '&success=permissions'
            );
        }

        // --------------------------------------------------
        // DELETE ROLE
        // --------------------------------------------------

        elseif ($action === 'delete') {

            if (!$canDelete || !$isAdministrator) {
                throw new RuntimeException('You are not authorised to delete roles.');
            }

            $roleId = (int)($_POST['role_id'] ?? 0);

            $conn->beginTransaction();

            $stmt = $conn->prepare("
                SELECT role_name
                FROM roles
                WHERE role_id = ?
                FOR UPDATE
            ");
            $stmt->execute([$roleId]);
            $role = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$role) {
                throw new RuntimeException('Role not found.');
            }

            if (kg_roles_is_protected($role['role_name'])) {
                throw new RuntimeException(
                    'Built-in system roles cannot be deleted.'
                );
            }

            $stmt = $conn->prepare("
                SELECT COUNT(*)
                FROM users
                WHERE role_id = ?
            ");
            $stmt->execute([$roleId]);

            if ((int)$stmt->fetchColumn() > 0) {
                throw new RuntimeException(
                    'This role cannot be deleted because users are assigned to it. Reassign those users first.'
                );
            }

            $stmt = $conn->prepare("
                DELETE FROM erp_role_permissions
                WHERE role_id = ?
            ");
            $stmt->execute([$roleId]);

            $stmt = $conn->prepare("
                DELETE FROM roles
                WHERE role_id = ?
            ");
            $stmt->execute([$roleId]);

            $conn->commit();

            kg_roles_log(
                $conn,
                'ROLE_DELETED',
                "Deleted role: {$role['role_name']} (ID: {$roleId})"
            );

            kg_roles_redirect('roles.php?success=deleted');
        }

        else {
            throw new RuntimeException('Unknown request.');
        }

    } catch (Throwable $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $errorMessage = $e->getMessage();
    }
}

// ==========================================================
// MESSAGES
// ==========================================================

if (isset($_GET['success'])) {
    $messages = [
        'created' => 'New role created successfully.',
        'updated' => 'Role information updated successfully.',
        'permissions' => 'Role permissions saved successfully.',
        'deleted' => 'Role deleted successfully.'
    ];

    $successMessage = $messages[$_GET['success']] ?? '';
}

// ==========================================================
// LOAD ROLES
// ==========================================================

$roles = $conn->query("
    SELECT
        r.role_id,
        r.role_name,
        r.description,
        r.created_at,
        COUNT(DISTINCT u.user_id) AS assigned_users,
        COUNT(DISTINCT rp.permission_id) AS permission_count
    FROM roles r
    LEFT JOIN users u ON u.role_id = r.role_id
    LEFT JOIN erp_role_permissions rp ON rp.role_id = r.role_id
    GROUP BY
        r.role_id,
        r.role_name,
        r.description,
        r.created_at
    ORDER BY r.role_id ASC
")->fetchAll(PDO::FETCH_ASSOC);

$selectedRoleId = (int)($_GET['role_id'] ?? ($roles[0]['role_id'] ?? 0));

$selectedRole = null;

foreach ($roles as $role) {
    if ((int)$role['role_id'] === $selectedRoleId) {
        $selectedRole = $role;
        break;
    }
}

if (!$selectedRole && !empty($roles)) {
    $selectedRole = $roles[0];
    $selectedRoleId = (int)$selectedRole['role_id'];
}

// ==========================================================
// LOAD PERMISSIONS AND CURRENT ROLE ASSIGNMENTS
// ==========================================================

$permissionGroups = [];

$stmt = $conn->query("
    SELECT permission_id, module_key, action_key, description
    FROM erp_permissions
    ORDER BY module_key, action_key
");

$allPermissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($allPermissions as $permission) {
    $permissionGroups[$permission['module_key']][] = $permission;
}

$assignedPermissionIds = [];

if ($selectedRoleId > 0) {
    $stmt = $conn->prepare("
        SELECT permission_id
        FROM erp_role_permissions
        WHERE role_id = ?
    ");
    $stmt->execute([$selectedRoleId]);

    $assignedPermissionIds = array_map(
        'intval',
        $stmt->fetchAll(PDO::FETCH_COLUMN)
    );
}

$totalRoles = count($roles);

$totalAssignedUsers = (int)$conn->query("
    SELECT COUNT(*)
    FROM users
    WHERE role_id IS NOT NULL
")->fetchColumn();

$totalPermissions = count($allPermissions);

$selectedRoleProtected = $selectedRole
    ? kg_roles_is_protected($selectedRole['role_name'])
    : false;

// ==========================================================
// PAGE HEADER
// ==========================================================

require_once __DIR__ . '/../../includes/header-1.php';

?>

<style>
.kg-roles-page {
    width: 100%;
    max-width: 1500px;
    margin: 0 auto;
    color: #263445;
}

.kg-roles-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 22px;
}

.kg-roles-heading h2 {
    font-size: 25px;
    font-weight: 750;
    margin: 0 0 5px;
    color: #17365d;
}

.kg-roles-heading p {
    margin: 0;
    color: #718096;
    font-size: 13px;
}

.kg-roles-card {
    background: #fff;
    border: 1px solid #e5eaf0;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 3px 12px rgba(20, 45, 75, .045);
    margin-bottom: 20px;
}

.kg-roles-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 22px;
}

.kg-roles-stat {
    background: #fff;
    border: 1px solid #e5eaf0;
    border-radius: 11px;
    padding: 18px;
}

.kg-roles-stat span {
    color: #718096;
    font-size: 12px;
    display: block;
}

.kg-roles-stat strong {
    display: block;
    color: #17365d;
    font-size: 26px;
    margin-top: 5px;
}

.kg-roles-section-title {
    color: #17365d;
    font-size: 16px;
    font-weight: 700;
    margin-bottom: 15px;
}

.kg-roles-table th {
    color: #526477;
    background: #f6f8fb;
    font-size: 12px;
    white-space: nowrap;
}

.kg-roles-table td {
    vertical-align: middle;
    font-size: 13px;
}

.kg-role-link {
    text-decoration: none;
    color: #17365d;
    font-weight: 650;
}

.kg-role-link:hover {
    color: #0d6efd;
}

.kg-role-selected {
    background: #edf4ff !important;
}

.kg-role-protected {
    display: inline-block;
    padding: 4px 8px;
    background: #eaf1ff;
    color: #2456a6;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
}

.kg-permission-group {
    border: 1px solid #e7ebf0;
    border-radius: 9px;
    margin-bottom: 13px;
    overflow: hidden;
}

.kg-permission-group-title {
    background: #f6f8fb;
    padding: 12px 15px;
    font-weight: 700;
    color: #294b70;
    text-transform: capitalize;
    font-size: 13px;
}

.kg-permission-items {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
    padding: 15px;
}

.kg-permission-item {
    border: 1px solid #edf0f4;
    padding: 10px;
    border-radius: 7px;
    display: flex;
    align-items: flex-start;
    gap: 8px;
    font-size: 12px;
    cursor: pointer;
}

.kg-permission-item input {
    margin-top: 2px;
}

.kg-roles-help {
    font-size: 12px;
    color: #718096;
}

@media(max-width: 900px) {
    .kg-permission-items {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 600px) {
    .kg-roles-stats {
        grid-template-columns: 1fr;
    }

    .kg-permission-items {
        grid-template-columns: 1fr;
    }

    .kg-roles-card {
        padding: 14px;
    }
}
</style>

<div class="kg-roles-page">

    <div class="kg-roles-heading">
        <div>
            <h2><i class="bi bi-shield-lock"></i> Role Management</h2>
            <p>Manage system roles, responsibilities and access permissions.</p>
        </div>

        <?php if ($isAdministrator && $canCreate): ?>
            <button class="btn btn-primary"
                    data-bs-toggle="modal"
                    data-bs-target="#createRoleModal">
                <i class="bi bi-plus-circle"></i> Create New Role
            </button>
        <?php endif; ?>
    </div>

    <?php if ($successMessage): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle"></i>
            <?= kg_roles_escape($successMessage) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-triangle"></i>
            <?= kg_roles_escape($errorMessage) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="kg-roles-stats">
        <div class="kg-roles-stat">
            <span><i class="bi bi-shield-check"></i> Total System Roles</span>
            <strong><?= $totalRoles ?></strong>
        </div>

        <div class="kg-roles-stat">
            <span><i class="bi bi-people"></i> Users with Assigned Roles</span>
            <strong><?= $totalAssignedUsers ?></strong>
        </div>

        <div class="kg-roles-stat">
            <span><i class="bi bi-key"></i> Available Permissions</span>
            <strong><?= $totalPermissions ?></strong>
        </div>
    </div>

    <div class="row g-3">

        <!-- ROLE LIST -->
        <div class="col-lg-5">

            <div class="kg-roles-card">
                <div class="kg-roles-section-title">
                    <i class="bi bi-list-ul"></i> Registered Roles
                </div>

                <div class="table-responsive">
                    <table class="table table-hover kg-roles-table">
                        <thead>
                            <tr>
                                <th>Role</th>
                                <th>Users</th>
                                <th>Permissions</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php foreach ($roles as $role): ?>
                            <tr class="<?= (int)$role['role_id'] === $selectedRoleId ? 'kg-role-selected' : '' ?>">
                                <td>
                                    <a class="kg-role-link"
                                       href="roles.php?role_id=<?= (int)$role['role_id'] ?>">
                                        <?= kg_roles_escape($role['role_name']) ?>
                                    </a>

                                    <?php if (kg_roles_is_protected($role['role_name'])): ?>
                                        <br><span class="kg-role-protected">SYSTEM ROLE</span>
                                    <?php endif; ?>
                                </td>

                                <td><?= (int)$role['assigned_users'] ?></td>
                                <td><?= (int)$role['permission_count'] ?></td>
                            </tr>
                        <?php endforeach; ?>

                        <?php if (empty($roles)): ?>
                            <tr>
                                <td colspan="3" class="text-center text-muted">
                                    No roles found.
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <p class="kg-roles-help mb-0">
                    Select a role to review its details and permissions.
                </p>
            </div>

            <!-- ROLE DETAILS -->
            <?php if ($selectedRole): ?>
                <div class="kg-roles-card">
                    <div class="kg-roles-section-title">
                        <i class="bi bi-pencil-square"></i> Role Details
                    </div>

                    <form method="POST">
                        <input type="hidden" name="csrf_token"
                               value="<?= kg_roles_escape($_SESSION['kg_csrf_token']) ?>">

                        <input type="hidden" name="action" value="update">

                        <input type="hidden" name="role_id"
                               value="<?= (int)$selectedRole['role_id'] ?>">

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Role Name</label>
                            <input type="text" name="role_name"
                                   class="form-control"
                                   maxlength="100"
                                   required
                                   value="<?= kg_roles_escape($selectedRole['role_name']) ?>"
                                   <?= (!$isAdministrator || !$canEdit || $selectedRoleProtected) ? 'readonly' : '' ?>>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Description</label>
                            <textarea name="description" class="form-control"
                                      rows="3"
                                      <?= (!$isAdministrator || !$canEdit) ? 'readonly' : '' ?>><?= kg_roles_escape($selectedRole['description']) ?></textarea>
                        </div>

                        <div class="d-flex gap-2 flex-wrap">
                            <?php if ($isAdministrator && $canEdit): ?>
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="bi bi-save"></i> Save Changes
                                </button>
                            <?php endif; ?>

                            <?php if (
                                $isAdministrator &&
                                $canDelete &&
                                !$selectedRoleProtected &&
                                (int)$selectedRole['assigned_users'] === 0
                            ): ?>
                                <button type="button"
                                        class="btn btn-outline-danger btn-sm"
                                        onclick="document.getElementById('deleteRoleForm').submit();">
                                    <i class="bi bi-trash"></i> Delete Role
                                </button>
                            <?php endif; ?>
                        </div>
                    </form>

                    <?php if (
                        $isAdministrator &&
                        $canDelete &&
                        !$selectedRoleProtected
                    ): ?>
                        <form method="POST" id="deleteRoleForm"
                              onsubmit="return confirm('Are you sure you want to delete this role?');">
                            <input type="hidden" name="csrf_token"
                                   value="<?= kg_roles_escape($_SESSION['kg_csrf_token']) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="role_id"
                                   value="<?= (int)$selectedRole['role_id'] ?>">
                        </form>
                    <?php endif; ?>

                    <hr>

                    <div class="small text-muted">
                        Role ID: <?= (int)$selectedRole['role_id'] ?><br>
                        Assigned Users: <?= (int)$selectedRole['assigned_users'] ?><br>
                        Assigned Permissions: <?= (int)$selectedRole['permission_count'] ?><br>
                        Created: <?= kg_roles_escape($selectedRole['created_at']) ?>
                    </div>
                </div>
            <?php endif; ?>

        </div>

        <!-- PERMISSION MANAGEMENT -->
        <div class="col-lg-7">

            <div class="kg-roles-card">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <div class="kg-roles-section-title mb-0">
                        <i class="bi bi-key-fill"></i> Role Permissions
                    </div>

                    <?php if ($selectedRole): ?>
                        <span class="badge bg-primary">
                            <?= kg_roles_escape($selectedRole['role_name']) ?>
                        </span>
                    <?php endif; ?>
                </div>

                <?php if (!$selectedRole): ?>

                    <div class="alert alert-warning">
                        Create or select a role to manage permissions.
                    </div>

                <?php elseif (strtolower($selectedRole['role_name']) === 'administrator'): ?>

                    <div class="alert alert-info">
                        <i class="bi bi-shield-check"></i>
                        <strong>Administrator protection enabled.</strong>
                        The Administrator role retains its system permissions to prevent accidental loss of administrative access.
                    </div>

                <?php elseif (!$isAdministrator || !$canManagePermissions): ?>

                    <div class="alert alert-warning">
                        You do not have permission to modify role permissions.
                    </div>

                <?php elseif (empty($permissionGroups)): ?>

                    <div class="alert alert-warning">
                        No permissions were found in the system permission table.
                    </div>

                <?php else: ?>

                    <form method="POST">

                        <input type="hidden" name="csrf_token"
                               value="<?= kg_roles_escape($_SESSION['kg_csrf_token']) ?>">

                        <input type="hidden" name="action"
                               value="save_permissions">

                        <input type="hidden" name="role_id"
                               value="<?= $selectedRoleId ?>">

                        <div class="alert alert-light border small">
                            Select the permissions this role should have.
                            Unselected permissions will be removed from this role.
                        </div>

                        <?php foreach ($permissionGroups as $module => $permissions): ?>

                            <div class="kg-permission-group">

                                <div class="kg-permission-group-title">
                                    <i class="bi bi-folder2-open"></i>
                                    <?= kg_roles_escape(str_replace('_', ' ', $module)) ?>
                                </div>

                                <div class="kg-permission-items">

                                    <?php foreach ($permissions as $permission): ?>

                                        <?php
                                        $permissionId = (int)$permission['permission_id'];
                                        $isChecked = in_array(
                                            $permissionId,
                                            $assignedPermissionIds,
                                            true
                                        );
                                        ?>

                                        <label class="kg-permission-item">

                                            <input type="checkbox"
                                                   name="permissions[]"
                                                   value="<?= $permissionId ?>"
                                                   <?= $isChecked ? 'checked' : '' ?>>

                                            <span>
                                                <strong>
                                                    <?= kg_roles_escape(
                                                        ucfirst(str_replace('_', ' ', $permission['action_key']))
                                                    ) ?>
                                                </strong>

                                                <?php if (!empty($permission['description'])): ?>
                                                    <br>
                                                    <span class="text-muted">
                                                        <?= kg_roles_escape($permission['description']) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </span>

                                        </label>

                                    <?php endforeach; ?>

                                </div>
                            </div>

                        <?php endforeach; ?>

                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3">

                            <span class="kg-roles-help">
                                Changes apply to users assigned to this role.
                            </span>

                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-save"></i> Save Permissions
                            </button>

                        </div>

                    </form>

                <?php endif; ?>

            </div>

        </div>

    </div>

</div>

<!-- CREATE ROLE MODAL -->
<div class="modal fade" id="createRoleModal" tabindex="-1"
     aria-labelledby="createRoleModalLabel" aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">
                    <h5 class="modal-title" id="createRoleModalLabel">
                        <i class="bi bi-plus-circle"></i> Create New Role
                    </h5>

                    <button type="button" class="btn-close"
                            data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">

                    <input type="hidden" name="csrf_token"
                           value="<?= kg_roles_escape($_SESSION['kg_csrf_token']) ?>">

                    <input type="hidden" name="action" value="create">

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Role Name</label>
                        <input type="text" name="role_name"
                               class="form-control"
                               maxlength="100"
                               placeholder="e.g. Senior Auditor"
                               required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Description</label>
                        <textarea name="description" class="form-control"
                                  rows="3"
                                  placeholder="Describe the responsibilities of this role."></textarea>
                    </div>

                    <div class="alert alert-info small mb-0">
                        A newly created role starts without permissions.
                        Assign its permissions after creating it.
                    </div>

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light"
                            data-bs-dismiss="modal">
                        Cancel
                    </button>

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-circle"></i> Create Role
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>
