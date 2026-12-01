<?php
declare(strict_types=1);

/**
 * ============================================================================
 * HAB IT Solutions
 * Statutory Accounts Workings & International Audit Working Paper Builder
 * File: modules/Financial_Statements/accounts_workings.php
 * ============================================================================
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

/* -------------------------------------------------------------------------
 * Configuration
 * ---------------------------------------------------------------------- */
const FS_FIRM          = 'HAB IT Solutions';
const FS_CURRENCY_CODE = 'ETB';
const FS_CURRENCY_NAME = 'Ethiopian Birr';
const FS_PERIOD_LABEL  = 'JULY 7';
const FS_MAX_UPLOAD    = 8 * 1024 * 1024;
const FS_SCORECARD_URL = '../audit_performance_monitoring/engagement_monitoring.php';
const FS_DASHBOARD_URL = '../audit_performance_monitoring/monitoring_dashboard.php';
const FS_SELF_FILE     = 'accounts_workings.php';

const FS_STATEMENT_LABELS = [
    'bs'  => 'Balance Sheet',
    'is'  => 'Profit or Loss (Income Statement)',
    'eq'  => 'Statement of Changes in Equity',
    'cf'  => 'Cash Flow Statement',
    'all' => 'All Statements (Separate A4 Pages)',
];

// code => [statement (BS|PL), group, label, nature (dr|cr), note_num, cf_group]
const FS_CAPTIONS = [
    'PPE_NET'       => ['BS', 'NCA', 'Fixed assets(net)',                    'dr', '2b, 3', 'inv_asset'],
    'LEASE_LAND'    => ['BS', 'NCA', 'Lease hold Land',                      'dr', '4',     'inv_land'],
    'OB_ADJ_NCA'    => ['BS', 'NCA', 'OB-Adjustment',                        'dr', '',      'ob_nca'],
    'PRE_OP_EXP'    => ['BS', 'NCA', 'Pre-operational Expense',              'dr', '5',     'inv_other'],
    'RECEIVABLES'   => ['BS', 'CA',  'Trade and Other Receivables',          'dr', '6',     'wc_rec'],
    'CASH_BANK'     => ['BS', 'CA',  'Cash and cash Equivalent',             'dr', '7',     'cash'],
    'PAYABLES'      => ['BS', 'CL',  'Trade and other payables',             'cr', '8',     'wc_pay'],
    'OD_CBE'        => ['BS', 'CL',  'Bank Overdraft Payable-CBE',           'cr', '',      'fin_od'],
    'OD_AMHARA'     => ['BS', 'CL',  'Bank Overdraft Payable-Amhara Bank',   'cr', '',      'fin_od'],
    'TAX_PAYABLE'   => ['BS', 'CL',  'Profit tax Payable',                   'cr', '14',    'tax_pay'],
    'LOAN_LION'     => ['BS', 'NCL', 'Bank Loan-Term From Lion Int. Bank',   'cr', '',      'fin_loan'],
    'OB_ADJ_NCL'    => ['BS', 'NCL', 'OB-Adjustment',                        'cr', '',      'ob_ncl'],
    'LOAN_CBE'      => ['BS', 'NCL', 'Bank Loan-Term From CBE',              'cr', '',      'fin_loan'],
    'LEASE_PAY'     => ['BS', 'NCL', 'Land Lease Payable',                   'cr', '4',     'fin_lease'],
    'SHARE_CAP'     => ['BS', 'EQ',  'Capital',                              'cr', '9',     'eq_cap'],
    'RET_EARN'      => ['BS', 'EQ',  'Retained Earning',                     'cr', '',      'eq_re'],
    'LEGAL_RES'     => ['BS', 'EQ',  'Legal Reserve',                        'cr', '',      'eq_res'],
    'CUSTOM_RES'    => ['BS', 'EQ',  'Custom Value Reserve',                 'cr', '',      'eq_res'],
    'SALES'         => ['PL', 'PL',  'SALES',                                'cr', '10',    ''],
    'COGS'          => ['PL', 'PL',  'COST OF SALES',                        'dr', '11',    ''],
    'OTHER_INC'     => ['PL', 'PL',  'Other Income-Gain on Disposal',        'cr', '',      ''],
    'ADMIN_EXP'     => ['PL', 'PL',  'Administrative Expense',               'dr', '12',    ''],
    'FIN_CHARGE'    => ['PL', 'PL',  'Finance Charge',                       'dr', '13',    ''],
    'PENALTIES'     => ['PL', 'PL',  'Penalties and Fines Exp',              'dr', '12',    ''],
    'PROFIT_TAX'    => ['PL', 'PL',  'Profit tax',                           'dr', '14',    ''],
    'PRIOR_TAX_ADJ' => ['PL', 'PL',  'Prior year Adjustment-Payment of Tax', 'dr', '',      'prior_tax'],
];

const FS_NOTES = [
    'ESTABLISHMENT' => [1,  'ESTABLISHMENT', [], "{client} was established in Ethiopia with registered capital.\n\nThe business organization is registered with the relevant Ethiopian trade and investment authorities."],
    'POLICIES'      => [2,  'ACCOUNTING POLICIES', [], "The principal accounting policies adopted by the Company are stated below:\n\na. Basis of preparation\nThe financial statements have been prepared under the historical cost convention [and in accordance with applicable accounting standards].\n\nb. Fixed assets\nStated at cost less accumulated depreciation. Depreciation rates:\n- Furniture and equipments: 20%\n- Plant Machinery: 20%\n- Computer and accessories: 25%\n- Motor Vehicles: 20%\n- Lease Amortization: On the Term of the Lease Period.\n\nc. Trade and other payable\nLiabilities for trade and other accounts payable are carried at cost for goods and services received."],
    'FIXED_ASSETS'  => [3,  'FIXED ASSETS', ['PPE_NET'], ''],
    'LEASE_LAND'    => [4,  'LEASE HOLD LAND', ['LEASE_LAND', 'LEASE_PAY'], 'N.B:- Confirm lease amortization / land lease obligation schedule for the period.'],
    'PRE_OP'        => [5,  'PRE-OPERATIONAL EXPENDITURES', ['PRE_OP_EXP'], 'N.B:- Confirm amortization treatment for pre-operational expenditure during the period.'],
    'RECEIVABLES'   => [6,  'TRADE AND OTHER RECEIVABLES', ['RECEIVABLES'], ''],
    'CASH_BANK'     => [7,  'CASH AND BANK BALANCES', ['CASH_BANK'], ''],
    'PAYABLES'      => [8,  'TRADE AND OTHER PAYABLES', ['PAYABLES', 'OD_CBE', 'OD_AMHARA', 'LOAN_LION', 'LOAN_CBE'], ''],
    'CAPITAL'       => [9,  'CAPITAL', ['SHARE_CAP', 'LEGAL_RES', 'CUSTOM_RES'], 'The Capital of the Company is distributed among the shareholders as recorded in the share register.'],
    'INCOME'        => [10, 'INCOME', ['SALES', 'OTHER_INC'], ''],
    'COGS'          => [11, 'COST OF SALES', ['COGS'], ''],
    'ADMIN_EXP'     => [12, 'ADMINISTRATIVE EXPENSES', ['ADMIN_EXP', 'PENALTIES'], ''],
    'FIN_CHARGE'    => [13, 'FINANCE CHARGES', ['FIN_CHARGE'], ''],
];

