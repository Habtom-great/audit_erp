<?php
declare(strict_types=1);

/**
- ============================================================
- HAB IT Solutions
- File: modules/engagements/engagement_documents.php
- Purpose: Track, edit, verify, and print/download engagement
-          records and working paper documents (ISQM 1 / ISA 220).
- ============================================================
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_login();

if (!isset($conn) && isset($pdo)) {
    $conn = $pdo;
}
if (!($conn instanceof PDO)) {
    http_response_code(500);
    exit('Database connection not initialized.');
}
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function hab_doc_e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function hab_doc_csrf(): string
{
    if (empty($_SESSION['hab_csrf_token']) || !is_string($_SESSION['hab_csrf_token'])) {
        $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['hab_csrf_token'];
}

function hab_doc_has_table(PDO $db, string $tableName): bool
{
    try {
        $stmt = $db->prepare('SHOW TABLES LIKE ?');
        $stmt->execute([$tableName]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('HAB IT Solutions table check error (' . $tableName . '): ' . $e->getMessage());
        return false;
    }
}

/**
 * @return array<string, string> lowercase_col => actual_col_name
 */
function hab_doc_get_columns(PDO $db, string $tableName): array
{
    $cols = [];
    try {
        $stmt = $db->query("SHOW COLUMNS FROM `{$tableName}`");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!empty($row['Field'])) {
                $actual = (string)$row['Field'];
                $cols[strtolower($actual)] = $actual;
            }
        }
    } catch (Throwable $e) {
        error_log('HAB IT Solutions column check error (' . $tableName . '): ' . $e->getMessage());
    }
    return $cols;
}

function hab_doc_pick_col(array $cols, array $candidates): ?string
{
    foreach ($candidates as $cand) {
        $key = strtolower($cand);
        if (isset($cols[$key])) {
            return $cols[$key];
        }
    }
    return null;
}

$engagementId = (int)(filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_GET, 'engagement_id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_POST, 'engagement_id', FILTER_VALIDATE_INT)
    ?: 0);

if ($engagementId < 1) {
    header('Location: engagements.php', true, 302);
    exit;
}

$docTypes = [
    'Engagement Letter',
    'Independence Declaration',
    'Audit Planning Memo',
    'Trial Balance & Financial Statements',
    'Risk & Materiality Schedule',
    'Management Representation Letter',
    'Audit Report / Deliverables',
    'Tax / Statutory / Grant Schedule',
];

$docStatuses = [
    'Draft',
    'Pending Signature',
    'Signed',
    'Verified',
];

$errors = [];
$flash = null;
$engagement = null;
$docRows = [];

$hasDocsTable = hab_doc_has_table($conn, 'engagement_documents');
$docCols = $hasDocsTable ? hab_doc_get_columns($conn, 'engagement_documents') : [];

$colDocId     = hab_doc_pick_col($docCols, ['doc_id', 'document_id', 'id']);
$colEngId     = hab_doc_pick_col($docCols, ['engagement_id']);
$colDocType   = hab_doc_pick_col($docCols, ['doc_type', 'document_type', 'record_type', 'type']);
$colDocTitle  = hab_doc_pick_col($docCols, ['doc_title', 'document_title', 'title', 'name']);
$colDocStatus = hab_doc_pick_col($docCols, ['doc_status', 'document_status', 'status']);
$colDocDate   = hab_doc_pick_col($docCols, ['doc_date', 'document_date', 'record_date', 'date']);
$colDocRef    = hab_doc_pick_col($docCols, ['doc_reference', 'document_reference', 'reference', 'file_path', 'ref_no']);
$colNotes     = hab_doc_pick_col($docCols, ['notes', 'remarks', 'description', 'comment']);

$form = [
    'doc_type'      => 'Engagement Letter',
    'doc_title'     => '',
    'doc_status'    => 'Pending Signature',
    'doc_date'      => date('Y-m-d'),
    'doc_reference' => '',
    'notes'         => '',
];

$csrfToken = hab_doc_csrf();

