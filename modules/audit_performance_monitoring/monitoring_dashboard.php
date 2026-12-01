<?php
declare(strict_types=1);

/**
 * ============================================================================
 * KG CERTIFIED AUDIT FIRM
 * MASTER ENGAGEMENT MONITORING & ISQM 1 DASHBOARD
 * ============================================================================
 */

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

if (!isset($conn) || !($conn instanceof PDO)) {
    http_response_code(500);
    exit('Database connection is unavailable.');
}

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

if (!function_exists('h')) {
    function h(mixed $value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$buildCreateMonitoringPageUrl = static function (int $clientId = 0, int $planId = 0): string {
    $params = [];
    if ($clientId > 0) {
        $params['client_id'] = $clientId;
    }
    if ($planId > 0) {
        $params['plan_id'] = $planId;
    }
    return 'create_monitoring.php' . ($params !== [] ? '?' . http_build_query($params) : '');
};

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$csrf = (string)$_SESSION['csrf_token'];

$selectedClientId = filter_input(INPUT_GET, 'client_id', FILTER_VALIDATE_INT) ?: 0;
$selectedPlanId = filter_input(INPUT_GET, 'plan_id', FILTER_VALIDATE_INT) ?: 0;
$statusFilter = trim((string)($_GET['status'] ?? 'all'));
$searchFilter = trim((string)($_GET['q'] ?? ''));

$errors = [];
$success = isset($_GET['deleted']) ? 'Engagement monitoring scorecards deleted for the selected audit plan.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'delete_monitoring') {
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
            throw new RuntimeException('Session validation failed. Please refresh and try again.');
        }

        $deletePlanId = filter_input(INPUT_POST, 'plan_id', FILTER_VALIDATE_INT) ?: 0;
        if ($deletePlanId <= 0) {
            throw new InvalidArgumentException('Invalid audit plan ID selected for deletion.');
        }

        $conn->beginTransaction();
        $delStmt = $conn->prepare('DELETE FROM audit_performance_scorecards WHERE plan_id = :plan_id');
        $delStmt->execute([':plan_id' => $deletePlanId]);
        $conn->commit();

        header('Location: monitoring_dashboard.php?deleted=1');
        exit;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('KG Delete Monitoring Error: ' . $e->getMessage());
        $errors[] = 'Unable to delete engagement monitoring records.';
    }
}

$stats = [
    'total_clients' => 0,
    'total_engagements' => 0,
    'monitored_companies' => 0,
    'filed_scorecards' => 0,
    'critical_failures' => 0,
    'satisfactory_count' => 0,
    'needs_improvement' => 0,
];

$companyMonitoring = [];
$unmonitoredOptions = [];
$recentFiles = [];
$createMonitoringUrl = $buildCreateMonitoringPageUrl($selectedClientId, $selectedPlanId);

