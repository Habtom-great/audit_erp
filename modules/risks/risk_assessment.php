<?php
/**
 * ==========================================================
 * HAB IT Solutions
 * CLIENT RISK ASSESSMENT FORMS & AUDIT PLANNING WIZARD
 * (Compact redesign – logic preserved + Audit Procedures + Filter)
 * ==========================================================
 *
 * Function Classification:
 *   1. Bootstrap, Security & Constants
 *   2. Helper, Staff Lookup & Audit Procedure Functions
 *   3. Export & Print Functions (CSV, Standard A4 PDF, Print View)
 *   4. Data Access, Workflow & Presentation Layer
 */

/* -------------------------------------------------------------------------
 * 1. BOOTSTRAP, SECURITY & CONSTANTS
 * ------------------------------------------------------------------------- */
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

if (isset($conn) && $conn instanceof PDO && defined('PDO::ATTR_ERRMODE') && defined('PDO::ERRMODE_EXCEPTION')) {
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}

const RESPONSES = ['Pending', 'Yes', 'No', 'N/A'];
const RISK_RATINGS = ['Low', 'Medium', 'High'];
const TOTAL_STEPS = 6;
const SIGN_OFF_USERS = ['Pending', 'Habtish A.'];

$sections = [
    'preliminary' => ['Preliminary Engagement Assessment', [
        'PRE01' => 'The engagement has been evaluated for acceptance or continuance.',
        'PRE02' => 'Independence and ethical requirements have been considered.',
        'PRE03' => 'The engagement letter and terms of engagement have been agreed.',
        'PRE04' => 'The engagement team has the necessary competence and resources.',
        'PRE05' => 'Previous auditor communication or handover has been considered.',
        'PRE06' => 'Potential limitations, conflicts or unusual circumstances have been identified.',
    ]],
    'business' => ['Understanding the Client', [
        'BUS01' => 'The nature of the entity and its principal activities have been understood.',
        'BUS02' => 'The industry, regulatory and external environment have been considered.',
        'BUS03' => 'The entity’s organisational and governance structure has been considered.',
        'BUS04' => 'Accounting policies and the financial reporting framework have been identified.',
        'BUS05' => 'Accounting systems and the relevant IT environment have been understood.',
        'BUS06' => 'Internal controls and key business processes have been considered.',
        'BUS07' => 'Related parties and significant transactions have been considered.',
        'BUS08' => 'Going concern matters and relevant financial pressures have been considered.',
    ]],
    'risk' => ['Risk Assessment and Materiality', [
        'RSK01' => 'Financial statement level risks have been identified.',
        'RSK02' => 'Relevant risks have been considered at assertion level.',
        'RSK03' => 'Fraud risks, including management override, have been considered.',
        'RSK04' => 'Revenue recognition risks have been considered where relevant.',
        'RSK05' => 'Significant estimates and judgments have been identified.',
        'RSK06' => 'Related party and unusual transactions have been considered.',
        'RSK07' => 'Materiality and performance materiality have been determined and documented.',
        'RSK08' => 'Planned responses to significant risks have been considered.',
    ]],
    'strategy' => ['Audit Strategy and Resources', [
        'STR01' => 'The overall audit strategy has been considered.',
        'STR02' => 'The audit approach, including controls and substantive work, has been considered.',
        'STR03' => 'Engagement team roles and responsibilities have been allocated.',
        'STR04' => 'Specialist or expert assistance requirements have been considered.',
        'STR05' => 'The audit timetable and key reporting dates have been considered.',
        'STR06' => 'The need for engagement quality review has been considered.',
        'STR07' => 'Planned supervision and review arrangements have been considered.',
    ]],
    'audit_areas' => ['Planned Audit Areas', [
        'AREA01' => 'Cash and bank balances.',
        'AREA02' => 'Revenue and receivables.',
        'AREA03' => 'Inventory and cost of sales.',
        'AREA04' => 'Property, plant and equipment.',
        'AREA05' => 'Purchases and payables.',
        'AREA06' => 'Payroll and employee-related expenses.',
        'AREA07' => 'Loans, borrowings and finance costs.',
        'AREA08' => 'Taxation and statutory compliance.',
        'AREA09' => 'Equity and reserves.',
        'AREA10' => 'Provisions, contingencies and commitments.',
        'AREA11' => 'Related party transactions and disclosures.',
        'AREA12' => 'Financial statement presentation and disclosures.',
    ]],
];

$commonProceduresBySection = [
    'preliminary' => [
        'Inspect client acceptance/continuance screening and KYC/AML checks.',
        'Obtain signed independence declarations from all engagement team members.',
        'Verify signed engagement letter and agreed scope/fee terms.',
        'Confirm team competence, time availability, and predecessor auditor inquiry notes.',
    ],
    'business' => [
        'Inspect charter/articles, governance structure, and board/management minutes.',
        'Review applicable accounting framework, statutory rules, and industry conditions.',
        'Walk through accounting software, chart of accounts, and IT access/backup controls.',
        'Assess cash flows, debt obligations, and going concern indicators.',
    ],
    'risk' => [
        'Evaluate fraud risk factors, journal entry testing scope, and management override risks.',
        'Test revenue cut-off and recognition criteria against accounting standards.',
        'Review management estimates, valuation assumptions, and prior-year outcomes.',
        'Document materiality, performance materiality, and trivial reporting threshold.',
    ],
    'strategy' => [
        'Define combined vs. substantive-only audit approach per significant cycle.',
        'Assign team responsibilities, supervision checkpoints, and review milestones.',
        'Assess need for specialist or external expert assistance.',
        'Confirm audit timetable and reporting deadlines.',
    ],
    'audit_areas' => [
        'Obtain bank confirmations, reconcile bank statements, and test cut-off/reconciling items.',
        'Send receivable confirmations, test subsequent receipts, and review allowance/cut-off.',
        'Attend inventory count, test unit costs/NRV, and verify cut-off.',
        'Vouch PPE additions/disposals, recalculate depreciation, and check impairment.',
        'Perform search for unrecorded liabilities, review supplier statements, and test cut-off.',
        'Reconcile payroll register to GL, test rates/existence, and check statutory remittances.',
        'Inspect loan agreements/confirmations, recalculate finance costs, and check covenants.',
        'Review tax computations, returns, assessments, and compliance records.',
    ],
];

$sectionKeys = array_keys($sections);
$stepTitles  = [...array_map(fn($s) => $s[0], array_values($sections)), 'Conclusion, Review and Approval'];
$stepShort   = ['Engagement', 'Client', 'Risk', 'Strategy', 'Audit areas', 'Sign-off'];

$statusBadge = [
    'Draft'                => 'kg-st-draft',
    'Submitted for Review' => 'kg-st-sub',
    'Reviewed'             => 'kg-st-rev',
    'Approved'             => 'kg-st-app',
];

/* -------------------------------------------------------------------------
 * 2. HELPER, STAFF LOOKUP & AUDIT PROCEDURE FUNCTIONS
 * ------------------------------------------------------------------------- */

/**
 * [Helper] Escape text safely for HTML output.
 */
if (!function_exists('h')) {
    function h($v): string
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/**
 * [Helper] Resolve current authenticated user ID safely.
 */
function currentAuditUserId(): int
{
    if (function_exists('user')) {
        $u = user();
        if (is_array($u) && isset($u['id'])) {
            return (int)$u['id'];
        }
    }
    return (int)($_SESSION['user_id'] ?? 0);
}

/**
 * [Helper] Resolve current user role safely.
 */
function currentAuditUserRole(): string
{
    if (function_exists('role')) {
        return strtolower(trim((string)role()));
    }
    return strtolower(trim((string)($_SESSION['role'] ?? '')));
}

/**
 * [Helper] Load registered staff names for sign-off dropdowns.
 */
/**
 * [Helper] Load registered staff names for sign-off dropdowns.
 */
function loadRegisteredStaff(PDO $conn, array $currentSelected = []): array
{
    $staff = ['Pending', 'Habtish A.'];
    $candidates = [
        "SELECT TRIM(CONCAT_WS(' ', COALESCE(first_name, ''), COALESCE(last_name, ''))) AS name FROM users ORDER BY first_name ASC, last_name ASC",
        "SELECT full_name AS name FROM users ORDER BY full_name ASC",
        "SELECT name AS name FROM users ORDER BY name ASC",
        "SELECT username AS name FROM users ORDER BY username ASC",
        "SELECT TRIM(CONCAT_WS(' ', COALESCE(first_name, ''), COALESCE(last_name, ''))) AS name FROM staff ORDER BY first_name ASC, last_name ASC",
        "SELECT full_name AS name FROM staff ORDER BY full_name ASC",
        "SELECT TRIM(CONCAT_WS(' ', COALESCE(first_name, ''), COALESCE(last_name, ''))) AS name FROM employees ORDER BY first_name ASC, last_name ASC",
    ];

    foreach ($candidates as $sql) {
        try {
            $stmt = $conn->query($sql);
            if ($stmt) {
                $fetched = $stmt->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($fetched)) {
                    foreach ($fetched as $nm) {
                        $clean = trim((string)$nm);
                        if ($clean !== '' && !in_array($clean, $staff, true)) {
                            $staff[] = $clean;
                        }
                    }
                    break;
                }
            }
        } catch (Throwable $e) {
            // Try next candidate query if column/table does not exist
        }
    }

    foreach ($currentSelected as $sel) {
        $clean = trim((string)$sel);
        if ($clean !== '' && !in_array($clean, $staff, true)) {
            $staff[] = $clean;
        }
    }

    return $staff;
}

/**
 * [Helper] Normalize date input (YYYY-MM-DD) or return null.
 */
function normalizeSignOffDate(?string $raw): ?string
{
    $val = trim((string)($raw ?? ''));
    if ($val === '') {
        return null;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
        $dt = DateTime::createFromFormat('Y-m-d', $val);
        if ($dt && $dt->format('Y-m-d') === $val) {
            return $val;
        }
    }
    $ts = strtotime($val);
    return ($ts !== false) ? date('Y-m-d', $ts) : null;
}

/**
 * [Helper] Format stored date/timestamp as YYYY-MM-DD for HTML date inputs.
 */
function toDateInputValue(?string $raw): string
{
    $norm = normalizeSignOffDate($raw);
    return $norm ?? '';
}

/**
 * [Helper] Format date cleanly for display/exports/print.
 */
