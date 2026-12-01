<?php
// ======================================================
// HAB IT Solutions - VIEW AUDIT PLAN
// Displays comprehensive details of a specific audit plan
// including engagement context, schedule, objectives,
// scope, and planned audit procedures.
// ======================================================

if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
if (!function_exists('h')) {
    function h($value): string { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8'); }
}

$plan_id = filter_input(INPUT_GET, 'plan_id', FILTER_VALIDATE_INT);
if (!$plan_id || $plan_id <= 0) {
    $_SESSION['planning_flash'] = ['type' => 'danger', 'message' => 'Invalid audit plan identifier provided.'];
    header('Location: audit_planning_dashboard.php');
    exit;
}

$flash = $_SESSION['planning_flash'] ?? null;
unset($_SESSION['planning_flash']);

try {
    $stmt = $conn->prepare("
        SELECT ap.*, ae.engagement_title, ae.audit_year, ae.engagement_ref, ae.engagement_id, c.company_name, c.tin_no, c.industry
        FROM audit_plans ap
        LEFT JOIN audit_engagements ae ON ae.engagement_id = ap.engagement_id
        LEFT JOIN clients c ON c.client_id = ae.client_id
        WHERE ap.plan_id = ?
        LIMIT 1
    ");
    $stmt->execute([$plan_id]);
    $plan = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$plan) {
        $_SESSION['planning_flash'] = ['type' => 'warning', 'message' => 'The requested audit plan could not be found or has been archived.'];
        header('Location: audit_planning_dashboard.php');
        exit;
    }
} catch (PDOException $e) {
    error_log('HAB View Audit Plan Error: ' . $e->getMessage());
    die('Unable to retrieve audit plan details due to a database error.');
}

$status = trim((string)($plan['status'] ?? 'Draft'));
$badgeClass = match (strtolower($status)) {
    'draft' => 'warning text-dark',
    'approved', 'completed' => 'success',
    'in progress' => 'primary',
    default => 'secondary',
};

$pageTitle = 'Audit Plan Details - ' . ($plan['plan_title'] ?? 'Plan');
require_once __DIR__ . '/../../includes/header-1.php';
?>
<style>
.vp-main{flex:1 1 0!important;width:auto!important;max-width:none!important;min-width:0!important;margin:0!important;padding:0!important}
.vp-page{background:#f4f6f9;min-height:100vh;padding:10px 12px 18px;color:#2b3a50;font-size:12px}
.vp-wrap{max-width:1360px;margin:0 auto}
.vp-top{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:6px;margin-bottom:8px}
.vp-top h1{font-size:16px;font-weight:700;color:#0f1f38;margin:0}
.vp-sub{color:#5a6a82;font-size:11px}
.vp-page .btn{font-size:11.5px;padding:.2rem .55rem}
.vp-page .btn-main{background:#0f1f38;border-color:#0f1f38;color:#fff}.vp-page .btn-main:hover{background:#1b2f4f;border-color:#1b2f4f;color:#fff}
.vp-page .alert{padding:5px 10px;margin-bottom:8px;font-size:11.5px}
.vp-band{background:#fff;border:1px solid #dde3ec;border-left:3px solid #0f1f38;border-radius:4px;padding:6px 10px;margin-bottom:8px;display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:4px 12px}
.vp-band .cell span{display:block;color:#5a6a82;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.3px}
.vp-band .cell b{display:block;color:#0f1f38;font-size:12px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.vp-band .cell.wide{grid-column:span 2}
.vp-card{background:#fff;border:1px solid #dde3ec;border-top:2px solid #0f1f38;border-radius:4px;margin-bottom:8px}
.vp-head{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:6px 10px;border-bottom:1px solid #dde3ec;font-weight:700;color:#0f1f38;font-size:12px;background:#f8fafc}
.vp-body{padding:8px 10px;line-height:1.45;white-space:pre-line}
@media(max-width:991px){.vp-band{grid-template-columns:repeat(2,minmax(0,1fr))}.vp-band .cell.wide{grid-column:span 2}}
</style>

<div class="container-fluid"><div class="row">
    <?php require_once __DIR__ . '/../../includes/sidebar-1.php'; ?>
    <main class="vp-main content"><div class="vp-page"><div class="vp-wrap">

        <?php if ($flash): ?>
            <div class="alert alert-<?= h($flash['type']) ?> alert-dismissible fade show" role="alert">
                <?= h($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="vp-top">
            <div>
                <h1><i class="bi bi-file-earmark-text text-primary me-1"></i><?= h($plan['plan_title'] ?? 'Audit Plan Overview') ?></h1>
                <span class="vp-sub"><?= h($plan['engagement_ref'] ?? 'HAB-PLAN-' . $plan_id) ?> &middot; <?= h($plan['company_name'] ?? 'Unassigned Client') ?> &middot; <span class="badge bg-<?= $badgeClass ?>"><?= h($status) ?></span></span>
            </div>
            <div class="d-flex flex-wrap gap-1">
                <a href="edit_plan.php?plan_id=<?= (int)$plan_id ?>" class="btn btn-warning fw-semibold"><i class="bi bi-pencil-square me-1"></i>Edit Plan</a>
                <a href="planning_checklist.php?plan_id=<?= (int)$plan_id ?>" class="btn btn-main"><i class="bi bi-list-check me-1"></i>Checklist</a>
                <a href="audit_planning_dashboard.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Register</a>
            </div>
        </div>

        <div class="vp-band">
            <div class="cell wide"><span>Client</span><b><?= h($plan['company_name'] ?? 'Not provided') ?><?= !empty($plan['tin_no']) ? ' (' . h($plan['tin_no']) . ')' : '' ?></b></div>
            <div class="cell wide"><span>Engagement</span><b><?= h($plan['engagement_title'] ?? 'Not provided') ?></b></div>
            <div class="cell"><span>Audit Year</span><b><?= h($plan['audit_year'] ?? 'N/A') ?></b></div>
            <div class="cell"><span>Planned Date</span><b><?= !empty($plan['planned_date']) ? h(date('d M Y', strtotime($plan['planned_date']))) : 'Not scheduled' ?></b></div>
            <div class="cell"><span>Created</span><b><?= h($plan['created_at'] ?? 'Not recorded') ?></b></div>
            <div class="cell"><span>Updated</span><b><?= h($plan['updated_at'] ?? 'Never modified') ?></b></div>
        </div>

        <div class="vp-card">
            <div class="vp-head"><span><i class="bi bi-bullseye text-primary me-1"></i>Audit Objectives</span></div>
            <div class="vp-body"><?= h($plan['objectives'] ?: 'No specific audit objectives recorded for this plan.') ?></div>
        </div>

        <div class="vp-card">
            <div class="vp-head"><span><i class="bi bi-aspect-ratio text-primary me-1"></i>Audit Scope</span></div>
            <div class="vp-body"><?= h($plan['scope'] ?: 'No audit scope details recorded for this plan.') ?></div>
        </div>

        <div class="vp-card">
            <div class="vp-head"><span><i class="bi bi-list-task text-primary me-1"></i>Planned Audit Procedures &amp; Testing Steps</span></div>
            <div class="vp-body"><?= h($plan['procedures'] ?: 'No planned audit procedures recorded for this plan.') ?></div>
        </div>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-1">
            <a href="audit_planning_dashboard.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back to Register</a>
            <div class="d-flex gap-1">
                <?php if (!empty($plan['engagement_id'])): ?>
                    <a href="../engagements/view_engagement.php?id=<?= (int)$plan['engagement_id'] ?>" class="btn btn-outline-primary"><i class="bi bi-briefcase me-1"></i>Parent Engagement</a>
                <?php endif; ?>
                <a href="edit_plan.php?plan_id=<?= (int)$plan_id ?>" class="btn btn-main"><i class="bi bi-pencil-square me-1"></i>Modify Plan</a>
            </div>
        </div>

    </div></div></main>
</div></div>
<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>