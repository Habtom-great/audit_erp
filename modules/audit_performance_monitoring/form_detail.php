<?php
/**
 * KG CERTIFIED AUDIT FIRM — Individual Audit Form Drill-Down & Regulatory Checklist
 * Forms B1 – I3 (sequential wizard)
 */

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

if (isset($conn) && $conn instanceof PDO) {
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}

if (!function_exists('h')) {
    function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
}

const FORM_SEQUENCE = [
    'FORM-B1', 'FORM-B2', 'FORM-C1', 'FORM-C2', 'FORM-C3',
    'FORM-D1', 'FORM-D2', 'FORM-E', 'FORM-F', 'FORM-G',
    'FORM-I1', 'FORM-I2', 'FORM-I3',
];
const MAX_POINTS = 3;
const FORM_TITLES = [
    'FORM-B1' => 'Client Acceptance Form',
    'FORM-B2' => 'Client Continuance & Reappointment Form',
    'FORM-C1' => 'Fraud Assessment & Management Override (ISA 240)',
    'FORM-C2' => 'Team Inquiries (TCWG, Mgmt, Internal Audit & Staff)',
    'FORM-C3' => 'Related Parties & Affiliations (ISA 550)',
    'FORM-D1' => 'Audit Materiality & Trivial Threshold (ISA 320)',
    'FORM-D2' => 'Ratio Analysis & Analytical Procedures (ISA 315/520)',
    'FORM-E'  => 'Substantive Execution Across Financial Statement Areas',
    'FORM-F'  => 'Audit Evidence, Sampling & Working Papers (ISA 230/530)',
    'FORM-G'  => 'Supervision, Review, Consultations & EQR (ISA 220/ISQM 2)',
    'FORM-I1' => 'Going Concern Assessment & 12-Mo Viability (ISA 570)',
    'FORM-I2' => 'Subsequent Events Review up to Sign-Off (ISA 560)',
    'FORM-I3' => 'Disclosures, Written Representation & Report (ISA 700/580)',
];
const DEF_EVIDENCE = 'Inspected evidence details';
const DEF_FINDING  = 'None / Notes';
const DEF_ACTION   = 'None / Action';

/* ---------- Request validation ---------- */
$planId   = (int)filter_input(INPUT_GET, 'plan_id', FILTER_VALIDATE_INT);
$formCode = trim($_GET['form_code'] ?? 'FORM-B1');

if ($planId <= 0 || !in_array($formCode, FORM_SEQUENCE, true)) {
    header('Location: engagement_monitoring.php?error=invalid_request');
    exit;
}

$formTitle = FORM_TITLES[$formCode] ?? $formCode;
$idx      = array_search($formCode, FORM_SEQUENCE, true);
$prevForm = $idx > 0 ? FORM_SEQUENCE[$idx - 1] : null;
$nextForm = $idx < count(FORM_SEQUENCE) - 1 ? FORM_SEQUENCE[$idx + 1] : null;
$step     = $idx + 1;
$steps    = count(FORM_SEQUENCE);

