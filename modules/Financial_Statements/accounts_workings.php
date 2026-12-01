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
define('FS_SELF_FILE', basename(__FILE__));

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
    'ESTABLISHMENT' => [
        1,
        'ESTABLISHMENT',
        [],
        "{client} is a [legal form] incorporated or established in [jurisdiction] on [date]. Its principal activity is [describe principal activity]. The registered office is located at [address]. Update this disclosure using the entity’s current legal registration documents.",
    ],
    'POLICIES' => [
        2,
        'ACCOUNTING POLICIES',
        [],
        "The principal accounting policies adopted by the company are stated below:\n\na. Basis of preparation\nThe financial statements are prepared in accordance with the financial reporting framework selected by the entity and on the historical cost basis, except where another measurement basis is required by that framework.\n\nb. Property, plant and equipment\nProperty, plant and equipment are measured and depreciated in accordance with the applicable financial reporting framework. Depreciation methods, useful lives and residual values are based on management’s best estimates of the consumption of economic benefits and are reviewed at each reporting date. Tax depreciation rates are not automatically treated as accounting depreciation rates.\n\nc. Trade and other payables\nTrade and other payables are recognised for obligations to pay for goods or services received, whether or not invoiced, and are measured in accordance with the applicable financial reporting framework.",
    ],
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
    'tb'     => 'Trial Balance Import & Map',
    'fs'     => 'Financial Statements',
    'notes'  => 'Notes to the Accounts',
    'pack'   => 'Print Pack (A4)',
    'gl'     => 'General Ledger',
    'adj'    => 'Audit Adjustments',
    'leads'  => 'Audit Lead Sheets & WP',
    'manual' => 'Manual Workings Entry',
];

/* -------------------------------------------------------------------------
 * Helpers, Sample Raw TB & Auto-Mapping Rules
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

/** Accepts a 4-digit year (1900-2099); returns null when invalid. */
function fs_valid_year($v): ?string
{
    $s = trim((string)$v);
    return preg_match('/^(19|20)\d{2}$/', $s) === 1 ? $s : null;
}

/* Account names below use professional, standardised ledger descriptions. */
function fs_sample_raw_tb(): array
{
    return [
        ['1110',        'Petty Cash',                                              51163.06,        0.00],
        ['1113',        'Bank of Abyssinia - Current Account',                     1879.48,         0.00],
        ['1113-',       'Debub Global Bank - Current Account',                     5340.00,         0.00],
        ['1114',        'Zemen Bank - Current Account',                            2015.41,         0.00],
        ['1115-LION-78','Lion International Bank - A/C 78',                        11000000.00,     0.00],
        ['1116-',       'Buna International Bank - Current Account',               5000.00,         0.00],
        ['1116-3527',   'Commercial Bank of Ethiopia - A/C 3527',                  91338.75,        0.00],
        ['1116-7737',   'Commercial Bank of Ethiopia - A/C 7737',                  2623.43,         0.00],
        ['1116-8878',   'Commercial Bank of Ethiopia - A/C 8878',                  79482.40,        0.00],
        ['1116-8889',   'Commercial Bank of Ethiopia - A/C 8889 (Overdrawn)',      0.00,            61003357.12],
        ['1116-AWASH',  'Awash Bank - Current Account',                            19215.64,        0.00],
        ['1117-AMARA',  'Amhara Bank - Current Account',                           114415.61,       0.00],
        ['1117-BOA',    'Bank of Abyssinia - A/C 1739',                            49729.15,        0.00],
        ['1117-BR',     'Berhan Bank - Current Account',                           8964.68,         0.00],
        ['1117-Dash',   'Dashen Bank - Current Account',                           32669.94,        0.00],
        ['1117-ENAT',   'Enat Bank - Current Account',                             335.00,          0.00],
        ['1117-HBRET',  'Hibret Bank - Current Account',                           80500.00,        0.00],
        ['1117-NB',     'Nib International Bank - Current Account',                4259.00,         0.00],
        ['1117-OR',     'Cooperative Bank of Oromia - Current Account',            21515.23,        0.00],
        ['1118',        'Abay Bank - Current Account',                             308364.91,       0.00],
        ['1118-TRANSF', 'Inter-Bank Transfers in Transit',                         0.00,            14222174.81],
        ['1122',        'Unspecified Balance (Suspense)',                          0.00,            200.00],
        ['1200',        'Trade Receivables - General',                             1228848.71,      0.00],
        ['1201-EP',     'Trade Receivables - Ethiopian Petroleum Supply Enterprise', 442993462.77,  0.00],
        ['1202',        'Trade Receivables - Fuel Dealers',                        52144670.07,     0.00],
        ['1210 MK',     'Trade Receivables - Mykadra Fuel Station',                2023630.89,      0.00],
        ['1210-1210-DU','Trade Receivables - Dukom Fuel Station',                  660975.94,       0.00],
        ['1210-1234',   'Sundry Receivables',                                      283459.67,       0.00],
        ['1210-BROTHE', 'Trade Receivables - Gesuba Brothers Fuel Station',        0.00,            85950000.00],
        ['1210-DASHEN', 'Trade Receivables - Dashen Brewery Fuel Station',         0.00,            36000000.00],
        ['1210-HU',     'Trade Receivables - Humera Fuel Station',                 0.00,            25153000.00],
        ['1210-MALT',   'Trade Receivables - Gondar Malt Factory PLC',             0.00,            6621000.00],
        ['1210-METU',   'Trade Receivables - Metu Fuel Station',                   0.00,            54000000.00],
        ['1210-MITO',   'Trade Receivables - Mito Fuel Station',                   0.00,            129610000.00],
        ['1210-SHEKISO','Trade Receivables - Shekiso Fuel Station',                0.00,            32500000.00],
        ['1211',        'Withholding Tax Receivable',                              675529.59,       0.00],
        ['1211-01',     'Receivable - Sale of Vehicles',                           3712964.33,      0.00],
        ['1214',        'Prepaid Office Rent',                                     861991.32,       0.00],
        ['1215',        'Prepaid Insurance',                                       1088568.46,      0.00],
        ['1216',        'Prepaid Operating Costs',                                 660537.97,       0.00],
        ['1222',        'Other Prepayments',                                       889701.76,       0.00],
        ['1232',        'VAT Receivable',                                          6266609.63,      0.00],
        ['1310-',       'Trade Receivables - Oil and Lubricants',                  341209.99,       0.00],
        ['1805',        'Plant and Machinery - Dukom (Cost)',                      6652173.91,      0.00],
        ['1805A',       'Accumulated Depreciation - Plant and Machinery',          0.00,            1447826.08],
        ['1810-1857',   'Furniture and Fixtures (Cost)',                           2965558.31,      0.00],
        ['1810-1857A',  'Accumulated Depreciation - Furniture and Fixtures',       0.00,            517586.21],
        ['1810-1858',   'Computers and Accessories (Cost)',                        745139.11,       0.00],
        ['1810-1858A',  'Accumulated Depreciation - Computers and Accessories',    0.00,            219914.47],
        ['1820-1810',   'Right-of-Use Asset - Leasehold Land',                     3890014.47,      0.00],
        ['1911',        'Capital Work in Progress - Construction',                 69503441.05,     0.00],
        ['2108',        'Pension Payable - Employee 7% (Humera)',                  0.00,            792.96],
        ['2109',        'Pension Payable - Employer 11% (Humera)',                 0.00,            112.68],
        ['2110',        'Employment Income Tax Payable - Humera',                  0.00,            2266.90],
        ['2111',        'Salaries and Wages Payable - Head Office',                0.00,            188963.18],
        ['2112',        'Pension Payable - Employee 7%',                           0.00,            23614.13],
        ['2113',        'Pension Payable - Employer 11%',                          0.00,            37107.92],
        ['2114',        'Employment Income Tax Payable - Head Office',             0.00,            110242.72],
        ['2118',        'Withholding Tax Payable',                                 3146.40,         0.00],
        ['2123',        'Accrued Loan Interest - Lion International Bank',         0.00,            1814921.59],
        ['2127',        'Supplier Account - Baro Energy',                          37530668.77,     0.00],
        ['2128',        'Trade Payables - Fuel Dealers (Temesgen)',                0.00,            24534463.62],
        ['2129',        'Advances Received from Customers',                        0.00,            72660000.00],
        ['2130',        'Trade Payables - General',                                0.00,            54089740.31],
        ['2216',        'Fuel Transport Cost Payable',                             0.00,            23628137.64],
        ['2217',        'Fuel Dealers Payable',                                    0.00,            6594062.54],
        ['2311',        'Term Loan - Lion International Bank (ETB 30M)',           0.00,            7224508.64],
        ['2312',        'Term Loan - Lion International Bank (ETB 25M)',           0.00,            16956992.95],
        ['2315',        'Commercial Bank of Ethiopia - Settlement Account',        6847728.57,      0.00],
        ['2599',        'Land Lease Liability',                                    0.00,            2841624.80],
        ['3000',        'Share Capital',                                           0.00,            20000000.00],
        ['3011',        'Custom Value Revaluation Reserve',                        0.00,            1686686.75],
        ['3212',        'Retained Earnings',                                       9239197.95,      0.00],
        ['6201',        'Salaries and Wages - Head Office',                        4339544.68,      0.00],
        ['6222',        'Legal and Professional Expenses',                         179756.52,       0.00],
        ['6231',        'Electricity Expense',                                     83835.00,        0.00],
        ['6233',        'Telephone Expense',                                       15119.83,        0.00],
        ['6243',        'Repairs and Maintenance - Computers',                     13800.00,        0.00],
        ['6252',        'Professional Fees',                                       1056543.29,      0.00],
        ['6272',        'Bank Charges and Commissions',                            9965.35,         0.00],
        ['6284',        'Loan Interest Expense',                                   7865559.54,      0.00],
        ['6301',        'Stationery Supplies',                                     98863.58,        0.00],
        ['6302',        'Sanitary Supplies',                                       10000.00,        0.00],
        ['6303',        'Fuel and Lubricants Supplies',                            116551.17,       0.00],
        ['6407',        'Insurance Expense - Fire and Lightning',                  17282.33,        0.00],
        ['6802',        'Office Rent Expense',                                     1837228.50,      0.00],
        ['6803',        'Car Rent Expense',                                        579281.67,       0.00],
        ['6805',        'Advance Profit Tax',                                      262223.63,       0.00],
        ['6999',        'Other General and Administrative Expenses',               65701.60,        0.00],
    ];
}

