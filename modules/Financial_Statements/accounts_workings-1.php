<?php
declare(strict_types=1);

/**
 * ============================================================================
 * HAB IT Solutions
 * Statutory Accounts Workings Builder (modules/Financial_Statements/accounts_workings.php)
 * ----------------------------------------------------------------------------
 * Supports three data sources per engagement:
 *   1) Imported or manually recorded Trial Balance (fs_tb_lines)
 *   2) Imported or manually posted General Ledger (fs_gl_entries -> build_tb)
 *   3) Directly recorded manual workings / statement figures (fs_manual_workings)
 *
 * Import column layout:
 *   Account | Account Description | Date | Reference | Jrnl | Trans Description | Debit Amt | Credit Amt | Balance
 *
 * @package   Financial_Statements
 * @author    HAB IT Solutions (Developer)
 * @copyright Copyright (c) HAB IT Solutions. All rights reserved.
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
 * Configuration (Ethiopian Workings Format)
 * ---------------------------------------------------------------------- */
const FS_FIRM          = 'HAB IT Solutions';
const FS_CURRENCY_CODE = 'ETB';
const FS_CURRENCY_NAME = 'Ethiopian Birr';
const FS_PERIOD_LABEL  = 'JULY 7';
const FS_MAX_UPLOAD    = 5 * 1024 * 1024;
const FS_SCORECARD_URL = '../audit_performance_monitoring/engagement_monitoring.php';
const FS_DASHBOARD_URL = '../audit_performance_monitoring/monitoring_dashboard.php';
const FS_SELF_FILE     = 'accounts_workings.php';

const FS_SOURCES = [
    'auto'   => 'TB / GL + Audit Adjustments (Calculated)',
    'manual' => 'Manually Recorded Workings (Direct Entry)',
];

/**
 * Caption codes mapped to the Ethiopian workings layout:
 * code => [statement (BS|PL), group, label, nature (dr|cr), note_num, cf_group]
 */
const FS_CAPTIONS = [
    // Non-current assets
    'PPE_NET'       => ['BS', 'NCA', 'Fixed assets(net)',                   'dr', '2b, 3', 'inv_asset'],
    'LEASE_LAND'    => ['BS', 'NCA', 'Lease hold Land',                     'dr', '4',     'inv_land'],
    'OB_ADJ_NCA'    => ['BS', 'NCA', 'OB-Adjustment',                       'dr', '',      'ob_nca'],
    'PRE_OP_EXP'    => ['BS', 'NCA', 'Pre-operational Expense',             'dr', '5',     'inv_other'],

    // Current assets
    'RECEIVABLES'   => ['BS', 'CA',  'Trade and Other Receivables',         'dr', '6',     'wc_rec'],
    'CASH_BANK'     => ['BS', 'CA',  'Cash and cash Equivalent',            'dr', '7',     'cash'],

    // Current liabilities
    'PAYABLES'      => ['BS', 'CL',  'Trade and other payables',            'cr', '8',     'wc_pay'],
    'OD_CBE'        => ['BS', 'CL',  'Bank Overdraft Payable-CBE',          'cr', '',      'fin_od'],
    'OD_AMHARA'     => ['BS', 'CL',  'Bank Overdraft Payable-Amhara Bank',  'cr', '',      'fin_od'],
    'TAX_PAYABLE'   => ['BS', 'CL',  'Profit tax Payable',                  'cr', '14',    'tax_pay'],

    // Non-current liabilities
    'LOAN_LION'     => ['BS', 'NCL', 'Bank Loan-Term From Lion Int. Bank',  'cr', '',      'fin_loan'],
    'OB_ADJ_NCL'    => ['BS', 'NCL', 'OB-Adjustment',                       'cr', '',      'ob_ncl'],
    'LOAN_CBE'      => ['BS', 'NCL', 'Bank Loan-Term From CBE',             'cr', '',      'fin_loan'],
    'LEASE_PAY'     => ['BS', 'NCL', 'Land Lease Payable',                  'cr', '4',     'fin_lease'],

    // Represented by (Equity / Capital)
    'SHARE_CAP'     => ['BS', 'EQ',  'Capital',                             'cr', '9',     'eq_cap'],
    'RET_EARN'      => ['BS', 'EQ',  'Retained Earning',                    'cr', '',      'eq_re'],
    'LEGAL_RES'     => ['BS', 'EQ',  'Legal Reserve',                       'cr', '',      'eq_res'],
    'CUSTOM_RES'    => ['BS', 'EQ',  'Custom Value Reserve',                'cr', '',      'eq_res'],

    // Income statement lines
    'SALES'         => ['PL', 'PL',  'SALES',                               'cr', '10',    ''],
    'COGS'          => ['PL', 'PL',  'COST OF SALES',                       'dr', '11',    ''],
    'OTHER_INC'     => ['PL', 'PL',  'Other Income-Gain on Disposal',       'cr', '',      ''],
    'ADMIN_EXP'     => ['PL', 'PL',  'Administrative Expense',              'dr', '12',    ''],
    'FIN_CHARGE'    => ['PL', 'PL',  'Finance Charge',                      'dr', '13',    ''],
    'PENALTIES'     => ['PL', 'PL',  'Penalties and Fines Exp',             'dr', '12',    ''],
    'PROFIT_TAX'    => ['PL', 'PL',  'Profit tax',                          'dr', '14',    ''],
    'PRIOR_TAX_ADJ' => ['PL', 'PL',  'Prior year Adjustment-Payment of Tax','dr', '',      'prior_tax'],
];

const FS_NOTES = [
    'ESTABLISHMENT' => [1, 'ESTABLISHMENT', [], "{client} was established in Ethiopia with registered capital.\n\nThe business organization is registered with the relevant Ethiopian trade and investment authorities."],
    'POLICIES'      => [2, 'ACCOUNTING POLICIES', [], "The principal accounting policies adopted by the Company are stated below:\n\na. Basis of preparation\nThe financial statements have been prepared under the historical cost convention [and in accordance with applicable accounting standards].\n\nb. Fixed assets\nStated at cost less accumulated depreciation. Depreciation rates:\n- Furniture and equipments: 20%\n- Plant Machinery: 20%\n- Computer and accessories: 25%\n- Motor Vehicles: 20%\n- Lease Amortization: On the Term of the Lease Period.\n\nc. Trade and other payable\nLiabilities for trade and other accounts payable are carried at cost for goods and services received."],
    'FIXED_ASSETS'  => [3, 'FIXED ASSETS', ['PPE_NET'], ''],
    'LEASE_LAND'    => [4, 'LEASE HOLD LAND', ['LEASE_LAND', 'LEASE_PAY'], 'N.B:- Confirm lease amortization / land lease obligation schedule for the period.'],
    'PRE_OP'        => [5, 'PRE-OPERATIONAL EXPENDITURES', ['PRE_OP_EXP'], 'N.B:- Confirm amortization treatment for pre-operational expenditure during the period.'],
    'RECEIVABLES'   => [6, 'TRADE AND OTHER RECEIVABLES', ['RECEIVABLES'], ''],
    'CASH_BANK'     => [7, 'CASH AND BANK BALANCES', ['CASH_BANK'], ''],
    'PAYABLES'      => [8, 'TRADE AND OTHER PAYABLES', ['PAYABLES', 'OD_CBE', 'OD_AMHARA', 'LOAN_LION', 'LOAN_CBE'], ''],
    'CAPITAL'       => [9, 'CAPITAL', ['SHARE_CAP', 'LEGAL_RES', 'CUSTOM_RES'], 'The Capital of the Company is distributed among the shareholders as recorded in the share register.'],
    'INCOME'        => [10, 'INCOME', ['SALES', 'OTHER_INC'], ''],
    'COGS'          => [11, 'COST OF SALES', ['COGS'], ''],
    'ADMIN_EXP'     => [12, 'ADMINISTRATIVE EXPENSES', ['ADMIN_EXP', 'PENALTIES'], ''],
    'FIN_CHARGE'    => [13, 'FINANCE CHARGES', ['FIN_CHARGE'], ''],
];

const FS_AUTOMAP = [
    ['/accumulated\s+dep|fixed\s+asset|furniture|machinery|computer|vehicle|construction\s+in\s+progress/i', 'PPE_NET'],
    ['/lease\s+hold\s+land|land\s+lease\s+asset/i', 'LEASE_LAND'],
    ['/land\s+lease\s+payable/i', 'LEASE_PAY'],
    ['/pre-?operational/i', 'PRE_OP_EXP'],
    ['/receivable|debtor|prepayment|advance|vat\s+rec|withholding\s+rec|sundry\s+rec/i', 'RECEIVABLES'],
    ['/cash|bank|petty|cbe|awash|amara|dashen|zemen|nib|abyssinia|lion|abay|coop|enat|buna|brhan/i', 'CASH_BANK'],
    ['/overdraft.*cbe|cbe.*overdraft/i', 'OD_CBE'],
    ['/overdraft.*amhara|amhara.*overdraft/i', 'OD_AMHARA'],
    ['/loan.*lion|lion.*loan/i', 'LOAN_LION'],
    ['/loan.*cbe|cbe.*loan|term\s+loan|bank\s+loan/i', 'LOAN_CBE'],
    ['/profit\s+tax\s+payable|income\s+tax\s+payable/i', 'TAX_PAYABLE'],
    ['/payable|creditor|payroll|pension|withholding\s+tax\s+payable|accrual|interest\s+payable/i', 'PAYABLES'],
    ['/share\s+capital|paid.?up\s+capital/i', 'SHARE_CAP'],
    ['/retained\s+earn|accumulated\s+(profit|loss)/i', 'RET_EARN'],
    ['/legal\s+reserve/i', 'LEGAL_RES'],
    ['/custom\s+value\s+reserve|reserve/i', 'CUSTOM_RES'],
    ['/sales|revenue|turnover|income\s+from\s+fuel/i', 'SALES'],
    ['/cost\s+of\s+sales|purchase\s+of\s+oil|cost\s+of\s+fuel\s+transport/i', 'COGS'],
    ['/other\s+income|gain\s+on\s+disposal/i', 'OTHER_INC'],
    ['/penalty|penalties|fines/i', 'PENALTIES'],
    ['/profit\s+tax|income\s+tax\s+expense/i', 'PROFIT_TAX'],
    ['/prior\s+year.*tax|tax.*prior\s+year/i', 'PRIOR_TAX_ADJ'],
    ['/finance\s+charge|bank\s+interest|bank\s+charge/i', 'FIN_CHARGE'],
    ['/salary|benefit|depreciation|fuel|telephone|sanitary|repair|maintenance|insurance|stationery|rent|admin|expense/i', 'ADMIN_EXP'],
];

const FS_TABS = [
    'tb'     => 'Trial Balance & Manual Entry',
    'gl'     => 'General Ledger',
    'adj'    => 'Audit Adjustments',
    'fs'     => 'Financial Statements',
    'manual' => 'Manual Workings Entry',
    'notes'  => 'Notes to the Accounts',
    'pack'   => 'Print Pack',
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
    $formatted = number_format(abs($n), 2);
    if ($n < 0) {
        return $parensForNegative ? "({$formatted})" : "-{$formatted}";
    }
    return $formatted;
}

