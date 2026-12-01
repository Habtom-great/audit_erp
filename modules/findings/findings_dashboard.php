<?php
session_start();

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

require_login();

function fd_h($value) {
    return htmlspecialchars((string)($value ?? 'N/A'), ENT_QUOTES, 'UTF-8');
}

function fd_date($value) {
    return !empty($value) ? date('d M Y', strtotime($value)) : 'N/A';
}

$stats = [
    'total' => 0,
    'open' => 0,
    'progress' => 0,
    'resolved' => 0,
    'critical' => 0,
    'high' => 0,
    'medium' => 0,
    'low' => 0,
    'overdue' => 0
];

$recentFindings = [];
$pageError = '';

try {
    // FINDINGS SUMMARY
    $stmt = $conn->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'Open' THEN 1 ELSE 0 END) AS open,
            SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END) AS progress,
            SUM(CASE WHEN status = 'Resolved' THEN 1 ELSE 0 END) AS resolved,
            SUM(CASE WHEN severity = 'Critical' THEN 1 ELSE 0 END) AS critical,
            SUM(CASE WHEN severity = 'High' THEN 1 ELSE 0 END) AS high,
            SUM(CASE WHEN severity = 'Medium' THEN 1 ELSE 0 END) AS medium,
            SUM(CASE WHEN severity = 'Low' THEN 1 ELSE 0 END) AS low,
            SUM(
                CASE
                    WHEN target_completion_date < CURDATE()
                    AND status != 'Resolved'
                    AND target_completion_date IS NOT NULL
                    THEN 1 ELSE 0
                END
            ) AS overdue
        FROM audit_findings
    ");

    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($result) {
        foreach ($stats as $key => $value) {
            $stats[$key] = (int)($result[$key] ?? 0);
        }
    }

    // RECENT FINDINGS
    $stmt = $conn->query("
        SELECT
            f.finding_id,
            f.finding_title,
            f.severity,
            f.status,
            f.audit_area,
            f.created_at,
            f.target_completion_date,
            f.responsible_person,
            e.engagement_title,
            c.company_name
        FROM audit_findings f
        LEFT JOIN audit_engagements e
            ON f.engagement_id = e.engagement_id
        LEFT JOIN clients c
            ON e.client_id = c.client_id
        ORDER BY f.finding_id DESC
        LIMIT 10
    ");

    $recentFindings = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('Findings dashboard error: ' . $e->getMessage());
    $pageError = 'Unable to load findings information. Please contact the administrator.';
}

require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
body {
    background-color: #f4f6f9;
}

.findings-dashboard {
    font-size: 13px;
    padding-top: 24px;
    padding-bottom: 36px;
}

.findings-dashboard .dashboard-header {
    background: linear-gradient(135deg, #ffffff 0%, #f8faff 100%);
    border: 1px solid #e9edf5;
    border-radius: 14px;
    padding: 20px 24px;
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
}

.findings-dashboard h2 {
    font-size: 22px;
    font-weight: 700;
    color: #0f172a;
    letter-spacing: -0.02em;
}

.findings-dashboard h5 {
    font-size: 14px;
    font-weight: 700;
    color: #0f172a;
}

.findings-dashboard .stat-card {
    border: 0;
    border-radius: 12px;
    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.06);
    min-height: 112px;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.findings-dashboard .stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 22px rgba(15, 23, 42, 0.1);
}

.findings-dashboard .stat-card h3 {
    font-size: 28px;
    font-weight: 800;
    margin: 6px 0 2px;
    line-height: 1.15;
}

.findings-dashboard .stat-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    opacity: 0.9;
}

.findings-dashboard .panel {
    border: 1px solid #e9edf5;
    border-radius: 14px;
    background: #ffffff;
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
    overflow: hidden;
}

.findings-dashboard .panel .card-header {
    background: #ffffff;
    border-bottom: 1px solid #eef2f6;
    padding: 14px 18px;
}

.findings-dashboard .panel .card-body {
    padding: 18px;
}

.findings-dashboard .table {
    font-size: 12px;
    vertical-align: middle;
}

.findings-dashboard .table th {
    background: #f8fafc;
    color: #475569;
    font-weight: 700;
    text-transform: uppercase;
    font-size: 10.5px;
    letter-spacing: 0.04em;
    white-space: nowrap;
}

