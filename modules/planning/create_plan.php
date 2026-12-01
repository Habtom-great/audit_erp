<?php
// ======================================================
// HAB IT Solutions - CREATE AUDIT PLAN
// Creates Audit Plan + Linked Planning Checklist
//
// Step 1: choose the engagement (when none is passed).
// Step 2: prepare the plan. Common notes can be selected
//         for objectives, scope and procedures, and
//         company-specific considerations can be added.
// ======================================================

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function postValue(string $k, string $d = ''): string { $v = $_POST[$k] ?? $d; return is_scalar($v) ? trim((string)$v) : $d; }

$commonNotes = [
    'objectives' => [
        'To express an opinion on whether the financial statements give a true and fair view, in all material respects, in accordance with the applicable financial reporting framework.',
        'To obtain reasonable assurance that the financial statements as a whole are free from material misstatement, whether due to fraud or error.',
        'To obtain an understanding of the entity and its environment, including its internal control, in order to identify and assess the risks of material misstatement.',
        'To design and perform audit procedures that respond appropriately to the assessed risks, including the risks of fraud.',
        'To assess compliance with the laws and regulations that have a direct effect on the financial statements, including tax obligations.',
        'To evaluate the appropriateness of the going concern assumption and related disclosures.',
        'To follow up on the matters and recommendations raised in the prior-year audit and management letter.',
        'To communicate significant findings and control deficiencies to management and those charged with governance.',
    ],
    'scope' => [
        'The financial year under audit as stated in the engagement letter, including the opening balances brought forward.',
        'The statement of financial position, statement of profit or loss and other comprehensive income, statement of changes in equity, statement of cash flows and the notes to the financial statements.',
        'Revenue recognition, trade receivables and the related controls.',
        'Purchases, trade payables, accruals and expenses.',
        'Inventory existence, valuation and the year-end count.',
        'Property, plant and equipment, including additions, disposals and depreciation.',
        'Cash and bank balances, including bank reconciliations and confirmations.',
        'Payroll, employee benefits and statutory deductions.',
        'Income tax, value added tax, withholding tax and other statutory obligations.',
        'Related party relationships, transactions and disclosures.',
        'Events after the reporting period up to the date of the auditor\'s report.',
        'Information systems and general IT controls relevant to financial reporting.',
    ],
    'procedures' => [
        'Perform risk assessment procedures and obtain an understanding of the entity and its internal control (ISA 315).',
        'Determine materiality, performance materiality and the clearly trivial threshold (ISA 320).',
        'Perform analytical procedures at the planning and completion stages (ISA 520).',
        'Obtain external confirmations from banks, customers, suppliers and legal advisers (ISA 505).',
        'Attend and observe the physical inventory count and test the valuation of inventory (ISA 501).',
        'Select samples of transactions and agree them to supporting documentation (ISA 530).',
        'Test journal entries and review accounting estimates for indicators of management bias (ISA 240 and ISA 540).',
        'Inspect title documents and test additions, disposals and depreciation of property, plant and equipment.',
        'Test the completeness of liabilities through the review of post year-end payments and supplier statements.',
        'Evaluate the identification of related parties and the related disclosures (ISA 550).',
        'Evaluate management\'s going concern assessment (ISA 570).',
        'Review events after the reporting period (ISA 560).',
        'Obtain written representations from management (ISA 580).',
        'Review the working papers and the financial statements before the auditor\'s report is issued.',
    ],
];

