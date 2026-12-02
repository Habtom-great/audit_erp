<?php
declare(strict_types=1);

/**
 * ============================================================
 * HAB IT Solutions (c) 2026
 * File: modules/engagements/engagement_letter.php
 * Purpose: Generate, print (A4/PDF), and download (.doc)
 *          ISA 210 / ISQM 1 client engagement letters for
 *          audit, assurance, and professional engagements.
 * ============================================================
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_login();

if (!isset($conn) && isset($pdo)) {
    $conn = $pdo;
}
if (!($conn instanceof PDO)) {
    http_response_code(500);
    exit('Database connection not initialized.');
}
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function hab_el_e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function hab_el_has_table(PDO $db, string $tableName): bool
{
    try {
        $stmt = $db->prepare('SHOW TABLES LIKE ?');
        $stmt->execute([$tableName]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('KG Certified Audit Firm table check error (' . $tableName . '): ' . $e->getMessage());
        return false;
    }
}

/**
 * @return array<string, string> lowercase_col => actual_col_name
 */
function hab_el_get_columns(PDO $db, string $tableName): array
{
    $cols = [];
    try {
        $stmt = $db->query("SHOW COLUMNS FROM `{$tableName}`");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!empty($row['Field'])) {
                $actual = (string)$row['Field'];
                $cols[strtolower($actual)] = $actual;
            }
        }
    } catch (Throwable $e) {
        error_log('KG Certified Audit Firm column check error (' . $tableName . '): ' . $e->getMessage());
    }
    return $cols;
}

function hab_el_pick_col(array $cols, array $candidates): ?string
{
    foreach ($candidates as $cand) {
        $key = strtolower($cand);
        if (isset($cols[$key])) {
            return $cols[$key];
        }
    }
    return null;
}

$engagementId = (int)(filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_GET, 'engagement_id', FILTER_VALIDATE_INT)
    ?: 0);

if ($engagementId < 1) {
    header('Location: engagements.php', true, 302);
    exit;
}

$engagement = null;
$clientData = [];
$partnerName = '';
$teamLeaderName = '';
$activeStaffNames = [];

