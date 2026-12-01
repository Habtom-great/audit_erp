
<?php
// ============================================================
// KG CERTIFIED AUDIT FIRM
// ACTIVITY LOGS - ADMINISTRATION MODULE
// ============================================================

require_once __DIR__ . '/../../includes/access_control.php';

kg_require_permission('activity_logs', 'view');

global $conn;

// ------------------------------------------------------------
// Helper functions
// ------------------------------------------------------------

function kg_activity_escape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function kg_activity_valid_date($value)
{
    if (!is_string($value) || $value === '') {
        return '';
    }

    $date = DateTime::createFromFormat('Y-m-d', $value);

    return ($date && $date->format('Y-m-d') === $value) ? $value : '';
}

function kg_activity_csv_safe($value)
{
    $value = (string)($value ?? '');

    // Protect spreadsheet users against CSV formula injection.
    if (preg_match('/^[\s\x00-\x1F]*[=+\-@]/u', $value)) {
        return "'" . $value;
    }

    return $value;
}

// ------------------------------------------------------------
// Read and validate filters
// ------------------------------------------------------------

$search = trim((string)($_GET['search'] ?? ''));
$actionFilter = trim((string)($_GET['action'] ?? ''));
$userFilter = filter_var($_GET['user_id'] ?? '', FILTER_VALIDATE_INT);
$dateFrom = kg_activity_valid_date($_GET['date_from'] ?? '');
$dateTo = kg_activity_valid_date($_GET['date_to'] ?? '');

if ($userFilter === false || $userFilter === null || $userFilter < 1) {
    $userFilter = '';
}

if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    $temporaryDate = $dateFrom;
    $dateFrom = $dateTo;
    $dateTo = $temporaryDate;
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;
$offset = ($page - 1) * $perPage;

$isExport = isset($_GET['export']) && $_GET['export'] === 'csv';

if ($isExport) {
    kg_require_permission('activity_logs', 'export');
}

// ------------------------------------------------------------
// Combine the two existing audit log tables
// ------------------------------------------------------------

$logSourceSql = "
    (
        SELECT
            'System Log' AS source,
            l.log_id,
            l.user_id,
            l.action,
            COALESCE(l.description, '') AS description,
            l.ip_address,
            l.created_at
        FROM audit_logs l

        UNION ALL

        SELECT
            'Activity Log' AS source,
            a.log_id,
            a.user_id,
            a.action,
            CONCAT(
                'Entity: ',
                COALESCE(a.entity, ''),
                ' #',
                COALESCE(CAST(a.entity_id AS CHAR), ''),
                CASE
                    WHEN a.details IS NOT NULL AND a.details <> ''
                    THEN CONCAT(' | ', a.details)
                    ELSE ''
                END
            ) AS description,
            a.ip_address,
            a.created_at
        FROM audit_activity_log a
    ) log_records
    LEFT JOIN users u ON u.user_id = log_records.user_id
";

// ------------------------------------------------------------
// Build parameterised filters
// ------------------------------------------------------------

$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(
        log_records.action LIKE :search1
        OR log_records.description LIKE :search2
        OR log_records.ip_address LIKE :search3
        OR u.first_name LIKE :search4
        OR u.last_name LIKE :search5
        OR u.email LIKE :search6
    )";

    $searchValue = '%' . $search . '%';

    $params[':search1'] = $searchValue;
    $params[':search2'] = $searchValue;
    $params[':search3'] = $searchValue;
    $params[':search4'] = $searchValue;
    $params[':search5'] = $searchValue;
    $params[':search6'] = $searchValue;
}

if ($actionFilter !== '') {
    $where[] = "log_records.action LIKE :action_filter";
    $params[':action_filter'] = '%' . $actionFilter . '%';
}

if ($userFilter !== '') {
    $where[] = "log_records.user_id = :user_filter";
    $params[':user_filter'] = (int)$userFilter;
}

