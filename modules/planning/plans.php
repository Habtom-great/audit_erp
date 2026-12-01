
<?php
// ======================================================
// HAB AUDIT ERP - AUDIT PLANS REGISTER
// ======================================================

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();

require_once __DIR__ . '/../../config/database.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if (!function_exists('h')) {
    function h($value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$plans = [];
$databaseError = false;

try {
    $sql = "
        SELECT
            ap.plan_id,
            ap.engagement_id,
            ap.plan_title,
            ap.objectives,
            ap.scope,
            ap.procedures,
            ap.planned_date,
            ap.status,
            ap.created_at,
            ae.engagement_title,
            ae.audit_year,
            ae.engagement_ref,
            c.company_name

        FROM audit_plans ap

        INNER JOIN audit_engagements ae
            ON ap.engagement_id = ae.engagement_id

        INNER JOIN clients c
            ON ae.client_id = c.client_id

        WHERE COALESCE(ae.is_deleted, 0) = 0

        ORDER BY
            ap.planned_date DESC,
            ap.plan_id DESC
    ";

    $stmt = $conn->query($sql);
    $plans = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('HAB Audit Plans Error: ' . $e->getMessage());
    $databaseError = true;
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">

        <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>

        <div class="col-md-10 content px-3 py-2">

            <!-- PAGE TITLE -->
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="mb-0">Audit Plans</h5>
                    <small class="text-muted">
                        View, edit and revise registered audit plans
                    </small>
                </div>

                <a href="audit_planning_dashboard.php"
                   class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i> Planning Dashboard
                </a>
            </div>

            <?php if (isset($_GET['updated'])): ?>
                <div class="alert alert-success py-2">
                    Audit plan successfully updated.
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['created'])): ?>
                <div class="alert alert-success py-2">
                    Audit plan successfully created.
                </div>
            <?php endif; ?>

            <?php if ($databaseError): ?>

                <div class="alert alert-danger py-2">
                    Unable to load audit plans. Please check the database configuration.
                </div>

            <?php else: ?>

                <!-- SUMMARY -->
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-body py-2 px-3">
                        <small class="text-muted">Total Registered Audit Plans</small>
                        <h4 class="mb-0"><?= count($plans) ?></h4>
                    </div>
                </div>

                <!-- AUDIT PLAN REGISTER -->
                <div class="card border-0 shadow-sm">

                    <div class="card-header bg-dark text-white py-2 d-flex justify-content-between">
                        <strong>
                            <i class="bi bi-list-check me-1"></i>
                            Planned Companies and Audit Plans
                        </strong>

                        <span class="badge bg-light text-dark">
                            <?= count($plans) ?> Plans
                        </span>
                    </div>

                    <div class="card-body p-0">

                        <div class="table-responsive">
                            <table class="table table-sm table-striped table-hover align-middle mb-0">

                                <thead class="table-light">
                                    <tr>
                                        <th>No.</th>
                                        <th>Company</th>
                                        <th>Engagement</th>
                                        <th>Audit Year</th>
                                        <th>Plan Title</th>
                                        <th>Planned Date</th>
                                        <th>Status</th>
                                        <th style="width:100px;">Action</th>
                                    </tr>
                                </thead>

                                <tbody>

                                <?php if (empty($plans)): ?>

                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-3">
                                            No audit plans have been registered.
                                        </td>
                                    </tr>

                                <?php else: ?>

                                    <?php foreach ($plans as $index => $plan): ?>

                                        <?php
                                        $status = strtolower(trim($plan['status'] ?? 'draft'));

                                        $statusClass = match ($status) {
                                            'approved'   => 'success',
                                            'completed'  => 'primary',
                                            'in progress' => 'warning',
                                            default      => 'secondary'
                                        };
                                        ?>

                                        <tr>
                                            <td><?= $index + 1 ?></td>

                                            <td class="fw-semibold">
                                                <?= h($plan['company_name']) ?>
                                            </td>

                                            <td>
                                                <?= h($plan['engagement_title']) ?>
                                                <?php if (!empty($plan['engagement_ref'])): ?>
                                                    <div class="small text-muted">
                                                        <?= h($plan['engagement_ref']) ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>

                                            <td><?= h($plan['audit_year']) ?></td>

                                            <td><?= h($plan['plan_title']) ?></td>

                                            <td>
                                                <?= !empty($plan['planned_date'])
                                                    ? h($plan['planned_date'])
                                                    : '—' ?>
                                            </td>

                                            <td>
                                                <span class="badge bg-<?= $statusClass ?>">
                                                    <?= h($plan['status']) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <a href="edit_plan.php?plan_id=<?= (int)$plan['plan_id'] ?>"
                                                   class="btn btn-sm btn-primary"
                                                   title="Edit or revise audit plan">
                                                    <i class="bi bi-pencil-square"></i>
                                                    Edit
                                                </a>
                                            </td>
                                        </tr>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                                </tbody>
                            </table>
                        </div>

                    </div>
                </div>

            <?php endif; ?>

        </div>
    </div>
</div>

<?php
$footerFile = __DIR__ . '/../../includes/footer.php';

if (file_exists($footerFile)) {
    require_once $footerFile;
}
?>
