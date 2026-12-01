<?php
declare(strict_types=1);

/**
 * ============================================================================
 * HAB IT Solutions
 * Financial Statements Builder
 * ----------------------------------------------------------------------------
 * General Ledger / Trial Balance  ->  Audit adjustments  ->  Mapping to FS
 * captions  ->  Statement of Financial Position, Profit or Loss, Cash Flows
 * (indirect method) and editable Notes & Disclosures, plus a print pack.
 *
 * @package   Financial_Statements
 * @author    HAB IT Solutions (Developer)
 * @copyright Copyright (c) HAB IT Solutions. All rights reserved.
 *
 * Requires: financial_statements_schema.sql
 * ============================================================================
 */

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/* -------------------------------------------------------------------------
 * Configuration
 * ---------------------------------------------------------------------- */
const FS_FIRM          = 'HAB IT Solutions';
const FS_CURRENCY      = 'ETB';
const FS_YEAR_END      = '12-31';           // month-day of reporting date
const FS_MAX_UPLOAD    = 5 * 1024 * 1024;
const FS_SCORECARD_URL = '../audit_performance_monitoring/engagement_monitoring.php';
const FS_DASHBOARD_URL = '../audit_performance_monitoring/monitoring_dashboard.php';
const FS_SELF_FILE     = 'financial_statement.php';

/** code => [statement, section, label, nature (dr|cr), cash-flow class] */
const FS_CAPTIONS = [
    'PPE'       => ['BS', 'NCA', 'Property, plant and equipment',     'dr', 'investing'],
    'INTANG'    => ['BS', 'NCA', 'Intangible assets',                 'dr', 'investing'],
    'INV_NC'    => ['BS', 'NCA', 'Other non-current assets',          'dr', 'investing'],
    'INVENT'    => ['BS', 'CA',  'Inventories',                       'dr', 'wc'],
    'TRADE_REC' => ['BS', 'CA',  'Trade receivables',                 'dr', 'wc'],
    'OTH_REC'   => ['BS', 'CA',  'Prepayments and other receivables', 'dr', 'wc'],
    'CASH'      => ['BS', 'CA',  'Cash and cash equivalents',         'dr', 'cash'],
    'SHARE_CAP' => ['BS', 'EQ',  'Share capital',                     'cr', 'financing'],
    'RESERVES'  => ['BS', 'EQ',  'Reserves',                          'cr', 'financing'],
    'RET_EARN'  => ['BS', 'EQ',  'Retained earnings',                 'cr', 're'],
    'LT_BORROW' => ['BS', 'NCL', 'Long-term borrowings',              'cr', 'financing'],
    'OTH_NCL'   => ['BS', 'NCL', 'Other non-current liabilities',     'cr', 'financing'],
    'TRADE_PAY' => ['BS', 'CL',  'Trade payables',                    'cr', 'wc'],
    'OTH_PAY'   => ['BS', 'CL',  'Accruals and other payables',       'cr', 'wc'],
    'TAX_PAY'   => ['BS', 'CL',  'Income tax payable',                'cr', 'wc'],
    'ST_BORROW' => ['BS', 'CL',  'Short-term borrowings',             'cr', 'financing'],
    'REVENUE'   => ['PL', 'PL',  'Revenue',                           'cr', ''],
    'COGS'      => ['PL', 'PL',  'Cost of sales',                     'dr', ''],
    'OTHER_INC' => ['PL', 'PL',  'Other income',                      'cr', ''],
    'SELL_EXP'  => ['PL', 'PL',  'Selling and distribution expenses', 'dr', ''],
    'ADMIN_EXP' => ['PL', 'PL',  'Administrative expenses',           'dr', ''],
    'DEPREC'    => ['PL', 'PL',  'Depreciation and amortisation',     'dr', 'noncash'],
    'OTHER_EXP' => ['PL', 'PL',  'Other expenses',                    'dr', ''],
    'FIN_COST'  => ['PL', 'PL',  'Finance costs',                     'dr', ''],
    'TAX_EXP'   => ['PL', 'PL',  'Income tax expense',                'dr', ''],
];

const FS_SECTIONS = [
    'NCA' => 'Non-current assets',
    'CA'  => 'Current assets',
    'EQ'  => 'Equity',
    'NCL' => 'Non-current liabilities',
    'CL'  => 'Current liabilities',
];

/** note_key => [number, title, linked captions, default narrative] */
const FS_NOTES = [
    'ENTITY'   => [1,  'Reporting entity', [], '{client} (the “Company”) is incorporated and domiciled in Ethiopia. The principal activities of the Company are [to be completed]. These financial statements are presented in ' . FS_CURRENCY . '.'],
    'BASIS'    => [2,  'Basis of preparation', [], 'The financial statements have been prepared in accordance with International Financial Reporting Standards (IFRS) as issued by the IASB [or IFRS for SMEs – select as applicable] and the requirements of the Commercial Code of Ethiopia. They are prepared under the historical cost convention and on the going concern basis.'],
    'POLICIES' => [3,  'Significant accounting policies', [], "Property, plant and equipment are stated at cost less accumulated depreciation and impairment. Depreciation is charged on a straight-line basis over estimated useful lives.\n\nInventories are measured at the lower of cost and net realisable value.\n\nFinancial assets and liabilities are recognised when the Company becomes party to the contractual provisions of the instrument. Trade receivables are stated net of expected credit losses.\n\nRevenue is recognised when control of goods or services transfers to the customer, at the amount of consideration to which the Company expects to be entitled.\n\nIncome tax comprises current and deferred tax and is recognised in profit or loss except to the extent it relates to items recognised in equity."],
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
    'RELATED'  => [20, 'Related party transactions', [], 'Related parties include shareholders, directors and key management personnel. Transactions with related parties during the year: [to be completed]. Key management compensation: [to be completed]. Balances outstanding at year end: [to be completed].'],
    'CONTING'  => [21, 'Contingent liabilities and commitments', [], 'At the reporting date there were no contingent liabilities or capital commitments [confirm against legal confirmations and management representation].'],
    'GOING'    => [22, 'Going concern', [], 'Management has assessed the Company’s ability to continue as a going concern for at least twelve months from the reporting date and is satisfied that the Company has adequate resources to continue in operational existence. [Update following ISA 570 assessment.]'],
    'SUBSEQ'   => [23, 'Events after the reporting period', [], 'No material events have occurred between the reporting date and the date of approval of these financial statements that require adjustment or disclosure [confirm against ISA 560 procedures].'],
];

/** Keyword heuristics for auto-mapping (first match wins). Always review. */
const FS_AUTOMAP = [
    ['/accumulated\s+(dep|amort)/i', 'PPE'],
    ['/income\s+tax\s+(expense|charge)|tax\s+expense/i', 'TAX_EXP'],
    ['/income\s+tax|tax\s+pay|corporate\s+tax/i', 'TAX_PAY'],
    ['/depreciation|amortis|amortiz/i', 'DEPREC'],
    ['/interest\s+(expense|paid)|finance\s+cost|bank\s+charge/i', 'FIN_COST'],
    ['/other\s+income|interest\s+income|dividend\s+income|rental\s+income|gain\s+on/i', 'OTHER_INC'],
    ['/cost\s+of\s+(sales|goods|services)|purchases|direct\s+cost/i', 'COGS'],
    ['/revenue|sales|turnover|service\s+income|fee\s+income/i', 'REVENUE'],
    ['/selling|distribution|marketing|advertis/i', 'SELL_EXP'],
    ['/cash|bank|petty/i', 'CASH'],
    ['/trade\s+rec|accounts\s+rec|debtor/i', 'TRADE_REC'],
    ['/prepay|other\s+rec|advance|deposit|staff\s+loan|vat\s+rec|withholding\s+rec/i', 'OTH_REC'],
    ['/inventor|stock|raw\s+material|finished\s+goods/i', 'INVENT'],
    ['/intangible|software|goodwill|licen/i', 'INTANG'],
    ['/property|plant|equipment|vehicle|building|furniture|land|machinery|computer/i', 'PPE'],
    ['/share\s+capital|paid.?up/i', 'SHARE_CAP'],
    ['/retained|accumulated\s+(profit|loss)/i', 'RET_EARN'],
    ['/reserve/i', 'RESERVES'],
    ['/long.?term\s+(loan|borrow)|term\s+loan|bank\s+loan/i', 'LT_BORROW'],
    ['/overdraft|short.?term\s+(loan|borrow)/i', 'ST_BORROW'],
    ['/trade\s+pay|accounts\s+pay|creditor|supplier/i', 'TRADE_PAY'],
    ['/accru|payable|vat\s+pay|withholding|payroll|provision/i', 'OTH_PAY'],
    ['/salar|rent|admin|office|utilit|insurance|audit\s+fee|professional|telephone|repair|stationery|travel|expense/i', 'ADMIN_EXP'],
];

const FS_TABS = [
    'tb'    => 'Trial Balance & Mapping',
    'gl'    => 'General Ledger',
    'adj'   => 'Audit Adjustments',
    'fs'    => 'Financial Statements',
    'notes' => 'Notes & Disclosures',
    'pack'  => 'Print Pack',
];

/* -------------------------------------------------------------------------
 * Helpers
 * ---------------------------------------------------------------------- */
if (!function_exists('h')) {
    function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
}

final class FsValidation extends RuntimeException {}

/** Accounting number format: negatives in brackets, zero as dash. */
function fs_n(float $n): string
{
    if (abs($n) < 0.005) return '-';
    $s = number_format(abs($n), 2);
    return $n < 0 ? "($s)" : $s;
}

/** Tolerant numeric parse ("1,234.50", " 12 ", "(500)"). */
function fs_num($v): float
{
    $s = trim((string)$v);
    $neg = str_starts_with($s, '(') && str_ends_with($s, ')');
    $s = str_replace([',', ' ', '(', ')'], '', $s);
    if ($s === '' || !is_numeric($s)) return 0.0;
    $f = (float)$s;
    return $neg ? -$f : $f;
}

function fs_caption_label(string $code): string
{
    return FS_CAPTIONS[$code][2] ?? $code;
}

/** Note number shown against a caption in the statements. */
function fs_note_ref(string $caption): string
{
    foreach (FS_NOTES as $n) {
        if (in_array($caption, $n[2], true)) return (string)$n[0];
    }
    return '';
}