function formatDisplayDate(?string $raw): string
{
    $norm = normalizeSignOffDate($raw);
    if ($norm === null) {
        return '';
    }
    $dt = DateTime::createFromFormat('Y-m-d', $norm);
    return $dt ? $dt->format('d M Y') : $norm;
}

/**
 * [Helper] Detect which columns exist in audit_plan_checklists.
 */
function getChecklistColumns(PDO $conn): array
{
    static $cols = null;
    if ($cols !== null) {
        return $cols;
    }
    $cols = [];
    try {
        $stmt = $conn->query("SHOW COLUMNS FROM audit_plan_checklists");
        if ($stmt) {
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (!empty($row['Field'])) {
                    $cols[(string)$row['Field']] = true;
                }
            }
        }
    } catch (Throwable $e) {
        $cols = [];
    }
    return $cols;
}

/**
 * [Helper] Normalize section code from database rows to match configured keys.
 */
function normalizeSectionKey(string $rawCode, array $sections): string
{
    $clean = strtolower(trim($rawCode));
    if (isset($sections[$clean])) {
        return $clean;
    }
    foreach ($sections as $key => $cfg) {
        $titleLower = strtolower(trim((string)($cfg[0] ?? '')));
        if ($clean === $titleLower || str_contains($clean, $key)) {
            return $key;
        }
    }
    return $clean;
}

/**
 * [Helper] Map a section key to its 1-based wizard step number.
 */
function sectionKeyToStep(string $sectionKey, array $sectionKeys): int
{
    $idx = array_search($sectionKey, $sectionKeys, true);
    return ($idx === false) ? 1 : ($idx + 1);
}

/**
 * [Helper] Build a safe HTML element ID slug for a risk item code.
 */
function riskRowDomId(string $code): string
{
    $slug = preg_replace('/[^A-Za-z0-9_-]+/', '-', $code) ?? 'item';
    return 'row-' . trim($slug, '-');
}

/**
 * [Procedure] Combine checked standard procedures and custom lines into stored text.
 */
function buildProcedures(?array $checked, array $allowed, string $customText): ?string
{
    $items = [];
    foreach ($checked ?? [] as $p) {
        $p = trim((string)$p);
        if ($p !== '' && in_array($p, $allowed, true) && !in_array($p, $items, true)) {
            $items[] = $p;
        }
    }
    foreach (preg_split('/\r\n|\r|\n/', trim($customText)) as $line) {
        $line = trim((string)$line);
        if ($line !== '' && !in_array($line, $items, true)) {
            $items[] = $line;
        }
    }
    return empty($items) ? null : '• ' . implode("\n• ", $items);
}

/**
 * [Procedure] Parse stored bulleted procedures into checked items and custom text.
 */
function parseProcedures(?string $stored, array $allowed): array
{
    $checked = [];
    $custom = [];
    if ($stored === null || trim($stored) === '') {
        return [[], ''];
    }
    foreach (preg_split('/\r\n|\r|\n/', $stored) as $line) {
        $clean = ltrim(trim((string)$line), "•\t ");
        if ($clean === '') {
            continue;
        }
        if (in_array($clean, $allowed, true)) {
            $checked[] = $clean;
        } else {
            $custom[] = $clean;
        }
    }
    return [$checked, implode("\n", $custom)];
}

/* -------------------------------------------------------------------------
 * 3. EXPORT & PRINT FUNCTIONS (CSV, STANDARD A4 PDF, PRINT VIEW)
 * ------------------------------------------------------------------------- */

/**
 * [Export/PDF] Escape string for PDF literal stream.
 */
function escapePdfText(string $s): string
{
    $ascii = preg_replace('/[^\x20-\x7E]/', ' ', $s) ?? '';
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii);
}

/**
 * [Export/PDF] Wrap text into lines fitting within target character width.
 */
function wrapPdfText(string $text, int $maxChars): array
{
    $text = preg_replace('/[ \t]+/', ' ', trim($text)) ?? '';
    if ($text === '') {
        return [''];
    }
    $lines = explode("\n", wordwrap($text, $maxChars, "\n", true));
    return $lines ?: [''];
}

/**
 * [Export/PDF] Build standard A4 portrait PDF with clean left/right margins (48pt).
 */
function generateStandardA4Pdf(array $metaLines, array $groupedSections, string $conclusion, array $signOffs): string
{
    $pageW = 595.28; // Standard A4 width (210mm)
    $pageH = 841.89; // Standard A4 height (297mm)
    $marginX = 48.0; // Clean left & right margin (~17mm)
    $rightX = $pageW - $marginX;
    $topY = $pageH - 48.0;
    $bottomY = 48.0;

    $colCodeX = $marginX;
    $colItemX = $marginX + 54.0;
    $colRateX = $marginX + 255.0;
    $colRespX = $marginX + 305.0;
    $colNoteX = $marginX + 358.0;

    $pages = [];
    $ops = [];
    $y = $topY;

    $newPage = function () use (&$pages, &$ops, $topY, &$y): void {
        if (!empty($ops)) {
            $pages[] = implode("\n", $ops);
        }
        $ops = [];
        $y = $topY;
    };

    $ensureSpace = function (float $needed) use (&$y, $bottomY, $newPage): void {
        if (($y - $needed) < $bottomY) {
            $newPage();
        }
    };

    $drawText = function (float $x, float $yPos, string $text, string $font = 'F1', float $size = 8.0) use (&$ops): void {
        $ops[] = "BT /{$font} {$size} Tf {$x} {$yPos} Td (" . escapePdfText($text) . ") Tj ET";
    };

    $newPage();
    foreach ($metaLines as $idx => $line) {
        foreach (wrapPdfText((string)$line, $idx === 0 ? 78 : 92) as $mLine) {
            $ensureSpace(14);
            $drawText($marginX, $y, $mLine, $idx === 0 ? 'F2' : 'F1', $idx === 0 ? 12.0 : 8.5);
            $y -= ($idx === 0 ? 16 : 12);
        }
    }
    $y -= 8;

    foreach ($groupedSections as $secTitle => $secRows) {
        $ensureSpace(36);
        $drawText($marginX, $y, (string)$secTitle, 'F2', 10.0);
        $y -= 14;
        $drawText($colCodeX, $y, 'Code', 'F2', 8.0);
        $drawText($colItemX, $y, 'Risk / Consideration', 'F2', 8.0);
        $drawText($colRateX, $y, 'Risk', 'F2', 8.0);
        $drawText($colRespX, $y, 'Status', 'F2', 8.0);
        $drawText($colNoteX, $y, 'Procedures / WP Ref', 'F2', 8.0);
        $y -= 4;
        $ops[] = "0.5 w {$marginX} {$y} m {$rightX} {$y} l S";
        $y -= 11;

        if (empty($secRows)) {
            $ensureSpace(14);
            $drawText($marginX, $y, 'No risk assessment items in this section.', 'F1', 8.0);
            $y -= 14;
        } else {
            foreach ($secRows as $r) {
                $code = (string)($r['code'] ?? '');
                $itemLines = wrapPdfText((string)($r['description'] ?? ''), 33);
                $rating = (string)($r['rating'] ?? 'Medium');
                $resp = (string)($r['response'] ?? 'Pending');
                $detailParts = [];
                if (!empty($r['procedures'])) {
                    $detailParts[] = str_replace("\n", ' ', (string)$r['procedures']);
                }
                if (!empty($r['wp_ref'])) {
                    $detailParts[] = 'WP: ' . (string)$r['wp_ref'];
                }
                $detailText = !empty($detailParts) ? implode(' | ', $detailParts) : '—';
                $detailLines = wrapPdfText($detailText, 24);

                $lineCount = max(count($itemLines), count($detailLines), 1);
                $rowH = ($lineCount * 10.5) + 4.5;

                $ensureSpace($rowH + 4);
                $drawText($colCodeX, $y, $code, 'F1', 8.0);
                $drawText($colRateX, $y, $rating, 'F2', 8.0);
                $drawText($colRespX, $y, $resp, 'F2', 8.0);
                for ($i = 0; $i < $lineCount; $i++) {
                    $ly = $y - ($i * 10.5);
                    if (isset($itemLines[$i])) {
                        $drawText($colItemX, $ly, $itemLines[$i], 'F1', 8.0);
                    }
                    if (isset($detailLines[$i])) {
                        $drawText($colNoteX, $ly, $detailLines[$i], 'F1', 7.8);
                    }
                }
                $y -= $rowH;
            }
        }
        $y -= 8;
    }

    $ensureSpace(34);
    $drawText($marginX, $y, 'Planning Conclusion', 'F2', 10.0);
    $y -= 13;
    foreach (wrapPdfText($conclusion !== '' ? $conclusion : 'Not recorded', 88) as $cLine) {
        $ensureSpace(12);
        $drawText($marginX, $y, $cLine, 'F1', 8.5);
        $y -= 11.5;
    }
    $y -= 10;

    $ensureSpace(44);
    $drawText($marginX, $y, 'Sign-Off Summary', 'F2', 10.0);
    $y -= 13;
    foreach ($signOffs as $sLabel => $sVal) {
        $ensureSpace(12);
        $drawText($marginX, $y, "{$sLabel}: " . ($sVal !== '' ? $sVal : 'Pending'), 'F1', 8.5);
        $y -= 11.5;
    }

    if (!empty($ops)) {
        $pages[] = implode("\n", $ops);
    }

    $objects = [];
    $catalogId = 1;
    $pagesId = 2;
    $font1Id = 3;
    $font2Id = 4;
    $objects[$font1Id] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";
    $objects[$font2Id] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>";

    $pageIds = [];
    $nextId = 5;
    foreach ($pages as $stream) {
        $contentId = $nextId++;
        $pageObjId = $nextId++;
        $pageIds[] = $pageObjId;
        $objects[$contentId] = "<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream";
        $objects[$pageObjId] = "<< /Type /Page /Parent {$pagesId} 0 R /MediaBox [0 0 {$pageW} {$pageH}] /CropBox [0 0 {$pageW} {$pageH}] /Resources << /Font << /F1 {$font1Id} 0 R /F2 {$font2Id} 0 R >> >> /Contents {$contentId} 0 R >>";
    }

    $kidsStr = implode(' ', array_map(fn($id) => "{$id} 0 R", $pageIds));
    $objects[$pagesId] = "<< /Type /Pages /Kids [{$kidsStr}] /Count " . count($pageIds) . " >>";
    $objects[$catalogId] = "<< /Type /Catalog /Pages {$pagesId} 0 R >>";

    ksort($objects);
    $pdf = "%PDF-1.4\n";
    $offsets = [0 => 0];
    foreach ($objects as $id => $body) {
        $offsets[$id] = strlen($pdf);
        $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
    }
    $xrefPos = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i <= count($objects); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root {$catalogId} 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";
    return $pdf;
}

