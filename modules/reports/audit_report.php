<?php
// ============================================================
// KG CERTIFIED AUDIT FIRM
// PROFESSIONAL DRAFT AUDITOR'S REPORT EDITOR
// With database persistence + explicit Save Draft button
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();

require_once __DIR__ . '/../../config/database.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ------------------------------------------------------------
// FIRM CONFIG
// ------------------------------------------------------------
$firmName    = 'KG Certified Audit Firm';
$firmCity    = 'Addis Ababa, Ethiopia';
$firmLicence = 'Ethiopian Certified Public Accountants';

// ------------------------------------------------------------
// HELPERS
// ------------------------------------------------------------
if (!function_exists('habReportH')) {
    function habReportH($value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('habReportDate')) {
    function habReportDate($value): string {
        if (empty($value)) return 'Not recorded';
        $ts = strtotime((string)$value);
        return $ts !== false ? date('d F Y', $ts) : 'Not recorded';
    }
}

// ------------------------------------------------------------
// CSRF
// ------------------------------------------------------------
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// ------------------------------------------------------------
// LOAD ENGAGEMENTS
// ------------------------------------------------------------
$engagementId = filter_input(INPUT_GET, 'engagement_id', FILTER_VALIDATE_INT);
if (!$engagementId) {
    $engagementId = filter_input(INPUT_POST, 'engagement_id', FILTER_VALIDATE_INT);
}
$engagementId = ($engagementId && $engagementId > 0) ? $engagementId : null;

$engagements  = [];
$report       = null;
$findings     = [];
$risks        = [];
$errorMessage = '';

try {
    $stmt = $conn->query("
        SELECT e.engagement_id, e.engagement_ref, e.engagement_title,
               e.audit_year, e.audit_type, e.start_date, e.end_date,
               e.status, e.reporting_framework, e.fiscal_year_end,
               e.report_issue_date,
               c.client_id, c.company_name, c.contact_person
        FROM audit_engagements e
        INNER JOIN clients c ON c.client_id = e.client_id
        WHERE COALESCE(e.is_deleted, 0) = 0
          AND e.status <> 'Cancelled'
        ORDER BY e.engagement_id DESC
    ");
    $engagements = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($engagementId) {
        $stmt = $conn->prepare("
            SELECT e.engagement_id, e.engagement_ref, e.engagement_title,
                   e.audit_year, e.audit_type, e.start_date, e.end_date,
                   e.status, e.reporting_framework, e.fiscal_year_end,
                   e.report_issue_date,
                   c.client_id, c.company_name, c.contact_person
            FROM audit_engagements e
            INNER JOIN clients c ON c.client_id = e.client_id
            WHERE e.engagement_id = ?
              AND COALESCE(e.is_deleted, 0) = 0
              AND e.status <> 'Cancelled'
            LIMIT 1
        ");
        $stmt->execute([$engagementId]);
        $report = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$report) {
            $errorMessage = 'The selected audit engagement was not found or is no longer available.';
            $engagementId = null;
        }
    }
} catch (PDOException $e) {
    error_log('KG AUDIT REPORT ERROR: ' . $e->getMessage());
    $errorMessage = 'Unable to load audit report information. Please contact the system administrator.';
}

// ------------------------------------------------------------
// POST HANDLER — SAVE DRAFT (must be before any output)
// ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'save_draft') {

    header('Content-Type: application/json');

    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!hash_equals($csrfToken, $submittedToken)) {
        echo json_encode(['ok' => false, 'error' => 'Invalid session. Refresh and retry.']);
        exit;
    }
    if (!$report) {
        echo json_encode(['ok' => false, 'error' => 'No engagement loaded.']);
        exit;
    }

    $sectionsData = json_decode((string)($_POST['sections'] ?? ''), true);
    if (!is_array($sectionsData)) {
        echo json_encode(['ok' => false, 'error' => 'Invalid payload.']);
        exit;
    }

    $allowedSections = [
        'opinion', 'basis', 'kams', 'other', 'mgmt', 'auditor', 'legal',
        'signer_name', 'signer_licence'
    ];

    try {
        // Auto-create the drafts table on first save
        $conn->exec("
            CREATE TABLE IF NOT EXISTS audit_report_drafts (
                draft_id INT AUTO_INCREMENT PRIMARY KEY,
                engagement_id INT NOT NULL,
                section_key VARCHAR(50) NOT NULL,
                section_content MEDIUMTEXT NULL,
                saved_by VARCHAR(150) NULL,
                saved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_eng_section (engagement_id, section_key),
                KEY idx_engagement (engagement_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $currentUserName = '';
        if (function_exists('user')) {
            $u = user();
            $currentUserName = trim((string)($u['name'] ?? ''));
        }
        if ($currentUserName === '') {
            $currentUserName = trim((string)($_SESSION['full_name'] ?? ''));
        }

        $upsert = $conn->prepare("
            INSERT INTO audit_report_drafts
                (engagement_id, section_key, section_content, saved_by, saved_at)
            VALUES (?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                section_content = VALUES(section_content),
                saved_by        = VALUES(saved_by),
                saved_at        = NOW()
        ");

        foreach ($allowedSections as $key) {
            if (!array_key_exists($key, $sectionsData)) continue;
            $content = trim((string)$sectionsData[$key]);
            $upsert->execute([
                (int)$report['engagement_id'],
                $key,
                $content !== '' ? $content : null,
                $currentUserName !== '' ? $currentUserName : null,
            ]);
        }

        echo json_encode([
            'ok'       => true,
            'saved_at' => date('d M Y H:i'),
            'saved_by' => $currentUserName,
        ]);
        exit;

    } catch (PDOException $e) {
        error_log('Report draft save: ' . $e->getMessage());
        echo json_encode(['ok' => false, 'error' => 'Database save failed.']);
        exit;
    }
}

// ------------------------------------------------------------
// LOAD FINDINGS AND RISKS (for auto-suggestion)
// ------------------------------------------------------------
if ($report) {
    try {
        $stmt = $conn->prepare("
            SELECT finding_title, severity, status
            FROM audit_findings
            WHERE engagement_id = ?
            ORDER BY finding_id DESC
        ");
        $stmt->execute([$report['engagement_id']]);
        $findings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Report findings load: ' . $e->getMessage());
    }

    try {
        $stmt = $conn->prepare("
            SELECT risk_code, risk_title, risk_category,
                   inherent_rating, inherent_score,
                   audit_response, planned_procedures
            FROM audit_risk_assessments
            WHERE engagement_id = ?
              AND inherent_rating IN ('Critical', 'High')
            ORDER BY inherent_score DESC
            LIMIT 8
        ");
        $stmt->execute([$report['engagement_id']]);
        $risks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Report risks load: ' . $e->getMessage());
    }
}

// ------------------------------------------------------------
// LOAD EXISTING DRAFTS FROM DATABASE
// ------------------------------------------------------------
$existingDrafts = [];
$draftMeta      = null;

if ($report) {
    try {
        $stmt = $conn->prepare("
            SELECT section_key, section_content
            FROM audit_report_drafts
            WHERE engagement_id = ?
        ");
        $stmt->execute([$report['engagement_id']]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!empty($row['section_content'])) {
                $existingDrafts[$row['section_key']] = (string)$row['section_content'];
            }
        }
    } catch (PDOException $e) {
        // Table may not exist yet — that's fine
    }

    try {
        $stmt = $conn->prepare("
            SELECT MAX(saved_at) AS last_saved, MAX(saved_by) AS saved_by
            FROM audit_report_drafts
            WHERE engagement_id = ?
        ");
        $stmt->execute([$report['engagement_id']]);
        $draftMeta = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // ignore
    }
}

// ------------------------------------------------------------
// SUGGESTED OPINION
// ------------------------------------------------------------
$openCritical = 0;
$openHigh     = 0;
foreach ($findings as $f) {
    if (($f['status'] ?? '') === 'Open' && ($f['severity'] ?? '') === 'Critical') $openCritical++;
    if (($f['status'] ?? '') === 'Open' && ($f['severity'] ?? '') === 'High')     $openHigh++;
}

if ($openCritical > 0) {
    $suggestedOpinion = 'qualified';
} elseif ($openHigh >= 3) {
    $suggestedOpinion = 'qualified';
} else {
    $suggestedOpinion = 'unmodified';
}

$opinionLabel = [
    'unmodified' => 'Unmodified',
    'qualified'  => 'Qualified',
    'adverse'    => 'Adverse',
    'disclaimer' => 'Disclaimer',
][$suggestedOpinion];

$opinionBadgeClass = [
    'unmodified' => 'op-badge-unmodified',
    'qualified'  => 'op-badge-qualified',
    'adverse'    => 'op-badge-adverse',
    'disclaimer' => 'op-badge-disclaimer',
][$suggestedOpinion];

// ------------------------------------------------------------
// SUGGESTED SECTION TEXT
// ------------------------------------------------------------
$yearEnd = 'Not recorded';
if ($report) {
    if (!empty($report['fiscal_year_end'])) {
        $yearEnd = habReportDate($report['fiscal_year_end']);
    } elseif (!empty($report['end_date'])) {
        $yearEnd = habReportDate($report['end_date']);
    } elseif (!empty($report['audit_year'])) {
        $yearEnd = '31 December ' . $report['audit_year'];
    }
}

$framework = $report['reporting_framework'] ?? '';
if ($framework === '') $framework = 'International Financial Reporting Standards (IFRS)';

$companyName = $report['company_name'] ?? 'the Company';

$suggestedOpinionText = match($suggestedOpinion) {
    'unmodified' => "In our opinion, the accompanying financial statements present fairly, in all material respects, the financial position of {$companyName} as at {$yearEnd}, and its financial performance and cash flows for the year then ended in accordance with {$framework} and the requirements of the Ethiopian Commercial Code.",
    'qualified'  => "In our opinion, except for the possible effects of the matter(s) described in the Basis for Qualified Opinion section of our report, the accompanying financial statements present fairly, in all material respects, the financial position of {$companyName} as at {$yearEnd}, and its financial performance and cash flows for the year then ended in accordance with {$framework} and the requirements of the Ethiopian Commercial Code.",
    'adverse'    => "In our opinion, because of the significance of the matter(s) described in the Basis for Adverse Opinion section of our report, the accompanying financial statements do not present fairly, in all material respects, the financial position of {$companyName} as at {$yearEnd}, and its financial performance and cash flows for the year then ended in accordance with {$framework} and the requirements of the Ethiopian Commercial Code.",
    default      => "We do not express an opinion on the accompanying financial statements of {$companyName}. Because of the significance of the matter(s) described in the Basis for Disclaimer of Opinion section of our report, we have not been able to obtain sufficient appropriate audit evidence to provide a basis for an audit opinion on these financial statements.",
};

$suggestedBasisText = "We conducted our audit in accordance with International Standards on Auditing (ISAs). Our responsibilities under those standards are further described in the Auditor's Responsibilities for the Audit of the Financial Statements section of our report. We are independent of the Company in accordance with the International Ethics Standards Board for Accountants' (IESBA) Code of Ethics for Professional Accountants and the ethical requirements of the Ethiopian audit profession, and we have fulfilled our other ethical responsibilities in accordance with these requirements. We believe that the audit evidence we have obtained is sufficient and appropriate to provide a basis for our opinion.";

$kamLines = [];
foreach ($risks as $r) {
    $title = $r['risk_title'] ?? '';
    $resp  = trim((string)($r['audit_response'] ?? ''));
    if ($resp === '') $resp = trim((string)($r['planned_procedures'] ?? ''));
    if ($resp === '') $resp = 'Audit procedures were performed in accordance with the approved audit plan.';

    $kamLines[] = "• " . $title . "\n  Category: " . ($r['risk_category'] ?? 'General')
                . " | Rating: " . ($r['inherent_rating'] ?? 'High')
                . "\n  Audit response: " . $resp;
}
$suggestedKamsText = !empty($kamLines)
    ? "Key audit matters are those matters that, in our professional judgment, were of most significance in our audit of the financial statements of the current period. These matters were addressed in the context of our audit of the financial statements as a whole, and in forming our opinion thereon, and we do not provide a separate opinion on these matters.\n\n" . implode("\n\n", $kamLines)
    : "Key audit matters are those matters that, in our professional judgment, were of most significance in our audit of the financial statements of the current period. These matters were addressed in the context of our audit of the financial statements as a whole, and in forming our opinion thereon, and we do not provide a separate opinion on these matters.\n\nWe have determined that there are no key audit matters to communicate in our report.";

$suggestedMgmtText = "Management is responsible for the preparation and fair presentation of the financial statements in accordance with {$framework} and the requirements of the Ethiopian Commercial Code, and for such internal control as management determines is necessary to enable the preparation of financial statements that are free from material misstatement, whether due to fraud or error.\n\nIn preparing the financial statements, management is responsible for assessing the Company's ability to continue as a going concern, disclosing, as applicable, matters related to going concern and using the going concern basis of accounting unless management either intends to liquidate the Company or to cease operations, or has no realistic alternative but to do so. Those charged with governance are responsible for overseeing the Company's financial reporting process.";

$suggestedAuditorText = "Our objectives are to obtain reasonable assurance about whether the financial statements as a whole are free from material misstatement, whether due to fraud or error, and to issue an auditor's report that includes our opinion. Reasonable assurance is a high level of assurance, but is not a guarantee that an audit conducted in accordance with ISAs will always detect a material misstatement when it exists. Misstatements can arise from fraud or error and are considered material if, individually or in the aggregate, they could reasonably be expected to influence the economic decisions of users taken on the basis of these financial statements.\n\nAs part of an audit in accordance with ISAs, we exercise professional judgment and maintain professional skepticism throughout the audit. We also: identify and assess the risks of material misstatement of the financial statements, whether due to fraud or error, design and perform audit procedures responsive to those risks, and obtain audit evidence that is sufficient and appropriate to provide a basis for our opinion; obtain an understanding of internal control relevant to the audit in order to design audit procedures that are appropriate in the circumstances, but not for the purpose of expressing an opinion on the effectiveness of the Company's internal control; evaluate the appropriateness of accounting policies used and the reasonableness of accounting estimates and related disclosures made by management; and conclude on the appropriateness of management's use of the going concern basis of accounting.";

// ------------------------------------------------------------
// PAGE HEADER
// ------------------------------------------------------------
$pageTitle = 'Independent Auditor\'s Report';
require_once __DIR__ . '/../../includes/header-1.php';

// JSON payload for JS
$existingDraftsForJs = [];
foreach ($existingDrafts as $k => $v) {
    $existingDraftsForJs[$k] = (string)$v;
}
?>

<style>
/* ============================================================
   HAB AUDIT REPORT — scoped modern styling
   ============================================================ */
:root {
    --rp-primary:   #1a3a5c;
    --rp-primary-2: #2c5282;
    --rp-accent:    #0ea5e9;
    --rp-ink:       #0f172a;
    --rp-muted:     #64748b;
    --rp-line:      #e2e8f0;
    --rp-soft:      #f8fafc;
    --rp-radius:    10px;
}
.rp-wrap, .rp-wrap * { box-sizing: border-box; }
.rp-wrap { color: var(--rp-ink); font-size: 13.5px; max-width: 1400px; margin: 0 auto; }

/* Buttons */
.rp-btn {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 6px 12px; border-radius: 8px; font-size: 12.5px;
    font-weight: 600; border: 1px solid var(--rp-line);
    background: #fff; color: var(--rp-ink); cursor: pointer;
    text-decoration: none; transition: all .15s ease; line-height: 1.2;
    position: relative;
}
.rp-btn:hover { background: var(--rp-soft); text-decoration: none; color: var(--rp-ink); }
.rp-btn-primary { background: var(--rp-primary); color: #fff; border-color: var(--rp-primary); }
.rp-btn-primary:hover { background: var(--rp-primary-2); color: #fff; }
.rp-btn-dark { background: #1e293b; color: #fff; border-color: #1e293b; }
.rp-btn-dark:hover { background: #0f172a; color: #fff; }
.rp-btn:disabled { opacity: .65; cursor: wait; }

/* Dirty indicator */
.rp-btn.has-changes::after {
    content: '';
    display: inline-block;
    width: 7px; height: 7px;
    background: #f59e0b;
    border-radius: 50%;
    margin-left: 4px;
    animation: rp-pulse 1.5s infinite;
}
@keyframes rp-pulse {
    0%, 100% { opacity: 1; transform: scale(1); }
    50%      { opacity: .4; transform: scale(.8); }
}

.rp-btn-tiny {
    padding: 3px 8px; font-size: 11px; font-weight: 500;
    border-radius: 6px; border: 1px solid var(--rp-line);
    background: #fff; color: var(--rp-muted); cursor: pointer;
    transition: all .12s ease;
}
.rp-btn-tiny:hover { background: var(--rp-soft); color: var(--rp-ink); }
.rp-btn-tiny.accent { color: #0369a1; border-color: #bfdbfe; background: #eff6ff; }
.rp-btn-tiny.accent:hover { background: #dbeafe; }

/* Alerts */
.rp-alert {
    border-radius: 8px; padding: 8px 12px; margin-bottom: 10px;
    font-size: 12.5px; border: 1px solid;
}
.rp-alert-danger  { background: #fef2f2; color: #991b1b; border-color: #fecaca; }
.rp-alert-info    { background: #eff6ff; color: #1e40af; border-color: #bfdbfe; }

/* Opinion badges */
.op-badge {
    display: inline-block; padding: 3px 10px; border-radius: 999px;
    font-size: 11px; font-weight: 700; letter-spacing: .2px;
}
.op-badge-unmodified { background: #d1fae5; color: #065f46; }
.op-badge-qualified  { background: #fef3c7; color: #92400e; }
.op-badge-adverse    { background: #fee2e2; color: #991b1b; }
.op-badge-disclaimer { background: #e2e8f0; color: #334155; }

/* Letterhead */
.rp-doc-header {
    background: #fff; border: 1px solid var(--rp-line);
    border-left: 4px solid var(--rp-primary);
    border-radius: var(--rp-radius); margin-bottom: 14px; overflow: hidden;
}
.rp-doc-header-top {
    display: grid;
    grid-template-columns: minmax(220px, 1fr) minmax(280px, 1.4fr) minmax(200px, auto);
    gap: 16px; align-items: center;
    padding: 14px 16px; border-bottom: 1px solid var(--rp-line);
}
.rp-doc-brand { display: flex; align-items: center; gap: 10px; }
.rp-doc-logo {
    width: 38px; height: 38px; border-radius: 8px;
    background: linear-gradient(135deg, var(--rp-primary), var(--rp-accent));
    color: #fff; font-weight: 800; font-size: 14px;
    letter-spacing: -.5px;
    display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.rp-doc-firm { font-size: 13.5px; font-weight: 700; color: var(--rp-primary); letter-spacing: -.1px; }
.rp-doc-tagline {
    font-size: 10.5px; color: var(--rp-muted);
    text-transform: uppercase; letter-spacing: .6px; margin-top: 1px;
}
.rp-doc-title { text-align: center; }
.rp-doc-title h1 {
    font-size: 17px; font-weight: 800; margin: 0;
    color: var(--rp-primary); letter-spacing: -.3px;
}
.rp-doc-subtitle { font-size: 11.5px; color: var(--rp-muted); margin-top: 2px; }
.rp-doc-ref { text-align: right; display: flex; flex-direction: column; gap: 3px; font-size: 11px; }
.rp-doc-ref-row { display: flex; justify-content: flex-end; gap: 8px; align-items: center; }
.rp-doc-ref-row span {
    color: var(--rp-muted); text-transform: uppercase; letter-spacing: .5px; font-size: 10px;
}
.rp-doc-ref-row b { color: var(--rp-ink); font-family: ui-monospace, "SF Mono", Menlo, monospace; }

.rp-doc-meta-grid {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    border-bottom: 1px solid var(--rp-line);
}
.rp-doc-meta-item { padding: 8px 14px; border-right: 1px solid var(--rp-line); min-width: 0; }
.rp-doc-meta-item:last-child { border-right: none; }
.rp-doc-meta-item span {
    display: block; font-size: 9.5px; color: var(--rp-muted);
    text-transform: uppercase; letter-spacing: .5px; margin-bottom: 2px;
}
.rp-doc-meta-item b {
    display: block; font-size: 12px; color: var(--rp-ink); font-weight: 600;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.rp-doc-actions {
    display: flex; gap: 6px; flex-wrap: wrap;
    padding: 10px 16px;
    background: linear-gradient(180deg, #fafbfc, #f4f6f9);
    border-top: 1px solid var(--rp-line);
    justify-content: flex-end;
}

/* Cards */
.rp-card {
    background: #fff; border: 1px solid var(--rp-line);
    border-radius: var(--rp-radius); margin-bottom: 12px; overflow: hidden;
}
.rp-card-head {
    display: flex; align-items: center; justify-content: space-between; gap: 10px;
    padding: 9px 14px;
    background: linear-gradient(180deg, #fafbfc, #f4f6f9);
    border-bottom: 1px solid var(--rp-line);
    font-size: 12.5px;
}
.rp-card-head strong { color: var(--rp-primary); display: flex; align-items: center; gap: 8px; }
.rp-card-body { padding: 12px 14px; }
.rp-form-label {
    font-size: 11.5px; font-weight: 600; color: var(--rp-muted);
    text-transform: uppercase; letter-spacing: .3px; margin-bottom: 4px;
}
.rp-form-label .req { color: #dc2626; margin-left: 2px; }
.rp-wrap .form-select {
    font-size: 12.5px; padding: 6px 10px;
    border: 1px solid var(--rp-line); border-radius: 6px;
    color: var(--rp-ink); background: #fff;
    transition: border-color .12s, box-shadow .12s;
}
.rp-wrap .form-select:focus {
    outline: none; border-color: var(--rp-accent);
    box-shadow: 0 0 0 3px rgba(14,165,233,.12);
}

/* Report body */
.rp-report {
    background: #fff;
    border: 1px solid var(--rp-line);
    border-radius: var(--rp-radius);
    padding: 44px 54px;
    font-family: 'Times New Roman', 'Georgia', serif;
    font-size: 13.5px;
    line-height: 1.75;
    color: #1f2937;
    box-shadow: 0 3px 12px rgba(20,45,75,.04);
}
.rp-draft-banner {
    background: #fffbea;
    border: 1px solid #d6b75b;
    border-radius: 6px;
    padding: 9px 14px;
    color: #755b19;
    font-family: -apple-system, 'Segoe UI', sans-serif;
    font-size: 11.5px;
    font-weight: 600;
    text-align: center;
    margin-bottom: 28px;
    letter-spacing: .2px;
}
.rp-draft-banner small {
    display: block; font-weight: 400; font-size: 10.5px;
    margin-top: 2px; color: #9c7d1f;
}
.rp-report h2 {
    text-align: center; font-size: 20px; font-weight: 700;
    letter-spacing: .3px; margin: 0 0 6px; color: var(--rp-primary);
}
.rp-report .rp-addressee { text-align: center; color: #4b5563; font-size: 12px; margin-bottom: 2px; }
.rp-report .rp-addressee-name {
    text-align: center; font-weight: 700; font-size: 14px; margin-bottom: 24px;
}
.rp-report .rp-meta-line {
    display: flex; justify-content: space-between; flex-wrap: wrap; gap: 12px;
    font-size: 12px;
    padding-bottom: 8px;
    border-bottom: 1px solid #d1d5db;
    margin-bottom: 24px;
}
.rp-section { margin-bottom: 22px; }
.rp-section-head {
    display: flex; align-items: center; justify-content: space-between;
    gap: 10px;
    border-bottom: 1px solid #e5e7eb;
    padding-bottom: 4px;
    margin-bottom: 8px;
}
.rp-section-head h5 {
    font-size: 13px; font-weight: 700;
    text-transform: uppercase; letter-spacing: .5px;
    color: var(--rp-primary);
    margin: 0;
    display: flex; align-items: center; gap: 8px;
}
.rp-section-status {
    font-size: 9.5px; font-weight: 700;
    padding: 2px 7px; border-radius: 999px;
    background: #e2e8f0; color: #64748b;
    text-transform: uppercase; letter-spacing: .3px;
}
.rp-section-status.done { background: #d1fae5; color: #065f46; }
.rp-section-tools { display: flex; gap: 4px; }
.rp-editable {
    font-family: 'Times New Roman', 'Georgia', serif;
    font-size: 13.5px;
    line-height: 1.75;
    color: #1f2937;
    min-height: 50px;
    padding: 8px 10px;
    border: 1px solid transparent;
    border-radius: 6px;
    outline: none;
    transition: background .12s, border-color .12s;
    white-space: pre-wrap;
    word-wrap: break-word;
}
.rp-editable:focus {
    background: #fefef9;
    border-color: #e7d489;
    box-shadow: 0 0 0 3px rgba(214,183,91,.15);
}
.rp-editable.is-empty {
    background: #fffdf6;
    border: 1px dashed #e7d489;
    color: #9c7d1f;
    font-style: italic;
    font-family: -apple-system, 'Segoe UI', sans-serif;
    font-size: 12px;
    line-height: 1.55;
}
.rp-editable.is-empty::before {
    content: attr(data-placeholder);
    white-space: pre-wrap;
}
.rp-editable.rp-editable-sig {
    font-family: 'Times New Roman', serif;
    font-style: normal;
    min-height: 22px;
    padding: 0;
    font-size: 12px;
    color: #1f2937;
    border: none;
}
.rp-editable.rp-editable-sig.is-empty::before {
    content: attr(data-placeholder);
    color: #9ca3af;
    font-style: italic;
    font-family: -apple-system, 'Segoe UI', sans-serif;
    font-size: 11.5px;
}

/* Signature */
.rp-sign {
    margin-top: 36px;
    display: flex; justify-content: flex-start;
}
.rp-sign-box { max-width: 420px; }
.rp-sign-box .rp-sign-label {
    font-size: 12px; font-weight: 600; color: #374151; margin-bottom: 10px;
}
.rp-sign-box .rp-sign-firm {
    font-size: 14px; font-weight: 700;
    color: var(--rp-primary); letter-spacing: .3px;
}
.rp-sign-box .rp-sign-line {
    border-top: 1px solid #1f2937;
    margin-top: 44px; padding-top: 8px;
}
.rp-sign-box .rp-sign-meta {
    font-size: 11.5px; color: #4b5563; line-height: 1.6;
    margin-top: 6px;
}
.rp-sign-box .rp-sign-meta strong { color: var(--rp-ink); }

/* Sticky action bar */
.rp-actionbar {
    position: sticky; bottom: 0; z-index: 5;
    display: flex; justify-content: space-between; align-items: center;
    gap: 10px; flex-wrap: wrap;
    padding: 10px 14px; background: #fff;
    border: 1px solid var(--rp-line); border-radius: var(--rp-radius);
    box-shadow: 0 -6px 20px -12px rgba(15, 23, 42, .18);
    margin-bottom: 12px;
}
.rp-actionbar .rp-hint { font-size: 11.5px; color: var(--rp-muted); }
.rp-actionbar .rp-hint b { color: var(--rp-primary); }
.rp-actionbar .rp-save-status {
    color: #059669; font-weight: 600;
}
.rp-actionbar .rp-actions { display: flex; gap: 6px; flex-wrap: wrap; }

/* Document footer */
.rp-doc-footer {
    margin-top: 18px; background: #fff;
    border: 1px solid var(--rp-line);
    border-top: 3px solid var(--rp-primary);
    border-radius: var(--rp-radius); overflow: hidden;
}
.rp-doc-footer-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); }
.rp-doc-footer-col { padding: 12px 14px; border-right: 1px solid var(--rp-line); }
.rp-doc-footer-col:last-child { border-right: none; }
.rp-doc-footer-label {
    font-size: 9.5px; color: var(--rp-muted);
    text-transform: uppercase; letter-spacing: .6px; font-weight: 700; margin-bottom: 6px;
}
.rp-doc-footer-name { font-size: 13px; font-weight: 600; color: var(--rp-ink); min-height: 20px; }
.rp-doc-footer-date { font-size: 11px; color: var(--rp-muted); margin-top: 1px; }
.rp-doc-footer-sign {
    margin-top: 12px; padding-top: 6px;
    border-top: 1px dashed #cbd5e1;
    font-size: 9.5px; color: #94a3b8;
    text-transform: uppercase; letter-spacing: .5px;
}
.rp-doc-footer-bar {
    display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px;
    padding: 8px 14px; background: #f8fafc;
    border-top: 1px solid var(--rp-line);
    font-size: 10.5px; color: var(--rp-muted);
}
.rp-doc-footer-bar b { color: var(--rp-primary); }

/* Toast */
.rp-toast {
    position: fixed;
    bottom: 90px;
    right: 20px;
    background: #065f46;
    color: #fff;
    padding: 12px 18px;
    border-radius: 10px;
    font-size: 12.5px;
    font-weight: 500;
    box-shadow: 0 10px 30px rgba(0,0,0,.2);
    transform: translateY(20px);
    opacity: 0;
    transition: all .3s ease;
    z-index: 9999;
    display: flex;
    align-items: center;
    gap: 8px;
    max-width: 380px;
    font-family: -apple-system, 'Segoe UI', sans-serif;
}
.rp-toast.show { transform: translateY(0); opacity: 1; }
.rp-toast-warning { background: #92400e; }

/* Print */
@media print {
    @page { size: A4 portrait; margin: 20mm 18mm; }
    body { background: #fff !important; }
    body * { visibility: hidden !important; }
    #auditReport, #auditReport * { visibility: visible !important; }
    #auditReport {
        position: absolute; left: 0; top: 0;
        width: 100%;
        border: none !important;
        box-shadow: none !important;
        background: #fff !important;
    }
    .rp-report { padding: 0 !important; border: none !important; box-shadow: none !important; }
    .rp-draft-banner { background: transparent !important; border: none !important; color: #000 !important; padding: 0 !important; margin-bottom: 18px !important; }
    .rp-draft-banner small { color: #444 !important; }
    .rp-editable { background: transparent !important; border: none !important; box-shadow: none !important; padding: 0 !important; }
    .rp-editable.is-empty { background: transparent !important; border: none !important; color: #999 !important; }
    .rp-editable.is-empty::before { color: #999 !important; }
    .rp-section-tools, .no-print, .sidebar, nav, footer,
    .rp-doc-header, .rp-doc-footer, .rp-actionbar,
    .rp-card, .rp-alert, .rp-toast { display: none !important; }
    .rp-report h5 { color: #000 !important; }
    .rp-report h2, .rp-report .rp-addressee-name,
    .rp-sign-box .rp-sign-firm, .rp-sign-box .rp-sign-meta strong { color: #000 !important; }
}

@media (max-width: 991.98px) {
    .rp-doc-header-top { grid-template-columns: 1fr; }
    .rp-doc-title, .rp-doc-ref { text-align: left; }
    .rp-doc-ref-row { justify-content: flex-start; }
    .rp-doc-footer-grid { grid-template-columns: 1fr; }
    .rp-report { padding: 26px 20px; font-size: 13px; }
    .rp-section-head { flex-wrap: wrap; }
    .rp-actionbar { flex-direction: column; align-items: stretch; }
    .rp-actionbar .rp-actions { justify-content: flex-end; }
}
</style>

<div class="rp-wrap">

    <!-- LETTERHEAD -->
    <div class="rp-doc-header no-print">
        <div class="rp-doc-header-top">
            <div class="rp-doc-brand">
                <div class="rp-doc-logo">KG</div>
                <div>
                    <div class="rp-doc-firm"><?= habReportH($firmName) ?></div>
                    <div class="rp-doc-tagline">HAB Audit ERP · Audit Reporting</div>
                </div>
            </div>
            <div class="rp-doc-title">
                <h1>Independent Auditor's Report</h1>
                <div class="rp-doc-subtitle">
                    <?= $report ? habReportH($report['company_name']) : 'Select an engagement to begin' ?>
                </div>
            </div>
            <div class="rp-doc-ref">
                <div class="rp-doc-ref-row">
                    <span>Ref</span>
                    <b><?= $report ? habReportH($report['engagement_ref'] ?: 'ENG' . (int)$report['engagement_id']) : '—' ?></b>
                </div>
                <?php if ($report): ?>
                    <div class="rp-doc-ref-row">
                        <span>Opinion</span>
                        <span class="op-badge <?= habReportH($opinionBadgeClass) ?>">
                            <?= habReportH($opinionLabel) ?>
                        </span>
                    </div>
                    <div class="rp-doc-ref-row">
                        <span>Year</span>
                        <b><?= habReportH($report['audit_year'] ?: '—') ?></b>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($report): ?>
            <div class="rp-doc-meta-grid">
                <div class="rp-doc-meta-item">
                    <span>Client</span>
                    <b><?= habReportH($report['company_name'] ?? '—') ?></b>
                </div>
                <div class="rp-doc-meta-item">
                    <span>Engagement</span>
                    <b><?= habReportH($report['engagement_title'] ?? '—') ?></b>
                </div>
                <div class="rp-doc-meta-item">
                    <span>Audit Year</span>
                    <b><?= habReportH($report['audit_year'] ?? '—') ?></b>
                </div>
                <div class="rp-doc-meta-item">
                    <span>Framework</span>
                    <b><?= habReportH($framework) ?></b>
                </div>
                <div class="rp-doc-meta-item">
                    <span>Findings</span>
                    <b><?= count($findings) ?> recorded<?= $openCritical + $openHigh > 0 ? ' · ' . ($openCritical + $openHigh) . ' open high/critical' : '' ?></b>
                </div>
                <div class="rp-doc-meta-item">
                    <span>KAMs</span>
                    <b><?= count($risks) ?> risks (Critical / High)</b>
                </div>
            </div>
        <?php endif; ?>

        <div class="rp-doc-actions">
            <?php if ($report): ?>
                <button type="button" id="rpSaveDraftTop" class="rp-btn rp-btn-primary">
                    <i class="bi bi-cloud-check"></i> Save Draft
                </button>
                <button type="button" class="rp-btn" onclick="window.print()">
                    <i class="bi bi-printer"></i> Print Draft
                </button>
                <a href="audit_report.php" class="rp-btn">
                    <i class="bi bi-arrow-counterclockwise"></i> New
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- ERROR -->
    <?php if ($errorMessage): ?>
        <div class="rp-alert rp-alert-danger no-print">
            <i class="bi bi-exclamation-triangle"></i> <?= habReportH($errorMessage) ?>
        </div>
    <?php endif; ?>

    <!-- SELECTOR -->
    <?php if (!$report): ?>
        <div class="rp-card no-print">
            <div class="rp-card-head">
                <strong><i class="bi bi-briefcase"></i> Select Audit Engagement</strong>
            </div>
            <div class="rp-card-body">
                <p class="text-muted mb-3" style="font-size:12.5px;">
                    Choose an audit engagement to prepare the Independent Auditor's Report draft.
                    The draft is auto-populated with live findings and risk-register data.
                </p>
                <?php if ($engagements): ?>
                    <form method="GET" action="audit_report.php" class="row g-2 align-items-end">
                        <div class="col-md-9">
                            <label class="rp-form-label">Engagement<span class="req">*</span></label>
                            <select name="engagement_id" class="form-select" required>
                                <option value="">— Select Client &amp; Engagement —</option>
                                <?php foreach ($engagements as $item): ?>
                                    <option value="<?= (int)$item['engagement_id'] ?>">
                                        <?= habReportH($item['company_name']) ?>
                                        — <?= habReportH($item['engagement_title']) ?>
                                        (<?= habReportH($item['audit_year'] ?: 'Year not recorded') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="rp-btn rp-btn-primary w-100">
                                <i class="bi bi-file-earmark-text"></i> Prepare Draft
                            </button>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="rp-alert rp-alert-info mb-0">
                        No active engagements found. Create an engagement first.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>

        <!-- REPORT PREVIEW -->
        <div id="auditReport" class="rp-report">

            <div class="rp-draft-banner">
                DRAFT AUDITOR'S REPORT — NOT APPROVED FOR ISSUE
                <small>Highlighted sections require professional review and completion before signing.</small>
            </div>

            <h2>INDEPENDENT AUDITOR'S REPORT</h2>
            <div class="rp-addressee">To the Management and Shareholders of</div>
            <div class="rp-addressee-name"><?= habReportH($report['company_name']) ?></div>

            <div class="rp-meta-line">
                <div><strong>Engagement Ref:</strong> <?= habReportH($report['engagement_ref'] ?: '—') ?></div>
                <div><strong>Audit Year:</strong> <?= habReportH($report['audit_year'] ?: '—') ?></div>
                <div><strong>Year End:</strong> <?= habReportH($yearEnd) ?></div>
                <div><strong>Issue Date:</strong> <?= habReportH(habReportDate($report['report_issue_date'] ?? '')) ?></div>
            </div>

            <!-- OPINION -->
            <div class="rp-section">
                <div class="rp-section-head">
                    <h5>Opinion <span class="rp-section-status" data-status-for="opinion">Empty</span></h5>
                    <div class="rp-section-tools">
                        <button type="button" class="rp-btn-tiny accent" data-action="suggest" data-section="opinion">Use suggested</button>
                        <button type="button" class="rp-btn-tiny" data-action="reset" data-section="opinion">Reset</button>
                    </div>
                </div>
                <div contenteditable="true"
                     class="rp-editable is-empty"
                     data-section="opinion"
                     data-placeholder="Complete this section after evaluating the financial statements. State the applicable opinion (unmodified, qualified, adverse or disclaimer) supported by the audit evidence obtained."></div>
            </div>

            <!-- BASIS -->
            <div class="rp-section">
                <div class="rp-section-head">
                    <h5>Basis for Opinion <span class="rp-section-status" data-status-for="basis">Empty</span></h5>
                    <div class="rp-section-tools">
                        <button type="button" class="rp-btn-tiny accent" data-action="suggest" data-section="basis">Use suggested</button>
                        <button type="button" class="rp-btn-tiny" data-action="reset" data-section="basis">Reset</button>
                    </div>
                </div>
                <div contenteditable="true"
                     class="rp-editable is-empty"
                     data-section="basis"
                     data-placeholder="Document the applicable auditing standards, independence and ethical compliance, and the basis supporting the opinion. Confirm that sufficient appropriate audit evidence has been obtained."></div>
            </div>

            <!-- KAMs -->
            <div class="rp-section">
                <div class="rp-section-head">
                    <h5>Key Audit Matters (Where Applicable) <span class="rp-section-status" data-status-for="kams">Empty</span></h5>
                    <div class="rp-section-tools">
                        <button type="button" class="rp-btn-tiny accent" data-action="suggest" data-section="kams">Pull from risk register</button>
                        <button type="button" class="rp-btn-tiny" data-action="reset" data-section="kams">Reset</button>
                    </div>
                </div>
                <div contenteditable="true"
                     class="rp-editable is-empty"
                     data-section="kams"
                     data-placeholder="Include only where required by the applicable framework or when the auditor determines KAM reporting is appropriate. Insert each matter and explain how it was addressed."></div>
            </div>

            <!-- OTHER INFO -->
            <div class="rp-section">
                <div class="rp-section-head">
                    <h5>Other Information (Where Applicable) <span class="rp-section-status" data-status-for="other">Empty</span></h5>
                    <div class="rp-section-tools">
                        <button type="button" class="rp-btn-tiny" data-action="reset" data-section="other">Reset</button>
                    </div>
                </div>
                <div contenteditable="true"
                     class="rp-editable is-empty"
                     data-section="other"
                     data-placeholder="Complete this section where applicable. Identify the other information, explain management's responsibility and describe the auditor's responsibilities and conclusions."></div>
            </div>

            <!-- MANAGEMENT -->
            <div class="rp-section">
                <div class="rp-section-head">
                    <h5>Responsibilities of Management and Those Charged with Governance <span class="rp-section-status" data-status-for="mgmt">Empty</span></h5>
                    <div class="rp-section-tools">
                        <button type="button" class="rp-btn-tiny accent" data-action="suggest" data-section="mgmt">Use suggested</button>
                        <button type="button" class="rp-btn-tiny" data-action="reset" data-section="mgmt">Reset</button>
                    </div>
                </div>
                <div contenteditable="true"
                     class="rp-editable is-empty"
                     data-section="mgmt"
                     data-placeholder="Describe management's responsibilities for preparing and fairly presenting the financial statements, maintaining internal control, and assessing going concern."></div>
            </div>

            <!-- AUDITOR -->
            <div class="rp-section">
                <div class="rp-section-head">
                    <h5>Auditor's Responsibilities for the Audit of the Financial Statements <span class="rp-section-status" data-status-for="auditor">Empty</span></h5>
                    <div class="rp-section-tools">
                        <button type="button" class="rp-btn-tiny accent" data-action="suggest" data-section="auditor">Use suggested</button>
                        <button type="button" class="rp-btn-tiny" data-action="reset" data-section="auditor">Reset</button>
                    </div>
                </div>
                <div contenteditable="true"
                     class="rp-editable is-empty"
                     data-section="auditor"
                     data-placeholder="Describe the auditor's responsibilities under ISAs, including risk assessment, internal control, accounting estimates, going concern and communication with those charged with governance."></div>
            </div>

            <!-- LEGAL -->
            <div class="rp-section">
                <div class="rp-section-head">
                    <h5>Report on Other Legal and Regulatory Requirements <span class="rp-section-status" data-status-for="legal">Empty</span></h5>
                    <div class="rp-section-tools">
                        <button type="button" class="rp-btn-tiny" data-action="reset" data-section="legal">Reset</button>
                    </div>
                </div>
                <div contenteditable="true"
                     class="rp-editable is-empty"
                     data-section="legal"
                     data-placeholder="Complete only where additional reporting is required by Ethiopian laws, regulations or professional requirements. Identify the requirement and report the actual conclusion."></div>
            </div>

            <!-- SIGNATURE -->
            <div class="rp-sign">
                <div class="rp-sign-box">
                    <div class="rp-sign-label">For and on behalf of:</div>
                    <div class="rp-sign-firm"><?= habReportH(strtoupper($firmName)) ?></div>

                    <div class="rp-sign-line">
                        <div contenteditable="true"
                             class="rp-editable rp-editable-sig is-empty"
                             data-section="signer_name"
                             data-placeholder="Name of Engagement Partner / Signing Auditor"></div>
                        <div contenteditable="true"
                             class="rp-editable rp-editable-sig is-empty"
                             data-section="signer_licence"
                             data-placeholder="Professional Registration / Licence Number"></div>
                    </div>

                    <div class="rp-sign-meta">
                        <strong>Place of Signature:</strong> <?= habReportH($firmCity) ?><br>
                        <strong>Date:</strong> <?= habReportH(habReportDate($report['report_issue_date'] ?? '')) ?>
                    </div>
                </div>
            </div>

        </div>

        <!-- STICKY ACTION BAR -->
        <div class="rp-actionbar no-print">
            <span class="rp-hint" id="rpProgressHint">
                <i class="bi bi-info-circle"></i>
                <b id="rpSectionCount">0 / 7</b> sections complete
                <span id="rpSaveHint" style="margin-left:6px;color:var(--rp-muted);">
                    <?php if ($draftMeta && !empty($draftMeta['last_saved'])): ?>
                        · Last saved <?= habReportH(habReportDate($draftMeta['last_saved'])) ?>
                        <?= !empty($draftMeta['saved_by']) ? 'by ' . habReportH($draftMeta['saved_by']) : '' ?>
                    <?php else: ?>
                        · Auto-saved locally
                    <?php endif; ?>
                </span>
            </span>
            <div class="rp-actions">
                <button type="button" id="rpSaveDraft" class="rp-btn rp-btn-primary">
                    <i class="bi bi-cloud-check"></i> Save Draft
                </button>
                <button type="button" id="rpResetAll" class="rp-btn">
                    <i class="bi bi-arrow-counterclockwise"></i> Reset All
                </button>
                <button type="button" id="rpPrint" class="rp-btn rp-btn-dark">
                    <i class="bi bi-printer"></i> Print Draft
                </button>
            </div>
        </div>

        <!-- DOCUMENT FOOTER -->
        <div class="rp-doc-footer no-print">
            <div class="rp-doc-footer-grid">
                <div class="rp-doc-footer-col">
                    <div class="rp-doc-footer-label">Prepared by</div>
                    <div class="rp-doc-footer-name" id="footSignerName">Pending</div>
                    <div class="rp-doc-footer-date">—</div>
                    <div class="rp-doc-footer-sign">Signature / Date</div>
                </div>
                <div class="rp-doc-footer-col">
                    <div class="rp-doc-footer-label">Reviewed by</div>
                    <div class="rp-doc-footer-name">Pending</div>
                    <div class="rp-doc-footer-date">—</div>
                    <div class="rp-doc-footer-sign">Signature / Date</div>
                </div>
                <div class="rp-doc-footer-col">
                    <div class="rp-doc-footer-label">Approved by</div>
                    <div class="rp-doc-footer-name">Pending</div>
                    <div class="rp-doc-footer-date">—</div>
                    <div class="rp-doc-footer-sign">Signature / Date</div>
                </div>
            </div>
            <div class="rp-doc-footer-bar">
                <span>
                    <b>HAB Audit ERP</b> ·
                    <?= habReportH($report['company_name']) ?> ·
                    <?= habReportH($report['engagement_ref'] ?: 'ENG' . (int)$report['engagement_id']) ?>
                </span>
                <span>Confidential — for the addressee only</span>
            </div>
        </div>

    <?php endif; ?>

</div>

<script>
(function () {
    'use strict';

    const report = document.getElementById('auditReport');
    if (!report) return;

    const STORE_PREFIX = 'audit_report_draft_<?= (int)($report['engagement_id'] ?? 0) ?>_';
    const SUGGESTED = {
        opinion: <?= json_encode($suggestedOpinionText, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,
        basis:   <?= json_encode($suggestedBasisText,   JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,
        kams:    <?= json_encode($suggestedKamsText,    JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,
        mgmt:    <?= json_encode($suggestedMgmtText,    JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,
        auditor: <?= json_encode($suggestedAuditorText, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,
    };
    const INITIAL_DRAFTS = <?= json_encode($existingDraftsForJs, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
    const CSRF_TOKEN = <?= json_encode($csrfToken, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
    const ENGAGEMENT_ID = <?= (int)($report['engagement_id'] ?? 0) ?>;
    const SECTION_KEYS = ['opinion','basis','kams','other','mgmt','auditor','legal'];
    const ALL_KEYS = SECTION_KEYS.concat(['signer_name','signer_licence']);

    let isDirty = false;

    function allEditables() {
        return report.querySelectorAll('.rp-editable[data-section]');
    }

    function refreshEmptyState(el) {
        const txt = (el.textContent || '').replace(/\u00a0/g, ' ').trim();
        el.classList.toggle('is-empty', txt === '');
        el.setAttribute('aria-label', el.dataset.placeholder || el.dataset.section || '');
    }

    function refreshProgress() {
        let done = 0;
        SECTION_KEYS.forEach(k => {
            const el = report.querySelector('.rp-editable[data-section="' + k + '"]');
            const badge = report.querySelector('.rp-section-status[data-status-for="' + k + '"]');
            if (!el) return;
            const filled = (el.textContent || '').trim() !== '';
            if (badge) {
                badge.textContent = filled ? '✓ Done' : 'Empty';
                badge.classList.toggle('done', filled);
            }
            if (filled) done++;
        });
        const counter = document.getElementById('rpSectionCount');
        if (counter) counter.textContent = done + ' / ' + SECTION_KEYS.length;
    }

    function saveToStore(section, value) {
        try { localStorage.setItem(STORE_PREFIX + section, value); }
        catch (e) { /* quota exceeded — silently skip */ }
    }
    function loadFromStore(section) {
        try { return localStorage.getItem(STORE_PREFIX + section); }
        catch (e) { return null; }
    }

    function markDirty() {
        if (isDirty) return;
        isDirty = true;
        document.querySelectorAll('#rpSaveDraft, #rpSaveDraftTop').forEach(btn => {
            btn.classList.add('has-changes');
        });
        const hint = document.getElementById('rpSaveHint');
        if (hint) {
            hint.innerHTML = '<span style="color:#d97706;font-weight:600;">· Unsaved changes</span>';
        }
    }

    function markClean(savedAt, savedBy) {
        isDirty = false;
        document.querySelectorAll('#rpSaveDraft, #rpSaveDraftTop').forEach(btn => {
            btn.classList.remove('has-changes');
        });
        const hint = document.getElementById('rpSaveHint');
        if (hint) {
            let text = '· Saved';
            if (savedAt) text += ' ' + savedAt;
            if (savedBy) text += ' by ' + savedBy;
            hint.innerHTML = '<span class="rp-save-status">' + text + '</span>';
        }
    }

    function showToast(msg, type) {
        const t = document.createElement('div');
        t.className = 'rp-toast' + (type === 'warning' ? ' rp-toast-warning' : '');
        t.innerHTML = '<i class="bi bi-' + (type === 'warning' ? 'exclamation-triangle' : 'check-circle') + '"></i> '
                    + msg;
        document.body.appendChild(t);
        requestAnimationFrame(() => t.classList.add('show'));
        setTimeout(() => {
            t.classList.remove('show');
            setTimeout(() => t.remove(), 300);
        }, 3200);
    }

    // ---------------------------------------------------------
    // INITIALISE: restore from localStorage OR DB
    // ---------------------------------------------------------
    allEditables().forEach(el => {
        const section = el.dataset.section;
        const local = loadFromStore(section);
        const dbVal = INITIAL_DRAFTS[section] || '';

        if (local !== null && local.trim() !== '') {
            el.textContent = local;
        } else if (dbVal.trim() !== '') {
            el.textContent = dbVal;
            saveToStore(section, dbVal); // sync DB → local
        } else {
            el.textContent = '';
        }
        refreshEmptyState(el);

        el.addEventListener('input', () => {
            refreshEmptyState(el);
            refreshProgress();
            markDirty();
            // Always keep localStorage current
            saveToStore(section, el.textContent);
        });

        el.addEventListener('blur', () => {
            saveToStore(section, el.textContent);
        });

        el.addEventListener('paste', (ev) => {
            ev.preventDefault();
            const text = (ev.clipboardData || window.clipboardData).getData('text/plain');
            document.execCommand('insertText', false, text);
        });
    });

    refreshProgress();

    // ---------------------------------------------------------
    // SECTION TOOLS — suggest / reset
    // ---------------------------------------------------------
    report.addEventListener('click', (ev) => {
        const btn = ev.target.closest('.rp-btn-tiny');
        if (!btn) return;
        const action  = btn.dataset.action;
        const section = btn.dataset.section;
        const el = report.querySelector('.rp-editable[data-section="' + section + '"]');
        if (!el) return;

        if (action === 'suggest') {
            if (el.textContent.trim() !== '' &&
                !confirm('Replace the current content of this section with the suggested text?')) {
                return;
            }
            const suggestion = SUGGESTED[section] || '';
            if (!suggestion) {
                alert('No suggested text is available for this section.');
                return;
            }
            el.textContent = suggestion;
            saveToStore(section, suggestion);
            markDirty();
        } else if (action === 'reset') {
            if (!confirm('Clear the content of this section?')) return;
            el.textContent = '';
            saveToStore(section, '');
            markDirty();
        }

        refreshEmptyState(el);
        refreshProgress();
    });

    // ---------------------------------------------------------
    // SAVE DRAFT — POST to database
    // ---------------------------------------------------------
    async function saveDraftNow() {
        const btn = document.getElementById('rpSaveDraft') || document.getElementById('rpSaveDraftTop');
        const origHTML = btn ? btn.innerHTML : '';

        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Saving…';
        }

        // Collect all editables
        const sections = {};
        allEditables().forEach(el => {
            sections[el.dataset.section] = (el.textContent || '').trim();
            saveToStore(el.dataset.section, sections[el.dataset.section]);
        });

        try {
            const fd = new FormData();
            fd.append('action', 'save_draft');
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('engagement_id', String(ENGAGEMENT_ID));
            fd.append('sections', JSON.stringify(sections));

            const res  = await fetch(window.location.href, { method: 'POST', body: fd });
            const data = await res.json();

            if (data && data.ok) {
                markClean(data.saved_at || '', data.saved_by || '');
                showToast('Draft saved to database' + (data.saved_at ? ' at ' + data.saved_at : ''));
            } else {
                markClean(new Date().toLocaleString());
                showToast('Saved locally — database save failed', 'warning');
            }
        } catch (err) {
            // Offline / network — still saved to localStorage
            markClean(new Date().toLocaleString());
            showToast('Saved locally — network unavailable', 'warning');
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = origHTML;
            }
        }
    }

    const saveBtnTop = document.getElementById('rpSaveDraftTop');
    const saveBtn    = document.getElementById('rpSaveDraft');
    if (saveBtnTop) saveBtnTop.addEventListener('click', saveDraftNow);
    if (saveBtn)    saveBtn.addEventListener('click', saveDraftNow);

    // Cmd+S / Ctrl+S shortcut
    document.addEventListener('keydown', (ev) => {
        if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 's') {
            ev.preventDefault();
            saveDraftNow();
        }
    });

    // ---------------------------------------------------------
    // RESET ALL
    // ---------------------------------------------------------
    const resetAll = document.getElementById('rpResetAll');
    if (resetAll) {
        resetAll.addEventListener('click', () => {
            if (!confirm('Clear ALL sections and start again? This cannot be undone.')) return;
            allEditables().forEach(el => {
                el.textContent = '';
                saveToStore(el.dataset.section, '');
                refreshEmptyState(el);
            });
            refreshProgress();
            markDirty();
        });
    }

    // ---------------------------------------------------------
    // PRINT
    // ---------------------------------------------------------
    const printBtn = document.getElementById('rpPrint');
    if (printBtn) {
        printBtn.addEventListener('click', () => {
            let filled = 0;
            SECTION_KEYS.forEach(k => {
                const el = report.querySelector('.rp-editable[data-section="' + k + '"]');
                if (el && (el.textContent || '').trim() !== '') filled++;
            });
            if (filled < SECTION_KEYS.length) {
                if (!confirm('Some sections are still empty. Print anyway as a draft?')) return;
            }
            window.print();
        });
    }

    // Live footer: show signer name as it's typed
    const signerNameEl = report.querySelector('.rp-editable[data-section="signer_name"]');
    const footName = document.getElementById('footSignerName');
    if (signerNameEl && footName) {
        const sync = () => {
            const v = (signerNameEl.textContent || '').trim();
            footName.textContent = v !== '' ? v : 'Pending';
        };
        signerNameEl.addEventListener('input', sync);
        sync();
    }

    // Warn if navigating away with unsaved changes
    window.addEventListener('beforeunload', (ev) => {
        if (isDirty) {
            ev.preventDefault();
            ev.returnValue = '';
        }
    });
})();
</script>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>