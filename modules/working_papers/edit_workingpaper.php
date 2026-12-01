<?php
declare(strict_types=1);

// ============================================================================
// 1. INIT & AUTHENTICATION
// Configures error reporting, session, auth check, and PDO exception mode.
// ============================================================================
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/edit_workingpaper_error.log');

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
// 2. HELPERS & RECORD LOAD
// Validation helpers, WP ID lookup, client/engagement load, and exports.
// ============================================================================
function wpH(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function wpLength(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function wpValidDate(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

function wpNumber(string $value): ?string
{
    $normalized = str_replace(',', '', trim($value));
    if ($normalized === '' || !is_numeric($normalized) || abs((float)$normalized) >= 1e15) {
        return null;
    }
    return number_format((float)$normalized, 2, '.', '');
}

function wpNullIfEmpty(string $value): ?string
{
    return $value === '' ? null : $value;
}

$wpId = 0;
foreach (['id', 'working_paper_id', 'wp_id', 'paper_id'] as $key) {
    $rawId = $_POST[$key] ?? $_GET[$key] ?? null;
    if ($rawId !== null && !is_array($rawId) && ctype_digit((string)$rawId) && (int)$rawId > 0) {
        $wpId = (int)$rawId;
        break;
    }
}

if ($wpId <= 0) {
    http_response_code(400);
    exit('Invalid working paper reference.');
}

$wpStmt = $conn->prepare(
    'SELECT wp.*, e.client_id, e.engagement_title, e.engagement_ref, e.audit_year, e.audit_type
     FROM working_papers wp
     INNER JOIN audit_engagements e ON e.engagement_id = wp.engagement_id
     WHERE wp.working_paper_id = :wp_id AND COALESCE(e.is_deleted, 0) = 0
     LIMIT 1'
);
$wpStmt->execute([':wp_id' => $wpId]);
$wp = $wpStmt->fetch();

if (!$wp) {
    http_response_code(404);
    exit('Working paper not found.');
}

$clientId = (int)$wp['client_id'];
$clientStmt = $conn->prepare(
    'SELECT client_id, company_name FROM clients WHERE client_id = :client_id LIMIT 1'
);
$clientStmt->execute([':client_id' => $clientId]);
$client = $clientStmt->fetch();

if (!$client) {
    http_response_code(404);
    exit('Client not found.');
}

$wpCode = trim((string)($wp['reference_no'] ?? ''));
if ($wpCode === '') {
    $wpCode = sprintf('WP-%s-%05d', date('Y'), $wpId);
}

$itemStmt = $conn->prepare(
    'SELECT * FROM working_paper_items WHERE working_paper_id = :wp_id ORDER BY item_id ASC'
);
$itemStmt->execute([':wp_id' => $wpId]);
$dbItems = $itemStmt->fetchAll();

$downloadMode = (string)($_GET['download'] ?? '');
if ($downloadMode === 'csv') {
    $safeFilename = preg_replace('/[^A-Za-z0-9_-]+/', '_', $wpCode) . '_' . date('Ymd') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $safeFilename . '"');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['WP Code', 'WP ID', 'Client', 'Title', 'Audit Area', 'Risk', 'Conclusion', 'Status']);
    fputcsv($out, [
        $wpCode,
        $wpId,
        $client['company_name'],
        $wp['title'],
        $wp['audit_area'],
        $wp['risk_level'],
        $wp['conclusion'],
        $wp['status'],
    ]);
    fputcsv($out, []);
    fputcsv($out, ['Item Ref', 'Description', 'Amount', 'Finding / Query', 'Recommendation', 'Status']);
    foreach ($dbItems as $row) {
        fputcsv($out, [
            $row['item_reference'],
            $row['description'],
            $row['amount'],
            $row['finding_query'],
            $row['auditor_recommendation'],
            $row['status'],
        ]);
    }
    fclose($out);
    exit;
}

if ($downloadMode === 'a4_sheet') {
    $autoPrint = !empty($_GET['print'])
        ? "<script>window.addEventListener('load', () => setTimeout(() => window.print(), 200));</script>"
        : '';

    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>' . wpH($wpCode) . ' - AG Audit Firm</title>'
        . '<style>@page{size:A4 portrait;margin:12mm}body{font-family:Arial,sans-serif;font-size:10pt;color:#0f172a;margin:16px}'
        . 'h1{margin:0;font-size:15pt}.meta{display:flex;justify-content:space-between;border-bottom:2px solid #0f172a;padding-bottom:8px;margin-bottom:12px}'
        . 'table{width:100%;border-collapse:collapse;margin-bottom:12px}th,td{border:1px solid #cbd5e1;padding:6px 8px;text-align:left;vertical-align:top}'
        . 'th{background:#f8fafc;width:22%}.sigs{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:16px}'
        . '.sig{border:1px solid #cbd5e1;padding:8px;border-radius:4px}.line{border-top:1px solid #334155;margin-top:24px;padding-top:3px;font-size:8.5pt}'
        . '@media print{.no-print{display:none!important}body{margin:0}}</style></head><body>'
        . '<div class="no-print" style="margin-bottom:10px"><button type="button" onclick="window.print()">Print / Save PDF</button> '
        . '<a href="edit_workingpaper.php?id=' . $wpId . '">Back</a></div>'
        . '<div class="meta"><div><div style="font-size:9pt;font-weight:700">AG AUDIT FIRM</div><h1>Audit Working Paper</h1></div>'
        . '<div style="text-align:right"><strong>Ref:</strong> ' . wpH($wpCode) . '<br><strong>ID:</strong> #' . $wpId . '<br><strong>Status:</strong> ' . wpH($wp['status']) . '</div></div>'
        . '<table><tr><th>Client</th><td>' . wpH($client['company_name']) . '</td><th>Audit Area</th><td>' . wpH($wp['audit_area']) . '</td></tr>'
        . '<tr><th>Title</th><td colspan="3"><strong>' . wpH($wp['title']) . '</strong></td></tr>'
        . '<tr><th>Purpose / Objective</th><td colspan="3">' . nl2br(wpH($wp['objective'])) . '</td></tr>'
        . '<tr><th>Procedures</th><td colspan="3">' . nl2br(wpH($wp['procedures'])) . '</td></tr>'
        . '<tr><th>Notes &amp; Sign-off Info</th><td colspan="3">' . nl2br(wpH($wp['conclusion_notes'])) . '</td></tr></table>'
        . '<div class="sigs"><div class="sig"><strong>Preparer</strong><div class="line">Signature &amp; Date</div></div>'
        . '<div class="sig"><strong>Reviewer</strong><div class="line">Signature &amp; Date</div></div>'
        . '<div class="sig"><strong>Engagement Partner</strong><div class="line">Signature &amp; Date</div></div></div>'
        . $autoPrint . '</body></html>';
    exit;
}


// ============================================================================
// 3. OPTIONS, TEMPLATES & INITIAL STATE
// Standard lists, procedure presets, staff dropdowns, and form/item arrays.
// ============================================================================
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
$itemStatuses = ['Open', 'In Progress', 'Resolved', 'Not Applicable'];
$followUpStatuses = ['Pending Review', 'In Progress', 'Cleared', 'Carried Forward'];

if ($wp['audit_area'] !== null && $wp['audit_area'] !== '' && !in_array($wp['audit_area'], $auditAreas, true)) {
    $auditAreas[] = (string)$wp['audit_area'];
}
if ($wp['account_type'] !== null && $wp['account_type'] !== '' && !in_array($wp['account_type'], $accountTypes, true)) {
    $accountTypes[] = (string)$wp['account_type'];
}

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

$currentStatus = (string)($wp['status'] ?? '');
$isLocked = !($currentStatus === '' || in_array($currentStatus, $statuses, true));

$staffStmt = $conn->query(
    'SELECT user_id, first_name, last_name, email FROM users ORDER BY first_name, last_name, user_id'
);
$staffList = $staffStmt->fetchAll();
$reviewerIds = array_map('intval', array_column($staffList, 'user_id'));

$itemKeys = [
    'item_reference',
    'description',
    'item_date',
    'amount',
    'finding_query',
    'auditor_recommendation',
    'management_comment',
    'responsible_person',
    'due_date',
    'evidence_reference',
    'follow_up_date',
    'status',
    'remarks',
];

$blankItem = array_fill_keys($itemKeys, '');
$blankItem['status'] = 'Open';
$blankItem['item_id'] = '';

$fieldKeys = [
    'audit_area',
    'status',
    'account_code',
    'account_name',
    'account_type',
    'fs_caption',
    'currency',
    'objective',
    'assertions',
    'description',
    'risk_level',
    'procedures',
    'source_documents',
    'population_size',
    'sample_size',
    'balance_per_books',
    'balance_per_audit',
    'conclusion',
    'conclusion_notes',
    'prepared_by',
    'reviewer_user_id',
    'due_date',
];

$data = [];
foreach ($fieldKeys as $key) {
    $data[$key] = (string)($wp[$key] ?? '');
}
$data['wp_title'] = (string)($wp['title'] ?? '');
$data['additional_notes'] = '';
$data['adjustment_ref'] = '';
$data['adjustment_summary'] = '';
$data['follow_up_status'] = 'Pending Review';
$data['follow_up_date'] = '';
$data['cross_ref_wp'] = '';
$data['review_remarks'] = '';
$data['prepared_signature'] = $currentUserName;
$data['reviewed_signature'] = '';
$data['partner_signature'] = '';

if ($data['status'] === '') {
    $data['status'] = 'Draft';
}
if ($data['currency'] === '') {
    $data['currency'] = 'ETB';
}

$items = [];
$existingItemIds = [];
foreach ($dbItems as $row) {
    $entry = $blankItem;
    foreach ($itemKeys as $key) {
        $entry[$key] = (string)($row[$key] ?? '');
    }
    $entry['item_id'] = (string)(int)$row['item_id'];
    $existingItemIds[] = (int)$row['item_id'];
    $items[] = $entry;
}
if ($items === []) {
    $items = [$blankItem];
}

$errors = [];
if ($isLocked) {
    $errors[] = 'This working paper has status "' . $currentStatus . '" and can no longer be edited.';
}


// ============================================================================
// 4. POST SAVE HANDLER
// Validates CSRF, fields, and items; updates working_papers & items.
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isLocked) {
    $extraKeys = [
        'wp_title',
        'additional_notes',
        'adjustment_ref',
        'adjustment_summary',
        'follow_up_status',
        'follow_up_date',
        'cross_ref_wp',
        'review_remarks',
        'prepared_signature',
        'reviewed_signature',
        'partner_signature',
    ];
    foreach (array_merge($fieldKeys, $extraKeys) as $key) {
        if (isset($_POST[$key]) && !is_array($_POST[$key])) {
            $data[$key] = trim((string)$_POST[$key]);
        }
    }

    $postedItems = $_POST['items'] ?? [];
    $items = [];
    if (is_array($postedItems)) {
        foreach ($postedItems as $row) {
            if (!is_array($row)) {
                continue;
            }
            $clean = [];
            foreach ($itemKeys as $key) {
                $clean[$key] = isset($row[$key]) && !is_array($row[$key]) ? trim((string)$row[$key]) : '';
            }
            $rawItemId = isset($row['item_id']) && !is_array($row['item_id']) ? trim((string)$row['item_id']) : '';
            $clean['item_id'] = (ctype_digit($rawItemId) && in_array((int)$rawItemId, $existingItemIds, true)) ? $rawItemId : '';

            $hasContent = false;
            foreach ($itemKeys as $key) {
                if ($key !== 'status' && $clean[$key] !== '') {
                    $hasContent = true;
                    break;
                }
            }
            if ($hasContent) {
                $items[] = $clean;
            }
        }
    }
    if ($items === []) {
        $items = [$blankItem];
    }

    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Your session token has expired. Please reload the page and try again.';
    }
    if (!in_array($data['audit_area'], $auditAreas, true)) {
        $errors[] = 'Select an audit area.';
    }
    if ($data['wp_title'] === '') {
        $errors[] = 'Working paper title is required.';
    } elseif (wpLength($data['wp_title']) > 200) {
        $errors[] = 'Title must not exceed 200 characters.';
    }
    if (!in_array($data['status'], $statuses, true)) {
        $errors[] = 'Invalid status.';
    }
    if (!in_array($data['account_type'], $accountTypes, true)) {
        $errors[] = 'Invalid account type.';
    }
    if (!in_array($data['risk_level'], $riskLevels, true)) {
        $errors[] = 'Invalid risk level.';
    }
    if (!in_array($data['conclusion'], $conclusions, true)) {
        $errors[] = 'Invalid conclusion.';
    }
    if (!in_array($data['follow_up_status'], $followUpStatuses, true)) {
        $errors[] = 'Invalid follow-up status.';
    }

    $data['currency'] = strtoupper($data['currency']);
    if (!preg_match('/^[A-Z]{3}$/', $data['currency'])) {
        $errors[] = 'Currency must be a 3-letter code (e.g. ETB).';
    }
    if (wpLength($data['account_code']) > 30) {
        $errors[] = 'Account code must not exceed 30 characters.';
    }
    if (wpLength($data['account_name']) > 150) {
        $errors[] = 'Account name must not exceed 150 characters.';
    }
    if (wpLength($data['fs_caption']) > 150) {
        $errors[] = 'FS caption must not exceed 150 characters.';
    }
    if (wpLength($data['assertions']) > 255) {
        $errors[] = 'Assertions must not exceed 255 characters.';
    }

    foreach (['population_size' => 'Population size', 'sample_size' => 'Sample size'] as $key => $label) {
        if ($data[$key] !== '' && (!ctype_digit($data[$key]) || (int)$data[$key] > 2147483647)) {
            $errors[] = $label . ' must be a whole number.';
        }
    }
    if (
        $data['population_size'] !== ''
        && $data['sample_size'] !== ''
        && ctype_digit($data['population_size'])
        && ctype_digit($data['sample_size'])
        && (int)$data['sample_size'] > (int)$data['population_size']
    ) {
        $errors[] = 'Sample size cannot exceed population size.';
    }

    foreach (['balance_per_books' => 'Balance per books', 'balance_per_audit' => 'Balance per audit'] as $key => $label) {
        if ($data[$key] !== '' && wpNumber($data[$key]) === null) {
            $errors[] = $label . ' must be a valid amount.';
        }
    }

    if ($data['due_date'] !== '' && !wpValidDate($data['due_date'])) {
        $errors[] = 'Due date is invalid.';
    }
    if ($data['follow_up_date'] !== '' && !wpValidDate($data['follow_up_date'])) {
        $errors[] = 'Follow-up date is invalid.';
    }
    if ($data['reviewer_user_id'] !== '' && !in_array((int)$data['reviewer_user_id'], $reviewerIds, true)) {
        $errors[] = 'Select a valid reviewer.';
    }

    foreach ($items as $idx => $item) {
        $prefix = 'Item ' . ($idx + 1) . ': ';
        if ($item['description'] === '' && $item['finding_query'] === '') {
            $errors[] = $prefix . 'enter a description or a finding.';
        }
        if ($item['amount'] !== '' && wpNumber($item['amount']) === null) {
            $errors[] = $prefix . 'amount is not a valid number.';
        }
        foreach (['item_date' => 'date', 'due_date' => 'due date', 'follow_up_date' => 'follow-up date'] as $key => $label) {
            if ($item[$key] !== '' && !wpValidDate($item[$key])) {
                $errors[] = $prefix . $label . ' is invalid.';
            }
        }
        if (!in_array($item['status'], $itemStatuses, true)) {
            $errors[] = $prefix . 'invalid status.';
        }
    }

    if ($errors === []) {
        try {
            $conn->beginTransaction();

            $lockStmt = $conn->prepare(
                'SELECT status FROM working_papers WHERE working_paper_id = :wp_id FOR UPDATE'
            );
            $lockStmt->execute([':wp_id' => $wpId]);
            $lockedStatus = (string)$lockStmt->fetchColumn();

            if (!($lockedStatus === '' || in_array($lockedStatus, $statuses, true))) {
                throw new RuntimeException('Working paper status changed to ' . $lockedStatus . ' while editing.');
            }

            $books = $data['balance_per_books'] !== '' ? wpNumber($data['balance_per_books']) : null;
            $audit = $data['balance_per_audit'] !== '' ? wpNumber($data['balance_per_audit']) : null;
            $diff = ($books !== null && $audit !== null)
                ? number_format((float)$audit - (float)$books, 2, '.', '')
                : null;

            $itemTotal = 0.0;
            $hasAmount = false;
            foreach ($items as $item) {
                if ($item['amount'] !== '') {
                    $itemTotal += (float)wpNumber($item['amount']);
                    $hasAmount = true;
                }
            }

            $mergedDescription = trim(
                (string)$data['description']
                . ($data['cross_ref_wp'] !== '' ? "\nCross-Ref WP: " . $data['cross_ref_wp'] : '')
            );

            $mergedNotes = trim(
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

            $updStmt = $conn->prepare(
                'UPDATE working_papers SET
                    title = :title,
                    description = :description,
                    status = :status,
                    audit_area = :audit_area,
                    account_code = :account_code,
                    account_name = :account_name,
                    account_type = :account_type,
                    fs_caption = :fs_caption,
                    currency = :currency,
                    objective = :objective,
                    assertions = :assertions,
                    risk_level = :risk_level,
                    procedures = :procedures,
                    source_documents = :source_documents,
                    population_size = :population_size,
                    sample_size = :sample_size,
                    balance_per_books = :balance_per_books,
                    balance_per_audit = :balance_per_audit,
                    difference_amount = :difference_amount,
                    amount = :amount,
                    conclusion = :conclusion,
                    conclusion_notes = :conclusion_notes,
                    prepared_by = :prepared_by,
                    reviewer_user_id = :reviewer_user_id,
                    due_date = :due_date
                 WHERE working_paper_id = :id'
            );

            $updStmt->execute([
                ':title' => $data['wp_title'],
                ':description' => wpNullIfEmpty($mergedDescription),
                ':status' => $data['status'],
                ':audit_area' => $data['audit_area'],
                ':account_code' => wpNullIfEmpty($data['account_code']),
                ':account_name' => wpNullIfEmpty($data['account_name']),
                ':account_type' => $data['account_type'],
                ':fs_caption' => wpNullIfEmpty($data['fs_caption']),
                ':currency' => $data['currency'],
                ':objective' => wpNullIfEmpty($data['objective']),
                ':assertions' => wpNullIfEmpty($data['assertions']),
                ':risk_level' => $data['risk_level'],
                ':procedures' => wpNullIfEmpty($data['procedures']),
                ':source_documents' => wpNullIfEmpty($data['source_documents']),
                ':population_size' => $data['population_size'] !== '' ? (int)$data['population_size'] : null,
                ':sample_size' => $data['sample_size'] !== '' ? (int)$data['sample_size'] : null,
                ':balance_per_books' => $books,
                ':balance_per_audit' => $audit,
                ':difference_amount' => $diff,
                ':amount' => $hasAmount ? number_format($itemTotal, 2, '.', '') : null,
                ':conclusion' => $data['conclusion'],
                ':conclusion_notes' => wpNullIfEmpty($mergedNotes),
                ':prepared_by' => ($data['prepared_by'] !== '' && ctype_digit($data['prepared_by']))
                    ? (int)$data['prepared_by']
                    : (int)($wp['prepared_by'] ?? $currentUserId),
                ':reviewer_user_id' => $data['reviewer_user_id'] !== '' ? (int)$data['reviewer_user_id'] : null,
                ':due_date' => wpNullIfEmpty($data['due_date']),
                ':id' => $wpId,
            ]);

            $keptIds = [];
            foreach ($items as $item) {
                if ($item['item_id'] !== '') {
                    $keptIds[] = (int)$item['item_id'];
                }
            }

            if ($keptIds !== []) {
                $placeholders = implode(',', array_fill(0, count($keptIds), '?'));
                $delStmt = $conn->prepare(
                    "DELETE FROM working_paper_items WHERE working_paper_id = ? AND item_id NOT IN ($placeholders)"
                );
                $delStmt->execute(array_merge([$wpId], $keptIds));
            } else {
                $conn->prepare('DELETE FROM working_paper_items WHERE working_paper_id = ?')->execute([$wpId]);
            }

            $itemUpdStmt = $conn->prepare(
                'UPDATE working_paper_items SET
                    item_reference = ?,
                    description = ?,
                    item_date = ?,
                    amount = ?,
                    finding_query = ?,
                    auditor_recommendation = ?,
                    management_comment = ?,
                    responsible_person = ?,
                    due_date = ?,
                    evidence_reference = ?,
                    follow_up_date = ?,
                    status = ?,
                    remarks = ?
                 WHERE item_id = ? AND working_paper_id = ?'
            );

            $itemInsStmt = $conn->prepare(
                'INSERT INTO working_paper_items (
                    working_paper_id, item_reference, description, item_date, amount,
                    finding_query, auditor_recommendation, management_comment,
                    responsible_person, due_date, evidence_reference, follow_up_date,
                    status, remarks
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            foreach ($items as $item) {
                $vals = [
                    wpNullIfEmpty($item['item_reference']),
                    wpNullIfEmpty($item['description']),
                    wpNullIfEmpty($item['item_date']),
                    $item['amount'] !== '' ? wpNumber($item['amount']) : null,
                    wpNullIfEmpty($item['finding_query']),
                    wpNullIfEmpty($item['auditor_recommendation']),
                    wpNullIfEmpty($item['management_comment']),
                    wpNullIfEmpty($item['responsible_person']),
                    wpNullIfEmpty($item['due_date']),
                    wpNullIfEmpty($item['evidence_reference']),
                    wpNullIfEmpty($item['follow_up_date']),
                    $item['status'],
                    wpNullIfEmpty($item['remarks']),
                ];

                if ($item['item_id'] !== '') {
                    $itemUpdStmt->execute(array_merge($vals, [(int)$item['item_id'], $wpId]));
                } else {
                    $itemInsStmt->execute(array_merge([$wpId], $vals));
                }
            }

            $conn->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: list.php?client_id=' . $clientId . '&success=updated');
            exit;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log('Working paper update failed: ' . $e->getMessage());
            $errors[] = 'The working paper could not be saved. Please try again or contact your administrator.';
        }
    }
}


// ============================================================================
// 5. RENDER HELPERS & LAYOUT HEADER
// Form field helpers, item row renderer, and header/sidebar includes.
// ============================================================================
function wpOptions(array $options, string $selected): string
{
    $html = '';
    foreach ($options as $option) {
        $isSelected = ($option === $selected) ? ' selected' : '';
        $html .= '<option value="' . wpH($option) . '"' . $isSelected . '>' . wpH($option) . '</option>';
    }
    return $html;
}

function wpItemRow(int|string $index, array $item, array $itemStatuses): string
{
    $prefix = 'items[' . $index . ']';
    $inputField = static function (string $key, string $label, string $type = 'text', string $extraClass = '') use ($prefix, $item): string {
        return '<div class="f ' . $extraClass . '">'
            . '<label>' . wpH($label) . '</label>'
            . '<input type="' . $type . '" name="' . $prefix . '[' . $key . ']" value="' . wpH($item[$key]) . '">'
            . '</div>';
    };
    $areaField = static function (string $key, string $label) use ($prefix, $item): string {
        return '<div class="f w2">'
            . '<label>' . wpH($label) . '</label>'
            . '<textarea name="' . $prefix . '[' . $key . ']" rows="2">' . wpH($item[$key]) . '</textarea>'
            . '</div>';
    };

    return '<div class="item">'
        . '<input type="hidden" name="' . $prefix . '[item_id]" value="' . wpH($item['item_id'] ?? '') . '">'
        . '<div class="item-head"><strong class="item-no"></strong><button type="button" class="btn-del" onclick="removeItem(this)">Remove</button></div>'
        . '<div class="grid">'
        . $inputField('item_reference', 'Reference')
        . $inputField('item_date', 'Date', 'date')
        . $inputField('amount', 'Amount', 'text')
        . '<div class="f"><label>Status</label><select name="' . $prefix . '[status]">' . wpOptions($itemStatuses, (string)$item['status']) . '</select></div>'
        . $areaField('description', 'Description')
        . $areaField('finding_query', 'Finding / Query')
        . $areaField('auditor_recommendation', 'Auditor recommendation')
        . $areaField('management_comment', 'Management comment')
        . $inputField('responsible_person', 'Responsible person')
        . $inputField('due_date', 'Due date', 'date')
        . $inputField('follow_up_date', 'Follow-up date', 'date')
        . $inputField('evidence_reference', 'Evidence reference')
        . $areaField('remarks', 'Remarks')
        . '</div></div>';
}

function wpField(string $name, string $label, array $data, string $type = 'text', string $extraClass = '', string $extraAttr = ''): string
{
    return '<div class="f ' . $extraClass . '">'
        . '<label>' . wpH($label) . '</label>'
        . '<input type="' . $type . '" name="' . $name . '" value="' . wpH($data[$name] ?? '') . '" ' . $extraAttr . '>'
        . '</div>';
}

function wpArea(string $name, string $label, array $data, string $placeholder = ''): string
{
    return '<div class="f w2">'
        . '<label>' . wpH($label) . '</label>'
        . '<textarea name="' . $name . '" rows="3" placeholder="' . wpH($placeholder) . '">' . wpH($data[$name] ?? '') . '</textarea>'
        . '</div>';
}

$pageTitle = 'Edit Working Paper ' . $wpCode . ' - AG Audit Firm';
require_once __DIR__ . '/../../includes/header-1.php';
require_once __DIR__ . '/../../includes/sidebar-1.php';
?>
<style>
    .wpx{font-size:14px;color:#222;padding:16px}
    .wpx *{box-sizing:border-box}
    .wpx .wrap{max-width:1160px;margin:0 auto}
    .wpx .top-bar{display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px;margin-bottom:14px}
    .wpx h1{font-size:20px;margin:0 0 4px}
    .wpx .sub{color:#666;margin-bottom:4px}
    .wpx .actions-bar{display:flex;gap:6px;flex-wrap:wrap}
    .wpx .btn-smx{background:#fff;color:#0f172a;border:1px solid #cbd5e1;padding:6px 11px;border-radius:5px;text-decoration:none;font-size:12px;font-weight:600;cursor:pointer}
    .wpx .card{background:#fff;border:1px solid #dde2e8;border-radius:6px;padding:16px;margin-bottom:16px}
    .wpx .card h2{font-size:15px;margin:0 0 12px;padding-bottom:8px;border-bottom:1px solid #eee;color:#0b3d6b}
    .wpx .grid{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}
    .wpx .sig-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
    .wpx .sig-box{border:1px solid #cbd5e1;border-radius:6px;padding:10px;background:#f8fafc}
    .wpx .sig-line{border-top:1px solid #475569;margin-top:24px;padding-top:4px;font-size:11px;color:#64748b}
    .wpx .f{display:flex;flex-direction:column}
    .wpx .f.w2{grid-column:span 2}
    .wpx .f.w4{grid-column:span 4}
    .wpx label{font-size:12px;color:#555;margin-bottom:3px;font-weight:bold}
    .wpx input,.wpx select,.wpx textarea{padding:7px;border:1px solid #c9d0d8;border-radius:4px;font:inherit;width:100%}
    .wpx textarea{resize:vertical}
    .wpx .ro{padding:7px;background:#eef1f4;border:1px solid #dde2e8;border-radius:4px}
    .wpx .item{border:1px solid #dde2e8;border-radius:5px;padding:10px;margin-bottom:10px;background:#fafbfc}
    .wpx .item-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:8px}
    .wpx .btn{background:#0b3d6b;color:#fff;border:0;padding:9px 18px;border-radius:4px;cursor:pointer;font-size:14px}
    .wpx .btn-add{background:#198754}
    .wpx .btn-del{background:#dc3545;color:#fff;border:0;padding:4px 10px;border-radius:4px;cursor:pointer}
    .wpx .btn-link{color:#0b3d6b;text-decoration:none;padding:9px 12px}
    .wpx .errors{background:#fdecea;border:1px solid #f5c2c0;color:#a12622;padding:10px 14px;border-radius:5px;margin-bottom:14px}
    .wpx .errors ul{margin:6px 0 0 18px;padding:0}
    @media(max-width:800px){.wpx .grid,.wpx .sig-grid{grid-template-columns:repeat(2,1fr)}.wpx .f.w4{grid-column:span 2}}
    @media(max-width:540px){.wpx .grid,.wpx .sig-grid{grid-template-columns:1fr}.wpx .f.w4{grid-column:span 1}}
    @media print{.no-print,nav,aside,.sidebar{display:none!important}.wpx{padding:0}.wpx .card{border:1px solid #cbd5e1}}
</style>


<!-- ============================================================================
     6. WORKING PAPER FORM UI (CATEGORIES 1 TO 7)
     All 7 categories rendered visibly with preset selector, items, and sign-off.
     ============================================================================ -->
<div class="wpx">
<div class="wrap">
    <div class="top-bar">
        <div>
            <div class="sub"><strong>AG Audit Firm</strong> &middot; Ref: <strong><?= wpH($wpCode) ?></strong> (ID #<?= $wpId ?>)</div>
            <h1>Edit Working Paper #<?= $wpId ?></h1>
            <div class="sub">Client: <strong><?= wpH($client['company_name']) ?></strong> &middot; Editing as: <strong><?= wpH($currentUserName) ?></strong></div>
        </div>
        <div class="actions-bar no-print">
            <button type="button" class="btn-smx" onclick="window.print()">Print</button>
            <a class="btn-smx" href="edit_workingpaper.php?id=<?= $wpId ?>&amp;download=a4_sheet&amp;print=1" target="_blank" rel="noopener">PDF / A4</a>
            <a class="btn-smx" href="edit_workingpaper.php?id=<?= $wpId ?>&amp;download=csv">Download Sheet (CSV)</a>
        </div>
    </div>

    <?php if ($errors !== []): ?>
        <div class="errors">
            <strong>Please fix the following before saving:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= wpH($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" action="edit_workingpaper.php?id=<?= $wpId ?>" id="wpForm">
        <input type="hidden" name="csrf_token" value="<?= wpH($csrfToken) ?>">
        <input type="hidden" name="working_paper_id" value="<?= $wpId ?>">

        <div class="card no-print">
            <h2>0. Audit Procedure &amp; Purpose Preset</h2>
            <div class="grid">
                <div class="f w2">
                    <label for="presetSelect">Select Audit Procedure Preset</label>
                    <select id="presetSelect" onchange="applyProcedurePreset(this.value)">
                        <option value="">-- Choose procedure template --</option>
                        <?php foreach ($procedureTemplates as $key => $tpl): ?>
                            <option value="<?= wpH($key) ?>"><?= wpH($tpl['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <!-- Category 1 -->
        <div class="card">
            <h2>1. Engagement, Scope &amp; Purpose</h2>
            <div class="grid">
                <div class="f w4">
                    <label>Engagement (cannot be changed)</label>
                    <div class="ro"><?= wpH(($wp['engagement_ref'] ?: 'ENG-' . $wp['engagement_id']) . ' - ' . $wp['engagement_title'] . ' (' . $wp['audit_year'] . ', ' . $wp['audit_type'] . ')') ?></div>
                </div>
                <div class="f"><label>Audit area *</label><select name="audit_area" id="audit_area"><?= wpOptions($auditAreas, $data['audit_area']) ?></select></div>
                <div class="f"><label>Status</label><select name="status"><?= wpOptions($statuses, $data['status']) ?></select></div>
                <?= wpField('wp_title', 'Title *', $data, 'text', 'w2', 'required') ?>
                <?= wpField('due_date', 'Due date', $data, 'date') ?>
            </div>
        </div>

        <!-- Category 2 -->
        <div class="card">
            <h2>2. Account Classification &amp; Risk</h2>
            <div class="grid">
                <?= wpField('account_code', 'Account code', $data) ?>
                <?= wpField('account_name', 'Account name', $data) ?>
                <div class="f"><label>Account type</label><select name="account_type"><?= wpOptions($accountTypes, $data['account_type']) ?></select></div>
                <?= wpField('currency', 'Currency', $data, 'text', '', 'maxlength="3"') ?>
                <div class="f"><label>Risk level</label><select name="risk_level"><?= wpOptions($riskLevels, $data['risk_level']) ?></select></div>
                <?= wpField('fs_caption', 'FS caption', $data, 'text', 'w2') ?>
            </div>
        </div>

        <!-- Category 3 -->
        <div class="card">
            <h2>3. Audit Objective, Procedures &amp; Notes</h2>
            <div class="grid">
                <?= wpArea('objective', 'Purpose / Objective', $data) ?>
                <?= wpArea('assertions', 'Assertions (e.g. Existence, Completeness)', $data) ?>
                <?= wpArea('description', 'Description / scope', $data) ?>
                <?= wpArea('source_documents', 'Source documents', $data) ?>
                <?= wpArea('procedures', 'Audit procedures performed', $data) ?>
                <?= wpArea('additional_notes', 'Additional text / notes', $data, 'Add extra text notes to append on save...') ?>
            </div>
        </div>

        <!-- Category 4 -->
        <div class="card">
            <h2>4. Sampling &amp; Balances</h2>
            <div class="grid">
                <?= wpField('population_size', 'Population size', $data, 'number', '', 'min="0" step="1"') ?>
                <?= wpField('sample_size', 'Sample size', $data, 'number', '', 'min="0" step="1"') ?>
                <?= wpField('balance_per_books', 'Balance per books', $data) ?>
                <?= wpField('balance_per_audit', 'Balance per audit', $data) ?>
                <div class="f w4">
                    <div class="ro">
                        The difference is recalculated when you save.
                        <?php if ($wp['difference_amount'] !== null && $wp['difference_amount'] !== ''): ?>
                            (Current saved difference: <strong><?= wpH($wp['difference_amount']) ?></strong> <?= wpH($data['currency']) ?>)
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Category 5 -->
        <div class="card">
            <h2>5. Audit Conclusion &amp; Adjustments</h2>
            <div class="grid">
                <div class="f"><label>Conclusion</label><select name="conclusion"><?= wpOptions($conclusions, $data['conclusion']) ?></select></div>
                <?= wpField('adjustment_ref', 'Adjustment Ref (e.g. AJE #04)', $data) ?>
                <?= wpArea('conclusion_notes', 'Conclusion notes', $data) ?>
                <?= wpArea('adjustment_summary', 'Proposed Adjustment / Exception Summary', $data, 'Document debit/credit lines or exception details if applicable...') ?>
            </div>
        </div>

        <!-- Category 6 -->
        <div class="card">
            <h2>6. Staff Assignment &amp; Sign-off</h2>
            <div class="grid">
                <div class="f w2"><label>Prepared by (Staff)</label><div class="ro"><?= wpH($currentUserName) ?></div></div>
                <div class="f w2">
                    <label>Reviewer (Staff)</label>
                    <select name="reviewer_user_id">
                        <option value="">-- None --</option>
                        <?php foreach ($staffList as $staff): ?>
                            <?php $staffId = (string)(int)$staff['user_id']; ?>
                            <option value="<?= wpH($staffId) ?>"<?= $staffId === $data['reviewer_user_id'] ? ' selected' : '' ?>>
                                <?= wpH(trim($staff['first_name'] . ' ' . $staff['last_name']) ?: $staff['email']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="sig-grid" style="margin-top:12px">
                <div class="sig-box">
                    <label>Prepared By Sign-off</label>
                    <input type="text" name="prepared_signature" value="<?= wpH($data['prepared_signature']) ?>" placeholder="Preparer name / signature">
                    <div class="sig-line">Prepared Sign: <?= wpH($data['prepared_signature']) ?></div>
                </div>
                <div class="sig-box">
                    <label>Reviewed By Sign-off</label>
                    <input type="text" name="reviewed_signature" value="<?= wpH($data['reviewed_signature']) ?>" placeholder="Reviewer name / signature">
                    <div class="sig-line">Reviewer Signature</div>
                </div>
                <div class="sig-box">
                    <label>Partner Sign-off</label>
                    <input type="text" name="partner_signature" value="<?= wpH($data['partner_signature']) ?>" placeholder="Partner name / signature">
                    <div class="sig-line">Engagement Partner Signature</div>
                </div>
            </div>
        </div>

        <!-- Category 7 -->
        <div class="card">
            <h2>7. Review, Follow-up, Reference Tracking &amp; Findings</h2>
            <div class="grid" style="margin-bottom:14px">
                <div class="f">
                    <label>Follow-up Status</label>
                    <select name="follow_up_status"><?= wpOptions($followUpStatuses, $data['follow_up_status']) ?></select>
                </div>
                <?= wpField('follow_up_date', 'Follow-up Date', $data, 'date') ?>
                <?= wpField('cross_ref_wp', 'Cross-Referenced WP / Lead Ref', $data, 'text', 'w2', 'placeholder="e.g. WP #10 / TB-1800"') ?>
                <?= wpArea('review_remarks', 'Review & Follow-up Remarks', $data, 'Reviewer notes, clearance conditions, or follow-up reminders...') ?>
            </div>
            <div id="itemsWrap">
                <?php foreach ($items as $idx => $item): ?>
                    <?= wpItemRow((int)$idx, $item, $itemStatuses) ?>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-add no-print" onclick="addItem()">+ Add Item</button>
        </div>

        <div class="no-print">
            <button type="submit" class="btn" <?= $isLocked ? 'disabled' : '' ?>>Save Working Paper</button>
            <a href="list.php?client_id=<?= $clientId ?>" class="btn-link">Cancel</a>
        </div>
    </form>
</div>
</div>


<!-- ============================================================================
     7. CLIENT-SIDE SCRIPT & FOOTER
     Procedure preset logic, item add/remove/renumbering, and footer include.
     ============================================================================ -->
<script>
const WP_PRESETS = <?= json_encode($procedureTemplates, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const WP_ITEM_STATUSES = <?= json_encode($itemStatuses, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
let nextItemIndex = <?= count($items) ?>;

function escHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function applyProcedurePreset(key) {
    if (!key || !WP_PRESETS[key]) {
        return;
    }
    const tpl = WP_PRESETS[key];
    const form = document.getElementById('wpForm');
    if (!form) {
        return;
    }

    const areaSelect = document.getElementById('audit_area');
    if (areaSelect && tpl.audit_area) {
        for (const opt of areaSelect.options) {
            if (opt.value === tpl.audit_area) {
                areaSelect.value = tpl.audit_area;
                break;
            }
        }
    }

    const mapping = {
        objective: tpl.objective || '',
        assertions: tpl.assertions || '',
        procedures: tpl.procedures || '',
        source_documents: tpl.source_docs || ''
    };

    for (const [fieldName, val] of Object.entries(mapping)) {
        const el = form.elements[fieldName];
        if (el && val !== '') {
            el.value = val;
        }
    }
}

function renumberItems() {
    const wrap = document.getElementById('itemsWrap');
    if (!wrap) {
        return;
    }
    const rows = wrap.querySelectorAll('.item');
    rows.forEach((row, i) => {
        const titleEl = row.querySelector('.item-no');
        if (titleEl) {
            titleEl.textContent = 'Item ' + (i + 1);
        }
    });
}

function addItem() {
    const wrap = document.getElementById('itemsWrap');
    if (!wrap) {
        return;
    }
    const idx = nextItemIndex++;
    const prefix = `items[${idx}]`;
    const statusOpts = WP_ITEM_STATUSES.map(
        (st) => `<option value="${escHtml(st)}">${escHtml(st)}</option>`
    ).join('');

    const div = document.createElement('div');
    div.className = 'item';
    div.innerHTML = `
        <input type="hidden" name="${prefix}[item_id]" value="">
        <div class="item-head"><strong class="item-no"></strong><button type="button" class="btn-del" onclick="removeItem(this)">Remove</button></div>
        <div class="grid">
            <div class="f"><label>Reference</label><input type="text" name="${prefix}[item_reference]" value=""></div>
            <div class="f"><label>Date</label><input type="date" name="${prefix}[item_date]" value=""></div>
            <div class="f"><label>Amount</label><input type="text" name="${prefix}[amount]" value=""></div>
            <div class="f"><label>Status</label><select name="${prefix}[status]">${statusOpts}</select></div>
            <div class="f w2"><label>Description</label><textarea name="${prefix}[description]" rows="2"></textarea></div>
            <div class="f w2"><label>Finding / Query</label><textarea name="${prefix}[finding_query]" rows="2"></textarea></div>
            <div class="f w2"><label>Auditor recommendation</label><textarea name="${prefix}[auditor_recommendation]" rows="2"></textarea></div>
            <div class="f w2"><label>Management comment</label><textarea name="${prefix}[management_comment]" rows="2"></textarea></div>
            <div class="f"><label>Responsible person</label><input type="text" name="${prefix}[responsible_person]" value=""></div>
            <div class="f"><label>Due date</label><input type="date" name="${prefix}[due_date]" value=""></div>
            <div class="f"><label>Follow-up date</label><input type="date" name="${prefix}[follow_up_date]" value=""></div>
            <div class="f"><label>Evidence reference</label><input type="text" name="${prefix}[evidence_reference]" value=""></div>
            <div class="f w2"><label>Remarks</label><textarea name="${prefix}[remarks]" rows="2"></textarea></div>
        </div>`;
    wrap.appendChild(div);
    renumberItems();
}

function removeItem(btn) {
    const wrap = document.getElementById('itemsWrap');
    const row = btn.closest('.item');
    if (!wrap || !row) {
        return;
    }
    if (wrap.querySelectorAll('.item').length <= 1) {
        row.querySelectorAll('input:not([type="hidden"]), textarea').forEach((el) => {
            el.value = '';
        });
        const sel = row.querySelector('select');
        if (sel) {
            sel.value = 'Open';
        }
        return;
    }
    row.remove();
    renumberItems();
}

document.addEventListener('DOMContentLoaded', renumberItems);
</script>
<?php
require_once __DIR__ . '/../../includes/footer-1.php';
?>