
<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

$error = '';
$findings = [];

try {
    $stmt = $conn->query("
        SELECT f.*, e.engagement_title, c.company_name, c.tin_no
        FROM audit_findings f
        LEFT JOIN audit_engagements e ON f.engagement_id = e.engagement_id
        LEFT JOIN clients c ON e.client_id = c.client_id
        ORDER BY f.finding_id DESC
    ");
    $findings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = 'Unable to load audit findings.';
}

include __DIR__ . '/../../includes/header-1.php';
?>

<style>
.findings-page {font-size:10px}
.findings-page h2 {font-size:16px}
.findings-page h5 {font-size:12px}
.findings-page p,.findings-page table,.findings-page th,
.findings-page td,.findings-page .btn,.findings-page .badge {
    font-size:10px!important
}
.findings-page .card-body {padding:8px}
.findings-page .table {margin:0;white-space:nowrap}
.findings-page .table th,.findings-page .table td {
    padding:5px 7px;vertical-align:middle
}
.findings-page .btn {padding:3px 6px}
.findings-page .badge {padding:4px 6px}
.findings-page .card-header {padding:7px 10px}
</style>

<div class="container-fluid py-2 findings-page">

    <!-- Header -->
    <div class="card shadow-sm border-0 mb-2">
        <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h2 class="fw-bold mb-1">Audit Findings Management</h2>
                <p class="text-muted mb-0">Manage audit observations, risks and recommendations.</p>
            </div>

            <a href="https://visionary.iceiy.com/modules/findings/add_findings.php"
               class="btn btn-dark">
                <i class="bi bi-plus-circle"></i> Add Finding
            </a>
        </div>
    </div>

    <!-- Notifications -->
    <?php if ($error): ?>
        <div class="alert alert-danger py-2 mb-2">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success py-2 mb-2">
            <i class="bi bi-check-circle"></i> Finding saved successfully.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['updated'])): ?>
        <div class="alert alert-success py-2 mb-2">
            <i class="bi bi-check-circle"></i> Finding updated successfully.
        </div>
    <?php endif; ?>

    <!-- Findings Register -->
    <div class="card shadow-sm border-0">
        <div class="card-header bg-dark text-white">
            <h5 class="mb-0">
                <i class="bi bi-journal-text me-1"></i> Audit Findings Register
            </h5>
        </div>

        <div class="card-body table-responsive">
            <table class="table table-sm table-hover table-bordered align-middle">

                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>Engagement ID</th>
                        <th>Engagement</th>
                        <th>TIN No.</th>
                        <th>Client Name</th>
                        <th>Audit Area</th>
                        <th>Finding Title</th>
                        <th>Severity</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (empty($findings)): ?>
                    <tr>
                        <td colspan="11" class="text-center text-muted py-3">
                            <i class="bi bi-info-circle"></i> No audit findings recorded.
                        </td>
                    </tr>
                <?php else: ?>

                    <?php foreach ($findings as $row):
                        $severity = strtolower($row['severity'] ?? '');

                        $riskClass = match ($severity) {
                            'critical', 'high' => 'danger',
                            'medium' => 'warning text-dark',
                            'low' => 'success',
                            default => 'secondary'
                        };

                        $status = $row['status'] ?? 'N/A';

                        $statusClass = match ($status) {
                            'Open' => 'danger',
                            'In Progress' => 'warning text-dark',
                            'Resolved' => 'success',
                            default => 'secondary'
                        };

                        $id = (int)$row['finding_id'];
                    ?>

                    <tr>
                        <td><strong>#<?= $id ?></strong></td>
                        <td>ENG-<?= (int)$row['engagement_id'] ?></td>
                        <td><?= htmlspecialchars($row['engagement_title'] ?? 'N/A') ?></td>
                        <td><?= htmlspecialchars($row['tin_no'] ?? 'N/A') ?></td>
                        <td><?= htmlspecialchars($row['company_name'] ?? 'N/A') ?></td>
                        <td><?= htmlspecialchars($row['audit_area'] ?? 'N/A') ?></td>
                        <td><?= htmlspecialchars($row['finding_title'] ?? 'N/A') ?></td>

                        <td>
                            <span class="badge bg-<?= $riskClass ?>">
                                <?= htmlspecialchars($row['severity'] ?? 'N/A') ?>
                            </span>
                        </td>

                        <td>
                            <span class="badge bg-<?= $statusClass ?>">
                                <?= htmlspecialchars($status) ?>
                            </span>
                        </td>

                        <td>
                            <?= !empty($row['created_at'])
                                ? date('d M Y', strtotime($row['created_at']))
                                : 'N/A' ?>
                        </td>

                        <td>
                            <div class="d-flex gap-1">
                                <a href="https://visionary.iceiy.com/modules/findings/view_finding.php?id=<?= $id ?>"
                                   class="btn btn-outline-primary btn-sm"
                                   title="View Finding">
                                    <i class="bi bi-eye"></i> View
                                </a>

                                <a href="https://visionary.iceiy.com/modules/findings/edit_findings.php?id=<?= $id ?>"
                                   class="btn btn-outline-success btn-sm"
                                   title="Edit Finding">
                                    <i class="bi bi-pencil"></i> Edit
                                </a>
                            </div>
                        </td>
                    </tr>

                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>

            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer-1.php'; ?>
