

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<?php
include '../../config/database.php';
include '../../includes/header-1.php';

/* ======================
   ENGAGEMENT COUNTS
====================== */
$totalEng = $conn->query("SELECT COUNT(*) FROM audit_engagements")->fetchColumn();

$planned = $conn->query("SELECT COUNT(*) FROM audit_engagements WHERE status='Planned'")->fetchColumn();
$ongoing = $conn->query("SELECT COUNT(*) FROM audit_engagements WHERE status='Ongoing'")->fetchColumn();
$completed = $conn->query("SELECT COUNT(*) FROM audit_engagements WHERE status='Completed'")->fetchColumn();

/* ======================
   RISK COUNTS
====================== */
$critical = $conn->query("SELECT COUNT(*) FROM audit_risks WHERE risk_level='Critical'")->fetchColumn();
$high     = $conn->query("SELECT COUNT(*) FROM audit_risks WHERE risk_level='High'")->fetchColumn();
$medium   = $conn->query("SELECT COUNT(*) FROM audit_risks WHERE risk_level='Medium'")->fetchColumn();
$low      = $conn->query("SELECT COUNT(*) FROM audit_risks WHERE risk_level='Low'")->fetchColumn();

/* ======================
   FINDINGS COUNTS
====================== */
$open     = $conn->query("SELECT COUNT(*) FROM audit_findings WHERE status='Open'")->fetchColumn();
$progress = $conn->query("SELECT COUNT(*) FROM audit_findings WHERE status='In Progress'")->fetchColumn();
$resolved = $conn->query("SELECT COUNT(*) FROM audit_findings WHERE status='Resolved'")->fetchColumn();
?>

<div class="container-fluid">
<div class="row">

<?php include '../../includes/sidebar-1.php'; ?>

<div class="col-md-10 content">

<!-- HEADER -->
<div class="mb-3">
    <h4>Audit Dashboard</h4>
    <small class="text-muted">Real-time audit performance overview</small>
</div>

<!-- KPI CARDS -->
<div class="row mb-3">

    <div class="col-md-3">
        <div class="card bg-primary text-white p-3">
            <h6>Total Engagements </h6>
            <h3><?= $totalEng ?></h3>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card bg-warning text-white p-3">
            <h6>Ongoing Audits</h6>
            <h3><?= $ongoing ?></h3>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card bg-success text-white p-3">
            <h6>Completed</h6>
            <h3><?= $completed ?></h3>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card bg-danger text-white p-3">
            <h6>Critical Risks</h6>
            <h3><?= $critical ?></h3>
        </div>
    </div>

</div>

<!-- CHARTS ROW -->
<div class="row">

    <!-- ENGAGEMENT CHART -->
    <div class="col-md-6">
        <div class="card p-3 shadow-sm">
            <h6>Engagement Status</h6>
            <canvas id="engagementChart"></canvas>
        </div>
    </div>

    <!-- RISK CHART -->
    <div class="col-md-6">
        <div class="card p-3 shadow-sm">
            <h6>Risk Levels</h6>
            <canvas id="riskChart"></canvas>
        </div>
    </div>

</div>

<!-- FINDINGS CHART -->
<div class="row mt-3">

    <div class="col-md-12">
        <div class="card p-3 shadow-sm">
            <h6>Audit Findings Status</h6>
            <canvas id="findingChart"></canvas>
        </div>
    </div>

</div>

</div>
</div>
</div>

<!-- ======================
   CHART JS
====================== -->
<script>
/* ENGAGEMENT */
new Chart(document.getElementById('engagementChart'), {
    type: 'doughnut',
    data: {
        labels: ['Planned', 'Ongoing', 'Completed'],
        datasets: [{
            data: [<?= $planned ?>, <?= $ongoing ?>, <?= $completed ?>],
            backgroundColor: ['#6c757d', '#ffc107', '#28a745']
        }]
    }
});

/* RISK */
new Chart(document.getElementById('riskChart'), {
    type: 'pie',
    data: {
        labels: ['Critical', 'High', 'Medium', 'Low'],
        datasets: [{
            data: [<?= $critical ?>, <?= $high ?>, <?= $medium ?>, <?= $low ?>],
            backgroundColor: ['#dc3545', '#fd7e14', '#0d6efd', '#198754']
        }]
    }
});

/* FINDINGS */
new Chart(document.getElementById('findingChart'), {
    type: 'bar',
    data: {
        labels: ['Open', 'In Progress', 'Resolved'],
        datasets: [{
            label: 'Findings',
            data: [<?= $open ?>, <?= $progress ?>, <?= $resolved ?>],
            backgroundColor: ['#dc3545', '#ffc107', '#28a745']
        }]
    }
});
</script>
<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>

