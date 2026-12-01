<?php
// ============================================================
// KG CERTIFIED AUDIT FIRM — VIEW WORKING PAPER
// URL: view_workingpaper.php?working_paper_id=<id>
// Pure display. Exports go to export_workingpaper.php.
// ============================================================

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/view_workingpaper_error.log');

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

if (session_status() === PHP_SESSION_NONE) session_start();
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ---------------- Helpers ----------------
function vwH($v): string {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}
function vwText($v, string $empty = '—'): string {
    $v = trim((string)($v ?? ''));
    return $v === '' ? '<span class="vw-muted">' . vwH($empty) . '</span>' : vwH($v);
}
function vwMulti($v, string $empty = '—'): string {
    $v = trim((string)($v ?? ''));
    return $v === '' ? '<span class="vw-muted">' . vwH($empty) . '</span>' : nl2br(vwH($v));
}
function vwDate($v, string $fmt = 'd M Y'): string {
    $v = trim((string)($v ?? ''));
    if ($v === '' || strpos($v, '0000-00-00') === 0) return '<span class="vw-muted">—</span>';
    $t = strtotime($v);
    return $t === false ? vwH($v) : vwH(date($fmt, $t));
}
function vwMoney($v, string $cur = ''): string {
    if ($v === null || $v === '') return '<span class="vw-muted">—</span>';
    return vwH(number_format((float)$v, 2) . ($cur !== '' ? ' ' . $cur : ''));
}

// ---------------- Resolve ID ----------------
$id = 0;
foreach (['working_paper_id', 'id', 'wp_id', 'paper_id'] as $k) {
    $v = filter_input(INPUT_GET, $k, FILTER_VALIDATE_INT);
    if ($v && $v > 0) { $id = (int)$v; break; }
}
if ($id <= 0) { http_response_code(400); exit('Invalid working paper ID.'); }

// ---------------- Load paper ----------------
$stmt = $conn->prepare("
    SELECT wp.*,
           e.engagement_title, e.engagement_ref, e.audit_year, e.audit_type,
           c.client_id, c.company_name, c.tin_no, c.registration_no, c.address,
           NULLIF(TRIM(CONCAT_WS(' ', up.first_name, up.last_name)), '') AS prepared_name,
           NULLIF(TRIM(CONCAT_WS(' ', ur.first_name, ur.last_name)), '') AS reviewer_name
    FROM working_papers wp
    INNER JOIN audit_engagements e ON e.engagement_id = wp.engagement_id
    INNER JOIN clients c            ON c.client_id = e.client_id
    LEFT JOIN users up              ON up.user_id = wp.prepared_by
    LEFT JOIN users ur              ON ur.user_id = COALESCE(wp.reviewed_by, wp.reviewer_user_id)
    WHERE wp.working_paper_id = ?
    LIMIT 1");
$stmt->execute([$id]);
$paper = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$paper) { http_response_code(404); exit('Working paper not found.'); }

// ---------------- Load items ----------------
$items = [];
try {
    $is = $conn->prepare('SELECT * FROM working_paper_items WHERE working_paper_id = ? ORDER BY item_id');
    $is->execute([$id]);
    $items = $is->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('View items: ' . $e->getMessage());
}

// ---------------- Derived ----------------
$currency  = trim((string)($paper['currency'] ?? '')) ?: 'ETB';
$status    = trim((string)($paper['status']   ?? '')) ?: 'Draft';
$risk      = trim((string)($paper['risk_level'] ?? ''));
$concl     = trim((string)($paper['conclusion']  ?? ''));
$reference = !empty($paper['reference_no']) ? $paper['reference_no']
           : 'WP-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);

$diff = $paper['difference_amount'];
if (($diff === null || $diff === '')
    && $paper['balance_per_books'] !== null && $paper['balance_per_audit'] !== null) {
    $diff = (float)$paper['balance_per_audit'] - (float)$paper['balance_per_books'];
}
$hasDiff = $diff !== null && $diff !== '' && abs((float)$diff) > 0.004;

