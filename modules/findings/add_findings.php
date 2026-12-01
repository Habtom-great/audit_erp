<?php
// ============================================================================
// 1. INIT & AUTHENTICATION
// Configures error reporting, session, database PDO mode, and login check.
// ============================================================================
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
ini_set('log_errors', '1');

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

require_login();
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);


// ============================================================================
// 2. STATE & FIELD DEFINITIONS
// Initializes form state, allowed columns, date fields, and defaults.
// ============================================================================
$error = '';
$success = '';

$fields = [
    'engagement_id', 'finding_title', 'finding_description', 'criteria',
    'cause', 'effect', 'recommendation', 'severity', 'status',
    'account_id', 'account_name', 'audit_area', 'audit_period',
    'working_paper_ref', 'audit_objectives', 'audit_procedures',
    'evidence_reference', 'financial_impact', 'management_response',
    'responsible_person', 'target_completion_date', 'follow_up_results',
    'remarks', 'prepared_by', 'reviewed_by', 'review_comments',
    'prepared_date', 'reviewed_date'
];

$dateFields = ['target_completion_date', 'prepared_date', 'reviewed_date'];


// ============================================================================
// 3. COMMON FINDINGS LIBRARY
// Presets for recurring internal control and compliance audit findings.
// ============================================================================
$commonFindings = [
    'seg_of_duties' => [
        'label' => 'Segregation of Duties Conflict (Custody vs. Recordkeeping)',
        'audit_area' => 'Internal Controls & Access Management',
        'severity' => 'High',
        'finding_title' => 'Inadequate Segregation of Duties in Transaction Processing',
        'criteria' => 'Internal control frameworks (COSO) require incompatible duties—authorization, custody of assets, recording, and reconciliation—to be separated across personnel.',
        'cause' => 'Limited staff headcount and overly broad system user permissions granted to operational staff.',
        'effect' => 'Heightened risk of unauthorized transactions, errors, or undetected misappropriation of assets.',
        'recommendation' => 'Reassign conflicting roles, restrict system permissions by job function, and enforce independent supervisory review of reconciliations.'
    ],
    'petty_cash_count' => [
        'label' => 'Petty Cash Variance & Missing Supporting Vouchers',
        'audit_area' => 'Cash & Cash Equivalents',
        'severity' => 'Medium',
        'finding_title' => 'Petty Cash Count Discrepancy and Incomplete Voucher Support',
        'criteria' => 'Cash disbursements must be supported by approved receipts/vouchers, and physical cash on hand plus valid vouchers must equal the authorized imprest fund.',
        'cause' => 'Delayed expense log entries and disbursements made against informal notes rather than approved vouchers.',
        'effect' => 'Unaccounted cash variance and risk of duplicate or unapproved expense claims.',
        'recommendation' => 'Require pre-numbered vouchers with original receipts before disbursing cash and perform unannounced surprise cash counts.'
    ],
    'unreconciled_bank' => [
        'label' => 'Unreconciled Bank Reconciling Items / Stale Cheques',
        'audit_area' => 'Cash & Bank Reconciliations',
        'severity' => 'High',
        'finding_title' => 'Aging Reconciling Items and Unresolved Bank Differences',
        'criteria' => 'Monthly bank reconciliations should be prepared promptly, independently reviewed, and have reconciling items cleared within a defined period.',
        'cause' => 'Lack of timely follow-up on old reconciling items and missing ledger postings.',
        'effect' => 'Misstated cash and receivable/payable balances and potential concealment of unauthorized disbursements.',
        'recommendation' => 'Clear aged reconciling items immediately, investigate stale items, and require documented review sign-off each month.'
    ],
    'missing_approvals' => [
        'label' => 'Missing Purchase Order / Payment Authorization',
        'audit_area' => 'Procurement & Accounts Payable',
        'severity' => 'High',
        'finding_title' => 'Expenditure Processed Without Required Approval or Support',
        'criteria' => 'Procurement and payment policies require documented authorization and matching supporting documents (PO, delivery note, invoice) prior to payment.',
        'cause' => 'Retroactive approvals and bypass of standard procurement steps during urgent requests.',
        'effect' => 'Risk of paying inflated prices, unapproved goods/services, or invalid vendor invoices.',
        'recommendation' => 'Enforce a three-way match and block payment release in accounting workflows when mandatory approval sign-offs are missing.'
    ],
    'fixed_asset_register' => [
        'label' => 'Fixed Asset Register Discrepancy / Missing Tagging',
        'audit_area' => 'Property, Plant & Equipment',
        'severity' => 'Medium',
        'finding_title' => 'Fixed Asset Register Mismatch and Incomplete Asset Tagging',
        'criteria' => 'The fixed asset register should agree with general ledger controls and physical asset counts, with unique identification tags affixed to tracked assets.',
        'cause' => 'Asset additions, transfers, and disposals were not consistently communicated to accounting or tagged upon receipt.',
        'effect' => 'Inaccurate depreciation expense, overstated or understated asset balances, and difficulty tracking physical custody.',
        'recommendation' => 'Conduct a full physical asset verification, tag all items, reconcile the register to the general ledger, and log asset movements promptly.'
    ],
    'inventory_valuation' => [
        'label' => 'Slow-Moving / Obsolete Inventory & Valuation Review',
        'audit_area' => 'Inventory Management',
        'severity' => 'Medium',
        'finding_title' => 'Lack of Periodic Review for Slow-Moving or Obsolete Stock',
        'criteria' => 'Accounting standards require inventory to be measured at the lower of cost and net realizable value, with write-downs for damaged or obsolete items.',
        'cause' => 'Absence of periodic stock aging analysis and formal obsolescence write-down criteria.',
        'effect' => 'Overstatement of inventory carrying value and net assets on financial statements.',
        'recommendation' => 'Generate periodic inventory aging reports, assess item condition and salability, and record appropriate provisions or write-downs.'
    ],
    'revenue_cutoff' => [
        'label' => 'Period-End Cutoff Error (Revenue / Expense Recognition)',
        'audit_area' => 'Financial Reporting & Cutoff',
        'severity' => 'High',
        'finding_title' => 'Transactions Recorded in Incorrect Accounting Period',
        'criteria' => 'Revenue and expenses must be recognized in the accounting period in which performance obligations are satisfied or goods/services are received.',
        'cause' => 'Manual cutoff reviews relied on invoice dates rather than delivery, service completion, or receipt dates around period-end.',
        'effect' => 'Distortion of periodic operating results and period-end receivables, payables, or accruals.',
        'recommendation' => 'Establish strict cutoff procedures using shipping/receiving logs and service completion evidence at every reporting close.'
    ],
    'it_access_review' => [
        'label' => 'Excessive User Access / Lack of Periodic Access Review',
        'audit_area' => 'IT General Controls (ITGC)',
        'severity' => 'High',
        'finding_title' => 'Absence of Periodic User Access Reviews and Privilege Cleanup',
        'criteria' => 'Access to financial systems and data should follow least-privilege principles and undergo periodic review, with prompt revocation upon role change or exit.',
        'cause' => 'No scheduled quarterly access recertification or automated offboarding checklist linking HR and IT.',
        'effect' => 'Unauthorized system access, data alteration risk, and compliance gaps.',
        'recommendation' => 'Implement quarterly user access reviews, revoke dormant or excessive privileges, and tie HR termination workflows directly to access removal.'
    ],
    'tax_compliance' => [
        'label' => 'Delayed Tax Filing / Withholding Remittance Gap',
        'audit_area' => 'Tax & Regulatory Compliance',
        'severity' => 'Critical',
        'finding_title' => 'Statutory Tax Filing or Withholding Remittance Control Gap',
        'criteria' => 'Applicable withholding, payroll, and indirect taxes must be accurately calculated, deducted, filed, and remitted by statutory deadlines.',
        'cause' => 'Manual tax code mapping and lack of a compliance calendar with pre-filing reconciliation checks.',
        'effect' => 'Exposure to penalties, interest charges, regulatory assessments, and reputational harm.',
        'recommendation' => 'Maintain a tax compliance calendar, reconcile tax ledgers to returns before submission, and assign backup preparers/approvers.'
    ],
    'contract_documentation' => [
        'label' => 'Incomplete Contract / Vendor Documentation',
        'audit_area' => 'Governance & Contract Management',
        'severity' => 'Low',
        'finding_title' => 'Missing Signed Agreements or Incomplete Vendor Files',
        'criteria' => 'Executed contracts, renewals, and vendor onboarding records should be centrally stored, complete, and approved before work begins.',
        'cause' => 'Decentralized contract handling across departments without a single contract repository.',
        'effect' => 'Unclear commercial terms, dispute exposure, and audit trail gaps.',
        'recommendation' => 'Centralize signed contracts and vendor KYC/onboarding files in a controlled repository with mandatory completeness checks.'
    ]
];


