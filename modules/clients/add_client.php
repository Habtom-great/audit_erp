<?php
/**
 * ============================================================
 * KG CERTIFIED AUDIT FIRM
 * File: modules/clients/add_client.php
 * New Client Registration (Aligned to `clients` Schema)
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

if (!function_exists('kg_has_permission') || !kg_has_permission('clients', 'create')) {
    http_response_code(403);
    exit('Access denied. You do not have permission to register clients.');
}

if (empty($_SESSION['hab_csrf_token'])) {
    $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
}

if (!function_exists('h')) {
    function h($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Generates a unique 5-digit Client ID (10001 - 99999).
 */
function nextFiveDigitClientId(PDO $conn): int
{
    $stmt = $conn->query('SELECT COALESCE(MAX(client_id), 10000) FROM clients WHERE client_id BETWEEN 10000 AND 99998');
    $maxId = (int)$stmt->fetchColumn();
    $candidate = max(10001, $maxId + 1);

    if ($candidate > 99999) {
        throw new RuntimeException('5-digit Client ID range (10001-99999) is full.');
    }

    $chk = $conn->prepare('SELECT 1 FROM clients WHERE client_id = ? LIMIT 1');
    while ($candidate <= 99999) {
        $chk->execute([$candidate]);
        if (!$chk->fetchColumn()) {
            return $candidate;
        }
        $candidate++;
    }

    throw new RuntimeException('Unable to allocate a unique 5-digit Client ID.');
}

$SECTORS = ['Private', 'Government', 'NGO', 'Manufacturing', 'Trading', 'Service'];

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

$INDUSTRIES = [
    'Agriculture',
    'Manufacturing',
    'Construction',
    'Trading & Import/Export',
    'Hospitality & Tourism',
    'Transportation & Logistics',
    'Financial Services & Banking',
    'Insurance & Microfinance',
    'Real Estate & Property',
    'Information & Communication Technology',
    'Healthcare & Pharmaceuticals',
    'Education & Training',
    'Energy, Mining & Oil/Gas',
    'Non-Profit / NGO',
    'Professional & Business Services',
    'Other',
];

$STATUSES = ['Active', 'Inactive', 'Suspended', 'High Risk'];

$fields = [
    'company_name'    => '',
    'registration_no' => '',
    'tin_no'          => '',
    'sector'          => 'Private',
    'industry'        => '',
    'industry_type'   => 'Private Limited Company (PLC)',
    'contact_person'  => '',
    'phone'           => '',
    'email'           => '',
    'address'         => '',
    'status'          => 'Active',
    'pie_status'      => '0',
];

$error = '';
$previewClientId = 10001;