function fs_num($v): float
{
    $s = trim((string)$v);
    $neg = str_starts_with($s, '(') && str_ends_with($s, ')');
    $s = str_replace([',', ' ', '(', ')'], '', $s);
    if ($s === '' || !is_numeric($s)) return 0.0;
    $f = (float)$s;
    return $neg ? -$f : $f;
}

function fs_parse_date(string $raw, string $fallbackYmd): string
{
    $s = trim($raw);
    if ($s === '') return $fallbackYmd;
    foreach (['Y-m-d', 'Y/m/d', 'm/d/Y', 'd/m/Y', 'n/j/Y', 'j/n/Y', 'd-M-Y'] as $fmt) {
        $dt = DateTime::createFromFormat($fmt, $s);
        if ($dt instanceof DateTime) {
            return $dt->format('Y-m-d');
        }
    }
    $ts = strtotime($s);
    return $ts !== false ? date('Y-m-d', $ts) : $fallbackYmd;
}

function fs_caption_options(?string $selected): string
{
    $groups = [
        'BS' => 'Balance Sheet',
        'PL' => 'Income Statement',
    ];
    $html = '<option value="">— Unmapped —</option>';
    foreach ($groups as $stmt => $gLabel) {
        $html .= '<optgroup label="' . h($gLabel) . '">';
        foreach (FS_CAPTIONS as $code => $c) {
            if ($c[0] !== $stmt) continue;
            $noteTag = $c[4] !== '' ? ' [Note ' . $c[4] . ']' : '';
            $html .= '<option value="' . h($code) . '"' . ($selected === $code ? ' selected' : '') . '>'
                   . h($c[2] . $noteTag) . '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html;
}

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

/**
 * Parses a row matching:
 *   [0] Account | [1] Account Description | [2] Date | [3] Reference | [4] Jrnl | [5] Trans Description | [6] Debit Amt | [7] Credit Amt | [8] Balance
 */
function fs_parse_ledger_row(array $r, string $fallbackDate): ?array
{
    $accCode = trim((string)($r[0] ?? ''));
    if ($accCode === '') return null;

    $firstLower = strtolower($accCode);
    if (in_array($firstLower, ['account', 'account code', 'acct', 'account no', 'account number', 'total', 'totals', 'grand total'], true)) {
        return null;
    }

    $accDesc   = trim((string)($r[1] ?? ''));
    $rawDate   = trim((string)($r[2] ?? ''));
    $ref       = trim((string)($r[3] ?? ''));
    $jrnl      = trim((string)($r[4] ?? ''));
    $transDesc = trim((string)($r[5] ?? ''));
    $debit     = fs_num($r[6] ?? 0);
    $credit    = fs_num($r[7] ?? 0);
    $balance   = fs_num($r[8] ?? 0);

    // Skip header rows if column 7 is non-numeric text like "Credit Amt" or "Credit"
    $rawCr = strtolower(trim((string)($r[7] ?? '')));
    if (in_array($rawCr, ['credit amt', 'credit', 'cr'], true)) {
        return null;
    }

    $dateYmd = fs_parse_date($rawDate, $fallbackDate);
    $descCombined = $transDesc !== ''
        ? ($jrnl !== '' ? "[{$jrnl}] {$transDesc}" : $transDesc)
        : ($jrnl !== '' ? "[{$jrnl}] {$accDesc}" : $accDesc);

    return [
        'account_code' => mb_substr($accCode, 0, 30),
        'account_name' => mb_substr($accDesc, 0, 200),
        'entry_date'   => $dateYmd,
        'reference'    => mb_substr($ref, 0, 60),
        'description'  => mb_substr($descCombined, 0, 255),
        'debit'        => $debit,
        'credit'       => $credit,
        'balance'      => $balance,
    ];
}

/* -------------------------------------------------------------------------
 * Calculation Engine (Supports TB/GL + AJE OR Manual Workings Overrides)
 * ---------------------------------------------------------------------- */
function fs_compute(array $lines, array $adjNet, bool $adjusted, array $manualRows = [], bool $useManualMode = false): array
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
        $sign = FS_CAPTIONS[$cap][3] === 'dr' ? 1.0 : -1.0;
        $c['cur'][$cap] = ($c['cur'][$cap] ?? 0.0) + $sign * $cur;
        $c['pri'][$cap] = ($c['pri'][$cap] ?? 0.0) + $sign * $pri;
        $acc[$cap][] = [$l['account_code'], $l['account_name'], $sign * $cur, $sign * $pri];
    }

    foreach (FS_CAPTIONS as $code => $cDef) {
        if (!isset($manualRows[$code])) continue;
        $mCur = (float)$manualRows[$code]['cur_amount'];
        $mPri = (float)$manualRows[$code]['pri_amount'];
        $hasManual = (int)($manualRows[$code]['is_active'] ?? 0) === 1;
        if ($useManualMode || $hasManual) {
            $c['cur'][$code] = $mCur;
            $c['pri'][$code] = $mPri;
            $acc[$code] = [['MAN', $cDef[2], $mCur, $mPri]];
        }
    }

    $fs = [
        'c'        => $c,
        'acc'      => $acc,
        'unmapped' => $unmapped,
        'tbdiff'   => $tbDiff,
        'pl'       => [],
        'bs'       => [],
    ];

    foreach (['cur', 'pri'] as $y) {
        $v = static fn(string $k): float => (float)($fs['c'][$y][$k] ?? 0.0);

        $sales       = $v('SALES');
        $cogs        = $v('COGS');
        $grossProfit = $sales - $cogs;
        $otherInc    = $v('OTHER_INC');
        $adminExp    = $v('ADMIN_EXP');
        $finCharge   = $v('FIN_CHARGE');
        $opProfit    = $grossProfit + $otherInc - $adminExp - $finCharge;
        $penalties   = $v('PENALTIES');
        $afterAddBks = $opProfit + $penalties;
        $profitTax   = $v('PROFIT_TAX');
        $pat         = $afterAddBks - $profitTax;
        $legalRes    = $v('LEGAL_RES');
        $priorTaxAdj = $v('PRIOR_TAX_ADJ');
        $broughtFwd  = $v('RET_EARN');
        $toRetEarn   = $broughtFwd + $pat - $legalRes - $priorTaxAdj;

        $fs['pl'][$y] = [
            'sales'        => $sales,
            'cogs'         => $cogs,
            'gross_profit' => $grossProfit,
            'other_inc'    => $otherInc,
            'admin_exp'    => $adminExp,
            'fin_charge'   => $finCharge,
            'op_profit'    => $opProfit,
            'penalties'    => $penalties,
            'after_addbks' => $afterAddBks,
            'profit_tax'   => $profitTax,
            'pat'          => $pat,
            'legal_res'    => $legalRes,
            'prior_tax'    => $priorTaxAdj,
            'brought_fwd'  => $broughtFwd,
            'to_ret_earn'  => $toRetEarn,
        ];

        $fs['c'][$y]['RET_EARN'] = $toRetEarn;

        $ncaTotal    = $v('PPE_NET') + $v('LEASE_LAND') + $v('OB_ADJ_NCA') + $v('PRE_OP_EXP');
        $caTotal     = $v('RECEIVABLES') + $v('CASH_BANK');
        $totalAsset  = $ncaTotal + $caTotal;

        $clTotal     = $v('PAYABLES') + $v('OD_CBE') + $v('OD_AMHARA') + $v('TAX_PAYABLE');
        $nclTotal    = $v('LOAN_LION') + $v('OB_ADJ_NCL') + $v('LOAN_CBE') + $v('LEASE_PAY');
        $eqTotal     = $v('SHARE_CAP') + $toRetEarn + $legalRes + $v('CUSTOM_RES');
        $totalLiabEq = $clTotal + $nclTotal + $eqTotal;

        $fs['bs'][$y] = [
            'nca'           => $ncaTotal,
            'ca'            => $caTotal,
            'total_asset'   => $totalAsset,
            'cl'            => $clTotal,
            'ncl'           => $nclTotal,
            'eq'            => $eqTotal,
            'total_liab_eq' => $totalLiabEq,
        ];
    }

    return $fs;
}

function fs_v(array $fs, string $code, string $y): float
{
    return (float)($fs['c'][$y][$code] ?? 0.0);
}

function fs_cashflow(array $fs): array
{
    $pl = $fs['pl']['cur'];
    $opProfit = $pl['op_profit'];
    $dep = fs_v($fs, 'ADMIN_EXP', 'cur');
    $priorTax = -$pl['prior_tax'];
    $prevTaxPaid = -$fs['pl']['pri']['profit_tax'];

    $dRec = -(fs_v($fs, 'RECEIVABLES', 'cur') - fs_v($fs, 'RECEIVABLES', 'pri'));
    $dPay = fs_v($fs, 'PAYABLES', 'cur') - fs_v($fs, 'PAYABLES', 'pri');
    $cfo = $opProfit + $dep + $priorTax + $prevTaxPaid + $dRec + $dPay;

    $dLoanLion = fs_v($fs, 'LOAN_LION', 'cur') - fs_v($fs, 'LOAN_LION', 'pri');
    $dLoanCbe  = fs_v($fs, 'LOAN_CBE', 'cur') - fs_v($fs, 'LOAN_CBE', 'pri');
    $dOdCbe    = fs_v($fs, 'OD_CBE', 'cur') - fs_v($fs, 'OD_CBE', 'pri');
    $dOdAmh    = fs_v($fs, 'OD_AMHARA', 'cur') - fs_v($fs, 'OD_AMHARA', 'pri');
    $finLoan   = $dLoanLion + $dLoanCbe;
    $finOd     = $dOdCbe + $dOdAmh;
    $cff       = $finLoan + $finOd;

    $acqFixed  = -(fs_v($fs, 'PPE_NET', 'cur') - fs_v($fs, 'PPE_NET', 'pri'));
    $cfi       = $acqFixed;

    $netMove   = $cfo + $cff + $cfi;
    $begCash   = fs_v($fs, 'CASH_BANK', 'pri');
    $endCash   = fs_v($fs, 'CASH_BANK', 'cur');

    return [
        'op_profit' => $opProfit,
        'dep'       => $dep,
        'prior_tax' => $priorTax,
        'prev_tax'  => $prevTaxPaid,
        'd_rec'     => $dRec,
        'd_pay'     => $dPay,
        'cfo'       => $cfo,
        'fin_loan'  => $finLoan,
        'fin_od'    => $finOd,
        'cff'       => $cff,
        'acq_fixed' => $acqFixed,
        'cfi'       => $cfi,
        'net_move'  => $netMove,
        'beg_cash'  => $begCash,
        'end_cash'  => $endCash,
        'diff'      => ($begCash + $netMove) - $endCash,
    ];
}