/**
 * [Export] Stream CSV or A4 PDF download for the selected audit plan.
 */
function exportRiskAssessmentFile(string $format, int $planId, array $plan, array $checklist, array $groupedSections, int $done, int $totalItems, int $progress): void
{
    $status = (string)($checklist['checklist_status'] ?? 'Draft');
    $prepName = (string)($checklist['prepared_by'] ?? '') ?: 'Pending';
    $chkName  = (string)($checklist['checked_by'] ?? '') ?: 'Pending';
    $appName  = (string)($checklist['approved_by'] ?? '') ?: 'Pending';
    $prepDate = formatDisplayDate($checklist['prepared_date'] ?? null);
    $chkDate  = formatDisplayDate($checklist['checked_date'] ?? null);
    $appDate  = formatDisplayDate($checklist['approved_date'] ?? null);

    if ($format === 'csv') {
        $safe = fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="HAB_IT_Risk_Assessment_' . $planId . '.csv"');
        $o = fopen('php://output', 'w');
        fwrite($o, "\xEF\xBB\xBF");
        $put = fn(array $r) => fputcsv($o, array_map($safe, $r), ',', '"', '\\');

        $put(['HAB IT Solutions — CLIENT RISK ASSESSMENT FORMS & AUDIT PLANNING WIZARD']);
        $put(['Client', $plan['company_name'] ?? '']);
        $put(['Engagement', $plan['engagement_title'] ?? '']);
        $put(['Audit Plan', $plan['plan_title'] ?? '']);
        $put(['Audit Year', $plan['audit_year'] ?? '']);
        $put(['Audit Type', $plan['audit_type'] ?? '']);
        $put(['Status', $status]);
        $put(['Progress', "{$done} / {$totalItems} ({$progress}%)"]);
        $put([]);

        foreach ($groupedSections as $secTitle => $secItems) {
            $put(["SECTION: {$secTitle}"]);
            $put(['Code', 'Risk / Consideration', 'Inherent Risk', 'Response', 'Audit Procedures', 'WP Reference']);
            foreach ($secItems as $r) {
                $put([$r['code'], $r['description'], $r['rating'], $r['response'], $r['procedures'], $r['wp_ref']]);
            }
            $put([]);
        }

        $put(['Planning Conclusion', $checklist['planning_conclusion'] ?? '']);
        $put(['Prepared By', $prepName, $prepDate !== '' ? "Date: {$prepDate}" : '']);
        $put(['Reviewed By', $chkName, $chkDate !== '' ? "Date: {$chkDate}" : '']);
        $put(['Approved By', $appName, $appDate !== '' ? "Date: {$appDate}" : '']);
        fclose($o);
        exit;
    }

    if ($format === 'pdf') {
        $metaLines = [
            'HAB IT Solutions — CLIENT RISK ASSESSMENT FORMS & AUDIT PLANNING WIZARD',
            'Client: ' . ($plan['company_name'] ?? '') . ' | Year: ' . ($plan['audit_year'] ?? '') . ' | Plan ID: ' . $planId . ' | Status: ' . $status . ' | Progress: ' . $done . '/' . $totalItems . ' (' . $progress . '%)',
            'Engagement: ' . ($plan['engagement_title'] ?? '') . ' | Plan: ' . ($plan['plan_title'] ?? '') . ' | Type: ' . ($plan['audit_type'] ?? ''),
        ];
        $signOffs = [
            'Prepared By' => $prepName . ($prepDate !== '' ? " ({$prepDate})" : ''),
            'Reviewed By' => $chkName . ($chkDate !== '' ? " ({$chkDate})" : ''),
            'Approved By' => $appName . ($appDate !== '' ? " ({$appDate})" : ''),
        ];
        $pdfBytes = generateStandardA4Pdf($metaLines, $groupedSections, (string)($checklist['planning_conclusion'] ?? ''), $signOffs);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="HAB_IT_Risk_Assessment_' . $planId . '.pdf"');
        header('Content-Length: ' . strlen($pdfBytes));
        echo $pdfBytes;
        exit;
    }
}

/**
 * [Print] Render per-page A4 print layout with page breaks and print-hidden buttons.
 */