try {
    $stmt = $conn->prepare('SELECT * FROM audit_engagements WHERE engagement_id = ? LIMIT 1');
    $stmt->execute([$engagementId]);
    $engagement = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$engagement || (!empty($engagement['is_deleted']) && (int)$engagement['is_deleted'] === 1)) {
        http_response_code(404);
        exit('Engagement not found.');
    }

    if (!empty($engagement['client_id']) && hab_doc_has_table($conn, 'clients')) {
        try {
            $cStmt = $conn->prepare('SELECT company_name FROM clients WHERE client_id = ? LIMIT 1');
            $cStmt->execute([(int)$engagement['client_id']]);
            $engagement['company_name'] = (string)($cStmt->fetchColumn() ?: '');
        } catch (Throwable $e) {
            $engagement['company_name'] = '';
        }
    }
} catch (Throwable $e) {
    error_log('HAB IT Solutions engagement_documents load error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load engagement records workspace.');
}

$refDisplay = !empty($engagement['engagement_ref'])
    ? (string)$engagement['engagement_ref']
    : ('ENG-' . (int)($engagement['audit_year'] ?: date('Y')) . '-' . str_pad((string)$engagementId, 6, '0', STR_PAD_LEFT));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $hasDocsTable && $colDocId && $colEngId && $colDocTitle) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if ($postedToken === '' || !hash_equals($csrfToken, $postedToken)) {
        $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
        $csrfToken = $_SESSION['hab_csrf_token'];
        $errors[] = 'Session form token refreshed. Please submit your action again.';
    } elseif (isset($_POST['add_doc'])) {
        $form['doc_type']      = trim((string)($_POST['doc_type'] ?? 'Engagement Letter'));
        $form['doc_title']     = trim((string)($_POST['doc_title'] ?? ''));
        $form['doc_status']    = trim((string)($_POST['doc_status'] ?? 'Pending Signature'));
        $form['doc_date']      = trim((string)($_POST['doc_date'] ?? date('Y-m-d')));
        $form['doc_reference'] = trim((string)($_POST['doc_reference'] ?? ''));
        $form['notes']         = trim((string)($_POST['notes'] ?? ''));

        if ($form['doc_title'] === '') {
            $errors[] = 'Enter a document or record title.';
        } elseif (mb_strlen($form['doc_title']) > 180) {
            $errors[] = 'Document title must be 180 characters or fewer.';
        }
        if ($form['doc_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['doc_date'])) {
            $errors[] = 'Enter a valid document date.';
        }
        if (mb_strlen($form['doc_reference']) > 255) {
            $errors[] = 'Reference or file path must be 255 characters or fewer.';
        }
        if (mb_strlen($form['notes']) > 250) {
            $errors[] = 'Notes must be 250 characters or fewer.';
        }

        if (!$errors) {
            try {
                $insCols = ["`{$colEngId}`", "`{$colDocTitle}`"];
                $insVals = [$engagementId, $form['doc_title']];

                if ($colDocType) {
                    $insCols[] = "`{$colDocType}`";
                    $insVals[] = $form['doc_type'] !== '' ? $form['doc_type'] : 'General Record';
                }
                if ($colDocStatus) {
                    $insCols[] = "`{$colDocStatus}`";
                    $insVals[] = in_array($form['doc_status'], $docStatuses, true) ? $form['doc_status'] : 'Pending Signature';
                }
                if ($colDocDate) {
                    $insCols[] = "`{$colDocDate}`";
                    $insVals[] = $form['doc_date'] !== '' ? $form['doc_date'] : null;
                }
                if ($colDocRef) {
                    $insCols[] = "`{$colDocRef}`";
                    $insVals[] = $form['doc_reference'] !== '' ? $form['doc_reference'] : null;
                }
                if ($colNotes) {
                    $insCols[] = "`{$colNotes}`";
                    $insVals[] = $form['notes'] !== '' ? $form['notes'] : null;
                }

                $placeholders = implode(', ', array_fill(0, count($insCols), '?'));
                $conn->prepare('INSERT INTO `engagement_documents` (' . implode(', ', $insCols) . ") VALUES ({$placeholders})")->execute($insVals);

                $flash = ['type' => 'success', 'message' => 'Engagement record logged.'];
                $form['doc_title'] = '';
                $form['doc_reference'] = '';
                $form['notes'] = '';
            } catch (Throwable $e) {
                error_log('HAB IT Solutions doc insert error: ' . $e->getMessage());
                $errors[] = 'Unable to save engagement record.';
            }
        }
    } elseif (isset($_POST['verify_doc']) && $colDocStatus) {
        $docId = (int)($_POST['doc_id'] ?? 0);
        if ($docId > 0) {
            try {
                $conn->prepare("UPDATE `engagement_documents` SET `{$colDocStatus}` = 'Verified' WHERE `{$colDocId}` = ? AND `{$colEngId}` = ?")
                    ->execute([$docId, $engagementId]);
                $flash = ['type' => 'success', 'message' => 'Record marked as Verified.'];
            } catch (Throwable $e) {
                error_log('HAB IT Solutions doc verify error: ' . $e->getMessage());
                $errors[] = 'Unable to verify record.';
            }
        }
    } elseif (isset($_POST['update_doc'])) {
        $docId = (int)($_POST['doc_id'] ?? 0);
        $editType = trim((string)($_POST['edit_doc_type'] ?? ''));
        $editTitle = trim((string)($_POST['edit_doc_title'] ?? ''));
        $editStatus = trim((string)($_POST['edit_doc_status'] ?? ''));
        $editDate = trim((string)($_POST['edit_doc_date'] ?? ''));
        $editRef = trim((string)($_POST['edit_doc_reference'] ?? ''));
        $editNotes = trim((string)($_POST['edit_notes'] ?? ''));

        if ($docId < 1) {
            $errors[] = 'Invalid record selected.';
        }
        if ($editTitle === '') {
            $errors[] = 'Document title cannot be empty.';
        } elseif (mb_strlen($editTitle) > 180) {
            $errors[] = 'Document title must be 180 characters or fewer.';
        }
        if ($editDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $editDate)) {
            $errors[] = 'Enter a valid document date.';
        }
        if (mb_strlen($editRef) > 255) {
            $errors[] = 'Reference must be 255 characters or fewer.';
        }
        if (mb_strlen($editNotes) > 250) {
            $errors[] = 'Notes must be 250 characters or fewer.';
        }

        if (!$errors) {
            try {
                $sets = ["`{$colDocTitle}` = ?"];
                $params = [$editTitle];

                if ($colDocType) {
                    $sets[] = "`{$colDocType}` = ?";
                    $params[] = $editType !== '' ? $editType : 'General Record';
                }
                if ($colDocStatus) {
                    $sets[] = "`{$colDocStatus}` = ?";
                    $params[] = in_array($editStatus, $docStatuses, true) ? $editStatus : 'Pending Signature';
                }
                if ($colDocDate) {
                    $sets[] = "`{$colDocDate}` = ?";
                    $params[] = $editDate !== '' ? $editDate : null;
                }
                if ($colDocRef) {
                    $sets[] = "`{$colDocRef}` = ?";
                    $params[] = $editRef !== '' ? $editRef : null;
                }
                if ($colNotes) {
                    $sets[] = "`{$colNotes}` = ?";
                    $params[] = $editNotes !== '' ? $editNotes : null;
                }

                $params[] = $docId;
                $params[] = $engagementId;
                $conn->prepare("UPDATE `engagement_documents` SET " . implode(', ', $sets) . " WHERE `{$colDocId}` = ? AND `{$colEngId}` = ?")
                    ->execute($params);
                $flash = ['type' => 'success', 'message' => 'Engagement record updated.'];
            } catch (Throwable $e) {
                error_log('HAB IT Solutions doc update error: ' . $e->getMessage());
                $errors[] = 'Unable to update engagement record.';
            }
        }
    } elseif (isset($_POST['delete_doc'])) {
        $docId = (int)($_POST['doc_id'] ?? 0);
        if ($docId > 0) {
            try {
                $conn->prepare("DELETE FROM `engagement_documents` WHERE `{$colDocId}` = ? AND `{$colEngId}` = ?")
                    ->execute([$docId, $engagementId]);
                $flash = ['type' => 'success', 'message' => 'Engagement record deleted.'];
            } catch (Throwable $e) {
                error_log('HAB IT Solutions doc delete error: ' . $e->getMessage());
                $errors[] = 'Unable to delete engagement record.';
            }
        }
    }
}

