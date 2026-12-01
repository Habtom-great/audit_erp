<?php
declare(strict_types=1);

// ============================================================================
// 1. INIT & AUTHENTICATION
// Configures error reporting, session, auth check, and PDO exception mode.
// ============================================================================
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/create_workingpaper_error.log');

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

if (!isset($conn) || !($conn instanceof PDO)) {
    http_response_code(500);
    exit('Database connection is unavailable.');
}

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$currentUserId = (int)($_SESSION['user_id'] ?? 0);
$currentUserName = trim((string)($_SESSION['full_name'] ?? ''));

if ($currentUserId <= 0) {
    http_response_code(403);
    exit('Invalid login session.');
}

if ($currentUserName === '') {
    $currentUserName = 'User #' . $currentUserId;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = (string)$_SESSION['csrf_token'];


// ============================================================================
// 2. HELPERS & LOOKUPS
// Validation helpers, standard procedure library, staff list, and engagements.
// ============================================================================
function wpcH(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function wpcLength(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function wpcValidDate(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

function wpcNumber(string $value): ?string
{
    $normalized = str_replace(',', '', trim($value));
    if ($normalized === '' || !is_numeric($normalized) || abs((float)$normalized) >= 1e15) {
        return null;
    }
    return number_format((float)$normalized, 2, '.', '');
}

function wpcNull(string $value): ?string
{
    return $value === '' ? null : $value;
}

$auditAreas = [
    'Cash and Bank',
    'Revenue',
    'Receivables',
    'Inventory',
    'Property and Equipment',
    'Payables',
    'Payroll',
    'Expenses',
    'Loans and Borrowings',
    'Equity',
    'Taxation',
    'Other',
];
$accountTypes = ['Asset', 'Liability', 'Equity', 'Revenue', 'Expense'];
$riskLevels = ['Low', 'Medium', 'High'];
$conclusions = ['Pending', 'Satisfactory', 'Exceptions Noted', 'Unsatisfactory'];
$statuses = ['Draft', 'Prepared'];
$followUpStatuses = ['Pending Review', 'In Progress', 'Cleared', 'Carried Forward'];

$procedureTemplates = [
    'bank_recon' => [
        'label' => 'Bank Reconciliation & Balance Confirmation',
        'audit_area' => 'Cash and Bank',
        'objective' => 'Verify existence, completeness, accuracy, and period-end cutoff of cash and bank balances.',
        'assertions' => 'Existence, Completeness, Accuracy, Cutoff',
        'procedures' => "1. Obtain bank statements, direct bank confirmations, and client reconciliations.\n2. Re-perform reconciliation arithmetic and agree balances to GL and bank confirmations.\n3. Inspect reconciling items and subsequent clearing.",
        'source_docs' => 'Bank statements, bank confirmations, bank reconciliation schedules, GL cash ledger.',
    ],
    'ppe_verify' => [
        'label' => 'Fixed Asset Additions, Physical Count & Depreciation',
        'audit_area' => 'Property and Equipment',
        'objective' => 'Verify ownership, existence, valuation, and accurate depreciation of fixed assets.',
        'assertions' => 'Existence, Rights & Obligations, Valuation, Accuracy',
        'procedures' => "1. Reconcile fixed asset register to GL control account.\n2. Vouch additions to invoices/POs and inspect disposals.\n3. Perform physical asset spot-checks and recalculate depreciation.",
        'source_docs' => 'Fixed asset register, purchase invoices, asset tags, depreciation schedule.',
    ],
    'inventory_obs' => [
        'label' => 'Inventory Count Observation, Cutoff & NRV',
        'audit_area' => 'Inventory',
        'objective' => 'Confirm existence, completeness, cutoff, and net realizable value (NRV) of inventory.',
        'assertions' => 'Existence, Completeness, Cutoff, Valuation',
        'procedures' => "1. Observe physical stock count and perform independent test counts.\n2. Record last GRN/dispatch numbers to test period-end cutoff.\n3. Review stock aging and compare unit cost against recent purchases/sales.",
        'source_docs' => 'Stock count sheets, GRN/dispatch logs, inventory aging and valuation schedule.',
    ],
    'revenue_cutoff' => [
        'label' => 'Revenue Cutoff & Disbursement / Voucher Testing',
        'audit_area' => 'Revenue',
        'objective' => 'Verify transactions are recorded in the proper accounting period and supported by valid evidence.',
        'assertions' => 'Occurrence, Completeness, Accuracy, Cutoff',
        'procedures' => "1. Sample transactions around period-end and inspect delivery/service/payment support.\n2. Check post-period credit notes, reversals, or unrecorded liabilities.",
        'source_docs' => 'Sales/purchase journals, invoices, delivery notes/GRNs, bank vouchers.',
    ],
];

$clients = [];
$engagements = [];
$staffList = [];

try {
    $clients = $conn->query('SELECT client_id, company_name FROM clients ORDER BY company_name ASC')->fetchAll();

    $engagements = $conn->query(
        'SELECT e.engagement_id, e.client_id, e.engagement_title, e.engagement_ref, e.audit_year, e.audit_type, c.company_name
         FROM audit_engagements e
         INNER JOIN clients c ON c.client_id = e.client_id
         WHERE COALESCE(e.is_deleted, 0) = 0
         ORDER BY e.engagement_id DESC'
    )->fetchAll();

    try {
        $staffRows = $conn->query(
            "SELECT user_id, first_name, last_name, email
             FROM users
             WHERE status IS NULL OR LOWER(status) IN ('active', '1', 'enabled')
             ORDER BY first_name ASC, last_name ASC, user_id ASC"
        )->fetchAll();
    } catch (PDOException) {
        $staffRows = $conn->query(
            'SELECT user_id, first_name, last_name, email FROM users ORDER BY first_name ASC, last_name ASC, user_id ASC'
        )->fetchAll();
    }

    foreach ($staffRows as $user) {
        $fullName = trim((string)($user['first_name'] ?? '') . ' ' . (string)($user['last_name'] ?? ''));
        $staffList[] = [
            'user_id' => (int)$user['user_id'],
            'name' => $fullName !== '' ? $fullName : (string)($user['email'] ?? ('User #' . $user['user_id'])),
        ];
    }
} catch (PDOException $e) {
    error_log('HAB WP CREATE LOOKUP ERROR: ' . $e->getMessage());
}

$preClientId = filter_input(INPUT_GET, 'client_id', FILTER_VALIDATE_INT) ?: 0;
$data = [
    // Category 1: Engagement, Scope & Purpose
    'client_id' => $preClientId > 0 ? (string)$preClientId : '',
    'engagement_id' => '',
    'wp_title' => '',
    'audit_area' => 'Cash and Bank',
    'status' => 'Draft',
    'due_date' => '',
    // Category 2: Account Classification & Risk
    'account_code' => '',
    'account_name' => '',
    'account_type' => 'Asset',
    'fs_caption' => '',
    'currency' => 'ETB',
    'risk_level' => 'Medium',
    // Category 3: Audit Objective, Procedures & Notes
    'objective' => '',
    'assertions' => '',
    'description' => '',
    'procedures' => '',
    'source_documents' => '',
    'additional_notes' => '',
    // Category 4: Sampling & Balances
    'population_size' => '',
    'sample_size' => '',
    'balance_per_books' => '',
    'balance_per_audit' => '',
    // Category 5: Audit Conclusion & Adjustments
    'conclusion' => 'Pending',
    'conclusion_notes' => '',
    'adjustment_ref' => '',
    'adjustment_summary' => '',
    // Category 6: Staff Assignment & Sign-off
    'prepared_by' => (string)$currentUserId,
    'reviewer_user_id' => '',
    'prepared_signature' => $currentUserName,
    'reviewed_signature' => '',
    'partner_signature' => '',
    // Category 7: Review, Follow-up & Reference Tracking
    'follow_up_status' => 'Pending Review',
    'follow_up_date' => '',
    'cross_ref_wp' => '',
    'review_remarks' => '',
];

$errors = [];


// ============================================================================
// 3. POST HANDLER & WP CODE GENERATOR
// Validates input, inserts working paper, generates WP-YYYY-000XX, redirects.
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($data as $key => $_) {
        if (isset($_POST[$key]) && !is_array($_POST[$key])) {
            $data[$key] = trim((string)$_POST[$key]);
        }
    }

    $data['currency'] = strtoupper($data['currency'] !== '' ? $data['currency'] : 'ETB');

    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    }
    if (!ctype_digit($data['engagement_id']) || (int)$data['engagement_id'] <= 0) {
        $errors[] = 'Please select a valid engagement.';
    }
    if ($data['wp_title'] === '') {
        $errors[] = 'Working paper title is required.';
    } elseif (wpcLength($data['wp_title']) > 200) {
        $errors[] = 'Working paper title must not exceed 200 characters.';
    }
    if (!in_array($data['audit_area'], $auditAreas, true)) {
        $errors[] = 'Please select a valid audit area.';
    }
    if (!in_array($data['status'], $statuses, true)) {
        $errors[] = 'Please select a valid status.';
    }
    if (!in_array($data['account_type'], $accountTypes, true)) {
        $errors[] = 'Please select a valid account type.';
    }
    if (!in_array($data['risk_level'], $riskLevels, true)) {
        $errors[] = 'Please select a valid risk level.';
    }
    if (!in_array($data['conclusion'], $conclusions, true)) {
        $errors[] = 'Please select a valid conclusion.';
    }
    if (!in_array($data['follow_up_status'], $followUpStatuses, true)) {
        $errors[] = 'Please select a valid follow-up status.';
    }
    if (!preg_match('/^[A-Z]{3}$/', $data['currency'])) {
        $errors[] = 'Currency must be a 3-letter code (e.g., ETB).';
    }
    if ($data['due_date'] !== '' && !wpcValidDate($data['due_date'])) {
        $errors[] = 'Due date is invalid.';
    }
    if ($data['follow_up_date'] !== '' && !wpcValidDate($data['follow_up_date'])) {
        $errors[] = 'Follow-up date is invalid.';
    }
    if ($data['balance_per_books'] !== '' && wpcNumber($data['balance_per_books']) === null) {
        $errors[] = 'Balance per books must be numeric.';
    }
    if ($data['balance_per_audit'] !== '' && wpcNumber($data['balance_per_audit']) === null) {
        $errors[] = 'Balance per audit must be numeric.';
    }

    if ($errors === []) {
        try {
            $engStmt = $conn->prepare(
                'SELECT engagement_id, client_id
                 FROM audit_engagements
                 WHERE engagement_id = :engagement_id AND COALESCE(is_deleted, 0) = 0
                 LIMIT 1'
            );
            $engStmt->execute([':engagement_id' => (int)$data['engagement_id']]);
            $engRow = $engStmt->fetch();

            if (!$engRow) {
                $errors[] = 'Selected engagement was not found.';
            } else {
                $conn->beginTransaction();

                $books = $data['balance_per_books'] !== '' ? wpcNumber($data['balance_per_books']) : null;
                $audit = $data['balance_per_audit'] !== '' ? wpcNumber($data['balance_per_audit']) : null;
                $diff = ($books !== null && $audit !== null)
                    ? number_format((float)$audit - (float)$books, 2, '.', '')
                    : null;

                $combinedDescription = trim(
                    (string)$data['description']
                    . ($data['cross_ref_wp'] !== '' ? "\nCross-Ref WP: " . $data['cross_ref_wp'] : '')
                );

                $combinedNotes = trim(
                    (string)$data['conclusion_notes']
                    . ($data['adjustment_ref'] !== '' || $data['adjustment_summary'] !== ''
                        ? "\n\nAdjustment (" . ($data['adjustment_ref'] ?: 'N/A') . "): " . $data['adjustment_summary']
                        : '')
                    . ($data['additional_notes'] !== '' ? "\n\nAdditional Notes:\n" . $data['additional_notes'] : '')
                    . "\n\nFollow-up Status: " . $data['follow_up_status']
                    . ($data['follow_up_date'] !== '' ? " | Follow-up Date: " . $data['follow_up_date'] : '')
                    . ($data['review_remarks'] !== '' ? "\nReview Remarks: " . $data['review_remarks'] : '')
                    . ($data['prepared_signature'] !== '' ? "\nPrepared Sign: " . $data['prepared_signature'] : '')
                    . ($data['reviewed_signature'] !== '' ? " | Reviewed Sign: " . $data['reviewed_signature'] : '')
                    . ($data['partner_signature'] !== '' ? " | Partner Sign: " . $data['partner_signature'] : '')
                );

                $insStmt = $conn->prepare(
                    'INSERT INTO working_papers (
                        engagement_id, title, description, status, audit_area,
                        account_code, account_name, account_type, fs_caption, currency,
                        objective, assertions, risk_level, procedures, source_documents,
                        population_size, sample_size, balance_per_books, balance_per_audit,
                        difference_amount, conclusion, conclusion_notes,
                        prepared_by, reviewer_user_id, due_date, created_at
                    ) VALUES (
                        :engagement_id, :title, :description, :status, :audit_area,
                        :account_code, :account_name, :account_type, :fs_caption, :currency,
                        :objective, :assertions, :risk_level, :procedures, :source_documents,
                        :population_size, :sample_size, :balance_per_books, :balance_per_audit,
                        :difference_amount, :conclusion, :conclusion_notes,
                        :prepared_by, :reviewer_user_id, :due_date, NOW()
                    )'
                );

                $insStmt->execute([
                    ':engagement_id' => (int)$engRow['engagement_id'],
                    ':title' => $data['wp_title'],
                    ':description' => wpcNull($combinedDescription),
                    ':status' => $data['status'],
                    ':audit_area' => $data['audit_area'],
                    ':account_code' => wpcNull($data['account_code']),
                    ':account_name' => wpcNull($data['account_name']),
                    ':account_type' => $data['account_type'],
                    ':fs_caption' => wpcNull($data['fs_caption']),
                    ':currency' => $data['currency'],
                    ':objective' => wpcNull($data['objective']),
                    ':assertions' => wpcNull($data['assertions']),
                    ':risk_level' => $data['risk_level'],
                    ':procedures' => wpcNull($data['procedures']),
                    ':source_documents' => wpcNull($data['source_documents']),
                    ':population_size' => ($data['population_size'] !== '' && ctype_digit($data['population_size'])) ? (int)$data['population_size'] : null,
                    ':sample_size' => ($data['sample_size'] !== '' && ctype_digit($data['sample_size'])) ? (int)$data['sample_size'] : null,
                    ':balance_per_books' => $books,
                    ':balance_per_audit' => $audit,
                    ':difference_amount' => $diff,
                    ':conclusion' => $data['conclusion'],
                    ':conclusion_notes' => wpcNull($combinedNotes),
                    ':prepared_by' => ($data['prepared_by'] !== '' && ctype_digit($data['prepared_by'])) ? (int)$data['prepared_by'] : $currentUserId,
                    ':reviewer_user_id' => ($data['reviewer_user_id'] !== '' && ctype_digit($data['reviewer_user_id'])) ? (int)$data['reviewer_user_id'] : null,
                    ':due_date' => wpcNull($data['due_date']),
                ]);

                $newId = (int)$conn->lastInsertId();
                if ($newId > 0) {
                    $wpCode = sprintf('WP-%s-%05d', date('Y'), $newId);
                    $refStmt = $conn->prepare(
                        'UPDATE working_papers SET reference_no = :ref WHERE working_paper_id = :id'
                    );
                    $refStmt->execute([
                        ':ref' => $wpCode,
                        ':id' => $newId,
                    ]);
                }

                $conn->commit();
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                header('Location: edit_workingpaper.php?id=' . $newId . '&created=1');
                exit;
            }
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log('HAB WP CREATE ERROR: ' . $e->getMessage());
            $errors[] = 'Unable to create working paper. Please check database fields and try again.';
        }
    }
}


// ============================================================================
// 4. HEADER & STYLES
// Includes shared header/sidebar and defines AG Audit Firm / form styles.
// ============================================================================
$pageTitle = 'Create Working Paper - AG Audit Firm';
require_once __DIR__ . '/../../includes/header-1.php';
require_once __DIR__ . '/../../includes/sidebar-1.php';
?>

<style>
.wpc-wrap{max-width:1180px;margin:auto;padding:16px;font-size:12.5px;color:#1e293b}
.wpc-card{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin-bottom:14px;box-shadow:0 2px 8px rgba(15,23,42,.03)}
.wpc-card h5{font-size:13.5px;font-weight:700;color:#0f172a;margin:0 0 12px;padding-bottom:8px;border-bottom:1px solid #eef2f6}
.wpc-sig-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
.wpc-sig-box{border:1px solid #cbd5e1;border-radius:8px;padding:10px;background:#f8fafc}
.wpc-sig-line{border-top:1px solid #475569;margin-top:24px;padding-top:4px;font-size:11px;color:#64748b}
@media(max-width:768px){.wpc-sig-grid{grid-template-columns:1fr}}
@media print{.no-print,nav,aside,.sidebar{display:none!important}.wpc-card{box-shadow:none;border:1px solid #cbd5e1}}
</style>


<!-- ============================================================================
     5. CREATE WORKING PAPER FORM (CATEGORIES 1 TO 7)
     All 7 categories rendered visibly with preset bar and submit action.
     ============================================================================ -->
<div class="wpc-wrap">
    <div class="wpc-card d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <div class="text-uppercase small fw-bold text-primary">AG Audit Firm</div>
            <h4 class="fw-bold mb-0">Create Working Paper</h4>
            <div class="text-muted small">Reference code (WP-YYYY-000XX) is generated automatically upon saving.</div>
        </div>
        <div class="d-flex gap-2 no-print">
            <button type="button" onclick="window.print()" class="btn btn-sm btn-outline-dark"><i class="bi bi-printer"></i> Print</button>
            <a href="list.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i> Register</a>
        </div>
    </div>

    <?php if ($errors !== []): ?>
        <div class="alert alert-danger">
            <strong>Please fix the following:</strong>
            <ul class="mb-0 mt-1">
                <?php foreach ($errors as $err): ?>
                    <li><?= wpcH($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="create_workingpaper.php" id="createWpForm">
        <input type="hidden" name="csrf_token" value="<?= wpcH($csrfToken) ?>">

        <div class="wpc-card">
            <h5><i class="bi bi-bookmark-check me-1"></i> Audit Procedure &amp; Purpose Preset</h5>
            <div class="row g-2 align-items-end">
                <div class="col-md-9">
                    <label class="form-label fw-semibold" for="procTemplateSelect">Select Standard Audit Procedure</label>
                    <select id="procTemplateSelect" class="form-select form-select-sm">
                        <option value="">-- Choose procedure template --</option>
                        <?php foreach ($procedureTemplates as $key => $tpl): ?>
                            <option value="<?= wpcH($key) ?>"><?= wpcH($tpl['label']) ?> (<?= wpcH($tpl['audit_area']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="button" id="applyProcBtn" class="btn btn-sm btn-primary w-100"><i class="bi bi-magic me-1"></i>Apply Template</button>
                </div>
            </div>
        </div>

        <!-- Category 1 -->
        <div class="wpc-card">
            <h5>1. Engagement, Scope &amp; Purpose</h5>
            <div class="row g-2">
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="wpClientSelect">Client</label>
                    <select id="wpClientSelect" name="client_id" class="form-select form-select-sm">
                        <option value="">All Clients</option>
                        <?php foreach ($clients as $c): ?>
                            <option value="<?= (int)$c['client_id'] ?>" <?= $data['client_id'] === (string)$c['client_id'] ? 'selected' : '' ?>>
                                <?= wpcH($c['company_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-8">
                    <label class="form-label fw-semibold" for="wpEngagementSelect">Engagement <span class="text-danger">*</span></label>
                    <select id="wpEngagementSelect" name="engagement_id" class="form-select form-select-sm" required>
                        <option value="">-- Select Engagement --</option>
                        <?php foreach ($engagements as $e): ?>
                            <option value="<?= (int)$e['engagement_id'] ?>"
                                    data-client-id="<?= (int)$e['client_id'] ?>"
                                    <?= $data['engagement_id'] === (string)$e['engagement_id'] ? 'selected' : '' ?>>
                                <?= wpcH(($e['engagement_ref'] ? $e['engagement_ref'] . ' - ' : 'ENG-' . $e['engagement_id'] . ' - ') . $e['company_name'] . ' - ' . $e['engagement_title'] . ($e['audit_year'] ? ' (' . $e['audit_year'] . ')' : '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Working Paper Title <span class="text-danger">*</span></label>
                    <input type="text" name="wp_title" class="form-control form-control-sm" required maxlength="200" value="<?= wpcH($data['wp_title']) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold">Audit Area <span class="text-danger">*</span></label>
                    <select name="audit_area" class="form-select form-select-sm" required>
                        <?php foreach ($auditAreas as $a): ?>
                            <option value="<?= wpcH($a) ?>" <?= $data['audit_area'] === $a ? 'selected' : '' ?>><?= wpcH($a) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <?php foreach ($statuses as $s): ?>
                            <option value="<?= wpcH($s) ?>" <?= $data['status'] === $s ? 'selected' : '' ?>><?= wpcH($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold">Due Date</label>
                    <input type="date" name="due_date" class="form-control form-control-sm" value="<?= wpcH($data['due_date']) ?>">
                </div>
            </div>
        </div>

        <!-- Category 2 -->
        <div class="wpc-card">
            <h5>2. Account Classification &amp; Risk</h5>
            <div class="row g-2">
                <div class="col-md-2"><label class="form-label fw-semibold">Account Code</label><input type="text" name="account_code" class="form-control form-control-sm" value="<?= wpcH($data['account_code']) ?>"></div>
                <div class="col-md-4"><label class="form-label fw-semibold">Account Name</label><input type="text" name="account_name" class="form-control form-control-sm" value="<?= wpcH($data['account_name']) ?>"></div>
                <div class="col-md-2"><label class="form-label fw-semibold">Account Type</label><select name="account_type" class="form-select form-select-sm"><?php foreach ($accountTypes as $at): ?><option value="<?= wpcH($at) ?>" <?= $data['account_type'] === $at ? 'selected' : '' ?>><?= wpcH($at) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-1"><label class="form-label fw-semibold">Curr.</label><input type="text" name="currency" class="form-control form-control-sm" maxlength="3" value="<?= wpcH($data['currency']) ?>"></div>
                <div class="col-md-1"><label class="form-label fw-semibold">Risk</label><select name="risk_level" class="form-select form-select-sm"><?php foreach ($riskLevels as $rl): ?><option value="<?= wpcH($rl) ?>" <?= $data['risk_level'] === $rl ? 'selected' : '' ?>><?= wpcH($rl) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-2"><label class="form-label fw-semibold">FS Caption</label><input type="text" name="fs_caption" class="form-control form-control-sm" value="<?= wpcH($data['fs_caption']) ?>"></div>
            </div>
        </div>

        <!-- Category 3 -->
        <div class="wpc-card">
            <h5>3. Audit Objective, Procedures &amp; Notes</h5>
            <div class="row g-2">
                <div class="col-md-6"><label class="form-label fw-semibold">Purpose / Audit Objective</label><textarea name="objective" rows="2" class="form-control form-control-sm"><?= wpcH($data['objective']) ?></textarea></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Assertions</label><textarea name="assertions" rows="2" class="form-control form-control-sm"><?= wpcH($data['assertions']) ?></textarea></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Scope &amp; Description</label><textarea name="description" rows="2" class="form-control form-control-sm"><?= wpcH($data['description']) ?></textarea></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Source Documents</label><textarea name="source_documents" rows="2" class="form-control form-control-sm"><?= wpcH($data['source_documents']) ?></textarea></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Audit Procedures</label><textarea name="procedures" rows="3" class="form-control form-control-sm"><?= wpcH($data['procedures']) ?></textarea></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Additional Text / Working Notes</label><textarea name="additional_notes" rows="3" class="form-control form-control-sm" placeholder="Add supplementary text notes, observations, or instructions..."><?= wpcH($data['additional_notes']) ?></textarea></div>
            </div>
        </div>

        <!-- Category 4 -->
        <div class="wpc-card">
            <h5>4. Sampling &amp; Balances</h5>
            <div class="row g-2">
                <div class="col-md-3"><label class="form-label fw-semibold">Population Size</label><input type="number" name="population_size" min="0" class="form-control form-control-sm" value="<?= wpcH($data['population_size']) ?>"></div>
                <div class="col-md-3"><label class="form-label fw-semibold">Sample Size</label><input type="number" name="sample_size" min="0" class="form-control form-control-sm" value="<?= wpcH($data['sample_size']) ?>"></div>
                <div class="col-md-3"><label class="form-label fw-semibold">Balance per Books</label><input type="text" name="balance_per_books" class="form-control form-control-sm" value="<?= wpcH($data['balance_per_books']) ?>"></div>
                <div class="col-md-3"><label class="form-label fw-semibold">Balance per Audit</label><input type="text" name="balance_per_audit" class="form-control form-control-sm" value="<?= wpcH($data['balance_per_audit']) ?>"></div>
            </div>
        </div>

        <!-- Category 5 -->
        <div class="wpc-card">
            <h5>5. Audit Conclusion &amp; Adjustments</h5>
            <div class="row g-2">
                <div class="col-md-3"><label class="form-label fw-semibold">Conclusion</label><select name="conclusion" class="form-select form-select-sm"><?php foreach ($conclusions as $c): ?><option value="<?= wpcH($c) ?>" <?= $data['conclusion'] === $c ? 'selected' : '' ?>><?= wpcH($c) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label fw-semibold">Adjustment Ref (e.g. AJE #04)</label><input type="text" name="adjustment_ref" class="form-control form-control-sm" value="<?= wpcH($data['adjustment_ref']) ?>"></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Conclusion Notes</label><input type="text" name="conclusion_notes" class="form-control form-control-sm" value="<?= wpcH($data['conclusion_notes']) ?>"></div>
                <div class="col-12"><label class="form-label fw-semibold">Proposed Adjustment / Exception Summary</label><textarea name="adjustment_summary" rows="2" class="form-control form-control-sm" placeholder="Document debit/credit lines or exception details if applicable..."><?= wpcH($data['adjustment_summary']) ?></textarea></div>
            </div>
        </div>

        <!-- Category 6 -->
        <div class="wpc-card">
            <h5>6. Staff Assignment &amp; Sign-off</h5>
            <div class="row g-2 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Prepared By (Staff)</label>
                    <select name="prepared_by" class="form-select form-select-sm">
                        <?php foreach ($staffList as $st): ?>
                            <option value="<?= (int)$st['user_id'] ?>" <?= $data['prepared_by'] === (string)$st['user_id'] ? 'selected' : '' ?>><?= wpcH($st['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Reviewer (Staff)</label>
                    <select name="reviewer_user_id" class="form-select form-select-sm">
                        <option value="">-- Select Reviewer --</option>
                        <?php foreach ($staffList as $st): ?>
                            <option value="<?= (int)$st['user_id'] ?>" <?= $data['reviewer_user_id'] === (string)$st['user_id'] ? 'selected' : '' ?>><?= wpcH($st['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="wpc-sig-grid">
                <div class="wpc-sig-box">
                    <label class="form-label small fw-bold mb-1">Preparer Signature</label>
                    <input type="text" name="prepared_signature" class="form-control form-control-sm" value="<?= wpcH($data['prepared_signature']) ?>" placeholder="Name / initials">
                    <div class="wpc-sig-line">Signed by Preparer</div>
                </div>
                <div class="wpc-sig-box">
                    <label class="form-label small fw-bold mb-1">Reviewer Signature</label>
                    <input type="text" name="reviewed_signature" class="form-control form-control-sm" value="<?= wpcH($data['reviewed_signature']) ?>" placeholder="Name / initials">
                    <div class="wpc-sig-line">Signed by Reviewer</div>
                </div>
                <div class="wpc-sig-box">
                    <label class="form-label small fw-bold mb-1">Engagement Partner Signature</label>
                    <input type="text" name="partner_signature" class="form-control form-control-sm" value="<?= wpcH($data['partner_signature']) ?>" placeholder="Name / initials">
                    <div class="wpc-sig-line">Signed by Partner</div>
                </div>
            </div>
        </div>

        <!-- Category 7 -->
        <div class="wpc-card">
            <h5>7. Review, Follow-up &amp; Reference Tracking</h5>
            <div class="row g-2">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Follow-up Status</label>
                    <select name="follow_up_status" class="form-select form-select-sm">
                        <?php foreach ($followUpStatuses as $fs): ?>
                            <option value="<?= wpcH($fs) ?>" <?= $data['follow_up_status'] === $fs ? 'selected' : '' ?>><?= wpcH($fs) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4"><label class="form-label fw-semibold">Follow-up Date</label><input type="date" name="follow_up_date" class="form-control form-control-sm" value="<?= wpcH($data['follow_up_date']) ?>"></div>
                <div class="col-md-4"><label class="form-label fw-semibold">Cross-Referenced WP / Lead Ref</label><input type="text" name="cross_ref_wp" class="form-control form-control-sm" value="<?= wpcH($data['cross_ref_wp']) ?>" placeholder="e.g. WP #10 / TB-1800"></div>
                <div class="col-12"><label class="form-label fw-semibold">Review &amp; Follow-up Remarks</label><textarea name="review_remarks" rows="2" class="form-control form-control-sm" placeholder="Reviewer notes, clearance conditions, or follow-up reminders..."><?= wpcH($data['review_remarks']) ?></textarea></div>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2 no-print">
            <a href="list.php" class="btn btn-sm btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-circle me-1"></i>Create &amp; Generate WP ID</button>
        </div>
    </form>
</div>


<!-- ============================================================================
     6. CLIENT-SIDE SCRIPT & FOOTER
     Procedure preset application, client-engagement filtering, and footer.
     ============================================================================ -->
<script>
(function () {
    const tpls = <?= json_encode($procedureTemplates, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    const sel = document.getElementById('procTemplateSelect');
    const btn = document.getElementById('applyProcBtn');
    const form = document.getElementById('createWpForm');
    const cSel = document.getElementById('wpClientSelect');
    const eSel = document.getElementById('wpEngagementSelect');

    if (btn && sel && form) {
        btn.addEventListener('click', function () {
            const tpl = tpls[sel.value];
            if (!tpl) {
                return;
            }
            if (form.elements['audit_area']) {
                form.elements['audit_area'].value = tpl.audit_area;
            }
            if (form.elements['objective']) {
                form.elements['objective'].value = tpl.objective;
            }
            if (form.elements['assertions']) {
                form.elements['assertions'].value = tpl.assertions;
            }
            if (form.elements['procedures']) {
                form.elements['procedures'].value = tpl.procedures;
            }
            if (form.elements['source_documents']) {
                form.elements['source_documents'].value = tpl.source_docs;
            }
        });
    }

    if (cSel && eSel) {
        const filterEng = function () {
            const cid = cSel.value;
            Array.from(eSel.options).forEach(function (opt) {
                if (!opt.value) {
                    return;
                }
                const matches = !cid || opt.getAttribute('data-client-id') === cid;
                opt.hidden = !matches;
                if (!matches && eSel.value === opt.value) {
                    eSel.value = '';
                }
            });
        };
        cSel.addEventListener('change', filterEng);
        filterEng();
    }
})();
</script>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>