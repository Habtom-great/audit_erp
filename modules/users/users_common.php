
<?php
// ======================================================
// HAB AUDIT ERP - SHARED USER MANAGEMENT FUNCTIONS
// ======================================================

require_once __DIR__ . '/../../includes/auth.php';
require_admin();

require_once __DIR__ . '/../../config/database.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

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

function users_csrf_token(): string
{
    return $_SESSION['csrf_token'];
}

function users_verify_csrf(): void
{
    $submitted = $_POST['csrf_token'] ?? '';

    if (!is_string($submitted) || $submitted === '') {
        throw new Exception("Security token missing. Please refresh the page.");
    }

    if (!hash_equals($_SESSION['csrf_token'], $submitted)) {
        error_log("HAB ERP: User management CSRF validation failed.");
        throw new Exception("Security validation failed. Please refresh the page.");
    }
}

// ======================================================
// SHARED HELPERS
// ======================================================

function users_escape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function users_redirect(string $url): never
{
    header("Location: " . $url);
    exit();
}

// ======================================================
// USER ACTIVITY LOG
// Uses the existing audit_logs table.
// ======================================================

function users_log_activity(
    PDO $conn,
    int $userId,
    string $action,
    string $description
): void {
    try {
        $stmt = $conn->prepare("
            INSERT INTO audit_logs
                (user_id, action, description, ip_address)
            VALUES
                (:user_id, :action, :description, :ip)
        ");

        $stmt->execute([
            ':user_id' => $userId,
            ':action' => $action,
            ':description' => $description,
            ':ip' => substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45)
        ]);

    } catch (Throwable $e) {
        error_log("HAB ERP Activity Log Error: " . $e->getMessage());
    }
}
