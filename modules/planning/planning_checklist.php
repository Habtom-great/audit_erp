<?php
// ======================================================
// KG Certified Audit Firm - AUDIT PLANNING CHECKLIST (6-STEP WIZARD)
// Workflow: Draft -> Submitted for Review -> Reviewed -> Approved
// (with Return to Draft option during Review / Approval)
// ======================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if (!function_exists('h')) {
    function h($v): string
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

const RESPONSES = ['Pending', 'Yes', 'No', 'N/A'];
const TOTAL_STEPS = 6;

$sections = [
    'preliminary' => ['Preliminary Engagement Assessment', [
        'PRE01' => 'Engagement acceptance or continuance has been evaluated (ISQM 1 / ISA 220).',
        'PRE02' => 'Independence and ethical requirements have been evaluated and threats addressed.',
        'PRE03' => 'Engagement letter and terms of engagement have been agreed and documented.',
        'PRE04' => 'Engagement team competence, time, and resources have been assessed.',
        'PRE05' => 'Previous auditor communication or handover matters have been considered.',
        'PRE06' => 'Conflicts of interest, scope limitations, or unusual circumstances have been checked.',
        'PRE07' => 'Engagement quality review (EQCR) eligibility and requirements have been considered.',
    ]],
    'business' => ['Understanding the Client', [
        'BUS01' => 'Nature of the entity, ownership, and principal activities have been understood.',
        'BUS02' => 'Industry conditions, regulatory framework, and external factors have been considered.',
        'BUS03' => 'Entity organisational and governance structure has been understood.',
        'BUS04' => 'Applicable financial reporting framework and accounting policies have been identified.',
        'BUS05' => 'Accounting systems, financial reporting process, and IT environment have been understood.',
        'BUS06' => 'Internal controls, key business processes, and IT/GITCs have been considered (ISA 315).',
        'BUS07' => 'Known and potential related parties and relationships have been identified (ISA 550).',
        'BUS08' => 'Going concern indicators, liquidity, and financial pressures have been assessed (ISA 570).',
        'BUS09' => 'Laws and regulations applicable to the entity and sector have been reviewed (ISA 250).',
        'BUS10' => 'Subsequent events cut-off and post-period monitoring plans have been noted (ISA 560).',
    ]],
    'risk' => ['Risk Assessment and Materiality', [
        'RSK01' => 'Financial statement level risks have been identified and assessed.',
        'RSK02' => 'Relevant risks of material misstatement at assertion level have been identified.',
        'RSK03' => 'Fraud risks, including management override of controls, have been assessed (ISA 240).',
        'RSK04' => 'Presumed fraud risk in revenue recognition has been evaluated.',
        'RSK05' => 'Significant accounting estimates and estimation uncertainty have been identified (ISA 540).',
        'RSK06' => 'Related party and significant unusual transactions have been evaluated.',
        'RSK07' => 'Overall materiality, performance materiality, and trivial threshold set (ISA 320 / 450).',
        'RSK08' => 'Planned audit responses to assessed and significant risks have been designed (ISA 330).',
        'RSK09' => 'Prior-year misstatements, unadjusted differences, and prior findings reviewed.',
        'RSK10' => 'Client service/process outputs, key reports, and data reliability assessed.',
        'RSK11' => 'Taxation, legal contingencies, and compliance risk exposures considered.',
    ]],
    'strategy' => ['Audit Strategy and Resources', [
        'STR01' => 'Overall audit strategy, scope, timing, and direction have been established (ISA 300).',
        'STR02' => 'Audit approach (controls reliance, substantive tests, analytical procedures) set.',
        'STR03' => 'Engagement team roles, supervision, and review responsibilities allocated.',
        'STR04' => 'Use of auditor’s experts, specialists, or internal audit assessed (ISA 610 / 620).',
        'STR05' => 'Audit timetable, fieldwork milestones, and reporting deadlines agreed.',
        'STR06' => 'Quality management and file assembly/archiving requirements noted (ISQM 1).',
        'STR07' => 'Planned partner and manager review timing and depth documented.',
        'STR08' => 'Audit sampling basis and sample size approach aligned with risk (ISA 530).',
        'STR09' => 'Interim vs. year-end testing timing and roll-forward procedures planned.',
    ]],
    'audit_areas' => ['Planned Audit Areas', [
        'AREA01' => 'Cash and bank balances.',
        'AREA02' => 'Revenue and trade/other receivables.',
        'AREA03' => 'Inventory and cost of sales.',
        'AREA04' => 'Property, plant and equipment.',
        'AREA05' => 'Purchases and trade/other payables.',
        'AREA06' => 'Payroll and employee-related expenses.',
        'AREA07' => 'Loans, borrowings, and finance costs.',
        'AREA08' => 'Taxation and statutory compliance.',
        'AREA09' => 'Equity and reserves.',
        'AREA10' => 'Provisions, contingencies, and commitments.',
        'AREA11' => 'Related party transactions and disclosures.',
        'AREA12' => 'Financial statement presentation and disclosures.',
        'AREA13' => 'Subsequent events and going concern disclosures.',
    ]],
];

$sectionKeys = array_keys($sections);
$stepTitles = [...array_map(fn($s) => is_array($s) ? (string)($s[0] ?? '') : (string)$s, array_values($sections)), 'Conclusion, Review and Approval'];

function validateSectionRows(array $sectionRows, string $secLabel, bool $requireAnswered = false): array
{
    $issues = [];
    foreach ($sectionRows as $r) {
        $code = (int)($r['is_custom'] ?? 0) ? 'CUS-' . (int)($r['response_id'] ?? 0) : (string)($r['item_code'] ?? '');
        $resp = trim((string)($r['response'] ?? 'Pending'));
        $note = trim((string)($r['comments'] ?? ''));
        if ($requireAnswered && $resp === 'Pending') {
            $issues[] = "{$code} ({$secLabel}: response required)";
        } elseif (in_array($resp, ['No', 'N/A'], true) && $note === '') {
            $issues[] = "{$code} ({$secLabel}: explanation required)";
        }
    }
    return $issues;
}

function resolveSignDateTime(string $postedDt): string
{
    $raw = trim($postedDt);
    if ($raw === '') {
        return date('Y-m-d H:i:s');
    }
    $ts = strtotime(str_replace('T', ' ', $raw));
    return $ts !== false ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s');
}

function formatDtLocal(?string $dbDt): string
{
    $raw = trim((string)($dbDt ?? ''));
    if ($raw === '') {
        return '';
    }
    $ts = strtotime($raw);
    return $ts !== false ? date('Y-m-d\TH:i', $ts) : '';
}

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

function pdfEscape(string $s): string
{
    $ascii = preg_replace('/[^\x20-\x7E]/', ' ', $s) ?? '';
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii);
}

function pdfWrap(string $text, int $maxChars): array
{
    $text = preg_replace('/\s+/', ' ', trim($text)) ?? '';
    if ($text === '') {
        return [''];
    }
    $lines = explode("\n", wordwrap($text, $maxChars, "\n", true));
    return $lines ?: [''];
}

