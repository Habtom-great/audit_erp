<?php
declare(strict_types=1);

/**
 * HAB IT Solutions — Accounts Dashboard (Client Statement Status Register)
 * (modules/Financial_Statements/accounts_dashboard.php)
 */

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

const FS_FIRM     = 'HAB IT Solutions';
const FS_CURRENCY = 'ETB';

if (!function_exists('h')) {
    function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
}

function fs_dash_n(float $n): string
{
    if (abs($n) < 0.005) return '-';
    $s = number_format(abs($n), 2);
    return $n < 0 ? "($s)" : $s;
}

/**
 * Derives a clear, consistent statement lifecycle status for each engagement:
 * - Finalized   : Has TB lines, 0 unmapped accounts, at least 1 saved note, and balanced inline statement adjustments
 * - In Progress : Has TB lines or GL/adjustment/note activity, but still has unmapped accounts, no saved notes yet, or unbalanced inline adjustments
 * - Not Started : No TB lines, GL entries, adjustments, or saved notes recorded yet
 */
function fs_resolve_statement_status(
    int $tbCount,
    int $unmappedCount,
    int $glCount,
    int $adjCount,
    int $notesCount,
    bool $adjBalanced
): array {
    $hasActivity = ($tbCount > 0 || $glCount > 0 || $adjCount > 0 || $notesCount > 0);

    if (!$hasActivity) {
        return [
            'code'       => 'not_started',
            'label'      => 'Not Started',
            'badge_cls'  => 'bg-secondary-subtle text-secondary border border-secondary-subtle',
            'dot_cls'    => 'bg-secondary',
            'progress'   => 0,
            'bar_cls'    => 'bg-secondary',
            'next_step'  => 'Import Trial Balance',
        ];
    }

    if ($tbCount > 0 && $unmappedCount === 0 && $notesCount > 0 && $adjBalanced) {
        return [
            'code'       => 'finalized',
            'label'      => 'Finalized',
            'badge_cls'  => 'bg-success-subtle text-success border border-success-subtle',
            'dot_cls'    => 'bg-success',
            'progress'   => 100,
            'bar_cls'    => 'bg-success',
            'next_step'  => 'Review & Print Pack',
        ];
    }

    $mappedRatio = $tbCount > 0 ? (($tbCount - $unmappedCount) / $tbCount) : 0.0;
    $noteScore   = $notesCount > 0 ? 15.0 : 0.0;
    $adjScore    = $adjBalanced ? 10.0 : 0.0;
    $pct         = (int)max(15, min(90, round(($mappedRatio * 75.0) + $noteScore + $adjScore)));

    $nextStep = 'Map TB Captions';
    if ($unmappedCount === 0 && !$adjBalanced) {
        $nextStep = 'Balance Adjustments';
    } elseif ($unmappedCount === 0 && $notesCount === 0) {
        $nextStep = 'Complete Notes';
    } elseif ($unmappedCount === 0) {
        $nextStep = 'Finalize Statements';
    }

    return [
        'code'       => 'in_progress',
        'label'      => 'In Progress',
        'badge_cls'  => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
        'dot_cls'    => 'bg-warning',
        'progress'   => $pct,
        'bar_cls'    => 'bg-warning',
        'next_step'  => $nextStep,
    ];
}

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$csrf = (string)$_SESSION['csrf_token'];

