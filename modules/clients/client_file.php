<?php
declare(strict_types=1);

/**
 * ============================================================
 * KG CERTIFIED AUDIT FIRM
 * File: modules/clients/client_file.php
 * Secure Download & Print Stream for Client Documents
 * ============================================================
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth.php';
require_login();

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/access_control.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if (!function_exists('kg_has_permission') || !kg_has_permission('clients', 'view')) {
    http_response_code(403);
    exit('Access denied.');
}

$docId = filter_input(INPUT_GET, 'doc_id', FILTER_VALIDATE_INT);
$mode  = strtolower((string)($_GET['mode'] ?? 'download'));

if (!$docId || $docId <= 0) {
    http_response_code(400);
    exit('Invalid document ID.');
}

$stmt = $conn->prepare('
    SELECT doc_id, client_id, stored_filename, original_name, mime_type, file_size
    FROM client_documents
    WHERE doc_id = ?
    LIMIT 1
');
$stmt->execute([$docId]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$doc) {
    http_response_code(404);
    exit('Document record not found.');
}

$uploadDir = realpath(__DIR__ . '/../../uploads/client_docs');
if ($uploadDir === false) {
    http_response_code(500);
    exit('Document storage directory is missing.');
}

$safeName = basename((string)$doc['stored_filename']);
$fullPath = realpath($uploadDir . DIRECTORY_SEPARATOR . $safeName);

if ($fullPath === false || strpos($fullPath, $uploadDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($fullPath)) {
    http_response_code(404);
    exit('Stored file not found on disk.');
}

$mime = (string)($doc['mime_type'] ?: 'application/octet-stream');
$downloadName = preg_replace('/[\r\n"]+/', '_', (string)$doc['original_name']) ?: 'document';

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($fullPath));

if ($mode === 'print' && (strpos($mime, 'application/pdf') === 0 || strpos($mime, 'image/') === 0)) {
    header('Content-Disposition: inline; filename="' . $downloadName . '"');
} else {
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
}

readfile($fullPath);
exit;