.findings-dashboard .btn {
    font-size: 12px;
    border-radius: 8px;
    font-weight: 600;
}

.findings-dashboard .chart-box {
    position: relative;
    height: 260px;
}

.findings-dashboard .badge {
    font-size: 10.5px;
    font-weight: 600;
    padding: 5px 9px;
    border-radius: 6px;
}

@media (max-width: 768px) {
    .findings-dashboard {
        padding-top: 14px;
    }
    .findings-dashboard .dashboard-header {
        padding: 16px;
    }
    .findings-dashboard .table-responsive {
        overflow-x: auto;
    }
}
</style>

<div class="container-fluid findings-dashboard">
    <div class="row justify-content-center">
        <!-- If your header/sidebar uses a fixed left sidebar, add `offset-lg-2 col-lg-10` instead of `col-12 col-xxl-11 mx-auto` -->
        <div class="col-12 col-xxl-11 mx-auto content">

            <!-- PAGE HEADER -->
            <div class="dashboard-header d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
                <div>
                    <h2 class="mb-1">Audit Findings Dashboard</h2>
                    <div class="text-muted">
                        Monitoring audit observations, risks, and corrective actions
                    </div>
                </div>

                <div class="d-flex gap-2">
                    <a href="findings.php" class="btn btn-outline-secondary">
                        <i class="bi bi-list-ul"></i> Findings Register
                    </a>

                    <a href="add_findings.php" class="btn btn-primary">
                        <i class="bi bi-plus-circle"></i> Create Finding
                    </a>
                </div>
            </div>

            <?php if ($pageError): ?>
                <div class="alert alert-danger rounded-3">
                    <?= fd_h($pageError) ?>
                </div>
            <?php endif; ?>

            <!-- SUMMARY CARDS -->
            <div class="row g-3 mb-4">

                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card bg-primary text-white p-3">
                        <div class="stat-label">Total Findings</div>
                        <h3><?= $stats['total'] ?></h3>
                        <small>All recorded findings</small>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card bg-danger text-white p-3">
                        <div class="stat-label">Open Findings</div>
                        <h3><?= $stats['open'] ?></h3>
                        <small>Awaiting corrective action</small>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card bg-warning text-dark p-3">
                        <div class="stat-label">In Progress</div>
                        <h3><?= $stats['progress'] ?></h3>
                        <small>Under management action</small>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card bg-success text-white p-3">
                        <div class="stat-label">Resolved Findings</div>
                        <h3><?= $stats['resolved'] ?></h3>
                        <small>Corrective action completed</small>
                    </div>
                </div>

            </div>

            <!-- SEVERITY AND OVERDUE -->
            <div class="row g-3 mb-4">

                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card border-start border-danger border-4 p-3">
                        <div class="text-muted fw-semibold">Critical Findings</div>
                        <h3 class="text-danger"><?= $stats['critical'] ?></h3>
                        <small class="text-muted">Highest severity</small>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card border-start border-warning border-4 p-3">
                        <div class="text-muted fw-semibold">High Severity</div>
                        <h3 class="text-warning"><?= $stats['high'] ?></h3>
                        <small class="text-muted">Significant audit concerns</small>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card border-start border-info border-4 p-3">
                        <div class="text-muted fw-semibold">Medium / Low</div>
                        <h3 class="text-info"><?= $stats['medium'] + $stats['low'] ?></h3>
                        <small class="text-muted">
                            Medium: <?= $stats['medium'] ?> |
                            Low: <?= $stats['low'] ?>
                        </small>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card border-start border-danger border-4 p-3">
                        <div class="text-muted fw-semibold">Overdue Findings</div>
                        <h3 class="text-danger"><?= $stats['overdue'] ?></h3>
                        <small class="text-muted">Past target completion date</small>
                    </div>
                </div>

            </div>

            <!-- CHARTS -->
            <div class="row g-3 mb-4">

                <div class="col-lg-6">
                    <div class="card panel h-100">
                        <div class="card-header">
                            <h5 class="mb-0">Findings by Status</h5>
                            <small class="text-muted">Corrective action progress</small>
                        </div>
                        <div class="card-body">
                            <div class="chart-box">
                                <canvas id="statusChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card panel h-100">
                        <div class="card-header">
                            <h5 class="mb-0">Findings by Severity</h5>
                            <small class="text-muted">Distribution of audit concerns</small>
                        </div>
                        <div class="card-body">
                            <div class="chart-box">
                                <canvas id="severityChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            <!-- RECENT FINDINGS REGISTER -->
            <div class="card panel">

                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="mb-0">Recent Audit Findings</h5>
                        <small class="text-muted">Latest 10 recorded findings</small>
                    </div>

                    <a href="findings.php" class="btn btn-sm btn-outline-primary">
                        View Full Register <i class="bi bi-arrow-right"></i>
                    </a>
                </div>

                <div class="card-body">

                    <div class="table-responsive">
                        <table class="table table-hover table-bordered mb-0">

                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Finding Title</th>
                                    <th>Client</th>
                                    <th>Audit Area</th>
                                    <th>Severity</th>
                                    <th>Status</th>
                                    <th>Target Date</th>
                                    <th>Responsible Person</th>
                                    <th>Action</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php if (empty($recentFindings)): ?>
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">
                                        No audit findings have been recorded yet.
                                    </td>
                                </tr>
                            <?php else: ?>

                                <?php foreach ($recentFindings as $row): ?>

                                    <?php
                                    $severityClass = match (strtolower($row['severity'] ?? '')) {
                                        'critical', 'high' => 'danger',
                                        'medium' => 'warning text-dark',
                                        'low' => 'success',
                                        default => 'secondary'
                                    };

                                    $statusClass = match ($row['status'] ?? '') {
                                        'Open' => 'danger',
                                        'In Progress' => 'warning text-dark',
                                        'Resolved' => 'success',
                                        default => 'secondary'
                                    };
                                    ?>

                                    <tr>
                                        <td>#<?= (int)$row['finding_id'] ?></td>

                                        <td>
                                            <strong><?= fd_h($row['finding_title']) ?></strong>
                                        </td>

                                        <td><?= fd_h($row['company_name']) ?></td>

                                        <td><?= fd_h($row['audit_area']) ?></td>

                                        <td>
                                            <span class="badge bg-<?= $severityClass ?>">
                                                <?= fd_h($row['severity']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="badge bg-<?= $statusClass ?>">
                                                <?= fd_h($row['status']) ?>
                                            </span>
                                        </td>

                                        <td><?= fd_date($row['target_completion_date']) ?></td>

                                        <td><?= fd_h($row['responsible_person']) ?></td>

                                        <td>
                                            <a
                                                href="edit_findings.php?id=<?= (int)$row['finding_id'] ?>"
                                                class="btn btn-sm btn-outline-primary"
                                            >
                                                <i class="bi bi-pencil"></i> Edit
                                            </a>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                            </tbody>
                        </table>
                    </div>

                </div>
            </div>

            <!-- QUICK ACTIONS -->
            <div class="card panel mt-4">
                <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="mb-1">Findings Management</h5>
                        <small class="text-muted">Create new observations or review all recorded findings</small>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <a href="add_findings.php" class="btn btn-primary">
                            <i class="bi bi-plus-circle"></i> Record New Finding
                        </a>

                        <a href="findings.php" class="btn btn-outline-primary">
                            <i class="bi bi-folder2-open"></i> Manage Findings
                        </a>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
new Chart(document.getElementById('statusChart'), {
    type: 'doughnut',
    data: {
        labels: ['Open', 'In Progress', 'Resolved'],
        datasets: [{
            data: [
                <?= $stats['open'] ?>,
                <?= $stats['progress'] ?>,
                <?= $stats['resolved'] ?>
            ],
            backgroundColor: ['#dc3545', '#ffc107', '#198754'],
            borderWidth: 2,
            borderColor: '#ffffff'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '62%',
        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    }
});

new Chart(document.getElementById('severityChart'), {
    type: 'pie',
    data: {
        labels: ['Critical', 'High', 'Medium', 'Low'],
        datasets: [{
            data: [
                <?= $stats['critical'] ?>,
                <?= $stats['high'] ?>,
                <?= $stats['medium'] ?>,
                <?= $stats['low'] ?>
            ],
            backgroundColor: ['#dc3545', '#fd7e14', '#0d6efd', '#198754'],
            borderWidth: 2,
            borderColor: '#ffffff'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>