$plans = [];
try {
    $stmt = $conn->query("
        SELECT ap.plan_id,
               ap.plan_title,
               ae.engagement_id,
               ae.engagement_title,
               ae.audit_year,
               c.client_id,
               c.company_name
        FROM audit_plans ap
        JOIN audit_engagements ae ON ap.engagement_id = ae.engagement_id
        JOIN clients c            ON ae.client_id = c.client_id
        WHERE COALESCE(ae.is_deleted, 0) = 0
        ORDER BY ae.audit_year DESC, c.company_name ASC, ap.plan_id DESC
    ");
    $plans = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('FS dashboard plans load: ' . $e->getMessage());
}

// Aggregate per-plan metrics across all engagements so every client's statement status is visible
$tbStatsByPlan = [];
try {
    $q = $conn->query("
        SELECT plan_id,
               COUNT(*) AS tb_cnt,
               SUM(CASE WHEN TRIM(COALESCE(caption_code, '')) = '' THEN 1 ELSE 0 END) AS unmapped_cnt,
               COALESCE(SUM(debit - credit), 0) AS net_cur,
               COALESCE(SUM(prior_debit - prior_credit), 0) AS net_pri
        FROM fs_tb_lines
        GROUP BY plan_id
    ");
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $tbStatsByPlan[(int)$r['plan_id']] = [
            'tb_count'       => (int)$r['tb_cnt'],
            'unmapped_count' => (int)$r['unmapped_cnt'],
            'net_cur'        => (float)$r['net_cur'],
            'net_pri'        => (float)$r['net_pri'],
        ];
    }
} catch (PDOException $e) {
    error_log('FS dashboard tb stats batch: ' . $e->getMessage());
}

$glCountByPlan = [];
try {
    $q = $conn->query("SELECT plan_id, COUNT(*) AS gl_cnt FROM fs_gl_entries GROUP BY plan_id");
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $glCountByPlan[(int)$r['plan_id']] = (int)$r['gl_cnt'];
    }
} catch (PDOException $e) {
    // Optional table
}

$adjStatsByPlan = [];
try {
    $q = $conn->query("
        SELECT plan_id,
               COUNT(*) AS adj_cnt,
               SUM(CASE WHEN COALESCE(is_posted, 0) = 1 THEN 1 ELSE 0 END) AS posted_cnt
        FROM fs_adjustments
        GROUP BY plan_id
    ");
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $adjStatsByPlan[(int)$r['plan_id']] = [
            'adj_count'    => (int)$r['adj_cnt'],
            'posted_count' => (int)$r['posted_cnt'],
        ];
    }
} catch (PDOException $e) {
    error_log('FS dashboard adj stats batch: ' . $e->getMessage());
}

$stmtAdjByPlan = [];
try {
    $q = $conn->query("
        SELECT plan_id,
               COALESCE(SUM(adj_debit), 0) AS dr_sum,
               COALESCE(SUM(adj_credit), 0) AS cr_sum
        FROM fs_stmt_adjustments
        GROUP BY plan_id
    ");
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $stmtAdjByPlan[(int)$r['plan_id']] = [
            'dr' => (float)$r['dr_sum'],
            'cr' => (float)$r['cr_sum'],
        ];
    }
} catch (PDOException $e) {
    // Optional table
}

$notesCountByPlan = [];
try {
    $q = $conn->query("SELECT plan_id, COUNT(*) AS notes_cnt FROM fs_notes GROUP BY plan_id");
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $notesCountByPlan[(int)$r['plan_id']] = (int)$r['notes_cnt'];
    }
} catch (PDOException $e) {
    // Optional table
}

$rows = [];
$countsByStatus = [
    'all'         => 0,
    'finalized'   => 0,
    'in_progress' => 0,
    'not_started' => 0,
];

foreach ($plans as $pl) {
    $pid       = (int)$pl['plan_id'];
    $tbS       = $tbStatsByPlan[$pid] ?? ['tb_count' => 0, 'unmapped_count' => 0, 'net_cur' => 0.0, 'net_pri' => 0.0];
    $glCnt     = $glCountByPlan[$pid] ?? 0;
    $adjS      = $adjStatsByPlan[$pid] ?? ['adj_count' => 0, 'posted_count' => 0];
    $saS       = $stmtAdjByPlan[$pid] ?? ['dr' => 0.0, 'cr' => 0.0];
    $notesCnt  = $notesCountByPlan[$pid] ?? 0;

    $adjDiff     = round($saS['dr'] - $saS['cr'], 2);
    $adjBalanced = abs($adjDiff) < 0.005;

    $status = fs_resolve_statement_status(
        $tbS['tb_count'],
        $tbS['unmapped_count'],
        $glCnt,
        $adjS['adj_count'],
        $notesCnt,
        $adjBalanced
    );

    $countsByStatus['all']++;
    $countsByStatus[$status['code']]++;

    $rows[] = [
        'plan_id'          => $pid,
        'company_name'     => (string)$pl['company_name'],
        'engagement_title' => (string)$pl['engagement_title'],
        'plan_title'       => (string)($pl['plan_title'] ?? ''),
        'audit_year'       => (string)($pl['audit_year'] ?? '—'),
        'tb_count'         => $tbS['tb_count'],
        'unmapped_count'   => $tbS['unmapped_count'],
        'gl_count'         => $glCnt,
        'adj_count'        => $adjS['adj_count'],
        'posted_adj_count' => $adjS['posted_count'],
        'notes_count'      => $notesCnt,
        'stmt_adj_dr'      => $saS['dr'],
        'stmt_adj_cr'      => $saS['cr'],
        'adj_diff'         => $adjDiff,
        'adj_balanced'     => $adjBalanced,
        'status'           => $status,
    ];
}

