<?php
declare(strict_types=1);

/**
 * HAB AUDIT ERP
 * Professional Audit Workflow Management Dashboard
 *
 * Compatible with the existing audit_workflow table.
 */

// ==================================================
// 1. ERROR HANDLING
// ==================================================

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

$logFile = __DIR__ . '/workflow_error.log';
if (@is_writable(__DIR__) || @is_writable($logFile)) {
    @ini_set('error_log', $logFile);
}

// ==================================================
// 2. AUTHENTICATION AND DATABASE
// ==================================================

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

if (!isset($conn) || !($conn instanceof PDO)) {
    exit('Database connection is not available.');
}

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

// ==================================================
// 3. HELPER FUNCTIONS
// ==================================================

if (!function_exists('workflowDashboardH')) {
    function workflowDashboardH($value): string
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}

if (!function_exists('workflowDashboardStatusClass')) {
    function workflowDashboardStatusClass(string $status): string
    {
        return match (strtolower(trim($status))) {
            'pending'  => 'status-pending',
            'approved' => 'status-approved',
            'rejected' => 'status-rejected',
            'returned' => 'status-returned',
            default    => 'status-default',
        };
    }
}

if (!function_exists('workflowDashboardDate')) {
    function workflowDashboardDate($date): string
    {
        if (empty($date)) {
            return '—';
        }

        try {
            return (new DateTime((string)$date))->format('d M Y, H:i');
        } catch (Throwable $e) {
            return '—';
        }
    }
}

// ==================================================
// 4. DASHBOARD URLS
// ==================================================

$scriptDirectory = rtrim(
    str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? ''))),
    '/'
);

$approveBaseUrl = ($scriptDirectory !== '' ? $scriptDirectory : '') . '/approve.php';

// ==================================================
// 5. SEARCH AND FILTER INPUTS
// ==================================================

$search = substr(trim((string)($_GET['q'] ?? '')), 0, 200);

$allowedStatuses = [
    'Pending',
    'Approved',
    'Rejected',
    'Returned',
];

$statusFilter = trim((string)($_GET['status'] ?? ''));
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

$pageInput = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = ($pageInput !== false && $pageInput !== null && $pageInput > 0)
    ? $pageInput
    : 1;

$perPage = 20;
$offset = 0;

// ==================================================
// 6. FLASH MESSAGE
// ==================================================

$flashMessage = (string)($_SESSION['workflow_message'] ?? '');
unset($_SESSION['workflow_message']);

// ==================================================
// 7. INITIALIZE DASHBOARD DATA
// ==================================================

$summary = [
    'total'    => 0,
    'pending'  => 0,
    'approved' => 0,
    'returned' => 0,
    'rejected' => 0,
];

$workflows = [];
$filteredTotal = 0;
$totalPages = 1;
$databaseError = false;

// ==================================================
// 8. LOAD WORKFLOW DATA
// ==================================================