try {
    $stmt = $conn->prepare('SELECT * FROM `audit_engagements` WHERE `engagement_id` = ? LIMIT 1');
    $stmt->execute([$engagementId]);
    $engagement = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$engagement || (!empty($engagement['is_deleted']) && (int)$engagement['is_deleted'] === 1)) {
        http_response_code(404);
        exit('Engagement not found.');
    }

    if (!empty($engagement['client_id']) && hab_el_has_table($conn, 'clients')) {
        $cCols = hab_el_get_columns($conn, 'clients');
        $cIdCol = hab_el_pick_col($cCols, ['client_id', 'id']) ?? 'client_id';
        $cStmt = $conn->prepare("SELECT * FROM `clients` WHERE `{$cIdCol}` = ? LIMIT 1");
        $cStmt->execute([(int)$engagement['client_id']]);
        $clientData = $cStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    $userLookup = [];
    if (hab_el_has_table($conn, 'users')) {
        $uCols = hab_el_get_columns($conn, 'users');
        $uIdCol = hab_el_pick_col($uCols, ['user_id', 'id']) ?? 'user_id';
        $uFullCol = hab_el_pick_col($uCols, ['full_name', 'name']);
        $uFirstCol = hab_el_pick_col($uCols, ['first_name', 'fname']);
        $uLastCol = hab_el_pick_col($uCols, ['last_name', 'lname']);
        $uStatusCol = hab_el_pick_col($uCols, ['status']);

        foreach ($conn->query("SELECT * FROM `users`")->fetchAll(PDO::FETCH_ASSOC) as $uRow) {
            $uid = (int)($uRow[$uIdCol] ?? 0);
            if ($uid > 0) {
                $nm = $uFullCol ? trim((string)($uRow[$uFullCol] ?? '')) : '';
                if ($nm === '') {
                    $nm = trim((string)($uFirstCol ? ($uRow[$uFirstCol] ?? '') : '') . ' ' . (string)($uLastCol ? ($uRow[$uLastCol] ?? '') : ''));
                }
                $displayName = $nm !== '' ? $nm : ('User #' . $uid);
                $userLookup[$uid] = $displayName;

                $isActive = !$uStatusCol || strcasecmp(trim((string)($uRow[$uStatusCol] ?? '')), 'Active') === 0;
                if ($isActive && !in_array($displayName, $activeStaffNames, true)) {
                    $activeStaffNames[] = $displayName;
                }
            }
        }
    }

    if (!empty($engagement['engagement_partner_id']) && isset($userLookup[(int)$engagement['engagement_partner_id']])) {
        $partnerName = $userLookup[(int)$engagement['engagement_partner_id']];
    }

    if (hab_el_has_table($conn, 'engagement_team')) {
        $tCols = hab_el_get_columns($conn, 'engagement_team');
        $tEngCol = hab_el_pick_col($tCols, ['engagement_id']);
        $tUserCol = hab_el_pick_col($tCols, ['user_id', 'staff_id']);
        $tLeadCol = hab_el_pick_col($tCols, ['is_team_leader', 'team_leader', 'is_lead']);
        $tRoleCol = hab_el_pick_col($tCols, ['team_role', 'engagement_role', 'role']);
        if ($tEngCol) {
            $tStmt = $conn->prepare("SELECT * FROM `engagement_team` WHERE `{$tEngCol}` = ?");
            $tStmt->execute([$engagementId]);
            foreach ($tStmt->fetchAll(PDO::FETCH_ASSOC) as $tr) {
                $uid = (int)($tUserCol ? ($tr[$tUserCol] ?? 0) : 0);
                $roleStr = (string)($tRoleCol ? ($tr[$tRoleCol] ?? '') : '');
                $isLdr = ($tLeadCol && !empty($tr[$tLeadCol])) || (stripos($roleStr, 'Leader') !== false);
                if ($isLdr && $teamLeaderName === '' && isset($userLookup[$uid])) {
                    $teamLeaderName = $userLookup[$uid];
                }
            }
        }
    }
} catch (Throwable $e) {
    error_log('KG Certified Audit Firm engagement_letter error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to prepare engagement letter.');
}

$defaultPartner = 'Kibrom Gebregziabher';
if ($partnerName === '') {
    $partnerName = $defaultPartner;
}
if (!in_array($defaultPartner, $activeStaffNames, true)) {
    array_unshift($activeStaffNames, $defaultPartner);
}
if ($partnerName !== '' && !in_array($partnerName, $activeStaffNames, true)) {
    array_unshift($activeStaffNames, $partnerName);
}

$cCols = $clientData ? array_change_key_case($clientData, CASE_LOWER) : [];
$clientName = trim((string)($cCols['company_name'] ?? $cCols['client_name'] ?? $cCols['name'] ?? '')) ?: 'Client Entity';
$clientAddress = trim((string)($cCols['address'] ?? $cCols['street_address'] ?? $cCols['city'] ?? 'Addis Ababa, Ethiopia'));
$clientContact = trim((string)($cCols['contact_person'] ?? $cCols['managing_director'] ?? $cCols['general_manager'] ?? 'The Board of Directors and Management'));
$clientEmail = trim((string)($cCols['email'] ?? ''));

$refCode = !empty($engagement['engagement_ref'])
    ? (string)$engagement['engagement_ref']
    : ('ENG-' . (int)($engagement['audit_year'] ?: date('Y')) . '-' . str_pad((string)$engagementId, 6, '0', STR_PAD_LEFT));

