<?php
declare(strict_types=1);

/**
 * HAB IT Solutions — Notes to the Accounts
 * (modules/Financial_Statements/notes_to_the_accounts.php)
 */

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

const FS_FIRM     = 'HAB IT Solutions';
const FS_CURRENCY = 'ETB';

const FS_CAPTIONS = [
    'PPE'       => ['BS', 'NCA', 'Property, plant and equipment',     'dr'],
    'INTANG'    => ['BS', 'NCA', 'Intangible assets',                 'dr'],
    'INV_NC'    => ['BS', 'NCA', 'Other non-current assets',          'dr'],
    'INVENT'    => ['BS', 'CA',  'Inventories',                       'dr'],
    'TRADE_REC' => ['BS', 'CA',  'Trade receivables',                 'dr'],
    'OTH_REC'   => ['BS', 'CA',  'Prepayments and other receivables', 'dr'],
    'CASH'      => ['BS', 'CA',  'Cash and cash equivalents',         'dr'],
    'SHARE_CAP' => ['BS', 'EQ',  'Share capital',                     'cr'],
    'RESERVES'  => ['BS', 'EQ',  'Reserves',                          'cr'],
    'RET_EARN'  => ['BS', 'EQ',  'Retained earnings',                 'cr'],
    'LT_BORROW' => ['BS', 'NCL', 'Long-term borrowings',              'cr'],
    'OTH_NCL'   => ['BS', 'NCL', 'Other non-current liabilities',     'cr'],
    'TRADE_PAY' => ['BS', 'CL',  'Trade payables',                    'cr'],
    'OTH_PAY'   => ['BS', 'CL',  'Accruals and other payables',       'cr'],
    'TAX_PAY'   => ['BS', 'CL',  'Income tax payable',                'cr'],
    'ST_BORROW' => ['BS', 'CL',  'Short-term borrowings',             'cr'],
    'REVENUE'   => ['PL', 'PL',  'Revenue',                           'cr'],
    'COGS'      => ['PL', 'PL',  'Cost of sales',                     'dr'],
    'OTHER_INC' => ['PL', 'PL',  'Other income',                      'cr'],
    'SELL_EXP'  => ['PL', 'PL',  'Selling and distribution expenses', 'dr'],
    'ADMIN_EXP' => ['PL', 'PL',  'Administrative expenses',           'dr'],
    'DEPREC'    => ['PL', 'PL',  'Depreciation and amortisation',     'dr'],
    'OTHER_EXP' => ['PL', 'PL',  'Other expenses',                    'dr'],
    'FIN_COST'  => ['PL', 'PL',  'Finance costs',                     'dr'],
    'TAX_EXP'   => ['PL', 'PL',  'Income tax expense',                'dr'],
];

const FS_NOTES = [
    'ENTITY'   => [1,  'Reporting entity', [], '{client} (the “Company”) is incorporated and domiciled in Ethiopia. Presented in ' . FS_CURRENCY . '.'],
    'BASIS'    => [2,  'Basis of preparation', [], 'Prepared in accordance with applicable financial reporting standards and the Commercial Code of Ethiopia on a going concern basis.'],
    'POLICIES' => [3,  'Significant accounting policies', [], 'Principal accounting policies applied to fixed assets, inventories, receivables, payables, revenue, and taxes.'],
    'PPE'      => [4,  'Property, plant and equipment', ['PPE'], ''],
    'INTANG'   => [5,  'Intangible assets', ['INTANG'], ''],
    'INV_NC'   => [6,  'Other non-current assets', ['INV_NC'], ''],
    'INVENT'   => [7,  'Inventories', ['INVENT'], ''],
    'REC'      => [8,  'Trade and other receivables', ['TRADE_REC', 'OTH_REC'], ''],
    'CASH'     => [9,  'Cash and cash equivalents', ['CASH'], ''],
    'EQUITY'   => [10, 'Share capital and reserves', ['SHARE_CAP', 'RESERVES'], ''],
    'BORROW'   => [11, 'Borrowings', ['LT_BORROW', 'ST_BORROW'], ''],
    'OTH_NCL'  => [12, 'Other non-current liabilities', ['OTH_NCL'], ''],
    'PAY'      => [13, 'Trade and other payables', ['TRADE_PAY', 'OTH_PAY'], ''],
    'TAX'      => [14, 'Income tax', ['TAX_PAY', 'TAX_EXP'], ''],
    'REVENUE'  => [15, 'Revenue', ['REVENUE'], ''],
    'COGS'     => [16, 'Cost of sales', ['COGS'], ''],
    'OTHINC'   => [17, 'Other income', ['OTHER_INC'], ''],
    'OPEX'     => [18, 'Operating expenses', ['SELL_EXP', 'ADMIN_EXP', 'DEPREC', 'OTHER_EXP'], ''],
    'FINCOST'  => [19, 'Finance costs', ['FIN_COST'], ''],
    'RELATED'  => [20, 'Related party transactions', [], 'Related party disclosures and balances at year end.'],
    'CONTING'  => [21, 'Contingent liabilities and commitments', [], 'Contingent liabilities and capital commitments as at reporting date.'],
    'GOING'    => [22, 'Going concern', [], 'Going concern assessment for at least twelve months from reporting date.'],
    'SUBSEQ'   => [23, 'Events after the reporting period', [], 'Subsequent events between reporting date and approval date.'],
];