/**
 * Auto-mapping. Specific account codes are tested first so that a bank name
 * inside a loan, interest or bank-charge account is never mistaken for cash.
 */
function fs_auto_map_caption(string $code, string $name): string
{
    $uCode = strtoupper(trim($code));
    $uName = strtoupper(trim($name));

    if ($uCode === '1122' || str_contains($uName, 'UNSPECIFIED')) {
        return '';
    }
    if (str_starts_with($uCode, '111') || str_contains($uName, 'PETTY CASH')) {
        return 'CASH_BANK';
    }
    if ($uCode === '6805' || str_contains($uName, 'ADVANCE PROFIT TAX')) {
        return 'RECEIVABLES';
    }
    if (str_starts_with($uCode, '12') || str_starts_with($uCode, '13') || str_contains($uName, 'RECEIVABLE') || str_contains($uName, 'PREPAID') || str_contains($uName, 'PREPAYMENT')) {
        return 'RECEIVABLES';
    }
    if (str_starts_with($uCode, '18') || str_starts_with($uCode, '19') || str_contains($uName, 'MACHINERY') || str_contains($uName, 'FURNITURE') || str_contains($uName, 'COMPUTERS AND') || str_contains($uName, 'RIGHT-OF-USE') || str_contains($uName, 'WORK IN PROGRESS')) {
        return 'PPE_NET';
    }
    if (str_starts_with($uCode, '2599') || str_contains($uName, 'LAND LEASE')) {
        return 'LEASE_PAY';
    }
    if (str_starts_with($uCode, '2311') || str_starts_with($uCode, '2312') || (str_contains($uName, 'TERM LOAN') && str_contains($uName, 'LION'))) {
        return 'LOAN_LION';
    }
    if (str_starts_with($uCode, '21') || str_starts_with($uCode, '22') || str_starts_with($uCode, '2315') || str_contains($uName, 'PAYABLE') || str_contains($uName, 'PENSION') || str_contains($uName, 'WITHHOLDING') || str_contains($uName, 'BARO ENERGY')) {
        return 'PAYABLES';
    }
    if ($uCode === '3000' || $uName === 'CAPITAL' || $uName === 'SHARE CAPITAL') {
        return 'SHARE_CAP';
    }
    if ($uCode === '3011' || str_contains($uName, 'REVALUATION')) {
        return 'CUSTOM_RES';
    }
    if ($uCode === '3212' || str_contains($uName, 'RETAINED EARNINGS')) {
        return 'RET_EARN';
    }
    if (in_array($uCode, ['6272', '6284'], true) || str_contains($uName, 'LOAN INTEREST') || str_contains($uName, 'BANK CHARGES') || str_contains($uName, 'BANK SERVICE')) {
        return 'FIN_CHARGE';
    }
    if (str_starts_with($uCode, '6')) {
        return 'ADMIN_EXP';
    }
    return '';
}

