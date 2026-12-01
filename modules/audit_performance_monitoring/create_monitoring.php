<?php
declare(strict_types=1);

/**
 * ============================================================================
 * HAB IT Solutions
 * MASTER ENGAGEMENT RISK REGISTER & PERFORMANCE MONITORING SUITE
 * SELECT UNFILED COMPANY & LAUNCH MONITORING WIZARD
 * ============================================================================
 */

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

if (!isset($conn) || !($conn instanceof PDO)) {
    http_response_code(500);
    exit('Database connection is unavailable.');
}

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

if (!function_exists('h')) {
    function h(mixed $value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$buildWizardUrl = static function (int $planId): string {
    return 'engagement_monitoring.php?plan_id=' . $planId . '&step=1';
};

// Direct redirect if plan_id, engagement_id, or client_id is passed in query string
$directPlanId = filter_input(INPUT_GET, 'plan_id', FILTER_VALIDATE_INT) ?: 0;
$clientId = filter_input(INPUT_GET, 'client_id', FILTER_VALIDATE_INT) ?: 0;
$engagementId = filter_input(INPUT_GET, 'engagement_id', FILTER_VALIDATE_INT) ?: 0;

try {
    if ($directPlanId <= 0 && $engagementId > 0) {
        $stmt = $conn->prepare("
            SELECT ap.plan_id
            FROM audit_plans ap
            LEFT JOIN audit_performance_scorecards aps ON aps.plan_id = ap.plan_id
            WHERE ap.engagement_id = :engagement_id
            GROUP BY ap.plan_id
            HAVING COUNT(aps.scorecard_id) = 0
            ORDER BY ap.plan_id DESC
            LIMIT 1
        ");
        $stmt->execute([':engagement_id' => $engagementId]);
        $directPlanId = (int)($stmt->fetchColumn() ?: 0);
    }

    if ($directPlanId <= 0 && $clientId > 0) {
        $stmt = $conn->prepare("
            SELECT ap.plan_id
            FROM audit_plans ap
            INNER JOIN audit_engagements ae
                ON ap.engagement_id = ae.engagement_id
               AND COALESCE(ae.is_deleted, 0) = 0
            LEFT JOIN audit_performance_scorecards aps
                ON aps.plan_id = ap.plan_id
            WHERE ae.client_id = :client_id
            GROUP BY ap.plan_id
            HAVING COUNT(aps.scorecard_id) = 0
            ORDER BY ae.audit_year DESC, ap.plan_id DESC
            LIMIT 1
        ");
        $stmt->execute([':client_id' => $clientId]);
        $directPlanId = (int)($stmt->fetchColumn() ?: 0);
    }

    if ($directPlanId > 0 && !headers_sent()) {
        header('Location: ' . $buildWizardUrl($directPlanId));
        exit;
    }
} catch (Throwable $e) {
    error_log('HAB Create Monitoring Direct Resolve Error: ' . $e->getMessage());
}

// Handle form submission from the unfiled company selector
$errors = [];
$selectedPlanId = filter_input(INPUT_POST, 'plan_id', FILTER_VALIDATE_INT) ?: 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($selectedPlanId > 0) {
        $chk = $conn->prepare("
            SELECT ap.plan_id
            FROM audit_plans ap
            INNER JOIN audit_engagements ae
                ON ap.engagement_id = ae.engagement_id
               AND COALESCE(ae.is_deleted, 0) = 0
            LEFT JOIN audit_performance_scorecards aps
                ON aps.plan_id = ap.plan_id
            WHERE ap.plan_id = ?
            GROUP BY ap.plan_id
            HAVING COUNT(aps.scorecard_id) = 0
            LIMIT 1
        ");
        $chk->execute([$selectedPlanId]);
        $validUnfiledId = (int)($chk->fetchColumn() ?: 0);

        if ($validUnfiledId > 0 && !headers_sent()) {
            header('Location: ' . $buildWizardUrl($validUnfiledId));
            exit;
        }
    }
    $errors[] = 'Please select a valid registered company that does not yet have a filed monitoring form.';
}

// Load only registered companies with NO scorecards filed yet (one per company & year)
$unfiledCompanies = [];
try {
    $sql = "
        SELECT
            ap.plan_id,
            ap.plan_title,
            ae.engagement_id,
            ae.engagement_title,
            ae.audit_year,
            c.client_id,
            c.company_name
        FROM audit_plans ap
        INNER JOIN audit_engagements ae
            ON ap.engagement_id = ae.engagement_id
           AND COALESCE(ae.is_deleted, 0) = 0
        INNER JOIN clients c
            ON ae.client_id = c.client_id
        INNER JOIN (
            SELECT
                ae2.client_id,
                ae2.audit_year,
                SUBSTRING_INDEX(
                    GROUP_CONCAT(
                        ap2.plan_id
                        ORDER BY ap2.plan_id DESC
                    ),
                    ',',
                    1
                ) + 0 AS keep_plan_id
            FROM audit_plans ap2
            INNER JOIN audit_engagements ae2
                ON ap2.engagement_id = ae2.engagement_id
            LEFT JOIN audit_performance_scorecards aps2
                ON aps2.plan_id = ap2.plan_id
            WHERE COALESCE(ae2.is_deleted, 0) = 0
            GROUP BY ae2.client_id, ae2.audit_year
            HAVING SUM(CASE WHEN aps2.scorecard_id IS NOT NULL THEN 1 ELSE 0 END) = 0
        ) unfiled_cy
            ON unfiled_cy.keep_plan_id = ap.plan_id
        GROUP BY ap.plan_id, ap.plan_title, ae.engagement_id, ae.engagement_title, ae.audit_year, c.client_id, c.company_name
        HAVING COUNT(aps.scorecard_id) = 0
    ";
    // Note: use LEFT JOIN so HAVING COUNT(aps.scorecard_id) = 0 works cleanly
    $sql = "
        SELECT
            ap.plan_id,
            ap.plan_title,
            ae.engagement_id,
            ae.engagement_title,
            ae.audit_year,
            c.client_id,
            c.company_name
        FROM audit_plans ap
        INNER JOIN audit_engagements ae
            ON ap.engagement_id = ae.engagement_id
           AND COALESCE(ae.is_deleted, 0) = 0
        INNER JOIN clients c
            ON ae.client_id = c.client_id
        LEFT JOIN audit_performance_scorecards aps
            ON aps.plan_id = ap.plan_id
        INNER JOIN (
            SELECT
                ae2.client_id,
                ae2.audit_year,
                SUBSTRING_INDEX(
                    GROUP_CONCAT(
                        ap2.plan_id
                        ORDER BY ap2.plan_id DESC
                    ),
                    ',',
                    1
                ) + 0 AS keep_plan_id
            FROM audit_plans ap2
            INNER JOIN audit_engagements ae2
                ON ap2.engagement_id = ae2.engagement_id
            WHERE COALESCE(ae2.is_deleted, 0) = 0
            GROUP BY ae2.client_id, ae2.audit_year
        ) latest_cy
            ON latest_cy.keep_plan_id = ap.plan_id
        GROUP BY ap.plan_id, ap.plan_title, ae.engagement_id, ae.engagement_title, ae.audit_year, c.client_id, c.company_name
        HAVING COUNT(aps.scorecard_id) = 0
        ORDER BY ae.audit_year DESC, c.company_name ASC, ap.plan_id DESC
    ";
    $stmt = $conn->query($sql);
    $unfiledCompanies = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log('HAB Unfiled Companies Load Error: ' . $e->getMessage());
    $errors[] = 'Unable to load registered companies pending monitoring forms.';
}

$pageTitle = 'HAB IT Solutions - MASTER ENGAGEMENT RISK REGISTER & PERFORMANCE MONITORING SUITE';
if (is_file($hf = __DIR__ . '/../../includes/header-1.php')) {
    require_once $hf;
}
if (is_file($sf = __DIR__ . '/../../includes/sidebar-1.php')) {
    require_once $sf;
}
?>
<style>
@media print {
    .no-print { display: none !important; }
    body { background-color: #fff !important; color: #000 !important; font-size: 10pt; }
    table { width: 100% !important; border-collapse: collapse !important; }
    th, td { border: 1px solid #dee2e6 !important; padding: 5px !important; font-size: 9pt; }
}
</style>

<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <div class="text-uppercase small fw-bold text-primary">HAB IT Solutions &middot; MASTER ENGAGEMENT RISK REGISTER &amp; PERFORMANCE MONITORING SUITE</div>
            <h4 class="fw-bold mb-1"><i class="bi bi-folder-plus text-primary me-2"></i>Select Registered Company (Unfiled Monitoring Form)</h4>
            <p class="text-muted small mb-0">Only registered companies without a filed monitoring form are listed below. Select one and click to open the forms.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap no-print">
            <a href="monitoring_dashboard.php" class="btn btn-sm btn-outline-primary"><i class="bi bi-speedometer me-1"></i> Back to Dashboard</a>
            <a href="engagement_monitoring.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-journal-text me-1"></i> Register</a>
            <button type="button" onclick="window.print();" class="btn btn-sm btn-outline-dark" title="Print List"><i class="bi bi-printer me-1"></i> Print / PDF</button>
        </div>
    </div>

    <?php foreach ($errors as $err): ?>
        <div class="alert alert-danger py-2"><?= h($err) ?></div>
    <?php endforeach; ?>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white py-2">
            <h6 class="mb-0 fw-bold"><i class="bi bi-building-check text-primary me-2"></i>Registered Companies Pending Monitoring Form (<?= count($unfiledCompanies) ?>)</h6>
        </div>
        <div class="card-body">
            <?php if ($unfiledCompanies !== []): ?>
                <form method="POST" action="create_monitoring.php" class="row g-3 align-items-end">
                    <div class="col-md-8">
                        <label for="plan_id" class="form-label small fw-semibold">Select Registered Company &amp; Audit Year</label>
                        <select name="plan_id" id="plan_id" class="form-select form-select-sm" required>
                            <option value="">-- Choose a company with no filed monitoring form --</option>
                            <?php foreach ($unfiledCompanies as $comp):
                                $pId = (int)$comp['plan_id'];
                                $label = (string)$comp['company_name']
                                    . ' — ' . (string)$comp['engagement_title']
                                    . ' (' . (string)($comp['audit_year'] ?? '—') . ')';
                            ?>
                                <option value="<?= $pId ?>" <?= $selectedPlanId === $pId ? 'selected' : '' ?>>
                                    <?= h($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 d-flex gap-2 no-print">
                        <button type="submit" class="btn btn-sm btn-primary flex-grow-1">
                            <i class="bi bi-arrow-right-circle me-1"></i> Go to Forms
                        </button>
                        <a href="monitoring_dashboard.php" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-speedometer me-1"></i> Dashboard
                        </a>
                    </div>
                </form>
            <?php else: ?>
                <div class="text-center py-4">
                    <p class="text-muted mb-3">All registered companies for their audit years already have monitoring forms initialized or filed.</p>
                    <div class="d-flex justify-content-center gap-2 no-print">
                        <a href="monitoring_dashboard.php" class="btn btn-sm btn-outline-primary"><i class="bi bi-speedometer me-1"></i> Back to Dashboard</a>
                        <a href="engagement_monitoring.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-journal-text me-1"></i> Open Register</a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
if (is_file($ft = __DIR__ . '/../../includes/footer-1.php')) {
    require_once $ft;
}
?>