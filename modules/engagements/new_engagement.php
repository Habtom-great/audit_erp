<?php
declare(strict_types=1);

/**
 * ============================================================
 * HAB IT Solutions
 * File: modules/engagements/new_engagement.php
 * Purpose: Compact ISQM/ISA engagement registration form with
 *          automatic ENG-... reference generation.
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

function hab_e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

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

function hab_has_table(PDO $db, string $tableName): bool
{
    try {
        $stmt = $db->prepare('SHOW TABLES LIKE ?');
        $stmt->execute([$tableName]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('HAB IT Solutions table check error (' . $tableName . '): ' . $e->getMessage());
        return false;
    }
}

function hab_generate_engagement_ref(PDO $db, int $auditYear): string
{
    $chk = $db->prepare('SELECT COUNT(*) FROM audit_engagements WHERE engagement_ref = ?');
    for ($i = 0; $i < 10; $i++) {
        $ref = 'ENG-' . $auditYear . '-' . strtoupper(bin2hex(random_bytes(3)));
        $chk->execute([$ref]);
        if ((int)$chk->fetchColumn() === 0) {
            return $ref;
        }
    }
    return 'ENG-' . $auditYear . '-' . strtoupper(bin2hex(random_bytes(5)));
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
$reportingFrequencies = ['One-time', 'Monthly', 'Quarterly', 'Semi-annually', 'Annually', 'As required', 'As agreed'];

$qualityItems = [
    'is_pie'                         => 'Public Interest Entity (PIE)',
    'eqr_required'                   => 'EQR Required (ISQM 2)',
    'eqr_completed'                  => 'EQR Completed',
    'aml_kyc_completed'              => 'AML / KYC Verified',
    'independence_confirmed'         => 'Independence Confirmed',
    'engagement_letter_signed'       => 'Engagement Letter Signed',
    'planning_completed'             => 'Planning Completed (ISA 300)',
    'representation_letter_received' => 'Written Representations (ISA 580)',
];
$qualityFields = array_keys($qualityItems);

$preselectedClientId = (int)(filter_input(INPUT_GET, 'client_id', FILTER_VALIDATE_INT) ?: filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0);

$errors = [];
$clients = [];
$partners = [];
$titleTemplates = [];
$hasTitleTemplates = hab_has_table($conn, 'engagement_title_templates');

$defaults = [
    'client_id'             => $preselectedClientId > 0 ? (string)$preselectedClientId : '',
    'audit_year'            => date('Y'),
    'service_category'      => 'audit',
    'audit_type'            => 'External Financial Statement Audit',
    'title_mode'            => $hasTitleTemplates ? 'select' : 'new',
    'selected_title_id'     => '',
    'new_engagement_title'  => '',
    'status'                => 'Planned',
    'reporting_framework'   => 'IFRS',
    'fiscal_year_end'       => '',
    'engagement_partner_id' => '',
    'partner_years_served'  => '',
    'start_date'            => '',
    'end_date'              => '',
    'reporting_frequency'   => 'One-time',
    'report_issue_date'     => '',
    'file_assembly_date'    => '',
    'retention_until'       => '',
];
foreach ($qualityFields as $qf) {
    $defaults[$qf] = 0;
}
$data = $defaults;

if (empty($_SESSION['hab_csrf_token'])) {
    $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['hab_csrf_token'];

$loadTitleTemplates = static function (PDO $db) use ($hasTitleTemplates): array {
    if (!$hasTitleTemplates) {
        return [];
    }
    try {
        return $db->query('
            SELECT title_id, service_category, service_type, title
            FROM engagement_title_templates
            WHERE is_active = 1
            ORDER BY title
        ')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('HAB IT Solutions title load error: ' . $e->getMessage());
        return [];
    }
};

try {
    $clients = $conn->query('SELECT client_id, company_name FROM clients ORDER BY company_name')->fetchAll(PDO::FETCH_ASSOC);
    $partners = $conn->query("SELECT user_id, first_name, last_name FROM users WHERE status = 'Active' ORDER BY first_name, last_name")->fetchAll(PDO::FETCH_ASSOC);
    $titleTemplates = $loadTitleTemplates($conn);
} catch (Throwable $e) {
    error_log('HAB IT Solutions loading error: ' . $e->getMessage());
    $errors[] = 'Unable to load registration reference data.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create'])) {
    foreach ($defaults as $key => $defaultVal) {
        if (in_array($key, $qualityFields, true)) {
            $data[$key] = !empty($_POST[$key]) ? 1 : 0;
        } else {
            $data[$key] = trim((string)($_POST[$key] ?? $defaultVal));
        }
    }

    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid security token. Refresh the page and try again.';
    }

    $clientIdStr        = (string)$data['client_id'];
    $auditYearStr       = (string)$data['audit_year'];
    $serviceCategory    = (string)$data['service_category'];
    $auditType          = (string)$data['audit_type'];
    $titleMode          = (string)$data['title_mode'];
    $selectedTitleIdStr = (string)$data['selected_title_id'];
    $newTitleInput      = (string)$data['new_engagement_title'];
    $statusVal          = (string)$data['status'];
    $frameworkVal       = (string)$data['reporting_framework'];
    $fiscalYearEnd      = (string)$data['fiscal_year_end'];
    $partnerIdStr       = (string)$data['engagement_partner_id'];
    $partnerYearsStr    = (string)$data['partner_years_served'];
    $startDate          = (string)$data['start_date'];
    $endDate            = (string)$data['end_date'];
    $reportingFreq      = (string)$data['reporting_frequency'];
    $reportIssueDate    = (string)$data['report_issue_date'];
    $fileAssemblyDate   = (string)$data['file_assembly_date'];
    $retentionUntil     = (string)$data['retention_until'];

    $isAuditService = in_array($auditType, $auditTypes, true);
    $isOtherService = in_array($auditType, $otherServiceTypes, true);

    if (
        !in_array($serviceCategory, ['audit', 'other'], true)
        || ($serviceCategory === 'audit' && !$isAuditService)
        || ($serviceCategory === 'other' && !$isOtherService)
    ) {
        $errors[] = 'Select a valid service category and service type.';
    }

    $engagementTitle = '';
    if (!in_array($titleMode, ['select', 'new'], true)) {
        $errors[] = 'Select an engagement title option.';
    } elseif ($titleMode === 'select') {
        if (!$hasTitleTemplates) {
            $errors[] = 'Title templates are unavailable; choose New Title.';
        } elseif (!ctype_digit($selectedTitleIdStr) || (int)$selectedTitleIdStr < 1) {
            $errors[] = 'Select an existing engagement title.';
        } else {
            try {
                $q = $conn->prepare('
                    SELECT title
                    FROM engagement_title_templates
                    WHERE title_id = ? AND service_category = ? AND service_type = ? AND is_active = 1
                    LIMIT 1
                ');
                $q->execute([(int)$selectedTitleIdStr, $serviceCategory, $auditType]);
                $engagementTitle = (string)($q->fetchColumn() ?: '');
                if ($engagementTitle === '') {
                    $errors[] = 'Selected title does not match the service type.';
                }
            } catch (Throwable $e) {
                error_log('HAB IT Solutions title validation error: ' . $e->getMessage());
                $errors[] = 'Unable to validate the selected title.';
            }
        }
    } else {
        $engagementTitle = trim($newTitleInput);
        if ($engagementTitle === '' || mb_strlen($engagementTitle) > 200) {
            $errors[] = 'New title must be between 1 and 200 characters.';
        }
    }

    if ($serviceCategory !== 'audit' || !$isAuditService) {
        foreach ($qualityFields as $qf) {
            $data[$qf] = 0;
        }
        $partnerYearsStr = '';
        $data['partner_years_served'] = '';
    }

    if (!ctype_digit($clientIdStr) || (int)$clientIdStr < 1) {
        $errors[] = 'Select a valid client.';
    }
    if (!ctype_digit($auditYearStr) || (int)$auditYearStr < 2000 || (int)$auditYearStr > 2100) {
        $errors[] = 'Enter a valid year between 2000 and 2100.';
    }
    if (!in_array($statusVal, $statuses, true)) {
        $errors[] = 'Select a valid engagement status.';
    }

    if ($serviceCategory === 'audit') {
        if (!in_array($frameworkVal, $frameworks, true)) {
            $errors[] = 'Select a valid reporting framework.';
        }
        if ($fiscalYearEnd === '' || !hab_valid_date($fiscalYearEnd)) {
            $errors[] = 'Enter a valid fiscal year-end date.';
        }
    } else {
        if ($frameworkVal !== '' && !in_array($frameworkVal, $frameworks, true)) {
            $errors[] = 'Invalid reporting framework.';
        }
        if (!hab_valid_date($fiscalYearEnd)) {
            $errors[] = 'Invalid fiscal year-end date.';
        }
    }

    if ($startDate === '' || !hab_valid_date($startDate)) {
        $errors[] = 'Enter a valid start date.';
    }
    if (!hab_valid_date($endDate)) {
        $errors[] = 'Invalid expected end date.';
    }
    if ($startDate !== '' && $endDate !== '' && hab_valid_date($startDate) && hab_valid_date($endDate) && $endDate < $startDate) {
        $errors[] = 'Expected end date cannot precede start date.';
    }

    if ($partnerIdStr !== '' && (!ctype_digit($partnerIdStr) || (int)$partnerIdStr < 1)) {
        $errors[] = 'Invalid engagement partner selection.';
    }
    if ($partnerYearsStr !== '' && (!ctype_digit($partnerYearsStr) || (int)$partnerYearsStr > 255)) {
        $errors[] = 'Partner years served must be between 0 and 255.';
    }
    if (!in_array($reportingFreq, $reportingFrequencies, true)) {
        $errors[] = 'Select a valid reporting frequency.';
    }

    foreach ([$reportIssueDate, $fileAssemblyDate, $retentionUntil] as $dt) {
        if (!hab_valid_date($dt)) {
            $errors[] = 'One or more reporting or retention dates are invalid.';
            break;
        }
    }
    if ($reportIssueDate !== '' && $startDate !== '' && hab_valid_date($reportIssueDate) && hab_valid_date($startDate) && $reportIssueDate < $startDate) {
        $errors[] = 'Report issue date cannot precede engagement start date.';
    }
    if ($retentionUntil !== '' && $fileAssemblyDate !== '' && hab_valid_date($retentionUntil) && hab_valid_date($fileAssemblyDate) && $retentionUntil < $fileAssemblyDate) {
        $errors[] = 'Retention date cannot precede file assembly date.';
    }
    if (!empty($data['eqr_completed']) && empty($data['eqr_required'])) {
        $errors[] = 'EQR cannot be marked completed unless EQR is required.';
    }

    if (ctype_digit($clientIdStr) && (int)$clientIdStr > 0) {
        $q = $conn->prepare('SELECT COUNT(*) FROM clients WHERE client_id = ?');
        $q->execute([(int)$clientIdStr]);
        if (!(int)$q->fetchColumn()) {
            $errors[] = 'Selected client does not exist.';
        }
    }
    if ($partnerIdStr !== '' && ctype_digit($partnerIdStr)) {
        $q = $conn->prepare("SELECT COUNT(*) FROM users WHERE user_id = ? AND status = 'Active'");
        $q->execute([(int)$partnerIdStr]);
        if (!(int)$q->fetchColumn()) {
            $errors[] = 'Selected engagement partner is not active.';
        }
    }

    if (!$errors) {
        try {
            $conn->beginTransaction();

            if ($hasTitleTemplates && $titleMode === 'new') {
                $q = $conn->prepare('
                    SELECT title_id
                    FROM engagement_title_templates
                    WHERE service_category = ? AND service_type = ? AND title = ?
                    LIMIT 1
                ');
                $q->execute([$serviceCategory, $auditType, $engagementTitle]);
                $existingId = $q->fetchColumn();

                if ($existingId) {
                    $conn->prepare('UPDATE engagement_title_templates SET is_active = 1 WHERE title_id = ?')->execute([$existingId]);
                } else {
                    $conn->prepare('
                        INSERT INTO engagement_title_templates (service_category, service_type, title, is_active)
                        VALUES (?, ?, ?, 1)
                    ')->execute([$serviceCategory, $auditType, $engagementTitle]);
                }
            }

            $engagementRef = hab_generate_engagement_ref($conn, (int)$auditYearStr);

            $stmt = $conn->prepare('
                INSERT INTO audit_engagements (
                    client_id, service_category, engagement_title, audit_year,
                    audit_type, start_date, end_date, status, engagement_ref,
                    reporting_framework, fiscal_year_end, engagement_partner_id,
                    partner_years_served, is_pie, eqr_required, eqr_completed,
                    aml_kyc_completed, independence_confirmed, engagement_letter_signed,
                    planning_completed, representation_letter_received, report_issue_date,
                    reporting_frequency, file_assembly_date, retention_until, is_deleted
                ) VALUES (
                    ?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0
                )
            ');

            $stmt->execute([
                (int)$clientIdStr,
                $serviceCategory,
                $engagementTitle,
                (int)$auditYearStr,
                $auditType,
                $startDate,
                $endDate !== '' ? $endDate : null,
                $statusVal,
                $engagementRef,
                $frameworkVal !== '' ? $frameworkVal : null,
                $fiscalYearEnd !== '' ? $fiscalYearEnd : null,
                $partnerIdStr !== '' ? (int)$partnerIdStr : null,
                $partnerYearsStr !== '' ? (int)$partnerYearsStr : null,
                (int)$data['is_pie'],
                (int)$data['eqr_required'],
                (int)$data['eqr_completed'],
                (int)$data['aml_kyc_completed'],
                (int)$data['independence_confirmed'],
                (int)$data['engagement_letter_signed'],
                (int)$data['planning_completed'],
                (int)$data['representation_letter_received'],
                $reportIssueDate !== '' ? $reportIssueDate : null,
                $reportingFreq,
                $fileAssemblyDate !== '' ? $fileAssemblyDate : null,
                $retentionUntil !== '' ? $retentionUntil : null,
            ]);

            $newId = (int)$conn->lastInsertId();
            $conn->commit();

            $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['engagement_flash'] = [
                'type'    => 'success',
                'message' => 'Engagement registered successfully. Reference ID: ' . $engagementRef,
                'ref'     => $engagementRef,
            ];

            header('Location: view_engagement.php?id=' . $newId, true, 303);
            exit;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log('HAB IT Solutions engagement save error: ' . $e->getMessage());
            $errors[] = 'Unable to save the engagement. Verify inputs and try again.';
        }
    }
}

if ($errors) {
    $titleTemplates = $loadTitleTemplates($conn);
}

$pageTitle = 'Register New Engagement';
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.eng-new { width: 100%; max-width: 980px; margin: 0 auto; font-size: 12.5px; color: #1e293b; }
.eng-new .eng-title { font-size: 16px; font-weight: 700; color: #0f1f38; margin: 0; }
.eng-new .card { border: 1px solid #dfe5ee; border-radius: 6px; background: #fff; margin-bottom: 10px; }
.eng-new .card-header { font-size: 11.5px; font-weight: 700; color: #0f1f38; background: #fafbfd; border-bottom: 1px solid #e6ebf2; padding: 7px 12px; }
.eng-new .card-body { padding: 10px 12px; }
.eng-new .field-label { display: block; color: #475569; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; margin-bottom: 3px; }
.eng-new .required-mark { color: #b42318; }
.eng-new input[type="date"].eng-date { width: 148px; max-width: 100%; padding-left: 7px; padding-right: 7px; font-variant-numeric: tabular-nums; }
.eng-new .eng-year { width: 92px; max-width: 100%; font-variant-numeric: tabular-nums; }
.eng-new .cat-pill { display: inline-flex; align-items: center; gap: 6px; border: 1px solid #dfe5ee; border-radius: 5px; padding: 4px 10px; cursor: pointer; background: #fafbfd; font-weight: 600; font-size: 12px; }
.eng-new .cat-pill:has(input:checked) { border-color: #0f1f38; background: #eef3fa; color: #0f1f38; }
.eng-new .gate-box { border: 1px solid #e6ebf2; border-radius: 5px; padding: 5px 8px; background: #fafbfd; height: 100%; }
.eng-new .btn-sm { font-size: 11.5px; padding: 5px 10px; border-radius: 5px; }
.eng-new .btn-save { background: #0f1f38; border-color: #0f1f38; color: #fff; }
.eng-new .btn-save:hover { background: #1b2f4f; border-color: #1b2f4f; color: #fff; }
</style>

<div class="eng-new">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div>
            <h2 class="eng-title"><i class="bi bi-plus-circle text-primary me-1"></i>Register New Engagement</h2>
            <div class="text-muted small">Core ISQM / ISA acceptance &amp; engagement setup with automatic <code>ENG-...</code> reference</div>
        </div>
        <a href="engagements.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left"></i> List
        </a>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-danger py-1.5 mb-2">
            <strong>Please resolve the following:</strong>
            <ul class="mb-0 mt-1 ps-3">
                <?php foreach ($errors as $error): ?><li><?= hab_e($error) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (!$clients): ?>
        <div class="alert alert-warning py-1.5 mb-2">
            No clients available. <a href="../clients/new_client.php" class="alert-link">Register a client</a> first.
        </div>
    <?php endif; ?>

    <form method="POST" id="newEngagementForm">
        <input type="hidden" name="csrf_token" value="<?= hab_e($csrfToken) ?>">

        <!-- Card 1: Classification & Scope -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span>1. Classification &amp; Engagement Scope</span>
                <div class="d-flex align-items-center gap-2">
                    <?php foreach (['audit' => 'Audit & Assurance', 'other' => 'Other Services'] as $value => $label): ?>
                        <label class="cat-pill mb-0" for="category_<?= $value ?>">
                            <input class="form-check-input m-0" type="radio" name="service_category"
                                   id="category_<?= $value ?>" value="<?= $value ?>"
                                   <?= $data['service_category'] === $value ? 'checked' : '' ?> required>
                            <span><?= hab_e($label) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
                    <div style="flex: 1 1 240px; max-width: 340px;">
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

                    <div style="flex: 1 1 220px; max-width: 280px;">
                        <label class="field-label">Service Type <span class="required-mark">*</span></label>
                        <select name="audit_type" id="audit_type" class="form-select form-select-sm" required>
                            <option value="">Select Service Type</option>
                            <?php foreach (array_merge($auditTypes, $otherServiceTypes) as $v): ?>
                                <option value="<?= hab_e($v) ?>" <?= $data['audit_type'] === $v ? 'selected' : '' ?>><?= hab_e($v) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="field-label">Year <span class="required-mark">*</span></label>
                        <input type="number" name="audit_year" min="2000" max="2100"
                               class="form-control form-control-sm eng-year" value="<?= hab_e($data['audit_year']) ?>" required>
                    </div>

                    <div style="width: 132px;">
                        <label class="field-label">Status <span class="required-mark">*</span></label>
                        <select name="status" class="form-select form-select-sm" required>
                            <?php foreach ($statuses as $v): ?>
                                <option value="<?= hab_e($v) ?>" <?= $data['status'] === $v ? 'selected' : '' ?>><?= hab_e($v) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
                    <div style="flex: 1 1 320px; max-width: 480px;">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                            <label class="field-label mb-0">Engagement Title <span class="required-mark">*</span></label>
                            <div class="d-flex gap-2">
                                <?php if ($hasTitleTemplates): ?>
                                    <label class="form-check-label small mb-0" for="title_existing">
                                        <input type="radio" class="form-check-input me-1" name="title_mode" id="title_existing"
                                               value="select" <?= $data['title_mode'] === 'select' ? 'checked' : '' ?> required>Existing
                                    </label>
                                <?php endif; ?>
                                <label class="form-check-label small mb-0" for="title_new">
                                    <input type="radio" class="form-check-input me-1" name="title_mode" id="title_new"
                                           value="new" <?= ($data['title_mode'] === 'new' || !$hasTitleTemplates) ? 'checked' : '' ?>>New
                                </label>
                            </div>
                        </div>
                        <?php if ($hasTitleTemplates): ?>
                            <div id="existingTitleField">
                                <select name="selected_title_id" id="selected_title_id" class="form-select form-select-sm">
                                    <option value="">Select Engagement Title</option>
                                </select>
                            </div>
                        <?php endif; ?>
                        <div id="newTitleField" style="<?= $hasTitleTemplates ? 'display:none' : '' ?>">
                            <input type="text" name="new_engagement_title" id="new_engagement_title"
                                   maxlength="200" class="form-control form-control-sm"
                                   value="<?= hab_e($data['new_engagement_title']) ?>"
                                   placeholder="e.g. Statutory Financial Statement Audit FY2026">
                        </div>
                    </div>

                    <div id="frameworkField" style="width: 150px;">
                        <label class="field-label">Framework <span class="required-mark">*</span></label>
                        <select name="reporting_framework" id="reporting_framework" class="form-select form-select-sm">
                            <option value="">Framework</option>
                            <?php foreach ($frameworks as $v): ?>
                                <option value="<?= hab_e($v) ?>" <?= $data['reporting_framework'] === $v ? 'selected' : '' ?>><?= hab_e($v) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-end gap-2">
                    <div id="fiscalYearField">
                        <label class="field-label">Fiscal Year-End <span class="required-mark">*</span></label>
                        <input type="date" name="fiscal_year_end" id="fiscal_year_end"
                               class="form-control form-control-sm eng-date" value="<?= hab_e($data['fiscal_year_end']) ?>">
                    </div>

                    <div>
                        <label class="field-label">Start Date <span class="required-mark">*</span></label>
                        <input type="date" name="start_date"
                               class="form-control form-control-sm eng-date" value="<?= hab_e($data['start_date']) ?>" required>
                    </div>

                    <div>
                        <label class="field-label">Target End Date</label>
                        <input type="date" name="end_date"
                               class="form-control form-control-sm eng-date" value="<?= hab_e($data['end_date']) ?>">
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 2: Partner & ISQM/ISA Quality Gates -->
        <div class="card" id="auditQualitySection">
            <div class="card-header">2. Engagement Partner &amp; ISQM / ISA Quality Gates</div>
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
                    <div style="flex: 1 1 240px; max-width: 340px;">
                        <label class="field-label">Engagement Partner / Lead</label>
                        <select name="engagement_partner_id" class="form-select form-select-sm">
                            <option value="">Not Assigned Yet</option>
                            <?php foreach ($partners as $p): ?>
                                <option value="<?= (int)$p['user_id'] ?>" <?= (string)$data['engagement_partner_id'] === (string)$p['user_id'] ? 'selected' : '' ?>>
                                    <?= hab_e(trim($p['first_name'] . ' ' . $p['last_name'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="partnerYearsField">
                        <label class="field-label">Partner Years Served</label>
                        <input type="number" name="partner_years_served" min="0" max="255"
                               class="form-control form-control-sm eng-year" value="<?= hab_e($data['partner_years_served']) ?>">
                    </div>
                </div>

                <div class="row g-1.5">
                    <?php foreach ($qualityItems as $key => $label): ?>
                        <div class="col-xl-3 col-md-4 col-sm-6">
                            <div class="gate-box d-flex align-items-center">
                                <div class="form-check mb-0">
                                    <input type="checkbox" name="<?= $key ?>" id="<?= $key ?>" value="1"
                                           class="form-check-input" <?= !empty($data[$key]) ? 'checked' : '' ?>>
                                    <label class="form-check-label fw-semibold" style="font-size:11px;" for="<?= $key ?>">
                                        <?= hab_e($label) ?>
                                    </label>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Card 3: Reporting & Retention -->
        <div class="card">
            <div class="card-header">3. Reporting &amp; File Retention (ISQM 1)</div>
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-end justify-content-between gap-2">
                    <div class="d-flex flex-wrap align-items-end gap-2">
                        <div style="width: 150px;">
                            <label class="field-label">Frequency <span class="required-mark">*</span></label>
                            <select name="reporting_frequency" class="form-select form-select-sm" required>
                                <?php foreach ($reportingFrequencies as $v): ?>
                                    <option value="<?= hab_e($v) ?>" <?= $data['reporting_frequency'] === $v ? 'selected' : '' ?>><?= hab_e($v) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="field-label">Report Issue Date</label>
                            <input type="date" name="report_issue_date"
                                   class="form-control form-control-sm eng-date" value="<?= hab_e($data['report_issue_date']) ?>">
                        </div>
                        <div>
                            <label class="field-label">File Assembly Date</label>
                            <input type="date" name="file_assembly_date"
                                   class="form-control form-control-sm eng-date" value="<?= hab_e($data['file_assembly_date']) ?>">
                        </div>
                        <div>
                            <label class="field-label">Retention Until</label>
                            <input type="date" name="retention_until"
                                   class="form-control form-control-sm eng-date" value="<?= hab_e($data['retention_until']) ?>">
                        </div>
                    </div>

                    <button type="submit" name="create" value="1" class="btn btn-save btn-sm fw-semibold">
                        <i class="bi bi-check2"></i> Register Engagement
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
(function () {
    const auditTypes = <?= json_encode($auditTypes, JSON_UNESCAPED_UNICODE) ?>;
    const otherTypes = <?= json_encode($otherServiceTypes, JSON_UNESCAPED_UNICODE) ?>;
    const templates  = <?= json_encode($titleTemplates, JSON_UNESCAPED_UNICODE) ?>;
    const initialType = <?= json_encode((string)$data['audit_type'], JSON_UNESCAPED_UNICODE) ?>;
    const initialTitleId = <?= json_encode((string)$data['selected_title_id'], JSON_UNESCAPED_UNICODE) ?>;

    const typeSelect = document.getElementById('audit_type');
    const titleSelect = document.getElementById('selected_title_id');
    const existingField = document.getElementById('existingTitleField');
    const newField = document.getElementById('newTitleField');
    const frameworkField = document.getElementById('frameworkField');
    const frameworkSelect = document.getElementById('reporting_framework');
    const fiscalField = document.getElementById('fiscalYearField');
    const fiscalInput = document.getElementById('fiscal_year_end');
    const qualitySection = document.getElementById('auditQualitySection');
    const partnerYearsField = document.getElementById('partnerYearsField');

    function getCategory() {
        const checked = document.querySelector('input[name="service_category"]:checked');
        return checked ? checked.value : 'audit';
    }

    function getTitleMode() {
        const checked = document.querySelector('input[name="title_mode"]:checked');
        return checked ? checked.value : 'new';
    }

    function populateServiceTypes(keepCurrent) {
        const cat = getCategory();
        const list = cat === 'other' ? otherTypes : auditTypes;
        const current = keepCurrent && typeSelect.value ? typeSelect.value : initialType;

        typeSelect.innerHTML = '<option value="">Select Service Type</option>';
        list.forEach((item) => {
            const opt = document.createElement('option');
            opt.value = item;
            opt.textContent = item;
            if (item === current) {
                opt.selected = true;
            }
            typeSelect.appendChild(opt);
        });
        if (!typeSelect.value && list.length > 0) {
            typeSelect.value = list[0];
        }
        populateTitleTemplates();
    }

    function populateTitleTemplates() {
        if (!titleSelect) return;
        const cat = getCategory();
        const srvType = typeSelect.value;
        const currentId = titleSelect.value || initialTitleId;

        titleSelect.innerHTML = '<option value="">Select Engagement Title</option>';
        templates.forEach((tpl) => {
            if (tpl.service_category === cat && tpl.service_type === srvType) {
                const opt = document.createElement('option');
                opt.value = String(tpl.title_id);
                opt.textContent = tpl.title;
                if (String(tpl.title_id) === String(currentId)) {
                    opt.selected = true;
                }
                titleSelect.appendChild(opt);
            }
        });
    }

    function syncVisibility() {
        const cat = getCategory();
        const isAudit = cat === 'audit';
        const mode = getTitleMode();

        if (existingField && newField) {
            existingField.style.display = mode === 'select' ? '' : 'none';
            newField.style.display = mode === 'new' ? '' : 'none';
        }
        if (frameworkField) {
            frameworkField.style.display = isAudit ? '' : 'none';
        }
        if (frameworkSelect) {
            frameworkSelect.required = isAudit;
        }
        if (fiscalField) {
            fiscalField.style.display = isAudit ? '' : 'none';
        }
        if (fiscalInput) {
            fiscalInput.required = isAudit;
        }
        if (qualitySection) {
            qualitySection.style.display = isAudit ? '' : 'none';
        }
        if (partnerYearsField) {
            partnerYearsField.style.display = isAudit ? '' : 'none';
        }
    }

    document.querySelectorAll('input[name="service_category"]').forEach((el) => {
        el.addEventListener('change', () => {
            populateServiceTypes(false);
            syncVisibility();
        });
    });

    document.querySelectorAll('input[name="title_mode"]').forEach((el) => {
        el.addEventListener('change', syncVisibility);
    });

    if (typeSelect) {
        typeSelect.addEventListener('change', populateTitleTemplates);
    }

    populateServiceTypes(true);
    syncVisibility();
})();
</script>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>