if ($dateFrom !== '') {
    $where[] = "log_records.created_at >= :date_from";
    $params[':date_from'] = $dateFrom . ' 00:00:00';
}

if ($dateTo !== '') {
    $endDate = new DateTime($dateTo);
    $endDate->modify('+1 day');

    $where[] = "log_records.created_at < :date_to";
    $params[':date_to'] = $endDate->format('Y-m-d') . ' 00:00:00';
}

$whereSql = count($where) ? ' WHERE ' . implode(' AND ', $where) : '';

$recordSql = "
    SELECT
        log_records.source,
        log_records.log_id,
        log_records.user_id,
        log_records.action,
        log_records.description,
        log_records.ip_address,
        log_records.created_at,
        u.first_name,
        u.last_name,
        u.email
    FROM {$logSourceSql}
    {$whereSql}
";

// ------------------------------------------------------------
// Load user list for the filter
// ------------------------------------------------------------

$users = [];
$logs = [];
$totalRecords = 0;
$totalPages = 1;
$errorMessage = '';

try {
    $usersStatement = $conn->query("
        SELECT user_id, first_name, last_name, email
        FROM users
        ORDER BY first_name, last_name
    ");

    $users = $usersStatement->fetchAll(PDO::FETCH_ASSOC);

    // --------------------------------------------------------
    // CSV export
    // --------------------------------------------------------

    if ($isExport) {
        $exportSql = $recordSql . "
            ORDER BY log_records.created_at DESC,
                     log_records.log_id DESC
        ";

        $exportStatement = $conn->prepare($exportSql);

        foreach ($params as $key => $value) {
            $type = is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR;
            $exportStatement->bindValue($key, $value, $type);
        }

        $exportStatement->execute();

        $filename = 'KG_Audit_Activity_Logs_' . date('Ymd_His') . '.csv';

        if (ob_get_length()) {
            ob_end_clean();
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');

        // UTF-8 BOM for Excel compatibility.
        fwrite($output, "\xEF\xBB\xBF");

        fputcsv($output, [
            'Source',
            'Log ID',
            'User',
            'Email',
            'Action',
            'Description',
            'IP Address',
            'Date and Time'
        ]);

        while ($record = $exportStatement->fetch(PDO::FETCH_ASSOC)) {
            $fullName = trim(
                ($record['first_name'] ?? '') . ' ' .
                ($record['last_name'] ?? '')
            );

            if ($fullName === '') {
                $fullName = 'Unknown / System User';
            }

            fputcsv($output, [
                kg_activity_csv_safe($record['source']),
                kg_activity_csv_safe($record['log_id']),
                kg_activity_csv_safe($fullName),
                kg_activity_csv_safe($record['email']),
                kg_activity_csv_safe($record['action']),
                kg_activity_csv_safe($record['description']),
                kg_activity_csv_safe($record['ip_address']),
                kg_activity_csv_safe($record['created_at'])
            ]);
        }

        fclose($output);
        exit;
    }

    // --------------------------------------------------------
    // Count matching records
    // --------------------------------------------------------

    $countSql = "
        SELECT COUNT(*)
        FROM {$logSourceSql}
        {$whereSql}
    ";

    $countStatement = $conn->prepare($countSql);

    foreach ($params as $key => $value) {
        $type = is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR;
        $countStatement->bindValue($key, $value, $type);
    }

    $countStatement->execute();
    $totalRecords = (int)$countStatement->fetchColumn();

    $totalPages = max(1, (int)ceil($totalRecords / $perPage));

    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    // --------------------------------------------------------
    // Fetch current page
    // --------------------------------------------------------

    $dataSql = $recordSql . "
        ORDER BY log_records.created_at DESC,
                 log_records.log_id DESC
        LIMIT :limit OFFSET :offset
    ";

    $dataStatement = $conn->prepare($dataSql);

    foreach ($params as $key => $value) {
        $type = is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR;
        $dataStatement->bindValue($key, $value, $type);
    }

    $dataStatement->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $dataStatement->bindValue(':offset', $offset, PDO::PARAM_INT);

    $dataStatement->execute();
    $logs = $dataStatement->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log('KG Activity Logs Error: ' . $e->getMessage());
    $errorMessage = 'Activity logs could not be loaded. Please contact the system administrator.';
}

// ------------------------------------------------------------
// Preserve filters in pagination and export links
// ------------------------------------------------------------

$queryFilters = [];

if ($search !== '') $queryFilters['search'] = $search;
if ($actionFilter !== '') $queryFilters['action'] = $actionFilter;
if ($userFilter !== '') $queryFilters['user_id'] = $userFilter;
if ($dateFrom !== '') $queryFilters['date_from'] = $dateFrom;
if ($dateTo !== '') $queryFilters['date_to'] = $dateTo;

$exportUrl = '?' . http_build_query(array_merge($queryFilters, ['export' => 'csv']));

$startRecord = $totalRecords > 0 ? $offset + 1 : 0;
$endRecord = min($offset + $perPage, $totalRecords);

// ------------------------------------------------------------
// Shared page layout
// ------------------------------------------------------------

require_once __DIR__ . '/../../includes/header-1.php';
require_once __DIR__ . '/../../includes/sidebar-1.php';
?>

<style>
.kg-activity-page {
    padding: 24px;
    max-width: 1600px;
    margin: 0 auto;
    color: #263445;
}

.kg-activity-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 22px;
}

.kg-activity-heading h2 {
    font-size: 25px;
    font-weight: 700;
    margin: 0 0 5px;
}

.kg-activity-heading p {
    color: #718096;
    margin: 0;
    font-size: 14px;
}

.kg-activity-card {
    background: #fff;
    border: 1px solid #e5eaf0;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 2px 8px rgba(25, 42, 70, .04);
}

.kg-activity-stat {
    font-size: 27px;
    font-weight: 700;
    color: #17365d;
}

.kg-activity-stat-label {
    color: #718096;
    font-size: 13px;
    margin-top: 4px;
}

.kg-activity-filters {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: 13px;
    align-items: end;
}

.kg-activity-filters label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 6px;
    color: #526174;
}