$letterDate = trim((string)($_GET['letter_date'] ?? '')) ?: date('F j, Y');
$selectedPartner = trim((string)($_GET['partner_name'] ?? '')) ?: $partnerName;
$personInCharge = trim((string)($_GET['person_in_charge'] ?? ''));
if ($personInCharge === '') {
    $personInCharge = $teamLeaderName !== '' ? $teamLeaderName : $selectedPartner;
}
$feeNote = trim((string)($_GET['fee_note'] ?? 'As agreed in the fee schedule prior to commencement of fieldwork, exclusive of applicable taxes and out-of-pocket expenses.'));

$isAudit = strtolower(trim((string)($engagement['service_category'] ?? 'audit'))) !== 'other';
$framework = trim((string)($engagement['reporting_framework'] ?? 'IFRS for SMEs')) ?: 'IFRS for SMEs';
$auditYear = trim((string)($engagement['audit_year'] ?: date('Y')));
$fiscalYearEnd = trim((string)($engagement['fiscal_year_end'] ?? ''));
$startDate = trim((string)($engagement['start_date'] ?? ''));
$endDate = trim((string)($engagement['end_date'] ?? ''));
$titleText = trim((string)($engagement['engagement_title'] ?? 'Audit & Assurance Engagement'));
$auditTypeText = trim((string)($engagement['audit_type'] ?? 'External Financial Statement Audit'));

$baseQueryParams = [
    'id'               => $engagementId,
    'letter_date'      => $letterDate,
    'partner_name'     => $selectedPartner,
    'person_in_charge' => $personInCharge,
    'fee_note'         => $feeNote,
];
$docDownloadUrl = 'engagement_letter.php?' . http_build_query($baseQueryParams + ['download' => 'doc']);