try {
    $summarySql = "
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN status = 'Pending'  THEN 1 ELSE 0 END), 0) AS pending,
            COALESCE(SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END), 0) AS approved,
            COALESCE(SUM(CASE WHEN status = 'Returned' THEN 1 ELSE 0 END), 0) AS returned,
            COALESCE(SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END), 0) AS rejected
        FROM audit_workflow
    ";

    $summaryRow = $conn->query($summarySql)->fetch();
    if ($summaryRow) {
        foreach ($summary as $key => $value) {
            $summary[$key] = (int)($summaryRow[$key] ?? 0);
        }
    }

    $where = [];
    $params = [];

    if ($statusFilter !== '') {
        $where[] = 'status = :status';
        $params[':status'] = $statusFilter;
    }

    if ($search !== '') {
        $where[] = "(
            module_type LIKE :q_module
            OR CAST(record_id AS CHAR) LIKE :q_record
            OR current_stage LIKE :q_stage
            OR status LIKE :q_status
            OR submitted_by LIKE :q_submitter
            OR assigned_to LIKE :q_assignee
        )";

        $like = '%' . $search . '%';
        $params[':q_module']    = $like;
        $params[':q_record']    = $like;
        $params[':q_stage']     = $like;
        $params[':q_status']    = $like;
        $params[':q_submitter'] = $like;
        $params[':q_assignee']  = $like;
    }

    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

    $countSql = "SELECT COUNT(*) FROM audit_workflow {$whereSql}";
    $countStmt = $conn->prepare($countSql);
    foreach ($params as $key => $value) {
        $countStmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $countStmt->execute();
    $filteredTotal = (int)$countStmt->fetchColumn();

    $totalPages = max(1, (int)ceil($filteredTotal / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $listSql = "
        SELECT
            id,
            module_type,
            record_id,
            current_stage,
            status,
            submitted_by,
            assigned_to,
            submitted_at,
            updated_at
        FROM audit_workflow
        {$whereSql}
        ORDER BY
            CASE
                WHEN status = 'Pending' THEN 0
                ELSE 1
            END,
            submitted_at DESC,
            id DESC
        LIMIT :limit OFFSET :offset
    ";

    $listStmt = $conn->prepare($listSql);
    foreach ($params as $key => $value) {
        $listStmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $listStmt->execute();

    $workflows = $listStmt->fetchAll();
} catch (Throwable $e) {
    error_log('HAB AUDIT ERP Workflow Dashboard: ' . $e->getMessage());
    $databaseError = true;
}

// ==================================================
// 9. PAGINATION URL
// ==================================================

$queryBase = [];
if ($search !== '') {
    $queryBase['q'] = $search;
}
if ($statusFilter !== '') {
    $queryBase['status'] = $statusFilter;
}

$pageUrl = static function (int $targetPage) use ($queryBase): string {
    $params = $queryBase;
    $params['page'] = $targetPage;
    return '?' . http_build_query($params);
};

// ==================================================
// 10. PAGE HEADER
// ==================================================

$pageTitle = 'Audit Workflow Dashboard';
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.workflow-page {
    max-width: 1500px;
    margin: 0 auto;
    padding: 24px 18px 40px;
    color: #1f2937;
}

.workflow-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 18px;
    margin-bottom: 24px;
}

.workflow-heading h1 {
    font-size: 26px;
    font-weight: 750;
    letter-spacing: -.5px;
    margin: 0 0 6px;
    color: #172033;
}

.workflow-heading p {
    margin: 0;
    color: #64748b;
    font-size: 14px;
}

.workflow-eyebrow {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.1px;
    text-transform: uppercase;
    color: #64748b;
    margin-bottom: 7px;
}

.workflow-print {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 14px;
    border: 1px solid #dbe2ea;
    border-radius: 9px;
    background: #fff;
    color: #334155;
    font-size: 13px;
    font-weight: 650;
    cursor: pointer;
}

.workflow-stats {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 22px;
}

.workflow-stat {
    background: #fff;
    border: 1px solid #e5eaf0;
    border-radius: 13px;
    padding: 17px 18px;
    box-shadow: 0 2px 8px rgba(15,23,42,.035);
}

.stat-label {
    font-size: 12px;
    color: #64748b;
    font-weight: 650;
    margin-bottom: 9px;
}

.stat-value {
    font-size: 27px;
    line-height: 1.1;
    font-weight: 750;
    color: #172033;
    font-variant-numeric: tabular-nums;
}

.stat-note {
    font-size: 11px;
    color: #94a3b8;
    margin-top: 7px;
}

.stat-pending  { border-top: 3px solid #d97706; }
.stat-approved { border-top: 3px solid #16a34a; }
.stat-returned { border-top: 3px solid #64748b; }
.stat-rejected { border-top: 3px solid #dc2626; }

.workflow-panel {
    background: #fff;
    border: 1px solid #e5eaf0;
    border-radius: 14px;
    box-shadow: 0 3px 12px rgba(15,23,42,.04);
    overflow: hidden;
}

.workflow-panel-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 19px 20px;
    border-bottom: 1px solid #edf0f4;
}

.workflow-panel-head h2 {
    font-size: 16px;
    font-weight: 750;
    margin: 0;
    color: #172033;
}

.workflow-panel-head span {
    font-size: 12px;
    color: #64748b;
}

.workflow-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    padding: 15px 20px;
    border-bottom: 1px solid #edf0f4;
    background: #fbfcfd;
}

.workflow-filters input,
.workflow-filters select {
    height: 38px;
    border: 1px solid #d8e0e8;
    border-radius: 8px;
    padding: 0 11px;
    background: #fff;
    color: #334155;
    font-size: 13px;
    min-width: 170px;
}

.workflow-filters input {
    flex: 1;
    min-width: 230px;
}

.workflow-filters button,
.workflow-filters a {
    height: 38px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 15px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 650;
    text-decoration: none;
    cursor: pointer;
}

.workflow-filters button {
    border: 1px solid #1e40af;
    background: #1e40af;
    color: #fff;
}

.workflow-filters button:hover {
    background: #1d4ed8;
}

.workflow-filters a {
    border: 1px solid #d8e0e8;
    background: #fff;
    color: #475569;
}

.workflow-alert {
    margin: 16px 20px 0;
    padding: 11px 14px;
    border-radius: 8px;
    background: #ecfdf5;
    border: 1px solid #bbf7d0;
    color: #166534;
    font-size: 13px;
}

.workflow-error {
    margin: 16px 20px;
    padding: 13px 15px;
    border-radius: 8px;
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
    font-size: 13px;
}

.workflow-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.workflow-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 980px;
}

.workflow-table th {
    padding: 12px 14px;
    text-align: left;
    background: #f8fafc;
    color: #64748b;
    font-size: 10px;
    letter-spacing: .65px;
    text-transform: uppercase;
    font-weight: 750;
    white-space: nowrap;
    border-bottom: 1px solid #e9edf2;
}

.workflow-table td {
    padding: 14px;
    border-bottom: 1px solid #f0f2f5;
    font-size: 12.5px;
    color: #334155;
    vertical-align: middle;
}

.workflow-table tbody tr:hover {
    background: #fbfdff;
}

.workflow-id {
    font-weight: 750;
    color: #64748b;
    font-variant-numeric: tabular-nums;
}

.workflow-module {
    font-weight: 700;
    color: #1e293b;
}

.workflow-muted {
    display: block;
    color: #94a3b8;
    font-size: 11px;
    margin-top: 4px;
}

.workflow-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 750;
    white-space: nowrap;
}

.workflow-status::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.status-pending  { background: #fff7ed; color: #c2410c; }
.status-approved { background: #ecfdf5; color: #15803d; }
.status-rejected { background: #fef2f2; color: #b91c1c; }
.status-returned { background: #f1f5f9; color: #475569; }
.status-default  { background: #f1f5f9; color: #475569; }

.workflow-action {
    min-width: 85px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 8px 12px;
    border-radius: 7px;
    text-decoration: none;
    font-size: 11px;
    font-weight: 750;
    white-space: nowrap;
    transition: all .2s ease;
}

.workflow-action-review {
    background: #1e40af;
    color: #fff;
    border: 1px solid #1e40af;
}

.workflow-action-review:hover {
    background: #1d4ed8;
    color: #fff;
    transform: translateY(-1px);
}

.workflow-action-view {
    background: #f1f5f9;
    color: #334155;
    border: 1px solid #e2e8f0;
}

.workflow-action-view:hover {
    background: #e2e8f0;
    color: #1e293b;
}

.workflow-empty {
    text-align: center;
    padding: 48px 18px !important;
    color: #64748b !important;
}

.workflow-empty strong {
    display: block;
    color: #334155;
    font-size: 14px;
    margin-bottom: 5px;
}

.workflow-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 14px;
    padding: 15px 20px;
}

.workflow-count {
    font-size: 12px;
    color: #64748b;
}

.workflow-pagination {
    display: flex;
    align-items: center;
    gap: 5px;
}

.workflow-pagination a,
.workflow-pagination span {
    min-width: 31px;
    height: 31px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 8px;
    border: 1px solid #e2e8f0;
    border-radius: 7px;
    color: #475569;
    text-decoration: none;
    font-size: 12px;
}

.workflow-pagination .current {
    background: #1e40af;
    border-color: #1e40af;
    color: #fff;
    font-weight: 750;
}

.workflow-pagination .disabled {
    opacity: .4;
}

@media(max-width:1050px) {
    .workflow-stats {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media(max-width:650px) {
    .workflow-page {
        padding: 17px 10px 28px;
    }

    .workflow-heading {
        flex-direction: column;
    }

    .workflow-heading h1 {
        font-size: 22px;
    }

    .workflow-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 9px;
    }

    .workflow-stat {
        padding: 14px;
    }

    .stat-value {
        font-size: 23px;
    }

    .workflow-panel-head {
        padding: 15px;
    }

    .workflow-filters {
        padding: 12px;
    }

    .workflow-filters input {
        min-width: 100%;
        width: 100%;
    }

    .workflow-filters select {
        flex: 1;
    }

    .workflow-footer {
        align-items: flex-start;
        flex-direction: column;
    }

    .workflow-pagination {
        flex-wrap: wrap;
    }
}

@media print {
    .workflow-print,
    .workflow-filters,
    .workflow-pagination,
    .workflow-action {
        display: none !important;
    }

    .workflow-page {
        max-width: none;
        padding: 0;
    }

    .workflow-panel,
    .workflow-stat {
        box-shadow: none;
    }

    .workflow-table {
        min-width: 0;
    }

    .workflow-table th,
    .workflow-table td {
        font-size: 9px;
        padding: 7px;
    }
}
</style>

<div class="workflow-page">
    <div class="workflow-heading">
        <div>
            <div class="workflow-eyebrow">
                HAB Audit ERP · Engagement Control
            </div>
            <h1>Audit Workflow</h1>
            <p>
                Monitor submissions, review assignments and approval progress across audit engagements.
            </p>
        </div>

        <button
            type="button"
            class="workflow-print"
            onclick="window.print()"
        >
            Print Dashboard
        </button>
    </div>

    <?php if ($databaseError): ?>
        <div class="workflow-error">
            Unable to load workflow information. Please contact the system administrator.
        </div>
    <?php else: ?>
        <section class="workflow-stats">
            <div class="workflow-stat">
                <div class="stat-label">Total Submissions</div>
                <div class="stat-value"><?= number_format($summary['total']) ?></div>
                <div class="stat-note">All workflow records</div>
            </div>

            <div class="workflow-stat stat-pending">
                <div class="stat-label">Pending Review</div>
                <div class="stat-value"><?= number_format($summary['pending']) ?></div>
                <div class="stat-note">Awaiting action</div>
            </div>

            <div class="workflow-stat stat-approved">
                <div class="stat-label">Approved</div>
                <div class="stat-value"><?= number_format($summary['approved']) ?></div>
                <div class="stat-note">Approval completed</div>
            </div>

            <div class="workflow-stat stat-returned">
                <div class="stat-label">Returned</div>
                <div class="stat-value"><?= number_format($summary['returned']) ?></div>
                <div class="stat-note">Requires follow-up</div>
            </div>

            <div class="workflow-stat stat-rejected">
                <div class="stat-label">Rejected</div>
                <div class="stat-value"><?= number_format($summary['rejected']) ?></div>
                <div class="stat-note">Not approved</div>
            </div>
        </section>

        <section class="workflow-panel">
            <div class="workflow-panel-head">
                <h2>Workflow Register</h2>
                <span><?= number_format($filteredTotal) ?> matching record(s)</span>
            </div>

            <form
                class="workflow-filters"
                method="get"
                action="<?= workflowDashboardH($_SERVER['PHP_SELF'] ?? '') ?>"
            >
                <input
                    type="search"
                    name="q"
                    value="<?= workflowDashboardH($search) ?>"
                    placeholder="Search module, record, stage, submitter or assignee..."
                    aria-label="Search workflow records"
                >

                <select
                    name="status"
                    aria-label="Filter by status"
                >
                    <option value="">All Statuses</option>
                    <?php foreach ($allowedStatuses as $statusOption): ?>
                        <option
                            value="<?= workflowDashboardH($statusOption) ?>"
                            <?= $statusFilter === $statusOption ? 'selected' : '' ?>
                        >
                            <?= workflowDashboardH($statusOption) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit">Apply Filters</button>

                <a href="<?= workflowDashboardH($_SERVER['PHP_SELF'] ?? '') ?>">
                    Clear
                </a>
            </form>

            <?php if ($flashMessage !== ''): ?>
                <div class="workflow-alert">
                    <?= workflowDashboardH($flashMessage) ?>
                </div>
            <?php endif; ?>

            <div class="workflow-table-wrap">
                <table class="workflow-table">
                    <thead>
                        <tr>
                            <th>Reference</th>
                            <th>Module / Record</th>
                            <th>Current Stage</th>
                            <th>Status</th>
                            <th>Submitted By</th>
                            <th>Assigned To</th>
                            <th>Submitted</th>
                            <th>Last Updated</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($workflows)): ?>
                        <tr>
                            <td colspan="9" class="workflow-empty">
                                <strong>No workflow records found</strong>
                                Try changing the search term or status filter.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($workflows as $workflow): ?>
                            <?php
                            $workflowId = (int)$workflow['id'];
                            $status = (string)$workflow['status'];
                            $isPending = ($status === 'Pending');

                            $actionUrl = $approveBaseUrl . '?' . http_build_query([
                                'id' => $workflowId,
                            ]);

                            $actionLabel = $isPending ? 'Review' : 'View';
                            $actionClass = $isPending
                                ? 'workflow-action workflow-action-review'
                                : 'workflow-action workflow-action-view';
                            ?>
                            <tr>
                                <td class="workflow-id">
                                    WF-<?= str_pad((string)$workflowId, 5, '0', STR_PAD_LEFT) ?>
                                </td>
                                <td>
                                    <span class="workflow-module">
                                        <?= workflowDashboardH($workflow['module_type']) ?>
                                    </span>
                                    <span class="workflow-muted">
                                        Record #<?= (int)$workflow['record_id'] ?>
                                    </span>
                                </td>
                                <td><?= workflowDashboardH($workflow['current_stage']) ?></td>
                                <td>
                                    <span class="workflow-status <?= workflowDashboardH(workflowDashboardStatusClass($status)) ?>">
                                        <?= workflowDashboardH($status) ?>
                                    </span>
                                </td>
                                <td><?= workflowDashboardH($workflow['submitted_by']) ?></td>
                                <td><?= workflowDashboardH($workflow['assigned_to']) ?></td>
                                <td><?= workflowDashboardH(workflowDashboardDate($workflow['submitted_at'])) ?></td>
                                <td><?= workflowDashboardH(workflowDashboardDate($workflow['updated_at'])) ?></td>
                                <td>
                                    <a
                                        class="<?= workflowDashboardH($actionClass) ?>"
                                        href="<?= workflowDashboardH($actionUrl) ?>"
                                        title="<?= $isPending
                                            ? 'Open workflow for review'
                                            : 'View workflow details' ?>"
                                    >
                                        <span><?= workflowDashboardH($actionLabel) ?></span>
                                        <span aria-hidden="true"><?= $isPending ? '&rarr;' : '&#128065;' ?></span>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="workflow-footer">
                <div class="workflow-count">
                    Showing
                    <?= $filteredTotal === 0 ? 0 : ($offset + 1) ?>
                    –
                    <?= min($offset + $perPage, $filteredTotal) ?>
                    of
                    <?= number_format($filteredTotal) ?>
                    records.
                    Page <?= $page ?> of <?= $totalPages ?>
                </div>

                <?php if ($totalPages > 1): ?>
                    <nav class="workflow-pagination" aria-label="Workflow pagination">
                        <?php if ($page > 1): ?>
                            <a href="<?= workflowDashboardH($pageUrl(1)) ?>">«</a>
                            <a href="<?= workflowDashboardH($pageUrl($page - 1)) ?>">‹</a>
                        <?php else: ?>
                            <span class="disabled">«</span>
                            <span class="disabled">‹</span>
                        <?php endif; ?>

                        <?php
                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);
                        for ($p = $startPage; $p <= $endPage; $p++):
                        ?>
                            <?php if ($p === $page): ?>
                                <span class="current" aria-current="page"><?= $p ?></span>
                            <?php else: ?>
                                <a href="<?= workflowDashboardH($pageUrl($p)) ?>"><?= $p ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($page < $totalPages): ?>
                            <a href="<?= workflowDashboardH($pageUrl($page + 1)) ?>">›</a>
                            <a href="<?= workflowDashboardH($pageUrl($totalPages)) ?>">»</a>
                        <?php else: ?>
                            <span class="disabled">›</span>
                            <span class="disabled">»</span>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/../../includes/footer-1.php';