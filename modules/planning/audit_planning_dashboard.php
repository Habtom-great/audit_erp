
<?php
/**
 * ============================================================
 * HAB IT Solutions
 * File: modules/planning/audit_planning_dashboard.php
 * Purpose: Audit Planning Register and Monitoring Dashboard.

 * ============================================================
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

function getTableCols(PDO $db, string $tbl): array {
    $out = [];
    try {
        foreach ($db->query("SHOW COLUMNS FROM `{$tbl}`")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (!empty($r['Field'])) { $out[strtolower((string)$r['Field'])] = (string)$r['Field']; }
        }
    } catch (Throwable $e) { error_log("KG col check ({$tbl}): " . $e->getMessage()); }
    return $out;
}
function pickCol(array $cols, array $cands): ?string {
    foreach ($cands as $c) { if (isset($cols[strtolower($c)])) return $cols[strtolower($c)]; }
    return null;
}

$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$allowedStatuses = ['Draft', 'Approved', 'In Progress', 'Completed'];
if (!in_array($statusFilter, $allowedStatuses, true)) { $statusFilter = ''; }

$notice = '';
if (($_GET['error'] ?? '') === 'invalid_engagement') { $notice = 'Select a valid engagement before creating an audit plan.'; }
elseif (isset($_GET['notfound'])) { $notice = 'The selected engagement could not be found.'; }

$plans = [];
$database_error = false;
try {
    $engCols = getTableCols($conn, 'audit_engagements');
    $cliCols = getTableCols($conn, 'clients');
    $engRefCol = pickCol($engCols, ['engagement_ref', 'ref_code', 'engagement_code']);
    $tinCol = pickCol($cliCols, ['tin_no', 'tin_number', 'tin', 'tax_id', 'tax_number']);
    $cliNameCol = pickCol($cliCols, ['company_name', 'client_name', 'name']) ?? 'company_name';

    $refSelect = $engRefCol ? "ae.`{$engRefCol}` AS engagement_ref" : "NULL AS engagement_ref";
    $tinSelect = $tinCol ? "c.`{$tinCol}` AS client_tin" : "NULL AS client_tin";

    $sql = "SELECT ap.plan_id, ap.plan_title, ap.objectives, ap.scope, ap.procedures, ap.planned_date, ap.status,
                   ae.engagement_id, {$refSelect}, ae.engagement_title, ae.audit_year,
                   c.`{$cliNameCol}` AS company_name, {$tinSelect}
            FROM audit_plans ap
            LEFT JOIN audit_engagements ae ON ap.engagement_id = ae.engagement_id
            LEFT JOIN clients c ON ae.client_id = c.client_id
            WHERE 1=1";
    $params = [];
    if ($search !== '') {
        $conds = [
            "ap.plan_title LIKE ?",
            "ae.engagement_title LIKE ?",
            "CAST(ae.engagement_id AS CHAR) LIKE ?",
            "CAST(ap.engagement_id AS CHAR) LIKE ?",
            "CAST(ae.audit_year AS CHAR) LIKE ?",
            "c.`{$cliNameCol}` LIKE ?"
        ];
        $q = '%' . $search . '%';
        array_push($params, $q, $q, $q, $q, $q, $q);
        if ($engRefCol) { $conds[] = "ae.`{$engRefCol}` LIKE ?"; $params[] = $q; }
        if ($tinCol) { $conds[] = "c.`{$tinCol}` LIKE ?"; $params[] = $q; }
        $sql .= " AND (" . implode(" OR ", $conds) . ")";
    }
    if ($statusFilter !== '') { $sql .= " AND ap.status = ?"; $params[] = $statusFilter; }
    $sql .= " ORDER BY ap.planned_date DESC, ap.plan_id DESC";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $plans = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('KG Audit Planning Dashboard Error: ' . $e->getMessage());
    $database_error = true;
}

$totalPlans = count($plans);
$draftPlans = $approvedPlans = $progressPlans = $completedPlans = $overduePlans = 0;
$today = date('Y-m-d');
foreach ($plans as $plan) {
    $st = trim((string)($plan['status'] ?? ''));
    switch (strtolower($st)) {
        case 'draft': $draftPlans++; break;
        case 'approved': $approvedPlans++; break;
        case 'in progress': $progressPlans++; break;
        case 'completed': $completedPlans++; break;
    }
    $dt = (string)($plan['planned_date'] ?? '');
    if ($dt !== '' && $dt < $today && strcasecmp($st, 'Completed') !== 0) { $overduePlans++; }
}

$perPageOptions = [10, 15, 25, 50];
$perPage = (int)($_GET['per_page'] ?? 15);
if (!in_array($perPage, $perPageOptions, true)) { $perPage = 15; }
$totalPages = max(1, (int)ceil($totalPlans / $perPage));
$page = min(max(1, (int)($_GET['page'] ?? 1)), $totalPages);
$offset = ($page - 1) * $perPage;
$pagePlans = array_slice($plans, $offset, $perPage);
$showingFrom = $totalPlans > 0 ? $offset + 1 : 0;
$showingTo = $offset + count($pagePlans);

function planPageUrl(int $p, string $s, string $st, int $pp): string {
    $q = ['page' => $p, 'per_page' => $pp];
    if ($s !== '') { $q['search'] = $s; }
    if ($st !== '') { $q['status'] = $st; }
    return 'audit_planning_dashboard.php?' . http_build_query($q);
}

$pageTitle = 'Audit Planning Register';
require_once __DIR__ . '/../../includes/header-1.php';
?>
<style>
.pl-main{flex:1 1 0!important;width:auto!important;max-width:none!important;min-width:0!important;margin:0!important;padding:0!important}
.pl-page{background:#f4f6f9;min-height:100vh;padding:10px 12px 18px;color:#2b3a50;font-size:12px}
.pl-wrap{max-width:1600px;margin:0 auto}
.pl-top{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:6px;margin-bottom:8px}
.pl-top h1{font-size:16px;font-weight:700;color:#0f1f38;margin:0}
.pl-sub{color:#5a6a82;font-size:11px}
.pl-page .btn{font-size:11.5px;padding:.2rem .55rem}
.pl-page .btn-main{background:#0f1f38;border-color:#0f1f38;color:#fff}.pl-page .btn-main:hover{background:#1b2f4f;border-color:#1b2f4f;color:#fff}
.pl-page .form-control,.pl-page .form-select{font-size:11.5px;padding:.2rem .45rem}
.pl-kpis{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:6px;margin-bottom:8px}
.pl-kpi{background:#fff;border:1px solid #dde3ec;border-top:2px solid #0f1f38;border-radius:4px;padding:5px 9px}
.pl-kpi span{display:block;color:#5a6a82;font-size:10.5px;font-weight:500}
.pl-kpi b{display:block;font-size:16px;line-height:1.15;font-weight:700}
.pl-kpi.k-draft b{color:#b7791f}.pl-kpi.k-approved b,.pl-kpi.k-done b{color:#198754}.pl-kpi.k-progress b{color:#0d6efd}.pl-kpi.k-total b{color:#0f1f38}
.pl-page .alert{padding:5px 10px;margin-bottom:8px;font-size:11.5px}
.pl-filter{background:#fff;border:1px solid #dde3ec;border-radius:4px;padding:6px 10px;margin-bottom:8px}
.pl-card{background:#fff;border:1px solid #dde3ec;border-top:2px solid #0f1f38;border-radius:4px;margin-bottom:6px}
.pl-card-head{display:flex;justify-content:space-between;align-items:center;padding:6px 10px;border-bottom:1px solid #dde3ec;font-weight:700;color:#0f1f38;font-size:12px}
.pl-table{margin:0;font-size:11.5px}
.pl-table th,.pl-table td{white-space:nowrap}
.pl-table th{font-weight:700;font-size:11px;background:#f3f6fa;padding:5px 8px;border-bottom:1px solid #dde3ec}
.pl-table td{padding:4px 8px;vertical-align:middle}
.pl-table .badge{font-size:10.5px;font-weight:600}
.pl-overdue{display:inline-block;margin-left:4px;padding:0 5px;border-radius:8px;background:#fde2e2;color:#8f1d1d;font-weight:700;font-size:10px;line-height:1.35}
.pl-foot{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:6px;padding:6px 10px;border-top:1px solid #dde3ec;font-size:11.5px;color:#5a6a82}
.pl-foot select,.pl-foot input.pl-jump{border:1px solid #dde3ec;border-radius:5px;padding:1px 5px;font-size:11.5px}
.pl-foot input.pl-jump{width:46px;text-align:center;color:#0f1f38}
.pl-pager{display:flex;align-items:center;gap:3px;flex-wrap:wrap}
.pl-pager a,.pl-pager span.pg{min-width:26px;padding:2px 7px;text-align:center;border:1px solid #dde3ec;border-radius:5px;background:#fff;color:#0f1f38;text-decoration:none;font-weight:600;font-size:11px}
.pl-pager a:hover{background:#eef3f8}.pl-pager .pg.on{background:#0f1f38;border-color:#0f1f38;color:#fff}.pl-pager .pg.off{opacity:.45;pointer-events:none}.pl-pager .gap{padding:2px 3px;border:0;background:none}
@media (max-width:900px){.pl-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media (max-width:575px){.pl-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.pl-page .page-actions{width:100%}.pl-page .page-actions a{flex:1}}
</style>

<div class="container-fluid">
    <div class="row">
        <?php require_once __DIR__ . '/../../includes/sidebar-1.php'; ?>
        <main class="pl-main content"><div class="pl-page"><div class="pl-wrap">
            <div class="pl-top">
                <div>
                    <h1><i class="bi bi-calendar-check text-primary me-1"></i>Audit planning dashboard</h1>
                    <span class="pl-sub">Monitor audit plans, objectives, scope, procedures and scheduled dates.</span>
                </div>
                <div class="d-flex gap-1 page-actions">
                    <a href="create_plan.php" class="btn btn-main"><i class="bi bi-plus-lg me-1"></i>Create new plan</a>
                </div>
            </div>

            <?php if ($notice !== ''): ?>
                <div class="alert alert-warning" role="alert"><i class="bi bi-info-circle me-1"></i><?= h($notice) ?></div>
            <?php endif; ?>

            <?php if ($database_error): ?>
                <div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle me-1"></i>Unable to load audit planning records. Verify database tables and relationships.</div>
            <?php else: ?>
                <div class="pl-kpis">
                    <div class="pl-kpi k-total"><span>Total plans</span><b><?= $totalPlans ?></b></div>
                    <div class="pl-kpi k-draft"><span>Draft</span><b><?= $draftPlans ?></b></div>
                    <div class="pl-kpi k-approved"><span>Approved</span><b><?= $approvedPlans ?></b></div>
                    <div class="pl-kpi k-progress"><span>In progress</span><b><?= $progressPlans ?></b></div>
                    <div class="pl-kpi k-done"><span>Completed</span><b><?= $completedPlans ?></b></div>
                </div>

                <?php if ($overduePlans > 0): ?>
                    <div class="alert alert-warning d-flex align-items-center" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>
                        <div><strong><?= $overduePlans ?> overdue audit plan(s)</strong> identified. Review scheduled dates and status.</div>
                    </div>
                <?php endif; ?>

                <div class="pl-filter">
                    <form method="GET" action="audit_planning_dashboard.php">
                        <div class="row g-1 align-items-center">
                            <div class="col-md-7">
                                <input type="search" name="search" class="form-control" placeholder="Search company name, engagement ID/ref, TIN no., year or plan..." value="<?= h($search) ?>" aria-label="Search audit plans">
                            </div>
                            <div class="col-md-3">
                                <select name="status" class="form-select" aria-label="Filter by status">
                                    <option value="">All statuses</option>
                                    <?php foreach ($allowedStatuses as $opt): ?>
                                        <option value="<?= h($opt) ?>" <?= $statusFilter === $opt ? 'selected' : '' ?>><?= h($opt) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2 d-flex gap-1">
                                <button type="submit" class="btn btn-main flex-grow-1"><i class="bi bi-search me-1"></i>Search</button>
                                <?php if ($search !== '' || $statusFilter !== ''): ?>
                                    <a href="audit_planning_dashboard.php" class="btn btn-outline-secondary" title="Clear filters" aria-label="Clear filters"><i class="bi bi-x-lg"></i></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="pl-card">
                    <div class="pl-card-head">
                        <span><i class="bi bi-list-check text-primary me-1"></i>Registered audit plans</span>
                        <span class="badge bg-secondary"><?= $totalPlans ?> record(s)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle pl-table">
                            <thead>
                                <tr>
                                    <th class="ps-2">No.</th>
                                    <th>Company</th>
                                    <th>TIN No.</th>
                                    <th>Eng. ID / Ref</th>
                                    <th>Engagement</th>
                                    <th>Year</th>
                                    <th>Plan title</th>
                                    <th>Planned date</th>
                                    <th>Status</th>
                                    <th class="text-end pe-2">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($pagePlans): ?>
                                    <?php foreach ($pagePlans as $idx => $row): ?>
                                        <?php
                                        $st = trim((string)($row['status'] ?? 'Draft'));
                                        $badge = match (strtolower($st)) {
                                            'draft' => 'warning text-dark',
                                            'approved', 'completed' => 'success',
                                            'in progress' => 'primary',
                                            default => 'secondary',
                                        };
                                        $dt = (string)($row['planned_date'] ?? '');
                                        $validDt = $dt !== '' && strtotime($dt) !== false;
                                        $isOverdue = ($validDt && $dt < $today && strcasecmp($st, 'Completed') !== 0);
                                        $engId = (int)($row['engagement_id'] ?? 0);
                                        $engRef = trim((string)($row['engagement_ref'] ?? ''));
                                        $engCode = $engRef !== '' ? $engRef : ($engId > 0 ? '#' . $engId : 'N/A');
                                        $tinVal = trim((string)($row['client_tin'] ?? ''));
                                        ?>
                                        <tr>
                                            <td class="ps-2 fw-semibold"><?= $offset + $idx + 1 ?></td>
                                            <td class="fw-semibold"><?= h($row['company_name'] ?? 'Unassigned Client') ?></td>
                                            <td><?= h($tinVal !== '' ? $tinVal : 'N/A') ?></td>
                                            <td><?= h($engCode) ?></td>
                                            <td><?= h($row['engagement_title'] ?? 'No Engagement') ?></td>
                                            <td><?= h($row['audit_year'] ?? 'N/A') ?></td>
                                            <td><strong><?= h($row['plan_title'] ?? 'Untitled Plan') ?></strong></td>
                                            <td>
                                                <?php if ($validDt): ?>
                                                    <?= h(date('d M Y', strtotime($dt))) ?><?php if ($isOverdue): ?><span class="pl-overdue">Overdue</span><?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">Not scheduled</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="badge bg-<?= h($badge) ?>"><?= h($st !== '' ? $st : 'Draft') ?></span></td>
                                            <td class="text-end pe-2">
                                                <a href="view_plan.php?plan_id=<?= (int)$row['plan_id'] ?>" class="btn btn-outline-primary btn-sm py-0 px-1.5"><i class="bi bi-eye me-1"></i>View details</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="10" class="text-center text-muted py-3"><i class="bi bi-clipboard-x fs-5 d-block mb-1"></i>No audit plans found matching your criteria.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="pl-foot">
                        <div>
                            Showing <?= $showingFrom ?>&ndash;<?= $showingTo ?> of <?= $totalPlans ?> (Page <?= $page ?> of <?= $totalPages ?>) &middot;
                            <form method="GET" action="audit_planning_dashboard.php" class="d-inline">
                                <?php if ($search !== ''): ?><input type="hidden" name="search" value="<?= h($search) ?>"><?php endif; ?>
                                <?php if ($statusFilter !== ''): ?><input type="hidden" name="status" value="<?= h($statusFilter) ?>"><?php endif; ?>
                                Rows
                                <select name="per_page" aria-label="Rows per page" onchange="this.form.submit()">
                                    <?php foreach ($perPageOptions as $opt): ?><option value="<?= $opt ?>" <?= $perPage === $opt ? 'selected' : '' ?>><?= $opt ?></option><?php endforeach; ?>
                                </select>
                            </form>
                        </div>

                        <?php if ($totalPages > 1): ?>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <nav class="pl-pager" aria-label="Audit plan pages">
                                    <?php if ($page > 1): ?><a href="<?= h(planPageUrl($page - 1, $search, $statusFilter, $perPage)) ?>">&laquo; Prev</a><?php else: ?><span class="pg off">&laquo; Prev</span><?php endif; ?>
                                    <?php
                                    $last = 0;
                                    for ($p = 1; $p <= $totalPages; $p++) {
                                        if ($p !== 1 && $p !== $totalPages && abs($p - $page) > 2) continue;
                                        if ($last && $p - $last > 1) echo '<span class="pg gap">&hellip;</span>';
                                        echo $p === $page ? '<span class="pg on" aria-current="page">' . $p . '</span>' : '<a href="' . h(planPageUrl($p, $search, $statusFilter, $perPage)) . '">' . $p . '</a>';
                                        $last = $p;
                                    }
                                    ?>
                                    <?php if ($page < $totalPages): ?><a href="<?= h(planPageUrl($page + 1, $search, $statusFilter, $perPage)) ?>">Next &raquo;</a><?php else: ?><span class="pg off">Next &raquo;</span><?php endif; ?>
                                </nav>
                                <form method="GET" action="audit_planning_dashboard.php" class="d-inline-flex align-items-center gap-1">
                                    <?php if ($search !== ''): ?><input type="hidden" name="search" value="<?= h($search) ?>"><?php endif; ?>
                                    <?php if ($statusFilter !== ''): ?><input type="hidden" name="status" value="<?= h($statusFilter) ?>"><?php endif; ?>
                                    <input type="hidden" name="per_page" value="<?= $perPage ?>">
                                    <span>Go</span>
                                    <input type="number" name="page" min="1" max="<?= $totalPages ?>" value="<?= $page ?>" class="pl-jump" aria-label="Go to page">
                                    <button type="submit" class="btn btn-outline-secondary btn-sm py-0 px-1.5">Go</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="pl-sub"><i class="bi bi-info-circle me-1"></i>Search matches company name, TIN number, engagement ID/reference, year, engagement title, and plan title.</div>
            <?php endif; ?>
        </div></div></main>
    </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>