function printRiskAssessmentPages(int $planId, int $step, array $plan, array $checklist, array $groupedSections, int $done, int $totalItems, int $progress): void
{
    $status = (string)($checklist['checklist_status'] ?? 'Draft');
    $backUrl = 'risk_assessment.php?plan_id=' . $planId . '&step=' . $step;
    $prepName = (string)($checklist['prepared_by'] ?? '') !== '' ? (string)$checklist['prepared_by'] : 'Pending';
    $chkName  = (string)($checklist['checked_by'] ?? '') !== '' ? (string)$checklist['checked_by'] : 'Pending';
    $appName  = (string)($checklist['approved_by'] ?? '') !== '' ? (string)$checklist['approved_by'] : 'Pending';
    $prepDate = formatDisplayDate($checklist['prepared_date'] ?? null);
    $chkDate  = formatDisplayDate($checklist['checked_date'] ?? null);
    $appDate  = formatDisplayDate($checklist['approved_date'] ?? null);
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>HAB IT Solutions — Risk Assessment Print</title>
<style>
@page{size:A4 portrait;margin:12mm}
body{font-family:Arial,Helvetica,sans-serif;font-size:9pt;color:#000;background:#fff;margin:0;padding:0}
.rp-actions{padding:8px 0 10px;border-bottom:1px solid #ddd;margin-bottom:10px}
.rp-head{border-bottom:2px solid #000;padding-bottom:6px;margin-bottom:10px}
.rp-firm{font-size:13pt;font-weight:700;margin:0 0 2px}
.rp-meta{font-size:8.5pt;line-height:1.4}
.rp-page{page-break-after:always;break-after:page;margin-bottom:12px}
.rp-page:last-of-type{page-break-after:auto;break-after:auto}
.rp-page h3{font-size:10.5pt;margin:6px 0 6px;border-bottom:1px solid #444;padding-bottom:2px}
table{width:100%;border-collapse:collapse;margin-bottom:8px}
th,td{border:1px solid #666;padding:4px 6px;vertical-align:top;text-align:left;word-break:break-word}
th{background:#f0f0f0;font-weight:700}
tr{page-break-inside:avoid}
.rp-foot{border-top:1px solid #777;padding-top:6px;margin-top:12px;font-size:8pt;color:#333}
@media print{
    .rp-actions,.rp-actions *{display:none!important;visibility:hidden!important;height:0!important;margin:0!important;padding:0!important}
}
</style>
</head>
<body onload="setTimeout(function(){window.print();},150)">
<div class="rp-actions">
    <button type="button" onclick="window.print()">Print / Save as PDF</button>
    <a href="<?= h($backUrl) ?>">Back to Risk Assessment</a>
</div>
<div class="rp-head">
    <div class="rp-firm">HAB IT Solutions</div>
    <div class="rp-meta">
        <strong>Client Risk Assessment Forms &amp; Audit Planning Wizard</strong><br>
        Client: <strong><?= h($plan['company_name'] ?? '') ?></strong> | Audit Year: <strong><?= h($plan['audit_year'] ?? '') ?></strong> | Plan ID: <strong><?= (int)$planId ?></strong> | Status: <strong><?= h($status) ?></strong> | Progress: <strong><?= $done ?> / <?= $totalItems ?> (<?= $progress ?>%)</strong><br>
        Engagement: <?= h($plan['engagement_title'] ?? '') ?> | Plan: <?= h($plan['plan_title'] ?? '') ?> | Audit Type: <?= h($plan['audit_type'] ?? '') ?>
    </div>
</div>
<?php foreach ($groupedSections as $secTitle => $secItems): ?>
    <div class="rp-page">
        <h3><?= h($secTitle) ?></h3>
        <table>
            <thead>
                <tr>
                    <th style="width:9%">Code</th>
                    <th style="width:33%">Risk / Consideration</th>
                    <th style="width:10%">Risk</th>
                    <th style="width:10%">Response</th>
                    <th style="width:24%">Procedures</th>
                    <th style="width:14%">WP Ref</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($secItems)): ?>
                <tr><td colspan="6">No items recorded in this section.</td></tr>
            <?php else: ?>
                <?php foreach ($secItems as $r): ?>
                    <tr>
                        <td><?= h($r['code']) ?></td>
                        <td><?= h($r['description']) ?></td>
                        <td><strong><?= h($r['rating']) ?></strong></td>
                        <td><strong><?= h($r['response']) ?></strong></td>
                        <td><?= nl2br(h($r['procedures'] !== '' ? $r['procedures'] : '—')) ?></td>
                        <td><?= h($r['wp_ref'] !== '' ? $r['wp_ref'] : '—') ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php endforeach; ?>
<div class="rp-page">
    <h3>Planning Conclusion &amp; Sign-Off</h3>
    <p><?= nl2br(h((string)($checklist['planning_conclusion'] ?? '') !== '' ? (string)$checklist['planning_conclusion'] : 'Not recorded')) ?></p>
    <table>
        <thead><tr><th>Stage</th><th>Signed By</th><th>Date</th></tr></thead>
        <tbody>
            <tr><td>Prepared</td><td><?= h($prepName) ?></td><td><?= h($prepDate !== '' ? $prepDate : '—') ?></td></tr>
            <tr><td>Reviewed</td><td><?= h($chkName) ?></td><td><?= h($chkDate !== '' ? $chkDate : '—') ?></td></tr>
            <tr><td>Approved</td><td><?= h($appName) ?></td><td><?= h($appDate !== '' ? $appDate : '—') ?></td></tr>
        </tbody>
    </table>
    <div class="rp-foot">HAB IT Solutions | Printed <?= date('d M Y H:i') ?></div>
</div>
</body>
</html>
<?php
    exit;
}

/* -------------------------------------------------------------------------
 * 4. DATA ACCESS, WORKFLOW & PRESENTATION LAYER
 * ------------------------------------------------------------------------- */
$uid  = currentAuditUserId();
$role = currentAuditUserRole();
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf_token'];
$errors = [];
$incompleteIssueLinks = [];
$focusCode = trim((string)($_GET['focus'] ?? ''));

$planId = (int)filter_input(INPUT_GET, 'plan_id', FILTER_VALIDATE_INT);
$mode   = ($planId > 0) ? 'wizard' : 'list';

/* Shared compact styles (screen) */
$kgCss = <<<'CSS'
<style>
:root{
  --kg-ink:#1b2a41; --kg-ink-2:#51607a; --kg-line:#e3e8ef; --kg-bg:#f4f6fa; --kg-card:#fff;
  --kg-accent:#0f766e; --kg-accent-2:#115e59; --kg-accent-soft:#e3f4f1;
  --kg-low:#15803d; --kg-low-bg:#e6f5ec; --kg-med:#b45309; --kg-med-bg:#fdf1dc; --kg-high:#b91c1c; --kg-high-bg:#fde8e8;
  --kg-radius:10px;
}
.kg{ color:var(--kg-ink); font-size:13px; }
.kg .kg-card{ background:var(--kg-card); border:1px solid var(--kg-line); border-radius:var(--kg-radius); box-shadow:0 1px 2px rgba(27,42,65,.04); }
.kg .kg-card-h{ padding:8px 12px; border-bottom:1px solid var(--kg-line); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; font-weight:600; font-size:13px; }
.kg .kg-card-b{ padding:10px 12px; }
.kg .kg-title{ font-size:17px; font-weight:700; margin:0; letter-spacing:-.01em; }
.kg .kg-sub{ color:var(--kg-ink-2); font-size:12px; }
.kg .btn{ font-size:12px; padding:.28rem .6rem; border-radius:7px; }
.kg .btn-primary,.kg .btn-success.kg-go{ background:var(--kg-accent); border-color:var(--kg-accent); }
.kg .btn-primary:hover{ background:var(--kg-accent-2); border-color:var(--kg-accent-2); }
.kg .btn-outline-primary{ color:var(--kg-accent); border-color:var(--kg-accent); }
.kg .btn-outline-primary:hover{ background:var(--kg-accent); border-color:var(--kg-accent); color:#fff; }
.kg .form-control,.kg .form-select{ font-size:12px; padding:.22rem .5rem; border-radius:7px; border-color:var(--kg-line); }
.kg .form-control:focus,.kg .form-select:focus{ border-color:var(--kg-accent); box-shadow:0 0 0 .15rem rgba(15,118,110,.15); }
.kg .form-label{ font-size:11.5px; font-weight:600; color:var(--kg-ink-2); margin-bottom:2px; }

/* status pills */
.kg-pill{ display:inline-block; padding:2px 9px; border-radius:20px; font-size:11px; font-weight:600; white-space:nowrap; }
.kg-st-draft{ background:#eceff4; color:#4b5870; }
.kg-st-sub{ background:var(--kg-med-bg); color:var(--kg-med); }
.kg-st-rev{ background:#e0effa; color:#1d5fa0; }
.kg-st-app{ background:var(--kg-low-bg); color:var(--kg-low); }

/* register */
.kg-stats{ display:grid; grid-template-columns:repeat(4,1fr); gap:8px; margin-bottom:10px; }
.kg-stat{ background:var(--kg-card); border:1px solid var(--kg-line); border-radius:var(--kg-radius); padding:8px 12px; display:flex; align-items:center; gap:10px; text-decoration:none; color:inherit; }
.kg-stat:hover{ border-color:var(--kg-accent); }
.kg-stat b{ font-size:20px; line-height:1; }
.kg-stat span{ font-size:11.5px; color:var(--kg-ink-2); }
.kg-stat i{ width:6px; height:28px; border-radius:3px; }
.kg-tbl{ width:100%; border-collapse:separate; border-spacing:0; }
.kg-tbl th{ font-size:11px; font-weight:600; color:var(--kg-ink-2); background:#f8fafc; padding:6px 10px; border-bottom:1px solid var(--kg-line); white-space:nowrap; }
.kg-tbl td{ padding:6px 10px; border-bottom:1px solid var(--kg-line); vertical-align:middle; }
.kg-tbl tbody tr:hover{ background:#fafcff; }
.kg-mini{ height:5px; background:#e8edf3; border-radius:4px; overflow:hidden; min-width:70px; }
.kg-mini>div{ height:100%; background:var(--kg-accent); }

/* wizard header + stepper */
.kg-meta{ display:flex; flex-wrap:wrap; gap:6px; margin-top:4px; }
.kg-chip{ background:#fff; border:1px solid var(--kg-line); border-radius:20px; padding:1px 9px; font-size:11px; color:var(--kg-ink-2); }
.kg-stepper{ display:flex; gap:4px; overflow-x:auto; }
.kg-step{ flex:1 1 0; min-width:92px; text-decoration:none; color:var(--kg-ink-2); border:1px solid var(--kg-line); background:#fff; border-radius:8px; padding:5px 8px; display:flex; align-items:center; gap:7px; font-size:11.5px; line-height:1.15; }
.kg-step:hover{ border-color:var(--kg-accent); color:var(--kg-ink); }
.kg-step .n{ width:20px; height:20px; border-radius:50%; background:#eceff4; display:grid; place-items:center; font-size:10.5px; font-weight:700; flex:none; }
.kg-step small{ display:block; font-size:10px; opacity:.75; }
.kg-step.done .n{ background:var(--kg-low); color:#fff; }
.kg-step.active{ background:var(--kg-accent); border-color:var(--kg-accent); color:#fff; }
.kg-step.active .n{ background:rgba(255,255,255,.22); color:#fff; }
.kg-bar{ height:4px; background:#e8edf3; border-radius:4px; overflow:hidden; }
.kg-bar>div{ height:100%; background:linear-gradient(90deg,var(--kg-accent),#14b8a6); transition:width .3s; }

/* matrix + filter + issue jump */
.kg-issue-box{ background:#fff5f5; border:1px solid #fecaca; color:#7f1d1d; border-radius:var(--kg-radius); padding:8px 12px; margin-bottom:8px; font-size:12px; }
.kg-issue-chips{ display:flex; flex-wrap:wrap; gap:5px; margin-top:6px; }
.kg-issue-link{ display:inline-block; padding:2px 8px; border-radius:6px; background:#fff; border:1px solid #fca5a5; color:#991b1b; text-decoration:none; font-size:11px; font-weight:600; }
.kg-issue-link:hover{ background:#fee2e2; color:#7f1d1d; }
.kg-row-focus td{ background:#fffbeb !important; outline:2px solid #f59e0b; outline-offset:-2px; }
.kg-filter-bar{ display:flex; align-items:center; gap:6px; flex-wrap:wrap; }
.kg-filter-bar label{ font-size:11px; color:var(--kg-ink-2); font-weight:600; margin:0; }
.kg-filter-bar .form-select{ width:auto; min-width:170px; font-size:11.5px; padding:.18rem .45rem; }
.kg-matrix{ width:100%; border-collapse:separate; border-spacing:0; }
.kg-matrix th{ font-size:10.5px; font-weight:600; color:var(--kg-ink-2); background:#f8fafc; padding:5px 6px; border-bottom:1px solid var(--kg-line); position:sticky; top:0; z-index:2; }
.kg-matrix td{ padding:5px 6px; border-bottom:1px solid #eef1f6; vertical-align:top; }
.kg-matrix tr:last-child td{ border-bottom:0; }
.kg-matrix tbody tr:hover td{ background:#fafcff; }
.kg-code{ font-size:10.5px; color:var(--kg-ink-2); font-variant-numeric:tabular-nums; white-space:nowrap; }
.kg-desc{ font-size:12.5px; line-height:1.3; }
.kg-custom{ background:var(--kg-accent-soft); color:var(--kg-accent-2); font-size:10px; font-weight:600; border-radius:4px; padding:0 5px; margin-left:4px; }
.kg-procs{ display:flex; flex-direction:column; gap:2px; margin-bottom:4px; }
.kg-proc-lbl{ display:flex; align-items:flex-start; gap:5px; font-size:11px; line-height:1.25; margin:0; cursor:pointer; }
.kg-proc-lbl input{ margin-top:2px; flex:none; }
.kg-matrix select[data-v]{ font-weight:600; }
select[data-v="Low"],select[data-v="Yes"]{ background-color:var(--kg-low-bg); color:var(--kg-low); }
select[data-v="Medium"]{ background-color:var(--kg-med-bg); color:var(--kg-med); }
select[data-v="High"],select[data-v="No"]{ background-color:var(--kg-high-bg); color:var(--kg-high); }
select[data-v="N/A"]{ background-color:#eceff4; color:#4b5870; }
select[data-v="Pending"]{ background-color:#fff; color:var(--kg-ink-2); }
.kg-tally{ display:flex; gap:6px; font-size:11px; flex-wrap:wrap; }
.kg-tally span{ padding:1px 7px; border-radius:12px; font-weight:600; }
.kg-t-y{ background:var(--kg-low-bg); color:var(--kg-low); }
.kg-t-n{ background:var(--kg-high-bg); color:var(--kg-high); }
.kg-t-a{ background:#eceff4; color:#4b5870; }
.kg-t-p{ background:var(--kg-med-bg); color:var(--kg-med); }
.kg-lock{ background:#eaf2fb; border:1px solid #cfe0f3; color:#1d5fa0; border-radius:8px; padding:5px 10px; font-size:12px; margin-bottom:8px; }
.kg-sign{ display:grid; grid-template-columns:repeat(3,1fr); gap:8px; }
@media (max-width:768px){ .kg-stats{ grid-template-columns:repeat(2,1fr);} .kg-sign{ grid-template-columns:1fr; } .kg-step .t{ display:none; } .kg-step{ min-width:44px; justify-content:center; } }
</style>
CSS;

/* -------------------------------------------------------------------------
 * MODE 1: CLIENT RISK ASSESSMENT FORMS REGISTER (List View)
 * ------------------------------------------------------------------------- */
if ($mode === 'list') {
    $searchFilter = trim((string)($_GET['q'] ?? ''));
    $statusFilter = trim((string)($_GET['status'] ?? ''));
    $clientForms = [];
    $counts = ['Draft' => 0, 'Submitted for Review' => 0, 'Reviewed' => 0, 'Approved' => 0];

    try {
        $sql = "
            SELECT ap.plan_id, ap.plan_title, ap.created_at AS plan_created,
                   ae.engagement_id, ae.engagement_title, ae.audit_year, ae.audit_type, ae.status AS engagement_status,
                   c.client_id, c.company_name,
                   cpc.checklist_id, cpc.checklist_status, cpc.revision_no, cpc.prepared_by, cpc.checked_by, cpc.approved_by,
                   (SELECT COUNT(*) FROM audit_risk_assessments r WHERE r.plan_id = ap.plan_id) AS items_total,
                   (SELECT COUNT(*) FROM audit_risk_assessments r WHERE r.plan_id = ap.plan_id AND r.response_status <> 'Pending') AS items_done
            FROM audit_plans ap
            JOIN audit_engagements ae ON ap.engagement_id = ae.engagement_id
            JOIN clients c ON ae.client_id = c.client_id
            LEFT JOIN audit_plan_checklists cpc ON ap.plan_id = cpc.plan_id
            WHERE COALESCE(ae.is_deleted, 0) = 0
        ";
        $params = [];

        if ($searchFilter !== '') {
            $sql .= " AND (c.company_name LIKE ? OR ap.plan_title LIKE ? OR ae.engagement_title LIKE ?)";
            $params[] = "%{$searchFilter}%";
            $params[] = "%{$searchFilter}%";
            $params[] = "%{$searchFilter}%";
        }
        if ($statusFilter !== '') {
            $sql .= " AND cpc.checklist_status = ?";
            $params[] = $statusFilter;
        }

        $sql .= " ORDER BY ap.plan_id DESC LIMIT 50";
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $clientForms = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($clientForms as $f) {
            $s = $f['checklist_status'] ?? 'Draft';
            if (isset($counts[$s])) {
                $counts[$s]++;
            }
        }
    } catch (PDOException $e) {
        error_log('HAB IT Risk Forms List Error: ' . $e->getMessage());
        $clientForms = [];
        $errors[] = 'Unable to load client risk assessment forms register.';
    }

    $pageTitle = 'HAB IT Solutions — Client Risk Assessment Forms Register';
    require_once __DIR__ . '/../../includes/header-1.php';
    echo $kgCss;
    $statColors = ['Draft' => '#94a3b8', 'Submitted for Review' => '#d97706', 'Reviewed' => '#2563eb', 'Approved' => '#15803d'];
    ?>
    <div class="container-fluid py-2 kg">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
            <div>
                <h1 class="kg-title"><i class="bi bi-shield-check me-2" style="color:var(--kg-accent)"></i>Risk Assessment Register</h1>
                <div class="kg-sub">HAB IT Solutions — Planning matrices for every client engagement</div>
            </div>
            <a href="risk_dashboard.php" class="btn btn-outline-secondary"><i class="bi bi-speedometer2 me-1"></i>Dashboard</a>
        </div>

        <?php foreach ($errors as $e): ?><div class="alert alert-danger py-1 px-2 small"><?= h($e) ?></div><?php endforeach; ?>

        <div class="kg-stats">
            <?php foreach ($counts as $label => $n): ?>
                <a class="kg-stat" href="risk_assessment.php?status=<?= urlencode($label) ?>">
                    <i style="background:<?= $statColors[$label] ?>"></i>
                    <div><b><?= (int)$n ?></b><br><span><?= h($label) ?></span></div>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="kg-card mb-2">
            <div class="kg-card-b">
                <form method="GET" action="risk_assessment.php" class="row g-2 align-items-end">
                    <div class="col-md-6">
                        <label class="form-label">Search client / engagement</label>
                        <input type="text" name="q" class="form-control" value="<?= h($searchFilter) ?>" placeholder="Company name or plan…">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="">All statuses</option>
                            <?php foreach (array_keys($counts) as $st): ?>
                                <option value="<?= h($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= h($st) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-search me-1"></i>Filter</button>
                        <a href="risk_assessment.php" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                    </div>
                </form>
            </div>
        </div>

        <div class="kg-card">
            <div class="kg-card-h"><span><i class="bi bi-folder2-open me-2" style="color:var(--kg-accent)"></i>Forms (<?= count($clientForms) ?>)</span></div>
            <div class="table-responsive">
                <table class="kg-tbl">
                    <thead>
                        <tr>
                            <th>Client</th>
                            <th>Audit Plan</th>
                            <th>Type of Engagement</th>
                            <th>Year</th>
                            <th>Status</th>
                            <th style="width:130px">Progress</th>
                            <th>Prepared by</th>
                            <th class="text-end"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!empty($clientForms)): foreach ($clientForms as $form):
                        $fStatus = $form['checklist_status'] ?? 'Draft';
                        $pBy = trim((string)($form['prepared_by'] ?? ''));
                        $tot = (int)$form['items_total'];
                        $dn = (int)$form['items_done'];
                        $pct = $tot ? (int)round($dn / $tot * 100) : 0;
                        $isComplete = $tot > 0 && $dn === $tot;
                    ?>
                        <tr>
                            <td><strong><?= h($form['company_name'] ?? 'Client') ?></strong></td>
                            <td>
                                <span class="kg-pill <?= $isComplete ? 'kg-st-app' : 'kg-st-sub' ?>">
                                    <i class="bi <?= $isComplete ? 'bi-check-circle' : 'bi-hourglass-split' ?> me-1"></i><?= $isComplete ? 'Complete' : 'Incomplete' ?>
                                </span>
                            </td>
                            <td><?= h($form['audit_type'] ?? '—') ?></td>
                            <td><?= h($form['audit_year'] ?? '—') ?></td>
                            <td><span class="kg-pill <?= $statusBadge[$fStatus] ?? 'kg-st-draft' ?>"><?= h($fStatus) ?></span></td>
                            <td>
                                <div class="kg-mini"><div style="width:<?= $pct ?>%"></div></div>
                                <div class="kg-sub" style="font-size:10.5px"><?= $tot ? "$dn/$tot · $pct%" : 'Not started' ?></div>
                            </td>
                            <td class="kg-sub"><?= h($pBy !== '' ? $pBy : 'Pending') ?></td>
                            <td class="text-end">
                                <a href="risk_assessment.php?plan_id=<?= (int)$form['plan_id'] ?>&step=1" class="btn btn-outline-primary"><i class="bi bi-pencil-square me-1"></i>Open</a>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">No assessment forms found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php
    if (is_file($ft = __DIR__ . '/../../includes/footer-1.php')) {
        require_once $ft;
    }
    exit;
}

/* -------------------------------------------------------------------------
 * MODE 2: WIZARD FORM VIEW / EDIT (Steps 1 to 6)
 * ------------------------------------------------------------------------- */
$step    = (int)filter_input($_SERVER['REQUEST_METHOD'] === 'POST' ? INPUT_POST : INPUT_GET, 'step', FILTER_VALIDATE_INT);
$step    = max(1, min(TOTAL_STEPS, $step ?: 1));
$baseUrl = 'risk_assessment.php?plan_id=' . $planId;
$section = $sectionKeys[$step - 1] ?? null;
$clCols  = getChecklistColumns($conn);

try {
    $stmt = $conn->prepare("
        SELECT ap.plan_id, ap.plan_title, ae.engagement_id, ae.engagement_title,
               ae.audit_year, ae.audit_type, c.company_name
        FROM audit_plans ap
        JOIN audit_engagements ae ON ap.engagement_id = ae.engagement_id
        JOIN clients c ON ae.client_id = c.client_id
        WHERE ap.plan_id = ? AND COALESCE(ae.is_deleted, 0) = 0 LIMIT 1");
    $stmt->execute([$planId]);
    $plan = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$plan) {
        header('Location: risk_assessment.php?error=plan_not_found');
        exit;
    }

    $loadCl = $conn->prepare("SELECT * FROM audit_plan_checklists WHERE plan_id = ? ORDER BY revision_no DESC LIMIT 1");
    $loadCl->execute([$planId]);
    $checklist = $loadCl->fetch(PDO::FETCH_ASSOC);
    if (!$checklist) {
        $conn->prepare("INSERT INTO audit_plan_checklists (plan_id, engagement_id, revision_no, checklist_status)
                        VALUES (?, ?, 1, 'Draft')")->execute([$planId, $plan['engagement_id']]);
        $loadCl->execute([$planId]);
        $checklist = $loadCl->fetch(PDO::FETCH_ASSOC);
    }
    $clId = (int)$checklist['checklist_id'];

    $checkEx = $conn->prepare("SELECT COUNT(*) FROM audit_risk_assessments WHERE plan_id = ? AND section_code = ? AND risk_code = ?");
    $seedIns = $conn->prepare("INSERT INTO audit_risk_assessments
        (plan_id, checklist_id, section_code, risk_code, risk_description, inherent_risk_rating, response_status, is_custom)
        VALUES (?, ?, ?, ?, ?, 'Medium', 'Pending', 0)");

    foreach ($sections as $sCode => [, $items]) {
        foreach ($items as $itemCode => $text) {
            $checkEx->execute([$planId, $sCode, $itemCode]);
            if ((int)$checkEx->fetchColumn() === 0) {
                $seedIns->execute([$planId, $clId, $sCode, $itemCode, $text]);
            }
        }
    }
} catch (PDOException $e) {
    error_log('HAB IT Client Risk Assessment Load Error: ' . $e->getMessage());
    die('Unable to load client risk assessment matrix.');
}

$registeredStaff = loadRegisteredStaff($conn, [
    (string)($checklist['prepared_by'] ?? ''),
    (string)($checklist['checked_by'] ?? ''),
    (string)($checklist['approved_by'] ?? ''),
]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
            throw new RuntimeException('Session validation failed. Please reload the page.');
        }
        $action = (string)($_POST['action'] ?? '');
        $status = (string)($checklist['checklist_status'] ?? 'Draft');
        $editActions = ['save', 'next', 'previous', 'submit', 'add_custom', 'update_signoffs'];

        if (!in_array($action, [...$editActions, 'review', 'approve'], true)) {
            throw new RuntimeException('Invalid action.');
        }
        if (in_array($action, ['save', 'next', 'previous', 'submit', 'add_custom'], true) && $status !== 'Draft') {
            throw new RuntimeException('This assessment form is locked against editing responses.');
        }

        $conn->beginTransaction();
        $redirect = $step;
        $flag = 'saved';

        if ($action === 'update_signoffs') {
            $pSign = trim((string)($_POST['sign_prepared_by'] ?? 'Pending'));
            $cSign = trim((string)($_POST['sign_checked_by'] ?? 'Pending'));
            $aSign = trim((string)($_POST['sign_approved_by'] ?? 'Pending'));

            foreach ([&$pSign, &$cSign, &$aSign] as &$sv) {
                if (!in_array($sv, $registeredStaff, true)) {
                    $sv = 'Pending';
                }
            }
            unset($sv);

            $pVal = ($pSign === 'Pending') ? null : $pSign;
            $cVal = ($cSign === 'Pending') ? null : $cSign;
            $aVal = ($aSign === 'Pending') ? null : $aSign;

            $pDate = normalizeSignOffDate($_POST['sign_prepared_date'] ?? null);
            $cDate = normalizeSignOffDate($_POST['sign_checked_date'] ?? null);
            $aDate = normalizeSignOffDate($_POST['sign_approved_date'] ?? null);

            $setParts = ['prepared_by = ?', 'checked_by = ?', 'approved_by = ?'];
            $setParams = [$pVal, $cVal, $aVal];
            if (isset($clCols['prepared_date'])) {
                $setParts[] = 'prepared_date = ?';
                $setParams[] = $pDate;
            }
            if (isset($clCols['checked_date'])) {
                $setParts[] = 'checked_date = ?';
                $setParams[] = $cDate;
            }
            if (isset($clCols['approved_date'])) {
                $setParts[] = 'approved_date = ?';
                $setParams[] = $aDate;
            }
            $setParams[] = $clId;

            $conn->prepare("UPDATE audit_plan_checklists SET " . implode(', ', $setParts) . " WHERE checklist_id = ?")
                 ->execute($setParams);
            $flag = 'saved';
        } elseif ($action === 'add_custom') {
            $text = trim((string)($_POST['custom_item'] ?? ''));
            if (!$section) {
                throw new RuntimeException('Items can only be added to steps 1–5.');
            }
            if ($text === '' || mb_strlen($text) > 500) {
                throw new RuntimeException('Enter a risk description up to 500 characters.');
            }

            $customCode = 'CUS_' . bin2hex(random_bytes(6));
            $conn->prepare("INSERT INTO audit_risk_assessments
                (plan_id, checklist_id, section_code, risk_code, risk_description, inherent_risk_rating, response_status, is_custom)
                VALUES (?, ?, ?, ?, ?, 'Medium', 'Pending', 1)")
                 ->execute([$planId, $clId, $section, $customCode, $text]);
            $flag = 'added';
        } elseif (in_array($action, ['save', 'next', 'previous', 'submit'], true)) {
            if ($section) {
                $resp        = $_POST['responses'] ?? [];
                $ratings     = $_POST['ratings'] ?? [];
                $procChecks  = $_POST['proc_checks'] ?? [];
                $customProcs = $_POST['custom_procs'] ?? [];
                $comm        = $_POST['comments'] ?? [];

                if (!is_array($resp) || !is_array($ratings) || !is_array($comm)) {
                    throw new RuntimeException('Invalid matrix input data.');
                }

                $allowedProcs = $commonProceduresBySection[$section] ?? [];
                $rowsStmt = $conn->prepare("SELECT risk_assessment_id, risk_code FROM audit_risk_assessments
                                            WHERE plan_id = ? AND section_code = ?");
                $rowsStmt->execute([$planId, $section]);

                $updStmt = $conn->prepare("UPDATE audit_risk_assessments
                                           SET response_status = ?, inherent_risk_rating = ?, audit_procedure_response = ?, wp_reference = ?
                                           WHERE risk_assessment_id = ? AND plan_id = ?");

                foreach ($rowsStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $c = $r['risk_code'];
                    if (!isset($resp[$c])) {
                        continue;
                    }

                    $rVal  = $resp[$c];
                    $rtVal = $ratings[$c] ?? 'Medium';
                    $prVal = buildProcedures(
                        (isset($procChecks[$c]) && is_array($procChecks[$c])) ? $procChecks[$c] : [],
                        $allowedProcs,
                        (string)($customProcs[$c] ?? '')
                    );
                    $cmVal = trim((string)($comm[$c] ?? ''));

                    if (!in_array($rVal, RESPONSES, true)) {
                        throw new RuntimeException('Invalid response selected.');
                    }
                    if (!in_array($rtVal, RISK_RATINGS, true)) {
                        throw new RuntimeException('Invalid risk rating selected.');
                    }

                    $updStmt->execute([
                        $rVal,
                        $rtVal,
                        $prVal,
                        $cmVal !== '' ? $cmVal : null,
                        $r['risk_assessment_id'],
                        $planId
                    ]);
                }
            }

            $conclusion = trim((string)($_POST['planning_conclusion'] ?? ''));
            if ($step === TOTAL_STEPS) {
                $conn->prepare("UPDATE audit_plan_checklists SET planning_conclusion = ? WHERE checklist_id = ?")
                     ->execute([$conclusion !== '' ? $conclusion : null, $clId]);
            }

            if ($action === 'next') {
                $redirect = min(TOTAL_STEPS, $step + 1);
            } elseif ($action === 'previous') {
                $redirect = max(1, $step - 1);
            } elseif ($action === 'submit') {
                if ($step !== TOTAL_STEPS) {
                    throw new RuntimeException('Submit the assessment from Step 6.');
                }
                $allStmt = $conn->prepare("SELECT section_code, risk_code, risk_description, response_status, wp_reference, is_custom
                                           FROM audit_risk_assessments WHERE plan_id = ? ORDER BY risk_assessment_id");
                $allStmt->execute([$planId]);
                $incompleteIssueLinks = [];
                foreach ($allStmt->fetchAll(PDO::FETCH_ASSOC) as $i) {
                    $rawCode = (string)$i['risk_code'];
                    $code = (int)($i['is_custom'] ?? 0) ? 'CUS-' . substr($rawCode, 4) : $rawCode;
                    $normSec = normalizeSectionKey((string)($i['section_code'] ?? ''), $sections);
                    $targetStep = sectionKeyToStep($normSec, $sectionKeys);
                    $domId = riskRowDomId($rawCode);

                    if ($i['response_status'] === 'Pending') {
                        $incompleteIssueLinks[] = [
                            'label' => "{$code} (pending)",
                            'url'   => "{$baseUrl}&step={$targetStep}&focus=" . urlencode($rawCode) . "#{$domId}",
                        ];
                    } elseif (in_array($i['response_status'], ['No', 'N/A'], true) && trim((string)($i['wp_reference'] ?? '')) === '') {
                        $incompleteIssueLinks[] = [
                            'label' => "{$code} (WP ref required)",
                            'url'   => "{$baseUrl}&step={$targetStep}&focus=" . urlencode($rawCode) . "#{$domId}",
                        ];
                    }
                }
                if (!empty($incompleteIssueLinks)) {
                    $conn->commit();
                    $errors[] = 'Cannot submit — click any incomplete or error item below to jump directly to it:';
                    goto render_wizard;
                }
                if ($conclusion === '') {
                    $conn->commit();
                    $errors[] = 'Enter a planning conclusion on Step 6 before submitting.';
                    $incompleteIssueLinks[] = [
                        'label' => 'Step 6: Planning Conclusion',
                        'url'   => "{$baseUrl}&step=" . TOTAL_STEPS . "#kg-submit-form",
                    ];
                    goto render_wizard;
                }
                $prepBy = (string)($checklist['prepared_by'] ?? '') ?: 'Habtish A.';
                $subParts = ["checklist_status = 'Submitted for Review'", 'prepared_by = ?', 'planning_conclusion = ?'];
                $subParams = [$prepBy, $conclusion];
                if (isset($clCols['prepared_date'])) {
                    $subParts[] = 'prepared_date = COALESCE(prepared_date, CURDATE())';
                }
                $subParams[] = $clId;

                $u = $conn->prepare("UPDATE audit_plan_checklists SET " . implode(', ', $subParts) . " WHERE checklist_id = ? AND checklist_status = 'Draft'");
                $u->execute($subParams);
                if ($u->rowCount() !== 1) {
                    throw new RuntimeException('Status changed. Reload and try again.');
                }
                $flag = 'submitted';
            }
        } else {
            $isReview = ($action === 'review');
            [$from, $to, $nameCol, $dateCol, $stage, $label] = $isReview
                ? ['Submitted for Review', 'Reviewed', 'checked_by', 'checked_date', 'Risk Assessment', 'Reviewed']
                : ['Reviewed', 'Approved', 'approved_by', 'approved_date', 'Risk Approval', 'Approved'];

            if ($status !== $from) {
                throw new RuntimeException("Checklist must be {$from} before {$label}.");
            }
            $signName = 'Habtish A.';
            $revParts = ['checklist_status = ?', "{$nameCol} = ?"];
            $revParams = [$to, $signName];
            if (isset($clCols[$dateCol])) {
                $revParts[] = "{$dateCol} = COALESCE({$dateCol}, CURDATE())";
            }
            $revParams[] = $clId;
            $revParams[] = $from;

            $u = $conn->prepare("UPDATE audit_plan_checklists SET " . implode(', ', $revParts) . " WHERE checklist_id = ? AND checklist_status = ?");
            $u->execute($revParams);
            if ($u->rowCount() !== 1) {
                throw new RuntimeException('Status changed. Reload and try again.');
            }

            $note = trim((string)($_POST['review_comments'] ?? ''));
            $conn->prepare("INSERT INTO audit_plan_reviews
                (plan_id, checklist_id, review_stage, reviewer_name, review_status, review_comments, reviewed_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())")
                 ->execute([$planId, $clId, $stage, $signName, $label, $note !== '' ? $note : null]);

            $redirect = TOTAL_STEPS;
            $flag = $isReview ? 'reviewed' : 'approved';
        }

        $conn->commit();
        header("Location: {$baseUrl}&step={$redirect}&{$flag}=1");
        exit;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('HAB IT Risk Wizard Error: ' . $e->getMessage());
        $errors[] = $e instanceof RuntimeException ? $e->getMessage() : 'Unable to process action.';
    }
}

render_wizard:
$loadCl->execute([$planId]);
$checklist = $loadCl->fetch(PDO::FETCH_ASSOC);

$registeredStaff = loadRegisteredStaff($conn, [
    (string)($checklist['prepared_by'] ?? ''),
    (string)($checklist['checked_by'] ?? ''),
    (string)($checklist['approved_by'] ?? ''),
]);

$stmt = $conn->prepare("SELECT * FROM audit_risk_assessments WHERE plan_id = ? ORDER BY risk_assessment_id");
$stmt->execute([$planId]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$bySection = [];
foreach ($rows as $r) {
    $normKey = normalizeSectionKey((string)($r['section_code'] ?? ''), $sections);
    $bySection[$normKey][] = $r;
}

$totalItems = count($rows);
$done = count(array_filter($rows, fn($r) => ($r['response_status'] ?? 'Pending') !== 'Pending'));
$progress = $totalItems ? (int)round($done / $totalItems * 100) : 0;
$status = (string)($checklist['checklist_status'] ?? 'Draft');
$isLocked = ($status !== 'Draft');
$showCode = fn(array $r) => (int)($r['is_custom'] ?? 0) ? 'CUS-' . substr((string)$r['risk_code'], 4) : (string)$r['risk_code'];

$groupedForExport = [];
foreach ($sections as $sCode => $cfg) {
    $sTitle = is_array($cfg) ? (string)($cfg[0] ?? $sCode) : (string)$cfg;
    $secRows = $bySection[$sCode] ?? [];
    $groupedForExport[$sTitle] = array_map(function (array $r) use ($showCode): array {
        $desc = (string)($r['risk_description'] ?? '');
        if ((int)($r['is_custom'] ?? 0)) {
            $desc = '[Custom] ' . $desc;
        }
        return [
            'code'        => $showCode($r),
            'description' => $desc,
            'rating'      => (string)($r['inherent_risk_rating'] ?? 'Medium'),
            'response'    => (string)($r['response_status'] ?? 'Pending'),
            'procedures'  => (string)($r['audit_procedure_response'] ?? ''),
            'wp_ref'      => (string)($r['wp_reference'] ?? ''),
        ];
    }, $secRows);
}

$exportFormat = strtolower(trim((string)($_GET['export'] ?? '')));
if (in_array($exportFormat, ['csv', 'pdf'], true)) {
    exportRiskAssessmentFile($exportFormat, $planId, $plan, $checklist, $groupedForExport, $done, $totalItems, $progress);
}

if ((string)($_GET['print_view'] ?? '') === '1') {
    printRiskAssessmentPages($planId, $step, $plan, $checklist, $groupedForExport, $done, $totalItems, $progress);
}

$stepCounts = [];
foreach ($sectionKeys as $sKey) {
    $sList = $bySection[$sKey] ?? [];
    $sDone = count(array_filter($sList, fn($r) => ($r['response_status'] ?? 'Pending') !== 'Pending'));
    $stepCounts[$sKey] = [$sDone, count($sList)];
}

$tally = ['Yes' => 0, 'No' => 0, 'N/A' => 0, 'Pending' => 0];
foreach ($rows as $r) {
    $resp = $r['response_status'] ?? 'Pending';
    if (!isset($tally[$resp])) {
        $resp = 'Pending';
    }
    $tally[$resp]++;
}

$flash = [
    'saved'     => 'Progress saved.',
    'added'     => 'Custom risk item added.',
    'submitted' => 'Assessment submitted for review.',
    'reviewed'  => 'Review sign-off recorded.',
    'approved'  => 'Assessment approved.',
];
$success = '';
foreach ($flash as $k => $msg) {
    if (isset($_GET[$k])) {
        $success = $msg;
    }
}

$pageTitle = "HAB IT Solutions — Risk Assessment — Step {$step}/" . TOTAL_STEPS . ": {$stepTitles[$step - 1]}";
require_once __DIR__ . '/../../includes/header-1.php';
echo $kgCss;

$hidden = fn() => '<input type="hidden" name="plan_id" value="' . $planId . '">'
               . '<input type="hidden" name="step" value="' . $step . '">'
               . '<input type="hidden" name="csrf_token" value="' . h($csrf) . '">';
?>
<div class="container-fluid py-2 kg">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h1 class="kg-title"><?= h($plan['company_name']) ?></h1>
                <span class="kg-pill <?= $statusBadge[$status] ?? 'kg-st-draft' ?>"><?= h($status) ?></span>
                <span class="kg-sub">Step <?= $step ?>/<?= TOTAL_STEPS ?></span>
            </div>
            <div class="kg-meta">
                <span class="kg-chip"><i class="bi bi-briefcase me-1"></i><?= h($plan['engagement_title']) ?></span>
                <span class="kg-chip"><i class="bi bi-journal-text me-1"></i><?= h($plan['plan_title']) ?></span>
                <span class="kg-chip">Year <?= h($plan['audit_year']) ?></span>
                <span class="kg-chip"><?= h($plan['audit_type']) ?></span>
            </div>
        </div>
        <div class="d-flex gap-1 flex-wrap">
            <a href="<?= h($baseUrl . '&step=' . $step . '&print_view=1') ?>" target="_blank" rel="noopener" class="btn btn-outline-primary"><i class="bi bi-printer me-1"></i>Print</a>
            <a href="<?= h($baseUrl . '&export=csv') ?>" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel me-1"></i>Export Excel</a>
            <a href="<?= h($baseUrl . '&export=pdf') ?>" class="btn btn-outline-danger"><i class="bi bi-file-earmark-pdf me-1"></i>Export PDF</a>
            <a href="risk_assessment.php" class="btn btn-outline-secondary"><i class="bi bi-list-ul me-1"></i>Register</a>
        </div>
    </div>

    <div class="kg-stepper mb-1">
        <?php foreach ($stepTitles as $i => $t):
            $n = $i + 1;
            $sKey = $sectionKeys[$i] ?? null;
            $isDone = $sKey && $stepCounts[$sKey][1] > 0 && $stepCounts[$sKey][0] === $stepCounts[$sKey][1];
            $cls = 'kg-step' . ($n === $step ? ' active' : ($isDone ? ' done' : ''));
        ?>
            <a class="<?= $cls ?>" href="<?= h("{$baseUrl}&step={$n}") ?>" title="<?= h($t) ?>">
                <span class="n"><?= $isDone && $n !== $step ? '<i class="bi bi-check"></i>' : $n ?></span>
                <span class="t">
                    <?= h($stepShort[$i] ?? $t) ?>
                    <?php if ($sKey): ?><small><?= $stepCounts[$sKey][0] ?>/<?= $stepCounts[$sKey][1] ?></small><?php endif; ?>
                </span>
            </a>
        <?php endforeach; ?>
    </div>
    <div class="d-flex align-items-center gap-2 mb-2">
        <div class="kg-bar flex-grow-1"><div style="width:<?= $progress ?>%"></div></div>
        <span class="kg-sub" style="font-size:11px"><?= $done ?>/<?= $totalItems ?> (<?= $progress ?>%)</span>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="kg-issue-box">
            <?php foreach ($errors as $e): ?><div><strong><?= h($e) ?></strong></div><?php endforeach; ?>
            <?php if (!empty($incompleteIssueLinks)): ?>
                <div class="kg-issue-chips">
                    <?php foreach ($incompleteIssueLinks as $lnk): ?>
                        <a class="kg-issue-link" href="<?= h($lnk['url']) ?>"><i class="bi bi-arrow-right-short"></i><?= h($lnk['label']) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success py-1 px-2 small mb-2"><i class="bi bi-check-circle me-1"></i><?= h($success) ?></div><?php endif; ?>
    <?php if ($isLocked): ?><div class="kg-lock"><i class="bi bi-lock me-1"></i>This assessment is <strong><?= h($status) ?></strong> — responses are read-only.</div><?php endif; ?>

<?php if ($section):
    $secItems = $bySection[$section] ?? [];
    $allowedProcs = $commonProceduresBySection[$section] ?? [];
?>
    <form method="POST" action="<?= h("{$baseUrl}&step={$step}") ?>" id="kg-matrix-form">
        <?= $hidden() ?>
        <div class="kg-card mb-2">
            <div class="kg-card-h">
                <span><?= h($stepTitles[$step - 1]) ?> <span class="kg-sub">(<?= count($secItems) ?>)</span></span>
                <div class="kg-filter-bar">
                    <label for="kg-filter-resp"><i class="bi bi-funnel me-1"></i>Filter:</label>
                    <select id="kg-filter-resp" class="form-select">
                        <option value="ALL">All items (<?= count($secItems) ?>)</option>
                        <option value="Pending">Pending only</option>
                        <option value="Yes">Yes only</option>
                        <option value="No">No only</option>
                        <option value="N/A">N/A only</option>
                    </select>
                    <span class="kg-sub" id="kg-filter-count"></span>
                    <?php if (!$isLocked): ?>
                        <button type="button" id="kg-fill-yes" class="btn btn-outline-primary" style="padding:.15rem .45rem;font-size:11px">Pending → Yes</button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="table-responsive">
                <table class="kg-matrix">
                    <thead>
                        <tr>
                            <th style="width:68px">Code</th>
                            <th>Risk / consideration</th>
                            <th style="width:102px">Risk</th>
                            <th style="width:102px">Response</th>
                            <th style="width:34%">Audit procedures</th>
                            <th style="width:160px">WP ref</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($secItems as $it):
                        $rawCode = (string)$it['risk_code'];
                        $domId = riskRowDomId($rawCode);
                        $isFocused = ($focusCode !== '' && strcasecmp($focusCode, $rawCode) === 0);
                        $k = h($rawCode);
                        $curResp = (string)($it['response_status'] ?? 'Pending');
                        $curRate = (string)($it['inherent_risk_rating'] ?? 'Medium');
                        [$checkedProcs, $customProcText] = parseProcedures($it['audit_procedure_response'] ?? null, $allowedProcs);
                    ?>
                        <tr id="<?= h($domId) ?>" data-resp="<?= h($curResp) ?>" class="<?= $isFocused ? 'kg-row-focus' : '' ?>">
                            <td class="kg-code"><?= h($showCode($it)) ?></td>
                            <td class="kg-desc">
                                <?= h($it['risk_description']) ?>
                                <?php if ((int)($it['is_custom'] ?? 0)): ?><span class="kg-custom">Custom</span><?php endif; ?>
                            </td>
                            <td>
                                <select name="ratings[<?= $k ?>]" class="form-select" data-v="<?= h($curRate) ?>" <?= $isLocked ? 'disabled' : '' ?>>
                                    <?php foreach (RISK_RATINGS as $rt): ?>
                                        <option <?= $curRate === $rt ? 'selected' : '' ?>><?= h($rt) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <select name="responses[<?= $k ?>]" class="form-select kg-resp" data-v="<?= h($curResp) ?>" <?= $isLocked ? 'disabled' : '' ?>>
                                    <?php foreach (RESPONSES as $o): ?>
                                        <option <?= $curResp === $o ? 'selected' : '' ?>><?= h($o) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <?php if (!empty($allowedProcs)): ?>
                                    <div class="kg-procs">
                                        <?php foreach ($allowedProcs as $proc):
                                            $isChecked = in_array($proc, $checkedProcs, true);
                                        ?>
                                            <label class="kg-proc-lbl">
                                                <input type="checkbox" name="proc_checks[<?= $k ?>][]" value="<?= h($proc) ?>" <?= $isChecked ? 'checked' : '' ?> <?= $isLocked ? 'disabled' : '' ?>>
                                                <span><?= h($proc) ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <textarea name="custom_procs[<?= $k ?>]" rows="1" class="form-control" placeholder="Additional procedures (one per line)…" <?= $isLocked ? 'readonly' : '' ?>><?= h($customProcText) ?></textarea>
                            </td>
                            <td>
                                <input type="text" name="comments[<?= $k ?>]" class="form-control" value="<?= h($it['wp_reference'] ?? '') ?>" placeholder="WP / note…" <?= $isLocked ? 'readonly' : '' ?>>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="kg-card-b border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
                <?php if (!$isLocked): ?>
                    <button name="action" value="previous" class="btn btn-outline-secondary" <?= $step === 1 ? 'disabled' : '' ?>><i class="bi bi-chevron-left"></i> Back</button>
                    <div class="d-flex gap-2">
                        <button name="action" value="save" class="btn btn-outline-primary"><i class="bi bi-save me-1"></i>Save</button>
                        <button name="action" value="next" class="btn btn-primary">Save &amp; next <i class="bi bi-chevron-right"></i></button>
                    </div>
                <?php else: ?>
                    <a class="btn btn-outline-secondary" href="<?= h($baseUrl . '&step=' . max(1, $step - 1)) ?>"><i class="bi bi-chevron-left"></i> Back</a>
                    <a class="btn btn-primary" href="<?= h($baseUrl . '&step=' . ($step + 1)) ?>">Next <i class="bi bi-chevron-right"></i></a>
                <?php endif; ?>
            </div>
        </div>
    </form>

    <?php if (!$isLocked): ?>
    <form method="POST" action="<?= h("{$baseUrl}&step={$step}") ?>" class="kg-card">
        <?= $hidden() ?>
        <div class="kg-card-b d-flex gap-2 align-items-center flex-wrap">
            <i class="bi bi-plus-circle" style="color:var(--kg-accent)"></i>
            <input type="text" name="custom_item" maxlength="500" class="form-control flex-grow-1" style="min-width:220px" placeholder="Add a custom risk item to this section (up to 500 chars)…">
            <button name="action" value="add_custom" class="btn btn-outline-primary">Add item</button>
        </div>
    </form>
    <?php endif; ?>

<?php else: ?>
    <div class="kg-card mb-2">
        <div class="kg-card-h">
            <span>Conclusion &amp; Sign-off</span>
            <div class="kg-tally">
                <span class="kg-t-y">Yes <?= $tally['Yes'] ?></span>
                <span class="kg-t-n">No <?= $tally['No'] ?></span>
                <span class="kg-t-a">N/A <?= $tally['N/A'] ?></span>
                <span class="kg-t-p">Pending <?= $tally['Pending'] ?></span>
            </div>
        </div>
        <div class="kg-card-b">
            <form method="POST" action="<?= h("{$baseUrl}&step=6") ?>" id="kg-submit-form">
                <?= $hidden() ?>
                <label class="form-label">Overall planning conclusion</label>
                <textarea name="planning_conclusion" class="form-control mb-2" rows="3" <?= $isLocked ? 'readonly' : '' ?> placeholder="Key risks, materiality, audit approach, going concern, open items…"><?= h($checklist['planning_conclusion'] ?? '') ?></textarea>

                <div class="kg-sign mb-2">
                    <?php foreach ([
                        ['Prepared by', 'prepared_by', 'prepared_date'],
                        ['Reviewed by', 'checked_by', 'checked_date'],
                        ['Approved by', 'approved_by', 'approved_date'],
                    ] as [$lbl, $col, $dCol]):
                        $val = trim((string)($checklist[$col] ?? ''));
                        $dDisp = formatDisplayDate($checklist[$dCol] ?? null);
                    ?>
                        <div class="p-2 rounded border bg-light">
                            <div class="kg-sub" style="font-size:11px"><?= $lbl ?></div>
                            <strong><?= h($val !== '' ? $val : 'Pending') ?></strong>
                            <?php if ($dDisp !== ''): ?>
                                <div class="kg-sub" style="font-size:11px">Date: <?= h($dDisp) ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <?php if (!$isLocked): ?>
                        <button name="action" value="previous" class="btn btn-outline-secondary"><i class="bi bi-chevron-left"></i> Back</button>
                        <div class="d-flex gap-2">
                            <button name="action" value="save" class="btn btn-outline-primary"><i class="bi bi-save me-1"></i>Save</button>
                            <button name="action" value="submit" class="btn btn-success kg-go" onclick="return confirm('Submit completed assessment for review?');"><i class="bi bi-send me-1"></i>Submit for review</button>
                        </div>
                    <?php else: ?>
                        <a class="btn btn-outline-secondary" href="<?= h($baseUrl . '&step=5') ?>"><i class="bi bi-chevron-left"></i> Back</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <form method="POST" action="<?= h("{$baseUrl}&step=6") ?>" class="kg-card mb-2">
        <?= $hidden() ?>
        <div class="kg-card-h">
            <span>Sign-off &amp; Review</span>
            <button name="action" value="update_signoffs" class="btn btn-outline-primary" style="padding:.15rem .45rem;font-size:11px"><i class="bi bi-person-check me-1"></i>Save sign-offs</button>
        </div>
        <div class="kg-card-b">
            <div class="row g-2 mb-2">
                <?php foreach ([
                    ['Prepared by', 'sign_prepared_by', 'prepared_by', 'sign_prepared_date', 'prepared_date'],
                    ['Reviewed by', 'sign_checked_by', 'checked_by', 'sign_checked_date', 'checked_date'],
                    ['Approved by', 'sign_approved_by', 'approved_by', 'sign_approved_date', 'approved_date'],
                ] as [$lbl, $fName, $col, $dName, $dCol]):
                    $curSign = trim((string)($checklist[$col] ?? ''));
                    if ($curSign === '') {
                        $curSign = 'Pending';
                    }
                    $curDate = toDateInputValue($checklist[$dCol] ?? null);
                ?>
                    <div class="col-md-4">
                        <label class="form-label"><?= $lbl ?></label>
                        <select name="<?= $fName ?>" class="form-select mb-1">
                            <?php foreach ($registeredStaff as $uOpt): ?>
                                <option value="<?= h($uOpt) ?>" <?= $curSign === $uOpt ? 'selected' : '' ?>><?= h($uOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="date" name="<?= $dName ?>" class="form-control" value="<?= h($curDate) ?>" aria-label="<?= h($lbl . ' date') ?>">
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($status === 'Submitted for Review'): ?>
                <div class="row g-2 align-items-end pt-2 border-top">
                    <div class="col-md-9"><label class="form-label">Review notes</label><input type="text" name="review_comments" class="form-control" placeholder="Optional review comments…"></div>
                    <div class="col-md-3"><button name="action" value="review" class="btn btn-primary w-100" onclick="return confirm('Mark this assessment as Reviewed?');">Mark reviewed</button></div>
                </div>
            <?php elseif ($status === 'Reviewed'): ?>
                <div class="row g-2 align-items-end pt-2 border-top">
                    <div class="col-md-9"><label class="form-label">Approval notes</label><input type="text" name="review_comments" class="form-control" placeholder="Optional approval comments…"></div>
                    <div class="col-md-3"><button name="action" value="approve" class="btn btn-success kg-go w-100" onclick="return confirm('Approve this assessment?');">Approve</button></div>
                </div>
            <?php endif; ?>
        </div>
    </form>
<?php endif; ?>
</div>

<script>
document.addEventListener('change', function (e) {
    if (e.target.matches('select[data-v]')) {
        e.target.setAttribute('data-v', e.target.value);
    }
    if (e.target.matches('select.kg-resp')) {
        var tr = e.target.closest('tr');
        if (tr) tr.setAttribute('data-resp', e.target.value);
        applyFilter();
    }
});

var filterSel = document.getElementById('kg-filter-resp');
var filterCount = document.getElementById('kg-filter-count');
function applyFilter() {
    var rows = document.querySelectorAll('#kg-matrix-form tbody tr');
    if (!rows.length) return;
    var val = filterSel ? filterSel.value : 'ALL';
    var shown = 0;
    rows.forEach(function (tr) {
        var match = (val === 'ALL') || (tr.getAttribute('data-resp') === val);
        tr.style.display = match ? '' : 'none';
        if (match) shown++;
    });
    if (filterCount) {
        filterCount.textContent = (val === 'ALL') ? '' : (shown + ' of ' + rows.length + ' shown');
    }
}
if (filterSel) {
    filterSel.addEventListener('change', applyFilter);
}

document.getElementById('kg-fill-yes')?.addEventListener('click', function () {
    document.querySelectorAll('select.kg-resp').forEach(function (sel) {
        if (!sel.disabled && sel.value === 'Pending') {
            sel.value = 'Yes';
            sel.setAttribute('data-v', 'Yes');
            var tr = sel.closest('tr');
            if (tr) tr.setAttribute('data-resp', 'Yes');
        }
    });
    applyFilter();
});

var focusedRow = document.querySelector('.kg-row-focus');
if (focusedRow) {
    focusedRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
</script>
<?php
if (is_file($ft = __DIR__ . '/../../includes/footer-1.php')) {
    require_once $ft;
}