const FS_TABS = [
    'fs'     => 'Financial Statements',
    'notes'  => 'Notes to the Accounts',
    'pack'   => 'Print Pack (A4)',
    'tb'     => 'Trial Balance & Opening Bal.',
    'gl'     => 'General Ledger',
    'adj'    => 'Audit Adjustments',
    'leads'  => 'Audit Lead Sheets & WP',
    'manual' => 'Manual Workings Entry',
];

/* -------------------------------------------------------------------------
 * Helpers & Formatting
 * ---------------------------------------------------------------------- */
if (!function_exists('h')) {
    function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
}

final class FsValidation extends RuntimeException {}

function fs_n(float $n, bool $parensForNegative = true): string
{
    if (abs($n) < 0.005) return '-';
    $f = number_format(abs($n), 2);
    return $n < 0 ? ($parensForNegative ? "({$f})" : "-{$f}") : $f;
}

function fs_num($v): float
{
    $s = trim((string)$v);
    $neg = (substr($s, 0, 1) === '(' && substr($s, -1) === ')');
    $s = str_replace([',', ' ', '(', ')'], '', $s);
    return ($s === '' || !is_numeric($s)) ? 0.0 : ($neg ? -(float)$s : (float)$s);
}

function fs_v(array $fs, string $code, string $y): float { return (float)($fs['c'][$y][$code] ?? 0.0); }
function fs_remark_of(array $ov, string $code): string { return (string)($ov[$code]['remark'] ?? ''); }

