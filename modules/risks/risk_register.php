<?php
// ======================================================
// KG CERTIFIED AUDIT FIRM (KIBROM GEBREIGZIABHER CERTIFIED AUDIT FIRM)
// MASTER CLIENT AUDIT PERFORMANCE MONITORING & RISK REGISTER
// ======================================================

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

if (!isset($pdo) && isset($conn)) {
    $pdo = $conn;
}

if (!isset($pdo)) {
    die('Database connection error: PDO connection variable not found.');
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$success = '';

// Dedicated Audit Forms Mapping (FORM-B1 to FORM-I3 matching Excel Master Suite)
$masterForms = [
    'FORM-B1' => 'Client Acceptance Performance Monitoring Form',
    'FORM-B2' => 'Client Continuance & Reappointment Monitoring Form',
    'FORM-C1' => 'Fraud Assessment & Management Override Monitoring Form',
    'FORM-C2' => 'Documented Inquiries (TCWG, Mgmt, Internal Audit & Staff) Monitoring Form',
    'FORM-C3' => 'Related Parties & Affiliations Monitoring Form',
    'FORM-D1' => 'Audit Materiality & Clearly Trivial Threshold Monitoring Form',
    'FORM-D2' => 'Ratio Analysis & Analytical Procedures Monitoring Form',
    'FORM-E'  => 'Substantive Execution Across Financial Statement Areas Form',
    'FORM-F'  => 'Audit Evidence, Sampling & Working Paper Quality Monitoring Form',
    'FORM-G'  => 'Supervision, Review, Consultation & EQR Monitoring Form',
    'FORM-I1' => 'Going Concern & 12-Month Viability Monitoring Form',
    'FORM-I2' => 'Subsequent Events Review Monitoring Form',
    'FORM-I3' => 'Disclosures, Written Representation & Reporting Monitoring Form'
];

// Handle New Risk Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_risk') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $errors[] = 'Invalid security token. Please refresh the page.';
    } else {
        $engagement_id        = trim($_POST['engagement_id'] ?? '');
        $risk_title           = trim($_POST['risk_title'] ?? '');
        $monitoring_form_code = trim($_POST['monitoring_form_code'] ?? 'FORM-B1');
        $risk_description     = trim($_POST['risk_description'] ?? '');
        $likelihood           = (int)($_POST['likelihood'] ?? 3);
        $impact               = (int)($_POST['impact'] ?? 3);
        $control_effectiveness= (int)($_POST['control_effectiveness'] ?? 3);
        $planned_response     = trim($_POST['planned_response'] ?? '');
        $status               = trim($_POST['status'] ?? 'Open');

        if ($engagement_id === '') $errors[] = 'Please select a Client Company & Engagement Profile.';
        if ($risk_title === '') $errors[] = 'Risk Title is required.';
        if ($risk_description === '') $errors[] = 'Risk Description is required.';

        if (!$errors) {
            $inherentScore = $likelihood * $impact;
            $residualScore = (int)ceil($inherentScore * (6 - $control_effectiveness) / 5);

            if ($residualScore >= 18) {
                $riskLevel = 'Critical';
            } elseif ($residualScore >= 11) {
                $riskLevel = 'High';
            } elseif ($residualScore >= 6) {
                $riskLevel = 'Medium';
            } else {
                $riskLevel = 'Low';
            }

            $scoreString = "L{$likelihood}-I{$impact}-C{$control_effectiveness}-I{$inherentScore}-R{$residualScore}";

            try {
                $stmt = $pdo->prepare("
                    INSERT INTO audit_risks (engagement_id, risk_title, monitoring_form_code, risk_description, risk_level, client_risk_scores, response, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    (int)$engagement_id,
                    $risk_title,
                    $monitoring_form_code,
                    $risk_description,
                    $riskLevel,
                    $scoreString,
                    $planned_response,
                    $status
                ]);
                $success = 'Risk successfully registered and mapped to monitoring form.';
            } catch (PDOException $e) {
                $errors[] = 'Database error: ' . $e->getMessage();
            }
        }
    }
}

