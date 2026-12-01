
<?php
// ======================================================
// KG CERTIFIED AUDIT FIRM - HAB AUDIT ERP
// PUBLIC LANDING PAGE   (htdocs/index.php)
// Shows no private data. The system itself sits behind login.
// ======================================================

if (session_status() === PHP_SESSION_NONE) session_start();

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$loggedIn = !empty($_SESSION['user_id']);
$userName = trim((string)($_SESSION['full_name'] ?? ''));

$primaryHref  = $loggedIn ? '/modules/dashboard/index.php' : '/login.php';
$primaryLabel = $loggedIn ? 'Open dashboard' : 'Sign in to the system';

function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

function icon(string $name): string {
    $paths = [
        'briefcase' => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>',
        'folder'    => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
        'alert'     => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        'search'    => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'chart'     => '<line x1="12" y1="20" x2="12" y2="10"/><line x1="18" y1="20" x2="18" y2="4"/><line x1="6" y1="20" x2="6" y2="16"/>',
        'users'     => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'lock'      => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'printer'   => '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'check'     => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
        'building'  => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01M12 6h.01M16 6h.01M8 10h.01M12 10h.01M16 10h.01M8 14h.01M12 14h.01M16 14h.01"/>',
        'arrow'     => '<line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>',
        'shield'    => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
    ];
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
         . ($paths[$name] ?? '') . '</svg>';
}

$features = [
    ['building',  'Client management',      'Keep every audit client in one register with TIN, registration number, sector and contact details.'],
    ['briefcase', 'Engagement control',     'Plan and track engagements by year and type, with references, partners and completion checkpoints.'],
    ['folder',    'Working papers',         'Document objective, procedures, sampling, balances per books and per audit, and the audit conclusion.'],
    ['search',    'Findings and follow-up', 'Record findings with recommendations, management comments, owners, due dates and evidence references.'],
    ['alert',     'Risk register',          'Rate risks from low to critical and keep them visible next to the engagements they affect.'],
    ['chart',     'Live dashboard',         'See engagements, risks, findings and overdue working papers at a glance, with a figure behind every chart.'],
    ['printer',   'Print-ready papers',     'Produce a compact, signed-off A4 working paper with preparer and reviewer lines in one click.'],
    ['users',     'Roles and permissions',  'Administrators, audit managers and auditors each see and do only what their role allows.'],
];

$steps = [
    ['Plan',     'Register the client and open the engagement with its year, type and reference.'],
    ['Document', 'Prepare working papers: procedures, sampling, balances and findings in one structured form.'],
    ['Review',   'Assign a reviewer, track open items and follow up until each finding is resolved.'],
    ['Report',   'Print signed-off papers and monitor progress from the dashboard.'],
];