/* -------------------------------------------------------------------------
 * Workings Rendering Functions
 * ---------------------------------------------------------------------- */
function fs_wk_header(string $title, string $periodEndText, string $yc, string $yp, bool $showPriorCol = true): void
{
    echo '<div class="mb-4">';
    echo '<div class="fw-bold text-uppercase fs-6">' . h($title) . '</div>';
    echo '<div class="fw-bold text-uppercase small mb-2">' . h($periodEndText) . '</div>';
    echo '<div class="text-end small fw-semibold mb-1">Currency: ' . h(FS_CURRENCY_NAME) . '</div>';
    echo '<table class="table table-sm align-middle mb-0 wk-table">';
    echo '<thead><tr>';
    echo '<th></th>';
    echo '<th class="text-center" style="width:70px">Notes</th>';
    echo '<th class="text-end" style="width:140px"></th>';
    echo '<th class="text-end" style="width:140px"></th>';
    if ($showPriorCol) {
        echo '<th class="text-end wk-prior-col" style="width:145px"><u>' . h($yp) . '</u></th>';
    }
    echo '</tr></thead><tbody>';
}

function fs_wk_row(string $label, string $note, ?float $col1, ?float $col2, ?float $prior, string $cls = '', bool $redNeg = false, bool $showPriorCol = true): void
{
    $fmt = static function (?float $val) use ($redNeg): string {
        if ($val === null) return '';
        $txt = h(fs_n($val));
        if ($redNeg && $val < -0.005) {
            return '<span class="text-danger">' . $txt . '</span>';
        }
        return $txt;
    };

    echo '<tr class="' . h($cls) . '">';
    echo '<td>' . h($label) . '</td>';
    echo '<td class="text-center fw-semibold">' . h($note) . '</td>';
    echo '<td class="text-end">' . $fmt($col1) . '</td>';
    echo '<td class="text-end">' . $fmt($col2) . '</td>';
    if ($showPriorCol) {
        echo '<td class="text-end wk-prior-col">' . $fmt($prior) . '</td>';
    }
    echo '</tr>';
}

function fs_render_workings_bs(array $fs, string $yc, string $yp): void
{
    $periodText = 'AS AT ' . FS_PERIOD_LABEL . ', ' . $yc;
    fs_wk_header('BALANCE SHEET', $periodText, $yc, $yp, true);

    fs_wk_row('ASSETS EMPLOYED', '', null, null, null, 'fw-bold text-uppercase');
    fs_wk_row('Non-current assets', '', null, null, null, 'fw-bold');

    foreach (['PPE_NET', 'LEASE_LAND', 'OB_ADJ_NCA', 'PRE_OP_EXP'] as $code) {
        $c = FS_CAPTIONS[$code];
        fs_wk_row($c[2], $c[4], fs_v($fs, $code, 'cur'), null, fs_v($fs, $code, 'pri'), '', $code === 'OB_ADJ_NCA');
    }

    fs_wk_row('', '', null, $fs['bs']['cur']['nca'], $fs['bs']['pri']['nca'], 'border-top fw-semibold');
    fs_wk_row('', '', null, null, null);

    fs_wk_row('Trade and Other Receivables', '6', fs_v($fs, 'RECEIVABLES', 'cur'), null, fs_v($fs, 'RECEIVABLES', 'pri'));
    fs_wk_row('Cash and cash Equivalent', '7', fs_v($fs, 'CASH_BANK', 'cur'), null, fs_v($fs, 'CASH_BANK', 'pri'), 'border-bottom');
    fs_wk_row('', '', null, $fs['bs']['cur']['ca'], $fs['bs']['pri']['ca'], 'border-bottom fw-semibold');
    fs_wk_row('', '', null, null, null);

    fs_wk_row('TOTAL ASSET', '', null, $fs['bs']['cur']['total_asset'], $fs['bs']['pri']['total_asset'], 'fw-bold wk-double-under');
    fs_wk_row('', '', null, null, null);

    fs_wk_row('CURRENT LIABILITY', '', null, null, null, 'fw-bold text-uppercase');
    foreach (['PAYABLES', 'OD_CBE', 'OD_AMHARA', 'TAX_PAYABLE'] as $code) {
        $c = FS_CAPTIONS[$code];
        fs_wk_row($c[2], $c[4], fs_v($fs, $code, 'cur'), null, fs_v($fs, $code, 'pri'), $code === 'TAX_PAYABLE' ? 'border-bottom' : '');
    }
    fs_wk_row('', '', null, $fs['bs']['cur']['cl'], $fs['bs']['pri']['cl'], 'border-bottom fw-semibold');

    fs_wk_row('NON CURRENT LIABILITY', '', null, null, null, 'fw-bold text-uppercase');
    foreach (['LOAN_LION', 'OB_ADJ_NCL', 'LOAN_CBE', 'LEASE_PAY'] as $code) {
        $c = FS_CAPTIONS[$code];
        fs_wk_row($c[2], $c[4], fs_v($fs, $code, 'cur'), null, fs_v($fs, $code, 'pri'), $code === 'LEASE_PAY' ? 'border-bottom' : '', $code === 'OB_ADJ_NCL');
    }
    fs_wk_row('', '', null, $fs['bs']['cur']['ncl'], $fs['bs']['pri']['ncl'], 'border-bottom fw-semibold');

    fs_wk_row('REPRESENTED BY', '', null, null, null, 'fw-bold text-uppercase');
    foreach (['SHARE_CAP', 'RET_EARN', 'LEGAL_RES', 'CUSTOM_RES'] as $code) {
        $c = FS_CAPTIONS[$code];
        $isRed = ($code === 'RET_EARN' && fs_v($fs, $code, 'cur') < 0);
        fs_wk_row($c[2], $c[4], fs_v($fs, $code, 'cur'), null, fs_v($fs, $code, 'pri'), $code === 'CUSTOM_RES' ? 'border-bottom' : '', $isRed);
    }
    fs_wk_row('', '', null, $fs['bs']['cur']['eq'], $fs['bs']['pri']['eq'], 'border-bottom fw-semibold');
    fs_wk_row('', '', null, $fs['bs']['cur']['total_liab_eq'], $fs['bs']['pri']['total_liab_eq'], 'fw-bold wk-double-under');

    echo '</tbody></table></div>';
}

function fs_render_workings_is(array $fs, string $yc, string $yp): void
{
    $periodText = 'FOR THE YEAR ENDED ' . FS_PERIOD_LABEL . ', ' . $yc;
    fs_wk_header('INCOME STATEMENT', $periodText, $yc, $yp, true);

    $c = $fs['pl']['cur'];
    $p = $fs['pl']['pri'];

    fs_wk_row('SALES', '10', null, $c['sales'], $p['sales']);
    fs_wk_row('COST OF SALES', '11', null, -$c['cogs'], -$p['cogs'], 'border-bottom');
    fs_wk_row('GROSS PROFIT', '', null, $c['gross_profit'], $p['gross_profit'], 'fw-semibold');
    fs_wk_row('', '', null, null, null);
    fs_wk_row('Other Income-Gain on Disposal', '', null, $c['other_inc'], $p['other_inc'], 'border-bottom');
    fs_wk_row('', '', null, $c['gross_profit'] + $c['other_inc'], $p['gross_profit'] + $p['other_inc'], 'border-bottom');

    fs_wk_row('EXPENSES:', '', null, null, null, 'fw-bold text-uppercase');
    fs_wk_row('Administrative Expense', '12', null, -$c['admin_exp'], -$p['admin_exp']);
    fs_wk_row('Finance Charge', '13', null, -$c['fin_charge'], -$p['fin_charge'], 'border-bottom');
    fs_wk_row('', '', null, -($c['admin_exp'] + $c['fin_charge']), -($p['admin_exp'] + $p['fin_charge']), 'border-bottom');

    fs_wk_row('Profit /Loss for the year', '', null, $c['op_profit'], $p['op_profit'], 'fw-semibold');
    fs_wk_row('Add :- Add Backs', '', null, null, null, 'fw-bold');
    fs_wk_row('Penalties and Fines Exp', '', null, $c['penalties'], $p['penalties'], 'border-bottom');
    fs_wk_row('', '', null, $c['after_addbks'], $p['after_addbks'], 'border-bottom');
    fs_wk_row('Profit tax', '', null, -$c['profit_tax'], -$p['profit_tax']);
    fs_wk_row('Profit After Profit Tax', '', null, $c['pat'], $p['pat'], 'fw-bold');
    fs_wk_row('Legal Reserve', '', null, $c['legal_res'], $p['legal_res']);
    fs_wk_row('Prior year Adjustment-Payment of Tax', '', null, -$c['prior_tax'], -$p['prior_tax']);
    fs_wk_row('NET LOSS BROUGHT FORWARD', '', null, $c['brought_fwd'], $p['brought_fwd'], 'fw-bold');
    fs_wk_row('TO RETAINED EARNING', '', null, $c['to_ret_earn'], $p['to_ret_earn'], 'fw-bold wk-double-under');

    echo '</tbody></table></div>';
}

function fs_render_workings_eq(array $fs, string $yc, string $yp): void
{
    $periodText = 'FOR THE YEAR ENDED ' . FS_PERIOD_LABEL . ', ' . $yc;
    $begLabel = 'Balance at July 8, ' . $yp;
    $endLabel = 'Balance at July 7, ' . $yc;

    $capOpen = fs_v($fs, 'SHARE_CAP', 'pri');
    $reOpen  = fs_v($fs, 'RET_EARN', 'pri');
    $lrOpen  = fs_v($fs, 'LEGAL_RES', 'pri');
    $totOpen = $capOpen + $reOpen + $lrOpen;

    $priorTaxAdj = -$fs['pl']['cur']['prior_tax'];
    $curProfit   = $fs['pl']['cur']['pat'];
    $curLegalRes = $fs['pl']['cur']['legal_res'];
    $curReMove   = $curProfit - $curLegalRes;
    $totCurMove  = $curReMove + $curLegalRes;

    $capEnd = fs_v($fs, 'SHARE_CAP', 'cur');
    $reEnd  = fs_v($fs, 'RET_EARN', 'cur');
    $lrEnd  = fs_v($fs, 'LEGAL_RES', 'cur');
    $totEnd = $capEnd + $reEnd + $lrEnd;

    echo '<div class="mb-4">';
    echo '<div class="fw-bold text-uppercase fs-6">STATEMENTS OF CHANGE IN EQUITY</div>';
    echo '<div class="fw-bold text-uppercase small mb-2">' . h($periodText) . '</div>';
    echo '<div class="text-end small fw-semibold mb-1">Currency: ' . h(FS_CURRENCY_NAME) . '</div>';
    echo '<table class="table table-sm align-middle mb-0 wk-table">';
    echo '<thead><tr>';
    echo '<th></th>';
    echo '<th class="text-end" style="width:140px">Capital</th>';
    echo '<th class="text-end" style="width:155px">Accumulated<br>profit</th>';
    echo '<th class="text-end" style="width:135px">Legal<br>Reserve</th>';
    echo '<th class="text-end" style="width:155px">Total</th>';
    echo '</tr></thead><tbody>';

    echo '<tr><td>' . h($begLabel) . '</td>';
    echo '<td class="text-end">' . h(fs_n($capOpen)) . '</td>';
    echo '<td class="text-end">' . h(fs_n($reOpen)) . '</td>';
    echo '<td class="text-end">' . h(fs_n($lrOpen)) . '</td>';
    echo '<td class="text-end">' . h(fs_n($totOpen)) . '</td></tr>';

    echo '<tr><td>Prior year Adjustment-Payment of Tax</td>';
    echo '<td class="text-end">-</td>';
    echo '<td class="text-end">' . h(fs_n($priorTaxAdj)) . '</td>';
    echo '<td class="text-end">-</td>';
    echo '<td class="text-end">' . h(fs_n($priorTaxAdj)) . '</td></tr>';

    echo '<tr><td>Current year profit</td>';
    echo '<td class="text-end">-</td>';
    echo '<td class="text-end">' . h(fs_n($curReMove)) . '</td>';
    echo '<td class="text-end">' . h(fs_n($curLegalRes)) . '</td>';
    echo '<td class="text-end">' . h(fs_n($totCurMove)) . '</td></tr>';

    echo '<tr class="fw-bold wk-double-under"><td>' . h($endLabel) . '</td>';
    echo '<td class="text-end">' . h(fs_n($capEnd)) . '</td>';
    echo '<td class="text-end">' . h(fs_n($reEnd)) . '</td>';
    echo '<td class="text-end">' . h(fs_n($lrEnd)) . '</td>';
    echo '<td class="text-end">' . h(fs_n($totEnd)) . '</td></tr>';

    echo '</tbody></table></div>';
}

