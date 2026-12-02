

<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');


// ======================================================
// HAB AUDIT ERP - AUDIT DASHBOARD
// ======================================================

// AUTHENTICATION
require_once __DIR__ . '/../../includes/auth.php';
require_login();

// DATABASE CONNECTION
require_once __DIR__ . '/../../database.php';
require_once __DIR__ . '/../../includes/header-1.php';

// ------------------------------------------------------
// DATA: one grouped query per table instead of eleven counts
// ------------------------------------------------------
$loadError = false;
$engagements = $risks = $findings = [];

try {
    $engagements = $conn->query("SELECT status, COUNT(*) FROM audit_engagements GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
    $risks       = $conn->query("SELECT risk_level, COUNT(*) FROM audit_risks GROUP BY risk_level")->fetchAll(PDO::FETCH_KEY_PAIR);
    $findings    = $conn->query("SELECT status, COUNT(*) FROM audit_findings GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (Throwable $e) {
    error_log('Audit dashboard query failed: ' . $e->getMessage());
    $loadError = true;
}

$n = static fn(array $rows, string $key): int => (int)($rows[$key] ?? 0);

$planned   = $n($engagements, 'Planned');
$ongoing   = $n($engagements, 'Ongoing');
$completed = $n($engagements, 'Completed');
$totalEng  = array_sum(array_map('intval', $engagements));

$critical = $n($risks, 'Critical');
$high     = $n($risks, 'High');
$medium   = $n($risks, 'Medium');
$low      = $n($risks, 'Low');

$open     = $n($findings, 'Open');
$progress = $n($findings, 'In Progress');
$resolved = $n($findings, 'Resolved');

$isAdmin = strtolower(trim($_SESSION['role'] ?? '')) === 'administrator';

// Chart definitions: one source for the charts and their text summaries
$charts = [
    'engagement' => ['labels' => ['Planned', 'Ongoing', 'Completed'],
                     'data'   => [$planned, $ongoing, $completed],
                     'colors' => ['#9aa8bc', '#1d4f91', '#0f766e']],
    'risk'       => ['labels' => ['Critical', 'High', 'Medium', 'Low'],
                     'data'   => [$critical, $high, $medium, $low],
                     'colors' => ['#b42318', '#d9622b', '#c99a1b', '#0f766e']],
    'finding'    => ['labels' => ['Open', 'In progress', 'Resolved'],
                     'data'   => [$open, $progress, $resolved],
                     'colors' => ['#b42318', '#c99a1b', '#0f766e']],
];
?>

<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&family=Source+Serif+4:opsz,wght@8..60,600;8..60,700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>

<style>
.dash{--ink:#0f1f38;--text:#2b3a50;--muted:#5a6a82;--line:#dde3ec;--paper:#f4f6f9;--tick:#0f766e;--pen:#b42318;
      font-family:'IBM Plex Sans',system-ui,sans-serif;color:var(--text);background:var(--paper);min-height:100vh;width:100%;max-width:none;padding:28px 24px 32px 24px}
.dash-main{flex:1 1 0;min-width:0;max-width:100%}
.dash h1,.dash h2{font-family:'Source Serif 4',Georgia,serif;color:var(--ink)}
.dash-head{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap;margin-bottom:28px}
.dash-head h1{font-size:28px;font-weight:700;margin:0}
.dash-head p{margin:2px 0 0;color:var(--muted);font-size:15px}
.dash-btn{display:inline-flex;align-items:center;gap:8px;background:var(--ink);color:#fff;border-radius:6px;padding:10px 18px;font-size:14px;font-weight:600;text-decoration:none}
.dash-btn:hover{background:#1b2f4f;color:#fff}
.dash :focus-visible{outline:3px solid #5b9cf5;outline-offset:2px}

.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:28px}
.kpi{background:#fff;border:1px solid var(--line);border-top:3px solid var(--accent,var(--ink));border-radius:4px;padding:18px 20px}
.kpi-label{display:flex;align-items:center;gap:8px;color:var(--muted);font-size:14px;font-weight:500}
.kpi-label i{color:var(--accent,var(--ink));font-size:16px}
.kpi-value{font-family:'Source Serif 4',Georgia,serif;font-size:36px;font-weight:700;color:var(--ink);line-height:1.1;margin-top:8px}
.kpi-note{color:var(--muted);font-size:13px;margin-top:2px}

.panels{display:grid;grid-template-columns:repeat(3,1fr);gap:16px}
.panel{background:#fff;border:1px solid var(--line);border-radius:4px;padding:20px 22px}
.panel h2{font-size:18px;font-weight:600;margin:0 0 4px}
.panel-sub{color:var(--muted);font-size:13px;margin:0 0 14px}
.chart-box{position:relative;height:230px}
.legend-list{list-style:none;margin:16px 0 0;padding:0;border-top:1px solid var(--line)}
.legend-list li{display:flex;align-items:center;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--line);font-size:14px}
.legend-list li:last-child{border-bottom:0}
.swatch{display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:9px}
.legend-list strong{color:var(--ink);font-weight:600}
.empty{display:grid;place-items:center;height:230px;color:var(--muted);font-size:14px;text-align:center;border:1px dashed var(--line);border-radius:4px}

@media(max-width:1199px){.panels{grid-template-columns:1fr 1fr}}
@media(max-width:991px){.kpis{grid-template-columns:1fr 1fr}}
@media(max-width:640px){.dash{padding:20px 14px}.kpis,.panels{grid-template-columns:1fr}}
</style>

<div class="container-fluid">
<div class="row">

<?php require_once __DIR__ . '/../../includes/sidebar-1.php'; ?>

<main class="col-md-10 px-0 dash-main">
<div class="dash">

    <!-- Page header -->
    <div class="dash-head">
        <div>
            <h1>Audit dashboard module /dashboard/index.php</h1>
            <p>Current position across engagements, risks and findings.</p>
        </div>
        <?php if ($isAdmin): ?>
        <a href="/audit_erp/modules/users/create_user.php" class="dash-btn">
            <i class="bi bi-person-plus" aria-hidden="true"></i> Create user
        </a>
        <?php endif; ?>
    </div>

    <?php if ($loadError): ?>
    <div class="alert alert-danger" role="alert">
        The dashboard figures could not be loaded. Please refresh the page or contact your administrator if this continues.
    </div>
    <?php endif; ?>

    <!-- Key figures -->
    <section class="kpis" aria-label="Key figures">
        <div class="kpi" style="--accent:#1d4f91">
            <div class="kpi-label"><i class="bi bi-briefcase" aria-hidden="true"></i> Total engagements</div>
            <div class="kpi-value"><?= $totalEng ?></div>
            <div class="kpi-note"><?= $planned ?> planned</div>
        </div>
        <div class="kpi" style="--accent:#1d4f91">
            <div class="kpi-label"><i class="bi bi-hourglass-split" aria-hidden="true"></i> Ongoing audits</div>
            <div class="kpi-value"><?= $ongoing ?></div>
            <div class="kpi-note"><?= $completed ?> completed</div>
        </div>
        <div class="kpi" style="--accent:#c99a1b">
            <div class="kpi-label"><i class="bi bi-exclamation-circle" aria-hidden="true"></i> Open findings</div>
            <div class="kpi-value"><?= $open ?></div>
            <div class="kpi-note"><?= $progress ?> in progress</div>
        </div>
        <div class="kpi" style="--accent:#b42318">
            <div class="kpi-label"><i class="bi bi-shield-exclamation" aria-hidden="true"></i> Critical risks</div>
            <div class="kpi-value"><?= $critical ?></div>
            <div class="kpi-note"><?= $high ?> high</div>
        </div>
    </section>

    <!-- Charts, each with a text equivalent -->
    <div class="panels">
        <?php
        $panels = [
            'engagement' => ['Engagement status', 'All audit engagements by stage'],
            'risk'       => ['Risk levels',       'Recorded risks by rating'],
            'finding'    => ['Findings by status', 'Progress on audit findings'],
        ];
        foreach ($panels as $key => [$title, $sub]):
            $c = $charts[$key];
            $sum = array_sum($c['data']);
        ?>
        <section class="panel" aria-labelledby="h-<?= $key ?>">
            <h2 id="h-<?= $key ?>"><?= htmlspecialchars($title) ?></h2>
            <p class="panel-sub"><?= htmlspecialchars($sub) ?></p>

            <?php if ($sum > 0): ?>
                <div class="chart-box">
                    <canvas id="chart-<?= $key ?>" role="img"
                            aria-label="<?= htmlspecialchars($title) ?>: see the list below for the figures"></canvas>
                </div>
            <?php else: ?>
                <div class="empty">No records yet.</div>
            <?php endif; ?>

            <ul class="legend-list">
                <?php foreach ($c['labels'] as $i => $label): ?>
                <li>
                    <span><span class="swatch" style="background:<?= $c['colors'][$i] ?>"></span><?= htmlspecialchars($label) ?></span>
                    <strong><?= (int)$c['data'][$i] ?></strong>
                </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php endforeach; ?>
    </div>

</div>
</main>

</div>
</div>

<script>
// Charts are drawn from the same PHP arrays as the text lists above
const dashCharts = <?= json_encode($charts, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

Chart.defaults.font.family = "'IBM Plex Sans', system-ui, sans-serif";
Chart.defaults.color = '#5a6a82';

function drawChart(key, type) {
    const el = document.getElementById('chart-' + key);
    if (!el) return;                      // panel shows its empty state

    const c = dashCharts[key];
    const isBar = type === 'bar';

    new Chart(el, {
        type: type,
        data: {
            labels: c.labels,
            datasets: [{
                label: 'Total',
                data: c.data,
                backgroundColor: c.colors,
                borderWidth: isBar ? 0 : 2,
                borderColor: '#fff',
                borderRadius: isBar ? 4 : 0,
                maxBarThickness: 48
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: reduceMotion ? false : { duration: 500 },
            cutout: isBar ? undefined : '66%',
            plugins: { legend: { display: false } },   // the list beneath is the legend
            scales: isBar ? {
                x: { grid: { display: false } },
                y: { beginAtZero: true, grid: { color: '#eef1f6' }, ticks: { precision: 0 } }
            } : {}
        }
    });
}

drawChart('engagement', 'doughnut');
drawChart('risk',       'doughnut');
drawChart('finding',    'bar');
</script>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>