// ============================================================================
// 4. COMMON PROCEDURES LIBRARY
// Presets for audit objectives, testing procedures, and evidence refs.
// ============================================================================
$commonProcedures = [
    'proc_bank_recon' => [
        'label' => 'Bank Reconciliation & Confirmation Testing',
        'audit_area' => 'Cash & Bank Reconciliations',
        'audit_objectives' => 'Verify the existence, completeness, accuracy, and cutoff of cash and bank balances as at period-end.',
        'audit_procedures' => "1. Obtain year-end bank statements, direct bank confirmations, and client bank reconciliations.\n2. Re-perform mathematical accuracy of the bank reconciliations and agree balances to the general ledger and bank confirmations.\n3. Trace deposits in transit to subsequent bank statements and inspect unpresented cheques for clearing or stale status.\n4. Verify preparer and independent reviewer sign-offs.",
        'evidence_reference' => 'Bank confirmations, year-end bank statements, monthly bank reconciliation schedules, and subsequent bank cut-off statements.'
    ],
    'proc_petty_cash' => [
        'label' => 'Surprise Petty Cash Count & Voucher Inspection',
        'audit_area' => 'Cash & Cash Equivalents',
        'audit_objectives' => 'Confirm physical existence of petty cash on hand and verify that disbursements are valid, authorized, and accurately recorded.',
        'audit_procedures' => "1. Conduct an unannounced physical count of petty cash in the presence of the custodian.\n2. Reconcile physical cash plus unreplenished vouchers to the authorized imprest float.\n3. Inspect a sample of petty cash vouchers for proper authorization, valid original receipts, and accurate expense coding.",
        'evidence_reference' => 'Signed cash count sheet, petty cash register, and original approved payment vouchers.'
    ],
    'proc_procurement_3way' => [
        'label' => 'Procurement Three-Way Match & Disbursement Testing',
        'audit_area' => 'Procurement & Accounts Payable',
        'audit_objectives' => 'Ensure recorded purchases and payments represent valid business obligations, properly authorized and received.',
        'audit_procedures' => "1. Select a sample of expenditure transactions from the purchase ledger and bank disbursements.\n2. Perform a three-way match comparing Purchase Order (PO), Goods Received Note (GRN), and supplier invoice.\n3. Verify authorization against the approved delegation of authority matrix and trace payments to bank statements.",
        'evidence_reference' => 'Approved POs, signed GRNs, supplier invoices, payment vouchers, and bank debit advices.'
    ],
    'proc_sod_access' => [
        'label' => 'Segregation of Duties & User Access Review',
        'audit_area' => 'IT General Controls (ITGC)',
        'audit_objectives' => 'Assess whether system user permissions enforce proper segregation of duties and restrict access to authorized personnel.',
        'audit_procedures' => "1. Extract active user lists and role permission matrices from the ERP/accounting system.\n2. Compare active users against current HR employee rosters to identify terminated or transferred accounts.\n3. Test for incompatible role combinations (e.g., vendor master creation + payment approval, or journal entry creation + posting).",
        'evidence_reference' => 'System user access export, role permission matrix, HR active/terminated staff listing, and IT access review logs.'
    ],
    'proc_fixed_assets' => [
        'label' => 'Fixed Asset Physical Verification & Depreciation Recalculation',
        'audit_area' => 'Property, Plant & Equipment',
        'audit_objectives' => 'Verify existence, ownership, valuation, and proper classification of property, plant, and equipment.',
        'audit_procedures' => "1. Reconcile the fixed asset register (FAR) to general ledger control accounts.\n2. Vouch material asset additions to supplier invoices, contracts, and acceptance certificates; inspect disposal approvals.\n3. Perform physical floor-to-sheet and sheet-to-floor inspection of selected assets and check asset tags.\n4. Recalculate depreciation expense in accordance with company accounting policies.",
        'evidence_reference' => 'Fixed asset register, purchase invoices, title deeds/vehicle logbooks, physical verification checklist, and depreciation schedule.'
    ],
    'proc_inventory' => [
        'label' => 'Inventory Observation, Cutoff & NRV Testing',
        'audit_area' => 'Inventory Management',
        'audit_objectives' => 'Confirm physical existence, completeness, cutoff, and valuation (lower of cost and net realizable value) of inventory.',
        'audit_procedures' => "1. Attend physical inventory count, observe count controls, and perform independent test counts (sheet-to-floor and floor-to-sheet).\n2. Obtain last receiving and dispatch document numbers at count date to test period-end inventory cutoff.\n3. Review inventory aging reports for slow-moving or damaged stock and test unit cost against recent purchase invoices and selling prices.",
        'evidence_reference' => 'Stock count sheets, independent test count records, GRN/dispatch cutoff logs, and inventory aging/valuation schedules.'
    ],
    'proc_revenue_cutoff' => [
        'label' => 'Revenue Completeness & Period-End Cutoff Testing',
        'audit_area' => 'Revenue & Accounts Receivable',
        'audit_objectives' => 'Verify that recorded revenue occurred, is accurately measured, and is recognized in the proper accounting period.',
        'audit_procedures' => "1. Select a sample of sales invoices recorded before and after period-end.\n2. Inspect signed delivery notes, bills of lading, or customer acceptance certificates to verify transfer of control.\n3. Review credit notes issued after year-end for potential reversal of overstated period-end sales.",
        'evidence_reference' => 'Sales register, customer invoices, signed delivery notes/waybills, and post-period credit memos.'
    ],
    'proc_payroll_tax' => [
        'label' => 'Payroll Reconciliation & Statutory Tax Compliance Testing',
        'audit_area' => 'Payroll & Tax Compliance',
        'audit_objectives' => 'Verify accuracy of payroll expenses and timely filing/remittance of income tax, pension, withholding, and VAT obligations.',
        'audit_procedures' => "1. Reconcile monthly payroll summaries to general ledger payroll expense and bank transfer schedules.\n2. Select a sample of employees and verify gross pay, overtime, and deductions against HR contracts and attendance logs.\n3. Reconcile tax payable ledgers to filed statutory returns and inspect official tax payment receipts for timeliness.",
        'evidence_reference' => 'Monthly payroll sheets, HR employment contracts, bank salary transfer schedules, tax declarations, and payment receipts.'
    ],
    'proc_journal_entries' => [
        'label' => 'Manual Journal Entry & Management Override Testing',
        'audit_area' => 'General Ledger & Financial Close',
        'audit_objectives' => 'Detect inappropriate or unauthorized manual journal entries and address management override risks (ISA 240).',
        'audit_procedures' => "1. Obtain the complete general ledger journal entry population for the audit period and verify completeness against trial balance movements.\n2. Filter high-risk entries (weekend/holiday postings, round-sum amounts, period-end adjustments, and entries by non-routine users).\n3. Inspect underlying supporting documentation and independent approval evidence for selected entries.",
        'evidence_reference' => 'General ledger journal listing, trial balance reconciliation, journal vouchers, and approval sign-offs.'
    ],
    'proc_contracts_kyc' => [
        'label' => 'Contract & Vendor Onboarding Compliance Inspection',
        'audit_area' => 'Governance & Contract Management',
        'audit_objectives' => 'Ensure active vendor relationships and major commitments are governed by executed agreements and complete due diligence.',
        'audit_procedures' => "1. Select a sample of active vendors and major service contracts during the period.\n2. Inspect vendor master files for valid business licenses, tax registration certificates, and bank account verification.\n3. Verify that executed contracts are signed by authorized officers and payment terms match billed amounts.",
        'evidence_reference' => 'Signed contracts, vendor onboarding forms, trade licenses/TIN certificates, and vendor master change logs.'
    ]
];


