<?php
declare(strict_types=1);

/**
 * ============================================================
 * HAB IT Solutions
 * File: modules/engagements/edit_engagement.php
 * Purpose: Compact, centered editor for existing audit,
 *          assurance, or professional service engagements,
 *          partner assignment, ISQM/ISA quality gates,
 *          reporting/retention dates, and soft-delete archive.
 * ============================================================
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_login();

if (!isset($conn) && isset($pdo)) {
    $conn = $pdo;
}
if (!($conn instanceof PDO)) {
    http_response_code(500);
    exit('Database connection not initialized.');
}
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if (!function_exists('hab_e')) {
    function hab_e($v): string
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('hab_valid_date')) {
    function hab_valid_date($date): bool
    {
        if (!is_string($date) || $date === '') {
            return true;
        }
        $d = DateTime::createFromFormat('!Y-m-d', $date);
        $errors = DateTime::getLastErrors();
        return $d !== false
            && ($errors === false || (!$errors['warning_count'] && !$errors['error_count']))
            && $d->format('Y-m-d') === $date;
    }
}

$engagement_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$engagement_id) {
    $engagement_id = filter_input(INPUT_GET, 'engagement_id', FILTER_VALIDATE_INT);
}
if (!$engagement_id) {
    $engagement_id = filter_input(INPUT_POST, 'engagement_id', FILTER_VALIDATE_INT);
}

if (!$engagement_id || $engagement_id <= 0) {
    $_SESSION['engagement_flash'] = [
        'type'    => 'danger',
        'message' => 'Invalid engagement identifier provided.',
    ];
    header('Location: engagements.php', true, 302);
    exit;
}

$auditTypes = [
    'External Financial Statement Audit',
    'Internal Audit',
    'Tax Audit',
    'Compliance Audit',
    'Special Purpose Audit',
    'Review Engagement',
    'Other Assurance Engagement',
];

$otherServiceTypes = [
    'Tax Consultancy',
    'Tax Compliance',
    'Bookkeeping',
    'Accounting Services',
    'Financial Advisory',
    'Business Advisory',
    'Business Valuation',
    'Management Consultancy',
    'Payroll Services',
    'Agreed-Upon Procedures (AUP)',
];

$frameworks = ['IFRS', 'IFRS for SMEs', 'IPSAS', 'Local GAAP', 'Other'];
$statuses = ['Planned', 'Ongoing', 'Completed', 'Cancelled'];
$reportingFrequencies = [
    'One-time',
    'Monthly',
    'Quarterly',
    'Semi-annually',
    'Annually',
    'As required',
    'As agreed',
];

$qualityItems = [
    'is_pie'                         => 'Public interest entity (PIE)',
    'eqr_required'                   => 'EQR required (ISQM 2)',
    'eqr_completed'                  => 'EQR completed',
    'aml_kyc_completed'              => 'AML / KYC completed',
    'independence_confirmed'         => 'Independence confirmed',
    'engagement_letter_signed'       => 'Engagement letter signed',
    'planning_completed'             => 'Planning completed (ISA 300)',
    'representation_letter_received' => 'Representation letter received (ISA 580)',
];
$qualityFields = array_keys($qualityItems);

$errors = [];
$clients = [];
$partners = [];
$existing = null;
$deletionReasonInput = '';

try {
    $stmt = $conn->prepare('
        SELECT *
        FROM audit_engagements
        WHERE engagement_id = ?
          AND COALESCE(is_deleted, 0) = 0
        LIMIT 1
    ');
    $stmt->execute([$engagement_id]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$existing) {
        $_SESSION['engagement_flash'] = [
            'type'    => 'warning',
            'message' => 'Engagement not found or has been archived.',
        ];
        header('Location: engagements.php', true, 302);
        exit;
    }

    $clients = $conn->query('
        SELECT client_id, company_name
        FROM clients
        ORDER BY company_name
    ')->fetchAll(PDO::FETCH_ASSOC);

    $partners = $conn->query("
        SELECT user_id, first_name, last_name
        FROM users
        WHERE status = 'Active'
        ORDER BY first_name, last_name
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('HAB IT Solutions edit_engagement load error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load engagement for editing.');
}

$reference = !empty($existing['engagement_ref'])
    ? (string)$existing['engagement_ref']
    : ('ENG-' . (int)($existing['audit_year'] ?: date('Y')) . '-' . str_pad((string)$engagement_id, 6, '0', STR_PAD_LEFT));

$rawCat = strtolower(trim((string)($existing['service_category'] ?? 'audit')));
$initCategory = ($rawCat === 'other') ? 'other' : 'audit';

$data = [
    'client_id'             => (string)($existing['client_id'] ?? ''),
    'audit_year'            => (string)($existing['audit_year'] ?? date('Y')),
    'service_category'      => $initCategory,
    'audit_type'            => (string)($existing['audit_type'] ?? ($initCategory === 'audit' ? 'External Financial Statement Audit' : 'Tax Consultancy')),
    'engagement_title'      => (string)($existing['engagement_title'] ?? ''),
    'status'                => in_array((string)($existing['status'] ?? ''), $statuses, true) ? (string)$existing['status'] : 'Planned',
    'reporting_framework'   => (string)($existing['reporting_framework'] ?? 'IFRS'),
    'fiscal_year_end'       => (string)($existing['fiscal_year_end'] ?? ''),
    'engagement_partner_id' => $existing['engagement_partner_id'] !== null ? (string)$existing['engagement_partner_id'] : '',
    'partner_years_served'  => $existing['partner_years_served'] !== null ? (string)$existing['partner_years_served'] : '',
    'start_date'            => (string)($existing['start_date'] ?? ''),
    'end_date'              => (string)($existing['end_date'] ?? ''),
    'reporting_frequency'   => in_array((string)($existing['reporting_frequency'] ?? ''), $reportingFrequencies, true) ? (string)$existing['reporting_frequency'] : 'One-time',
    'report_issue_date'     => (string)($existing['report_issue_date'] ?? ''),
    'file_assembly_date'    => (string)($existing['file_assembly_date'] ?? ''),
    'retention_until'       => (string)($existing['retention_until'] ?? ''),
];

foreach ($qualityFields as $qf) {
    $data[$qf] = !empty($existing[$qf]) ? 1 : 0;
}

if (empty($_SESSION['hab_csrf_token'])) {
    $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['hab_csrf_token'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['archive_engagement'])) {
    $deletionReasonInput = trim((string)($_POST['deletion_reason'] ?? ''));

    if (!hash_equals($csrf_token, (string)($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid security token. Refresh the page and try again.';
    }
    if ($deletionReasonInput === '' || mb_strlen($deletionReasonInput) < 5 || mb_strlen($deletionReasonInput) > 255) {
        $errors[] = 'Provide an archive reason between 5 and 255 characters for the audit trail.';
    }

    if (!$errors) {
        try {
            $currentUserId = (int)($_SESSION['user_id'] ?? 0);
            $stmt = $conn->prepare('
                UPDATE `audit_engagements`
                SET `is_deleted` = 1,
                    `deleted_by` = ?,
                    `deleted_at` = NOW(),
                    `deletion_reason` = ?
                WHERE `engagement_id` = ?
                  AND COALESCE(`is_deleted`, 0) = 0
            ');
            $stmt->execute([
                $currentUserId > 0 ? $currentUserId : null,
                $deletionReasonInput,
                $engagement_id,
            ]);

            $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['engagement_flash'] = [
                'type'    => 'warning',
                'message' => 'Engagement ' . $reference . ' has been archived.',
            ];

            header('Location: engagements.php', true, 303);
            exit;
        } catch (Throwable $e) {
            error_log('HAB IT Solutions engagement archive error: ' . $e->getMessage());
            $errors[] = 'Unable to archive the engagement. Please try again.';
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    foreach ($data as $key => $value) {
        if (in_array($key, $qualityFields, true)) {
            $data[$key] = isset($_POST[$key]) ? 1 : 0;
        } else {
            $data[$key] = trim((string)($_POST[$key] ?? ''));
        }
    }

    if (!hash_equals($csrf_token, (string)($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid security token. Refresh the page and try again.';
    }

    $client_id                      = (string)$data['client_id'];
    $audit_year                     = (string)$data['audit_year'];
    $service_category               = (string)$data['service_category'];
    $audit_type                     = (string)$data['audit_type'];
    $engagement_title               = trim((string)$data['engagement_title']);
    $status                         = (string)$data['status'];
    $reporting_framework            = (string)$data['reporting_framework'];
    $fiscal_year_end                = (string)$data['fiscal_year_end'];
    $engagement_partner_id          = (string)$data['engagement_partner_id'];
    $partner_years_served           = (string)$data['partner_years_served'];
    $start_date                     = (string)$data['start_date'];
    $end_date                       = (string)$data['end_date'];
    $reporting_frequency            = (string)$data['reporting_frequency'];
    $report_issue_date              = (string)$data['report_issue_date'];
    $file_assembly_date             = (string)$data['file_assembly_date'];
    $retention_until                = (string)$data['retention_until'];
    $is_pie                         = (int)$data['is_pie'];
    $eqr_required                   = (int)$data['eqr_required'];
    $eqr_completed                  = (int)$data['eqr_completed'];
    $aml_kyc_completed              = (int)$data['aml_kyc_completed'];
    $independence_confirmed         = (int)$data['independence_confirmed'];
    $engagement_letter_signed       = (int)$data['engagement_letter_signed'];
    $planning_completed             = (int)$data['planning_completed'];
    $representation_letter_received = (int)$data['representation_letter_received'];

    $isAuditService = in_array($audit_type, $auditTypes, true);
    $isOtherService = in_array($audit_type, $otherServiceTypes, true);

    if (
        !in_array($service_category, ['audit', 'other'], true) ||
        ($service_category === 'audit' && !$isAuditService) ||
        ($service_category === 'other' && !$isOtherService)
    ) {
        $errors[] = 'Select a valid service category and service type.';
    }

    if ($engagement_title === '' || mb_strlen($engagement_title) > 200) {
        $errors[] = 'Engagement title must contain between 1 and 200 characters.';
    }

    if ($service_category !== 'audit' || !$isAuditService) {
        foreach ($qualityFields as $field) {
            $data[$field] = 0;
        }
        $is_pie = 0;
        $eqr_required = 0;
        $eqr_completed = 0;
        $aml_kyc_completed = 0;
        $independence_confirmed = 0;
        $engagement_letter_signed = 0;
        $planning_completed = 0;
        $representation_letter_received = 0;
        $partner_years_served = '';
        $data['partner_years_served'] = '';
    }

    if (!ctype_digit($client_id) || (int)$client_id < 1) {
        $errors[] = 'Select a valid client.';
    }

    if (!ctype_digit($audit_year) || (int)$audit_year < 2000 || (int)$audit_year > 2100) {
        $errors[] = 'Enter a valid year between 2000 and 2100.';
    }

    if (!in_array($status, $statuses, true)) {
        $errors[] = 'Select a valid engagement status.';
    }

    if ($service_category === 'audit') {
        if (!in_array($reporting_framework, $frameworks, true)) {
            $errors[] = 'Select a valid reporting framework.';
        }
        if ($fiscal_year_end === '' || !hab_valid_date($fiscal_year_end)) {
            $errors[] = 'Enter a valid fiscal year-end date.';
        }
    } else {
        if ($reporting_framework !== '' && !in_array($reporting_framework, $frameworks, true)) {
            $errors[] = 'Invalid reporting framework.';
        }
        if (!hab_valid_date($fiscal_year_end)) {
            $errors[] = 'Invalid fiscal year-end date.';
        }
    }

    if ($start_date === '' || !hab_valid_date($start_date)) {
        $errors[] = 'Enter a valid start date.';
    }

    if (!hab_valid_date($end_date)) {
        $errors[] = 'Invalid expected end date.';
    }

    if ($start_date !== '' && $end_date !== '' && hab_valid_date($start_date) && hab_valid_date($end_date) && $end_date < $start_date) {
        $errors[] = 'End date cannot precede start date.';
    }

    if ($engagement_partner_id !== '' && (!ctype_digit($engagement_partner_id) || (int)$engagement_partner_id < 1)) {
        $errors[] = 'Invalid responsible professional.';
    }

    if ($partner_years_served !== '' && (!ctype_digit($partner_years_served) || (int)$partner_years_served > 255)) {
        $errors[] = 'Partner years served must be between 0 and 255.';
    }

    if (!in_array($reporting_frequency, $reportingFrequencies, true)) {
        $errors[] = 'Select a valid reporting frequency.';
    }

    foreach ([$report_issue_date, $file_assembly_date, $retention_until] as $date) {
        if (!hab_valid_date($date)) {
            $errors[] = 'One or more reporting or retention dates are invalid.';
            break;
        }
    }

    if ($report_issue_date !== '' && $start_date !== '' && hab_valid_date($report_issue_date) && hab_valid_date($start_date) && $report_issue_date < $start_date) {
        $errors[] = 'Report issue date cannot precede engagement start date.';
    }

    if ($retention_until !== '' && $file_assembly_date !== '' && hab_valid_date($retention_until) && hab_valid_date($file_assembly_date) && $retention_until < $file_assembly_date) {
        $errors[] = 'Retention date cannot precede file assembly date.';
    }

    if ($eqr_completed && !$eqr_required) {
        $errors[] = 'EQR cannot be completed unless it is required.';
    }

    if (ctype_digit($client_id) && (int)$client_id > 0) {
        $q = $conn->prepare('SELECT COUNT(*) FROM clients WHERE client_id = ?');
        $q->execute([(int)$client_id]);
        if (!(int)$q->fetchColumn()) {
            $errors[] = 'Selected client does not exist.';
        }
    }

    if ($engagement_partner_id !== '' && ctype_digit($engagement_partner_id)) {
        $q = $conn->prepare("SELECT COUNT(*) FROM users WHERE user_id = ? AND status = 'Active'");
        $q->execute([(int)$engagement_partner_id]);
        if (!(int)$q->fetchColumn()) {
            $errors[] = 'Selected professional is not active.';
        }
    }

    if (!$errors) {
        try {
            $conn->beginTransaction();

            $stmt = $conn->prepare('
                UPDATE audit_engagements SET
                    client_id = ?,
                    service_category = ?,
                    engagement_title = ?,
                    audit_year = ?,
                    audit_type = ?,
                    start_date = ?,
                    end_date = ?,
                    status = ?,
                    reporting_framework = ?,
                    fiscal_year_end = ?,
                    engagement_partner_id = ?,
                    partner_years_served = ?,
                    is_pie = ?,
                    eqr_required = ?,
                    eqr_completed = ?,
                    aml_kyc_completed = ?,
                    independence_confirmed = ?,
                    engagement_letter_signed = ?,
                    planning_completed = ?,
                    representation_letter_received = ?,
                    report_issue_date = ?,
                    reporting_frequency = ?,
                    file_assembly_date = ?,
                    retention_until = ?
                WHERE engagement_id = ?
                  AND COALESCE(is_deleted, 0) = 0
            ');

            $stmt->execute([
                (int)$client_id,
                $service_category,
                $engagement_title,
                (int)$audit_year,
                $audit_type,
                $start_date,
                $end_date !== '' ? $end_date : null,
                $status,
                $reporting_framework !== '' ? $reporting_framework : null,
                $fiscal_year_end !== '' ? $fiscal_year_end : null,
                $engagement_partner_id !== '' ? (int)$engagement_partner_id : null,
                $partner_years_served !== '' ? (int)$partner_years_served : null,
                $is_pie,
                $eqr_required,
                $eqr_completed,
                $aml_kyc_completed,
                $independence_confirmed,
                $engagement_letter_signed,
                $planning_completed,
                $representation_letter_received,
                $report_issue_date !== '' ? $report_issue_date : null,
                $reporting_frequency,
                $file_assembly_date !== '' ? $file_assembly_date : null,
                $retention_until !== '' ? $retention_until : null,
                $engagement_id,
            ]);

            $conn->commit();

            $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['engagement_flash'] = [
                'type'    => 'success',
                'message' => 'Engagement ' . $reference . ' updated successfully.',
            ];

            header('Location: view_engagement.php?id=' . $engagement_id, true, 303);
            exit;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log('HAB IT Solutions engagement update error: ' . $e->getMessage());
            $errors[] = 'Unable to update the engagement. Please check the information and try again.';
        }
    }
}

$pageTitle = 'Edit Engagement - ' . $reference;
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.eng-edit-shell {
    width: 100%;
    padding: 12px 14px 24px;
    color: #1e293b;
    font-size: 12.5px;
    background: #f4f6f9;
    min-height: calc(100vh - 60px);
}
.eng-edit-center {
    width: 100%;
    max-width: 920px;
    margin-left: auto;
    margin-right: auto;
}
.eng-edit-shell .eng-title {
    font-size: 16px;
    font-weight: 700;
    color: #0f1f38;
    margin: 0;
}
.eng-edit-shell .card {
    border: 1px solid #dfe5ee;
    border-top: 3px solid #0f1f38;
    border-radius: 6px;
    background: #fff;
    margin-bottom: 10px;
}
.eng-edit-shell .card.card-archive {
    border-top-color: #b42318;
}
.eng-edit-shell .card-header {
    font-size: 12px;
    font-weight: 700;
    color: #0f1f38;
    background: #fafbfd;
    border-bottom: 1px solid #e6ebf2;
    padding: 7px 12px;
}
.eng-edit-shell .card-body {
    padding: 10px 12px;
}
.eng-edit-shell .field-label {
    display: block;
    color: #475569;
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .03em;
    margin-bottom: 3px;
}
.eng-edit-shell .required-mark {
    color: #b42318;
}
.eng-edit-shell .section-note {
    display: block;
    font-size: 11px;
    color: #64748b;
    margin-top: 3px;
}
.eng-edit-shell .form-control-sm,
.eng-edit-shell .form-select-sm {
    font-size: 12px;
    padding: 4px 8px;
    min-height: 30px;
}
.eng-edit-shell .cat-pill {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    border: 1px solid #dfe5ee;
    border-radius: 5px;
    padding: 7px 10px;
    cursor: pointer;
    background: #fafbfd;
    height: 100%;
}
.eng-edit-shell .cat-pill:has(input:checked) {
    border-color: #0f1f38;
    background: #eef3fa;
}
.eng-edit-shell .gate-box {
    border: 1px solid #e6ebf2;
    border-radius: 5px;
    padding: 5px 8px;
    background: #fafbfd;
    height: 100%;
}
.eng-edit-shell .btn-sm {
    font-size: 11.5px;
    padding: 4px 9px;
    border-radius: 5px;
}
.eng-edit-shell .btn-save {
    background: #0f1f38;
    border-color: #0f1f38;
    color: #fff;
}
.eng-edit-shell .btn-save:hover {
    background: #1b2f4f;
    border-color: #1b2f4f;
    color: #fff;
}
.eng-edit-shell .eng-ref-pill {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 11.5px;
    font-weight: 700;
    color: #0f766e;
    background: #f0fdfa;
    border: 1px solid #ccfbf1;
    border-radius: 4px;
    padding: 1px 6px;
}
</style>

<div class="eng-edit-shell">
    <div class="eng-edit-center">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h2 class="eng-title"><i class="bi bi-pencil-square text-primary me-1"></i>Edit Engagement</h2>
                    <span class="eng-ref-pill"><?= hab_e($reference) ?></span>
                </div>
                <div class="text-muted small">Update engagement scope, partner assignment, ISQM/ISA quality gates, and dates.</div>
            </div>
            <div class="d-flex gap-1.5">
                <a href="view_engagement.php?id=<?= (int)$engagement_id ?>" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-eye"></i> View
                </a>
                <a href="engagements.php" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left"></i> List
                </a>
            </div>
        </div>

        <?php if ($errors): ?>
            <div class="alert alert-danger py-1.5 mb-2">
                <strong>Please correct the following:</strong>
                <ul class="mb-0 mt-1 ps-3">
                    <?php foreach ($errors as $error): ?><li><?= hab_e($error) ?></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" id="editEngagementForm">
            <input type="hidden" name="csrf_token" value="<?= hab_e($csrf_token) ?>">
            <input type="hidden" name="engagement_id" value="<?= (int)$engagement_id ?>">

            <div class="card shadow-none">
                <div class="card-header">1. Service Classification</div>
                <div class="card-body">
                    <div class="row g-2">
                        <?php foreach (['audit' => 'Audit & Assurance', 'other' => 'Other Professional Services'] as $value => $label): ?>
                            <div class="col-md-6">
                                <label class="cat-pill mb-0" for="category_<?= $value ?>">
                                    <input class="form-check-input mt-0.5" type="radio" name="service_category"
                                           id="category_<?= $value ?>" value="<?= $value ?>"
                                           <?= $data['service_category'] === $value ? 'checked' : '' ?> required>
                                    <div>
                                        <div class="fw-semibold">
                                            <?= $value === 'audit' ? '<i class="bi bi-shield-check text-primary me-1"></i>' : '<i class="bi bi-briefcase text-success me-1"></i>' ?>
                                            <?= hab_e($label) ?>
                                        </div>
                                        <small class="section-note mt-0">
                                            <?= $value === 'audit'
                                                ? 'External audit, internal audit, review and other assurance assignments.'
                                                : 'Accounting, taxation, advisory, consultancy and related professional services.' ?>
                                        </small>
                                    </div>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card shadow-none">
                <div class="card-header">2. General Engagement Information</div>
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-md-5">
                            <label class="field-label">Client <span class="required-mark">*</span></label>
                            <select name="client_id" class="form-select form-select-sm" required>
                                <option value="">Select Client</option>
                                <?php foreach ($clients as $c): ?>
                                    <option value="<?= (int)$c['client_id'] ?>" <?= (string)$data['client_id'] === (string)$c['client_id'] ? 'selected' : '' ?>>
                                        <?= hab_e($c['company_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-2">
                            <label class="field-label">Year <span class="required-mark">*</span></label>
                            <input type="number" name="audit_year" min="2000" max="2100"
                                   class="form-control form-control-sm" value="<?= hab_e($data['audit_year']) ?>" required>
                        </div>

                        <div class="col-md-2">
                            <label class="field-label">Status <span class="required-mark">*</span></label>
                            <select name="status" class="form-select form-select-sm" required>
                                <?php foreach ($statuses as $v): ?>
                                    <option value="<?= hab_e($v) ?>" <?= $data['status'] === $v ? 'selected' : '' ?>><?= hab_e($v) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-3" id="frameworkField">
                            <label class="field-label">Framework <span class="required-mark">*</span></label>
                            <select name="reporting_framework" id="reporting_framework" class="form-select form-select-sm">
                                <option value="">Select Framework</option>
                                <?php foreach ($frameworks as $v): ?>
                                    <option value="<?= hab_e($v) ?>" <?= $data['reporting_framework'] === $v ? 'selected' : '' ?>><?= hab_e($v) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-5">
                            <label class="field-label">Service Type <span class="required-mark">*</span></label>
                            <select name="audit_type" id="audit_type" class="form-select form-select-sm" required>
                                <option value="">Select Service Type</option>
                                <?php foreach (array_merge($auditTypes, $otherServiceTypes) as $v): ?>
                                    <option value="<?= hab_e($v) ?>" <?= $data['audit_type'] === $v ? 'selected' : '' ?>><?= hab_e($v) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-7">
                            <label class="field-label">Engagement Title <span class="required-mark">*</span></label>
                            <input type="text" name="engagement_title" id="engagement_title"
                                   maxlength="200" class="form-control form-control-sm"
                                   value="<?= hab_e($data['engagement_title']) ?>" required>
                        </div>

                        <div class="col-md-4" id="fiscalYearField">
                            <label class="field-label">Fiscal Year-End <span class="required-mark">*</span></label>
                            <input type="date" name="fiscal_year_end" id="fiscal_year_end"
                                   class="form-control form-control-sm" value="<?= hab_e($data['fiscal_year_end']) ?>">
                        </div>

                        <div class="col-md-4">
                            <label class="field-label">Start Date <span class="required-mark">*</span></label>
                            <input type="date" name="start_date" class="form-control form-control-sm"
                                   value="<?= hab_e($data['start_date']) ?>" required>
                        </div>

                        <div class="col-md-4">
                            <label class="field-label">Expected End Date</label>
                            <input type="date" name="end_date" class="form-control form-control-sm"
                                   value="<?= hab_e($data['end_date']) ?>">
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-none">
                <div class="card-header">3. Engagement Partner &amp; Assignment</div>
                <div class="card-body">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-8">
                            <label class="field-label">Responsible Partner / Professional</label>
                            <select name="engagement_partner_id" class="form-select form-select-sm">
                                <option value="">Not Assigned Yet</option>
                                <?php foreach ($partners as $p): ?>
                                    <option value="<?= (int)$p['user_id'] ?>" <?= (string)$data['engagement_partner_id'] === (string)$p['user_id'] ? 'selected' : '' ?>>
                                        <?= hab_e(trim($p['first_name'] . ' ' . $p['last_name'])) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4" id="partnerYearsField">
                            <label class="field-label">Partner Years Served</label>
                            <input type="number" name="partner_years_served" min="0" max="255"
                                   class="form-control form-control-sm" value="<?= hab_e($data['partner_years_served']) ?>">
                        </div>
                    </div>
                    <small class="section-note">Partner years served applies primarily to audit partner rotation (ISQM 1).</small>
                </div>
            </div>

            <div class="card shadow-none" id="auditQualitySection">
                <div class="card-header">4. Compliance &amp; Quality Management <span class="text-muted fw-normal">(ISQM / ISA — Audit &amp; Assurance)</span></div>
                <div class="card-body">
                    <div class="row g-1.5">
                        <?php foreach ($qualityItems as $key => $label): ?>
                            <div class="col-md-3 col-sm-6">
                                <div class="gate-box d-flex align-items-center">
                                    <div class="form-check mb-0">
                                        <input type="checkbox" name="<?= hab_e($key) ?>" id="<?= hab_e($key) ?>" value="1"
                                               class="form-check-input" <?= !empty($data[$key]) ? 'checked' : '' ?>>
                                        <label class="form-check-label fw-semibold" style="font-size:11px;" for="<?= hab_e($key) ?>">
                                            <?= hab_e($label) ?>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card shadow-none">
                <div class="card-header">5. Reporting &amp; File Retention</div>
                <div class="card-body">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-3">
                            <label class="field-label">Frequency <span class="required-mark">*</span></label>
                            <select name="reporting_frequency" class="form-select form-select-sm" required>
                                <?php foreach ($reportingFrequencies as $v): ?>
                                    <option value="<?= hab_e($v) ?>" <?= $data['reporting_frequency'] === $v ? 'selected' : '' ?>><?= hab_e($v) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="field-label">Report Issue Date</label>
                            <input type="date" name="report_issue_date" class="form-control form-control-sm"
                                   value="<?= hab_e($data['report_issue_date']) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="field-label">File Assembly Date</label>
                            <input type="date" name="file_assembly_date" class="form-control form-control-sm"
                                   value="<?= hab_e($data['file_assembly_date']) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="field-label">Retention Until</label>
                            <input type="date" name="retention_until" class="form-control form-control-sm"
                                   value="<?= hab_e($data['retention_until']) ?>">
                        </div>
                    </div>
                    <div class="d-flex justify-content-end gap-1.5 mt-3 pt-2 border-top">
                        <a href="view_engagement.php?id=<?= (int)$engagement_id ?>" class="btn btn-outline-secondary btn-sm">Cancel</a>
                        <button type="submit" name="update" value="1" class="btn btn-save btn-sm fw-semibold">
                            <i class="bi bi-check-circle"></i> Update Engagement
                        </button>
                    </div>
                </div>
            </div>
        </form>

        <div class="card card-archive shadow-none mb-2">
            <div class="card-header text-danger">
                <i class="bi bi-archive me-1"></i>Archive Engagement (Soft Delete — ISQM 1 / ISA 230 Audit Trail)
            </div>
            <div class="card-body">
                <form method="POST" onsubmit="return confirm('Archive engagement <?= hab_e($reference) ?>? It will be hidden from the active register while preserving database history.');">
                    <input type="hidden" name="csrf_token" value="<?= hab_e($csrf_token) ?>">
                    <input type="hidden" name="engagement_id" value="<?= (int)$engagement_id ?>">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-9">
                            <label class="field-label">Archive / Deletion Reason <span class="required-mark">*</span></label>
                            <input type="text" name="deletion_reason" maxlength="255" class="form-control form-control-sm"
                                   value="<?= hab_e($deletionReasonInput) ?>"
                                   placeholder="e.g. Duplicate engagement entry, client withdrew prior to fieldwork, or superseded record" required>
                        </div>
                        <div class="col-md-3 d-grid">
                            <button type="submit" name="archive_engagement" value="1" class="btn btn-outline-danger btn-sm fw-semibold">
                                <i class="bi bi-archive"></i> Archive Engagement
                            </button>
                        </div>
                    </div>
                    <small class="section-note">Sets <code>is_deleted = 1</code>, user ID, timestamp, and reason without removing underlying audit records.</small>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const auditTypes = <?= json_encode($auditTypes, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const otherTypes = <?= json_encode($otherServiceTypes, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    const categoryInputs = document.querySelectorAll('[name="service_category"]');
    const service = document.getElementById('audit_type');
    const quality = document.getElementById('auditQualitySection');
    const frameworkField = document.getElementById('frameworkField');
    const fiscalField = document.getElementById('fiscalYearField');
    const framework = document.getElementById('reporting_framework');
    const fiscal = document.getElementById('fiscal_year_end');
    const partnerYears = document.getElementById('partnerYearsField');

    const category = () => {
        const checked = document.querySelector('[name="service_category"]:checked');
        return checked ? checked.value : 'audit';
    };

    function updateCategoryFields() {
        const audit = category() === 'audit';
        if (quality) {
            quality.style.display = audit ? '' : 'none';
            quality.querySelectorAll('input').forEach(el => {
                el.disabled = !audit;
            });
        }
        if (frameworkField) frameworkField.style.display = audit ? '' : 'none';
        if (fiscalField) fiscalField.style.display = audit ? '' : 'none';
        if (framework) framework.required = audit;
        if (fiscal) fiscal.required = audit;

        if (partnerYears) {
            partnerYears.style.display = audit ? '' : 'none';
            const pInput = partnerYears.querySelector('input');
            if (!audit && pInput) pInput.value = '';
        }
    }

    function updateServices(reset = false) {
        const previous = reset ? '' : service.value;
        const options = category() === 'audit' ? auditTypes : otherTypes;

        service.innerHTML = '';
        service.add(new Option('Select Service Type', ''));

        options.forEach(v => service.add(new Option(v, v)));

        service.value = options.includes(previous) ? previous : '';
        updateCategoryFields();
    }

    categoryInputs.forEach(el => el.addEventListener('change', () => updateServices(true)));
    updateServices(false);
});
</script>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>