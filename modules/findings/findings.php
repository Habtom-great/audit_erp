<?php
// ============================================================================
// 1. INIT & AUTHENTICATION
// Configures error reporting, session, PDO exception mode, and login check.
// ============================================================================
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
ini_set('log_errors', '1');

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

require_login();
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);


// ============================================================================
// 2. HELPERS & INPUTS
// Defines escaping, date formatting, and reference code display helpers.
// ============================================================================
function fr_h($value) {
    return htmlspecialchars((string)($value ?? 'N/A'), ENT_QUOTES, 'UTF-8');
}

function fr_date($value) {
    return !empty($value) ? date('d M Y', strtotime($value)) : 'N/A';
}

function fr_finding_code(array $row): string {
    $stored = trim((string)($row['finding_code'] ?? ''));
    if ($stored !== '') {
        return $stored;
    }
    $id = (int)($row['finding_id'] ?? 0);
    return $id > 0 ? sprintf('FND-%s-%05d', date('Y'), $id) : 'N/A';
}

$clientId = filter_input(INPUT_GET, 'client_id', FILTER_VALIDATE_INT);
$exportType = $_GET['export'] ?? '';
$clientSummary = [];
$selectedClient = null;
$companyFindings = [];
$pageError = '';


// ============================================================================
// 3. REGISTER DATA & CSV EXPORT
// Loads client findings + CSV download or client-level summary counts.
// ============================================================================
try {
    if ($clientId) {
        $stmt = $conn->prepare("
            SELECT client_id, company_name
            FROM clients
            WHERE client_id = ?
        ");
        $stmt->execute([$clientId]);
        $selectedClient = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$selectedClient) {
            $pageError = 'Selected client was not found.';
        } else {
            try {
                $stmt = $conn->prepare("
                    SELECT
                        f.finding_id,
                        f.finding_code,
                        f.finding_title,
                        f.severity,
                        f.status,
                        f.audit_area,
                        f.financial_impact,
                        f.target_completion_date,
                        f.responsible_person,
                        f.prepared_by,
                        f.reviewed_by,
                        e.engagement_id,
                        e.engagement_title,
                        e.audit_year,
                        c.company_name
                    FROM audit_findings f
                    INNER JOIN audit_engagements e
                        ON f.engagement_id = e.engagement_id
                    INNER JOIN clients c
                        ON e.client_id = c.client_id
                    WHERE c.client_id = ?
                    ORDER BY f.finding_id DESC
                ");
                $stmt->execute([$clientId]);
                $companyFindings = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (PDOException $codeMissingEx) {
                $stmt = $conn->prepare("
                    SELECT
                        f.finding_id,
                        f.finding_title,
                        f.severity,
                        f.status,
                        f.audit_area,
                        f.financial_impact,
                        f.target_completion_date,
                        f.responsible_person,
                        f.prepared_by,
                        f.reviewed_by,
                        e.engagement_id,
                        e.engagement_title,
                        e.audit_year,
                        c.company_name
                    FROM audit_findings f
                    INNER JOIN audit_engagements e
                        ON f.engagement_id = e.engagement_id
                    INNER JOIN clients c
                        ON e.client_id = c.client_id
                    WHERE c.client_id = ?
                    ORDER BY f.finding_id DESC
                ");
                $stmt->execute([$clientId]);
                $companyFindings = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }

            if ($exportType === 'csv') {
                $safeSlug = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$selectedClient['company_name']);
                $filename = 'findings_' . strtolower(trim($safeSlug, '_')) . '_' . date('Ymd') . '.csv';

                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                header('Pragma: no-cache');
                header('Expires: 0');

                $out = fopen('php://output', 'w');
                fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

                fputcsv($out, [
                    'Finding Code', 'Finding ID', 'Client', 'Engagement', 'Finding Title',
                    'Audit Area', 'Severity', 'Status', 'Financial Impact',
                    'Target Date', 'Responsible Person', 'Prepared By', 'Reviewed By'
                ]);

                foreach ($companyFindings as $row) {
                    $engLabel = 'ENG-' . (int)$row['engagement_id'] . ' ' . (string)($row['engagement_title'] ?? '');
                    fputcsv($out, [
                        fr_finding_code($row),
                        $row['finding_id'],
                        $row['company_name'],
                        trim($engLabel),
                        $row['finding_title'],
                        $row['audit_area'],
                        $row['severity'],
                        $row['status'],
                        $row['financial_impact'],
                        !empty($row['target_completion_date']) ? date('Y-m-d', strtotime($row['target_completion_date'])) : '',
                        $row['responsible_person'],
                        $row['prepared_by'],
                        $row['reviewed_by']
                    ]);
                }

                fclose($out);
                exit;
            }
        }
    } else {
        $stmt = $conn->query("
            SELECT
                c.client_id,
                c.company_name,
                COUNT(f.finding_id) AS total_findings,
                SUM(CASE WHEN f.status = 'Open' THEN 1 ELSE 0 END) AS open_count,
                SUM(CASE WHEN f.status = 'In Progress' THEN 1 ELSE 0 END) AS progress_count,
                SUM(CASE WHEN f.status = 'Resolved' THEN 1 ELSE 0 END) AS resolved_count,
                SUM(CASE WHEN f.severity IN ('Critical', 'High') AND f.status != 'Resolved' THEN 1 ELSE 0 END) AS high_risk_count
            FROM clients c
            LEFT JOIN audit_engagements e
                ON e.client_id = c.client_id
            LEFT JOIN audit_findings f
                ON f.engagement_id = e.engagement_id
            GROUP BY c.client_id, c.company_name
            ORDER BY total_findings DESC, c.company_name ASC
        ");
        $clientSummary = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    error_log('HAB Audit ERP - Findings Register Error: ' . $e->getMessage());
    $pageError = 'Unable to load findings information.';
}


// ============================================================================
// 4. HEADER & STYLES
// Includes shared header and defines register and print styles.
// ============================================================================
include __DIR__ . '/../../includes/header-1.php';
?>

<style>
body {
    background-color: #f4f6f9;
}

.findings-register {
    font-size: 12px;
    padding-top: 16px;
    padding-bottom: 30px;
}

.findings-register .panel {
    border: 1px solid #e9edf5;
    border-radius: 12px;
    background: #ffffff;
    box-shadow: 0 3px 12px rgba(15, 23, 42, 0.04);
}

.findings-register .compact-table {
    font-size: 11px;
    margin-bottom: 0;
}

.findings-register .compact-table th,
.findings-register .compact-table td {
    padding: 6px 8px;
    vertical-align: middle;
    white-space: nowrap;
}

.findings-register .compact-table td.title-cell {
    max-width: 240px;
    overflow: hidden;
    text-overflow: ellipsis;
}

.findings-register .compact-table td.eng-cell {
    max-width: 170px;
    overflow: hidden;
    text-overflow: ellipsis;
}

.findings-register .compact-table .badge {
    font-size: 10px;
    padding: 3px 7px;
}

.findings-register .compact-table .btn-sm {
    font-size: 10.5px;
    padding: 2px 7px;
}

@media print {
    body {
        background: #ffffff !important;
    }
    .no-print,
    nav,
    aside,
    .sidebar {
        display: none !important;
    }
    .findings-register {
        padding: 0 !important;
    }
    .findings-register .panel {
        box-shadow: none !important;
        border: 1px solid #d1d5db !important;
    }
    .findings-register .compact-table th,
    .findings-register .compact-table td {
        white-space: normal !important;
        font-size: 10px !important;
        padding: 4px 6px !important;
    }
}
</style>

<!-- ========================================================================
     5. REGISTER VIEW
     Renders single-client compact findings table or client summary table.
     ======================================================================== -->
<div class="container-fluid findings-register">
    <div class="row justify-content-center">
        <div class="col-12 col-xxl-11 mx-auto">

            <?php if ($clientId && $selectedClient): ?>
                <div class="panel p-3 mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h4 class="fw-bold mb-0"><?= fr_h($selectedClient['company_name']) ?> — Audit Findings</h4>
                        <div class="text-muted small">
                            <?= count($companyFindings) ?> finding(s) recorded
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 no-print">
                        <a href="findings.php" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-arrow-left"></i> All Clients
                        </a>
                        <button type="button" onclick="window.print()" class="btn btn-sm btn-outline-dark">
                            <i class="bi bi-printer"></i> Print
                        </button>
                        <a href="findings.php?client_id=<?= (int)$clientId ?>&export=csv" class="btn btn-sm btn-outline-success">
                            <i class="bi bi-download"></i> Download CSV
                        </a>
                        <a href="add_findings.php?client_id=<?= (int)$clientId ?>" class="btn btn-sm btn-primary">
                            <i class="bi bi-plus-circle"></i> Add Finding
                        </a>
                    </div>
                </div>

                <?php if (!empty($_GET['created'])): ?>
                    <div class="alert alert-success py-2 rounded-3 no-print">Audit finding saved successfully.</div>
                <?php elseif (!empty($_GET['updated'])): ?>
                    <div class="alert alert-success py-2 rounded-3 no-print">Audit finding updated successfully.</div>
                <?php elseif (!empty($_GET['deleted'])): ?>
                    <div class="alert alert-warning py-2 rounded-3 no-print">Audit finding removed.</div>
                <?php endif; ?>

                <div class="panel p-2">
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered compact-table">
                            <thead class="table-light">
                                <tr>
                                    <th>Ref Code</th>
                                    <th>ID</th>
                                    <th>Finding Title</th>
                                    <th>Engagement</th>
                                    <th>Audit Area</th>
                                    <th>Severity</th>
                                    <th>Status</th>
                                    <th>Target</th>
                                    <th>Responsible</th>
                                    <th class="no-print">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($companyFindings)): ?>
                                    <tr>
                                        <td colspan="10" class="text-center py-4 text-muted">
                                            No audit findings recorded for <?= fr_h($selectedClient['company_name']) ?> yet.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($companyFindings as $row): ?>
                                        <?php
                                        $sevClass = match (strtolower($row['severity'] ?? '')) {
                                            'critical', 'high' => 'danger',
                                            'medium' => 'warning text-dark',
                                            'low' => 'success',
                                            default => 'secondary'
                                        };
                                        $stClass = match ($row['status'] ?? '') {
                                            'Open' => 'danger',
                                            'In Progress' => 'warning text-dark',
                                            'Resolved' => 'success',
                                            default => 'secondary'
                                        };
                                        $engDisplay = 'ENG-' . (int)$row['engagement_id'] . ' ' . (string)($row['engagement_title'] ?? '');
                                        $refCode = fr_finding_code($row);
                                        ?>
                                        <tr>
                                            <td><span class="badge bg-light text-dark border"><?= fr_h($refCode) ?></span></td>
                                            <td>#<?= (int)$row['finding_id'] ?></td>
                                            <td class="title-cell" title="<?= fr_h($row['finding_title']) ?>">
                                                <strong><?= fr_h($row['finding_title']) ?></strong>
                                            </td>
                                            <td class="eng-cell" title="<?= fr_h($engDisplay) ?>">
                                                <?= fr_h($engDisplay) ?>
                                            </td>
                                            <td><?= fr_h($row['audit_area']) ?></td>
                                            <td><span class="badge bg-<?= $sevClass ?>"><?= fr_h($row['severity']) ?></span></td>
                                            <td><span class="badge bg-<?= $stClass ?>"><?= fr_h($row['status']) ?></span></td>
                                            <td><?= fr_date($row['target_completion_date']) ?></td>
                                            <td><?= fr_h($row['responsible_person']) ?></td>
                                            <td class="no-print">
                                                <a href="edit_findings.php?id=<?= (int)$row['finding_id'] ?>" class="btn btn-sm btn-outline-primary">
                                                    View / Edit
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            <?php else: ?>
                <div class="panel p-3 mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h4 class="fw-bold mb-1">Client Audit Findings Register</h4>
                        <div class="text-muted">Select a client to view its findings list or open a specific finding</div>
                    </div>
                    <div class="d-flex gap-2 no-print">
                        <a href="findings_dashboard.php" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-speedometer2"></i> Dashboard
                        </a>
                        <a href="add_findings.php" class="btn btn-sm btn-primary">
                            <i class="bi bi-plus-circle"></i> Add Finding
                        </a>
                    </div>
                </div>

                <?php if (!empty($_GET['created'])): ?>
                    <div class="alert alert-success py-2 rounded-3 no-print">Audit finding saved successfully.</div>
                <?php elseif (!empty($_GET['updated'])): ?>
                    <div class="alert alert-success py-2 rounded-3 no-print">Audit finding updated successfully.</div>
                <?php elseif (!empty($_GET['deleted'])): ?>
                    <div class="alert alert-warning py-2 rounded-3 no-print">Audit finding removed.</div>
                <?php endif; ?>

                <?php if ($pageError): ?>
                    <div class="alert alert-danger py-2 rounded-3"><?= fr_h($pageError) ?></div>
                <?php endif; ?>

                <div class="panel p-2">
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered compact-table">
                            <thead class="table-light">
                                <tr>
                                    <th>Client ID</th>
                                    <th>Client Name</th>
                                    <th>Total Findings</th>
                                    <th>Open</th>
                                    <th>In Progress</th>
                                    <th>Resolved</th>
                                    <th>Active Critical/High</th>
                                    <th class="no-print">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($clientSummary)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center py-4 text-muted">
                                            No registered clients found.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($clientSummary as $client): ?>
                                        <tr>
                                            <td>#<?= (int)$client['client_id'] ?></td>
                                            <td><strong><?= fr_h($client['company_name']) ?></strong></td>
                                            <td><span class="badge bg-primary"><?= (int)$client['total_findings'] ?></span></td>
                                            <td><?= (int)$client['open_count'] ?></td>
                                            <td><?= (int)$client['progress_count'] ?></td>
                                            <td><?= (int)$client['resolved_count'] ?></td>
                                            <td>
                                                <?php if ((int)$client['high_risk_count'] > 0): ?>
                                                    <span class="badge bg-danger"><?= (int)$client['high_risk_count'] ?></span>
                                                <?php else: ?>
                                                    <span class="text-muted">0</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="no-print">
                                                <a href="findings.php?client_id=<?= (int)$client['client_id'] ?>" class="btn btn-sm btn-outline-primary">
                                                    View Detail
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<?php
// ============================================================================
// 6. FOOTER
// Includes shared layout footer.
// ============================================================================
include __DIR__ . '/../../includes/footer-1.php';
?>