function fs_render_workings_cf(array $fs, string $yc, string $yp): void
{
    $cf = fs_cashflow($fs);
    $periodText = 'FOR THE YEAR ENDED ' . FS_PERIOD_LABEL . ', ' . $yc;
    fs_wk_header('CASH FLOW STATEMENT', $periodText, $yc, $yp, true);

    fs_wk_row('Cash flow from operating activities', '', null, null, null, 'fw-bold');
    fs_wk_row('Operating profit', '', null, $cf['op_profit'], $fs['pl']['pri']['op_profit']);
    fs_wk_row('Depreciation', '', null, $cf['dep'], $fs['pl']['pri']['admin_exp']);
    fs_wk_row('Prior year Adjustment-Payment of Tax', '', null, $cf['prior_tax'], -$fs['pl']['pri']['prior_tax']);
    fs_wk_row('Payment of previous year profit tax', '', null, $cf['prev_tax'], -$fs['pl']['pri']['profit_tax']);
    fs_wk_row('/Increase/Decrease in Trade Recievables', '', null, $cf['d_rec'], null);
    fs_wk_row('Increase/Decrease/ in trade and other payables', '', null, $cf['d_pay'], null, 'border-bottom');
    fs_wk_row('Net cash inflow from operations', '', null, $cf['cfo'], null, 'fw-bold border-bottom');

    fs_wk_row('Cash flow from Financing Activity', '', null, null, null, 'fw-bold');
    fs_wk_row('Change in Bank Loans', '', null, $cf['fin_loan'], null);
    fs_wk_row('Loans and Overdraft Facility', '', null, $cf['fin_od'], null, 'border-bottom');
    fs_wk_row('Net cash in flow from Financing activity', '', null, $cf['cff'], null, 'fw-bold border-bottom');

    fs_wk_row('Cash flow from Investing Activity', '', null, null, null, 'fw-bold');
    fs_wk_row('Acquisition of fixed assets', '', null, $cf['acq_fixed'], null, 'border-bottom');
    fs_wk_row('Net cash in flow from Investing activity', '', null, $cf['cfi'], null, 'fw-bold border-bottom');

    fs_wk_row('Increase / Decrease in cash and bank balances', '', null, $cf['net_move'], null);
    fs_wk_row('Cash balance, beginning of the year', '', null, $cf['beg_cash'], $fs['bs']['pri']['ca'], '', true);
    fs_wk_row('Cash balance, end of the year', '', null, $cf['end_cash'], $fs['bs']['cur']['total_asset'], 'fw-bold wk-double-under');

    echo '</tbody></table></div>';
}

function fs_render_workings_notes(array $fs, array $savedNotes, array $tbLines, string $client, string $yc, string $yp): void
{
    $periodText = 'FOR THE YEAR ENDED ' . FS_PERIOD_LABEL . ', ' . $yc;
    echo '<div class="fw-bold text-uppercase fs-6">NOTES TO THE ACCOUNTS</div>';
    echo '<div class="fw-bold text-uppercase small mb-2">' . h($periodText) . '</div>';
    echo '<div class="text-end small fw-semibold mb-3">Currency: ' . h(FS_CURRENCY_NAME) . '</div>';

    foreach (FS_NOTES as $nKey => $def) {
        $num = (int)$def[0];
        $row = $savedNotes[$nKey] ?? [];
        $heading = $row['title'] ?? $def[1];
        $narrative = $row['narrative'] ?? str_replace('{client}', $client, $def[3]);

        echo '<div class="mb-4">';
        echo '<div class="fw-bold text-uppercase mb-1">' . $num . '. ' . h($heading) . '</div>';
        if (trim((string)$narrative) !== '') {
            echo '<div class="small mb-2" style="white-space:pre-line">' . h($narrative) . '</div>';
        }

        if ($nKey === 'FIXED_ASSETS') {
            $ppeLines = [];
            foreach ($tbLines as $l) {
                if (($l['caption_code'] ?? '') === 'PPE_NET') $ppeLines[] = $l;
            }
            if ($ppeLines !== []) {
                echo '<table class="table table-sm align-middle wk-table mb-2">';
                echo '<thead><tr>';
                echo '<th>COST</th>';
                echo '<th class="text-end">Balance at<br>July 8,' . h($yp) . '</th>';
                echo '<th class="text-end">Additions</th>';
                echo '<th class="text-end">Balance at<br>' . h(FS_PERIOD_LABEL) . ',' . h($yc) . '</th>';
                echo '</tr></thead><tbody>';
                $sumOpen = $sumAdd = $sumClose = 0.0;
                foreach ($ppeLines as $pl) {
                    $op = (float)$pl['prior_debit'] - (float)$pl['prior_credit'];
                    $cl = (float)$pl['debit'] - (float)$pl['credit'];
                    $add = $cl - $op;
                    $sumOpen += $op; $sumAdd += $add; $sumClose += $cl;
                    echo '<tr><td>' . h($pl['account_name']) . '</td>';
                    echo '<td class="text-end">' . h(fs_n($op)) . '</td>';
                    echo '<td class="text-end">' . h(fs_n($add)) . '</td>';
                    echo '<td class="text-end">' . h(fs_n($cl)) . '</td></tr>';
                }
                echo '<tr class="fw-bold wk-double-under"><td></td>';
                echo '<td class="text-end">' . h(fs_n($sumOpen)) . '</td>';
                echo '<td class="text-end">' . h(fs_n($sumAdd)) . '</td>';
                echo '<td class="text-end">' . h(fs_n($sumClose)) . '</td></tr>';
                echo '</tbody></table>';
            }
        }

        $linkedLines = [];
        foreach ($def[2] as $capCode) {
            foreach ($fs['acc'][$capCode] ?? [] as [$acCode, $acName, $acCur, $acPri]) {
                $linkedLines[] = [$acCode, $acName, $acCur, $acPri];
            }
        }
        if ($linkedLines !== []) {
            echo '<table class="table table-sm align-middle wk-table mb-0">';
            echo '<thead><tr>';
            echo '<th></th>';
            echo '<th class="text-end" style="width:150px"><u>' . h($yc) . '</u></th>';
            echo '<th class="text-end" style="width:150px"><u>' . h($yp) . '</u></th>';
            echo '</tr></thead><tbody>';
            $totCur = $totPri = 0.0;
            foreach ($linkedLines as [$acCode, $acName, $acCur, $acPri]) {
                $totCur += $acCur;
                $totPri += $acPri;
                echo '<tr><td>' . h($acName) . '</td>';
                echo '<td class="text-end">' . h(fs_n($acCur)) . '</td>';
                echo '<td class="text-end">' . h(fs_n($acPri)) . '</td></tr>';
            }
            echo '<tr class="fw-bold wk-double-under"><td></td>';
            echo '<td class="text-end">' . h(fs_n($totCur)) . '</td>';
            echo '<td class="text-end">' . h(fs_n($totPri)) . '</td></tr>';
            echo '</tbody></table>';
        }

        echo '</div>';
    }
}

/* -------------------------------------------------------------------------
 * Request Setup & Engagement Picker
 * ---------------------------------------------------------------------- */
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

    $pageTitle = 'Select Engagement — Accounts Workings';
    if (is_file($hf = __DIR__ . '/../../includes/header-1.php')) require_once $hf;
    if (is_file($sf = __DIR__ . '/../../includes/sidebar-1.php')) require_once $sf;
    ?>
    <div class="container-fluid py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <div class="text-uppercase small fw-bold text-primary"><?= h(FS_FIRM) ?> &middot; Statutory Accounts Workings</div>
                <h4 class="fw-bold mb-0"><i class="bi bi-file-earmark-spreadsheet text-primary me-2"></i>Select Client Engagement</h4>
                <p class="text-muted small mb-0">Prepare accounts workings from imported/manual Trial Balance, General Ledger, or direct manual workings entry.</p>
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
                            <button type="submit" class="btn btn-sm btn-primary w-100"><i class="bi bi-folder2-open me-1"></i> Open Accounts Workings</button>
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
$sourceMode = (string)($_GET['source'] ?? 'auto');
if (!isset(FS_SOURCES[$sourceMode])) $sourceMode = 'auto';
$useManualMode = ($sourceMode === 'manual');
$base = FS_SELF_FILE . '?plan_id=' . $planId . '&source=' . urlencode($sourceMode);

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
if (!$plan) { header('Location: ' . FS_SELF_FILE . '?error=plan_not_found'); exit; }

$client = (string)$plan['company_name'];
$year   = (int)($plan['audit_year'] ?: date('Y'));
$yc     = (string)$year;
$yp     = (string)($year - 1);
$yearStart = "$year-01-01";
$yearEnd   = "$year-12-31";

/* -------------------------------------------------------------------------
 * Load working data
 * ---------------------------------------------------------------------- */
$tbStmt = $conn->prepare('SELECT * FROM fs_tb_lines WHERE plan_id=? ORDER BY account_code ASC');
$tbStmt->execute([$planId]);
$tbLines = $tbStmt->fetchAll(PDO::FETCH_ASSOC);

$adjStmt = $conn->prepare('SELECT * FROM fs_adjustments WHERE plan_id=? ORDER BY adj_id ASC');
$adjStmt->execute([$planId]);
$adjustments = $adjStmt->fetchAll(PDO::FETCH_ASSOC);