ob_start();
?>
<div id="engagementLetterSheet" class="el-paper">
    <div class="el-header">
        <div>
            <div class="el-firm">KG Certified Audit Firm</div>
            <div class="el-firm-sub">Smarter Auditing. Stronger Assurance. · Addis Ababa, Ethiopia</div>
        </div>
        <div class="el-meta-right">
            <div><strong>Ref:</strong> <?= hab_el_e($refCode) ?></div>
            <div><strong>Date:</strong> <?= hab_el_e($letterDate) ?></div>
        </div>
    </div>

    <div class="el-recipient">
        <div><strong><?= hab_el_e($clientContact) ?></strong></div>
        <div><?= hab_el_e($clientName) ?></div>
        <div><?= hab_el_e($clientAddress) ?></div>
        <?php if ($clientEmail !== ''): ?>
            <div><?= hab_el_e($clientEmail) ?></div>
        <?php endif; ?>
    </div>

    <div class="el-subject">
        <strong>SUBJECT: ENGAGEMENT LETTER — <?= hab_el_e(strtoupper($titleText)) ?> (<?= hab_el_e($auditYear) ?>)</strong>
    </div>

    <p>Dear <?= hab_el_e($clientContact) ?>,</p>

    <?php if ($isAudit): ?>
        <p>
            You have requested that we perform a <strong><?= hab_el_e($auditTypeText) ?></strong> for
            <strong><?= hab_el_e($clientName) ?></strong> for the period/year ended
            <strong><?= hab_el_e($fiscalYearEnd !== '' ? $fiscalYearEnd : $auditYear) ?></strong>, in accordance with
            <strong><?= hab_el_e($framework) ?></strong>. We are pleased to confirm our acceptance and our understanding
            of this engagement by means of this engagement letter.
        </p>

        <h6 class="el-sec">1. Objective and Scope of the Engagement</h6>
        <p>
            Our objective is to obtain reasonable assurance about whether the financial statements as a whole are free
            from material misstatement, whether due to fraud or error, and to issue an independent auditor's report that
            includes our opinion. Our engagement will be conducted in accordance with International Standards on Auditing
            (ISAs) and our firm's system of quality management under ISQM 1.
        </p>

        <h6 class="el-sec">2. Responsibilities of Management and Those Charged with Governance</h6>
        <p>
            Our audit will be conducted on the basis that management and, where appropriate, those charged with governance
            acknowledge and understand that they have responsibility for:
        </p>
        <ul class="el-list">
            <li>Preparing and fairly presenting the financial statements in accordance with <?= hab_el_e($framework) ?>.</li>
            <li>Designing, implementing, and maintaining internal control relevant to the preparation of financial statements free from material misstatement.</li>
            <li>Providing unrestricted access to all records, documentation, information, and personnel relevant to the engagement, as well as timely written representations (ISA 580).</li>
        </ul>
    <?php else: ?>
        <p>
            We confirm our understanding of the terms and scope of our <strong><?= hab_el_e($auditTypeText) ?></strong>
            (<em><?= hab_el_e($titleText) ?></em>) for <strong><?= hab_el_e($clientName) ?></strong> for period/year
            <strong><?= hab_el_e($auditYear) ?></strong>.
        </p>

        <h6 class="el-sec">1. Scope and Deliverables</h6>
        <p>
            We will perform the agreed professional procedures and advisory work tailored to your instructions and
            deliver our report or work product in accordance with applicable professional standards and your governance
            requirements.
        </p>

        <h6 class="el-sec">2. Client Responsibilities</h6>
        <p>
            Client management remains responsible for underlying business decisions, accuracy of source data provided to
            our team, and timely availability of requested records and approvals.
        </p>
    <?php endif; ?>

    <h6 class="el-sec">3. Engagement Leadership, Schedule &amp; Quality (ISQM 1 / ISA 220)</h6>
    <p>
        This engagement is under the overall direction of Engagement Partner <strong><?= hab_el_e($selectedPartner) ?></strong>,
        with <strong><?= hab_el_e($personInCharge) ?></strong> designated as Person in Charge / Engagement Lead for
        execution and coordination. Planned schedule: <strong><?= hab_el_e($startDate !== '' ? $startDate : 'TBD') ?></strong> to
        <strong><?= hab_el_e($endDate !== '' ? $endDate : 'Completion of deliverables') ?></strong>. All engagement
        personnel are subject to firm-wide independence, confidentiality, and anti-money laundering / client due
        diligence controls.
    </p>

    <h6 class="el-sec">4. Fees and Billing</h6>
    <p><?= hab_el_e($feeNote) ?></p>

    <p>
        Please sign and return the enclosed copy of this letter to indicate your acknowledgement of, and agreement with,
        the arrangements for our engagement.
    </p>

    <div class="el-sign-grid">
        <div class="el-sign-box">
            <div class="el-sign-role">For and on behalf of KG Certified Audit Firm</div>
            <div class="el-sign-line"></div>
            <div><strong><?= hab_el_e($selectedPartner) ?></strong></div>
            <div class="el-muted">Engagement / Audit Partner</div>
            <?php if (strcasecmp($personInCharge, $selectedPartner) !== 0): ?>
                <div class="el-muted mt-1">Person in Charge: <strong><?= hab_el_e($personInCharge) ?></strong></div>
            <?php endif; ?>
        </div>
        <div class="el-sign-box">
            <div class="el-sign-role">Acknowledged &amp; Agreed by <?= hab_el_e($clientName) ?></div>
            <div class="el-sign-line"></div>
            <div><strong><?= hab_el_e($clientContact) ?></strong></div>
            <div class="el-muted">Authorized Signatory &amp; Date</div>
        </div>
    </div>
</div>
<?php
$letterHtml = (string)ob_get_clean();

