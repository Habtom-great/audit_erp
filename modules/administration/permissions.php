
<?php
// ==========================================================
// HAB AUDIT ERP
// PERMISSIONS MANAGEMENT
// Designed and Developed by HAB IT Solutions
// ==========================================================

require_once __DIR__ . '/../../includes/access_control.php';

kg_require_permission('permissions', 'view');

global $conn;

$pageTitle = 'Permissions Management';

// ----------------------------------------------------------
// SESSION AND SECURITY
// ----------------------------------------------------------

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['kg_csrf_token'])) {
    $_SESSION['kg_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['kg_csrf_token'];

$escape = static function ($value): string {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
};

$redirect = static function (int $userId, string $message, string $module = ''): void {
    $params = [
        'user_id' => $userId,
        'success' => $message
    ];

    if ($module !== '') {
        $params['module'] = $module;
    }

    header('Location: permissions.php?' . http_build_query($params));
    exit;
};

$checkCsrf = static function (): void {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['kg_csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !is_string($sessionToken) ||
        $sessionToken === '' ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        throw new RuntimeException(
            'Security token expired. Refresh the page and try again.'
        );
    }
};

// ----------------------------------------------------------
// AUDIT LOGGING
// ----------------------------------------------------------

$logActivity = static function (
    PDO $db,
    string $action,
    string $description
): void {
    try {
        $stmt = $db->prepare("
            INSERT INTO audit_logs
                (user_id, action, description, ip_address, created_at)
            VALUES
                (?, ?, ?, ?, NOW())
        ");

        $stmt->execute([
            (int)($_SESSION['user_id'] ?? 0),
            $action,
            $description,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    } catch (Throwable $e) {
        error_log(
            'HAB Permissions audit log error: ' . $e->getMessage()
        );
    }
};

// ----------------------------------------------------------
// CURRENT USER AND MANAGEMENT AUTHORIZATION
// ----------------------------------------------------------

$currentUserId = (int)($_SESSION['user_id'] ?? 0);

$stmt = $conn->prepare("
    SELECT
        u.user_id,
        u.role_id,
        u.status,
        r.role_name
    FROM users u
    LEFT JOIN roles r ON r.role_id = u.role_id
    WHERE u.user_id = ?
    LIMIT 1
");

$stmt->execute([$currentUserId]);
$currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

$isAdministrator =
    $currentUser &&
    strtolower((string)($currentUser['role_name'] ?? '')) === 'administrator' &&
    ($currentUser['status'] ?? '') === 'Active';

$canManage =
    $isAdministrator &&
    kg_has_permission('permissions', 'manage');

$successMessage = '';
$errorMessage = '';

// ----------------------------------------------------------
// FILTER VALUES
// ----------------------------------------------------------

$selectedModule = $_GET['module'] ?? '';

if (!is_string($selectedModule)) {
    $selectedModule = '';
}

$selectedModule = trim($selectedModule);

$selectedUserId = filter_var(
    $_GET['user_id'] ?? 0,
    FILTER_VALIDATE_INT
);

$selectedUserId = $selectedUserId !== false
    ? max(0, (int)$selectedUserId)
    : 0;

// ----------------------------------------------------------
// PROCESS INDIVIDUAL PERMISSION OVERRIDES
// ----------------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {
        $checkCsrf();

        if (!$isAdministrator || !$canManage) {
            throw new RuntimeException(
                'You are not authorised to manage individual permissions.'
            );
        }

        $action = $_POST['action'] ?? '';

        if (!is_string($action)) {
            throw new RuntimeException('Invalid request.');
        }

        $targetUserId = filter_var(
            $_POST['user_id'] ?? 0,
            FILTER_VALIDATE_INT
        );

        $permissionId = filter_var(
            $_POST['permission_id'] ?? 0,
            FILTER_VALIDATE_INT
        );

        if (
            $targetUserId === false ||
            $permissionId === false ||
            $targetUserId <= 0 ||
            $permissionId <= 0
        ) {
            throw new RuntimeException(
                'Please provide valid user and permission details.'
            );
        }

        $targetUserId = (int)$targetUserId;
        $permissionId = (int)$permissionId;

        // --------------------------------------------------
        // VERIFY TARGET USER
        // --------------------------------------------------

        $stmt = $conn->prepare("
            SELECT
                u.user_id,
                u.first_name,
                u.last_name,
                u.status,
                r.role_name
            FROM users u
            LEFT JOIN roles r ON r.role_id = u.role_id
            WHERE u.user_id = ?
            LIMIT 1
        ");

        $stmt->execute([$targetUserId]);
        $targetUser = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$targetUser) {
            throw new RuntimeException('Selected user was not found.');
        }

        if (
            strtolower((string)($targetUser['role_name'] ?? '')) ===
            'administrator'
        ) {
            throw new RuntimeException(
                'Individual permission overrides are disabled for Administrator accounts.'
            );
        }

        // --------------------------------------------------
        // VERIFY PERMISSION
        // --------------------------------------------------

        $stmt = $conn->prepare("
            SELECT
                permission_id,
                module_key,
                action_key
            FROM erp_permissions
            WHERE permission_id = ?
            LIMIT 1
        ");

        $stmt->execute([$permissionId]);
        $permission = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$permission) {
            throw new RuntimeException('Selected permission was not found.');
        }

        // --------------------------------------------------
        // SAVE OR UPDATE OVERRIDE
        // --------------------------------------------------

        if ($action === 'save_override') {

            $effect = $_POST['permission_effect'] ?? '';

            if (!is_string($effect)) {
                throw new RuntimeException('Invalid permission effect.');
            }

            $effect = strtoupper(trim($effect));

            if (!in_array($effect, ['ALLOW', 'DENY'], true)) {
                throw new RuntimeException(
                    'Please select either ALLOW or DENY.'
                );
            }

            $conn->beginTransaction();

            try {
                // Do not rely on an unverified composite unique index.
                $stmt = $conn->prepare("
                    SELECT user_permission_id
                    FROM erp_user_permissions
                    WHERE user_id = ?
                      AND permission_id = ?
                    ORDER BY user_permission_id
                    LIMIT 1
                    FOR UPDATE
                ");

                $stmt->execute([
                    $targetUserId,
                    $permissionId
                ]);

                $existingId = $stmt->fetchColumn();

                if ($existingId) {

                    $stmt = $conn->prepare("
                        UPDATE erp_user_permissions
                        SET
                            permission_effect = ?,
                            granted_by = ?,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE user_id = ?
                          AND permission_id = ?
                    ");

                    $stmt->execute([
                        $effect,
                        $currentUserId,
                        $targetUserId,
                        $permissionId
                    ]);

                } else {

                    $stmt = $conn->prepare("
                        INSERT INTO erp_user_permissions
                            (
                                user_id,
                                permission_id,
                                permission_effect,
                                granted_by
                            )
                        VALUES (?, ?, ?, ?)
                    ");

                    $stmt->execute([
                        $targetUserId,
                        $permissionId,
                        $effect,
                        $currentUserId
                    ]);
                }

                $conn->commit();

            } catch (Throwable $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                throw $e;
            }

            $logActivity(
                $conn,
                'USER_PERMISSION_OVERRIDE',
                "{$effect} override: User ID {$targetUserId}, " .
                "{$permission['module_key']}.{$permission['action_key']}"
            );

            $redirect(
                $targetUserId,
                'override',
                $selectedModule
            );
        }

        // --------------------------------------------------
        // REMOVE OVERRIDE
        // --------------------------------------------------

        elseif ($action === 'remove_override') {

            $conn->beginTransaction();

            try {
                $stmt = $conn->prepare("
                    DELETE FROM erp_user_permissions
                    WHERE user_id = ?
                      AND permission_id = ?
                ");

                $stmt->execute([
                    $targetUserId,
                    $permissionId
                ]);

                $conn->commit();

            } catch (Throwable $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                throw $e;
            }

            $logActivity(
                $conn,
                'USER_PERMISSION_OVERRIDE_REMOVED',
                "Removed override: User ID {$targetUserId}, " .
                "{$permission['module_key']}.{$permission['action_key']}"
            );

            $redirect(
                $targetUserId,
                'removed',
                $selectedModule
            );
        }

        else {
            throw new RuntimeException('Unknown request.');
        }

    } catch (Throwable $e) {
        error_log(
            'HAB Permissions processing error: ' . $e->getMessage()
        );

        $errorMessage = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'The requested operation could not be completed. Please try again.';
    }
}

// ----------------------------------------------------------
// SUCCESS MESSAGES
// ----------------------------------------------------------

if (isset($_GET['success']) && is_string($_GET['success'])) {

    $messages = [
        'override' => 'Individual user permission override saved successfully.',
        'removed' => 'Individual permission override removed successfully.'
    ];

    $successMessage = $messages[$_GET['success']] ?? '';
}

// ----------------------------------------------------------
// LOAD USERS
// ----------------------------------------------------------

$users = $conn->query("
    SELECT
        u.user_id,
        u.role_id,
        u.first_name,
        u.last_name,
        u.email,
        u.status,
        r.role_name
    FROM users u
    LEFT JOIN roles r ON r.role_id = u.role_id
    ORDER BY u.first_name, u.last_name
")->fetchAll(PDO::FETCH_ASSOC);

// Select the first non-administrator user by default.
if ($selectedUserId === 0) {
    foreach ($users as $user) {
        if (
            strtolower((string)($user['role_name'] ?? '')) !==
            'administrator'
        ) {
            $selectedUserId = (int)$user['user_id'];
            break;
        }
    }
}

$selectedUser = null;

foreach ($users as $user) {
    if ((int)$user['user_id'] === $selectedUserId) {
        $selectedUser = $user;
        break;
    }
}

$selectedUserIsAdmin =
    $selectedUser &&
    strtolower((string)($selectedUser['role_name'] ?? '')) ===
    'administrator';

// ----------------------------------------------------------
// LOAD MODULES
// ----------------------------------------------------------

$modules = $conn->query("
    SELECT DISTINCT module_key
    FROM erp_permissions
    ORDER BY module_key
")->fetchAll(PDO::FETCH_COLUMN);

// ----------------------------------------------------------
// LOAD PERMISSION CATALOGUE
// ----------------------------------------------------------

$sql = "
    SELECT
        p.permission_id,
        p.module_key,
        p.action_key,
        p.description,
        COUNT(DISTINCT rp.role_id) AS assigned_roles
    FROM erp_permissions p
    LEFT JOIN erp_role_permissions rp
        ON rp.permission_id = p.permission_id
";

$params = [];

if ($selectedModule !== '') {
    $sql .= " WHERE p.module_key = ?";
    $params[] = $selectedModule;
}

$sql .= "
    GROUP BY
        p.permission_id,
        p.module_key,
        p.action_key,
        p.description
    ORDER BY
        p.module_key,
        p.action_key
";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ----------------------------------------------------------
// LOAD ROLE ASSIGNMENTS
// ----------------------------------------------------------

$roleAssignments = [];

$stmt = $conn->query("
    SELECT
        rp.permission_id,
        r.role_id,
        r.role_name
    FROM erp_role_permissions rp
    INNER JOIN roles r ON r.role_id = rp.role_id
    ORDER BY r.role_name
");

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $assignment) {

    $permissionId = (int)$assignment['permission_id'];

    $roleAssignments[$permissionId][] = [
        'role_id' => (int)$assignment['role_id'],
        'role_name' => $assignment['role_name']
    ];
}

// ----------------------------------------------------------
// LOAD SELECTED USER OVERRIDES
// ----------------------------------------------------------

$userOverrides = [];

if ($selectedUserId > 0 && $selectedUser) {

    $stmt = $conn->prepare("
        SELECT
            permission_id,
            permission_effect
        FROM erp_user_permissions
        WHERE user_id = ?
    ");

    $stmt->execute([$selectedUserId]);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $override) {

        $userOverrides[(int)$override['permission_id']] =
            $override['permission_effect'];
    }
}

// ----------------------------------------------------------
// SUMMARY STATISTICS
// ----------------------------------------------------------

$totalPermissions = (int)$conn->query("
    SELECT COUNT(*) FROM erp_permissions
")->fetchColumn();

$totalModules = (int)$conn->query("
    SELECT COUNT(DISTINCT module_key)
    FROM erp_permissions
")->fetchColumn();

$totalOverrides = (int)$conn->query("
    SELECT COUNT(*) FROM erp_user_permissions
")->fetchColumn();

// ----------------------------------------------------------
// PAGE HEADER
// ----------------------------------------------------------

require_once __DIR__ . '/../../includes/header-1.php';

?>

<style>
.hab-permissions-page {
    width: 100%;
    max-width: 1500px;
    margin: 0 auto;
    color: #263445;
}

.hab-permissions-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 22px;
}

.hab-permissions-heading h2 {
    color: #17365d;
    font-size: 25px;
    font-weight: 750;
    margin: 0 0 5px;
}

.hab-permissions-heading p {
    color: #718096;
    font-size: 13px;
    margin: 0;
}

.hab-permissions-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 22px;
}

.hab-permissions-stat {
    background: #fff;
    border: 1px solid #e5eaf0;
    border-radius: 11px;
    padding: 18px;
}

.hab-permissions-stat span {
    color: #718096;
    font-size: 12px;
}

.hab-permissions-stat strong {
    display: block;
    font-size: 26px;
    color: #17365d;
    margin-top: 5px;
}

.hab-permissions-card {
    background: #fff;
    border: 1px solid #e5eaf0;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 3px 12px rgba(20,45,75,.045);
}

.hab-permissions-title {
    font-size: 16px;
    font-weight: 700;
    color: #17365d;
    margin-bottom: 15px;
}

.hab-permissions-table th {
    background: #f6f8fb;
    color: #526477;
    font-size: 12px;
    white-space: nowrap;
}

.hab-permissions-table td {
    vertical-align: middle;
    font-size: 12px;
}

.hab-permission-code {
    font-family: monospace;
    color: #2456a6;
    font-size: 12px;
}

.hab-module-label {
    display: inline-block;
    background: #edf4ff;
    color: #2456a6;
    border-radius: 5px;
    padding: 4px 8px;
    font-size: 11px;
    font-weight: 700;
    text-transform: capitalize;
}

.hab-role-chip {
    display: inline-block;
    background: #f0f3f7;
    color: #455468;
    border-radius: 20px;
    padding: 4px 8px;
    margin: 2px;
    font-size: 10px;
}

.hab-permissions-note {
    font-size: 12px;
    color: #718096;
}

.hab-permissions-table form {
    margin: 0;
}

.hab-override-controls {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 5px;
}

.hab-override-controls select {
    min-width: 105px;
    max-width: 130px;
}

@media(max-width: 700px) {
    .hab-permissions-stats {
        grid-template-columns: 1fr;
    }

    .hab-permissions-card {
        padding: 14px;
    }
}
</style>

<div class="hab-permissions-page">

    <!-- PAGE HEADING -->

    <div class="hab-permissions-heading">
        <div>
            <h2>
                <i class="bi bi-key-fill"></i>
                Permissions Management
            </h2>
            <p>
                Manage system access rights, role assignments and individual user overrides.
            </p>
        </div>

        <span class="badge bg-primary">
            Access Control Centre
        </span>
    </div>

    <!-- MESSAGES -->

    <?php if ($successMessage): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle"></i>
            <?= $escape($successMessage) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-triangle"></i>
            <?= $escape($errorMessage) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>
        </div>
    <?php endif; ?>

    <!-- SUMMARY STATISTICS -->

    <div class="hab-permissions-stats">

        <div class="hab-permissions-stat">
            <span>
                <i class="bi bi-key"></i>
                Total System Permissions
            </span>
            <strong><?= $totalPermissions ?></strong>
        </div>

        <div class="hab-permissions-stat">
            <span>
                <i class="bi bi-grid"></i>
                Permission Modules
            </span>
            <strong><?= $totalModules ?></strong>
        </div>

        <div class="hab-permissions-stat">
            <span>
                <i class="bi bi-person-lock"></i>
                Individual Overrides
            </span>
            <strong><?= $totalOverrides ?></strong>
        </div>

    </div>

    <!-- SYSTEM PERMISSION CATALOGUE -->

    <div class="hab-permissions-card">

        <div class="hab-permissions-title">
            <i class="bi bi-list-check"></i>
            System Permission Catalogue
        </div>

        <form method="GET" class="row g-2 mb-3">

            <?php if ($selectedUserId > 0): ?>
                <input type="hidden"
                       name="user_id"
                       value="<?= $selectedUserId ?>">
            <?php endif; ?>

            <div class="col-md-5">
                <label class="form-label small fw-semibold">
                    Filter by Module
                </label>

                <select name="module"
                        class="form-select"
                        onchange="this.form.submit()">

                    <option value="">All Modules</option>

                    <?php foreach ($modules as $module): ?>
                        <option value="<?= $escape($module) ?>"
                            <?= $selectedModule === $module ? 'selected' : '' ?>>

                            <?= $escape(
                                ucwords(str_replace('_', ' ', $module))
                            ) ?>

                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="col-md-3 d-flex align-items-end">
                <a href="permissions.php"
                   class="btn btn-outline-secondary">

                    <i class="bi bi-arrow-counterclockwise"></i>
                    Clear Filter

                </a>
            </div>

        </form>

        <div class="table-responsive">

            <table class="table table-hover hab-permissions-table">

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Module</th>
                        <th>Action</th>
                        <th>Description</th>
                        <th>Assigned Roles</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($permissions as $permission): ?>

                    <?php
                    $permissionId = (int)$permission['permission_id'];
                    $assignedRoles = $roleAssignments[$permissionId] ?? [];
                    ?>

                    <tr>

                        <td><?= $permissionId ?></td>

                        <td>
                            <span class="hab-module-label">
                                <?= $escape($permission['module_key']) ?>
                            </span>
                        </td>

                        <td>
                            <span class="hab-permission-code">
                                <?= $escape($permission['action_key']) ?>
                            </span>
                        </td>

                        <td>
                            <?= $escape($permission['description'] ?: '—') ?>
                        </td>

                        <td>

                            <?php if ($assignedRoles): ?>

                                <?php foreach ($assignedRoles as $role): ?>
                                    <span class="hab-role-chip">
                                        <?= $escape($role['role_name']) ?>
                                    </span>
                                <?php endforeach; ?>

                            <?php else: ?>

                                <span class="text-muted">Not assigned</span>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (empty($permissions)): ?>
                    <tr>
                        <td colspan="5"
                            class="text-center text-muted py-4">

                            No permissions found.

                        </td>
                    </tr>
                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <p class="hab-permissions-note mb-0">
            This catalogue displays existing system permissions.
            Permission definitions are protected from accidental modification.
        </p>

    </div>

    <!-- INDIVIDUAL USER OVERRIDES -->

    <div class="hab-permissions-card">

        <div class="hab-permissions-title">
            <i class="bi bi-person-gear"></i>
            Individual User Permission Overrides
        </div>

        <p class="hab-permissions-note">
            An individual ALLOW or DENY override takes precedence over
            the user's role permission. Removing an override restores
            the role-based permission decision.
        </p>

        <!-- USER SELECTION -->

        <form method="GET" class="row g-2 mb-4">

            <?php if ($selectedModule !== ''): ?>
                <input type="hidden"
                       name="module"
                       value="<?= $escape($selectedModule) ?>">
            <?php endif; ?>

            <div class="col-md-7">

                <label class="form-label small fw-semibold">
                    Select User
                </label>

                <select name="user_id"
                        class="form-select"
                        onchange="this.form.submit()">

                    <option value="">Select a user</option>

                    <?php foreach ($users as $user): ?>

                        <option value="<?= (int)$user['user_id'] ?>"
                            <?= (int)$user['user_id'] === $selectedUserId
                                ? 'selected'
                                : '' ?>>

                            <?= $escape(
                                trim(
                                    $user['first_name'] . ' ' .
                                    $user['last_name']
                                )
                            ) ?>

                            — <?= $escape($user['role_name'] ?? 'No Role') ?>

                            (ID: <?= (int)$user['user_id'] ?>)

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

        </form>

        <?php if (!$selectedUser): ?>

            <div class="alert alert-warning">
                No valid user is currently selected.
            </div>

        <?php else: ?>

            <!-- SELECTED USER DETAILS -->

            <div class="alert alert-light border">

                <strong>
                    <?= $escape(
                        trim(
                            $selectedUser['first_name'] . ' ' .
                            $selectedUser['last_name']
                        )
                    ) ?>
                </strong>

                <span class="text-muted">
                    | <?= $escape($selectedUser['role_name'] ?? 'No Role') ?>
                    | <?= $escape($selectedUser['email']) ?>
                </span>

                <br>

                <span class="small text-muted">
                    Account status:
                    <?= $escape($selectedUser['status'] ?? 'Unknown') ?>
                </span>

            </div>

            <?php if ($selectedUserIsAdmin): ?>

                <div class="alert alert-info">
                    <i class="bi bi-shield-lock"></i>

                    Individual overrides are disabled for Administrator
                    accounts. Administrator access is managed through
                    the protected system role.
                </div>

            <?php elseif (!$canManage): ?>

                <div class="alert alert-warning">
                    You can view permission information, but you are not
                    authorised to change individual user permissions.
                </div>

            <?php else: ?>

                <!-- OVERRIDE TABLE -->

                <div class="table-responsive">

                    <table class="table table-hover hab-permissions-table">

                        <thead>
                            <tr>
                                <th>Permission</th>
                                <th>Role Assignment</th>
                                <th>Individual Override</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($permissions as $permission): ?>

                            <?php
                            $permissionId = (int)$permission['permission_id'];

                            $override = $userOverrides[$permissionId] ?? '';

                            $rolesForPermission =
                                $roleAssignments[$permissionId] ?? [];

                            $userRoleId = (int)($selectedUser['role_id'] ?? 0);

                            $grantedByRole = false;

                            foreach ($rolesForPermission as $role) {
                                if ((int)$role['role_id'] === $userRoleId) {
                                    $grantedByRole = true;
                                    break;
                                }
                            }
                            ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= $escape($permission['module_key']) ?>.<?= $escape($permission['action_key']) ?>
                                    </strong>
                                </td>

                                <td>

                                    <?php if ($grantedByRole): ?>

                                        <span class="badge bg-success">
                                            Granted by role
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-secondary">
                                            Not granted by role
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <?php if ($override === 'ALLOW'): ?>

                                        <span class="badge bg-success">
                                            ALLOW
                                        </span>

                                    <?php elseif ($override === 'DENY'): ?>

                                        <span class="badge bg-danger">
                                            DENY
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-secondary">
                                            No override
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <div class="hab-override-controls">

                                        <!-- SAVE OVERRIDE -->

                                        <form method="POST"
                                              class="hab-override-controls">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= $escape($csrfToken) ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="save_override">

                                            <input type="hidden"
                                                   name="user_id"
                                                   value="<?= $selectedUserId ?>">

                                            <input type="hidden"
                                                   name="permission_id"
                                                   value="<?= $permissionId ?>">

                                            <select name="permission_effect"
                                                    class="form-select form-select-sm"
                                                    required>

                                                <option value="" disabled
                                                    <?= $override === ''
                                                        ? 'selected'
                                                        : '' ?>>

                                                    Choose action

                                                </option>

                                                <option value="ALLOW"
                                                    <?= $override === 'ALLOW'
                                                        ? 'selected'
                                                        : '' ?>>

                                                    Allow

                                                </option>

                                                <option value="DENY"
                                                    <?= $override === 'DENY'
                                                        ? 'selected'
                                                        : '' ?>>

                                                    Deny

                                                </option>

                                            </select>

                                            <button type="submit"
                                                    class="btn btn-primary btn-sm">

                                                Save

                                            </button>

                                        </form>

                                        <!-- REMOVE OVERRIDE -->

                                        <?php if ($override !== ''): ?>

                                            <form method="POST"
                                                  onsubmit="return confirm('Remove this individual permission override?');">

                                                <input type="hidden"
                                                       name="csrf_token"
                                                       value="<?= $escape($csrfToken) ?>">

                                                <input type="hidden"
                                                       name="action"
                                                       value="remove_override">

                                                <input type="hidden"
                                                       name="user_id"
                                                       value="<?= $selectedUserId ?>">

                                                <input type="hidden"
                                                       name="permission_id"
                                                       value="<?= $permissionId ?>">

                                                <button type="submit"
                                                        class="btn btn-outline-danger btn-sm"
                                                        title="Remove override">

                                                    <i class="bi bi-x-circle"></i>

                                                </button>

                                            </form>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <?php if (empty($permissions)): ?>

                            <tr>
                                <td colspan="4"
                                    class="text-center text-muted py-4">

                                    No permissions available for this filter.

                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        <?php endif; ?>

    </div>

    <!-- FOOTER BRANDING -->

    <div class="text-center text-muted small mb-3">
        HAB Audit ERP |
        Designed and Developed by HAB IT Solutions
    </div>

</div>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>
