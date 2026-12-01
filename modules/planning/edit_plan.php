
<?php
/**
 * HAB Audit ERP
 * File: modules/planning/edit_plan.php
 * Purpose: Edit and revise an audit plan, access its planning checklist,
 *          and delete a Draft plan that has no work recorded against it.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ======================================
// ACCESS CONTROL AND DATABASE
// ======================================
require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();

$accessControlFile = __DIR__ . '/../../includes/access_control.php';
if (is_file($accessControlFile)) {
    require_once $accessControlFile;
}

require_once __DIR__ . '/../../config/database.php';
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ======================================
// HELPER FUNCTIONS
// ======================================
if (!function_exists('h')) {
    function h($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('editPlanPostValue')) {
    function editPlanPostValue(string $key, string $default = ''): string
    {
        $value = $_POST[$key] ?? $default;
        return is_scalar($value) ? trim((string)$value) : $default;
    }
}

// Permission check for the delete action. If the permission system has no
// "delete" right for planning, only the delete button is affected.
if (!function_exists('kgPlanCan')) {
    function kgPlanCan(string $action): bool
    {
        return function_exists('kg_has_permission')
            ? (bool)kg_has_permission('planning', $action)
            : true;
    }
}

// Company-specific considerations are stored at the end of the procedures
// text under this heading (the same way create_plan.php saves them).
$companyHeading = 'Company-specific considerations:';

if (!function_exists('kgSplitCompanyNotes')) {
    function kgSplitCompanyNotes(string $text, string $heading): array
    {
        $pos = strpos($text, $heading);
        if ($pos === false) {
            return [$text, ''];
        }
        return [
            rtrim(substr($text, 0, $pos)),
            trim(substr($text, $pos + strlen($heading)))
        ];
    }
}

if (!function_exists('kgTextLength')) {
    function kgTextLength(string $text): int
    {
        return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    }
}

// ------------------------------------------------------
// COMMON PLAN NOTES (the user may select any of these and edit them)
// ------------------------------------------------------
$commonNotes = [
    'objectives' => [
        'To express an opinion on whether the financial statements give a true and fair view, in all material respects, in accordance with the applicable financial reporting framework.',
        'To obtain reasonable assurance that the financial statements as a whole are free from material misstatement, whether due to fraud or error.',
        'To obtain an understanding of the entity and its environment, including its internal control, in order to identify and assess the risks of material misstatement.',
        'To design and perform audit procedures that respond appropriately to the assessed risks, including the risks of fraud.',
        'To assess compliance with the laws and regulations that have a direct effect on the financial statements, including tax obligations.',
        'To evaluate the appropriateness of the going concern assumption and related disclosures.',
        'To follow up on the matters and recommendations raised in the prior-year audit and management letter.',
        'To communicate significant findings and control deficiencies to management and those charged with governance.',
    ],
    'scope' => [
        'The financial year under audit as stated in the engagement letter, including the opening balances brought forward.',
        'The statement of financial position, statement of profit or loss and other comprehensive income, statement of changes in equity, statement of cash flows and the notes to the financial statements.',
        'Revenue recognition, trade receivables and the related controls.',
        'Purchases, trade payables, accruals and expenses.',
        'Inventory existence, valuation and the year-end count.',
        'Property, plant and equipment, including additions, disposals and depreciation.',
        'Cash and bank balances, including bank reconciliations and confirmations.',
        'Payroll, employee benefits and statutory deductions.',
        'Income tax, value added tax, withholding tax and other statutory obligations.',
        'Related party relationships, transactions and disclosures.',
        'Events after the reporting period up to the date of the auditor\'s report.',
        'Information systems and general IT controls relevant to financial reporting.',
    ],
    'procedures' => [
        'Perform risk assessment procedures and obtain an understanding of the entity and its internal control (ISA 315).',
        'Determine materiality, performance materiality and the clearly trivial threshold (ISA 320).',
        'Perform analytical procedures at the planning and completion stages (ISA 520).',
        'Obtain external confirmations from banks, customers, suppliers and legal advisers (ISA 505).',
        'Attend and observe the physical inventory count and test the valuation of inventory (ISA 501).',
        'Select samples of transactions and agree them to supporting documentation (ISA 530).',
        'Test journal entries and review accounting estimates for indicators of management bias (ISA 240 and ISA 540).',
        'Inspect title documents and test additions, disposals and depreciation of property, plant and equipment.',
        'Test the completeness of liabilities through the review of post year-end payments and supplier statements.',
        'Evaluate the identification of related parties and the related disclosures (ISA 550).',
        'Evaluate management\'s going concern assessment (ISA 570).',
        'Review events after the reporting period (ISA 560).',
        'Obtain written representations from management (ISA 580).',
        'Review the working papers and the financial statements before the auditor\'s report is issued.',
    ],
];

// ======================================
// VALIDATE PLAN ID
// ======================================
$planInput = $_GET['plan_id'] ?? null;
if ((!is_scalar($planInput) || $planInput === '') && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $planInput = $_POST['plan_id'] ?? null;
}

$planId = filter_var($planInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$planId) {
    $_SESSION['planning_flash'] = ['type' => 'danger', 'message' => 'Invalid audit plan identifier provided.'];
    header('Location: audit_planning_dashboard.php');
    exit;
}

// ======================================
// CSRF TOKEN INITIALIZATION
// ======================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];
$errors = [];

// ======================================
// LOAD SELECTED AUDIT PLAN
// ======================================
try {
    $stmt = $conn->prepare("
        SELECT
            ap.*,
            ae.engagement_title,
            ae.audit_year,
            ae.audit_type,
            ae.status AS engagement_status,
            ae.engagement_id,
            ae.engagement_ref,
            c.company_name
        FROM audit_plans ap
        INNER JOIN audit_engagements ae ON ap.engagement_id = ae.engagement_id
        INNER JOIN clients c ON ae.client_id = c.client_id
        WHERE ap.plan_id = ?
          AND COALESCE(ae.is_deleted, 0) = 0
        LIMIT 1
    ");
    $stmt->execute([$planId]);
    $plan = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$plan) {
        $_SESSION['planning_flash'] = ['type' => 'warning', 'message' => 'Audit plan not found or has been archived.'];
        header('Location: audit_planning_dashboard.php');
        exit;
    }
} catch (PDOException $e) {
    error_log('HAB Edit Plan Load Error: ' . $e->getMessage());
    die('Unable to load the selected audit plan due to a database error.');
}

// ======================================
// LOAD ASSOCIATED CHECKLIST INFORMATION
// ======================================
$checklist = null;
try {
    $checklistStmt = $conn->prepare("
        SELECT checklist_id, plan_id, revision_no, checklist_status
        FROM audit_plan_checklists
        WHERE plan_id = ?
        ORDER BY revision_no DESC
        LIMIT 1
    ");
    $checklistStmt->execute([$planId]);
    $checklist = $checklistStmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('HAB Edit Plan Checklist Load Error: ' . $e->getMessage());
}

// Split the stored procedures into the main text and the company notes
list($proceduresMain, $companyNotes) = kgSplitCompanyNotes((string)($plan['procedures'] ?? ''), $companyHeading);

// A plan may be deleted only while it is a Draft, and its checklist (if any)
// is still a Draft. Approved, in-progress and completed plans are audit
// documentation and must be kept.
$planIsDraft = strcasecmp(trim((string)($plan['status'] ?? '')), 'Draft') === 0;
$checklistIsDraft = !$checklist || strcasecmp(trim((string)($checklist['checklist_status'] ?? '')), 'Draft') === 0;
$canDeletePlan = $planIsDraft && $checklistIsDraft && kgPlanCan('delete');

// ======================================
// HANDLE PLAN DELETION
// ======================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_plan'])) {

    $postedToken = $_POST['csrf_token'] ?? '';

    if (!is_string($postedToken) || !hash_equals($csrfToken, $postedToken)) {
        $errors[] = 'Session security validation failed. Please refresh the page and try again.';
    } elseif (!kgPlanCan('delete')) {
        $errors[] = 'You do not have permission to delete audit plans.';
    } elseif (!$planIsDraft || !$checklistIsDraft) {
        $errors[] = 'Only a Draft plan with a Draft checklist can be deleted. Approved, in-progress and completed plans are kept as audit documentation.';
    } else {
        try {
            $conn->beginTransaction();

            $conn->prepare("DELETE FROM audit_plan_checklists WHERE plan_id = ?")->execute([$planId]);
            $conn->prepare("DELETE FROM audit_plans WHERE plan_id = ?")->execute([$planId]);

            $conn->commit();

            error_log('HAB audit plan #' . $planId . ' deleted by user ' . ($_SESSION['user_id'] ?? '?'));

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: audit_planning_dashboard.php?deleted=1');
            exit;

        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log('HAB Edit Plan Delete Error: ' . $e->getMessage());
            $errors[] = 'This plan could not be deleted because other records are linked to it. Change its status instead of deleting it.';
        }
    }
}

// ======================================
// HANDLE FORM SUBMISSION (UPDATE)
// ======================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_plan'])) {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($postedToken) || !hash_equals($csrfToken, $postedToken)) {
        $errors[] = 'Session security validation failed. Please refresh the page and try again.';
    }

    $planTitle    = editPlanPostValue('plan_title');
    $objectives   = editPlanPostValue('objectives');
    $scope        = editPlanPostValue('scope');
    $procedures   = editPlanPostValue('procedures');
    $companyPosted = editPlanPostValue('company_notes');
    $plannedDate  = editPlanPostValue('planned_date');
    $status       = editPlanPostValue('status');

    if ($planTitle === '') {
        $errors[] = 'Plan title is required.';
    } elseif (kgTextLength($planTitle) > 200) {
        $errors[] = 'Plan title cannot exceed 200 characters.';
    }

    foreach ([
        'Audit objectives' => $objectives,
        'Audit scope' => $scope,
        'Planned audit procedures' => $procedures,
        'Company-specific considerations' => $companyPosted
    ] as $fieldLabel => $fieldText) {
        if (kgTextLength($fieldText) > 20000) {
            $errors[] = $fieldLabel . ' cannot exceed 20,000 characters.';
        }
    }

    $allowedStatuses = ['Draft', 'Approved', 'In Progress', 'Completed'];
    if (!in_array($status, $allowedStatuses, true)) {
        $errors[] = 'Please select a valid plan status.';
    }

    if ($plannedDate !== '') {
        $date = DateTime::createFromFormat('!Y-m-d', $plannedDate);
        if (!$date || $date->format('Y-m-d') !== $plannedDate) {
            $errors[] = 'Please enter a valid planned execution date.';
        }
    }

    if (empty($errors)) {

        // Company-specific considerations are saved with the procedures
        $proceduresToSave = $procedures;
        if ($companyPosted !== '') {
            $proceduresToSave = ($procedures !== '' ? $procedures . "\n\n" : '')
                . $companyHeading . "\n" . $companyPosted;
        }

        try {
            $update = $conn->prepare("
                UPDATE audit_plans
                SET plan_title = ?, objectives = ?, scope = ?, procedures = ?, planned_date = ?, status = ?
                WHERE plan_id = ?
            ");
            $update->execute([
                $planTitle,
                $objectives !== '' ? $objectives : null,
                $scope !== '' ? $scope : null,
                $proceduresToSave !== '' ? $proceduresToSave : null,
                $plannedDate !== '' ? $plannedDate : null,
                $status,
                $planId
            ]);

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['planning_flash'] = [
                'type' => 'success',
                'message' => 'Audit plan updated successfully.'
            ];

            header('Location: edit_plan.php?plan_id=' . $planId);
            exit;
        } catch (PDOException $e) {
            error_log('HAB Edit Plan Update Error: ' . $e->getMessage());
            $errors[] = 'Unable to save the audit plan updates to the database.';
        }
    }

    // Preserve form input values on validation error
    $plan['plan_title']   = $planTitle;
    $plan['objectives']   = $objectives;
    $plan['scope']        = $scope;
    $plan['planned_date'] = $plannedDate;
    $plan['status']       = $status;
    $proceduresMain       = $procedures;
    $companyNotes         = $companyPosted;
}

// Flash messages
$flash = $_SESSION['planning_flash'] ?? null;
unset($_SESSION['planning_flash']);

$pageTitle = 'Edit Audit Plan - ' . ($plan['plan_title'] ?? 'Plan');
require_once __DIR__ . '/../../includes/header-1.php';

$cpStyles = <<<'CSS'
<style>
/* The content column takes ALL space beside the sidebar and the
   inner wrapper is centred in it (rules live on this page). */