kkkkkkkkkkkkkkkk
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<?php
include '../../config/database.php';
include '../../includes/header-1.php';

/* ======================
   ENGAGEMENT COUNTS
====================== */
$totalEng = $conn->query("SELECT COUNT(*) FROM audit_engagements")->fetchColumn();

$planned = $conn->query("SELECT COUNT(*) FROM audit_engagements WHERE status='Planned'")->fetchColumn();
$ongoing = $conn->query("SELECT COUNT(*) FROM audit_engagements WHERE status='Ongoing'")->fetchColumn();
$completed = $conn->query("SELECT COUNT(*) FROM audit_engagements WHERE status='Completed'")->fetchColumn();

/* ======================
   RISK COUNTS
====================== */
$critical = $conn->query("SELECT COUNT(*) FROM audit_risks WHERE risk_level='Critical'")->fetchColumn();
$high     = $conn->query("SELECT COUNT(*) FROM audit_risks WHERE risk_level='High'")->fetchColumn();
$medium   = $conn->query("SELECT COUNT(*) FROM audit_risks WHERE risk_level='Medium'")->fetchColumn();
$low      = $conn->query("SELECT COUNT(*) FROM audit_risks WHERE risk_level='Low'")->fetchColumn();

/* ======================
   FINDINGS COUNTS
====================== */
$open     = $conn->query("SELECT COUNT(*) FROM audit_findings WHERE status='Open'")->fetchColumn();
$progress = $conn->query("SELECT COUNT(*) FROM audit_findings WHERE status='In Progress'")->fetchColumn();
$resolved = $conn->query("SELECT COUNT(*) FROM audit_findings WHERE status='Resolved'")->fetchColumn();
?>

<div class="container-fluid">
<div class="row">

<?php include '../../includes/sidebar-1.php'; ?>

<div class="col-md-10 content">

<!-- HEADER -->
<div class="mb-3">
    <h4>Audit Dashboard</h4>
    <small class="text-muted">Real-time audit performance overview</small>
</div>

<!-- KPI CARDS -->
<div class="row mb-3">

    <div class="col-md-3">
        <div class="card bg-primary text-white p-3">
            <h6>Total Engagements </h6>
            <h3><?= $totalEng ?></h3>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card bg-warning text-white p-3">
            <h6>Ongoing Audits</h6>
            <h3><?= $ongoing ?></h3>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card bg-success text-white p-3">
            <h6>Completed</h6>
            <h3><?= $completed ?></h3>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card bg-danger text-white p-3">
            <h6>Critical Risks</h6>
            <h3><?= $critical ?></h3>
        </div>
    </div>

</div>

<!-- CHARTS ROW -->
<div class="row">

    <!-- ENGAGEMENT CHART -->
    <div class="col-md-6">
        <div class="card p-3 shadow-sm">
            <h6>Engagement Status</h6>
            <canvas id="engagementChart"></canvas>
        </div>
    </div>

    <!-- RISK CHART -->
    <div class="col-md-6">
        <div class="card p-3 shadow-sm">
            <h6>Risk Levels</h6>
            <canvas id="riskChart"></canvas>
        </div>
    </div>

</div>

<!-- FINDINGS CHART -->
<div class="row mt-3">

    <div class="col-md-12">
        <div class="card p-3 shadow-sm">
            <h6>Audit Findings Status</h6>
            <canvas id="findingChart"></canvas>
        </div>
    </div>

</div>

</div>
</div>
</div>

<!-- ======================
   CHART JS
====================== -->
<script>
/* ENGAGEMENT */
new Chart(document.getElementById('engagementChart'), {
    type: 'doughnut',
    data: {
        labels: ['Planned', 'Ongoing', 'Completed'],
        datasets: [{
            data: [<?= $planned ?>, <?= $ongoing ?>, <?= $completed ?>],
            backgroundColor: ['#6c757d', '#ffc107', '#28a745']
        }]
    }
});

/* RISK */
new Chart(document.getElementById('riskChart'), {
    type: 'pie',
    data: {
        labels: ['Critical', 'High', 'Medium', 'Low'],
        datasets: [{
            data: [<?= $critical ?>, <?= $high ?>, <?= $medium ?>, <?= $low ?>],
            backgroundColor: ['#dc3545', '#fd7e14', '#0d6efd', '#198754']
        }]
    }
});

/* FINDINGS */
new Chart(document.getElementById('findingChart'), {
    type: 'bar',
    data: {
        labels: ['Open', 'In Progress', 'Resolved'],
        datasets: [{
            label: 'Findings',
            data: [<?= $open ?>, <?= $progress ?>, <?= $resolved ?>],
            backgroundColor: ['#dc3545', '#ffc107', '#28a745']
        }]
    }
});
</script>
<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>