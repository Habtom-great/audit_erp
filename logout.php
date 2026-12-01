<?php
session_start();

// ======================================================
// CLEAR ALL SESSION DATA
// ======================================================
$_SESSION = [];

// ======================================================
// DELETE SESSION COOKIE (SECURITY BEST PRACTICE)
// ======================================================
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// ======================================================
// DESTROY SESSION
// ======================================================
session_destroy();

// ======================================================
// REDIRECT TO LOGIN PAGE
// ======================================================
header("Location: /login.php");
exit();
?>