.kg-activity-filters input,
.kg-activity-filters select {
    width: 100%;
    min-height: 39px;
    border: 1px solid #d8e0e8;
    border-radius: 6px;
    padding: 7px 10px;
    background: #fff;
}

.kg-activity-table-wrap {
    overflow-x: auto;
}

.kg-activity-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
    min-width: 900px;
}

.kg-activity-table th {
    background: #f5f7fa;
    color: #536477;
    text-align: left;
    padding: 12px 10px;
    border-bottom: 1px solid #e2e8f0;
    white-space: nowrap;
}

.kg-activity-table td {
    padding: 12px 10px;
    border-bottom: 1px solid #edf0f4;
    vertical-align: top;
}

.kg-activity-table tr:hover td {
    background: #fafbfd;
}

.kg-activity-description {
    max-width: 350px;
    overflow-wrap: anywhere;
    color: #536477;
}

.kg-activity-badge {
    display: inline-block;
    padding: 4px 8px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
    background: #eaf1fb;
    color: #24558a;
}

.kg-activity-badge.system {
    background: #e9f5ee;
    color: #247347;
}

.kg-activity-pagination {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 18px;
}

.kg-activity-pagination a,
.kg-activity-pagination span {
    display: inline-block;
    padding: 7px 11px;
    border: 1px solid #dce3eb;
    border-radius: 5px;
    text-decoration: none;
    color: #34465a;
    margin: 2px;
    font-size: 13px;
}

.kg-activity-pagination .current {
    background: #17365d;
    color: #fff;
    border-color: #17365d;
}

.kg-activity-empty {
    text-align: center;
    color: #718096;
    padding: 35px 10px !important;
}