// ============================================================================
// 5. POST SAVE & CODE GENERATOR
// Validates CSRF/inputs, inserts finding, assigns FND-YYYY-000XX, redirects.
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (
        empty($_POST['csrf_token']) ||
        empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $data = [];
        foreach ($fields as $field) {
            $value = trim((string)($_POST[$field] ?? ''));
            $data[$field] = in_array($field, $dateFields, true) && $value === ''
                ? null
                : ($value === '' ? null : $value);
        }

        if ($data['status'] === null) {
            $data['status'] = 'Open';
        }

        $allowedSeverity = ['Critical', 'High', 'Medium', 'Low'];
        $allowedStatus = ['Open', 'In Progress', 'Resolved'];

        if (empty($data['engagement_id']) || !filter_var($data['engagement_id'], FILTER_VALIDATE_INT)) {
            $error = 'Please select a valid engagement.';
        } elseif (empty($data['finding_title'])) {
            $error = 'Finding title is required.';
        } elseif (!in_array($data['severity'], $allowedSeverity, true)) {
            $error = 'Please select a valid severity.';
        } elseif (!in_array($data['status'], $allowedStatus, true)) {
            $error = 'Please select a valid status.';
        } else {
            try {
                $check = $conn->prepare("
                    SELECT engagement_id FROM audit_engagements WHERE engagement_id = ?
                ");
                $check->execute([(int)$data['engagement_id']]);

                if (!$check->fetchColumn()) {
                    $error = 'The selected engagement does not exist.';
                } else {
                    $placeholders = implode(', ', array_fill(0, count($fields), '?'));
                    $columnList = implode(', ', $fields);
                    $values = array_map(fn($field) => $data[$field], $fields);

                    $sql = "INSERT INTO audit_findings ($columnList) VALUES ($placeholders)";
                    $stmt = $conn->prepare($sql);
                    $stmt->execute($values);

                    $newId = (int)$conn->lastInsertId();
                    if ($newId > 0) {
                        $findingCode = sprintf('FND-%s-%05d', date('Y'), $newId);
                        try {
                            $codeStmt = $conn->prepare("
                                UPDATE audit_findings
                                SET finding_code = ?
                                WHERE finding_id = ?
                            ");
                            $codeStmt->execute([$findingCode, $newId]);
                        } catch (PDOException $codeEx) {
                            error_log('HAB Audit ERP - Finding Code Update Note: ' . $codeEx->getMessage());
                        }
                    }

                    header("Location: view_findings.php?created=1&id=$newId");
                    exit;
                }
            } catch (PDOException $e) {
                error_log('HAB Audit ERP - Finding Insert Error: ' . $e->getMessage());
                $error = 'Unable to save the finding. Please check the database.';
            }
        }
    }
}


// ============================================================================
// 6. REFERENCE DATA FETCH
// Loads clients, engagements, and active staff for form dropdowns.
// ============================================================================
$clients = [];
$engagements = [];
$staffList = [];

try {
    $clients = $conn->query("
        SELECT client_id, company_name
        FROM clients
        ORDER BY company_name ASC, client_id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $engagements = $conn->query("
        SELECT
            e.engagement_id,
            e.client_id,
            e.engagement_title,
            e.audit_year,
            c.company_name
        FROM audit_engagements e
        LEFT JOIN clients c
            ON e.client_id = c.client_id
        ORDER BY e.engagement_id DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

    try {
        $staffRows = $conn->query("
            SELECT user_id, first_name, last_name, email
            FROM users
            WHERE status IS NULL OR LOWER(status) IN ('active', '1', 'enabled')
            ORDER BY first_name ASC, last_name ASC, user_id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $staffRows = $conn->query("
            SELECT user_id, first_name, last_name, email
            FROM users
            ORDER BY first_name ASC, last_name ASC, user_id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    foreach ($staffRows as $user) {
        $fullName = trim((string)($user['first_name'] ?? '') . ' ' . (string)($user['last_name'] ?? ''));
        $displayName = $fullName !== '' ? $fullName : (string)($user['email'] ?? ('User #' . $user['user_id']));
        $staffList[] = [
            'user_id' => (int)$user['user_id'],
            'name' => $displayName,
            'email' => (string)($user['email'] ?? '')
        ];
    }
} catch (PDOException $e) {
    error_log('HAB Audit ERP - Reference Data Fetch Error: ' . $e->getMessage());
    if ($error === '') {
        $error = 'Unable to load reference lists from the database.';
    }
}


// ============================================================================
// 7. CSRF & FORM HELPERS
// Generates session CSRF token, resolves selections, and escapes output.
// ============================================================================
$selectedClientId = (string)($_POST['client_id'] ?? '');
$selectedEngagementId = (string)($_POST['engagement_id'] ?? '');

if ($selectedClientId === '' && $selectedEngagementId !== '') {
    foreach ($engagements as $eng) {
        if ((string)$eng['engagement_id'] === $selectedEngagementId && !empty($eng['client_id'])) {
            $selectedClientId = (string)$eng['client_id'];
            break;
        }
    }
}

$defaultPreparedBy = '';
if (!isset($_POST['prepared_by']) && !empty($_SESSION['user_id'])) {
    foreach ($staffList as $staff) {
        if ($staff['user_id'] === (int)$_SESSION['user_id']) {
            $defaultPreparedBy = $staff['name'];
            break;
        }
    }
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function add_finding_h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function add_value($field, $default = '') {
    return add_finding_h($_POST[$field] ?? $default);
}


// ============================================================================
// 8. HEADER & STYLES
// Includes shared layout header and defines page-specific card/form styles.
// ============================================================================
include __DIR__ . '/../../includes/header-1.php';
?>

<style>
body {
    background-color: #f4f6f9;
}

.add-finding {
    font-size: 12px;
    padding-top: 18px;
    padding-bottom: 32px;
}

.add-finding .page-banner {
    background: linear-gradient(135deg, #ffffff 0%, #f8faff 100%);
    border: 1px solid #e9edf5;
    border-radius: 12px;
    padding: 16px 20px;
    box-shadow: 0 3px 12px rgba(15, 23, 42, 0.04);
}

.add-finding h2 {
    font-size: 20px;
    font-weight: 700;
    color: #0f172a;
}

.add-finding h5 {
    font-size: 13px;
    font-weight: 700;
}

.add-finding .card {
    border: 1px solid #e9edf5;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(15, 23, 42, 0.04);
    overflow: hidden;
}

.add-finding .card-header {
    padding: 10px 14px;
}

.add-finding .card-body {
    padding: 14px;
}

.add-finding label {
    font-weight: 600;
    margin-bottom: 4px;
    color: #1e293b;
}

.add-finding .form-control,
.add-finding .form-select {
    font-size: 12px;
    padding: 6px 10px;
    border-radius: 8px;
}

.add-finding textarea {
    min-height: 76px;
}

.add-finding .btn {
    font-size: 12px;
    padding: 6px 12px;
    border-radius: 8px;
    font-weight: 600;
}

.add-finding .template-box {
    background-color: #f8fafc;
    border: 1px dashed #cbd5e1;
    border-radius: 10px;
    padding: 12px;
}
</style>

<div class="container-fluid add-finding">
    <div class="row justify-content-center">
        <div class="col-12 col-xxl-11 mx-auto">

            <!-- ================================================================
                 9. PAGE BANNER & NAVIGATION
                 Displays module header and links to register and dashboard.
                 ================================================================ -->
            <div class="page-banner d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <div>
                    <h2 class="mb-1">Add Audit Finding</h2>
                    <p class="text-muted mb-0">Record a new audit observation, risk evaluation, and remediation plan.</p>
                </div>
                <div class="d-flex gap-2">
                    <a href="findings.php" class="btn btn-outline-secondary">
                        <i class="bi bi-list-ul"></i> Findings Register
                    </a>
                    <a href="findings_dashboard.php" class="btn btn-outline-primary">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                </div>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger py-2 rounded-3"><?= add_finding_h($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="add_findings.php" id="addFindingForm">
                <input type="hidden" name="csrf_token" value="<?= add_finding_h($_SESSION['csrf_token']) ?>">

                <!-- ============================================================
                     10. TEMPLATES LIBRARY
                     Applies standard common findings and audit procedures.
                     ============================================================ -->
                <div class="card mb-3">
                    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h5 class="mb-0"><i class="bi bi-bookmark-check"></i> Standard Common Findings &amp; Audit Procedures Library</h5>
                        <div class="form-check form-check-inline m-0">
                            <input class="form-check-input" type="checkbox" id="overwriteExistingFields" checked>
                            <label class="form-check-label text-white fw-normal" for="overwriteExistingFields">
                                Overwrite filled fields
                            </label>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="template-box">
                            <div class="row g-3 align-items-end">
                                <div class="col-lg-6">
                                    <label for="commonFindingSelect">Standard Common Finding</label>
                                    <div class="input-group">
                                        <select id="commonFindingSelect" class="form-select">
                                            <option value="">-- Choose a common finding template --</option>
                                            <?php foreach ($commonFindings as $key => $tpl): ?>
                                                <option value="<?= add_finding_h($key) ?>">
                                                    <?= add_finding_h($tpl['label']) ?> (<?= add_finding_h($tpl['severity']) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="button" id="applyCommonFindingBtn" class="btn btn-primary">
                                            <i class="bi bi-magic"></i> Apply Finding
                                        </button>
                                    </div>
                                </div>

                                <div class="col-lg-6">
                                    <label for="commonProcedureSelect">Standard Common Audit Procedure</label>
                                    <div class="input-group">
                                        <select id="commonProcedureSelect" class="form-select">
                                            <option value="">-- Choose a standard audit procedure --</option>
                                            <?php foreach ($commonProcedures as $key => $proc): ?>
                                                <option value="<?= add_finding_h($key) ?>">
                                                    <?= add_finding_h($proc['label']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="button" id="applyCommonProcedureBtn" class="btn btn-outline-primary bg-white">
                                            <i class="bi bi-clipboard-check"></i> Apply Procedure
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ============================================================
                     11. BASIC INFORMATION
                     Client, engagement, title, scope, severity, status, impact.
                     ============================================================ -->
                <div class="card mb-3">
                    <div class="card-header bg-dark text-white"><h5 class="mb-0">Basic Finding Information</h5></div>
                    <div class="card-body">
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label for="clientSelect">Registered Client Name</label>
                                <select id="clientSelect" name="client_id" class="form-select">
                                    <option value="">All Registered Clients</option>
                                    <?php foreach ($clients as $client): ?>
                                        <option value="<?= (int)$client['client_id'] ?>"
                                            <?= $selectedClientId === (string)$client['client_id'] ? 'selected' : '' ?>>
                                            <?= add_finding_h($client['company_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label for="engagementSelect">Engagement ID / Client Name <span class="text-danger">*</span></label>
                                <select id="engagementSelect" name="engagement_id" class="form-select" required>
                                    <option value="">Select Engagement ID / Client Name</option>
                                    <?php foreach ($engagements as $engagement): ?>
                                        <?php
                                        $clientLabel = !empty($engagement['company_name'])
                                            ? $engagement['company_name']
                                            : 'Unassigned Client';
                                        ?>
                                        <option
                                            value="<?= (int)$engagement['engagement_id'] ?>"
                                            data-client-id="<?= (int)($engagement['client_id'] ?? 0) ?>"
                                            data-client-name="<?= add_finding_h($clientLabel) ?>"
                                            <?= $selectedEngagementId === (string)$engagement['engagement_id'] ? 'selected' : '' ?>
                                        >
                                            ENG-<?= (int)$engagement['engagement_id'] ?> —
                                            <?= add_finding_h($clientLabel) ?> —
                                            <?= add_finding_h($engagement['engagement_title']) ?>
                                            <?php if (!empty($engagement['audit_year'])): ?>
                                                (<?= add_finding_h($engagement['audit_year']) ?>)
                                            <?php endif; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-12">
                                <label>Finding Title <span class="text-danger">*</span></label>
                                <input type="text" name="finding_title" class="form-control"
                                       maxlength="200" required value="<?= add_value('finding_title') ?>">
                            </div>

                            <div class="col-md-4">
                                <label>Audit Area</label>
                                <input type="text" name="audit_area" class="form-control" value="<?= add_value('audit_area') ?>">
                            </div>

                            <div class="col-md-4">
                                <label>Audit Period</label>
                                <input type="text" name="audit_period" class="form-control" value="<?= add_value('audit_period') ?>">
                            </div>

                            <div class="col-md-4">
                                <label>Working Paper Reference</label>
                                <input type="text" name="working_paper_ref" class="form-control" value="<?= add_value('working_paper_ref') ?>">
                            </div>

                            <div class="col-md-4">
                                <label>Severity <span class="text-danger">*</span></label>
                                <select name="severity" class="form-select" required>
                                    <?php foreach (['Critical', 'High', 'Medium', 'Low'] as $option): ?>
                                        <option value="<?= $option ?>" <?= add_value('severity', 'Medium') === $option ? 'selected' : '' ?>>
                                            <?= $option ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label>Status <span class="text-danger">*</span></label>
                                <select name="status" class="form-select" required>
                                    <?php foreach (['Open', 'In Progress', 'Resolved'] as $option): ?>
                                        <option value="<?= $option ?>" <?= add_value('status', 'Open') === $option ? 'selected' : '' ?>>
                                            <?= $option ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label>Financial Impact</label>
                                <input type="text" name="financial_impact" class="form-control" value="<?= add_value('financial_impact') ?>">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ============================================================
                     12. ANALYSIS & EVIDENCE
                     Condition, criteria, cause, effect, objectives, evidence.
                     ============================================================ -->
                <div class="card mb-3">
                    <div class="card-header bg-dark text-white"><h5 class="mb-0">Audit Analysis and Evidence</h5></div>
                    <div class="card-body">
                        <div class="row g-2">
                            <?php
                            $analysis = [
                                'finding_description' => 'Condition / Observation',
                                'criteria' => 'Criteria / Audit Standard',
                                'cause' => 'Cause',
                                'effect' => 'Effect / Risk',
                                'audit_objectives' => 'Audit Objectives',
                                'audit_procedures' => 'Audit Procedures',
                                'evidence_reference' => 'Evidence Reference'
                            ];
                            foreach ($analysis as $field => $label):
                            ?>
                                <div class="col-md-6">
                                    <label><?= $label ?></label>
                                    <textarea name="<?= $field ?>" class="form-control"><?= add_value($field) ?></textarea>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- ============================================================
                     13. RECOMMENDATION & FOLLOW-UP
                     Recommendation, management response, owner, due date, notes.
                     ============================================================ -->
                <div class="card mb-3">
                    <div class="card-header bg-dark text-white"><h5 class="mb-0">Recommendation and Follow-up</h5></div>
                    <div class="card-body">
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label>Auditor's Recommendation</label>
                                <textarea name="recommendation" class="form-control"><?= add_value('recommendation') ?></textarea>
                            </div>
                            <div class="col-md-6">
                                <label>Management Response</label>
                                <textarea name="management_response" class="form-control"><?= add_value('management_response') ?></textarea>
                            </div>
                            <div class="col-md-4">
                                <label>Responsible Person</label>
                                <input type="text" name="responsible_person" class="form-control" value="<?= add_value('responsible_person') ?>">
                            </div>
                            <div class="col-md-4">
                                <label>Target Completion Date</label>
                                <input type="date" name="target_completion_date" class="form-control" value="<?= add_value('target_completion_date') ?>">
                            </div>
                            <div class="col-md-4">
                                <label>Account ID</label>
                                <input type="text" name="account_id" class="form-control" value="<?= add_value('account_id') ?>">
                            </div>
                            <div class="col-md-6">
                                <label>Account Name</label>
                                <input type="text" name="account_name" class="form-control" value="<?= add_value('account_name') ?>">
                            </div>
                            <div class="col-md-6">
                                <label>Follow-up Results</label>
                                <textarea name="follow_up_results" class="form-control"><?= add_value('follow_up_results') ?></textarea>
                            </div>
                            <div class="col-12">
                                <label>Remarks</label>
                                <textarea name="remarks" class="form-control"><?= add_value('remarks') ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ============================================================
                     14. PREPARATION & REVIEW
                     Preparer, reviewer, dates, and review notes.
                     ============================================================ -->
                <div class="card mb-3">
                    <div class="card-header bg-dark text-white"><h5 class="mb-0">Preparation and Review</h5></div>
                    <div class="card-body">
                        <div class="row g-2">
                            <?php
                            $currentPreparedBy = $_POST['prepared_by'] ?? $defaultPreparedBy;
                            $currentReviewedBy = $_POST['reviewed_by'] ?? '';
                            $knownStaffNames = array_column($staffList, 'name');
                            ?>
                            <div class="col-md-3">
                                <label for="preparedBySelect">Prepared By</label>
                                <select id="preparedBySelect" name="prepared_by" class="form-select">
                                    <option value="">Select Registered Staff</option>
                                    <?php if ($currentPreparedBy !== '' && !in_array($currentPreparedBy, $knownStaffNames, true)): ?>
                                        <option value="<?= add_finding_h($currentPreparedBy) ?>" selected>
                                            <?= add_finding_h($currentPreparedBy) ?>
                                        </option>
                                    <?php endif; ?>
                                    <?php foreach ($staffList as $staff): ?>
                                        <option value="<?= add_finding_h($staff['name']) ?>"
                                            <?= $currentPreparedBy === $staff['name'] ? 'selected' : '' ?>>
                                            <?= add_finding_h($staff['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label>Prepared Date</label>
                                <input type="date" name="prepared_date" class="form-control" value="<?= add_value('prepared_date', date('Y-m-d')) ?>">
                            </div>
                            <div class="col-md-3">
                                <label for="reviewedBySelect">Reviewed By</label>
                                <select id="reviewedBySelect" name="reviewed_by" class="form-select">
                                    <option value="">Select Registered Staff</option>
                                    <?php if ($currentReviewedBy !== '' && !in_array($currentReviewedBy, $knownStaffNames, true)): ?>
                                        <option value="<?= add_finding_h($currentReviewedBy) ?>" selected>
                                            <?= add_finding_h($currentReviewedBy) ?>
                                        </option>
                                    <?php endif; ?>
                                    <?php foreach ($staffList as $staff): ?>
                                        <option value="<?= add_finding_h($staff['name']) ?>"
                                            <?= $currentReviewedBy === $staff['name'] ? 'selected' : '' ?>>
                                            <?= add_finding_h($staff['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label>Reviewed Date</label>
                                <input type="date" name="reviewed_date" class="form-control" value="<?= add_value('reviewed_date') ?>">
                            </div>
                            <div class="col-12">
                                <label>Review Comments</label>
                                <textarea name="review_comments" class="form-control"><?= add_value('review_comments') ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ============================================================
                     15. SUBMIT ACTIONS
                     Cancels back to findings list or submits new finding.
                     ============================================================ -->
                <div class="d-flex justify-content-end gap-2">
                    <a href="findings.php" class="btn btn-outline-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-circle"></i> Save Finding
                    </button>
                </div>
            </form>

        </div>
    </div>
</div>

<!-- ========================================================================
     16. CLIENT FILTER & TEMPLATE SCRIPT
     Syncs client/engagement selectors and populates finding/procedure templates.
     ======================================================================== -->
<script>
(function () {
    const clientSelect = document.getElementById('clientSelect');
    const engagementSelect = document.getElementById('engagementSelect');
    const commonFindings = <?= json_encode($commonFindings, JSON_UNESCAPED_UNICODE) ?>;
    const commonProcedures = <?= json_encode($commonProcedures, JSON_UNESCAPED_UNICODE) ?>;
    const findingSelect = document.getElementById('commonFindingSelect');
    const procedureSelect = document.getElementById('commonProcedureSelect');
    const applyFindingBtn = document.getElementById('applyCommonFindingBtn');
    const applyProcedureBtn = document.getElementById('applyCommonProcedureBtn');
    const overwriteCheckbox = document.getElementById('overwriteExistingFields');
    const form = document.getElementById('addFindingForm');

    function filterEngagementsByClient(autoSelectFirst = false) {
        if (!clientSelect || !engagementSelect) return;

        const selectedClient = clientSelect.value;
        let firstVisible = null;
        let currentVisible = false;

        Array.from(engagementSelect.options).forEach((opt) => {
            if (!opt.value) {
                opt.hidden = false;
                return;
            }
            const optClientId = opt.getAttribute('data-client-id') || '';
            const matches = !selectedClient || optClientId === selectedClient;
            opt.hidden = !matches;

            if (matches && !firstVisible) firstVisible = opt;
            if (matches && opt.selected) currentVisible = true;
        });

        if (!currentVisible) {
            engagementSelect.value = (autoSelectFirst && firstVisible) ? firstVisible.value : '';
        }
    }

    function setFieldIfAllowed(fieldName, value, overwrite) {
        if (!form || !value) return;
        const el = form.elements[fieldName];
        if (!el) return;
        const currentVal = (el.value || '').trim();
        if (overwrite || currentVal === '') {
            el.value = value;
        }
    }

    if (clientSelect && engagementSelect) {
        clientSelect.addEventListener('change', () => filterEngagementsByClient(true));
        engagementSelect.addEventListener('change', () => {
            const chosen = engagementSelect.options[engagementSelect.selectedIndex];
            const optClientId = chosen ? (chosen.getAttribute('data-client-id') || '') : '';
            if (optClientId && clientSelect.value !== optClientId) {
                clientSelect.value = optClientId;
                filterEngagementsByClient(false);
            }
        });
        filterEngagementsByClient(false);
    }

    if (applyFindingBtn && findingSelect) {
        applyFindingBtn.addEventListener('click', () => {
            const tpl = commonFindings[findingSelect.value];
            if (!tpl) return;
            const overwrite = overwriteCheckbox ? overwriteCheckbox.checked : true;
            setFieldIfAllowed('audit_area', tpl.audit_area, overwrite);
            setFieldIfAllowed('severity', tpl.severity, overwrite);
            setFieldIfAllowed('finding_title', tpl.finding_title, overwrite);
            setFieldIfAllowed('criteria', tpl.criteria, overwrite);
            setFieldIfAllowed('cause', tpl.cause, overwrite);
            setFieldIfAllowed('effect', tpl.effect, overwrite);
            setFieldIfAllowed('recommendation', tpl.recommendation, overwrite);
        });
    }

    if (applyProcedureBtn && procedureSelect) {
        applyProcedureBtn.addEventListener('click', () => {
            const proc = commonProcedures[procedureSelect.value];
            if (!proc) return;
            const overwrite = overwriteCheckbox ? overwriteCheckbox.checked : true;
            setFieldIfAllowed('audit_area', proc.audit_area, overwrite);
            setFieldIfAllowed('audit_objectives', proc.audit_objectives, overwrite);
            setFieldIfAllowed('audit_procedures', proc.audit_procedures, overwrite);
            setFieldIfAllowed('evidence_reference', proc.evidence_reference, overwrite);
        });
    }
})();
</script>

<?php
// ============================================================================
// 17. FOOTER
// Includes shared layout footer.
// ============================================================================
include __DIR__ . '/../../includes/footer-1.php';
?>