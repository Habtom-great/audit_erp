<?php
declare(strict_types=1);

/**
 * ============================================================
 * HAB IT Solutions
 * File: modules/engagements/view_engagement.php
 * Purpose: Central engagement overview hub showing client &
 *          audit metadata, ISQM 1 / ISA 220 quality gates,
 *          team & record readiness, and workflow actions.
 * ============================================================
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

function hab_view_e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function hab_view_has_table(PDO $db, string $tableName): bool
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
function hab_view_get_columns(PDO $db, string $tableName): array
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

function hab_view_pick_col(array $cols, array $candidates): ?string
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
    ?: 0);

if ($engagementId < 1) {
    header('Location: engagements.php', true, 302);
    exit;
}

$flash = null;
if (!empty($_SESSION['engagement_flash']) && is_array($_SESSION['engagement_flash'])) {
    $flash = $_SESSION['engagement_flash'];
    unset($_SESSION['engagement_flash']);
}

$engagement = null;
$clientName = '—';
$partnerName = 'Not Assigned';
$teamLeaderName = 'Not Assigned';

$teamCount = 0;
$teamHours = 0.0;
$teamIndep = 0;
$teamSigned = 0;

$docsCount = 0;
$docsVerified = 0;

try {
    $stmt = $conn->prepare('SELECT * FROM `audit_engagements` WHERE `engagement_id` = ? LIMIT 1');
    $stmt->execute([$engagementId]);
    $engagement = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$engagement || (!empty($engagement['is_deleted']) && (int)$engagement['is_deleted'] === 1)) {
        http_response_code(404);
        exit('Engagement not found.');
    }

    if (!empty($engagement['client_id']) && hab_view_has_table($conn, 'clients')) {
        try {
            $cCols = hab_view_get_columns($conn, 'clients');
            $cIdCol = hab_view_pick_col($cCols, ['client_id', 'id']) ?? 'client_id';
            $cNameCol = hab_view_pick_col($cCols, ['company_name', 'client_name', 'name']);
            $cDelCol = hab_view_pick_col($cCols, ['is_deleted']);
            if ($cNameCol) {
                $sql = "SELECT `{$cNameCol}` FROM `clients` WHERE `{$cIdCol}` = ?";
                if ($cDelCol) {
                    $sql .= " AND COALESCE(`{$cDelCol}`, 0) = 0";
                }
                $sql .= ' LIMIT 1';
                $cStmt = $conn->prepare($sql);
                $cStmt->execute([(int)$engagement['client_id']]);
                $val = $cStmt->fetchColumn();
                if ($val !== false && trim((string)$val) !== '') {
                    $clientName = (string)$val;
                }
            }
        } catch (Throwable $e) {
            error_log('HAB IT Solutions client lookup warning: ' . $e->getMessage());
        }
    }

    $userLookup = [];
    if (hab_view_has_table($conn, 'users')) {
        try {
            $uCols = hab_view_get_columns($conn, 'users');
            $uIdCol = hab_view_pick_col($uCols, ['user_id', 'id']) ?? 'user_id';
            $uFullCol = hab_view_pick_col($uCols, ['full_name', 'name']);
            $uFirstCol = hab_view_pick_col($uCols, ['first_name', 'fname']);
            $uLastCol = hab_view_pick_col($uCols, ['last_name', 'lname']);

            foreach ($conn->query("SELECT * FROM `users`")->fetchAll(PDO::FETCH_ASSOC) as $uRow) {
                $uid = (int)($uRow[$uIdCol] ?? 0);
                if ($uid > 0) {
                    $nm = $uFullCol ? trim((string)($uRow[$uFullCol] ?? '')) : '';
                    if ($nm === '') {
                        $nm = trim((string)($uFirstCol ? ($uRow[$uFirstCol] ?? '') : '') . ' ' . (string)($uLastCol ? ($uRow[$uLastCol] ?? '') : ''));
                    }
                    $userLookup[$uid] = $nm !== '' ? $nm : ('User #' . $uid);
                }
            }
        } catch (Throwable $e) {
            error_log('HAB IT Solutions user lookup warning: ' . $e->getMessage());
        }
    }

    if (!empty($engagement['engagement_partner_id']) && isset($userLookup[(int)$engagement['engagement_partner_id']])) {
        $partnerName = $userLookup[(int)$engagement['engagement_partner_id']];
    }

    if (hab_view_has_table($conn, 'engagement_team')) {
        try {
            $tCols = hab_view_get_columns($conn, 'engagement_team');
            $tEngCol = hab_view_pick_col($tCols, ['engagement_id']);
            $tUserCol = hab_view_pick_col($tCols, ['user_id', 'staff_id']);
            $tRoleCol = hab_view_pick_col($tCols, ['engagement_role', 'role', 'team_role']);
            $tLeadCol = hab_view_pick_col($tCols, ['is_team_leader', 'team_leader', 'is_lead']);
            $tHrsCol = hab_view_pick_col($tCols, ['allocated_hours', 'assigned_hours', 'hours', 'planned_hours', 'est_hours', 'estimated_hours', 'budget_hours', 'work_hours']);
            $tIndCol = hab_view_pick_col($tCols, ['independence_confirmed', 'is_independent']);
            $tSigCol = hab_view_pick_col($tCols, ['member_signed', 'signed_off', 'is_signed']);

            if ($tEngCol) {
                $tStmt = $conn->prepare("SELECT * FROM `engagement_team` WHERE `{$tEngCol}` = ?");
                $tStmt->execute([$engagementId]);
                foreach ($tStmt->fetchAll(PDO::FETCH_ASSOC) as $tr) {
                    $teamCount++;
                    $uid = (int)($tUserCol ? ($tr[$tUserCol] ?? 0) : 0);
                    $roleStr = (string)($tRoleCol ? ($tr[$tRoleCol] ?? '') : '');
                    $isLdr = ($tLeadCol && !empty($tr[$tLeadCol])) || (stripos($roleStr, 'Leader') !== false);
                    if ($isLdr && $teamLeaderName === 'Not Assigned' && isset($userLookup[$uid])) {
                        $teamLeaderName = $userLookup[$uid];
                    }
                    if ($tHrsCol && isset($tr[$tHrsCol]) && $tr[$tHrsCol] !== '' && is_numeric((string)$tr[$tHrsCol])) {
                        $teamHours += (float)$tr[$tHrsCol];
                    }
                    if ($tIndCol && !empty($tr[$tIndCol])) {
                        $teamIndep++;
                    }
                    if ($tSigCol && !empty($tr[$tSigCol])) {
                        $teamSigned++;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('HAB IT Solutions view_engagement team stats warning: ' . $e->getMessage());
        }
    }

    if (hab_view_has_table($conn, 'engagement_documents')) {
        try {
            $dCols = hab_view_get_columns($conn, 'engagement_documents');
            $dEngCol = hab_view_pick_col($dCols, ['engagement_id']);
            $dStCol = hab_view_pick_col($dCols, ['doc_status', 'document_status', 'status']);
            if ($dEngCol) {
                $dStmt = $conn->prepare("SELECT * FROM `engagement_documents` WHERE `{$dEngCol}` = ?");
                $dStmt->execute([$engagementId]);
                foreach ($dStmt->fetchAll(PDO::FETCH_ASSOC) as $dr) {
                    $docsCount++;
                    $st = strtolower(trim((string)($dStCol ? ($dr[$dStCol] ?? '') : '')));
                    if (in_array($st, ['verified', 'signed', 'approved', 'completed'], true)) {
                        $docsVerified++;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('HAB IT Solutions view_engagement docs stats warning: ' . $e->getMessage());
        }
    }
} catch (Throwable $e) {
    error_log('HAB IT Solutions view_engagement error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load engagement details.');
}

$refDisplay = !empty($engagement['engagement_ref'])
    ? (string)$engagement['engagement_ref']
    : ('ENG-' . (int)($engagement['audit_year'] ?: date('Y')) . '-' . str_pad((string)$engagementId, 6, '0', STR_PAD_LEFT));

$statusVal = (string)($engagement['status'] ?? 'Planned');
$statusBadge = match ($statusVal) {
    'Completed' => 'bg-success',
    'Ongoing'   => 'bg-primary',
    'Cancelled' => 'bg-danger',
    default     => 'bg-secondary',
};

$gates = [
    'aml_kyc_completed'              => 'AML / KYC Completed',
    'independence_confirmed'         => 'Independence Confirmed (ISQM 1)',
    'engagement_letter_signed'       => 'Engagement Letter Signed (ISA 210)',
    'planning_completed'             => 'Planning Completed (ISA 300 / 315)',
    'representation_letter_received' => 'Written Representations Received (ISA 580)',
    'eqr_completed'                  => 'EQR Completed (ISQM 2)',
];

$passedGates = 0;
foreach (array_keys($gates) as $gk) {
    if (!empty($engagement[$gk])) {
        $passedGates++;
    }
}

$pageTitle = 'Engagement Overview';
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.eng-view { width: 100%; max-width: 980px; margin: 0 auto; font-size: 12.5px; color: #1e293b; }
.eng-view .eng-title { font-size: 16px; font-weight: 700; color: #0f1f38; margin: 0; }
.eng-view .card { border: 1px solid #dfe5ee; border-radius: 6px; background: #fff; margin-bottom: 10px; }
.eng-view .card-header { font-size: 11.5px; font-weight: 700; color: #0f1f38; background: #fafbfd; border-bottom: 1px solid #e6ebf2; padding: 7px 12px; }
.eng-view .card-body { padding: 10px 12px; }
.eng-view .meta-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 8px 14px; }
.eng-view .meta-lbl { font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: #64748b; }
.eng-view .meta-val { font-weight: 600; color: #0f1f38; }
.eng-view .gate-pill { border: 1px solid #e6ebf2; border-radius: 5px; padding: 5px 8px; background: #fafbfd; display: flex; justify-content: space-between; align-items: center; font-size: 11.5px; }
.eng-view .btn-sm { font-size: 11.5px; padding: 4px 8px; border-radius: 5px; }
</style>

<div class="eng-view">
    <?php if ($flash): ?>
        <?php $flType = in_array($flash['type'] ?? '', ['success', 'warning', 'danger', 'info'], true) ? $flash['type'] : 'info'; ?>
        <div class="alert alert-<?= hab_view_e($flType) ?> py-1.5 mb-2">
            <?= hab_view_e($flash['message'] ?? '') ?>
        </div>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h2 class="eng-title"><?= hab_view_e($engagement['engagement_title'] ?? 'Engagement') ?></h2>
                <span class="badge <?= $statusBadge ?>"><?= hab_view_e($statusVal) ?></span>
                <?php if (!empty($engagement['is_pie'])): ?>
                    <span class="badge bg-warning text-dark">PIE</span>
                <?php endif; ?>
                <?php if (!empty($engagement['eqr_required'])): ?>
                    <span class="badge bg-info text-dark">EQR Required</span>
                <?php endif; ?>
            </div>
            <div class="text-muted small">
                <code><?= hab_view_e($refDisplay) ?></code> —
                <?= hab_view_e($clientName) ?> (<?= hab_view_e($engagement['audit_year'] ?? '') ?>)
            </div>
        </div>

        <div class="d-flex gap-1.5 flex-wrap">
            <a href="edit_engagement.php?id=<?= (int)$engagementId ?>" class="btn btn-outline-warning btn-sm">
                <i class="bi bi-pencil-square"></i> Edit
            </a>
            <a href="engagement_letter.php?id=<?= (int)$engagementId ?>" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-file-earmark-text"></i> Engagement Letter
            </a>
            <a href="assign_team.php?id=<?= (int)$engagementId ?>" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-people"></i> Team (<?= $teamCount ?>)
            </a>
            <a href="engagement_documents.php?id=<?= (int)$engagementId ?>" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-folder2-open"></i> Records (<?= $docsVerified ?>/<?= $docsCount ?>)
            </a>
            <a href="engagement_completion.php?id=<?= (int)$engagementId ?>" class="btn btn-outline-success btn-sm">
                <i class="bi bi-check2-square"></i> Completion (<?= $passedGates ?>/<?= count($gates) ?>)
            </a>
            <a href="engagements.php" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left"></i> List
            </a>
        </div>
    </div>

    <div class="card">
        <div class="card-header">1. Engagement Scope, Governance &amp; Schedule</div>
        <div class="card-body">
            <div class="meta-grid">
                <div>
                    <div class="meta-lbl">Client</div>
                    <div class="meta-val"><?= hab_view_e($clientName) ?></div>
                </div>
                <div>
                    <div class="meta-lbl">Service / Audit Type</div>
                    <div class="meta-val"><?= hab_view_e(($engagement['service_category'] ?? '') . (!empty($engagement['audit_type']) ? ' — ' . $engagement['audit_type'] : '')) ?></div>
                </div>
                <div>
                    <div class="meta-lbl">Reporting Framework</div>
                    <div class="meta-val"><?= hab_view_e(($engagement['reporting_framework'] ?? '—') . (!empty($engagement['reporting_frequency']) ? ' (' . $engagement['reporting_frequency'] . ')' : '')) ?></div>
                </div>
                <div>
                    <div class="meta-lbl">Fiscal Year End / Audit Year</div>
                    <div class="meta-val"><?= hab_view_e(($engagement['fiscal_year_end'] ?: '—') . ' / ' . ($engagement['audit_year'] ?: '—')) ?></div>
                </div>
                <div>
                    <div class="meta-lbl">Engagement Partner</div>
                    <div class="meta-val"><?= hab_view_e($partnerName) ?><?= !empty($engagement['partner_years_served']) ? ' (' . (int)$engagement['partner_years_served'] . ' yrs)' : '' ?></div>
                </div>
                <div>
                    <div class="meta-lbl">Team Leader</div>
                    <div class="meta-val"><?= hab_view_e($teamLeaderName) ?></div>
                </div>
                <div>
                    <div class="meta-lbl">Planned Period</div>
                    <div class="meta-val"><?= hab_view_e(($engagement['start_date'] ?: '—') . ' to ' . ($engagement['end_date'] ?: '—')) ?></div>
                </div>
                <div>
                    <div class="meta-lbl">Report / Assembly / Retention</div>
                    <div class="meta-val">
                        <?= hab_view_e(($engagement['report_issue_date'] ?: '—') . ' / ' . ($engagement['file_assembly_date'] ?: '—') . ' / ' . ($engagement['retention_until'] ?: '—')) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">2. ISQM 1 / ISA 220 Quality Gates &amp; File Readiness</div>
        <div class="card-body">
            <div class="row g-1.5 mb-2">
                <?php foreach ($gates as $gk => $gLabel): ?>
                    <?php $done = !empty($engagement[$gk]); ?>
                    <div class="col-md-4 col-sm-6">
                        <div class="gate-pill">
                            <span><?= hab_view_e($gLabel) ?></span>
                            <span class="badge <?= $done ? 'bg-success' : 'bg-light text-dark border' ?>">
                                <?= $done ? 'Done' : 'Pending' ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="d-flex flex-wrap gap-3 small text-muted pt-1 border-top">
                <span>Team Members: <strong class="text-dark"><?= $teamCount ?></strong></span>
                <span>Planned Hours: <strong class="text-dark"><?= number_format($teamHours, 1) ?></strong></span>
                <span>Indep. Confirmed: <strong class="text-dark"><?= $teamIndep ?>/<?= $teamCount ?></strong></span>
                <span>Team Signed: <strong class="text-dark"><?= $teamSigned ?>/<?= $teamCount ?></strong></span>
                <span>Records Verified: <strong class="text-dark"><?= $docsVerified ?>/<?= $docsCount ?></strong></span>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>