try {
    $previewClientId = nextFiveDigitClientId($conn);
} catch (Throwable $e) {
    error_log('KG ERP Client ID preview error: ' . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($fields as $key => $default) {
        $fields[$key] = trim((string)($_POST[$key] ?? $default));
    }

    $submittedToken = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['hab_csrf_token'], $submittedToken)) {
        $error = 'Your session security token is invalid. Please refresh and try again.';
    } elseif ($fields['company_name'] === '') {
        $error = 'Company or organisation name is required.';
    } elseif (mb_strlen($fields['company_name']) > 200) {
        $error = 'Company name cannot exceed 200 characters.';
    } elseif ($fields['industry_type'] === '') {
        $error = 'Entity / industry type is required.';
    } elseif ($fields['email'] !== '' && !filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (!in_array($fields['status'], $STATUSES, true)) {
        $error = 'Invalid client status selected.';
    } else {
        $pieInt = ($fields['pie_status'] === '1') ? 1 : 0;

        try {
            $dupSql = 'SELECT client_id FROM clients WHERE LOWER(TRIM(company_name)) = LOWER(TRIM(?))';
            $dupParams = [$fields['company_name']];

            if ($fields['tin_no'] !== '') {
                $dupSql .= ' OR tin_no = ?';
                $dupParams[] = $fields['tin_no'];
            }
            if ($fields['registration_no'] !== '') {
                $dupSql .= ' OR registration_no = ?';
                $dupParams[] = $fields['registration_no'];
            }
            $dupSql .= ' LIMIT 1';

            $check = $conn->prepare($dupSql);
            $check->execute($dupParams);

            if ($check->fetch(PDO::FETCH_ASSOC)) {
                $error = 'A client with the same company name, TIN, or registration number already exists.';
            } else {
                $conn->beginTransaction();

                $newClientId = nextFiveDigitClientId($conn);

                $sql = 'INSERT INTO clients (
                            client_id,
                            company_name,
                            contact_person,
                            email,
                            phone,
                            address,
                            industry,
                            tin_no,
                            registration_no,
                            sector,
                            industry_type,
                            status,
                            pie_status
                        ) VALUES (
                            :client_id,
                            :company_name,
                            :contact_person,
                            :email,
                            :phone,
                            :address,
                            :industry,
                            :tin_no,
                            :registration_no,
                            :sector,
                            :industry_type,
                            :status,
                            :pie_status
                        )';

                $stmt = $conn->prepare($sql);
                $stmt->execute([
                    ':client_id'       => $newClientId,
                    ':company_name'    => $fields['company_name'],
                    ':contact_person'  => $fields['contact_person'] ?: null,
                    ':email'           => $fields['email'] ?: null,
                    ':phone'           => $fields['phone'] ?: null,
                    ':address'         => $fields['address'] ?: null,
                    ':industry'        => $fields['industry'] ?: null,
                    ':tin_no'          => $fields['tin_no'] ?: null,
                    ':registration_no' => $fields['registration_no'] ?: null,
                    ':sector'          => $fields['sector'] ?: null,
                    ':industry_type'   => $fields['industry_type'],
                    ':status'          => $fields['status'],
                    ':pie_status'      => $pieInt,
                ]);

                $conn->commit();

                $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));

                $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
                $redirectUrl = ($scriptDir === '' ? '' : $scriptDir) . '/clients_list.php?saved=1&client_id=' . $newClientId;

                if (!headers_sent()) {
                    header('Location: ' . $redirectUrl, true, 303);
                    exit;
                }

                echo '<script>window.location.replace(' . json_encode($redirectUrl) . ');</script>';
                echo '<noscript><meta http-equiv="refresh" content="0;url=' . h($redirectUrl) . '"></noscript>';
                exit;
            }
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log('KG ERP Add Client Error: ' . $e->getMessage());
            $error = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Unable to register the client. Please try again.';
        }
    }
}

