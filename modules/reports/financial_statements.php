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
 * @package   Reports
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
const FS_FIRM      = 'KG CERTIFIED AUDIT FIRM';
const FS_CURRENCY  = 'ETB';
const FS_YEAR_END  = '12-31';           // month-day of reporting date
const FS_MAX_UPLOAD = 5 * 1024 * 1024;
/** URL of the engagement scorecard page, relative to this file (adjust to your folder layout). */
const FS_SCORECARD_URL = '../audit_performance_monitoring/engagement_monitoring.php';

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
    'NCA' => 'Non-current assets', 'CA' => 'Current assets',
    'EQ'  => 'Equity', 'NCL' => 'Non-current liabilities', 'CL' => 'Current liabilities',
];

/** note_key => [number, title, linked captions, default narrative] */
const FS_NOTES = [
    'ENTITY'   => [1, 'Reporting entity', [], '{client} (the “Company”) is incorporated and domiciled in Ethiopia. The principal activities of the Company are [to be completed]. These financial statements are presented in ' . FS_CURRENCY . '.'],
    'BASIS'    => [2, 'Basis of preparation', [], 'The financial statements have been prepared in accordance with International Financial Reporting Standards (IFRS) as issued by the IASB [or IFRS for SMEs – select as applicable] and the requirements of the Commercial Code of Ethiopia. They are prepared under the historical cost convention and on the going concern basis.'],
    'POLICIES' => [3, 'Significant accounting policies', [], "Property, plant and equipment are stated at cost less accumulated depreciation and impairment. Depreciation is charged on a straight-line basis over estimated useful lives.\n\nInventories are measured at the lower of cost and net realisable value.\n\nFinancial assets and liabilities are recognised when the Company becomes party to the contractual provisions of the instrument. Trade receivables are stated net of expected credit losses.\n\nRevenue is recognised when control of goods or services transfers to the customer, at the amount of consideration to which the Company expects to be entitled.\n\nIncome tax comprises current and deferred tax and is recognised in profit or loss except to the extent it relates to items recognised in equity."],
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

/** Read an uploaded CSV into an array of rows. */
function fs_read_csv(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new FsValidation('Please choose a CSV file to upload.');
    if ($f['size'] > FS_MAX_UPLOAD) throw new FsValidation('The file is larger than 5 MB.');
    if (strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'csv') throw new FsValidation('Only .csv files are accepted.');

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

/**
 * Build caption totals for current ('cur') and prior ('pri') year.
 * Adjusted basis = TB + audit adjustments. Profit is rolled into retained earnings.
 */
function fs_compute(array $lines, array $adjNet, bool $adjusted): array
{
    $c = ['cur' => [], 'pri' => []];
    $acc = [];
    $unmapped = ['count' => 0, 'cur' => 0.0, 'pri' => 0.0];
    $tbDiff = ['cur' => 0.0, 'pri' => 0.0];

    foreach ($lines as $l) {
        $cur = (float)$l['debit'] - (float)$l['credit'];
        if ($adjusted) $cur += $adjNet[$l['account_code']] ?? 0.0;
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
        $sign = FS_CAPTIONS[$cap][3] === 'dr' ? 1 : -1;
        $c['cur'][$cap] = ($c['cur'][$cap] ?? 0.0) + $sign * $cur;
        $c['pri'][$cap] = ($c['pri'][$cap] ?? 0.0) + $sign * $pri;
        $acc[$cap][] = [$l['account_code'], $l['account_name'], $sign * $cur, $sign * $pri];
    }

    $fs = ['c' => $c, 'acc' => $acc, 'unmapped' => $unmapped, 'tbdiff' => $tbDiff, 'profit' => ['cur' => 0.0, 'pri' => 0.0]];

    foreach (['cur', 'pri'] as $y) {
        $v = static fn(string $k): float => $fs['c'][$y][$k] ?? 0.0;
        $profit = $v('REVENUE') - $v('COGS') + $v('OTHER_INC') - $v('SELL_EXP') - $v('ADMIN_EXP')
                - $v('DEPREC') - $v('OTHER_EXP') - $v('FIN_COST') - $v('TAX_EXP');
        $fs['profit'][$y] = $profit;
        $fs['c'][$y]['RET_EARN'] = $v('RET_EARN') + $profit;
        $fs['acc']['RET_EARN'][] = ['', 'Profit / (loss) for the year (' . ($y === 'cur' ? 'current' : 'prior') . ')', $y === 'cur' ? $profit : 0.0, $y === 'pri' ? $profit : 0.0];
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
    foreach (FS_CAPTIONS as $code => $c) if ($c[4] === 'investing') $invDelta += $delta($code);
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
 * Rendering helpers
 * ---------------------------------------------------------------------- */
function fs_tr(string $label, ?float $cur, ?float $pri, string $note = '', string $style = ''): void
{
    $cls = match ($style) {
        'total' => 'fw-bold border-top',
        'grand' => 'fw-bold border-top border-bottom border-dark bg-light',
        'head'  => 'fw-bold text-uppercase small text-muted',
        default => '',
    };
    echo '<tr class="' . $cls . '"><td>' . h($label) . '</td><td class="text-center">' . h($note) . '</td>';
    echo '<td class="text-end">' . ($cur === null ? '' : h(fs_n($cur))) . '</td>';
    echo '<td class="text-end">' . ($pri === null ? '' : h(fs_n($pri))) . '</td></tr>';
}

function fs_stmt_open(string $client, string $title, string $dateLine, string $yc, string $yp): void
{
    echo '<div class="fs-statement mb-4"><div class="text-center mb-2">';
    echo '<div class="fw-bold">' . h($client) . '</div><div class="fw-bold">' . h($title) . '</div>';
    echo '<div class="small text-muted">' . h($dateLine) . '</div></div>';
    echo '<table class="table table-sm align-middle mb-0"><thead class="table-light"><tr>';
    echo '<th></th><th class="text-center" style="width:60px">Note</th>';
    echo '<th class="text-end" style="width:150px">' . h($yc) . '<br><small>' . FS_CURRENCY . '</small></th>';
    echo '<th class="text-end" style="width:150px">' . h($yp) . '<br><small>' . FS_CURRENCY . '</small></th>';
    echo '</tr></thead><tbody>';
}

function fs_stmt_close(): void { echo '</tbody></table></div>'; }

function fs_render_sofp(array $fs, string $client, string $yc, string $yp): void
{
    fs_stmt_open($client, 'STATEMENT OF FINANCIAL POSITION', 'As at ' . date('j F', strtotime("2000-" . FS_YEAR_END)) . ' ' . $yc, $yc, $yp);
    $block = static function (string $sec) use ($fs): void {
        fs_tr(FS_SECTIONS[$sec], null, null, '', 'head');
        foreach (FS_CAPTIONS as $code => $c) {
            if ($c[1] !== $sec) continue;
            fs_tr('   ' . $c[2], fs_v($fs, $code, 'cur'), fs_v($fs, $code, 'pri'), fs_note_ref($code));
        }
        fs_tr('Total ' . strtolower(FS_SECTIONS[$sec]), fs_section($fs, $sec, 'cur'), fs_section($fs, $sec, 'pri'), '', 'total');
    };
    $block('NCA'); $block('CA');
    $ta = static fn(string $y): float => fs_section($fs, 'NCA', $y) + fs_section($fs, 'CA', $y);
    fs_tr('TOTAL ASSETS', $ta('cur'), $ta('pri'), '', 'grand');
    $block('EQ'); $block('NCL'); $block('CL');
    $tel = static fn(string $y): float => fs_section($fs, 'EQ', $y) + fs_section($fs, 'NCL', $y) + fs_section($fs, 'CL', $y);
    fs_tr('TOTAL EQUITY AND LIABILITIES', $tel('cur'), $tel('pri'), '', 'grand');
    fs_stmt_close();
}

function fs_render_pl(array $fs, string $client, string $yc, string $yp): void
{
    fs_stmt_open($client, 'STATEMENT OF PROFIT OR LOSS AND OTHER COMPREHENSIVE INCOME', 'For the year ended ' . date('j F', strtotime("2000-" . FS_YEAR_END)) . ' ' . $yc, $yc, $yp);
    $v = static fn(string $k, string $y): float => fs_v($fs, $k, $y);
    $line = static function (string $code, int $sign = 1) use ($v): void {
        fs_tr(fs_caption_label($code), $sign * $v($code, 'cur'), $sign * $v($code, 'pri'), fs_note_ref($code));
    };
    $gp  = static fn(string $y): float => $v('REVENUE', $y) - $v('COGS', $y);
    $opr = static fn(string $y): float => $gp($y) + $v('OTHER_INC', $y) - $v('SELL_EXP', $y) - $v('ADMIN_EXP', $y) - $v('DEPREC', $y) - $v('OTHER_EXP', $y);
    $pbt = static fn(string $y): float => $opr($y) - $v('FIN_COST', $y);

    $line('REVENUE'); $line('COGS', -1);
    fs_tr('Gross profit', $gp('cur'), $gp('pri'), '', 'total');
    $line('OTHER_INC'); $line('SELL_EXP', -1); $line('ADMIN_EXP', -1); $line('DEPREC', -1); $line('OTHER_EXP', -1);
    fs_tr('Operating profit', $opr('cur'), $opr('pri'), '', 'total');
    $line('FIN_COST', -1);
    fs_tr('Profit before tax', $pbt('cur'), $pbt('pri'), '', 'total');
    $line('TAX_EXP', -1);
    fs_tr('PROFIT / (LOSS) FOR THE YEAR', $fs['profit']['cur'], $fs['profit']['pri'], '', 'grand');
    fs_tr('Other comprehensive income', 0.0, 0.0);
    fs_tr('TOTAL COMPREHENSIVE INCOME FOR THE YEAR', $fs['profit']['cur'], $fs['profit']['pri'], '', 'grand');
    fs_stmt_close();
}

function fs_render_cf(array $fs, string $client, string $yc, string $yp): void
{
    $cf = fs_cashflow($fs);
    fs_stmt_open($client, 'STATEMENT OF CASH FLOWS (INDIRECT METHOD)', 'For the year ended ' . date('j F', strtotime("2000-" . FS_YEAR_END)) . ' ' . $yc, $yc, '');
    fs_tr('Cash flows from operating activities', null, null, '', 'head');
    foreach ($cf['op'] as [$l, $a]) fs_tr('   ' . $l, $a, null);
    fs_tr('Net cash from operating activities', $cf['cfo'], null, '', 'total');
    fs_tr('Cash flows from investing activities', null, null, '', 'head');
    foreach ($cf['inv'] as [$l, $a]) fs_tr('   ' . $l, $a, null);
    fs_tr('Net cash used in investing activities', $cf['cfi'], null, '', 'total');
    fs_tr('Cash flows from financing activities', null, null, '', 'head');
    foreach ($cf['fin'] as [$l, $a]) fs_tr('   ' . $l, $a, null);
    fs_tr('Net cash from / (used in) financing activities', $cf['cff'], null, '', 'total');
    fs_tr('Net increase / (decrease) in cash and cash equivalents', $cf['net'], null, '', 'total');
    fs_tr('Cash and cash equivalents at beginning of year', $cf['open'], null);
    fs_tr('CASH AND CASH EQUIVALENTS AT END OF YEAR', $cf['close'], null, '9', 'grand');
    fs_stmt_close();
    echo '<p class="small text-muted">Derived from movements between the current and prior-year balance sheets. Interest and tax are included in profit and settled through working-capital movements.</p>';
}

function fs_render_note(string $key, array $def, array $fs, array $row, string $client, string $yc, string $yp): void
{
    $title = $row['title'] ?? $def[1];
    $text  = $row['narrative'] ?? str_replace('{client}', $client, $def[3]);
    echo '<div class="mb-4 fs-note"><h6 class="fw-bold">' . (int)$def[0] . '. ' . h($title) . '</h6>';
    if (trim((string)$text) !== '') echo '<p class="small" style="white-space:pre-line">' . h($text) . '</p>';
    $any = false;
    foreach ($def[2] as $cap) if (!empty($fs['acc'][$cap])) $any = true;
    if ($any) {
        echo '<table class="table table-sm table-bordered small mb-0"><thead class="table-light"><tr><th>Account</th><th class="text-end" style="width:140px">' . h($yc) . '</th><th class="text-end" style="width:140px">' . h($yp) . '</th></tr></thead><tbody>';
        $tc = $tp = 0.0;
        foreach ($def[2] as $cap) {
            if (count($def[2]) > 1 && !empty($fs['acc'][$cap])) echo '<tr class="table-light"><td colspan="3" class="fw-semibold">' . h(fs_caption_label($cap)) . '</td></tr>';
            foreach ($fs['acc'][$cap] ?? [] as [$code, $name, $cur, $pri]) {
                echo '<tr><td>' . h(trim($code . ' ' . $name)) . '</td><td class="text-end">' . h(fs_n($cur)) . '</td><td class="text-end">' . h(fs_n($pri)) . '</td></tr>';
                $tc += $cur; $tp += $pri;
            }
        }
        echo '<tr class="fw-bold"><td>Total</td><td class="text-end">' . h(fs_n($tc)) . '</td><td class="text-end">' . h(fs_n($tp)) . '</td></tr></tbody></table>';
    }
    echo '</div>';
}

/* -------------------------------------------------------------------------
 * Request setup
 * ---------------------------------------------------------------------- */
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$csrf   = (string)$_SESSION['csrf_token'];
$planId = (int)filter_input(INPUT_GET, 'plan_id', FILTER_VALIDATE_INT);
if ($planId <= 0) { header('Location: ' . FS_SCORECARD_URL); exit; }

$tab = (string)($_GET['tab'] ?? 'tb');
if (!isset(FS_TABS[$tab])) $tab = 'tb';
$adjusted = ($_GET['basis'] ?? 'adjusted') !== 'unadjusted';
$base = 'financial_statement.php?plan_id=' . $planId;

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
if (!$plan) { header('Location: ' . FS_SCORECARD_URL . '?error=plan_not_found'); exit; }

$client = (string)$plan['company_name'];
$year   = (int)($plan['audit_year'] ?: date('Y'));
$yc     = (string)$year;
$yp     = (string)($year - 1);
$yearStart = "$year-01-01";
$yearEnd   = "$year-" . FS_YEAR_END;

/* -------------------------------------------------------------------------
 * POST actions
 * ---------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postTab = (string)($_POST['tab'] ?? $tab);
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
            throw new FsValidation('Your session has expired. Please reload the page and try again.');
        }
        $action = (string)($_POST['action'] ?? '');
        $msg = 'Saved.';

        switch ($action) {
            case 'save_tb':
                $conn->beginTransaction();
                $upd = $conn->prepare('UPDATE fs_tb_lines SET account_name=?, debit=?, credit=?, prior_debit=?, prior_credit=?, caption_code=? WHERE line_id=? AND plan_id=?');
                $del = $conn->prepare('DELETE FROM fs_tb_lines WHERE line_id=? AND plan_id=?');
                foreach ((array)($_POST['rows'] ?? []) as $id => $r) {
                    $id = (int)$id;
                    if (!empty($r['delete'])) { $del->execute([$id, $planId]); continue; }
                    $cap = (string)($r['caption'] ?? '');
                    $upd->execute([mb_substr(trim((string)$r['name']), 0, 200), fs_num($r['debit'] ?? 0), fs_num($r['credit'] ?? 0),
                        fs_num($r['pdebit'] ?? 0), fs_num($r['pcredit'] ?? 0), isset(FS_CAPTIONS[$cap]) ? $cap : null, $id, $planId]);
                }
                $n = (array)($_POST['new'] ?? []);
                if (trim((string)($n['code'] ?? '')) !== '') {
                    $cap = (string)($n['caption'] ?? '');
                    $conn->prepare('INSERT INTO fs_tb_lines (plan_id, account_code, account_name, debit, credit, prior_debit, prior_credit, caption_code) VALUES (?,?,?,?,?,?,?,?)')
                         ->execute([$planId, mb_substr(trim((string)$n['code']), 0, 30), mb_substr(trim((string)($n['name'] ?? '')), 0, 200),
                            fs_num($n['debit'] ?? 0), fs_num($n['credit'] ?? 0), fs_num($n['pdebit'] ?? 0), fs_num($n['pcredit'] ?? 0),
                            isset(FS_CAPTIONS[$cap]) ? $cap : null]);
                }
                $conn->commit();
                $msg = 'Trial balance saved.';
                break;

            case 'import_tb':
                $rows = fs_read_csv('csv');
                $ins = $conn->prepare('INSERT INTO fs_tb_lines (plan_id, account_code, account_name, debit, credit, prior_debit, prior_credit)
                    VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE account_name=VALUES(account_name), debit=VALUES(debit), credit=VALUES(credit),
                    prior_debit=VALUES(prior_debit), prior_credit=VALUES(prior_credit)');
                $conn->beginTransaction();
                $count = 0;
                foreach ($rows as $i => $r) {
                    $code = trim((string)($r[0] ?? ''));
                    if ($code === '' || ($i === 0 && !is_numeric(str_replace(',', '', (string)($r[2] ?? ''))) && (string)($r[2] ?? '') !== '')) continue; // header
                    $ins->execute([$planId, mb_substr($code, 0, 30), mb_substr(trim((string)($r[1] ?? '')), 0, 200),
                        fs_num($r[2] ?? 0), fs_num($r[3] ?? 0), fs_num($r[4] ?? 0), fs_num($r[5] ?? 0)]);
                    $count++;
                }
                $conn->commit();
                $msg = "$count trial balance lines imported.";
                break;

            case 'import_gl':
                $rows = fs_read_csv('csv');
                $ins = $conn->prepare('INSERT INTO fs_gl_entries (plan_id, entry_date, account_code, account_name, description, reference, debit, credit) VALUES (?,?,?,?,?,?,?,?)');
                $conn->beginTransaction();
                $count = $skipped = 0;
                foreach ($rows as $r) {
                    $d = DateTime::createFromFormat('Y-m-d', trim((string)($r[0] ?? '')));
                    $code = trim((string)($r[1] ?? ''));
                    if (!$d || $code === '') { $skipped++; continue; }
                    $ins->execute([$planId, $d->format('Y-m-d'), mb_substr($code, 0, 30), mb_substr(trim((string)($r[2] ?? '')), 0, 200),
                        mb_substr(trim((string)($r[3] ?? '')), 0, 255), mb_substr(trim((string)($r[4] ?? '')), 0, 60), fs_num($r[5] ?? 0), fs_num($r[6] ?? 0)]);
                    $count++;
                }
                $conn->commit();
                $msg = "$count GL entries imported" . ($skipped ? " ($skipped rows skipped – check date format YYYY-MM-DD)." : '.');
                break;

            case 'clear_gl':
                $conn->prepare('DELETE FROM fs_gl_entries WHERE plan_id=?')->execute([$planId]);
                $msg = 'General ledger cleared.';
                break;

            case 'build_tb':
                // Balance-sheet accounts: cumulative to year end. P&L accounts: current year only.
                $capMap = $conn->prepare('SELECT account_code, caption_code FROM fs_tb_lines WHERE plan_id=?');
                $capMap->execute([$planId]);
                $stmtOf = [];
                foreach ($capMap->fetchAll(PDO::FETCH_ASSOC) as $m) {
                    $stmtOf[$m['account_code']] = FS_CAPTIONS[$m['caption_code'] ?? '']['0'] ?? 'BS';
                }
                $g = $conn->prepare('SELECT account_code, MAX(account_name) AS nm,
                        SUM(CASE WHEN entry_date <= ? THEN debit - credit ELSE 0 END) AS cum,
                        SUM(CASE WHEN entry_date BETWEEN ? AND ? THEN debit - credit ELSE 0 END) AS ytd
                    FROM fs_gl_entries WHERE plan_id=? GROUP BY account_code');
                $g->execute([$yearEnd, $yearStart, $yearEnd, $planId]);
                $up = $conn->prepare('INSERT INTO fs_tb_lines (plan_id, account_code, account_name, debit, credit) VALUES (?,?,?,?,?)
                    ON DUPLICATE KEY UPDATE debit=VALUES(debit), credit=VALUES(credit)');
                $conn->beginTransaction();
                $count = 0;
                foreach ($g->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $net = ($stmtOf[$r['account_code']] ?? 'BS') === 'PL' ? (float)$r['ytd'] : (float)$r['cum'];
                    $up->execute([$planId, $r['account_code'], (string)($r['nm'] ?? ''), $net > 0 ? $net : 0, $net < 0 ? -$net : 0]);
                    $count++;
                }
                $conn->commit();
                $msg = "Trial balance rebuilt from the general ledger ($count accounts). Prior-year columns were not changed.";
                break;

            case 'auto_map':
                $sel = $conn->prepare("SELECT line_id, account_name FROM fs_tb_lines WHERE plan_id=? AND (caption_code IS NULL OR caption_code='')");
                $sel->execute([$planId]);
                $set = $conn->prepare('UPDATE fs_tb_lines SET caption_code=? WHERE line_id=?');
                $count = 0;
                foreach ($sel->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    foreach (FS_AUTOMAP as [$rx, $cap]) {
                        if (preg_match($rx, (string)$r['account_name'])) { $set->execute([$cap, $r['line_id']]); $count++; break; }
                    }
                }
                $msg = "$count accounts mapped by keyword. Review every mapping before relying on the statements.";
                break;

            case 'add_adj':
                $code = trim((string)($_POST['account_code'] ?? ''));
                $chk = $conn->prepare('SELECT COUNT(*) FROM fs_tb_lines WHERE plan_id=? AND account_code=?');
                $chk->execute([$planId, $code]);
                if ((int)$chk->fetchColumn() === 0) throw new FsValidation('The account code must exist in the trial balance.');
                $dr = fs_num($_POST['debit'] ?? 0); $cr = fs_num($_POST['credit'] ?? 0);
                if (($dr <= 0 && $cr <= 0) || ($dr > 0 && $cr > 0)) throw new FsValidation('Enter either a debit or a credit amount.');
                $conn->prepare('INSERT INTO fs_adjustments (plan_id, adj_ref, account_code, debit, credit, description) VALUES (?,?,?,?,?,?)')
                     ->execute([$planId, mb_substr(trim((string)($_POST['adj_ref'] ?? 'AJE-1')), 0, 30), $code, $dr, $cr, mb_substr(trim((string)($_POST['description'] ?? '')), 0, 255)]);
                $msg = 'Adjustment posted.';
                break;

            case 'del_adj':
                $conn->prepare('DELETE FROM fs_adjustments WHERE adj_id=? AND plan_id=?')->execute([(int)($_POST['adj_id'] ?? 0), $planId]);
                $msg = 'Adjustment removed.';
                break;

            case 'save_note':
            case 'reset_note':
                $key = (string)($_POST['note_key'] ?? '');
                if (!isset(FS_NOTES[$key])) throw new FsValidation('Unknown note.');
                if ($action === 'reset_note') {
                    $conn->prepare('DELETE FROM fs_notes WHERE plan_id=? AND note_key=?')->execute([$planId, $key]);
                    $msg = 'Note reset to the default text.';
                } else {
                    $conn->prepare('INSERT INTO fs_notes (plan_id, note_key, title, narrative) VALUES (?,?,?,?)
                        ON DUPLICATE KEY UPDATE title=VALUES(title), narrative=VALUES(narrative)')
                         ->execute([$planId, $key, mb_substr(trim((string)($_POST['title'] ?? FS_NOTES[$key][1])), 0, 200), (string)($_POST['narrative'] ?? '')]);
                    $msg = 'Note saved.';
                }
                break;

            default:
                throw new FsValidation('Unknown action.');
        }
        $_SESSION['fs_flash'] = $msg;
        header("Location: {$base}&tab=" . urlencode($postTab) . '&basis=' . ($adjusted ? 'adjusted' : 'unadjusted'));
        exit;
    } catch (FsValidation $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        $errors[] = $e->getMessage();
        $tab = $postTab;
    } catch (PDOException $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log('FS save error: ' . $e->getMessage());
        $errors[] = $e->getCode() === '23000'
            ? 'Duplicate account code – each account code can appear only once per engagement.'
            : 'Unable to save. Please check your data and try again.';
        $tab = $postTab;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log('FS error: ' . $e->getMessage());
        $errors[] = 'An unexpected error occurred.';
        $tab = $postTab;
    }
}

/* -------------------------------------------------------------------------
 * Load data
 * ---------------------------------------------------------------------- */
try {
    $q = $conn->prepare('SELECT * FROM fs_tb_lines WHERE plan_id=? ORDER BY account_code');
    $q->execute([$planId]);
    $lines = $q->fetchAll(PDO::FETCH_ASSOC);

    $q = $conn->prepare('SELECT * FROM fs_adjustments WHERE plan_id=? ORDER BY adj_ref, adj_id');
    $q->execute([$planId]);
    $adjustments = $q->fetchAll(PDO::FETCH_ASSOC);

    $q = $conn->prepare('SELECT * FROM fs_notes WHERE plan_id=?');
    $q->execute([$planId]);
    $noteRows = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $n) $noteRows[$n['note_key']] = $n;
} catch (PDOException $e) {
    error_log('FS load: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load financial statement data. Has financial_statements_schema.sql been run?');
}

$adjNet = [];
$adjDr = $adjCr = 0.0;
foreach ($adjustments as $a) {
    $adjNet[$a['account_code']] = ($adjNet[$a['account_code']] ?? 0.0) + (float)$a['debit'] - (float)$a['credit'];
    $adjDr += (float)$a['debit'];
    $adjCr += (float)$a['credit'];
}

$fs  = fs_compute($lines, $adjNet, $adjusted);
$cf  = fs_cashflow($fs);
$bsDiff = ['cur' => 0.0, 'pri' => 0.0];
foreach (['cur', 'pri'] as $y) {
    $bsDiff[$y] = (fs_section($fs, 'NCA', $y) + fs_section($fs, 'CA', $y))
                - (fs_section($fs, 'EQ', $y) + fs_section($fs, 'NCL', $y) + fs_section($fs, 'CL', $y));
}
$ok = static fn(float $d): bool => abs($d) < 0.01;

/* -------------------------------------------------------------------------
 * Output
 * ---------------------------------------------------------------------- */
$pageTitle = 'Financial Statements - ' . $client;
if (is_file($hf = __DIR__ . '/../../includes/header-1.php')) require_once $hf;

$hidden = '<input type="hidden" name="csrf_token" value="' . h($csrf) . '"><input type="hidden" name="tab" value="' . h($tab) . '">';
?>
<style>
@media print {
    .no-print { display: none !important; }
    body { background:#fff !important; color:#000 !important; font-size:10pt; }
    .fs-statement { page-break-after: always; }
    @page { margin: 15mm; }
}
.fs-statement table td { padding-top:.2rem; padding-bottom:.2rem; }
</style>

<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2 no-print">
        <div>
            <h5 class="fw-bold mb-0"><i class="bi bi-journal-text text-primary me-2"></i><?= h($client) ?> — Financial Statements Builder</h5>
            <small class="text-muted"><?= h($plan['engagement_title']) ?> · Year ended <?= h(date('j F', strtotime('2000-' . FS_YEAR_END))) ?> <?= h($yc) ?> · <?= FS_CURRENCY ?></small>
        </div>
        <div class="d-flex gap-2">
            <a href="<?= h(FS_SCORECARD_URL . '?plan_id=' . $planId) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i> Scorecard</a>
            <div class="btn-group btn-group-sm" role="group" aria-label="Basis">
                <a class="btn btn-<?= $adjusted ? 'primary' : 'outline-primary' ?>" href="<?= h("{$base}&tab={$tab}&basis=adjusted") ?>">Adjusted</a>
                <a class="btn btn-<?= $adjusted ? 'outline-primary' : 'primary' ?>" href="<?= h("{$base}&tab={$tab}&basis=unadjusted") ?>">Unadjusted</a>
            </div>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3 no-print">
        <?php foreach (FS_TABS as $k => $label): ?>
            <li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="<?= h("{$base}&tab={$k}&basis=" . ($adjusted ? 'adjusted' : 'unadjusted')) ?>"><?= h($label) ?></a></li>
        <?php endforeach; ?>
    </ul>

    <?php foreach ($errors as $m): ?><div class="alert alert-danger py-2 no-print" role="alert"><?= h($m) ?></div><?php endforeach; ?>
    <?php if ($flash !== ''): ?><div class="alert alert-success py-2 no-print" role="status"><?= h($flash) ?></div><?php endif; ?>

    <?php /* ----------------------- Integrity checks ----------------------- */ ?>
    <div class="card border-0 shadow-sm mb-3 no-print">
        <div class="card-body py-2 small d-flex flex-wrap gap-3">
            <?php
            $checks = [
                'TB balances (current)'  => $ok($fs['tbdiff']['cur']),
                'TB balances (prior)'    => $ok($fs['tbdiff']['pri']),
                'Balance sheet balances (current)' => $ok($bsDiff['cur']),
                'Balance sheet balances (prior)'   => $ok($bsDiff['pri']),
                'Cash flow reconciles'   => $ok($cf['diff']),
                'Adjustments balanced'   => $ok($adjDr - $adjCr),
                'All accounts mapped (' . $fs['unmapped']['count'] . ' unmapped)' => $fs['unmapped']['count'] === 0,
            ];
            foreach ($checks as $label => $pass): ?>
                <span><i class="bi bi-<?= $pass ? 'check-circle-fill text-success' : 'x-circle-fill text-danger' ?>"></i> <?= h($label) ?></span>
            <?php endforeach; ?>
        </div>
    </div>

<?php if ($tab === 'tb'): ?>
    <div class="row g-3 mb-3 no-print">
        <div class="col-lg-6">
            <form method="POST" enctype="multipart/form-data" class="card border-0 shadow-sm h-100">
                <?= $hidden ?><input type="hidden" name="action" value="import_tb">
                <div class="card-body">
                    <h6 class="fw-bold">Import trial balance (CSV)</h6>
                    <p class="small text-muted mb-2">Columns: <code>account_code, account_name, debit, credit, prior_debit, prior_credit</code>. Existing codes are updated; mappings are kept.</p>
                    <div class="input-group input-group-sm"><input type="file" name="csv" accept=".csv" class="form-control" required><button class="btn btn-primary">Import</button></div>
                </div>
            </form>
        </div>
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100"><div class="card-body d-flex flex-column gap-2">
                <h6 class="fw-bold mb-0">Quick actions</h6>
                <form method="POST" class="d-inline"><?= $hidden ?><input type="hidden" name="action" value="build_tb">
                    <button class="btn btn-sm btn-outline-primary" onclick="return confirm('Rebuild current-year debit/credit from the general ledger? Manual edits to those columns will be overwritten.')"><i class="bi bi-arrow-repeat"></i> Build current-year TB from General Ledger</button></form>
                <form method="POST" class="d-inline"><?= $hidden ?><input type="hidden" name="action" value="auto_map">
                    <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-magic"></i> Auto-map unmapped accounts (keyword suggestion)</button></form>
            </div></div>
        </div>
    </div>

    <form method="POST" class="card border-0 shadow-sm mb-3 no-print">
        <?= $hidden ?><input type="hidden" name="action" value="save_tb">
        <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
            <strong class="small">Trial balance &amp; caption mapping (<?= count($lines) ?> accounts)</strong>
            <button class="btn btn-sm btn-primary"><i class="bi bi-save"></i> Save</button>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0" style="font-size:12px">
                <thead class="table-light"><tr>
                    <th style="width:100px">Code</th><th>Account name</th>
                    <th style="width:120px">Debit <?= h($yc) ?></th><th style="width:120px">Credit <?= h($yc) ?></th>
                    <th style="width:120px">Debit <?= h($yp) ?></th><th style="width:120px">Credit <?= h($yp) ?></th>
                    <th style="width:240px">FS caption</th><th style="width:40px">Del</th></tr></thead>
                <tbody>
                <?php $sd = $sc = $spd = $spc = 0.0; foreach ($lines as $l): $id = (int)$l['line_id'];
                    $sd += (float)$l['debit']; $sc += (float)$l['credit']; $spd += (float)$l['prior_debit']; $spc += (float)$l['prior_credit']; ?>
                    <tr class="<?= empty($l['caption_code']) ? 'table-warning' : '' ?>">
                        <td><?= h($l['account_code']) ?></td>
                        <td><input name="rows[<?= $id ?>][name]" value="<?= h($l['account_name']) ?>" class="form-control form-control-sm"></td>
                        <td><input name="rows[<?= $id ?>][debit]" value="<?= h($l['debit']) ?>" class="form-control form-control-sm text-end"></td>
                        <td><input name="rows[<?= $id ?>][credit]" value="<?= h($l['credit']) ?>" class="form-control form-control-sm text-end"></td>
                        <td><input name="rows[<?= $id ?>][pdebit]" value="<?= h($l['prior_debit']) ?>" class="form-control form-control-sm text-end"></td>
                        <td><input name="rows[<?= $id ?>][pcredit]" value="<?= h($l['prior_credit']) ?>" class="form-control form-control-sm text-end"></td>
                        <td><select name="rows[<?= $id ?>][caption]" class="form-select form-select-sm"><?= fs_caption_options($l['caption_code']) ?></select></td>
                        <td class="text-center"><input type="checkbox" name="rows[<?= $id ?>][delete]" value="1" aria-label="Delete"></td>
                    </tr>
                <?php endforeach; ?>
                    <tr class="table-light fw-bold"><td colspan="2" class="text-end">Totals (as uploaded)</td>
                        <td class="text-end"><?= h(fs_n($sd)) ?></td><td class="text-end"><?= h(fs_n($sc)) ?></td>
                        <td class="text-end"><?= h(fs_n($spd)) ?></td><td class="text-end"><?= h(fs_n($spc)) ?></td><td colspan="2"></td></tr>
                    <tr class="table-info">
                        <td><input name="new[code]" placeholder="New code" class="form-control form-control-sm"></td>
                        <td><input name="new[name]" placeholder="New account name" class="form-control form-control-sm"></td>
                        <td><input name="new[debit]" class="form-control form-control-sm text-end"></td>
                        <td><input name="new[credit]" class="form-control form-control-sm text-end"></td>
                        <td><input name="new[pdebit]" class="form-control form-control-sm text-end"></td>
                        <td><input name="new[pcredit]" class="form-control form-control-sm text-end"></td>
                        <td><select name="new[caption]" class="form-select form-select-sm"><?= fs_caption_options(null) ?></select></td><td></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </form>

<?php elseif ($tab === 'gl'):
    $tot = $conn->prepare('SELECT COUNT(*) n, COALESCE(SUM(debit),0) d, COALESCE(SUM(credit),0) c FROM fs_gl_entries WHERE plan_id=?');
    $tot->execute([$planId]);
    $gt = $tot->fetch(PDO::FETCH_ASSOC);
    $gq = $conn->prepare('SELECT * FROM fs_gl_entries WHERE plan_id=? ORDER BY entry_date DESC, entry_id DESC LIMIT 200');
    $gq->execute([$planId]);
    $glRows = $gq->fetchAll(PDO::FETCH_ASSOC); ?>
    <div class="row g-3 mb-3 no-print">
        <div class="col-lg-8">
            <form method="POST" enctype="multipart/form-data" class="card border-0 shadow-sm h-100">
                <?= $hidden ?><input type="hidden" name="action" value="import_gl">
                <div class="card-body">
                    <h6 class="fw-bold">Import general ledger (CSV)</h6>
                    <p class="small text-muted mb-2">Columns: <code>date (YYYY-MM-DD), account_code, account_name, description, reference, debit, credit</code>. Include opening balances as postings so balance-sheet accounts accumulate correctly. Then use “Build current-year TB from General Ledger” on the Trial Balance tab.</p>
                    <div class="input-group input-group-sm"><input type="file" name="csv" accept=".csv" class="form-control" required><button class="btn btn-primary">Import</button></div>
                </div>
            </form>
        </div>
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100"><div class="card-body small">
                <div><strong><?= number_format((int)$gt['n']) ?></strong> entries</div>
                <div>Debits: <strong><?= h(fs_n((float)$gt['d'])) ?></strong></div>
                <div>Credits: <strong><?= h(fs_n((float)$gt['c'])) ?></strong></div>
                <form method="POST" class="mt-2"><?= $hidden ?><input type="hidden" name="action" value="clear_gl">
                    <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete all imported GL entries for this engagement?')">Clear GL</button></form>
            </div></div>
        </div>
    </div>
    <div class="card border-0 shadow-sm no-print"><div class="table-responsive">
        <table class="table table-sm table-striped mb-0" style="font-size:12px">
            <thead class="table-light"><tr><th>Date</th><th>Account</th><th>Description</th><th>Ref</th><th class="text-end">Debit</th><th class="text-end">Credit</th></tr></thead>
            <tbody>
            <?php foreach ($glRows as $g): ?>
                <tr><td><?= h($g['entry_date']) ?></td><td><?= h(trim($g['account_code'] . ' ' . $g['account_name'])) ?></td><td><?= h($g['description']) ?></td><td><?= h($g['reference']) ?></td>
                    <td class="text-end"><?= h(fs_n((float)$g['debit'])) ?></td><td class="text-end"><?= h(fs_n((float)$g['credit'])) ?></td></tr>
            <?php endforeach; if (!$glRows): ?><tr><td colspan="6" class="text-center text-muted py-3">No GL entries imported yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div><div class="card-footer small text-muted">Showing the latest 200 entries.</div></div>

<?php elseif ($tab === 'adj'): ?>
    <form method="POST" class="card border-0 shadow-sm mb-3 no-print">
        <?= $hidden ?><input type="hidden" name="action" value="add_adj">
        <div class="card-body">
            <h6 class="fw-bold">Post audit adjustment</h6>
            <div class="row g-2 align-items-end">
                <div class="col-md-2"><label class="form-label small mb-0">Ref</label><input name="adj_ref" value="AJE-1" class="form-control form-control-sm" required></div>
                <div class="col-md-3"><label class="form-label small mb-0">Account code</label>
                    <input name="account_code" list="tb-accounts" class="form-control form-control-sm" required>
                    <datalist id="tb-accounts"><?php foreach ($lines as $l): ?><option value="<?= h($l['account_code']) ?>"><?= h($l['account_name']) ?></option><?php endforeach; ?></datalist></div>
                <div class="col-md-2"><label class="form-label small mb-0">Debit</label><input name="debit" class="form-control form-control-sm text-end"></div>
                <div class="col-md-2"><label class="form-label small mb-0">Credit</label><input name="credit" class="form-control form-control-sm text-end"></div>
                <div class="col-md-3"><label class="form-label small mb-0">Description</label><input name="description" class="form-control form-control-sm"></div>
            </div>
            <button class="btn btn-sm btn-primary mt-2"><i class="bi bi-plus-circle"></i> Post line</button>
            <span class="small text-muted ms-2">Post each side of an entry as a separate line using the same reference.</span>
        </div>
    </form>
    <div class="card border-0 shadow-sm no-print"><div class="table-responsive">
        <table class="table table-sm mb-0" style="font-size:12px">
            <thead class="table-light"><tr><th>Ref</th><th>Account</th><th>Description</th><th class="text-end">Debit</th><th class="text-end">Credit</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($adjustments as $a): ?>
                <tr><td><?= h($a['adj_ref']) ?></td><td><?= h($a['account_code']) ?></td><td><?= h($a['description']) ?></td>
                    <td class="text-end"><?= h(fs_n((float)$a['debit'])) ?></td><td class="text-end"><?= h(fs_n((float)$a['credit'])) ?></td>
                    <td class="text-end"><form method="POST" class="d-inline"><?= $hidden ?><input type="hidden" name="action" value="del_adj"><input type="hidden" name="adj_id" value="<?= (int)$a['adj_id'] ?>">
                        <button class="btn btn-sm btn-link text-danger p-0" onclick="return confirm('Remove this adjustment line?')"><i class="bi bi-trash"></i></button></form></td></tr>
            <?php endforeach; if (!$adjustments): ?><tr><td colspan="6" class="text-center text-muted py-3">No adjustments posted.</td></tr><?php endif; ?>
                <tr class="fw-bold table-light"><td colspan="3" class="text-end">Total</td><td class="text-end"><?= h(fs_n($adjDr)) ?></td><td class="text-end"><?= h(fs_n($adjCr)) ?></td><td></td></tr>
            </tbody>
        </table>
    </div></div>

<?php elseif ($tab === 'fs'): ?>
    <div class="d-flex justify-content-end mb-2 no-print"><a class="btn btn-sm btn-outline-dark" href="<?= h("{$base}&tab=pack&basis=" . ($adjusted ? 'adjusted' : 'unadjusted')) ?>"><i class="bi bi-printer"></i> Open print pack</a></div>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body"><?php fs_render_sofp($fs, $client, $yc, $yp); ?></div></div>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body"><?php fs_render_pl($fs, $client, $yc, $yp); ?></div></div>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body"><?php fs_render_cf($fs, $client, $yc, $yp); ?></div></div>

<?php elseif ($tab === 'notes'): ?>
    <p class="small text-muted no-print">Narrative text is editable. Account breakdown tables are generated live from the mapped trial balance, so figures always agree with the statements.</p>
    <?php foreach (FS_NOTES as $key => $def):
        $row = $noteRows[$key] ?? []; ?>
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <?php fs_render_note($key, $def, $fs, $row, $client, $yc, $yp); ?>
            <details class="no-print"><summary class="small text-primary" style="cursor:pointer">Edit note <?= (int)$def[0] ?></summary>
                <form method="POST" class="mt-2"><?= $hidden ?><input type="hidden" name="note_key" value="<?= h($key) ?>">
                    <input name="title" value="<?= h($row['title'] ?? $def[1]) ?>" class="form-control form-control-sm mb-2">
                    <textarea name="narrative" rows="6" class="form-control form-control-sm mb-2"><?= h($row['narrative'] ?? str_replace('{client}', $client, $def[3])) ?></textarea>
                    <button name="action" value="save_note" class="btn btn-sm btn-primary">Save note</button>
                    <button name="action" value="reset_note" class="btn btn-sm btn-outline-secondary" onclick="return confirm('Reset to default text?')">Reset to default</button>
                </form></details>
        </div></div>
    <?php endforeach; ?>

<?php else: /* pack */ ?>
    <div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-dark" onclick="window.print()"><i class="bi bi-printer"></i> Print / Save as PDF</button></div>
    <div class="fs-statement text-center py-5">
        <h3 class="fw-bold"><?= h(strtoupper($client)) ?></h3>
        <h5>FINANCIAL STATEMENTS</h5>
        <p>For the year ended <?= h(date('j F', strtotime('2000-' . FS_YEAR_END))) ?> <?= h($yc) ?></p>
        <p class="small text-muted">Prepared by <?= h(FS_FIRM) ?> · <?= $adjusted ? 'After audit adjustments' : 'Before audit adjustments (draft)' ?></p>
    </div>
    <?php fs_render_sofp($fs, $client, $yc, $yp); fs_render_pl($fs, $client, $yc, $yp); fs_render_cf($fs, $client, $yc, $yp); ?>
    <h5 class="fw-bold mb-3">Notes to the financial statements</h5>
    <?php foreach (FS_NOTES as $key => $def) fs_render_note($key, $def, $fs, $noteRows[$key] ?? [], $client, $yc, $yp); ?>
<?php endif; ?>
</div>

<?php
if (is_file($ft = __DIR__ . '/../../includes/footer-1.php')) require_once $ft;