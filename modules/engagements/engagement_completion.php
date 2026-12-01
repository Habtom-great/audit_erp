<?php
declare(strict_types=1);

/**
- ============================================================
- HAB IT Solutions
- File: modules/engagements/engagement_completion.php
- Purpose: Engagement completion checklist, ISQM 1 / ISA 220
-          quality & review sign-offs, file assembly/retention
-          dates, status update, and printable sign-off sheet.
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

function hab_cmp_e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function hab_cmp_csrf(): string
{
    if (empty($_SESSION['hab_csrf_token']) || !is_string($_SESSION['hab_csrf_token'])) {
        $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['hab_csrf_token'];
}

function hab_cmp_has_table(PDO $db, string $tableName): bool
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
function hab_cmp_get_columns(PDO $db, string $tableName): array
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

function hab_cmp_pick_col(array $cols, array $candidates): ?string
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

$statuses = ['Planned', 'Ongoing', 'Completed', 'Cancelled'];

$completionGates = [
    'independence_confirmed'         => 'Independence & Ethics Confirmed (ISQM 1)',
    'engagement_letter_signed'       => 'Engagement Letter Signed / Agreed (ISA 210)',
    'planning_completed'             => 'Audit Planning & Risk Assessment Completed (ISA 300 / 315)',
    'representation_letter_received' => 'Written Representations Received (ISA 580)',
    'eqr_completed'                  => 'Engagement Quality Review (EQR) Completed (ISQM 2)',
];

$errors = [];
$flash = null;
$engagement = null;

$engCols = hab_cmp_has_table($conn, 'audit_engagements') ? hab_cmp_get_columns($conn, 'audit_engagements') : [];

$colStatus       = hab_cmp_pick_col($engCols, ['status', 'engagement_status']);
$colReportDate   = hab_cmp_pick_col($engCols, ['report_issue_date', 'report_date', 'completion_date']);
$colAssemblyDate = hab_cmp_pick_col($engCols, ['file_assembly_date', 'archive_date']);
$colRetention    = hab_cmp_pick_col($engCols, ['retention_until', 'retention_date']);
$colCompNotes    = hab_cmp_pick_col($engCols, ['completion_notes', 'closing_notes', 'review_notes', 'notes']);

$gateCols = [];
foreach (array_keys($completionGates) as $gKey) {
    $found = hab_cmp_pick_col($engCols, [$gKey]);
    if ($found) {
        $gateCols[$gKey] = $found;
    }
}

$csrfToken = hab_cmp_csrf();

try {
    $stmt = $conn->prepare('SELECT * FROM audit_engagements WHERE engagement_id = ? LIMIT 1');
    $stmt->execute([$engagementId]);
    $engagement = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$engagement || (!empty($engagement['is_deleted']) && (int)$engagement['is_deleted'] === 1)) {
        http_response_code(404);
        exit('Engagement not found.');
    }

    if (!empty($engagement['client_id']) && hab_cmp_has_table($conn, 'clients')) {
        try {
            $cStmt = $conn->prepare('SELECT company_name FROM clients WHERE client_id = ? LIMIT 1');
            $cStmt->execute([(int)$engagement['client_id']]);
            $engagement['company_name'] = (string)($cStmt->fetchColumn() ?: '');
        } catch (Throwable $e) {
            $engagement['company_name'] = '';
        }
    }
} catch (Throwable $e) {
    error_log('HAB IT Solutions engagement_completion load error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load engagement completion workspace.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_completion'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if ($postedToken === '' || !hash_equals($csrfToken, $postedToken)) {
        $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
        $csrfToken = $_SESSION['hab_csrf_token'];
        $errors[] = 'Session form token refreshed. Please submit your completion update again.';
    } else {
        $newStatus = trim((string)($_POST['status'] ?? ($engagement[$colStatus] ?? 'Ongoing')));
        $reportDate = trim((string)($_POST['report_issue_date'] ?? ''));
        $assemblyDate = trim((string)($_POST['file_assembly_date'] ?? ''));
        $retentionDate = trim((string)($_POST['retention_until'] ?? ''));
        $compNotes = trim((string)($_POST['completion_notes'] ?? ''));
        $postedGates = $_POST['gates'] ?? [];
        if (!is_array($postedGates)) {
            $postedGates = [];
        }

        if ($colStatus && !in_array($newStatus, $statuses, true)) {
            $errors[] = 'Select a valid engagement status.';
        }
        foreach (['Report issue date' => $reportDate, 'File assembly date' => $assemblyDate, 'Retention date' => $retentionDate] as $lbl => $dtVal) {
            if ($dtVal !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dtVal)) {
                $errors[] = $lbl . ' must be a valid date (YYYY-MM-DD).';
            }
        }
        if (mb_strlen($compNotes) > 1000) {
            $errors[] = 'Completion notes must be 1,000 characters or fewer.';
        }

        if (!$errors) {
            try {
                $sets = [];
                $params = [];

                if ($colStatus) {
                    $sets[] = "`{$colStatus}` = ?";
                    $params[] = $newStatus;
                }
                if ($colReportDate) {
                    $sets[] = "`{$colReportDate}` = ?";
                    $params[] = $reportDate !== '' ? $reportDate : null;
                }
                if ($colAssemblyDate) {
                    $sets[] = "`{$colAssemblyDate}` = ?";
                    $params[] = $assemblyDate !== '' ? $assemblyDate : null;
                }
                if ($colRetention) {
                    $sets[] = "`{$colRetention}` = ?";
                    $params[] = $retentionDate !== '' ? $retentionDate : null;
                }
                if ($colCompNotes) {
                    $sets[] = "`{$colCompNotes}` = ?";
                    $params[] = $compNotes !== '' ? $compNotes : null;
                }
                foreach ($gateCols as $gKey => $gCol) {
                    $sets[] = "`{$gCol}` = ?";
                    $params[] = !empty($postedGates[$gKey]) ? 1 : 0;
                }

                if ($sets) {
                    $params[] = $engagementId;
                    $conn->prepare('UPDATE `audit_engagements` SET ' . implode(', ', $sets) . ' WHERE engagement_id = ?')
                        ->execute($params);
                }

                $stmt = $conn->prepare('SELECT * FROM audit_engagements WHERE engagement_id = ? LIMIT 1');
                $stmt->execute([$engagementId]);
                $freshRow = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($freshRow) {
                    $freshRow['company_name'] = $engagement['company_name'] ?? '';
                    $engagement = $freshRow;
                }

                $flash = ['type' => 'success', 'message' => 'Engagement completion status and quality sign-offs saved.'];
            } catch (Throwable $e) {
                error_log('HAB IT Solutions completion save error: ' . $e->getMessage());
                $errors[] = 'Unable to save engagement completion details.';
            }
        }
    }
}

// Gather live team & record readiness metrics
$teamTotal = 0;
$teamSigned = 0;
if (hab_cmp_has_table($conn, 'engagement_team')) {
    try {
        $tCols = hab_cmp_get_columns($conn, 'engagement_team');
        $tEngCol = hab_cmp_pick_col($tCols, ['engagement_id']);
        $tSigCol = hab_cmp_pick_col($tCols, ['member_signed', 'signed_off', 'is_signed']);
        if ($tEngCol) {
            $sql = "SELECT COUNT(*) AS cnt" . ($tSigCol ? ", COALESCE(SUM(CASE WHEN `{$tSigCol}` = 1 THEN 1 ELSE 0 END), 0) AS sig_cnt" : ", 0 AS sig_cnt") . " FROM `engagement_team` WHERE `{$tEngCol}` = ?";
            $tStmt = $conn->prepare($sql);
            $tStmt->execute([$engagementId]);
            $tRes = $tStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $teamTotal = (int)($tRes['cnt'] ?? 0);
            $teamSigned = (int)($tRes['sig_cnt'] ?? 0);
        }
    } catch (Throwable $e) {
        error_log('HAB IT Solutions completion team count warning: ' . $e->getMessage());
    }
}

$docsTotal = 0;
$docsVerified = 0;
if (hab_cmp_has_table($conn, 'engagement_documents')) {
    try {
        $dCols = hab_cmp_get_columns($conn, 'engagement_documents');
        $dEngCol = hab_cmp_pick_col($dCols, ['engagement_id']);
        $dStCol  = hab_cmp_pick_col($dCols, ['doc_status', 'document_status', 'status']);
        if ($dEngCol) {
            $dStmt = $conn->prepare("SELECT * FROM `engagement_documents` WHERE `{$dEngCol}` = ?");
            $dStmt->execute([$engagementId]);
            foreach ($dStmt->fetchAll(PDO::FETCH_ASSOC) as $dr) {
                $docsTotal++;
                $stVal = strtolower(trim((string)($dStCol ? ($dr[$dStCol] ?? '') : '')));
                if (in_array($stVal, ['verified', 'signed', 'approved', 'completed'], true)) {
                    $docsVerified++;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('HAB IT Solutions completion docs count warning: ' . $e->getMessage());
    }
}

$refDisplay = !empty($engagement['engagement_ref'])
    ? (string)$engagement['engagement_ref']
    : ('ENG-' . (int)($engagement['audit_year'] ?: date('Y')) . '-' . str_pad((string)$engagementId, 6, '0', STR_PAD_LEFT));

$currentStatus = (string)($colStatus ? ($engagement[$colStatus] ?? 'Ongoing') : ($engagement['status'] ?? 'Ongoing'));
$curReportDate = (string)($colReportDate ? ($engagement[$colReportDate] ?? '') : ($engagement['report_issue_date'] ?? ''));
$curAssemblyDate = (string)($colAssemblyDate ? ($engagement[$colAssemblyDate] ?? '') : ($engagement['file_assembly_date'] ?? ''));
$curRetention = (string)($colRetention ? ($engagement[$colRetention] ?? '') : ($engagement['retention_until'] ?? ''));
$curCompNotes = (string)($colCompNotes ? ($engagement[$colCompNotes] ?? '') : '');

$passedGates = 0;
foreach ($completionGates as $gKey => $gLabel) {
    $colName = $gateCols[$gKey] ?? $gKey;
    if (!empty($engagement[$colName])) {
        $passedGates++;
    }
}

// Standalone printable/downloadable completion sheet
if (isset($_GET['download']) && $_GET['download'] === 'completion') {
    $safeSlug = preg_replace('/[^A-Za-z0-9_-]+/', '_', $refDisplay);
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="Engagement_Completion_' . $safeSlug . '.html"');
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Completion Sheet - ' . hab_cmp_e($refDisplay) . '</title>';
    echo '<style>@page{size:A4 portrait;margin:10mm;}body{font-family:Arial,sans-serif;font-size:10px;line-height:1.35;color:#111;margin:0;}';
    echo 'h1{font-size:13px;margin:0 0 4px;color:#0f1f38;}.meta{border:1px solid #cbd5e1;padding:6px 8px;margin-bottom:8px;background:#f8fafc;}';
    echo 'table{width:100%;border-collapse:collapse;margin-bottom:8px;}th,td{border:1px solid #cbd5e1;padding:4px 6px;text-align:left;}th{background:#f1f5f9;font-size:9.5px;}</style></head><body>';
    echo '<h1>Engagement Completion &amp; Quality Sign-Off Sheet</h1>';
    echo '<div class="meta"><strong>Ref:</strong> ' . hab_cmp_e($refDisplay) . ' &nbsp;|&nbsp; <strong>Client:</strong> ' . hab_cmp_e((string)($engagement['company_name'] ?? '')) . ' &nbsp;|&nbsp; <strong>Status:</strong> ' . hab_cmp_e($currentStatus) . '<br>';
    echo '<strong>Engagement:</strong> ' . hab_cmp_e((string)($engagement['engagement_title'] ?? '')) . ' &nbsp;|&nbsp; <strong>Team Signed:</strong> ' . $teamSigned . '/' . $teamTotal . ' &nbsp;|&nbsp; <strong>Records Verified:</strong> ' . $docsVerified . '/' . $docsTotal . '</div>';
    echo '<table><thead><tr><th>Quality / Completion Gate (ISQM 1 / ISA 220)</th><th style="width:90px;">Status</th></tr></thead><tbody>';
    foreach ($completionGates as $gKey => $gLabel) {
        $colName = $gateCols[$gKey] ?? $gKey;
        $ok = !empty($engagement[$colName]);
        echo '<tr><td>' . hab_cmp_e($gLabel) . '</td><td><strong>' . ($ok ? 'Completed' : 'Pending') . '</strong></td></tr>';
    }
    echo '</tbody></table>';
    echo '<div><strong>Report Issue:</strong> ' . hab_cmp_e($curReportDate ?: '—') . ' &nbsp;|&nbsp; <strong>File Assembly:</strong> ' . hab_cmp_e($curAssemblyDate ?: '—') . ' &nbsp;|&nbsp; <strong>Retention Until:</strong> ' . hab_cmp_e($curRetention ?: '—') . '</div>';
    if ($curCompNotes !== '') {
        echo '<p><strong>Completion &amp; Review Notes:</strong> ' . hab_cmp_e($curCompNotes) . '</p>';
    }
    echo '<p style="margin-top:16px;"><strong>Engagement Partner / Reviewer Sign-Off:</strong> _________________________ &nbsp; <strong>Date:</strong> ______________</p>';
    echo '</body></html>';
    exit;
}

$pageTitle = 'Engagement Completion';
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.eng-cmp { width: 100%; max-width: 980px; margin: 0 auto; font-size: 12.5px; color: #1e293b; }
.eng-cmp .eng-title { font-size: 16px; font-weight: 700; color: #0f1f38; margin: 0; }
.eng-cmp .card { border: 1px solid #dfe5ee; border-radius: 6px; background: #fff; margin-bottom: 10px; }
.eng-cmp .card-header { font-size: 11.5px; font-weight: 700; color: #0f1f38; background: #fafbfd; border-bottom: 1px solid #e6ebf2; padding: 7px 12px; }
.eng-cmp .card-body { padding: 10px 12px; }
.eng-cmp .field-label { display: block; color: #475569; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; margin-bottom: 3px; }
.eng-cmp input[type="date"].eng-date { width: 148px; max-width: 100%; padding-left: 7px; padding-right: 7px; font-variant-numeric: tabular-nums; }
.eng-cmp .kpi-strip { display: flex; flex-wrap: wrap; gap: 16px; font-size: 12px; }
.eng-cmp .kpi-item strong { color: #0f1f38; }
.eng-cmp .gate-box { border: 1px solid #e6ebf2; border-radius: 5px; padding: 6px 9px; background: #fafbfd; font-size: 11.5px; }
.eng-cmp .btn-sm { font-size: 11.5px; padding: 4px 8px; border-radius: 5px; }
.eng-cmp .btn-save { background: #0f1f38; border-color: #0f1f38; color: #fff; }
.eng-cmp .btn-save:hover { background: #1b2f4f; border-color: #1b2f4f; color: #fff; }

@page { size: A4 portrait; margin: 10mm; }
@media print {
    .no-print, .sidebar, .kg1-sidebar, nav, header, footer, .btn { display: none !important; }
    body, .kg1-content, .eng-cmp {
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
        font-size: 10px !important;
        line-height: 1.3 !important;
        background: #fff !important;
    }
    .eng-cmp .card { border: 1px solid #94a3b8 !important; border-radius: 3px !important; margin-bottom: 6px !important; }
    .eng-cmp .card-header { padding: 4px 8px !important; font-size: 10px !important; background: #f1f5f9 !important; }
    .eng-cmp .card-body { padding: 6px 8px !important; }
}
</style>

<div class="eng-cmp">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div>
            <h2 class="eng-title"><i class="bi bi-check2-square text-success me-1"></i>Engagement Completion &amp; Sign-Off</h2>
            <div class="text-muted small">
                <code><?= hab_cmp_e($refDisplay) ?></code> —
                <?= hab_cmp_e(($engagement['company_name'] ?? '') !== '' ? $engagement['company_name'] : 'Client') ?> (<?= hab_cmp_e($engagement['audit_year'] ?? '') ?>)
            </div>
        </div>
        <div class="d-flex gap-1.5 flex-wrap no-print">
            <button type="button" onclick="window.print();" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-printer"></i> Print Sheet
            </button>
            <a href="engagement_completion.php?id=<?= (int)$engagementId ?>&download=completion" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-download"></i> Download
            </a>
            <a href="assign_team.php?id=<?= (int)$engagementId ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-people"></i> Team
            </a>
            <a href="engagement_documents.php?id=<?= (int)$engagementId ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-folder2-open"></i> Records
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
        <div class="alert alert-<?= hab_cmp_e($flash['type']) ?> py-1.5 mb-2 no-print"><?= hab_cmp_e($flash['message']) ?></div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger py-1.5 mb-2 no-print">
            <strong>Please resolve the following:</strong>
            <ul class="mb-0 mt-1 ps-3">
                <?php foreach ($errors as $error): ?><li><?= hab_cmp_e($error) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body py-2">
            <div class="kpi-strip">
                <div class="kpi-item">Engagement: <strong><?= hab_cmp_e($engagement['engagement_title'] ?? '') ?></strong></div>
                <div class="kpi-item">Status: <strong><?= hab_cmp_e($currentStatus) ?></strong></div>
                <div class="kpi-item">Quality Gates: <strong><?= $passedGates ?> / <?= count($completionGates) ?></strong></div>
                <div class="kpi-item">Team Signed: <strong><?= $teamSigned ?> / <?= $teamTotal ?></strong></div>
                <div class="kpi-item">Records Verified: <strong><?= $docsVerified ?> / <?= $docsTotal ?></strong></div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">1. Completion Gates, Lifecycle Dates &amp; Engagement Status (ISQM 1 / ISA 220)</div>
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= hab_cmp_e($csrfToken) ?>">
                <input type="hidden" name="engagement_id" value="<?= (int)$engagementId ?>">

                <div class="row g-1.5 mb-2">
                    <?php foreach ($completionGates as $gKey => $gLabel): ?>
                        <?php
                        $colName = $gateCols[$gKey] ?? $gKey;
                        $isChecked = !empty($engagement[$colName]);
                        $hasCol = isset($gateCols[$gKey]);
                        ?>
                        <div class="col-md-6">
                            <div class="gate-box">
                                <label class="form-check-label mb-0 d-flex align-items-center justify-content-between gap-2">
                                    <span>
                                        <input type="checkbox" name="gates[<?= hab_cmp_e($gKey) ?>]" value="1"
                                               class="form-check-input me-1.5" <?= $isChecked ? 'checked' : '' ?>
                                               <?= !$hasCol ? 'disabled' : '' ?>>
                                        <?= hab_cmp_e($gLabel) ?>
                                    </span>
                                    <span class="badge <?= $isChecked ? 'bg-success' : 'bg-light text-dark border' ?>">
                                        <?= $isChecked ? 'Done' : 'Pending' ?>
                                    </span>
                                </label>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="d-flex flex-wrap align-items-end gap-2 mb-2 pt-2 border-top">
                    <div style="width: 155px;">
                        <label class="field-label">Engagement Status</label>
                        <select name="status" class="form-select form-select-sm" <?= !$colStatus ? 'disabled' : '' ?>>
                            <?php foreach ($statuses as $stOpt): ?>
                                <option value="<?= hab_cmp_e($stOpt) ?>" <?= $currentStatus === $stOpt ? 'selected' : '' ?>>
                                    <?= hab_cmp_e($stOpt) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="field-label">Report Issue Date</label>
                        <input type="date" name="report_issue_date" class="form-control form-control-sm eng-date"
                               value="<?= hab_cmp_e($curReportDate) ?>" <?= !$colReportDate ? 'disabled' : '' ?>>
                    </div>

                    <div>
                        <label class="field-label">File Assembly Date</label>
                        <input type="date" name="file_assembly_date" class="form-control form-control-sm eng-date"
                               value="<?= hab_cmp_e($curAssemblyDate) ?>" <?= !$colAssemblyDate ? 'disabled' : '' ?>>
                    </div>

                    <div>
                        <label class="field-label">Retention Until</label>
                        <input type="date" name="retention_until" class="form-control form-control-sm eng-date"
                               value="<?= hab_cmp_e($curRetention) ?>" <?= !$colRetention ? 'disabled' : '' ?>>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-end justify-content-between gap-2">
                    <div style="flex: 1 1 380px;">
                        <label class="field-label">Completion &amp; Quality Review Notes</label>
                        <input type="text" name="completion_notes" maxlength="1000" class="form-control form-control-sm"
                               value="<?= hab_cmp_e($curCompNotes) ?>"
                               placeholder="e.g. All material audit differences resolved; file assembled within 60 days of report date."
                               <?= !$colCompNotes ? 'disabled' : '' ?>>
                    </div>

                    <button type="submit" name="save_completion" value="1" class="btn btn-save btn-sm fw-semibold no-print">
                        <i class="bi bi-check2-circle"></i> Save Completion
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>