function buildChecklistPdf(array $metaLines, array $groupedSections, string $conclusion, array $trail, array $reviews): string
{
    // Standard A4 portrait in points (210mm x 297mm)
    $pageW = 595.28;
    $pageH = 841.89;
    $marginX = 48.0; // ~17mm left & right margins for clean spacing
    $rightX = $pageW - $marginX;
    $topY = $pageH - 48.0;
    $bottomY = 48.0;

    $colCodeX = $marginX;
    $colItemX = $marginX + 56.0;
    $colRespX = $marginX + 325.0;
    $colCommX = $marginX + 382.0;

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

    $drawText = function (float $x, float $yPos, string $text, string $font = 'F1', float $size = 8.5) use (&$ops): void {
        $ops[] = "BT /{$font} {$size} Tf {$x} {$yPos} Td (" . pdfEscape($text) . ") Tj ET";
    };

    $newPage();
    foreach ($metaLines as $idx => $line) {
        $wrapWidth = $idx === 0 ? 78 : 92;
        foreach (pdfWrap((string)$line, $wrapWidth) as $mLine) {
            $ensureSpace(14);
            $drawText($marginX, $y, $mLine, $idx === 0 ? 'F2' : 'F1', $idx === 0 ? 12.0 : 8.5);
            $y -= ($idx === 0 ? 16 : 12);
        }
    }
    $y -= 8;

    foreach ($groupedSections as $secTitle => $secRows) {
        $ensureSpace(38);
        $drawText($marginX, $y, (string)$secTitle, 'F2', 10.5);
        $y -= 15;
        $drawText($colCodeX, $y, 'Code', 'F2', 8.0);
        $drawText($colItemX, $y, 'Planning Consideration', 'F2', 8.0);
        $drawText($colRespX, $y, 'Response', 'F2', 8.0);
        $drawText($colCommX, $y, 'Comments / WP Ref', 'F2', 8.0);
        $y -= 4;
        $ops[] = "0.5 w {$marginX} {$y} m {$rightX} {$y} l S";
        $y -= 12;

        if (empty($secRows)) {
            $ensureSpace(15);
            $drawText($marginX, $y, 'No checklist items recorded in this section.', 'F1', 8.5);
            $y -= 15;
        } else {
            foreach ($secRows as $r) {
                $code = (string)($r['code'] ?? '');
                $itemLines = pdfWrap((string)($r['text'] ?? ''), 44);
                $resp = (string)($r['response'] ?? 'Pending');
                $commLines = pdfWrap((string)($r['comments'] ?? '—'), 20);
                $lineCount = max(count($itemLines), count($commLines), 1);
                $rowH = ($lineCount * 11.0) + 5.0;

                $ensureSpace($rowH + 4);
                $drawText($colCodeX, $y, $code, 'F1', 8.0);
                $drawText($colRespX, $y, $resp, 'F2', 8.0);
                for ($i = 0; $i < $lineCount; $i++) {
                    $ly = $y - ($i * 11.0);
                    if (isset($itemLines[$i])) {
                        $drawText($colItemX, $ly, $itemLines[$i], 'F1', 8.0);
                    }
                    if (isset($commLines[$i])) {
                        $drawText($colCommX, $ly, $commLines[$i], 'F1', 8.0);
                    }
                }
                $y -= $rowH;
            }
        }
        $y -= 10;
    }

    $ensureSpace(34);
    $drawText($marginX, $y, 'Planning Conclusion', 'F2', 10.5);
    $y -= 14;
    foreach (pdfWrap($conclusion !== '' ? $conclusion : 'Not recorded', 88) as $cLine) {
        $ensureSpace(13);
        $drawText($marginX, $y, $cLine, 'F1', 8.5);
        $y -= 11.5;
    }
    $y -= 10;

    $ensureSpace(50);
    $drawText($marginX, $y, 'Sign-Off Audit Trail', 'F2', 10.5);
    $y -= 14;
    foreach ($trail as $tRow) {
        foreach (pdfWrap(($tRow[0] ?? '') . ': ' . (($tRow[1] ?? '') ?: 'Pending') . ' (' . (($tRow[2] ?? '') ?: '—') . ')', 88) as $tLine) {
            $ensureSpace(13);
            $drawText($marginX, $y, $tLine, 'F1', 8.5);
            $y -= 12;
        }
    }

    if (!empty($reviews)) {
        $y -= 8;
        $ensureSpace(34);
        $drawText($marginX, $y, 'Review & Sign-Off Log', 'F2', 10.5);
        $y -= 14;
        foreach ($reviews as $rv) {
            $line = ($rv['review_status'] ?? '') . ' by ' . ($rv['reviewer_name'] ?? '') . ' at ' . ($rv['reviewed_at'] ?? '') . (!empty($rv['review_comments']) ? ' - ' . $rv['review_comments'] : '');
            foreach (pdfWrap($line, 88) as $rLine) {
                $ensureSpace(12);
                $drawText($marginX, $y, $rLine, 'F1', 8.0);
                $y -= 11;
            }
        }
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

$uid = (int)(function_exists('user') ? (user()['id'] ?? 0) : 0) ?: (int)($_SESSION['user_id'] ?? 0);
$role = strtolower(trim((string)(function_exists('role') ? role() : ($_SESSION['role'] ?? ''))));

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];
$errors = [];

$meName = '';
try {
    $stmt = $conn->prepare("SELECT user_id, CONCAT_WS(' ', first_name, last_name) AS full_name FROM users WHERE user_id = ? AND status = 'Active' LIMIT 1");
    $stmt->execute([$uid]);
    $me = $stmt->fetch(PDO::FETCH_ASSOC);
    $meName = trim((string)($me['full_name'] ?? ''));
} catch (PDOException $e) {
    error_log('HAB Planning Current User: ' . $e->getMessage());
}

$users = [];
try {
    $users = $conn->query("
        SELECT u.user_id, CONCAT_WS(' ', u.first_name, u.last_name) AS full_name, r.role_name
        FROM users u
        LEFT JOIN roles r ON r.role_id = u.role_id
        WHERE u.status = 'Active'
        ORDER BY u.first_name, u.last_name
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('HAB Planning Users: ' . $e->getMessage());
}

$eligible = [
    'prepared_user_id' => $users,
    'reviewer_user_id' => array_filter($users, fn($u) => in_array(strtolower(trim((string)($u['role_name'] ?? ''))), ['audit manager', 'manager', 'administrator'], true)),
    'approver_user_id' => array_filter($users, fn($u) => in_array(strtolower(trim((string)($u['role_name'] ?? ''))), ['administrator', 'managing partner', 'partner'], true)),
];

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$planId = (int)filter_input($isPost ? INPUT_POST : INPUT_GET, 'plan_id', FILTER_VALIDATE_INT);
if ($planId < 1) {
    header('Location: audit_planning_dashboard.php?error=invalid_engagement');
    exit;
}

$step = max(1, min(TOTAL_STEPS, (int)filter_input($isPost ? INPUT_POST : INPUT_GET, 'step', FILTER_VALIDATE_INT) ?: 1));
$baseUrl = 'planning_checklist.php?plan_id=' . $planId;
$section = $sectionKeys[$step - 1] ?? null;

try {
    $stmt = $conn->prepare("
        SELECT ap.plan_id, ap.plan_title, ae.engagement_id, ae.engagement_title, ae.audit_year, ae.audit_type, c.company_name
        FROM audit_plans ap
        JOIN audit_engagements ae ON ap.engagement_id = ae.engagement_id
        JOIN clients c ON ae.client_id = c.client_id
        WHERE ap.plan_id = ? AND COALESCE(ae.is_deleted, 0) = 0
        LIMIT 1
    ");
    $stmt->execute([$planId]);
    $plan = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$plan) {
        header('Location: audit_planning_dashboard.php?notfound=1');
        exit;
    }

    $loadCl = $conn->prepare("SELECT * FROM audit_plan_checklists WHERE plan_id = ? ORDER BY revision_no DESC LIMIT 1");
    $loadCl->execute([$planId]);
    $checklist = $loadCl->fetch(PDO::FETCH_ASSOC);
    if (!$checklist) {
        $conn->prepare("INSERT INTO audit_plan_checklists (plan_id, engagement_id, revision_no, checklist_status) VALUES (?, ?, 1, 'Draft')")
            ->execute([$planId, $plan['engagement_id']]);
        $loadCl->execute([$planId]);
        $checklist = $loadCl->fetch(PDO::FETCH_ASSOC);
    }
    $clId = (int)$checklist['checklist_id'];

    $seed = $conn->prepare("
        INSERT IGNORE INTO audit_plan_checklist_responses
            (checklist_id, section_code, item_code, item_text, response, is_custom)
        VALUES (?, ?, ?, ?, 'Pending', 0)
    ");
    foreach ($sections as $code => [, $items]) {
        foreach ($items as $itemCode => $text) {
            $seed->execute([$clId, $code, $itemCode, $text]);
        }
    }
} catch (PDOException $e) {
    error_log('HAB Planning Load: ' . $e->getMessage());
    die('Unable to load the planning checklist.');
}

$skipRedirect = false;

if ($isPost) {
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
            throw new RuntimeException('Session validation failed. Please reload the page.');
        }

        $action = (string)($_POST['action'] ?? '');
        $status = (string)($checklist['checklist_status'] ?? 'Draft');
        $editActions = ['save', 'next', 'previous', 'submit', 'add_custom'];
        $signActions = ['review', 'approve', 'return_draft'];

        if (!in_array($action, [...$editActions, ...$signActions], true)) {
            throw new RuntimeException('Invalid action.');
        }
        if (in_array($action, $editActions, true) && $status !== 'Draft') {
            throw new RuntimeException('This checklist is locked against editing.');
        }
        if (in_array($action, ['submit', ...$signActions], true) && ($uid < 1 || $meName === '')) {
            throw new RuntimeException('Your active ERP profile has no name. Contact an Administrator.');
        }
        if ($action === 'submit' && (int)($_POST['prepared_user_id'] ?? 0) !== $uid) {
            throw new RuntimeException('Prepared-by sign-off must match your logged-in ERP account.');
        }
        if ($action === 'review') {
            if (!in_array($role, ['audit manager', 'manager', 'administrator'], true) || $status !== 'Submitted for Review') {
                throw new RuntimeException('Review is not permitted for your role or current status.');
            }
            if ((int)($_POST['reviewer_user_id'] ?? 0) !== $uid) {
                throw new RuntimeException('Reviewer sign-off must match your logged-in ERP account.');
            }
        }
        if ($action === 'approve') {
            if (!in_array($role, ['administrator', 'managing partner', 'partner'], true) || $status !== 'Reviewed') {
                throw new RuntimeException('Approval is not permitted for your role or current status.');
            }
            if ((int)($_POST['approver_user_id'] ?? 0) !== $uid) {
                throw new RuntimeException('Approver sign-off must match your logged-in ERP account.');
            }
        }
        if ($action === 'return_draft') {
            if (!in_array($role, ['audit manager', 'manager', 'administrator', 'managing partner', 'partner'], true) || !in_array($status, ['Submitted for Review', 'Reviewed'], true)) {
                throw new RuntimeException('Returning to Draft is not permitted for your role or current status.');
            }
            if (trim((string)($_POST['review_comments'] ?? '')) === '') {
                throw new RuntimeException('Enter review comments explaining why the checklist is returned to Draft.');
            }
        }

        $conn->beginTransaction();
        $redirect = $step;
        $flag = 'saved';

        if ($action === 'add_custom') {
            $text = trim((string)($_POST['custom_item'] ?? ''));
            if (!$section) {
                throw new RuntimeException('Items can only be added to steps 1-5.');
            }
            if ($text === '' || mb_strlen($text, 'UTF-8') > 500) {
                throw new RuntimeException('Enter an item of up to 500 characters.');
            }
            $conn->prepare("
                INSERT INTO audit_plan_checklist_responses
                    (checklist_id, section_code, item_code, item_text, response, is_custom)
                VALUES (?, ?, ?, ?, 'Pending', 1)
            ")->execute([$clId, $section, 'CUS_' . bin2hex(random_bytes(8)), $text]);
            $flag = 'added';
        } elseif (in_array($action, $editActions, true)) {
            $savedRows = [];
            if ($section) {
                $resp = $_POST['responses'] ?? [];
                $comm = $_POST['comments'] ?? [];
                if (!is_array($resp) || !is_array($comm)) {
                    throw new RuntimeException('Invalid response data.');
                }

                $rowsStmt = $conn->prepare("
                    SELECT response_id, item_code, item_text, is_custom
                    FROM audit_plan_checklist_responses
                    WHERE checklist_id = ? AND section_code = ?
                    ORDER BY response_id
                ");
                $rowsStmt->execute([$clId, $section]);
                $upd = $conn->prepare("
                    UPDATE audit_plan_checklist_responses
                    SET response = ?, comments = ?
                    WHERE response_id = ? AND checklist_id = ?
                ");

                foreach ($rowsStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $c = (string)$r['item_code'];
                    if (!isset($resp[$c])) {
                        continue;
                    }
                    if (!in_array($resp[$c], RESPONSES, true)) {
                        throw new RuntimeException('Invalid response selected.');
                    }
                    $note = trim((string)($comm[$c] ?? ''));
                    $cleanNote = $note !== '' ? $note : null;
                    $upd->execute([$resp[$c], $cleanNote, $r['response_id'], $clId]);
                    $savedRows[] = [
                        'response_id' => $r['response_id'],
                        'item_code'   => $r['item_code'],
                        'is_custom'   => $r['is_custom'],
                        'response'    => $resp[$c],
                        'comments'    => $cleanNote,
                    ];
                }
            }

            $conclusion = trim((string)($_POST['planning_conclusion'] ?? ''));
            if ($step === TOTAL_STEPS) {
                $conn->prepare("UPDATE audit_plan_checklists SET planning_conclusion = ? WHERE checklist_id = ?")
                    ->execute([$conclusion !== '' ? $conclusion : null, $clId]);
            }

            if ($action === 'next') {
                $secIssues = $section ? validateSectionRows($savedRows, $stepTitles[$step - 1], false) : [];
                if (!empty($secIssues)) {
                    $conn->commit();
                    $errors[] = 'Incomplete items on Step ' . $step . ' (' . $stepTitles[$step - 1] . ') before moving to the next step: ' . implode(', ', $secIssues);
                    $skipRedirect = true;
                } else {
                    $redirect = min(TOTAL_STEPS, $step + 1);
                }
            } elseif ($action === 'previous') {
                $redirect = max(1, $step - 1);
            } elseif ($action === 'submit') {
                if ($step !== TOTAL_STEPS) {
                    throw new RuntimeException('Submit the checklist from Step 6.');
                }
                $all = $conn->prepare("
                    SELECT response_id, section_code, item_code, is_custom, response, comments
                    FROM audit_plan_checklist_responses
                    WHERE checklist_id = ?
                    ORDER BY response_id
                ");
                $all->execute([$clId]);
                $open = [];
                foreach ($all->fetchAll(PDO::FETCH_ASSOC) as $i) {
                    $sCode = normalizeSectionKey((string)$i['section_code'], $sections);
                    $sIdx = array_search($sCode, $sectionKeys, true);
                    $sName = $sIdx !== false ? 'Step ' . ($sIdx + 1) . ': ' . $stepTitles[$sIdx] : $sCode;
                    $open = [...$open, ...validateSectionRows([$i], $sName, true)];
                }
                if (!empty($open)) {
                    $conn->commit();
                    $errors[] = 'Submission blocked. Complete all required items first: ' . implode(', ', array_slice($open, 0, 25));
                    $skipRedirect = true;
                } elseif ($conclusion === '') {
                    $conn->commit();
                    $errors[] = 'Enter the overall planning conclusion on Step 6 before submitting for review.';
                    $skipRedirect = true;
                } else {
                    $prepDt = resolveSignDateTime((string)($_POST['prepared_at_input'] ?? ''));
                    $u = $conn->prepare("
                        UPDATE audit_plan_checklists
                        SET checklist_status = 'Submitted for Review', prepared_by = ?, prepared_date = ?, planning_conclusion = ?
                        WHERE checklist_id = ? AND checklist_status = 'Draft'
                    ");
                    $u->execute([$meName, $prepDt, $conclusion, $clId]);
                    if ($u->rowCount() !== 1) {
                        throw new RuntimeException('Status changed. Reload and try again.');
                    }
                    $flag = 'submitted';
                }
            }
        } else {
            $note = trim((string)($_POST['review_comments'] ?? ''));
            if ($action === 'return_draft') {
                $retDt = resolveSignDateTime('');
                $u = $conn->prepare("
                    UPDATE audit_plan_checklists
                    SET checklist_status = 'Draft', checked_by = NULL, checked_date = NULL, approved_by = NULL, approved_date = NULL
                    WHERE checklist_id = ? AND checklist_status IN ('Submitted for Review', 'Reviewed')
                ");
                $u->execute([$clId]);
                if ($u->rowCount() !== 1) {
                    throw new RuntimeException('Status changed. Reload and try again.');
                }
                $conn->prepare("
                    INSERT INTO audit_plan_reviews
                        (plan_id, checklist_id, review_stage, reviewer_name, review_status, review_comments, reviewed_at)
                    VALUES (?, ?, 'Planning Checklist', ?, 'Returned to Draft', ?, ?)
                ")->execute([$planId, $clId, $meName, $note, $retDt]);
                $redirect = TOTAL_STEPS;
                $flag = 'returned';
            } else {
                $isReview = $action === 'review';
                [$from, $to, $nameCol, $dateCol, $dtField, $stage, $label] = $isReview
                    ? ['Submitted for Review', 'Reviewed', 'checked_by', 'checked_date', 'reviewed_at_input', 'Planning Checklist', 'Reviewed']
                    : ['Reviewed', 'Approved', 'approved_by', 'approved_date', 'approved_at_input', 'Planning Approval', 'Approved'];

                $signDt = resolveSignDateTime((string)($_POST[$dtField] ?? ''));
                $u = $conn->prepare("
                    UPDATE audit_plan_checklists
                    SET checklist_status = ?, {$nameCol} = ?, {$dateCol} = ?
                    WHERE checklist_id = ? AND checklist_status = ?
                ");
                $u->execute([$to, $meName, $signDt, $clId, $from]);
                if ($u->rowCount() !== 1) {
                    throw new RuntimeException('Status changed. Reload and try again.');
                }

                $conn->prepare("
                    INSERT INTO audit_plan_reviews
                        (plan_id, checklist_id, review_stage, reviewer_name, review_status, review_comments, reviewed_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ")->execute([$planId, $clId, $stage, $meName, $label, $note !== '' ? $note : null, $signDt]);

                $redirect = TOTAL_STEPS;
                $flag = $isReview ? 'reviewed' : 'approved';
            }
        }

        if (!$skipRedirect) {
            $conn->commit();
            header("Location: {$baseUrl}&step={$redirect}&{$flag}=1");
            exit;
        }
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('HAB Planning Wizard: ' . $e->getMessage());
        $errors[] = $e instanceof RuntimeException ? $e->getMessage() : 'Unable to process this action. Please try again.';
    }
}

$loadCl->execute([$planId]);
$checklist = $loadCl->fetch(PDO::FETCH_ASSOC);

$stmt = $conn->prepare("SELECT * FROM audit_plan_checklist_responses WHERE checklist_id = ? ORDER BY response_id");
$stmt->execute([$clId]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$reviews = [];
try {
    $revStmt = $conn->prepare("
        SELECT review_stage, reviewer_name, review_status, review_comments, reviewed_at
        FROM audit_plan_reviews
        WHERE checklist_id = ?
        ORDER BY reviewed_at DESC, review_id DESC
    ");
    $revStmt->execute([$clId]);
    $reviews = $revStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('HAB Planning Reviews Load: ' . $e->getMessage());
}

$bySection = [];
foreach ($rows as $r) {
    $normKey = normalizeSectionKey((string)($r['section_code'] ?? ''), $sections);
    $bySection[$normKey][] = $r;
}

$totalItems = count($rows);
$done = count(array_filter($rows, fn($r) => ($r['response'] ?? 'Pending') !== 'Pending'));
$progress = $totalItems ? (int)round($done / $totalItems * 100) : 0;
$status = (string)($checklist['checklist_status'] ?? 'Draft');
$isLocked = $status !== 'Draft';
$showCode = fn(array $r) => (int)($r['is_custom'] ?? 0) ? 'CUS-' . (int)($r['response_id'] ?? 0) : (string)($r['item_code'] ?? '');

$groupedForExport = [];
foreach ($sections as $code => $cfg) {
    $title = is_array($cfg) ? (string)($cfg[0] ?? $code) : (string)$cfg;
    $secRows = $bySection[$code] ?? [];
    $groupedForExport[$title] = array_map(function (array $r) use ($showCode): array {
        $txt = (string)($r['item_text'] ?? '');
        if ((int)($r['is_custom'] ?? 0)) {
            $txt = '[Additional] ' . $txt;
        }
        return [
            'code'     => $showCode($r),
            'text'     => $txt,
            'response' => (string)($r['response'] ?? 'Pending'),
            'comments' => (string)($r['comments'] ?? ''),
        ];
    }, $secRows);
}

$exportFormat = strtolower(trim((string)($_GET['export'] ?? '')));
if (in_array($exportFormat, ['csv', 'pdf'], true)) {
    if ($exportFormat === 'csv') {
        $safe = fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="KG_Audit_Planning_Checklist_' . $planId . '.csv"');
        $o = fopen('php://output', 'w');
        fwrite($o, "\xEF\xBB\xBF");
        $put = fn(array $r) => fputcsv($o, array_map($safe, $r), ',', '"', '\\');

        $put(['KG Certified Audit Firm — AUDIT PLANNING CHECKLIST (CLASSIFIED BY SECTION)']);
        foreach (['Client' => 'company_name', 'Engagement' => 'engagement_title', 'Plan' => 'plan_title', 'Audit year' => 'audit_year', 'Audit type' => 'audit_type'] as $k => $f) {
            $put([$k, $plan[$f] ?? '']);
        }
        $put(['Checklist status', $status]);
        $put(['Overall progress', "{$done} / {$totalItems} ({$progress}%)"]);
        $put([]);

        foreach ($groupedForExport as $title => $secItems) {
            $secDone = count(array_filter($secItems, fn($r) => ($r['response'] ?? 'Pending') !== 'Pending'));
            $put(["SECTION: {$title}", "Completed: {$secDone} / " . count($secItems), '', '', '']);
            $put(['Section Title', 'Item Code', 'Planning Consideration', 'Response', 'Comments / Working-Paper Reference']);
            foreach ($secItems as $r) {
                $put([$title, $r['code'], $r['text'], $r['response'], $r['comments']]);
            }
            $put([]);
        }

        $put(['Planning Conclusion', $checklist['planning_conclusion'] ?? '']);
        $put([]);
        $put(['Sign-Off Stage', 'Signed By', 'Date / Time']);
        foreach ([['Prepared', 'prepared_by', 'prepared_date'], ['Reviewed', 'checked_by', 'checked_date'], ['Approved', 'approved_by', 'approved_date']] as [$l, $n, $d]) {
            $put([$l, $checklist[$n] ?? '', $checklist[$d] ?? '']);
        }
        fclose($o);
        exit;
    }

    if ($exportFormat === 'pdf') {
        $metaLines = [
            'KG Certified Audit Firm — AUDIT PLANNING CHECKLIST',
            'Client: ' . ($plan['company_name'] ?? '') . ' | Year: ' . ($plan['audit_year'] ?? '') . ' | Ref: PLN-' . $planId . '-R' . ($checklist['revision_no'] ?? 1) . ' | Status: ' . $status . ' | Progress: ' . $done . '/' . $totalItems . ' (' . $progress . '%)',
            'Engagement: ' . ($plan['engagement_title'] ?? '') . ' | Plan: ' . ($plan['plan_title'] ?? '') . ' | Type: ' . ($plan['audit_type'] ?? ''),
        ];
        $trailSummary = [
            ['Prepared', $checklist['prepared_by'] ?? 'Not recorded', $checklist['prepared_date'] ?? ''],
            ['Reviewed', $checklist['checked_by'] ?? 'Pending', $checklist['checked_date'] ?? ''],
            ['Approved', $checklist['approved_by'] ?? 'Pending', $checklist['approved_date'] ?? ''],
        ];
        $pdfBytes = buildChecklistPdf($metaLines, $groupedForExport, (string)($checklist['planning_conclusion'] ?? ''), $trailSummary, $reviews);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="KG_Audit_Planning_Checklist_' . $planId . '.pdf"');
        header('Content-Length: ' . strlen($pdfBytes));
        echo $pdfBytes;
        exit;
    }
}

$isPrintView = (string)($_GET['print_view'] ?? '') === '1';
if ($isPrintView):
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>KG Certified Audit Firm — Audit Planning Checklist</title>
<style>
@page{size:A4 portrait;margin:14mm}
body{font-family:Arial,Helvetica,sans-serif;font-size:9.5pt;color:#000;background:#fff;margin:0;padding:0}
.p-actions{padding:8px 0 12px;border-bottom:1px solid #ddd;margin-bottom:12px}
.p-head{border-bottom:2px solid #000;padding-bottom:6px;margin-bottom:10px}
.p-firm{font-size:13pt;font-weight:700;margin:0 0 3px}
.p-meta{font-size:8.5pt;line-height:1.45}
.p-sec{margin-bottom:12px}
.p-sec h3{font-size:10.5pt;margin:8px 0 4px;border-bottom:1px solid #444;padding-bottom:2px;page-break-after:avoid}
table{width:100%;border-collapse:collapse;margin-bottom:6px}
th,td{border:1px solid #666;padding:4px 6px;vertical-align:top;text-align:left;word-break:break-word}
th{background:#f0f0f0;font-weight:700}
tr{page-break-inside:avoid}
.p-foot{border-top:1px solid #777;padding-top:6px;margin-top:12px;font-size:8pt;color:#333}
@media print{
    .p-actions,.p-actions *{display:none!important;visibility:hidden!important;height:0!important;margin:0!important;padding:0!important}
}
</style>
</head>
<body onload="setTimeout(function(){window.print();},150)">
<div class="p-actions">
    <button type="button" onclick="window.print()">Print / Save as PDF</button>
    <a href="<?= h($baseUrl . '&step=' . $step) ?>">Back to Checklist</a>
</div>
<div class="p-head">
    <div class="p-firm">KG Certified Audit Firm</div>
    <div class="p-meta">
        <strong>Audit Planning Checklist — Full Filled Details</strong><br>
        Client: <strong><?= h($plan['company_name']) ?></strong> | Audit Year: <strong><?= h($plan['audit_year']) ?></strong> | Ref: <strong>PLN-<?= (int)$planId ?>-R<?= (int)($checklist['revision_no'] ?? 1) ?></strong> | Status: <strong><?= h($status) ?></strong> | Progress: <strong><?= $done ?> / <?= $totalItems ?> (<?= $progress ?>%)</strong><br>
        Engagement: <?= h($plan['engagement_title']) ?> | Plan: <?= h($plan['plan_title']) ?> | Audit Type: <?= h($plan['audit_type']) ?>
    </div>
</div>
<?php foreach ($groupedForExport as $title => $secItems): ?>
    <div class="p-sec">
        <h3><?= h($title) ?></h3>
        <table>
            <thead><tr><th style="width:10%">Code</th><th style="width:44%">Planning Consideration</th><th style="width:12%">Response</th><th style="width:34%">Comments / WP Ref</th></tr></thead>
            <tbody>
            <?php if (empty($secItems)): ?>
                <tr><td colspan="4">No checklist items recorded in this section.</td></tr>
            <?php else: ?>
                <?php foreach ($secItems as $r): ?>
                    <tr>
                        <td><?= h($r['code']) ?></td>
                        <td><?= h($r['text']) ?></td>
                        <td><strong><?= h($r['response']) ?></strong></td>
                        <td><?= h($r['comments'] !== '' ? $r['comments'] : '—') ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php endforeach; ?>
<div class="p-sec">
    <h3>Planning Conclusion</h3>
    <p><?= nl2br(h((string)($checklist['planning_conclusion'] ?? '') !== '' ? (string)$checklist['planning_conclusion'] : 'Not recorded')) ?></p>
</div>
<div class="p-sec">
    <h3>Sign-Off Audit Trail</h3>
    <table>
        <thead><tr><th>Stage</th><th>Signed By</th><th>Date / Time</th></tr></thead>
        <tbody>
        <?php foreach ([['Prepared', 'prepared_by', 'prepared_date', 'Not recorded'], ['Reviewed', 'checked_by', 'checked_date', 'Pending'], ['Approved', 'approved_by', 'approved_date', 'Pending']] as [$l, $n, $d, $empty]): ?>
            <tr>
                <td><?= h($l) ?></td>
                <td><?= h((string)($checklist[$n] ?? '') !== '' ? (string)$checklist[$n] : $empty) ?></td>
                <td><?= h((string)($checklist[$d] ?? '') !== '' ? (string)$checklist[$d] : '—') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php if (!empty($reviews)): ?>
<div class="p-sec">
    <h3>Review &amp; Sign-Off Log</h3>
    <table>
        <thead><tr><th>Stage</th><th>Action</th><th>By</th><th>Date / Time</th><th>Comments</th></tr></thead>
        <tbody>
        <?php foreach ($reviews as $rv): ?>
            <tr>
                <td><?= h((string)($rv['review_stage'] ?? '—')) ?></td>
                <td><?= h((string)($rv['review_status'] ?? '—')) ?></td>
                <td><?= h((string)($rv['reviewer_name'] ?? '—')) ?></td>
                <td><?= h((string)($rv['reviewed_at'] ?? '—')) ?></td>
                <td><?= h((string)($rv['review_comments'] ?? '') !== '' ? (string)$rv['review_comments'] : '—') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<div class="p-foot">KG Certified Audit Firm | Printed <?= date('d M Y H:i') ?> by <?= h($meName ?: 'ERP user') ?></div>
</body>
</html>
<?php
exit;
endif;

$stepCounts = [];
foreach ($sectionKeys as $sKey) {
    $sList = $bySection[$sKey] ?? [];
    $sDone = count(array_filter($sList, fn($r) => ($r['response'] ?? 'Pending') !== 'Pending'));
    $stepCounts[$sKey] = [$sDone, count($sList)];
}

$flash = [
    'saved'     => 'Progress saved.',
    'added'     => 'Additional planning item added.',
    'submitted' => 'Checklist submitted for review.',
    'reviewed'  => 'Checklist review recorded.',
    'approved'  => 'Planning checklist approved.',
    'returned'  => 'Checklist returned to Draft for revision.',
];
$success = '';
foreach ($flash as $k => $msg) {
    if (isset($_GET[$k])) {
        $success = $msg;
    }
}

$pageTitle = $page_title = "KG Certified Audit Firm — Audit Planning Checklist - Step {$step} of " . TOTAL_STEPS . ": {$stepTitles[$step - 1]}";
if (is_file($hf = __DIR__ . '/../../includes/header-1.php')) {
    require_once $hf;
}

$hidden = fn() => '<input type="hidden" name="plan_id" value="' . $planId . '">'
    . '<input type="hidden" name="step" value="' . $step . '">'
    . '<input type="hidden" name="csrf_token" value="' . h($csrf) . '">';
$statusClass = [
    'Draft'                => 'secondary',
    'Submitted for Review' => 'warning text-dark',
    'Reviewed'             => 'info text-dark',
    'Approved'             => 'success',
][$status] ?? 'secondary';
?>
<style>
.print-only{display:none}
.pc-main{flex:1 1 0!important;width:auto!important;max-width:none!important;min-width:0!important;margin:0!important;padding:0!important}
.pc-page{background:#f4f6f9;min-height:100vh;padding:10px 12px 18px;color:#2b3a50;font-size:12px}
.pc-wrap{max-width:1440px;margin:0 auto}
.pc-top{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:6px;margin-bottom:8px}
.pc-sub{color:#5a6a82;font-size:11px}
.pc-page .btn{font-size:11px;padding:.18rem .5rem}
.pc-page .alert{padding:6px 10px;margin-bottom:8px;font-size:11.5px}
.pc-note-box{background:#eef4fb;border:1px solid #c9dcf2;border-left:3px solid #1d4f91;border-radius:4px;padding:6px 10px;margin-bottom:8px;font-size:11.5px;line-height:1.45}
.pc-card{background:#fff;border:1px solid #dde3ec;border-top:2px solid #0f1f38;border-radius:4px;margin-bottom:8px}
.pc-head{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:6px 10px;border-bottom:1px solid #dde3ec;font-size:12px;font-weight:700;color:#0f1f38;background:#f8fafc}
.pc-body{padding:8px 10px}
.wizard-nav .btn{font-size:10.5px;padding:.15rem .45rem}
.pc-table{margin:0;font-size:11.5px}
.pc-table th{font-size:11px;font-weight:700;background:#f3f6fa;padding:5px 8px;border-bottom:1px solid #dde3ec;white-space:nowrap}
.pc-table td{padding:4px 8px;vertical-align:middle}
.pc-table .form-select,.pc-table .form-control{font-size:11px;padding:.15rem .4rem}
.pc-page .form-label{font-size:11px;font-weight:700;color:#0f1f38;margin-bottom:2px}
.pc-page .form-control,.pc-page .form-select{font-size:11.5px;padding:.2rem .45rem}
@media print{
    @page{size:A4 portrait;margin:12mm 12mm}
    html,body{background:#fff!important;color:#000!important;font-size:9.5pt!important;height:auto!important;min-height:0!important;overflow:visible!important;display:block!important}
    .screen-content,.no-print,.kg-sidebar,aside,nav,footer,header,.sidebar,.navbar,.modal,.modal-backdrop{display:none!important}
    .print-only{display:block!important;position:static!important;width:100%!important;height:auto!important;overflow:visible!important;padding:0!important;margin:0!important;background:#fff!important;color:#000!important}
    .print-banner{border-bottom:2px solid #000;padding-bottom:6px;margin-bottom:10px;font-size:8.5pt}
    .print-section{margin-bottom:12px}
    .print-section h3{font-size:10.5pt;margin:8px 0 4px;border-bottom:1px solid #444;padding-bottom:2px;page-break-after:avoid}
    .print-only table{width:100%!important;border-collapse:collapse!important;margin-bottom:6px}
    .print-only tr{page-break-inside:avoid}
    .print-only th,.print-only td{border:1px solid #666!important;padding:4px 6px!important;vertical-align:top!important;text-align:left!important;word-break:break-word;color:#000!important;background:#fff!important}
    .print-only th{background:#f0f0f0!important}
    .print-footer{border-top:1px solid #777;padding-top:6px;margin-top:12px;font-size:8pt;color:#333}
}
</style>

<div class="screen-content">
<div class="container-fluid"><div class="row">
<?php require_once __DIR__ . '/../../includes/sidebar-1.php'; ?>
<main class="pc-main content"><div class="pc-page"><div class="pc-wrap">

    <div class="pc-top no-print">
        <span class="pc-sub"><strong>KG Certified Audit Firm</strong> &middot; <?= h($plan['company_name']) ?> &middot; <?= h($plan['audit_year']) ?></span>
        <div class="d-flex flex-wrap gap-1">
            <a href="<?= h($baseUrl . '&step=' . $step . '&print_view=1') ?>" target="_blank" rel="noopener" class="btn btn-outline-primary"><i class="bi bi-printer"></i> Print</a>
            <a href="<?= h($baseUrl . '&export=csv') ?>" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel"></i> Export Excel</a>
            <a href="<?= h($baseUrl . '&export=pdf') ?>" class="btn btn-outline-danger"><i class="bi bi-file-earmark-pdf"></i> Export PDF</a>
            <a href="audit_planning_dashboard.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Register</a>
        </div>
    </div>

    <?php foreach ($errors as $e): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle me-1"></i><?= h($e) ?></div><?php endforeach; ?>
    <?php if ($success): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle me-1"></i><?= h($success) ?></div><?php endif; ?>

    <div class="pc-card">
        <div class="pc-body">
            <div class="row g-2 align-items-center mb-1">
                <div class="col-md-5"><span class="pc-sub d-block">Engagement</span><strong class="text-truncate d-block"><?= h($plan['engagement_title']) ?></strong></div>
                <div class="col-md-3"><span class="pc-sub d-block">Plan</span><span class="text-truncate d-block"><?= h($plan['plan_title']) ?></span></div>
                <div class="col-md-2"><span class="pc-sub d-block">Audit Type</span><span><?= h($plan['audit_type']) ?></span></div>
                <div class="col-md-2"><span class="pc-sub d-block">Status</span><span class="badge bg-<?= $statusClass ?>"><?= h($status) ?></span></div>
            </div>
            <div class="d-flex justify-content-between mb-1">
                <span class="pc-sub fw-semibold">Planning progress</span>
                <span class="pc-sub"><?= $done ?> / <?= $totalItems ?> responses (<?= $progress ?>%)</span>
            </div>
            <div class="progress mb-2" style="height:5px"><div class="progress-bar" style="width:<?= $progress ?>%"></div></div>
            <div class="wizard-nav d-flex flex-wrap gap-1">
                <?php foreach ($stepTitles as $i => $t): $n = $i + 1; $sKey = $sectionKeys[$i] ?? null; ?>
                    <a href="<?= h("{$baseUrl}&step={$n}") ?>" class="btn <?= $n === $step ? 'btn-primary' : 'btn-outline-secondary' ?>">
                        <?= $n ?>. <?= h($t) ?><?php if ($sKey && isset($stepCounts[$sKey])): ?> (<?= $stepCounts[$sKey][0] ?>/<?= $stepCounts[$sKey][1] ?>)<?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="pc-note-box no-print" role="note">
        <strong>Note on responses:</strong>
        <strong>Pending</strong> = not yet assessed; update to <strong>Yes</strong>, <strong>No</strong>, or <strong>N/A</strong> before submitting for review (use <em>Save</em> to keep partial drafts).
        <strong>No</strong> = enter an explanation in <em>Comments / WP ref</em> describing the gap, risk, or follow-up action.
        <strong>N/A</strong> = enter a brief explanation in <em>Comments / WP ref</em> stating why the item does not apply to this engagement.
    </div>

    <?php if ($isLocked): ?>
        <div class="alert alert-info"><i class="bi bi-lock me-1"></i>This checklist is <?= h(strtolower($status)) ?> and is read-only.</div>
    <?php endif; ?>

<?php if ($section): ?>
    <div class="pc-card">
        <div class="pc-head">
            <span>Step <?= $step ?>: <?= h($stepTitles[$step - 1]) ?></span>
            <div class="d-flex align-items-center gap-2">
                <span class="pc-sub"><?= count($bySection[$section] ?? []) ?> items</span>
                <?php if (!$isLocked): ?>
                    <button type="button" id="fill-pending-yes" class="btn btn-outline-success">Set remaining Pending to Yes</button>
                <?php endif; ?>
            </div>
        </div>
        <div class="pc-body p-0">
            <form method="POST" action="<?= h("{$baseUrl}&step={$step}") ?>">
                <?= $hidden() ?>
                <div class="table-responsive">
                    <table class="table table-hover table-bordered align-middle pc-table">
                        <thead><tr><th style="width:76px">Code</th><th>Planning consideration</th><th style="width:115px">Response</th><th style="width:28%">Comments / WP ref</th></tr></thead>
                        <tbody>
                        <?php foreach ($bySection[$section] ?? [] as $it): $k = h((string)$it['item_code']); ?>
                            <tr>
                                <td class="text-muted"><?= h($showCode($it)) ?></td>
                                <td><?= h($it['item_text']) ?><?php if ((int)($it['is_custom'] ?? 0)): ?> <span class="badge bg-info text-dark">Additional</span><?php endif; ?></td>
                                <td>
                                    <select name="responses[<?= $k ?>]" class="form-select pc-resp-select" <?= $isLocked ? 'disabled' : '' ?>>
                                        <?php foreach (RESPONSES as $o): ?>
                                            <option <?= ($it['response'] ?? 'Pending') === $o ? 'selected' : '' ?>><?= h($o) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <input type="text" name="comments[<?= $k ?>]" class="form-control" value="<?= h($it['comments'] ?? '') ?>" placeholder="Comment / reference (required for No / N/A)" <?= $isLocked ? 'readonly' : '' ?>>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-between flex-wrap gap-1 p-2 border-top">
                <?php if (!$isLocked): ?>
                    <button name="action" value="previous" class="btn btn-outline-secondary" <?= $step === 1 ? 'disabled' : '' ?>><i class="bi bi-chevron-left"></i> Previous</button>
                    <div class="d-flex gap-1">
                        <button name="action" value="save" class="btn btn-outline-primary"><i class="bi bi-save"></i> Save</button>
                        <button name="action" value="next" class="btn btn-primary">Save &amp; Next <i class="bi bi-chevron-right"></i></button>
                    </div>
                <?php else: ?>
                    <a class="btn btn-outline-secondary" href="<?= h($baseUrl . '&step=' . max(1, $step - 1)) ?>"><i class="bi bi-chevron-left"></i> Previous</a>
                    <a class="btn btn-primary" href="<?= h($baseUrl . '&step=' . ($step + 1)) ?>">Next <i class="bi bi-chevron-right"></i></a>
                <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <?php if (!$isLocked): ?>
    <div class="pc-card">
        <div class="pc-body">
            <form method="POST" action="<?= h("{$baseUrl}&step={$step}") ?>" class="row g-2 align-items-end">
                <?= $hidden() ?>
                <div class="col-md-9">
                    <label class="form-label">Add a planning consideration to this section (up to 500 characters)</label>
                    <input type="text" name="custom_item" maxlength="500" class="form-control" placeholder="Enter additional planning consideration (max 500 characters)">
                </div>
                <div class="col-md-3"><button name="action" value="add_custom" class="btn btn-outline-primary w-100"><i class="bi bi-plus-circle"></i> Add Item</button></div>
            </form>
        </div>
    </div>
    <?php endif; ?>

<?php else: ?>
    <div class="pc-card">
        <div class="pc-head"><span>Step 6: Conclusion, Review and Approval</span></div>
        <div class="pc-body">
            <form id="planning-submit-form" method="POST" action="<?= h("{$baseUrl}&step=6") ?>">
                <?= $hidden() ?>
                <label class="form-label">Overall planning conclusion and outstanding matters</label>
                <textarea name="planning_conclusion" class="form-control mb-2" rows="3" <?= $isLocked ? 'readonly' : '' ?> placeholder="Summarise planning conclusion, materiality thresholds, significant/fraud risks, planned responses, going concern/subsequent events, and unresolved matters..."><?= h($checklist['planning_conclusion'] ?? '') ?></textarea>
                <?php if (!$isLocked): ?>
                    <div class="row g-2 mb-2">
                        <div class="col-md-5">
                            <label class="form-label">Prepared by (must match your logged-in ERP account: <?= h($meName) ?>)</label>
                            <select name="prepared_user_id" class="form-select">
                                <option value="">Select staff member...</option>
                                <?php foreach ($eligible['prepared_user_id'] as $u): ?>
                                    <option value="<?= (int)$u['user_id'] ?>" <?= (int)$u['user_id'] === $uid ? 'selected' : '' ?>><?= h($u['full_name']) ?><?= !empty($u['role_name']) ? ' (' . h($u['role_name']) . ')' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Prepared date / time (optional — defaults to now)</label>
                            <input type="datetime-local" name="prepared_at_input" class="form-control" value="<?= h(formatDtLocal($checklist['prepared_date'] ?? '')) ?>">
                        </div>
                    </div>
                    <p class="pc-sub mb-2">Submit only when all items across Steps 1-5 and the conclusion are complete. Locks checklist for review under <strong><?= h($meName) ?></strong>.</p>
                    <div class="d-flex justify-content-between flex-wrap gap-1">
                        <button name="action" value="previous" class="btn btn-outline-secondary"><i class="bi bi-chevron-left"></i> Previous</button>
                        <div class="d-flex gap-1">
                            <button name="action" value="save" class="btn btn-outline-primary"><i class="bi bi-save"></i> Save Conclusion</button>
                            <button name="action" value="submit" class="btn btn-primary" onclick="return confirm('Submit this completed planning checklist for review?');"><i class="bi bi-send"></i> Submit for Review</button>
                        </div>
                    </div>
                <?php else: ?>
                    <a class="btn btn-outline-secondary" href="<?= h($baseUrl . '&step=5') ?>"><i class="bi bi-chevron-left"></i> Previous</a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <?php if ($status === 'Submitted for Review' && in_array($role, ['audit manager', 'manager', 'administrator'], true)): ?>
    <div class="pc-card">
        <div class="pc-head"><span>Manager / Admin Review Sign-Off</span></div>
        <div class="pc-body">
            <form method="POST" action="<?= h("{$baseUrl}&step=6") ?>" class="row g-2 align-items-end">
                <?= $hidden() ?>
                <div class="col-md-3">
                    <label class="form-label">Reviewed by (<?= h($meName) ?>)</label>
                    <select name="reviewer_user_id" class="form-select">
                        <option value="">Select reviewer...</option>
                        <?php foreach ($eligible['reviewer_user_id'] as $u): ?>
                            <option value="<?= (int)$u['user_id'] ?>" <?= (int)$u['user_id'] === $uid ? 'selected' : '' ?>><?= h($u['full_name']) ?><?= !empty($u['role_name']) ? ' (' . h($u['role_name']) . ')' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Review date / time</label>
                    <input type="datetime-local" name="reviewed_at_input" class="form-control" value="<?= h(formatDtLocal($checklist['checked_date'] ?? '')) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Review comments</label>
                    <input type="text" name="review_comments" class="form-control" placeholder="Notes (required if returning to Draft)...">
                </div>
                <div class="col-md-3 d-flex gap-1">
                    <button name="action" value="return_draft" class="btn btn-outline-warning text-dark flex-fill" onclick="return confirm('Return this checklist to Draft?');"><i class="bi bi-arrow-counterclockwise"></i> Return</button>
                    <button name="action" value="review" class="btn btn-info text-dark flex-fill" onclick="return confirm('Mark this planning checklist as Reviewed?');"><i class="bi bi-check2-square"></i> Review</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($status === 'Reviewed' && in_array($role, ['administrator', 'managing partner', 'partner'], true)): ?>
    <div class="pc-card">
        <div class="pc-head"><span>Partner / Administrator Approval Sign-Off</span></div>
        <div class="pc-body">
            <form method="POST" action="<?= h("{$baseUrl}&step=6") ?>" class="row g-2 align-items-end">
                <?= $hidden() ?>
                <div class="col-md-3">
                    <label class="form-label">Approved by (<?= h($meName) ?>)</label>
                    <select name="approver_user_id" class="form-select">
                        <option value="">Select approver...</option>
                        <?php foreach ($eligible['approver_user_id'] as $u): ?>
                            <option value="<?= (int)$u['user_id'] ?>" <?= (int)$u['user_id'] === $uid ? 'selected' : '' ?>><?= h($u['full_name']) ?><?= !empty($u['role_name']) ? ' (' . h($u['role_name']) . ')' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Approval date / time</label>
                    <input type="datetime-local" name="approved_at_input" class="form-control" value="<?= h(formatDtLocal($checklist['approved_date'] ?? '')) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Approval comments</label>
                    <input type="text" name="review_comments" class="form-control" placeholder="Notes (required if returning to Draft)...">
                </div>
                <div class="col-md-3 d-flex gap-1">
                    <button name="action" value="return_draft" class="btn btn-outline-warning text-dark flex-fill" onclick="return confirm('Return this checklist to Draft?');"><i class="bi bi-arrow-counterclockwise"></i> Return</button>
                    <button name="action" value="approve" class="btn btn-success flex-fill" onclick="return confirm('Approve this planning checklist?');"><i class="bi bi-shield-check"></i> Approve</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php
    $trailRows = [
        ['Prepared', 'prepared_by', 'prepared_date', 'prepared_at_input', $eligible['prepared_user_id'], 'Not recorded'],
        ['Reviewed', 'checked_by', 'checked_date', 'reviewed_at_input', $eligible['reviewer_user_id'], 'Pending'],
        ['Approved', 'approved_by', 'approved_date', 'approved_at_input', $eligible['approver_user_id'], 'Pending'],
    ];
    ?>
    <div class="pc-card">
        <div class="pc-head"><span>Sign-Off Audit Trail</span></div>
        <div class="pc-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered align-middle pc-table">
                    <thead>
                        <tr>
                            <th style="width:130px">Stage</th>
                            <th style="width:300px">Signed By</th>
                            <th style="width:230px">Date / Time</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($trailRows as [$stageLabel, $nameCol, $dateCol, $dtInputName, $staffList, $placeholder]):
                        $currentSigned = trim((string)($checklist[$nameCol] ?? ''));
                        $currentDtLocal = formatDtLocal($checklist[$dateCol] ?? '');
                        $rawDbDt = trim((string)($checklist[$dateCol] ?? ''));
                    ?>
                        <tr>
                            <td><?= h($stageLabel) ?></td>
                            <td>
                                <select name="<?= h($nameCol) ?>" class="form-select" aria-label="<?= h($stageLabel) ?> signed by">
                                    <option value=""><?= h($currentSigned !== '' ? $currentSigned : $placeholder) ?></option>
                                    <?php foreach ($staffList as $u):
                                        $full = trim((string)($u['full_name'] ?? ''));
                                        if ($full === '') { continue; }
                                    ?>
                                        <option value="<?= h($full) ?>" <?= strcasecmp($currentSigned, $full) === 0 ? 'selected' : '' ?>>
                                            <?= h($full) ?><?= !empty($u['role_name']) ? ' (' . h($u['role_name']) . ')' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <input
                                    type="datetime-local"
                                    name="<?= h($dtInputName) ?>"
                                    class="form-control"
                                    value="<?= h($currentDtLocal) ?>"
                                    aria-label="<?= h($stageLabel) ?> date and time"
                                >
                                <?php if ($rawDbDt !== ''): ?>
                                    <div class="pc-sub mt-1">Recorded: <?= h($rawDbDt) ?></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php if (!empty($reviews)): ?>
    <div class="pc-card">
        <div class="pc-head"><span>Review &amp; Sign-Off Log</span></div>
        <div class="pc-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered align-middle pc-table">
                    <thead><tr><th>Stage</th><th>Action</th><th>By</th><th>Date / Time</th><th>Comments</th></tr></thead>
                    <tbody>
                    <?php foreach ($reviews as $rv): ?>
                        <tr>
                            <td><?= h($rv['review_stage'] ?? '—') ?></td>
                            <td><?= h($rv['review_status'] ?? '—') ?></td>
                            <td><?= h($rv['reviewer_name'] ?? '—') ?></td>
                            <td><?= h($rv['reviewed_at'] ?? '—') ?></td>
                            <td><?= h(($rv['review_comments'] ?? '') ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
<?php endif; ?>

</div></div></main>
</div></div>
</div>
<script>
document.getElementById('fill-pending-yes')?.addEventListener('click', function () {
    document.querySelectorAll('select.pc-resp-select').forEach(function (sel) {
        if (!sel.disabled && sel.value === 'Pending') { sel.value = 'Yes'; }
    });
});
</script>
<?php if (is_file($ff = __DIR__ . '/../../includes/footer-1.php')) { require_once $ff; } ?>