if (isset($_GET['download']) && $_GET['download'] === 'doc') {
    $safeRef = preg_replace('/[^A-Za-z0-9_-]+/', '_', $refCode);
    header('Content-Type: application/msword; charset=UTF-8');
    header('Content-Disposition: attachment; filename="Engagement_Letter_' . $safeRef . '.doc"');
    echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" '
        . 'xmlns:w="urn:schemas-microsoft-com:office:word" '
        . 'xmlns="http://www.w3.org/TR/REC-html40">'
        . '<head><meta charset="UTF-8">'
        . '<xml><w:WordDocument><w:View>Print</w:View><w:Zoom>100</w:Zoom>'
        . '<w:DoNotOptimizeForBrowser/></w:WordDocument></xml>'
        . '<style>'
        . '@page{size:A4 portrait;mso-page-size:a4;}'
        . '@page WordSection1{size:210.0mm 297.0mm;mso-page-size:a4;margin:2.54cm 2.54cm 2.54cm 2.54cm;mso-header-margin:1.27cm;mso-footer-margin:1.27cm;mso-paper-source:0;}'
        . 'div.WordSection1{page:WordSection1;}'
        . 'body,p,li,div,td{font-family:"Calibri","Arial",sans-serif;font-size:11pt;line-height:1.45;color:#111827;}'
        . 'body{margin:0;padding:0;background:#ffffff;}'
        . '.el-paper{padding:0;border:none;background:#ffffff;}'
        . '.el-header{border-bottom:2pt solid #0f1f38;padding-bottom:8pt;margin-bottom:14pt;}'
        . '.el-firm{font-size:16pt;font-weight:bold;color:#0f1f38;line-height:1.2;}'
        . '.el-firm-sub{font-size:10pt;color:#475569;line-height:1.3;}'
        . '.el-meta-right{font-size:10.5pt;color:#334155;margin-top:4pt;}'
        . '.el-recipient{margin-bottom:12pt;font-size:11pt;line-height:1.4;}'
        . '.el-subject{background:#f8fafc;border-left:3pt solid #0f1f38;padding:6pt 10pt;font-size:11pt;font-weight:bold;margin-bottom:12pt;}'
        . '.el-sec{font-size:11.5pt;font-weight:bold;color:#0f1f38;margin-top:12pt;margin-bottom:4pt;}'
        . '.el-list{margin-top:4pt;margin-bottom:10pt;padding-left:20pt;}'
        . '.el-list li{margin-bottom:4pt;font-size:11pt;}'
        . '.el-sign-grid{margin-top:20pt;}'
        . '.el-sign-box{margin-bottom:18pt;}'
        . '.el-sign-role{font-size:10.5pt;font-weight:bold;color:#0f1f38;margin-bottom:14pt;}'
        . '.el-sign-line{border-bottom:1pt solid #334155;width:210pt;height:18pt;margin-bottom:4pt;}'
        . '.el-muted{font-size:10pt;color:#475569;}'
        . '</style></head><body><div class="WordSection1">' . $letterHtml . '</div></body></html>';
    exit;
}