$engInput = $_GET['engagement_id'] ?? null;
if ((!is_scalar($engInput) || $engInput === '') && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $engInput = $_POST['engagement_id'] ?? null;
}
$engagementId = filter_var($engInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$pickerMode = false;

if (!$engagementId) {
    if ((is_scalar($engInput) && (string)$engInput !== '') || $_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Location: audit_planning_dashboard.php?error=invalid_engagement');
        exit;
    }
    $pickerMode = true;
}

$cpStyles = <<<'CSS'
<style>
.cp-main{flex:1 1 0!important;width:auto!important;max-width:none!important;min-width:0!important;margin:0!important;padding:0!important}
.cp-page{background:#f4f6f9;min-height:100vh;padding:10px 12px 18px;color:#2b3a50;font-size:12px}
.cp-wrap{max-width:1360px;margin:0 auto}
.cp-top{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:6px;margin-bottom:8px}
.cp-top h1{font-size:16px;font-weight:700;color:#0f1f38;margin:0}
.cp-sub{color:#5a6a82;font-size:11px}
.cp-page .btn{font-size:11.5px;padding:.2rem .55rem}
.cp-page .btn-main{background:#0f1f38;border-color:#0f1f38;color:#fff}.cp-page .btn-main:hover{background:#1b2f4f;border-color:#1b2f4f;color:#fff}
.cp-page .alert{padding:5px 10px;margin-bottom:8px;font-size:11.5px}
.cp-band{background:#fff;border:1px solid #dde3ec;border-left:3px solid #0f1f38;border-radius:4px;padding:6px 10px;margin-bottom:8px;display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:4px 12px}
.cp-band .cell span{display:block;color:#5a6a82;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.3px}
.cp-band .cell b{display:block;color:#0f1f38;font-size:12px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.cp-band .cell.wide{grid-column:span 2}
.cp-block{background:#fff;border:1px solid #dde3ec;border-top:2px solid #0f1f38;border-radius:4px;margin-bottom:8px}
.cp-block-head{display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;padding:6px 10px;border-bottom:1px solid #dde3ec}
.cp-block-head h2{margin:0;font-size:12.5px;font-weight:700;color:#0f1f38}
.cp-block-head small{color:#5a6a82;font-size:11px}
.cp-block-body{padding:8px 10px}
.cp-page .form-label{font-size:11px;font-weight:700;color:#0f1f38;margin-bottom:2px}
.cp-page .form-control{font-size:11.5px;padding:.22rem .45rem}
.cp-text{line-height:1.4;resize:vertical;min-height:84px}
.cp-notes{margin:4px 0 6px;border:1px solid #dde3ec;border-radius:4px;background:#f8fafc}
.cp-notes summary{cursor:pointer;padding:4px 8px;font-weight:600;color:#1d4f91;font-size:11.5px;list-style:none}
.cp-notes summary::-webkit-details-marker{display:none}
.cp-notes summary::before{content:"\25B8";display:inline-block;margin-right:5px;transition:transform .15s}
.cp-notes[open] summary::before{transform:rotate(90deg)}
.cp-notes-list{max-height:165px;overflow:auto;padding:2px 8px 4px;border-top:1px solid #e3e9f1}
.cp-note{display:flex;gap:6px;align-items:flex-start;padding:3px 0;border-bottom:1px dashed #e3e9f1;line-height:1.3;font-size:11.5px}
.cp-note:last-child{border-bottom:0}.cp-note input{margin-top:2px;flex:0 0 auto}
.cp-notes-actions{display:flex;gap:4px;flex-wrap:wrap;padding:4px 8px;border-top:1px solid #e3e9f1;background:#fff}
.cp-notes-actions button{font-size:11px;padding:1px 8px}
.cp-card{background:#fff;border:1px solid #dde3ec;border-top:2px solid #0f1f38;border-radius:4px}
.cp-card-head{padding:6px 10px;border-bottom:1px solid #dde3ec;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap}
.cp-card-head h2{font-size:12.5px;font-weight:700;color:#0f1f38;margin:0}
.cp-table{width:100%;border-collapse:collapse;font-size:11.5px}
.cp-table th{background:#f3f6fa;font-size:11px;font-weight:700;padding:5px 8px;text-align:left;border-bottom:1px solid #dde3ec;white-space:nowrap}
.cp-table td{padding:4px 8px;border-bottom:1px solid #e9eef4;vertical-align:middle;white-space:nowrap}
.cp-table tbody tr:last-child td{border-bottom:0}.cp-table tbody tr:hover{background:#f7fafd}
@media(max-width:991px){.cp-band{grid-template-columns:repeat(2,minmax(0,1fr))}.cp-band .cell.wide{grid-column:span 2}}
</style>
CSS;

if ($pickerMode) {
    $choices = [];
    $pickerError = '';
    try {
        $choices = $conn->query("
            SELECT ae.engagement_id, ae.engagement_title, ae.audit_year, ae.status, ae.engagement_ref, c.company_name
            FROM audit_engagements ae
            INNER JOIN clients c ON ae.client_id = c.client_id
            WHERE COALESCE(ae.is_deleted, 0) = 0 AND ae.status IN ('Planned', 'Ongoing')
            ORDER BY c.company_name, ae.audit_year DESC, ae.engagement_title
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('HAB Create Plan Picker Error: ' . $e->getMessage());
        $pickerError = 'Unable to load engagements.';
    }
    $pageTitle = 'Create Audit Plan';
    $page_title = $pageTitle;
    if (is_file(__DIR__ . '/../../includes/header-1.php')) { require_once __DIR__ . '/../../includes/header-1.php'; }
    echo $cpStyles;
    ?>
    <div class="container-fluid"><div class="row">
        <?php require_once __DIR__ . '/../../includes/sidebar-1.php'; ?>
        <div class="cp-main content"><div class="cp-page"><div class="cp-wrap">
            <div class="cp-top">
                <div><h1>Create audit plan</h1><span class="cp-sub">Step 1 of 2: select an engagement.</span></div>
                <a href="audit_planning_dashboard.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i>Back</a>
            </div>
            <?php if ($pickerError !== ''): ?><div class="alert alert-danger" role="alert"><?= h($pickerError) ?></div><?php endif; ?>
            <div class="cp-card">
                <div class="cp-card-head">
                    <h2>Open engagements <span class="cp-sub fw-normal" id="cpCount">(<?= count($choices) ?>)</span></h2>
                    <input type="search" id="cpSearch" class="form-control form-control-sm" style="max-width:260px" placeholder="Search client, engagement or ref..." aria-label="Search engagements">
                </div>
                <div class="table-responsive">
                    <table class="cp-table" id="cpTable">
                        <thead><tr><th>Client</th><th>Engagement</th><th>Ref</th><th>Year</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                        <tbody>
                        <?php if ($choices): foreach ($choices as $c): ?>
                            <tr data-search="<?= h(strtolower($c['company_name'] . ' ' . $c['engagement_title'] . ' ' . $c['engagement_ref'] . ' ' . $c['audit_year'])) ?>">
                                <td class="fw-semibold"><?= h($c['company_name']) ?></td>
                                <td><?= h($c['engagement_title']) ?></td>
                                <td class="cp-sub"><?= h($c['engagement_ref'] ?: '—') ?></td>
                                <td><?= h($c['audit_year']) ?></td>
                                <td><span class="badge bg-secondary"><?= h($c['status']) ?></span></td>
                                <td class="text-end"><a href="create_plan.php?engagement_id=<?= (int)$c['engagement_id'] ?>" class="btn btn-sm btn-main py-0 px-2">Create plan <i class="bi bi-arrow-right"></i></a></td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="6" class="text-center cp-sub py-3">No planned or ongoing engagements found. <a href="../engagements/new_engagement.php">Register an engagement</a> first.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="text-center cp-sub py-2" id="cpNone" hidden>No engagements match your search.</div>
            </div>
        </div></div></div>
    </div></div>
    <script>
    (function(){
        var inp=document.getElementById('cpSearch'), rows=[].slice.call(document.querySelectorAll('#cpTable tbody tr[data-search]'));
        inp.addEventListener('input',function(){
            var q=inp.value.toLowerCase().trim(), n=0;
            rows.forEach(function(tr){ var ok=q===''||tr.dataset.search.indexOf(q)!==-1; tr.style.display=ok?'':'none'; if(ok)n++; });
            document.getElementById('cpCount').textContent='('+n+')';
            document.getElementById('cpNone').hidden=!(rows.length>0&&n===0);
        });
    })();
    </script>
    <?php
    if (is_file(__DIR__ . '/../../includes/footer-1.php')) { require_once __DIR__ . '/../../includes/footer-1.php'; }
    exit;
}

if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }
$csrfToken = $_SESSION['csrf_token'];
$errors = [];

try {
    $stmt = $conn->prepare("
        SELECT ae.engagement_id, ae.engagement_title, ae.audit_year, ae.audit_type, ae.start_date, ae.end_date,
               ae.status AS engagement_status, ae.engagement_ref, c.client_id, c.company_name, c.industry, c.sector
        FROM audit_engagements ae
        INNER JOIN clients c ON ae.client_id = c.client_id
        WHERE ae.engagement_id = ? AND COALESCE(ae.is_deleted, 0) = 0
        LIMIT 1
    ");
    $stmt->execute([$engagementId]);
    $engagement = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$engagement) { header('Location: audit_planning_dashboard.php?notfound=1'); exit; }
} catch (PDOException $e) {
    error_log('HAB Create Plan Engagement Error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load engagement information.');
}

$riskCount = 0;
$highestRisk = 'Not Assessed';
try {
    $riskStmt = $conn->prepare("SELECT COUNT(*) FROM audit_risks WHERE engagement_id = ?");
    $riskStmt->execute([$engagementId]);
    $riskCount = (int)$riskStmt->fetchColumn();
    if ($riskCount > 0) {
        $levelStmt = $conn->prepare("SELECT risk_level FROM audit_risks WHERE engagement_id = ? ORDER BY FIELD(risk_level,'Critical','High','Medium','Low') LIMIT 1");
        $levelStmt->execute([$engagementId]);
        $highestRisk = $levelStmt->fetchColumn() ?: 'Not Assessed';
    }
} catch (PDOException $e) {
    error_log('HAB Create Plan Risk Error: ' . $e->getMessage());
    $errors[] = 'Risk information could not be loaded.';
}

$planTitle = 'Audit Plan - ' . $engagement['company_name'];
$objectives = $scope = $procedures = $companyNotes = $plannedDate = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($postedToken) || !hash_equals($csrfToken, $postedToken)) {
        $errors[] = 'Session validation failed. Reload and try again.';
    }
    $planTitle = postValue('plan_title');
    $objectives = postValue('objectives');
    $scope = postValue('scope');
    $procedures = postValue('procedures');
    $companyNotes = postValue('company_notes');
    $plannedDate = postValue('planned_date');

    if ($planTitle === '') { $errors[] = 'Audit plan title is required.'; }
    $titleLen = function_exists('mb_strlen') ? mb_strlen($planTitle, 'UTF-8') : strlen($planTitle);
    if ($titleLen > 200) { $errors[] = 'Plan title cannot exceed 200 characters.'; }

    foreach (['Audit objectives' => $objectives, 'Audit scope' => $scope, 'Planned audit procedures' => $procedures, 'Company-specific considerations' => $companyNotes] as $lbl => $txt) {
        $len = function_exists('mb_strlen') ? mb_strlen($txt, 'UTF-8') : strlen($txt);
        if ($len > 20000) { $errors[] = $lbl . ' cannot exceed 20,000 characters.'; }
    }

    if ($plannedDate !== '') {
        $dt = DateTime::createFromFormat('!Y-m-d', $plannedDate);
        if (!$dt || $dt->format('Y-m-d') !== $plannedDate) { $errors[] = 'Enter a valid planned date.'; }
    }

    if (empty($errors)) {
        try {
            $chk = $conn->prepare("SELECT engagement_id FROM audit_engagements WHERE engagement_id = ? AND COALESCE(is_deleted, 0) = 0 LIMIT 1");
            $chk->execute([$engagementId]);
            if (!$chk->fetchColumn()) { $errors[] = 'Selected engagement is no longer available.'; }
        } catch (PDOException $e) {
            error_log('HAB Create Plan Validation Error: ' . $e->getMessage());
            $errors[] = 'Unable to validate selected engagement.';
        }
    }

    if (empty($errors)) {
        $proceduresToSave = $procedures;
        if ($companyNotes !== '') {
            $proceduresToSave = ($procedures !== '' ? $procedures . "\n\n" : '') . "Company-specific considerations:\n" . $companyNotes;
        }
        try {
            $conn->beginTransaction();
            $insertPlan = $conn->prepare("INSERT INTO audit_plans (engagement_id, plan_title, objectives, scope, procedures, planned_date, status) VALUES (?, ?, ?, ?, ?, ?, 'Draft')");
            $insertPlan->execute([
                $engagementId,
                $planTitle,
                $objectives !== '' ? $objectives : null,
                $scope !== '' ? $scope : null,
                $proceduresToSave !== '' ? $proceduresToSave : null,
                $plannedDate !== '' ? $plannedDate : null,
            ]);
            $planId = (int)$conn->lastInsertId();
            if ($planId < 1) { throw new RuntimeException('Audit plan ID missing after insert.'); }

            $findChecklist = $conn->prepare("SELECT checklist_id FROM audit_plan_checklists WHERE plan_id = ? ORDER BY revision_no DESC LIMIT 1");
            $findChecklist->execute([$planId]);
            $checklistId = (int)$findChecklist->fetchColumn();

            if ($checklistId < 1) {
                $insertChecklist = $conn->prepare("INSERT INTO audit_plan_checklists (plan_id, engagement_id, revision_no, checklist_status) VALUES (?, ?, 1, 'Draft')");
                $insertChecklist->execute([$planId, $engagementId]);
                $checklistId = (int)$conn->lastInsertId();
            }
            if ($checklistId < 1) { throw new RuntimeException('Planning checklist ID missing.'); }

            $conn->commit();
            header('Location: planning_checklist.php?plan_id=' . $planId);
            exit;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) { $conn->rollBack(); }
            error_log('HAB Create Plan Transaction Error: ' . $e->getMessage());
            $errors[] = 'Unable to create audit plan and planning checklist.';
        }
    }
}

$pageTitle = 'Create Audit Plan';
$page_title = $pageTitle;
if (is_file(__DIR__ . '/../../includes/header-1.php')) { require_once __DIR__ . '/../../includes/header-1.php'; }
echo $cpStyles;

$noteFields = [
    'objectives' => ['label' => 'Audit objectives', 'hint' => 'Engagement objectives & ISA assurance scope.', 'rows' => 4, 'value' => $objectives],
    'scope'      => ['label' => 'Audit scope', 'hint' => 'Period, statements, accounts & coverage.', 'rows' => 4, 'value' => $scope],
    'procedures' => ['label' => 'Planned audit procedures', 'hint' => 'Risk responses, testing & ISA procedures.', 'rows' => 5, 'value' => $procedures],
];
?>
<div class="container-fluid"><div class="row">
    <?php require_once __DIR__ . '/../../includes/sidebar-1.php'; ?>
    <div class="cp-main content"><div class="cp-page"><div class="cp-wrap">
        <div class="cp-top">
            <div><h1>Create audit plan</h1><span class="cp-sub">Step 2 of 2: prepare the objectives, scope and procedures.</span></div>
            <a href="create_plan.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i>Change engagement</a>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger" role="alert">
                <strong>Please review:</strong>
                <ul class="mb-0"><?php foreach ($errors as $err): ?><li><?= h($err) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <div class="cp-band" aria-label="Engagement information">
            <div class="cell wide"><span>Company</span><b><?= h($engagement['company_name']) ?></b></div>
            <div class="cell wide"><span>Engagement</span><b><?= h($engagement['engagement_title']) ?></b></div>
            <div class="cell"><span>Audit year</span><b><?= h($engagement['audit_year']) ?></b></div>
            <div class="cell"><span>Audit type</span><b><?= h($engagement['audit_type']) ?></b></div>
            <div class="cell"><span>Status</span><b><?= h($engagement['engagement_status']) ?></b></div>
            <div class="cell"><span>Risk</span><b><?= $riskCount > 0 ? h($highestRisk) . ' (' . $riskCount . ')' : 'Not assessed' ?></b></div>
        </div>

        <form method="POST" action="create_plan.php?engagement_id=<?= (int)$engagementId ?>">
            <input type="hidden" name="engagement_id" value="<?= (int)$engagementId ?>">
            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">

            <section class="cp-block" aria-labelledby="hPlan">
                <div class="cp-block-head"><h2 id="hPlan"><i class="bi bi-clipboard-check me-1"></i>Plan details</h2><small>New plans start as <strong>Draft</strong>.</small></div>
                <div class="cp-block-body">
                    <div class="row g-2">
                        <div class="col-md-9">
                            <label class="form-label" for="plan_title">Audit plan title <span class="text-danger">*</span></label>
                            <input type="text" id="plan_title" name="plan_title" class="form-control" maxlength="200" required value="<?= h($planTitle) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="planned_date">Planned date</label>
                            <input type="date" id="planned_date" name="planned_date" class="form-control" value="<?= h($plannedDate) ?>">
                        </div>
                    </div>
                </div>
            </section>

            <?php foreach ($noteFields as $key => $cfg): ?>
                <section class="cp-block">
                    <div class="cp-block-head"><h2><?= h($cfg['label']) ?></h2><small><?= h($cfg['hint']) ?></small></div>
                    <div class="cp-block-body">
                        <textarea id="<?= h($key) ?>" name="<?= h($key) ?>" rows="<?= (int)$cfg['rows'] ?>" class="form-control cp-text"><?= h($cfg['value']) ?></textarea>
                        <details class="cp-notes">
                            <summary>Select from common <?= h(strtolower($cfg['label'])) ?> notes (<?= count($commonNotes[$key]) ?>)</summary>
                            <div class="cp-notes-list">
                                <?php foreach ($commonNotes[$key] as $i => $noteTxt): ?>
                                    <label class="cp-note">
                                        <input type="checkbox" class="cp-note-cb" data-target="<?= h($key) ?>" value="<?= h($noteTxt) ?>" id="note_<?= h($key) ?>_<?= $i ?>">
                                        <span><?= h($noteTxt) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div class="cp-notes-actions">
                                <button type="button" class="btn btn-outline-primary cp-insert-notes" data-target="<?= h($key) ?>">Insert selected</button>
                                <button type="button" class="btn btn-outline-secondary cp-clear-notes" data-target="<?= h($key) ?>">Clear selection</button>
                            </div>
                        </details>
                    </div>
                </section>
            <?php endforeach; ?>

            <section class="cp-block">
                <div class="cp-block-head"><h2>Company-specific considerations</h2><small>Appended under procedures upon save.</small></div>
                <div class="cp-block-body">
                    <textarea id="company_notes" name="company_notes" rows="3" class="form-control cp-text" placeholder="Entity-specific controls, branches, tax/regulatory nuances, prior-year items..."><?= h($companyNotes) ?></textarea>
                </div>
            </section>

            <div class="d-flex justify-content-end gap-1">
                <a href="audit_planning_dashboard.php" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-main"><i class="bi bi-check2-circle me-1"></i>Save plan &amp; open checklist</button>
            </div>
        </form>
    </div></div></div>
</div></div>
<script>
(function(){
    document.querySelectorAll('.cp-insert-notes').forEach(function(btn){
        btn.addEventListener('click',function(){
            var targetId=btn.dataset.target, ta=document.getElementById(targetId);
            if(!ta)return;
            var picked=[];
            document.querySelectorAll('.cp-note-cb[data-target="'+targetId+'"]:checked').forEach(function(cb){
                picked.push('- '+cb.value);
                cb.checked=false;
            });
            if(!picked.length)return;
            ta.value=(ta.value.trim()?ta.value.trim()+"\n":"")+picked.join("\n");
            ta.focus();
        });
    });
    document.querySelectorAll('.cp-clear-notes').forEach(function(btn){
        btn.addEventListener('click',function(){
            document.querySelectorAll('.cp-note-cb[data-target="'+btn.dataset.target+'"]').forEach(function(cb){cb.checked=false;});
        });
    });
})();
</script>
<?php if (is_file(__DIR__ . '/../../includes/footer-1.php')) { require_once __DIR__ . '/../../includes/footer-1.php'; } ?>