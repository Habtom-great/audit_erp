<?php
/**
 * ==========================================================
 * HAB IT Solutions
 * Risk Management Dashboard (compact redesign – logic preserved)
 * File: modules/risks/risk_dashboard.php
 * ==========================================================
 */

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (is_file(__DIR__ . '/../../includes/access_control.php')) {
    require_once __DIR__ . '/../../includes/access_control.php';
    if (function_exists('kg_require_permission')) {
        kg_require_permission('risk_assessment', 'view');
    } elseif (function_exists('require_audit_management')) {
        require_audit_management();
    }
} elseif (is_file(__DIR__ . '/../../includes/auth.php')) {
    require_once __DIR__ . '/../../includes/auth.php';
    if (function_exists('require_audit_management')) {
        require_audit_management();
    }
}

require_once __DIR__ . '/../../config/database.php';

if (!isset($conn) || !($conn instanceof PDO)) {
    exit('Database connection unavailable.');
}

if (defined('PDO::ATTR_ERRMODE') && defined('PDO::ERRMODE_EXCEPTION')) {
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}

if (!function_exists('h')) {
    function h($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

function riskBadge($level): string
{
    return match (strtolower(trim((string)$level))) {
        'critical' => 'critical',
        'high'     => 'high',
        'medium'   => 'medium',
        'low'      => 'low',
        default    => 'unknown'
    };
}

function statusBadge($status): string
{
    return match (strtolower(trim((string)$status))) {
        'resolved', 'closed', 'completed', 'approved' => 'resolved',
        'in progress', 'in_progress', 'submitted for review', 'reviewed' => 'progress',
        default => 'open'
    };
}

function shortText($v, int $n = 26): string
{
    $v = trim(strip_tags((string)($v ?? '')));
    return $v === '' ? '—' : mb_strimwidth($v, 0, $n, '…');
}

$stats = [
    'clients' => 0, 'engagements' => 0, 'risks' => 0, 'open' => 0,
    'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0,
    'assessments' => 0, 'approved_assessments' => 0,
];

$recentRisks = [];
$recentAssessments = [];
$dashboardError = false;

try {
    $stats['clients'] = (int)$conn->query(
        "SELECT COUNT(*) FROM clients"
    )->fetchColumn();

    $stats['engagements'] = (int)$conn->query(
        "SELECT COUNT(*) FROM audit_engagements
         WHERE COALESCE(is_deleted, 0) = 0"
    )->fetchColumn();

    $stats['risks'] = (int)$conn->query(
        "SELECT COUNT(*) FROM audit_risks"
    )->fetchColumn();

    $stats['open'] = (int)$conn->query(
        "SELECT COUNT(*) FROM audit_risks
         WHERE LOWER(TRIM(COALESCE(status, '')))
         NOT IN ('resolved', 'closed', 'completed')"
    )->fetchColumn();

    $severity = $conn->query("
        SELECT LOWER(TRIM(COALESCE(risk_level, 'unknown'))) AS severity,
               COUNT(*) AS total
        FROM audit_risks
        GROUP BY LOWER(TRIM(COALESCE(risk_level, 'unknown')))
    ");

    foreach ($severity->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (isset($stats[$row['severity']])) {
            $stats[$row['severity']] = (int)$row['total'];
        }
    }

    $stmt = $conn->query("
        SELECT r.*,
               e.engagement_ref, e.engagement_title,
               c.company_name,
               (SELECT ap.plan_id
                FROM audit_plans ap
                WHERE ap.engagement_id = r.engagement_id
                ORDER BY ap.plan_id DESC
                LIMIT 1) AS linked_plan_id
        FROM audit_risks r
        LEFT JOIN audit_engagements e
            ON e.engagement_id = r.engagement_id
        LEFT JOIN clients c
            ON c.client_id = e.client_id
        ORDER BY r.created_at DESC, r.risk_id DESC
        LIMIT 10
    ");

    $recentRisks = $stmt->fetchAll(PDO::FETCH_ASSOC);

    try {
        $stats['assessments'] = (int)$conn->query(
            "SELECT COUNT(*) FROM audit_plans ap
             JOIN audit_engagements ae ON ap.engagement_id = ae.engagement_id
             WHERE COALESCE(ae.is_deleted, 0) = 0"
        )->fetchColumn();

        $stats['approved_assessments'] = (int)$conn->query(
            "SELECT COUNT(*) FROM audit_plan_checklists cpc
             JOIN audit_plans ap ON cpc.plan_id = ap.plan_id
             JOIN audit_engagements ae ON ap.engagement_id = ae.engagement_id
             WHERE COALESCE(ae.is_deleted, 0) = 0
               AND cpc.checklist_status = 'Approved'"
        )->fetchColumn();

        $assessStmt = $conn->query("
            SELECT ap.plan_id, ap.plan_title,
                   ae.audit_year, ae.audit_type,
                   c.company_name,
                   COALESCE(cpc.checklist_status, 'Draft') AS checklist_status,
                   cpc.prepared_by, cpc.checked_by, cpc.approved_by,
                   (SELECT COUNT(*) FROM audit_risk_assessments ara WHERE ara.plan_id = ap.plan_id) AS items_total,
                   (SELECT COUNT(*) FROM audit_risk_assessments ara WHERE ara.plan_id = ap.plan_id AND ara.response_status <> 'Pending') AS items_done
            FROM audit_plans ap
            JOIN audit_engagements ae ON ap.engagement_id = ae.engagement_id
            JOIN clients c ON ae.client_id = c.client_id
            LEFT JOIN audit_plan_checklists cpc ON ap.plan_id = cpc.plan_id
            WHERE COALESCE(ae.is_deleted, 0) = 0
            ORDER BY ap.plan_id DESC
            LIMIT 6
        ");
        $recentAssessments = $assessStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        // Optional checklist tables if not yet present in an environment
    }
} catch (Throwable $e) {
    error_log('HAB IT Risk dashboard error: ' . $e->getMessage());
    $dashboardError = true;
}

$sevTotal = $stats['critical'] + $stats['high'] + $stats['medium'] + $stats['low'];
$pct = fn(int $n): float => $sevTotal ? round($n / $sevTotal * 100, 1) : 0;

$pageTitle = 'HAB IT Solutions — Risk Management Dashboard';
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.rd{--ink:#16243a;--ink2:#46556d;--line:#dde4ee;--bg:#fff;--brand:#0f766e;--navy:#1b2a41;
    padding:12px 14px;color:var(--ink);font-size:13.5px;line-height:1.4}
.rd *{box-sizing:border-box}

/* top bar */
.rd-top{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin-bottom:12px}
.rd-top h1{font-size:19px;font-weight:800;margin:0;color:var(--navy);letter-spacing:-.01em}
.rd-top small{display:block;color:var(--ink2);font-size:12px;font-weight:500}
.rd-actions{display:flex;flex-wrap:wrap;gap:6px}
.rd-btn{display:inline-flex;align-items:center;gap:6px;padding:6px 11px;border:1px solid var(--line);
    border-radius:8px;background:#fff;color:var(--navy);text-decoration:none!important;
    font-size:12.5px;font-weight:600;cursor:pointer;line-height:1.2}
.rd-btn:hover{background:#eef3f8;border-color:#c5d0df;color:var(--navy)}
.rd-btn.pri{background:var(--brand);border-color:var(--brand);color:#fff}
.rd-btn.pri:hover{background:#0b5c56;color:#fff}

/* KPI strip */
.rd-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-bottom:10px}
.rd-kpi{display:flex;align-items:center;gap:11px;background:var(--bg);border:1px solid var(--line);
    border-radius:11px;padding:10px 13px}
.rd-ico{flex:none;width:38px;height:38px;border-radius:10px;display:grid;place-items:center;font-size:18px}
.rd-kpi .v{font-size:24px;font-weight:800;line-height:1;color:var(--navy)}
.rd-kpi .l{font-size:12.5px;font-weight:650;color:var(--ink);margin-top:3px}
.rd-kpi .n{font-size:11.5px;color:var(--ink2)}
.ic-a{background:#e0f2f1;color:#0f766e}.ic-b{background:#e3ebfa;color:#2754a6}
.ic-c{background:#f0e7fa;color:#6b3fa0}.ic-d{background:#fde9e0;color:#c2410c}

/* severity & wizard summary */
.rd-panel{background:var(--bg);border:1px solid var(--line);border-radius:11px;margin-bottom:10px}
.rd-sev{padding:10px 13px}
.rd-sev-h{display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;font-weight:750;color:var(--navy);font-size:14px}
.rd-sev-h span{font-weight:500;color:var(--ink2);font-size:12px}
.rd-stack{display:flex;height:10px;border-radius:6px;overflow:hidden;background:#e8edf3;margin-bottom:9px}
.rd-stack i{display:block;height:100%}
.rd-legend{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px}
.rd-lg{display:flex;align-items:center;gap:8px;padding:6px 10px;border-radius:9px;font-weight:700;text-decoration:none}
.rd-lg b{font-size:20px;line-height:1}
.rd-lg span{font-size:12.5px;font-weight:650}
.rd-lg.critical{background:#fde2e2;color:#8f1d1d}.rd-lg.high{background:#ffe9d0;color:#8a4708}
.rd-lg.medium{background:#fff1bf;color:#765500}.rd-lg.low{background:#d8f1e3;color:#14633f}

/* table */
.rd-th{display:flex;justify-content:space-between;align-items:center;padding:9px 13px;border-bottom:1px solid var(--line)}
.rd-th h3{margin:0;font-size:14px;font-weight:750;color:var(--navy)}
.rd-th a{font-size:12.5px;font-weight:600;color:var(--brand);text-decoration:none}
.rd-wrap{overflow-x:auto}
.rd-table{width:100%;border-collapse:collapse;min-width:860px}
.rd-table th{background:#f3f6fa;color:var(--ink);font-size:12.5px;font-weight:800;padding:8px 11px;
    text-align:left;border-bottom:1px solid var(--line);white-space:nowrap}
.rd-table td{padding:7px 11px;border-bottom:1px solid #e9eef4;color:#0e1a2c;font-size:13.5px;font-weight:550;vertical-align:middle}
.rd-table tbody tr:last-child td{border-bottom:0}
.rd-table tbody tr:hover{background:#f7fafd}
.rd-id{white-space:nowrap}.rd-id a{font-weight:800;color:var(--brand);text-decoration:none}.rd-id a:hover{text-decoration:underline}
.rd-title{font-weight:700;color:var(--navy)}
.rd-mini-bar{height:6px;background:#e8edf3;border-radius:4px;overflow:hidden;min-width:74px;margin-bottom:2px}
.rd-mini-bar>div{height:100%;background:var(--brand)}
.rd-badge{display:inline-block;padding:3px 11px;border-radius:20px;font-size:12px;font-weight:700;white-space:nowrap}
.rd-badge.critical{background:#fde2e2;color:#8f1d1d}.rd-badge.high{background:#ffe9d0;color:#8a4708}
.rd-badge.medium{background:#fff1bf;color:#765500}.rd-badge.low,.rd-badge.resolved{background:#d8f1e3;color:#14633f}
.rd-badge.unknown{background:#e9edf3;color:#46556d}.rd-badge.open{background:#ffe9d0;color:#8a4708}
.rd-badge.progress{background:#dce9ff;color:#1f4f9a}
.rd-links{display:flex;gap:5px}
.rd-links a{display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border:1px solid var(--line);border-radius:6px;color:var(--navy);
    text-decoration:none;font-size:12px;font-weight:650;background:#fff;white-space:nowrap}
.rd-links a:hover{background:var(--brand);border-color:var(--brand);color:#fff}
.rd-empty{text-align:center;padding:22px!important;color:var(--ink2)!important}
.rd-alert{background:#fff6dd;border:1px solid #ecd18a;color:#6d4f0a;padding:8px 11px;border-radius:8px;margin-bottom:10px;font-size:12.5px}
.rd-foot{display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px;color:var(--ink2);font-size:11.5px;padding-top:9px;margin-top:10px;border-top:1px solid var(--line)}

@media(max-width:900px){.rd-kpis,.rd-legend{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:520px){.rd{padding:8px}.rd-kpi .v{font-size:21px}.rd-btn span{display:none}}
@media print{.rd-actions,.rd-links,.sidebar,.navbar,.no-print{display:none!important}.rd{padding:0}}
</style>

<div class="rd">

    <div class="rd-top">
        <div>
            <h1><i class="bi bi-shield-exclamation me-2" style="color:var(--brand)"></i>Risk Management Dashboard</h1>
            <small>HAB IT Solutions — Overview of clients, engagements, planning matrices and recorded risks</small>
        </div>
        <div class="rd-actions no-print">
            <a href="risk_register.php" class="rd-btn"><i class="bi bi-list-check"></i><span>Risk Register</span></a>
            <a href="risk_assessment.php" class="rd-btn pri"><i class="bi bi-clipboard-data"></i><span>Risk Assessment Wizard</span></a>
            <a href="risk_reports.php" class="rd-btn"><i class="bi bi-file-earmark-bar-graph"></i><span>Reports</span></a>
            <button type="button" class="rd-btn" onclick="window.print()"><i class="bi bi-printer"></i><span>Print</span></button>
        </div>
    </div>

    <?php if ($dashboardError): ?>
        <div class="rd-alert"><i class="bi bi-exclamation-triangle me-1"></i>Dashboard data could not be fully loaded. Please check the application error log.</div>
    <?php endif; ?>

    <div class="rd-kpis">
        <?php
        $indicators = [
            ['Registered Clients',  'clients',     'All registered clients',                  'bi-buildings',        'ic-a'],
            ['Audit Engagements',   'engagements', 'Non-deleted engagements',                 'bi-briefcase',        'ic-b'],
            ['Identified Risks',    'risks',       $stats['assessments'] . ' planning matrices', 'bi-exclamation-diamond','ic-c'],
            ['Unresolved Risks',    'open',        $stats['approved_assessments'] . ' approved plans', 'bi-hourglass-split', 'ic-d'],
        ];
        foreach ($indicators as [$label, $key, $note, $icon, $cls]):
        ?>
            <div class="rd-kpi">
                <div class="rd-ico <?= $cls ?>"><i class="bi <?= $icon ?>"></i></div>
                <div>
                    <div class="v"><?= number_format($stats[$key]) ?></div>
                    <div class="l"><?= h($label) ?></div>
                    <div class="n"><?= h($note) ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="rd-panel rd-sev">
        <div class="rd-sev-h">Risk Severity Distribution <span><?= number_format($sevTotal) ?> classified</span></div>
        <div class="rd-stack" title="Share of risks by severity">
            <i style="width:<?= $pct($stats['critical']) ?>%;background:#dc2626"></i>
            <i style="width:<?= $pct($stats['high']) ?>%;background:#f97316"></i>
            <i style="width:<?= $pct($stats['medium']) ?>%;background:#eab308"></i>
            <i style="width:<?= $pct($stats['low']) ?>%;background:#16a34a"></i>
        </div>
        <div class="rd-legend">
            <?php foreach (['critical' => 'Critical', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low'] as $key => $label): ?>
                <a class="rd-lg <?= $key ?>" href="risk_register.php?severity=<?= urlencode($label) ?>">
                    <b><?= number_format($stats[$key]) ?></b>
                    <span><?= h($label) ?> risks</span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if (!empty($recentAssessments)): ?>
    <div class="rd-panel">
        <div class="rd-th">
            <h3>Client Risk Assessment Matrices (6-Step Planning Wizard)</h3>
            <a href="risk_assessment.php" class="no-print">Open full register <i class="bi bi-arrow-right-short"></i></a>
        </div>
        <div class="rd-wrap">
            <table class="rd-table">
                <thead>
                    <tr>
                        <th>Plan</th>
                        <th>Client</th>
                        <th>Audit Type</th>
                        <th>Year</th>
                        <th>Status</th>
                        <th>Progress</th>
                        <th>Prepared / Reviewed / Approved</th>
                        <th class="no-print">Wizard</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($recentAssessments as $as):
                    $aTot = (int)($as['items_total'] ?? 0);
                    $aDone = (int)($as['items_done'] ?? 0);
                    $aPct = $aTot ? (int)round($aDone / $aTot * 100) : 0;
                    $aStatus = (string)($as['checklist_status'] ?? 'Draft');
                    $pBy = trim((string)($as['prepared_by'] ?? '')) ?: 'Pending';
                    $cBy = trim((string)($as['checked_by'] ?? '')) ?: 'Pending';
                    $apBy = trim((string)($as['approved_by'] ?? '')) ?: 'Pending';
                ?>
                    <tr>
                        <td class="rd-id"><a href="risk_assessment.php?plan_id=<?= (int)$as['plan_id'] ?>&step=1">#<?= (int)$as['plan_id'] ?></a></td>
                        <td class="rd-title" title="<?= h($as['company_name'] ?? '') ?>"><?= h(shortText($as['company_name'] ?? 'Client', 26)) ?></td>
                        <td><?= h(shortText($as['audit_type'] ?? '—', 20)) ?></td>
                        <td><?= h($as['audit_year'] ?? '—') ?></td>
                        <td><span class="rd-badge <?= statusBadge($aStatus) ?>"><?= h($aStatus) ?></span></td>
                        <td>
                            <div class="rd-mini-bar"><div style="width:<?= $aPct ?>%"></div></div>
                            <span style="font-size:11.5px;color:var(--ink2)"><?= $aTot ? "{$aDone}/{$aTot} ({$aPct}%)" : 'Not started' ?></span>
                        </td>
                        <td style="font-size:12px;color:var(--ink2)">
                            P: <?= h(shortText($pBy, 14)) ?> · R: <?= h(shortText($cBy, 14)) ?> · A: <?= h(shortText($apBy, 14)) ?>
                        </td>
                        <td class="no-print">
                            <div class="rd-links">
                                <a href="risk_assessment.php?plan_id=<?= (int)$as['plan_id'] ?>&step=1"><i class="bi bi-clipboard-check"></i> Open</a>
                                <a href="risk_assessment.php?plan_id=<?= (int)$as['plan_id'] ?>&step=6"><i class="bi bi-pen"></i> Sign-off</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <div class="rd-panel">
        <div class="rd-th">
            <h3>Recent Risk Register</h3>
            <a href="risk_register.php" class="no-print">View all <i class="bi bi-arrow-right-short"></i></a>
        </div>
        <div class="rd-wrap">
            <table class="rd-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Risk Type</th>
                        <th>Category</th>
                        <th>Client</th>
                        <th>Engagement</th>
                        <th>Severity</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th class="no-print">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$recentRisks): ?>
                    <tr>
                        <td colspan="9" class="rd-empty">
                            No risks registered yet. Use Risk Assessment Wizard or Risk Register to create your first record.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentRisks as $risk):
                        $rType = $risk['risk_type'] ?? $risk['risk_title'] ?? '';
                        $rCat  = $risk['risk_category'] ?? $risk['category'] ?? '';
                        $targetPlanId = (int)($risk['linked_plan_id'] ?? 0);
                        $wizardUrl = $targetPlanId > 0
                            ? 'risk_assessment.php?plan_id=' . $targetPlanId . '&step=1'
                            : 'risk_assessment.php';
                    ?>
                        <tr>
                            <td class="rd-id"><a href="view_risk.php?id=<?= (int)$risk['risk_id'] ?>">#<?= (int)$risk['risk_id'] ?></a></td>
                            <td class="rd-title" title="<?= h($rType) ?>"><?= h(shortText($rType, 24)) ?></td>
                            <td title="<?= h($rCat) ?>"><?= h(shortText($rCat, 22)) ?></td>
                            <td title="<?= h($risk['company_name'] ?? '') ?>"><?= h(shortText($risk['company_name'] ?? 'Not assigned', 24)) ?></td>
                            <td><?= h(shortText($risk['engagement_ref'] ?? '', 16)) ?></td>
                            <td>
                                <span class="rd-badge <?= riskBadge($risk['risk_level'] ?? '') ?>">
                                    <?= h(ucfirst($risk['risk_level'] ?? 'Unknown')) ?>
                                </span>
                            </td>
                            <td>
                                <span class="rd-badge <?= statusBadge($risk['status'] ?? '') ?>">
                                    <?= h($risk['status'] ?? 'Unknown') ?>
                                </span>
                            </td>
                            <td style="white-space:nowrap">
                                <?= !empty($risk['created_at'])
                                    ? h(date('d M Y', strtotime($risk['created_at'])))
                                    : '—' ?>
                            </td>
                            <td class="no-print">
                                <div class="rd-links">
                                    <a href="view_risk.php?id=<?= (int)$risk['risk_id'] ?>" title="View risk"><i class="bi bi-eye"></i> View</a>
                                    <a href="<?= h($wizardUrl) ?>" title="Open risk assessment wizard"><i class="bi bi-pencil-square"></i> Assess</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="rd-foot">
        <span>HAB IT Solutions</span>
        <span>Risk Management Dashboard</span>
        <span>Generated: <?= date('d M Y H:i') ?></span>
    </div>

</div>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>