<?php
/**
 * ============================================================
 * KG CERTIFIED AUDIT FIRM
 * File: modules/clients/view_client.php
 * Client Statutory Profile, Year-Based Documents & Correspondence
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

$hasPermission = static function (string $permission): bool {
    return function_exists('kg_has_permission') && kg_has_permission('clients', $permission);
};

if (!$hasPermission('view')) {
    http_response_code(403);
    exit('Access denied. You do not have permission to view client profiles.');
}

if (!function_exists('h')) {
    function h($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (empty($_SESSION['hab_csrf_token'])) {
    $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['hab_csrf_token'];

$ALLOWED_YEARS = ['2026/27', '2025/26', '2024/25', '2023/24'];
$DOC_CATEGORIES = [
    'Business License',
    'Commercial Registration',
    'Tax Clearance / TIN Certificate',
    'Memorandum & Articles',
    'Engagement Letter',
    'Management Representation Letter',
    'Other Statutory / Audit File',
];

$clientId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$clientId) {
    $clientId = filter_input(INPUT_GET, 'client_id', FILTER_VALIDATE_INT);
}
if (!$clientId && isset($_POST['client_id'])) {
    $clientId = filter_var($_POST['client_id'], FILTER_VALIDATE_INT);
}

$selectedYear = trim((string)($_GET['year'] ?? '2025/26'));
if ($selectedYear !== 'ALL' && !in_array($selectedYear, $ALLOWED_YEARS, true)) {
    $selectedYear = '2025/26';
}

$client = null;
$engagements = [];
$documents = [];
$correspondence = [];
$clientDocChoices = [];
$metrics = [
    'engagements' => 0,
    'active_eng'  => 0,
    'documents'   => 0,
    'corresp'     => 0,
];
$loadError = '';
$flashError = '';
$flashSuccess = '';

if (!$clientId || $clientId <= 0) {
    $loadError = 'No valid Client ID was specified.';
} else {
    try {
        $stmt = $conn->prepare('
            SELECT client_id, company_name, registration_no, tin_no, sector, industry,
                   industry_type, contact_person, phone, email, address,
                   status, pie_status, created_at
            FROM clients
            WHERE client_id = ?
            LIMIT 1
        ');
        $stmt->execute([$clientId]);
        $client = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$client) {
            $loadError = 'Client #' . (int)$clientId . ' was not found in the register.';
        }
    } catch (PDOException $e) {
        error_log('KG ERP view_client load error: ' . $e->getMessage());
        $loadError = 'Unable to load the client profile.';
    }
}

// ------------------------------------------------------------
// UPLOAD CLIENT DOCUMENT BY YEAR (POST)
// ------------------------------------------------------------
if ($client && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_client_doc'])) {
    $postYear = trim((string)($_POST['audit_year'] ?? '2025/26'));
    if (!in_array($postYear, $ALLOWED_YEARS, true)) {
        $postYear = '2025/26';
    }

    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $flashError = 'Session validation failed. Please refresh and try again.';
    } elseif (!$hasPermission('edit')) {
        $flashError = 'You do not have permission to upload client documents.';
    } else {
        $docCategory = trim((string)($_POST['doc_category'] ?? 'Other Statutory / Audit File'));
        if (!in_array($docCategory, $DOC_CATEGORIES, true)) {
            $docCategory = 'Other Statutory / Audit File';
        }
        $docTitle   = trim((string)($_POST['doc_title'] ?? ''));
        $refNo      = trim((string)($_POST['reference_no'] ?? ''));
        $issueDate  = trim((string)($_POST['issue_date'] ?? '')) ?: null;
        $expiryDate = trim((string)($_POST['expiry_date'] ?? '')) ?: null;

        if ($issueDate !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $issueDate)) {
            $issueDate = null;
        }
        if ($expiryDate !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiryDate)) {
            $expiryDate = null;
        }

        $file = $_FILES['client_file'] ?? null;

        if ($docTitle === '') {
            $flashError = 'Document title is required.';
        } elseif (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $flashError = 'Please choose a file to upload.';
        } elseif ((int)($file['size'] ?? 0) <= 0 || (int)($file['size'] ?? 0) > 10 * 1024 * 1024) {
            $flashError = 'File size must be greater than 0 and at most 10 MB.';
        } else {
            $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
            $allowedMap = [
                'pdf'  => 'application/pdf',
                'png'  => 'image/png',
                'jpg'  => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ];

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $detectedMime = (string)$finfo->file((string)$file['tmp_name']);
            $allowedDetected = [
                'application/pdf',
                'image/png',
                'image/jpeg',
                'application/octet-stream',
                'application/zip',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ];

            if (!isset($allowedMap[$ext]) || !in_array($detectedMime, $allowedDetected, true)) {
                $flashError = 'Unsupported file format. Allowed: PDF, PNG, JPG, JPEG, DOCX, XLSX.';
            } else {
                $uploadDir = __DIR__ . '/../../uploads/client_docs';
                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0750, true) && !is_dir($uploadDir)) {
                    $flashError = 'Unable to create document storage directory.';
                } else {
                    $storedName = 'c' . (int)$client['client_id'] . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
                    $targetPath = $uploadDir . DIRECTORY_SEPARATOR . $storedName;

                    if (!move_uploaded_file((string)$file['tmp_name'], $targetPath)) {
                        $flashError = 'Failed to move uploaded file to storage.';
                    } else {
                        try {
                            $ins = $conn->prepare('
                                INSERT INTO client_documents
                                    (client_id, audit_year, doc_category, doc_title, reference_no,
                                     issue_date, expiry_date, stored_filename, original_name,
                                     mime_type, file_size, uploaded_by)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ');
                            $ins->execute([
                                (int)$client['client_id'],
                                $postYear,
                                $docCategory,
                                $docTitle,
                                $refNo !== '' ? $refNo : null,
                                $issueDate,
                                $expiryDate,
                                $storedName,
                                (string)$file['name'],
                                $allowedMap[$ext],
                                (int)filesize($targetPath),
                                (int)($_SESSION['user_id'] ?? 0) ?: null,
                            ]);

                            $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
                            header('Location: view_client.php?' . http_build_query([
                                'id'       => (int)$client['client_id'],
                                'year'     => $postYear,
                                'uploaded' => '1',
                            ]), true, 303);
                            exit;
                        } catch (PDOException $e) {
                            @unlink($targetPath);
                            error_log('KG ERP doc insert error: ' . $e->getMessage());
                            $flashError = 'Unable to save document metadata.';
                        }
                    }
                }
            }
        }
    }
}

// ------------------------------------------------------------
// REMOVE UPLOADED DOCUMENT (POST)
// ------------------------------------------------------------
if ($client && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_client_doc'])) {
    $redirectYear = trim((string)($_POST['current_year'] ?? $selectedYear));
    if ($redirectYear !== 'ALL' && !in_array($redirectYear, $ALLOWED_YEARS, true)) {
        $redirectYear = '2025/26';
    }

    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $flashError = 'Session validation failed. Please refresh and try again.';
    } elseif (!$hasPermission('edit')) {
        $flashError = 'You do not have permission to remove client documents.';
    } else {
        $docId = filter_var($_POST['doc_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$docId || $docId <= 0) {
            $flashError = 'Invalid document reference.';
        } else {
            try {
                $sel = $conn->prepare('
                    SELECT doc_id, stored_filename
                    FROM client_documents
                    WHERE doc_id = ? AND client_id = ?
                    LIMIT 1
                ');
                $sel->execute([$docId, (int)$client['client_id']]);
                $docRow = $sel->fetch(PDO::FETCH_ASSOC);

                if (!$docRow) {
                    $flashError = 'Document not found for this client.';
                } else {
                    $del = $conn->prepare('DELETE FROM client_documents WHERE doc_id = ? AND client_id = ?');
                    $del->execute([$docId, (int)$client['client_id']]);

                    if ($del->rowCount() > 0 && !empty($docRow['stored_filename'])) {
                        $uploadDir = realpath(__DIR__ . '/../../uploads/client_docs');
                        if ($uploadDir !== false) {
                            $safeName = basename((string)$docRow['stored_filename']);
                            $fullPath = realpath($uploadDir . DIRECTORY_SEPARATOR . $safeName);
                            if ($fullPath !== false && strpos($fullPath, $uploadDir . DIRECTORY_SEPARATOR) === 0 && is_file($fullPath)) {
                                @unlink($fullPath);
                            }
                        }
                    }

                    $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
                    header('Location: view_client.php?' . http_build_query([
                        'id'      => (int)$client['client_id'],
                        'year'    => $redirectYear,
                        'removed' => '1',
                    ]), true, 303);
                    exit;
                }
            } catch (PDOException $e) {
                error_log('KG ERP doc delete error: ' . $e->getMessage());
                $flashError = 'Unable to remove the document.';
            }
        }
    }
}

// ------------------------------------------------------------
// LOG CORRESPONDENCE BY YEAR (POST)
// ------------------------------------------------------------
if ($client && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_correspondence'])) {
    $postYear = trim((string)($_POST['corr_year'] ?? '2025/26'));
    if (!in_array($postYear, $ALLOWED_YEARS, true)) {
        $postYear = '2025/26';
    }

    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $flashError = 'Session validation failed. Please refresh and try again.';
    } elseif (!$hasPermission('edit')) {
        $flashError = 'You do not have permission to log correspondence.';
    } else {
        $corrDate     = trim((string)($_POST['corr_date'] ?? date('Y-m-d')));
        $direction    = trim((string)($_POST['direction'] ?? 'Outgoing'));
        $counterparty = trim((string)($_POST['counterparty'] ?? ''));
        $subject      = trim((string)($_POST['subject'] ?? ''));
        $notes        = trim((string)($_POST['notes'] ?? ''));
        $linkedDocId  = filter_var($_POST['doc_id'] ?? null, FILTER_VALIDATE_INT) ?: null;

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $corrDate)) {
            $corrDate = date('Y-m-d');
        }
        if (!in_array($direction, ['Incoming', 'Outgoing'], true)) {
            $direction = 'Outgoing';
        }

        if ($subject === '') {
            $flashError = 'Correspondence subject is required.';
        } else {
            try {
                if ($linkedDocId !== null) {
                    $chkDoc = $conn->prepare('SELECT doc_id FROM client_documents WHERE doc_id = ? AND client_id = ?');
                    $chkDoc->execute([$linkedDocId, (int)$client['client_id']]);
                    if (!$chkDoc->fetchColumn()) {
                        $linkedDocId = null;
                    }
                }

                $insCorr = $conn->prepare('
                    INSERT INTO client_correspondence
                        (client_id, audit_year, corr_date, direction, counterparty, subject, notes, doc_id, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ');
                $insCorr->execute([
                    (int)$client['client_id'],
                    $postYear,
                    $corrDate,
                    $direction,
                    $counterparty !== '' ? $counterparty : null,
                    $subject,
                    $notes !== '' ? $notes : null,
                    $linkedDocId,
                    (int)($_SESSION['user_id'] ?? 0) ?: null,
                ]);

                $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
                header('Location: view_client.php?' . http_build_query([
                    'id'         => (int)$client['client_id'],
                    'year'       => $postYear,
                    'corr_saved' => '1',
                ]), true, 303);
                exit;
            } catch (PDOException $e) {
                error_log('KG ERP correspondence insert error: ' . $e->getMessage());
                $flashError = 'Unable to save correspondence entry.';
            }
        }
    }
}

// ------------------------------------------------------------
// REMOVE LOGGED CORRESPONDENCE (POST)
// ------------------------------------------------------------
if ($client && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_correspondence'])) {
    $redirectYear = trim((string)($_POST['current_year'] ?? $selectedYear));
    if ($redirectYear !== 'ALL' && !in_array($redirectYear, $ALLOWED_YEARS, true)) {
        $redirectYear = '2025/26';
    }

    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $flashError = 'Session validation failed. Please refresh and try again.';
    } elseif (!$hasPermission('edit')) {
        $flashError = 'You do not have permission to remove correspondence records.';
    } else {
        $corrId = filter_var($_POST['corr_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$corrId || $corrId <= 0) {
            $flashError = 'Invalid correspondence reference.';
        } else {
            try {
                $delCorr = $conn->prepare('DELETE FROM client_correspondence WHERE corr_id = ? AND client_id = ?');
                $delCorr->execute([$corrId, (int)$client['client_id']]);

                if ($delCorr->rowCount() === 0) {
                    $flashError = 'Correspondence record not found for this client.';
                } else {
                    $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
                    header('Location: view_client.php?' . http_build_query([
                        'id'           => (int)$client['client_id'],
                        'year'         => $redirectYear,
                        'corr_removed' => '1',
                    ]), true, 303);
                    exit;
                }
            } catch (PDOException $e) {
                error_log('KG ERP correspondence delete error: ' . $e->getMessage());
                $flashError = 'Unable to remove the correspondence entry.';
            }
        }
    }
}

// ------------------------------------------------------------
// LOAD ENGAGEMENTS, DOCUMENTS & CORRESPONDENCE
// ------------------------------------------------------------
if ($client) {
    $cid = (int)$client['client_id'];

    if (isset($_GET['uploaded']) && $_GET['uploaded'] === '1' && $flashError === '') {
        $flashSuccess = 'Document uploaded and filed under year ' . $selectedYear . '.';
    } elseif (isset($_GET['removed']) && $_GET['removed'] === '1' && $flashError === '') {
        $flashSuccess = 'Document removed successfully.';
    } elseif (isset($_GET['corr_saved']) && $_GET['corr_saved'] === '1' && $flashError === '') {
        $flashSuccess = 'Correspondence entry saved under year ' . $selectedYear . '.';
    } elseif (isset($_GET['corr_removed']) && $_GET['corr_removed'] === '1' && $flashError === '') {
        $flashSuccess = 'Correspondence entry removed successfully.';
    }

    try {
        $engStmt = $conn->prepare('
            SELECT *
            FROM audit_engagements
            WHERE client_id = ? AND COALESCE(is_deleted, 0) = 0
            ORDER BY engagement_id DESC
            LIMIT 10
        ');
        $engStmt->execute([$cid]);
        $engagements = $engStmt->fetchAll(PDO::FETCH_ASSOC);
        $metrics['engagements'] = count($engagements);

        foreach ($engagements as $e) {
            $st = strtolower((string)($e['status'] ?? ''));
            if (in_array($st, ['active', 'in progress', 'ongoing', 'planning', 'fieldwork'], true)) {
                $metrics['active_eng']++;
            }
        }
    } catch (Throwable $ignore) {
    }

    try {
        $docSql = 'SELECT * FROM client_documents WHERE client_id = ?';
        $docParams = [$cid];
        if ($selectedYear !== 'ALL') {
            $docSql .= ' AND audit_year = ?';
            $docParams[] = $selectedYear;
        }
        $docSql .= ' ORDER BY created_at DESC, doc_id DESC';
        $dStmt = $conn->prepare($docSql);
        $dStmt->execute($docParams);
        $documents = $dStmt->fetchAll(PDO::FETCH_ASSOC);
        $metrics['documents'] = count($documents);

        $choiceStmt = $conn->prepare('SELECT doc_id, audit_year, doc_title FROM client_documents WHERE client_id = ? ORDER BY doc_id DESC');
        $choiceStmt->execute([$cid]);
        $clientDocChoices = $choiceStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $ignore) {
    }

    try {
        $corrSql = 'SELECT c.*, d.doc_title
                    FROM client_correspondence c
                    LEFT JOIN client_documents d ON d.doc_id = c.doc_id
                    WHERE c.client_id = ?';
        $corrParams = [$cid];
        if ($selectedYear !== 'ALL') {
            $corrSql .= ' AND c.audit_year = ?';
            $corrParams[] = $selectedYear;
        }
        $corrSql .= ' ORDER BY c.corr_date DESC, c.corr_id DESC';
        $cStmt = $conn->prepare($corrSql);
        $cStmt->execute($corrParams);
        $correspondence = $cStmt->fetchAll(PDO::FETCH_ASSOC);
        $metrics['corresp'] = count($correspondence);
    } catch (Throwable $ignore) {
    }
}

$statusClass = [
    'Active'    => 'vp-active',
    'Inactive'  => 'vp-inactive',
    'Suspended' => 'vp-suspended',
    'High Risk' => 'vp-high',
];

$initials = 'CL';
if ($client && !empty($client['company_name'])) {
    $words = preg_split('/\s+/', trim((string)$client['company_name'])) ?: [];
    $letters = '';
    foreach (array_slice($words, 0, 2) as $w) {
        $letters .= mb_strtoupper(mb_substr($w, 0, 1));
    }
    if ($letters !== '') {
        $initials = $letters;
    }
}

$pageTitle = $client ? ($client['company_name'] . ' — Client Profile') : 'Client Profile';
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.vp{
    --ink:#0f172a;
    --ink-muted:#64748b;
    --line:#e2e8f0;
    --line-soft:#f1f5f9;
    --brand:#0f766e;
    --brand-dark:#115e59;
    --brand-soft:#f0fdfa;
    --navy:#1e293b;
    color:var(--ink);
    font-size:13px;
}
.vp-page{
    background:#f8fafc;
    min-height:calc(100vh - 64px);
    padding:18px 20px 36px;
}
.vp .btn{
    font-size:12.5px;
    font-weight:600;
    border-radius:8px;
    padding:.36rem .76rem;
    transition:all .15s ease;
}
.vp .btn-brand{
    background:var(--brand);
    border-color:var(--brand);
    color:#fff;
    box-shadow:0 1px 2px rgba(15,118,110,.18);
}
.vp .btn-brand:hover{
    background:var(--brand-dark);
    border-color:var(--brand-dark);
    color:#fff;
}
.vp :focus-visible{
    outline:2px solid var(--brand);
    outline-offset:2px;
}
.vp-nav{
    display:flex;
    flex-wrap:wrap;
    justify-content:space-between;
    align-items:center;
    gap:10px;
    margin-bottom:14px;
}
.vp-crumb{
    display:inline-flex;
    align-items:center;
    gap:6px;
    font-size:12px;
    color:var(--ink-muted);
}
.vp-crumb a{
    color:var(--brand-dark);
    text-decoration:none;
    font-weight:600;
}
.vp-crumb a:hover{text-decoration:underline;}
.vp-hero{
    background:#fff;
    border:1px solid var(--line);
    border-radius:12px;
    padding:18px 20px;
    box-shadow:0 1px 3px rgba(15,23,42,.04);
    margin-bottom:14px;
    display:flex;
    flex-wrap:wrap;
    justify-content:space-between;
    align-items:flex-start;
    gap:16px;
}
.vp-hero-left{
    display:flex;
    align-items:flex-start;
    gap:14px;
    min-width:260px;
}
.vp-avatar{
    width:50px;
    height:50px;
    border-radius:12px;
    background:linear-gradient(135deg,#0f766e,#115e59);
    color:#fff;
    font-weight:700;
    font-size:17px;
    letter-spacing:.03em;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    flex-shrink:0;
    box-shadow:0 2px 6px rgba(15,118,110,.22);
}
.vp-title-row{
    display:flex;
    flex-wrap:wrap;
    align-items:center;
    gap:8px;
}
.vp-title-row h3{
    font-size:20px;
    font-weight:700;
    letter-spacing:-0.015em;
    color:var(--navy);
    margin:0;
}
.vp-meta{
    display:flex;
    flex-wrap:wrap;
    align-items:center;
    gap:12px;
    margin-top:6px;
    font-size:12px;
    color:var(--ink-muted);
}
.vp-meta-item{
    display:inline-flex;
    align-items:center;
    gap:5px;
}
.vp-mono{
    font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;
    font-weight:600;
    color:#334155;
    font-variant-numeric:tabular-nums;
}
.vp-badge{
    display:inline-flex;
    align-items:center;
    gap:4px;
    padding:2px 9px;
    border-radius:999px;
    font-size:11.5px;
    font-weight:600;
    line-height:1.35;
}
.vp-active{background:#dcfce7;color:#166534;}
.vp-inactive{background:#f1f5f9;color:#475569;}
.vp-suspended{background:#fef3c7;color:#92400e;}
.vp-high{background:#fee2e2;color:#991b1b;}
.vp-pie{background:#fef3c7;color:#92400e;border:1px solid #fde68a;}
.vp-nonpie{background:#f1f5f9;color:#475569;}
.vp-sector{background:#eff6ff;color:#1d4ed8;}
.vp-kpis{
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:12px;
    margin-bottom:14px;
}
.vp-kpi{
    background:#fff;
    border:1px solid var(--line);
    border-radius:10px;
    padding:12px 14px;
    box-shadow:0 1px 2px rgba(15,23,42,.03);
    display:flex;
    align-items:center;
    justify-content:space-between;
}
.vp-kpi-lbl{
    font-size:11px;
    font-weight:700;
    text-transform:uppercase;
    letter-spacing:.04em;
    color:var(--ink-muted);
}
.vp-kpi-val{
    font-size:20px;
    font-weight:700;
    color:var(--navy);
    line-height:1.15;
    margin-top:3px;
    font-variant-numeric:tabular-nums;
}
.vp-kpi-ico{
    width:36px;
    height:36px;
    border-radius:9px;
    background:var(--brand-soft);
    color:var(--brand);
    display:inline-flex;
    align-items:center;
    justify-content:center;
    font-size:16px;
}
.vp-card{
    background:#fff;
    border:1px solid var(--line);
    border-radius:10px;
    box-shadow:0 1px 2px rgba(15,23,42,.03);
    margin-bottom:14px;
    overflow:hidden;
}
.vp-head{
    display:flex;
    flex-wrap:wrap;
    justify-content:space-between;
    align-items:center;
    gap:8px;
    padding:10px 16px;
    background:#f8fafc;
    border-bottom:1px solid var(--line);
    color:var(--navy);
    font-size:11.5px;
    font-weight:700;
    text-transform:uppercase;
    letter-spacing:.04em;
}
.vp-head i{
    color:var(--brand);
    font-size:14px;
}
.vp-body{
    padding:14px 16px;
}
.vp-grid{
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:12px 20px;
}
.vp-lbl{
    font-size:11px;
    font-weight:700;
    text-transform:uppercase;
    letter-spacing:.03em;
    color:var(--ink-muted);
    margin-bottom:2px;
}
.vp-val{
    font-size:13px;
    font-weight:500;
    color:var(--ink);
    word-break:break-word;
}
.vp-val a{
    color:var(--brand-dark);
    text-decoration:none;
}
.vp-val a:hover{text-decoration:underline;}
.vp-warn-note{
    display:flex;
    align-items:center;
    gap:8px;
    background:#fffbeb;
    border:1px solid #fde68a;
    color:#92400e;
    border-radius:8px;
    padding:7px 12px;
    font-size:12px;
    margin-bottom:10px;
}
.vp-table{
    width:100%;
    border-collapse:separate;
    border-spacing:0;
}
.vp-table th{
    background:#f8fafc;
    color:#475569;
    font-size:11px;
    font-weight:700;
    padding:8px 12px;
    text-align:left;
    border-bottom:1px solid var(--line);
    text-transform:uppercase;
    letter-spacing:.04em;
    white-space:nowrap;
}
.vp-table td{
    padding:8px 12px;
    border-bottom:1px solid var(--line-soft);
    font-size:12.5px;
    vertical-align:middle;
    white-space:nowrap;
}
.vp-table tbody tr:last-child td{border-bottom:0;}
.vp-table tbody tr:hover td{background:#f8fafc;}

@media(max-width:992px){
    .vp-kpis{grid-template-columns:repeat(2,minmax(0,1fr));}
}
@media(max-width:576px){
    .vp-page{padding:14px 12px 26px;}
    .vp-grid{grid-template-columns:1fr;}
    .vp-kpis{grid-template-columns:1fr;}
}
@media print{
    .no-print,.kg-sidebar{display:none !important;}
    .vp-page{padding:0;background:#fff;}
    .vp-hero,.vp-card,.vp-kpi{box-shadow:none;break-inside:avoid;}
}
</style>

<div class="d-flex">
    <div class="no-print">
        <?php require_once __DIR__ . '/../../includes/sidebar-1.php'; ?>
    </div>

    <main class="flex-grow-1 vp">
        <div class="vp-page">

            <div class="vp-nav no-print">
                <div class="vp-crumb">
                    <a href="clients_list.php"><i class="bi bi-people me-1"></i>Clients Register</a>
                    <span>/</span>
                    <span><?= $client ? 'Client #' . (int)$client['client_id'] : 'Profile' ?></span>
                </div>

                <div class="d-flex gap-2 flex-wrap">
                    <a href="clients_list.php" class="btn btn-outline-secondary bg-white">
                        <i class="bi bi-arrow-left me-1"></i>Back to Register
                    </a>
                    <?php if ($client): ?>
                        <button type="button" onclick="window.print()" class="btn btn-outline-secondary bg-white">
                            <i class="bi bi-printer me-1"></i>Print Profile
                        </button>
                        <?php if ($hasPermission('edit')): ?>
                            <a href="edit_client.php?id=<?= (int)$client['client_id'] ?>" class="btn btn-brand">
                                <i class="bi bi-pencil-square me-1"></i>Edit Client
                            </a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($flashError !== ''): ?>
                <div class="alert alert-danger alert-dismissible fade show py-2 small" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i><?= h($flashError) ?>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if ($flashSuccess !== ''): ?>
                <div class="alert alert-success alert-dismissible fade show py-2 small" role="alert">
                    <i class="bi bi-check-circle-fill me-1"></i><?= h($flashSuccess) ?>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if ($loadError !== ''): ?>
                <div class="alert alert-danger py-2 small">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i><?= h($loadError) ?>
                </div>
            <?php elseif ($client):
                $status = $client['status'] ?: 'Active';
                $isPie  = !empty($client['pie_status']);
                $cid    = (int)$client['client_id'];
                $registeredOn = !empty($client['created_at'])
                    ? date('d M Y', strtotime((string)$client['created_at']))
                    : '—';
                $defaultFormYear = $selectedYear === 'ALL' ? '2025/26' : $selectedYear;
            ?>

                <!-- HERO HEADER -->
                <div class="vp-hero">
                    <div class="vp-hero-left">
                        <div class="vp-avatar"><?= h($initials) ?></div>
                        <div>
                            <div class="vp-title-row">
                                <h3><?= h($client['company_name']) ?></h3>
                                <span class="vp-badge <?= h($statusClass[$status] ?? 'vp-inactive') ?>"><?= h($status) ?></span>
                                <?php if ($isPie): ?>
                                    <span class="vp-badge vp-pie"><i class="bi bi-shield-exclamation"></i>PIE Entity</span>
                                <?php else: ?>
                                    <span class="vp-badge vp-nonpie">Non-PIE</span>
                                <?php endif; ?>
                            </div>

                            <div class="vp-meta">
                                <span class="vp-meta-item">
                                    <i class="bi bi-hash"></i>Client ID: <span class="vp-mono"><?= $cid ?></span>
                                </span>
                                <?php if (!empty($client['registration_no'])): ?>
                                    <span class="vp-meta-item">
                                        <i class="bi bi-file-earmark-text"></i>Reg: <span class="vp-mono"><?= h($client['registration_no']) ?></span>
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($client['tin_no'])): ?>
                                    <span class="vp-meta-item">
                                        <i class="bi bi-receipt"></i>TIN: <span class="vp-mono"><?= h($client['tin_no']) ?></span>
                                    </span>
                                <?php endif; ?>
                                <span class="vp-meta-item">
                                    <i class="bi bi-calendar3"></i>Registered: <strong><?= h($registeredOn) ?></strong>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex gap-2 flex-wrap no-print">
                        <a href="../engagements/engagements.php?client_id=<?= $cid ?>" class="btn btn-outline-primary bg-white">
                            <i class="bi bi-briefcase me-1"></i>Engagements
                        </a>
                        <a href="client_dashboard.php?client_id=<?= $cid ?>" class="btn btn-outline-secondary bg-white">
                            <i class="bi bi-speedometer2 me-1"></i>Dashboard
                        </a>
                    </div>
                </div>

                <!-- KPI SUMMARY -->
                <div class="vp-kpis">
                    <div class="vp-kpi">
                        <div>
                            <div class="vp-kpi-lbl">Engagements</div>
                            <div class="vp-kpi-val"><?= (int)$metrics['engagements'] ?></div>
                        </div>
                        <div class="vp-kpi-ico"><i class="bi bi-briefcase"></i></div>
                    </div>
                    <div class="vp-kpi">
                        <div>
                            <div class="vp-kpi-lbl">Active Engagements</div>
                            <div class="vp-kpi-val"><?= (int)$metrics['active_eng'] ?></div>
                        </div>
                        <div class="vp-kpi-ico"><i class="bi bi-activity"></i></div>
                    </div>
                    <div class="vp-kpi">
                        <div>
                            <div class="vp-kpi-lbl">Documents (<?= h($selectedYear) ?>)</div>
                            <div class="vp-kpi-val"><?= (int)$metrics['documents'] ?></div>
                        </div>
                        <div class="vp-kpi-ico"><i class="bi bi-file-earmark-check"></i></div>
                    </div>
                    <div class="vp-kpi">
                        <div>
                            <div class="vp-kpi-lbl">Correspondence (<?= h($selectedYear) ?>)</div>
                            <div class="vp-kpi-val"><?= (int)$metrics['corresp'] ?></div>
                        </div>
                        <div class="vp-kpi-ico"><i class="bi bi-envelope-paper"></i></div>
                    </div>
                </div>

                <!-- STANDING PROFILE & CONTACT -->
                <div class="row g-3">
                    <div class="col-lg-8">
                        <div class="vp-card">
                            <div class="vp-head">
                                <span><i class="bi bi-building me-2"></i>Statutory &amp; Entity Classification</span>
                                <span class="vp-mono">ID #<?= $cid ?></span>
                            </div>
                            <div class="vp-body">
                                <div class="vp-grid">
                                    <div>
                                        <div class="vp-lbl">Legal / Registered Name</div>
                                        <div class="vp-val fw-semibold"><?= h($client['company_name']) ?></div>
                                    </div>
                                    <div>
                                        <div class="vp-lbl">Entity / Legal Type</div>
                                        <div class="vp-val"><?= h($client['industry_type'] ?: '—') ?></div>
                                    </div>
                                    <div>
                                        <div class="vp-lbl">Commercial Registration No.</div>
                                        <div class="vp-val vp-mono">
                                            <?= !empty($client['registration_no']) ? 'Reg: ' . h($client['registration_no']) : '—' ?>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="vp-lbl">Tax Identification Number (TIN)</div>
                                        <div class="vp-val vp-mono"><?= h($client['tin_no'] ?: '—') ?></div>
                                    </div>
                                    <div>
                                        <div class="vp-lbl">Economic Sector</div>
                                        <div class="vp-val">
                                            <?php if (!empty($client['sector'])): ?>
                                                <span class="vp-badge vp-sector"><?= h($client['sector']) ?></span>
                                            <?php else: ?>
                                                —
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="vp-lbl">Industry</div>
                                        <div class="vp-val"><?= h($client['industry'] ?: '—') ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <div class="vp-card">
                            <div class="vp-head">
                                <span><i class="bi bi-person-lines-fill me-2"></i>Contact &amp; Address</span>
                            </div>
                            <div class="vp-body">
                                <div class="vp-grid" style="grid-template-columns:1fr;">
                                    <div>
                                        <div class="vp-lbl">Representative</div>
                                        <div class="vp-val fw-semibold"><?= h($client['contact_person'] ?: '—') ?></div>
                                    </div>
                                    <div>
                                        <div class="vp-lbl">Phone</div>
                                        <div class="vp-val">
                                            <?php if (!empty($client['phone'])): ?>
                                                <a href="tel:<?= h($client['phone']) ?>"><?= h($client['phone']) ?></a>
                                            <?php else: ?>
                                                —
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="vp-lbl">Email</div>
                                        <div class="vp-val">
                                            <?php if (!empty($client['email'])): ?>
                                                <a href="mailto:<?= h($client['email']) ?>"><?= h($client['email']) ?></a>
                                            <?php else: ?>
                                                —
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="vp-lbl">Business Address</div>
                                        <div class="vp-val"><?= h($client['address'] ?: '—') ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- YEAR FILTER HEADER -->
                <div class="vp-card">
                    <div class="vp-head">
                        <span><i class="bi bi-calendar-range me-2"></i>Annual Documents &amp; Correspondence (<?= h($selectedYear) ?>)</span>
                        <form method="get" action="view_client.php" class="d-flex align-items-center gap-2 m-0 no-print">
                            <input type="hidden" name="id" value="<?= $cid ?>">
                            <label for="vpYear" class="small text-muted mb-0">Filter Year:</label>
                            <select id="vpYear" name="year" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                                <option value="ALL" <?= $selectedYear === 'ALL' ? 'selected' : '' ?>>All Years</option>
                                <?php foreach ($ALLOWED_YEARS as $yr): ?>
                                    <option value="<?= h($yr) ?>" <?= $selectedYear === $yr ? 'selected' : '' ?>><?= h($yr) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>

                    <div class="vp-body">
                        <!-- UPLOAD DOCUMENT FORM -->
                        <?php if ($hasPermission('edit')): ?>
                            <form method="post" action="view_client.php?id=<?= $cid ?>&year=<?= h($defaultFormYear) ?>"
                                  enctype="multipart/form-data" class="row g-2 mb-3 p-3 rounded border bg-light no-print">
                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                <input type="hidden" name="client_id" value="<?= $cid ?>">

                                <div class="col-md-2 col-6">
                                    <label class="vp-lbl">Audit Year</label>
                                    <select name="audit_year" class="form-select form-select-sm">
                                        <?php foreach ($ALLOWED_YEARS as $yr): ?>
                                            <option value="<?= h($yr) ?>" <?= $defaultFormYear === $yr ? 'selected' : '' ?>><?= h($yr) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3 col-6">
                                    <label class="vp-lbl">Document Category</label>
                                    <select name="doc_category" class="form-select form-select-sm">
                                        <?php foreach ($DOC_CATEGORIES as $cat): ?>
                                            <option value="<?= h($cat) ?>"><?= h($cat) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="vp-lbl">Document Title *</label>
                                    <input type="text" name="doc_title" class="form-control form-control-sm" placeholder="e.g. Renewed Trade License" required>
                                </div>
                                <div class="col-md-2 col-6">
                                    <label class="vp-lbl">Reference No.</label>
                                    <input type="text" name="reference_no" class="form-control form-control-sm" placeholder="Optional">
                                </div>
                                <div class="col-md-2 col-6">
                                    <label class="vp-lbl">Expiry Date</label>
                                    <input type="date" name="expiry_date" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-8">
                                    <label class="vp-lbl">File (PDF, PNG, JPG, JPEG, DOCX, XLSX — max 10 MB) *</label>
                                    <input type="file" name="client_file" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-md-4 d-flex align-items-end">
                                    <button type="submit" name="upload_client_doc" class="btn btn-sm btn-brand w-100">
                                        <i class="bi bi-upload me-1"></i>Upload Document
                                    </button>
                                </div>
                            </form>
                        <?php endif; ?>

                        <!-- DOCUMENTS TABLE -->
                        <div class="table-responsive mb-4">
                            <table class="vp-table">
                                <thead>
                                    <tr>
                                        <th>Year</th>
                                        <th>Category</th>
                                        <th>Document Title</th>
                                        <th>Ref. No.</th>
                                        <th>Expiry</th>
                                        <th>Status</th>
                                        <th class="text-end no-print">File Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php if ($documents): ?>
                                    <?php foreach ($documents as $doc):
                                        $did = (int)$doc['doc_id'];
                                        $exp = (string)($doc['expiry_date'] ?? '');
                                        $isExpired = ($exp !== '' && $exp < date('Y-m-d'));
                                        $canInlinePrint = preg_match('/^(application\/pdf|image\/)/', (string)($doc['mime_type'] ?? '')) === 1;
                                    ?>
                                        <tr>
                                            <td class="vp-mono"><?= h($doc['audit_year']) ?></td>
                                            <td><?= h($doc['doc_category']) ?></td>
                                            <td class="fw-semibold" title="<?= h($doc['original_name']) ?>"><?= h($doc['doc_title']) ?></td>
                                            <td class="vp-mono"><?= !empty($doc['reference_no']) ? h($doc['reference_no']) : '—' ?></td>
                                            <td class="vp-mono"><?= $exp !== '' ? h($exp) : '—' ?></td>
                                            <td>
                                                <?php if ($exp === ''): ?>
                                                    <span class="vp-badge vp-nonpie">On File</span>
                                                <?php elseif ($isExpired): ?>
                                                    <span class="vp-badge vp-high">Expired</span>
                                                <?php else: ?>
                                                    <span class="vp-badge vp-active">Valid</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end no-print">
                                                <div class="d-inline-flex gap-1 align-items-center">
                                                    <a href="client_file.php?doc_id=<?= $did ?>&mode=download" class="btn btn-sm btn-outline-secondary py-0 px-2">
                                                        <i class="bi bi-download me-1"></i>Download
                                                    </a>
                                                    <?php if ($canInlinePrint): ?>
                                                        <button type="button" onclick="printClientDoc(<?= $did ?>)" class="btn btn-sm btn-outline-primary py-0 px-2">
                                                            <i class="bi bi-printer me-1"></i>Print
                                                        </button>
                                                    <?php endif; ?>
                                                    <?php if ($hasPermission('edit')): ?>
                                                        <form method="post" class="d-inline js-remove-doc" data-doc-title="<?= h($doc['doc_title']) ?>">
                                                            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                                            <input type="hidden" name="client_id" value="<?= $cid ?>">
                                                            <input type="hidden" name="doc_id" value="<?= $did ?>">
                                                            <input type="hidden" name="current_year" value="<?= h($selectedYear) ?>">
                                                            <button type="submit" name="delete_client_doc" class="btn btn-sm btn-outline-danger py-0 px-2"
                                                                    title="Remove document" aria-label="Remove <?= h($doc['doc_title']) ?>">
                                                                <i class="bi bi-trash me-1"></i>Remove
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-3">No documents filed for <?= h($selectedYear) ?>.</td>
                                    </tr>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- CORRESPONDENCE FORM -->
                        <?php if ($hasPermission('edit')): ?>
                            <form method="post" action="view_client.php?id=<?= $cid ?>&year=<?= h($defaultFormYear) ?>"
                                  class="row g-2 mb-3 p-3 rounded border bg-light no-print">
                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                <input type="hidden" name="client_id" value="<?= $cid ?>">

                                <div class="col-md-2 col-6">
                                    <label class="vp-lbl">Audit Year</label>
                                    <select name="corr_year" class="form-select form-select-sm">
                                        <?php foreach ($ALLOWED_YEARS as $yr): ?>
                                            <option value="<?= h($yr) ?>" <?= $defaultFormYear === $yr ? 'selected' : '' ?>><?= h($yr) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2 col-6">
                                    <label class="vp-lbl">Date</label>
                                    <input type="date" name="corr_date" class="form-select form-control-sm" value="<?= h(date('Y-m-d')) ?>" required>
                                </div>
                                <div class="col-md-2 col-6">
                                    <label class="vp-lbl">Direction</label>
                                    <select name="direction" class="form-select form-select-sm">
                                        <option value="Outgoing">Outgoing</option>
                                        <option value="Incoming">Incoming</option>
                                    </select>
                                </div>
                                <div class="col-md-3 col-6">
                                    <label class="vp-lbl">Counterparty / Contact</label>
                                    <input type="text" name="counterparty" class="form-control form-control-sm" placeholder="e.g. CFO / Tax Authority">
                                </div>
                                <div class="col-md-3">
                                    <label class="vp-lbl">Linked File</label>
                                    <select name="doc_id" class="form-select form-select-sm">
                                        <option value="">None</option>
                                        <?php foreach ($clientDocChoices as $cd): ?>
                                            <option value="<?= (int)$cd['doc_id'] ?>">
                                                [<?= h($cd['audit_year']) ?>] <?= h($cd['doc_title']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-8">
                                    <label class="vp-lbl">Subject / Summary *</label>
                                    <input type="text" name="subject" class="form-control form-control-sm" placeholder="e.g. Engagement letter & PBC list request" required>
                                </div>
                                <div class="col-md-4 d-flex align-items-end">
                                    <button type="submit" name="add_correspondence" class="btn btn-sm btn-brand w-100">
                                        <i class="bi bi-plus-circle me-1"></i>Log Correspondence
                                    </button>
                                </div>
                            </form>
                        <?php endif; ?>

                        <div class="vp-lbl mb-2">Correspondence Log (<?= h($selectedYear) ?>)</div>
                        <?php if ($hasPermission('edit')): ?>
                            <div class="vp-warn-note no-print">
                                <i class="bi bi-exclamation-triangle-fill"></i>
                                <span><strong>Warning:</strong> Removing a correspondence entry permanently deletes that communication log record.</span>
                            </div>
                        <?php endif; ?>

                        <!-- CORRESPONDENCE TABLE -->
                        <div class="table-responsive">
                            <table class="vp-table">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Year</th>
                                        <th>Direction</th>
                                        <th>Counterparty</th>
                                        <th>Subject</th>
                                        <th>Attachment</th>
                                        <th class="text-end no-print">Remove</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php if ($correspondence): ?>
                                    <?php foreach ($correspondence as $corr):
                                        $corrId = (int)$corr['corr_id'];
                                    ?>
                                        <tr>
                                            <td class="vp-mono"><?= h($corr['corr_date']) ?></td>
                                            <td class="vp-mono"><?= h($corr['audit_year']) ?></td>
                                            <td><?= h($corr['direction']) ?></td>
                                            <td><?= !empty($corr['counterparty']) ? h($corr['counterparty']) : '—' ?></td>
                                            <td class="fw-semibold"><?= h($corr['subject']) ?></td>
                                            <td>
                                                <?php if (!empty($corr['doc_id'])): ?>
                                                    <a href="client_file.php?doc_id=<?= (int)$corr['doc_id'] ?>&mode=download" class="btn btn-sm btn-outline-secondary py-0 px-2">
                                                        <i class="bi bi-paperclip me-1"></i><?= h($corr['doc_title'] ?: ('File #' . (int)$corr['doc_id'])) ?>
                                                    </a>
                                                <?php else: ?>
                                                    —
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end no-print">
                                                <?php if ($hasPermission('edit')): ?>
                                                    <form method="post" class="d-inline js-remove-corr" data-corr-subject="<?= h($corr['subject']) ?>">
                                                        <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                                        <input type="hidden" name="client_id" value="<?= $cid ?>">
                                                        <input type="hidden" name="corr_id" value="<?= $corrId ?>">
                                                        <input type="hidden" name="current_year" value="<?= h($selectedYear) ?>">
                                                        <button type="submit" name="delete_correspondence" class="btn btn-sm btn-outline-danger py-0 px-2"
                                                                title="Remove correspondence" aria-label="Remove <?= h($corr['subject']) ?>">
                                                            <i class="bi bi-trash me-1"></i>Remove
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    —
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-3">No correspondence logged for <?= h($selectedYear) ?>.</td>
                                    </tr>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- ENGAGEMENTS TABLE -->
                <div class="vp-card">
                    <div class="vp-head">
                        <span><i class="bi bi-briefcase me-2"></i>Audit Engagements</span>
                        <a href="../engagements/engagements.php?client_id=<?= $cid ?>" class="text-decoration-none small fw-semibold no-print" style="color:var(--brand-dark)">
                            View All <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>
                    <div class="table-responsive">
                        <table class="vp-table">
                            <thead>
                                <tr>
                                    <th>Engagement ID</th>
                                    <th>Title / Type</th>
                                    <th>Financial Year</th>
                                    <th>Status</th>
                                    <th class="text-end no-print">Open</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if ($engagements): ?>
                                <?php foreach ($engagements as $eng):
                                    $eid = (int)($eng['engagement_id'] ?? 0);
                                    $eTitle = $eng['engagement_title'] ?? $eng['title'] ?? $eng['engagement_type'] ?? ('Engagement #' . $eid);
                                    $eYear  = $eng['financial_year'] ?? $eng['audit_year'] ?? $eng['period_end'] ?? '—';
                                    $eStat  = $eng['status'] ?? 'Active';
                                ?>
                                    <tr>
                                        <td class="vp-mono">#<?= $eid ?></td>
                                        <td class="fw-semibold"><?= h($eTitle) ?></td>
                                        <td class="vp-mono"><?= h($eYear) ?></td>
                                        <td><span class="vp-badge vp-sector"><?= h($eStat) ?></span></td>
                                        <td class="text-end no-print">
                                            <a href="../engagements/engagements.php?client_id=<?= $cid ?>&engagement_id=<?= $eid ?>" class="btn btn-sm btn-outline-secondary py-0 px-2">
                                                Open
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">No audit engagements recorded for this client yet.</td>
                                </tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            <?php endif; ?>

        </div>
    </main>
</div>

<script>
function printClientDoc(docId) {
    var win = window.open('client_file.php?doc_id=' + encodeURIComponent(docId) + '&mode=print', '_blank', 'noopener,width=900,height=700');
    if (win) {
        win.addEventListener('load', function () {
            try { win.focus(); win.print(); } catch (e) {}
        });
    }
}

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('form.js-remove-doc').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            var title = form.dataset.docTitle || 'this document';
            if (!confirm('WARNING: Removing "' + title + '" will permanently delete the file from storage. Continue?')) {
                e.preventDefault();
            }
        });
    });

    document.querySelectorAll('form.js-remove-corr').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            var subj = form.dataset.corrSubject || 'this correspondence entry';
            if (!confirm('WARNING: Removing correspondence "' + subj + '" will permanently delete this log record. Continue?')) {
                e.preventDefault();
            }
        });
    });
});
</script>

<?php
require_once __DIR__ . '/../../includes/footer-1.php';