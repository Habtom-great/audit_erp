<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ======================================================
// CLEAR ALL SESSION DATA
// ======================================================
$_SESSION = [];

// ======================================================
// DELETE SESSION COOKIE (SECURITY BEST PRACTICE)
// ======================================================
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'] ?: '/',
        $params['domain'] ?: '',
        (bool)$params['secure'],
        (bool)$params['httponly']
    );
}

// ======================================================
// DESTROY SESSION
// ======================================================
session_destroy();

// ======================================================
// REDIRECT TO LOGIN PAGE (SUBFOLDER-SAFE)
// ======================================================
$scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '');
$scriptDir = str_replace('\\', '/', dirname($scriptName));
$basePath = ($scriptDir !== '' && $scriptDir !== '/' && $scriptDir !== '.') ? rtrim($scriptDir, '/') : '';
$loginUrl = ($basePath !== '' ? $basePath : '') . '/login.php?logged_out=1';

header('Location: ' . $loginUrl, true, 302);
exit();