$pageTitle = 'New Client Registration';
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.nc{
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
.nc-page{
    background:#f8fafc;
    min-height:calc(100vh - 64px);
    padding:18px 20px 32px;
}
.nc-top{
    display:flex;
    flex-wrap:wrap;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    margin-bottom:12px;
}
.nc-title-wrap{
    display:flex;
    align-items:center;
    gap:11px;
}
.nc-ico{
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
.nc-top h4{
    font-size:19px;
    font-weight:700;
    letter-spacing:-0.015em;
    color:var(--navy);
    margin:0;
}
.nc-top small{
    color:var(--ink-muted);
    font-size:12px;
    display:block;
    margin-top:1px;
}
.nc-id-pill{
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
.nc-id-pill b{
    font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;
    font-size:13px;
    color:var(--brand-dark);
    font-variant-numeric:tabular-nums;
}
.nc .btn{
    font-size:12.5px;
    font-weight:600;
    border-radius:8px;
    padding:.34rem .74rem;
    transition:all .15s ease;
}
.nc .btn-brand{
    background:var(--brand);
    border-color:var(--brand);
    color:#fff;
    box-shadow:0 1px 2px rgba(15,118,110,.18);
}
.nc .btn-brand:hover{
    background:var(--brand-dark);
    border-color:var(--brand-dark);
    color:#fff;
}
.nc :focus-visible{
    outline:2px solid var(--brand);
    outline-offset:2px;
}
.nc-notice{
    display:flex;
    align-items:center;
    gap:8px;
    background:#fff;
    border:1px solid var(--line);
    border-left:3px solid var(--brand);
    border-radius:8px;
    padding:8px 14px;
    font-size:12px;
    color:var(--ink-muted);
    margin-bottom:14px;
}
.nc-card{
    background:#fff;
    border:1px solid var(--line);
    border-radius:10px;
    box-shadow:0 1px 2px rgba(15,23,42,.03);
    margin-bottom:14px;
    overflow:hidden;
}
.nc-head{
    display:flex;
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
.nc-head i{
    color:var(--brand);
    font-size:14px;
}
.nc-body{
    padding:14px 16px;
}
.nc .form-label{
    font-size:11.5px;
    font-weight:600;
    color:#334155;
    margin-bottom:4px;
}
.nc .form-control,
.nc .form-select{
    font-size:12.5px;
    min-height:34px;
    padding:4px 10px;
    border-color:#cbd5e1;
    border-radius:7px;
    color:var(--ink);
}
.nc .form-control:focus,
.nc .form-select:focus{
    border-color:var(--brand);
    box-shadow:0 0 0 3px rgba(15,118,110,.12);
}
.nc .req{
    color:#dc2626;
}
.nc-foot{
    display:flex;
    flex-wrap:wrap;
    justify-content:space-between;
    align-items:center;
    gap:10px;
    padding-top:4px;
}
@media(max-width:768px){
    .nc-page{padding:14px 12px 26px;}
    .nc-body{padding:12px;}
}
@media print{
    .no-print,.kg-sidebar{display:none !important;}
    .nc-page{padding:0;background:#fff;}
    .nc-card{box-shadow:none;break-inside:avoid;}
}
</style>

<div class="d-flex">
    <div class="no-print">
        <?php require_once __DIR__ . '/../../includes/sidebar-1.php'; ?>
    </div>

    <main class="flex-grow-1 nc">
        <div class="nc-page">

            <!-- HEADER -->
            <div class="nc-top">
                <div class="nc-title-wrap">
                    <div class="nc-ico"><i class="bi bi-building-add"></i></div>
                    <div>
                        <h4>New Client Registration</h4>
                        <small>Register a client entity with an automatic 5-digit Client ID</small>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap no-print">
                    <span class="nc-id-pill">
                        <i class="bi bi-hash" style="color:var(--brand)"></i>
                        Next Client ID: <b><?= h((string)$previewClientId) ?></b>
                    </span>
                    <a href="clients_list.php" class="btn btn-outline-secondary bg-white">
                        <i class="bi bi-arrow-left me-1"></i>Client Register
                    </a>
                    <button type="button" onclick="window.print()" class="btn btn-outline-secondary bg-white">
                        <i class="bi bi-printer me-1"></i>Print
                    </button>
                </div>
            </div>

            <!-- NOTICE -->
            <div class="nc-notice">
                <i class="bi bi-shield-check" style="color:var(--brand)"></i>
                <span>A unique 5-digit Client ID (<strong>10001–99999</strong>) is assigned automatically and redirects to <strong>clients_list.php</strong> upon saving.</span>
            </div>

            <!-- ERROR ALERT -->
            <?php if ($error !== ''): ?>
                <div class="alert alert-danger alert-dismissible fade show py-2 small" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i><?= h($error) ?>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <form method="post" action="add_client.php" autocomplete="on">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['hab_csrf_token']) ?>">

                <!-- 1. ENTITY & STATUTORY DETAILS -->
                <div class="nc-card">
                    <div class="nc-head"><i class="bi bi-building"></i>1. Entity &amp; Statutory Details</div>
                    <div class="nc-body">
                        <div class="row g-3">
                            <div class="col-lg-6 col-md-8">
                                <label class="form-label" for="company_name">Company / Organisation Name <span class="req">*</span></label>
                                <input type="text" id="company_name" name="company_name" class="form-control" maxlength="200"
                                       value="<?= h($fields['company_name']) ?>" placeholder="e.g., Dashen Travel Agency Plc" required>
                            </div>
                            <div class="col-lg-3 col-md-4">
                                <label class="form-label" for="registration_no">Registration No.</label>
                                <input type="text" id="registration_no" name="registration_no" class="form-control" maxlength="100"
                                       value="<?= h($fields['registration_no']) ?>" placeholder="e.g., 45678944">
                            </div>
                            <div class="col-lg-3 col-md-4">
                                <label class="form-label" for="tin_no">TIN No.</label>
                                <input type="text" id="tin_no" name="tin_no" class="form-control" maxlength="50"
                                       value="<?= h($fields['tin_no']) ?>" placeholder="Tax ID number">
                            </div>
                            <div class="col-lg-4 col-md-4">
                                <label class="form-label" for="industry_type">Entity / Legal Type <span class="req">*</span></label>
                                <select id="industry_type" name="industry_type" class="form-select" required>
                                    <?php foreach ($INDUSTRY_TYPES as $type): ?>
                                        <option value="<?= h($type) ?>" <?= $fields['industry_type'] === $type ? 'selected' : '' ?>><?= h($type) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-lg-4 col-md-6">
                                <label class="form-label" for="sector">Sector</label>
                                <select id="sector" name="sector" class="form-select">
                                    <option value="">Select sector</option>
                                    <?php foreach ($SECTORS as $sec): ?>
                                        <option value="<?= h($sec) ?>" <?= $fields['sector'] === $sec ? 'selected' : '' ?>><?= h($sec) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-lg-4 col-md-6">
                                <label class="form-label" for="industry">Industry</label>
                                <select id="industry" name="industry" class="form-select">
                                    <option value="">Select industry</option>
                                    <?php foreach ($INDUSTRIES as $ind): ?>
                                        <option value="<?= h($ind) ?>" <?= $fields['industry'] === $ind ? 'selected' : '' ?>><?= h($ind) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2. CONTACT & CLASSIFICATION -->
                <div class="nc-card">
                    <div class="nc-head"><i class="bi bi-person-lines-fill"></i>2. Contact &amp; Register Classification</div>
                    <div class="nc-body">
                        <div class="row g-3">
                            <div class="col-lg-4 col-md-6">
                                <label class="form-label" for="contact_person">Representative / Contact Person</label>
                                <input type="text" id="contact_person" name="contact_person" class="form-control" maxlength="150"
                                       value="<?= h($fields['contact_person']) ?>" placeholder="Authorised representative">
                            </div>
                            <div class="col-lg-4 col-md-6">
                                <label class="form-label" for="phone">Telephone / Mobile</label>
                                <input type="tel" id="phone" name="phone" class="form-control" maxlength="50"
                                       value="<?= h($fields['phone']) ?>" placeholder="+251 ...">
                            </div>
                            <div class="col-lg-4 col-md-6">
                                <label class="form-label" for="email">Email Address</label>
                                <input type="email" id="email" name="email" class="form-control" maxlength="150"
                                       value="<?= h($fields['email']) ?>" placeholder="name@company.com">
                            </div>
                            <div class="col-lg-6 col-md-6">
                                <label class="form-label" for="address">Address</label>
                                <input type="text" id="address" name="address" class="form-control"
                                       value="<?= h($fields['address']) ?>" placeholder="Street, sub-city, city, country">
                            </div>
                            <div class="col-lg-3 col-md-6">
                                <label class="form-label" for="status">Client Status</label>
                                <select id="status" name="status" class="form-select">
                                    <?php foreach ($STATUSES as $st): ?>
                                        <option value="<?= h($st) ?>" <?= $fields['status'] === $st ? 'selected' : '' ?>><?= h($st) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-lg-3 col-md-6">
                                <label class="form-label" for="pie_status">Public Interest Entity (PIE)</label>
                                <select id="pie_status" name="pie_status" class="form-select">
                                    <option value="0" <?= $fields['pie_status'] === '0' ? 'selected' : '' ?>>No (Non-PIE)</option>
                                    <option value="1" <?= $fields['pie_status'] === '1' ? 'selected' : '' ?>>Yes (PIE)</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ACTIONS -->
                <div class="nc-foot no-print">
                    <span class="text-muted small"><span class="req">*</span> Required field &middot; Auto-assigns 5-digit Client ID (<strong><?= h((string)$previewClientId) ?></strong>)</span>
                    <div class="d-flex gap-2">
                        <a href="clients_list.php" class="btn btn-outline-secondary bg-white">Cancel</a>
                        <button type="reset" class="btn btn-outline-secondary bg-white">
                            <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
                        </button>
                        <button type="submit" class="btn btn-brand">
                            <i class="bi bi-check-lg me-1"></i>Register Client
                        </button>
                    </div>
                </div>
            </form>

        </div>
    </main>
</div>

<?php
require_once __DIR__ . '/../../includes/footer-1.php';