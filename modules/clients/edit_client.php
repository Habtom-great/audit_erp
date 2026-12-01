<?php
/**
 * ============================================================
 * KG CERTIFIED AUDIT FIRM
 * File: modules/clients/edit_client.php
 * Client Selection & Record Update
 * ============================================================
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth.php';
require_login();

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/access_control.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if (!function_exists('kg_has_permission') || !kg_has_permission('clients', 'edit')) {
    http_response_code(403);
    exit('Access denied. You do not have permission to edit clients.');
}

if (empty($_SESSION['hab_csrf_token'])) {
    $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['hab_csrf_token'];

if (!function_exists('h')) {
    function h($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$SECTORS = ['Private', 'Government', 'NGO', 'Manufacturing', 'Trading', 'Service'];
$STATUSES = ['Active', 'Inactive', 'Suspended', 'High Risk'];
$INDUSTRY_TYPES = [
    'Private Limited Company (PLC)',
    'Share Company (SC)',
    'Sole Proprietorship',
    'Partnership',
    'Public Enterprise',
    'Non-Governmental Organisation',
    'Government Institution',
    'Cooperative',
    'Other',
];

$statusClass = [
    'Active'    => 'ec-active',
    'Inactive'  => 'ec-inactive',
    'Suspended' => 'ec-suspended',
    'High Risk' => 'ec-high',
];

$error = '';
$success = '';

$clientId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$clientId && isset($_POST['client_id'])) {
    $clientId = filter_var($_POST['client_id'], FILTER_VALIDATE_INT);
}

// ------------------------------------------------------------
// UPDATE CLIENT (POST)
// ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_client'])) {
    $submittedToken = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($csrfToken, $submittedToken)) {
        $error = 'Your session security token is invalid. Please refresh and try again.';
    } else {
        $companyName    = trim((string)($_POST['company_name'] ?? ''));
        $registrationNo = trim((string)($_POST['registration_no'] ?? ''));
        $tinNo          = trim((string)($_POST['tin_no'] ?? ''));
        $sector         = trim((string)($_POST['sector'] ?? ''));
        $industry       = trim((string)($_POST['industry'] ?? ''));
        $industryType   = trim((string)($_POST['industry_type'] ?? ''));
        $contactPerson  = trim((string)($_POST['contact_person'] ?? ''));
        $phone          = trim((string)($_POST['phone'] ?? ''));
        $email          = trim((string)($_POST['email'] ?? ''));
        $address        = trim((string)($_POST['address'] ?? ''));
        $status         = trim((string)($_POST['status'] ?? 'Active'));
        $pieStatus      = ((string)($_POST['pie_status'] ?? '0') === '1') ? 1 : 0;

        if (!$clientId || $clientId <= 0) {
            $error = 'Invalid client reference.';
        } elseif ($companyName === '') {
            $error = 'Company or organisation name is required.';
        } elseif (mb_strlen($companyName) > 200) {
            $error = 'Company name cannot exceed 200 characters.';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (!in_array($status, $STATUSES, true)) {
            $error = 'Invalid client status selected.';
        } else {
            try {
                $stmt = $conn->prepare('
                    UPDATE clients SET
                        company_name    = :company_name,
                        registration_no = :registration_no,
                        tin_no          = :tin_no,
                        sector          = :sector,
                        industry        = :industry,
                        industry_type   = CASE WHEN :industry_type <> \'\' THEN :industry_type ELSE industry_type END,
                        contact_person  = :contact_person,
                        phone           = :phone,
                        email           = :email,
                        address         = :address,
                        status          = :status,
                        pie_status      = :pie_status
                    WHERE client_id = :client_id
                ');

                $stmt->execute([
                    ':company_name'    => $companyName,
                    ':registration_no' => $registrationNo ?: null,
                    ':tin_no'          => $tinNo ?: null,
                    ':sector'          => $sector ?: null,
                    ':industry'        => $industry ?: null,
                    ':industry_type'   => $industryType,
                    ':contact_person'  => $contactPerson ?: null,
                    ':phone'           => $phone ?: null,
                    ':email'           => $email ?: null,
                    ':address'         => $address ?: null,
                    ':status'          => $status,
                    ':pie_status'      => $pieStatus,
                    ':client_id'       => $clientId,
                ]);

                $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
                header('Location: edit_client.php?id=' . (int)$clientId . '&updated=1', true, 303);
                exit;
            } catch (PDOException $ex) {
                error_log('KG ERP client update error: ' . $ex->getMessage());
                $error = 'Unable to update client information. Please try again.';
            }
        }
    }
}

// ------------------------------------------------------------
// LOAD CLIENT OR REGISTER LIST
// ------------------------------------------------------------
$client = null;
$clients = [];

if ($clientId && $clientId > 0) {
    try {
        $stmt = $conn->prepare('
            SELECT client_id, company_name, registration_no, tin_no, sector, industry,
                   industry_type, contact_person, phone, email, address, status, pie_status
            FROM clients
            WHERE client_id = ?
            LIMIT 1
        ');
        $stmt->execute([$clientId]);
        $client = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$client && $error === '') {
            $error = 'The selected client record could not be found.';
        }
    } catch (PDOException $ex) {
        error_log('KG ERP client loading error: ' . $ex->getMessage());
        $error = 'Unable to retrieve client information.';
    }
} else {
    try {
        $stmt = $conn->query('
            SELECT client_id, company_name, registration_no, tin_no, sector, industry, status
            FROM clients
            ORDER BY client_id DESC, company_name ASC
        ');
        $clients = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $ex) {
        error_log('KG ERP client list error: ' . $ex->getMessage());
        $error = 'Unable to load the client register.';
    }
}

if (isset($_GET['updated']) && $_GET['updated'] === '1' && $error === '') {
    $success = 'Client record updated successfully.';
}

$pageTitle = 'Edit Client';
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.ec{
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
.ec-page{
    background:#f8fafc;
    min-height:calc(100vh - 64px);
    padding:18px 20px 32px;
}
.ec-top{
    display:flex;
    flex-wrap:wrap;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    margin-bottom:14px;
}
.ec-title-wrap{
    display:flex;
    align-items:center;
    gap:11px;
}
.ec-ico{
    width:38px;
    height:38px;
    border-radius:9px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    background:var(--brand-soft);
    color:var(--brand);
    border:1px solid #ccfbf1;
    font-size:18px;
}
.ec-top h4{
    font-size:19px;
    font-weight:700;
    letter-spacing:-0.015em;
    color:var(--navy);
    margin:0;
}
.ec-top small{
    color:var(--ink-muted);
    font-size:12px;
    display:block;
    margin-top:1px;
}
.ec-id-pill{
    display:inline-flex;
    align-items:center;
    gap:6px;
    background:#fff;
    border:1px solid var(--line);
    border-radius:8px;
    padding:5px 11px;
    font-size:12px;
    color:var(--ink-muted);
    font-weight:600;
}
.ec-id-pill b{
    font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;
    font-size:13px;
    color:var(--navy);
    font-variant-numeric:tabular-nums;
}
.ec .btn{
    font-size:12.5px;
    font-weight:600;
    border-radius:8px;
    padding:.34rem .74rem;
    transition:all .15s ease;
}
.ec .btn-brand{
    background:var(--brand);
    border-color:var(--brand);
    color:#fff;
    box-shadow:0 1px 2px rgba(15,118,110,.18);
}
.ec .btn-brand:hover{
    background:var(--brand-dark);
    border-color:var(--brand-dark);
    color:#fff;
}
.ec :focus-visible{
    outline:2px solid var(--brand);
    outline-offset:2px;
}

.ec-card{
    background:#fff;
    border:1px solid var(--line);
    border-radius:10px;
    box-shadow:0 1px 2px rgba(15,23,42,.03);
    margin-bottom:14px;
    overflow:hidden;
}
.ec-head{
    display:flex;
    flex-wrap:wrap;
    justify-content:space-between;
    align-items:center;
    gap:8px;
    padding:9px 16px;
    background:#f8fafc;
    border-bottom:1px solid var(--line);
    color:var(--navy);
    font-size:11.5px;
    font-weight:700;
    text-transform:uppercase;
    letter-spacing:.04em;
}
.ec-head-left{
    display:inline-flex;
    align-items:center;
    gap:8px;
}
.ec-head i{
    color:var(--brand);
    font-size:14px;
}
.ec-body{
    padding:14px 16px;
}
.ec-filter{
    padding:10px 16px;
    border-bottom:1px solid var(--line);
    background:#fcfcfd;
}
.ec .form-label{
    font-size:11.5px;
    font-weight:600;
    color:#334155;
    margin-bottom:4px;
}
.ec .form-control,
.ec .form-select{
    font-size:12.5px;
    min-height:34px;
    padding:4px 10px;
    border-color:#cbd5e1;
    border-radius:7px;
    color:var(--ink);
}
.ec textarea.form-control{
    min-height:70px;
    padding:7px 10px;
}
.ec .form-control:focus,
.ec .form-select:focus{
    border-color:var(--brand);
    box-shadow:0 0 0 3px rgba(15,118,110,.12);
}
.ec .req{color:#dc2626;}

/* Single-Row Selector Table */
.ec-table{
    width:100%;
    border-collapse:separate;
    border-spacing:0;
    min-width:880px;
}
.ec-table th{
    background:#f8fafc;
    color:#475569;
    font-size:11px;
    font-weight:700;
    padding:8px 12px;
    text-align:left;
    border-bottom:1px solid var(--line);
    white-space:nowrap;
    text-transform:uppercase;
    letter-spacing:.04em;
}
.ec-table td{
    padding:8px 12px;
    border-bottom:1px solid var(--line-soft);
    font-size:12.5px;
    color:var(--ink);
    vertical-align:middle;
    white-space:nowrap;
}
.ec-table tbody tr:last-child td{border-bottom:0;}
.ec-table tbody tr:hover td{background:#f8fafc;}
.ec-id{
    font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;
    font-weight:700;
    color:var(--navy);
    font-variant-numeric:tabular-nums;
}
.ec-name{
    font-weight:600;
    color:var(--navy);
    max-width:260px;
    overflow:hidden;
    text-overflow:ellipsis;
}
.ec-reg{
    font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;
    font-size:12px;
    color:#334155;
    font-variant-numeric:tabular-nums;
}
.ec-mono{font-variant-numeric:tabular-nums;color:#334155;}
.ec-muted{color:var(--ink-muted);}

.ec-badge{
    display:inline-flex;
    align-items:center;
    padding:2px 9px;
    border-radius:999px;
    font-size:11.5px;
    font-weight:600;
    line-height:1.35;
}
.ec-active{background:#dcfce7;color:#166534;}
.ec-inactive{background:#f1f5f9;color:#475569;}
.ec-suspended{background:#fef3c7;color:#92400e;}
.ec-high{background:#fee2e2;color:#991b1b;}
.ec-sector{background:#eff6ff;color:#1d4ed8;}

.ec-foot{
    display:flex;
    flex-wrap:wrap;
    justify-content:space-between;
    align-items:center;
    gap:10px;
    padding-top:4px;
}

@media(max-width:768px){
    .ec-page{padding:14px 12px 26px;}
    .ec-body{padding:12px;}
}
</style>

<div class="d-flex">
    <div class="no-print">
        <?php require_once __DIR__ . '/../../includes/sidebar-1.php'; ?>
    </div>

    <main class="flex-grow-1 ec">
        <div class="ec-page">

            <!-- HEADER -->
            <div class="ec-top">
                <div class="ec-title-wrap">
                    <div class="ec-ico"><i class="bi bi-pencil-square"></i></div>
                    <div>
                        <h4>Edit Client Record</h4>
                        <small>Update statutory identifiers, sector classification, and contact details</small>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <?php if ($client): ?>
                        <span class="ec-id-pill">
                            <i class="bi bi-hash" style="color:var(--brand)"></i>
                            Client ID: <b><?= (int)$client['client_id'] ?></b>
                        </span>
                        <a href="edit_client.php" class="btn btn-outline-secondary bg-white">
                            <i class="bi bi-list-ul me-1"></i>All Clients
                        </a>
                    <?php endif; ?>
                    <a href="clients_list.php" class="btn btn-outline-secondary bg-white">
                        <i class="bi bi-arrow-left me-1"></i>Client Register
                    </a>
                </div>
            </div>

            <!-- ALERTS -->
            <?php if ($error !== ''): ?>
                <div class="alert alert-danger alert-dismissible fade show py-2 small" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i><?= h($error) ?>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="alert alert-success alert-dismissible fade show py-2 small" role="alert">
                    <i class="bi bi-check-circle-fill me-1"></i><?= h($success) ?>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if (!$clientId): ?>

                <!-- CLIENT SELECTOR REGISTER -->
                <div class="ec-card">
                    <div class="ec-head">
                        <span class="ec-head-left"><i class="bi bi-building"></i>Select Client to Edit</span>
                        <span class="badge bg-light text-dark border"><?= count($clients) ?> records</span>
                    </div>

                    <div class="ec-filter">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                            <input type="search" id="clientSearch" class="form-control"
                                   placeholder="Search by Client ID, company name, Reg no, TIN, sector, or industry...">
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="ec-table" id="clientsTable">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Company</th>
                                    <th>Registration No.</th>
                                    <th>TIN</th>
                                    <th>Sector</th>
                                    <th>Industry</th>
                                    <th>Status</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if ($clients): ?>
                                <?php foreach ($clients as $row):
                                    $st = $row['status'] ?: 'Active';
                                    $cid = (int)$row['client_id'];
                                ?>
                                    <tr>
                                        <td class="ec-id"><?= $cid ?></td>
                                        <td class="ec-name" title="<?= h($row['company_name']) ?>"><?= h($row['company_name']) ?></td>
                                        <td class="ec-reg">
                                            <?= !empty($row['registration_no']) ? 'Reg: ' . h($row['registration_no']) : '<span class="ec-muted">—</span>' ?>
                                        </td>
                                        <td class="ec-mono"><?= !empty($row['tin_no']) ? h($row['tin_no']) : '<span class="ec-muted">—</span>' ?></td>
                                        <td>
                                            <?= !empty($row['sector']) ? '<span class="ec-badge ec-sector">' . h($row['sector']) . '</span>' : '<span class="ec-muted">—</span>' ?>
                                        </td>
                                        <td><?= !empty($row['industry']) ? h($row['industry']) : '<span class="ec-muted">—</span>' ?></td>
                                        <td><span class="ec-badge <?= h($statusClass[$st] ?? 'ec-inactive') ?>"><?= h($st) ?></span></td>
                                        <td class="text-end">
                                            <a href="edit_client.php?id=<?= $cid ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-pencil-square me-1"></i>Edit
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">No registered clients found.</td>
                                </tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            <?php elseif ($client): ?>

                <!-- CLIENT EDIT FORM -->
                <form method="post" action="edit_client.php?id=<?= (int)$client['client_id'] ?>">
                    <input type="hidden" name="client_id" value="<?= (int)$client['client_id'] ?>">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">

                    <div class="ec-card">
                        <div class="ec-head">
                            <span class="ec-head-left"><i class="bi bi-building"></i>1. Entity &amp; Statutory Details</span>
                            <span class="ec-id">ID: <?= (int)$client['client_id'] ?></span>
                        </div>
                        <div class="ec-body">
                            <div class="row g-3">
                                <div class="col-lg-6 col-md-8">
                                    <label class="form-label" for="company_name">Company / Organisation Name <span class="req">*</span></label>
                                    <input type="text" id="company_name" name="company_name" class="form-control" maxlength="200"
                                           value="<?= h($client['company_name']) ?>" required>
                                </div>
                                <div class="col-lg-3 col-md-4">
                                    <label class="form-label" for="registration_no">Registration No.</label>
                                    <input type="text" id="registration_no" name="registration_no" class="form-control" maxlength="100"
                                           value="<?= h($client['registration_no']) ?>">
                                </div>
                                <div class="col-lg-3 col-md-4">
                                    <label class="form-label" for="tin_no">TIN No.</label>
                                    <input type="text" id="tin_no" name="tin_no" class="form-control" maxlength="50"
                                           value="<?= h($client['tin_no']) ?>">
                                </div>
                                <div class="col-lg-4 col-md-4">
                                    <label class="form-label" for="industry_type">Entity / Legal Type</label>
                                    <select id="industry_type" name="industry_type" class="form-select">
                                        <option value="">Keep current (<?= h($client['industry_type'] ?: 'Unspecified') ?>)</option>
                                        <?php foreach ($INDUSTRY_TYPES as $type): ?>
                                            <option value="<?= h($type) ?>" <?= ($client['industry_type'] ?? '') === $type ? 'selected' : '' ?>>
                                                <?= h($type) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-lg-4 col-md-6">
                                    <label class="form-label" for="sector">Sector</label>
                                    <select id="sector" name="sector" class="form-select">
                                        <option value="">Select sector</option>
                                        <?php
                                        $secList = $SECTORS;
                                        if (!empty($client['sector']) && !in_array($client['sector'], $secList, true)) {
                                            $secList[] = $client['sector'];
                                        }
                                        foreach ($secList as $sec):
                                        ?>
                                            <option value="<?= h($sec) ?>" <?= ($client['sector'] ?? '') === $sec ? 'selected' : '' ?>>
                                                <?= h($sec) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-lg-4 col-md-6">
                                    <label class="form-label" for="industry">Industry</label>
                                    <input type="text" id="industry" name="industry" class="form-control" maxlength="150"
                                           value="<?= h($client['industry']) ?>">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="ec-card">
                        <div class="ec-head">
                            <span class="ec-head-left"><i class="bi bi-person-lines-fill"></i>2. Contact, Address &amp; Status</span>
                        </div>
                        <div class="ec-body">
                            <div class="row g-3">
                                <div class="col-lg-4 col-md-6">
                                    <label class="form-label" for="contact_person">Representative / Contact Person</label>
                                    <input type="text" id="contact_person" name="contact_person" class="form-control" maxlength="150"
                                           value="<?= h($client['contact_person']) ?>">
                                </div>
                                <div class="col-lg-4 col-md-6">
                                    <label class="form-label" for="phone">Telephone / Mobile</label>
                                    <input type="tel" id="phone" name="phone" class="form-control" maxlength="50"
                                           value="<?= h($client['phone']) ?>">
                                </div>
                                <div class="col-lg-4 col-md-6">
                                    <label class="form-label" for="email">Email Address</label>
                                    <input type="email" id="email" name="email" class="form-control" maxlength="150"
                                           value="<?= h($client['email']) ?>">
                                </div>
                                <div class="col-lg-6 col-md-6">
                                    <label class="form-label" for="address">Business Address</label>
                                    <input type="text" id="address" name="address" class="form-control"
                                           value="<?= h($client['address']) ?>">
                                </div>
                                <div class="col-lg-3 col-md-6">
                                    <label class="form-label" for="status">Client Status <span class="req">*</span></label>
                                    <select id="status" name="status" class="form-select" required>
                                        <?php foreach ($STATUSES as $st): ?>
                                            <option value="<?= h($st) ?>" <?= ($client['status'] ?? 'Active') === $st ? 'selected' : '' ?>>
                                                <?= h($st) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-lg-3 col-md-6">
                                    <label class="form-label" for="pie_status">Public Interest Entity (PIE)</label>
                                    <select id="pie_status" name="pie_status" class="form-select">
                                        <option value="0" <?= empty($client['pie_status']) ? 'selected' : '' ?>>No (Non-PIE)</option>
                                        <option value="1" <?= !empty($client['pie_status']) ? 'selected' : '' ?>>Yes (PIE)</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="ec-foot">
                        <span class="text-muted small"><span class="req">*</span> Required field &middot; Client ID <strong><?= (int)$client['client_id'] ?></strong> is immutable</span>
                        <div class="d-flex gap-2">
                            <a href="clients_list.php" class="btn btn-outline-secondary bg-white">Cancel</a>
                            <button type="submit" name="update_client" class="btn btn-brand">
                                <i class="bi bi-check-lg me-1"></i>Save Changes
                            </button>
                        </div>
                    </div>
                </form>

            <?php endif; ?>

        </div>
    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('clientSearch');
    const table = document.getElementById('clientsTable');

    if (searchInput && table) {
        searchInput.addEventListener('input', function () {
            const query = this.value.trim().toLowerCase();
            table.querySelectorAll('tbody tr').forEach(function (row) {
                row.style.display = row.textContent.toLowerCase().includes(query) ? '' : 'none';
            });
        });
    }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>