if ($hasDocsTable && $colDocId && $colEngId) {
    try {
        $dStmt = $conn->prepare("SELECT * FROM `engagement_documents` WHERE `{$colEngId}` = ? ORDER BY `{$colDocId}` DESC");
        $dStmt->execute([$engagementId]);
        foreach ($dStmt->fetchAll(PDO::FETCH_ASSOC) as $rd) {
            $docRows[] = [
                'doc_id'        => (int)($rd[$colDocId] ?? 0),
                'doc_type'      => $colDocType ? (string)($rd[$colDocType] ?? 'Record') : 'Record',
                'doc_title'     => $colDocTitle ? (string)($rd[$colDocTitle] ?? '') : '',
                'doc_status'    => $colDocStatus ? (string)($rd[$colDocStatus] ?? 'Pending Signature') : 'Pending Signature',
                'doc_date'      => $colDocDate ? (string)($rd[$colDocDate] ?? '') : '',
                'doc_reference' => $colDocRef ? (string)($rd[$colDocRef] ?? '') : '',
                'notes'         => $colNotes ? (string)($rd[$colNotes] ?? '') : '',
            ];
        }
    } catch (Throwable $e) {
        error_log('HAB IT Solutions doc list error: ' . $e->getMessage());
        $errors[] = 'Unable to load engagement records.';
    }
}

