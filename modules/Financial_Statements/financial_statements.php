<?php
declare(strict_types=1);

/**
 * HAB IT Solutions — Financial Statements
 * (modules/Financial_Statements/financial_statements.php)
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

const FS_FIRM          = 'HAB IT Solutions';
const FS_CURRENCY      = 'ETB';
const FS_YEAR_END      = '12-31';
const FS_SCORECARD_URL = '../audit_performance_monitoring/engagement_monitoring.php';
const FS_DASHBOARD_URL = 'accounts_dashboard.php';
const FS_SELF_FILE     = 'financial_statements.php';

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

const FS_TABS = [
    'fs'   => 'Financial Statements',
    'pack' => 'Print Pack',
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

function fs_caption_label(string $code): string
{
    return FS_CAPTIONS[$code][2] ?? $code;
}

function fs_compute(array $lines, array $adjNet, bool $adjusted, array $stmtAdjOverrides = []): array
{
    $c = ['bef' => [], 'dr' => [], 'cr' => [], 'cur' => [], 'pri' => []];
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

    $fs = ['c' => $c, 'acc' => $acc, 'unmapped' => $unmapped, 'tbdiff' => $tbDiff, 'profit' => ['bef' => 0.0, 'cur' => 0.0, 'pri' => 0.0]];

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

function fs_remark_of(array $stmtAdjOverrides, string $code): string
{
    return (string)($stmtAdjOverrides[$code]['remark'] ?? '');
}

function fs_stmt_open(string $client, string $title, string $dateLine, string $yc, string $yp, string $pageKey): void
{
    echo '<div class="fs-statement mb-4" data-stmt-page="' . h($pageKey) . '"><div class="text-center mb-2">';
    echo '<div class="fw-bold">' . h($client) . '</div><div class="fw-bold">' . h($title) . '</div>';
    echo '<div class="small text-muted">' . h($dateLine) . '</div></div>';
    echo '<table class="table table-sm align-middle mb-0 wk-table"><thead class="table-light"><tr>';
    echo '<th rowspan="2" class="align-bottom">Line Item</th>';
    echo '<th rowspan="2" class="align-bottom text-end" style="width:108px">Balance before<br>adjustments</th>';
    echo '<th colspan="2" class="text-center wk-adj-group" style="width:190px">adjustments</th>';
    echo '<th rowspan="2" class="align-bottom text-end" style="width:114px">adjusted<br>balance (' . h($yc) . ')<br><small>' . FS_CURRENCY . '</small></th>';
    echo '<th rowspan="2" class="align-bottom text-end" style="width:108px">' . h($yp) . '<br><small>' . FS_CURRENCY . '</small></th>';
    echo '<th rowspan="2" class="align-bottom" style="width:150px">Remark / Note</th>';
    echo '</tr><tr>';
    echo '<th class="text-end wk-adj-sub" style="width:95px">Debit</th>';
    echo '<th class="text-end wk-adj-sub" style="width:95px">credit</th>';
    echo '</tr></thead><tbody>';
}

function fs_stmt_tr(
    string $label,
    ?float $before,
    ?float $dr,
    ?float $cr,
    ?float $cur,
    ?float $pri,
    string $style = '',
    ?string $captionCode = null,
    float $sign = 1.0,
    float $scale = 1.0,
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

    echo '<tr class="' . $cls . '"' . ($captionCode !== null ? ' data-cap="' . h($captionCode) . '" data-sign="' . h((string)$sign) . '" data-scale="' . h((string)$scale) . '"' : '') . '>';
    echo '<td>' . h($label) . '</td>';

    echo '<td class="text-end"' . ($before !== null ? ' data-before="' . h((string)$before) . '"' : '') . '>';
    if ($before !== null) {
        echo '<span' . $keyAttr . $grpAttr . ' data-raw="' . h((string)$before) . '">' . h(fs_n($before)) . '</span>';
    }
    echo '</td>';

    if ($captionCode !== null) {
        $drVal = (float)($dr ?? 0.0);
        $crVal = (float)($cr ?? 0.0);
        echo '<td class="text-end wk-adj-dr p-0"><input type="text" name="stmt_adj[' . h($captionCode) . '][dr]" value="' . h(number_format($drVal, 2, '.', '')) . '" class="form-control form-control-sm text-end wk-adj-input no-print" data-adj-type="dr"><span class="print-only px-1">' . h(fs_n($drVal)) . '</span></td>';
        echo '<td class="text-end wk-adj-cr p-0"><input type="text" name="stmt_adj[' . h($captionCode) . '][cr]" value="' . h(number_format($crVal, 2, '.', '')) . '" class="form-control form-control-sm text-end wk-adj-input no-print" data-adj-type="cr"><span class="print-only px-1">' . h(fs_n($crVal)) . '</span></td>';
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
        echo '<td class="p-0"><input type="text" name="stmt_adj[' . h($captionCode) . '][remark]" value="' . h($remark) . '" placeholder="Remark / note..." class="form-control form-control-sm wk-remark-input no-print"><span class="print-only px-1">' . h($remark) . '</span></td>';
    } else {
        echo '<td>' . h($remark) . '</td>';
    }
    echo '</tr>';
}

function fs_stmt_close(float $subDr, float $subCr): void
{
    $hasAnyAdj = (abs($subDr) >= 0.005 || abs($subCr) >= 0.005);
    $diff = round($subDr - $subCr, 2);
    $isBalanced = abs($diff) < 0.005;

    echo '</tbody><tfoot class="wk-adj-tfoot">';
    echo '<tr class="fw-semibold border-top"><td>Subtotal Adjustments</td><td></td>';
    echo '<td class="text-end wk-adj-dr"><span data-adj-sum="sub_dr">' . h(fs_n($subDr)) . '</span></td>';
    echo '<td class="text-end wk-adj-cr"><span data-adj-sum="sub_cr">' . h(fs_n($subCr)) . '</span></td>';
    echo '<td></td><td></td>';
    echo '<td><span class="small text-muted" data-adj-sum="sub_status">' . ($hasAnyAdj ? ($isBalanced ? 'Balanced' : 'Diff: ' . h(fs_n(abs($diff)))) : '-') . '</span></td></tr>';

    echo '<tr class="fw-bold border-top border-bottom"><td>Total Adjustments</td><td></td>';
    echo '<td class="text-end wk-adj-dr"><span data-adj-sum="tot_dr">' . h(fs_n($subDr)) . '</span></td>';
    echo '<td class="text-end wk-adj-cr"><span data-adj-sum="tot_cr">' . h(fs_n($subCr)) . '</span></td>';
    echo '<td></td><td></td>';
    $warnText = ($hasAnyAdj && !$isBalanced)
        ? ('Warning: ' . ($diff > 0 ? 'Debit higher by ' : 'Credit higher by ') . fs_n(abs($diff)))
        : '';
    echo '<td><span class="small ' . ($warnText !== '' ? 'text-danger fw-bold' : 'text-success') . '" data-adj-sum="tot_status">'
         . ($warnText !== '' ? h($warnText) : ($hasAnyAdj ? 'In balance' : '-')) . '</span></td></tr>';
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

    fs_stmt_open($client, 'STATEMENT OF FINANCIAL POSITION', 'As at ' . date('j F', strtotime('2000-' . FS_YEAR_END)) . ' ' . $yc, $yc, $yp, 'bs');
    foreach (['NCA', 'CA'] as $sec) {
        fs_stmt_tr(FS_SECTIONS[$sec], null, null, null, null, null, 'head');
        foreach (FS_CAPTIONS as $code => $c) {
            if ($c[1] !== $sec) continue;
            fs_stmt_tr('   ' . $c[2], fs_v($fs, $code, 'bef'), (float)($fs['c']['dr'][$code] ?? 0.0), (float)($fs['c']['cr'][$code] ?? 0.0), fs_v($fs, $code, 'cur'), fs_v($fs, $code, 'pri'), '', $code, $c[3] === 'dr' ? 1.0 : -1.0, 1.0, '', $sec === 'NCA' ? 'bs_nca_grp' : 'bs_ca_grp', fs_remark_of($stmtAdjOverrides, $code));
        }
        fs_stmt_tr('Total ' . strtolower(FS_SECTIONS[$sec]), fs_section($fs, $sec, 'bef'), null, null, fs_section($fs, $sec, 'cur'), fs_section($fs, $sec, 'pri'), 'total', null, 1.0, 1.0, $sec === 'NCA' ? 'bs_tot_nca' : 'bs_tot_ca');
    }
    fs_stmt_tr('TOTAL ASSETS', fs_section($fs, 'NCA', 'bef') + fs_section($fs, 'CA', 'bef'), null, null, fs_section($fs, 'NCA', 'cur') + fs_section($fs, 'CA', 'cur'), fs_section($fs, 'NCA', 'pri') + fs_section($fs, 'CA', 'pri'), 'grand', null, 1.0, 1.0, 'bs_tot_assets');

    foreach (['EQ', 'NCL', 'CL'] as $sec) {
        fs_stmt_tr(FS_SECTIONS[$sec], null, null, null, null, null, 'head');
        foreach (FS_CAPTIONS as $code => $c) {
            if ($c[1] !== $sec) continue;
            $editable = ($code !== 'RET_EARN');
            fs_stmt_tr('   ' . $c[2], fs_v($fs, $code, 'bef'), $editable ? (float)($fs['c']['dr'][$code] ?? 0.0) : null, $editable ? (float)($fs['c']['cr'][$code] ?? 0.0) : null, fs_v($fs, $code, 'cur'), fs_v($fs, $code, 'pri'), '', $editable ? $code : null, $c[3] === 'dr' ? 1.0 : -1.0, 1.0, $code === 'RET_EARN' ? 'bs_ret_earn' : '', $sec === 'EQ' ? 'bs_eq_grp' : ($sec === 'NCL' ? 'bs_ncl_grp' : 'bs_cl_grp'), $editable ? fs_remark_of($stmtAdjOverrides, $code) : 'Includes profit/loss');
        }
        fs_stmt_tr('Total ' . strtolower(FS_SECTIONS[$sec]), fs_section($fs, $sec, 'bef'), null, null, fs_section($fs, $sec, 'cur'), fs_section($fs, $sec, 'pri'), 'total', null, 1.0, 1.0, $sec === 'EQ' ? 'bs_tot_eq' : ($sec === 'NCL' ? 'bs_tot_ncl' : 'bs_tot_cl'));
    }
    fs_stmt_tr('TOTAL EQUITY AND LIABILITIES', fs_section($fs, 'EQ', 'bef') + fs_section($fs, 'NCL', 'bef') + fs_section($fs, 'CL', 'bef'), null, null, fs_section($fs, 'EQ', 'cur') + fs_section($fs, 'NCL', 'cur') + fs_section($fs, 'CL', 'cur'), fs_section($fs, 'EQ', 'pri') + fs_section($fs, 'NCL', 'pri') + fs_section($fs, 'CL', 'pri'), 'grand', null, 1.0, 1.0, 'bs_tot_eq_liab');
    fs_stmt_close($subDr, $subCr);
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

    fs_stmt_open($client, 'STATEMENT OF PROFIT OR LOSS AND OTHER COMPREHENSIVE INCOME', 'For the year ended ' . date('j F', strtotime('2000-' . FS_YEAR_END)) . ' ' . $yc, $yc, $yp, 'pl');
    $v = static fn(string $k, string $y): float => fs_v($fs, $k, $y);
    $line = static function (string $code, float $sign = 1.0, float $scale = 1.0) use ($v, $fs, $stmtAdjOverrides): void {
        $cSign = FS_CAPTIONS[$code][3] === 'dr' ? 1.0 : -1.0;
        fs_stmt_tr(fs_caption_label($code), $sign * $v($code, 'bef'), (float)($fs['c']['dr'][$code] ?? 0.0), (float)($fs['c']['cr'][$code] ?? 0.0), $sign * $v($code, 'cur'), $sign * $v($code, 'pri'), '', $code, $cSign, $scale, '', '', fs_remark_of($stmtAdjOverrides, $code));
    };

    $gp  = static fn(string $y): float => $v('REVENUE', $y) - $v('COGS', $y);
    $opr = static fn(string $y): float => $gp($y) + $v('OTHER_INC', $y) - $v('SELL_EXP', $y) - $v('ADMIN_EXP', $y) - $v('DEPREC', $y) - $v('OTHER_EXP', $y);
    $pbt = static fn(string $y): float => $opr($y) - $v('FIN_COST', $y);

    $line('REVENUE', 1.0, 1.0);
    $line('COGS', 1.0, -1.0);
    fs_stmt_tr('Gross profit', $gp('bef'), null, null, $gp('cur'), $gp('pri'), 'total', null, 1.0, 1.0, 'pl_gp');
    $line('OTHER_INC', 1.0, 1.0);
    $line('SELL_EXP', 1.0, -1.0);
    $line('ADMIN_EXP', 1.0, -1.0);
    $line('DEPREC', 1.0, -1.0);
    $line('OTHER_EXP', 1.0, -1.0);
    fs_stmt_tr('Operating profit', $opr('bef'), null, null, $opr('cur'), $opr('pri'), 'total', null, 1.0, 1.0, 'pl_opr');
    $line('FIN_COST', 1.0, -1.0);
    fs_stmt_tr('Profit before tax', $pbt('bef'), null, null, $pbt('cur'), $pbt('pri'), 'total', null, 1.0, 1.0, 'pl_pbt');
    $line('TAX_EXP', 1.0, -1.0);
    fs_stmt_tr('PROFIT / (LOSS) FOR THE YEAR', $fs['profit']['bef'], null, null, $fs['profit']['cur'], $fs['profit']['pri'], 'grand', null, 1.0, 1.0, 'pl_pat');
    fs_stmt_tr('Other comprehensive income', 0.0, null, null, 0.0, 0.0);
    fs_stmt_tr('TOTAL COMPREHENSIVE INCOME FOR THE YEAR', $fs['profit']['bef'], null, null, $fs['profit']['cur'], $fs['profit']['pri'], 'grand', null, 1.0, 1.0, 'pl_tci');
    fs_stmt_close($subDr, $subCr);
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

    fs_stmt_open($client, 'STATEMENT OF CASH FLOWS (INDIRECT METHOD)', 'For the year ended ' . date('j F', strtotime('2000-' . FS_YEAR_END)) . ' ' . $yc, $yc, $yp, 'cf');
    fs_stmt_tr('Cash flows from operating activities', null, null, null, null, null, 'head');
    foreach ($cf['op'] as [$l, $a]) fs_stmt_tr('   ' . $l, null, null, null, $a, null);
    fs_stmt_tr('Net cash from operating activities', null, null, null, $cf['cfo'], null, 'total');
    fs_stmt_tr('Cash flows from investing activities', null, null, null, null, null, 'head');
    foreach ($cf['inv'] as [$l, $a]) fs_stmt_tr('   ' . $l, null, null, null, $a, null);
    fs_stmt_tr('Net cash used in investing activities', null, null, null, $cf['cfi'], null, 'total');
    fs_stmt_tr('Cash flows from financing activities', null, null, null, null, null, 'head');
    foreach ($cf['fin'] as [$l, $a]) fs_stmt_tr('   ' . $l, null, null, null, $a, null);
    fs_stmt_tr('Net cash from / (used in) financing activities', null, null, null, $cf['cff'], null, 'total');
    fs_stmt_tr('Net increase / (decrease) in cash and cash equivalents', null, null, null, $cf['net'], null, 'total');
    fs_stmt_tr('Cash and cash equivalents at beginning of year', fs_v($fs, 'CASH', 'bef'), (float)($fs['c']['dr']['CASH'] ?? 0.0), (float)($fs['c']['cr']['CASH'] ?? 0.0), $cf['open'], null, '', 'CASH', 1.0, 1.0, '', '', fs_remark_of($stmtAdjOverrides, 'CASH'));
    fs_stmt_tr('CASH AND CASH EQUIVALENTS AT END OF YEAR', null, null, null, $cf['close'], null, 'grand');
    fs_stmt_close($subDr, $subCr);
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

$tab = (string)($_GET['tab'] ?? 'fs');
if (!isset(FS_TABS[$tab])) $tab = 'fs';
$adjusted = ($_GET['basis'] ?? 'adjusted') !== 'unadjusted';
$base = FS_SELF_FILE . '?plan_id=' . $planId;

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
    error_log('FS statements plan load: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load the engagement.');
}
if (!$plan) {
    header('Location: accounts_dashboard.php');
    exit;
}

$client = (string)$plan['company_name'];
$year   = (int)($plan['audit_year'] ?: date('Y'));
$yc     = (string)$year;
$yp     = (string)($year - 1);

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
} catch (PDOException $e) {
    error_log('FS stmt adj table: ' . $e->getMessage());
}

$errors = [];
$flash = $_SESSION['fs_flash'] ?? '';
unset($_SESSION['fs_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid security token.';
    } elseif ((string)($_POST['action'] ?? '') === 'save_stmt_adj') {
        try {
            $stmtAdj = $conn->prepare('INSERT INTO fs_stmt_adjustments (plan_id, caption_code, adj_debit, adj_credit, remark)
                VALUES (?,?,?,?,?)
                ON DUPLICATE KEY UPDATE adj_debit=VALUES(adj_debit), adj_credit=VALUES(adj_credit), remark=VALUES(remark)');
            foreach ((array)($_POST['stmt_adj'] ?? []) as $capCode => $vals) {
                $capCode = (string)$capCode;
                if (!isset(FS_CAPTIONS[$capCode])) continue;
                $stmtAdj->execute([
                    $planId,
                    $capCode,
                    fs_num($vals['dr'] ?? 0),
                    fs_num($vals['cr'] ?? 0),
                    mb_substr(trim((string)($vals['remark'] ?? '')), 0, 255),
                ]);
            }
            $_SESSION['fs_flash'] = 'Statement adjustments and remarks saved.';
            header('Location: ' . $base . '&tab=' . urlencode($tab) . '&basis=' . ($adjusted ? 'adjusted' : 'unadjusted'));
            exit;
        } catch (Throwable $e) {
            $errors[] = 'Unable to save adjustments: ' . $e->getMessage();
        }
    }
}

$tbStmt = $conn->prepare('SELECT * FROM fs_tb_lines WHERE plan_id = ? ORDER BY account_code ASC');
$tbStmt->execute([$planId]);
$tbLines = $tbStmt->fetchAll(PDO::FETCH_ASSOC);

$adjStmt = $conn->prepare('SELECT * FROM fs_adjustments WHERE plan_id = ? ORDER BY adj_id ASC');
$adjStmt->execute([$planId]);
$adjustments = $adjStmt->fetchAll(PDO::FETCH_ASSOC);

$stmtAdjOverrides = [];
$saStmt = $conn->prepare('SELECT caption_code, adj_debit, adj_credit, remark FROM fs_stmt_adjustments WHERE plan_id = ?');
$saStmt->execute([$planId]);
foreach ($saStmt->fetchAll(PDO::FETCH_ASSOC) as $saRow) {
    $stmtAdjOverrides[(string)$saRow['caption_code']] = $saRow;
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

if (($_GET['download'] ?? '') === 'statements_csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="Financial_Statements_' . $planId . '_' . $yc . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [$client, 'FINANCIAL STATEMENTS (' . ($adjusted ? 'ADJUSTED' : 'UNADJUSTED') . ')', 'Currency: ' . FS_CURRENCY]);
    fputcsv($out, []);
    fputcsv($out, ['STATEMENT OF FINANCIAL POSITION', 'Before Adj.', 'Adj. Debit', 'Adj. Credit', $yc, $yp, 'Remark']);
    foreach (['NCA', 'CA', 'EQ', 'NCL', 'CL'] as $sec) {
        fputcsv($out, [FS_SECTIONS[$sec], '', '', '', '', '', '']);
        foreach (FS_CAPTIONS as $code => $c) {
            if ($c[1] !== $sec) continue;
            fputcsv($out, [
                $c[2],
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
    fputcsv($out, ['STATEMENT OF PROFIT OR LOSS', 'Before Adj.', 'Adj. Debit', 'Adj. Credit', $yc, $yp, 'Remark']);
    foreach (FS_CAPTIONS as $code => $c) {
        if ($c[0] !== 'PL') continue;
        fputcsv($out, [
            $c[2],
            number_format(fs_v($fs, $code, 'bef'), 2, '.', ''),
            number_format((float)($fs['c']['dr'][$code] ?? 0.0), 2, '.', ''),
            number_format((float)($fs['c']['cr'][$code] ?? 0.0), 2, '.', ''),
            number_format(fs_v($fs, $code, 'cur'), 2, '.', ''),
            number_format(fs_v($fs, $code, 'pri'), 2, '.', ''),
            fs_remark_of($stmtAdjOverrides, $code),
        ]);
    }
    fclose($out);
    exit;
}

$pageTitle = 'Financial Statements — ' . $client;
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
    .fs-statement { page-break-after: always; break-after: page; }
    .fs-statement:last-child { page-break-after: auto; break-after: auto; }
}
</style>

<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
        <div>
            <div class="text-uppercase small fw-bold text-primary"><?= h(FS_FIRM) ?> &middot; Financial Statements</div>
            <h4 class="fw-bold mb-0"><?= h($client) ?> <span class="text-muted fs-6 fw-normal">&mdash; <?= h((string)$plan['engagement_title']) ?> (<?= h($yc) ?>)</span></h4>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= h(FS_DASHBOARD_URL . '?plan_id=' . $planId) ?>" class="btn btn-sm btn-outline-secondary">Accounts Dashboard</a>
            <a href="notes_to_the_accounts.php?plan_id=<?= (int)$planId ?>" class="btn btn-sm btn-outline-primary">Notes to the Accounts</a>
            <a href="accounts_workings.php?plan_id=<?= (int)$planId ?>&tab=fs" class="btn btn-sm btn-outline-dark">Workings</a>
            <a href="<?= h($base . '&tab=' . urlencode($tab) . '&download=statements_csv') ?>" class="btn btn-sm btn-outline-success">Export CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-sm btn-dark">Print / Save PDF</button>
        </div>
    </div>

    <?php if ($flash !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show py-2 small no-print" role="alert"><?= h($flash) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php foreach ($errors as $eMsg): ?>
        <div class="alert alert-danger py-2 small no-print" role="alert"><?= h($eMsg) ?></div>
    <?php endforeach; ?>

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
        ?>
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
    function setCalcSpan(pageEl, key, val) {
        var el = pageEl.querySelector('[data-calc-key="' + key + '"]');
        if (!el) return;
        el.dataset.raw = String(val);
        el.textContent = fmtNum(val);
    }
    function recalcStatement(pageEl) {
        var capAdj = {};
        var sumDr = 0, sumCr = 0;
        pageEl.querySelectorAll('tbody tr').forEach(function (tr) {
            var drInput = tr.querySelector('input[data-adj-type="dr"]');
            var crInput = tr.querySelector('input[data-adj-type="cr"]');
            var drVal = drInput ? parseNum(drInput.value) : 0;
            var crVal = crInput ? parseNum(crInput.value) : 0;
            sumDr += drVal; sumCr += crVal;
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

        pageEl.querySelectorAll('[data-adj-sum="sub_dr"], [data-adj-sum="tot_dr"]').forEach(function (el) { el.textContent = fmtNum(sumDr); });
        pageEl.querySelectorAll('[data-adj-sum="sub_cr"], [data-adj-sum="tot_cr"]').forEach(function (el) { el.textContent = fmtNum(sumCr); });
        pageEl.querySelectorAll('[data-adj-sum="sub_status"]').forEach(function (el) {
            el.textContent = hasAnyAdj ? (isBalanced ? 'Balanced' : 'Diff: ' + fmtNum(Math.abs(diff))) : '-';
        });
        pageEl.querySelectorAll('[data-adj-sum="tot_status"]').forEach(function (el) {
            el.classList.remove('text-danger', 'text-success', 'fw-bold');
            if (!hasAnyAdj) { el.textContent = '-'; }
            else if (isBalanced) { el.textContent = 'In balance'; el.classList.add('text-success'); }
            else { el.textContent = 'Warning: ' + (diff > 0 ? 'Debit higher by ' : 'Credit higher by ') + fmtNum(Math.abs(diff)); el.classList.add('text-danger', 'fw-bold'); }
        });
        pageEl.querySelectorAll('[data-adj-warning]').forEach(function (warnBox) {
            var warnTextEl = warnBox.querySelector('[data-adj-warning-text