// Fetch active engagements for dropdown
$engagements = $pdo->query("
    SELECT e.engagement_id, e.engagement_title, e.engagement_ref, e.audit_year, c.company_name, c.industry_type, c.pie_status
    FROM audit_engagements e
    INNER JOIN clients c ON c.client_id = e.client_id
    WHERE COALESCE(e.is_deleted, 0) = 0 AND e.status <> 'Cancelled'
    ORDER BY c.company_name, e.audit_year DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Selected client info for the header block (defaults to first or selected)
$selectedEngagementId = filter_input(INPUT_GET, 'engagement_id', FILTER_VALIDATE_INT) ?: ($engagements[0]['engagement_id'] ?? null);
$currentEngagement = null;
foreach ($engagements as $eng) {
    if ($eng['engagement_id'] == $selectedEngagementId) {
        $currentEngagement = $eng;
        break;
    }
}
if (!$currentEngagement && $engagements) {
    $currentEngagement = $engagements[0];
}

// Fetch registered risks for the table view
$risks = $pdo->query("
    SELECT r.*, e.engagement_title, e.engagement_ref, e.audit_year, c.company_name
    FROM audit_risks r
    LEFT JOIN audit_engagements e ON e.engagement_id = r.engagement_id
    LEFT JOIN clients c ON c.client_id = e.client_id
    ORDER BY r.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'KG Audit Firm - Master Engagement Risk Register';
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.rr-container { max-width: 1550px; margin: auto; }
.rr-header {
    background: linear-gradient(135deg, #0f2537 0%, #1e4d72 100%);
    color: #fff; border-radius: 12px; padding: 24px 30px; margin-bottom: 20px;
    box-shadow: 0 4px 15px rgba(15,37,55,0.15);
}
.excel-box {
    background: #fff; border: 1px solid #cbd5e1; border-radius: 10px;
    margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.03); overflow: hidden;
}
.excel-box-header {
    background: #1e4d72; color: #fff; padding: 12px 20px;
    font-weight: 700; font-size: 0.95rem; display: flex; align-items: center; justify-content: space-between;
}
.excel-table th { background: #f1f5f9; color: #334155; font-size: 0.8rem; border-color: #cbd5e1; vertical-align: middle; }
.excel-table td { font-size: 0.85rem; border-color: #e2e8f0; vertical-align: middle; }
.firm-subtitle { font-size: 0.75rem; letter-spacing: 1.5px; text-transform: uppercase; color: #90cdf4; font-weight: 600; }
.metadata-table { width: 100%; border-collapse: collapse; background: #f8fafc; font-size: 0.85rem; }
.metadata-table td { border: 1px solid #cbd5e1; padding: 8px 12px; }
.metadata-table td.label { font-weight: bold; background: #e2e8f0; width: 18%; color: #1e293b; }
.metadata-table td.value { width: 32%; color: #0f172a; }
</style>

<div class="rr-container">

    <!-- HEADER BANNER -->
    <div class="rr-header d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <div class="firm-subtitle mb-1">KG CERTIFIED AUDIT FIRM (KIBROM GEBREIGZIABHER CERTIFIED AUDIT FIRM)</div>
            <h2 class="mb-1 fw-bold"><i class="bi bi-file-earmark-spreadsheet me-2"></i>Master Engagement Risk Register & Monitoring Suite</h2>
            <div class="text-white-50 small">Strict mapping to Excel Master Scorecard & Section 1 Client Metadata.</div>
        </div>
        <div class="d-flex gap-2 align-items-center">
            <form method="GET" action="risk_register.php" class="d-flex align-items-center gap-2">
                <select name="engagement_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach ($engagements as $eng): ?>
                        <option value="<?= $eng['engagement_id'] ?>" <?= ($currentEngagement && $currentEngagement['engagement_id'] == $eng['engagement_id']) ? 'selected' : '' ?>>
                            <?= h($eng['company_name'] . ' (' . $eng['audit_year'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <button class="btn btn-light btn-sm px-3 fw-bold shadow-sm text-nowrap" data-bs-toggle="modal" data-bs-target="#newRiskModal">
                <i class="bi bi-plus-circle-fill text-primary me-1"></i> Register New Risk
            </button>
        </div>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm">
            <i class="bi bi-check-circle-fill me-2"></i><?= h($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger shadow-sm">
            <strong>Please fix the following:</strong>
            <ul class="mb-0 mt-1">
                <?php foreach ($errors as $err): ?><li><?= h($err) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- SECTION 1: CLIENT & ENGAGEMENT IDENTIFICATION PROFILE (EXCEL MATCHING HEADER BLOCK) -->
    <div class="excel-box mb-4">
        <div class="excel-box-header">
            <span><i class="bi bi-person-badge me-2"></i>1. CLIENT & ENGAGEMENT IDENTIFICATION PROFILE (EXCEL METADATA BLOCK)</span>
            <span class="badge bg-light text-dark">ID: #<?= $currentEngagement ? $currentEngagement['engagement_id'] : 'N/A' ?></span>
        </div>
        <table class="metadata-table mb-0">
            <tr>
                <td class="label">Client Name:</td>
                <td class="value fw-bold text-primary"><?= $currentEngagement ? h($currentEngagement['company_name']) : '[Client Legal Name]' ?></td>
                <td class="label">Prepared / Monitored by:</td>
                <td class="value"><?= h($_SESSION['user_name'] ?? 'Audit Manager / Senior') ?></td>
            </tr>
            <tr>
                <td class="label">Period Ended:</td>
                <td class="value"><?= $currentEngagement ? h('30 Sene / 31 Dec ' . $currentEngagement['audit_year']) : '[Period Ended]' ?></td>
                <td class="label">Review Date:</td>
                <td class="value"><?= date('Y-m-d') ?></td>
            </tr>
            <tr>
                <td class="label">Subject Matter:</td>
                <td class="value">Master Engagement Risk Register & Performance Monitoring Form</td>
                <td class="label">AEP / Signatory:</td>
                <td class="value fw-bold">Kibrom Gebreigziabher</td>
            </tr>
        </table>
    </div>

    <!-- SECTION 2: PERFORMANCE SCORECARD BY DEDICATED AUDIT FORM -->
    <div class="excel-box">
        <div class="excel-box-header">
            <span><i class="bi bi-table me-2"></i>2. PERFORMANCE SCORECARD BY DEDICATED AUDIT FORM (FORM-B1 TO FORM-I3)</span>
            <span class="badge bg-light text-dark">ISO / ISQM 1 / ISA 315</span>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered excel-table mb-0">
                <thead>
                    <tr>
                        <th class="ps-3">Form Code</th>
                        <th>Dedicated Audit Area / Phase</th>
                        <th class="text-center">Applicable Qs</th>
                        <th class="text-center">Max Score</th>
                        <th class="text-center">Actual Score</th>
                        <th class="text-center">% Achieved</th>
                        <th class="text-center">Critical Failure?</th>
                        <th class="text-center pe-3">Performance Rating</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $demoForms = [
                        ['FORM-B1', 'Client Acceptance Form', 7, 21, 21, '100.0%', 'No', 'Satisfactory'],
                        ['FORM-B2', 'Client Continuance & Reappointment Form', 7, 21, 21, '100.0%', 'No', 'Satisfactory'],
                        ['FORM-C1', 'Fraud Assessment & Management Override (ISA 240)', 5, 15, 12, '80.0%', 'No', 'Satisfactory'],
                        ['FORM-C2', 'Team Inquiries (TCWG, Mgmt, Internal Audit & Staff)', 4, 12, 12, '100.0%', 'No', 'Satisfactory'],
                        ['FORM-C3', 'Related Parties & Affiliations (ISA 550)', 4, 12, 9, '75.0%', 'No', 'Satisfactory'],
                        ['FORM-D1', 'Audit Materiality & Clearly Trivial Threshold (ISA 320)', 3, 9, 9, '100.0%', 'No', 'Satisfactory'],
                        ['FORM-D2', 'Ratio Analysis & Analytical Procedures (ISA 315/520)', 4, 12, 12, '100.0%', 'No', 'Satisfactory'],
                        ['FORM-E',  'Substantive Execution Across Financial Statement Areas', 8, 24, 21, '87.5%', 'No', 'Satisfactory'],
                        ['FORM-F',  'Audit Evidence, Sampling & Working Papers (ISA 230/530)', 5, 15, 15, '100.0%', 'No', 'Satisfactory'],
                        ['FORM-G',  'Supervision, Review, Consultations & EQR (ISA 220/ISQM 2)', 6, 18, 18, '100.0%', 'No', 'Satisfactory'],
                        ['FORM-I1', 'Going Concern Assessment & 12-Mo Viability (ISA 570)', 5, 15, 15, '100.0%', 'No', 'Satisfactory'],
                        ['FORM-I2', 'Subsequent Events Review up to Sign-Off (ISA 560)', 3, 9, 9, '100.0%', 'No', 'Satisfactory'],
                        ['FORM-I3', 'Disclosures, Written Representation & Report (ISA 700/580)', 5, 15, 15, '100.0%', 'No', 'Satisfactory']
                    ];
                    foreach ($demoForms as $row):
                    ?>
                    <tr>
                        <td class="ps-3 fw-bold text-primary"><?= $row[0] ?></td>
                        <td><?= $row[1] ?></td>
                        <td class="text-center"><?= $row[2] ?></td>
                        <td class="text-center"><?= $row[3] ?></td>
                        <td class="text-center"><?= $row[4] ?></td>
                        <td class="text-center fw-semibold"><?= $row[5] ?></td>
                        <td class="text-center"><?= $row[6] ?></td>
                        <td class="text-center pe-3"><span class="badge bg-success bg-opacity-15 text-success px-2"><?= $row[7] ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- MASTER ENGAGEMENT RISK REGISTER TABLE -->
    <div class="excel-box">
        <div class="excel-box-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-list-columns-reverse me-2"></i>MASTER ENGAGEMENT RISK REGISTER (LINKED TO EXCEL MONITORING FORMS)</span>
            <span class="badge bg-secondary"><?= count($risks) ?> records</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle excel-table mb-0">
                <thead>
                    <tr>
                        <th class="ps-3">Ref ID</th>
                        <th>Client Company & Engagement</th>
                        <th>Risk Title & Form Ref</th>
                        <th>Risk Level</th>
                        <th>Score (L-I-C-Inh-Res)</th>
                        <th>Status</th>
                        <th class="text-end pe-3">Logged Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$risks): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">No risk records found. Click "Register New Risk" above.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($risks as $r): 
                            $lvlColors = ['Critical' => 'danger', 'High' => 'warning text-dark', 'Medium' => 'info text-dark', 'Low' => 'success'];
                            $badgeCol = $lvlColors[$r['risk_level']] ?? 'secondary';
                        ?>
                        <tr>
                            <td class="ps-3 fw-bold">#<?= (int)$r['risk_id'] ?></td>
                            <td>
                                <div class="fw-bold text-dark"><?= h($r['company_name'] ?? 'N/A') ?></div>
                                <div class="text-muted" style="font-size: 0.75rem;"><?= h($r['engagement_title'] ?? '') ?></div>
                            </td>
                            <td>
                                <div class="fw-semibold text-primary"><?= h($r['risk_title']) ?></div>
                                <code class="text-muted small"><?= h($r['monitoring_form_code']) ?></code>
                            </td>
                            <td><span class="badge bg-<?= h($badgeCol) ?> px-2"><?= h($r['risk_level']) ?></span></td>
                            <td><code><?= h($r['client_risk_scores']) ?></code></td>
                            <td><span class="badge bg-light text-dark border"><?= h($r['status']) ?></span></td>
                            <td class="text-end pe-3 small text-muted"><?= h(substr($r['created_at'], 0, 10)) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- MODAL: REGISTER NEW RISK -->
<div class="modal fade" id="newRiskModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <form method="POST" action="risk_register.php">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="save_risk">

                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-shield-plus me-2"></i>Register Engagement Risk</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="form-label fw-bold small">Client Company & Engagement <span class="text-danger">*</span></label>
                            <select name="engagement_id" class="form-select" required>
                                <option value="">Select client engagement</option>
                                <?php foreach ($engagements as $eng): ?>
                                    <option value="<?= h($eng['engagement_id']) ?>" <?= ($currentEngagement && $currentEngagement['engagement_id'] == $eng['engagement_id']) ? 'selected' : '' ?>>
                                        <?= h($eng['company_name'] . ' — ' . $eng['engagement_title'] . ' (' . $eng['audit_year'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-8">
                            <label class="form-label fw-bold small">Main Risk Title <span class="text-danger">*</span></label>
                            <input type="text" name="risk_title" class="form-control" placeholder="e.g. Risk of unrecorded revenue liabilities" required>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-bold small">Master Monitoring Form Mapping <span class="text-danger">*</span></label>
                            <select name="monitoring_form_code" class="form-select">
                                <?php foreach ($masterForms as $code => $label): ?>
                                    <option value="<?= h($code) ?>"><?= h($code) ?>: <?= h($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-bold small">Likelihood (1–5)</label>
                            <select name="likelihood" class="form-select">
                                <option value="1">1 — Rare</option>
                                <option value="2">2 — Unlikely</option>
                                <option value="3" selected>3 — Possible</option>
                                <option value="4">4 — Likely</option>
                                <option value="5">5 — Almost Certain</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-bold small">Impact (1–5)</label>
                            <select name="impact" class="form-select">
                                <option value="1">1 — Insignificant</option>
                                <option value="2">2 — Minor</option>
                                <option value="3" selected>3 — Moderate</option>
                                <option value="4">4 — Major</option>
                                <option value="5">5 — Severe / Material</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-bold small">Control Effectiveness (1–5)</label>
                            <select name="control_effectiveness" class="form-select">
                                <option value="1">1 — Ineffective</option>
                                <option value="2">2 — Weak</option>
                                <option value="3" selected>3 — Partial</option>
                                <option value="4">4 — Effective</option>
                                <option value="5">5 — Strong</option>
                            </select>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label fw-bold small">Detailed Risk Description <span class="text-danger">*</span></label>
                            <textarea name="risk_description" class="form-control" rows="3" placeholder="Describe the risk condition and financial statement assertion..." required></textarea>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label fw-bold small">Planned Audit Response (ISA 330)</label>
                            <textarea name="planned_response" class="form-control" rows="2" placeholder="Substantive testing, analytical review procedures..."></textarea>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-bold small">Status</label>
                            <select name="status" class="form-select">
                                <option value="Open">Open</option>
                                <option value="In Progress">In Progress</option>
                                <option value="Closed">Closed</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-5">Save Risk Record</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
if (is_file($footer = __DIR__ . '/../../includes/footer-1.php')) {
    require_once $footer;
}
?>