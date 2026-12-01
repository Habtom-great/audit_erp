<?php
/**
 * ============================================================
 * KG CERTIFIED AUDIT FIRM
 * File: modules/clients/client_dashboard.php
 * Client Engagement, Risk & Quality Oversight Dashboard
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

if (!isset($conn) && isset($pdo)) {
    $conn = $pdo;
}
if (!($conn instanceof PDO)) {
    http_response_code(500);
    exit('Database connection not initialized.');
}
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function kg_cd_h($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$cid = filter_input(INPUT_GET, 'client_id', FILTER_VALIDATE_INT);
if (!$cid) {
    $cid = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
}
if (!$cid || $cid <= 0) {
    header('Location: clients_list.php', true, 302);
    exit;
}

function kg_cd_query(PDO $db, $sql, array $params = [], $all = false)
{
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $all ? $stmt->fetchAll(PDO::FETCH_ASSOC) : ($stmt->fetch(PDO::FETCH_ASSOC) ?: null);
    } catch (Throwable $e) {
        error_log('KG ERP client_dashboard query error: ' . $e->getMessage());
        return $all ? [] : null;
    }
}

$client = kg_cd_query($conn, 'SELECT * FROM clients WHERE client_id = ? LIMIT 1', [$cid]);
if (!$client) {
    http_response_code(404);
    exit('Client not found.');
}

$OK = 'COALESCE(e.is_deleted, 0) = 0';
$sum = function ($col, $inList, $alias) {
    return "COALESCE(SUM(CASE WHEN LOWER(TRIM($col)) IN ($inList) THEN 1 ELSE 0 END), 0) AS $alias";
};
$OPEN = "LOWER(TRIM(COALESCE(r.status, ''))) NOT IN ('resolved', 'closed', 'completed')";

$eng = kg_cd_query($conn, "
    SELECT COUNT(*) AS total,
           " . $sum('e.status', "'planned','planning'", 'planned') . ",
           " . $sum('e.status', "'ongoing','in progress'", 'ongoing') . ",
           " . $sum('e.status', "'completed'", 'completed') . "
    FROM audit_engagements e
    WHERE e.client_id = ? AND $OK
", [$cid]);
if (!is_array($eng)) {
    $eng = [];
}

$risk = kg_cd_query($conn, "
    SELECT COUNT(*) AS total,
           " . $sum('r.risk_level', "'critical'", 'critical') . ",
           " . $sum('r.risk_level', "'high'", 'high') . ",
           " . $sum('r.risk_level', "'medium'", 'medium') . ",
           " . $sum('r.risk_level', "'low'", 'low') . ",
           COALESCE(SUM(CASE WHEN $OPEN THEN 1 ELSE 0 END), 0) AS open_risks
    FROM audit_risks r
    JOIN audit_engagements e ON e.engagement_id = r.engagement_id
    WHERE e.client_id = ? AND $OK
", [$cid]);
if (!is_array($risk)) {
    $risk = [];
}

$plan = kg_cd_query($conn, "
    SELECT COUNT(*) AS total,
           MAX(ap.plan_id) AS latest,
           " . $sum('ap.status', "'approved'", 'approved') . ",
           COALESCE(SUM(CASE WHEN ap.planned_date < CURDATE() AND LOWER(TRIM(COALESCE(ap.status, ''))) <> 'completed' THEN 1 ELSE 0 END), 0) AS overdue
    FROM audit_plans ap
    JOIN audit_engagements e ON e.engagement_id = ap.engagement_id
    WHERE e.client_id = ? AND $OK
", [$cid]);

$allowedEngagementTables = [
    'working_papers' => 'working_papers',
    'audit_findings' => 'audit_findings',
    'audit_reports'  => 'audit_reports',
];

$countEngagementChild = function ($tableKey) use ($conn, $cid, $OK, $allowedEngagementTables) {
    if (!isset($allowedEngagementTables[$tableKey])) {
        return null;
    }
    $tbl = $allowedEngagementTables[$tableKey];
    $row = kg_cd_query($conn, "
        SELECT COUNT(*) AS n
        FROM $tbl x
        JOIN audit_engagements e ON e.engagement_id = x.engagement_id
        WHERE e.client_id = ? AND $OK
    ", [$cid]);
    return is_array($row) ? (int)$row['n'] : null;
};

$wpN = $countEngagementChild('working_papers');
$fiN = $countEngagementChild('audit_findings');
$reN = $countEngagementChild('audit_reports');

$docRow  = kg_cd_query($conn, 'SELECT COUNT(*) AS n FROM client_documents WHERE client_id = ?', [$cid]);
$corrRow = kg_cd_query($conn, 'SELECT COUNT(*) AS n FROM client_correspondence WHERE client_id = ?', [$cid]);
$docN  = is_array($docRow) ? (int)$docRow['n'] : null;
$corrN = is_array($corrRow) ? (int)$corrRow['n'] : null;

$audits = kg_cd_query($conn, "
    SELECT engagement_id, engagement_ref, engagement_title, audit_year, status
    FROM audit_engagements e
    WHERE e.client_id = ? AND $OK
    ORDER BY engagement_id DESC
    LIMIT 5
", [$cid], true);

$hasCat = (bool)kg_cd_query($conn, "SHOW COLUMNS FROM audit_engagements LIKE 'service_category'", []);
$nonAuditType = "(TRIM(COALESCE(e.audit_type, '')) <> '' AND LOWER(e.audit_type) NOT LIKE '%audit%')";
$OTHER = $hasCat ? "(e.service_category = 'Other Service' OR $nonAuditType)" : $nonAuditType;

$svc = kg_cd_query($conn, "
    SELECT e.engagement_ref, e.engagement_title, e.audit_type, e.audit_year, e.status
    FROM audit_engagements e
    WHERE e.client_id = ? AND $OK AND $OTHER
    ORDER BY e.engagement_id DESC
    LIMIT 6
", [$cid], true);

$svcTotalRow = kg_cd_query($conn, "
    SELECT COUNT(*) AS n
    FROM audit_engagements e
    WHERE e.client_id = ? AND $OK AND $OTHER
", [$cid]);
$svcTotal = is_array($svcTotalRow) ? (int)$svcTotalRow['n'] : 0;

$wps = kg_cd_query($conn, "
    SELECT wp.reference_no, wp.title, wp.status
    FROM working_papers wp
    JOIN audit_engagements e ON e.engagement_id = wp.engagement_id
    WHERE e.client_id = ? AND $OK
    ORDER BY wp.working_paper_id DESC
    LIMIT 5
", [$cid], true);

$top = kg_cd_query($conn, "
    SELECT r.risk_id, r.risk_title, r.risk_level, r.status
    FROM audit_risks r
    JOIN audit_engagements e ON e.engagement_id = r.engagement_id
    WHERE e.client_id = ? AND $OK AND $OPEN
    ORDER BY CASE LOWER(TRIM(r.risk_level))
        WHEN 'critical' THEN 1
        WHEN 'high' THEN 2
        WHEN 'medium' THEN 3
        ELSE 4
    END, r.risk_id DESC
    LIMIT 5
", [$cid], true);

$n = function ($arr, $key) {
    return is_array($arr) ? (int)($arr[$key] ?? 0) : 0;
};
$fm = function ($val) {
    return $val === null ? '—' : number_format((int)$val);
};

$pl   = $n($eng, 'planned');
$ong  = $n($eng, 'ongoing');
$done = $n($eng, 'completed');
$totE = $n($eng, 'total');

$cr    = $n($risk, 'critical');
$hi    = $n($risk, 'high');
$me    = $n($risk, 'medium');
$lo    = $n($risk, 'low');
$totR  = $n($risk, 'total');
$openR = $n($risk, 'open_risks');

$latest  = (int)($plan['latest'] ?? 0);
$overdue = $n($plan, 'overdue');

$overall = $cr ? ['Critical', 'crit']
    : ($hi ? ['High', 'high']
    : ($me ? ['Medium', 'med']
    : ($lo ? ['Low', 'low'] : ['No risks', 'none'])));

$stMap = [
    'Active'    => 'low',
    'Inactive'  => 'none',
    'Suspended' => 'med',
    'High Risk' => 'crit',
];
$stCls = $stMap[$client['status'] ?? ''] ?? 'none';

$lvlMap = [
    'critical' => 'crit',
    'high'     => 'high',
    'medium'   => 'med',
    'low'      => 'low',
];
$lvl = function ($s) use ($lvlMap) {
    $k = strtolower(trim((string)$s));
    return $lvlMap[$k] ?? 'none';
};

$pill = function ($s) {
    $k = strtolower(trim((string)$s));
    if (in_array($k, ['approved', 'completed', 'closed', 'resolved', 'reviewed'], true)) {
        return 'low';
    }
    if (in_array($k, ['in progress', 'ongoing', 'submitted'], true)) {
        return 'info';
    }
    return 'none';
};

$bar = function (array $seg) {
    $t = array_sum(array_column($seg, 1));
    if (!$t) {
        return '<div class="nd">No data yet</div>';
    }
    $o = '<div class="sb">';
    foreach ($seg as $item) {
        [$l, $c, $k] = $item;
        if ($c) {
            $o .= '<i class="' . $k . '" style="width:' . round($c / $t * 100, 1) . '%" title="' . kg_cd_h("$l: $c") . '"></i>';
        }
    }
    $o .= '</div><div class="lg">';
    foreach ($seg as $item) {
        [$l, $c, $k] = $item;
        $o .= '<span><i class="' . $k . '"></i>' . kg_cd_h($l) . ' <b>' . (int)$c . '</b></span>';
    }
    return $o . '</div>';
};

$planUrl = '../planning/audit_planning_dashboard.php?search=' . urlencode((string)$client['company_name']);
$monUrl  = $latest ? "../audit_performance_monitoring/monitoring_dashboard.php?plan_id=$latest" : '';

$cards = [
    ['file-earmark-text', 'b', $fm($wpN), 'Working Papers', 'ISA 230 file', "../working_papers/list.php?client_id=$cid"],
    ['calendar-check', 't', $fm($plan ? $n($plan, 'total') : null), 'Audit Planning', $plan ? $n($plan, 'approved') . ' approved' : 'Plans', $planUrl],
    ['activity', 'p', $latest ? "Plan #$latest" : '—', 'Monitoring', $latest ? 'Open latest' : 'No plan yet', $monUrl],
    ['exclamation-triangle', 'r', (string)$totR, 'Risk Register', "$openR unresolved", "../risks/risks.php?client_id=$cid"],
    ['search', 'o', $fm($fiN), 'Findings & Reports', 'Reports: ' . $fm($reN), "../findings/findings.php?client_id=$cid"],
    ['folder2-open', 'g', $fm($docN), 'Year Documents', 'Corr: ' . $fm($corrN), "view_client.php?id=$cid"],
];

$pageTitle = 'Client Dashboard';
require_once __DIR__ . '/../../includes/header-1.php';
?>
<style>
.cd{--ink:#16243a;--mut:#51607a;--ln:#dde4ee;--br:#0f766e;--nv:#1b2a41;color:var(--ink);font-size:13px}
.cd .btn{font-size:12px;font-weight:600;border-radius:7px;padding:.25rem .6rem}
.cd-top{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:6px;margin-bottom:8px}
.cd-top h1{font-size:18px;font-weight:800;color:var(--nv);margin:0}.cd-top small{color:var(--mut);font-size:12px}
.pill{display:inline-block;padding:2px 10px;border-radius:20px;font-size:11.5px;font-weight:700;white-space:nowrap}
.crit{background:#fde2e2;color:#8f1d1d}.high{background:#ffe9d0;color:#8a4708}.med{background:#fff1bf;color:#765500}
.low{background:#d8f1e3;color:#14633f}.info,.b{background:#dce9ff;color:#1f4f9a}.none{background:#e9edf3;color:#46556d}
.cd-bar{display:flex;flex-wrap:wrap;gap:6px 18px;align-items:center;background:#fff;border:1px solid var(--ln);border-radius:10px;padding:6px 12px;margin-bottom:8px}
.cd-bar span.lbl{font-size:11px;font-weight:700;color:var(--mut);text-transform:uppercase;letter-spacing:.03em;margin-right:5px}
.cd-bar b{font-size:13px;font-weight:650}
.g6{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:6px;margin-bottom:8px}
.card6{display:flex;align-items:center;gap:8px;background:#fff;border:1px solid var(--ln);border-radius:10px;padding:7px 10px;text-decoration:none!important;color:var(--ink)}
.card6:hover{border-color:var(--br);background:#f1faf8}.card6.off{opacity:.5;pointer-events:none}
.card6 i{flex:none;width:32px;height:32px;border-radius:8px;display:grid;place-items:center;font-size:15px}
.card6 i.t{background:#e0f2f1;color:#0f766e}.card6 i.p{background:#f0e7fa;color:#6b3fa0}.card6 i.r{background:#fde2e2;color:#8f1d1d}
.card6 i.o{background:#ffe9d0;color:#8a4708}.card6 i.g{background:#d8f1e3;color:#14633f}
.card6 b{display:block;font-size:17px;line-height:1.1;font-weight:800;color:var(--nv)}
.card6 u{display:block;text-decoration:none;font-size:12px;font-weight:700;line-height:1.15}
.card6 small{display:block;font-size:11px;color:var(--mut);white-space:nowrap}
.pn{background:#fff;border:1px solid var(--ln);border-radius:10px;height:100%}
.pn-h{display:flex;justify-content:space-between;align-items:center;padding:6px 11px;border-bottom:1px solid var(--ln)}
.pn-h h6{margin:0;font-size:13px;font-weight:750;color:var(--nv)}.pn-b{padding:8px 11px}
.sb{display:flex;height:12px;border-radius:7px;overflow:hidden;background:#e8edf3;margin-bottom:6px}.sb i{display:block;height:100%}
.lg{display:flex;flex-wrap:wrap;gap:4px 14px;font-size:12px;font-weight:600}.lg i{display:inline-block;width:9px;height:9px;border-radius:50%;margin-right:5px}
.lg b{font-weight:800}.nd{color:var(--mut);padding:2px 0}
.sb .crit,.lg .crit{background:#dc2626}.sb .high,.lg .high{background:#f97316}.sb .med,.lg .med{background:#eab308}
.sb .low,.lg .low,.sb .ok,.lg .ok{background:#16a34a}.sb .pl,.lg .pl{background:#94a3b8}.sb .on,.lg .on{background:#f59e0b}
.sv{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:6px}
.sv-i{border:1px solid var(--ln);border-radius:9px;padding:6px 10px;background:#fafcfe}
.sv-t{font-size:13px;font-weight:800;color:var(--nv);display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.sv-n{font-size:12px;color:var(--ink)}.sv-s{font-size:11.5px;color:var(--mut)}
.at{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px}
.at a{display:inline-flex;align-items:center;gap:6px;padding:4px 11px;border-radius:8px;font-size:12.5px;font-weight:700;text-decoration:none!important}
.tb{width:100%;border-collapse:collapse}
.tb th{background:#f3f6fa;font-size:11.5px;font-weight:800;padding:5px 9px;text-align:left;border-bottom:1px solid var(--ln);white-space:nowrap}
.tb td{padding:5px 9px;border-bottom:1px solid #e9eef4;font-size:12.5px;font-weight:550;color:#0e1a2c}
.tb tr:last-child td{border-bottom:0}.tb tbody tr:hover{background:#f7fafd}
.ref{font-weight:800;color:var(--br);white-space:nowrap}.emp{text-align:center;color:var(--mut);padding:12px!important}
@media(max-width:1200px){.g6{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:600px){.g6{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media print{.no-print,.sidebar,.navbar{display:none!important}}
</style>

<div class="container-fluid py-2"><div class="row">
<?php require_once __DIR__ . '/../../includes/sidebar-1.php'; ?>
<div class="col-md-10 content cd">

    <div class="cd-top">
        <div>
            <h1><i class="bi bi-building me-2" style="color:var(--br)"></i><?= kg_cd_h($client['company_name']) ?></h1>
            <small>TIN <?= kg_cd_h($client['tin_no'] ?: '—') ?> · Reg <?= kg_cd_h($client['registration_no'] ?: '—') ?></small>
        </div>
        <div class="d-flex gap-1 no-print">
            <a href="view_client.php?id=<?= $cid ?>" class="btn btn-outline-secondary"><i class="bi bi-folder2-open"></i> Profile &amp; Docs</a>
            <button type="button" class="btn btn-outline-secondary" onclick="window.print()" title="Print"><i class="bi bi-printer"></i></button>
            <a href="clients_list.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Back</a>
        </div>
    </div>

    <div class="cd-bar">
        <div><span class="lbl">Sector</span><b><?= kg_cd_h($client['sector'] ?: '—') ?></b></div>
        <div><span class="lbl">Industry</span><b><?= kg_cd_h($client['industry'] ?: '—') ?></b></div>
        <div><span class="lbl">Representative</span><b><?= kg_cd_h($client['contact_person'] ?: '—') ?></b></div>
        <div><span class="lbl">Entity Type</span><b><?= !empty($client['pie_status']) ? 'PIE' : 'Non-PIE' ?></b></div>
        <div><span class="lbl">Status</span><span class="pill <?= $stCls ?>"><?= kg_cd_h($client['status'] ?: 'Active') ?></span></div>
        <div><span class="lbl">Overall Risk</span><span class="pill <?= $overall[1] ?>"><?= kg_cd_h($overall[0]) ?></span></div>
    </div>

    <?php if ($cr || $overdue || $openR): ?>
    <div class="at">
        <?php if ($cr): ?><a class="crit" href="../risks/risks.php?client_id=<?= $cid ?>"><i class="bi bi-exclamation-octagon"></i><?= $cr ?> critical risk<?= $cr > 1 ? 's' : '' ?></a><?php endif; ?>
        <?php if ($openR): ?><a class="high" href="../risks/risks.php?client_id=<?= $cid ?>"><i class="bi bi-hourglass-split"></i><?= $openR ?> unresolved risk<?= $openR > 1 ? 's' : '' ?></a><?php endif; ?>
        <?php if ($overdue): ?><a class="med" href="<?= kg_cd_h($planUrl) ?>"><i class="bi bi-calendar-x"></i><?= $overdue ?> overdue audit plan<?= $overdue > 1 ? 's' : '' ?></a><?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="g6">
    <?php foreach ($cards as $card):
        [$ic, $c, $val, $lab, $note, $url] = $card;
    ?>
        <a class="card6 <?= $url ? '' : 'off' ?>" href="<?= $url ? kg_cd_h($url) : '#' ?>">
            <i class="bi bi-<?= $ic ?> <?= $c ?>"></i>
            <div><b><?= kg_cd_h($val) ?></b><u><?= kg_cd_h($lab) ?></u><small><?= kg_cd_h($note) ?></small></div>
        </a>
    <?php endforeach; ?>
    </div>

    <div class="row g-2 mb-2">
        <div class="col-md-6"><div class="pn">
            <div class="pn-h"><h6><i class="bi bi-clipboard-check me-1"></i>Engagements <span class="text-muted fw-normal">(<?= $totE ?>)</span></h6></div>
            <div class="pn-b"><?= $bar([['Planned', $pl, 'pl'], ['Ongoing', $ong, 'on'], ['Completed', $done, 'ok']]) ?></div>
        </div></div>
        <div class="col-md-6"><div class="pn">
            <div class="pn-h"><h6><i class="bi bi-shield-exclamation me-1"></i>Risk Profile <span class="text-muted fw-normal">(<?= $totR ?>)</span></h6></div>
            <div class="pn-b"><?= $bar([['Critical', $cr, 'crit'], ['High', $hi, 'high'], ['Medium', $me, 'med'], ['Low', $lo, 'low']]) ?></div>
        </div></div>
    </div>

    <div class="pn mb-2" style="height:auto">
        <div class="pn-h"><h6><i class="bi bi-briefcase me-1"></i>Other Services <span class="text-muted fw-normal">(<?= $svcTotal ?>)</span></h6>
            <a href="../engagements/engagements.php?client_id=<?= $cid ?>" class="btn btn-sm btn-outline-primary no-print">Manage</a></div>
        <div class="pn-b">
        <?php if ($svc): ?>
            <div class="sv">
            <?php foreach ($svc as $v): ?>
                <div class="sv-i">
                    <div class="sv-t"><?= kg_cd_h(mb_strimwidth((string)$v['engagement_title'], 0, 32, '…')) ?></div>
                    <div class="sv-n"><?= kg_cd_h($v['audit_type'] ?: 'Other service') ?> · <?= kg_cd_h($v['engagement_ref'] ?: '—') ?></div>
                    <div class="sv-s"><span class="pill <?= $pill($v['status']) ?>"><?= kg_cd_h($v['status'] ?: '—') ?></span>
                        <?= $v['audit_year'] ? ' · ' . kg_cd_h($v['audit_year']) : '' ?></div>
                </div>
            <?php endforeach; ?>
            </div>
        <?php else: ?><div class="nd">No other (non-audit) services recorded for this client yet.
            <?php if (!$hasCat): ?><br><small>Tip: add a <b>service_category</b> column to <b>audit_engagements</b> if you want explicit service tagging.</small><?php endif; ?></div><?php endif; ?>
        </div>
    </div>

    <div class="row g-2">
        <div class="col-xl-4 col-lg-6"><div class="pn">
            <div class="pn-h"><h6><i class="bi bi-exclamation-diamond me-1"></i>Top Open Risks</h6>
                <a href="../risks/risks.php?client_id=<?= $cid ?>" class="btn btn-sm btn-outline-primary no-print">All</a></div>
            <div class="table-responsive"><table class="tb">
                <thead><tr><th>Risk</th><th>Level</th><th>Status</th></tr></thead><tbody>
                <?php foreach ($top as $r): ?>
                    <tr><td><?= kg_cd_h(mb_strimwidth((string)($r['risk_title'] ?: 'Untitled risk'), 0, 28, '…')) ?></td>
                        <td><span class="pill <?= $lvl($r['risk_level']) ?>"><?= kg_cd_h(ucfirst((string)$r['risk_level'])) ?></span></td>
                        <td><?= kg_cd_h($r['status'] ?: '—') ?></td></tr>
                <?php endforeach; if (!$top): ?><tr><td colspan="3" class="emp">No open risks.</td></tr><?php endif; ?>
            </tbody></table></div>
        </div></div>
        <div class="col-xl-4 col-lg-6"><div class="pn">
            <div class="pn-h"><h6><i class="bi bi-clipboard-check me-1"></i>Recent Engagements</h6>
                <a href="../engagements/engagements.php?client_id=<?= $cid ?>" class="btn btn-sm btn-outline-primary no-print">All</a></div>
            <div class="table-responsive"><table class="tb">
                <thead><tr><th>Ref</th><th>Engagement</th><th>Status</th></tr></thead><tbody>
                <?php foreach ($audits as $a): ?>
                    <tr><td class="ref"><?= kg_cd_h($a['engagement_ref'] ?: '—') ?></td>
                        <td><?= kg_cd_h(mb_strimwidth((string)($a['engagement_title'] ?: '—'), 0, 24, '…')) ?></td>
                        <td><span class="pill <?= $pill($a['status']) ?>"><?= kg_cd_h($a['status'] ?: '—') ?></span></td></tr>
                <?php endforeach; if (!$audits): ?><tr><td colspan="3" class="emp">No engagements found.</td></tr><?php endif; ?>
            </tbody></table></div>
        </div></div>
        <div class="col-xl-4 col-lg-12"><div class="pn">
            <div class="pn-h"><h6><i class="bi bi-file-earmark-text me-1"></i>Recent Working Papers</h6>
                <span class="d-flex gap-1 no-print">
                    <a href="../working_papers/create_workingpaper.php?client_id=<?= $cid ?>" class="btn btn-sm btn-outline-success">+ New</a>
                    <a href="../working_papers/list.php?client_id=<?= $cid ?>" class="btn btn-sm btn-outline-primary">All</a></span></div>
            <div class="table-responsive"><table class="tb">
                <thead><tr><th>Ref</th><th>Title</th><th>Status</th></tr></thead><tbody>
                <?php foreach ($wps as $w): ?>
                    <tr><td class="ref"><?= kg_cd_h($w['reference_no'] ?: '—') ?></td>
                        <td><?= kg_cd_h(mb_strimwidth((string)($w['title'] ?: '—'), 0, 24, '…')) ?></td>
                        <td><span class="pill <?= $pill($w['status']) ?>"><?= kg_cd_h($w['status'] ?: '—') ?></span></td></tr>
                <?php endforeach; if (!$wps): ?><tr><td colspan="3" class="emp">No working papers found.</td></tr><?php endif; ?>
            </tbody></table></div>
        </div></div>
    </div>

</div></div></div>
<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>