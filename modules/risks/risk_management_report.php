<?php
/**
 * KG AUDIT FIRM & ASSURANCE | AUDIT RISK MANAGEMENT REPORT
 * Report-only presentation. Uses existing clients, audit_engagements and audit_risks tables.
 */
declare(strict_types=1);

ob_start();
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

try {
    require_once __DIR__ . '/../../includes/auth.php';
    require_audit_management();
    require_once __DIR__ . '/../../config/database.php';

    if (!isset($conn) || !($conn instanceof PDO)) {
        throw new RuntimeException('Database connection is unavailable.');
    }
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    if (!function_exists('h')) {
        function h($value): string {
            return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
        }
    }

    $stats = [
        'total_clients'=>0, 'total_engagements'=>0, 'active_engagements'=>0,
        'total_risks'=>0, 'critical_risks'=>0, 'high_risks'=>0,
        'medium_risks'=>0, 'low_risks'=>0, 'open_risks'=>0
    ];
    $riskByLevel = $recentRisks = $clientRisks = $engagementRisks = [];
    $errorMessage = '';

    try {
        $stats['total_clients'] = (int)$conn->query(
            "SELECT COUNT(*) FROM clients WHERE status = 'Active'"
        )->fetchColumn();

        $row = $conn->query("
            SELECT COUNT(*) AS total_engagements,
                   COALESCE(SUM(CASE WHEN status='Ongoing' THEN 1 ELSE 0 END),0) AS active_engagements
            FROM audit_engagements
            WHERE is_deleted=0 AND status <> 'Cancelled'
        ")->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $stats['total_engagements'] = (int)$row['total_engagements'];
            $stats['active_engagements'] = (int)$row['active_engagements'];
        }

        $row = $conn->query("
            SELECT COUNT(r.risk_id) AS total_risks,
              COALESCE(SUM(CASE WHEN r.risk_level='Critical' THEN 1 ELSE 0 END),0) AS critical_risks,
              COALESCE(SUM(CASE WHEN r.risk_level='High' THEN 1 ELSE 0 END),0) AS high_risks,
              COALESCE(SUM(CASE WHEN r.risk_level='Medium' THEN 1 ELSE 0 END),0) AS medium_risks,
              COALESCE(SUM(CASE WHEN r.risk_level='Low' THEN 1 ELSE 0 END),0) AS low_risks,
              COALESCE(SUM(CASE WHEN r.status='Open' THEN 1 ELSE 0 END),0) AS open_risks
            FROM audit_risks r
            INNER JOIN audit_engagements e ON e.engagement_id=r.engagement_id
            WHERE e.is_deleted=0 AND e.status <> 'Cancelled'
        ")->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            foreach ($row as $key=>$value) {
                if (array_key_exists($key,$stats)) $stats[$key]=(int)$value;
            }
        }

        $riskByLevel = $conn->query("
            SELECT r.risk_level, COUNT(r.risk_id) AS total
            FROM audit_risks r
            INNER JOIN audit_engagements e ON e.engagement_id=r.engagement_id
            WHERE e.is_deleted=0 AND e.status <> 'Cancelled'
            GROUP BY r.risk_level ORDER BY total DESC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $recentRisks = $conn->query("
            SELECT r.risk_id,r.risk_title,r.risk_description,r.risk_level,r.status,r.created_at,
                   e.engagement_title,e.engagement_ref,c.company_name
            FROM audit_risks r
            INNER JOIN audit_engagements e ON e.engagement_id=r.engagement_id
            INNER JOIN clients c ON c.client_id=e.client_id
            WHERE e.is_deleted=0 AND e.status <> 'Cancelled'
            ORDER BY r.created_at DESC,r.risk_id DESC LIMIT 10
        ")->fetchAll(PDO::FETCH_ASSOC);

        $clientRisks = $conn->query("
            SELECT c.client_id,c.company_name,
              COUNT(DISTINCT e.engagement_id) AS engagement_count,
              COUNT(r.risk_id) AS total_risks,
              COALESCE(SUM(CASE WHEN r.risk_level='Critical' THEN 1 ELSE 0 END),0) AS critical_risks,
              COALESCE(SUM(CASE WHEN r.risk_level='High' THEN 1 ELSE 0 END),0) AS high_risks
            FROM clients c
            LEFT JOIN audit_engagements e ON e.client_id=c.client_id
              AND e.is_deleted=0 AND e.status <> 'Cancelled'
            LEFT JOIN audit_risks r ON r.engagement_id=e.engagement_id
            WHERE c.status='Active'
            GROUP BY c.client_id,c.company_name
            HAVING COUNT(r.risk_id)>0
            ORDER BY critical_risks DESC,high_risks DESC,total_risks DESC LIMIT 10
        ")->fetchAll(PDO::FETCH_ASSOC);

        $engagementRisks = $conn->query("
            SELECT e.engagement_id,e.engagement_ref,e.engagement_title,e.audit_year,e.status,
              c.company_name,COUNT(r.risk_id) AS total_risks,
              COALESCE(SUM(CASE WHEN r.risk_level='Critical' THEN 1 ELSE 0 END),0) AS critical_risks,
              COALESCE(SUM(CASE WHEN r.risk_level='High' THEN 1 ELSE 0 END),0) AS high_risks
            FROM audit_engagements e
            INNER JOIN clients c ON c.client_id=e.client_id
            LEFT JOIN audit_risks r ON r.engagement_id=e.engagement_id
            WHERE e.is_deleted=0 AND e.status <> 'Cancelled'
            GROUP BY e.engagement_id,e.engagement_ref,e.engagement_title,e.audit_year,e.status,c.company_name
            HAVING COUNT(r.risk_id)>0
            ORDER BY critical_risks DESC,high_risks DESC,total_risks DESC LIMIT 10
        ")->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log('[HAB Risk Report] '.$e->getMessage());
        $errorMessage = 'Some report information could not be loaded. Please contact the system administrator.';
    }

    $levelTotals = [];
    foreach ($riskByLevel as $r) $levelTotals[(string)($r['risk_level']??'')] = (int)$r['total'];
    $levels = [
        'Critical'=>['color'=>'#b42318','badge'=>'critical'],
        'High'=>['color'=>'#c65d0b','badge'=>'high'],
        'Medium'=>['color'=>'#946200','badge'=>'medium'],
        'Low'=>['color'=>'#147a51','badge'=>'low']
    ];
    $generatedAt = date('d M Y, H:i');
} catch (Throwable $e) {
    error_log('[HAB Risk Report Fatal] '.$e->getMessage());
    while (ob_get_level()>0) ob_end_clean();
    http_response_code(500);
    exit('The risk report could not be opened. Please contact the system administrator.');
}
while (ob_get_level()>0) ob_end_clean();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Audit Risk Management Report | HAB Audit &amp; Assurance</title>
<style>
:root{--navy:#17365d;--navy2:#102844;--blue:#245b91;--ink:#202b38;--muted:#667085;--line:#d9e0e8}
*{box-sizing:border-box}
body{margin:0;background:#edf1f5;color:var(--ink);font:13px/1.5 Arial,Helvetica,sans-serif}
.toolbar{width:min(1180px,calc(100% - 36px));margin:18px auto 0;display:flex;justify-content:flex-end;gap:9px}
.btn{border:0;border-radius:6px;padding:10px 16px;font-weight:700;cursor:pointer}
.btn-primary{background:var(--navy);color:#fff}.btn-light{background:#e7edf4;color:var(--navy2)}
.page{width:min(1180px,calc(100% - 36px));margin:14px auto 28px;background:#fff;border:1px solid #e2e7ee;box-shadow:0 8px 30px rgba(16,40,68,.08)}
.hero{padding:28px 38px 22px;color:#fff;background:linear-gradient(120deg,var(--navy2),var(--blue));border-bottom:5px solid #c6a45b}
.brand{margin:0;font-size:21px;font-weight:800;letter-spacing:1px}.tagline{margin:4px 0 20px;color:#dce7f2;font-size:11px;letter-spacing:.4px}
.hero h1{margin:0;font-size:25px;letter-spacing:.3px}.subtitle{margin:5px 0 0;color:#e3ebf4}
.meta{display:flex;flex-wrap:wrap;gap:10px 22px;margin-top:18px;padding-top:12px;border-top:1px solid #ffffff45;color:#e6edf5;font-size:11px}
.content{padding:26px 38px 32px}.section{margin-bottom:27px}
.section-title{display:flex;align-items:center;gap:9px;margin:0 0 13px;padding-bottom:9px;border-bottom:2px solid var(--navy);color:var(--navy);font-size:15px;text-transform:uppercase;letter-spacing:.4px}
.num{display:inline-flex;width:25px;height:25px;align-items:center;justify-content:center;border-radius:50%;background:var(--navy);color:#fff;font-size:11px}
.grid{display:grid;grid-template-columns:repeat(4,1fr);gap:11px}.metric{padding:13px 15px;border:1px solid var(--line);border-left:4px solid var(--blue);border-radius:5px}
.metric.critical{border-left-color:#b42318}.metric.high{border-left-color:#c65d0b}.metric.medium{border-left-color:#946200}.metric.low{border-left-color:#147a51}.metric.open{border-left-color:#8b1e2d}
.label{font-size:10px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.4px}.value{margin-top:4px;font-size:25px;font-weight:800;color:var(--navy2)}.hint{font-size:10px;color:var(--muted)}
.distribution{display:grid;gap:12px}.dist-row{display:grid;grid-template-columns:90px 1fr 105px;gap:12px;align-items:center}.track{height:12px;background:#edf0f4;border-radius:20px;overflow:hidden}.bar{height:100%;border-radius:20px}.dist-count{text-align:right;color:var(--muted);font-size:11px}
.table-wrap{width:100%;overflow-x:auto}table{width:100%;border-collapse:collapse}thead th{padding:9px;background:#eaf0f6;color:var(--navy2);border:1px solid var(--line);text-align:left;font-size:10px;text-transform:uppercase;letter-spacing:.3px}
tbody td{padding:9px;border:1px solid var(--line);vertical-align:top}tbody tr:nth-child(even){background:#fafbfd}
.strong{font-weight:700;color:#26384d}.sub{display:block;margin-top:3px;color:var(--muted);font-size:10px}
.badge{display:inline-block;padding:3px 8px;border-radius:20px;font-size:10px;font-weight:700;white-space:nowrap}
.b-critical{background:#fde8e7;color:#9f1c16}.b-high{background:#fff0df;color:#a34b00}.b-medium{background:#fff7d6;color:#805b00}.b-low{background:#e5f5ec;color:#12633f}.b-open{background:#fde8e7;color:#9f1c16}.b-other{background:#edf1f5;color:#475467}
.empty{padding:20px;text-align:center;color:var(--muted);background:#fafbfd;border:1px dashed var(--line)}
.note{padding:12px 14px;background:#f4f7fb;border-left:3px solid var(--blue);color:#475467;font-size:11px}
.footer{display:flex;justify-content:space-between;gap:15px;padding:14px 38px;border-top:1px solid var(--line);color:var(--muted);font-size:10px}
@media(max-width:760px){.page,.toolbar{width:calc(100% - 16px)}.hero,.content{padding-left:17px;padding-right:17px}.grid{grid-template-columns:repeat(2,1fr)}.footer{padding:12px 17px;flex-direction:column}}
@media print{
 @page{size:A4 landscape;margin:12mm}
 html,body{margin:0!important;padding:0!important;background:#fff!important}
 body{-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}
 .toolbar{display:none!important}
 .page{width:100%!important;max-width:none!important;margin:0!important;border:0!important;box-shadow:none!important}
 .hero{padding:17px 22px}.content{padding:17px 22px}.footer{padding:10px 22px}
 .section{break-inside:avoid-page}tr{break-inside:avoid}thead{display:table-header-group}
 .table-wrap{overflow:visible}
}
</style>
</head>
<body>
<div class="toolbar">
 <button class="btn btn-primary" type="button" onclick="window.print()">Print / Save as PDF</button>
 <button class="btn btn-light" type="button" onclick="history.back()">Back</button>
</div>
<main class="page">
<header class="hero">
 <p class="brand">KG AUDIT FIRM &amp; ASSURANCE</p>
 <p class="tagline">Smarter Auditing. Stronger Assurance.</p>
 <h1>AUDIT RISK MANAGEMENT REPORT</h1>
 <p class="subtitle">Risk exposure, identified risks and engagement-level analysis</p>
 <div class="meta">
  <span><strong>Generated:</strong> <?= h($generatedAt) ?></span>
  <span><strong>Coverage:</strong> Active and non-cancelled audit engagements</span>
  <span><strong>Classification:</strong> Confidential</span>
 </div>
</header>
<div class="content">
<?php if($errorMessage!==''): ?><div class="note" style="border-left-color:#b42318;color:#9f1c16;margin-bottom:18px"><?= h($errorMessage) ?></div><?php endif; ?>

<section class="section">
 <h2 class="section-title"><span class="num">01</span> Executive risk summary</h2>
 <div class="grid">
  <div class="metric"><div class="label">Active clients</div><div class="value"><?= number_format($stats['total_clients']) ?></div><div class="hint">Registered active clients</div></div>
  <div class="metric"><div class="label">Audit engagements</div><div class="value"><?= number_format($stats['total_engagements']) ?></div><div class="hint"><?= number_format($stats['active_engagements']) ?> ongoing engagements</div></div>
  <div class="metric"><div class="label">Identified risks</div><div class="value"><?= number_format($stats['total_risks']) ?></div><div class="hint">Recorded audit risks</div></div>
  <div class="metric open"><div class="label">Open risks</div><div class="value"><?= number_format($stats['open_risks']) ?></div><div class="hint">Awaiting further action</div></div>
 </div>
 <div class="grid" style="margin-top:11px">
 <?php foreach(['Critical','High','Medium','Low'] as $level): $key=strtolower($level); ?>
  <div class="metric <?= h($key) ?>"><div class="label"><?= h($level) ?> risks</div><div class="value"><?= number_format($stats[$key.'_risks']) ?></div><div class="hint">Recorded risk rating</div></div>
 <?php endforeach; ?>
 </div>
</section>

<section class="section">
 <h2 class="section-title"><span class="num">02</span> Risk distribution by severity</h2>
 <?php if($stats['total_risks']>0): ?><div class="distribution">
 <?php foreach($levels as $level=>$cfg): $count=$levelTotals[$level]??0; $pct=$stats['total_risks']?($count/$stats['total_risks'])*100:0; ?>
  <div class="dist-row"><strong><?= h($level) ?></strong><div class="track"><div class="bar" style="width:<?= h(number_format($pct,2,'.','')) ?>%;background:<?= h($cfg['color']) ?>"></div></div><div class="dist-count"><?= number_format($count) ?> (<?= number_format($pct,1) ?>%)</div></div>
 <?php endforeach; ?></div><?php else: ?><div class="empty">No risk records are available.</div><?php endif; ?>
</section>

<section class="section">
 <h2 class="section-title"><span class="num">03</span> Recently identified risks</h2>
 <?php if($recentRisks): ?><div class="table-wrap"><table>
 <thead><tr><th>Risk / description</th><th>Client</th><th>Audit engagement</th><th>Risk level</th><th>Status</th><th>Date identified</th></tr></thead><tbody>
 <?php foreach($recentRisks as $risk):
  $level=(string)($risk['risk_level']??'');
  $bc=['Critical'=>'b-critical','High'=>'b-high','Medium'=>'b-medium','Low'=>'b-low'][$level]??'b-other';
  $status=(string)($risk['status']??'Unknown'); $sc=strtolower($status)==='open'?'b-open':'b-other';
  $ts=!empty($risk['created_at'])?strtotime((string)$risk['created_at']):false;
 ?>
 <tr>
  <td><span class="strong"><?= h($risk['risk_title']??'Untitled risk') ?></span><?php if(!empty($risk['risk_description'])): ?><span class="sub"><?= h($risk['risk_description']) ?></span><?php endif; ?></td>
  <td><?= h($risk['company_name']??'Not assigned') ?></td>
  <td><?= h($risk['engagement_title']??'Not assigned') ?><?php if(!empty($risk['engagement_ref'])): ?><span class="sub"><?= h($risk['engagement_ref']) ?></span><?php endif; ?></td>
  <td><span class="badge <?= h($bc) ?>"><?= h($level?:'Not specified') ?></span></td>
  <td><span class="badge <?= h($sc) ?>"><?= h($status) ?></span></td>
  <td><?= $ts?h(date('d M Y',$ts)):'—' ?></td>
 </tr>
 <?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">No identified risks were found.</div><?php endif; ?>
</section>

<section class="section">
 <h2 class="section-title"><span class="num">04</span> Risk exposure by client</h2>
 <?php if($clientRisks): ?><div class="table-wrap"><table>
 <thead><tr><th>Client</th><th>Engagements</th><th>Total risks</th><th>Critical</th><th>High</th></tr></thead><tbody>
 <?php foreach($clientRisks as $client): ?><tr>
  <td class="strong"><?= h($client['company_name']) ?></td><td><?= number_format((int)$client['engagement_count']) ?></td><td><?= number_format((int)$client['total_risks']) ?></td>
  <td><strong style="color:#b42318"><?= number_format((int)$client['critical_risks']) ?></strong></td>
  <td><strong style="color:#c65d0b"><?= number_format((int)$client['high_risks']) ?></strong></td>
 </tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">No client risk data is available.</div><?php endif; ?>
</section>

<section class="section">
 <h2 class="section-title"><span class="num">05</span> Risk exposure by audit engagement</h2>
 <?php if($engagementRisks): ?><div class="table-wrap"><table>
 <thead><tr><th>Reference</th><th>Engagement</th><th>Client</th><th>Audit year</th><th>Total risks</th><th>Critical</th><th>High</th><th>Status</th></tr></thead><tbody>
 <?php foreach($engagementRisks as $eng): ?><tr>
  <td><?= h($eng['engagement_ref']?:('#'.$eng['engagement_id'])) ?></td><td class="strong"><?= h($eng['engagement_title']) ?></td><td><?= h($eng['company_name']) ?></td>
  <td><?= h($eng['audit_year']??'N/A') ?></td><td><?= number_format((int)$eng['total_risks']) ?></td>
  <td><strong style="color:#b42318"><?= number_format((int)$eng['critical_risks']) ?></strong></td>
  <td><strong style="color:#c65d0b"><?= number_format((int)$eng['high_risks']) ?></strong></td><td><?= h($eng['status']) ?></td>
 </tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">No engagement risk data is available.</div><?php endif; ?>
</section>

<div class="note"><strong>Basis of preparation:</strong> This report summarises records in the <strong>audit_risks</strong> table linked to audit engagements that are not deleted or cancelled. Counts reflect the risk ratings and statuses recorded in the system at the time of generation.</div>
</div>
<footer class="footer"><span><strong>KG AUDIT FIRM &amp; ASSURANCE</strong> | Confidential audit documentation</span><span>Audit Risk Management Report | <?= h($generatedAt) ?></span></footer>
</main>
</body>
</html>
