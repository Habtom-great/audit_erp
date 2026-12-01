
<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

function finding_h($value) {
    return htmlspecialchars((string)($value ?? 'N/A'), ENT_QUOTES, 'UTF-8');
}

function finding_date($value) {
    return !empty($value) ? date('d M Y', strtotime($value)) : 'N/A';
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$error = '';
$finding = null;

if (!$id) {
    $error = 'Invalid finding reference.';
} else {
    try {
        $stmt = $conn->prepare("
            SELECT f.*, e.engagement_title, e.audit_year, e.audit_type,
                   c.company_name, c.tin_no
            FROM audit_findings f
            LEFT JOIN audit_engagements e ON f.engagement_id = e.engagement_id
            LEFT JOIN clients c ON e.client_id = c.client_id
            WHERE f.finding_id = ?
            LIMIT 1
        ");
        $stmt->execute([$id]);
        $finding = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$finding) {
            $error = 'Audit finding not found.';
        }
    } catch (PDOException $e) {
        $error = 'Unable to retrieve the audit finding.';
    }
}

include __DIR__ . '/../../includes/header-1.php';
?>

<style>
.finding-view {font-size:10px}
.finding-view h2 {font-size:17px}
.finding-view h5 {font-size:12px}
.finding-view .card-header {padding:7px 10px}
.finding-view .card-body {padding:10px}
.finding-view .detail-label {color:#6c757d;font-weight:600;margin-bottom:3px}
.finding-view .detail-value {font-weight:500;white-space:pre-wrap;overflow-wrap:anywhere}
.finding-view .detail-box {padding:6px 0;border-bottom:1px solid #eee;min-height:42px}
.finding-view .btn {font-size:10px;padding:4px 9px}
@media print {
    .no-print, .sidebar, .navbar, footer {display:none!important}
    .finding-view {font-size:10px}
    .finding-view .card {box-shadow:none!important;border:1px solid #ddd!important}
    .container-fluid {padding:0!important}
}
</style>

<div class="container-fluid py-2 finding-view">

<?php if ($error): ?>
    <div class="alert alert-danger"><?= finding_h($error) ?></div>
    <a href="findings.php" class="btn btn-secondary">Back to Findings</a>
<?php else: ?>

    <?php
    $severity = strtolower($finding['severity'] ?? '');
    $riskClass = match ($severity) {
        'critical', 'high' => 'danger',
        'medium' => 'warning text-dark',
        'low' => 'success',
        default => 'secondary'
    };

    $status = $finding['status'] ?? 'N/A';
    $statusClass = match ($status) {
        'Open' => 'danger',
        'In Progress' => 'warning text-dark',
        'Resolved' => 'success',
        default => 'secondary'
    };
    ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2 no-print">
        <div>
            <h2 class="fw-bold mb-1">Audit Finding Details</h2>
            <div class="text-muted">Finding Reference: #<?= (int)$finding['finding_id'] ?></div>
        </div>
        <div class="d-flex gap-2">
            <a href="findings.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Back
            </a>
            <a href="edit_findings.php?id=<?= (int)$finding['finding_id'] ?>" class="btn btn-primary">
                <i class="bi bi-pencil"></i> Edit
            </a>
            <button onclick="window.print()" class="btn btn-dark">
                <i class="bi bi-printer"></i> Print
            </button>
        </div>
    </div>

    <!-- Finding Summary -->
    <div class="card shadow-sm border-0 mb-2">
        <div class="card-header bg-dark text-white">
            <h5 class="mb-0">Finding Summary</h5>
        </div>
        <div class="card-body">
            <div class="row g-2">
                <div class="col-md-3 detail-box">
                    <div class="detail-label">Finding ID</div>
                    <div class="detail-value">#<?= (int)$finding['finding_id'] ?></div>
                </div>
                <div class="col-md-3 detail-box">
                    <div class="detail-label">Severity</div>
                    <span class="badge bg-<?= $riskClass ?>"><?= finding_h($finding['severity']) ?></span>
                </div>
                <div class="col-md-3 detail-box">
                    <div class="detail-label">Status</div>
                    <span class="badge bg-<?= $statusClass ?>"><?= finding_h($status) ?></span>
                </div>
                <div class="col-md-3 detail-box">
                    <div class="detail-label">Date Recorded</div>
                    <div class="detail-value"><?= finding_date($finding['created_at']) ?></div>
                </div>
                <div class="col-md-6 detail-box">
                    <div class="detail-label">Finding Title</div>
                    <div class="detail-value"><?= finding_h($finding['finding_title']) ?></div>
                </div>
                <div class="col-md-3 detail-box">
                    <div class="detail-label">Audit Area</div>
                    <div class="detail-value"><?= finding_h($finding['audit_area']) ?></div>
                </div>
                <div class="col-md-3 detail-box">
                    <div class="detail-label">Audit Period</div>
                    <div class="detail-value"><?= finding_h($finding['audit_period']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Client and Engagement -->
    <div class="card shadow-sm border-0 mb-2">
        <div class="card-header bg-dark text-white"><h5 class="mb-0">Client and Engagement Information</h5></div>
        <div class="card-body">
            <div class="row g-2">
                <div class="col-md-4 detail-box">
                    <div class="detail-label">Client Name</div>
                    <div class="detail-value"><?= finding_h($finding['company_name']) ?></div>
                </div>
                <div class="col-md-4 detail-box">
                    <div class="detail-label">TIN Number</div>
                    <div class="detail-value"><?= finding_h($finding['tin_no']) ?></div>
                </div>
                <div class="col-md-4 detail-box">
                    <div class="detail-label">Engagement ID</div>
                    <div class="detail-value">ENG-<?= (int)$finding['engagement_id'] ?></div>
                </div>
                <div class="col-md-6 detail-box">
                    <div class="detail-label">Engagement Title</div>
                    <div class="detail-value"><?= finding_h($finding['engagement_title']) ?></div>
                </div>
                <div class="col-md-3 detail-box">
                    <div class="detail-label">Audit Type</div>
                    <div class="detail-value"><?= finding_h($finding['audit_type']) ?></div>
                </div>
                <div class="col-md-3 detail-box">
                    <div class="detail-label">Audit Year</div>
                    <div class="detail-value"><?= finding_h($finding['audit_year']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Finding Analysis -->
    <div class="card shadow-sm border-0 mb-2">
        <div class="card-header bg-dark text-white"><h5 class="mb-0">Finding Analysis and Audit Evidence</h5></div>
        <div class="card-body">
            <?php
            $analysisFields = [
                'finding_description' => 'Condition / Observation',
                'criteria' => 'Criteria / Audit Standard',
                'cause' => 'Cause',
                'effect' => 'Effect / Risk',
                'audit_objectives' => 'Audit Objectives',
                'audit_procedures' => 'Audit Procedures',
                'evidence_reference' => 'Evidence Reference',
                'working_paper_ref' => 'Working Paper Reference'
            ];
            ?>
            <div class="row g-2">
                <?php foreach ($analysisFields as $field => $label): ?>
                    <div class="col-md-6 detail-box">
                        <div class="detail-label"><?= $label ?></div>
                        <div class="detail-value"><?= finding_h($finding[$field]) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Recommendation and Management -->
    <div class="card shadow-sm border-0 mb-2">
        <div class="card-header bg-dark text-white"><h5 class="mb-0">Recommendation and Management Response</h5></div>
        <div class="card-body">
            <div class="row g-2">
                <div class="col-md-6 detail-box">
                    <div class="detail-label">Auditor's Recommendation</div>
                    <div class="detail-value"><?= finding_h($finding['recommendation']) ?></div>
                </div>
                <div class="col-md-6 detail-box">
                    <div class="detail-label">Management Response</div>
                    <div class="detail-value"><?= finding_h($finding['management_response']) ?></div>
                </div>
                <div class="col-md-4 detail-box">
                    <div class="detail-label">Responsible Person</div>
                    <div class="detail-value"><?= finding_h($finding['responsible_person']) ?></div>
                </div>
                <div class="col-md-4 detail-box">
                    <div class="detail-label">Financial Impact</div>
                    <div class="detail-value"><?= finding_h($finding['financial_impact']) ?></div>
                </div>
                <div class="col-md-4 detail-box">
                    <div class="detail-label">Target Completion Date</div>
                    <div class="detail-value"><?= finding_date($finding['target_completion_date']) ?></div>
                </div>
                <div class="col-12 detail-box">
                    <div class="detail-label">Follow-up Results</div>
                    <div class="detail-value"><?= finding_h($finding['follow_up_results']) ?></div>
                </div>
                <div class="col-12 detail-box">
                    <div class="detail-label">Remarks</div>
                    <div class="detail-value"><?= finding_h($finding['remarks']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Preparation and Review -->
    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header bg-dark text-white"><h5 class="mb-0">Preparation and Review Record</h5></div>
        <div class="card-body">
            <div class="row g-2">
                <div class="col-md-3 detail-box">
                    <div class="detail-label">Prepared By</div>
                    <div class="detail-value"><?= finding_h($finding['prepared_by']) ?></div>
                </div>
                <div class="col-md-3 detail-box">
                    <div class="detail-label">Prepared Date</div>
                    <div class="detail-value"><?= finding_date($finding['prepared_date']) ?></div>
                </div>
                <div class="col-md-3 detail-box">
                    <div class="detail-label">Reviewed By</div>
                    <div class="detail-value"><?= finding_h($finding['reviewed_by']) ?></div>
                </div>
                <div class="col-md-3 detail-box">
                    <div class="detail-label">Reviewed Date</div>
                    <div class="detail-value"><?= finding_date($finding['reviewed_date']) ?></div>
                </div>
                <div class="col-12 detail-box">
                    <div class="detail-label">Review Comments</div>
                    <div class="detail-value"><?= finding_h($finding['review_comments']) ?></div>
                </div>
            </div>
        </div>
    </div>

<?php endif; ?>
</div>

<?php include __DIR__ . '/../../includes/footer-1.php'; ?>
