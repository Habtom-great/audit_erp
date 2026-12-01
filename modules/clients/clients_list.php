<?php
/**
 * ============================================================
 * KG CERTIFIED AUDIT FIRM
 * File: modules/clients/clients_list.php
 * Client Register: search, filter, sort, paginate, export
 * ============================================================
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ------------------------------------------------------------
// AUTHENTICATION, DATABASE, PERMISSIONS
// ------------------------------------------------------------
require_once __DIR__ . '/../../includes/auth.php';
require_login();

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/access_control.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$hasPermission = static function (string $permission): bool {
    return function_exists('kg_has_permission') && kg_has_permission('clients', $permission);
};

if (!$hasPermission('view')) {
    http_response_code(403);
    exit('Access denied. You do not have permission to view clients.');
}

// ------------------------------------------------------------
// HELPERS AND CONSTANTS
// ------------------------------------------------------------
if (!function_exists('h')) {
    function h($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

function clientFlash(string $type, string $message): void
{
    $_SESSION['client_flash'] = [$type, $message];
}

/** Redirect back to the register, keeping only known filter parameters. */
function clientRedirect(string $returnQs = ''): void
{
    parse_str($returnQs, $in);
    $keep = [];
    foreach (['q', 'sector', 'status', 'sort', 'dir', 'page'] as $k) {
        if (isset($in[$k]) && !is_array($in[$k]) && $in[$k] !== '') {
            $keep[$k] = (string)$in[$k];
        }
    }
    header('Location: clients_list.php' . ($keep ? '?' . http_build_query($keep) : ''));
    exit;
}

$SECTORS  = ['Private', 'Government', 'NGO', 'Manufacturing', 'Trading', 'Service'];
$STATUSES = ['Active', 'Inactive', 'Suspended', 'High Risk'];

$statusClass = [
    'Active'    => 'cl-active',
    'Inactive'  => 'cl-inactive',
    'Suspended' => 'cl-suspended',
    'High Risk' => 'cl-high',
];

// Sortable columns: URL key => SQL expression
$SORTS = [
    'id'       => 'c.client_id',
    'name'     => 'c.company_name',
    'reg'      => 'c.registration_no',
    'tin'      => 'c.tin_no',
    'sector'   => 'c.sector',
    'industry' => 'c.industry',
    'rep'      => 'c.contact_person',
    'eng'      => 'eng_count',
    'status'   => 'c.status',
    'contact'  => 'c.phone',
];

if (empty($_SESSION['hab_csrf_token'])) {
    $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['hab_csrf_token'];

// ------------------------------------------------------------
// DELETE CLIENT (POST)
// ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_client'])) {

    $returnQs = (string)($_POST['return_qs'] ?? '');

    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        clientFlash('danger', 'Session validation failed. Please refresh and try again.');
        clientRedirect($returnQs);
    }

    try {
        if (!$hasPermission('delete')) {
            throw new RuntimeException('You do not have permission to delete clients.');
        }

        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id <= 0) {
            throw new RuntimeException('Invalid client reference.');
        }

        // Block deletion when the client still has active engagements.
        $chk = $conn->prepare('SELECT COUNT(*) FROM audit_engagements WHERE client_id = ? AND COALESCE(is_deleted,0)=0');
        $chk->execute([$id]);
        $engCount = (int)$chk->fetchColumn();
        if ($engCount > 0) {
            throw new RuntimeException(
                'This client has ' . $engCount . ' engagement(s) and cannot be deleted. Set its status to Inactive instead.'
            );
        }

        $stmt = $conn->prepare('DELETE FROM clients WHERE client_id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('Client not found or already deleted.');
        }

        error_log('KG ERP: client ' . $id . ' deleted by user ' . (int)($_SESSION['user_id'] ?? 0));
        clientFlash('success', 'Client #' . $id . ' deleted successfully.');

    } catch (RuntimeException $e) {
        clientFlash('danger', $e->getMessage());
    } catch (PDOException $e) {
        error_log('KG ERP client delete error: ' . $e->getMessage());
        clientFlash('danger', 'This client is linked to other records. Consider changing its status to Inactive instead.');
    }

    clientRedirect($returnQs);
}