function fs_parse_raw_tb_text(string $rawText, array $manualMap = []): array
{
    $lines = [];
    foreach (preg_split('/\r\n|\r|\n/', $rawText) as $lineNo => $row) {
        $trim = trim($row);
        if ($trim === '') continue;
        $parts = str_contains($trim, "\t") ? explode("\t", $trim) : str_getcsv($trim);
        if (count($parts) < 3) continue;

        $code = trim((string)$parts[0]);
        $name = trim((string)$parts[1]);
        $dr   = fs_num($parts[2] ?? 0);
        $cr   = fs_num($parts[3] ?? 0);

        if (strcasecmp($code, 'Account ID') === 0 || strcasecmp($code, 'Account Code') === 0 || stripos($code, 'Total') === 0) continue;

        $key = 'row_' . $lineNo;
        $cap = array_key_exists($key, $manualMap) ? (string)$manualMap[$key] : fs_auto_map_caption($code, $name);

        $lines[$key] = [
            'row_key'      => $key,
            'account_code' => $code,
            'account_name' => $name,
            'debit'        => $dr,
            'credit'       => $cr,
            'prior_debit'  => 0.0,
            'prior_credit' => 0.0,
            'caption_code' => isset(FS_CAPTIONS[$cap]) ? $cap : '',
        ];
    }
    return $lines;
}

/** Merge a separately imported comparative TB into current-year rows by account code. */
function fs_merge_prior_tb(array $currentRows, array $priorRows): array
{
    $byCode = [];
    foreach ($priorRows as $r) {
        $code = trim((string)($r['account_code'] ?? ''));
        if ($code === '') continue;
        $byCode[$code] = $r;
    }
    foreach ($currentRows as $key => &$r) {
        $code = trim((string)$r['account_code']);
        if (isset($byCode[$code])) {
            $r['prior_debit'] = (float)$byCode[$code]['debit'];
            $r['prior_credit'] = (float)$byCode[$code]['credit'];
            unset($byCode[$code]);
        }
    }
    unset($r);
    foreach ($byCode as $code => $r) {
        $key = 'prior_' . substr(sha1($code), 0, 12);
        $currentRows[$key] = [
            'row_key' => $key, 'account_code' => $code,
            'account_name' => (string)$r['account_name'],
            'debit' => 0.0, 'credit' => 0.0,
            'prior_debit' => (float)$r['debit'],
            'prior_credit' => (float)$r['credit'],
            'caption_code' => (string)($r['caption_code'] ?? fs_auto_map_caption($code, (string)$r['account_name'])),
        ];
    }
    return $currentRows;
}

/** Resolve a customised note number consistently throughout statements and notes. */
function fs_note_ref(string $ref): string
{
    $map = $GLOBALS['FS_NOTE_NUMBER_MAP'] ?? [];
    $parts = array_map('trim', explode(',', $ref));
    foreach ($parts as &$part) if ($part !== '' && isset($map[$part])) $part = (string)$map[$part];
    unset($part);
    return implode(', ', $parts);
}

function fs_format_raw_tb_text(array $sampleRows): string
{
    $out = [];
    foreach ($sampleRows as [$code, $name, $dr, $cr]) {
        $out[] = $code . "\t" . $name . "\t" . number_format((float)$dr, 2, '.', '') . "\t" . number_format((float)$cr, 2, '.', '');
    }
    return implode("\n", $out);
}

