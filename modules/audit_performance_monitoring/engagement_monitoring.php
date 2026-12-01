<?php
declare(strict_types=1);

/**
 * ============================================================================
 * HAB IT Solutions
 * Master Engagement Risk Register & Performance Monitoring Suite
 * ----------------------------------------------------------------------------
 * Mode 1 (list)   : Register of engagements with scorecard status.
 * Mode 2 (wizard) : Master scorecard summary + quick editor for Forms B1–I3.
 *
 * @package   Audit Performance Monitoring
 * @author    HAB IT Solutions (Developer)
 * @copyright Copyright (c) HAB IT Solutions. All rights reserved.
 *
 * Recommended DB safeguard (run once):
 *   ALTER TABLE audit_performance_scorecards
 *     ADD UNIQUE KEY uq_plan_form (plan_id, form_code);
 *
 * Optional (enables "Filed / Pending" status per form):
 *   ALTER TABLE audit_performance_scorecards
 *     ADD COLUMN filed_at DATETIME NULL;
 *   Also set  filed_at = NOW()  wherever a form's score is saved (e.g. form_detail.php).
 * ============================================================================
 */

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

if (isset($conn) && $conn instanceof PDO) {
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}

/* -------------------------------------------------------------------------
 * Configuration
 * ---------------------------------------------------------------------- */

const FIRM_NAME        = 'KG CERTIFIED AUDIT FIRM';
const FIRM_NAME_LONG   = 'Kibrom Gebreigziabher Certified Audit Firm';
const AEP_NAME         = 'Kibrom Gebreigziabher';
const YEAR_END_LABEL   = '31 Dec';
const REGISTER_LIMIT   = 50;
/** URL of the financial statements page, relative to this file (adjust to your folder layout). */
const FS_REPORT_URL    = '../reports/financial_statement.php';

/** Overall achievement thresholds (percent). */
const THRESHOLD_SATISFACTORY = 80.0;
const THRESHOLD_IMPROVEMENT  = 60.0;

/** form_code => [title, applicable questions, max score] */
const MASTER_FORMS = [
    'FORM-B1' => ['Client Acceptance Form', 7, 21],
    'FORM-B2' => ['Client Continuance & Reappointment Form', 7, 21],
    'FORM-C1' => ['Fraud Assessment & Management Override (ISA 240)', 5, 15],
    'FORM-C2' => ['Team Inquiries (TCWG, Mgmt, Internal Audit & Staff)', 4, 12],
    'FORM-C3' => ['Related Parties & Affiliations (ISA 550)', 4, 12],
    'FORM-D1' => ['Audit Materiality & Clearly Trivial Threshold (ISA 320)', 3, 9],
    'FORM-D2' => ['Ratio Analysis & Analytical Procedures (ISA 315/520)', 4, 12],
    'FORM-E'  => ['Substantive Execution Across Financial Statement Areas', 8, 24],
    'FORM-F'  => ['Audit Evidence, Sampling & Working Papers (ISA 230/530)', 5, 15],
    'FORM-G'  => ['Supervision, Review, Consultations & EQR (ISA 220/ISQM 2)', 6, 18],
    'FORM-I1' => ['Going Concern Assessment & 12-Mo Viability (ISA 570)', 5, 15],
    'FORM-I2' => ['Subsequent Events Review up to Sign-Off (ISA 560)', 3, 9],
    'FORM-I3' => ['Disclosures, Written Representation & Report (ISA 700/580)', 5, 15],
];

const FORM_KEYS   = ['FORM-B1', 'FORM-B2', 'FORM-C1', 'FORM-C2', 'FORM-C3', 'FORM-D1', 'FORM-D2', 'FORM-E', 'FORM-F', 'FORM-G', 'FORM-I1', 'FORM-I2', 'FORM-I3'];
const RATINGS     = ['Satisfactory', 'Needs Improvement', 'Critical Risk'];
const FAILURES    = ['No', 'Yes'];
const TOTAL_STEPS = 13;

/* -------------------------------------------------------------------------
 * Helpers
 * ---------------------------------------------------------------------- */