/* ---------- Question repository: [code, question, ISA/Reg ref, appendix] ---------- */
$repo = [
    'FORM-B1' => [
        ['B1_01', 'Was prospective client background, business history, and principal activities documented and evaluated prior to onboarding?', 'ISQM 1.30; ISA 220.12', 'Appx 09 Sec 1'],
        ['B1_02', 'Did the team assess management integrity, commercial reputation, and corporate governance tone regarding internal controls?', 'ISA 220.13; ISA 315', 'Appx 09 Sec 1'],
        ['B1_03', 'Were Anti-Money Laundering (AML/CFT) checks, entity registration searches, and Ultimate Beneficial Ownership (UBO) verified?', 'Ethiopian Law; Procl. 847/2014', 'Appx 09 Sec 5'],
        ['B1_04', 'Were firm independence, team conflicts of interest, fee dependency (<30% non-PIE / <15% PIE), and non-audit services evaluated?', 'IESBA Sec 400; AABE Regs', 'Appx 04, 07, 08, 33, 34'],
        ['B1_05', 'For initial audits, was professional inquiry made with the predecessor auditor and were previous financial statements inspected?', 'ISA 300.13; IESBA Sec 320', 'Appx 09 Sec 2'],
        ['B1_06', 'Did the firm evaluate competence, industry expertise, and required resources before accepting the new client relationship?', 'ISQM 1.30(b); ISA 220.14', 'Appx 09 Sec 3; Appx 20'],
        ['B1_07', 'Is a valid, signed Audit Engagement Letter on file covering statutory scope, reporting duties, and management responsibilities?', 'ISA 210; Commercial Code 2021', 'Appx 09 Sec 6; Appx 27'],
    ],
    'FORM-B2' => [
        ['B2_01', 'Was annual continuance evaluation formally documented and approved by the AEP prior to commencing current year audit work?', 'ISQM 1.30; ISA 220.12', 'Appx 10; Appx 35'],
        ['B2_02', 'Did the team evaluate changes in client management, ownership (UBO), governance, or corporate structure occurring during the year?', 'ISA 220.13; ISA 315', 'Appx 10; Appx 09'],
        ['B2_03', 'Were any client integrity issues, commercial disputes, scope limitations, or friction experienced in prior years re-evaluated?', 'ISQM 1.30(a); ISA 220.13', 'Appx 10; Appx 28'],
        ['B2_04', 'Were overdue audit fees evaluated to ensure they do not constitute an impermissible loan threatening independence?', 'IESBA Code Sec 511', 'Appx 04, 10'],
        ['B2_05', 'Was partner and senior team rotation monitored (maximum 7 years for PIE AEP / 10 years non-PIE association)?', 'IESBA Code Sec 540; AABE Regs', 'Appx 07 Sec 1; Appx 08 Sec 1'],
        ['B2_06', 'Did the team verify that no new non-audit services or conflicts of interest arose that compromise ongoing independence?', 'IESBA Code Sec 600', 'Appx 04, 07, 33, 34'],
        ['B2_07', 'Was formal re-engagement / reappointment confirmed and compliance with statutory appointment rules verified?', 'Commercial Code 2021', 'Appx 10; Appx 27'],
    ],
    'FORM-C1' => [
        ['C1_01', 'Were fraud risk factors, incentives, pressures, and opportunities discussed by the audit engagement team?', 'ISA 240.15', 'Appx 11 Sec 1'],
        ['C1_02', 'Were specific inquiries made with management regarding their knowledge of any actual, suspected, or alleged fraud?', 'ISA 240.18', 'Appx 11 Sec 2'],
        ['C1_03', 'Were journal entry testing parameters, automated filters, and high-risk adjustments established and executed?', 'ISA 240.32-.33', 'Appx 11 Sec 3'],
        ['C1_04', 'Were significant unusual transactions outside the normal course of business critically evaluated for business rationale?', 'ISA 240.34', 'Appx 11 Sec 4'],
        ['C1_05', 'Were accounting estimates and management judgments reviewed for potential bias or risk of management override?', 'ISA 240.35', 'Appx 11 Sec 5'],
    ],
    'FORM-C2' => [
        ['C2_01', 'Were formal inquiries conducted with Those Charged with Governance (TCWG) regarding risk oversight and control environment?', 'ISA 260; ISA 315', 'Appx 12 Sec 1'],
        ['C2_02', 'Were discussions held with internal audit function (if operational) regarding internal control deficiencies and findings?', 'ISA 610', 'Appx 12 Sec 2'],
        ['C2_03', 'Were inquiries held with operational, legal, and accounting personnel regarding regulatory compliance and liabilities?', 'ISA 315.14', 'Appx 12 Sec 3'],
        ['C2_04', 'Were the results of all governance, management, and staff inquiries properly documented and factored into audit strategy?', 'ISA 315.15', 'Appx 12 Sec 4'],
    ],
    'FORM-C3' => [
        ['C3_01', 'Was a complete list of related parties, directors, major shareholders, and affiliated entities obtained and verified?', 'ISA 550.13', 'Appx 13 Sec 1'],
        ['C3_02', 'Were significant related party transactions evaluated for commercial rationale and arm\'s length pricing?', 'ISA 550.22', 'Appx 13 Sec 2'],
        ['C3_03', 'Were financial statement disclosure requirements for related party relationships and transactions reviewed under ISA 550?', 'ISA 550.28', 'Appx 13 Sec 3'],
        ['C3_04', 'Were unidentified related parties actively checked during substantive bank confirmations and expense testing?', 'ISA 550.14', 'Appx 13 Sec 4'],
    ],
    'FORM-D1' => [
        ['D1_01', 'Was the financial benchmark and percentage for overall financial statement materiality properly determined and documented?', 'ISA 320.10', 'Appx 14 Sec 1'],
        ['D1_02', 'Was performance materiality established for specific classes of transactions, account balances, and disclosures?', 'ISA 320.11', 'Appx 14 Sec 2'],
        ['D1_03', 'Was the clearly trivial threshold calculated, documented, and communicated to the audit engagement team?', 'ISA 320.A3', 'Appx 14 Sec 3'],
    ],
    'FORM-D2' => [
        ['D2_01', 'Were preliminary analytical procedures, liquidity ratios, and solvency trends performed on draft financial statements?', 'ISA 520.06', 'Appx 15 Sec 1'],
        ['D2_02', 'Were unusual fluctuations, unexpected financial ratios, and relationships investigated with management?', 'ISA 520.07', 'Appx 15 Sec 2'],
        ['D2_03', 'Were analytical review procedures designed specifically to assist in identifying risk of material misstatement?', 'ISA 315.06', 'Appx 15 Sec 3'],
        ['D2_04', 'Were conclusions arising from preliminary analytical review documented in planning working papers?', 'ISA 520.08', 'Appx 15 Sec 4'],
    ],
    'FORM-E' => [
        ['E_01', 'Were cash and bank balances verified via direct external bank confirmations and independent bank reconciliations?', 'ISA 505; ISA 500', 'Appx 16 Sec 1'],
        ['E_02', 'Were revenue and receivables tested for cut-off, occurrence, accuracy, completeness, and existence assertions?', 'ISA 500; ISA 315', 'Appx 16 Sec 2'],
        ['E_03', 'Was inventory physical count attended, observation performed, and valuation/slow-moving allowances tested?', 'ISA 501.04', 'Appx 16 Sec 3'],
        ['E_04', 'Were property, plant and equipment additions, disposals, title deeds, and depreciation computations tested?', 'ISA 500', 'Appx 16 Sec 4'],
        ['E_05', 'Were purchases, trade payables, and operating expenses tested for completeness and unrecorded liabilities cut-off?', 'ISA 500', 'Appx 16 Sec 5'],
        ['E_06', 'Were payroll and employee-related expenses verified against statutory tax, pension, and employment records?', 'ISA 500; Ethiopian Tax Law', 'Appx 16 Sec 6'],
        ['E_07', 'Were loans, borrowings, lease liabilities, and finance costs confirmed directly with financial institutions?', 'ISA 505', 'Appx 16 Sec 7'],
        ['E_08', 'Were taxation liabilities, corporate income tax computations, and statutory compliance provisions reviewed?', 'ISA 540; Local Tax Laws', 'Appx 16 Sec 8'],
    ],
    'FORM-F' => [
        ['F_01', 'Does audit documentation comply fully with ISA 230 requirements (timely assembly within 60 days)?', 'ISA 230.14', 'Appx 17 Sec 1'],
        ['F_02', 'Was sampling methodology (statistical vs. non-statistical sample size calculation) appropriately documented?', 'ISA 530.06', 'Appx 17 Sec 2'],
        ['F_03', 'Was sufficient appropriate audit evidence gathered for all financial statement assertions?', 'ISA 500.06', 'Appx 17 Sec 3'],
        ['F_04', 'Are working papers properly cross-referenced, indexed, and organized within the digital audit file structure?', 'ISA 230.08', 'Appx 17 Sec 4'],
        ['F_05', 'Were all supervisory review notes raised by seniors and managers fully addressed and cleared prior to sign-off?', 'ISA 220.17', 'Appx 17 Sec 5'],
    ],
    'FORM-G' => [
        ['G_01', 'Was direction, supervision, and review of audit assistants maintained consistently throughout fieldwork?', 'ISA 220.15', 'Appx 18 Sec 1'],
        ['G_02', 'Were timely reviews of working papers and risk evaluations performed and signed off by the audit manager?', 'ISA 220.16', 'Appx 18 Sec 2'],
        ['G_03', 'Were difficult technical accounting or auditing consultations documented, researched, and formally resolved?', 'ISA 220.18', 'Appx 18 Sec 3'],
        ['G_04', 'Was an Engagement Quality Review (EQR) conducted where required in accordance with ISQM 2 standards?', 'ISQM 2; ISA 220.19', 'Appx 18 Sec 4'],
        ['G_05', 'Was Engagement Partner review and final approval sign-off completed by Kibrom Gebreigziabher?', 'ISA 220.20', 'Appx 18 Sec 5'],
        ['G_06', 'Were quality management policies and control guidelines of KG Certified Audit Firm strictly adhered to?', 'ISQM 1.16', 'Appx 18 Sec 6'],
    ],
    'FORM-I1' => [
        ['I1_01', 'Was management\'s formal assessment of the going concern assumption evaluated for the 12-month period?', 'ISA 570.10', 'Appx 19 Sec 1'],
        ['I1_02', 'Were events or conditions casting significant doubt on 12-month operational viability analyzed thoroughly?', 'ISA 570.12', 'Appx 19 Sec 2'],
        ['I1_03', 'Were cash flow forecasts, budgets, and financing facilities examined to support operational continuity?', 'ISA 570.16', 'Appx 19 Sec 3'],
        ['I1_04', 'Were mitigating factors and management plans to address operational threats evaluated and verified?', 'ISA 570.16(b)', 'Appx 19 Sec 4'],
        ['I1_05', 'Were going concern disclosure requirements in the financial statements verified against ISA 570?', 'ISA 570.19', 'Appx 19 Sec 5'],
    ],
    'FORM-I2' => [
        ['I2_01', 'Were subsequent events reviewed up to the date of the auditor\'s report in compliance with ISA 560?', 'ISA 560.06', 'Appx 20 Sec 1'],
        ['I2_02', 'Were inquiries made regarding material post-balance sheet occurrences, pending litigation, or asset losses?', 'ISA 560.07', 'Appx 20 Sec 2'],
        ['I2_03', 'Were board of directors\' meeting minutes and interim financial reports inspected post-year end?', 'ISA 560.08', 'Appx 20 Sec 3'],
    ],
    'FORM-I3' => [
        ['I3_01', 'Were financial statement disclosures reviewed against the applicable financial reporting framework (IFRS / IFRS for SMEs)?', 'ISA 700.13', 'Appx 21 Sec 1'],
        ['I3_02', 'Was the written management representation letter (ISA 580) obtained, dated, and signed by authorized client executives?', 'ISA 580.10', 'Appx 21 Sec 2'],
        ['I3_03', 'Was the Independent Auditor\'s Report drafted and structured in strict accordance with ISA 700 standards?', 'ISA 700.20', 'Appx 21 Sec 3'],
        ['I3_04', 'Were auditor\'s responsibilities, key audit matters (if applicable), and audit opinion formulated without reservation?', 'ISA 700.28', 'Appx 21 Sec 4'],
        ['I3_05', 'Was the final audit package authorized and signed off by Engagement Partner Kibrom Gebreigziabher?', 'ISA 700.42; ISQM 1', 'Appx 21 Sec 5'],
    ],
];
$questions = $repo[$formCode];

