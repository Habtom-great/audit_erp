
<?php
// ==========================================================
// KG CERTIFIED AUDIT FIRM
// PERMISSIONS MANAGEMENT
// Smarter Auditing. Stronger Assurance.
// ==========================================================

require_once __DIR__ . '/../../includes/access_control.php';

kg_require_permission('permissions', 'view');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

global $conn;

$pageTitle = 'Permissions Management';

if (!isset($_SESSION['kg_csrf_token'])) {
    $_SESSION['kg_csrf_token'] = bin2hex(random_bytes(32));
}

function kg_perm_escape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function kg_perm_log(PDO $conn, string $action, string $description): void
{
    try {
        $stmt = $conn->prepare("
            INSERT INTO audit_logs
                (user_id, action, description, ip_address, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ");

        $stmt->execute([
            $_SESSION['user_id'] ?? null,
            $action,
            $description,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    } catch (Throwable $e) {
        error_log('KG Permissions log error: ' . $e->getMessage());
    }
}

function kg_perm_check_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['kg_csrf_token'] ?? '', $token)
    ) {
        throw new RuntimeException(
            'Security token expired. Refresh the page and try again.'
        );
    }
}

// ==========================================================
// CURRENT USER AND ADMINISTRATOR CHECK
// ==========================================================

$currentUserId = (int)($_SESSION['user_id'] ?? 0);

$stmt = $conn->prepare("
    SELECT u.role_id, r.role_name, u.status
    FROM users u
    LEFT JOIN roles r ON r.role_id = u.role_id
    WHERE u.user_id = ?
    LIMIT 1
");
$stmt->execute([$currentUserId]);
$currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

$isAdministrator =
    strtolower((string)($currentUser['role_name'] ?? '')) === 'administrator'
    && ($currentUser['status'] ?? '') === 'Active';

$canManage = kg_has_permission('permissions', 'manage');

$successMessage = '';
$errorMessage = '';

// ==========================================================
// PROCESS INDIVIDUAL USER PERMISSION OVERRIDES
// ==========================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {
        kg_perm_check_csrf();

        if (!$isAdministrator || !$canManage) {
            throw new RuntimeException(
                'You are not authorised to manage individual permissions.'
            );
        }

        $action = $_POST['action'] ?? '';

        if ($action === 'save_override') {

            $targetUserId = (int)($_POST['user_id'] ?? 0);
            $permissionId = (int)($_POST['permission_id'] ?? 0);
            $effect = strtoupper(trim($_POST['permission_effect'] ?? ''));

            if (
                $targetUserId <= 0 ||
                $permissionId <= 0 ||
                !in_array($effect, ['ALLOW', 'DENY'], true)
            ) {
                throw new RuntimeException('Please provide valid permission details.');
            }

            // Confirm target user exists and is not an Administrator.
            $stmt = $conn->prepare("
                SELECT u.user_id, u.first_name, u.last_name,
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
                strtolower((string)$targetUser['role_name']) === 'administrator'
            ) {
                throw new RuntimeException(
                    'Individual permission overrides are disabled for Administrator accounts.'
                );
            }

            // Confirm permission exists.
            $stmt = $conn->prepare("
                SELECT module_key, action_key
                FROM erp_permissions
                WHERE permission_id = ?
                LIMIT 1
            ");
            $stmt->execute([$permissionId]);
            $permission = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$permission) {
                throw new RuntimeException('Selected permission was not found.');
            }

            // Save or update the individual override.
            $stmt = $conn->prepare("
                INSERT INTO erp_user_permissions
                    (user_id, permission_id, permission_effect, granted_by)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    permission_effect = VALUES(permission_effect),
                    granted_by = VALUES(granted_by),
                    updated_at = CURRENT_TIMESTAMP
            ");

            $stmt->execute([
                $targetUserId,
                $permissionId,
                $effect,
                $currentUserId
            ]);

            kg_perm_log(
                $conn,
                'USER_PERMISSION_OVERRIDE',
                "{$effect} override: User ID {$targetUserId}, " .
                "{$permission['module_key']}.{$permission['action_key']}"
            );

            header(
                'Location: permissions.php?user_id=' . $targetUserId .
                '&success=override'
            );
            exit;
        }

        elseif ($action === 'remove_override') {

            $targetUserId = (int)($_POST['user_id'] ?? 0);
            $permissionId = (int)($_POST['permission_id'] ?? 0);

            $stmt = $conn->prepare("
                SELECT role_name
                FROM users u
                LEFT JOIN roles r ON r.role_id = u.role_id
                WHERE u.user_id = ?
                LIMIT 1
            ");
            $stmt->execute([$targetUserId]);
            $targetRole = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$targetRole) {
                throw new RuntimeException('Selected user was not found.');
            }

            if (
                strtolower((string)$targetRole['role_name']) === 'administrator'
            ) {
                throw new RuntimeException(
                    'Administrator permission overrides cannot be modified.'
                );
            }

            $stmt = $conn->prepare("
                DELETE FROM erp_user_permissions
                WHERE user_id = ? AND permission_id = ?
            ");
            $stmt->execute([$targetUserId, $permissionId]);

            kg_perm_log(
                $conn,
                'USER_PERMISSION_OVERRIDE_REMOVED',
                "Removed override: User ID {$targetUserId}, Permission ID {$permissionId}"
            );

            header(
                'Location: permissions.php?user_id=' . $targetUserId .
                '&success=removed'
            );
            exit;
        }

        else {
            throw new RuntimeException('Unknown request.');
        }

    } catch (Throwable $e) {
        $errorMessage = $e->getMessage();
    }
}

// ==========================================================
// SUCCESS MESSAGES
// ==========================================================

if (isset($_GET['success'])) {
    $messages = [
        'override' => 'Individual user permission override saved.',
        'removed' => 'Individual permission override removed.'
    ];

    $successMessage = $messages[$_GET['success']] ?? '';
}

// ==========================================================
// FILTERS AND SELECTED USER
// ==========================================================

$selectedModule = trim($_GET['module'] ?? '');
$selectedUserId = (int)($_GET['user_id'] ?? 0);

// ==========================================================
// LOAD USERS
// ==========================================================

$users = $conn->query("
    SELECT
        u.user_id,
        u.first_name,
        u.last_name,
        u.email,
        u.status,
        r.role_name
    FROM users u
    LEFT JOIN roles r ON r.role_id = u.role_id
    ORDER BY u.first_name, u.last_name
")->fetchAll(PDO::FETCH_ASSOC);

// Choose first non-administrator account if none selected.
if ($selectedUserId === 0) {
    foreach ($users as $user) {
        if (strtolower((string)$user['role_name']) !== 'administrator') {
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

// ==========================================================
// LOAD PERMISSIONS
// ==========================================================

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
    ORDER BY p.module_key, p.action_key
";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ==========================================================
// LOAD ROLE ASSIGNMENTS FOR EACH PERMISSION
// ==========================================================

$roleAssignments = [];

$stmt = $conn->query("
    SELECT
        rp.permission_id,
        r.role_name
    FROM erp_role_permissions rp
    INNER JOIN roles r ON r.role_id = rp.role_id
    ORDER BY r.role_name
");

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $assignment) {
    $roleAssignments[(int)$assignment['permission_id']][] =
        $assignment['role_name'];
}

// ==========================================================
// LOAD SELECTED USER OVERRIDES
// ==========================================================

$userOverrides = [];

if ($selectedUserId > 0) {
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

// ==========================================================
// SUMMARY STATISTICS
// ==========================================================

$totalPermissions = (int)$conn->query("
    SELECT COUNT(*) FROM erp_permissions
")->fetchColumn();

$totalModules = (int)$conn->query("
    SELECT COUNT(DISTINCT module_key) FROM erp_permissions
")->fetchColumn();

$totalOverrides = (int)$conn->query("
    SELECT COUNT(*) FROM erp_user_permissions
")->fetchColumn();

$modules = $conn->query("
    SELECT DISTINCT module_key
    FROM erp_permissions
    ORDER BY module_key
")->fetchAll(PDO::FETCH_COLUMN);

$selectedUserIsAdmin = $selectedUser &&
    strtolower((string)$selectedUser['role_name']) === 'administrator';

// ==========================================================
// PAGE HEADER
// ==========================================================

require_once __DIR__ . '/../../includes/header-1.php';

?>

<style>
.kg-permissions-page {
    width: 100%;
    max-width: 1500px;
    margin: 0 auto;
    color: #263445;
}

.kg-permissions-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 22px;
}

.kg-permissions-heading h2 {
    color: #17365d;
    font-size: 25px;
    font-weight: 750;
    margin: 0 0 5px;
}

.kg-permissions-heading p {
    color: #718096;
    font-size: 13px;
    margin: 0;
}

.kg-permissions-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 22px;
}

.kg-permissions-stat {
    background: #fff;
    border: 1px solid #e5eaf0;
    border-radius: 11px;
    padding: 18px;
}

.kg-permissions-stat span {
    color: #718096;
    font-size: 12px;
}

.kg-permissions-stat strong {
    display: block;
    font-size: 26px;
    color: #17365d;
    margin-top: 5px;
}

.kg-permissions-card {
    background: #fff;
    border: 1px solid #e5eaf0;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 3px 12px rgba(20,45,75,.045);
}

.kg-permissions-title {
    font-size: 16px;
    font-weight: 700;
    color: #17365d;
    margin-bottom: 15px;
}

.kg-permissions-table th {
    background: #f6f8fb;
    color: #526477;
    font-size: 12px;
    white-space: nowrap;
}

.kg-permissions-table td {
    vertical-align: middle;
    font-size: 12px;
}

.kg-permission-code {
    font-family: monospace;
    color: #2456a6;
    font-size: 12px;
}

.kg-module-label {
    display: inline-block;
    background: #edf4ff;
    color: #2456a6;
    border-radius: 5px;
    padding: 4px 8px;
    font-size: 11px;
    font-weight: 700;
    text-transform: capitalize;
}

.kg-role-chip {
    display: inline-block;
    background: #f0f3f7;
    color: #455468;
    border-radius: 20px;
    padding: 4px 8px;
    margin: 2px;
    font-size: 10px;
}

.kg-permissions-note {
    font-size: 12px;
    color: #718096;
}

@media(max-width: 700px) {
    .kg-permissions-stats {
        grid-template-columns: 1fr;
    }

    .kg-permissions-card {
        padding: 14px;
    }
}
</style>

<div class="kg-permissions-page">

    <div class="kg-permissions-heading">
        <div>
            <h2><i class="bi bi-key-fill"></i> Permissions Management</h2>
            <p>Review system access rights, role assignments and individual user overrides.</p>
        </div>

        <span class="badge bg-primary">
            Access Control Centre
        </span>
    </div>

    <?php if ($successMessage): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle"></i>
            <?= kg_perm_escape($successMessage) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-triangle"></i>
            <?= kg_perm_escape($errorMessage) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- SUMMARY -->
    <div class="kg-permissions-stats">

        <div class="kg-permissions-stat">
            <span><i class="bi bi-key"></i> Total System Permissions</span>
            <strong><?= $totalPermissions ?></strong>
        </div>

        <div class="kg-permissions-stat">
            <span><i class="bi bi-grid"></i> Permission Modules</span>
            <strong><?= $totalModules ?></strong>
        </div>

        <div class="kg-permissions-stat">
            <span><i class="bi bi-person-lock"></i> Individual Overrides</span>
            <strong><?= $totalOverrides ?></strong>
        </div>

    </div>

    <!-- PERMISSION CATALOGUE -->
    <div class="kg-permissions-card">

        <div class="kg-permissions-title">
            <i class="bi bi-list-check"></i> System Permission Catalogue
        </div>

        <form method="GET" class="row g-2 mb-3">

            <?php if ($selectedUserId > 0): ?>
                <input type="hidden" name="user_id"
                       value="<?= $selectedUserId ?>">
            <?php endif; ?>

            <div class="col-md-5">
                <label class="form-label small fw-semibold">Filter by Module</label>

                <select name="module" class="form-select"
                        onchange="this.form.submit()">

                    <option value="">All Modules</option>

                    <?php foreach ($modules as $module): ?>
                        <option value="<?= kg_perm_escape($module) ?>"
                            <?= $selectedModule === $module ? 'selected' : '' ?>>
                            <?= kg_perm_escape(ucwords(str_replace('_', ' ', $module))) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="col-md-3 d-flex align-items-end">
                <a href="permissions.php" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-counterclockwise"></i> Clear Filter
                </a>
            </div>

        </form>

        <div class="table-responsive">

            <table class="table table-hover kg-permissions-table">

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
                            <span class="kg-module-label">
                                <?= kg_perm_escape($permission['module_key']) ?>
                            </span>
                        </td>

                        <td>
                            <span class="kg-permission-code">
                                <?= kg_perm_escape($permission['action_key']) ?>
                            </span>
                        </td>

                        <td>
                            <?= kg_perm_escape($permission['description'] ?: '—') ?>
                        </td>

                        <td>
                            <?php if ($assignedRoles): ?>
                                <?php foreach ($assignedRoles as $roleName): ?>
                                    <span class="kg-role-chip">
                                        <?= kg_perm_escape($roleName) ?>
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
                        <td colspan="5" class="text-center text-muted py-4">
                            No permissions found.
                        </td>
                    </tr>
                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <p class="kg-permissions-note mb-0">
            This catalogue displays the existing system permissions.
            Permission definitions are protected from accidental deletion.
        </p>

    </div>

    <!-- INDIVIDUAL USER OVERRIDES -->
    <div class="kg-permissions-card">

        <div class="kg-permissions-title">
            <i class="bi bi-person-gear"></i> Individual User Permission Overrides
        </div>

        <p class="kg-permissions-note">
            An individual ALLOW or DENY override takes precedence over the
            user's role permission. Removing an override restores the role-based
            permission decision.
        </p>

        <form method="GET" class="row g-2 mb-4">

            <?php if ($selectedModule !== ''): ?>
                <input type="hidden" name="module"
                       value="<?= kg_perm_escape($selectedModule) ?>">
            <?php endif; ?>

            <div class="col-md-7">
                <label class="form-label small fw-semibold">Select User</label>

                <select name="user_id" class="form-select"
                        onchange="this.form.submit()">

                    <?php foreach ($users as $user): ?>

                        <option value="<?= (int)$user['user_id'] ?>"
                            <?= (int)$user['user_id'] === $selectedUserId ? 'selected' : '' ?>>

                            <?= kg_perm_escape(
                                trim($user['first_name'] . ' ' . $user['last_name'])
                            ) ?>
                            — <?= kg_perm_escape($user['role_name'] ?? 'No Role') ?>
                            (ID: <?= (int)$user['user_id'] ?>)

                        </option>

                    <?php endforeach; ?>

                </select>
            </div>

        </form>

        <?php if (!$selectedUser): ?>

            <div class="alert alert-warning">
                No user selected.
            </div>

        <?php else: ?>

            <div class="alert alert-light border">

                <strong>
                    <?= kg_perm_escape(
                        trim($selectedUser['first_name'] . ' ' . $selectedUser['last_name'])
                    ) ?>
                </strong>

                <span class="text-muted">
                    | <?= kg_perm_escape($selectedUser['role_name'] ?? 'No Role') ?>
                    | <?= kg_perm_escape($selectedUser['email']) ?>
                </span>

                <br>

                <span class="small text-muted">
                    Account status: <?= kg_perm_escape($selectedUser['status']) ?>
                </span>

            </div>

            <?php if ($selectedUserIsAdmin): ?>

                <div class="alert alert-info">
                    <i class="bi bi-shield-lock"></i>
                    Individual overrides are disabled for Administrator accounts.
                    Administrator access is controlled through the protected system role.
                </div>

            <?php elseif (!$isAdministrator || !$canManage): ?>

                <div class="alert alert-warning">
                    You can view permission information, but you are not authorised
                    to change individual user permissions.
                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover kg-permissions-table">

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
                            ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= kg_perm_escape($permission['module_key']) ?>.
                                        <?= kg_perm_escape($permission['action_key']) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?php
                                    $rolesForPermission =
                                        $roleAssignments[$permissionId] ?? [];

                                    $userRole = $selectedUser['role_name'] ?? '';

                                    echo in_array($userRole, $rolesForPermission, true)
                                        ? '<span class="badge bg-success">Granted by role</span>'
                                        : '<span class="badge bg-secondary">Not granted by role</span>';
                                    ?>
                                </td>

                                <td>

                                    <?php if ($override === 'ALLOW'): ?>
                                        <span class="badge bg-success">ALLOW</span>

                                    <?php elseif ($override === 'DENY'): ?>
                                        <span class="badge bg-danger">DENY</span>

                                    <?php else: ?>
                                        <span class="badge bg-secondary">No override</span>
                                    <?php endif; ?>

                                </td>

                                <td>

                                    <div class="d-flex flex-wrap gap-1">

                                        <form method="POST" class="d-flex gap-1">

                                            <input type="hidden" name="csrf_token"
                                                   value="<?= kg_perm_escape($_SESSION['kg_csrf_token']) ?>">

                                            <input type="hidden" name="action"
                                                   value="save_override">

                                            <input type="hidden" name="user_id"
                                                   value="<?= $selectedUserId ?>">

                                            <input type="hidden" name="permission_id"
                                                   value="<?= $permissionId ?>">

                                            <select name="permission_effect"
                                                    class="form-select form-select-sm"
                                                    required>

                                                   <option value="" disabled                                                        
                                                        <?= $override === '' ? 'selected' : '' ?>>
                                                        Choose action
                                                    </option>

                                                    <option value="ALLOW"
                                                        <?= $override === 'ALLOW' ? 'selected' : '' ?>>
                                                        Allow
                                                    </option>

                                                    <option value="DENY"
                                                        <?= $override === 'DENY' ? 'selected' : '' ?>>
                                                        Deny
                                                    </option>

                                            </select>

                                            <button type="submit"
                                                    class="btn btn-primary btn-sm">
                                                Save
                                            </button>

                                        </form>

                                        <?php if ($override !== ''): ?>

                                            <form method="POST"
                                                  onsubmit="return confirm('Remove this individual permission override?');">

                                                <input type="hidden" name="csrf_token"
                                                       value="<?= kg_perm_escape($_SESSION['kg_csrf_token']) ?>">

                                                <input type="hidden" name="action"
                                                       value="remove_override">

                                                <input type="hidden" name="user_id"
                                                       value="<?= $selectedUserId ?>">

                                                <input type="hidden" name="permission_id"
                                                       value="<?= $permissionId ?>">

                                                <button type="submit"
                                                        class="btn btn-outline-danger btn-sm">
                                                    <i class="bi bi-x-circle"></i>
                                                </button>

                                            </form>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        <?php endif; ?>

    </div>

</div>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>