if (!function_exists('h')) {
    function h($v): string
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/** Percentage achieved, rounded to one decimal. */
function pct(int $actual, int $max): float
{
    return $max > 0 ? round(($actual / $max) * 100, 1) : 0.0;
}

/** Bootstrap contextual colour for a percentage. */
function pct_class(float $pct): string
{
    if ($pct >= THRESHOLD_SATISFACTORY) return 'success';
    if ($pct >= THRESHOLD_IMPROVEMENT)  return 'warning';
    return 'danger';
}

/**
 * Overall engagement rating. Any critical failure overrides the
 * percentage-based result and forces CRITICAL RISK.
 */
function overall_rating(float $pct, int $criticalCount): string
{
    if ($criticalCount > 0)                  return 'CRITICAL RISK';
    if ($pct >= THRESHOLD_SATISFACTORY)      return 'SATISFACTORY';
    if ($pct >= THRESHOLD_IMPROVEMENT)       return 'NEEDS IMPROVEMENT';
    return 'CRITICAL RISK';
}

function rating_class(string $rating): string
{
    switch (strtoupper($rating)) {
        case 'SATISFACTORY':      return 'success';
        case 'NEEDS IMPROVEMENT': return 'warning';
        default:                  return 'danger';
    }
}

function period_end_label($year): string
{
    $year = trim((string)($year ?? ''));
    return $year !== '' ? YEAR_END_LABEL . ' ' . $year : '—';
}

function file_ref($year, int $planId): string
{
    $year = trim((string)($year ?? ''));
    return 'KG-' . ($year !== '' ? $year : 'NA') . '-' . $planId;
}

/** Neutralise spreadsheet formula injection in CSV cells. */
function csv_safe($v)
{
    return (is_string($v) && preg_match('/^[=+\-@\t\r]/', $v)) ? "'" . $v : $v;
}

/** Validation error that is safe to show to the user. */
final class ValidationException extends RuntimeException {}

/* -------------------------------------------------------------------------
 * Session / CSRF
 * ---------------------------------------------------------------------- */

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$csrf   = (string)$_SESSION['csrf_token'];
$errors = [];

$planId = (int)filter_input(INPUT_GET, 'plan_id', FILTER_VALIDATE_INT);
$mode   = $planId > 0 ? 'wizard' : 'list';

/* =========================================================================
 * MODE 1 — MONITORING REGISTER (LIST VIEW)
 * ====================================================================== */
if ($mode === 'list') {
    $searchFilter = trim((string)($_GET['q'] ?? ''));
    $engagements  = [];

    try {
        $sql = "
            SELECT ap.plan_id, ap.plan_title,
                   ae.engagement_id, ae.engagement_title, ae.audit_year,
                   c.company_name,
                   COALESCE(s.form_count, 0)   AS form_count,
                   COALESCE(s.total_actual, 0) AS total_actual,
                   COALESCE(s.total_max, 0)    AS total_max,
                   COALESCE(s.critical_count, 0) AS critical_count
            FROM audit_plans ap
            JOIN audit_engagements ae ON ap.engagement_id = ae.engagement_id
            JOIN clients c            ON ae.client_id = c.client_id
            LEFT JOIN (
                SELECT plan_id,
                       COUNT(*)                             AS form_count,
                       SUM(actual_score)                    AS total_actual,
                       SUM(max_score)                       AS total_max,
                       SUM(critical_failure = 'Yes')        AS critical_count
                FROM audit_performance_scorecards
                GROUP BY plan_id
            ) s ON s.plan_id = ap.plan_id
            WHERE COALESCE(ae.is_deleted, 0) = 0
        ";
        $params = [];

        if ($searchFilter !== '') {
            $like = '%' . addcslashes($searchFilter, '%_\\') . '%';
            $sql .= " AND (c.company_name LIKE ? OR ap.plan_title LIKE ? OR ae.engagement_title LIKE ?)";
            array_push($params, $like, $like, $like);
        }

        $sql .= ' ORDER BY ap.plan_id DESC LIMIT ' . (int)REGISTER_LIMIT;
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $engagements = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('KG Monitoring Register Error: ' . $e->getMessage());
        $errors[] = 'Unable to load the engagement monitoring register. Please try again.';
    }

    $pageTitle = 'Master Engagement Monitoring Register';
    require_once __DIR__ . '/../../includes/header-1.php';
    ?>
    <div class="container-fluid py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <div>
                <h4 class="fw-bold mb-1"><i class="bi bi-speedometer2 text-primary me-2"></i>Master Engagement Monitoring Register</h4>
                <p class="text-muted small mb-0">Manage and file ISQM 1 / ISA performance scorecards (Forms B1 to I3) across client engagements.</p>
            </div>
            <a href="monitoring_dashboard.php" class="btn btn-sm btn-outline-primary"><i class="bi bi-speedometer me-1"></i> Dashboard</a>
        </div>

        <?php foreach ($errors as $msg): ?>
            <div class="alert alert-danger py-2" role="alert"><?= h($msg) ?></div>
        <?php endforeach; ?>

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body py-2">
                <form method="GET" action="engagement_monitoring.php" class="row g-2 align-items-end">
                    <div class="col-md-9">
                        <label for="q" class="form-label small fw-semibold mb-1">Search Client Company or Engagement Plan</label>
                        <input type="text" id="q" name="q" class="form-control form-control-sm"
                               value="<?= h($searchFilter) ?>" placeholder="Company name, engagement or audit plan...">
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-sm btn-primary flex-grow-1"><i class="bi bi-search me-1"></i> Search</button>
                        <a href="engagement_monitoring.php" class="btn btn-sm btn-outline-secondary" title="Reset search"><i class="bi bi-arrow-counterclockwise"></i></a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white py-2">
                <h6 class="mb-0 fw-bold"><i class="bi bi-folder2-open text-primary me-2"></i>Engagement Monitoring Files (<?= count($engagements) ?>)</h6>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 text-nowrap">
                        <thead class="table-light">
                            <tr>
                                <th>Engagement ID</th>
                                <th>Client Company</th>
                                <th>Engagement Title</th>
                                <th>Audit Plan</th>
                                <th>Audit Year</th>
                                <th>Scorecard Status</th>
                                <th>Overall Achievement</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if ($engagements): ?>
                            <?php foreach ($engagements as $row):
                                $formCount = (int)$row['form_count'];
                                $hasCard   = $formCount > 0;
                                $rowPct    = pct((int)$row['total_actual'], (int)$row['total_max']);
                                $critical  = (int)$row['critical_count'];
                            ?>
                                <tr>
                                    <td><span class="badge bg-light text-dark border">ENG-<?= h(str_pad((string)$row['engagement_id'], 4, '0', STR_PAD_LEFT)) ?></span></td>
                                    <td><strong><?= h($row['company_name']) ?></strong></td>
                                    <td><?= h($row['engagement_title']) ?></td>
                                    <td class="text-muted"><?= h($row['plan_title']) ?></td>
                                    <td><?= h($row['audit_year'] ?? '—') ?></td>
                                    <td>
                                        <?php if ($hasCard): ?>
                                            <span class="badge bg-<?= $formCount >= TOTAL_STEPS ? 'success' : 'info' ?>">
                                                Initialized (<?= $formCount ?>/<?= TOTAL_STEPS ?> Forms)
                                            </span>
                                            <?php if ($critical > 0): ?>
                                                <span class="badge bg-danger ms-1" title="Forms flagged with a critical failure">
                                                    <?= $critical ?> critical
                                                </span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Not Filed Yet</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($hasCard): ?>
                                            <span class="fw-bold text-<?= pct_class($rowPct) ?>"><?= $rowPct ?>%</span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="engagement_monitoring.php?plan_id=<?= (int)$row['plan_id'] ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-pencil-square"></i>
                                            <?= $hasCard ? 'Open Master Scorecard' : 'File New Suite' ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">
                                    <?= $searchFilter !== '' ? 'No engagements match your search.' : 'No audit engagements found. Create an audit plan first.' ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <?php
    if (is_file($ft = __DIR__ . '/../../includes/footer-1.php')) require_once $ft;
    exit;
}

/* =========================================================================
 * MODE 2 — MASTER SCORECARD & 13-FORM WIZARD
 * ====================================================================== */
$baseUrl    = 'engagement_monitoring.php?plan_id=' . $planId;

/* ---- Load plan and make sure all 13 scorecard rows exist --------------- */
try {
    $stmt = $conn->prepare("
        SELECT ap.plan_id, ap.plan_title, ae.engagement_id, ae.engagement_title,
               ae.audit_year, ae.audit_type, c.client_id, c.company_name
        FROM audit_plans ap
        JOIN audit_engagements ae ON ap.engagement_id = ae.engagement_id
        JOIN clients c            ON ae.client_id = c.client_id
        WHERE ap.plan_id = ? AND COALESCE(ae.is_deleted, 0) = 0
        LIMIT 1");
    $stmt->execute([$planId]);
    $plan = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$plan) {
        header('Location: engagement_monitoring.php?error=plan_not_found');
        exit;
    }

    $countStmt = $conn->prepare('SELECT COUNT(*) FROM audit_performance_scorecards WHERE plan_id = ?');
    $countStmt->execute([$planId]);

    if ((int)$countStmt->fetchColumn() < TOTAL_STEPS) {
        // Idempotent seed: inserts only the missing forms, safe under concurrent requests.
        $seed = $conn->prepare("
            INSERT INTO audit_performance_scorecards
                (plan_id, form_code, audit_area_title, applicable_qs, max_score, actual_score, critical_failure, performance_rating)
            SELECT ?, ?, ?, ?, ?, ?, 'No', 'Satisfactory'
            FROM DUAL
            WHERE NOT EXISTS (
                SELECT 1 FROM audit_performance_scorecards WHERE plan_id = ? AND form_code = ?
            )");

        $conn->beginTransaction();
        foreach (MASTER_FORMS as $code => [$title, $qs, $max]) {
            // New forms start at full marks (matches the original Excel template).
            $seed->execute([$planId, $code, $title, $qs, $max, $max, $planId, $code]);
        }
        $conn->commit();
    }
} catch (Throwable $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    error_log('KG Monitoring Wizard Load Error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load monitoring wizard records. Please contact the administrator.');
}

/* ---- Optional "filed_at" column (status tracking) ---------------------- */
$hasFiledAt = false;
try {
    $hasFiledAt = (bool)$conn->query("SHOW COLUMNS FROM audit_performance_scorecards LIKE 'filed_at'")->fetch();
} catch (Throwable $e) {
    $hasFiledAt = false;
}

/* ---- Fetch data for display ------------------------------------------- */
try {
    $allStmt = $conn->prepare('SELECT * FROM audit_performance_scorecards WHERE plan_id = ? ORDER BY scorecard_id ASC');
    $allStmt->execute([$planId]);
    $allScorecards = $allStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('KG Monitoring Fetch Error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load scorecard data. Please contact the administrator.');
}

$totalMax = $totalActual = $totalQs = $criticalCount = 0;

foreach ($allScorecards as $sc) {
    $totalMax     += (int)$sc['max_score'];
    $totalActual  += (int)$sc['actual_score'];
    $totalQs      += (int)$sc['applicable_qs'];
    if (($sc['critical_failure'] ?? 'No') === 'Yes') $criticalCount++;
}

$overallAchieved = pct($totalActual, $totalMax);
$overallRating   = overall_rating($overallAchieved, $criticalCount);
$overallClass    = rating_class($overallRating);
$criticalLabel   = $criticalCount > 0 ? $criticalCount . ' FORM' . ($criticalCount > 1 ? 'S' : '') : 'NONE';
$ratingCounts = ['Satisfactory' => 0, 'Needs Improvement' => 0, 'Critical Risk' => 0];
$filedCount   = 0;
foreach ($allScorecards as $sc) {
    $r = (string)($sc['performance_rating'] ?? 'Satisfactory');
    if (isset($ratingCounts[$r])) $ratingCounts[$r]++;
    if ($hasFiledAt && !empty($sc['filed_at'])) $filedCount++;
}
$fileRef         = file_ref($plan['audit_year'], $planId);
$engagementRef   = 'ENG-' . str_pad((string)$plan['engagement_id'], 4, '0', STR_PAD_LEFT);
$periodEnd       = period_end_label($plan['audit_year']);

/* ---- CSV export (must run before any output) -------------------------- */
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="KG_Engagement_Monitoring_' . $planId . '.csv"');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
    $put = static function (array $row) use ($out): void {
        fputcsv($out, array_map('csv_safe', $row), ',', '"', '\\');
    };

    $put([FIRM_NAME . ' (' . strtoupper(FIRM_NAME_LONG) . ')']);
    $put(['MASTER CLIENT AUDIT PERFORMANCE MONITORING SCORECARD & RULING']);
    $put(['Client Name', $plan['company_name']]);
    $put(['Engagement ID', $engagementRef]);
    $put(['Engagement File Ref', $fileRef]);
    $put(['Engagement Title', $plan['engagement_title']]);
    $put(['Period Ended', $periodEnd]);
    $put(['AEP / Signatory', AEP_NAME]);
    $put([]);
    $put(['Form Code', 'Dedicated Audit Area / Phase', 'Applicable Qs', 'Max Score', 'Actual Score', '% Achieved', 'Critical Failure?', 'Performance Rating']);

    foreach ($allScorecards as $sc) {
        $put([
            $sc['form_code'],
            $sc['audit_area_title'],
            $sc['applicable_qs'],
            $sc['max_score'],
            $sc['actual_score'],
            pct((int)$sc['actual_score'], (int)$sc['max_score']) . '%',
            $sc['critical_failure'],
            $sc['performance_rating'],
        ]);
    }
    $put([
        'TOTAL', 'ENGAGEMENT QUALITY METRICS', $totalQs, $totalMax, $totalActual,
        $overallAchieved . '%', $criticalLabel, $overallRating,
    ]);
    fclose($out);
    exit;
}

/* ---- Page chrome ------------------------------------------------------- */
$success   = isset($_GET['saved']) ? 'Scorecard saved successfully.' : '';
$pageTitle = 'Master Scorecard - ' . $plan['company_name'];
if (is_file($hf = __DIR__ . '/../../includes/header-1.php')) require_once $hf;

?>
<style>
.print-only { display: none; }
@media print {
    .no-print   { display: none !important; }
    .print-only { display: block !important; }
    body  { background-color: #fff !important; color: #000 !important; font-size: 10pt; }
    table { width: 100% !important; border-collapse: collapse !important; }
    th, td { border: 1px solid #dee2e6 !important; padding: 5px !important; font-size: 9pt; }
    @page { margin: 15mm; }
}
</style>

<!-- ======================= Formal print report ======================= -->
<div class="print-only">
    <div class="text-center border-bottom pb-3 mb-3">
        <h3 class="fw-bold m-0"><?= h(FIRM_NAME) ?></h3>
        <p class="text-muted m-0 small"><?= h(FIRM_NAME_LONG) ?> — Master Scorecard</p>
        <h5 class="fw-bold mt-2 text-dark">MASTER CLIENT AUDIT PERFORMANCE MONITORING SCORECARD &amp; RULING</h5>
    </div>
    <div class="row g-2 small border rounded p-2 bg-light mb-3">
        <div class="col-6"><strong>Client Name:</strong> <?= h($plan['company_name']) ?></div>
        <div class="col-6"><strong>Engagement ID:</strong> <?= h($engagementRef) ?></div>
        <div class="col-6"><strong>Engagement File Ref:</strong> [<?= h($fileRef) ?>]</div>
        <div class="col-6"><strong>Engagement Title:</strong> <?= h($plan['engagement_title']) ?></div>
        <div class="col-6"><strong>Financial Year Ended:</strong> <?= h($periodEnd) ?></div>
        <div class="col-6"><strong>Audit Engagement Partner:</strong> <?= h(AEP_NAME) ?></div>
        <div class="col-6"><strong>Overall Rating:</strong> <?= h($overallRating) ?> (<?= $overallAchieved ?>%)</div>
    </div>
    <table class="table table-sm table-bordered align-middle">
        <thead class="table-light">
            <tr>
                <th>Form Code</th><th>Dedicated Audit Area / Phase</th><th>Applicable Qs</th>
                <th>Max Score</th><th>Actual Score</th><th>% Achieved</th>
                <th>Critical Failure?</th><th>Performance Rating</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($allScorecards as $sc):
            $max = (int)$sc['max_score'];
            $act = (int)$sc['actual_score'];
        ?>
            <tr>
                <td><strong><?= h($sc['form_code']) ?></strong></td>
                <td class="small"><?= h($sc['audit_area_title']) ?></td>
                <td class="text-center"><?= (int)$sc['applicable_qs'] ?></td>
                <td class="text-center"><?= $max ?></td>
                <td class="text-center"><?= $act ?></td>
                <td class="text-center"><?= pct($act, $max) ?>%</td>
                <td class="text-center"><?= h($sc['critical_failure']) ?></td>
                <td><small><?= h($sc['performance_rating']) ?></small></td>
            </tr>
        <?php endforeach; ?>
            <tr class="table-light fw-bold">
                <td colspan="2">TOTAL ENGAGEMENT QUALITY METRICS</td>
                <td class="text-center"><?= $totalQs ?></td>
                <td class="text-center"><?= $totalMax ?></td>
                <td class="text-center"><?= $totalActual ?></td>
                <td class="text-center"><?= $overallAchieved ?>%</td>
                <td class="text-center"><?= h($criticalLabel) ?></td>
                <td><?= h($overallRating) ?></td>
            </tr>
        </tbody>
    </table>
    <div class="row mt-5 small">
        <div class="col-6">
            <div class="border-top pt-1 w-75">Audit Engagement Partner: <?= h(AEP_NAME) ?></div>
        </div>
        <div class="col-6">
            <div class="border-top pt-1 w-75">Date: ____ / ____ / ________</div>
        </div>
    </div>
</div>

<!-- ================= Interactive master scorecard hub ================= -->
<div class="container-fluid py-3 no-print">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div>
            <h5 class="fw-bold mb-0"><i class="bi bi-speedometer2 text-primary me-2"></i><?= h($plan['company_name']) ?> — Master Scorecard &amp; Monitoring Summary</h5>
            <small class="text-muted">Engagement: <?= h($plan['engagement_title']) ?> (<?= h($plan['audit_year']) ?>)</small>
        </div>
        <div class="d-flex gap-2">
            <a href="engagement_monitoring.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i> Register</a>
            <button type="button" onclick="window.print();" class="btn btn-sm btn-outline-dark" title="Print full report"><i class="bi bi-printer"></i> Print / PDF</button>
            <a href="<?= h(FS_REPORT_URL . "?plan_id=" . $planId) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-journal-text"></i> Financial Statements</a>
            <a href="<?= h($baseUrl . '&export=csv') ?>" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-excel"></i> Export CSV</a>
        </div>
    </div>

    <?php foreach ($errors as $msg): ?>
        <div class="alert alert-danger py-2 mb-2" role="alert"><?= h($msg) ?></div>
    <?php endforeach; ?>
    <?php if ($success !== ''): ?>
        <div class="alert alert-success py-2 mb-2" role="status"><?= h($success) ?></div>
    <?php endif; ?>

    <!-- Section 1: Identification profile -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-primary text-white py-2 small fw-bold">1. CLIENT &amp; ENGAGEMENT IDENTIFICATION PROFILE</div>
        <div class="card-body bg-light py-2 small">
            <div class="row g-2">
                <div class="col-md-6"><strong>Client Legal Name:</strong> <?= h($plan['company_name']) ?></div>
                <div class="col-md-6"><strong>Engagement ID:</strong> <?= h($engagementRef) ?></div>
                <div class="col-md-6"><strong>Engagement File Ref:</strong> [<?= h($fileRef) ?>]</div>
                <div class="col-md-6"><strong>Engagement Title:</strong> <?= h($plan['engagement_title']) ?></div>
                <div class="col-md-6"><strong>Financial Year Ended:</strong> <?= h($periodEnd) ?></div>
                <div class="col-md-6"><strong>Audit Engagement Partner:</strong> <?= h(AEP_NAME) ?></div>
                <div class="col-md-6">
                    <strong>Overall Engagement Rating:</strong>
                    <span class="badge bg-<?= $overallClass ?>"><?= h($overallRating) ?> (<?= $overallAchieved ?>%)</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Section 2: Scorecard by form -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-primary text-white py-2 d-flex justify-content-between align-items-center small fw-bold">
            <span>2. PERFORMANCE SCORECARD BY DEDICATED AUDIT FORM</span>
            <span><?= TOTAL_STEPS ?> forms</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-bordered table-hover align-middle mb-0 text-nowrap" style="font-size: 12px;">
                    <thead class="table-light text-center">
                        <tr>
                            <th style="width:90px">Form Code</th>
                            <th class="text-start">Dedicated Audit Area / Phase</th>
                            <th style="width:60px">Applicable Qs</th>
                            <th style="width:70px">Max Score</th>
                            <th style="width:80px">Actual Score</th>
                            <th style="width:80px">% Achieved</th>
                            <th style="width:90px">Critical Fail?</th>
                            <th style="width:130px">Performance Rating</th>
                            <?php if ($hasFiledAt): ?><th style="width:90px">Status</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($allScorecards as $idx => $sc):
                        $fCode     = (string)$sc['form_code'];
                        $max       = (int)$sc['max_score'];
                        $act       = (int)$sc['actual_score'];
                        $rowPct    = pct($act, $max);
                        $isCrit    = ($sc['critical_failure'] ?? 'No') === 'Yes';
                    ?>
                        <tr>
                            <td class="text-center">
                                <a href="form_detail.php?plan_id=<?= $planId ?>&amp;form_code=<?= urlencode($fCode) ?>"
                                   class="fw-bold text-decoration-none text-primary" title="Open detailed checklist questions">
                                    <?= h($fCode) ?> <i class="bi bi-box-arrow-in-right small"></i>
                                </a>
                            </td>
                            <td>
                                <a href="form_detail.php?plan_id=<?= $planId ?>&amp;form_code=<?= urlencode($fCode) ?>" class="text-decoration-none text-dark fw-semibold" title="Open this form's checklist">
                                    <?= h($sc['audit_area_title']) ?>
                                </a>
                            </td>
                            <td class="text-center"><?= (int)$sc['applicable_qs'] ?></td>
                            <td class="text-center"><?= $max ?></td>
                            <td class="text-center fw-bold"><?= $act ?></td>
                            <td class="text-center text-<?= pct_class($rowPct) ?>"><?= $rowPct ?>%</td>
                            <td class="text-center <?= $isCrit ? 'text-danger fw-bold' : '' ?>"><?= h($sc['critical_failure']) ?></td>
                            <td><small><?= h($sc['performance_rating']) ?></small></td>
                            <?php if ($hasFiledAt): ?>
                                <td class="text-center"><span class="badge bg-<?= !empty($sc['filed_at']) ? 'success' : 'secondary' ?>"><?= !empty($sc['filed_at']) ? 'Filed' : 'Pending' ?></span></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                        <tr class="table-light fw-bold">
                            <td colspan="2" class="text-end">TOTAL ENGAGEMENT QUALITY METRICS:</td>
                            <td class="text-center"><?= $totalQs ?></td>
                            <td class="text-center"><?= $totalMax ?></td>
                            <td class="text-center"><?= $totalActual ?></td>
                            <td class="text-center text-<?= pct_class($overallAchieved) ?>"><?= $overallAchieved ?>%</td>
                            <td class="text-center <?= $criticalCount > 0 ? 'text-danger' : '' ?>"><?= h($criticalLabel) ?></td>
                            <td><?= h($overallRating) ?></td>
                            <?php if ($hasFiledAt): ?><td class="text-center"><?= $filedCount ?>/<?= TOTAL_STEPS ?></td><?php endif; ?>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Section 3: Total of all forms -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <strong class="small"><i class="bi bi-calculator me-1"></i> 3. TOTAL OF ALL FORMS (<?= h(FORM_KEYS[0]) ?> to <?= h(FORM_KEYS[TOTAL_STEPS - 1]) ?>)</strong>
            <span class="small text-muted"><?= count($allScorecards) ?> forms combined</span>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Applicable Questions</label>
                    <input type="text" class="form-control form-control-sm bg-light fw-bold" value="<?= $totalQs ?>" readonly>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Maximum Score</label>
                    <input type="text" class="form-control form-control-sm bg-light fw-bold" value="<?= $totalMax ?>" readonly>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Actual Score Achieved</label>
                    <input type="text" class="form-control form-control-sm bg-light fw-bold text-primary" value="<?= $totalActual ?>" readonly>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">% Achieved</label>
                    <input type="text" class="form-control form-control-sm bg-light fw-bold text-<?= pct_class($overallAchieved) ?>" value="<?= $overallAchieved ?>%" readonly>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Critical Failure Flag (forms flagged)</label>
                    <input type="text" class="form-control form-control-sm bg-light fw-bold <?= $criticalCount > 0 ? 'text-danger' : '' ?>" value="<?= h($criticalLabel) ?>" readonly>
                    <div class="form-text">Any form flagged “Yes” sets the overall engagement rating to Critical Risk.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Overall Performance Rating</label>
                    <input type="text" class="form-control form-control-sm bg-light fw-bold text-<?= $overallClass ?>" value="<?= h($overallRating) ?>" readonly>
                </div>
            </div>
        </div>
    </div>

    <!-- Section 4: Overall ruling -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-primary text-white py-2 small fw-bold">4. OVERALL MONITORING RULING &amp; SIGN-OFF</div>
        <div class="card-body bg-light py-3">
            <div class="row align-items-center">
                <div class="col-md-6 border-end">
                    <span class="small text-muted d-block">FINAL RATING (calculated from scorecard):</span>
                    <h3 class="fw-bold text-<?= $overallClass ?> mb-0"><?= h($overallRating) ?></h3>
                    <?php if ($criticalCount > 0): ?>
                        <small class="text-danger">Rating overridden: <?= $criticalCount ?> form(s) carry a critical failure.</small>
                    <?php endif; ?>
                </div>
                <div class="col-md-6 ps-md-4">
                    <div class="small mb-1"><strong>AEP Acknowledgment:</strong> <?= h(AEP_NAME) ?></div>
                    <div class="small text-muted">Signed &amp; approved under the ISQM 1 framework.</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Section 5: Form-by-form results summary (FORM-B1 to FORM-I3) -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-primary text-white py-2 d-flex justify-content-between align-items-center flex-wrap gap-2 small fw-bold">
            <span>5. FORM-BY-FORM RESULTS SUMMARY (<?= h(FORM_KEYS[0]) ?> to <?= h(FORM_KEYS[TOTAL_STEPS - 1]) ?>)</span>
            <span>
                <?php if ($hasFiledAt): ?>Filed <?= $filedCount ?>/<?= TOTAL_STEPS ?> · <?php endif; ?>
                Satisfactory <?= $ratingCounts['Satisfactory'] ?> ·
                Needs Improvement <?= $ratingCounts['Needs Improvement'] ?> ·
                Critical Risk <?= $ratingCounts['Critical Risk'] ?>
            </span>
        </div>
        <div class="card-body bg-light">
            <div class="progress mb-3" style="height: 22px;" role="progressbar" aria-label="Overall achievement">
                <div class="progress-bar bg-<?= pct_class($overallAchieved) ?>" style="width: <?= min(100, $overallAchieved) ?>%">
                    Overall <?= $overallAchieved ?>% (<?= $totalActual ?>/<?= $totalMax ?>)
                </div>
            </div>
            <div class="row g-2">
                <?php foreach ($allScorecards as $idx => $sc):
                    $fCode  = (string)$sc['form_code'];
                    $max    = (int)$sc['max_score'];
                    $act    = (int)$sc['actual_score'];
                    $fPct   = pct($act, $max);
                    $rating = (string)($sc['performance_rating'] ?? 'Satisfactory');
                    $isCrit = ($sc['critical_failure'] ?? 'No') === 'Yes';
                    $filed  = $hasFiledAt && !empty($sc['filed_at']);
                ?>
                    <div class="col-xl-3 col-lg-4 col-md-6">
                        <div class="card h-100 border-<?= $isCrit ? 'danger' : 'light' ?> shadow-sm">
                            <div class="card-body p-2 small">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <a href="form_detail.php?plan_id=<?= $planId ?>&amp;form_code=<?= urlencode($fCode) ?>" class="fw-bold text-decoration-none"><?= h($fCode) ?></a>
                                    <span class="d-flex gap-1">
                                        <?php if ($hasFiledAt): ?><span class="badge bg-<?= $filed ? 'success' : 'secondary' ?>"><?= $filed ? 'Filed' : 'Pending' ?></span><?php endif; ?>
                                        <span class="badge bg-<?= rating_class($rating) ?>"><?= h($rating) ?></span>
                                    </span>
                                </div>
                                <div class="text-muted mb-2" style="min-height: 2.6em;"><?= h($sc['audit_area_title']) ?></div>
                                <div class="progress mb-1" style="height: 8px;"><div class="progress-bar bg-<?= pct_class($fPct) ?>" style="width: <?= min(100, $fPct) ?>%"></div></div>
                                <div class="d-flex justify-content-between">
                                    <span><strong><?= $act ?></strong> / <?= $max ?> pts</span>
                                    <span class="fw-bold text-<?= pct_class($fPct) ?>"><?= $fPct ?>%</span>
                                </div>
                                <div class="d-flex justify-content-between text-muted mt-1">
                                    <span>Critical failure: <strong class="<?= $isCrit ? 'text-danger' : '' ?>"><?= h($sc['critical_failure']) ?></strong></span>
                                    <span><?= $filed ? h(date('d M Y', (int)strtotime((string)$sc['filed_at']))) : '' ?></span>
                                </div>
                                <div class="d-flex gap-1 mt-2">
                                    <a href="form_detail.php?plan_id=<?= $planId ?>&amp;form_code=<?= urlencode($fCode) ?>" class="btn btn-sm btn-outline-primary flex-grow-1 py-0"><i class="bi bi-list-check"></i> Checklist</a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php
if (is_file($ft = __DIR__ . '/../../includes/footer-1.php')) require_once $ft;