try {
    $stats['total_clients'] = (int)$conn->query(
        'SELECT COUNT(*) FROM clients'
    )->fetchColumn();

    try {
        $stats['total_engagements'] = (int)$conn->query(
            'SELECT COUNT(*) FROM audit_engagements WHERE COALESCE(is_deleted, 0) = 0'
        )->fetchColumn();
    } catch (PDOException) {
        $stats['total_engagements'] = (int)$conn->query(
            'SELECT COUNT(*) FROM audit_engagements'
        )->fetchColumn();
    }

    $stats['filed_scorecards'] = (int)$conn->query(
        'SELECT COUNT(DISTINCT plan_id) FROM audit_performance_scorecards'
    )->fetchColumn();

    $stats['critical_failures'] = (int)$conn->query(
        "SELECT COUNT(*) FROM audit_performance_scorecards WHERE critical_failure = 'Yes'"
    )->fetchColumn();

    $stats['satisfactory_count'] = (int)$conn->query(
        "SELECT COUNT(*) FROM audit_performance_scorecards WHERE performance_rating = 'Satisfactory'"
    )->fetchColumn();

    $stats['needs_improvement'] = (int)$conn->query(
        "SELECT COUNT(*) FROM audit_performance_scorecards WHERE performance_rating IN ('Needs Improvement', 'Critical Risk')"
    )->fetchColumn();

    // Active audit plans without monitoring scorecards yet
    $unmonitoredStmt = $conn->query("
        SELECT
            ap.plan_id,
            ap.plan_title,
            ae.engagement_id,
            ae.engagement_title,
            ae.audit_year,
            c.client_id,
            c.company_name
        FROM audit_plans ap
        INNER JOIN audit_engagements ae
            ON ap.engagement_id = ae.engagement_id
           AND COALESCE(ae.is_deleted, 0) = 0
        INNER JOIN clients c
            ON ae.client_id = c.client_id
        LEFT JOIN audit_performance_scorecards aps
            ON aps.plan_id = ap.plan_id
        GROUP BY ap.plan_id, ap.plan_title, ae.engagement_id, ae.engagement_title, ae.audit_year, c.client_id, c.company_name
        HAVING COUNT(aps.scorecard_id) = 0
        ORDER BY c.company_name ASC, ap.plan_id DESC
    ");
    $unmonitoredOptions = $unmonitoredStmt->fetchAll();

    // Registered companies and monitoring completion status
    $companyStmt = $conn->query("
        SELECT
            c.client_id,
            c.company_name,
            COUNT(DISTINCT ae.engagement_id) AS engagement_count,
            COUNT(DISTINCT ap.plan_id) AS plan_count,
            COUNT(DISTINCT CASE WHEN aps.scorecard_id IS NOT NULL THEN ap.plan_id END) AS monitored_plan_count,
            COUNT(aps.scorecard_id) AS scorecards_filled,
            SUM(CASE WHEN aps.critical_failure = 'Yes' THEN 1 ELSE 0 END) AS critical_count,
            COALESCE(SUM(aps.actual_score), 0) AS total_actual,
            COALESCE(SUM(aps.max_score), 0) AS total_max,
            MAX(ap.plan_id) AS latest_plan_id,
            MIN(CASE WHEN aps.scorecard_id IS NULL THEN ap.plan_id END) AS first_unmonitored_plan_id
        FROM clients c
        LEFT JOIN audit_engagements ae
            ON ae.client_id = c.client_id
           AND COALESCE(ae.is_deleted, 0) = 0
        LEFT JOIN audit_plans ap
            ON ap.engagement_id = ae.engagement_id
        LEFT JOIN audit_performance_scorecards aps
            ON aps.plan_id = ap.plan_id
        GROUP BY c.client_id, c.company_name
        ORDER BY
            (COUNT(aps.scorecard_id) = 0) DESC,
            c.company_name ASC
    ");
    $companyMonitoring = $companyStmt->fetchAll();

    foreach ($companyMonitoring as $row) {
        if ((int)$row['scorecards_filled'] > 0) {
            $stats['monitored_companies']++;
        }
    }

    // Resolve target URL for selected company/plan without existing monitoring
    $targetPlanId = 0;
    if ($selectedPlanId > 0) {
        foreach ($unmonitoredOptions as $opt) {
            if ((int)$opt['plan_id'] === $selectedPlanId) {
                $targetPlanId = $selectedPlanId;
                $selectedClientId = (int)$opt['client_id'];
                break;
            }
        }
    }
    if ($targetPlanId <= 0 && $selectedClientId > 0) {
        foreach ($unmonitoredOptions as $opt) {
            if ((int)$opt['client_id'] === $selectedClientId) {
                $targetPlanId = (int)$opt['plan_id'];
                $selectedPlanId = $targetPlanId;
                break;
            }
        }
    }
    if ($targetPlanId <= 0 && $unmonitoredOptions !== []) {
        $targetPlanId = (int)$unmonitoredOptions[0]['plan_id'];
        $selectedPlanId = $targetPlanId;
        $selectedClientId = (int)$unmonitoredOptions[0]['client_id'];
    }

    $createMonitoringUrl = $buildCreateMonitoringPageUrl($selectedClientId, $targetPlanId);

    // Recently filed engagement monitoring files
    $recentStmt = $conn->query("
        SELECT
            ap.plan_id,
            ap.plan_title,
            ae.engagement_title,
            ae.audit_year,
            c.client_id,
            c.company_name,
            COUNT(aps.scorecard_id) AS form_count,
            COALESCE(SUM(aps.actual_score), 0) AS total_actual,
            COALESCE(SUM(aps.max_score), 0) AS total_max,
            SUM(CASE WHEN aps.critical_failure = 'Yes' THEN 1 ELSE 0 END) AS critical_count
        FROM audit_plans ap
        INNER JOIN audit_engagements ae
            ON ap.engagement_id = ae.engagement_id
           AND COALESCE(ae.is_deleted, 0) = 0
        INNER JOIN clients c
            ON ae.client_id = c.client_id
        LEFT JOIN audit_performance_scorecards aps
            ON aps.plan_id = ap.plan_id
        GROUP BY ap.plan_id, ap.plan_title, ae.engagement_title, ae.audit_year, c.client_id, c.company_name
        ORDER BY ap.plan_id DESC
        LIMIT 10
    ");
    $recentFiles = $recentStmt->fetchAll();
} catch (Throwable $e) {
    error_log('KG Monitoring Dashboard Error: ' . $e->getMessage());
    $errors[] = 'Unable to load complete monitoring metrics. Please verify database tables and error logs.';
}

$filteredCompanies = array_values(array_filter($companyMonitoring, static function (array $comp) use ($statusFilter, $searchFilter): bool {
    $name = (string)($comp['company_name'] ?? '');
    if ($searchFilter !== '' && stripos($name, $searchFilter) === false) {
        return false;
    }

    $planCount = (int)$comp['plan_count'];
    $filledCount = (int)$comp['scorecards_filled'];
    $monitoredPlans = (int)$comp['monitored_plan_count'];

    if ($filledCount === 0) {
        $rowStatus = 'not_filled';
    } elseif ($planCount > 0 && $monitoredPlans >= $planCount) {
        $rowStatus = 'completed';
    } else {
        $rowStatus = 'partial';
    }

    return match ($statusFilter) {
        'completed' => $rowStatus === 'completed',
        'partial' => $rowStatus === 'partial',
        'not_filled' => $rowStatus === 'not_filled',
        default => true,
    };
}));

$ratedTotal = $stats['satisfactory_count'] + $stats['needs_improvement'];
$satPct = $ratedTotal > 0 ? round(($stats['satisfactory_count'] / $ratedTotal) * 100, 1) : 0.0;
$impPct = $ratedTotal > 0 ? round(($stats['needs_improvement'] / $ratedTotal) * 100, 1) : 0.0;
$companyCoveragePct = $stats['total_clients'] > 0
    ? round(($stats['monitored_companies'] / $stats['total_clients']) * 100, 1)
    : 0.0;

$pageTitle = 'Master Engagement Monitoring Dashboard - KG Certified Audit Firm';
if (is_file($hf = __DIR__ . '/../../includes/header-1.php')) {
    require_once $hf;
}
if (is_file($sf = __DIR__ . '/../../includes/sidebar-1.php')) {
    require_once $sf;
}
?>

<style>
.kg-mon-wrap{flex:1;min-width:0;padding:18px 22px;background:#f8fafc;color:#0f172a;font-size:13px}
.kg-mon-head{display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px;margin-bottom:16px}
.kg-mon-card{background:#fff;border:1px solid #e2e8f0;border-radius:10px;box-shadow:0 2px 8px rgba(15,23,42,.03)}
.kg-kpi{padding:14px 16px;border-left:4px solid #0f172a;height:100%}
.kg-kpi-label{font-size:11.5px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:.4px}
.kg-kpi-val{font-size:24px;font-weight:700;line-height:1.2;margin:4px 0 2px}
.kg-kpi-sub{font-size:11.5px;color:#64748b}
.kg-card-hdr{padding:11px 16px;border-bottom:1px solid #eef2f6;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;background:#fff;border-radius:10px 10px 0 0}
.kg-card-hdr h6{margin:0;font-size:13.5px;font-weight:700;color:#0f172a}
.kg-badge-done{background:#dcfce7;color:#166534;border:1px solid #bbf7d0;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600}
.kg-badge-pending{background:#fef3c7;color:#92400e;border:1px solid #fde68a;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600}
.kg-badge-none{background:#f1f5f9;color:#475569;border:1px solid #e2e8f0;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600}
@media print{.no-print,.kg-sidebar{display:none!important}.kg-mon-wrap{padding:0;background:#fff}}
</style>

<div class="kg-mon-wrap">
    <!-- Header & Quick Launch -->
    <div class="kg-mon-head">
        <div>
            <div class="text-uppercase small fw-bold text-primary">KG Certified Audit Firm &middot; ISQM 1 / ISQM 2 / ISA 220</div>
            <h4 class="fw-bold mb-1"><i class="bi bi-clipboard2-data text-primary me-2"></i>Master Engagement Monitoring Dashboard</h4>
            <p class="text-muted small mb-0">Client-level quality coverage and plan-level monitoring scorecard readiness across Forms B1 to I3.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap align-items-center no-print">
            <a href="<?= h($createMonitoringUrl) ?>" class="btn btn-sm btn-primary text-nowrap"><i class="bi bi-plus-circle me-1"></i> Create Monitoring</a>
            <a href="engagement_monitoring.php" class="btn btn-sm btn-outline-primary"><i class="bi bi-folder2-open me-1"></i> Register</a>
            <a href="../planning/audit_planning_dashboard.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-calendar-check me-1"></i> Audit Planning</a>
            <button type="button" onclick="window.print();" class="btn btn-sm btn-outline-dark"><i class="bi bi-printer me-1"></i> Print</button>
        </div>
    </div>

    <?php foreach ($errors as $err): ?>
        <div class="alert alert-danger py-2"><?= h($err) ?></div>
    <?php endforeach; ?>
    <?php if ($success !== ''): ?>
        <div class="alert alert-success py-2"><?= h($success) ?></div>
    <?php endif; ?>

    <!-- Top KPI Cards -->
    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3">
            <div class="kg-mon-card kg-kpi" style="border-left-color:#1d4ed8">
                <div class="kg-kpi-label">Registered Companies</div>
                <div class="kg-kpi-val text-primary"><?= $stats['total_clients'] ?></div>
                <div class="kg-kpi-sub"><?= $stats['monitored_companies'] ?> monitored (<?= $companyCoveragePct ?>% coverage)</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="kg-mon-card kg-kpi" style="border-left-color:#0284c7">
                <div class="kg-kpi-label">Active Audit Engagements</div>
                <div class="kg-kpi-val text-info"><?= $stats['total_engagements'] ?></div>
                <div class="kg-kpi-sub"><?= count($unmonitoredOptions) ?> unmonitored plan(s) pending</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="kg-mon-card kg-kpi" style="border-left-color:#16a34a">
                <div class="kg-kpi-label">Satisfactory Forms</div>
                <div class="kg-kpi-val text-success"><?= $stats['satisfactory_count'] ?></div>
                <div class="kg-kpi-sub"><?= $satPct ?>% of rated scorecards</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="kg-mon-card kg-kpi" style="border-left-color:#dc2626">
                <div class="kg-kpi-label">Critical Failures Flagged</div>
                <div class="kg-kpi-val text-danger"><?= $stats['critical_failures'] ?></div>
                <div class="kg-kpi-sub"><?= $stats['needs_improvement'] ?> needs improvement / critical risk</div>
            </div>
        </div>
    </div>

    <!-- Section 1: Registered Companies & Monitoring Completion (Entity Coverage View) -->
    <div class="kg-mon-card mb-3">
        <div class="kg-card-hdr">
            <div>
                <h6><i class="bi bi-buildings text-primary me-2"></i>Registered Companies &amp; Monitoring Completion</h6>
                <div class="text-muted small">Entity-level rollup: engagements, audit plans, total scorecards filled, achievement %, and completion status.</div>
            </div>
            <form method="get" action="monitoring_dashboard.php" class="d-flex gap-2 flex-wrap align-items-center no-print">
                <input type="text" name="q" value="<?= h($searchFilter) ?>" class="form-control form-control-sm" style="width:190px" placeholder="Filter company...">
                <select name="status" class="form-select form-select-sm" style="width:155px" onchange="this.form.submit()">
                    <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>Completed</option>
                    <option value="partial" <?= $statusFilter === 'partial' ? 'selected' : '' ?>>Partially Filled</option>
                    <option value="not_filled" <?= $statusFilter === 'not_filled' ? 'selected' : '' ?>>Not Yet Filled</option>
                </select>
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Registered Company</th>
                        <th class="text-center">Engagements</th>
                        <th class="text-center">Audit Plans</th>
                        <th class="text-center">Scorecards Filled</th>
                        <th class="text-center">Score Achievement</th>
                        <th>Monitoring Status</th>
                        <th class="text-end no-print">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($filteredCompanies !== []): ?>
                        <?php foreach ($filteredCompanies as $comp):
                            $compId = (int)$comp['client_id'];
                            $engCount = (int)$comp['engagement_count'];
                            $planCount = (int)$comp['plan_count'];
                            $filledCount = (int)$comp['scorecards_filled'];
                            $monitoredPlans = (int)$comp['monitored_plan_count'];
                            $critCount = (int)$comp['critical_count'];
                            $cMax = (float)$comp['total_max'];
                            $cAct = (float)$comp['total_actual'];
                            $cPct = $cMax > 0 ? round(($cAct / $cMax) * 100, 1) : 0.0;
                            $latestPlanId = (int)($comp['latest_plan_id'] ?? 0);
                            $firstUnmonitoredPlanId = (int)($comp['first_unmonitored_plan_id'] ?? 0);

                            $isNotYetFilled = ($filledCount === 0);
                            if ($isNotYetFilled) {
                                $statusBadge = '<span class="kg-badge-none">Not Yet Filled</span>';
                                $rowCreateUrl = $buildCreateMonitoringPageUrl($compId, $firstUnmonitoredPlanId);
                            } elseif ($planCount > 0 && $monitoredPlans >= $planCount) {
                                $statusBadge = '<span class="kg-badge-done">Completed</span>';
                                $rowCreateUrl = '';
                            } else {
                                $statusBadge = '<span class="kg-badge-pending">Partially Filled</span>';
                                $rowCreateUrl = $firstUnmonitoredPlanId > 0 ? $buildCreateMonitoringPageUrl($compId, $firstUnmonitoredPlanId) : '';
                            }
                        ?>
                            <tr>
                                <td>
                                    <strong><?= h($comp['company_name']) ?></strong>
                                    <?php if ($critCount > 0): ?>
                                        <span class="badge bg-danger ms-1"><?= $critCount ?> Critical</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center"><?= $engCount ?></td>
                                <td class="text-center"><?= $planCount ?></td>
                                <td class="text-center"><strong><?= $filledCount ?></strong></td>
                                <td class="text-center">
                                    <?php if ($filledCount > 0): ?>
                                        <span class="fw-bold text-<?= $cPct >= 80 ? 'success' : ($cPct >= 60 ? 'warning' : 'danger') ?>"><?= $cPct ?>%</span>
                                    <?php else: ?>
                                        <span class="text-muted">&mdash;</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $statusBadge ?></td>
                                <td class="text-end no-print">
                                    <?php if ($isNotYetFilled): ?>
                                        <a href="<?= h($rowCreateUrl) ?>" class="btn btn-sm btn-primary">
                                            <i class="bi bi-plus-circle"></i> Create Monitoring
                                        </a>
                                    <?php elseif ($rowCreateUrl !== ''): ?>
                                        <a href="<?= h($rowCreateUrl) ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-plus-circle"></i> Create Monitoring
                                        </a>
                                    <?php elseif ($latestPlanId > 0): ?>
                                        <a href="engagement_monitoring.php?plan_id=<?= $latestPlanId ?>&amp;step=1" class="btn btn-sm btn-outline-secondary">
                                            <i class="bi bi-pencil-square"></i> Review / Edit
                                        </a>
                                    <?php else: ?>
                                        <a href="<?= h($buildCreateMonitoringPageUrl($compId, 0)) ?>" class="btn btn-sm btn-primary">
                                            <i class="bi bi-plus-circle"></i> Create Monitoring
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No matching registered companies found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Rating Distribution & ISQM 1 Standards -->
    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <div class="kg-mon-card h-100">
                <div class="kg-card-hdr">
                    <h6><i class="bi bi-bar-chart-fill text-primary me-2"></i>Performance Rating Distribution</h6>
                    <span class="text-muted small"><?= $ratedTotal ?> rated forms</span>
                </div>
                <div class="p-3">
                    <div class="mb-3">
                        <div class="d-flex justify-content-between small fw-semibold mb-1">
                            <span>Satisfactory Compliance Forms</span>
                            <span class="text-success"><?= $stats['satisfactory_count'] ?> Forms (<?= $satPct ?>%)</span>
                        </div>
                        <div class="progress" style="height:8px">
                            <div class="progress-bar bg-success" style="width:<?= $satPct ?>%"></div>
                        </div>
                    </div>
                    <div>
                        <div class="d-flex justify-content-between small fw-semibold mb-1">
                            <span>Needs Improvement / Critical Risk</span>
                            <span class="text-danger"><?= $stats['needs_improvement'] ?> Forms (<?= $impPct ?>%)</span>
                        </div>
                        <div class="progress" style="height:8px">
                            <div class="progress-bar bg-danger" style="width:<?= $impPct ?>%"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="kg-mon-card h-100">
                <div class="kg-card-hdr">
                    <h6><i class="bi bi-shield-check text-primary me-2"></i>ISQM 1 Quality Standards Compliance</h6>
                </div>
                <div class="p-3 small text-muted">
                    <p class="mb-2">The Engagement Monitoring Suite supports <strong>KG Certified Audit Firm</strong> quality management oversight across audit planning, execution, review, and sign-off workflows (Forms B1 to I3).</p>
                    <ul class="mb-0 ps-3">
                        <li>Tracks registered client entities against completed engagement monitoring scorecards.</li>
                        <li>Flags critical compliance exceptions for reviewer and engagement partner attention.</li>
                        <li>Links directly into plan-level monitoring wizards and audit planning records.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <!-- Section 2: Recently Filed Engagement Monitoring Files (Plan-Level Scorecard View) -->
    <div class="kg-mon-card">
        <div class="kg-card-hdr">
            <div>
                <h6><i class="bi bi-clock-history text-primary me-2"></i>Recently Filed Engagement Monitoring Files</h6>
                <div class="text-muted small">Plan-level audit files: form completion out of 13 scorecards (Forms B1–I3), score achievement, wizard launch, and delete.</div>
            </div>
            <a href="engagement_monitoring.php" class="btn btn-sm btn-outline-primary no-print">View Register <i class="bi bi-arrow-right"></i></a>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Company</th>
                        <th>Engagement Title</th>
                        <th>Audit Plan</th>
                        <th>Year</th>
                        <th class="text-center">Forms Filed</th>
                        <th class="text-center">Achievement</th>
                        <th class="text-end no-print">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($recentFiles !== []): ?>
                        <?php foreach ($recentFiles as $file):
                            $max = (float)$file['total_max'];
                            $act = (float)$file['total_actual'];
                            $pct = $max > 0 ? round(($act / $max) * 100, 1) : 0.0;
                            $fClientId = (int)($file['client_id'] ?? 0);
                            $fPlanId = (int)$file['plan_id'];
                            $formCount = (int)$file['form_count'];
                        ?>
                            <tr>
                                <td><strong><?= h($file['company_name']) ?></strong></td>
                                <td><?= h($file['engagement_title']) ?></td>
                                <td><?= h($file['plan_title'] ?? ('Plan #' . $fPlanId)) ?></td>
                                <td><?= h($file['audit_year'] ?? '—') ?></td>
                                <td class="text-center">
                                    <span class="badge bg-<?= $formCount > 0 ? 'primary' : 'secondary' ?>"><?= $formCount ?> / 13 Forms</span>
                                </td>
                                <td class="text-center">
                                    <?php if ($formCount > 0): ?>
                                        <span class="fw-bold text-<?= $pct >= 80 ? 'success' : ($pct >= 60 ? 'warning' : 'danger') ?>"><?= $pct ?>%</span>
                                    <?php else: ?>
                                        <span class="text-muted">&mdash;</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end no-print">
                                    <div class="d-inline-flex gap-1 justify-content-end">
                                        <?php if ($formCount === 0): ?>
                                            <a href="<?= h($buildCreateMonitoringPageUrl($fClientId, $fPlanId)) ?>" class="btn btn-sm btn-primary">
                                                <i class="bi bi-plus-circle"></i> Create Monitoring
                                            </a>
                                        <?php else: ?>
                                            <a href="engagement_monitoring.php?plan_id=<?= $fPlanId ?>&amp;step=1" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-pencil-square"></i> Open Wizard
                                            </a>
                                            <form method="post" action="monitoring_dashboard.php" class="d-inline" onsubmit="return confirm('Delete all <?= $formCount ?> monitoring scorecards for <?= h(addslashes((string)$file['company_name'])) ?> (Plan #<?= $fPlanId ?>)?');">
                                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                <input type="hidden" name="action" value="delete_monitoring">
                                                <input type="hidden" name="plan_id" value="<?= $fPlanId ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Monitoring Scorecards">
                                                    <i class="bi bi-trash"></i> Delete
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No monitoring files recorded yet. Click <strong>Create Monitoring</strong> above to start.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
if (is_file($ft = __DIR__ . '/../../includes/footer-1.php')) {
    require_once $ft;
}
?>