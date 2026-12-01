<?php
declare(strict_types=1);

/**
 * ============================================================
 * HAB IT Solutions
 * File: modules/engagements/engagements.php
 * Purpose: Compact engagement register with search, status &
 *          year filters, pagination, readiness counts (team,
 *          hours, records, gates), and sub-module links.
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

function hab_reg_e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function hab_reg_has_table(PDO $db, string $tableName): bool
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
function hab_reg_get_columns(PDO $db, string $tableName): array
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

function hab_reg_pick_col(array $cols, array $candidates): ?string
{
    foreach ($candidates as $cand) {
        $key = strtolower($cand);
        if (isset($cols[$key])) {
            return $cols[$key];
        }
    }
    return null;
}

function hab_reg_page_url(int $page, int $perPage, string $q, string $status, string $year): string
{
    $params = ['page' => max(1, $page)];
    if ($perPage !== 15) {
        $params['per_page'] = $perPage;
    }
    if ($q !== '') {
        $params['q'] = $q;
    }
    if ($status !== '') {
        $params['status'] = $status;
    }
    if ($year !== '') {
        $params['year'] = $year;
    }
    return 'engagements.php?' . http_build_query($params);
}

$searchQuery = trim((string)($_GET['q'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$yearFilter = trim((string)($_GET['year'] ?? ''));
$currentPage = max(1, (int)($_GET['page'] ?? 1));

$allowedPerPage = [10, 15, 25, 50];
$perPage = (int)($_GET['per_page'] ?? 15);
if (!in_array($perPage, $allowedPerPage, true)) {
    $perPage = 15;
}

$allowedStatuses = ['Planned', 'Ongoing', 'Completed', 'Cancelled'];
if ($statusFilter !== '' && !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
if ($yearFilter !== '' && !preg_match('/^\d{4}$/', $yearFilter)) {
    $yearFilter = '';
}

$clientNames = [];
if (hab_reg_has_table($conn, 'clients')) {
    try {
        $cCols = hab_reg_get_columns($conn, 'clients');
        $cIdCol = hab_reg_pick_col($cCols, ['client_id', 'id']) ?? 'client_id';
        $cNameCol = hab_reg_pick_col($cCols, ['company_name', 'client_name', 'name']);
        if ($cNameCol) {
            foreach ($conn->query("SELECT `{$cIdCol}`, `{$cNameCol}` FROM `clients`")->fetchAll(PDO::FETCH_ASSOC) as $cr) {
                $cid = (int)($cr[$cIdCol] ?? 0);
                if ($cid > 0) {
                    $clientNames[$cid] = (string)($cr[$cNameCol] ?? '');
                }
            }
        }
    } catch (Throwable $e) {
        error_log('HAB IT Solutions clients lookup warning: ' . $e->getMessage());
    }
}

$userNames = [];
if (hab_reg_has_table($conn, 'users')) {
    try {
        $uCols = hab_reg_get_columns($conn, 'users');
        $uIdCol = hab_reg_pick_col($uCols, ['user_id', 'id']) ?? 'user_id';
        $uFullCol = hab_reg_pick_col($uCols, ['full_name', 'name']);
        $uFirstCol = hab_reg_pick_col($uCols, ['first_name', 'fname']);
        $uLastCol = hab_reg_pick_col($uCols, ['last_name', 'lname']);
        foreach ($conn->query("SELECT * FROM `users`")->fetchAll(PDO::FETCH_ASSOC) as $ur) {
            $uid = (int)($ur[$uIdCol] ?? 0);
            if ($uid > 0) {
                $nm = $uFullCol ? trim((string)($ur[$uFullCol] ?? '')) : '';
                if ($nm === '') {
                    $nm = trim((string)($uFirstCol ? ($ur[$uFirstCol] ?? '') : '') . ' ' . (string)($uLastCol ? ($ur[$uLastCol] ?? '') : ''));
                }
                $userNames[$uid] = $nm !== '' ? $nm : ('User #' . $uid);
            }
        }
    } catch (Throwable $e) {
        error_log('HAB IT Solutions users lookup warning: ' . $e->getMessage());
    }
}

$teamSummaryByEng = [];
if (hab_reg_has_table($conn, 'engagement_team')) {
    try {
        $tCols = hab_reg_get_columns($conn, 'engagement_team');
        $tEngCol = hab_reg_pick_col($tCols, ['engagement_id']);
        $tHrsCol = hab_reg_pick_col($tCols, ['allocated_hours', 'assigned_hours', 'hours', 'planned_hours']);
        if ($tEngCol) {
            foreach ($conn->query("SELECT * FROM `engagement_team`")->fetchAll(PDO::FETCH_ASSOC) as $tr) {
                $eid = (int)($tr[$tEngCol] ?? 0);
                if ($eid < 1) {
                    continue;
                }
                if (!isset($teamSummaryByEng[$eid])) {
                    $teamSummaryByEng[$eid] = ['members' => 0, 'hours' => 0.0];
                }
                $teamSummaryByEng[$eid]['members']++;
                if ($tHrsCol && isset($tr[$tHrsCol]) && $tr[$tHrsCol] !== '' && is_numeric((string)$tr[$tHrsCol])) {
                    $teamSummaryByEng[$eid]['hours'] += (float)$tr[$tHrsCol];
                }
            }
        }
    } catch (Throwable $e) {
        error_log('HAB IT Solutions team summary warning: ' . $e->getMessage());
    }
}

$docsSummaryByEng = [];
if (hab_reg_has_table($conn, 'engagement_documents')) {
    try {
        $dCols = hab_reg_get_columns($conn, 'engagement_documents');
        $dEngCol = hab_reg_pick_col($dCols, ['engagement_id']);
        $dStCol = hab_reg_pick_col($dCols, ['doc_status', 'document_status', 'status']);
        if ($dEngCol) {
            foreach ($conn->query("SELECT * FROM `engagement_documents`")->fetchAll(PDO::FETCH_ASSOC) as $dr) {
                $eid = (int)($dr[$dEngCol] ?? 0);
                if ($eid < 1) {
                    continue;
                }
                if (!isset($docsSummaryByEng[$eid])) {
                    $docsSummaryByEng[$eid] = ['total' => 0, 'verified' => 0];
                }
                $docsSummaryByEng[$eid]['total']++;
                $st = strtolower(trim((string)($dStCol ? ($dr[$dStCol] ?? '') : '')));
                if (in_array($st, ['verified', 'signed', 'approved', 'completed'], true)) {
                    $docsSummaryByEng[$eid]['verified']++;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('HAB IT Solutions docs summary warning: ' . $e->getMessage());
    }
}

$filteredEngagements = [];
$availableYears = [];
$gateKeys = [
    'aml_kyc_completed',
    'independence_confirmed',
    'engagement_letter_signed',
    'planning_completed',
    'representation_letter_received',
    'eqr_completed',
];

try {
    $rawEngs = $conn->query('SELECT * FROM `audit_engagements` ORDER BY `engagement_id` DESC')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rawEngs as $row) {
        if (!empty($row['is_deleted']) && (int)$row['is_deleted'] === 1) {
            continue;
        }
        $eid = (int)($row['engagement_id'] ?? 0);
        if ($eid < 1) {
            continue;
        }
        $yr = (string)($row['audit_year'] ?? '');
        if ($yr !== '' && !in_array($yr, $availableYears, true)) {
            $availableYears[] = $yr;
        }

        $cid = (int)($row['client_id'] ?? 0);
        $clientName = $clientNames[$cid] ?? ($cid > 0 ? ('Client #' . $cid) : '—');
        $partnerName = (!empty($row['engagement_partner_id']) && isset($userNames[(int)$row['engagement_partner_id']]))
            ? $userNames[(int)$row['engagement_partner_id']]
            : '—';
        $refDisp = !empty($row['engagement_ref'])
            ? (string)$row['engagement_ref']
            : ('ENG-' . ($yr !== '' ? $yr : date('Y')) . '-' . str_pad((string)$eid, 6, '0', STR_PAD_LEFT));
        $titleDisp = (string)($row['engagement_title'] ?? '');
        $statusDisp = (string)($row['status'] ?? 'Planned');

        if ($statusFilter !== '' && $statusDisp !== $statusFilter) {
            continue;
        }
        if ($yearFilter !== '' && $yr !== $yearFilter) {
            continue;
        }
        if ($searchQuery !== '') {
            $haystack = strtolower($refDisp . ' ' . $clientName . ' ' . $titleDisp . ' ' . ($row['audit_type'] ?? '') . ' ' . $partnerName);
            if (strpos($haystack, strtolower($searchQuery)) === false) {
                continue;
            }
        }

        $gatesPassed = 0;
        foreach ($gateKeys as $gk) {
            if (!empty($row[$gk])) {
                $gatesPassed++;
            }
        }

        $tInfo = $teamSummaryByEng[$eid] ?? ['members' => 0, 'hours' => 0.0];
        $dInfo = $docsSummaryByEng[$eid] ?? ['total' => 0, 'verified' => 0];

        $filteredEngagements[] = [
            'engagement_id' => $eid,
            'ref'           => $refDisp,
            'client_name'   => $clientName,
            'title'         => $titleDisp,
            'audit_type'    => (string)($row['audit_type'] ?? ''),
            'audit_year'    => $yr,
            'status'        => $statusDisp,
            'partner_name'  => $partnerName,
            'members'       => (int)$tInfo['members'],
            'hours'         => (float)$tInfo['hours'],
            'docs_total'    => (int)$dInfo['total'],
            'docs_verified' => (int)$dInfo['verified'],
            'gates_passed'  => $gatesPassed,
            'gates_total'   => count($gateKeys),
        ];
    }
    rsort($availableYears);
} catch (Throwable $e) {
    error_log('HAB IT Solutions engagements list error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load engagements register.');
}

$totalFiltered = count($filteredEngagements);
$totalPages = max(1, (int)ceil($totalFiltered / $perPage));
if ($currentPage > $totalPages) {
    $currentPage = $totalPages;
}
$offset = ($currentPage - 1) * $perPage;
$engagements = array_slice($filteredEngagements, $offset, $perPage);
$showingFrom = $totalFiltered > 0 ? ($offset + 1) : 0;
$showingTo = $totalFiltered > 0 ? min($totalFiltered, $offset + count($engagements)) : 0;

$pageTitle = 'Audit Engagements';
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.eng-reg { width: 100%; max-width: 1160px; margin: 0 auto; font-size: 12px; color: #1e293b; }
.eng-reg .eng-title { font-size: 15px; font-weight: 700; color: #0f1f38; margin: 0; }
.eng-reg .card { border: 1px solid #dfe5ee; border-radius: 5px; background: #fff; margin-bottom: 8px; }
.eng-reg .table th { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: #475569; background: #fafbfd; padding: 6px 8px; white-space: nowrap; }
.eng-reg .table td { padding: 5px 8px; vertical-align: middle; font-variant-numeric: tabular-nums; }
.eng-reg .eng-row-title { max-width: 280px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-weight: 600; font-size: 11.5px; color: #0f1f38; }
.eng-reg .eng-client { max-width: 190px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.eng-reg .btn-xs { font-size: 11px; padding: 2px 6px; border-radius: 4px; line-height: 1.25; }
.eng-reg .form-control-sm, .eng-reg .form-select-sm { font-size: 11.5px; padding: 3px 7px; height: 28px; }
.eng-reg .badge { font-size: 10px; padding: 3px 6px; font-weight: 600; }
</style>

<div class="eng-reg">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div>
            <h2 class="eng-title"><i class="bi bi-briefcase text-primary me-1"></i>Audit Engagements Register</h2>
            <div class="text-muted" style="font-size:11px;">
                HAB IT Solutions — Showing <?= $showingFrom ?>–<?= $showingTo ?> of <?= $totalFiltered ?> engagement(s) (Page <?= $currentPage ?>/<?= $totalPages ?>)
            </div>
        </div>
        <div class="d-flex gap-1">
            <?php if ($searchQuery !== '' || $statusFilter !== '' || $yearFilter !== '' || $perPage !== 15): ?>
                <a href="engagements.php" class="btn btn-outline-secondary btn-xs">Reset</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-body py-1.5 px-2">
            <form method="GET" class="row g-1.5 align-items-end">
                <input type="hidden" name="page" value="1">
                <div class="col-md-5">
                    <label class="form-label mb-0 fw-bold text-uppercase text-muted" style="font-size:10px;">Search</label>
                    <input type="text" name="q" class="form-control form-control-sm"
                           value="<?= hab_reg_e($searchQuery) ?>" placeholder="Reference, client, title, or partner">
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-0 fw-bold text-uppercase text-muted" style="font-size:10px;">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        <?php foreach ($allowedStatuses as $st): ?>
                            <option value="<?= hab_reg_e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= hab_reg_e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-0 fw-bold text-uppercase text-muted" style="font-size:10px;">Year</label>
                    <select name="year" class="form-select form-select-sm">
                        <option value="">All Years</option>
                        <?php foreach ($availableYears as $yrOpt): ?>
                            <option value="<?= hab_reg_e($yrOpt) ?>" <?= $yearFilter === $yrOpt ? 'selected' : '' ?>><?= hab_reg_e($yrOpt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label mb-0 fw-bold text-uppercase text-muted" style="font-size:10px;">Per Page</label>
                    <select name="per_page" class="form-select form-select-sm">
                        <?php foreach ($allowedPerPage as $pp): ?>
                            <option value="<?= $pp ?>" <?= $perPage === $pp ? 'selected' : '' ?>><?= $pp ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-grid">
                    <button type="submit" class="btn btn-dark btn-xs" style="height:28px;"><i class="bi bi-funnel"></i> Apply</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Ref &amp; Title</th>
                            <th>Client</th>
                            <th>Year</th>
                            <th>Status</th>
                            <th>Team / Hrs</th>
                            <th>Records</th>
                            <th>Gates</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$engagements): ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-3">No engagements match the selected criteria.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($engagements as $eng): ?>
                                <?php
                                $badgeClass = match ($eng['status']) {
                                    'Completed' => 'bg-success',
                                    'Ongoing'   => 'bg-primary',
                                    'Cancelled' => 'bg-danger',
                                    default     => 'bg-secondary',
                                };
                                $eid = (int)$eng['engagement_id'];
                                ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-1.5">
                                            <code style="font-size:10.5px;"><?= hab_reg_e($eng['ref']) ?></code>
                                            <span class="eng-row-title" title="<?= hab_reg_e($eng['title']) ?>"><?= hab_reg_e($eng['title']) ?></span>
                                        </div>
                                    </td>
                                    <td class="eng-client" title="<?= hab_reg_e($eng['client_name']) ?>"><?= hab_reg_e($eng['client_name']) ?></td>
                                    <td><?= hab_reg_e($eng['audit_year'] ?: '—') ?></td>
                                    <td><span class="badge <?= $badgeClass ?>"><?= hab_reg_e($eng['status']) ?></span></td>
                                    <td class="text-nowrap"><?= $eng['members'] ?> · <?= number_format($eng['hours'], 1) ?>h</td>
                                    <td class="text-nowrap"><?= $eng['docs_verified'] ?>/<?= $eng['docs_total'] ?></td>
                                    <td class="text-nowrap"><?= $eng['gates_passed'] ?>/<?= $eng['gates_total'] ?></td>
                                    <td class="text-end text-nowrap">
                                        <a href="view_engagement.php?id=<?= $eid ?>" class="btn btn-outline-dark btn-xs">View</a>
                                        <a href="assign_team.php?id=<?= $eid ?>" class="btn btn-outline-primary btn-xs">Team</a>
                                        <a href="engagement_documents.php?id=<?= $eid ?>" class="btn btn-outline-secondary btn-xs">Records</a>
                                        <a href="engagement_completion.php?id=<?= $eid ?>" class="btn btn-outline-success btn-xs">Completion</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php if ($totalFiltered > 0): ?>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-1">
            <div class="text-muted" style="font-size:11px;">
                Total active matching: <strong><?= $totalFiltered ?></strong>
            </div>
            <?php if ($totalPages > 1): ?>
                <nav aria-label="Engagements pagination">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= hab_reg_e(hab_reg_page_url($currentPage - 1, $perPage, $searchQuery, $statusFilter, $yearFilter)) ?>">Prev</a>
                        </li>
                        <?php
                        $startPg = max(1, $currentPage - 2);
                        $endPg = min($totalPages, $currentPage + 2);
                        for ($p = $startPg; $p <= $endPg; $p++):
                        ?>
                            <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                                <a class="page-link" href="<?= hab_reg_e(hab_reg_page_url($p, $perPage, $searchQuery, $statusFilter, $yearFilter)) ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= hab_reg_e(hab_reg_page_url($currentPage + 1, $perPage, $searchQuery, $statusFilter, $yearFilter)) ?>">Next</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>