$statusFilter = strtolower(trim((string)($_GET['status'] ?? 'all')));
if (!isset($countsByStatus[$statusFilter])) {
    $statusFilter = 'all';
}

$searchQuery = trim((string)($_GET['q'] ?? ''));
$filteredRows = array_values(array_filter($rows, static function (array $r) use ($statusFilter, $searchQuery): bool {
    if ($statusFilter !== 'all' && $r['status']['code'] !== $statusFilter) {
        return false;
    }
    if ($searchQuery !== '') {
        $hay = strtolower($r['company_name'] . ' ' . $r['engagement_title'] . ' ' . $r['audit_year'] . ' ' . $r['status']['label']);
        if (strpos($hay, strtolower($searchQuery)) === false) {
            return false;
        }
    }
    return true;
}));

$activePlanId = isset($_GET['plan_id']) && (int)$_GET['plan_id'] > 0
    ? (int)$_GET['plan_id']
    : (!empty($filteredRows) ? (int)$filteredRows[0]['plan_id'] : (!empty($rows) ? (int)$rows[0]['plan_id'] : (int)($_SESSION['fs_plan_id'] ?? 0)));

if ($activePlanId > 0) {
    $_SESSION['fs_plan_id'] = $activePlanId;
}

$pageTitle = 'Accounts Dashboard — ' . FS_FIRM;
if (is_file($hf = __DIR__ . '/../../includes/header-1.php')) require_once $hf;
if (is_file($sf = __DIR__ . '/../../includes/sidebar-1.php')) require_once $sf;
?>
<style>
.acct-kpi-card { border: 1px solid #e5e7eb; border-radius: 10px; transition: transform .15s ease, box-shadow .15s ease; }
.acct-kpi-card:hover { transform: translateY(-1px); box-shadow: 0 6px 18px rgba(15, 29, 49, 0.06); }
.acct-status-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
.acct-table th { font-size: 0.72rem; text-transform: uppercase; letter-spacing: .04em; color: #475569; background-color: #f8fafc; white-space: nowrap; }
.acct-table td { font-size: 0.8rem; vertical-align: middle; }
</style>

<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <div class="text-uppercase small fw-bold text-primary"><?= h(FS_FIRM) ?> &middot; Accounts &amp; Financial Reporting</div>
            <h4 class="fw-bold mb-0">Accounts Dashboard &amp; Client Statement Register</h4>
            <div class="small text-muted">
                Track financial statement readiness across every client engagement &mdash; <strong>Finalized</strong>, <strong>In Progress</strong>, and <strong>Not Started</strong> &middot; Currency: <strong><?= h(FS_CURRENCY) ?></strong>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="financial_statements.php?plan_id=<?= (int)$activePlanId ?>&tab=fs" class="btn btn-sm btn-primary">
                <i class="bi bi-file-earmark-spreadsheet me-1"></i>Financial Statements
            </a>
            <a href="notes_to_the_accounts.php?plan_id=<?= (int)$activePlanId ?>" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-card-text me-1"></i>Notes to the Accounts
            </a>
            <a href="accounts_workings.php?plan_id=<?= (int)$activePlanId ?>&tab=fs" class="btn btn-sm btn-outline-dark">
                <i class="bi bi-calculator me-1"></i>Workings
            </a>
        </div>
    </div>

    <!-- Status Summary Cards (Clickable Filters) -->
    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3">
            <a href="accounts_dashboard.php?status=all<?= $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '' ?>" class="text-decoration-none">
                <div class="card acct-kpi-card bg-white h-100 <?= $statusFilter === 'all' ? 'border-primary border-2' : '' ?>">
                    <div class="card-body py-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="text-muted small text-uppercase fw-semibold">Total Client Statements</span>
                            <i class="bi bi-building text-primary fs-5"></i>
                        </div>
                        <div class="fs-3 fw-bold text-dark mt-1"><?= (int)$countsByStatus['all'] ?></div>
                        <div class="small text-muted mt-1">All active audit engagements</div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-xl-3">
            <a href="accounts_dashboard.php?status=finalized<?= $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '' ?>" class="text-decoration-none">
                <div class="card acct-kpi-card bg-white h-100 <?= $statusFilter === 'finalized' ? 'border-success border-2' : '' ?>">
                    <div class="card-body py-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="text-success small text-uppercase fw-semibold">Finalized</span>
                            <span class="badge bg-success-subtle text-success rounded-pill">Ready</span>
                        </div>
                        <div class="fs-3 fw-bold text-success mt-1"><?= (int)$countsByStatus['finalized'] ?></div>
                        <div class="small text-muted mt-1">Mapped, notes saved &amp; balanced</div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-xl-3">
            <a href="accounts_dashboard.php?status=in_progress<?= $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '' ?>" class="text-decoration-none">
                <div class="card acct-kpi-card bg-white h-100 <?= $statusFilter === 'in_progress' ? 'border-warning border-2' : '' ?>">
                    <div class="card-body py-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="text-warning-emphasis small text-uppercase fw-semibold">In Progress</span>
                            <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill">Active Work</span>
                        </div>
                        <div class="fs-3 fw-bold text-warning-emphasis mt-1"><?= (int)$countsByStatus['in_progress'] ?></div>
                        <div class="small text-muted mt-1">Mapping, adjustments or notes pending</div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-xl-3">
            <a href="accounts_dashboard.php?status=not_started<?= $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '' ?>" class="text-decoration-none">
                <div class="card acct-kpi-card bg-white h-100 <?= $statusFilter === 'not_started' ? 'border-secondary border-2' : '' ?>">
                    <div class="card-body py-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="text-secondary small text-uppercase fw-semibold">Not Started</span>
                            <span class="badge bg-secondary-subtle text-secondary rounded-pill">Pending</span>
                        </div>
                        <div class="fs-3 fw-bold text-secondary mt-1"><?= (int)$countsByStatus['not_started'] ?></div>
                        <div class="small text-muted mt-1">Awaiting trial balance / data</div>
                    </div>
                </div>
            </a>
        </div>
    </div>

    <!-- Filter & Search Bar -->
    <form method="get" action="accounts_dashboard.php" class="card card-body py-2 px-3 mb-3 border-0 shadow-sm">
        <div class="row g-2 align-items-center">
            <div class="col-md-4">
                <label for="status_filter" class="form-label small fw-semibold mb-1">Statement Status</label>
                <select name="status" id="status_filter" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All Statuses (<?= (int)$countsByStatus['all'] ?>)</option>
                    <option value="finalized" <?= $statusFilter === 'finalized' ? 'selected' : '' ?>>Finalized (<?= (int)$countsByStatus['finalized'] ?>)</option>
                    <option value="in_progress" <?= $statusFilter === 'in_progress' ? 'selected' : '' ?>>In Progress (<?= (int)$countsByStatus['in_progress'] ?>)</option>
                    <option value="not_started" <?= $statusFilter === 'not_started' ? 'selected' : '' ?>>Not Started (<?= (int)$countsByStatus['not_started'] ?>)</option>
                </select>
            </div>
            <div class="col-md-5">
                <label for="client_search" class="form-label small fw-semibold mb-1">Search Client or Engagement</label>
                <input type="text" name="q" id="client_search" value="<?= h($searchQuery) ?>" placeholder="Filter by company name, engagement, or year..." class="form-control form-control-sm">
            </div>
            <div class="col-md-3 d-flex gap-2 align-self-end">
                <button type="submit" class="btn btn-sm btn-primary flex-grow-1">Apply Filter</button>
                <?php if ($statusFilter !== 'all' || $searchQuery !== ''): ?>
                    <a href="accounts_dashboard.php" class="btn btn-sm btn-outline-secondary">Reset</a>
                <?php endif; ?>
            </div>
        </div>
    </form>

    <!-- Client Statements Register Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-bold small text-uppercase text-dark">Client Financial Statements Status</span>
            <span class="small text-muted">Showing <strong><?= count($filteredRows) ?></strong> of <strong><?= count($rows) ?></strong> engagement(s)</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover acct-table mb-0">
                <thead>
                    <tr>
                        <th>Client</th>
                        <th>Engagement &amp; Year</th>
                        <th>Statement Status</th>
                        <th style="width:140px">Readiness</th>
                        <th class="text-end">TB / Unmapped</th>
                        <th class="text-end">Notes</th>
                        <th class="text-end">Adj. Balance</th>
                        <th>Next Action</th>
                        <th class="text-end">Open Module</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($filteredRows === []): ?>
                        <tr>
                            <td colspan="9" class="text-center py-4 text-muted">
                                No client statements match the selected filter.
                            </td>
                        </tr>
                    <?php endif; ?>

                    <?php foreach ($filteredRows as $row):
                        $pid = (int)$row['plan_id'];
                        $st  = $row['status'];
                    ?>
                        <tr>
                            <td>
                                <div class="fw-bold text-dark"><?= h($row['company_name']) ?></div>
                                <?php if ($row['plan_title'] !== ''): ?>
                                    <div class="small text-muted"><?= h($row['plan_title']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark"><?= h($row['engagement_title']) ?></div>
                                <div class="small text-muted">FY <?= h($row['audit_year']) ?></div>
                            </td>
                            <td>
                                <span class="badge rounded-pill px-2 py-1 d-inline-flex align-items-center gap-1 <?= h($st['badge_cls']) ?>">
                                    <span class="acct-status-dot <?= h($st['dot_cls']) ?>"></span>
                                    <?= h($st['label']) ?>
                                </span>
                            </td>
                            <td>
                                <div class="d-flex justify-content-between small mb-1">
                                    <span class="fw-semibold"><?= (int)$st['progress'] ?>%</span>
                                </div>
                                <div class="progress" style="height:6px;">
                                    <div class="progress-bar <?= h($st['bar_cls']) ?>" role="progressbar" style="width:<?= (int)$st['progress'] ?>%"></div>
                                </div>
                            </td>
                            <td class="text-end">
                                <span class="fw-semibold"><?= (int)$row['tb_count'] ?></span>
                                <?php if ($row['unmapped_count'] > 0): ?>
                                    <div class="small text-danger fw-semibold"><?= (int)$row['unmapped_count'] ?> unmapped</div>
                                <?php elseif ($row['tb_count'] > 0): ?>
                                    <div class="small text-success">0 unmapped</div>
                                <?php else: ?>
                                    <div class="small text-muted">—</div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <span class="fw-semibold"><?= (int)$row['notes_count'] ?></span>
                                <div class="small text-muted">saved</div>
                            </td>
                            <td class="text-end">
                                <?php if (abs($row['stmt_adj_dr']) < 0.005 && abs($row['stmt_adj_cr']) < 0.005): ?>
                                    <span class="text-muted small">No inline adj.</span>
                                <?php elseif ($row['adj_balanced']): ?>
                                    <span class="badge bg-success-subtle text-success">Balanced</span>
                                <?php else: ?>
                                    <span class="badge bg-danger-subtle text-danger">Diff <?= h(fs_dash_n(abs($row['adj_diff']))) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="small text-secondary fw-medium"><?= h($st['next_step']) ?></span>
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="btn-group btn-group-sm" role="group" aria-label="Open statement modules">
                                    <a href="financial_statements.php?plan_id=<?= $pid ?>&tab=fs" class="btn btn-outline-primary">Statements</a>
                                    <a href="notes_to_the_accounts.php?plan_id=<?= $pid ?>" class="btn btn-outline-secondary">Notes</a>
                                    <a href="accounts_workings.php?plan_id=<?= $pid ?>&tab=fs" class="btn btn-outline-dark">Workings</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
if (is_file($ft = __DIR__ . '/../../includes/footer-1.php')) require_once $ft;