$verifiedCount = 0;
foreach ($docRows as $dr) {
    $st = strtolower(trim($dr['doc_status']));
    if (in_array($st, ['verified', 'signed', 'approved', 'completed'], true)) {
        $verifiedCount++;
    }
}

// Downloadable HTML or CSV register
if (isset($_GET['download']) && in_array($_GET['download'], ['register', 'csv'], true) && $hasDocsTable) {
    $safeSlug = preg_replace('/[^A-Za-z0-9_-]+/', '_', $refDisplay);
    if ($_GET['download'] === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="Engagement_Records_' . $safeSlug . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Engagement Ref', 'Client', 'Engagement Title', 'Type', 'Title', 'Status', 'Date', 'Reference', 'Notes']);
        foreach ($docRows as $dr) {
            fputcsv($out, [
                $refDisplay,
                (string)($engagement['company_name'] ?? ''),
                (string)($engagement['engagement_title'] ?? ''),
                $dr['doc_type'],
                $dr['doc_title'],
                $dr['doc_status'],
                $dr['doc_date'],
                $dr['doc_reference'],
                $dr['notes'],
            ]);
        }
        fclose($out);
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="Engagement_Records_' . $safeSlug . '.html"');
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Records Register - ' . hab_doc_e($refDisplay) . '</title>';
    echo '<style>@page{size:A4 portrait;margin:10mm;}body{font-family:Arial,sans-serif;font-size:10px;line-height:1.35;color:#111;margin:0;}';
    echo 'h1{font-size:13px;margin:0 0 4px;color:#0f1f38;}.meta{border:1px solid #cbd5e1;padding:6px 8px;margin-bottom:8px;background:#f8fafc;}';
    echo 'table{width:100%;border-collapse:collapse;}th,td{border:1px solid #cbd5e1;padding:4px 6px;text-align:left;}th{background:#f1f5f9;font-size:9.5px;}</style></head><body>';
    echo '<h1>Engagement Records &amp; Documents Register</h1>';
    echo '<div class="meta"><strong>Ref:</strong> ' . hab_doc_e($refDisplay) . ' &nbsp;|&nbsp; <strong>Client:</strong> ' . hab_doc_e((string)($engagement['company_name'] ?? '')) . ' &nbsp;|&nbsp; <strong>Engagement:</strong> ' . hab_doc_e((string)($engagement['engagement_title'] ?? '')) . '<br>';
    echo '<strong>Total Records:</strong> ' . count($docRows) . ' &nbsp;|&nbsp; <strong>Signed / Verified:</strong> ' . $verifiedCount . ' / ' . count($docRows) . '</div>';
    echo '<table><thead><tr><th style="width:24px;">#</th><th>Type</th><th>Title</th><th style="width:75px;">Status</th><th style="width:68px;">Date</th><th>Reference / Notes</th></tr></thead><tbody>';
    $idx = 1;
    foreach ($docRows as $dr) {
        $detail = trim($dr['doc_reference'] . ($dr['notes'] !== '' ? (' — ' . $dr['notes']) : ''));
        echo '<tr><td>' . ($idx++) . '</td><td>' . hab_doc_e($dr['doc_type']) . '</td><td><strong>' . hab_doc_e($dr['doc_title']) . '</strong></td>';
        echo '<td>' . hab_doc_e($dr['doc_status']) . '</td><td>' . hab_doc_e($dr['doc_date'] !== '' ? $dr['doc_date'] : '—') . '</td><td>' . hab_doc_e($detail !== '' ? $detail : '—') . '</td></tr>';
    }
    echo '</tbody></table></body></html>';
    exit;
}

$pageTitle = 'Engagement Records & Documents';
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.eng-docs { width: 100%; max-width: 980px; margin: 0 auto; font-size: 12.5px; color: #1e293b; }
.eng-docs .eng-title { font-size: 16px; font-weight: 700; color: #0f1f38; margin: 0; }
.eng-docs .card { border: 1px solid #dfe5ee; border-radius: 6px; background: #fff; margin-bottom: 10px; }
.eng-docs .card-header { font-size: 11.5px; font-weight: 700; color: #0f1f38; background: #fafbfd; border-bottom: 1px solid #e6ebf2; padding: 7px 12px; }
.eng-docs .card-body { padding: 10px 12px; }
.eng-docs .field-label { display: block; color: #475569; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; margin-bottom: 3px; }
.eng-docs .required-mark { color: #b42318; }
.eng-docs input[type="date"].eng-date { width: 148px; max-width: 100%; padding-left: 7px; padding-right: 7px; font-variant-numeric: tabular-nums; }
.eng-docs .kpi-strip { display: flex; flex-wrap: wrap; gap: 16px; font-size: 12px; }
.eng-docs .kpi-item strong { color: #0f1f38; }
.eng-docs .table th { font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: #475569; background: #fafbfd; }
.eng-docs .table td { vertical-align: middle; }
.eng-docs .btn-sm { font-size: 11.5px; padding: 4px 8px; border-radius: 5px; }
.eng-docs .btn-save { background: #0f1f38; border-color: #0f1f38; color: #fff; }
.eng-docs .btn-save:hover { background: #1b2f4f; border-color: #1b2f4f; color: #fff; }

@page { size: A4 portrait; margin: 10mm; }
@media print {
    .no-print, .sidebar, .kg1-sidebar, nav, header, footer, .btn { display: none !important; }
    body, .kg1-content, .eng-docs {
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
        font-size: 10px !important;
        line-height: 1.3 !important;
        background: #fff !important;
    }
    .eng-docs .eng-title { font-size: 13px !important; }
    .eng-docs .card { border: 1px solid #94a3b8 !important; border-radius: 3px !important; margin-bottom: 6px !important; box-shadow: none !important; }
    .eng-docs .card-header { padding: 4px 8px !important; font-size: 10px !important; background: #f1f5f9 !important; }
    .eng-docs .card-body { padding: 6px 8px !important; }
    .eng-docs .table th, .eng-docs .table td { padding: 3px 5px !important; font-size: 9.5px !important; }
}
</style>

<div class="eng-docs">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div>
            <h2 class="eng-title"><i class="bi bi-folder2-open text-primary me-1"></i>Engagement Records &amp; Documents</h2>
            <div class="text-muted small">
                <code><?= hab_doc_e($refDisplay) ?></code> —
                <?= hab_doc_e(($engagement['company_name'] ?? '') !== '' ? $engagement['company_name'] : 'Client') ?> (<?= hab_doc_e($engagement['audit_year'] ?? '') ?>)
            </div>
        </div>
        <div class="d-flex gap-1.5 flex-wrap no-print">
            <button type="button" onclick="window.print();" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-printer"></i> Print Register
            </button>
            <a href="engagement_documents.php?id=<?= (int)$engagementId ?>&download=register" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-download"></i> Download
            </a>
            <a href="engagement_documents.php?id=<?= (int)$engagementId ?>&download=csv" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-filetype-csv"></i> CSV
            </a>
            <a href="assign_team.php?id=<?= (int)$engagementId ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-people"></i> Team
            </a>
            <a href="view_engagement.php?id=<?= (int)$engagementId ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-eye"></i> View
            </a>
            <a href="engagements.php" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left"></i> List
            </a>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= hab_doc_e($flash['type']) ?> py-1.5 mb-2 no-print"><?= hab_doc_e($flash['message']) ?></div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger py-1.5 mb-2 no-print">
            <strong>Please resolve the following:</strong>
            <ul class="mb-0 mt-1 ps-3">
                <?php foreach ($errors as $error): ?><li><?= hab_doc_e($error) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body py-2">
            <div class="kpi-strip">
                <div class="kpi-item">Engagement: <strong><?= hab_doc_e($engagement['engagement_title'] ?? '') ?></strong></div>
                <div class="kpi-item">Total Records: <strong><?= count($docRows) ?></strong></div>
                <div class="kpi-item">Signed / Verified: <strong><?= $verifiedCount ?> / <?= count($docRows) ?></strong></div>
            </div>
        </div>
    </div>

    <?php if (!$hasDocsTable): ?>
        <div class="alert alert-warning py-2 mb-2">
            The <code>engagement_documents</code> table is not created yet. Run this SQL in MySQL to enable document tracking:
            <pre class="mb-0 mt-1 small">CREATE TABLE engagement_documents (
  doc_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  engagement_id INT UNSIGNED NOT NULL,
  doc_type VARCHAR(80) NOT NULL,
  doc_title VARCHAR(180) NOT NULL,
  doc_status VARCHAR(40) NOT NULL DEFAULT 'Pending Signature',
  doc_date DATE NULL,
  doc_reference VARCHAR(255) NULL,
  notes VARCHAR(250) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_eng_docs (engagement_id)
);</pre>
        </div>
    <?php else: ?>
        <div class="card no-print">
            <div class="card-header">1. Log Engagement Record / Document (ISQM 1 / ISA 220)</div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= hab_doc_e($csrfToken) ?>">
                    <input type="hidden" name="engagement_id" value="<?= (int)$engagementId ?>">

                    <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
                        <div style="width: 210px;">
                            <label class="field-label">Record Type <span class="required-mark">*</span></label>
                            <select name="doc_type" class="form-select form-select-sm" required>
                                <?php foreach ($docTypes as $dt): ?>
                                    <option value="<?= hab_doc_e($dt) ?>" <?= $form['doc_type'] === $dt ? 'selected' : '' ?>><?= hab_doc_e($dt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div style="flex: 1 1 220px; max-width: 310px;">
                            <label class="field-label">Title / Description <span class="required-mark">*</span></label>
                            <input type="text" name="doc_title" maxlength="180" class="form-control form-control-sm"
                                   value="<?= hab_doc_e($form['doc_title']) ?>" placeholder="e.g. Signed Engagement Letter 2026" required>
                        </div>

                        <div style="width: 165px;">
                            <label class="field-label">Status</label>
                            <select name="doc_status" class="form-select form-select-sm">
                                <?php foreach ($docStatuses as $stOpt): ?>
                                    <option value="<?= hab_doc_e($stOpt) ?>" <?= $form['doc_status'] === $stOpt ? 'selected' : '' ?>><?= hab_doc_e($stOpt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="field-label">Date</label>
                            <input type="date" name="doc_date" class="form-control form-control-sm eng-date"
                                   value="<?= hab_doc_e($form['doc_date']) ?>">
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2">
                        <div class="d-flex flex-wrap align-items-end gap-2" style="flex: 1 1 420px;">
                            <div style="flex: 1 1 180px;">
                                <label class="field-label">Reference / File Link</label>
                                <input type="text" name="doc_reference" maxlength="255" class="form-control form-control-sm"
                                       value="<?= hab_doc_e($form['doc_reference']) ?>" placeholder="Ref # or cloud/local path">
                            </div>
                            <div style="flex: 1 1 200px;">
                                <label class="field-label">Notes</label>
                                <input type="text" name="notes" maxlength="250" class="form-control form-control-sm"
                                       value="<?= hab_doc_e($form['notes']) ?>" placeholder="Optional review/sign-off note">
                            </div>
                        </div>

                        <button type="submit" name="add_doc" value="1" class="btn btn-save btn-sm fw-semibold">
                            <i class="bi bi-plus-circle"></i> Save Record
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">2. Engagement Records &amp; Working Paper Register</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Type</th>
                                <th>Title &amp; Reference</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th>Notes</th>
                                <th class="no-print text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$docRows): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-3">No engagement records logged yet.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($docRows as $dr): ?>
                                    <?php
                                    $stLower = strtolower(trim($dr['doc_status']));
                                    $isVerified = in_array($stLower, ['verified', 'signed', 'approved', 'completed'], true);
                                    ?>
                                    <tr>
                                        <td><?= hab_doc_e($dr['doc_type']) ?></td>
                                        <td>
                                            <div class="fw-semibold"><?= hab_doc_e($dr['doc_title']) ?></div>
                                            <?php if ($dr['doc_reference'] !== ''): ?>
                                                <div class="text-muted small"><code><?= hab_doc_e($dr['doc_reference']) ?></code></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge <?= $isVerified ? 'bg-success' : 'bg-secondary' ?>">
                                                <?= hab_doc_e($dr['doc_status']) ?>
                                            </span>
                                        </td>
                                        <td><?= hab_doc_e($dr['doc_date'] !== '' ? $dr['doc_date'] : '—') ?></td>
                                        <td class="text-muted"><?= hab_doc_e($dr['notes'] !== '' ? $dr['notes'] : '—') ?></td>
                                        <td class="no-print text-end text-nowrap">
                                            <?php if ($colDocStatus && !$isVerified): ?>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= hab_doc_e($csrfToken) ?>">
                                                    <input type="hidden" name="engagement_id" value="<?= (int)$engagementId ?>">
                                                    <input type="hidden" name="doc_id" value="<?= (int)$dr['doc_id'] ?>">
                                                    <button type="submit" name="verify_doc" value="1" class="btn btn-outline-success btn-sm">
                                                        Verify
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <button type="button" class="btn btn-outline-secondary btn-sm"
                                                    data-bs-toggle="collapse" data-bs-target="#editDoc<?= (int)$dr['doc_id'] ?>">
                                                Edit
                                            </button>

                                            <form method="POST" class="d-inline" onsubmit="return confirm('Delete this engagement record?');">
                                                <input type="hidden" name="csrf_token" value="<?= hab_doc_e($csrfToken) ?>">
                                                <input type="hidden" name="engagement_id" value="<?= (int)$engagementId ?>">
                                                <input type="hidden" name="doc_id" value="<?= (int)$dr['doc_id'] ?>">
                                                <button type="submit" name="delete_doc" value="1" class="btn btn-outline-danger btn-sm">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <tr class="collapse no-print" id="editDoc<?= (int)$dr['doc_id'] ?>">
                                        <td colspan="6" class="bg-light">
                                            <form method="POST" class="py-1">
                                                <input type="hidden" name="csrf_token" value="<?= hab_doc_e($csrfToken) ?>">
                                                <input type="hidden" name="engagement_id" value="<?= (int)$engagementId ?>">
                                                <input type="hidden" name="doc_id" value="<?= (int)$dr['doc_id'] ?>">

                                                <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
                                                    <div style="width: 190px;">
                                                        <label class="field-label">Type</label>
                                                        <select name="edit_doc_type" class="form-select form-select-sm">
                                                            <?php foreach ($docTypes as $dtOpt): ?>
                                                                <option value="<?= hab_doc_e($dtOpt) ?>" <?= $dr['doc_type'] === $dtOpt ? 'selected' : '' ?>>
                                                                    <?= hab_doc_e($dtOpt) ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>

                                                    <div style="flex: 1 1 200px;">
                                                        <label class="field-label">Title</label>
                                                        <input type="text" name="edit_doc_title" maxlength="180" class="form-control form-control-sm"
                                                               value="<?= hab_doc_e($dr['doc_title']) ?>" required>
                                                    </div>

                                                    <div style="width: 155px;">
                                                        <label class="field-label">Status</label>
                                                        <select name="edit_doc_status" class="form-select form-select-sm">
                                                            <?php foreach ($docStatuses as $stSel): ?>
                                                                <option value="<?= hab_doc_e($stSel) ?>" <?= $dr['doc_status'] === $stSel ? 'selected' : '' ?>>
                                                                    <?= hab_doc_e($stSel) ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>

                                                    <div>
                                                        <label class="field-label">Date</label>
                                                        <input type="date" name="edit_doc_date" class="form-control form-control-sm eng-date"
                                                               value="<?= hab_doc_e($dr['doc_date']) ?>">
                                                    </div>
                                                </div>

                                                <div class="d-flex flex-wrap align-items-end justify-content-between gap-2">
                                                    <div class="d-flex flex-wrap align-items-end gap-2" style="flex: 1 1 380px;">
                                                        <div style="flex: 1 1 170px;">
                                                            <label class="field-label">Reference</label>
                                                            <input type="text" name="edit_doc_reference" maxlength="255" class="form-control form-control-sm"
                                                                   value="<?= hab_doc_e($dr['doc_reference']) ?>">
                                                        </div>
                                                        <div style="flex: 1 1 190px;">
                                                            <label class="field-label">Notes</label>
                                                            <input type="text" name="edit_notes" maxlength="250" class="form-control form-control-sm"
                                                                   value="<?= hab_doc_e($dr['notes']) ?>">
                                                        </div>
                                                    </div>
                                                    <button type="submit" name="update_doc" value="1" class="btn btn-save btn-sm">
                                                        Save Record Changes
                                                    </button>
                                                </div>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>