
<?php
// ==========================================================
// KG CERTIFIED AUDIT FIRM
// CENTRAL ACCESS CONTROL SYSTEM
// File: includes/access_control.php
// ==========================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Load the existing database connection.
// The application uses PDO variable: $conn
require_once __DIR__ . '/../config/database.php';

/**
 * Check whether a user is logged in.
 */
if (!function_exists('kg_is_logged_in')) {
    function kg_is_logged_in(): bool
    {
        return !empty($_SESSION['user_id']);
    }
}

/**
 * Get the current logged-in user's ID.
 */
if (!function_exists('kg_current_user_id')) {
    function kg_current_user_id(): ?int
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }

        return (int) $_SESSION['user_id'];
    }
}

/**
 * Check whether a user has permission to perform an action.
 *
 * Permission priority:
 * 1. Individual DENY overrides role permission.
 * 2. Individual ALLOW overrides role permission.
 * 3. Otherwise, use the user's role permissions.
 * 4. Missing permissions are denied.
 *
 * Examples:
 * kg_has_permission('clients', 'view')
 * kg_has_permission('engagements', 'create')
 * kg_has_permission('reports', 'approve')
 */
if (!function_exists('kg_has_permission')) {

    function kg_has_permission(
        string $module,
        string $action = 'view'
    ): bool {

        global $conn;

        static $permissionCache = [];

        $userId = kg_current_user_id();

        $module = strtolower(trim($module));
        $action = strtolower(trim($action));

        // Fail closed.
        if (
            !$userId ||
            $module === '' ||
            $action === '' ||
            !isset($conn) ||
            !($conn instanceof PDO)
        ) {
            return false;
        }

        $cacheKey = $userId . ':' . $module . ':' . $action;

        if (array_key_exists($cacheKey, $permissionCache)) {
            return $permissionCache[$cacheKey];
        }

        try {

            // --------------------------------------------------
            // STEP 1: Verify user exists and is active.
            // Always obtain role information from the database.
            // --------------------------------------------------

            $userStmt = $conn->prepare("
                SELECT
                    u.user_id,
                    u.role_id,
                    u.status
                FROM users u
                WHERE u.user_id = :user_id
                LIMIT 1
            ");

            $userStmt->execute([
                ':user_id' => $userId
            ]);

            $user = $userStmt->fetch(PDO::FETCH_ASSOC);

            if (
                !$user ||
                $user['status'] !== 'Active' ||
                empty($user['role_id'])
            ) {
                $permissionCache[$cacheKey] = false;
                return false;
            }

            $roleId = (int) $user['role_id'];

            // --------------------------------------------------
            // STEP 2: Find the requested permission.
            // --------------------------------------------------

            $permissionStmt = $conn->prepare("
                SELECT permission_id
                FROM erp_permissions
                WHERE module_key = :module
                  AND action_key = :action
                LIMIT 1
            ");

            $permissionStmt->execute([
                ':module' => $module,
                ':action' => $action
            ]);

            $permissionId = $permissionStmt->fetchColumn();

            if (!$permissionId) {
                $permissionCache[$cacheKey] = false;
                return false;
            }

            $permissionId = (int) $permissionId;

            // --------------------------------------------------
            // STEP 3: Check individual user permission.
            // Individual permission overrides role permission.
            // --------------------------------------------------

            $userPermissionStmt = $conn->prepare("
                SELECT permission_effect
                FROM erp_user_permissions
                WHERE user_id = :user_id
                  AND permission_id = :permission_id
                LIMIT 1
            ");

            $userPermissionStmt->execute([
                ':user_id' => $userId,
                ':permission_id' => $permissionId
            ]);

            $userEffect = $userPermissionStmt->fetchColumn();

            if ($userEffect === 'DENY') {
                $permissionCache[$cacheKey] = false;
                return false;
            }

            if ($userEffect === 'ALLOW') {
                $permissionCache[$cacheKey] = true;
                return true;
            }

            // --------------------------------------------------
            // STEP 4: Check role-based permission.
            // --------------------------------------------------

            $rolePermissionStmt = $conn->prepare("
                SELECT 1
                FROM erp_role_permissions
                WHERE role_id = :role_id
                  AND permission_id = :permission_id
                LIMIT 1
            ");

            $rolePermissionStmt->execute([
                ':role_id' => $roleId,
                ':permission_id' => $permissionId
            ]);

            $hasPermission = (bool) $rolePermissionStmt->fetchColumn();

            $permissionCache[$cacheKey] = $hasPermission;

            return $hasPermission;

        } catch (Throwable $e) {

            // Do not expose database errors to users.
            error_log(
                'KG Access Control Error: ' . $e->getMessage()
            );

            $permissionCache[$cacheKey] = false;

            return false;
        }
    }
}

/**
 * Require a specific permission before displaying a page.
 *
 * Example:
 * kg_require_permission('clients', 'view');
 */
if (!function_exists('kg_require_permission')) {

    function kg_require_permission(
        string $module,
        string $action = 'view'
    ): void {

        // Redirect users who are not logged in.
        if (!kg_is_logged_in()) {

            header('Location: /login.php');
            exit;
        }

        // Check requested permission.
        if (!kg_has_permission($module, $action)) {

            http_response_code(403);

            echo '<!DOCTYPE html>';
            echo '<html lang="en">';
            echo '<head>';
            echo '<meta charset="UTF-8">';
            echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
            echo '<title>Access Denied | KG Certified Audit Firm</title>';

            echo '<style>
                * {
                    box-sizing: border-box;
                }

                body {
                    margin: 0;
                    padding: 25px;
                    min-height: 100vh;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    background: #f3f6fa;
                    font-family: Arial, sans-serif;
                    color: #26364a;
                }

                .kg-access-denied {
                    width: 100%;
                    max-width: 520px;
                    padding: 40px 30px;
                    background: #ffffff;
                    border-radius: 12px;
                    text-align: center;
                    box-shadow: 0 8px 30px rgba(20, 43, 73, .08);
                }

                .kg-access-denied h1 {
                    color: #b42318;
                    font-size: 24px;
                    margin: 0 0 15px;
                }

                .kg-access-denied p {
                    color: #68778a;
                    line-height: 1.7;
                    font-size: 14px;
                }

                .kg-access-denied a {
                    display: inline-block;
                    margin-top: 18px;
                    padding: 12px 22px;
                    background: #142b49;
                    color: #ffffff;
                    text-decoration: none;
                    border-radius: 6px;
                    font-size: 13px;
                    font-weight: 600;
                }

                .kg-access-denied a:hover {
                    background: #c49a45;
                }
            </style>';

            echo '</head>';
            echo '<body>';

            echo '<div class="kg-access-denied">';
            echo '<h1>Access Denied</h1>';
            echo '<p>You do not have permission to access this page or perform this action.</p>';
            echo '<p>Please contact your system administrator if you believe this is an error.</p>';
            echo '<a href="/modules/dashboard/index.php">Return to Dashboard</a>';
            echo '</div>';

            echo '</body>';
            echo '</html>';

            exit;
        }
    }
}

/**
 * Compatibility helper for audit management access.
 */
if (!function_exists('kg_require_audit_management')) {

    function kg_require_audit_management(): void
    {
        if (!kg_is_logged_in()) {
            header('Location: /login.php');
            exit;
        }

        if (
            !kg_has_permission('engagements', 'view') &&
            !kg_has_permission('planning', 'view')
        ) {
            http_response_code(403);
            exit('Access denied. Audit management permission required.');
        }
    }
}

// ==========================================================
// END OF KG ACCESS CONTROL SYSTEM
// ==========================================================