.kg-activity-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.kg-activity-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 0;
    border-radius: 6px;
    padding: 9px 13px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
}

.kg-activity-primary {
    background: #17365d;
    color: #fff;
}

.kg-activity-secondary {
    background: #edf1f5;
    color: #34465a;
}

.kg-activity-export {
    background: #247347;
    color: #fff;
}

.kg-activity-btn:hover {
    opacity: .9;
    color: inherit;
}

@media (max-width: 768px) {
    .kg-activity-page {
        padding: 14px;
    }

    .kg-activity-card {
        padding: 14px;
    }
}
</style>

<div class="kg-activity-page">

    <div class="kg-activity-heading">
        <div>
            <h2>Activity Logs</h2>
            <p>Monitor system activities, administrative actions and user events.</p>
        </div>

        <div class="kg-activity-actions">
            <?php if (kg_has_permission('activity_logs', 'export')): ?>
                <a class="kg-activity-btn kg-activity-export"
                   href="<?= kg_activity_escape($exportUrl) ?>">
                    Export CSV
                </a>
            <?php endif; ?>

            <a class="kg-activity-btn kg-activity-secondary"
               href="activity_logs.php">
                Reset Filters
            </a>
        </div>
    </div>

    <?php if ($errorMessage !== ''): ?>
        <div class="alert alert-danger">
            <?= kg_activity_escape($errorMessage) ?>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="kg-activity-card">
                <div class="kg-activity-stat">
                    <?= number_format($totalRecords) ?>
                </div>
                <div class="kg-activity-stat-label">
                    Matching Activity Records
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="kg-activity-card">
                <div class="kg-activity-stat">
                    <?= number_format(count($users)) ?>
                </div>
                <div class="kg-activity-stat-label">
                    Registered Users
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="kg-activity-card">
                <div class="kg-activity-stat">
                    <?= number_format($totalPages) ?>
                </div>
                <div class="kg-activity-stat-label">
                    Result Pages
                </div>
            </div>
        </div>
    </div>

    <!-- FILTERS -->

    <div class="kg-activity-card">
        <h5 class="mb-3">Search and Filter Activity</h5>

        <form method="GET" action="activity_logs.php">
            <div class="kg-activity-filters">

                <div>
                    <label for="search">Search</label>
                    <input type="text"
                           id="search"
                           name="search"
                           value="<?= kg_activity_escape($search) ?>"
                           placeholder="User, action, IP or description">
                </div>

                <div>
                    <label for="user_id">User</label>
                    <select id="user_id" name="user_id">
                        <option value="">All Users</option>

                        <?php foreach ($users as $systemUser): ?>
                            <option value="<?= (int)$systemUser['user_id'] ?>"
                                <?= (string)$userFilter === (string)$systemUser['user_id'] ? 'selected' : '' ?>>
                                <?= kg_activity_escape(
                                    trim($systemUser['first_name'] . ' ' . ($systemUser['last_name'] ?? ''))
                                    . ' (' . $systemUser['email'] . ')'
                                ) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="action">Action</label>
                    <input type="text"
                           id="action"
                           name="action"
                           value="<?= kg_activity_escape($actionFilter) ?>"
                           placeholder="e.g. CREATE, UPDATE, LOGIN">
                </div>

                <div>
                    <label for="date_from">Date From</label>
                    <input type="date"
                           id="date_from"
                           name="date_from"
                           value="<?= kg_activity_escape($dateFrom) ?>">
                </div>

                <div>
                    <label for="date_to">Date To</label>
                    <input type="date"
                           id="date_to"
                           name="date_to"
                           value="<?= kg_activity_escape($dateTo) ?>">
                </div>

                <div>
                    <button type="submit"
                            class="kg-activity-btn kg-activity-primary w-100">
                        Apply Filters
                    </button>
                </div>

            </div>
        </form>
    </div>

    <!-- ACTIVITY TABLE -->

    <div class="kg-activity-card">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <h5 class="mb-0">Activity History</h5>
            <small class="text-muted">
                Showing <?= number_format($startRecord) ?>
                – <?= number_format($endRecord) ?>
                of <?= number_format($totalRecords) ?> records
            </small>
        </div>

        <div class="kg-activity-table-wrap">
            <table class="kg-activity-table">
                <thead>
                    <tr>
                        <th>Source</th>
                        <th>User</th>
                        <th>Action</th>
                        <th>Description</th>
                        <th>IP Address</th>
                        <th>Date and Time</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="6" class="kg-activity-empty">
                                No activity records found for the selected filters.
                            </td>
                        </tr>
                    <?php else: ?>

                        <?php foreach ($logs as $log): ?>

                            <?php
                            $fullName = trim(
                                ($log['first_name'] ?? '') . ' ' .
                                ($log['last_name'] ?? '')
                            );

                            if ($fullName === '') {
                                $fullName = 'Unknown / System User';
                            }
                            ?>

                            <tr>
                                <td>
                                    <span class="kg-activity-badge <?= $log['source'] === 'System Log' ? 'system' : '' ?>">
                                        <?= kg_activity_escape($log['source']) ?>
                                    </span>
                                </td>

                                <td>
                                    <strong><?= kg_activity_escape($fullName) ?></strong>
                                    <br>
                                    <small class="text-muted">
                                        <?= kg_activity_escape($log['email'] ?? 'No user email') ?>
                                    </small>
                                </td>

                                <td>
                                    <strong><?= kg_activity_escape($log['action']) ?></strong>
                                </td>

                                <td class="kg-activity-description">
                                    <?= nl2br(kg_activity_escape($log['description'])) ?>
                                </td>

                                <td>
                                    <?= kg_activity_escape($log['ip_address'] ?? 'N/A') ?>
                                </td>

                                <td style="white-space:nowrap;">
                                    <?= kg_activity_escape($log['created_at']) ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>
            </table>
        </div>

        <!-- PAGINATION -->

        <?php if ($totalPages > 1): ?>
            <div class="kg-activity-pagination">

                <div>
                    <small class="text-muted">
                        Page <?= number_format($page) ?>
                        of <?= number_format($totalPages) ?>
                    </small>
                </div>

                <div>
                    <?php
                    $previousUrl = '?' . http_build_query(
                        array_merge($queryFilters, ['page' => max(1, $page - 1)])
                    );

                    $nextUrl = '?' . http_build_query(
                        array_merge($queryFilters, ['page' => min($totalPages, $page + 1)])
                    );
                    ?>

                    <?php if ($page > 1): ?>
                        <a href="<?= kg_activity_escape($previousUrl) ?>">
                            Previous
                        </a>
                    <?php endif; ?>

                    <?php
                    $firstPage = max(1, $page - 2);
                    $lastPage = min($totalPages, $page + 2);
                    ?>

                    <?php for ($pageNumber = $firstPage; $pageNumber <= $lastPage; $pageNumber++): ?>
                        <?php
                        $pageUrl = '?' . http_build_query(
                            array_merge($queryFilters, ['page' => $pageNumber])
                        );
                        ?>

                        <?php if ($pageNumber === $page): ?>
                            <span class="current"><?= $pageNumber ?></span>
                        <?php else: ?>
                            <a href="<?= kg_activity_escape($pageUrl) ?>">
                                <?= $pageNumber ?>
                            </a>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="<?= kg_activity_escape($nextUrl) ?>">
                            Next
                        </a>
                    <?php endif; ?>
                </div>

            </div>
        <?php endif; ?>

    </div>

    <div class="text-muted small mt-3">
        <strong>Security note:</strong>
        Activity logs are presented for monitoring and accountability.
        This page does not provide an option to edit or delete audit history.
    </div>

</div>

<?php
require_once __DIR__ . '/../../includes/footer-1.php';
?>