$manualRows = [];
try {
    $mStmt = $conn->prepare('SELECT * FROM fs_manual_workings WHERE plan_id=?');
    $mStmt->execute([$planId]);
    foreach ($mStmt->fetchAll(PDO::FETCH_ASSOC) as $mr) {
        $manualRows[(string)$mr['caption_code']] = $mr;
    }
} catch (PDOException $e) {
    // Created automatically when saving manual workings
}

$adjNet = [];
foreach ($adjustments as $a) {
    if ((int)$a['is_posted'] !== 1) continue;
    $amt = (float)$a['amount'];
    $adjNet[$a['dr_account']] = ($adjNet[$a['dr_account']] ?? 0.0) + $amt;
    $adjNet[$a['cr_account']] = ($adjNet[$a['cr_account']] ?? 0.0) - $amt;
}

$fs = fs_compute($tbLines, $adjNet, $adjusted, $manualRows, $useManualMode);
$cf = fs_cashflow($fs);

/* -------------------------------------------------------------------------
 * GET exports (CSV templates in exact 9-column layout & Statement CSV export)
 * ---------------------------------------------------------------------- */
if (($_GET['download'] ?? '') !== '') {
    $dl = (string)$_GET['download'];
    header('Content-Type: text/csv; charset=UTF-8');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    if ($dl === 'tb_template') {
        header('Content-Disposition: attachment; filename="TB_Import_Template_' . $planId . '.csv"');
        fputcsv($out, ['Account', 'Account Description', 'Date', 'Reference', 'Jrnl', 'Trans Description', 'Debit Amt', 'Credit Amt', 'Balance']);
        fputcsv($out, ['1010', 'Fixed assets(net)', $yc . '-07-07', 'TB-01', 'OB', 'Opening / TB Balance', '90538785.38', '0.00', '90538785.38']);
        fputcsv($out, ['1050', 'Trade and Other Receivables', $yc . '-07-07', 'TB-02', 'OB', 'Opening / TB Balance', '22886536.51', '0.00', '22886536.51']);
        fputcsv($out, ['1090', 'Cash and cash Equivalent', $yc . '-07-07', 'TB-03', 'OB', 'Opening / TB Balance', '10444747.44', '0.00', '10444747.44']);
        fputcsv($out, ['2010', 'Trade and other payables', $yc . '-07-07', 'TB-04', 'OB', 'Opening / TB Balance', '0.00', '13278209.87', '-13278209.87']);
        fputcsv($out, ['3010', 'Capital', $yc . '-07-07', 'TB-05', 'OB', 'Opening / TB Balance', '0.00', '20000000.00', '-20000000.00']);
        fputcsv($out, ['4010', 'SALES', $yc . '-07-07', 'TB-06', 'GJ', 'Sales revenue', '0.00', '780811626.70', '-780811626.70']);
        fputcsv($out, ['5010', 'COST OF SALES', $yc . '-07-07', 'TB-07', 'GJ', 'Cost of sales', '768155743.79', '0.00', '768155743.79']);
        fputcsv($out, ['6010', 'Administrative Expense', $yc . '-07-07', 'TB-08', 'GJ', 'Administrative expense', '9207814.15', '0.00', '9207814.15']);
        fclose($out);
        exit;
    }

    if ($dl === 'gl_template') {
        header('Content-Disposition: attachment; filename="GL_Import_Template_' . $planId . '.csv"');
        fputcsv($out, ['Account', 'Account Description', 'Date', 'Reference', 'Jrnl', 'Trans Description', 'Debit Amt', 'Credit Amt', 'Balance']);
        fputcsv($out, ['1090', 'Cash and cash Equivalent', $yc . '-07-07', 'RV-001', 'CR', 'Bank receipt', '10444747.44', '0.00', '10444747.44']);
        fputcsv($out, ['4010', 'SALES', $yc . '-07-07', 'INV-001', 'SJ', 'Sales revenue', '0.00', '780811626.70', '-780811626.70']);
        fclose($out);
        exit;
    }

    if ($dl === 'statements_csv') {
        header('Content-Disposition: attachment; filename="Accounts_Workings_' . $planId . '_' . $yc . '.csv"');
        fputcsv($out, [strtoupper($client), 'BALANCE SHEET - AS AT ' . FS_PERIOD_LABEL . ', ' . $yc, 'Currency: ' . FS_CURRENCY_NAME]);
        fputcsv($out, ['Line Item', 'Notes', $yc, $yp]);
        foreach (FS_CAPTIONS as $code => $c) {
            if ($c[0] !== 'BS') continue;
            fputcsv($out, [$c[2], $c[4], fs_v($fs, $code, 'cur'), fs_v($fs, $code, 'pri')]);
        }
        fputcsv($out, ['TOTAL ASSET', '', $fs['bs']['cur']['total_asset'], $fs['bs']['pri']['total_asset']]);
        fputcsv($out, []);
        fputcsv($out, ['INCOME STATEMENT - FOR THE YEAR ENDED ' . FS_PERIOD_LABEL . ', ' . $yc, 'Notes', $yc, $yp]);
        fputcsv($out, ['SALES', '10', $fs['pl']['cur']['sales'], $fs['pl']['pri']['sales']]);
        fputcsv($out, ['COST OF SALES', '11', -$fs['pl']['cur']['cogs'], -$fs['pl']['pri']['cogs']]);
        fputcsv($out, ['GROSS PROFIT', '', $fs['pl']['cur']['gross_profit'], $fs['pl']['pri']['gross_profit']]);
        fputcsv($out, ['TO RETAINED EARNING', '', $fs['pl']['cur']['to_ret_earn'], $fs['pl']['pri']['to_ret_earn']]);
        fclose($out);
        exit;
    }
}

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
                    $upd->execute([
                        mb_substr(trim((string)$r['name']), 0, 200),
                        fs_num($r['debit'] ?? 0),
                        fs_num($r['credit'] ?? 0),
                        fs_num($r['pdebit'] ?? 0),
                        fs_num($r['pcredit'] ?? 0),
                        isset(FS_CAPTIONS[$cap]) ? $cap : null,
                        $id,
                        $planId,
                    ]);
                }
                $n = (array)($_POST['new'] ?? []);
                if (trim((string)($n['code'] ?? '')) !== '') {
                    $cap = (string)($n['caption'] ?? '');
                    $conn->prepare('INSERT INTO fs_tb_lines (plan_id, account_code, account_name, debit, credit, prior_debit, prior_credit, caption_code) VALUES (?,?,?,?,?,?,?,?)')
                         ->execute([
                             $planId,
                             mb_substr(trim((string)$n['code']), 0, 30),
                             mb_substr(trim((string)($n['name'] ?? '')), 0, 200),
                             fs_num($n['debit'] ?? 0),
                             fs_num($n['credit'] ?? 0),
                             fs_num($n['pdebit'] ?? 0),
                             fs_num($n['pcredit'] ?? 0),
                             isset(FS_CAPTIONS[$cap]) ? $cap : null,
                         ]);
                }
                $conn->commit();
                $msg = 'Trial balance saved.';
                break;

            case 'import_tb':
                // Expects: Account | Account Description | Date | Reference | Jrnl | Trans Description | Debit Amt | Credit Amt | Balance
                $rows = fs_read_csv('csv');
                $agg = [];
                foreach ($rows as $r) {
                    $parsed = fs_parse_ledger_row($r, $yearEnd);
                    if ($parsed === null) continue;
                    $code = $parsed['account_code'];
                    if (!isset($agg[$code])) {
                        $agg[$code] = [
                            'name'   => $parsed['account_name'],
                            'debit'  => 0.0,
                            'credit' => 0.0,
                        ];
                    }
                    if ($parsed['account_name'] !== '') {
                        $agg[$code]['name'] = $parsed['account_name'];
                    }
                    $agg[$code]['debit']  += $parsed['debit'];
                    $agg[$code]['credit'] += $parsed['credit'];
                }

                $ins = $conn->prepare('INSERT INTO fs_tb_lines (plan_id, account_code, account_name, debit, credit)
                    VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE account_name=IF(VALUES(account_name)="", account_name, VALUES(account_name)),
                    debit=VALUES(debit), credit=VALUES(credit)');
                $conn->beginTransaction();
                foreach ($agg as $code => $accData) {
                    $ins->execute([$planId, $code, $accData['name'], $accData['debit'], $accData['credit']]);
                }
                $conn->commit();
                $msg = count($agg) . ' trial balance accounts imported from the 9-column ledger/TB layout.';
                break;

            case 'add_gl':
                $d = DateTime::createFromFormat('Y-m-d', trim((string)($_POST['entry_date'] ?? '')));
                $code = trim((string)($_POST['account_code'] ?? ''));
                if (!$d || $code === '') {
                    throw new FsValidation('Please provide a valid entry date (YYYY-MM-DD) and account code.');
                }
                $conn->prepare('INSERT INTO fs_gl_entries (plan_id, entry_date, account_code, account_name, description, reference, debit, credit) VALUES (?,?,?,?,?,?,?,?)')
                     ->execute([
                         $planId,
                         $d->format('Y-m-d'),
                         mb_substr($code, 0, 30),
                         mb_substr(trim((string)($_POST['account_name'] ?? '')), 0, 200),
                         mb_substr(trim((string)($_POST['description'] ?? '')), 0, 255),
                         mb_substr(trim((string)($_POST['reference'] ?? '')), 0, 60),
                         fs_num($_POST['debit'] ?? 0),
                         fs_num($_POST['credit'] ?? 0),
                     ]);
                $msg = 'General ledger entry posted.';
                break;

            case 'import_gl':
                // Expects: Account | Account Description | Date | Reference | Jrnl | Trans Description | Debit Amt | Credit Amt | Balance
                $rows = fs_read_csv('csv');
                $ins = $conn->prepare('INSERT INTO fs_gl_entries (plan_id, entry_date, account_code, account_name, description, reference, debit, credit) VALUES (?,?,?,?,?,?,?,?)');
                $conn->beginTransaction();
                $count = $skipped = 0;
                foreach ($rows as $r) {
                    $parsed = fs_parse_ledger_row($r, $yearEnd);
                    if ($parsed === null) { $skipped++; continue; }
                    $ins->execute([
                        $planId,
                        $parsed['entry_date'],
                        $parsed['account_code'],
                        $parsed['account_name'],
                        $parsed['description'],
                        $parsed['reference'],
                        $parsed['debit'],
                        $parsed['credit'],
                    ]);
                    $count++;
                }
                $conn->commit();
                $msg = "$count GL entries imported" . ($skipped ? " ($skipped header/blank rows skipped)." : '.');
                break;

            case 'clear_gl':
                $conn->prepare('DELETE FROM fs_gl_entries WHERE plan_id=?')->execute([$planId]);
                $msg = 'General ledger cleared.';
                break;

            case 'build_tb':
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
                    ON DUPLICATE KEY UPDATE account_name=IF(VALUES(account_name)="", account_name, VALUES(account_name)), debit=VALUES(debit), credit=VALUES(credit)');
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
                $upd = $conn->prepare('UPDATE fs_tb_lines SET caption_code=? WHERE line_id=? AND plan_id=?');
                $mapped = 0;
                foreach ($sel->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $name = (string)$row['account_name'];
                    foreach (FS_AUTOMAP as [$pattern, $capCode]) {
                        if (preg_match($pattern, $name)) {
                            $upd->execute([$capCode, (int)$row['line_id'], $planId]);
                            $mapped++;
                            break;
                        }
                    }
                }
                $msg = "Auto-mapped $mapped unmapped trial balance accounts. Please review all caption assignments.";
                break;

            case 'save_manual_wk':
                $conn->exec("
                    CREATE TABLE IF NOT EXISTS fs_manual_workings (
                        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        plan_id INT UNSIGNED NOT NULL,
                        caption_code VARCHAR(32) NOT NULL,
                        cur_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                        pri_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                        is_active TINYINT(1) NOT NULL DEFAULT 1,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        UNIQUE KEY uq_plan_caption (plan_id, caption_code)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                ");
                $conn->beginTransaction();
                $upM = $conn->prepare('INSERT INTO fs_manual_workings (plan_id, caption_code, cur_amount, pri_amount, is_active)
                    VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE cur_amount=VALUES(cur_amount), pri_amount=VALUES(pri_amount), is_active=VALUES(is_active)');
                foreach (FS_CAPTIONS as $code => $cDef) {
                    $in = (array)($_POST['manual'][$code] ?? []);
                    $curVal = fs_num($in['cur'] ?? 0);
                    $priVal = fs_num($in['pri'] ?? 0);
                    $active = !empty($in['active']) ? 1 : 0;
                    $upM->execute([$planId, $code, $curVal, $priVal, $active]);
                }
                $conn->commit();
                $sourceMode = 'manual';
                $msg = 'Manually recorded workings saved.';
                break;

            case 'add_adj':
                $ajeNo  = mb_substr(trim((string)($_POST['aje_no'] ?? '')), 0, 30);
                $desc   = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 255);
                $drAcc  = mb_substr(trim((string)($_POST['dr_account'] ?? '')), 0, 30);
                $crAcc  = mb_substr(trim((string)($_POST['cr_account'] ?? '')), 0, 30);
                $amt    = fs_num($_POST['amount'] ?? 0);
                $posted = !empty($_POST['is_posted']) ? 1 : 0;

                if ($drAcc === '' || $crAcc === '' || $amt <= 0) {
                    throw new FsValidation('Please select both debit and credit accounts and enter an amount greater than zero.');
                }
                if ($drAcc === $crAcc) {
                    throw new FsValidation('Debit account and credit account cannot be the same.');
                }
                if ($ajeNo === '') {
                    $ajeNo = 'AJE-' . str_pad((string)random_int(1, 999), 3, '0', STR_PAD_LEFT);
                }
                $conn->prepare('INSERT INTO fs_adjustments (plan_id, aje_no, description, dr_account, cr_account, amount, is_posted) VALUES (?,?,?,?,?,?,?)')
                     ->execute([$planId, $ajeNo, $desc, $drAcc, $crAcc, $amt, $posted]);
                $msg = "Audit journal entry $ajeNo saved.";
                break;

            case 'toggle_adj':
                $adjId = (int)($_POST['adj_id'] ?? 0);
                $conn->prepare('UPDATE fs_adjustments SET is_posted = 1 - is_posted WHERE adj_id=? AND plan_id=?')
                     ->execute([$adjId, $planId]);
                $msg = 'Audit adjustment status updated.';
                break;

            case 'del_adj':
                $adjId = (int)($_POST['adj_id'] ?? 0);
                $conn->prepare('DELETE FROM fs_adjustments WHERE adj_id=? AND plan_id=?')
                     ->execute([$adjId, $planId]);
                $msg = 'Audit adjustment deleted.';
                break;

            case 'save_notes':
                $conn->beginTransaction();
                $up = $conn->prepare('INSERT INTO fs_notes (plan_id, note_key, title, narrative) VALUES (?,?,?,?)
                    ON DUPLICATE KEY UPDATE title=VALUES(title), narrative=VALUES(narrative)');
                foreach ((array)($_POST['notes'] ?? []) as $key => $nData) {
                    if (!isset(FS_NOTES[$key])) continue;
                    $title = mb_substr(trim((string)($nData['title'] ?? FS_NOTES[$key][1])), 0, 200);
                    $narr  = (string)($nData['narrative'] ?? '');
                    $up->execute([$planId, $key, $title, $narr]);
                }
                $conn->commit();
                $msg = 'Notes to the accounts saved.';
                break;

            default:
                throw new FsValidation('Unknown action requested.');
        }

        $_SESSION['fs_flash'] = $msg;
        header('Location: ' . FS_SELF_FILE . '?plan_id=' . $planId . '&source=' . urlencode($sourceMode) . '&tab=' . urlencode($postTab) . ($adjusted ? '' : '&basis=unadjusted'));
        exit;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        $errors[] = $e instanceof FsValidation ? $e->getMessage() : 'Operation failed: ' . $e->getMessage();
        $tab = $postTab;
    }
}

/* -------------------------------------------------------------------------
 * Load remaining data for display
 * ---------------------------------------------------------------------- */
$glStmt = $conn->prepare('SELECT * FROM fs_gl_entries WHERE plan_id=? ORDER BY entry_date ASC, entry_id ASC LIMIT 500');
$glStmt->execute([$planId]);
$glEntries = $glStmt->fetchAll(PDO::FETCH_ASSOC);

$noteStmt = $conn->prepare('SELECT * FROM fs_notes WHERE plan_id=?');
$noteStmt->execute([$planId]);
$savedNotes = [];
foreach ($noteStmt->fetchAll(PDO::FETCH_ASSOC) as $nr) {
    $savedNotes[$nr['note_key']] = $nr;
}

$accountNames = [];
foreach ($tbLines as $l) {
    $accountNames[$l['account_code']] = $l['account_name'];
}

$totDr = $totCr = $totPDr = $totPCr = 0.0;
foreach ($tbLines as $l) {
    $totDr  += (float)$l['debit'];
    $totCr  += (float)$l['credit'];
    $totPDr += (float)$l['prior_debit'];
    $totPCr += (float)$l['prior_credit'];
}

$pageTitle = 'Accounts Workings - ' . $client;
if (is_file($hf = __DIR__ . '/../../includes/header-1.php')) require_once $hf;
if (is_file($sf = __DIR__ . '/../../includes/sidebar-1.php')) require_once $sf;

$csrfInput = '<input type="hidden" name="csrf_token" value="' . h($csrf) . '">';
?>
<style>
.print-only { display: none; }
.wk-table th, .wk-table td { padding: .3rem .45rem; font-size: 12.5px; border: none !important; }
.wk-table tr.border-top td { border-top: 1px solid #212529 !important; }
.wk-table tr.border-bottom td { border-bottom: 1px solid #212529 !important; }
.wk-table tr.wk-double-under td { border-top: 1px solid #212529 !important; border-bottom: 3px double #212529 !important; }
.wk-prior-col { background-color: #f3f4f6; }
@media print {
    .no-print { display: none !important; }
    .print-only { display: block !important; }
    body { background: #fff !important; color: #000 !important; font-size: 10pt; }
    .card { border: none !important; box-shadow: none !important; }
    .wk-prior-col { background-color: #f3f4f6 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .fs-page-break { page-break-before: always; }
    .print-footer-credit {
        position: fixed;
        bottom: 10px;
        left: 15px;
        font-size: 8pt;
        color: #495057;
    }
}
</style>

<div class="container-fluid py-3">
    <!-- Top Header Bar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
        <div>
            <div class="text-uppercase small fw-bold text-primary"><?= h(FS_FIRM) ?> &middot; Statutory Accounts Workings</div>
            <h4 class="fw-bold mb-0"><i class="bi bi-file-earmark-spreadsheet text-primary me-2"></i><?= h($client) ?> — Accounts Workings (<?= h(FS_PERIOD_LABEL) ?>, <?= h($yc) ?>)</h4>
            <small class="text-muted">Engagement: <?= h($plan['engagement_title']) ?> &middot; Mode: <strong><?= h(FS_SOURCES[$sourceMode]) ?></strong> &middot; Currency: <?= h(FS_CURRENCY_NAME) ?> (<?= FS_CURRENCY_CODE ?>)</small>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= h(FS_SELF_FILE) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-building me-1"></i> Switch Client</a>
            <a href="<?= h(FS_SCORECARD_URL . '?plan_id=' . $planId) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Scorecard</a>
            <a href="<?= h(FS_SELF_FILE . '?plan_id=' . $planId . '&tab=' . $tab . '&source=' . ($useManualMode ? 'auto' : 'manual') . ($adjusted ? '' : '&basis=unadjusted')) ?>" class="btn btn-sm btn-outline-warning">
                <i class="bi bi-pencil-square me-1"></i> Source: <strong><?= $useManualMode ? 'Manual Workings' : 'TB / GL + AJE' ?></strong>
            </a>
            <a href="<?= h($base . '&tab=' . $tab . '&basis=' . ($adjusted ? 'unadjusted' : 'adjusted')) ?>" class="btn btn-sm btn-outline-info">
                <i class="bi bi-sliders me-1"></i> Basis: <strong><?= $adjusted ? 'Adjusted (Post-AJE)' : 'Unadjusted (Per Client TB)' ?></strong>
            </a>
            <a href="<?= h($base . '&download=statements_csv' . ($adjusted ? '' : '&basis=unadjusted')) ?>" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-excel me-1"></i> Export CSV</a>
            <button type="button" onclick="window.print();" class="btn btn-sm btn-outline-dark"><i class="bi bi-printer me-1"></i> Print / PDF</button>
        </div>
    </div>

    <?php if ($flash !== ''): ?>
        <div class="alert alert-success py-2 no-print"><?= h($flash) ?></div>
    <?php endif; ?>
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-danger py-2 no-print"><?= h($err) ?></div>
    <?php endforeach; ?>

    <!-- Diagnostics Strip -->
    <div class="row g-2 mb-3 no-print">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-2 px-3 small">
                    <div class="text-muted">TB Balance Check (<?= h($yc) ?>)</div>
                    <div class="fw-bold <?= abs($fs['tbdiff']['cur']) < 0.01 ? 'text-success' : 'text-danger' ?>">
                        <?= abs($fs['tbdiff']['cur']) < 0.01 ? 'Balanced (0.00)' : 'Out of Balance: ' . fs_n($fs['tbdiff']['cur']) ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-2 px-3 small">
                    <div class="text-muted">Unmapped TB Accounts</div>
                    <div class="fw-bold <?= $fs['unmapped']['count'] === 0 ? 'text-success' : 'text-warning' ?>">
                        <?= $fs['unmapped']['count'] === 0 ? 'All Mapped (0)' : $fs['unmapped']['count'] . ' Account(s) (' . fs_n($fs['unmapped']['cur']) . ')' ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-2 px-3 small">
                    <div class="text-muted">To Retained Earning (<?= h($yc) ?>)</div>
                    <div class="fw-bold text-primary"><?= fs_n($fs['pl']['cur']['to_ret_earn']) ?> <?= FS_CURRENCY_CODE ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-2 px-3 small">
                    <div class="text-muted">Cash Flow Reconciliation</div>
                    <div class="fw-bold <?= abs($cf['diff']) < 0.01 ? 'text-success' : 'text-danger' ?>">
                        <?= abs($cf['diff']) < 0.01 ? 'Reconciled to Cash' : 'Variance: ' . fs_n($cf['diff']) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <ul class="nav nav-tabs mb-3 no-print">
        <?php foreach (FS_TABS as $tKey => $tLabel): ?>
            <li class="nav-item">
                <a class="nav-link <?= $tab === $tKey ? 'active fw-bold' : '' ?>"
                   href="<?= h($base . '&tab=' . $tKey . ($adjusted ? '' : '&basis=unadjusted')) ?>">
                    <?= h($tLabel) ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if ($tab === 'tb'): ?>
    <!-- TAB 1: IMPORTED OR MANUALLY RECORDED TRIAL BALANCE -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="mb-0 fw-bold">Trial Balance (Imported CSV or Manually Recorded) &amp; Workings Caption Mapping</h6>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?= h($base . '&download=tb_template') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-download me-1"></i> CSV Template</a>
                <form method="POST" action="<?= h($base . '&tab=tb') ?>" class="d-inline">
                    <?= $csrfInput ?>
                    <input type="hidden" name="tab" value="tb">
                    <input type="hidden" name="action" value="auto_map">
                    <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-magic me-1"></i> Auto-Map Unmapped</button>
                </form>
                <form method="POST" action="<?= h($base . '&tab=tb') ?>" class="d-inline">
                    <?= $csrfInput ?>
                    <input type="hidden" name="tab" value="tb">
                    <input type="hidden" name="action" value="build_tb">
                    <button type="submit" class="btn btn-sm btn-outline-success"><i class="bi bi-arrow-repeat me-1"></i> Rebuild TB from GL</button>
                </form>
            </div>
        </div>
        <div class="card-body border-bottom bg-light py-2">
            <form method="POST" action="<?= h($base . '&tab=tb') ?>" enctype="multipart/form-data" class="row g-2 align-items-center">
                <?= $csrfInput ?>
                <input type="hidden" name="tab" value="tb">
                <input type="hidden" name="action" value="import_tb">
                <div class="col-auto"><label class="small fw-semibold mb-0">Import CSV (Account, Account Description, Date, Reference, Jrnl, Trans Description, Debit Amt, Credit Amt, Balance):</label></div>
                <div class="col-md-4"><input type="file" name="csv" accept=".csv" class="form-control form-control-sm" required></div>
                <div class="col-auto"><button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-upload me-1"></i> Upload &amp; Merge</button></div>
            </form>
        </div>
        <div class="card-body p-0">
            <form method="POST" action="<?= h($base . '&tab=tb') ?>">
                <?= $csrfInput ?>
                <input type="hidden" name="tab" value="tb">
                <input type="hidden" name="action" value="save_tb">
                <div class="table-responsive">
                    <table class="table table-sm table-bordered table-hover align-middle mb-0" style="font-size: 12px;">
                        <thead class="table-light">
                            <tr>
                                <th style="width:95px">Code</th>
                                <th>Account Name</th>
                                <th style="width:115px" class="text-end"><?= h($yc) ?> Dr</th>
                                <th style="width:115px" class="text-end"><?= h($yc) ?> Cr</th>
                                <th style="width:115px" class="text-end"><?= h($yp) ?> Dr</th>
                                <th style="width:115px" class="text-end"><?= h($yp) ?> Cr</th>
                                <th style="width:250px">Workings Caption</th>
                                <th style="width:55px" class="text-center">Del</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tbLines as $l):
                                $lid = (int)$l['line_id'];
                            ?>
                            <tr>
                                <td class="fw-semibold"><?= h($l['account_code']) ?></td>
                                <td><input type="text" name="rows[<?= $lid ?>][name]" value="<?= h($l['account_name']) ?>" class="form-control form-control-sm"></td>
                                <td><input type="text" name="rows[<?= $lid ?>][debit]" value="<?= number_format((float)$l['debit'], 2, '.', '') ?>" class="form-control form-control-sm text-end"></td>
                                <td><input type="text" name="rows[<?= $lid ?>][credit]" value="<?= number_format((float)$l['credit'], 2, '.', '') ?>" class="form-control form-control-sm text-end"></td>
                                <td><input type="text" name="rows[<?= $lid ?>][pdebit]" value="<?= number_format((float)$l['prior_debit'], 2, '.', '') ?>" class="form-control form-control-sm text-end"></td>
                                <td><input type="text" name="rows[<?= $lid ?>][pcredit]" value="<?= number_format((float)$l['prior_credit'], 2, '.', '') ?>" class="form-control form-control-sm text-end"></td>
                                <td>
                                    <select name="rows[<?= $lid ?>][caption]" class="form-select form-select-sm <?= empty($l['caption_code']) ? 'border-warning' : '' ?>">
                                        <?= fs_caption_options($l['caption_code']) ?>
                                    </select>
                                </td>
                                <td class="text-center"><input type="checkbox" name="rows[<?= $lid ?>][delete]" value="1" class="form-check-input"></td>
                            </tr>
                            <?php endforeach; ?>
                            <tr class="table-info">
                                <td><input type="text" name="new[code]" placeholder="Manual Code" class="form-control form-control-sm"></td>
                                <td><input type="text" name="new[name]" placeholder="Manual Account Name" class="form-control form-control-sm"></td>
                                <td><input type="text" name="new[debit]" value="0.00" class="form-control form-control-sm text-end"></td>
                                <td><input type="text" name="new[credit]" value="0.00" class="form-control form-control-sm text-end"></td>
                                <td><input type="text" name="new[pdebit]" value="0.00" class="form-control form-control-sm text-end"></td>
                                <td><input type="text" name="new[pcredit]" value="0.00" class="form-control form-control-sm text-end"></td>
                                <td><select name="new[caption]" class="form-select form-select-sm"><?= fs_caption_options(null) ?></select></td>
                                <td class="text-center small text-muted">New</td>
                            </tr>
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="2" class="text-end">UNADJUSTED TRIAL BALANCE TOTALS:</td>
                                <td class="text-end"><?= fs_n($totDr) ?></td>
                                <td class="text-end"><?= fs_n($totCr) ?></td>
                                <td class="text-end"><?= fs_n($totPDr) ?></td>
                                <td class="text-end"><?= fs_n($totPCr) ?></td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="p-2 bg-light d-flex justify-content-end">
                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-save me-1"></i> Save Trial Balance &amp; Mappings</button>
                </div>
            </form>
        </div>
    </div>

    <?php elseif ($tab === 'gl'): ?>
    <!-- TAB 2: IMPORTED OR MANUALLY RECORDED GENERAL LEDGER -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="mb-0 fw-bold">General Ledger (Imported CSV or Manually Posted Entries)</h6>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?= h($base . '&download=gl_template') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-download me-1"></i> GL CSV Template</a>
                <form method="POST" action="<?= h($base . '&tab=gl') ?>" class="d-inline">
                    <?= $csrfInput ?>
                    <input type="hidden" name="tab" value="gl">
                    <input type="hidden" name="action" value="build_tb">
                    <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-calculator me-1"></i> Generate / Rebuild Trial Balance from GL</button>
                </form>
                <form method="POST" action="<?= h($base . '&tab=gl') ?>" class="d-inline" onsubmit="return confirm('Clear all General Ledger rows for this engagement?');">
                    <?= $csrfInput ?>
                    <input type="hidden" name="tab" value="gl">
                    <input type="hidden" name="action" value="clear_gl">
                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1"></i> Clear GL</button>
                </form>
            </div>
        </div>
        <div class="card-body border-bottom bg-light py-2">
            <form method="POST" action="<?= h($base . '&tab=gl') ?>" enctype="multipart/form-data" class="row g-2 align-items-center mb-2">
                <?= $csrfInput ?>
                <input type="hidden" name="tab" value="gl">
                <input type="hidden" name="action" value="import_gl">
                <div class="col-auto"><label class="small fw-semibold mb-0">Import GL CSV (Account, Account Description, Date, Reference, Jrnl, Trans Description, Debit Amt, Credit Amt, Balance):</label></div>
                <div class="col-md-4"><input type="file" name="csv" accept=".csv" class="form-control form-control-sm" required></div>
                <div class="col-auto"><button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-upload me-1"></i> Upload GL</button></div>
            </form>
            <form method="POST" action="<?= h($base . '&tab=gl') ?>" class="row g-2 align-items-end pt-2 border-top">
                <?= $csrfInput ?>
                <input type="hidden" name="tab" value="gl">
                <input type="hidden" name="action" value="add_gl">
                <div class="col-md-2"><label class="form-label small mb-0">Date</label><input type="date" name="entry_date" value="<?= h($yearEnd) ?>" class="form-control form-control-sm" required></div>
                <div class="col-md-1"><label class="form-label small mb-0">Account</label><input type="text" name="account_code" placeholder="1010" class="form-control form-control-sm" required></div>
                <div class="col-md-2"><label class="form-label small mb-0">Account Description</label><input type="text" name="account_name" placeholder="Cash and cash Equivalent" class="form-control form-control-sm"></div>
                <div class="col-md-3"><label class="form-label small mb-0">Trans Description</label><input type="text" name="description" placeholder="Manual journal entry" class="form-control form-control-sm"></div>
                <div class="col-md-1"><label class="form-label small mb-0">Reference</label><input type="text" name="reference" placeholder="JV-01" class="form-control form-control-sm"></div>
                <div class="col-md-1"><label class="form-label small mb-0">Debit Amt</label><input type="text" name="debit" value="0.00" class="form-control form-control-sm text-end"></div>
                <div class="col-md-1"><label class="form-label small mb-0">Credit Amt</label><input type="text" name="credit" value="0.00" class="form-control form-control-sm text-end"></div>
                <div class="col-md-1"><button type="submit" class="btn btn-sm btn-primary w-100">Post</button></div>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-bordered table-hover align-middle mb-0" style="font-size: 12px;">
                    <thead class="table-light">
                        <tr>
                            <th>Account</th>
                            <th>Account Description</th>
                            <th>Date</th>
                            <th>Reference</th>
                            <th>Trans Description</th>
                            <th class="text-end">Debit Amt</th>
                            <th class="text-end">Credit Amt</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($glEntries !== []): ?>
                            <?php foreach ($glEntries as $ge): ?>
                            <tr>
                                <td class="fw-semibold"><?= h($ge['account_code']) ?></td>
                                <td><?= h($ge['account_name']) ?></td>
                                <td><?= h($ge['entry_date']) ?></td>
                                <td><?= h($ge['reference']) ?></td>
                                <td><?= h($ge['description']) ?></td>
                                <td class="text-end"><?= fs_n((float)$ge['debit']) ?></td>
                                <td class="text-end"><?= fs_n((float)$ge['credit']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">No general ledger entries recorded or imported yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php elseif ($tab === 'adj'): ?>
    <!-- TAB 3: AUDIT ADJUSTMENTS -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white py-2">
            <h6 class="mb-0 fw-bold">Audit Journal Entries (AJEs) — Adjusting &amp; Reclassification Schedule</h6>
        </div>
        <div class="card-body border-bottom bg-light">
            <form method="POST" action="<?= h($base . '&tab=adj') ?>" class="row g-2 align-items-end">
                <?= $csrfInput ?>
                <input type="hidden" name="tab" value="adj">
                <input type="hidden" name="action" value="add_adj">
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">AJE Ref</label>
                    <input type="text" name="aje_no" placeholder="AJE-01" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Debit Account</label>
                    <select name="dr_account" class="form-select form-select-sm" required>
                        <option value="">-- Select Debit Account --</option>
                        <?php foreach ($tbLines as $l): ?>
                            <option value="<?= h($l['account_code']) ?>"><?= h($l['account_code'] . ' - ' . $l['account_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Credit Account</label>
                    <select name="cr_account" class="form-select form-select-sm" required>
                        <option value="">-- Select Credit Account --</option>
                        <?php foreach ($tbLines as $l): ?>
                            <option value="<?= h($l['account_code']) ?>"><?= h($l['account_code'] . ' - ' . $l['account_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Amount (<?= FS_CURRENCY_CODE ?>)</label>
                    <input type="text" name="amount" placeholder="0.00" class="form-control form-control-sm text-end" required>
                </div>
                <div class="col-md-2">
                    <div class="form-check mb-1">
                        <input type="checkbox" name="is_posted" value="1" id="isPostedChk" class="form-check-input" checked>
                        <label for="isPostedChk" class="form-check-label small">Post to Adjusted FS</label>
                    </div>
                </div>
                <div class="col-md-10">
                    <label class="form-label small fw-semibold mb-1">Audit Explanation / Working Paper Reference</label>
                    <input type="text" name="description" placeholder="e.g., Accrual of audit fees / OB-Adjustment / Prior year tax adjustment" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-sm btn-primary w-100"><i class="bi bi-plus-circle me-1"></i> Add AJE</button>
                </div>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0" style="font-size: 12px;">
                    <thead class="table-light">
                        <tr>
                            <th>AJE Ref</th>
                            <th>Narration / Audit Basis</th>
                            <th>Debit Account</th>
                            <th>Credit Account</th>
                            <th class="text-end">Amount</th>
                            <th class="text-center">Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($adjustments !== []): ?>
                            <?php foreach ($adjustments as $adj):
                                $adjId = (int)$adj['adj_id'];
                                $posted = (int)$adj['is_posted'] === 1;
                            ?>
                            <tr>
                                <td class="fw-bold"><?= h($adj['aje_no']) ?></td>
                                <td><?= h($adj['description']) ?></td>
                                <td><?= h($adj['dr_account'] . ' ' . ($accountNames[$adj['dr_account']] ?? '')) ?></td>
                                <td><?= h($adj['cr_account'] . ' ' . ($accountNames[$adj['cr_account']] ?? '')) ?></td>
                                <td class="text-end fw-semibold"><?= fs_n((float)$adj['amount']) ?></td>
                                <td class="text-center">
                                    <span class="badge bg-<?= $posted ? 'success' : 'secondary' ?>"><?= $posted ? 'Posted' : 'Passed / Unposted' ?></span>
                                </td>
                                <td class="text-end">
                                    <form method="POST" action="<?= h($base . '&tab=adj') ?>" class="d-inline">
                                        <?= $csrfInput ?>
                                        <input type="hidden" name="tab" value="adj">
                                        <input type="hidden" name="action" value="toggle_adj">
                                        <input type="hidden" name="adj_id" value="<?= $adjId ?>">
                                        <button type="submit" class="btn btn-xs btn-outline-secondary py-0 px-2 small"><?= $posted ? 'Unpost' : 'Post' ?></button>
                                    </form>
                                    <form method="POST" action="<?= h($base . '&tab=adj') ?>" class="d-inline" onsubmit="return confirm('Delete this audit adjustment?');">
                                        <?= $csrfInput ?>
                                        <input type="hidden" name="tab" value="adj">
                                        <input type="hidden" name="action" value="del_adj">
                                        <input type="hidden" name="adj_id" value="<?= $adjId ?>">
                                        <button type="submit" class="btn btn-xs btn-outline-danger py-0 px-2 small">Del</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">No audit adjustments recorded yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php elseif ($tab === 'manual'): ?>
    <!-- TAB 4: DIRECT MANUAL WORKINGS ENTRY -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white py-2">
            <h6 class="mb-0 fw-bold">Manual Workings Entry — Record Workings Line Items Directly</h6>
        </div>
        <div class="card-body p-0">
            <form method="POST" action="<?= h(FS_SELF_FILE . '?plan_id=' . $planId . '&source=manual&tab=manual') ?>">
                <?= $csrfInput ?>
                <input type="hidden" name="tab" value="manual">
                <input type="hidden" name="action" value="save_manual_wk">
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0" style="font-size: 12px;">
                        <thead class="table-light">
                            <tr>
                                <th style="width:90px">Statement</th>
                                <th>Workings Line Item</th>
                                <th style="width:80px" class="text-center">Note</th>
                                <th style="width:170px" class="text-end"><?= h(FS_PERIOD_LABEL) ?>, <?= h($yc) ?></th>
                                <th style="width:170px" class="text-end">Prior (<?= h($yp) ?>)</th>
                                <th style="width:90px" class="text-center">Use Row</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (FS_CAPTIONS as $code => $cDef):
                                $mRow = $manualRows[$code] ?? null;
                                $curVal = $mRow !== null ? (float)$mRow['cur_amount'] : fs_v($fs, $code, 'cur');
                                $priVal = $mRow !== null ? (float)$mRow['pri_amount'] : fs_v($fs, $code, 'pri');
                                $isAct  = $mRow !== null ? ((int)$mRow['is_active'] === 1) : $useManualMode;
                            ?>
                            <tr>
                                <td class="fw-bold"><?= h($cDef[0]) ?></td>
                                <td><?= h($cDef[2]) ?></td>
                                <td class="text-center"><?= h($cDef[4]) ?></td>
                                <td><input type="text" name="manual[<?= h($code) ?>][cur]" value="<?= number_format($curVal, 2, '.', '') ?>" class="form-control form-control-sm text-end"></td>
                                <td><input type="text" name="manual[<?= h($code) ?>][pri]" value="<?= number_format($priVal, 2, '.', '') ?>" class="form-control form-control-sm text-end"></td>
                                <td class="text-center"><input type="checkbox" name="manual[<?= h($code) ?>][active]" value="1" class="form-check-input" <?= $isAct ? 'checked' : '' ?>></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="p-2 bg-light d-flex justify-content-end">
                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-save me-1"></i> Save Manual Workings &amp; Apply</button>
                </div>
            </form>
        </div>
    </div>

    <?php elseif ($tab === 'fs'): ?>
    <!-- TAB 5: WORKINGS FINANCIAL STATEMENTS (BS, INCOME STATEMENT, EQUITY, CASH FLOW) -->
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm p-3 mb-3">
                <?php fs_render_workings_bs($fs, $yc, $yp); ?>
            </div>
            <div class="card border-0 shadow-sm p-3">
                <?php fs_render_workings_eq($fs, $yc, $yp); ?>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm p-3 mb-3">
                <?php fs_render_workings_is($fs, $yc, $yp); ?>
            </div>
            <div class="card border-0 shadow-sm p-3">
                <?php fs_render_workings_cf($fs, $yc, $yp); ?>
            </div>
        </div>
    </div>

    <?php elseif ($tab === 'notes'): ?>
    <!-- TAB 6: NOTES TO THE ACCOUNTS -->
    <form method="POST" action="<?= h($base . '&tab=notes') ?>">
        <?= $csrfInput ?>
        <input type="hidden" name="tab" value="notes">
        <input type="hidden" name="action" value="save_notes">

        <div class="d-flex justify-content-between align-items-center mb-3 no-print">
            <p class="small text-muted mb-0">Edit establishment, accounting policy, and N.B. notes below. Account schedules pull from your active TB/GL or manual workings.</p>
            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-save me-1"></i> Save Notes to the Accounts</button>
        </div>

        <?php foreach (FS_NOTES as $nKey => $nDef):
            $saved = $savedNotes[$nKey] ?? [];
            $titleVal = $saved['title'] ?? $nDef[1];
            $narrVal  = $saved['narrative'] ?? str_replace('{client}', $client, $nDef[3]);
        ?>
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center">
                <span class="fw-bold small"><?= (int)$nDef[0] ?>. <?= h($titleVal) ?></span>
                <?php if (!empty($nDef[2])): ?>
                    <span class="badge bg-info text-dark">Linked Captions: <?= h(implode(', ', $nDef[2])) ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <div class="row g-2 mb-2">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold mb-1">Note Heading</label>
                        <input type="text" name="notes[<?= h($nKey) ?>][title]" value="<?= h($titleVal) ?>" class="form-control form-control-sm">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Narrative / Policy / N.B. Text</label>
                    <textarea name="notes[<?= h($nKey) ?>][narrative]" rows="3" class="form-control form-control-sm"><?= h($narrVal) ?></textarea>
                </div>
            </div>
        </div>
        <?php endforeach; ?>

        <div class="card border-0 shadow-sm p-3 mb-3">
            <?php fs_render_workings_notes($fs, $savedNotes, $tbLines, $client, $yc, $yp); ?>
        </div>

        <div class="d-flex justify-content-end mb-4 no-print">
            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-save me-1"></i> Save Notes to the Accounts</button>
        </div>
    </form>

    <?php elseif ($tab === 'pack'): ?>
    <!-- TAB 7: COMPLETE PRINT PACK MATCHING WORKINGS -->
    <div class="card border-0 shadow-sm p-4">
        <?php fs_render_workings_bs($fs, $yc, $yp); ?>

        <div class="fs-page-break"></div>
        <?php fs_render_workings_is($fs, $yc, $yp); ?>

        <div class="fs-page-break"></div>
        <?php fs_render_workings_eq($fs, $yc, $yp); ?>

        <div class="fs-page-break"></div>
        <?php fs_render_workings_cf($fs, $yc, $yp); ?>

        <div class="fs-page-break"></div>
        <?php fs_render_workings_notes($fs, $savedNotes, $tbLines, $client, $yc, $yp); ?>
    </div>
    <?php endif; ?>
</div>

<div class="print-only print-footer-credit">
    Designed and developed by HAB IT Solutions
</div>

<?php
if (is_file($ft = __DIR__ . '/../../includes/footer-1.php')) require_once $ft;
?>