/* ---------- CSRF ---------- */
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$csrf   = $_SESSION['csrf_token'];
$errors = [];

/* ---------- Load plan & seed missing questions ---------- */
try {
    $stmt = $conn->prepare("
        SELECT ap.plan_id, ap.plan_title, ae.engagement_title, ae.audit_year, c.company_name
        FROM audit_plans ap
        JOIN audit_engagements ae ON ap.engagement_id = ae.engagement_id
        JOIN clients c ON ae.client_id = c.client_id
        WHERE ap.plan_id = ? LIMIT 1");
    $stmt->execute([$planId]);
    $plan = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$plan) { die('Plan not found.'); }

    $exists = $conn->prepare("SELECT COUNT(*) FROM audit_form_responses WHERE plan_id = ? AND form_code = ? AND question_code = ?");
    $seed   = $conn->prepare("INSERT INTO audit_form_responses
        (plan_id, form_code, question_code, question_text, isa_regulatory_ref, verified_appx, max_points, points_awarded, response_status, audit_evidence, reviewer_findings, mandated_remedial_action)
        VALUES (?, ?, ?, ?, ?, ?, " . MAX_POINTS . ", " . MAX_POINTS . ", 'Yes', ?, ?, ?)");

    foreach ($questions as $q) {
        $exists->execute([$planId, $formCode, $q[0]]);
        if ((int)$exists->fetchColumn() === 0) {
            $seed->execute([$planId, $formCode, $q[0], $q[1], $q[2], $q[3], DEF_EVIDENCE, DEF_FINDING, DEF_ACTION]);
        }
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    die('Database error. Please contact the administrator.');
}

/* ---------- Save handler ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
            throw new RuntimeException('Session validation failed. Please reload the page.');
        }

        $action   = $_POST['action'] ?? 'save';
        $scores   = $_POST['points_awarded'] ?? [];
        $evidence = $_POST['audit_evidence'] ?? [];
        $findings = $_POST['reviewer_findings'] ?? [];
        $remedial = $_POST['mandated_remedial_action'] ?? [];
        $wpRefs   = $_POST['comments'] ?? [];

        $conn->beginTransaction();

        $upd = $conn->prepare("UPDATE audit_form_responses
            SET points_awarded = ?, audit_evidence = ?, reviewer_findings = ?, mandated_remedial_action = ?, comments = ?
            WHERE plan_id = ? AND form_code = ? AND question_code = ?");

        $totalActual = 0;
        $totalMax    = 0;

        foreach ($questions as $q) {
            $code = $q[0];
            $pt   = max(0, min(MAX_POINTS, (int)($scores[$code] ?? MAX_POINTS)));
            $ev   = trim((string)($evidence[$code] ?? '')) ?: DEF_EVIDENCE;
            $fd   = trim((string)($findings[$code] ?? '')) ?: DEF_FINDING;
            $rm   = trim((string)($remedial[$code] ?? '')) ?: DEF_ACTION;
            $wp   = trim((string)($wpRefs[$code] ?? ''));

            $upd->execute([$pt, $ev, $fd, $rm, $wp !== '' ? $wp : null, $planId, $formCode, $code]);
            $totalMax    += MAX_POINTS;
            $totalActual += $pt;
        }

        // Sync Master Scorecard (scaled to the scorecard's configured max)
        $mq = $conn->prepare("SELECT max_score FROM audit_performance_scorecards WHERE plan_id = ? AND form_code = ? LIMIT 1");
        $mq->execute([$planId, $formCode]);
        $masterMax = (int)($mq->fetchColumn() ?: $totalMax);
        $scaled    = $totalMax > 0 ? (int)round(($totalActual / $totalMax) * $masterMax) : 0;

        $conn->prepare("UPDATE audit_performance_scorecards SET actual_score = ? WHERE plan_id = ? AND form_code = ?")
             ->execute([$scaled, $planId, $formCode]);

        $conn->commit();

        $target = match (true) {
            $action === 'next' && $nextForm !== null     => $nextForm,
            $action === 'previous' && $prevForm !== null => $prevForm,
            default                                      => $formCode,
        };
        header("Location: form_detail.php?plan_id=$planId&form_code=" . urlencode($target) . "&saved=1");
        exit;

    } catch (Throwable $e) {
        if ($conn->inTransaction()) { $conn->rollBack(); }
        error_log($e->getMessage());
        $errors[] = $e->getMessage();
    }
}

/* ---------- Load current responses ---------- */
$rs = $conn->prepare("SELECT * FROM audit_form_responses WHERE plan_id = ? AND form_code = ? ORDER BY response_id ASC");
$rs->execute([$planId, $formCode]);
$responses = [];
foreach ($rs->fetchAll(PDO::FETCH_ASSOC) as $r) { $responses[$r['question_code']] = $r; }

$maxTotal = count($questions) * MAX_POINTS;
$scaleLbl = [3 => 'Satisfactory', 2 => 'Minor Improvement', 1 => 'Significant Improvement', 0 => 'Inadequate'];

$pageTitle = "$formCode $formTitle - " . $plan['company_name'];
if (is_file($hf = __DIR__ . '/../../includes/header-1.php')) require_once $hf;
?>
<style>
    .fd-wrap { font-size: 12px; }
    .fd-head { border-left: 4px solid #0d3b66; }
    .fd-banner { background: linear-gradient(90deg, #0d3b66, #1d5c96); color: #fff; border-radius: 4px; padding: 8px 14px; display: flex; justify-content: space-between; align-items: center; gap: 10px; }
    .fd-banner-code { font-size: 11px; letter-spacing: .12em; opacity: .8; font-weight: 600; }
    .fd-banner-title { font-size: 17px; font-weight: 700; line-height: 1.2; }
    .fd-banner-step { font-size: 11px; background: rgba(255,255,255,.18); padding: 2px 10px; border-radius: 10px; white-space: nowrap; }
    .fd-meta span { color: #6c757d; }
    .fd-meta strong { color: #212529; font-weight: 600; }
    .fd-pills { display: flex; flex-wrap: wrap; gap: 3px; }
    .fd-pills a { padding: 1px 8px; font-size: 11px; border: 1px solid #ced4da; border-radius: 10px; color: #495057; text-decoration: none; background: #fff; }
    .fd-pills a:hover { background: #e9ecef; }
    .fd-pills a.active { background: #0d3b66; border-color: #0d3b66; color: #fff; font-weight: 600; }
    .fd-table thead th { position: sticky; top: 0; z-index: 2; background: #0d3b66; color: #fff; font-weight: 600; font-size: 11px; text-transform: uppercase; letter-spacing: .02em; vertical-align: middle; }
    .fd-table td { padding: 4px 6px; vertical-align: middle; }
    .fd-table .form-control, .fd-table .form-select { font-size: 11.5px; padding: 2px 6px; min-height: 26px; }
    .fd-q { line-height: 1.35; }
    .fd-ref { font-size: 11px; color: #6c757d; line-height: 1.25; }
    .fd-score { font-weight: 700; text-align: center; padding-right: 18px !important; }
    .fd-score[data-s="3"] { background-color: #d1e7dd; color: #0f5132; }
    .fd-score[data-s="2"] { background-color: #fff3cd; color: #664d03; }
    .fd-score[data-s="1"] { background-color: #ffe5d0; color: #8a4500; }
    .fd-score[data-s="0"] { background-color: #f8d7da; color: #842029; }
    .fd-total { font-size: 12px; font-weight: 600; }
    .fd-bar { height: 5px; width: 110px; }
    .fd-legend span { margin-right: 10px; white-space: nowrap; }
    .fd-actions { position: sticky; bottom: 0; z-index: 3; }
</style>

<div class="container-fluid py-2 fd-wrap">

    <!-- Form title banner -->
    <div class="fd-banner mb-2">
        <div>
            <div class="fd-banner-code"><?= h($formCode) ?></div>
            <div class="fd-banner-title"><?= h($formTitle) ?></div>
        </div>
        <div class="fd-banner-step">Step <?= $step ?> of <?= $steps ?></div>
    </div>

    <!-- Header -->
    <div class="card shadow-sm border-0 mb-2 fd-head">
        <div class="card-body py-2 px-3">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <div class="text-uppercase text-muted" style="font-size:10px;letter-spacing:.06em;">KG Certified Audit Firm · Client Audit Performance Monitoring</div>
                    <div class="fw-bold" style="color:#0d3b66;">Monitoring Form <?= h($formCode) ?></div>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <div class="text-end">
                        <div class="fd-total">Score: <span id="fdActual">0</span> / <?= $maxTotal ?> <span class="text-muted">(<span id="fdPct">0</span>%)</span></div>
                        <div class="progress fd-bar ms-auto"><div id="fdBar" class="progress-bar bg-success" style="width:0%"></div></div>
                    </div>
                    <a href="engagement_monitoring.php?plan_id=<?= $planId ?>&step=<?= $step ?>" class="btn btn-sm btn-outline-secondary py-0"><i class="bi bi-arrow-left"></i> Master Scorecard</a>
                </div>
            </div>
            <div class="row g-1 fd-meta border-top mt-2 pt-1">
                <div class="col-md-4"><span>Client:</span> <strong><?= h($plan['company_name']) ?></strong></div>
                <div class="col-md-4"><span>Period Ended:</span> <strong>31 Dec <?= h($plan['audit_year']) ?></strong></div>
                <div class="col-md-4"><span>Review Date:</span> <strong><?= date('Y-m-d') ?></strong></div>
                <div class="col-md-4"><span>Monitored by:</span> <strong>Audit Manager / Senior</strong></div>
                <div class="col-md-4"><span>Subject:</span> <strong><?= h($formTitle) ?></strong></div>
                <div class="col-md-4"><span>AEP / Signatory:</span> <strong>Kibrom Gebreigziabher</strong></div>
            </div>
            <div class="fd-pills mt-2">
                <?php foreach (FORM_SEQUENCE as $fc): ?>
                    <a href="form_detail.php?plan_id=<?= $planId ?>&form_code=<?= urlencode($fc) ?>" title="<?= h(FORM_TITLES[$fc] ?? '') ?>" class="<?= $fc === $formCode ? 'active' : '' ?>"><?= h(str_replace('FORM-', '', $fc)) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <?php foreach ($errors as $err): ?><div class="alert alert-danger py-1 mb-2"><?= h($err) ?></div><?php endforeach; ?>
    <?php if (isset($_GET['saved'])): ?><div class="alert alert-success py-1 mb-2">Responses saved and Master Scorecard updated.</div><?php endif; ?>

    <form method="POST" action="form_detail.php?plan_id=<?= $planId ?>&form_code=<?= urlencode($formCode) ?>" id="fdForm">
        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

        <div class="card shadow-sm border-0">
            <div class="card-header bg-white py-1 px-3 d-flex justify-content-between align-items-center flex-wrap gap-1">
                <div class="fd-legend text-muted">
                    <strong class="text-dark">Rating:</strong>
                    <?php foreach ($scaleLbl as $n => $l): ?><span><b><?= $n ?></b> = <?= h($l) ?></span><?php endforeach; ?>
                </div>
                <button type="submit" name="action" value="save" class="btn btn-sm btn-outline-primary py-0"><i class="bi bi-save me-1"></i>Save</button>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0 fd-table">
                    <thead class="text-center">
                        <tr>
                            <th style="width:56px">Item</th>
                            <th class="text-start">Monitoring Question / Procedure</th>
                            <th style="width:120px">ISA / Reg Ref</th>
                            <th style="width:100px">Appx</th>
                            <th style="width:70px">WP Ref</th>
                            <th style="width:160px">Evidence Inspected</th>
                            <th style="width:62px">Score</th>
                            <th style="width:130px">Reviewer Findings</th>
                            <th style="width:130px">Remedial Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($questions as [$qCode, $qText, $isaRef, $appx]):
                        $row = $responses[$qCode] ?? [];
                        $pts = (int)($row['points_awarded'] ?? MAX_POINTS);
                    ?>
                        <tr>
                            <td class="text-center fw-bold"><?= h($qCode) ?></td>
                            <td class="fd-q"><?= h($qText) ?></td>
                            <td class="fd-ref text-center"><?= h($isaRef) ?></td>
                            <td class="fd-ref text-center"><?= h($appx) ?></td>
                            <td><input type="text" name="comments[<?= h($qCode) ?>]" class="form-control text-center" value="<?= h($row['comments'] ?? '') ?>" placeholder="[ ]"></td>
                            <td><input type="text" name="audit_evidence[<?= h($qCode) ?>]" class="form-control" value="<?= h($row['audit_evidence'] ?? DEF_EVIDENCE) ?>"></td>
                            <td>
                                <select name="points_awarded[<?= h($qCode) ?>]" class="form-select fd-score" data-s="<?= $pts ?>" aria-label="Score for <?= h($qCode) ?>">
                                    <?php foreach ($scaleLbl as $n => $l): ?>
                                        <option value="<?= $n ?>" title="<?= h($l) ?>" <?= $pts === $n ? 'selected' : '' ?>><?= $n ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input type="text" name="reviewer_findings[<?= h($qCode) ?>]" class="form-control" value="<?= h($row['reviewer_findings'] ?? DEF_FINDING) ?>"></td>
                            <td><input type="text" name="mandated_remedial_action[<?= h($qCode) ?>]" class="form-control" value="<?= h($row['mandated_remedial_action'] ?? DEF_ACTION) ?>"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="card-footer bg-white py-2 px-3 d-flex justify-content-between align-items-center fd-actions border-top">
                <button type="submit" name="action" value="previous" class="btn btn-sm btn-outline-secondary" <?= $prevForm ? '' : 'disabled' ?>>
                    <i class="bi bi-chevron-left"></i> <?= h($prevForm ?? 'Start') ?>
                </button>
                <div class="d-flex gap-2">
                    <button type="submit" name="action" value="save" class="btn btn-sm btn-outline-primary"><i class="bi bi-save me-1"></i>Save</button>
                    <button type="submit" name="action" value="next" class="btn btn-sm btn-primary" <?= $nextForm ? '' : 'disabled' ?>>
                        Save &amp; Next: <?= h($nextForm ?? 'End') ?> <i class="bi bi-chevron-right"></i>
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
(function () {
    const max = <?= (int)$maxTotal ?>;
    const sels = document.querySelectorAll('.fd-score');
    const actual = document.getElementById('fdActual');
    const pct = document.getElementById('fdPct');
    const bar = document.getElementById('fdBar');

    function refresh() {
        let sum = 0;
        sels.forEach(s => { s.dataset.s = s.value; sum += parseInt(s.value, 10) || 0; });
        const p = max ? Math.round(sum / max * 100) : 0;
        actual.textContent = sum;
        pct.textContent = p;
        bar.style.width = p + '%';
        bar.className = 'progress-bar ' + (p >= 80 ? 'bg-success' : p >= 50 ? 'bg-warning' : 'bg-danger');
    }
    sels.forEach(s => s.addEventListener('change', refresh));
    refresh();
})();
</script>

<?php
if (is_file($ft = __DIR__ . '/../../includes/footer-1.php')) require_once $ft;