function fs_caption_options(?string $selected): string
{
    $html = '<option value="">— Unmapped —</option>';
    foreach (['BS' => 'Balance Sheet', 'PL' => 'Profit or Loss (Income Statement)'] as $stmt => $gLabel) {
        $html .= '<optgroup label="' . h($gLabel) . '">';
        foreach (FS_CAPTIONS as $code => $c) {
            if ($c[0] !== $stmt) continue;
            $noteTag = $c[4] !== '' ? ' [Note ' . $c[4] . ']' : '';
            $html .= '<option value="' . h($code) . '"' . ($selected === $code ? ' selected' : '') . '>' . h($c[2] . $noteTag) . '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html;
}

/* -------------------------------------------------------------------------
 * Calculation Engine
 * ---------------------------------------------------------------------- */
function fs_compute(array $lines, array $adjustments, bool $adjusted, array $manualRows = [], bool $useManualMode = false, array $stmtAdjOverrides = []): array
{
    $c = ['bef' => [], 'adj' => [], 'dr' => [], 'cr' => [], 'cur' => [], 'pri' => []];
    $acc = [];
    $unmapped = ['count' => 0, 'cur' => 0.0, 'pri' => 0.0];
    $tbDiff = ['cur' => 0.0, 'pri' => 0.0];

    $adjDr = $adjCr = [];
    foreach ($adjustments as $a) {
        if ((int)($a['is_posted'] ?? 0) !== 1) continue;
        $amt = (float)($a['amount'] ?? 0);
        if (($d = (string)($a['dr_account'] ?? '')) !== '') $adjDr[$d] = ($adjDr[$d] ?? 0.0) + $amt;
        if (($r = (string)($a['cr_account'] ?? '')) !== '') $adjCr[$r] = ($adjCr[$r] ?? 0.0) + $amt;
    }

    foreach ($lines as $l) {
        $code   = (string)($l['account_code'] ?? '');
        $rawBef = (float)($l['debit'] ?? 0) - (float)($l['credit'] ?? 0);
        $rawDr  = $adjDr[$code] ?? 0.0;
        $rawCr  = $adjCr[$code] ?? 0.0;
        $rawCur = $rawBef + ($adjusted ? ($rawDr - $rawCr) : 0.0);
        $pri    = (float)($l['prior_debit'] ?? 0) - (float)($l['prior_credit'] ?? 0);

        $tbDiff['cur'] += $rawCur;
        $tbDiff['pri'] += $pri;

        $cap = (string)($l['caption_code'] ?? '');
        if (!isset(FS_CAPTIONS[$cap])) {
            $unmapped['count']++;
            $unmapped['cur'] += $rawCur;
            $unmapped['pri'] += $pri;
            continue;
        }
        $sign = FS_CAPTIONS[$cap][3] === 'dr' ? 1.0 : -1.0;
        $c['bef'][$cap] = ($c['bef'][$cap] ?? 0.0) + $sign * $rawBef;
        $c['dr'][$cap]  = ($c['dr'][$cap] ?? 0.0) + $rawDr;
        $c['cr'][$cap]  = ($c['cr'][$cap] ?? 0.0) + $rawCr;
        $c['pri'][$cap] = ($c['pri'][$cap] ?? 0.0) + $sign * $pri;
        $acc[$cap][] = [$code, (string)($l['account_name'] ?? ''), $sign * $rawCur, $pri];
    }

    foreach (FS_CAPTIONS as $code => $cDef) {
        if (isset($manualRows[$code]) && ($useManualMode || (int)($manualRows[$code]['is_active'] ?? 0) === 1)) {
            $mCur = (float)($manualRows[$code]['cur_amount'] ?? 0);
            $mPri = (float)($manualRows[$code]['pri_amount'] ?? 0);
            $c['bef'][$code] = $mCur;
            $c['dr'][$code]  = $c['cr'][$code] = 0.0;
            $c['pri'][$code] = $mPri;
            $acc[$code] = [['MAN', $cDef[2], $mCur, $mPri]];
        }
        if (isset($stmtAdjOverrides[$code])) {
            $c['dr'][$code] = ($c['dr'][$code] ?? 0.0) + (float)($stmtAdjOverrides[$code]['adj_debit'] ?? 0.0);
            $c['cr'][$code] = ($c['cr'][$code] ?? 0.0) + (float)($stmtAdjOverrides[$code]['adj_credit'] ?? 0.0);
        }
        $sign = $cDef[3] === 'dr' ? 1.0 : -1.0;
        $netAdj = $sign * ((float)($c['dr'][$code] ?? 0.0) - (float)($c['cr'][$code] ?? 0.0));
        $c['adj'][$code] = $netAdj;
        $c['cur'][$code] = $adjusted ? ((float)($c['bef'][$code] ?? 0.0) + $netAdj) : (float)($c['bef'][$code] ?? 0.0);
    }

    $fs = ['c' => $c, 'acc' => $acc, 'unmapped' => $unmapped, 'tbdiff' => $tbDiff, 'pl' => [], 'bs' => []];

    foreach (['bef', 'cur', 'pri'] as $y) {
        $v = static fn(string $k): float => (float)($fs['c'][$y][$k] ?? 0.0);
        $gp  = $v('SALES') - $v('COGS');
        $op  = $gp + $v('OTHER_INC') - $v('ADMIN_EXP') - $v('FIN_CHARGE');
        $ab  = $op + $v('PENALTIES');
        $pat = $ab - $v('PROFIT_TAX');
        $re  = $v('RET_EARN') + $pat - $v('LEGAL_RES') - $v('PRIOR_TAX_ADJ');

        $fs['pl'][$y] = [
            'sales' => $v('SALES'), 'cogs' => $v('COGS'), 'gross_profit' => $gp,
            'other_inc' => $v('OTHER_INC'), 'admin_exp' => $v('ADMIN_EXP'), 'fin_charge' => $v('FIN_CHARGE'),
            'op_profit' => $op, 'penalties' => $v('PENALTIES'), 'after_addbks' => $ab,
            'profit_tax' => $v('PROFIT_TAX'), 'pat' => $pat, 'legal_res' => $v('LEGAL_RES'),
            'prior_tax' => $v('PRIOR_TAX_ADJ'), 'brought_fwd' => $v('RET_EARN'), 'to_ret_earn' => $re,
        ];
        $fs['c'][$y]['RET_EARN'] = $re;

        $nca = $v('PPE_NET') + $v('LEASE_LAND') + $v('OB_ADJ_NCA') + $v('PRE_OP_EXP');
        $ca  = $v('RECEIVABLES') + $v('CASH_BANK');
        $cl  = $v('PAYABLES') + $v('OD_CBE') + $v('OD_AMHARA') + $v('TAX_PAYABLE');
        $ncl = $v('LOAN_LION') + $v('OB_ADJ_NCL') + $v('LOAN_CBE') + $v('LEASE_PAY');
        $eq  = $v('SHARE_CAP') + $re + $v('LEGAL_RES') + $v('CUSTOM_RES');

        $fs['bs'][$y] = [
            'nca' => $nca, 'ca' => $ca, 'total_asset' => $nca + $ca,
            'cl' => $cl, 'ncl' => $ncl, 'eq' => $eq, 'total_liab_eq' => $cl + $ncl + $eq,
        ];
    }
    return $fs;
}

function fs_cashflow(array $fs): array
{
    $pl = $fs['pl']['cur'];
    $dep = fs_v($fs, 'ADMIN_EXP', 'cur');
    $priorTax = -$pl['prior_tax'];
    $prevTax = -$fs['pl']['pri']['profit_tax'];
    $dRec = -(fs_v($fs, 'RECEIVABLES', 'cur') - fs_v($fs, 'RECEIVABLES', 'pri'));
    $dPay = fs_v($fs, 'PAYABLES', 'cur') - fs_v($fs, 'PAYABLES', 'pri');
    $cfo = $pl['op_profit'] + $dep + $priorTax + $prevTax + $dRec + $dPay;

    $finLoan = (fs_v($fs, 'LOAN_LION', 'cur') - fs_v($fs, 'LOAN_LION', 'pri')) + (fs_v($fs, 'LOAN_CBE', 'cur') - fs_v($fs, 'LOAN_CBE', 'pri'));
    $finOd   = (fs_v($fs, 'OD_CBE', 'cur') - fs_v($fs, 'OD_CBE', 'pri')) + (fs_v($fs, 'OD_AMHARA', 'cur') - fs_v($fs, 'OD_AMHARA', 'pri'));
    $cff     = $finLoan + $finOd;
    $cfi     = -(fs_v($fs, 'PPE_NET', 'cur') - fs_v($fs, 'PPE_NET', 'pri'));
    $netMove = $cfo + $cff + $cfi;
    $begCash = fs_v($fs, 'CASH_BANK', 'pri');
    $endCash = fs_v($fs, 'CASH_BANK', 'cur');

    return [
        'op_profit' => $pl['op_profit'], 'dep' => $dep, 'prior_tax' => $priorTax, 'prev_tax' => $prevTax,
        'd_rec' => $dRec, 'd_pay' => $dPay, 'cfo' => $cfo,
        'fin_loan' => $finLoan, 'fin_od' => $finOd, 'cff' => $cff,
        'acq_fixed' => $cfi, 'cfi' => $cfi,
        'net_move' => $netMove, 'beg_cash' => $begCash, 'end_cash' => $endCash,
        'diff' => ($begCash + $netMove) - $endCash,
    ];
}

/* -------------------------------------------------------------------------
 * Compact A4 Workings Renderers (Single-Page View + Print Pack)
 * ---------------------------------------------------------------------- */
function fs_a4_open(string $pageKey, string $pageTitle, int $pageNo = 1): void
{
    echo '<section class="a4-sheet fs-stmt-page" data-stmt-page="' . h($pageKey) . '" data-page-index="' . ($pageNo - 1) . '" data-page-title="' . h($pageTitle) . '">'
       . '<div class="a4-body">';
}

function fs_a4_close(int $pageNo = 1): void
{
    echo '</div><div class="a4-footer text-muted"><span>' . h(FS_FIRM) . ' &mdash; Statutory Working Paper</span><span>A4 Sheet #' . $pageNo . '</span></div></section>';
}

function fs_wk_header(string $title, string $periodEndText, string $yc, string $yp, bool $showPriorCol = true, string $remarkLabel = 'Remark'): void
{
    $priorTh = $showPriorCol ? '<th rowspan="2" class="align-bottom text-end">Prior (' . h($yp) . ')</th>' : '';
    echo '<div class="d-flex justify-content-between align-items-baseline mb-1">'
       . '<div><span class="fw-bold text-uppercase small">' . h($title) . '</span> <span class="text-muted" style="font-size:.7rem">&mdash; ' . h($periodEndText) . '</span></div>'
       . '<div style="font-size:.7rem" class="fw-semibold">' . h(FS_CURRENCY_CODE) . '</div></div>'
       . '<table class="table table-sm align-middle mb-0 wk-table"><colgroup>'
       . '<col class="wk-col-item"><col class="wk-col-note"><col class="wk-col-num">'
       . '<col class="wk-col-adj"><col class="wk-col-adj"><col class="wk-col-num">'
       . ($showPriorCol ? '<col class="wk-col-num">' : '')
       . '<col class="wk-col-rem"></colgroup><thead><tr>'
       . '<th rowspan="2" class="align-bottom wk-item-cell">Line Item</th>'
       . '<th rowspan="2" class="align-bottom text-center">Note</th>'
       . '<th rowspan="2" class="align-bottom text-end">Before Adj.</th>'
       . '<th colspan="2" class="text-center wk-adj-group">Adjustments</th>'
       . '<th rowspan="2" class="align-bottom text-end">Adj. (' . h($yc) . ')</th>'
       . $priorTh
       . '<th rowspan="2" class="align-bottom">' . h($remarkLabel) . '</th>'
       . '</tr><tr><th class="text-end wk-adj-sub">Dr</th><th class="text-end wk-adj-sub">Cr</th></tr></thead><tbody>';
}

function fs_wk_adj_footer(float $subDr, float $subCr, float $totDr, float $totCr, bool $showPriorCol = true): void
{
    $hasAny = (abs($totDr) >= 0.005 || abs($totCr) >= 0.005);
    $diff = round($totDr - $totCr, 2);
    $bal = abs($diff) < 0.005;
    $priorTd = $showPriorCol ? '<td></td>' : '';
    $subSt = $hasAny ? ($bal ? 'Balanced' : 'Diff: ' . fs_n(abs($diff))) : '-';
    $warn = ($hasAny && !$bal) ? ('Diff: ' . fs_n(abs($diff))) : '';

    echo '</tbody><tfoot class="wk-adj-tfoot">'
       . '<tr class="fw-semibold border-top"><td class="wk-item-cell">Subtotal Adj.</td><td></td><td></td>'
       . '<td class="text-end"><span data-adj-sum="sub_dr">' . h(fs_n($subDr)) . '</span></td>'
       . '<td class="text-end"><span data-adj-sum="sub_cr">' . h(fs_n($subCr)) . '</span></td><td></td>' . $priorTd
       . '<td><span class="text-muted" data-adj-sum="sub_status">' . h($subSt) . '</span></td></tr>'
       . '<tr class="fw-bold wk-double-under"><td class="wk-item-cell">Total Adj.</td><td></td><td></td>'
       . '<td class="text-end"><span data-adj-sum="tot_dr">' . h(fs_n($totDr)) . '</span></td>'
       . '<td class="text-end"><span data-adj-sum="tot_cr">' . h(fs_n($totCr)) . '</span></td><td></td>' . $priorTd
       . '<td><span class="' . ($warn !== '' ? 'text-danger fw-bold' : 'text-success') . '" data-adj-sum="tot_status">'
       . h($warn !== '' ? $warn : ($hasAny ? 'In balance' : '-')) . '</span></td></tr>'
       . '</tfoot></table>';
}

function fs_fmt_num_html(?float $val, bool $redNeg = false, string $extraClass = '', string $dataAttr = ''): string
{
    if ($val === null) return '<span' . $dataAttr . ' class="' . h($extraClass) . '"></span>';
    $cls = trim($extraClass . (($redNeg && $val < -0.005) ? ' text-danger' : ''));
    return '<span' . $dataAttr . ($cls !== '' ? ' class="' . h($cls) . '"' : '') . '>' . h(fs_n($val)) . '</span>';
}

function fs_wk_row(
    string $label, string $note, ?float $before, ?float $adjDr, ?float $adjCr, ?float $adjustedBal, ?float $prior,
    string $cls = '', bool $redNeg = false, bool $showPriorCol = true, ?string $captionCode = null,
    float $sign = 1.0, float $displayScale = 1.0, string $calcKey = '', string $groupCode = '', string $remarkText = ''
): void {
    $attrs = ($calcKey !== '' ? ' data-calc-key="' . h($calcKey) . '"' : '') . ($groupCode !== '' ? ' data-calc-group="' . h($groupCode) . '"' : '');
    $trAttr = $captionCode !== null ? ' data-cap="' . h($captionCode) . '" data-sign="' . h((string)$sign) . '" data-scale="' . h((string)$displayScale) . '"' : '';

    echo '<tr class="' . h($cls) . '"' . $trAttr . '><td class="wk-item-cell">' . h($label) . '</td><td class="text-center fw-semibold">' . h($note) . '</td>'
       . '<td class="text-end"' . ($before !== null ? ' data-before="' . h((string)$before) . '"' : '') . '>'
       . fs_fmt_num_html($before, $redNeg, '', $attrs . ' data-raw="' . h((string)($before ?? 0)) . '"') . '</td>';

    if ($captionCode !== null) {
        foreach (['dr' => (float)($adjDr ?? 0.0), 'cr' => (float)($adjCr ?? 0.0)] as $t => $v) {
            $rawStr = (abs($v) < 0.005) ? '' : number_format($v, 2, '.', '');
            echo '<td class="text-end p-0"><input type="text" maxlength="24" name="stmt_adj[' . h($captionCode) . '][' . $t . ']" value="' . h($rawStr) . '" placeholder="0.00" class="form-control form-control-sm text-end wk-adj-input no-print" data-adj-type="' . $t . '"><span class="print-only">' . h(fs_n($v)) . '</span></td>';
        }
    } else {
        echo '<td class="text-end">' . fs_fmt_num_html($adjDr, false, '', $attrs) . '</td><td class="text-end">' . fs_fmt_num_html($adjCr, false, '', $attrs) . '</td>';
    }

    echo '<td class="text-end fw-semibold">' . fs_fmt_num_html($adjustedBal, $redNeg, 'wk-adj-bal', $attrs . ' data-raw="' . h((string)($adjustedBal ?? 0)) . '"') . '</td>';
    if ($showPriorCol) echo '<td class="text-end">' . fs_fmt_num_html($prior, $redNeg) . '</td>';
    echo $captionCode !== null
        ? '<td class="p-0"><input type="text" maxlength="140" name="stmt_adj[' . h($captionCode) . '][remark]" value="' . h($remarkText) . '" placeholder="Remark..." class="form-control form-control-sm wk-remark-input no-print"><span class="print-only">' . h($remarkText) . '</span></td>'
        : '<td class="wk-remark-cell">' . h($remarkText) . '</td>';
    echo '</tr>';
}

function fs_wk_cap_row(array $fs, array $overrides, string $code, string $group, string $cls = '', bool $redNeg = false, float $displayScale = 1.0, bool $editable = true, string $calcKey = ''): void
{
    $c = FS_CAPTIONS[$code];
    $sgn = $c[3] === 'dr' ? 1.0 : -1.0;
    fs_wk_row(
        $c[2], $c[4], fs_v($fs, $code, 'bef') * $displayScale,
        $editable ? ($fs['c']['dr'][$code] ?? 0.0) : null, $editable ? ($fs['c']['cr'][$code] ?? 0.0) : null,
        fs_v($fs, $code, 'cur') * $displayScale, fs_v($fs, $code, 'pri') * $displayScale,
        $cls, $redNeg, true, $editable ? $code : null, $sgn, $displayScale, $calcKey, $group,
        $editable ? fs_remark_of($overrides, $code) : 'From P&L'
    );
}

function fs_render_workings_bs(array $fs, string $yc, string $yp, array $stmtAdjOverrides = [], int $pageNo = 1): void
{
    $bsCodes = ['PPE_NET', 'LEASE_LAND', 'OB_ADJ_NCA', 'PRE_OP_EXP', 'RECEIVABLES', 'CASH_BANK', 'PAYABLES', 'OD_CBE', 'OD_AMHARA', 'TAX_PAYABLE', 'LOAN_LION', 'OB_ADJ_NCL', 'LOAN_CBE', 'LEASE_PAY', 'SHARE_CAP', 'LEGAL_RES', 'CUSTOM_RES'];
    $subDr = array_sum(array_map(static fn(string $k): float => (float)($fs['c']['dr'][$k] ?? 0.0), $bsCodes));
    $subCr = array_sum(array_map(static fn(string $k): float => (float)($fs['c']['cr'][$k] ?? 0.0), $bsCodes));

    fs_a4_open('bs', 'Balance Sheet', $pageNo);
    fs_wk_header('BALANCE SHEET', 'AS AT ' . FS_PERIOD_LABEL . ', ' . $yc, $yc, $yp);

    fs_wk_row('ASSETS EMPLOYED', '', null, null, null, null, null, 'fw-bold text-uppercase');
    fs_wk_row('Non-current assets', '', null, null, null, null, null, 'fw-bold');
    foreach (['PPE_NET', 'LEASE_LAND', 'OB_ADJ_NCA', 'PRE_OP_EXP'] as $code) fs_wk_cap_row($fs, $stmtAdjOverrides, $code, 'nca', '', $code === 'OB_ADJ_NCA');
    fs_wk_row('Subtotal Non-current Assets', '', $fs['bs']['bef']['nca'], null, null, $fs['bs']['cur']['nca'], $fs['bs']['pri']['nca'], 'border-top fw-semibold', false, true, null, 1.0, 1.0, 'bs_nca');

    fs_wk_row('Current assets', '', null, null, null, null, null, 'fw-bold');
    foreach (['RECEIVABLES', 'CASH_BANK'] as $code) fs_wk_cap_row($fs, $stmtAdjOverrides, $code, 'ca', $code === 'CASH_BANK' ? 'border-bottom' : '');
    fs_wk_row('Subtotal Current Assets', '', $fs['bs']['bef']['ca'], null, null, $fs['bs']['cur']['ca'], $fs['bs']['pri']['ca'], 'border-bottom fw-semibold', false, true, null, 1.0, 1.0, 'bs_ca');
    fs_wk_row('TOTAL ASSET', '', $fs['bs']['bef']['total_asset'], null, null, $fs['bs']['cur']['total_asset'], $fs['bs']['pri']['total_asset'], 'fw-bold wk-double-under', false, true, null, 1.0, 1.0, 'bs_total_asset');

    fs_wk_row('CURRENT LIABILITY', '', null, null, null, null, null, 'fw-bold text-uppercase');
    foreach (['PAYABLES', 'OD_CBE', 'OD_AMHARA', 'TAX_PAYABLE'] as $code) fs_wk_cap_row($fs, $stmtAdjOverrides, $code, 'cl', $code === 'TAX_PAYABLE' ? 'border-bottom' : '');
    fs_wk_row('Subtotal Current Liabilities', '', $fs['bs']['bef']['cl'], null, null, $fs['bs']['cur']['cl'], $fs['bs']['pri']['cl'], 'border-bottom fw-semibold', false, true, null, 1.0, 1.0, 'bs_cl');

    fs_wk_row('NON CURRENT LIABILITY', '', null, null, null, null, null, 'fw-bold text-uppercase');
    foreach (['LOAN_LION', 'OB_ADJ_NCL', 'LOAN_CBE', 'LEASE_PAY'] as $code) fs_wk_cap_row($fs, $stmtAdjOverrides, $code, 'ncl', $code === 'LEASE_PAY' ? 'border-bottom' : '', $code === 'OB_ADJ_NCL');
    fs_wk_row('Subtotal Non-current Liabilities', '', $fs['bs']['bef']['ncl'], null, null, $fs['bs']['cur']['ncl'], $fs['bs']['pri']['ncl'], 'border-bottom fw-semibold', false, true, null, 1.0, 1.0, 'bs_ncl');

    fs_wk_row('REPRESENTED BY', '', null, null, null, null, null, 'fw-bold text-uppercase');
    foreach (['SHARE_CAP', 'RET_EARN', 'LEGAL_RES', 'CUSTOM_RES'] as $code) {
        $isRe = $code === 'RET_EARN';
        fs_wk_cap_row($fs, $stmtAdjOverrides, $code, 'eq', $code === 'CUSTOM_RES' ? 'border-bottom' : '', $isRe && fs_v($fs, $code, 'cur') < 0, 1.0, !$isRe, $isRe ? 'bs_ret_earn' : '');
    }
    fs_wk_row('Subtotal Equity', '', $fs['bs']['bef']['eq'], null, null, $fs['bs']['cur']['eq'], $fs['bs']['pri']['eq'], 'border-bottom fw-semibold', false, true, null, 1.0, 1.0, 'bs_eq');
    fs_wk_row('TOTAL LIABILITY & EQUITY', '', $fs['bs']['bef']['total_liab_eq'], null, null, $fs['bs']['cur']['total_liab_eq'], $fs['bs']['pri']['total_liab_eq'], 'fw-bold wk-double-under', false, true, null, 1.0, 1.0, 'bs_total_liab_eq');

    fs_wk_adj_footer($subDr, $subCr, $subDr, $subCr);
    fs_a4_close($pageNo);
}

function fs_render_workings_is(array $fs, string $yc, string $yp, array $stmtAdjOverrides = [], int $pageNo = 2): void
{
    $plCodes = ['SALES', 'COGS', 'OTHER_INC', 'ADMIN_EXP', 'FIN_CHARGE', 'PENALTIES', 'PROFIT_TAX', 'LEGAL_RES', 'PRIOR_TAX_ADJ'];
    $subDr = array_sum(array_map(static fn(string $k): float => (float)($fs['c']['dr'][$k] ?? 0.0), $plCodes));
    $subCr = array_sum(array_map(static fn(string $k): float => (float)($fs['c']['cr'][$k] ?? 0.0), $plCodes));
    $b = $fs['pl']['bef']; $c = $fs['pl']['cur']; $p = $fs['pl']['pri'];

    fs_a4_open('is', 'Profit or Loss', $pageNo);
    fs_wk_header('PROFIT OR LOSS (INCOME STATEMENT)', 'FOR THE YEAR ENDED ' . FS_PERIOD_LABEL . ', ' . $yc, $yc, $yp);

    fs_wk_cap_row($fs, $stmtAdjOverrides, 'SALES', '');
    fs_wk_cap_row($fs, $stmtAdjOverrides, 'COGS', '', 'border-bottom', false, -1.0);
    fs_wk_row('GROSS PROFIT', '', $b['gross_profit'], null, null, $c['gross_profit'], $p['gross_profit'], 'fw-semibold', false, true, null, 1.0, 1.0, 'pl_gp');
    fs_wk_cap_row($fs, $stmtAdjOverrides, 'OTHER_INC', '', 'border-bottom');
    fs_wk_row('Total Gross & Other Income', '', $b['gross_profit'] + $b['other_inc'], null, null, $c['gross_profit'] + $c['other_inc'], $p['gross_profit'] + $p['other_inc'], 'border-bottom fw-semibold', false, true, null, 1.0, 1.0, 'pl_gross_other');

    fs_wk_row('EXPENSES', '', null, null, null, null, null, 'fw-bold text-uppercase');
    fs_wk_cap_row($fs, $stmtAdjOverrides, 'ADMIN_EXP', '', '', false, -1.0);
    fs_wk_cap_row($fs, $stmtAdjOverrides, 'FIN_CHARGE', '', 'border-bottom', false, -1.0);
    fs_wk_row('Total Expenses', '', -($b['admin_exp'] + $b['fin_charge']), null, null, -($c['admin_exp'] + $c['fin_charge']), -($p['admin_exp'] + $p['fin_charge']), 'border-bottom fw-semibold', false, true, null, 1.0, 1.0, 'pl_tot_exp');

    fs_wk_row('Profit / Loss for the year', '', $b['op_profit'], null, null, $c['op_profit'], $p['op_profit'], 'fw-semibold', false, true, null, 1.0, 1.0, 'pl_op_profit');
    fs_wk_row('Add :- Add Backs', '', null, null, null, null, null, 'fw-bold');
    fs_wk_cap_row($fs, $stmtAdjOverrides, 'PENALTIES', '', 'border-bottom');
    fs_wk_row('Profit after Add Backs', '', $b['after_addbks'], null, null, $c['after_addbks'], $p['after_addbks'], 'border-bottom fw-semibold', false, true, null, 1.0, 1.0, 'pl_after_addbks');
    fs_wk_cap_row($fs, $stmtAdjOverrides, 'PROFIT_TAX', '', '', false, -1.0);
    fs_wk_row('Profit After Profit Tax', '', $b['pat'], null, null, $c['pat'], $p['pat'], 'fw-bold', false, true, null, 1.0, 1.0, 'pl_pat');
    fs_wk_cap_row($fs, $stmtAdjOverrides, 'LEGAL_RES', '', '', false, -1.0);
    fs_wk_cap_row($fs, $stmtAdjOverrides, 'PRIOR_TAX_ADJ', '', '', false, -1.0);
    fs_wk_row('NET PROFIT / (LOSS) BROUGHT FORWARD', '', $b['brought_fwd'], null, null, $c['brought_fwd'], $p['brought_fwd'], 'fw-bold', false, true, null, 1.0, 1.0, 'pl_bf');
    fs_wk_row('TO RETAINED EARNING', '', $b['to_ret_earn'], null, null, $c['to_ret_earn'], $p['to_ret_earn'], 'fw-bold wk-double-under', false, true, null, 1.0, 1.0, 'pl_to_re');

    fs_wk_adj_footer($subDr, $subCr, $subDr, $subCr);
    fs_a4_close($pageNo);
}

function fs_render_workings_eq(array $fs, string $yc, string $yp, int $pageNo = 3): void
{
    $capOpen = fs_v($fs, 'SHARE_CAP', 'pri'); $reOpen = fs_v($fs, 'RET_EARN', 'pri'); $lrOpen = fs_v($fs, 'LEGAL_RES', 'pri');
    $priorTaxAdj = -$fs['pl']['cur']['prior_tax']; $curProfit = $fs['pl']['cur']['pat']; $curLegalRes = $fs['pl']['cur']['legal_res'];
    $curReMove = $curProfit - $curLegalRes; $totCurMove = $curReMove + $curLegalRes;
    $capEnd = fs_v($fs, 'SHARE_CAP', 'cur'); $reEnd = fs_v($fs, 'RET_EARN', 'cur'); $lrEnd = fs_v($fs, 'LEGAL_RES', 'cur');

    $rows = [
        ['Balance at July 8, ' . $yp, [$capOpen, $reOpen, $lrOpen, $capOpen + $reOpen + $lrOpen], ''],
        ['Prior year Adjustment-Payment of Tax', [0.0, $priorTaxAdj, 0.0, $priorTaxAdj], ''],
        ['Current year profit', [0.0, $curReMove, $curLegalRes, $totCurMove], ''],
        ['Balance at July 7, ' . $yc, [$capEnd, $reEnd, $lrEnd, $capEnd + $reEnd + $lrEnd], 'fw-bold wk-double-under'],
    ];

    fs_a4_open('eq', 'Changes in Equity', $pageNo);
    echo '<div class="fw-bold text-uppercase small">STATEMENTS OF CHANGE IN EQUITY</div>'
       . '<div class="text-muted mb-2" style="font-size:.7rem">FOR THE YEAR ENDED ' . h(FS_PERIOD_LABEL . ', ' . $yc) . ' &mdash; ' . h(FS_CURRENCY_NAME) . '</div>'
       . '<table class="table table-sm align-middle mb-0 wk-table"><thead><tr>'
       . '<th class="wk-item-cell">Description</th><th class="text-end">Capital</th><th class="text-end">Accum. Profit</th>'
       . '<th class="text-end">Legal Reserve</th><th class="text-end">Total</th></tr></thead><tbody>';
    foreach ($rows as [$lbl, $vals, $cls]) {
        echo '<tr' . ($cls !== '' ? ' class="' . h($cls) . '"' : '') . '><td class="wk-item-cell">' . h($lbl) . '</td>';
        foreach ($vals as $amt) echo '<td class="text-end">' . h(fs_n((float)$amt)) . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table>';
    fs_a4_close($pageNo);
}

function fs_render_workings_cf(array $fs, string $yc, string $yp, int $pageNo = 4): void
{
    $cf = fs_cashflow($fs);
    fs_a4_open('cf', 'Cash Flow', $pageNo);
    fs_wk_header('CASH FLOW STATEMENT', 'FOR THE YEAR ENDED ' . FS_PERIOD_LABEL . ', ' . $yc, $yc, $yp);

    $items = [
        ['Cash flow from operating activities', null, null, 'fw-bold text-uppercase'],
        ['Operating profit', $cf['op_profit'], $fs['pl']['pri']['op_profit'], ''],
        ['Depreciation', $cf['dep'], $fs['pl']['pri']['admin_exp'], ''],
        ['Prior year Adjustment-Payment of Tax', $cf['prior_tax'], -$fs['pl']['pri']['prior_tax'], ''],
        ['Payment of previous year profit tax', $cf['prev_tax'], -$fs['pl']['pri']['profit_tax'], ''],
        ['Increase/Decrease in Trade Receivables', $cf['d_rec'], null, ''],
        ['Increase/Decrease in Trade & Other Payables', $cf['d_pay'], null, 'border-bottom'],
        ['Net cash inflow from operations', $cf['cfo'], null, 'fw-bold border-bottom'],
        ['Cash flow from Financing Activity', null, null, 'fw-bold text-uppercase'],
        ['Change in Bank Loans', $cf['fin_loan'], null, ''],
        ['Loans and Overdraft Facility', $cf['fin_od'], null, 'border-bottom'],
        ['Net cash inflow from Financing activity', $cf['cff'], null, 'fw-bold border-bottom'],
        ['Cash flow from Investing Activity', null, null, 'fw-bold text-uppercase'],
        ['Acquisition of fixed assets', $cf['acq_fixed'], null, 'border-bottom'],
        ['Net cash inflow from Investing activity', $cf['cfi'], null, 'fw-bold border-bottom'],
        ['Increase / Decrease in cash and bank balances', $cf['net_move'], null, ''],
        ['Cash balance, beginning of the year', $cf['beg_cash'], $fs['bs']['pri']['ca'], ''],
        ['Cash balance, end of the year', $cf['end_cash'], $fs['bs']['cur']['total_asset'], 'fw-bold wk-double-under'],
    ];
    foreach ($items as [$lbl, $curVal, $priVal, $cls]) fs_wk_row($lbl, '', null, null, $curVal, null, $priVal, $cls);
    echo '</tbody></table>';
    fs_a4_close($pageNo);
}

function fs_render_workings_notes(array $fs, array $savedNotes, array $tbLines, string $client, string $yc, string $yp, int $startPageNo = 5): void
{
    $chunks = array_chunk(FS_NOTES, 4, true);
    foreach ($chunks as $idx => $chunk) {
        $pNo = $startPageNo + $idx;
        fs_a4_open('notes', 'Notes Part ' . ($idx + 1), $pNo);
        echo '<div class="fw-bold text-uppercase small">NOTES TO THE ACCOUNTS (PART ' . ($idx + 1) . ' OF ' . count($chunks) . ')</div>'
           . '<div class="text-muted mb-2" style="font-size:.7rem">FOR THE YEAR ENDED ' . h(FS_PERIOD_LABEL . ', ' . $yc) . '</div>';
        foreach ($chunk as $key => [$num, $heading, $codes, $defaultBody]) {
            $body = (string)($savedNotes[$key] ?? str_replace('{client}', $client !== '' ? $client : 'The Company', $defaultBody));
            echo '<div class="mb-2"><div class="fw-bold" style="font-size:.76rem">' . h($num . '. ' . $heading) . '</div>';
            if ($body !== '') echo '<div style="font-size:.7rem;white-space:pre-line">' . h($body) . '</div>';
            if ($codes !== []) {
                echo '<table class="table table-sm wk-table mt-1"><thead><tr><th class="wk-item-cell">Caption</th><th class="text-end" style="width:140px">' . h($yc) . '</th><th class="text-end" style="width:140px">' . h($yp) . '</th></tr></thead><tbody>';
                $totCur = $totPri = 0.0;
                foreach ($codes as $code) {
                    $curV = fs_v($fs, $code, 'cur'); $priV = fs_v($fs, $code, 'pri');
                    $totCur += $curV; $totPri += $priV;
                    echo '<tr><td class="wk-item-cell">' . h(FS_CAPTIONS[$code][2] ?? $code) . '</td><td class="text-end">' . h(fs_n($curV)) . '</td><td class="text-end">' . h(fs_n($priV)) . '</td></tr>';
                }
                echo '<tr class="fw-bold border-top"><td class="wk-item-cell">Total</td><td class="text-end">' . h(fs_n($totCur)) . '</td><td class="text-end">' . h(fs_n($totPri)) . '</td></tr></tbody></table>';
            }
            echo '</div>';
        }
        fs_a4_close($pNo);
    }
}

function fs_render_workings_leads(array $fs, string $yc, string $yp, int $pageNo = 1): void
{
    fs_a4_open('leads', 'Lead Sheets', $pageNo);
    echo '<div class="fw-bold text-uppercase small mb-2">AUDIT LEAD SHEETS &amp; WORKING PAPERS (' . h($yc . ' vs ' . $yp) . ')</div>'
       . '<table class="table table-sm wk-table"><thead><tr>'
       . '<th class="wk-item-cell">Lead / Caption</th><th class="text-center" style="width:42px">Note</th>'
       . '<th class="text-end" style="width:132px">Before</th><th class="text-end" style="width:110px">Dr</th>'
       . '<th class="text-end" style="width:110px">Cr</th><th class="text-end" style="width:136px">Adj. (' . h($yc) . ')</th>'
       . '<th class="text-end" style="width:132px">Prior (' . h($yp) . ')</th></tr></thead><tbody>';
    foreach (FS_CAPTIONS as $code => $c) {
        echo '<tr><td class="wk-item-cell">' . h($c[2]) . '</td><td class="text-center">' . h($c[4]) . '</td>'
           . '<td class="text-end">' . h(fs_n(fs_v($fs, $code, 'bef'))) . '</td>'
           . '<td class="text-end">' . h(fs_n((float)($fs['c']['dr'][$code] ?? 0.0))) . '</td>'
           . '<td class="text-end">' . h(fs_n((float)($fs['c']['cr'][$code] ?? 0.0))) . '</td>'
           . '<td class="text-end fw-semibold">' . h(fs_n(fs_v($fs, $code, 'cur'))) . '</td>'
           . '<td class="text-end">' . h(fs_n(fs_v($fs, $code, 'pri'))) . '</td></tr>';
    }
    echo '</tbody></table>';
    fs_a4_close($pageNo);
}

function fs_render_secondary_tab(string $tab, array $fs, array $stmtAdjOverrides, string $yc, string $yp, int $pageNo = 1): void
{
    fs_a4_open($tab, FS_TABS[$tab] ?? ucfirst($tab), $pageNo);
    echo '<div class="fw-bold text-uppercase small mb-2">' . h(FS_TABS[$tab] ?? $tab) . ' (' . h($yc . ' vs ' . $yp) . ')</div>';
    if ($tab === 'manual') {
        echo '<table class="table table-sm wk-table"><thead><tr><th class="wk-item-cell">Caption</th><th class="text-end" style="width:145px">Current (' . h($yc) . ')</th><th class="text-end" style="width:145px">Prior (' . h($yp) . ')</th><th style="width:170px">Remark</th></tr></thead><tbody>';
        foreach (FS_CAPTIONS as $code => $c) {
            echo '<tr><td class="wk-item-cell">' . h($c[2]) . '</td><td class="text-end">' . h(fs_n(fs_v($fs, $code, 'cur'))) . '</td><td class="text-end">' . h(fs_n(fs_v($fs, $code, 'pri'))) . '</td><td>' . h(fs_remark_of($stmtAdjOverrides, $code)) . '</td></tr>';
        }
        echo '</tbody></table>';
    } else {
        echo '<p class="small text-muted mb-2">Active working paper view for <strong>' . h(FS_TABS[$tab] ?? $tab) . '</strong>. Enter or adjust figures on the Financial Statements tabs and click <strong>Recalculate Workings</strong> to update totals.</p>'
           . '<table class="table table-sm wk-table"><thead><tr><th class="wk-item-cell">Metric</th><th class="text-end" style="width:145px">Current (' . h($yc) . ')</th><th class="text-end" style="width:145px">Prior (' . h($yp) . ')</th></tr></thead><tbody>'
           . '<tr><td class="wk-item-cell">Total Assets</td><td class="text-end">' . h(fs_n($fs['bs']['cur']['total_asset'])) . '</td><td class="text-end">' . h(fs_n($fs['bs']['pri']['total_asset'])) . '</td></tr>'
           . '<tr><td class="wk-item-cell">Total Liabilities &amp; Equity</td><td class="text-end">' . h(fs_n($fs['bs']['cur']['total_liab_eq'])) . '</td><td class="text-end">' . h(fs_n($fs['bs']['pri']['total_liab_eq'])) . '</td></tr>'
           . '<tr><td class="wk-item-cell">Profit After Profit Tax</td><td class="text-end">' . h(fs_n($fs['pl']['cur']['pat'])) . '</td><td class="text-end">' . h(fs_n($fs['pl']['pri']['pat'])) . '</td></tr>'
           . '</tbody></table>';
    }
    fs_a4_close($pageNo);
}

function fs_render_workings_pack(array $fs, array $savedNotes, array $tbLines, string $client, string $yc, string $yp, array $stmtAdjOverrides = []): void
{
    fs_render_workings_bs($fs, $yc, $yp, $stmtAdjOverrides, 1);
    fs_render_workings_is($fs, $yc, $yp, $stmtAdjOverrides, 2);
    fs_render_workings_eq($fs, $yc, $yp, 3);
    fs_render_workings_cf($fs, $yc, $yp, 4);
    fs_render_workings_notes($fs, $savedNotes, $tbLines, $client, $yc, $yp, 5);
}

/* -------------------------------------------------------------------------
 * Request & Single-Sheet A4 Pager Dispatch
 * ---------------------------------------------------------------------- */
function fs_dispatch_request(PDO $conn): void
{
    $planId = max(0, (int)($_GET['plan_id'] ?? $_POST['plan_id'] ?? 0));
    $tab    = (string)($_GET['tab'] ?? 'fs');
    if (!isset(FS_TABS[$tab])) $tab = 'fs';

    $yc = (string)($_GET['yc'] ?? date('Y'));
    $yp = (string)($_GET['yp'] ?? (string)((int)$yc - 1));
    $client = 'Engagement #' . ($planId > 0 ? $planId : 'Default');
    $lines = $adjustments = $manualRows = $savedNotes = $stmtAdjOverrides = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['stmt_adj']) && is_array($_POST['stmt_adj'])) {
        foreach ($_POST['stmt_adj'] as $code => $row) {
            if (!is_array($row) || !isset(FS_CAPTIONS[(string)$code])) continue;
            $stmtAdjOverrides[(string)$code] = [
                'adj_debit'  => fs_num($row['dr'] ?? 0),
                'adj_credit' => fs_num($row['cr'] ?? 0),
                'remark'     => trim((string)($row['remark'] ?? '')),
            ];
        }
    }

    $fs = fs_compute($lines, $adjustments, true, $manualRows, false, $stmtAdjOverrides);

    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>' . h(FS_FIRM . ' - ' . FS_TABS[$tab]) . '</title>'
       . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">'
       . '<style>'
       . '@page{size:A4 portrait;margin:8mm}'
       . '.wk-bar{max-width:285mm;margin:0 auto 8px}'
       . '.a4-sheet{display:none;width:100%;max-width:285mm;min-height:297mm;margin:0 auto 14px;background:#fff;padding:8mm;box-shadow:0 2px 10px rgba(0,0,0,.08);flex-direction:column;justify-content:space-between}'
       . '.a4-sheet.is-active-sheet{display:flex}'
       . '.a4-footer{border-top:1px solid #dee2e6;padding-top:4px;margin-top:8px;font-size:.68rem;display:flex;justify-content:space-between}'
       . '.wk-table{table-layout:fixed;width:100%;font-size:.72rem}'
       . '.wk-table th,.wk-table td{padding:.18rem .26rem;vertical-align:middle;word-break:break-word}'
       . '.wk-col-item{width:34%}.wk-col-note{width:38px}.wk-col-num{width:136px}.wk-col-adj{width:112px}.wk-col-rem{width:155px}'
       . '.wk-item-cell{min-width:220px;white-space:nowrap}.wk-remark-cell{min-width:140px}'
       . '.wk-adj-input,.wk-remark-input{font-size:.7rem;padding:.06rem .26rem;height:23px;width:100%}'
       . '.wk-double-under{border-bottom:3px double #000}.print-only{display:none}'
       . '@media print{body{background:#fff!important}.no-print{display:none!important}.print-only{display:inline!important}.a4-sheet{display:flex!important;width:210mm;max-width:210mm;min-height:auto;margin:0;padding:0;box-shadow:none;page-break-after:always;break-after:page}.a4-sheet:last-child{page-break-after:auto;break-after:auto}}'
       . '</style></head><body class="bg-light"><div class="container-fluid py-2">';

    echo '<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 wk-bar no-print">'
       . '<div><span class="fw-bold">' . h(FS_FIRM) . '</span> <span class="small text-muted">| Plan #' . h((string)$planId) . ' | ' . h(FS_CURRENCY_CODE) . '</span></div>'
       . '<div class="d-flex gap-1 flex-wrap">';
    foreach (FS_TABS as $k => $label) {
        $cls = 'btn btn-sm ' . ($k === $tab ? 'btn-primary' : 'btn-outline-secondary');
        $url = FS_SELF_FILE . '?plan_id=' . urlencode((string)$planId) . '&tab=' . urlencode($k);
        echo '<a class="' . $cls . ' py-0 px-2" style="font-size:.74rem" href="' . h($url) . '">' . h($label) . '</a>';
    }
    echo '<button type="button" id="btnPrintA4" class="btn btn-sm btn-dark py-0 px-2" style="font-size:.74rem">Print A4</button></div></div>';

    echo '<div class="d-flex justify-content-between align-items-center wk-bar no-print">'
       . '<button type="button" id="btnPrevPage" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:.74rem">&laquo; Previous Page</button>'
       . '<span id="pageIndicator" class="small fw-semibold text-muted">Sheet 1 of 1</span>'
       . '<button type="button" id="btnNextPage" class="btn btn-sm btn-primary py-0 px-2" style="font-size:.74rem">Next Page &raquo;</button></div>';

    echo '<form id="fsWorkingsForm" method="post" action="' . h(FS_SELF_FILE . '?plan_id=' . urlencode((string)$planId) . '&tab=' . urlencode($tab)) . '">'
       . '<input type="hidden" name="plan_id" value="' . h((string)$planId) . '">';

    switch ($tab) {
        case 'is':    fs_render_workings_is($fs, $yc, $yp, $stmtAdjOverrides, 1); break;
        case 'eq':    fs_render_workings_eq($fs, $yc, $yp, 1); break;
        case 'cf':    fs_render_workings_cf($fs, $yc, $yp, 1); break;
        case 'notes': fs_render_workings_notes($fs, $savedNotes, $lines, $client, $yc, $yp, 1); break;
        case 'leads': fs_render_workings_leads($fs, $yc, $yp, 1); break;
        case 'pack':  fs_render_workings_pack($fs, $savedNotes, $lines, $client, $yc, $yp, $stmtAdjOverrides); break;
        case 'tb':
        case 'gl':
        case 'adj':
        case 'manual':
            fs_render_secondary_tab($tab, $fs, $stmtAdjOverrides, $yc, $yp, 1);
            break;
        case 'fs':
        default:
            fs_render_workings_bs($fs, $yc, $yp, $stmtAdjOverrides, 1);
            break;
    }

    echo '<div class="d-flex justify-content-center gap-2 mt-2 mb-3 no-print">'
       . '<button type="submit" id="btnRecalc" class="btn btn-success btn-sm px-3">Recalculate Workings</button>'
       . '</div></form></div>'
       . '<script>'
       . '(function(){'
       . 'const sheets=Array.from(document.querySelectorAll(".a4-sheet"));'
       . 'let idx=0;'
       . 'const ind=document.getElementById("pageIndicator");'
       . 'const prevBtn=document.getElementById("btnPrevPage");'
       . 'const nextBtn=document.getElementById("btnNextPage");'
       . 'function renderPager(){'
       . 'if(!sheets.length)return;'
       . 'idx=Math.max(0,Math.min(idx,sheets.length-1));'
       . 'sheets.forEach((s,i)=>s.classList.toggle("is-active-sheet",i===idx));'
       . 'const title=sheets[idx].dataset.pageTitle||"";'
       . 'if(ind)ind.textContent="Sheet "+(idx+1)+" of "+sheets.length+(title?" — "+title:"");'
       . 'if(prevBtn)prevBtn.disabled=(idx===0);'
       . 'if(nextBtn)nextBtn.disabled=(idx===sheets.length-1);'
       . '}'
       . 'if(prevBtn)prevBtn.addEventListener("click",()=>{idx--;renderPager();});'
       . 'if(nextBtn)nextBtn.addEventListener("click",()=>{idx++;renderPager();});'
       . 'const printBtn=document.getElementById("btnPrintA4");'
       . 'if(printBtn)printBtn.addEventListener("click",()=>window.print());'
       . 'renderPager();'
       . '})();'
       . '</script></body></html>';
}

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === FS_SELF_FILE) {
    fs_dispatch_request($conn);
}