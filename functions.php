<?php
function isAdmin() {
    return $_SESSION['role'] === 'Admin';
}

function userName() {
    return $_SESSION['full_name'] ?? 'User';
}
?>