if (!function_exists('h')) {
    function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
}

final class FsValidation extends RuntimeException {}

function fs_n(float $n): string
{
    if (abs($n) < 0.005) return '-';
    $s = number_format(abs($n), 2);
    return $n < 0 ? "($s)" : $s;
}

function fs_num($v): float
{
    $s = trim((string)$v);
    $neg = (substr($s, 0, 1) === '(' && substr($s, -1) === ')');
    $s = str_replace([',', ' ', '(', ')'], '', $s);
    if ($s === '' || !is_numeric($s)) return 0.0;
    $f = (float)$s;
    return $neg ? -$f : $f;
}

function fs_caption_options(?string $selected): string
{
    $html = '<option value="">— Unlinked / Manual Note —</option>';
    foreach (FS_CAPTIONS as $code => $c) {
        $html .= '<option value="' . h($code) . '"' . ($selected === $code ? ' selected' : '') . '>' . h($c[2]) . '</option>';
    }
    return $html;
}

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$csrf   = (string)$_SESSION['csrf_token'];
$planId = isset($_GET['plan_id']) && (int)$_GET['plan_id'] > 0
    ? (int)$_GET['plan_id']
    : (int)($_SESSION['fs_plan_id'] ?? 0);

if ($planId <= 0) {
    header('Location: accounts_dashboard.php');
    exit;
}
$_SESSION['fs_plan_id'] = $planId;