$itemTotal = 0.0;
foreach ($items as $it) {
    if ($it['amount'] !== null && $it['amount'] !== '') $itemTotal += (float)$it['amount'];
}

$canEdit    = in_array((string)($paper['status'] ?? ''), ['', 'Draft', 'Prepared'], true);
$filePath   = trim((string)($paper['file_path'] ?? ''));
$fileScheme = strtolower((string)parse_url($filePath, PHP_URL_SCHEME));
$validFile  = $filePath !== '' && in_array($fileScheme, ['', 'http', 'https'], true);
$csrf       = (string)($_SESSION['csrf_token'] ?? '');

$statusBadge = ['Draft'=>'secondary','Prepared'=>'primary','Approved'=>'success'][$status]  ?? 'secondary';
$riskBadge   = ['Low'=>'success','Medium'=>'warning','High'=>'danger'][$risk]              ?? 'secondary';
$conclBadge  = ['Pending'=>'secondary','Satisfactory'=>'success','Exceptions Noted'=>'warning','Unsatisfactory'=>'danger'][$concl] ?? 'secondary';
$itemBadge   = ['Open'=>'danger','In Progress'=>'warning','Resolved'=>'success','Not Applicable'=>'secondary'];

$pageTitle = 'Working Paper ' . $reference;
require_once __DIR__ . '/../../includes/header-1.php';
require_once __DIR__ . '/../../includes/sidebar-1.php';
?>
<style>
    .vw{font-size:14px;color:#222;padding:16px}
    .vw *{box-sizing:border-box}
    .vw-wrap{max-width:1100px;margin:0 auto}
    .vw-toolbar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:14px}
    .vw-toolbar h1{font-size:20px;margin:0}
    .vw-toolbar .ref{font-size:12px;color:#666}
    .vw-btns{display:flex;gap:6px;flex-wrap:wrap;align-items:center}
    .vw-btn{display:inline-flex;align-items:center;gap:5px;padding:7px 14px;border-radius:5px;font-size:13px;font-weight:600;text-decoration:none;border:1px solid #c9d0d8;background:#fff;color:#222;cursor:pointer}
    .vw-btn:hover{filter:brightness(0.96)}
    .vw-btn-primary{background:#0b3d6b;color:#fff;border-color:#0b3d6b}
    .vw-btn-danger{background:#dc3545;color:#fff;border-color:#dc3545}
    .vw-btn-muted{background:#eef1f4;color:#6b7280;cursor:not-allowed}
    .vw-card{background:#fff;border:1px solid #dde2e8;border-radius:8px;padding:18px}
    .vw-head{border-bottom:2px solid #1f3b64;padding-bottom:10px;margin-bottom:14px;display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap}
    .vw-head h2{font-size:17px;margin:0 0 4px}
    .vw-head .meta{font-size:12px;color:#555}
    .vw-badges{display:flex;gap:5px;flex-wrap:wrap;justify-content:flex-end}
    .vw-badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;background:#eef1f4;color:#374151}
    .vw-badge.b-success{background:#d1fae5;color:#065f46}
    .vw-badge.b-warning{background:#fef3c7;color:#92400e}
    .vw-badge.b-danger{background:#fee2e2;color:#991b1b}
    .vw-badge.b-primary{background:#dbeafe;color:#1e40af}
    .vw-badge.b-info{background:#cffafe;color:#155e75}
    .vw-badge.b-secondary{background:#e5e7eb;color:#374151}
    .vw h3{font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#1f3b64;border-bottom:1px solid #cfd8e3;padding-bottom:4px;margin:16px 0 8px}
    .vw h3:first-of-type{margin-top:0}
    .vw-grid{display:grid;gap:6px 16px}
    .vw-grid.kv4{grid-template-columns:repeat(4,minmax(0,1fr))}
    .vw-kv{display:flex;flex-direction:column;min-width:0}
    .vw-kv .k{font-size:10px;text-transform:uppercase;letter-spacing:.3px;color:#6b7280;font-weight:700}
    .vw-kv .v{font-size:13px;overflow-wrap:anywhere}
    .vw-kv .v.mult{white-space:pre-wrap;font-weight:400;line-height:1.5}
    .vw-kv.span2{grid-column:span 2}
    .vw-kv.span3{grid-column:span 3}
    .vw-kv.span4{grid-column:span 4}
    .vw-muted{color:#9ca3af;font-style:italic}
    .vw-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin:6px 0}
    .vw-kpi{border:1px solid #e1e7ee;border-radius:6px;padding:8px 10px;background:#f8fafc}
    .vw-kpi .k{font-size:10px;text-transform:uppercase;letter-spacing:.3px;color:#6b7280;font-weight:700}
    .vw-kpi .v{font-size:15px;font-weight:700;color:#1f3b64;line-height:1.2}
    .vw-kpi.warn{border-color:#f0c419;background:#fffbea}
    .vw-kpi.wide{grid-column:span 4}
    .vw-items{width:100%;border-collapse:collapse;font-size:12px;margin-top:4px}
    .vw-items th,.vw-items td{border:1px solid #d7dde5;padding:5px 7px;vertical-align:top;text-align:left}
    .vw-items thead th{background:#f1f5f9;font-size:10px;text-transform:uppercase;letter-spacing:.3px;color:#374151;font-weight:700}
    .vw-items .num{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}
    .vw-items .when{white-space:nowrap;font-variant-numeric:tabular-nums}
    .vw-items tr:nth-child(even) td{background:#fbfcfe}
    .vw-items .txt{white-space:pre-wrap;word-break:break-word}
    .vw-sign{display:grid;grid-template-columns:1fr 1fr;gap:30px;margin-top:22px;border-top:1px solid #d7dde5;padding-top:12px;font-size:12px}
    .vw-sign .line{margin-top:24px;border-top:1px solid #555;padding-top:4px;font-size:11px;color:#555}
    .vw-foot{text-align:center;font-size:11px;color:#6b7280;margin-top:12px}
    @media (max-width:800px){
        .vw-grid.kv4{grid-template-columns:repeat(2,minmax(0,1fr))}
        .vw-kv.span4{grid-column:span 2}
        .vw-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}
        .vw-kpi.wide{grid-column:span 2}
    }
</style>

<div class="vw">
<div class="vw-wrap">

    <!-- TOOLBAR -->
    <div class="vw-toolbar">
        <div>
            <h1>Working Paper</h1>
            <div class="ref">Ref: <strong><?= vwH($reference) ?></strong></div>
        </div>
        <div class="vw-btns">
       

            <a class="vw-btn" target="_blank"
               href="export_workingpaper.php?format=pdf&id=<?= (int)$id ?>">📄 PDF/🖨 Print</a>
            <a class="vw-btn"
               href="export_workingpaper.php?format=word&id=<?= (int)$id ?>">📝 Word</a>
            <a class="vw-btn"
               href="export_workingpaper.php?format=excel&id=<?= (int)$id ?>">📊 Excel</a>

            <?php if ($canEdit): ?>
                <a class="vw-btn vw-btn-primary"
                   href="edit_workingpaper.php?id=<?= (int)$id ?>&client_id=<?= (int)$paper['client_id'] ?>">✎ Edit</a>
            <?php else: ?>
                <span class="vw-btn vw-btn-muted" title="Locked: status is <?= vwH($status) ?>">🔒 Locked</span>
            <?php endif; ?>

            <form method="post" action="delete_workingpaper.php" style="display:inline"
                  onsubmit="return confirm('Delete this working paper and all its items?');">
                <input type="hidden" name="csrf_token"       value="<?= vwH($csrf) ?>">
                <input type="hidden" name="client_id"        value="<?= (int)$paper['client_id'] ?>">
                <input type="hidden" name="working_paper_id" value="<?= (int)$id ?>">
                <button type="submit" class="vw-btn vw-btn-danger">🗑 Delete</button>
            </form>

            <a class="vw-btn" href="list.php?client_id=<?= (int)$paper['client_id'] ?>">← Back</a>
        </div>
    </div>

    <!-- CARD -->
    <div class="vw-card">

        <div class="vw-head">
            <div>
                <h2><?= vwH($paper['title']) ?></h2>
                <div class="meta">
                    <strong><?= vwH($reference) ?></strong>
                    <?php if ($paper['wp_seq'] !== null && $paper['wp_seq'] !== ''): ?>
                        &middot; Seq <?= (int)$paper['wp_seq'] ?>
                    <?php endif; ?>
                    &middot; <?= vwDate($paper['paper_date']) ?>
                    &middot; <?= vwH($paper['company_name']) ?>
                </div>
            </div>
            <div class="vw-badges">
                <span class="vw-badge b-<?= vwH($statusBadge) ?>"><?= vwH($status) ?></span>
                <?php if ($risk !== ''): ?>
                    <span class="vw-badge b-<?= vwH($riskBadge) ?>"><?= vwH($risk) ?> risk</span>
                <?php endif; ?>
                <?php if ($concl !== ''): ?>
                    <span class="vw-badge b-<?= vwH($conclBadge) ?>"><?= vwH($concl) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <!-- 1. Client & engagement -->
        <h3>1. Client &amp; Engagement</h3>
        <div class="vw-grid kv4">
            <div class="vw-kv span2"><div class="k">Client</div><div class="v"><?= vwText($paper['company_name']) ?></div></div>
            <div class="vw-kv"><div class="k">TIN</div><div class="v"><?= vwText($paper['tin_no']) ?></div></div>
            <div class="vw-kv"><div class="k">Reg. No.</div><div class="v"><?= vwText($paper['registration_no']) ?></div></div>
            <div class="vw-kv span2"><div class="k">Engagement</div><div class="v"><?= vwText($paper['engagement_title']) ?></div></div>
            <div class="vw-kv"><div class="k">Engagement ref.</div><div class="v"><?= vwText($paper['engagement_ref']) ?></div></div>
            <div class="vw-kv"><div class="k">Year / Type</div>
                <div class="v"><?= vwText($paper['audit_year']) ?> &middot; <?= vwText($paper['audit_type']) ?></div></div>
            <div class="vw-kv span4"><div class="k">Address</div><div class="v"><?= vwText($paper['address']) ?></div></div>
        </div>

        <!-- 2. Working paper details -->
        <h3>2. Working Paper Details</h3>
        <div class="vw-grid kv4">
            <div class="vw-kv"><div class="k">Audit area</div><div class="v"><?= vwText($paper['audit_area']) ?></div></div>
            <div class="vw-kv"><div class="k">Account code</div><div class="v"><?= vwText($paper['account_code']) ?></div></div>
            <div class="vw-kv span2"><div class="k">Account name</div><div class="v"><?= vwText($paper['account_name']) ?></div></div>
            <div class="vw-kv"><div class="k">Account type</div><div class="v"><?= vwText($paper['account_type']) ?></div></div>
            <div class="vw-kv"><div class="k">Currency</div><div class="v"><?= vwH($currency) ?></div></div>
            <div class="vw-kv"><div class="k">Due date</div><div class="v"><?= vwDate($paper['due_date']) ?></div></div>
            <div class="vw-kv"><div class="k">FS caption</div><div class="v"><?= vwText($paper['fs_caption']) ?></div></div>
            <div class="vw-kv span4"><div class="k">Objective</div><div class="v mult"><?= vwMulti($paper['objective']) ?></div></div>
            <div class="vw-kv span4"><div class="k">Assertions</div><div class="v"><?= vwText($paper['assertions']) ?></div></div>
            <div class="vw-kv span4"><div class="k">Description / scope</div><div class="v mult"><?= vwMulti($paper['description']) ?></div></div>
            <div class="vw-kv span4"><div class="k">Audit procedures performed</div><div class="v mult"><?= vwMulti($paper['procedures']) ?></div></div>
            <div class="vw-kv span4"><div class="k">Source documents</div><div class="v mult"><?= vwMulti($paper['source_documents']) ?></div></div>
        </div>

        <!-- 3. Sampling -->
        <h3>3. Sampling &amp; Balances (<?= vwH($currency) ?>)</h3>
        <div class="vw-kpis">
            <div class="vw-kpi"><div class="k">Population</div>
                <div class="v"><?= $paper['population_size'] !== null ? vwH(number_format((int)$paper['population_size'])) : '—' ?></div></div>
            <div class="vw-kpi"><div class="k">Sample</div>
                <div class="v"><?= $paper['sample_size'] !== null ? vwH(number_format((int)$paper['sample_size'])) : '—' ?></div></div>
            <div class="vw-kpi"><div class="k">Per books</div><div class="v"><?= vwMoney($paper['balance_per_books']) ?></div></div>
            <div class="vw-kpi"><div class="k">Per audit</div><div class="v"><?= vwMoney($paper['balance_per_audit']) ?></div></div>
            <div class="vw-kpi <?= $hasDiff ? 'warn' : '' ?> wide">
                <div class="k">Difference (audit − books)</div><div class="v"><?= vwMoney($diff) ?></div>
            </div>
        </div>

        <!-- 4. Conclusion -->
        <h3>4. Conclusion</h3>
        <div class="vw-grid kv4">
            <div class="vw-kv"><div class="k">Conclusion</div><div class="v"><?= vwText($concl) ?></div></div>
            <div class="vw-kv span3"><div class="k">Conclusion notes</div><div class="v mult"><?= vwMulti($paper['conclusion_notes']) ?></div></div>
        </div>

        <!-- 5. Items -->
        <h3>5. Findings &amp; Follow-up Items (<?= count($items) ?>)</h3>
        <?php if ($items): ?>
            <table class="vw-items">
                <thead><tr>
                    <th style="width:32px">#</th>
                    <th style="width:90px">Ref</th>
                    <th style="width:80px">Date</th>
                    <th>Description / Finding / Recommendation</th>
                    <th style="width:90px">Amount</th>
                    <th style="width:110px">Responsible</th>
                    <th style="width:90px">Status</th>
                    <th style="width:80px">Due</th>
                </tr></thead>
                <tbody>
                <?php foreach ($items as $k => $it):
                    $badge = $itemBadge[$it['status']] ?? 'secondary';
                ?>
                    <tr>
                        <td><?= $k + 1 ?></td>
                        <td><?= vwText($it['item_reference']) ?></td>
                        <td class="when"><?= vwDate($it['item_date'], 'd M y') ?></td>
                        <td class="txt">
                            <?php if (!empty($it['description'])): ?>
                                <div><strong>Desc:</strong> <?= nl2br(vwH($it['description'])) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($it['finding_query'])): ?>
                                <div><strong>Finding:</strong> <?= nl2br(vwH($it['finding_query'])) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($it['auditor_recommendation'])): ?>
                                <div><strong>Rec.:</strong> <?= nl2br(vwH($it['auditor_recommendation'])) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($it['management_comment'])): ?>
                                <div><strong>Mgmt:</strong> <?= nl2br(vwH($it['management_comment'])) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($it['evidence_reference'])): ?>
                                <div><strong>Evidence:</strong> <?= vwH($it['evidence_reference']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($it['follow_up_date'])): ?>
                                <div><strong>Follow-up:</strong> <?= vwDate($it['follow_up_date'], 'd M y') ?></div>
                            <?php endif; ?>
                            <?php if (!empty($it['remarks'])): ?>
                                <div><strong>Remarks:</strong> <?= nl2br(vwH($it['remarks'])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?= vwMoney($it['amount']) ?></td>
                        <td><?= vwText($it['responsible_person']) ?></td>
                        <td><span class="vw-badge b-<?= vwH($badge) ?>"><?= vwH($it['status']) ?></span></td>
                        <td class="when"><?= vwDate($it['due_date'], 'd M y') ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <td colspan="4" style="text-align:right;font-weight:bold">TOTAL</td>
                    <td class="num" style="font-weight:bold"><?= vwMoney($itemTotal, $currency) ?></td>
                    <td colspan="3"></td>
                </tr>
                </tbody>
            </table>
        <?php else: ?>
            <p class="vw-muted">No findings or follow-up items recorded.</p>
        <?php endif; ?>

        <!-- 6. Preparation -->
        <h3>6. Preparation &amp; Review</h3>
        <div class="vw-grid kv4">
            <div class="vw-kv"><div class="k">Prepared by</div><div class="v"><?= vwText($paper['prepared_name'], 'Not assigned') ?></div></div>
            <div class="vw-kv"><div class="k">Prepared date</div><div class="v"><?= vwDate($paper['prepared_date'], 'd M Y, H:i') ?></div></div>
            <div class="vw-kv"><div class="k">Reviewer</div><div class="v"><?= vwText($paper['reviewer_name'], 'Not assigned') ?></div></div>
            <div class="vw-kv"><div class="k">Created</div><div class="v"><?= vwDate($paper['created_at'], 'd M Y, H:i') ?></div></div>
        </div>

        <?php if ($validFile): ?>
            <div class="vw-grid kv4" style="margin-top:8px">
                <div class="vw-kv span4"><div class="k">Attachment</div>
                    <div class="v"><a href="<?= vwH($filePath) ?>" target="_blank" rel="noopener noreferrer">📎 Open attachment</a></div></div>
            </div>
        <?php endif; ?>
        <div class="vw-sign">
            <div>
                <div><strong>Prepared by:</strong> <?= vwH($paper['prepared_name'] ?: '') ?></div>
                <div class="line">Signature / Date</div>
            </div>
            <div>
                <div><strong>Reviewed by:</strong> <?= vwH($paper['reviewer_name'] ?: '') ?></div>
                <div class="line">Signature / Date</div>
            </div>
        </div>
        <div class="vw-foot">
            KG CERTIFIED AUDIT FIRM &middot; Addis Ababa, Ethiopia &middot;
            <?= vwH($reference) ?> &middot; Printed <?= vwH(date('d M Y, H:i')) ?>
        </div>
    </div>
</div>
</div>
<?php
// ============================================================================
// WORKING PAPER VIEW — PREPARER, REVIEWER & DATES SUMMARY
// Displays Prepared By, Reviewer, Due Date, and Created Date in detail view.
// ============================================================================
$wpStatus    = trim((string)($paper['status'] ?? '')) ?: 'Draft';
$preparedBy  = trim((string)($paper['prepared_name'] ?? '')) ?: '—';
$reviewedBy  = trim((string)($paper['reviewer_name'] ?? '')) ?: '—';
$dueRaw      = trim((string)($paper['due_date'] ?? ''));
$createdRaw  = trim((string)($paper['created_at'] ?? ''));
$dueTs       = $dueRaw !== '' ? strtotime($dueRaw) : false;
$createdTs   = $createdRaw !== '' ? strtotime($createdRaw) : false;
$isOverdue   = ($dueRaw !== '' && $dueRaw < date('Y-m-d') && !in_array($wpStatus, ['Approved', 'Final'], true));
?>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-light fw-bold">
        <i class="bi bi-person-check me-2"></i>Preparation, Review &amp; Timeline
    </div>
    <div class="card-body py-2 px-3">
        <div class="row g-2 small">
            <div class="col-md-3">
                <div class="text-muted">Prepared By</div>
                <div class="fw-semibold"><?= habWpH($preparedBy) ?></div>
            </div>
            <div class="col-md-3">
                <div class="text-muted">Reviewer</div>
                <div class="fw-semibold"><?= habWpH($reviewedBy) ?></div>
            </div>
            <div class="col-md-3">
                <div class="text-muted">Due Date</div>
                <div class="fw-semibold <?= $isOverdue ? 'text-danger' : '' ?>">
                    <?= $dueTs !== false ? habWpH(date('d M Y', $dueTs)) : '—' ?>
                    <?php if ($isOverdue): ?>
                        <span class="badge bg-danger ms-1">Overdue</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-md-3">
                <div class="text-muted">Created</div>
                <div class="fw-semibold"><?= $createdTs !== false ? habWpH(date('d M Y', $createdTs)) : '—' ?></div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>