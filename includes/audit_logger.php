<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function logAction($conn, $action, $module, $record_id, $old = null, $new = null){

    $stmt = $conn->prepare("
        INSERT INTO audit_trails
        (user_id, username, action, module, record_id, old_value, new_value, ip_address)
        VALUES (?,?,?,?,?,?,?,?)
    ");

    $stmt->execute([
        $_SESSION['user_id'] ?? null,
        $_SESSION['full_name'] ?? 'Unknown',
        $action,
        $module,
        $record_id,
        $old ? json_encode($old) : null,
        $new ? json_encode($new) : null,
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}
?>