$pageTitle = 'Engagement Letter - ' . $refCode;
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.el-wrap { width: 100%; max-width: 920px; margin: 0 auto; padding: 0 28px; font-size: 12.5px; color: #1e293b; }
.el-toolbar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 10px; }
.el-controls { background: #fff; border: 1px solid #dfe5ee; border-radius: 6px; padding: 10px 14px; margin-bottom: 10px; }
.el-lbl { display: block; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: #475569; margin-bottom: 3px; }
.el-paper { background: #fff; border: 1px solid #d5dde8; border-radius: 6px; padding: 28px 40px; box-shadow: 0 1px 3px rgba(15, 31, 56, .06); line-height: 1.5; }
.el-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; border-bottom: 2px solid #0f1f38; padding-bottom: 10px; margin-bottom: 14px; }
.el-firm { font-size: 17px; font-weight: 700; color: #0f1f38; }
.el-firm-sub { font-size: 11px; color: #64748b; }
.el-meta-right { text-align: right; font-size: 11.5px; color: #334155; }
.el-recipient { margin-bottom: 12px; font-size: 12px; }
.el-subject { background: #f8fafc; border-left: 3px solid #0f1f38; padding: 7px 10px; font-size: 12px; margin-bottom: 12px; }
.el-sec { font-size: 12.5px; font-weight: 700; color: #0f1f38; margin-top: 12px; margin-bottom: 4px; }
.el-list { margin-bottom: 10px; padding-left: 18px; }
.el-sign-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 24px; margin-top: 22px; }
.el-sign-role { font-size: 11px; font-weight: 700; color: #0f1f38; margin-bottom: 18px; }
.el-sign-line { border-bottom: 1px solid #334155; height: 22px; margin-bottom: 4px; }
.el-muted { font-size: 11px; color: #64748b; }

@media (max-width: 640px) {
    .el-wrap { padding: 0 12px; }
    .el-paper { padding: 20px 18px; }
}

@media print {
    .el-toolbar, .el-controls, .navbar, .sidebar, footer, .btn { display: none !important; }
    body { background: #fff !important; }
    .el-wrap { max-width: 100% !important; margin: 0 !important; padding: 0 12mm !important; }
    .el-paper { border: none !important; box-shadow: none !important; padding: 12px 18px !important; }
}
</style>

<div class="el-wrap">
    <div class="el-toolbar">
        <div>
            <h4 class="mb-0 fw-bold" style="font-size:15px;color:#0f1f38;">
                <i class="bi bi-file-earmark-text text-primary me-1"></i>Engagement Letter — <code><?= hab_el_e($refCode) ?></code>
            </h4>
        </div>
        <div class="d-flex gap-1.5 flex-wrap">
            <button type="button" onclick="window.print()" class="btn btn-dark btn-sm">
                <i class="bi bi-printer"></i> Print / Save PDF
            </button>
            <a href="<?= hab_el_e($docDownloadUrl) ?>" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-file-word"></i> Download (.doc)
            </a>
            <a href="edit_engagement.php?id=<?= (int)$engagementId ?>" class="btn btn-outline-warning btn-sm">
                <i class="bi bi-pencil-square"></i> Edit Engagement
            </a>
            <a href="view_engagement.php?id=<?= (int)$engagementId ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left"></i> Hub
            </a>
        </div>
    </div>

    <form method="GET" class="el-controls">
        <input type="hidden" name="id" value="<?= (int)$engagementId ?>">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="el-lbl" for="partner_name">Engagement / Audit Partner</label>
                <input type="text" name="partner_name" id="partner_name" list="partnerOptions"
                       class="form-control form-control-sm" value="<?= hab_el_e($selectedPartner) ?>">
                <datalist id="partnerOptions">
                    <?php foreach ($activeStaffNames as $staffNm): ?>
                        <option value="<?= hab_el_e($staffNm) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </div>
            <div class="col-md-3">
                <label class="el-lbl" for="person_in_charge">Person in Charge / Lead</label>
                <input type="text" name="person_in_charge" id="person_in_charge" list="partnerOptions"
                       class="form-control form-control-sm" value="<?= hab_el_e($personInCharge) ?>">
            </div>
            <div class="col-md-2">
                <label class="el-lbl" for="letter_date">Letter Date</label>
                <input type="text" name="letter_date" id="letter_date"
                       class="form-control form-control-sm" value="<?= hab_el_e($letterDate) ?>">
            </div>
            <div class="col-md-4">
                <label class="el-lbl" for="fee_note">Fee &amp; Billing Note</label>
                <input type="text" name="fee_note" id="fee_note"
                       class="form-control form-control-sm" value="<?= hab_el_e($feeNote) ?>">
            </div>
            <div class="col-12 d-flex justify-content-between align-items-center flex-wrap gap-2 pt-1">
                <small class="text-muted">
                    Permanent partner assignment is saved in <a href="edit_engagement.php?id=<?= (int)$engagementId ?>">Edit Engagement</a>; team lead in <a href="assign_team.php?id=<?= (int)$engagementId ?>">Manage Team</a>.
                </small>
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="bi bi-arrow-repeat"></i> Apply to Letter &amp; Export
                </button>
            </div>
        </div>
    </form>

    <?= $letterHtml ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>