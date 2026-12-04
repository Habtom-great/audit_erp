
<?php
// ======================================================
// HAB AUDIT ERP - CENTRAL AUTHENTICATION AND SECURITY
// ======================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
// ======================================================
// USER AUTHENTICATION
// ======================================================
function require_login(): void {
    if (empty($_SESSION['user_id'])) {
        header("Location: /login.php");
        exit();
    }
}

// ======================================================
// USER INFORMATION
// ======================================================
function user(): array {
    return [
        'id'    => $_SESSION['user_id'] ?? null,
        'name'  => $_SESSION['full_name'] ?? '',
        'email' => $_SESSION['email'] ?? '',
        'role'  => $_SESSION['role'] ?? 'Auditor'
    ];
}

// ======================================================
// CURRENT USER ROLE
// ======================================================
function role(): string {
    return strtolower(trim($_SESSION['role'] ?? 'auditor'));
}

// ======================================================
// ROLE-BASED PERMISSION ENGINE
// ======================================================
function allow(array $roles = []): void {
    require_login();

    $allowed_roles = array_map(
        fn($item) => strtolower(trim($item)),
        $roles
    );

    if (!in_array(role(), $allowed_roles, true)) {
        http_response_code(403);
        exit("
            <div style='font-family:Arial;text-align:center;margin:80px auto;'>
                <h2 style='color:#dc3545;'>403 - Access Denied</h2>
                <p>You are not authorised to access this module.</p>
                <a href='/modules/dashboard/index.php'>Return to Dashboard</a>
            </div>
        ");
    }
}

// ======================================================
// ADMINISTRATOR ACCESS
// ======================================================
function require_admin(): void {
    allow(['Administrator']);
}

// ======================================================
// AUDIT MANAGEMENT ACCESS
// ======================================================
function require_audit_management(): void {
    allow(['Administrator', 'Audit Manager']);
}

// ======================================================
// AUTHENTICATED USER ACCESS
// ======================================================
function require_authenticated_user(): void {
    require_login();
}
?>
