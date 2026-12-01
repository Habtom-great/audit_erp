<?php
/**
 * KG CERTIFIED AUDIT FIRM
 * Client Risk Dashboard (revised)
 * File: modules/risks/client_risk_dashboard.php
 */

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/access_control.php';
kg_require_permission('risk_assessment', 'view');

require_once __DIR__ . '/../../config/database.php';

if (!isset($conn) || !($conn instanceof PDO)) {
    exit('Database connection unavailable.');
}

if (!function_exists('h')) {
    function h($v): string {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$clientRisks  = [];
$errorMessage = '';

try {
    // Risk level is matched case-insensitively; NULL flags/status are handled safely.
    $sql = "
        SELECT
            c.client_id,
            c.company_name,
            COUNT(DISTINCT e.engagement_id) AS total_engagements,
            COALESCE(SUM(CASE WHEN LOWER(TRIM(r.risk_level)) = 'critical' THEN 1 ELSE 0 END), 0) AS critical_risks,
            COALESCE(SUM(CASE WHEN LOWER(TRIM(r.risk_level)) = 'high'     THEN 1 ELSE 0 END), 0) AS high_risks,
            COALESCE(SUM(CASE WHEN LOWER(TRIM(r.risk_level)) = 'medium'   THEN 1 ELSE 0 END), 0) AS medium_risks,
            COALESCE(SUM(CASE WHEN LOWER(TRIM(r.risk_level)) = 'low'      THEN 1 ELSE 0 END), 0) AS low_risks,
            COALESCE(SUM(CASE LOWER(TRIM(r.risk_level))
                WHEN 'critical' THEN 10
                WHEN 'high'     THEN 7
                WHEN 'medium'   THEN 4
                WHEN 'low'      THEN 1
                ELSE 0 END), 0) AS risk_score
        FROM clients c
        LEFT JOIN audit_engagements e
               ON e.client_id = c.client_id
              AND COALESCE(e.is_deleted, 0) = 0
              AND COALESCE(e.status, '') <> 'Cancelled'
        LEFT JOIN audit_risks r
               ON r.engagement_id = e.engagement_id
        WHERE c.status = 'Active'
        GROUP BY c.client_id, c.company_name
        ORDER BY risk_score DESC, c.company_name ASC
    ";
    $clientRisks = $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Client Risk Dashboard: ' . $e->getMessage());
    $errorMessage = 'Unable to load client risk information.';
}

// Summary totals
$tot = ['clients' => count($clientRisks), 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
foreach ($clientRisks as $r) {
    foreach (['critical', 'high', 'medium', 'low'] as $k) $tot[$k] += (int)$r[$k . '_risks'];
}
$maxScore = max(1, ...array_map(fn($r) => (int)$r['risk_score'], $clientRisks ?: [['risk_score' => 1]]));

$pageTitle = 'Client Risk Dashboard';
require_once __DIR__ . '/../../includes/header-1.php';
?>
<style>
.cr{--ink:#16243a;--ink2:#46556d;--line:#dde4ee;--brand:#0f766e;--navy:#1b2a41;padding:12px 14px;color:var(--ink);font-size:13.5px;line-height:1.4}
.cr-top{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin-bottom:12px}
.cr-top h1{font-size:19px;font-weight:800;margin:0;color:var(--navy)}
.cr-top small{display:block;color:var(--ink2);font-size:12px}
.cr-btn{display:inline-flex;align-items:center;gap:6px;padding:6px 11px;border:1px solid var(--line);border-radius:8px;background:#fff;color:var(--navy);text-decoration:none!important;font-size:12.5px;font-weight:600}
.cr-btn:hover{background:#eef3f8}
.cr-kpis{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px;margin-bottom:10px}
.cr-kpi{border-radius:10px;padding:8px 12px;border:1px solid var(--line);background:#fff}
.cr-kpi b{display:block;font-size:22px;line-height:1.1;font-weight:800}
.cr-kpi span{font-size:12.5px;font-weight:650}
.cr-kpi.c{background:#fde2e2;color:#8f1d1d;border-color:#f6c4c4}.cr-kpi.h{background:#ffe9d0;color:#8a4708;border-color:#f6d3ac}
.cr-kpi.m{background:#fff1bf;color:#765500;border-color:#efdc8d}.cr-kpi.l{background:#d8f1e3;color:#14633f;border-color:#b8e2cb}
.cr-kpi.t{color:var(--navy)}
.cr-panel{background:#fff;border:1px solid var(--line);border-radius:11px}
.cr-th{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:9px 13px;border-bottom:1px solid var(--line)}
.cr-th h3{margin:0;font-size:14px;font-weight:750;color:var(--navy)}
.cr-search{border:1px solid var(--line);border-radius:8px;padding:5px 10px;font-size:13px;width:220px;max-width:100%}
.cr-search:focus{outline:2px solid rgba(15,118,110,.25);border-color:var(--brand)}
.cr-wrap{overflow-x:auto}
.cr-table{width:100%;border-collapse:collapse;min-width:820px}
.cr-table th{background:#f3f6fa;color:var(--ink);font-size:12.5px;font-weight:800;padding:8px 11px;text-align:left;border-bottom:1px solid var(--line);white-space:nowrap}
.cr-table td{padding:7px 11px;border-bottom:1px solid #e9eef4;color:#0e1a2c;font-size:14px;font-weight:550;vertical-align:middle}
.cr-table tbody tr:last-child td{border-bottom:0}.cr-table tbody tr:hover{background:#f7fafd}
.cr-name{font-weight:800;color:var(--navy)}
.cr-n{display:inline-block;min-width:28px;text-align:center;padding:1px 8px;border-radius:7px;font-weight:800}
.cr-n.c{background:#fde2e2;color:#8f1d1d}.cr-n.h{background:#ffe9d0;color:#8a4708}.cr-n.m{background:#fff1bf;color:#765500}.cr-n.l{background:#d8f1e3;color:#14633f}.cr-n.z{color:#8a95a6;font-weight:600}
.cr-score{display:flex;align-items:center;gap:8px;min-width:150px}
.cr-score b{min-width:30px;font-size:15px;font-weight:800;color:var(--navy)}
.cr-meter{flex:1;height:7px;background:#e8edf3;border-radius:5px;overflow:hidden}.cr-meter i{display:block;height:100%}
.cr-badge{display:inline-block;padding:3px 11px;border-radius:20px;font-size:12.5px;font-weight:700;white-space:nowrap}
.cr-badge.critical{background:#fde2e2;color:#8f1d1d}.cr-badge.high{background:#ffe9d0;color:#8a4708}.cr-badge.medium{background:#fff1bf;color:#765500}.cr-badge.low{background:#d8f1e3;color:#14633f}
.cr-link{padding:3px 9px;border:1px solid var(--line);border-radius:6px;color:var(--navy);text-decoration:none;font-size:12.5px;font-weight:650;white-space:nowrap;background:#fff}
.cr-link:hover{background:var(--brand);border-color:var(--brand);color:#fff}
.cr-alert{background:#fde8e8;border:1px solid #f1b8b8;color:#8f1d1d;padding:8px 11px;border-radius:8px;margin-bottom:10px;font-size:12.5px}
.cr-empty{text-align:center;padding:22px!important;color:var(--ink2)!important}
.cr-foot{color:var(--ink2);font-size:11.5px;padding-top:9px;margin-top:10px;border-top:1px solid var(--line);display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px}
@media(max-width:900px){.cr-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:520px){.cr{padding:8px}.cr-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media print{.no-print,.cr-search,.sidebar,.navbar{display:none!important}.cr{padding:0}}
</style>

<div class="cr">
    <div class="cr-top">
        <div>
            <h1><i class="bi bi-buildings me-2" style="color:var(--brand)"></i>Client Risk Dashboard</h1>
            <small>Risk exposure per active client, ranked by weighted score</small>
        </div>
        <div class="d-flex gap-1 no-print">
            <a href="risk_dashboard.php" class="cr-btn"><i class="bi bi-speedometer2"></i> Dashboard</a>
            <button type="button" class="cr-btn" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
        </div>
    </div>

    <?php if ($errorMessage !== ''): ?>
        <div class="cr-alert"><i class="bi bi-exclamation-triangle me-1"></i><?= h($errorMessage) ?></div>
    <?php endif; ?>

    <div class="cr-kpis">
        <div class="cr-kpi t"><b><?= number_format($tot['clients']) ?></b><span>Active clients</span></div>
        <div class="cr-kpi c"><b><?= number_format($tot['critical']) ?></b><span>Critical risks</span></div>
        <div class="cr-kpi h"><b><?= number_format($tot['high']) ?></b><span>High risks</span></div>
        <div class="cr-kpi m"><b><?= number_format($tot['medium']) ?></b><span>Medium risks</span></div>
        <div class="cr-kpi l"><b><?= number_format($tot['low']) ?></b><span>Low risks</span></div>
    </div>

    <div class="cr-panel">
        <div class="cr-th">
            <h3>Risk by Client</h3>
            <input type="search" id="crSearch" class="cr-search no-print" placeholder="Search client…" aria-label="Search client">
        </div>
        <div class="cr-wrap">
            <table class="cr-table" id="crTable">
                <thead>
                    <tr>
                        <th>Client</th>
                        <th>Engagements</th>
                        <th>Critical</th>
                        <th>High</th>
                        <th>Medium</th>
                        <th>Low</th>
                        <th>Risk Score</th>
                        <th>Overall</th>
                        <th class="no-print"></th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($clientRisks): foreach ($clientRisks as $row):
                    $score = (int)$row['risk_score'];
                    $c = (int)$row['critical_risks']; $hi = (int)$row['high_risks'];
                    $m = (int)$row['medium_risks'];   $l  = (int)$row['low_risks'];

                    if     ($c  > 0) { $level = 'Critical'; $bar = '#dc2626'; }
                    elseif ($hi > 0) { $level = 'High';     $bar = '#f97316'; }
                    elseif ($m  > 0) { $level = 'Medium';   $bar = '#eab308'; }
                    else             { $level = 'Low';      $bar = '#16a34a'; }
                    $w = round($score / $maxScore * 100);

                    $cell = fn(int $n, string $cls) => '<span class="cr-n ' . ($n > 0 ? $cls : 'z') . '">' . $n . '</span>';
                ?>
                    <tr>
                        <td class="cr-name"><?= h($row['company_name']) ?></td>
                        <td><?= (int)$row['total_engagements'] ?></td>
                        <td><?= $cell($c, 'c') ?></td>
                        <td><?= $cell($hi, 'h') ?></td>
                        <td><?= $cell($m, 'm') ?></td>
                        <td><?= $cell($l, 'l') ?></td>
                        <td>
                            <div class="cr-score">
                                <b><?= $score ?></b>
                                <div class="cr-meter"><i style="width:<?= $w ?>%;background:<?= $bar ?>"></i></div>
                            </div>
                        </td>
                        <td><span class="cr-badge <?= strtolower($level) ?>"><?= $level ?></span></td>
                        <td class="no-print"><a class="cr-link" href="risk_register.php?client_id=<?= (int)$row['client_id'] ?>"><i class="bi bi-eye"></i> Risks</a></td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="9" class="cr-empty">No client risk records available.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="cr-foot">
        <span>KG Certified Audit Firm</span>
        <span>Score: Critical 10 · High 7 · Medium 4 · Low 1</span>
        <span>Generated: <?= date('d M Y H:i') ?></span>
    </div>
</div>

<script>
document.getElementById('crSearch')?.addEventListener('input', function () {
    var q = this.value.toLowerCase();
    document.querySelectorAll('#crTable tbody tr').forEach(function (tr) {
        var n = tr.querySelector('.cr-name');
        if (n) tr.style.display = n.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>