function fs_caption_options(?string $selected): string
{
    $html = '<option value="">— Unmapped —</option>';
    foreach (['BS' => 'Balance Sheet', 'PL' => 'Profit or Loss (Income Statement)'] as $stmt => $gLabel) {
        $html .= '<optgroup label="' . h($gLabel) . '">';
        foreach (FS_CAPTIONS as $code => $c) {
            if ($c[0] !== $stmt) continue;
            $noteRef = fs_note_ref((string)$c[4]);
            $noteTag = $noteRef !== '' ? ' [Note ' . $noteRef . ']' : '';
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
 * Single-Sheet A4 Renderers + Excel Import/Export/Clear UI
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
        $c[2], fs_note_ref((string)$c[4]), fs_v($fs, $code, 'bef') * $displayScale,
        $editable ? ($fs['c']['dr'][$code] ?? 0.0) : null, $editable ? ($fs['c']['cr'][$code] ?? 0.0) : null,
        fs_v($fs, $code, 'cur') * $displayScale, fs_v($fs, $code, 'pri') * $displayScale,
        $cls, $redNeg, true, $editable ? $code : null, $sgn, $displayScale, $calcKey, $group,
        $editable ? fs_remark_of($overrides, $code) : 'From P&L'
    );
}

function fs_render_workings_tb(array $tbLines, array $fs, string $priorRawText = '', int $pageNo = 1): void
{
    $totDr = array_sum(array_map(static fn(array $r): float => (float)$r['debit'], $tbLines));
    $totCr = array_sum(array_map(static fn(array $r): float => (float)$r['credit'], $tbLines));
    $diff  = round($totDr - $totCr, 2);

    fs_a4_open('tb', 'Trial Balance Import & Mapping', $pageNo);
    // NOTE: the single "Export Excel" action lives in the top toolbar (no duplicate here).
    echo '<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">'
       . '<div><span class="fw-bold text-uppercase small">TRIAL BALANCE IMPORT &amp; ACCOUNT MAPPING</span>'
       . ' <span class="text-muted" style="font-size:.7rem">&mdash; Excel (.xlsx/.xls/.csv) Import &amp; Clear</span></div>'
       . '<div class="d-flex gap-1 flex-wrap no-print">'
       . '<input type="file" id="excelTbInput" accept=".xlsx,.xls,.csv" class="d-none">'
       . '<button type="button" id="btnImportExcel" class="btn btn-sm btn-primary py-0 px-2" style="font-size:.72rem">Import Excel (.xlsx/.csv)</button>'
       . '<button type="button" id="btnClearTbData" class="btn btn-sm btn-outline-danger py-0 px-2" style="font-size:.72rem">Clear Data</button>'
       . '<button type="button" id="btnLoadSampleTb" class="btn btn-sm btn-outline-dark py-0 px-2" style="font-size:.72rem">Load Sample TB</button>'
       . '<button type="button" id="btnDownloadSampleExcel" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:.72rem">Sample TB (.xlsx)</button>'
       . '</div></div>';

    echo '<div id="excelImportStatus" class="alert alert-info py-1 px-2 small d-none no-print"></div>';

    echo '<div class="row g-2 mb-2 small">'
       . '<div class="col-md-3"><div class="border rounded p-1 bg-light"><div class="text-muted" style="font-size:.66rem">Total Debit</div><div id="tbStatDebit" class="fw-bold">' . h(fs_n($totDr)) . '</div></div></div>'
       . '<div class="col-md-3"><div class="border rounded p-1 bg-light"><div class="text-muted" style="font-size:.66rem">Total Credit</div><div id="tbStatCredit" class="fw-bold">' . h(fs_n($totCr)) . '</div></div></div>'
       . '<div class="col-md-3"><div class="border rounded p-1 bg-light"><div class="text-muted" style="font-size:.66rem">TB Difference</div><div id="tbStatDiff" class="fw-bold ' . (abs($diff) < 0.005 ? 'text-success' : 'text-danger') . '">' . h(abs($diff) < 0.005 ? 'Balanced (0.00)' : fs_n($diff)) . '</div></div></div>'
       . '<div class="col-md-3"><div class="border rounded p-1 bg-light"><div class="text-muted" style="font-size:.66rem">Unmapped Lines</div><div id="tbStatUnmapped" class="fw-bold ' . ($fs['unmapped']['count'] === 0 ? 'text-success' : 'text-warning') . '">' . h((string)$fs['unmapped']['count']) . '</div></div></div>'
       . '</div>';

    echo '<div class="mb-2 no-print">'
       . '<label class="form-label small fw-semibold mb-1">Raw Trial Balance Data (Populated from Excel Import or Direct Paste: Account ID, Account Description, Debit Amt, Credit Amt)</label>'
       . '<textarea id="rawTbText" name="raw_tb_text" rows="4" class="form-control form-control-sm" style="font-family:monospace;font-size:.68rem">' . h(fs_format_raw_tb_text(array_map(static fn(array $r): array => [$r['account_code'], $r['account_name'], $r['debit'], $r['credit']], $tbLines))) . '</textarea>'
       . '</div>';

    echo '<div class="mb-2 no-print">'
       . '<div class="d-flex justify-content-between align-items-center"><label class="form-label small fw-semibold mb-1">Prior-year Comparative Trial Balance (separate import / paste)</label><div><input type="file" id="priorExcelTbInput" accept=".xlsx,.xls,.csv" class="d-none"><button type="button" id="btnImportPriorExcel" class="btn btn-sm btn-outline-primary py-0 px-2">Import Prior-year Excel</button></div></div>'
       . '<textarea id="priorTbText" name="prior_tb_text" rows="3" class="form-control form-control-sm" style="font-family:monospace;font-size:.68rem" placeholder="Account ID | Account Description | Debit Amt | Credit Amt">' . h($priorRawText) . '</textarea>'
       . '<div class="form-text">Use the same four columns as the current-year TB. Prior balances are matched by account code; prior-only accounts are retained.</div>'
       . '</div>';

    echo '<table id="tbMappingTable class="table table-sm align-middle mb-0 wk-table"><thead><tr>'
       . '<th style="width:110px">Account ID</th>'
       . '<th class="wk-item-cell">Account Description</th>'
       . '<th class="text-end" style="width:130px">Debit Amt</th>'
       . '<th class="text-end" style="width:130px">Credit Amt</th>'
       . '<th style="width:190px">Mapped Caption</th>'
       . '</tr></thead><tbody id="tbMappingBody">';

    foreach ($tbLines as $rk => $r) {
        $dr = (float)$r['debit'];
        $cr = (float)$r['credit'];
        $code = (string)$r['account_code'];
        $unusual = (str_starts_with($code, '111') && $cr > 0)
            || (str_starts_with($code, '1210') && $cr > 0)
            || ($code === '2127' && $dr > 0)
            || ($code === '2315' && $dr > 0)
            || ($code === '3212' && $dr > 0);
        echo '<tr' . ($unusual ? ' class="table-warning"' : '') . ' data-tb-code="' . h($code) . '" data-tb-name="' . h((string)$r['account_name']) . '" data-tb-dr="' . h((string)$dr) . '" data-tb-cr="' . h((string)$cr) . '" data-tb-cap="' . h((string)$r['caption_code']) . '" data-tb-flag="' . ($unusual ? 'Sign Check' : '') . '">'
           . '<td class="fw-semibold">' . h($code) . '</td>'
           . '<td class="wk-item-cell">' . h((string)$r['account_name']) . ($unusual ? ' <span class="badge bg-warning text-dark">Sign Check</span>' : '') . '</td>'
           . '<td class="text-end">' . h(fs_n($dr)) . '</td>'
           . '<td class="text-end">' . h(fs_n($cr)) . '</td>'
           . '<td><select name="tb_map[' . h($rk) . ']" class="form-select form-select-sm py-0" style="font-size:.68rem">' . fs_caption_options((string)$r['caption_code']) . '</select></td>'
           . '</tr>';
    }
    echo '</tbody><tfoot id="tbMappingFoot" class="fw-bold border-top"><tr><td></td><td class="wk-item-cell">Total Trial Balance</td>'
       . '<td id="tbFootDebit" class="text-end">' . h(fs_n($totDr)) . '</td><td id="tbFootCredit" class="text-end">' . h(fs_n($totCr)) . '</td><td></td></tr></tfoot></table>';
    fs_a4_close($pageNo);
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

function fs_render_workings_notes(array $fs, array $savedNotes, array $tbLines, string $client, string $yc, string $yp, array $noteMeta = [], int $startPageNo = 5): void
{
    $chunks = array_chunk(FS_NOTES, 4, true);
    foreach ($chunks as $idx => $chunk) {
        $pNo = $startPageNo + $idx;
        fs_a4_open('notes', 'Notes to the Accounts (' . ($idx + 1) . ')', $pNo);
        if ($idx === 0) {
            echo '<div class="text-center mb-3">'
               . '<div class="fw-bold text-uppercase" style="font-size:1rem;letter-spacing:.04em">NOTES TO THE ACCOUNTS</div>'
               . '<div class="fw-semibold text-uppercase" style="font-size:.78rem">FOR THE YEAR ENDED ' . h(FS_PERIOD_LABEL . ', ' . $yc) . '</div>'
               . '</div>'
               . '<div class="d-flex justify-content-end mb-2"><span class="fw-semibold" style="font-size:.76rem">Currency: ' . h(FS_CURRENCY_NAME) . '</span></div>';
        } else {
            echo '<div class="fw-bold text-uppercase small">NOTES TO THE ACCOUNTS (PART ' . ($idx + 1) . ' OF ' . count($chunks) . ')</div>'
               . '<div class="d-flex justify-content-between text-muted mb-2" style="font-size:.7rem">'
               . '<span>FOR THE YEAR ENDED ' . h(FS_PERIOD_LABEL . ', ' . $yc) . '</span>'
               . '<span>Currency: ' . h(FS_CURRENCY_NAME) . '</span></div>';
        }

        foreach ($chunk as $key => [$num, $heading, $codes, $defaultBody]) {
            $body = (string)($savedNotes[$key] ?? str_replace('{client}', $client !== '' ? $client : 'Client', $defaultBody));
            $displayNum = (string)($noteMeta[$key]['number'] ?? $num);
            $displayHeading = (string)($noteMeta[$key]['heading'] ?? $heading);
            echo '<div class="mb-3"><div class="fw-bold mb-1" style="font-size:.8rem">' . h($displayNum . '.  ' . $displayHeading) . '</div>'
               . '<div class="row g-1 no-print mb-1"><div class="col-2"><label class="form-label small mb-0">Note ref.</label><input class="form-control form-control-sm" name="note_meta[' . h($key) . '][number]" value="' . h($displayNum) . '"></div><div class="col-10"><label class="form-label small mb-0">Heading</label><input class="form-control form-control-sm" name="note_meta[' . h($key) . '][heading]" value="' . h($displayHeading) . '"></div></div>'
               . '<select class="form-select form-select-sm no-print mb-1 fs-note-library" data-target="note_' . h($key) . '"><option value="">Choose a disclosure wording template (optional)</option><option value="basis">Basis of preparation</option><option value="ppe">Property, plant and equipment</option><option value="revenue">Revenue recognition</option><option value="receivables">Trade receivables and impairment</option><option value="cash">Cash and cash equivalents</option><option value="leases">Leases</option><option value="tax">Income tax</option><option value="provisions">Provisions and contingencies</option><option value="financial">Financial instruments and risk</option></select>'
               . '<textarea id="note_' . h($key) . '" class="form-control form-control-sm no-print mb-1" rows="3" name="note_text[' . h($key) . ']" placeholder="Select a template or write your own explanation...">' . h($body) . '</textarea>';
            if ($body !== '') echo '<div style="font-size:.74rem;line-height:1.45;white-space:pre-line">' . h($body) . '</div>';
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
        echo '<tr><td class="wk-item-cell">' . h($c[2]) . '</td><td class="text-center">' . h(fs_note_ref((string)$c[4])) . '</td>'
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
        echo '<p class="small text-muted">Enter statement-level balances below when a full trial balance is unavailable. Values entered here override mapped TB balances for the selected caption.</p>';
        echo '<table class="table table-sm wk-table"><thead><tr><th class="wk-item-cell">Caption</th><th class="text-end" style="width:145px">Manual current (' . h($yc) . ')</th><th class="text-end" style="width:145px">Manual prior (' . h($yp) . ')</th></tr></thead><tbody>';
        foreach (FS_CAPTIONS as $code => $c) {
            echo '<tr><td class="wk-item-cell">' . h($c[2]) . '</td><td><input class="form-control form-control-sm text-end" name="manual_entry[' . h($code) . '][current]" value="' . h((string)fs_v($fs, $code, 'cur')) . '"></td><td><input class="form-control form-control-sm text-end" name="manual_entry[' . h($code) . '][prior]" value="' . h((string)fs_v($fs, $code, 'pri')) . '"></td></tr>';
        }
        echo '</tbody></table>';
    } else {
        echo '<p class="small text-muted mb-2">Active working paper view for <strong>' . h(FS_TABS[$tab] ?? $tab) . '</strong>. Mapped TB lines roll up automatically into statements and notes.</p>'
           . '<table class="table table-sm wk-table"><thead><tr><th class="wk-item-cell">Metric</th><th class="text-end" style="width:145px">Current (' . h($yc) . ')</th><th class="text-end" style="width:145px">Prior (' . h($yp) . ')</th></tr></thead><tbody>'
           . '<tr><td class="wk-item-cell">Total Assets</td><td class="text-end">' . h(fs_n($fs['bs']['cur']['total_asset'])) . '</td><td class="text-end">' . h(fs_n($fs['bs']['pri']['total_asset'])) . '</td></tr>'
           . '<tr><td class="wk-item-cell">Total Liabilities &amp; Equity</td><td class="text-end">' . h(fs_n($fs['bs']['cur']['total_liab_eq'])) . '</td><td class="text-end">' . h(fs_n($fs['bs']['pri']['total_liab_eq'])) . '</td></tr>'
           . '<tr><td class="wk-item-cell">Profit After Profit Tax</td><td class="text-end">' . h(fs_n($fs['pl']['cur']['pat'])) . '</td><td class="text-end">' . h(fs_n($fs['pl']['pri']['pat'])) . '</td></tr>'
           . '</tbody></table>';
    }
    fs_a4_close($pageNo);
}

function fs_render_workings_pack(array $fs, array $savedNotes, array $tbLines, string $client, string $yc, string $yp, array $stmtAdjOverrides = [], array $noteMeta = []): void
{
    fs_render_workings_bs($fs, $yc, $yp, $stmtAdjOverrides, 1);
    fs_render_workings_is($fs, $yc, $yp, $stmtAdjOverrides, 2);
    fs_render_workings_eq($fs, $yc, $yp, 3);
    fs_render_workings_cf($fs, $yc, $yp, 4);
    fs_render_workings_notes($fs, $savedNotes, $tbLines, $client, $yc, $yp, $noteMeta, 5);
}

/* -------------------------------------------------------------------------
 * Request & Single-Sheet A4 Pager Dispatch
 * ---------------------------------------------------------------------- */
function fs_dispatch_request(PDO $conn): void
{
    $planId = max(0, (int)($_GET['plan_id'] ?? $_POST['plan_id'] ?? 0));
    $tab    = (string)($_GET['tab'] ?? 'tb');
    if (!isset(FS_TABS[$tab])) $tab = 'tb';

    /* Adjustable reporting year: POST (year form) wins over GET (tab links). */
    $yc = fs_valid_year($_POST['yc'] ?? $_GET['yc'] ?? null) ?? (string)date('Y');
    $yp = fs_valid_year($_POST['yp'] ?? $_GET['yp'] ?? null) ?? (string)((int)$yc - 1);
    $stateKey = 'accounts_workings_' . $planId;
    $savedState = (isset($_SESSION[$stateKey]) && is_array($_SESSION[$stateKey])) ? $_SESSION[$stateKey] : [];
    $client = trim((string)($_POST['client_name'] ?? $savedState['client'] ?? $_GET['client_name'] ?? ''));
    if ($client === '') $client = 'Enter Client Name';

    $cleared = isset($_POST['clear_tb']) && (string)$_POST['clear_tb'] === '1';

    $rawText = $cleared ? '' : (isset($_POST['raw_tb_text']) && is_string($_POST['raw_tb_text']) ? $_POST['raw_tb_text'] : (string)($savedState['raw_tb_text'] ?? fs_format_raw_tb_text(fs_sample_raw_tb())));

    $manualMap = (!$cleared && isset($_POST['tb_map']) && is_array($_POST['tb_map'])) ? $_POST['tb_map'] : (array)($savedState['tb_map'] ?? []);
    $tbLines   = fs_parse_raw_tb_text($rawText, $manualMap);
    $priorRawText = isset($_POST['prior_tb_text']) && is_string($_POST['prior_tb_text']) ? $_POST['prior_tb_text'] : (string)($savedState['prior_tb_text'] ?? '');
    $priorLines = fs_parse_raw_tb_text($priorRawText);
    $tbLines = fs_merge_prior_tb($tbLines, $priorLines);

    $savedNotes = (isset($_POST['note_text']) && is_array($_POST['note_text'])) ? $_POST['note_text'] : (array)($savedState['note_text'] ?? []);
    $noteMeta = (isset($_POST['note_meta']) && is_array($_POST['note_meta'])) ? $_POST['note_meta'] : (array)($savedState['note_meta'] ?? []);
    $noteNumberMap = [];
    foreach (FS_NOTES as $key => $def) {
        $oldNo = (string)$def[0];
        $newNo = trim((string)($noteMeta[$key]['number'] ?? $oldNo));
        if ($newNo !== '' && preg_match('/^[A-Za-z0-9.-]{1,12}$/', $newNo)) $noteNumberMap[$oldNo] = $newNo;
    }
    $GLOBALS['FS_NOTE_NUMBER_MAP'] = $noteNumberMap;
    $manualRows = [];
    $manualEntryInput = (isset($_POST['manual_entry']) && is_array($_POST['manual_entry'])) ? $_POST['manual_entry'] : (array)($savedState['manual_entry'] ?? []);
    if ($manualEntryInput) {
        foreach ($manualEntryInput as $code => $row) {
            if (!isset(FS_CAPTIONS[$code]) || !is_array($row)) continue;
            $manualRows[$code] = ['cur_amount' => fs_num($row['current'] ?? 0), 'pri_amount' => fs_num($row['prior'] ?? 0), 'is_active' => 1];
        }
    }
    $adjustments = $stmtAdjOverrides = [];
    $stmtAdjInput = (isset($_POST['stmt_adj']) && is_array($_POST['stmt_adj'])) ? $_POST['stmt_adj'] : (array)($savedState['stmt_adj'] ?? []);
    if ($stmtAdjInput) {
        foreach ($stmtAdjInput as $code => $row) {
            if (!is_array($row) || !isset(FS_CAPTIONS[(string)$code])) continue;
            $stmtAdjOverrides[(string)$code] = [
                'adj_debit'  => fs_num($row['dr'] ?? 0),
                'adj_credit' => fs_num($row['cr'] ?? 0),
                'remark'     => trim((string)($row['remark'] ?? '')),
            ];
        }
    }

    $fs = fs_compute(array_values($tbLines), $adjustments, true, $manualRows, !empty($manualRows), $stmtAdjOverrides);
    $_SESSION[$stateKey] = ['client'=>$client, 'raw_tb_text'=>$rawText, 'prior_tb_text'=>$priorRawText, 'tb_map'=>$manualMap, 'note_text'=>$savedNotes, 'note_meta'=>$noteMeta, 'manual_entry'=>$manualEntryInput, 'stmt_adj'=>$stmtAdjInput ?? []];

    $sampleRows = array_map(static fn(array $s): array => [
        'Account ID'          => $s[0],
        'Account Description' => $s[1],
        'Debit Amt'           => (float)$s[2],
        'Credit Amt'          => (float)$s[3],
    ], fs_sample_raw_tb());

    $exportPayload = [
        'client' => $client,
        'yc'     => $yc,
        'yp'     => $yp,
        'priorTb' => $priorRawText,
        'tb'     => array_values(array_map(static fn(array $r): array => [
            'Account ID'          => $r['account_code'],
            'Account Description' => $r['account_name'],
            'Debit Amt'           => (float)$r['debit'],
            'Credit Amt'          => (float)$r['credit'],
            'Mapped Code'         => $r['caption_code'],
            'Mapped Caption'      => FS_CAPTIONS[$r['caption_code']][2] ?? 'Unmapped',
        ], $tbLines)),
        'statements' => array_values(array_map(static fn(string $code, array $c): array => [
            'Statement'   => $c[0],
            'Code'        => $code,
            'Line Item'   => $c[2],
            'Note'        => fs_note_ref((string)$c[4]),
            'Before Adj'  => round(fs_v($fs, $code, 'bef'), 2),
            'Adj Dr'      => round((float)($fs['c']['dr'][$code] ?? 0.0), 2),
            'Adj Cr'      => round((float)($fs['c']['cr'][$code] ?? 0.0), 2),
            'Adjusted ' . $yc => round(fs_v($fs, $code, 'cur'), 2),
            'Prior ' . $yp    => round(fs_v($fs, $code, 'pri'), 2),
        ], array_keys(FS_CAPTIONS), array_values(FS_CAPTIONS))),
        'sample' => $sampleRows,
        'sampleTsv' => fs_format_raw_tb_text(fs_sample_raw_tb()),
    ];

    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>' . h(FS_FIRM . ' - ' . FS_TABS[$tab] . ' - ' . $yc) . '</title>'
       . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">'
       . '<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>'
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
       . '<div><span class="fw-bold">' . h(FS_FIRM) . '</span> <span class="small text-muted">| ' . h($client) . ' | ' . h(FS_CURRENCY_CODE) . ' | FY ' . h($yc) . '</span></div>'
       . '<div class="d-flex gap-1 flex-wrap">';
    foreach (FS_TABS as $k => $label) {
        $cls = 'btn btn-sm ' . ($k === $tab ? 'btn-primary' : 'btn-outline-secondary');
        $url = FS_SELF_FILE . '?plan_id=' . urlencode((string)$planId) . '&tab=' . urlencode($k) . '&yc=' . urlencode($yc) . '&yp=' . urlencode($yp);
        echo '<a class="' . $cls . ' py-0 px-2" style="font-size:.74rem" href="' . h($url) . '">' . h($label) . '</a>';
    }
    echo '<button type="button" id="btnTopExportExcel" class="btn btn-sm btn-success py-0 px-2" style="font-size:.74rem">Export Excel</button>'
       . '<button type="button" id="btnPrintA4" class="btn btn-sm btn-dark py-0 px-2" style="font-size:.74rem">Print A4</button></div></div>';

    echo '<div class="d-flex justify-content-between align-items-center wk-bar no-print">'
       . '<button type="button" id="btnPrevPage" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:.74rem">&laquo; Previous Page</button>'
       . '<span id="pageIndicator" class="small fw-semibold text-muted">Sheet 1 of 1</span>'
       . '<button type="button" id="btnNextPage" class="btn btn-sm btn-primary py-0 px-2" style="font-size:.74rem">Next Page &raquo;</button></div>';

    echo '<form id="fsWorkingsForm" method="post" action="' . h(FS_SELF_FILE . '?plan_id=' . urlencode((string)$planId) . '&tab=' . urlencode($tab)) . '">'
       . '<input type="hidden" name="plan_id" value="' . h((string)$planId) . '">'
       . '<input type="hidden" id="clearTbFlag" name="clear_tb" value="0">';

    /* Adjustable year bar (posted with the form so TB data & adjustments are kept). */
    echo '<div class="d-flex align-items-end gap-2 flex-wrap wk-bar no-print">'
       . '<div><label class="form-label small fw-semibold mb-0" for="clientNameInput">Client / Entity</label><input type="text" id="clientNameInput" name="client_name" value="' . h($client) . '" class="form-control form-control-sm" style="width:230px" required></div>'
       . '<div><label class="form-label small fw-semibold mb-0" for="ycInput">Current Year</label>'
       . '<input type="number" id="ycInput" name="yc" min="1900" max="2099" step="1" value="' . h($yc) . '" class="form-control form-control-sm" style="width:100px"></div>'
       . '<div><label class="form-label small fw-semibold mb-0" for="ypInput">Prior Year</label>'
       . '<input type="number" id="ypInput" name="yp" min="1900" max="2099" step="1" value="' . h($yp) . '" class="form-control form-control-sm" style="width:100px"></div>'
       . '<button type="submit" id="btnApplyYear" class="btn btn-sm btn-primary py-0 px-2" style="font-size:.74rem;height:31px">Apply Year</button>'
       . '<span class="small text-muted pb-1">Period end: ' . h(FS_PERIOD_LABEL . ', ' . $yc) . ' &middot; Comparative: ' . h($yp) . '</span>'
       . '</div>';

    switch ($tab) {
        case 'tb':    fs_render_workings_tb($tbLines, $fs, $priorRawText, 1); break;
        case 'is':    fs_render_workings_is($fs, $yc, $yp, $stmtAdjOverrides, 1); break;
        case 'eq':    fs_render_workings_eq($fs, $yc, $yp, 1); break;
        case 'cf':    fs_render_workings_cf($fs, $yc, $yp, 1); break;
        case 'notes': fs_render_workings_notes($fs, $savedNotes, array_values($tbLines), $client, $yc, $yp, $noteMeta, 1); break;
        case 'leads': fs_render_workings_leads($fs, $yc, $yp, 1); break;
        case 'pack':  fs_render_workings_pack($fs, $savedNotes, array_values($tbLines), $client, $yc, $yp, $stmtAdjOverrides, $noteMeta); break;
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
       . '<button type="submit" id="btnRecalc" class="btn btn-success btn-sm px-3">Apply Mapping &amp; Recalculate</button>'
       . '</div></form></div>'
       . '<script>'
       . 'window.__FS_EXPORT__=' . json_encode($exportPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';'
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
       . 'const noteLibrary={'
       . 'basis:"These financial statements have been prepared in accordance with the applicable financial reporting framework selected by the entity and on the basis of the accounting policies described below. The financial statements are prepared primarily on the historical cost basis, except where another measurement basis is required or permitted by the applicable framework.",'
       . 'ppe:"Property, plant and equipment are recognised when it is probable that future economic benefits will flow to the entity and the cost can be measured reliably. Items are measured at cost less accumulated depreciation and impairment losses. Depreciation is charged over the estimated useful lives of the assets using a method that reflects the pattern of consumption of economic benefits. Useful lives, residual values and methods are reviewed at each reporting date.",'
       . 'revenue:"Revenue is recognised when control of the promised goods or services transfers to the customer, in an amount that reflects the consideration to which the entity expects to be entitled, applying the requirements of the applicable financial reporting framework. Revenue is presented net of discounts, returns and applicable indirect taxes collected on behalf of third parties.",'
       . 'receivables:"Trade and other receivables are initially recognised at the amount of consideration due and are subsequently measured in accordance with the applicable financial reporting framework. At each reporting date, management assesses whether receivables are recoverable and recognises impairment or expected credit losses where required. Balances are written off when there is no reasonable expectation of recovery.",'
       . 'cash:"Cash and cash equivalents comprise cash on hand, demand deposits and short-term highly liquid investments that are readily convertible to known amounts of cash and subject to an insignificant risk of changes in value. Bank overdrafts are presented in accordance with the applicable financial reporting framework.",'
       . 'leases:"Lease arrangements are assessed and accounted for in accordance with the applicable financial reporting framework. The entity evaluates the rights to use underlying assets and the related lease payment obligations, and recognises the relevant assets, liabilities, expenses and cash flows as required by that framework.",'
       . 'tax:"Income tax expense comprises current tax and deferred tax where required by the applicable financial reporting framework. Current tax is measured using tax rates and laws enacted or substantively enacted at the reporting date. Deferred tax is recognised on temporary differences where the recognition criteria are met.",'
       . 'provisions:"A provision is recognised when the entity has a present legal or constructive obligation as a result of a past event, an outflow of resources is probable and the amount can be estimated reliably. Contingent liabilities are disclosed unless the possibility of an outflow is remote. Estimates are reviewed at each reporting date.",'
       . 'financial:"The entity is exposed to financial risks arising from its financial instruments, including credit risk, liquidity risk and market risk. Management monitors these exposures through internal policies, review of counterparties, cash-flow forecasts and other appropriate controls. The nature and extent of each risk should be updated to reflect the entity’s actual circumstances and available evidence."'
       . '};'
       . 'document.querySelectorAll(".fs-note-library").forEach(sel=>sel.addEventListener("change",()=>{const target=document.getElementById(sel.dataset.target);if(target&&noteLibrary[sel.value])target.value=noteLibrary[sel.value];}));'
       . 'renderPager();'
       . ''
       . 'const ycIn=document.getElementById("ycInput");'
       . 'const ypIn=document.getElementById("ypInput");'
       . 'let ypDirty=false;'
       . 'if(ypIn)ypIn.addEventListener("input",()=>{ypDirty=true;});'
       . 'if(ycIn)ycIn.addEventListener("input",()=>{'
       . 'const v=parseInt(ycIn.value,10);'
       . 'if(!ypDirty&&ypIn&&v>=1901&&v<=2099)ypIn.value=String(v-1);'
       . '});'
       . ''
       . 'const priorFileInput=document.getElementById("priorExcelTbInput");'
       . 'const priorImportBtn=document.getElementById("btnImportPriorExcel");'
       . 'const priorRawBox=document.getElementById("priorTbText");'
       . 'if(priorImportBtn&&priorFileInput){priorImportBtn.addEventListener("click",()=>priorFileInput.click());priorFileInput.addEventListener("change",function(e){const file=e.target.files&&e.target.files[0];if(!file)return;if(typeof XLSX==="undefined"){showStatus("Excel parser is unavailable.","alert-danger");return;}const reader=new FileReader();reader.onload=function(evt){try{const wb=XLSX.read(evt.target.result,{type:"array"});const ws=wb.Sheets[wb.SheetNames[0]];const rows=XLSX.utils.sheet_to_json(ws,{header:1,defval:""});const tsv=[];rows.forEach(r=>{if(!Array.isArray(r)||r.length<2)return;const c0=String(r[0]??"").trim();const c1=String(r[1]??"").trim();if(!c0&&!c1)return;if(/^(account\s*id|account\s*code|total)/i.test(c0))return;const dr=String(r[2]??"0").replace(/,/g,"").trim()||"0";const cr=String(r[3]??"0").replace(/,/g,"").trim()||"0";tsv.push([c0,c1,dr,cr].join("\t"));});if(!tsv.length){showStatus("No prior-year rows found in "+file.name,"alert-warning");return;}if(priorRawBox)priorRawBox.value=tsv.join("\n");showStatus("Imported "+tsv.length+" prior-year rows. Click Apply Mapping & Recalculate to apply.","alert-success");}catch(err){showStatus("Prior-year import error: "+(err&&err.message?err.message:err),"alert-danger");}};reader.readAsArrayBuffer(file);});}'
       . 'const fileInput=document.getElementById("excelTbInput");'
       . 'const importBtn=document.getElementById("btnImportExcel");'
       . 'const clearBtn=document.getElementById("btnClearTbData");'
       . 'const loadSampleBtn=document.getElementById("btnLoadSampleTb");'
       . 'const clearFlag=document.getElementById("clearTbFlag");'
       . 'const exportBtn=document.getElementById("btnTopExportExcel");'
       . 'const sampleBtn=document.getElementById("btnDownloadSampleExcel");'
       . 'const rawBox=document.getElementById("rawTbText");'
       . 'const statusEl=document.getElementById("excelImportStatus");'
       . 'const formEl=document.getElementById("fsWorkingsForm");'
       . ''
       . 'function showStatus(msg,cls){'
       . 'if(!statusEl)return;'
       . 'statusEl.className="alert "+cls+" py-1 px-2 small no-print";'
       . 'statusEl.textContent=msg;'
       . '}'
       . 'if(clearBtn){'
       . 'clearBtn.addEventListener("click",function(){'
       . 'if(!confirm("Clear all imported Trial Balance data so you can import again?"))return;'
       . 'if(fileInput)fileInput.value="";'
       . 'if(rawBox)rawBox.value="";'
       . 'if(clearFlag)clearFlag.value="1";'
       . 'const tbody=document.getElementById("tbMappingBody");'
       . 'if(tbody)tbody.innerHTML="<tr><td colspan=\\"5\\" class=\\"text-center text-muted py-3\\">No Trial Balance data loaded. Click <strong>Import Excel (.xlsx/.csv)</strong> or paste rows above to import again.</td></tr>";'
       . '["tbStatDebit","tbStatCredit","tbFootDebit","tbFootCredit"].forEach(id=>{const el=document.getElementById(id);if(el)el.textContent="-";});'
       . 'const diffEl=document.getElementById("tbStatDiff");if(diffEl){diffEl.className="fw-bold text-muted";diffEl.textContent="-";}'
       . 'const unmEl=document.getElementById("tbStatUnmapped");if(unmEl){unmEl.className="fw-bold text-muted";unmEl.textContent="0";}'
       . 'if(window.__FS_EXPORT__)window.__FS_EXPORT__.tb=[];'
       . 'showStatus("Imported Trial Balance data cleared. Select an Excel file to import again.","alert-warning");'
       . '});'
       . '}'
       . 'if(loadSampleBtn){'
       . 'loadSampleBtn.addEventListener("click",function(){'
       . 'const d=window.__FS_EXPORT__||{};'
       . 'if(clearFlag)clearFlag.value="0";'
       . 'if(rawBox&&d.sampleTsv)rawBox.value=d.sampleTsv;'
       . 'if(formEl)formEl.submit();'
       . '});'
       . '}'
       . 'if(importBtn&&fileInput){'
       . 'importBtn.addEventListener("click",()=>{if(clearFlag)clearFlag.value="0";fileInput.click();});'
       . 'fileInput.addEventListener("change",function(e){'
       . 'const file=e.target.files&&e.target.files[0];'
       . 'if(!file)return;'
       . 'if(typeof XLSX==="undefined"){showStatus("Excel parser (SheetJS) failed to load. Check internet/CDN access.","alert-danger");return;}'
       . 'const reader=new FileReader();'
       . 'reader.onload=function(evt){'
       . 'try{'
       . 'const wb=XLSX.read(evt.target.result,{type:"array"});'
       . 'const ws=wb.Sheets[wb.SheetNames[0]];'
       . 'const rows=XLSX.utils.sheet_to_json(ws,{header:1,defval:""});'
       . 'const tsv=[];'
       . 'rows.forEach(r=>{'
       . 'if(!Array.isArray(r)||r.length<2)return;'
       . 'const c0=String(r[0]??"").trim();'
       . 'const c1=String(r[1]??"").trim();'
       . 'if(!c0&&!c1)return;'
       . 'if(/^(account\s*id|account\s*code|total)/i.test(c0))return;'
       . 'const dr=String(r[2]??"0").replace(/,/g,"").trim()||"0";'
       . 'const cr=String(r[3]??"0").replace(/,/g,"").trim()||"0";'
       . 'tsv.push([c0,c1,dr,cr].join("\\t"));'
       . '});'
       . 'if(!tsv.length){showStatus("No valid trial balance rows found in "+file.name,"alert-warning");return;}'
       . 'if(clearFlag)clearFlag.value="0";'
       . 'if(rawBox)rawBox.value=tsv.join("\\n");'
       . 'document.querySelectorAll("select[name^=\'tb_map[\']").forEach(s=>s.remove());'
       . 'showStatus("Imported "+tsv.length+" rows from "+file.name+" — applying auto-mapping...","alert-success");'
       . 'if(formEl)formEl.submit();'
       . '}catch(err){showStatus("Error reading Excel file: "+(err&&err.message?err.message:err),"alert-danger");}'
       . '};'
       . 'reader.readAsArrayBuffer(file);'
       . '});'
       . '}'
       . ''
       . 'function downloadWorkbook(wb,filename){'
       . 'if(typeof XLSX==="undefined"){alert("Excel library (SheetJS) is not loaded.");return;}'
       . 'XLSX.writeFile(wb,filename);'
       . '}'
       . 'if(exportBtn)exportBtn.addEventListener("click",()=>{'
       . 'const d=window.__FS_EXPORT__||{};'
       . 'if(typeof XLSX==="undefined"){alert("Excel library (SheetJS) is not loaded.");return;}'
       . 'const wb=XLSX.utils.book_new();'
       . 'const wsTb=XLSX.utils.json_to_sheet(d.tb||[]);'
       . 'const wsStmt=XLSX.utils.json_to_sheet(d.statements||[]);'
       . 'XLSX.utils.book_append_sheet(wb,wsTb,"Trial_Balance_Mapped");'
       . 'XLSX.utils.book_append_sheet(wb,wsStmt,"Financial_Statements");'
       . 'downloadWorkbook(wb,"Accounts_Workings_"+(d.yc||"")+".xlsx");'
       . '});'
       . 'if(sampleBtn)sampleBtn.addEventListener("click",()=>{'
       . 'const d=window.__FS_EXPORT__||{};'
       . 'if(typeof XLSX==="undefined"){alert("Excel library (SheetJS) is not loaded.");return;}'
       . 'const wb=XLSX.utils.book_new();'
       . 'const wsSample=XLSX.utils.json_to_sheet(d.sample||[]);'
       . 'XLSX.utils.book_append_sheet(wb,wsSample,"Raw_Trial_Balance");'
       . 'downloadWorkbook(wb,"Sample_Trial_Balance_"+(d.yc||"")+".xlsx");'
       . '});'
       . '})();'
       . '</script></body></html>';
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)
    || basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    fs_dispatch_request($conn);
}