<?php
// ============================================================================
// 1. INIT & AUTHENTICATION
// Configures error reporting, session/auth check, and PDO exception mode.
// ============================================================================
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);


// ============================================================================
// 2. HELPERS & FILTER INPUTS
// Escaping helper, filter parameters, status/risk maps, and flash alerts.
// ============================================================================
if (!function_exists('habWpH')) {
    function habWpH($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$client_id = filter_input(INPUT_GET, 'client_id', FILTER_VALIDATE_INT);
if (!$client_id) {
    $client_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
}
$client_id = ($client_id && $client_id > 0) ? $client_id : null;

$search       = trim((string)($_GET['q'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$riskFilter   = trim((string)($_GET['risk'] ?? ''));

$allowedStatuses = ['Draft', 'Prepared', 'Under Review', 'Reviewed', 'Approved', 'Final'];
$allowedRisks    = ['Low', 'Medium', 'High'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
if (!in_array($riskFilter, $allowedRisks, true)) {
    $riskFilter = '';
}

$editableStatuses = ['', 'Draft', 'Prepared']; // must match edit_workingpaper.php

$statusColors = [
    'Draft'        => 'secondary',
    'Prepared'     => 'primary',
    'Under Review' => 'warning',
    'Reviewed'     => 'info',
    'Approved'     => 'success',
    'Final'        => 'success',
];
$riskColors  = ['Low' => 'success', 'Medium' => 'warning', 'High' => 'danger'];
$conclColors = [
    'Pending'          => 'secondary',
    'Satisfactory'     => 'success',
    'Exceptions Noted' => 'warning',
    'Unsatisfactory'   => 'danger',
];

$flashMessages = [
    'created' => 'Working paper created successfully.',
    'updated' => 'Working paper updated successfully.',
    'deleted' => 'Working paper deleted successfully.',
];
$flash = $flashMessages[$_GET['success'] ?? ''] ?? '';

$clients      = [];
$client       = null;
$papers       = [];
$stats        = ['total' => 0, 'draft' => 0, 'progress' => 0, 'completed' => 0];
$total        = 0;
$errorMessage = '';
$perPage      = 25;
$page         = max(1, (int)($_GET['page'] ?? 1));
$totalPages   = 1;


// ============================================================================
// 3. QUERY BUILDER, CSV EXPORT & PAGINATION
// Fetches working papers, serves formula-safe CSV, and computes summary stats.
// ============================================================================
try {
    $clients = $conn->query("
        SELECT client_id, company_name
        FROM clients
        ORDER BY company_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    if ($client_id) {
        $stmt = $conn->prepare("
            SELECT client_id, company_name
            FROM clients
            WHERE client_id = ?
            LIMIT 1
        ");
        $stmt->execute([$client_id]);
        $client = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$client) {
            http_response_code(404);
            exit('Selected client was not found.');
        }
    }

    $fromSql = "
        FROM working_papers wp
        INNER JOIN audit_engagements e ON e.engagement_id = wp.engagement_id
        INNER JOIN clients c ON c.client_id = e.client_id
        LEFT JOIN users up ON up.user_id = wp.prepared_by
        LEFT JOIN users ur ON ur.user_id = COALESCE(wp.reviewed_by, wp.reviewer_user_id)
    ";
    $where = " WHERE COALESCE(e.is_deleted, 0) = 0";
    $params = [];

    if ($client_id) {
        $where .= " AND e.client_id = ?";
        $params[] = $client_id;
    }
    if ($statusFilter !== '') {
        $where .= " AND wp.status = ?";
        $params[] = $statusFilter;
    }
    if ($riskFilter !== '') {
        $where .= " AND wp.risk_level = ?";
        $params[] = $riskFilter;
    }
    if ($search !== '') {
        $where .= " AND (
            wp.reference_no LIKE ? OR wp.title LIKE ? OR wp.description LIKE ?
            OR wp.audit_area LIKE ? OR wp.account_name LIKE ? OR e.engagement_title LIKE ?
            OR e.engagement_ref LIKE ? OR c.company_name LIKE ?
        )";
        $term = '%' . $search . '%';
        for ($i = 0; $i < 8; $i++) {
            $params[] = $term;
        }
    }

    $selectSql = "
        SELECT
            wp.working_paper_id, wp.reference_no, wp.title, wp.description, wp.status,
            wp.created_at, wp.audit_area, wp.account_name, wp.risk_level, wp.conclusion,
            wp.due_date, wp.difference_amount, wp.currency,
            e.engagement_title, e.engagement_ref, e.audit_year,
            c.client_id, c.company_name,
            NULLIF(TRIM(CONCAT_WS(' ', up.first_name, up.last_name)), '') AS prepared_name,
            NULLIF(TRIM(CONCAT_WS(' ', ur.first_name, ur.last_name)), '') AS reviewer_name,
            (SELECT COUNT(*) FROM working_paper_items i WHERE i.working_paper_id = wp.working_paper_id) AS item_count,
            (SELECT COUNT(*) FROM working_paper_items i WHERE i.working_paper_id = wp.working_paper_id
                AND i.status IN ('Open', 'In Progress')) AS open_items
    ";
    $orderSql = " ORDER BY wp.working_paper_id DESC";

    if (($_GET['export'] ?? '') === 'csv') {
        $stmt = $conn->prepare($selectSql . $fromSql . $where . $orderSql);
        $stmt->execute($params);

        $safe = function ($v) {
            $v = (string)($v ?? '');
            return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;
        };

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="working_papers_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'Reference', 'Client', 'Title', 'Audit Area', 'Engagement', 'Risk',
            'Conclusion', 'Prepared By', 'Reviewer', 'Status', 'Items', 'Open Items',
            'Difference', 'Currency', 'Due Date', 'Created'
        ]);

        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($out, array_map($safe, [
                $r['reference_no'], $r['company_name'], $r['title'], $r['audit_area'],
                $r['engagement_title'], $r['risk_level'], $r['conclusion'], $r['prepared_name'],
                $r['reviewer_name'], $r['status'], $r['item_count'], $r['open_items'],
                $r['difference_amount'], $r['currency'], $r['due_date'], $r['created_at'],
            ]));
        }
        fclose($out);
        exit;
    }

    $statSql = "
        SELECT wp.status, COUNT(*) AS n
        FROM working_papers wp
        INNER JOIN audit_engagements e ON e.engagement_id = wp.engagement_id
        WHERE COALESCE(e.is_deleted, 0) = 0" . ($client_id ? " AND e.client_id = ?" : "") . "
        GROUP BY wp.status
    ";
    $stmt = $conn->prepare($statSql);
    $stmt->execute($client_id ? [$client_id] : []);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $n = (int)$r['n'];
        $s = (string)$r['status'];
        $stats['total'] += $n;
        if ($s === '' || $s === 'Draft') {
            $stats['draft'] += $n;
        } elseif (in_array($s, ['Prepared', 'Under Review', 'Reviewed'], true)) {
            $stats['progress'] += $n;
        } elseif (in_array($s, ['Approved', 'Final'], true)) {
            $stats['completed'] += $n;
        }
    }

    $stmt = $conn->prepare("SELECT COUNT(*) " . $fromSql . $where);
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $stmt = $conn->prepare(
        $selectSql . $fromSql . $where . $orderSql
        . " LIMIT " . (int)$perPage . " OFFSET " . (int)$offset
    );
    $stmt->execute($params);
    $papers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('HAB WORKING PAPER REGISTER ERROR: ' . $e->getMessage());
    $errorMessage = 'Unable to load working papers. Please contact the system administrator.';
}


// ============================================================================
// 4. URL HELPERS & HEADER
// Builds pagination/export URLs preserving active filters and loads header.
// ============================================================================
$filterQuery = array_filter([
    'client_id' => $client_id,
    'q'         => $search,
    'status'    => $statusFilter,
    'risk'      => $riskFilter,
], function ($v) {
    return $v !== null && $v !== '';
});

$pageUrl    = function (int $p) use ($filterQuery) {
    return 'list.php?' . http_build_query($filterQuery + ['page' => $p]);
};
$exportUrl  = 'list.php?' . http_build_query($filterQuery + ['export' => 'csv']);
$hasFilters = ($search !== '' || $statusFilter !== '' || $riskFilter !== '');
$colCount   = $client_id ? 6 : 7;

$pageTitle = 'Working Paper Register';
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.wp-page{max-width:1680px;margin:auto;font-size:12px;color:#344054}
.wp-heading{background:linear-gradient(120deg,#12304a,#285d83);color:#fff;border-radius:10px;padding:14px 18px;margin-bottom:12px}
.wp-heading h3{font-size:17px;font-weight:700;margin-bottom:2px}
.wp-heading .subtitle{color:rgba(255,255,255,.78);font-size:11px;letter-spacing:.25px}
.wp-stat{background:#fff;border:1px solid #e5eaf0;border-radius:9px;padding:10px 13px;height:100%;display:flex;align-items:center;gap:10px;box-shadow:0 2px 8px rgba(20,45,75,.03)}
.wp-stat .ico{width:34px;height:34px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:16px;flex-shrink:0}
.wp-stat .num{font-size:18px;font-weight:700;color:#193b60;line-height:1}
.wp-stat .lbl{font-size:10px;color:#788697;text-transform:uppercase;letter-spacing:.35px;margin-top:2px}
.wp-panel{background:#fff;border:1px solid #e5eaf0;border-radius:10px;box-shadow:0 2px 8px rgba(20,45,75,.03);margin-bottom:14px;overflow:hidden}
.wp-panel-header{padding:10px 14px;border-bottom:1px solid #e9edf2;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px}
.wp-panel-header strong{color:#193b60;font-size:13px}
.wp-filter{padding:10px 14px;background:#fbfcfe;border-bottom:1px solid #e9edf2}
.wp-filter label{font-size:11px;font-weight:600;color:#475467;margin-bottom:3px}
.wp-page .form-control,.wp-page .form-select{font-size:11.5px;min-height:31px;padding:4px 8px}
.wp-page .btn{font-size:11.5px;font-weight:500}
.wp-table{margin-bottom:0;min-width:980px}
.wp-table thead th{background:#f4f7fa;color:#344b64;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.25px;padding:7px 8px;white-space:nowrap;border-bottom:1px solid #e5eaf0}
.wp-table tbody td{padding:6px 8px;vertical-align:middle;border-color:#edf0f4;white-space:nowrap}
.wp-table tbody tr:hover{background:#f9fbfd}
.wp-reference{font-weight:700;color:#245b83}
.wp-id-tag{font-size:10.5px;color:#8492a3;margin-left:3px}
.wp-cell-truncate{max-width:240px;overflow:hidden;text-overflow:ellipsis;display:inline-block;vertical-align:bottom}
.wp-title-link{font-weight:600;color:#273b50;text-decoration:none}
.wp-title-link:hover{color:#1d4ed8;text-decoration:underline}
.wp-meta-inline{font-size:10.5px;color:#788697;margin-left:5px}
.wp-client-name{font-weight:700;color:#193b60;max-width:165px;overflow:hidden;text-overflow:ellipsis;display:inline-block;vertical-align:bottom}
.wp-badge{font-size:10px;padding:3px 7px;font-weight:600;border-radius:12px}
.wp-count{background:#edf3f8;color:#285779;border:1px solid #dce7f0;border-radius:12px;padding:3px 9px;font-size:11px;font-weight:600}
.wp-client-context{background:#f0f6fc;border:1px solid #d8e7f5;border-radius:8px;padding:8px 14px;margin-bottom:12px}
.wp-client-context .client-name{color:#193b60;font-weight:700;font-size:13px}
.wp-actions{display:inline-flex;gap:4px;flex-wrap:nowrap}
.wp-actions .btn{padding:2px 6px;font-size:11px}
.wp-empty{text-align:center;padding:32px 12px!important;color:#788697;white-space:normal!important}
.wp-empty i{font-size:28px;display:block;margin-bottom:8px;color:#aab7c5}
@media(max-width:768px){.wp-heading{padding:12px 14px}.wp-heading h3{font-size:15px}.wp-filter,.wp-panel-header{padding:10px 12px}}
</style>

<!-- ========================================================================
     5. SINGLE-ROW REGISTER VIEW
     Compact banner, alerts, stats, filters, and single-row table.
     ======================================================================== -->
<div class="wp-page">

    <div class="wp-heading">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <div class="subtitle">AUDIT DOCUMENTATION &amp; ENGAGEMENT MANAGEMENT</div>
                <h3><i class="bi bi-folder2-open me-2"></i>Working Paper Register</h3>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <?php if ($total > 0): ?>
                    <a href="<?= habWpH($exportUrl) ?>" class="btn btn-outline-light btn-sm">
                        <i class="bi bi-file-earmark-spreadsheet me-1"></i>Export CSV
                    </a>
                <?php endif; ?>
                <a href="create_workingpaper.php<?= $client_id ? '?client_id=' . (int)$client_id : '' ?>" class="btn btn-warning btn-sm">
                    <i class="bi bi-plus-lg me-1"></i>Create Working Paper
                </a>
            </div>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-success alert-dismissible fade show py-2 border-0 mb-2" role="alert">
            <i class="bi bi-check-circle me-2"></i><?= habWpH($flash) ?>
            <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if ($errorMessage): ?>
        <div class="alert alert-danger py-2 mb-2"><i class="bi bi-exclamation-triangle me-2"></i><?= habWpH($errorMessage) ?></div>
    <?php endif; ?>

    <div class="row g-2 mb-2">
        <div class="col-6 col-lg-3">
            <div class="wp-stat"><div class="ico" style="background:#e8f0f8;color:#245b83"><i class="bi bi-files"></i></div>
                <div><div class="num"><?= (int)$stats['total'] ?></div><div class="lbl">Total papers</div></div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="wp-stat"><div class="ico" style="background:#eef0f3;color:#667085"><i class="bi bi-pencil-square"></i></div>
                <div><div class="num"><?= (int)$stats['draft'] ?></div><div class="lbl">Draft</div></div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="wp-stat"><div class="ico" style="background:#fff4e0;color:#b7791f"><i class="bi bi-hourglass-split"></i></div>
                <div><div class="num"><?= (int)$stats['progress'] ?></div><div class="lbl">Prepared / In review</div></div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="wp-stat"><div class="ico" style="background:#e6f6ec;color:#1e7e45"><i class="bi bi-patch-check"></i></div>
                <div><div class="num"><?= (int)$stats['completed'] ?></div><div class="lbl">Approved / Final</div></div></div>
        </div>
    </div>

    <?php if ($client): ?>
        <div class="wp-client-context d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-building fs-5 text-primary"></i>
                <span class="client-name"><?= habWpH($client['company_name']) ?></span>
                <span class="text-muted small">(Client ID: #<?= (int)$client['client_id'] ?>)</span>
            </div>
            <a href="list.php" class="btn btn-outline-primary btn-sm py-1 px-2">
                <i class="bi bi-arrow-left-right me-1"></i>All Clients
            </a>
        </div>
    <?php endif; ?>

    <div class="wp-panel">
        <div class="wp-panel-header">
            <strong><i class="bi bi-list-check me-2"></i>Working Paper Records</strong>
            <span class="wp-count"><?= (int)$total ?> Record<?= $total === 1 ? '' : 's' ?></span>
        </div>

        <div class="wp-filter">
            <form method="GET" action="list.php">
                <div class="row g-2 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label>Client</label>
                        <select name="client_id" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">-- All Clients --</option>
                            <?php foreach ($clients as $c): ?>
                                <option value="<?= (int)$c['client_id'] ?>" <?= (int)$client_id === (int)$c['client_id'] ? 'selected' : '' ?>>
                                    <?= habWpH($c['company_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <label>Search</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white py-0"><i class="bi bi-search"></i></span>
                            <input type="text" name="q" class="form-control" value="<?= habWpH($search) ?>"
                                   placeholder="Reference, title, area, client...">
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label>Status</label>
                        <select name="status" class="form-select form-select-sm">
                            <option value="">All Statuses</option>
                            <?php foreach ($allowedStatuses as $s): ?>
                                <option value="<?= habWpH($s) ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= habWpH($s) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label>Risk level</label>
                        <select name="risk" class="form-select form-select-sm">
                            <option value="">All Risks</option>
                            <?php foreach ($allowedRisks as $r): ?>
                                <option value="<?= habWpH($r) ?>" <?= $riskFilter === $r ? 'selected' : '' ?>><?= habWpH($r) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-12">
                        <div class="d-flex gap-1">
                            <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="bi bi-funnel me-1"></i>Apply</button>
                            <a href="list.php<?= $client_id ? '?client_id=' . (int)$client_id : '' ?>" class="btn btn-outline-secondary btn-sm" title="Clear filters">
                                <i class="bi bi-arrow-counterclockwise"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover wp-table">
                <thead>
                    <tr>
                        <th>Ref / ID</th>
                        <?php if (!$client_id): ?><th>Client</th><?php endif; ?>
                        <th>Working Paper &amp; Items</th>
                        <th>Engagement</th>
                        <th>Risk / Conclusion</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($papers): ?>
                    <?php foreach ($papers as $paper): ?>
                        <?php
                        $status    = trim((string)($paper['status'] ?? '')) ?: 'Draft';
                        $badge     = $statusColors[$status] ?? 'secondary';
                        $reference = !empty($paper['reference_no']) ? $paper['reference_no']
                                   : 'WP-' . str_pad((string)$paper['working_paper_id'], 5, '0', STR_PAD_LEFT);
                        $risk      = (string)($paper['risk_level'] ?? '');
                        $concl     = (string)($paper['conclusion'] ?? '');
                        $canEdit   = in_array((string)($paper['status'] ?? ''), $editableStatuses, true);
                        $id        = (int)$paper['working_paper_id'];
                        $areaSub   = trim((string)($paper['audit_area'] ?? '') . (!empty($paper['account_name']) ? ' · ' . $paper['account_name'] : ''));
                        ?>
                        <tr>
                            <td>
                                <span class="wp-reference"><?= habWpH($reference) ?></span>
                                <span class="wp-id-tag">#<?= $id ?></span>
                            </td>

                            <?php if (!$client_id): ?>
                                <td>
                                    <a href="list.php?client_id=<?= (int)$paper['client_id'] ?>"
                                       class="text-decoration-none wp-client-name wp-cell-truncate"
                                       title="<?= habWpH($paper['company_name']) ?>">
                                        <?= habWpH($paper['company_name']) ?>
                                    </a>
                                </td>
                            <?php endif; ?>

                            <td>
                                <a href="view_workingpaper.php?working_paper_id=<?= $id ?>"
                                   class="wp-title-link wp-cell-truncate"
                                   title="<?= habWpH($paper['title'] . ($areaSub !== '' ? ' — ' . $areaSub : '')) ?>">
                                    <?= habWpH($paper['title']) ?>
                                </a>
                                <span class="wp-meta-inline">
                                    [<?= (int)$paper['item_count'] ?><?= (int)$paper['open_items'] > 0 ? ', ' . (int)$paper['open_items'] . ' open' : '' ?>]
                                </span>
                            </td>

                            <td>
                                <span class="wp-cell-truncate" title="<?= habWpH($paper['engagement_title'] . ' (' . $paper['engagement_ref'] . ')') ?>">
                                    <?= habWpH($paper['engagement_title']) ?>
                                </span>
                                <?php if ($paper['audit_year']): ?>
                                    <span class="wp-meta-inline"><?= habWpH($paper['audit_year']) ?></span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?php if ($risk !== ''): ?>
                                    <span class="badge bg-<?= habWpH($riskColors[$risk] ?? 'secondary') ?> wp-badge"><?= habWpH($risk) ?></span>
                                <?php endif; ?>
                                <?php if ($concl !== ''): ?>
                                    <span class="badge bg-<?= habWpH($conclColors[$concl] ?? 'secondary') ?> wp-badge"><?= habWpH($concl) ?></span>
                                <?php endif; ?>
                                <?php if ($risk === '' && $concl === ''): ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>

                            <td><span class="badge bg-<?= habWpH($badge) ?> wp-badge"><?= habWpH($status) ?></span></td>

                            <td class="text-end">
                                <div class="wp-actions justify-content-end">
                                    <a href="view_workingpaper.php?working_paper_id=<?= $id ?>" class="btn btn-outline-primary" title="View">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <?php if ($canEdit): ?>
                                        <a href="edit_workingpaper.php?id=<?= $id ?>&client_id=<?= (int)$paper['client_id'] ?>" class="btn btn-outline-secondary" title="Edit">
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                    <?php else: ?>
                                        <span class="btn btn-outline-secondary disabled" title="Locked: status is <?= habWpH($status) ?>">
                                            <i class="bi bi-lock"></i>
                                        </span>
                                    <?php endif; ?>
                                    <a href="delete_workingpaper.php?id=<?= $id ?>&client_id=<?= (int)$paper['client_id'] ?>" class="btn btn-outline-danger" title="Delete">
                                        <i class="bi bi-trash"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="<?= (int)$colCount ?>" class="wp-empty">
                            <i class="bi bi-folder2-open"></i>
                            <strong class="d-block">No Working Papers Found</strong>
                            <div class="small mt-1">
                                <?php if ($hasFilters): ?>
                                    No records match your current search or filters.
                                <?php elseif ($client_id): ?>
                                    No working papers have been recorded for this client's audit engagements.
                                <?php else: ?>
                                    No working paper records are available. Use the Create Working Paper button above to add one.
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="px-3 py-2 border-top bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="text-muted small">
                <?php if ($total > 0): ?>
                    Showing <?= (int)(($page - 1) * $perPage + 1) ?>&ndash;<?= (int)(($page - 1) * $perPage + count($papers)) ?>
                    of <?= (int)$total ?> working papers
                <?php else: ?>
                    No records to display
                <?php endif; ?>
            </span>

            <?php if ($totalPages > 1): ?>
                <nav aria-label="Working paper pages">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= habWpH($pageUrl(max(1, $page - 1))) ?>">&laquo;</a>
                        </li>
                        <?php
                        $start = max(1, $page - 2);
                        $end   = min($totalPages, $page + 2);
                        if ($start > 1) {
                            echo '<li class="page-item"><a class="page-link" href="' . habWpH($pageUrl(1)) . '">1</a></li>'
                               . ($start > 2 ? '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>' : '');
                        }
                        for ($p = $start; $p <= $end; $p++) {
                            echo '<li class="page-item ' . ($p === $page ? 'active' : '') . '"><a class="page-link" href="' . habWpH($pageUrl($p)) . '">' . $p . '</a></li>';
                        }
                        if ($end < $totalPages) {
                            echo ($end < $totalPages - 1 ? '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>' : '')
                               . '<li class="page-item"><a class="page-link" href="' . habWpH($pageUrl($totalPages)) . '">' . $totalPages . '</a></li>';
                        }
                        ?>
                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= habWpH($pageUrl(min($totalPages, $page + 1))) ?>">&raquo;</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>

            <span class="text-muted small">HAB Audit ERP | Audit Documentation</span>
        </div>
    </div>

</div>

<?php
// ============================================================================
// 6. FOOTER
// Includes shared layout footer.
// ============================================================================
require_once __DIR__ . '/../../includes/footer-1.php';
?>