
<?php
// ======================================================
// HAB AUDIT ERP - USER STATUS MANAGEMENT
// Activate / Deactivate User Accounts
// ======================================================

require_once __DIR__ . '/users_common.php';

// ======================================================
// REQUEST VALIDATION
// ======================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    users_redirect('users_list.php');
}

try {

    // Verify CSRF token
    users_verify_csrf();

    // Validate submitted values
    $id = filter_var(
        $_POST['user_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $status = $_POST['status'] ?? '';

    if (
        !$id ||
        $id < 1 ||
        !is_string($status) ||
        !in_array($status, ['Active', 'Inactive'], true)
    ) {
        throw new Exception("Invalid user status request.");
    }

    $currentUserId = (int)($_SESSION['user_id'] ?? 0);

    // ==================================================
    // PREVENT SELF-DEACTIVATION
    // ==================================================

    if ($id === $currentUserId && $status === 'Inactive') {
        throw new Exception(
            "You cannot deactivate your own account."
        );
    }

    // ==================================================
    // START DATABASE TRANSACTION
    // ==================================================

    $conn->beginTransaction();

    // Lock active Administrator records.
    // This helps prevent simultaneous changes that could
    // leave the system without an active Administrator.

    $adminLock = $conn->query("
        SELECT u.user_id
        FROM users u
        INNER JOIN roles r
            ON r.role_id = u.role_id
        WHERE LOWER(TRIM(r.role_name)) = 'administrator'
          AND u.status = 'Active'
        ORDER BY u.user_id
        FOR UPDATE
    ");

    $activeAdminIds = $adminLock->fetchAll(PDO::FETCH_COLUMN);

    // ==================================================
    // RETRIEVE AND LOCK TARGET USER
    // ==================================================

    $stmt = $conn->prepare("
        SELECT
            u.user_id,
            u.status,
            r.role_name
        FROM users u
        LEFT JOIN roles r
            ON r.role_id = u.role_id
        WHERE u.user_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([$id]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        throw new Exception("User account not found.");
    }

    // ==================================================
    // PREVENT LAST ADMINISTRATOR DEACTIVATION
    // ==================================================

    if (
        $status === 'Inactive' &&
        $user['status'] === 'Active' &&
        strtolower(trim($user['role_name'] ?? '')) === 'administrator' &&
        count($activeAdminIds) <= 1
    ) {
        throw new Exception(
            "You cannot deactivate the last active Administrator."
        );
    }

    // ==================================================
    // UPDATE USER STATUS
    // ==================================================

    $update = $conn->prepare("
        UPDATE users
        SET status = ?
        WHERE user_id = ?
    ");

    $update->execute([
        $status,
        $id
    ]);

    // ==================================================
    // RECORD ACTIVITY IN AUDIT LOG
    // ==================================================

    users_log_activity(
        $conn,
        $currentUserId,
        'USER_STATUS_CHANGED',
        "Changed user account #{$id} status to {$status}"
    );

    // ==================================================
    // COMMIT TRANSACTION
    // ==================================================

    $conn->commit();

    users_redirect('users_list.php?status_updated=1');

} catch (PDOException $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log(
        "HAB ERP User Status Database Error: " . $e->getMessage()
    );

    users_redirect(
        'users_list.php?error=' .
        urlencode("Unable to update user status.")
    );

} catch (Exception $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log(
        "HAB ERP User Status Error: " . $e->getMessage()
    );

    users_redirect(
        'users_list.php?error=' .
        urlencode($e->getMessage())
    );

} catch (Throwable $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log(
        "HAB ERP User Status System Error: " . $e->getMessage()
    );

    users_redirect(
        'users_list.php?error=' .
        urlencode("An unexpected error occurred.")
    );
}