.cp-main{flex:1 1 0!important;width:auto!important;max-width:none!important;min-width:0!important;margin:0!important;padding:0!important}

.cp-page{background:#f4f6f9;min-height:100vh;padding:14px 8px 28px;color:#2b3a50;font-size:13px}
.cp-wrap{max-width:1320px;margin:0 auto}
.cp-top{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px}
.cp-top h1{font-size:20px;font-weight:700;color:#0f1f38;margin:0}
.cp-sub{color:#5a6a82;font-size:12.5px}
.cp-page .btn{font-size:13px;padding:.3rem .75rem}
.cp-page .btn-main{background:#0f1f38;border-color:#0f1f38;color:#fff}
.cp-page .btn-main:hover{background:#1b2f4f;border-color:#1b2f4f;color:#fff}
.cp-page .alert{padding:6px 12px;margin-bottom:10px;font-size:13px}
.cp-page :focus-visible{outline:3px solid #5b9cf5;outline-offset:2px}

/* engagement summary band */
.cp-band{background:#fff;border:1px solid #dde3ec;border-left:4px solid #0f1f38;border-radius:4px;padding:9px 14px;margin-bottom:10px;display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:6px 16px}
.cp-band .cell span{display:block;color:#5a6a82;font-size:11.5px;font-weight:600;text-transform:uppercase;letter-spacing:.4px}
.cp-band .cell b{display:block;color:#0f1f38;font-size:13.5px;font-weight:600;overflow-wrap:anywhere}
.cp-band .cell.wide{grid-column:span 2}

/* form blocks */
.cp-block{background:#fff;border:1px solid #dde3ec;border-top:3px solid #0f1f38;border-radius:4px;margin-bottom:10px}
.cp-block-head{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;padding:8px 14px;border-bottom:1px solid #dde3ec}
.cp-block-head h2{margin:0;font-size:14.5px;font-weight:700;color:#0f1f38}
.cp-block-head small{color:#5a6a82;font-size:12px}
.cp-block-body{padding:10px 14px}
.cp-page .form-label{font-size:12.5px;font-weight:600;color:#0f1f38;margin-bottom:3px}
.cp-page .form-control{font-size:13px;padding:.3rem .6rem}
.cp-page .form-control:focus{border-color:#1d4f91;box-shadow:0 0 0 3px rgba(29,79,145,.15)}

/* justified, readable text areas */
.cp-text{text-align:justify;text-justify:inter-word;hyphens:auto;line-height:1.55;resize:vertical;min-height:120px}

/* common notes picker */
.cp-notes{margin:6px 0 8px;border:1px solid #dde3ec;border-radius:4px;background:#f8fafc}
.cp-notes summary{cursor:pointer;padding:5px 10px;font-weight:600;color:#1d4f91;font-size:12.5px;list-style:none}
.cp-notes summary::-webkit-details-marker{display:none}
.cp-notes summary::before{content:"\25B8";display:inline-block;margin-right:6px;transition:transform .15s}
.cp-notes[open] summary::before{transform:rotate(90deg)}
.cp-notes-list{max-height:210px;overflow:auto;padding:2px 10px 6px;border-top:1px solid #e3e9f1}
.cp-note{display:flex;gap:8px;align-items:flex-start;padding:4px 0;border-bottom:1px dashed #e3e9f1;text-align:justify;line-height:1.4}
.cp-note:last-child{border-bottom:0}
.cp-note input{margin-top:3px;flex:0 0 auto}
.cp-notes-actions{display:flex;gap:6px;flex-wrap:wrap;padding:6px 10px;border-top:1px solid #e3e9f1;background:#fff;border-radius:0 0 4px 4px}
.cp-notes-actions button{font-size:12px;padding:2px 10px}

/* picker table (step 1) */
.cp-card{background:#fff;border:1px solid #dde3ec;border-top:3px solid #0f1f38;border-radius:4px}
.cp-card-head{padding:8px 14px;border-bottom:1px solid #dde3ec;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
.cp-card-head h2{font-size:14.5px;font-weight:700;color:#0f1f38;margin:0}
.cp-table{width:100%;border-collapse:collapse}
.cp-table th{background:#f3f6fa;font-size:12.5px;font-weight:800;padding:7px 12px;text-align:left;border-bottom:1px solid #dde3ec;white-space:nowrap}
.cp-table td{padding:5px 12px;border-bottom:1px solid #e9eef4;vertical-align:middle;white-space:nowrap}
.cp-table tbody tr:last-child td{border-bottom:0}
.cp-table tbody tr:hover{background:#f7fafd}

/* checklist banner and danger zone */
.cp-check{background:#fff;border:1px solid #dde3ec;border-left:4px solid #0dcaf0;border-radius:4px;padding:8px 14px;margin-bottom:10px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
.cp-danger{background:#fff;border:1px solid #f1b4b4;border-left:4px solid #b42318;border-radius:4px;padding:10px 14px;margin-bottom:10px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
.cp-danger b{color:#8f1d1d}
.cp-flash{margin-bottom:10px}

@media(max-width:991px){.cp-band{grid-template-columns:repeat(2,minmax(0,1fr))}.cp-band .cell.wide{grid-column:span 2}}
@media(max-width:575px){.cp-page{padding:12px 8px 24px}}
</style>
CSS;

echo $cpStyles;

$statuses = ['Draft', 'Approved', 'In Progress', 'Completed'];

$statusBadge = 'secondary';
switch (strtolower(trim((string)($plan['status'] ?? '')))) {
    case 'draft':       $statusBadge = 'warning text-dark'; break;
    case 'approved':
    case 'completed':   $statusBadge = 'success'; break;
    case 'in progress': $statusBadge = 'primary'; break;
}

// Text areas that have a common-notes picker
$noteFields = [
    'objectives' => [
        'label' => 'Audit objectives',
        'hint'  => 'What the audit is intended to achieve.',
        'rows'  => 7,
        'value' => (string)($plan['objectives'] ?? '')
    ],
    'scope' => [
        'label' => 'Audit scope',
        'hint'  => 'Period, areas and coverage of the audit.',
        'rows'  => 7,
        'value' => (string)($plan['scope'] ?? '')
    ],
    'procedures' => [
        'label' => 'Planned audit procedures',
        'hint'  => 'Planned testing and the responses to assessed risks.',
        'rows'  => 9,
        'value' => $proceduresMain
    ],
];
?>

<div class="container-fluid">
    <div class="row">
        <?php require_once __DIR__ . '/../../includes/sidebar-1.php'; ?>

        <div class="cp-main content">
        <div class="cp-page">
        <div class="cp-wrap">

            <!-- Flash message -->
            <?php if ($flash): ?>
                <div class="alert alert-<?= h($flash['type']) ?> alert-dismissible fade show" role="alert">
                    <?= h($flash['message']) ?>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <!-- Validation errors -->
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger" role="alert">
                    <strong>Please correct the following:</strong>
                    <ul class="mb-0 mt-1 ps-3">
                        <?php foreach ($errors as $error): ?>
                            <li><?= h($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <!-- Page header -->
            <div class="cp-top">
                <div>
                    <h1>Edit audit plan</h1>
                    <span class="cp-sub">Update the objectives, scope, procedures and status of this plan.</span>
                </div>
                <div class="d-flex gap-2">
                    <a href="view_plan.php?plan_id=<?= (int)$planId ?>" class="btn btn-outline-primary">
                        <i class="bi bi-eye me-1"></i> View plan
                    </a>
                    <a href="audit_planning_dashboard.php" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left me-1"></i> Back to register
                    </a>
                </div>
            </div>

            <!-- Engagement summary -->
            <div class="cp-band" aria-label="Engagement information">
                <div class="cell wide">
                    <span>Company</span>
                    <b><?= h($plan['company_name']) ?></b>
                </div>
                <div class="cell wide">
                    <span>Engagement</span>
                    <b><?= h($plan['engagement_title']) ?></b>
                </div>
                <div class="cell">
                    <span>Audit year</span>
                    <b><?= h($plan['audit_year']) ?></b>
                </div>
                <div class="cell">
                    <span>Audit type</span>
                    <b><?= h($plan['audit_type']) ?></b>
                </div>
                <div class="cell">
                    <span>Plan / reference</span>
                    <b>#<?= (int)$plan['plan_id'] ?> &middot; <?= h($plan['engagement_ref'] ?? 'N/A') ?></b>
                </div>
                <div class="cell">
                    <span>Current status</span>
                    <b><span class="badge bg-<?= h($statusBadge) ?>"><?= h($plan['status']) ?></span></b>
                </div>
            </div>

            <!-- Planning checklist -->
            <div class="cp-check">
                <div>
                    <b><i class="bi bi-list-check text-info me-1"></i> Planning checklist</b>
                    <span class="cp-sub ms-2">
                        <?php if ($checklist): ?>
                            #<?= (int)$checklist['checklist_id'] ?> &middot; revision v<?= h($checklist['revision_no']) ?> &middot;
                            <span class="badge bg-secondary"><?= h($checklist['checklist_status']) ?></span>
                        <?php else: ?>
                            No checklist has been created yet for this plan.
                        <?php endif; ?>
                    </span>
                </div>
                <a href="planning_checklist.php?plan_id=<?= (int)$planId ?>" class="btn btn-info text-dark fw-semibold">
                    <i class="bi bi-pencil-square me-1"></i>
                    <?= $checklist ? 'Edit planning checklist' : 'Create planning checklist' ?>
                </a>
            </div>

            <form method="POST" action="edit_plan.php?plan_id=<?= (int)$planId ?>">
                <input type="hidden" name="plan_id" value="<?= (int)$planId ?>">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">

                <!-- PLAN DETAILS -->
                <section class="cp-block" aria-labelledby="hPlan">
                    <div class="cp-block-head">
                        <h2 id="hPlan"><i class="bi bi-clipboard-check me-1"></i>Plan details</h2>
                    </div>
                    <div class="cp-block-body">
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label" for="plan_title">
                                    Audit plan title <span class="text-danger">*</span>
                                </label>
                                <input type="text" id="plan_title" name="plan_title"
                                       class="form-control" maxlength="200" required
                                       value="<?= h($plan['plan_title']) ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="planned_date">Planned execution date</label>
                                <input type="date" id="planned_date" name="planned_date"
                                       class="form-control" value="<?= h($plan['planned_date']) ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="status">
                                    Plan status <span class="text-danger">*</span>
                                </label>
                                <select id="status" name="status" class="form-select form-select-sm" required>
                                    <?php foreach ($statuses as $option): ?>
                                        <option value="<?= h($option) ?>" <?= (($plan['status'] ?? '') === $option) ? 'selected' : '' ?>>
                                            <?= h($option) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- OBJECTIVES AND SCOPE (side by side) -->
                <div class="row g-2">
                    <?php foreach (['objectives', 'scope'] as $key): ?>
                        <?php $field = $noteFields[$key]; ?>
                        <div class="col-lg-6">
                            <section class="cp-block h-100" aria-labelledby="h-<?= $key ?>">
                                <div class="cp-block-head">
                                    <h2 id="h-<?= $key ?>"><?= h($field['label']) ?></h2>
                                    <small><?= h($field['hint']) ?></small>
                                </div>
                                <div class="cp-block-body">

                                    <details class="cp-notes" data-target="<?= $key ?>">
                                        <summary>Select common notes (<?= count($commonNotes[$key]) ?>)</summary>
                                        <div class="cp-notes-list">
                                            <?php foreach ($commonNotes[$key] as $note): ?>
                                                <label class="cp-note">
                                                    <input type="checkbox" class="form-check-input" value="<?= h($note) ?>">
                                                    <span><?= h($note) ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="cp-notes-actions">
                                            <button type="button" class="btn btn-main" data-act="add">Add selected to text</button>
                                            <button type="button" class="btn btn-outline-secondary" data-act="all">Select all</button>
                                            <button type="button" class="btn btn-outline-secondary" data-act="none">Clear</button>
                                        </div>
                                    </details>

                                    <textarea id="<?= $key ?>" name="<?= $key ?>"
                                              class="form-control cp-text"
                                              rows="<?= (int)$field['rows'] ?>"
                                              aria-label="<?= h($field['label']) ?>"
                                              placeholder="Select common notes above, or type your own text..."><?= h($field['value']) ?></textarea>
                                </div>
                            </section>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- PROCEDURES -->
                <?php $field = $noteFields['procedures']; ?>
                <section class="cp-block mt-2" aria-labelledby="h-procedures">
                    <div class="cp-block-head">
                        <h2 id="h-procedures"><?= h($field['label']) ?></h2>
                        <small><?= h($field['hint']) ?></small>
                    </div>
                    <div class="cp-block-body">

                        <details class="cp-notes" data-target="procedures">
                            <summary>Select common notes (<?= count($commonNotes['procedures']) ?>)</summary>
                            <div class="cp-notes-list">
                                <?php foreach ($commonNotes['procedures'] as $note): ?>
                                    <label class="cp-note">
                                        <input type="checkbox" class="form-check-input" value="<?= h($note) ?>">
                                        <span><?= h($note) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div class="cp-notes-actions">
                                <button type="button" class="btn btn-main" data-act="add">Add selected to text</button>
                                <button type="button" class="btn btn-outline-secondary" data-act="all">Select all</button>
                                <button type="button" class="btn btn-outline-secondary" data-act="none">Clear</button>
                            </div>
                        </details>

                        <textarea id="procedures" name="procedures"
                                  class="form-control cp-text"
                                  rows="<?= (int)$field['rows'] ?>"
                                  aria-label="<?= h($field['label']) ?>"
                                  placeholder="Select common notes above, or type your own text..."><?= h($field['value']) ?></textarea>
                    </div>
                </section>

                <!-- COMPANY-SPECIFIC CONSIDERATIONS -->
                <section class="cp-block" aria-labelledby="h-company">
                    <div class="cp-block-head">
                        <h2 id="h-company">Company-specific considerations</h2>
                        <small>Matters particular to <?= h($plan['company_name']) ?> (optional)</small>
                    </div>
                    <div class="cp-block-body">
                        <textarea id="company_notes" name="company_notes"
                                  class="form-control cp-text"
                                  rows="5"
                                  aria-label="Company-specific considerations"
                                  placeholder="Add anything specific to this company: industry risks, new systems, restructuring, key contacts, areas requiring special attention, prior-year issues..."><?= h($companyNotes) ?></textarea>
                        <small class="cp-sub d-block mt-1">
                            Saved with the planned procedures, under the heading &ldquo;Company-specific considerations&rdquo;.
                        </small>
                    </div>
                </section>

                <!-- ACTIONS -->
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                    <a href="audit_planning_dashboard.php" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left me-1"></i> Cancel
                    </a>
                    <button type="submit" name="update_plan" value="1" class="btn btn-main px-4 fw-semibold">
                        <i class="bi bi-save me-1"></i> Save plan changes
                    </button>
                </div>
            </form>

            <!-- DELETE -->
            <?php if ($canDeletePlan): ?>
                <div class="cp-danger">
                    <div>
                        <b><i class="bi bi-exclamation-octagon me-1"></i>Delete this plan</b>
                        <span class="cp-sub ms-2">
                            Only a Draft plan can be deleted. This also removes its Draft planning checklist and cannot be undone.
                        </span>
                    </div>
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deletePlanModal">
                        <i class="bi bi-trash me-1"></i> Delete plan
                    </button>
                </div>
            <?php elseif (!$planIsDraft || !$checklistIsDraft): ?>
                <div class="cp-sub mb-2">
                    <i class="bi bi-shield-lock me-1"></i>
                    This plan cannot be deleted because it is no longer a Draft. Approved, in-progress and completed
                    plans are kept as audit documentation.
                </div>
            <?php endif; ?>

            <div class="cp-sub mb-2">
                <i class="bi bi-shield-lock me-1"></i> HAB Audit ERP | Audit Planning &amp; Methodology Module
            </div>

        </div>
        </div>
        </div>
    </div>
</div>

<?php if ($canDeletePlan): ?>
<!-- DELETE CONFIRMATION -->
<div class="modal fade" id="deletePlanModal" tabindex="-1" aria-labelledby="deletePlanTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="edit_plan.php?plan_id=<?= (int)$planId ?>" class="modal-content">
            <input type="hidden" name="plan_id" value="<?= (int)$planId ?>">
            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
            <div class="modal-header">
                <h6 class="modal-title" id="deletePlanTitle">Delete audit plan</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-1">Delete <strong><?= h($plan['plan_title']) ?></strong> for <?= h($plan['company_name']) ?>?</p>
                <p class="mb-0 cp-sub">The Draft plan and its Draft planning checklist will be permanently removed. This action is recorded in the server log.</p>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" name="delete_plan" value="1" class="btn btn-danger">
                    <i class="bi bi-trash me-1"></i> Delete plan
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
(function () {
    // Common-notes pickers: add ticked notes to the text area as bullet lines
    document.querySelectorAll('.cp-notes').forEach(function (box) {
        var area = document.getElementById(box.getAttribute('data-target'));
        var checks = box.querySelectorAll('input[type="checkbox"]');

        box.addEventListener('click', function (e) {
            var act = e.target && e.target.getAttribute('data-act');
            if (!act) return;

            if (act === 'all' || act === 'none') {
                checks.forEach(function (c) { c.checked = (act === 'all'); });
                return;
            }

            // act === 'add'
            var added = [];
            checks.forEach(function (c) {
                if (!c.checked) return;
                var line = '\u2022 ' + c.value;
                if (area.value.indexOf(c.value) === -1) added.push(line);
                c.checked = false;
            });

            if (added.length) {
                var current = area.value.replace(/\s+$/, '');
                area.value = (current ? current + '\n' : '') + added.join('\n');
                area.focus();
                area.scrollTop = area.scrollHeight;
            }
        });
    });
})();
</script>

<?php
require_once __DIR__ . '/../../includes/footer-1.php';
?>