function fs_caption_options(?string $selected): string
{
    $groups = ['BS' => 'Statement of Financial Position', 'PL' => 'Profit or Loss'];
    $html = '<option value="">— Unmapped —</option>';
    foreach ($groups as $stmt => $label) {
        $html .= '<optgroup label="' . h($label) . '">';
        foreach (FS_CAPTIONS as $code => $c) {
            if ($c[0] !== $stmt) continue;
            $html .= '<option value="' . h($code) . '"' . ($selected === $code ? ' selected' : '') . '>' . h($c[2]) . '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html;
}

function fs_automap(string $name): string
{
    foreach (FS_AUTOMAP as [$pattern, $code]) {
        if (preg_match($pattern, $name)) return $code;
    }
    return '';
}

/** Read an uploaded CSV into an array of rows. */
function fs_read_csv(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new FsValidation('Please choose a CSV file to upload.');
    }
    if ($f['size'] > FS_MAX_UPLOAD) {
        throw new FsValidation('The file is larger than 5 MB.');
    }
    if (strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'csv') {
        throw new FsValidation('Only .csv files are accepted.');
    }

    $rows = [];
    $fh = fopen($f['tmp_name'], 'r');
    if ($fh === false) throw new FsValidation('Unable to read the uploaded file.');
    while (($r = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
        if ($r === [null] || $r === []) continue;
        $rows[] = $r;
    }
    fclose($fh);
    if ($rows) $rows[0][0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$rows[0][0]);
    return $rows;
}

/* -------------------------------------------------------------------------
 * Calculation engine
 * ---------------------------------------------------------------------- */
function fs_compute(array $lines, array $adjNet, bool $adjusted, array $stmtAdjOverrides = []): array
{
    $c = [
        'bef' => [],
        'dr'  => [],
        'cr'  => [],
        'cur' => [],
        'pri' => [],
    ];
    $acc = [];
    $unmapped = ['count' => 0, 'cur' => 0.0, 'pri' => 0.0];
    $tbDiff = ['cur' => 0.0, 'pri' => 0.0];

    foreach ($lines as $l) {
        $code = (string)$l['account_code'];
        $bef = (float)$l['debit'] - (float)$l['credit'];
        $netAccAdj = $adjNet[$code] ?? 0.0;
        $cur = $bef + ($adjusted ? $netAccAdj : 0.0);
        $pri = (float)$l['prior_debit'] - (float)$l['prior_credit'];

        $tbDiff['cur'] += $cur;
        $tbDiff['pri'] += $pri;

        $cap = (string)($l['caption_code'] ?? '');
        if (!isset(FS_CAPTIONS[$cap])) {
            $unmapped['count']++;
            $unmapped['cur'] += $cur;
            $unmapped['pri'] += $pri;
            continue;
        }
        $sign = FS_CAPTIONS[$cap][3] === 'dr' ? 1.0 : -1.0;
        $c['bef'][$cap] = ($c['bef'][$cap] ?? 0.0) + $sign * $bef;
        if ($netAccAdj > 0) {
            $c['dr'][$cap] = ($c['dr'][$cap] ?? 0.0) + $netAccAdj;
        } elseif ($netAccAdj < 0) {
            $c['cr'][$cap] = ($c['cr'][$cap] ?? 0.0) + abs($netAccAdj);
        }
        $c['cur'][$cap] = ($c['cur'][$cap] ?? 0.0) + $sign * $cur;
        $c['pri'][$cap] = ($c['pri'][$cap] ?? 0.0) + $sign * $pri;
        $acc[$cap][] = [$code, $l['account_name'], $sign * $cur, $sign * $pri];
    }

    foreach (FS_CAPTIONS as $code => $cDef) {
        $sign = $cDef[3] === 'dr' ? 1.0 : -1.0;
        $ovDr = (float)($stmtAdjOverrides[$code]['adj_debit'] ?? 0.0);
        $ovCr = (float)($stmtAdjOverrides[$code]['adj_credit'] ?? 0.0);
        if (abs($ovDr) > 0 || abs($ovCr) > 0) {
            $c['dr'][$code] = ($c['dr'][$code] ?? 0.0) + $ovDr;
            $c['cr'][$code] = ($c['cr'][$code] ?? 0.0) + $ovCr;
            $ovSigned = $sign * ($ovDr - $ovCr);
            $c['cur'][$code] = ($c['cur'][$code] ?? 0.0) + ($adjusted ? $ovSigned : 0.0);
            $acc[$code][] = ['ADJ', $cDef[2] . ' (Inline Adj.)', $ovSigned, 0.0];
        }
    }

    $fs = [
        'c'        => $c,
        'acc'      => $acc,
        'unmapped' => $unmapped,
        'tbdiff'   => $tbDiff,
        'profit'   => ['bef' => 0.0, 'cur' => 0.0, 'pri' => 0.0],
    ];

    foreach (['bef', 'cur', 'pri'] as $y) {
        $v = static fn(string $k): float => (float)($fs['c'][$y][$k] ?? 0.0);
        $profit = $v('REVENUE') - $v('COGS') + $v('OTHER_INC') - $v('SELL_EXP') - $v('ADMIN_EXP')
                - $v('DEPREC') - $v('OTHER_EXP') - $v('FIN_COST') - $v('TAX_EXP');
        $fs['profit'][$y] = $profit;
        $fs['c'][$y]['RET_EARN'] = $v('RET_EARN') + $profit;
        if ($y !== 'bef') {
            $fs['acc']['RET_EARN'][] = ['', 'Profit / (loss) for the year (' . ($y === 'cur' ? 'current' : 'prior') . ')', $y === 'cur' ? $profit : 0.0, $y === 'pri' ? $profit : 0.0];
        }
    }
    return $fs;
}

function fs_v(array $fs, string $code, string $y): float
{
    return (float)($fs['c'][$y][$code] ?? 0.0);
}

function fs_section(array $fs, string $section, string $y): float
{
    $t = 0.0;
    foreach (FS_CAPTIONS as $code => $c) {
        if ($c[1] === $section) $t += fs_v($fs, $code, $y);
    }
    return $t;
}

/** Indirect-method cash flow derived from balance sheet movements. */
function fs_cashflow(array $fs): array
{
    $delta = static fn(string $k): float => fs_v($fs, $k, 'cur') - fs_v($fs, $k, 'pri');
    $profit = $fs['profit']['cur'];
    $dep = fs_v($fs, 'DEPREC', 'cur');

    $op = [['Profit for the year', $profit], ['Depreciation and amortisation', $dep]];
    $wcTotal = 0.0;
    foreach (FS_CAPTIONS as $code => $c) {
        if ($c[4] !== 'wc') continue;
        $eff = $c[3] === 'dr' ? -$delta($code) : $delta($code);
        $label = ($c[3] === 'dr' ? '(Increase)/decrease in ' : 'Increase/(decrease) in ') . strtolower($c[2]);
        $op[] = [$label, $eff];
        $wcTotal += $eff;
    }
    $cfo = $profit + $dep + $wcTotal;

    $invDelta = 0.0;
    foreach (FS_CAPTIONS as $code => $c) {
        if ($c[4] === 'investing') $invDelta += $delta($code);
    }
    $inv = [['Net acquisition of non-current assets (movement + depreciation)', -($invDelta + $dep)]];
    $cfi = -($invDelta + $dep);

    $fin = [
        ['Proceeds from / (repayment of) borrowings', $delta('LT_BORROW') + $delta('ST_BORROW')],
        ['Movement in other non-current liabilities', $delta('OTH_NCL')],
        ['Movement in share capital and reserves',    $delta('SHARE_CAP') + $delta('RESERVES')],
        ['Dividends paid and other equity movements', $delta('RET_EARN') - $profit],
    ];
    $cff = array_sum(array_column($fin, 1));

    $net = $cfo + $cfi + $cff;
    $open = fs_v($fs, 'CASH', 'pri');
    $close = fs_v($fs, 'CASH', 'cur');
    return compact('op', 'cfo', 'inv', 'cfi', 'fin', 'cff', 'net', 'open', 'close') + ['diff' => $net - ($close - $open)];
}

/* -------------------------------------------------------------------------
 * Rendering helpers (with Before Adj, Debit/Credit Adj, Adjusted Balance,
 * Prior Year, Remark, Subtotal & Total Adj sums, Out-of-Balance Warning,
 * Note Explanations & Custom Note/Row CRUD)
 * ---------------------------------------------------------------------- */
function fs_remark_of(array $stmtAdjOverrides, string $code): string
{
    return (string)($stmtAdjOverrides[$code]['remark'] ?? '');
}

function fs_wk_stmt_open(string $client, string $title, string $dateLine, string $yc, string $yp, string $pageKey): void
{
    echo '<div class="fs-statement mb-4" data-stmt-page="' . h($pageKey) . '"><div class="text-center mb-2">';
    echo '<div class="fw-bold">' . h($client) . '</div><div class="fw-bold">' . h($title) . '</div>';
    echo '<div class="small text-muted">' . h($dateLine) . '</div></div>';
    echo '<table class="table table-sm align-middle mb-0 wk-table"><thead class="table-light"><tr>';
    echo '<th rowspan="2" class="align-bottom">Line Item</th>';
    echo '<th rowspan="2" class="align-bottom text-center" style="width:52px">Note</th>';
    echo '<th rowspan="2" class="align-bottom text-end" style="width:112px">Balance before<br>adjustments</th>';
    echo '<th colspan="2" class="text-center wk-adj-group" style="width:196px">adjustments</th>';
    echo '<th rowspan="2" class="align-bottom text-end" style="width:118px">adjusted<br>balance (' . h($yc) . ')<br><small>' . FS_CURRENCY . '</small></th>';
    echo '<th rowspan="2" class="align-bottom text-end" style="width:112px">' . h($yp) . '<br><small>' . FS_CURRENCY . '</small></th>';
    echo '<th rowspan="2" class="align-bottom" style="width:150px">Remark / Note</th>';
    echo '</tr><tr>';
    echo '<th class="text-end wk-adj-sub" style="width:98px">Debit</th>';
    echo '<th class="text-end wk-adj-sub" style="width:98px">credit</th>';
    echo '</tr></thead><tbody>';
}

function fs_wk_tr(
    string $label,
    ?float $before,
    ?float $dr,
    ?float $cr,
    ?float $cur,
    ?float $pri,
    string $note = '',
    string $style = '',
    ?string $captionCode = null,
    float $sign = 1.0,
    float $displayScale = 1.0,
    string $calcKey = '',
    string $groupCode = '',
    string $remark = ''
): void {
    $cls = match ($style) {
        'total' => 'fw-bold border-top',
        'grand' => 'fw-bold border-top border-bottom border-dark bg-light',
        'head'  => 'fw-bold text-uppercase small text-muted',
        default => '',
    };
    $keyAttr = $calcKey !== '' ? ' data-calc-key="' . h($calcKey) . '"' : '';
    $grpAttr = $groupCode !== '' ? ' data-calc-group="' . h($groupCode) . '"' : '';

    echo '<tr class="' . $cls . '"' . ($captionCode !== null ? ' data-cap="' . h($captionCode) . '" data-sign="' . h((string)$sign) . '" data-scale="' . h((string)$displayScale) . '"' : '') . '>';
    echo '<td>' . h($label) . '</td>';
    echo '<td class="text-center">' . h($note) . '</td>';

    echo '<td class="text-end"' . ($before !== null ? ' data-before="' . h((string)$before) . '"' : '') . '>';
    if ($before !== null) {
        echo '<span' . $keyAttr . $grpAttr . ' data-raw="' . h((string)$before) . '">' . h(fs_n($before)) . '</span>';
    }
    echo '</td>';

    if ($captionCode !== null) {
        $drVal = (float)($dr ?? 0.0);
        $crVal = (float)($cr ?? 0.0);
        echo '<td class="text-end wk-adj-dr p-0">';
        echo '<input type="text" name="stmt_adj[' . h($captionCode) . '][dr]" value="' . h(number_format($drVal, 2, '.', '')) . '" class="form-control form-control-sm text-end wk-adj-input no-print" data-adj-type="dr">';
        echo '<span class="print-only px-1">' . h(fs_n($drVal)) . '</span></td>';

        echo '<td class="text-end wk-adj-cr p-0">';
        echo '<input type="text" name="stmt_adj[' . h($captionCode) . '][cr]" value="' . h(number_format($crVal, 2, '.', '')) . '" class="form-control form-control-sm text-end wk-adj-input no-print" data-adj-type="cr">';
        echo '<span class="print-only px-1">' . h(fs_n($crVal)) . '</span></td>';
    } else {
        echo '<td class="text-end wk-adj-dr">' . ($dr === null ? '' : h(fs_n($dr))) . '</td>';
        echo '<td class="text-end wk-adj-cr">' . ($cr === null ? '' : h(fs_n($cr))) . '</td>';
    }

    echo '<td class="text-end">';
    if ($cur !== null) {
        echo '<span class="wk-adj-bal"' . $keyAttr . $grpAttr . ' data-raw="' . h((string)$cur) . '">' . h(fs_n($cur)) . '</span>';
    }
    echo '</td>';

    echo '<td class="text-end">' . ($pri === null ? '' : h(fs_n($pri))) . '</td>';

    if ($captionCode !== null) {
        echo '<td class="p-0">';
        echo '<input type="text" name="stmt_adj[' . h($captionCode) . '][remark]" value="' . h($remark) . '" placeholder="Remark / note..." class="form-control form-control-sm wk-remark-input no-print">';
        echo '<span class="print-only px-1">' . h($remark) . '</span></td>';
    } else {
        echo '<td>' . h($remark) . '</td>';
    }
    echo '</tr>';
}

function fs_wk_stmt_close(float $subDr, float $subCr): void
{
    $hasAnyAdj = (abs($subDr) >= 0.005 || abs($subCr) >= 0.005);
    $diff = round($subDr - $subCr, 2);
    $isBalanced = abs($diff) < 0.005;

    echo '</tbody><tfoot class="wk-adj-tfoot">';
    echo '<tr class="fw-semibold border-top">';
    echo '<td>Subtotal Adjustments</td><td></td><td></td>';
    echo '<td class="text-end wk-adj-dr"><span data-adj-sum="sub_dr">' . h(fs_n($subDr)) . '</span></td>';
    echo '<td class="text-end wk-adj-cr"><span data-adj-sum="sub_cr">' . h(fs_n($subCr)) . '</span></td>';
    echo '<td></td><td></td>';
    echo '<td><span class="small text-muted" data-adj-sum="sub_status">' . ($hasAnyAdj ? ($isBalanced ? 'Balanced' : 'Diff: ' . h(fs_n(abs($diff)))) : '-') . '</span></td>';
    echo '</tr>';

    echo '<tr class="fw-bold border-top border-bottom">';
    echo '<td>Total Adjustments</td><td></td><td></td>';
    echo '<td class="text-end wk-adj-dr"><span data-adj-sum="tot_dr">' . h(fs_n($subDr)) . '</span></td>';
    echo '<td class="text-end wk-adj-cr"><span data-adj-sum="tot_cr">' . h(fs_n($subCr)) . '</span></td>';
    echo '<td></td><td></td>';
    $warnText = ($hasAnyAdj && !$isBalanced)
        ? ('Warning: ' . ($diff > 0 ? 'Debit higher by ' : 'Credit higher by ') . fs_n(abs($diff)))
        : '';
    echo '<td><span class="small ' . ($warnText !== '' ? 'text-danger fw-bold' : 'text-success') . '" data-adj-sum="tot_status">'
         . ($warnText !== '' ? h($warnText) : ($hasAnyAdj ? 'In balance' : '-')) . '</span></td>';
    echo '</tr>';
    echo '</tfoot></table>';

    $bannerClass = ($hasAnyAdj && !$isBalanced) ? '' : ' d-none';
    $bannerMsg = ($hasAnyAdj && !$isBalanced)
        ? ('Warning: Adjustments are not in balance by ' . fs_n(abs($diff)) . ' (' . ($diff > 0 ? 'Debit exceeds Credit' : 'Credit exceeds Debit') . ').')
        : '';
    echo '<div class="alert alert-warning py-1 px-2 mt-1 mb-0 small fw-semibold' . $bannerClass . '" role="alert" data-adj-warning>'
         . '<i class="bi bi-exclamation-triangle-fill me-1"></i><span data-adj-warning-text>' . h($bannerMsg) . '</span></div>';
    echo '</div>';
}

function fs_render_sofp(array $fs, string $client, string $yc, string $yp, array $stmtAdjOverrides = []): void
{
    $subDr = $subCr = 0.0;
    foreach (FS_CAPTIONS as $code => $c) {
        if ($c[0] === 'BS') {
            $subDr += (float)($fs['c']['dr'][$code] ?? 0.0);
            $subCr += (float)($fs['c']['cr'][$code] ?? 0.0);
        }
    }

    fs_wk_stmt_open($client, 'STATEMENT OF FINANCIAL POSITION', 'As at ' . date('j F', strtotime('2000-' . FS_YEAR_END)) . ' ' . $yc, $yc, $yp, 'bs');
    foreach (['NCA', 'CA'] as $sec) {
        fs_wk_tr(FS_SECTIONS[$sec], null, null, null, null, null, '', 'head');
        foreach (FS_CAPTIONS as $code => $c) {
            if ($c[1] !== $sec) continue;
            $sgn = $c[3] === 'dr' ? 1.0 : -1.0;
            fs_wk_tr(
                '   ' . $c[2],
                fs_v($fs, $code, 'bef'),
                (float)($fs['c']['dr'][$code] ?? 0.0),
                (float)($fs['c']['cr'][$code] ?? 0.0),
                fs_v($fs, $code, 'cur'),
                fs_v($fs, $code, 'pri'),
                fs_note_ref($code),
                '',
                $code,
                $sgn,
                1.0,
                '',
                $sec === 'NCA' ? 'bs_nca_grp' : 'bs_ca_grp',
                fs_remark_of($stmtAdjOverrides, $code)
            );
        }
        fs_wk_tr('Total ' . strtolower(FS_SECTIONS[$sec]), fs_section($fs, $sec, 'bef'), null, null, fs_section($fs, $sec, 'cur'), fs_section($fs, $sec, 'pri'), '', 'total', null, 1.0, 1.0, $sec === 'NCA' ? 'bs_tot_nca' : 'bs_tot_ca');
    }
    $taBef = fs_section($fs, 'NCA', 'bef') + fs_section($fs, 'CA', 'bef');
    $taCur = fs_section($fs, 'NCA', 'cur') + fs_section($fs, 'CA', 'cur');
    $taPri = fs_section($fs, 'NCA', 'pri') + fs_section($fs, 'CA', 'pri');
    fs_wk_tr('TOTAL ASSETS', $taBef, null, null, $taCur, $taPri, '', 'grand', null, 1.0, 1.0, 'bs_tot_assets');

    foreach (['EQ', 'NCL', 'CL'] as $sec) {
        fs_wk_tr(FS_SECTIONS[$sec], null, null, null, null, null, '', 'head');
        foreach (FS_CAPTIONS as $code => $c) {
            if ($c[1] !== $sec) continue;
            $sgn = $c[3] === 'dr' ? 1.0 : -1.0;
            $editable = ($code !== 'RET_EARN');
            fs_wk_tr(
                '   ' . $c[2],
                fs_v($fs, $code, 'bef'),
                $editable ? (float)($fs['c']['dr'][$code] ?? 0.0) : null,
                $editable ? (float)($fs['c']['cr'][$code] ?? 0.0) : null,
                fs_v($fs, $code, 'cur'),
                fs_v($fs, $code, 'pri'),
                fs_note_ref($code),
                '',
                $editable ? $code : null,
                $sgn,
                1.0,
                $code === 'RET_EARN' ? 'bs_ret_earn' : '',
                $sec === 'EQ' ? 'bs_eq_grp' : ($sec === 'NCL' ? 'bs_ncl_grp' : 'bs_cl_grp'),
                $editable ? fs_remark_of($stmtAdjOverrides, $code) : 'Includes profit/loss'
            );
        }
        fs_wk_tr('Total ' . strtolower(FS_SECTIONS[$sec]), fs_section($fs, $sec, 'bef'), null, null, fs_section($fs, $sec, 'cur'), fs_section($fs, $sec, 'pri'), '', 'total', null, 1.0, 1.0, $sec === 'EQ' ? 'bs_tot_eq' : ($sec === 'NCL' ? 'bs_tot_ncl' : 'bs_tot_cl'));
    }
    $telBef = fs_section($fs, 'EQ', 'bef') + fs_section($fs, 'NCL', 'bef') + fs_section($fs, 'CL', 'bef');
    $telCur = fs_section($fs, 'EQ', 'cur') + fs_section($fs, 'NCL', 'cur') + fs_section($fs, 'CL', 'cur');
    $telPri = fs_section($fs, 'EQ', 'pri') + fs_section($fs, 'NCL', 'pri') + fs_section($fs, 'CL', 'pri');
    fs_wk_tr('TOTAL EQUITY AND LIABILITIES', $telBef, null, null, $telCur, $telPri, '', 'grand', null, 1.0, 1.0, 'bs_tot_eq_liab');
    fs_wk_stmt_close($subDr, $subCr);
}

function fs_render_pl(array $fs, string $client, string $yc, string $yp, array $stmtAdjOverrides = []): void
{
    $subDr = $subCr = 0.0;
    foreach (FS_CAPTIONS as $code => $c) {
        if ($c[0] === 'PL') {
            $subDr += (float)($fs['c']['dr'][$code] ?? 0.0);
            $subCr += (float)($fs['c']['cr'][$code] ?? 0.0);
        }
    }

    fs_wk_stmt_open($client, 'STATEMENT OF PROFIT OR LOSS AND OTHER COMPREHENSIVE INCOME', 'For the year ended ' . date('j F', strtotime('2000-' . FS_YEAR_END)) . ' ' . $yc, $yc, $yp, 'pl');
    $v = static fn(string $k, string $y): float => fs_v($fs, $k, $y);
    $line = static function (string $code, float $sign = 1.0, float $scale = 1.0) use ($v, $fs, $stmtAdjOverrides): void {
        $cSign = FS_CAPTIONS[$code][3] === 'dr' ? 1.0 : -1.0;
        fs_wk_tr(
            fs_caption_label($code),
            $sign * $v($code, 'bef'),
            (float)($fs['c']['dr'][$code] ?? 0.0),
            (float)($fs['c']['cr'][$code] ?? 0.0),
            $sign * $v($code, 'cur'),
            $sign * $v($code, 'pri'),
            fs_note_ref($code),
            '',
            $code,
            $cSign,
            $scale,
            '',
            '',
            fs_remark_of($stmtAdjOverrides, $code)
        );
    };

    $gp  = static fn(string $y): float => $v('REVENUE', $y) - $v('COGS', $y);
    $opr = static fn(string $y): float => $gp($y) + $v('OTHER_INC', $y) - $v('SELL_EXP', $y) - $v('ADMIN_EXP', $y) - $v('DEPREC', $y) - $v('OTHER_EXP', $y);
    $pbt = static fn(string $y): float => $opr($y) - $v('FIN_COST', $y);

    $line('REVENUE', 1.0, 1.0);
    $line('COGS', 1.0, -1.0);
    fs_wk_tr('Gross profit', $gp('bef'), null, null, $gp('cur'), $gp('pri'), '', 'total', null, 1.0, 1.0, 'pl_gp');
    $line('OTHER_INC', 1.0, 1.0);
    $line('SELL_EXP', 1.0, -1.0);
    $line('ADMIN_EXP', 1.0, -1.0);
    $line('DEPREC', 1.0, -1.0);
    $line('OTHER_EXP', 1.0, -1.0);
    fs_wk_tr('Operating profit', $opr('bef'), null, null, $opr('cur'), $opr('pri'), '', 'total', null, 1.0, 1.0, 'pl_opr');
    $line('FIN_COST', 1.0, -1.0);
    fs_wk_tr('Profit before tax', $pbt('bef'), null, null, $pbt('cur'), $pbt('pri'), '', 'total', null, 1.0, 1.0, 'pl_pbt');
    $line('TAX_EXP', 1.0, -1.0);
    fs_wk_tr('PROFIT / (LOSS) FOR THE YEAR', $fs['profit']['bef'], null, null, $fs['profit']['cur'], $fs['profit']['pri'], '', 'grand', null, 1.0, 1.0, 'pl_pat');
    fs_wk_tr('Other comprehensive income', 0.0, null, null, 0.0, 0.0);
    fs_wk_tr('TOTAL COMPREHENSIVE INCOME FOR THE YEAR', $fs['profit']['bef'], null, null, $fs['profit']['cur'], $fs['profit']['pri'], '', 'grand', null, 1.0, 1.0, 'pl_tci');
    fs_wk_stmt_close($subDr, $subCr);
}

function fs_render_cf(array $fs, string $client, string $yc, string $yp, array $stmtAdjOverrides = []): void
{
    $cf = fs_cashflow($fs);
    $subDr = $subCr = 0.0;
    foreach (FS_CAPTIONS as $code => $c) {
        if ($c[4] !== '') {
            $subDr += (float)($fs['c']['dr'][$code] ?? 0.0);
            $subCr += (float)($fs['c']['cr'][$code] ?? 0.0);
        }
    }

    fs_wk_stmt_open($client, 'STATEMENT OF CASH FLOWS (INDIRECT METHOD)', 'For the year ended ' . date('j F', strtotime('2000-' . FS_YEAR_END)) . ' ' . $yc, $yc, $yp, 'cf');
    fs_wk_tr('Cash flows from operating activities', null, null, null, null, null, '', 'head');
    foreach ($cf['op'] as [$l, $a]) {
        fs_wk_tr('   ' . $l, null, null, null, $a, null);
    }
    fs_wk_tr('Net cash from operating activities', null, null, null, $cf['cfo'], null, '', 'total');

    fs_wk_tr('Cash flows from investing activities', null, null, null, null, null, '', 'head');
    foreach ($cf['inv'] as [$l, $a]) {
        fs_wk_tr('   ' . $l, null, null, null, $a, null);
    }
    fs_wk_tr('Net cash used in investing activities', null, null, null, $cf['cfi'], null, '', 'total');

    fs_wk_tr('Cash flows from financing activities', null, null, null, null, null, '', 'head');
    foreach ($cf['fin'] as [$l, $a]) {
        fs_wk_tr('   ' . $l, null, null, null, $a, null);
    }
    fs_wk_tr('Net cash from / (used in) financing activities', null, null, null, $cf['cff'], null, '', 'total');

    fs_wk_tr('Net increase / (decrease) in cash and cash equivalents', null, null, null, $cf['net'], null, '', 'total');
    fs_wk_tr('Cash and cash equivalents at beginning of year', fs_v($fs, 'CASH', 'bef'), (float)($fs['c']['dr']['CASH'] ?? 0.0), (float)($fs['c']['cr']['CASH'] ?? 0.0), $cf['open'], null, '', '', 'CASH', 1.0, 1.0, '', '', fs_remark_of($stmtAdjOverrides, 'CASH'));
    fs_wk_tr('CASH AND CASH EQUIVALENTS AT END OF YEAR', null, null, null, $cf['close'], null, '9', 'grand');
    fs_wk_stmt_close($subDr, $subCr);
    echo '<p class="small text-muted">Derived from movements between the current and prior-year balance sheets. Interest and tax are included in profit and settled through working-capital movements.</p>';
}

function fs_render_note_schedule(array $rows, string $yc, string $yp, bool $editable = false, string $noteKey = ''): void
{
    $subDr = $subCr = 0.0;
    foreach ($rows as $r) {
        $subDr += (float)($r['dr'] ?? 0.0);
        $subCr += (float)($r['cr'] ?? 0.0);
    }

    echo '<table class="table table-sm table-bordered small wk-table mb-1"><thead class="table-light"><tr>';
    echo '<th rowspan="2" class="align-bottom">Account / Description</th>';
    echo '<th rowspan="2" class="align-bottom text-end" style="width:105px">Balance before<br>adjustments</th>';
    echo '<th colspan="2" class="text-center wk-adj-group" style="width:184px">adjustments</th>';
    echo '<th rowspan="2" class="align-bottom text-end" style="width:110px">adjusted<br>balance (' . h($yc) . ')</th>';
    echo '<th rowspan="2" class="align-bottom text-end" style="width:105px">' . h($yp) . '</th>';
    echo '<th rowspan="2" class="align-bottom" style="width:140px">Remark</th>';
    if ($editable) {
        echo '<th rowspan="2" class="align-bottom text-center no-print" style="width:42px">Del</th>';
    }
    echo '</tr><tr>';
    echo '<th class="text-end wk-adj-sub" style="width:92px">Debit</th>';
    echo '<th class="text-end wk-adj-sub" style="width:92px">credit</th>';
    echo '</tr></thead><tbody>';

    foreach ($rows as $r) {
        $sign   = (float)($r['sign'] ?? 1.0);
        $bef    = (float)($r['before'] ?? 0.0);
        $dr     = (float)($r['dr'] ?? 0.0);
        $cr     = (float)($r['cr'] ?? 0.0);
        $pri    = (float)($r['prior'] ?? 0.0);
        $rem    = (string)($r['remark'] ?? '');
        $name   = (string)($r['name'] ?? '');
        $code   = (string)($r['code'] ?? '');
        $rowId  = (int)($r['id'] ?? 0);
        $adjBal = $bef + ($sign * ($dr - $cr));
        $label  = trim($code . ' ' . $name);

        echo '<tr data-cap="' . h($noteKey . '_' . ($rowId ?: md5($label))) . '" data-sign="' . h((string)$sign) . '">';
        if ($editable && $rowId > 0) {
            echo '<td class="p-0"><div class="d-flex gap-1 no-print">'
               . '<input type="text" name="note_rows[' . $rowId . '][code]" value="' . h($code) . '" class="form-control form-control-sm wk-remark-input" style="width:70px" placeholder="Code">'
               . '<input type="text" name="note_rows[' . $rowId . '][name]" value="' . h($name) . '" class="form-control form-control-sm wk-remark-input" placeholder="Description">'
               . '</div><span class="print-only px-1">' . h($label) . '</span></td>';
            echo '<td class="text-end p-0" data-before="' . h((string)$bef) . '">'
               . '<input type="text" name="note_rows[' . $rowId . '][before]" value="' . h(number_format($bef, 2, '.', '')) . '" class="form-control form-control-sm text-end wk-adj-input no-print" data-note-before="1">'
               . '<span class="print-only px-1">' . h(fs_n($bef)) . '</span></td>';
            echo '<td class="text-end wk-adj-dr p-0">'
               . '<input type="text" name="note_rows[' . $rowId . '][dr]" value="' . h(number_format($dr, 2, '.', '')) . '" class="form-control form-control-sm text-end wk-adj-input no-print" data-adj-type="dr">'
               . '<span class="print-only px-1">' . h(fs_n($dr)) . '</span></td>';
            echo '<td class="text-end wk-adj-cr p-0">'
               . '<input type="text" name="note_rows[' . $rowId . '][cr]" value="' . h(number_format($cr, 2, '.', '')) . '" class="form-control form-control-sm text-end wk-adj-input no-print" data-adj-type="cr">'
               . '<span class="print-only px-1">' . h(fs_n($cr)) . '</span></td>';
            echo '<td class="text-end fw-semibold"><span class="wk-adj-bal" data-raw="' . h((string)$adjBal) . '">' . h(fs_n($adjBal)) . '</span></td>';
            echo '<td class="text-end p-0">'
               . '<input type="text" name="note_rows[' . $rowId . '][prior]" value="' . h(number_format($pri, 2, '.', '')) . '" class="form-control form-control-sm text-end wk-adj-input no-print">'
               . '<span class="print-only px-1">' . h(fs_n($pri)) . '</span></td>';
            echo '<td class="p-0">'
               . '<input type="text" name="note_rows[' . $rowId . '][remark]" value="' . h($rem) . '" placeholder="Remark..." class="form-control form-control-sm wk-remark-input no-print">'
               . '<span class="print-only px-1">' . h($rem) . '</span></td>';
            echo '<td class="text-center no-print"><input type="checkbox" name="note_rows[' . $rowId . '][delete]" value="1" class="form-check-input"></td>';
        } else {
            echo '<td>' . h($label) . '</td>';
            echo '<td class="text-end" data-before="' . h((string)$bef) . '">' . h(fs_n($bef)) . '</td>';
            echo '<td class="text-end wk-adj-dr">' . h(fs_n($dr)) . '</td>';
            echo '<td class="text-end wk-adj-cr">' . h(fs_n($cr)) . '</td>';
            echo '<td class="text-end fw-semibold"><span class="wk-adj-bal" data-raw="' . h((string)$adjBal) . '">' . h(fs_n($adjBal)) . '</span></td>';
            echo '<td class="text-end">' . h(fs_n($pri)) . '</td>';
            echo '<td>' . h($rem) . '</td>';
        }
        echo '</tr>';
    }

    if ($editable && $noteKey !== '') {
        echo '<tr class="table-info no-print">';
        echo '<td class="p-0"><div class="d-flex gap-1">'
           . '<input type="text" name="new_note_row[' . h($noteKey) . '][code]" placeholder="Code" class="form-control form-control-sm wk-remark-input" style="width:70px">'
           . '<input type="text" name="new_note_row[' . h($noteKey) . '][name]" placeholder="Add new row description..." class="form-control form-control-sm wk-remark-input">'
           . '</div></td>';
        echo '<td class="p-0"><input type="text" name="new_note_row[' . h($noteKey) . '][before]" value="0.00" class="form-control form-control-sm text-end wk-adj-input"></td>';
        echo '<td class="p-0 wk-adj-dr"><input type="text" name="new_note_row[' . h($noteKey) . '][dr]" value="0.00" class="form-control form-control-sm text-end wk-adj-input"></td>';
        echo '<td class="p-0 wk-adj-cr"><input type="text" name="new_note_row[' . h($noteKey) . '][cr]" value="0.00" class="form-control form-control-sm text-end wk-adj-input"></td>';
        echo '<td class="text-end small text-muted">Auto</td>';
        echo '<td class="p-0"><input type="text" name="new_note_row[' . h($noteKey) . '][prior]" value="0.00" class="form-control form-control-sm text-end wk-adj-input"></td>';
        echo '<td class="p-0"><input type="text" name="new_note_row[' . h($noteKey) . '][remark]" placeholder="Remark..." class="form-control form-control-sm wk-remark-input"></td>';
        echo '<td class="text-center small text-muted">+Row</td>';
        echo '</tr>';
    }

    $hasAnyAdj = (abs($subDr) >= 0.005 || abs($subCr) >= 0.005);
    $diff = round($subDr - $subCr, 2);
    $isBalanced = abs($diff) < 0.005;

    echo '</tbody><tfoot class="wk-adj-tfoot">';
    echo '<tr class="fw-semibold">';
    echo '<td>Subtotal Adjustments</td><td></td>';
    echo '<td class="text-end wk-adj-dr"><span data-adj-sum="sub_dr">' . h(fs_n($subDr)) . '</span></td>';
    echo '<td class="text-end wk-adj-cr"><span data-adj-sum="sub_cr">' . h(fs_n($subCr)) . '</span></td>';
    echo '<td></td><td></td>';
    echo '<td><span class="small text-muted" data-adj-sum="sub_status">' . ($hasAnyAdj ? ($isBalanced ? 'Balanced' : 'Diff: ' . h(fs_n(abs($diff)))) : '-') . '</span></td>';
    if ($editable) echo '<td class="no-print"></td>';
    echo '</tr>';

    echo '<tr class="fw-bold">';
    echo '<td>Total Adjustments</td><td></td>';
    echo '<td class="text-end wk-adj-dr"><span data-adj-sum="tot_dr">' . h(fs_n($subDr)) . '</span></td>';
    echo '<td class="text-end wk-adj-cr"><span data-adj-sum="tot_cr">' . h(fs_n($subCr)) . '</span></td>';
    echo '<td></td><td></td>';
    $warnText = ($hasAnyAdj && !$isBalanced)
        ? ('Warning: ' . ($diff > 0 ? 'Debit higher by ' : 'Credit higher by ') . fs_n(abs($diff)))
        : '';
    echo '<td><span class="small ' . ($warnText !== '' ? 'text-danger fw-bold' : 'text-success') . '" data-adj-sum="tot_status">'
         . ($warnText !== '' ? h($warnText) : ($hasAnyAdj ? 'In balance' : '-')) . '</span></td>';
    if ($editable) echo '<td class="no-print"></td>';
    echo '</tr>';
    echo '</tfoot></table>';

    $bannerClass = ($hasAnyAdj && !$isBalanced) ? '' : ' d-none';
    $bannerMsg = ($hasAnyAdj && !$isBalanced)
        ? ('Warning: Adjustments are not in balance by ' . fs_n(abs($diff)) . ' (' . ($diff > 0 ? 'Debit exceeds Credit' : 'Credit exceeds Debit') . ').')
        : '';
    echo '<div class="alert alert-warning py-1 px-2 mt-1 mb-0 small fw-semibold' . $bannerClass . '" role="alert" data-adj-warning>'
         . '<i class="bi bi-exclamation-triangle-fill me-1"></i><span data-adj-warning-text>' . h($bannerMsg) . '</span></div>';
}

function fs_render_note(
    string $key,
    array $def,
    array $fs,
    array $row,
    string $client,
    string $yc,
    string $yp,
    array $stmtAdjOverrides = [],
    array $customRows = [],
    bool $editable = false
): void {
    $noteNo = (int)($row['note_no'] ?? $def[0]);
    $title  = $row['title'] ?? $def[1];
    $text   = $row['narrative'] ?? str_replace('{client}', $client, $def[3]);
    $expl   = (string)($row['explanation'] ?? '');

    echo '<div class="mb-4 fs-note" data-stmt-page="note_' . h($key) . '">';
    if ($editable) {
        echo '<div class="row g-2 mb-2 no-print">';
        echo '<div class="col-md-2"><label class="form-label small mb-0">Note #</label><input type="number" name="notes[' . h($key) . '][note_no]" value="' . $noteNo . '" class="form-control form-control-sm"></div>';
        echo '<div class="col-md-10"><label class="form-label small mb-0">Note Heading</label><input type="text" name="notes[' . h($key) . '][title]" value="' . h((string)$title) . '" class="form-control form-control-sm fw-bold"></div>';
        echo '<div class="col-12"><label class="form-label small mb-0">Narrative / Disclosure Text</label><textarea name="notes[' . h($key) . '][narrative]" rows="2" class="form-control form-control-sm">' . h((string)$text) . '</textarea></div>';
        echo '</div>';
    }
    echo '<h6 class="fw-bold">' . $noteNo . '. ' . h((string)$title) . '</h6>';
    if (trim((string)$text) !== '') {
        echo '<p class="small" style="white-space:pre-line">' . h((string)$text) . '</p>';
    }

    $schedRows = [];
    foreach ($def[2] as $cap) {
        $cDef = FS_CAPTIONS[$cap] ?? null;
        $sgn = ($cDef && $cDef[3] === 'dr') ? 1.0 : -1.0;
        $capDr = (float)($fs['c']['dr'][$cap] ?? 0.0);
        $capCr = (float)($fs['c']['cr'][$cap] ?? 0.0);
        $capRem = fs_remark_of($stmtAdjOverrides, $cap);

        if (count($def[2]) > 1 && !empty($fs['acc'][$cap])) {
            $schedRows[] = [
                'code'   => '',
                'name'   => '--- ' . fs_caption_label($cap) . ' ---',
                'before' => 0.0,
                'dr'     => 0.0,
                'cr'     => 0.0,
                'prior'  => 0.0,
                'remark' => '',
                'sign'   => $sgn,
            ];
        }
        foreach ($fs['acc'][$cap] ?? [] as [$code, $name, $cur, $pri]) {
            $schedRows[] = [
                'code'   => (string)$code,
                'name'   => (string)$name,
                'before' => (float)$cur - ($sgn * ($capDr - $capCr)),
                'dr'     => $capDr,
                'cr'     => $capCr,
                'prior'  => (float)$pri,
                'remark' => $capRem,
                'sign'   => $sgn,
            ];
        }
    }

    foreach ($customRows as $cRow) {
        $schedRows[] = [
            'id'     => (int)$cRow['id'],
            'code'   => (string)$cRow['account_code'],
            'name'   => (string)$cRow['account_name'],
            'before' => (float)$cRow['before_bal'],
            'dr'     => (float)$cRow['adj_debit'],
            'cr'     => (float)$cRow['adj_credit'],
            'prior'  => (float)$cRow['prior_bal'],
            'remark' => (string)$cRow['remark'],
            'sign'   => 1.0,
        ];
    }

    if ($schedRows !== [] || $editable) {
        fs_render_note_schedule($schedRows, $yc, $yp, $editable, $key);
    }

    // Explanation space beneath each note classification
    echo '<div class="mt-2 p-2 bg-light rounded border small">';
    echo '<div class="fw-semibold text-secondary mb-1">Explanation beneath note classification:</div>';
    if ($editable) {
        echo '<textarea name="notes[' . h($key) . '][explanation]" rows="2" placeholder="Enter explanation beneath this note classification..." class="form-control form-control-sm no-print">' . h($expl) . '</textarea>';
        echo '<div class="print-only" style="white-space:pre-line">' . h($expl) . '</div>';
    } else {
        echo '<div style="white-space:pre-line">' . h($expl !== '' ? $expl : '—') . '</div>';
    }
    echo '</div>';
    echo '</div>';
}

/* -------------------------------------------------------------------------
 * Request setup & Engagement Picker when plan_id is not specified
 * ---------------------------------------------------------------------- */
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$csrf   = (string)$_SESSION['csrf_token'];
$planId = (int)filter_input(INPUT_GET, 'plan_id', FILTER_VALIDATE_INT);

if ($planId <= 0) {
    $plansList = [];
    try {
        $pStmt = $conn->query("
            SELECT ap.plan_id, ap.plan_title, ae.engagement_title, ae.audit_year, c.company_name
            FROM audit_plans ap
            JOIN audit_engagements ae ON ap.engagement_id = ae.engagement_id
            JOIN clients c            ON ae.client_id = c.client_id
            WHERE COALESCE(ae.is_deleted, 0) = 0
            ORDER BY ae.audit_year DESC, c.company_name ASC, ap.plan_id DESC
        ");
        $plansList = $pStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('FS engagement list load: ' . $e->getMessage());
    }

    $pageTitle = 'Select Engagement — Financial Statements Builder';
    if (is_file($hf = __DIR__ . '/../../includes/header-1.php')) require_once $hf;
    if (is_file($sf = __DIR__ . '/../../includes/sidebar-1.php')) require_once $sf;
    ?>
    <div class="container-fluid py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <div class="text-uppercase small fw-bold text-primary"><?= h(FS_FIRM) ?> &middot; Statutory Financial Statements Builder</div>
                <h4 class="fw-bold mb-0"><i class="bi bi-file-earmark-spreadsheet text-primary me-2"></i>Select Client Engagement</h4>
                <p class="text-muted small mb-0">Choose a client engagement to build Trial Balance, General Ledger, Audit Adjustments, Financial Statements, and Notes.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="<?= h(FS_DASHBOARD_URL) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-speedometer me-1"></i> Dashboard</a>
                <a href="<?= h(FS_SCORECARD_URL) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-journal-text me-1"></i> Scorecard Register</a>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <?php if ($plansList !== []): ?>
                    <form method="GET" action="<?= h(FS_SELF_FILE) ?>" class="row g-3 align-items-end">
                        <div class="col-md-8">
                            <label for="plan_id" class="form-label small fw-semibold">Client Company &amp; Audit Engagement</label>
                            <select name="plan_id" id="plan_id" class="form-select form-select-sm" required>
                                <option value="">-- Select an engagement --</option>
                                <?php foreach ($plansList as $pl): ?>
                                    <option value="<?= (int)$pl['plan_id'] ?>">
                                        <?= h($pl['company_name'] . ' — ' . $pl['engagement_title'] . ' (' . ($pl['audit_year'] ?? '—') . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <button type="submit" class="btn btn-sm btn-primary w-100"><i class="bi bi-folder2-open me-1"></i> Open Financial Statements Builder</button>
                        </div>
                    </form>
                <?php else: ?>
                    <p class="text-muted mb-0">No active audit engagements found.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
    if (is_file($ft = __DIR__ . '/../../includes/footer-1.php')) require_once $ft;
    exit;
}

$tab = (string)($_GET['tab'] ?? 'tb');
if (!isset(FS_TABS[$tab])) $tab = 'tb';
$adjusted = ($_GET['basis'] ?? 'adjusted') !== 'unadjusted';
$base = FS_SELF_FILE . '?plan_id=' . $planId;

$errors = [];
$flash = $_SESSION['fs_flash'] ?? '';
unset($_SESSION['fs_flash']);

try {
    $st = $conn->prepare("
        SELECT ap.plan_id, ae.engagement_title, ae.audit_year, c.company_name
        FROM audit_plans ap
        JOIN audit_engagements ae ON ap.engagement_id = ae.engagement_id
        JOIN clients c            ON ae.client_id = c.client_id
        WHERE ap.plan_id = ? AND COALESCE(ae.is_deleted, 0) = 0 LIMIT 1");
    $st->execute([$planId]);
    $plan = $st->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('FS plan load: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load the engagement.');
}
if (!$plan) {
    header('Location: ' . FS_SELF_FILE . '?error=plan_not_found');
    exit;
}

$client = (string)$plan['company_name'];
$year   = (int)($plan['audit_year'] ?: date('Y'));
$yc     = (string)$year;
$yp     = (string)($year - 1);
$yearStart = "$year-01-01";
$yearEnd   = "$year-" . FS_YEAR_END;

/* -------------------------------------------------------------------------
 * Ensure auxiliary tables exist for statement adjustments, custom notes,
 * note explanations, and custom note rows
 * ---------------------------------------------------------------------- */
$customNotes = [];
$customNoteRows = [];
$stmtAdjOverrides = [];

try {
    $conn->exec("
        CREATE TABLE IF NOT EXISTS fs_stmt_adjustments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            plan_id INT UNSIGNED NOT NULL,
            caption_code VARCHAR(32) NOT NULL,
            adj_debit DECIMAL(18,2) NOT NULL DEFAULT 0.00,
            adj_credit DECIMAL(18,2) NOT NULL DEFAULT 0.00,
            remark VARCHAR(255) NOT NULL DEFAULT '',
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_plan_caption (plan_id, caption_code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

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
} catch (PDOException $e) {
    error_log('FS auxiliary table check: ' . $e->getMessage());
}

/* -------------------------------------------------------------------------
 * Handle POST actions
 * ---------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrf, $token)) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    } else {
        $postAction = (string)($_POST['action'] ?? '');
        try {
            switch ($postAction) {
                case 'save_stmt_adj':
                    $stmtAdj = $conn->prepare('INSERT INTO fs_stmt_adjustments (plan_id, caption_code, adj_debit, adj_credit, remark)
                        VALUES (?,?,?,?,?)
                        ON DUPLICATE KEY UPDATE adj_debit=VALUES(adj_debit), adj_credit=VALUES(adj_credit), remark=VALUES(remark)');
                    foreach ((array)($_POST['stmt_adj'] ?? []) as $capCode => $vals) {
                        $capCode = (string)$capCode;
                        if (!isset(FS_CAPTIONS[$capCode])) continue;
                        $dr = fs_num($vals['dr'] ?? 0);
                        $cr = fs_num($vals['cr'] ?? 0);
                        $rem = mb_substr(trim((string)($vals['remark'] ?? '')), 0, 255);
                        $stmtAdj->execute([$planId, $capCode, $dr, $cr, $rem]);
                    }
                    $_SESSION['fs_flash'] = 'Statement adjustments and remarks saved.';
                    header('Location: ' . $base . '&tab=' . urlencode($tab) . '&basis=' . ($adjusted ? 'adjusted' : 'unadjusted'));
                    exit;

                case 'add_custom_note':
                    $cTitle = mb_substr(trim((string)($_POST['new_note_title'] ?? '')), 0, 200);
                    if ($cTitle === '') {
                        throw new FsValidation('Please enter a heading for the new note category.');
                    }
                    $cNo   = max(1, (int)($_POST['new_note_no'] ?? 25));
                    $cKey  = 'CN_' . strtoupper(bin2hex(random_bytes(4)));
                    $cCap  = (string)($_POST['new_note_caption'] ?? '');
                    $cNarr = (string)($_POST['new_note_narrative'] ?? '');
                    $cExpl = (string)($_POST['new_note_explanation'] ?? '');

                    $conn->prepare('INSERT INTO fs_custom_notes (plan_id, note_key, note_no, title, linked_caption, narrative, explanation)
                        VALUES (?,?,?,?,?,?,?)')
                         ->execute([$planId, $cKey, $cNo, $cTitle, isset(FS_CAPTIONS[$cCap]) ? $cCap : '', $cNarr, $cExpl]);
                    $_SESSION['fs_flash'] = "Added note category \"$cTitle\".";
                    header('Location: ' . $base . '&tab=notes');
                    exit;

                case 'delete_custom_note':
                    $delKey = trim((string)($_POST['note_key'] ?? ''));
                    if ($delKey !== '') {
                        $conn->beginTransaction();
                        $conn->prepare('DELETE FROM fs_note_custom_rows WHERE plan_id=? AND note_key=?')->execute([$planId, $delKey]);
                        $conn->prepare('DELETE FROM fs_custom_notes WHERE plan_id=? AND note_key=?')->execute([$planId, $delKey]);
                        $conn->prepare('DELETE FROM fs_notes WHERE plan_id=? AND note_key=?')->execute([$planId, $delKey]);
                        $conn->commit();
                    }
                    $_SESSION['fs_flash'] = 'Custom note category deleted.';
                    header('Location: ' . $base . '&tab=notes');
                    exit;

                case 'save_notes':
                    $conn->beginTransaction();
                    $up = $conn->prepare('INSERT INTO fs_notes (plan_id, note_key, title, narrative) VALUES (?,?,?,?)
                        ON DUPLICATE KEY UPDATE title=VALUES(title), narrative=VALUES(narrative)');
                    $upCustom = $conn->prepare('INSERT INTO fs_custom_notes (plan_id, note_key, note_no, title, linked_caption, narrative, explanation)
                        VALUES (?,?,?,?,?,?,?)
                        ON DUPLICATE KEY UPDATE note_no=VALUES(note_no), title=VALUES(title), narrative=VALUES(narrative), explanation=VALUES(explanation)');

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

                    $updRow = $conn->prepare('UPDATE fs_note_custom_rows
                        SET account_code=?, account_name=?, before_bal=?, adj_debit=?, adj_credit=?, prior_bal=?, remark=?
                        WHERE id=? AND plan_id=?');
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

                    $insRow = $conn->prepare('INSERT INTO fs_note_custom_rows
                        (plan_id, note_key, account_code, account_name, before_bal, adj_debit, adj_credit, prior_bal, remark, sort_order)
                        VALUES (?,?,?,?,?,?,?,?,?,?)');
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
                            $insRow->execute([
                                $planId,
                                $nKey,
                                mb_substr($code !== '' ? $code : 'N-ROW', 0, 30),
                                mb_substr($name !== '' ? $name : 'Additional Line Item', 0, 200),
                                $bef,
                                $dr,
                                $cr,
                                $pri,
                                $rem,
                                100,
                            ]);
                        }
                    }

                    $conn->commit();
                    $_SESSION['fs_flash'] = 'Notes, rows, adjustments, remarks, and explanations saved.';
                    header('Location: ' . $base . '&tab=notes');
                    exit;

                default:
                    break;
            }
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            $errors[] = $e instanceof FsValidation ? $e->getMessage() : ('Error saving changes: ' . $e->getMessage());
        }
    }
}

/* -------------------------------------------------------------------------
 * Load working data
 * ---------------------------------------------------------------------- */
$tbStmt = $conn->prepare('SELECT * FROM fs_tb_lines WHERE plan_id=? ORDER BY account_code ASC');
$tbStmt->execute([$planId]);
$tbLines = $tbStmt->fetchAll(PDO::FETCH_ASSOC);

$adjStmt = $conn->prepare('SELECT * FROM fs_adjustments WHERE plan_id=? ORDER BY adj_id ASC');
$adjStmt->execute([$planId]);
$adjustments = $adjStmt->fetchAll(PDO::FETCH_ASSOC);

$savedNotes = [];
$nStmt = $conn->prepare('SELECT note_key, title, narrative FROM fs_notes WHERE plan_id=?');
$nStmt->execute([$planId]);
foreach ($nStmt->fetchAll(PDO::FETCH_ASSOC) as $nRow) {
    $savedNotes[(string)$nRow['note_key']] = $nRow;
}

try {
    $saStmt = $conn->prepare('SELECT caption_code, adj_debit, adj_credit, remark FROM fs_stmt_adjustments WHERE plan_id=?');
    $saStmt->execute([$planId]);
    foreach ($saStmt->fetchAll(PDO::FETCH_ASSOC) as $saRow) {
        $stmtAdjOverrides[(string)$saRow['caption_code']] = $saRow;
    }

    $cnStmt = $conn->prepare('SELECT * FROM fs_custom_notes WHERE plan_id=? ORDER BY note_no ASC, id ASC');
    $cnStmt->execute([$planId]);
    foreach ($cnStmt->fetchAll(PDO::FETCH_ASSOC) as $cnRow) {
        $customNotes[(string)$cnRow['note_key']] = $cnRow;
    }

    $crStmt = $conn->prepare('SELECT * FROM fs_note_custom_rows WHERE plan_id=? ORDER BY sort_order ASC, id ASC');
    $crStmt->execute([$planId]);
    foreach ($crStmt->fetchAll(PDO::FETCH_ASSOC) as $crRow) {
        $customNoteRows[(string)$crRow['note_key']][] = $crRow;
    }
} catch (PDOException $e) {
    error_log('FS aux data load: ' . $e->getMessage());
}

$adjNet = [];
foreach ($adjustments as $a) {
    if ((int)$a['is_posted'] !== 1) continue;
    $amt = (float)$a['amount'];
    $adjNet[$a['dr_account']] = ($adjNet[$a['dr_account']] ?? 0.0) + $amt;
    $adjNet[$a['cr_account']] = ($adjNet[$a['cr_account']] ?? 0.0) - $amt;
}

$fs = fs_compute($tbLines, $adjNet, $adjusted, $stmtAdjOverrides);
$cf = fs_cashflow($fs);

/* -------------------------------------------------------------------------
 * GET exports (CSV templates & Statement CSV export)
 * ---------------------------------------------------------------------- */
if (($_GET['download'] ?? '') !== '') {
    $dl = (string)$_GET['download'];
    header('Content-Type: text/csv; charset=UTF-8');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    if ($dl === 'tb_template') {
        header('Content-Disposition: attachment; filename="TB_Template_' . $planId . '.csv"');
        fputcsv($out, ['account_code', 'account_name', 'debit', 'credit', 'prior_debit', 'prior_credit']);
        fputcsv($out, ['1010', 'Cash at Bank', '1250000.00', '0.00', '980000.00', '0.00']);
        fputcsv($out, ['1200', 'Trade Receivables', '640000.00', '0.00', '510000.00', '0.00']);
        fputcsv($out, ['3010', 'Share Capital', '0.00', '1000000.00', '0.00', '1000000.00']);
        fputcsv($out, ['4010', 'Sales Revenue', '0.00', '2450000.00', '0.00', '2100000.00']);
        fputcsv($out, ['5010', 'Cost of Sales', '1310000.00', '0.00', '1180000.00', '0.00']);
        fputcsv($out, ['6010', 'Administrative Salaries & Rent', '250000.00', '0.00', '430000.00', '0.00']);
        fclose($out);
        exit;
    }

    if ($dl === 'gl_template') {
        header('Content-Disposition: attachment; filename="GL_Template_' . $planId . '.csv"');
        fputcsv($out, ['entry_date', 'account_code', 'account_name', 'description', 'reference', 'debit', 'credit']);
        fputcsv($out, [$year . '-01-15', '1010', 'Cash at Bank', 'Opening capital injection', 'JV-001', '1000000.00', '0.00']);
        fputcsv($out, [$year . '-01-15', '3010', 'Share Capital', 'Issued share capital', 'JV-001', '0.00', '1000000.00']);
        fclose($out);
        exit;
    }

    if ($dl === 'statements_csv') {
        header('Content-Disposition: attachment; filename="Financial_Statements_' . $planId . '_' . $yc . '.csv"');
        fputcsv($out, [$client, 'FINANCIAL STATEMENTS (' . ($adjusted ? 'ADJUSTED' : 'UNADJUSTED') . ')', 'Currency: ' . FS_CURRENCY]);
        fputcsv($out, []);
        fputcsv($out, ['STATEMENT OF FINANCIAL POSITION', 'Note', 'Before Adj.', 'Adj. Debit', 'Adj. Credit', $yc, $yp, 'Remark']);
        foreach (['NCA', 'CA', 'EQ', 'NCL', 'CL'] as $sec) {
            fputcsv($out, [FS_SECTIONS[$sec], '', '', '', '', '', '', '']);
            foreach (FS_CAPTIONS as $code => $c) {
                if ($c[1] !== $sec) continue;
                fputcsv($out, [
                    $c[2],
                    fs_note_ref($code),
                    number_format(fs_v($fs, $code, 'bef'), 2, '.', ''),
                    number_format((float)($fs['c']['dr'][$code] ?? 0.0), 2, '.', ''),
                    number_format((float)($fs['c']['cr'][$code] ?? 0.0), 2, '.', ''),
                    number_format(fs_v($fs, $code, 'cur'), 2, '.', ''),
                    number_format(fs_v($fs, $code, 'pri'), 2, '.', ''),
                    fs_remark_of($stmtAdjOverrides, $code),
                ]);
            }
        }
        fputcsv($out, []);
        fputcsv($out, ['STATEMENT OF PROFIT OR LOSS', 'Note', 'Before Adj.', 'Adj. Debit', 'Adj. Credit', $yc, $yp, 'Remark']);
        foreach (FS_CAPTIONS as $code => $c) {
            if ($c[0] !== 'PL') continue;
            fputcsv($out, [
                $c[2],
                fs_note_ref($code),
                number_format(fs_v($fs, $code, 'bef'), 2, '.', ''),
                number_format((float)($fs['c']['dr'][$code] ?? 0.0), 2, '.', ''),
                number_format((float)($fs['c']['cr'][$code] ?? 0.0), 2, '.', ''),
                number_format(fs_v($fs, $code, 'cur'), 2, '.', ''),
                number_format(fs_v($fs, $code, 'pri'), 2, '.', ''),
                fs_remark_of($stmtAdjOverrides, $code),
            ]);
        }
        fputcsv($out, []);
        fputcsv($out, ['STATEMENT OF CASH FLOWS (INDIRECT METHOD)', '', '', '', '', $yc, '', '']);
        foreach ($cf['op'] as [$l, $a]) fputcsv($out, [$l, '', '', '', '', number_format((float)$a, 2, '.', ''), '', '']);
        fputcsv($out, ['Net cash from operating activities', '', '', '', '', number_format((float)$cf['cfo'], 2, '.', ''), '', '']);
        foreach ($cf['inv'] as [$l, $a]) fputcsv($out, [$l, '', '', '', '', number_format((float)$a, 2, '.', ''), '', '']);
        fputcsv($out, ['Net cash used in investing activities', '', '', '', '', number_format((float)$cf['cfi'], 2, '.', ''), '', '']);
        foreach ($cf['fin'] as [$l, $a]) fputcsv($out, [$l, '', '', '', '', number_format((float)$a, 2, '.', ''), '', '']);
        fputcsv($out, ['Net cash from / (used in) financing activities', '', '', '', '', number_format((float)$cf['cff'], 2, '.', ''), '', '']);
        fputcsv($out, ['Net increase / (decrease) in cash and cash equivalents', '', '', '', '', number_format((float)$cf['net'], 2, '.', ''), '', '']);
        fputcsv($out, ['Cash and cash equivalents at beginning of year', '', '', '', '', number_format((float)$cf['open'], 2, '.', ''), '', '']);
        fputcsv($out, ['CASH AND CASH EQUIVALENTS AT END OF YEAR', '', '', '', '', number_format((float)$cf['close'], 2, '.', ''), '', '']);
        fclose($out);
        exit;
    }
}

$pageTitle = $client . ' — Financial Statements Builder';
if (is_file($hf = __DIR__ . '/../../includes/header-1.php')) require_once $hf;
if (is_file($sf = __DIR__ . '/../../includes/sidebar-1.php')) require_once $sf;
?>
<style>
.wk-table {
    font-size: 0.78rem;
    line-height: 1.25;
}
.wk-table th,
.wk-table td {
    padding: 3px 6px;
    vertical-align: middle;
}
.wk-adj-group {
    background-color: #eef2ff !important;
    color: #1e3a8a !important;
}
.wk-adj-sub {
    background-color: #f8fafc !important;
    color: #1e293b !important;
    font-size: 0.73rem;
}
.wk-adj-dr,
.wk-adj-cr {
    background-color: #fafaff;
}
.wk-adj-input,
.wk-remark-input {
    border: 0 !important;
    background: transparent !important;
    box-shadow: none !important;
    padding: 2px 5px !important;
    font-size: 0.75rem !important;
    min-height: 22px !important;
    border-radius: 0 !important;
}
.wk-adj-input:focus,
.wk-remark-input:focus {
    background: #ffffff !important;
    outline: 1px solid #2563eb !important;
}
.wk-adj-tfoot td {
    background-color: #f8fafc;
}
.print-only {
    display: none;
}
@media print {
    .no-print,
    .navbar,
    .sidebar,
    .app-sidebar,
    footer,
    .alert {
        display: none !important;
    }
    .print-only {
        display: inline !important;
    }
    .fs-statement,
    .fs-note {
        page-break-after: always;
        break-after: page;
    }
    .fs-statement:last-child,
    .fs-note:last-child {
        page-break-after: auto;
        break-after: auto;
    }
}
</style>

<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
        <div>
            <div class="text-uppercase small fw-bold text-primary"><?= h(FS_FIRM) ?> &middot; Financial Statements Builder</div>
            <h4 class="fw-bold mb-0"><?= h($client) ?> <span class="text-muted fs-6 fw-normal">&mdash; <?= h((string)$plan['engagement_title']) ?> (<?= h($yc) ?>)</span></h4>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= h(FS_SELF_FILE) ?>" class="btn btn-sm btn-outline-secondary">Change Engagement</a>
            <a href="<?= h($base . '&tab=' . urlencode($tab) . '&download=statements_csv') ?>" class="btn btn-sm btn-outline-success">Export CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-sm btn-dark">Print / Save PDF</button>
        </div>
    </div>

    <?php if ($flash !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show py-2 small no-print" role="alert">
            <?= h($flash) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php foreach ($errors as $eMsg): ?>
        <div class="alert alert-danger py-2 small no-print" role="alert"><?= h($eMsg) ?></div>
    <?php endforeach; ?>

    <!-- Tabs -->
    <ul class="nav nav-tabs mb-3 no-print">
        <?php foreach (FS_TABS as $tKey => $tLabel): ?>
            <li class="nav-item">
                <a class="nav-link py-1 px-3 small <?= $tab === $tKey ? 'active fw-semibold' : '' ?>"
                   href="<?= h($base . '&tab=' . $tKey . '&basis=' . ($adjusted ? 'adjusted' : 'unadjusted')) ?>">
                    <?= h($tLabel) ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if ($tab === 'fs' || $tab === 'pack'): ?>
        <form method="post" action="<?= h($base . '&tab=' . $tab . '&basis=' . ($adjusted ? 'adjusted' : 'unadjusted')) ?>">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="save_stmt_adj">
            <div class="d-flex justify-content-between align-items-center mb-2 no-print">
                <div class="small text-muted">
                    Basis: <strong><?= $adjusted ? 'Adjusted' : 'Unadjusted' ?></strong> |
                    <a href="<?= h($base . '&tab=' . $tab . '&basis=' . ($adjusted ? 'unadjusted' : 'adjusted')) ?>">
                        Switch to <?= $adjusted ? 'Unadjusted' : 'Adjusted' ?>
                    </a>
                </div>
                <button type="submit" class="btn btn-sm btn-success">Save Adjustments &amp; Remarks</button>
            </div>

            <?php
            fs_render_sofp($fs, $client, $yc, $yp, $stmtAdjOverrides);
            fs_render_pl($fs, $client, $yc, $yp, $stmtAdjOverrides);
            fs_render_cf($fs, $client, $yc, $yp, $stmtAdjOverrides);
            if ($tab === 'pack') {
                foreach (FS_NOTES as $nKey => $def) {
                    $nRow = $savedNotes[$nKey] ?? [];
                    if (isset($customNotes[$nKey])) {
                        $nRow['explanation'] = $customNotes[$nKey]['explanation'] ?? '';
                        $nRow['note_no'] = $customNotes[$nKey]['note_no'] ?? $def[0];
                    }
                    fs_render_note($nKey, $def, $fs, $nRow, $client, $yc, $yp, $stmtAdjOverrides, $customNoteRows[$nKey] ?? [], false);
                }
                foreach ($customNotes as $cKey => $cn) {
                    if (isset(FS_NOTES[$cKey])) continue;
                    $cDef = [(int)($cn['note_no'] ?? 25), (string)$cn['title'], !empty($cn['linked_caption']) ? [(string)$cn['linked_caption']] : [], (string)($cn['narrative'] ?? '')];
                    $nRow = [
                        'note_no'     => (int)($cn['note_no'] ?? 25),
                        'title'       => $savedNotes[$cKey]['title'] ?? $cn['title'],
                        'narrative'   => $savedNotes[$cKey]['narrative'] ?? ($cn['narrative'] ?? ''),
                        'explanation' => $cn['explanation'] ?? '',
                    ];
                    fs_render_note($cKey, $cDef, $fs, $nRow, $client, $yc, $yp, $stmtAdjOverrides, $customNoteRows[$cKey] ?? [], false);
                }
            }
            ?>
        </form>

    <?php elseif ($tab === 'notes'): ?>
        <!-- Add Additional Note Category -->
        <div class="card card-body mb-3 no-print">
            <h6 class="fw-bold mb-2">Add Additional Note Category to the Accounts</h6>
            <form method="post" action="<?= h($base . '&tab=notes') ?>" class="row g-2">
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
                    <select name="new_note_caption" class="form-select form-select-sm">
                        <?= fs_caption_options('') ?>
                    </select>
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

        <!-- Edit Notes, Rows, Adjustments, Remarks & Explanations -->
        <form method="post" action="<?= h($base . '&tab=notes') ?>">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="save_notes">
            <div class="d-flex justify-content-between align-items-center mb-2 no-print">
                <span class="small text-muted">Add, edit, or delete rows, descriptions, amounts, remarks, custom note categories, and explanations beneath each classification.</span>
                <button type="submit" class="btn btn-sm btn-success">Save All Notes &amp; Rows</button>
            </div>

            <?php
            foreach (FS_NOTES as $nKey => $def) {
                $nRow = $savedNotes[$nKey] ?? [];
                if (isset($customNotes[$nKey])) {
                    $nRow['explanation'] = $customNotes[$nKey]['explanation'] ?? '';
                    $nRow['note_no'] = $customNotes[$nKey]['note_no'] ?? $def[0];
                }
                fs_render_note($nKey, $def, $fs, $nRow, $client, $yc, $yp, $stmtAdjOverrides, $customNoteRows[$nKey] ?? [], true);
            }
            foreach ($customNotes as $cKey => $cn) {
                if (isset(FS_NOTES[$cKey])) continue;
                $cDef = [(int)($cn['note_no'] ?? 25), (string)$cn['title'], !empty($cn['linked_caption']) ? [(string)$cn['linked_caption']] : [], (string)($cn['narrative'] ?? '')];
                $nRow = [
                    'note_no'     => (int)($cn['note_no'] ?? 25),
                    'title'       => $savedNotes[$cKey]['title'] ?? $cn['title'],
                    'narrative'   => $savedNotes[$cKey]['narrative'] ?? ($cn['narrative'] ?? ''),
                    'explanation' => $cn['explanation'] ?? '',
                ];
                fs_render_note($cKey, $cDef, $fs, $nRow, $client, $yc, $yp, $stmtAdjOverrides, $customNoteRows[$cKey] ?? [], true);
            }
            ?>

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

    <?php else: ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <h6 class="fw-bold mb-1"><?= h(FS_TABS[$tab]) ?></h6>
                <p class="small text-muted mb-2">
                    TB lines: <strong><?= count($tbLines) ?></strong> |
                    Posted/unposted adjustments: <strong><?= count($adjustments) ?></strong> |
                    Unmapped lines: <strong><?= (int)$fs['unmapped']['count'] ?></strong>.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="<?= h($base . '&tab=fs') ?>" class="btn btn-sm btn-primary">Financial Statements</a>
                    <a href="<?= h($base . '&tab=notes') ?>" class="btn btn-sm btn-outline-primary">Notes &amp; Disclosures</a>
                    <a href="<?= h($base . '&tab=tb&download=tb_template') ?>" class="btn btn-sm btn-outline-secondary">TB CSV Template</a>
                    <a href="<?= h($base . '&tab=gl&download=gl_template') ?>" class="btn btn-sm btn-outline-secondary">GL CSV Template</a>
                </div>
            </div>
        </div>
    <?php endif; ?>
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

    function setCalcSpan(pageEl, key, val) {
        var el = pageEl.querySelector('[data-calc-key="' + key + '"]');
        if (!el) return;
        el.dataset.raw = String(val);
        el.textContent = fmtNum(val);
    }

    function recalcStatement(pageEl) {
        var capAdj = {};
        var sumDr = 0;
        var sumCr = 0;

        pageEl.querySelectorAll('tbody tr').forEach(function (tr) {
            var drInput = tr.querySelector('input[data-adj-type="dr"]');
            var crInput = tr.querySelector('input[data-adj-type="cr"]');
            var drVal = drInput ? parseNum(drInput.value) : 0;
            var crVal = crInput ? parseNum(crInput.value) : 0;
            sumDr += drVal;
            sumCr += crVal;

            var cap = tr.dataset.cap;
            if (!cap) return;

            var sign = parseFloat(tr.dataset.sign || '1');
            var scale = parseFloat(tr.dataset.scale || '1');
            var befSpan = tr.querySelector('td[data-before] span');
            var befVal = befSpan ? parseNum(befSpan.dataset.raw) : 0;

            var netSigned = sign * (drVal - crVal);
            capAdj[cap] = (capAdj[cap] || 0) + netSigned;

            var balSpan = tr.querySelector('.wk-adj-bal');
            if (balSpan && !balSpan.dataset.calcKey) {
                var adjVal = befVal + (scale * netSigned);
                balSpan.dataset.raw = String(adjVal);
                balSpan.textContent = fmtNum(adjVal);
            }
        });

        var hasAnyAdj = (Math.abs(sumDr) >= 0.005 || Math.abs(sumCr) >= 0.005);
        var diff = Number((sumDr - sumCr).toFixed(2));
        var isBalanced = Math.abs(diff) < 0.005;

        pageEl.querySelectorAll('[data-adj-sum="sub_dr"], [data-adj-sum="tot_dr"]').forEach(function (el) {
            el.textContent = fmtNum(sumDr);
        });
        pageEl.querySelectorAll('[data-adj-sum="sub_cr"], [data-adj-sum="tot_cr"]').forEach(function (el) {
            el.textContent = fmtNum(sumCr);
        });
        pageEl.querySelectorAll('[data-adj-sum="sub_status"]').forEach(function (el) {
            el.textContent = hasAnyAdj ? (isBalanced ? 'Balanced' : 'Diff: ' + fmtNum(Math.abs(diff))) : '-';
        });
        pageEl.querySelectorAll('[data-adj-sum="tot_status"]').forEach(function (el) {
            el.classList.remove('text-danger', 'text-success', 'fw-bold');
            if (!hasAnyAdj) {
                el.textContent = '-';
            } else if (isBalanced) {
                el.textContent = 'In balance';
                el.classList.add('text-success');
            } else {
                var side = diff > 0 ? 'Debit higher by ' : 'Credit higher by ';
                el.textContent = 'Warning: ' + side + fmtNum(Math.abs(diff));
                el.classList.add('text-danger', 'fw-bold');
            }
        });

        pageEl.querySelectorAll('[data-adj-warning]').forEach(function (warnBox) {
            var warnTextEl = warnBox.querySelector('[data-adj-warning-text]');
            if (hasAnyAdj && !isBalanced) {
                var dirMsg = diff > 0 ? 'Debit exceeds Credit' : 'Credit exceeds Debit';
                if (warnTextEl) {
                    warnTextEl.textContent = 'Warning: Adjustments are not in balance by ' + fmtNum(Math.abs(diff)) + ' (' + dirMsg + ').';
                }
                warnBox.classList.remove('d-none');
            } else {
                if (warnTextEl) warnTextEl.textContent = '';
                warnBox.classList.add('d-none');
            }
        });

        function sumGroup(groupName) {
            var total = 0;
            pageEl.querySelectorAll('tbody tr[data-calc-group="' + groupName + '"]').forEach(function (tr) {
                var befSpan = tr.querySelector('td[data-before] span');
                var b = befSpan ? parseNum(befSpan.dataset.raw) : 0;
                var cap = tr.dataset.cap;
                var adj = (cap && capAdj[cap]) ? capAdj[cap] : 0;
                total += (b + adj);
            });
            return total;
        }

        if (pageEl.dataset.stmtPage === 'bs') {
            var nca = sumGroup('bs_nca_grp');
            var ca  = sumGroup('bs_ca_grp');
            var eq  = sumGroup('bs_eq_grp');
            var ncl = sumGroup('bs_ncl_grp');
            var cl  = sumGroup('bs_cl_grp');
            setCalcSpan(pageEl, 'bs_tot_nca', nca);
            setCalcSpan(pageEl, 'bs_tot_ca', ca);
            setCalcSpan(pageEl, 'bs_tot_assets', nca + ca);
            setCalcSpan(pageEl, 'bs_tot_eq', eq);
            setCalcSpan(pageEl, 'bs_tot_ncl', ncl);
            setCalcSpan(pageEl, 'bs_tot_cl', cl);
            setCalcSpan(pageEl, 'bs_tot_eq_liab', eq + ncl + cl);
        }

        if (pageEl.dataset.stmtPage === 'pl') {
            var rev = parseNum(pageEl.querySelector('tr[data-cap="REVENUE"] .wk-adj-bal')?.dataset.raw || 0);
            var cogs = Math.abs(parseNum(pageEl.querySelector('tr[data-cap="COGS"] .wk-adj-bal')?.dataset.raw || 0));
            var gp = rev - cogs;
            var othInc = parseNum(pageEl.querySelector('tr[data-cap="OTHER_INC"] .wk-adj-bal')?.dataset.raw || 0);
            var sell = Math.abs(parseNum(pageEl.querySelector('tr[data-cap="SELL_EXP"] .wk-adj-bal')?.dataset.raw || 0));
            var adm  = Math.abs(parseNum(pageEl.querySelector('tr[data-cap="ADMIN_EXP"] .wk-adj-bal')?.dataset.raw || 0));
            var dep  = Math.abs(parseNum(pageEl.querySelector('tr[data-cap="DEPREC"] .wk-adj-bal')?.dataset.raw || 0));
            var othE = Math.abs(parseNum(pageEl.querySelector('tr[data-cap="OTHER_EXP"] .wk-adj-bal')?.dataset.raw || 0));
            var opr  = gp + othInc - sell - adm - dep - othE;
            var fin  = Math.abs(parseNum(pageEl.querySelector('tr[data-cap="FIN_COST"] .wk-adj-bal')?.dataset.raw || 0));
            var pbt  = opr - fin;
            var tax  = Math.abs(parseNum(pageEl.querySelector('tr[data-cap="TAX_EXP"] .wk-adj-bal')?.dataset.raw || 0));
            var pat  = pbt - tax;
            setCalcSpan(pageEl, 'pl_gp', gp);
            setCalcSpan(pageEl, 'pl_opr', opr);
            setCalcSpan(pageEl, 'pl_pbt', pbt);
            setCalcSpan(pageEl, 'pl_pat', pat);
            setCalcSpan(pageEl, 'pl_tci', pat);
        }
    }

    function recalcNoteTable(tblEl) {
        var sumDr = 0;
        var sumCr = 0;
        tblEl.querySelectorAll('tbody tr').forEach(function (tr) {
            var drInput = tr.querySelector('input[data-adj-type="dr"]');
            var crInput = tr.querySelector('input[data-adj-type="cr"]');
            var drVal = drInput ? parseNum(drInput.value) : 0;
            var crVal = crInput ? parseNum(crInput.value) : 0;
            sumDr += drVal;
            sumCr += crVal;

            var balSpan = tr.querySelector('.wk-adj-bal');
            if (balSpan) {
                var sign = parseFloat(tr.dataset.sign || '1');
                var befInput = tr.querySelector('input[data-note-before="1"]');
                var befCell = tr.querySelector('td[data-before]');
                var befVal = befInput ? parseNum(befInput.value) : (befCell ? parseNum(befCell.dataset.before) : 0);
                var adjBal = befVal + (sign * (drVal - crVal));
                balSpan.dataset.raw = String(adjBal);
                balSpan.textContent = fmtNum(adjBal);
            }
        });

        var hasAnyAdj = (Math.abs(sumDr) >= 0.005 || Math.abs(sumCr) >= 0.005);
        var diff = Number((sumDr - sumCr).toFixed(2));
        var isBalanced = Math.abs(diff) < 0.005;

        tblEl.querySelectorAll('[data-adj-sum="sub_dr"], [data-adj-sum="tot_dr"]').forEach(function (el) {
            el.textContent = fmtNum(sumDr);
        });
        tblEl.querySelectorAll('[data-adj-sum="sub_cr"], [data-adj-sum="tot_cr"]').forEach(function (el) {
            el.textContent = fmtNum(sumCr);
        });
        tblEl.querySelectorAll('[data-adj-sum="sub_status"]').forEach(function (el) {
            el.textContent = hasAnyAdj ? (isBalanced ? 'Balanced' : 'Diff: ' + fmtNum(Math.abs(diff))) : '-';
        });
        tblEl.querySelectorAll('[data-adj-sum="tot_status"]').forEach(function (el) {
            el.classList.remove('text-danger', 'text-success', 'fw-bold');
            if (!hasAnyAdj) {
                el.textContent = '-';
            } else if (isBalanced) {
                el.textContent = 'In balance';
                el.classList.add('text-success');
            } else {
                var side = diff > 0 ? 'Debit higher by ' : 'Credit higher by ';
                el.textContent = 'Warning: ' + side + fmtNum(Math.abs(diff));
                el.classList.add('text-danger', 'fw-bold');
            }
        });

        var warnBox = tblEl.nextElementSibling;
        if (warnBox && warnBox.hasAttribute('data-adj-warning')) {
            var warnTextEl = warnBox.querySelector('[data-adj-warning-text]');
            if (hasAnyAdj && !isBalanced) {
                var dirMsg = diff > 0 ? 'Debit exceeds Credit' : 'Credit exceeds Debit';
                if (warnTextEl) {
                    warnTextEl.textContent = 'Warning: Adjustments are not in balance by ' + fmtNum(Math.abs(diff)) + ' (' + dirMsg + ').';
                }
                warnBox.classList.remove('d-none');
            } else {
                if (warnTextEl) warnTextEl.textContent = '';
                warnBox.classList.add('d-none');
            }
        }
    }

    document.querySelectorAll('.fs-statement').forEach(function (stmtEl) {
        recalcStatement(stmtEl);
        stmtEl.addEventListener('input', function () { recalcStatement(stmtEl); });
        stmtEl.addEventListener('change', function () { recalcStatement(stmtEl); });
    });

    document.querySelectorAll('.fs-note table.wk-table').forEach(function (tblEl) {
        recalcNoteTable(tblEl);
        tblEl.addEventListener('input', function () { recalcNoteTable(tblEl); });
        tblEl.addEventListener('change', function () { recalcNoteTable(tblEl); });
    });
})();
</script>
<?php
if (is_file($ft = __DIR__ . '/../../includes/footer-1.php')) require_once $ft;