$security = [
    ['lock',   'Sign-in required',        'All client data sits behind authentication. Nothing on this page exposes any record.'],
    ['users',  'Role-based access',       'Permissions follow the user\'s role, so staff reach only the modules they need.'],
    ['shield', 'Protected forms',         'Forms carry anti-forgery tokens and every entry is validated before it is saved.'],
    ['check',  'All-or-nothing saving',   'A working paper and its findings are saved together, so a failure never leaves half a record.'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>HAB Audit ERP | Audit software for KG Certified Audit Firm</title>
<meta name="description" content="HAB Audit ERP is the audit management software used by KG Certified Audit Firm: clients, engagements, working papers, risks and findings in one secure place. Designed and developed by Habtom Araya, FCCA.">
<meta name="theme-color" content="#0f1f38">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%230f1f38'/%3E%3Cpath d='M18 33l9 9 19-21' fill='none' stroke='%232dd4bf' stroke-width='7' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&family=Source+Serif+4:opsz,wght@8..60,600;8..60,700&display=swap" rel="stylesheet">
<style>
:root{--ink:#0f1f38;--ink2:#1b2f4f;--text:#2b3a50;--muted:#5a6a82;--line:#dde3ec;--paper:#f4f6f9;--teal:#0f766e;--teal2:#2dd4bf;--gold:#c99a1b;--red:#b42318;--radius:12px}
*{box-sizing:border-box}
html{scroll-behavior:smooth}
body{margin:0;font-family:'IBM Plex Sans',system-ui,-apple-system,'Segoe UI',sans-serif;color:var(--text);background:#fff;line-height:1.6;-webkit-font-smoothing:antialiased}
h1,h2,h3{font-family:'Source Serif 4',Georgia,serif;color:var(--ink);line-height:1.2;margin:0}
a{color:inherit}
.ic{width:22px;height:22px;flex-shrink:0}
.wrap{max-width:1180px;margin:0 auto;padding:0 24px}
.skip{position:absolute;left:-999px;top:8px;background:#fff;color:var(--ink);padding:10px 16px;border-radius:6px;z-index:100}
.skip:focus{left:8px}
:focus-visible{outline:3px solid #5b9cf5;outline-offset:3px}

/* NAV */
.nav{position:sticky;top:0;z-index:50;background:rgba(255,255,255,.92);backdrop-filter:blur(10px);border-bottom:1px solid var(--line)}
.nav .wrap{display:flex;align-items:center;justify-content:space-between;height:68px;gap:16px}
.brand{display:flex;align-items:center;gap:12px;text-decoration:none}
.brand-mark{width:38px;height:38px;border-radius:10px;background:var(--ink);display:grid;place-items:center;color:var(--teal2)}
.brand-mark .ic{width:22px;height:22px;stroke-width:2.6}
.brand b{display:block;font-family:'Source Serif 4',Georgia,serif;color:var(--ink);font-size:17px;line-height:1.1}
.brand small{display:block;color:var(--muted);font-size:11px;letter-spacing:.4px;text-transform:uppercase}
.links{display:flex;gap:26px;align-items:center}
.links a{text-decoration:none;font-size:14px;font-weight:500;color:var(--muted)}
.links a:hover{color:var(--ink)}
.links a.btn-primary{color:#fff;background:var(--teal);border-color:var(--teal);padding:10px 22px;font-weight:700;box-shadow:0 4px 14px rgba(15,118,110,.35)}
.links a.btn-primary:hover{color:#fff;background:#0b5d56;border-color:#0b5d56}
.btn{display:inline-flex;align-items:center;gap:9px;border-radius:8px;padding:12px 22px;font-size:15px;font-weight:600;text-decoration:none;border:1px solid transparent;transition:transform .15s,background .15s,box-shadow .15s;cursor:pointer}
.btn .ic{width:18px;height:18px}
.btn-primary{background:var(--ink);color:#fff}
.btn-primary:hover{background:var(--ink2);transform:translateY(-1px);box-shadow:0 8px 20px rgba(15,31,56,.25)}
.btn-ghost{background:#fff;color:var(--ink);border-color:var(--line)}
.btn-ghost:hover{background:var(--paper)}
.btn-light{background:#fff;color:var(--ink)}
.btn-light:hover{background:#e8fbf8;transform:translateY(-1px)}
.btn-sm{padding:9px 18px;font-size:14px}

/* HERO */
.hero{position:relative;overflow:hidden;background:radial-gradient(1200px 500px at 85% -10%,#1e4a7a 0,transparent 60%),linear-gradient(135deg,#0b1730,#12304a 55%,#0f4d5c);color:#fff;padding:84px 0 96px}
.hero::after{content:"";position:absolute;inset:0;background-image:linear-gradient(rgba(255,255,255,.04) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.04) 1px,transparent 1px);background-size:44px 44px;mask-image:linear-gradient(to bottom,#000,transparent 85%);-webkit-mask-image:linear-gradient(to bottom,#000,transparent 85%);pointer-events:none}
.hero .wrap{position:relative;z-index:1;display:grid;grid-template-columns:1.05fr .95fr;gap:56px;align-items:center}
.eyebrow{display:inline-flex;align-items:center;gap:8px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.18);padding:6px 14px;border-radius:30px;font-size:12px;letter-spacing:.6px;text-transform:uppercase;color:#bfe9e4}
.hero h1{color:#fff;font-size:clamp(34px,5vw,54px);font-weight:700;margin:20px 0 18px}
.hero h1 em{font-style:normal;color:var(--teal2)}
.hero p.lead{font-size:18px;color:rgba(255,255,255,.82);max-width:540px;margin:0 0 30px}
.cta{display:flex;gap:14px;flex-wrap:wrap}
.hero .btn-ghost{background:transparent;color:#fff;border-color:rgba(255,255,255,.35)}
.hero .btn-ghost:hover{background:rgba(255,255,255,.1)}
.welcome{margin-top:18px;color:#bfe9e4;font-size:14px}

/* HERO MOCK */
.mock{background:#fff;border-radius:14px;box-shadow:0 30px 70px rgba(0,0,0,.45);overflow:hidden;color:var(--text);transform:perspective(1400px) rotateY(-5deg) rotateX(2deg)}
.mock-bar{background:#eef2f7;padding:10px 14px;display:flex;align-items:center;gap:7px;border-bottom:1px solid var(--line)}
.mock-bar i{width:10px;height:10px;border-radius:50%;background:#cbd5e1;display:block}
.mock-bar span{margin-left:10px;font-size:11px;color:var(--muted)}
.mock-body{padding:18px}
.mock-kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:14px}
.mock-kpi{border:1px solid var(--line);border-top:3px solid var(--c,#1d4f91);border-radius:6px;padding:10px 12px}
.mock-kpi small{display:block;font-size:10px;color:var(--muted);text-transform:uppercase;letter-spacing:.3px}
.mock-kpi b{font-family:'Source Serif 4',Georgia,serif;font-size:24px;color:var(--ink)}
.mock-chart{border:1px solid var(--line);border-radius:6px;padding:12px}
.mock-chart small{font-size:11px;color:var(--muted)}
.bars{display:flex;align-items:flex-end;gap:12px;height:96px;margin-top:8px}
.bars span{flex:1;background:var(--c);border-radius:4px 4px 0 0;height:var(--h);animation:grow 1s ease-out both}
.mock-rows{margin-top:12px}
.mock-row{display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid var(--line);font-size:12px}
.mock-row:last-child{border-bottom:0}
.pill{font-size:10px;font-weight:600;padding:3px 9px;border-radius:20px;color:#fff;background:var(--c)}
.mock-note{text-align:center;font-size:11px;color:var(--muted);padding:8px;background:#fafbfc;border-top:1px solid var(--line)}
@keyframes grow{from{height:0}}

/* SECTIONS */
section{padding:84px 0}
.sec-head{max-width:680px;margin:0 auto 46px;text-align:center}
.sec-head .tag{display:inline-block;color:var(--teal);font-size:12px;font-weight:600;letter-spacing:.8px;text-transform:uppercase;margin-bottom:10px}
.sec-head h2{font-size:clamp(26px,3.4vw,36px);margin-bottom:12px}
.sec-head p{color:var(--muted);font-size:17px;margin:0}
.alt{background:var(--paper)}

.grid4{display:grid;grid-template-columns:repeat(4,1fr);gap:20px}
.card{background:#fff;border:1px solid var(--line);border-radius:var(--radius);padding:26px 24px;transition:transform .2s,box-shadow .2s,border-color .2s}
.card:hover{transform:translateY(-4px);box-shadow:0 14px 34px rgba(15,31,56,.1);border-color:#c5d0de}
.card .ico{width:46px;height:46px;border-radius:10px;background:#e8f3f2;color:var(--teal);display:grid;place-items:center;margin-bottom:16px}
.card h3{font-size:18px;margin-bottom:8px}
.card p{margin:0;color:var(--muted);font-size:14.5px}

/* STEPS */
.steps{display:grid;grid-template-columns:repeat(4,1fr);gap:20px;counter-reset:s;position:relative}
.step{position:relative;background:#fff;border:1px solid var(--line);border-radius:var(--radius);padding:26px 22px}
.step::before{counter-increment:s;content:counter(s);display:grid;place-items:center;width:38px;height:38px;border-radius:50%;background:var(--ink);color:#fff;font-family:'Source Serif 4',Georgia,serif;font-weight:700;margin-bottom:14px}
.step h3{font-size:19px;margin-bottom:6px}
.step p{margin:0;color:var(--muted);font-size:14.5px}

/* SPOTLIGHT */
.spot{display:grid;grid-template-columns:1fr 1fr;gap:56px;align-items:center}
.spot h2{font-size:clamp(26px,3.2vw,34px);margin-bottom:14px}
.spot p{color:var(--muted);font-size:16.5px}
.ticks{list-style:none;padding:0;margin:20px 0 0;display:grid;gap:12px}
.ticks li{display:flex;gap:12px;align-items:flex-start;font-size:15px}
.ticks .ic{color:var(--teal);width:20px;height:20px;margin-top:2px}
.paper{background:#fff;border:1px solid var(--line);border-radius:10px;box-shadow:0 20px 50px rgba(15,31,56,.12);padding:22px;font-size:12px}
.paper .ph{display:flex;justify-content:space-between;border-bottom:2px solid var(--ink);padding-bottom:10px;margin-bottom:12px}
.paper .ph b{font-family:'Source Serif 4',Georgia,serif;color:var(--ink);font-size:14px}
.paper table{width:100%;border-collapse:collapse;margin-bottom:10px}
.paper td,.paper th{border:1px solid #c9d2de;padding:5px 7px;text-align:left}
.paper th{background:#e9eef5;font-size:10px;text-transform:uppercase;color:var(--ink2)}
.paper .k{background:#f3f5f8;font-weight:600;width:22%}
.sign{display:flex;justify-content:space-between;margin-top:18px;font-size:11px;color:var(--muted)}

/* SECURITY */
.sec-dark{background:linear-gradient(135deg,#0b1730,#12304a);color:#fff}
.sec-dark .sec-head h2{color:#fff}
.sec-dark .sec-head p{color:rgba(255,255,255,.75)}
.sec-dark .sec-head .tag{color:var(--teal2)}
.sec-dark .card{background:rgba(255,255,255,.06);border-color:rgba(255,255,255,.14)}
.sec-dark .card:hover{background:rgba(255,255,255,.1);border-color:rgba(255,255,255,.28)}
.sec-dark .card h3{color:#fff}
.sec-dark .card p{color:rgba(255,255,255,.72)}
.sec-dark .card .ico{background:rgba(45,212,191,.14);color:var(--teal2)}

/* CTA */
.cta-band{background:linear-gradient(120deg,var(--teal),#0b5d6b);color:#fff;text-align:center;border-radius:18px;padding:56px 24px}
.cta-band h2{color:#fff;font-size:clamp(26px,3.4vw,36px);margin-bottom:10px}
.cta-band p{color:rgba(255,255,255,.88);margin:0 auto 26px;max-width:560px;font-size:17px}

/* FOOTER */
footer{background:#0b1730;color:rgba(255,255,255,.7);padding:46px 0 30px;font-size:14px}
footer .wrap{display:flex;justify-content:space-between;gap:30px;flex-wrap:wrap}
footer b{display:block;color:#fff;font-family:'Source Serif 4',Georgia,serif;font-size:18px;margin-bottom:4px}
footer .legal{width:100%;border-top:1px solid rgba(255,255,255,.12);padding-top:20px;margin-top:6px;font-size:13px}
footer .notice{max-width:420px}

@media(max-width:1020px){
  .hero .wrap,.spot{grid-template-columns:1fr}
  .mock{transform:none;max-width:560px}
  .grid4,.steps{grid-template-columns:repeat(2,1fr)}
}
@media(max-width:720px){
  .links a:not(.btn){display:none}
  section{padding:60px 0}
  .hero{padding:56px 0 64px}
  .grid4,.steps{grid-template-columns:1fr}
  .mock-kpis{grid-template-columns:1fr 1fr}
}
@media(prefers-reduced-motion:reduce){
  html{scroll-behavior:auto}
  *,*::before,*::after{animation:none!important;transition:none!important}
}
@media print{.nav,.cta-band{display:none}}
</style>
</head>
<body>
<a class="skip" href="#main">Skip to main content</a>

<!-- NAVIGATION -->
<header class="nav">
    <div class="wrap">
        <a class="brand" href="/" aria-label="HAB Audit ERP home">
            <span class="brand-mark"><?= icon('check') ?></span>
            <span><b>HAB Audit ERP  index.php adjucenthtdoc</b><small>KG Certified Audit Firm</small></span>
        </a>
        <nav class="links" aria-label="Main">
            <a href="#features">Features</a>
            <a href="#workflow">How it works</a>
            <a href="#working-papers">Working papers</a>
            <a href="#security">Security</a>
            <a class="btn btn-primary btn-sm" href="<?= h($primaryHref) ?>"><?= icon('lock') ?> <?= $loggedIn ? 'Dashboard' : 'Sign in' ?></a>
        </nav>
    </div>
</header>

<main id="main">

<!-- HERO -->
<div class="hero">
    <div class="wrap">
        <div>
            <span class="eyebrow"><?= icon('shield') ?> Smarter auditing. Stronger assurance.</span>
            <h1>One secure place for your <em>entire audit file</em></h1>
            <p class="lead">HAB Audit ERP brings clients, engagements, working papers, risks and findings together, so every audit is planned, documented and reviewed in the same system.</p>
            <div class="cta">
                <a class="btn btn-light" href="<?= h($primaryHref) ?>"><?= h($primaryLabel) ?> <?= icon('arrow') ?></a>
                <a class="btn btn-ghost" href="#features">Explore the system</a>
            </div>
            <?php if ($loggedIn): ?>
                <div class="welcome">Signed in<?= $userName !== '' ? ' as ' . h($userName) : '' ?>.</div>
            <?php endif; ?>
        </div>

        <!-- Illustrative preview only: static sample figures, not real data -->
        <div class="mock" role="img" aria-label="Illustration of the audit dashboard showing engagement totals, a findings chart and recent working papers">
            <div class="mock-bar"><i></i><i></i><i></i><span>Audit dashboard</span></div>
            <div class="mock-body">
                <div class="mock-kpis">
                    <div class="mock-kpi" style="--c:#1d4f91"><small>Engagements</small><b>24</b></div>
                    <div class="mock-kpi" style="--c:#c99a1b"><small>Open findings</small><b>11</b></div>
                    <div class="mock-kpi" style="--c:#0f766e"><small>Working papers</small><b>86</b></div>
                </div>
                <div class="mock-chart">
                    <small>Findings by status</small>
                    <div class="bars">
                        <span style="--h:78%;--c:#b42318"></span>
                        <span style="--h:52%;--c:#c99a1b"></span>
                        <span style="--h:92%;--c:#0f766e"></span>
                        <span style="--h:36%;--c:#1d4f91"></span>
                    </div>
                </div>
                <div class="mock-rows">
                    <div class="mock-row"><span>WP-0003-001 &middot; Cash and Bank</span><span class="pill" style="--c:#0f766e">Approved</span></div>
                    <div class="mock-row"><span>WP-0003-002 &middot; Receivables</span><span class="pill" style="--c:#1d4f91">Prepared</span></div>
                    <div class="mock-row"><span>WP-0004-001 &middot; Inventory</span><span class="pill" style="--c:#8896a6">Draft</span></div>
                </div>
            </div>
            <div class="mock-note">Illustration with sample figures</div>
        </div>
    </div>
</div>

<!-- FEATURES -->
<section id="features">
    <div class="wrap">
        <div class="sec-head">
            <span class="tag">Features</span>
            <h2>Everything an audit team needs, in one system</h2>
            <p>From the first client record to the signed working paper, each step has its own structured place.</p>
        </div>
        <div class="grid4">
            <?php foreach ($features as [$ic, $title, $text]): ?>
                <article class="card">
                    <div class="ico"><?= icon($ic) ?></div>
                    <h3><?= h($title) ?></h3>
                    <p><?= h($text) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- WORKFLOW -->
<section id="workflow" class="alt">
    <div class="wrap">
        <div class="sec-head">
            <span class="tag">How it works</span>
            <h2>From planning to report in four steps</h2>
            <p>A clear flow keeps every engagement consistent, whoever on the team is working on it.</p>
        </div>
        <div class="steps">
            <?php foreach ($steps as [$title, $text]): ?>
                <div class="step"><h3><?= h($title) ?></h3><p><?= h($text) ?></p></div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- WORKING PAPER SPOTLIGHT -->
<section id="working-papers">
    <div class="wrap spot">
        <div>
            <span class="tag" style="color:var(--teal);font-size:12px;font-weight:600;letter-spacing:.8px;text-transform:uppercase">Working papers</span>
            <h2>Structured working papers that print cleanly</h2>
            <p>Each working paper captures the full audit trail in one record, then prints as a compact, professional A4 page ready for review and signature.</p>
            <ul class="ticks">
                <li><?= icon('check') ?><span>Objective, assertions, procedures and source documents</span></li>
                <li><?= icon('check') ?><span>Population and sample size, with balances per books and per audit and the difference worked out for you</span></li>
                <li><?= icon('check') ?><span>Findings with recommendations, management comments, owners and due dates</span></li>
                <li><?= icon('check') ?><span>Reviewer assignment and preparer and reviewer sign-off lines</span></li>
            </ul>
        </div>

        <!-- Illustrative sample paper -->
        <div class="paper" role="img" aria-label="Illustration of a printed audit working paper">
            <div class="ph"><b>AUDIT WORKING PAPER</b><span>Ref: WP-0003-001</span></div>
            <table>
                <tr><td class="k">Audit area</td><td>Cash and Bank</td><td class="k">Risk</td><td>Medium</td></tr>
                <tr><td class="k">Currency</td><td>ETB</td><td class="k">Status</td><td>Prepared</td></tr>
            </table>
            <table>
                <tr><th>Population</th><th>Sample</th><th>Per books</th><th>Per audit</th><th>Difference</th></tr>
                <tr><td>412</td><td>40</td><td>1,250,000.00</td><td>1,248,500.00</td><td>-1,500.00</td></tr>
            </table>
            <table>
                <tr><th>#</th><th>Finding</th><th>Status</th></tr>
                <tr><td>1</td><td>Unreconciled bank item at year end</td><td>Open</td></tr>
                <tr><td>2</td><td>Missing supporting voucher</td><td>Resolved</td></tr>
            </table>
            <div class="sign"><span>Prepared by: ______________</span><span>Reviewed by: ______________</span></div>
        </div>
    </div>
</section>

<!-- SECURITY -->
<section id="security" class="sec-dark">
    <div class="wrap">
        <div class="sec-head">
            <span class="tag">Security</span>
            <h2>Built to protect confidential client work</h2>
            <p>Audit files are sensitive. Access is controlled, and entries are checked before they are stored.</p>
        </div>
        <div class="grid4">
            <?php foreach ($security as [$ic, $title, $text]): ?>
                <article class="card">
                    <div class="ico"><?= icon($ic) ?></div>
                    <h3><?= h($title) ?></h3>
                    <p><?= h($text) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- CALL TO ACTION -->
<section>
    <div class="wrap">
        <div class="cta-band">
            <h2><?= $loggedIn ? 'Welcome back' : 'Ready to get to work?' ?></h2>
            <p><?= $loggedIn ? 'Pick up where you left off in your audit dashboard.' : 'Sign in with your firm account to open your dashboard. Need access? Ask your system administrator to create your account.' ?></p>
            <a class="btn btn-light" href="<?= h($primaryHref) ?>"><?= h($primaryLabel) ?> <?= icon('arrow') ?></a>
        </div>
    </div>
</section>

</main>

<footer>
    <div class="wrap">
        <div>
            <b>KG Certified Audit Firm</b>
            <div>Smarter Auditing. Stronger Assurance.</div>
            <div>Addis Ababa, Ethiopia</div>
        </div>
        <div class="notice">
            <b style="font-size:15px">Authorised use only</b>
            <div>Access and activity are restricted to registered users.</div>
        </div>
        <div class="notice">
            <b style="font-size:15px">HAB Audit ERP</b>
            <div>Audit software designed and developed by Habtom Araya, FCCA.</div>
        </div>
        <div class="legal">&copy; <?= date('Y') ?> KG Certified Audit Firm. All rights reserved. &middot; HAB Audit ERP</div>
    </div>
</footer>

</body>
</html>