// ------------------------------------------------------------
// FILTERS, SORTING, PAGING (GET)
// ------------------------------------------------------------
$search       = trim((string)($_GET['q'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$sectorFilter = trim((string)($_GET['sector'] ?? ''));
$sortKey      = (string)($_GET['sort'] ?? 'id');
$dir          = strtolower((string)($_GET['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
$page         = max(1, (int)($_GET['page'] ?? 1));
$perPage      = 25;

if (!isset($SORTS[$sortKey])) $sortKey = 'id';
if (!in_array($statusFilter, $STATUSES, true)) $statusFilter = '';
if (mb_strlen($search) > 100) $search = mb_substr($search, 0, 100);

$rows = [];
$total = 0;
$totalPages = 1;
$loadError = '';
$counts = array_fill_keys($STATUSES, 0);
$allClients = 0;
$sectorOptions = $SECTORS;

try {
    // Sector choices = standard list + any sector already stored
    foreach ($conn->query("SELECT DISTINCT sector FROM clients WHERE sector IS NOT NULL AND sector <> ''")->fetchAll(PDO::FETCH_COLUMN) as $s) {
        if (!in_array($s, $sectorOptions, true)) {
            $sectorOptions[] = $s;
        }
    }
    sort($sectorOptions, SORT_NATURAL | SORT_FLAG_CASE);
    if ($sectorFilter !== '' && !in_array($sectorFilter, $sectorOptions, true)) {
        $sectorFilter = '';
    }

    // Status counts (not affected by filters)
    foreach ($conn->query("SELECT COALESCE(NULLIF(status,''),'Active'), COUNT(*) FROM clients GROUP BY COALESCE(NULLIF(status,''),'Active')")->fetchAll(PDO::FETCH_NUM) as [$st, $n]) {
        $allClients += (int)$n;
        if (isset($counts[$st])) {
            $counts[$st] = (int)$n;
        }
    }

    // WHERE
    $where  = ' WHERE 1=1';
    $params = [];

    if ($statusFilter !== '') {
        $where .= ' AND c.status = ?';
        $params[] = $statusFilter;
    }
    if ($sectorFilter !== '') {
        $where .= ' AND c.sector = ?';
        $params[] = $sectorFilter;
    }
    if ($search !== '') {
        $where .= ' AND (c.company_name LIKE ? OR c.tin_no LIKE ? OR c.registration_no LIKE ? OR c.contact_person LIKE ?
                    OR c.phone LIKE ? OR c.email LIKE ? OR c.industry LIKE ? OR c.sector LIKE ? OR c.address LIKE ?)';
        $term = '%' . $search . '%';
        for ($i = 0; $i < 9; $i++) {
            $params[] = $term;
        }
    }

    $select = "SELECT c.client_id, c.company_name, c.tin_no, c.registration_no, c.sector, c.industry,
                      c.contact_person, c.phone, c.email, c.status, c.pie_status,
                      (SELECT COUNT(*) FROM audit_engagements e
                        WHERE e.client_id = c.client_id AND COALESCE(e.is_deleted,0)=0) AS eng_count
               FROM clients c";
    $order = ' ORDER BY ' . $SORTS[$sortKey] . ' ' . strtoupper($dir) . ', c.client_id DESC';

    // CSV export (all filtered rows)
    if (($_GET['export'] ?? '') === 'csv') {
        $stmt = $conn->prepare($select . $where . $order);
        $stmt->execute($params);
        $safe = static function ($v) {
            $v = (string)($v ?? '');
            return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;
        };
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="clients_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Client ID', 'Company', 'Registration No', 'TIN', 'Sector', 'Industry', 'Representative', 'Phone', 'Email', 'PIE', 'Status', 'Engagements']);
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($out, array_map($safe, [
                $r['client_id'],
                $r['company_name'],
                $r['registration_no'],
                $r['tin_no'],
                $r['sector'],
                $r['industry'],
                $r['contact_person'],
                $r['phone'],
                $r['email'],
                !empty($r['pie_status']) ? 'Yes' : 'No',
                $r['status'],
                $r['eng_count'],
            ]));
        }
        fclose($out);
        exit;
    }

    // Total + page
    $stmt = $conn->prepare('SELECT COUNT(*) FROM clients c' . $where);
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $stmt = $conn->prepare($select . $where . $order . ' LIMIT ' . (int)$perPage . ' OFFSET ' . (int)$offset);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('KG ERP clients loading error: ' . $e->getMessage());
    $loadError = 'Unable to load the client register.';
}

// URL builders that keep active filters
$baseQuery = array_filter(
    ['q' => $search, 'sector' => $sectorFilter, 'status' => $statusFilter, 'sort' => $sortKey, 'dir' => $dir],
    static fn($v) => $v !== ''
);
$urlWith = static function (array $override) use ($baseQuery): string {
    $q = array_filter(array_merge($baseQuery, $override), static fn($v) => $v !== '' && $v !== null);
    return 'clients_list.php' . ($q ? '?' . http_build_query($q) : '');
};
$sortUrl = static function (string $key) use ($sortKey, $dir, $urlWith): string {
    $newDir = ($sortKey === $key && $dir === 'asc') ? 'desc' : 'asc';
    return $urlWith(['sort' => $key, 'dir' => $newDir, 'page' => '']);
};
$sortHead = static function (string $key, string $label, string $extraClass = '') use ($sortKey, $dir, $sortUrl): string {
    $active = $sortKey === $key;
    $icon = $active ? ($dir === 'asc' ? 'bi-caret-up-fill' : 'bi-caret-down-fill') : 'bi-caret-down text-muted opacity-50';
    $aria = $active ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none';
    $cls = trim('cl-th ' . $extraClass);
    return '<th scope="col" class="' . h($cls) . '" aria-sort="' . $aria . '">'
         . '<a class="cl-sort' . ($active ? ' on' : '') . '" href="' . h($sortUrl($key)) . '">'
         . h($label) . ' <i class="bi ' . $icon . '" aria-hidden="true"></i></a></th>';
};

$hasFilters = ($search !== '' || $statusFilter !== '' || $sectorFilter !== '');
$returnQs   = http_build_query(array_filter($baseQuery + ['page' => $page > 1 ? (string)$page : ''], static fn($v) => $v !== ''));
$exportUrl  = $urlWith(['export' => 'csv', 'page' => '']);

$flash = $_SESSION['client_flash'] ?? null;
unset($_SESSION['client_flash']);

if (!$flash && (($_GET['saved'] ?? '') === '1')) {
    $savedId = filter_input(INPUT_GET, 'client_id', FILTER_VALIDATE_INT);
    $flash = [
        'success',
        $savedId
            ? 'Client registered successfully with 5-digit Client ID #' . $savedId . '.'
            : 'Client registered successfully.',
    ];
}

$pageTitle = 'Clients Management';
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.cl{
    --ink:#0f172a;
    --ink-muted:#64748b;
    --line:#e2e8f0;
    --line-soft:#f1f5f9;
    --brand:#0f766e;
    --brand-dark:#115e59;
    --brand-soft:#f0fdfa;
    --navy:#1e293b;
    color:var(--ink);
    font-size:13px;
}
.cl-page{
    background:#f8fafc;
    min-height:100vh;
    padding:20px 20px 36px;
}
.cl-top{
    display:flex;
    flex-wrap:wrap;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    margin-bottom:14px;
}
.cl-top h4{
    font-size:20px;
    font-weight:700;
    letter-spacing:-0.015em;
    color:var(--navy);
    margin:0;
}
.cl-top small{
    color:var(--ink-muted);
    font-size:12.5px;
    display:block;
    margin-top:2px;
}
.cl .btn{
    font-size:12.5px;
    font-weight:600;
    border-radius:8px;
    padding:.36rem .78rem;
    transition:all .15s ease;
}
.cl .btn-brand{
    background:var(--brand);
    border-color:var(--brand);
    color:#fff;
    box-shadow:0 1px 2px rgba(15,118,110,.18);
}
.cl .btn-brand:hover{
    background:var(--brand-dark);
    border-color:var(--brand-dark);
    color:#fff;
}
.cl :focus-visible{
    outline:2px solid var(--brand);
    outline-offset:2px;
}

/* KPI Strip */
.cl-kpis{
    display:flex;
    gap:8px;
    flex-wrap:wrap;
    margin-bottom:12px;
}
.cl-kpi{
    display:inline-flex;
    align-items:center;
    gap:8px;
    background:#fff;
    border:1px solid var(--line);
    border-radius:8px;
    padding:6px 12px;
    text-decoration:none;
    color:var(--ink-muted);
    font-weight:600;
    font-size:12px;
    box-shadow:0 1px 2px rgba(15,23,42,.03);
    transition:all .15s ease;
}
.cl-kpi b{
    font-size:15px;
    color:var(--navy);
    font-weight:700;
    line-height:1;
    font-variant-numeric:tabular-nums;
}
.cl-kpi:hover{
    border-color:#cbd5e1;
    color:var(--ink);
}
.cl-kpi.on{
    border-color:var(--brand);
    background:var(--brand-soft);
    color:var(--brand-dark);
}
.cl-kpi.on b{
    color:var(--brand-dark);
}

/* Main Card & Filter Bar */
.cl-panel{
    background:#fff;
    border:1px solid var(--line);
    border-radius:12px;
    box-shadow:0 1px 3px rgba(15,23,42,.04);
    overflow:hidden;
}
.cl-filter{
    padding:12px 16px;
    border-bottom:1px solid var(--line);
    background:#fcfcfd;
}
.cl-filter .form-control,
.cl-filter .form-select{
    font-size:12.5px;
    min-height:34px;
    padding-top:4px;
    padding-bottom:4px;
    border-color:#cbd5e1;
    border-radius:8px;
}
.cl-filter .form-control:focus,
.cl-filter .form-select:focus{
    border-color:var(--brand);
    box-shadow:0 0 0 3px rgba(15,118,110,.12);
}
.cl-filter label{
    font-size:11px;
    font-weight:700;
    color:var(--ink-muted);
    text-transform:uppercase;
    letter-spacing:.04em;
    margin-bottom:4px;
}

/* Single-Row Standard Register Table */
.cl-table{
    width:100%;
    border-collapse:separate;
    border-spacing:0;
    min-width:1120px;
}
.cl-table th{
    background:#f8fafc;
    color:#475569;
    font-size:11px;
    font-weight:700;
    padding:9px 12px;
    text-align:left;
    border-bottom:1px solid var(--line);
    white-space:nowrap;
    text-transform:uppercase;
    letter-spacing:.04em;
}
.cl-sort{
    color:inherit;
    text-decoration:none;
    display:inline-flex;
    align-items:center;
    gap:4px;
}
.cl-sort:hover,
.cl-sort.on{
    color:var(--brand);
}
.cl-table td{
    padding:8px 12px;
    border-bottom:1px solid var(--line-soft);
    font-size:12.5px;
    color:var(--ink);
    vertical-align:middle;
    white-space:nowrap;
}
.cl-table tbody tr:last-child td{
    border-bottom:0;
}
.cl-table tbody tr:hover td{
    background:#f8fafc;
}

.cl-id{
    font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;
    color:var(--navy);
    font-weight:700;
    font-variant-numeric:tabular-nums;
}
.cl-name{
    font-weight:600;
    color:var(--navy);
    max-width:250px;
    overflow:hidden;
    text-overflow:ellipsis;
}
.cl-reg{
    font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;
    font-size:12px;
    color:#334155;
    font-variant-numeric:tabular-nums;
}
.cl-mono{
    font-variant-numeric:tabular-nums;
    color:#334155;
}
.cl-muted{
    color:var(--ink-muted);
}
.cl-rep{
    max-width:185px;
    overflow:hidden;
    text-overflow:ellipsis;
}
.cl-contact{
    font-size:12px;
    color:#475569;
    max-width:220px;
    overflow:hidden;
    text-overflow:ellipsis;
}

.cl-badge{
    display:inline-flex;
    align-items:center;
    padding:2px 9px;
    border-radius:999px;
    font-size:11.5px;
    font-weight:600;
    line-height:1.35;
}
.cl-active{background:#dcfce7;color:#166534;}
.cl-inactive{background:#f1f5f9;color:#475569;}
.cl-suspended{background:#fef3c7;color:#92400e;}
.cl-high{background:#fee2e2;color:#991b1b;}
.cl-sector{background:#eff6ff;color:#1d4ed8;}

.cl-eng{
    display:inline-block;
    min-width:24px;
    text-align:center;
    background:#f1f5f9;
    color:#1e293b;
    border-radius:999px;
    padding:1px 7px;
    font-weight:700;
    font-size:11.5px;
    font-variant-numeric:tabular-nums;
}

.cl-act{
    display:inline-flex;
    gap:5px;
    align-items:center;
    justify-content:flex-end;
}
.cl-ico{
    padding:4px 8px !important;
}
.cl-empty{
    text-align:center;
    color:var(--ink-muted);
    padding:32px !important;
    white-space:normal !important;
}
.cl-foot{
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    flex-wrap:wrap;
    padding:10px 16px;
    border-top:1px solid var(--line);
    background:#fcfcfd;
    font-size:12px;
    color:var(--ink-muted);
    font-variant-numeric:tabular-nums;
}
.cl .pagination{margin:0;}
.cl .page-link{
    font-size:12px;
    padding:.25rem .62rem;
    color:var(--navy);
    border-color:var(--line);
}
.cl .page-item.active .page-link{
    background:var(--brand);
    border-color:var(--brand);
    color:#fff;
}

@media(max-width:576px){
    .cl-page{padding:14px 10px 28px;}
}
</style>

<div class="container-fluid">
    <div class="row">
        <div class="col cl">
            <div class="cl-page">

                <!-- TITLE + ACTIONS -->
                <div class="cl-top">
                    <div>
                        <h4><i class="bi bi-people me-2" style="color:var(--brand)"></i>Clients Management</h4>
                        <small>Client register, statutory identifiers, and engagement overview</small>
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        <?php if ($total > 0): ?>
                            <a href="<?= h($exportUrl) ?>" class="btn btn-outline-secondary bg-white">
                                <i class="bi bi-file-earmark-spreadsheet me-1"></i>Export CSV
                            </a>
                        <?php endif; ?>
                        <?php if ($hasPermission('create')): ?>
                            <a href="add_client.php" class="btn btn-brand">
                                <i class="bi bi-plus-lg me-1"></i>Add Client
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- NOTIFICATIONS -->
                <?php if ($flash): ?>
                    <div class="alert alert-<?= h($flash[0]) ?> alert-dismissible py-2 small" role="alert">
                        <?= h($flash[1]) ?>
                        <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                <?php if ($loadError): ?>
                    <div class="alert alert-danger py-2 small"><?= h($loadError) ?></div>
                <?php endif; ?>

                <!-- STATUS SHORTCUTS -->
                <div class="cl-kpis">
                    <a class="cl-kpi <?= $statusFilter === '' ? 'on' : '' ?>" href="<?= h($urlWith(['status' => '', 'page' => ''])) ?>">
                        <b><?= (int)$allClients ?></b> All clients
                    </a>
                    <?php foreach ($STATUSES as $st): ?>
                        <a class="cl-kpi <?= $statusFilter === $st ? 'on' : '' ?>" href="<?= h($urlWith(['status' => $st, 'page' => ''])) ?>">
                            <b><?= (int)$counts[$st] ?></b> <?= h($st) ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <!-- REGISTER -->
                <div class="cl-panel">

                    <!-- SEARCH AND FILTERS -->
                    <div class="cl-filter">
                        <form method="get" action="clients_list.php" id="clFilter">
                            <input type="hidden" name="sort" value="<?= h($sortKey) ?>">
                            <input type="hidden" name="dir" value="<?= h($dir) ?>">
                            <div class="row g-2 align-items-end">
                                <div class="col-lg-5 col-md-12">
                                    <label for="clSearch">Search</label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                                        <input type="search" id="clSearch" name="q" class="form-control" value="<?= h($search) ?>"
                                               placeholder="Company name, Reg no, TIN, representative, phone, email, industry...">
                                    </div>
                                </div>
                                <div class="col-lg-2 col-md-4 col-6">
                                    <label for="clSector">Sector</label>
                                    <select id="clSector" name="sector" class="form-select form-select-sm" data-auto>
                                        <option value="">All sectors</option>
                                        <?php foreach ($sectorOptions as $s): ?>
                                            <option value="<?= h($s) ?>" <?= $sectorFilter === $s ? 'selected' : '' ?>><?= h($s) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-lg-2 col-md-4 col-6">
                                    <label for="clStatus">Status</label>
                                    <select id="clStatus" name="status" class="form-select form-select-sm" data-auto>
                                        <option value="">All statuses</option>
                                        <?php foreach ($STATUSES as $st): ?>
                                            <option value="<?= h($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= h($st) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-lg-3 col-md-4">
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-sm btn-brand flex-grow-1"><i class="bi bi-funnel me-1"></i>Apply</button>
                                        <?php if ($hasFilters): ?>
                                            <a href="clients_list.php" class="btn btn-sm btn-outline-secondary" title="Clear filters"><i class="bi bi-x-lg"></i> Clear</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>

                    <!-- TABLE (SINGLE ROW PER CLIENT, SEPARATE COLUMNS) -->
                    <div class="table-responsive">
                        <table class="cl-table" id="clTable">
                            <thead>
                                <tr>
                                    <?= $sortHead('id', 'ID') ?>
                                    <?= $sortHead('name', 'Company') ?>
                                    <?= $sortHead('reg', 'Registration No.') ?>
                                    <?= $sortHead('tin', 'TIN') ?>
                                    <?= $sortHead('sector', 'Sector') ?>
                                    <?= $sortHead('industry', 'Industry') ?>
                                    <?= $sortHead('rep', 'Representative') ?>
                                    <?= $sortHead('eng', 'Eng.') ?>
                                    <?= $sortHead('status', 'Status') ?>
                                    <?= $sortHead('contact', 'Contact', '') ?>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if ($rows): ?>
                                <?php foreach ($rows as $row):
                                    $status = $row['status'] ?: 'Active';
                                    $cid = (int)$row['client_id'];
                                    $contactParts = array_filter([
                                        trim((string)($row['phone'] ?? '')),
                                        trim((string)($row['email'] ?? '')),
                                    ], static fn($v) => $v !== '');
                                    $contactLine = implode(' · ', $contactParts);
                                ?>
                                    <tr>
                                        <td class="cl-id"><?= $cid ?></td>

                                        <td class="cl-name" title="<?= h($row['company_name']) ?>">
                                            <?= h($row['company_name']) ?>
                                        </td>

                                        <td class="cl-reg">
                                            <?php if (!empty($row['registration_no'])): ?>
                                                Reg: <?= h($row['registration_no']) ?>
                                            <?php else: ?>
                                                <span class="cl-muted">—</span>
                                            <?php endif; ?>
                                        </td>

                                        <td class="cl-mono">
                                            <?= !empty($row['tin_no']) ? h($row['tin_no']) : '<span class="cl-muted">—</span>' ?>
                                        </td>

                                        <td>
                                            <?php if (!empty($row['sector'])): ?>
                                                <span class="cl-badge cl-sector"><?= h($row['sector']) ?></span>
                                            <?php else: ?>
                                                <span class="cl-muted">—</span>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?= !empty($row['industry']) ? h($row['industry']) : '<span class="cl-muted">—</span>' ?>
                                        </td>

                                        <td class="cl-rep" title="<?= h($row['contact_person']) ?>">
                                            <?= !empty($row['contact_person']) ? h($row['contact_person']) : '<span class="cl-muted">—</span>' ?>
                                        </td>

                                        <td><span class="cl-eng"><?= (int)$row['eng_count'] ?></span></td>

                                        <td>
                                            <span class="cl-badge <?= h($statusClass[$status] ?? 'cl-inactive') ?>"><?= h($status) ?></span>
                                        </td>

                                        <td class="cl-contact" title="<?= h($contactLine) ?>">
                                            <?= $contactLine !== '' ? h($contactLine) : '<span class="cl-muted">—</span>' ?>
                                        </td>

                                        <td>
                                            <div class="cl-act">
                                                <a href="client_dashboard.php?client_id=<?= $cid ?>" class="btn btn-sm btn-brand cl-ico" title="Client dashboard" aria-label="Dashboard for <?= h($row['company_name']) ?>">
                                                    <i class="bi bi-speedometer2"></i>
                                                </a>

                                                <a href="view_client.php?id=<?= $cid ?>" class="btn btn-sm btn-outline-secondary bg-white" title="View client profile">
                                                    <i class="bi bi-eye me-1"></i>View
                                                </a>

                                                <?php if ($hasPermission('edit')): ?>
                                                    <a href="edit_client.php?id=<?= $cid ?>" class="btn btn-sm btn-outline-primary cl-ico"
                                                       title="Edit client" aria-label="Edit <?= h($row['company_name']) ?>">
                                                        <i class="bi bi-pencil-square"></i>
                                                    </a>
                                                <?php endif; ?>

                                                <?php if ($hasPermission('delete')): ?>
                                                    <form method="post" class="d-inline js-delete" data-name="<?= h($row['company_name']) ?>">
                                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                        <input type="hidden" name="id" value="<?= $cid ?>">
                                                        <input type="hidden" name="return_qs" value="<?= h($returnQs) ?>">
                                                        <button type="submit" name="delete_client" class="btn btn-sm btn-outline-danger cl-ico"
                                                                title="Delete client" aria-label="Delete <?= h($row['company_name']) ?>">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="11" class="cl-empty">
                                        <i class="bi bi-building fs-3 d-block mb-2"></i>
                                        <?= $hasFilters ? 'No clients match your search or filters.' : 'No clients registered yet.' ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- FOOTER + PAGINATION -->
                    <div class="cl-foot">
                        <span>
                            <?php if ($total > 0): ?>
                                Showing <?= (int)(($page - 1) * $perPage + 1) ?>&ndash;<?= (int)(($page - 1) * $perPage + count($rows)) ?>
                                of <?= (int)$total ?> client<?= $total === 1 ? '' : 's' ?>
                            <?php else: ?>
                                No records to display
                            <?php endif; ?>
                        </span>

                        <?php if ($totalPages > 1): ?>
                            <nav aria-label="Client pages">
                                <ul class="pagination pagination-sm">
                                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                        <a class="page-link" href="<?= h($urlWith(['page' => (string)max(1, $page - 1)])) ?>">&laquo;</a>
                                    </li>
                                    <?php
                                    $start = max(1, $page - 2);
                                    $end   = min($totalPages, $page + 2);
                                    if ($start > 1) {
                                        echo '<li class="page-item"><a class="page-link" href="' . h($urlWith(['page' => ''])) . '">1</a></li>';
                                        if ($start > 2) echo '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
                                    }
                                    for ($p = $start; $p <= $end; $p++) {
                                        echo '<li class="page-item ' . ($p === $page ? 'active' : '') . '"><a class="page-link" href="'
                                           . h($urlWith(['page' => $p > 1 ? (string)$p : ''])) . '">' . $p . '</a></li>';
                                    }
                                    if ($end < $totalPages) {
                                        if ($end < $totalPages - 1) echo '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
                                        echo '<li class="page-item"><a class="page-link" href="' . h($urlWith(['page' => (string)$totalPages])) . '">' . $totalPages . '</a></li>';
                                    }
                                    ?>
                                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                        <a class="page-link" href="<?= h($urlWith(['page' => (string)min($totalPages, $page + 1)])) ?>">&raquo;</a>
                                    </li>
                                </ul>
                            </nav>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Sector / status dropdowns apply immediately
    document.querySelectorAll('#clFilter select[data-auto]').forEach(function (el) {
        el.addEventListener('change', function () {
            document.getElementById('clFilter').submit();
        });
    });

    // Delete confirmation names the client
    document.querySelectorAll('form.js-delete').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            var name = form.dataset.name || 'this client';
            if (!confirm('Delete "' + name + '"? This action cannot be undone.')) {
                e.preventDefault();
            }
        });
    });
});
</script>

<?php
require_once __DIR__ . '/../../includes/footer-1.php';