$st = $conn->prepare("
    SELECT ap.plan_id, ae.engagement_title, ae.audit_year, c.company_name
    FROM audit_plans ap
    JOIN audit_engagements ae ON ap.engagement_id = ae.engagement_id
    JOIN clients c            ON ae.client_id = c.client_id
    WHERE ap.plan_id = ? AND COALESCE(ae.is_deleted, 0) = 0 LIMIT 1");
$st->execute([$planId]);
$plan = $st->fetch(PDO::FETCH_ASSOC);
if (!$plan) {
    header('Location: accounts_dashboard.php');
    exit;
}

$client = (string)$plan['company_name'];
$year   = (int)($plan['audit_year'] ?: date('Y'));
$yc     = (string)$year;
$yp     = (string)($year - 1);

$conn->exec("
    CREATE TABLE IF NOT EXISTS fs_custom_notes (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        plan_id INT UNSIGNED NOT NULL,
        note_key VARCHAR(64) NOT NULL,
        note_no INT NOT NULL DEFAULT 25,
        title VARCHAR(200) NOT NULL DEFAULT '',
        linked_caption VARCHAR(32) NOT NULL DEFAULT '',
        narrative TEXT,
        explanation TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_plan_custom_note (plan_id, note_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
try {
    $conn->exec("ALTER TABLE fs_custom_notes ADD COLUMN explanation TEXT AFTER narrative");
} catch (PDOException $e) {
    // Already exists
}

$conn->exec("
    CREATE TABLE IF NOT EXISTS fs_note_custom_rows (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        plan_id INT UNSIGNED NOT NULL,
        note_key VARCHAR(64) NOT NULL,
        account_code VARCHAR(30) NOT NULL DEFAULT '',
        account_name VARCHAR(200) NOT NULL DEFAULT '',
        before_bal DECIMAL(18,2) NOT NULL DEFAULT 0.00,
        adj_debit DECIMAL(18,2) NOT NULL DEFAULT 0.00,
        adj_credit DECIMAL(18,2) NOT NULL DEFAULT 0.00,
        prior_bal DECIMAL(18,2) NOT NULL DEFAULT 0.00,
        remark VARCHAR(255) NOT NULL DEFAULT '',
        sort_order INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$errors = [];
$flash = $_SESSION['fs_notes_flash'] ?? '';
unset($_SESSION['fs_notes_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid security token.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'add_custom_note') {
                $cTitle = mb_substr(trim((string)($_POST['new_note_title'] ?? '')), 0, 200);
                if ($cTitle === '') throw new FsValidation('Please enter a heading for the new note category.');
                $cNo = max(1, (int)($_POST['new_note_no'] ?? 25));
                $cKey = 'CN_' . strtoupper(bin2hex(random_bytes(4)));
                $cCap = (string)($_POST['new_note_caption'] ?? '');
                $conn->prepare('INSERT INTO fs_custom_notes (plan_id, note_key, note_no, title, linked_caption, narrative, explanation) VALUES (?,?,?,?,?,?,?)')
                     ->execute([$planId, $cKey, $cNo, $cTitle, isset(FS_CAPTIONS[$cCap]) ? $cCap : '', (string)($_POST['new_note_narrative'] ?? ''), (string)($_POST['new_note_explanation'] ?? '')]);
                $_SESSION['fs_notes_flash'] = "Added note category \"$cTitle\".";
                header('Location: notes_to_the_accounts.php?plan_id=' . $planId);
                exit;
            }
            if ($action === 'delete_custom_note') {
                $delKey = trim((string)($_POST['note_key'] ?? ''));
                if ($delKey !== '') {
                    $conn->beginTransaction();
                    $conn->prepare('DELETE FROM fs_note_custom_rows WHERE plan_id=? AND note_key=?')->execute([$planId, $delKey]);
                    $conn->prepare('DELETE FROM fs_custom_notes WHERE plan_id=? AND note_key=?')->execute([$planId, $delKey]);
                    $conn->prepare('DELETE FROM fs_notes WHERE plan_id=? AND note_key=?')->execute([$planId, $delKey]);
                    $conn->commit();
                }
                $_SESSION['fs_notes_flash'] = 'Custom note category removed.';
                header('Location: notes_to_the_accounts.php?plan_id=' . $planId);
                exit;
            }
            if ($action === 'save_notes') {
                $conn->beginTransaction();
                $up = $conn->prepare('INSERT INTO fs_notes (plan_id, note_key, title, narrative) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE title=VALUES(title), narrative=VALUES(narrative)');
                $upCustom = $conn->prepare('INSERT INTO fs_custom_notes (plan_id, note_key, note_no, title, linked_caption, narrative, explanation) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE note_no=VALUES(note_no), title=VALUES(title), narrative=VALUES(narrative), explanation=VALUES(explanation)');

                foreach ((array)($_POST['notes'] ?? []) as $key => $nData) {
                    $key = (string)$key;
                    $defNo = (int)(FS_NOTES[$key][0] ?? 25);
                    $defTitle = FS_NOTES[$key][1] ?? 'Note';
                    $noteNo = max(1, (int)($nData['note_no'] ?? $defNo));
                    $title = mb_substr(trim((string)($nData['title'] ?? $defTitle)), 0, 200);
                    $narr  = (string)($nData['narrative'] ?? '');
                    $expl  = (string)($nData['explanation'] ?? '');
                    $up->execute([$planId, $key, $title, $narr]);
                    $upCustom->execute([$planId, $key, $noteNo, $title, '', $narr, $expl]);
                }

                $updRow = $conn->prepare('UPDATE fs_note_custom_rows SET account_code=?, account_name=?, before_bal=?, adj_debit=?, adj_credit=?, prior_bal=?, remark=? WHERE id=? AND plan_id=?');
                $delRow = $conn->prepare('DELETE FROM fs_note_custom_rows WHERE id=? AND plan_id=?');
                foreach ((array)($_POST['note_rows'] ?? []) as $rId => $rData) {
                    $rId = (int)$rId;
                    if (!empty($rData['delete'])) {
                        $delRow->execute([$rId, $planId]);
                        continue;
                    }
                    $updRow->execute([
                        mb_substr(trim((string)($rData['code'] ?? '')), 0, 30),
                        mb_substr(trim((string)($rData['name'] ?? '')), 0, 200),
                        fs_num($rData['before'] ?? 0),
                        fs_num($rData['dr'] ?? 0),
                        fs_num($rData['cr'] ?? 0),
                        fs_num($rData['prior'] ?? 0),
                        mb_substr(trim((string)($rData['remark'] ?? '')), 0, 255),
                        $rId,
                        $planId,
                    ]);
                }

                $insRow = $conn->prepare('INSERT INTO fs_note_custom_rows (plan_id, note_key, account_code, account_name, before_bal, adj_debit, adj_credit, prior_bal, remark, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?)');
                foreach ((array)($_POST['new_note_row'] ?? []) as $nKey => $nrData) {
                    $nKey = (string)$nKey;
                    $code = trim((string)($nrData['code'] ?? ''));
                    $name = trim((string)($nrData['name'] ?? ''));
                    $bef  = fs_num($nrData['before'] ?? 0);
                    $dr   = fs_num($nrData['dr'] ?? 0);
                    $cr   = fs_num($nrData['cr'] ?? 0);
                    $pri  = fs_num($nrData['prior'] ?? 0);
                    $rem  = mb_substr(trim((string)($nrData['remark'] ?? '')), 0, 255);
                    if ($code !== '' || $name !== '' || abs($bef) > 0 || abs($dr) > 0 || abs($cr) > 0 || abs($pri) > 0) {
                        $insRow->execute([$planId, $nKey, mb_substr($code !== '' ? $code : 'N-ROW', 0, 30), mb_substr($name !== '' ? $name : 'Additional Line Item', 0, 200), $bef, $dr, $cr, $pri, $rem, 100]);
                    }
                }

                $conn->commit();
                $_SESSION['fs_notes_flash'] = 'Notes, rows, adjustments, remarks, and explanations saved.';
                header('Location: notes_to_the_accounts.php?plan_id=' . $planId);
                exit;
            }
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            $errors[] = $e instanceof FsValidation ? $e->getMessage() : ('Error saving notes: ' . $e->getMessage());
        }
    }
}

$tbStmt = $conn->prepare('SELECT * FROM fs_tb_lines WHERE plan_id = ? ORDER BY account_code ASC');
$tbStmt->execute([$planId]);
$tbLines = $tbStmt->fetchAll(PDO::FETCH_ASSOC);

$savedNotes = [];
$nStmt = $conn->prepare('SELECT note_key, title, narrative FROM fs_notes WHERE plan_id = ?');
$nStmt->execute([$planId]);
foreach ($nStmt->fetchAll(PDO::FETCH_ASSOC) as $nRow) {
    $savedNotes[(string)$nRow['note_key']] = $nRow;
}

$customNotes = [];
$cnStmt = $conn->prepare('SELECT * FROM fs_custom_notes WHERE plan_id = ? ORDER BY note_no ASC, id ASC');
$cnStmt->execute([$planId]);
foreach ($cnStmt->fetchAll(PDO::FETCH_ASSOC) as $cnRow) {
    $customNotes[(string)$cnRow['note_key']] = $cnRow;
}

$customNoteRows = [];
$crStmt = $conn->prepare('SELECT * FROM fs_note_custom_rows WHERE plan_id = ? ORDER BY sort_order ASC, id ASC');
$crStmt->execute([$planId]);
foreach ($crStmt->fetchAll(PDO::FETCH_ASSOC) as $crRow) {
    $customNoteRows[(string)$crRow['note_key']][] = $crRow;
}

$accByCaption = [];
foreach ($tbLines as $l) {
    $cap = (string)($l['caption_code'] ?? '');
    if (!isset(FS_CAPTIONS[$cap])) continue;
    $sign = FS_CAPTIONS[$cap][3] === 'dr' ? 1.0 : -1.0;
    $cur = $sign * ((float)$l['debit'] - (float)$l['credit']);
    $pri = $sign * ((float)$l['prior_debit'] - (float)$l['prior_credit']);
    $accByCaption[$cap][] = [(string)$l['account_code'], (string)$l['account_name'], $cur, $pri];
}

$pageTitle = 'Notes to the Accounts — ' . $client;
if (is_file($hf = __DIR__ . '/../../includes/header-1.php')) require_once $hf;
if (is_file($sf = __DIR__ . '/../../includes/sidebar-1.php')) require_once $sf;
?>
<style>
.wk-table { font-size: 0.78rem; line-height: 1.25; }
.wk-table th, .wk-table td { padding: 3px 6px; vertical-align: middle; }
.wk-adj-group { background-color: #eef2ff !important; color: #1e3a8a !important; }
.wk-adj-sub { background-color: #f8fafc !important; color: #1e293b !important; font-size: 0.73rem; }
.wk-adj-dr, .wk-adj-cr { background-color: #fafaff; }
.wk-adj-input, .wk-remark-input { border: 0 !important; background: transparent !important; box-shadow: none !important; padding: 2px 5px !important; font-size: 0.75rem !important; min-height: 22px !important; border-radius: 0 !important; }
.wk-adj-input:focus, .wk-remark-input:focus { background: #ffffff !important; outline: 1px solid #2563eb !important; }
.wk-adj-tfoot td { background-color: #f8fafc; }
.print-only { display: none; }
@media print {
    .no-print, .navbar, .sidebar, .app-sidebar, footer, .alert { display: none !important; }
    .print-only { display: inline !important; }
}
</style>

<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
        <div>
            <div class="text-uppercase small fw-bold text-primary"><?= h(FS_FIRM) ?> &middot; Notes to the Accounts</div>
            <h4 class="fw-bold mb-0"><?= h($client) ?> <span class="text-muted fs-6 fw-normal">&mdash; <?= h((string)$plan['engagement_title']) ?> (<?= h($yc) ?>)</span></h4>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="accounts_dashboard.php?plan_id=<?= (int)$planId ?>" class="btn btn-sm btn-outline-secondary">Accounts Dashboard</a>
            <a href="financial_statements.php?plan_id=<?= (int)$planId ?>&tab=fs" class="btn btn-sm btn-outline-primary">Financial Statements</a>
            <a href="accounts_workings.php?plan_id=<?= (int)$planId ?>&tab=fs" class="btn btn-sm btn-outline-dark">Workings</a>
            <button type="button" onclick="window.print()" class="btn btn-sm btn-dark">Print / Save PDF</button>
        </div>
    </div>

    <?php if ($flash !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show py-2 small no-print" role="alert"><?= h($flash) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php foreach ($errors as $eMsg): ?>
        <div class="alert alert-danger py-2 small no-print" role="alert"><?= h($eMsg) ?></div>
    <?php endforeach; ?>

    <div class="card card-body mb-3 no-print">
        <h6 class="fw-bold mb-2">Add Additional Note Category to the Accounts</h6>
        <form method="post" class="row g-2">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="add_custom_note">
            <div class="col-md-2">
                <label class="form-label small mb-1">Note No.</label>
                <input type="number" name="new_note_no" min="1" value="<?= (int)(count(FS_NOTES) + count($customNotes) + 1) ?>" class="form-control form-control-sm">
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1">Note Heading / Category</label>
                <input type="text" name="new_note_title" required placeholder="e.g., Provisions and Contingencies" class="form-control form-control-sm">
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Link Caption (Optional)</label>
                <select name="new_note_caption" class="form-select form-select-sm"><?= fs_caption_options('') ?></select>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-sm btn-primary w-100">+ Add Note Category</button>
            </div>
            <div class="col-md-6">
                <label class="form-label small mb-1">Narrative / Disclosure Text</label>
                <textarea name="new_note_narrative" rows="2" class="form-control form-control-sm"></textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label small mb-1">Explanation Beneath Classification</label>
                <textarea name="new_note_explanation" rows="2" class="form-control form-control-sm"></textarea>
            </div>
        </form>
    </div>

    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
        <input type="hidden" name="action" value="save_notes">
        <div class="d-flex justify-content-between align-items-center mb-2 no-print">
            <span class="small text-muted">Add, edit, or delete rows, descriptions, amounts, remarks, custom note categories, and explanations beneath each classification.</span>
            <button type="submit" class="btn btn-sm btn-success">Save All Notes &amp; Rows</button>
        </div>

        <?php
        $allNotes = [];
        foreach (FS_NOTES as $nKey => $def) {
            $allNotes[$nKey] = [
                'no'          => (int)($customNotes[$nKey]['note_no'] ?? $def[0]),
                'title'       => $savedNotes[$nKey]['title'] ?? $def[1],
                'narrative'   => $savedNotes[$nKey]['narrative'] ?? str_replace('{client}', $client, $def[3]),
                'explanation' => $customNotes[$nKey]['explanation'] ?? '',
                'captions'    => $def[2],
            ];
        }
        foreach ($customNotes as $cKey => $cn) {
            if (isset($allNotes[$cKey])) continue;
            $allNotes[$cKey] = [
                'no'          => (int)($cn['note_no'] ?? 25),
                'title'       => $savedNotes[$cKey]['title'] ?? $cn['title'],
                'narrative'   => $savedNotes[$cKey]['narrative'] ?? ($cn['narrative'] ?? ''),
                'explanation' => $cn['explanation'] ?? '',
                'captions'    => !empty($cn['linked_caption']) ? [(string)$cn['linked_caption']] : [],
            ];
        }
        uasort($allNotes, static fn(array $a, array $b): int => $a['no'] <=> $b['no']);

        foreach ($allNotes as $key => $nItem):
            $rows = [];
            foreach ($nItem['captions'] as $cap) {
                foreach ($accByCaption[$cap] ?? [] as [$code, $name, $cur, $pri]) {
                    $rows[] = ['code' => $code, 'name' => $name, 'before' => $cur, 'dr' => 0.0, 'cr' => 0.0, 'prior' => $pri, 'remark' => '', 'sign' => 1.0];
                }
            }
            foreach ($customNoteRows[$key] ?? [] as $cRow) {
                $rows[] = ['id' => (int)$cRow['id'], 'code' => (string)$cRow['account_code'], 'name' => (string)$cRow['account_name'], 'before' => (float)$cRow['before_bal'], 'dr' => (float)$cRow['adj_debit'], 'cr' => (float)$cRow['adj_credit'], 'prior' => (float)$cRow['prior_bal'], 'remark' => (string)$cRow['remark'], 'sign' => 1.0];
            }
            $subDr = array_sum(array_column($rows, 'dr'));
            $subCr = array_sum(array_column($rows, 'cr'));
            $diff = round($subDr - $subCr, 2);
            $hasAdj = (abs($subDr) >= 0.005 || abs($subCr) >= 0.005);
            $balanced = abs($diff) < 0.005;
        ?>
            <div class="card card-body mb-3 fs-note">
                <div class="row g-2 mb-2 no-print">
                    <div class="col-md-2"><input type="number" name="notes[<?= h($key) ?>][note_no]" value="<?= (int)$nItem['no'] ?>" class="form-control form-control-sm"></div>
                    <div class="col-md-10"><input type="text" name="notes[<?= h($key) ?>][title]" value="<?= h((string)$nItem['title']) ?>" class="form-control form-control-sm fw-bold"></div>
                    <div class="col-12"><textarea name="notes[<?= h($key) ?>][narrative]" rows="2" class="form-control form-control-sm"><?= h((string)$nItem['narrative']) ?></textarea></div>
                </div>
                <h6 class="fw-bold"><?= (int)$nItem['no'] ?>. <?= h((string)$nItem['title']) ?></h6>
                <?php if (trim((string)$nItem['narrative']) !== ''): ?>
                    <p class="small" style="white-space:pre-line"><?= h((string)$nItem['narrative']) ?></p>
                <?php endif; ?>

                <table class="table table-sm table-bordered small wk-table mb-1">
                    <thead class="table-light">
                        <tr>
                            <th rowspan="2" class="align-bottom">Account / Description</th>
                            <th rowspan="2" class="align-bottom text-end" style="width:105px">Balance before<br>adjustments</th>
                            <th colspan="2" class="text-center wk-adj-group" style="width:184px">adjustments</th>
                            <th rowspan="2" class="align-bottom text-end" style="width:110px">adjusted<br>balance (<?= h($yc) ?>)</th>
                            <th rowspan="2" class="align-bottom text-end" style="width:105px"><?= h($yp) ?></th>
                            <th rowspan="2" class="align-bottom" style="width:140px">Remark</th>
                            <th rowspan="2" class="align-bottom text-center no-print" style="width:42px">Del</th>
                        </tr>
                        <tr>
                            <th class="text-end wk-adj-sub" style="width:92px">Debit</th>
                            <th class="text-end wk-adj-sub" style="width:92px">credit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r):
                            $adjBal = (float)$r['before'] + ((float)$r['dr'] - (float)$r['cr']);
                            $rId = (int)($r['id'] ?? 0);
                            $label = trim((string)$r['code'] . ' ' . (string)$r['name']);
                        ?>
                            <tr data-sign="1">
                                <?php if ($rId > 0): ?>
                                    <td class="p-0"><div class="d-flex gap-1 no-print"><input type="text" name="note_rows[<?= $rId ?>][code]" value="<?= h((string)$r['code']) ?>" class="form-control form-control-sm wk-remark-input" style="width:70px"><input type="text" name="note_rows[<?= $rId ?>][name]" value="<?= h((string)$r['name']) ?>" class="form-control form-control-sm wk-remark-input"></div><span class="print-only px-1"><?= h($label) ?></span></td>
                                    <td class="text-end p-0"><input type="text" name="note_rows[<?= $rId ?>][before]" value="<?= h(number_format((float)$r['before'], 2, '.', '')) ?>" class="form-control form-control-sm text-end wk-adj-input no-print" data-note-before="1"><span class="print-only px-1"><?= h(fs_n((float)$r['before'])) ?></span></td>
                                    <td class="text-end wk-adj-dr p-0"><input type="text" name="note_rows[<?= $rId ?>][dr]" value="<?= h(number_format((float)$r['dr'], 2, '.', '')) ?>" class="form-control form-control-sm text-end wk-adj-input no-print" data-adj-type="dr"><span class="print-only px-1"><?= h(fs_n((float)$r['dr'])) ?></span></td>
                                    <td class="text-end wk-adj-cr p-0"><input type="text" name="note_rows[<?= $rId ?>][cr]" value="<?= h(number_format((float)$r['cr'], 2, '.', '')) ?>" class="form-control form-control-sm text-end wk-adj-input no-print" data-adj-type="cr"><span class="print-only px-1"><?= h(fs_n((float)$r['cr'])) ?></span></td>
                                    <td class="text-end fw-semibold"><span class="wk-adj-bal"><?= h(fs_n($adjBal)) ?></span></td>
                                    <td class="text-end p-0"><input type="text" name="note_rows[<?= $rId ?>][prior]" value="<?= h(number_format((float)$r['prior'], 2, '.', '')) ?>" class="form-control form-control-sm text-end wk-adj-input no-print"><span class="print-only px-1"><?= h(fs_n((float)$r['prior'])) ?></span></td>
                                    <td class="p-0"><input type="text" name="note_rows[<?= $rId ?>][remark]" value="<?= h((string)$r['remark']) ?>" class="form-control form-control-sm wk-remark-input no-print"><span class="print-only px-1"><?= h((string)$r['remark']) ?></span></td>
                                    <td class="text-center no-print"><input type="checkbox" name="note_rows[<?= $rId ?>][delete]" value="1" class="form-check-input"></td>
                                <?php else: ?>
                                    <td><?= h($label) ?></td>
                                    <td class="text-end" data-before="<?= h((string)$r['before']) ?>"><?= h(fs_n((float)$r['before'])) ?></td>
                                    <td class="text-end wk-adj-dr"><?= h(fs_n((float)$r['dr'])) ?></td>
                                    <td class="text-end wk-adj-cr"><?= h(fs_n((float)$r['cr'])) ?></td>
                                    <td class="text-end fw-semibold"><span class="wk-adj-bal"><?= h(fs_n($adjBal)) ?></span></td>
                                    <td class="text-end"><?= h(fs_n((float)$r['prior'])) ?></td>
                                    <td><?= h((string)$r['remark']) ?></td>
                                    <td class="no-print"></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="table-info no-print">
                            <td class="p-0"><div class="d-flex gap-1"><input type="text" name="new_note_row[<?= h($key) ?>][code]" placeholder="Code" class="form-control form-control-sm wk-remark-input" style="width:70px"><input type="text" name="new_note_row[<?= h($key) ?>][name]" placeholder="Add new row description..." class="form-control form-control-sm wk-remark-input"></div></td>
                            <td class="p-0"><input type="text" name="new_note_row[<?= h($key) ?>][before]" value="0.00" class="form-control form-control-sm text-end wk-adj-input"></td>
                            <td class="p-0 wk-adj-dr"><input type="text" name="new_note_row[<?= h($key) ?>][dr]" value="0.00" class="form-control form-control-sm text-end wk-adj-input"></td>
                            <td class="p-0 wk-adj-cr"><input type="text" name="new_note_row[<?= h($key) ?>][cr]" value="0.00" class="form-control form-control-sm text-end wk-adj-input"></td>
                            <td class="text-end small text-muted">Auto</td>
                            <td class="p-0"><input type="text" name="new_note_row[<?= h($key) ?>][prior]" value="0.00" class="form-control form-control-sm text-end wk-adj-input"></td>
                            <td class="p-0"><input type="text" name="new_note_row[<?= h($key) ?>][remark]" placeholder="Remark..." class="form-control form-control-sm wk-remark-input"></td>
                            <td class="text-center small text-muted">+Row</td>
                        </tr>
                    </tbody>
                    <tfoot class="wk-adj-tfoot">
                        <tr class="fw-semibold">
                            <td>Subtotal Adjustments</td><td></td>
                            <td class="text-end wk-adj-dr"><span data-adj-sum="sub_dr"><?= h(fs_n($subDr)) ?></span></td>
                            <td class="text-end wk-adj-cr"><span data-adj-sum="sub_cr"><?= h(fs_n($subCr)) ?></span></td>
                            <td></td><td></td>
                            <td><span class="small text-muted" data-adj-sum="sub_status"><?= $hasAdj ? ($balanced ? 'Balanced' : 'Diff: ' . h(fs_n(abs($diff)))) : '-' ?></span></td>
                            <td class="no-print"></td>
                        </tr>
                        <tr class="fw-bold">
                            <td>Total Adjustments</td><td></td>
                            <td class="text-end wk-adj-dr"><span data-adj-sum="tot_dr"><?= h(fs_n($subDr)) ?></span></td>
                            <td class="text-end wk-adj-cr"><span data-adj-sum="tot_cr"><?= h(fs_n($subCr)) ?></span></td>
                            <td></td><td></td>
                            <td><span class="small <?= ($hasAdj && !$balanced) ? 'text-danger fw-bold' : 'text-success' ?>" data-adj-sum="tot_status"><?= ($hasAdj && !$balanced) ? h('Warning: ' . ($diff > 0 ? 'Debit higher by ' : 'Credit higher by ') . fs_n(abs($diff))) : ($hasAdj ? 'In balance' : '-') ?></span></td>
                            <td class="no-print"></td>
                        </tr>
                    </tfoot>
                </table>
                <div class="alert alert-warning py-1 px-2 mt-1 mb-0 small fw-semibold <?= ($hasAdj && !$balanced) ? '' : 'd-none' ?>" role="alert" data-adj-warning>
                    <i class="bi bi-exclamation-triangle-fill me-1"></i><span data-adj-warning-text><?= ($hasAdj && !$balanced) ? h('Warning: Adjustments are not in balance by ' . fs_n(abs($diff)) . ' (' . ($diff > 0 ? 'Debit exceeds Credit' : 'Credit exceeds Debit') . ').') : '' ?></span>
                </div>

                <div class="mt-2 p-2 bg-light rounded border small">
                    <div class="fw-semibold text-secondary mb-1">Explanation beneath note classification:</div>
                    <textarea name="notes[<?= h($key) ?>][explanation]" rows="2" placeholder="Enter explanation beneath this note classification..." class="form-control form-control-sm no-print"><?= h((string)$nItem['explanation']) ?></textarea>
                    <div class="print-only" style="white-space:pre-line"><?= h((string)$nItem['explanation'] !== '' ? (string)$nItem['explanation'] : '—') ?></div>
                </div>
            </div>
        <?php endforeach; ?>

        <?php if ($customNotes !== []): ?>
            <div class="card card-body mt-3 no-print">
                <h6 class="fw-bold small mb-2">Custom Note Categories</h6>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach ($customNotes as $cKey => $cn): ?>
                        <div class="border rounded px-2 py-1 small d-flex align-items-center gap-2">
                            <span><strong>Note <?= (int)$cn['note_no'] ?>:</strong> <?= h($cn['title']) ?></span>
                            <button type="submit" name="action" value="delete_custom_note"
                                    onclick="this.form.note_key.value='<?= h($cKey) ?>'; return confirm('Delete custom note &quot;<?= h($cn['title']) ?>&quot;?');"
                                    class="btn btn-sm btn-outline-danger py-0 px-1">Delete</button>
                        </div>
                    <?php endforeach; ?>
                    <input type="hidden" name="note_key" value="">
                </div>
            </div>
        <?php endif; ?>
    </form>
</div>

<script>
(function () {
    function parseNum(v) {
        if (typeof v === 'number') return isFinite(v) ? v : 0;
        var s = String(v ?? '').trim();
        var neg = s.startsWith('(') && s.endsWith(')');
        s = s.replace(/[, \t\r\n()]/g, '');
        if (s === '' || isNaN(Number(s))) return 0;
        var n = Number(s);
        return neg ? -n : n;
    }
    function fmtNum(n) {
        if (Math.abs(n) < 0.005) return '-';
        var f = Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return n < 0 ? '(' + f + ')' : f;
    }
    function recalcNoteTable(tblEl) {
        var sumDr = 0, sumCr = 0;
        tblEl.querySelectorAll('tbody tr').forEach(function (tr) {
            var drInput = tr.querySelector('input[data-adj-type="dr"]');
            var crInput = tr.querySelector('input[data-adj-type="cr"]');
            var drVal = drInput ? parseNum(drInput.value) : 0;
            var crVal = crInput ? parseNum(crInput.value) : 0;
            sumDr += drVal; sumCr += crVal;
            var balSpan = tr.querySelector('.wk-adj-bal');
            if (balSpan) {
                var befInput = tr.querySelector('input[data-note-before="1"]');
                var befCell = tr.querySelector('td[data-before]');
                var befVal = befInput ? parseNum(befInput.value) : (befCell ? parseNum(befCell.dataset.before) : 0);
                var adjBal = befVal + (drVal - crVal);
                balSpan.textContent = fmtNum(adjBal);
            }
        });
        var hasAdj = (Math.abs(sumDr) >= 0.005 || Math.abs(sumCr) >= 0.005);
        var diff = Number((sumDr - sumCr).toFixed(2));
        var balanced = Math.abs(diff) < 0.005;
        tblEl.querySelectorAll('[data-adj-sum="sub_dr"], [data-adj-sum="tot_dr"]').forEach(function (el) { el.textContent = fmtNum(sumDr); });
        tblEl.querySelectorAll('[data-adj-sum="sub_cr"], [data-adj-sum="tot_cr"]').forEach(function (el) { el.textContent = fmtNum(sumCr); });
        tblEl.querySelectorAll('[data-adj-sum="sub_status"]').forEach(function (el) { el.textContent = hasAdj ? (balanced ? 'Balanced' : 'Diff: ' + fmtNum(Math.abs(diff))) : '-'; });
        tblEl.querySelectorAll('[data-adj-sum="tot_status"]').forEach(function (el) {
            el.classList.remove('text-danger', 'text-success', 'fw-bold');
            if (!hasAdj) { el.textContent = '-'; }
            else if (balanced) { el.textContent = 'In balance'; el.classList.add('text-success'); }
            else { el.textContent = 'Warning: ' + (diff > 0 ? 'Debit higher by ' : 'Credit higher by ') + fmtNum(Math.abs(diff)); el.classList.add('text-danger', 'fw-bold'); }
        });
        var warnBox = tblEl.nextElementSibling;
        if (warnBox && warnBox.hasAttribute('data-adj-warning')) {
            var warnTextEl = warnBox.querySelector('[data-adj-warning-text]');
            if (hasAdj && !balanced) {
                if (warnTextEl) warnTextEl.textContent = 'Warning: Adjustments are not in balance by ' + fmtNum(Math.abs(diff)) + ' (' + (diff > 0 ? 'Debit exceeds Credit' : 'Credit exceeds Debit') + ').';
                warnBox.classList.remove('d-none');
            } else {
                if (warnTextEl) warnTextEl.textContent = '';
                warnBox.classList.add('d-none');
            }
        }
    }
    document.querySelectorAll('.fs-note table.wk-table').forEach(function (tblEl) {
        recalcNoteTable(tblEl);
        tblEl.addEventListener('input', function () { recalcNoteTable(tblEl); });
        tblEl.addEventListener('change', function () { recalcNoteTable(tblEl); });
    });
})();
</script>
<?php
if (is_file($ft = __DIR__ . '/../../includes/footer-1.php')) require_once $ft;