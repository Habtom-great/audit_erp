
<?php
// ============================================================
// HAB AUDIT ERP - WORKFLOW REVIEW AND APPROVAL
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();

require_once __DIR__ . '/../../config/database.php';

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function workflowApproveH($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$error = '';
$success = '';

// ------------------------------------------------------------
// CSRF TOKEN
// ------------------------------------------------------------

if (empty($_SESSION['workflow_csrf'])) {
    $_SESSION['workflow_csrf'] = bin2hex(random_bytes(32));
}

// ------------------------------------------------------------
// GET WORKFLOW ID
// ------------------------------------------------------------

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    http_response_code(400);
    exit('Invalid workflow reference.');
}

// ------------------------------------------------------------
// PROCESS APPROVAL ACTIONS
// ------------------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['workflow_csrf'], $token)
    ) {
        $error = 'Your session verification failed. Please refresh and try again.';

    } else {

        $action = $_POST['action'] ?? '';

        try {

            // Load current workflow record.
            $check = $conn->prepare("
                SELECT *
                FROM audit_workflow
                WHERE id = ?
                LIMIT 1
            ");

            $check->execute([$id]);
            $workflow = $check->fetch(PDO::FETCH_ASSOC);

            if (!$workflow) {
                throw new RuntimeException('Workflow record was not found.');
            }

            if ($workflow['status'] !== 'Pending') {
                throw new RuntimeException(
                    'This workflow is no longer pending. No action was taken.'
                );
            }

            // Only the approved actions below are accepted.
            if ($action === 'next') {

                $currentStage = trim((string)$workflow['current_stage']);

                // Move to the next approval stage.
                $stages = [
                    'Draft' => [
                        'stage' => 'Reviewed',
                        'assigned' => 'Manager'
                    ],
                    'Review' => [
                        'stage' => 'Reviewed',
                        'assigned' => 'Manager'
                    ],
                    'Reviewed' => [
                        'stage' => 'Approved',
                        'assigned' => 'Partner'
                    ]
                ];

                if (!isset($stages[$currentStage])) {
                    throw new RuntimeException(
                        'No next approval stage is configured for this workflow. Use final approval only if the record is eligible.'
                    );
                }

                $next = $stages[$currentStage];

                $stmt = $conn->prepare("
                    UPDATE audit_workflow
                    SET
                        current_stage = ?,
                        assigned_to = ?,
                        status = 'Pending',
                        updated_at = NOW()
                    WHERE id = ?
                      AND status = 'Pending'
                ");

                $stmt->execute([
                    $next['stage'],
                    $next['assigned'],
                    $id
                ]);

                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Workflow could not be advanced. Please refresh and check its status.'
                    );
                }

                $success = 'Workflow moved to the next approval stage.';

            } elseif ($action === 'final') {

                $stmt = $conn->prepare("
                    UPDATE audit_workflow
                    SET
                        current_stage = 'Final Approved',
                        status = 'Approved',
                        updated_at = NOW()
                    WHERE id = ?
                      AND status = 'Pending'
                      AND current_stage IN (
                          'Approved',
                          'Final Approval'
                      )
                ");

                $stmt->execute([$id]);

                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Final approval is not available at the current workflow stage.'
                    );
                }

                $success = 'Workflow has been marked as finally approved.';

            } else {
                throw new RuntimeException('Invalid workflow action.');
            }

            // Regenerate token after successful action.
            $_SESSION['workflow_csrf'] = bin2hex(random_bytes(32));

            // Redirect after successful submission.
            $_SESSION['workflow_message'] = $success;

            header('Location: workflow_dashboard.php');
            exit();

        } catch (Throwable $e) {
            error_log('Workflow approval error: ' . $e->getMessage());
            $error = $e->getMessage();
        }
    }
}

// ------------------------------------------------------------
// LOAD WORKFLOW DETAILS
// ------------------------------------------------------------

$stmt = $conn->prepare("
    SELECT *
    FROM audit_workflow
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$id]);

$workflow = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$workflow) {
    http_response_code(404);
    exit('Workflow record not found.');
}

$pageTitle = 'Workflow Review and Approval';

require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.workflow-approval-page {
    padding-bottom: 25px;
}

.workflow-approval-card {
    border: 0;
    border-radius: 12px;
    box-shadow: 0 3px 15px rgba(0,0,0,.06);
}

.workflow-approval-card .card-body {
    padding: 25px;
}

.workflow-detail-label {
    font-size: 12px;
    color: #788397;
    margin-bottom: 5px;
}

.workflow-detail-value {
    font-size: 14px;
    font-weight: 600;
    color: #29384c;
    overflow-wrap: anywhere;
}

.workflow-action-btn {
    min-width: 150px;
}

@media print {
    .workflow-no-print,
    .kg1-sidebar,
    .kg1-header,
    header,
    footer {
        display: none !important;
    }
}
</style>

<div class="workflow-approval-page">

    <!-- PAGE HEADER -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

        <div>
            <h4 class="fw-bold mb-1">
                <i class="bi bi-clipboard-check me-2"></i>
                Workflow Review and Approval
            </h4>

            <small class="text-muted">
                Review the submitted audit record before taking an approval action.
            </small>
        </div>

        <a href="workflow_dashboard.php"
           class="btn btn-outline-secondary btn-sm workflow-no-print">
            <i class="bi bi-arrow-left me-1"></i>
            Back to Dashboard
        </a>

    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            <i class="bi bi-exclamation-circle me-2"></i>
            <?= workflowApproveH($error) ?>
        </div>
    <?php endif; ?>

    <!-- WORKFLOW DETAILS -->
    <div class="card workflow-approval-card mb-4">

        <div class="card-header bg-white border-0 pt-4 px-4">
            <h5 class="fw-bold mb-1">Workflow Record Details</h5>
            <small class="text-muted">
                Workflow reference #<?= (int)$workflow['id'] ?>
            </small>
        </div>

        <div class="card-body">

            <div class="row g-4">

                <div class="col-md-4">
                    <div class="workflow-detail-label">Module</div>
                    <div class="workflow-detail-value">
                        <?= workflowApproveH($workflow['module_type']) ?>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="workflow-detail-label">Record ID</div>
                    <div class="workflow-detail-value">
                        #<?= workflowApproveH($workflow['record_id']) ?>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="workflow-detail-label">Current Stage</div>
                    <div class="workflow-detail-value">
                        <?= workflowApproveH($workflow['current_stage']) ?>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="workflow-detail-label">Current Status</div>

                    <?php if ($workflow['status'] === 'Approved'): ?>
                        <span class="badge bg-success">Approved</span>
                    <?php elseif ($workflow['status'] === 'Pending'): ?>
                        <span class="badge bg-warning text-dark">Pending</span>
                    <?php elseif ($workflow['status'] === 'Returned'): ?>
                        <span class="badge bg-info text-dark">Returned</span>
                    <?php else: ?>
                        <span class="badge bg-secondary">
                            <?= workflowApproveH($workflow['status']) ?>
                        </span>
                    <?php endif; ?>
                </div>

                <div class="col-md-4">
                    <div class="workflow-detail-label">Submitted By</div>
                    <div class="workflow-detail-value">
                        <?= workflowApproveH($workflow['submitted_by'] ?: 'Not recorded') ?>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="workflow-detail-label">Assigned To</div>
                    <div class="workflow-detail-value">
                        <?= workflowApproveH($workflow['assigned_to'] ?: 'Not assigned') ?>
                    </div>
                </div>

            </div>

        </div>
    </div>

    <!-- APPROVAL ACTIONS -->
    <div class="card workflow-approval-card">

        <div class="card-body">

            <h5 class="fw-bold mb-2">
                <i class="bi bi-shield-check me-2"></i>
                Approval Decision
            </h5>

            <p class="text-muted small mb-4">
                Confirm that you have reviewed the relevant audit documentation
                and supporting evidence before advancing or approving this workflow.
            </p>

            <?php if ($workflow['status'] === 'Pending'): ?>

                <form method="POST"
                      action="approve.php?id=<?= (int)$workflow['id'] ?>"
                      class="workflow-no-print">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= workflowApproveH($_SESSION['workflow_csrf']) ?>">

                    <div class="d-flex flex-wrap gap-2">

                        <?php
                        $stage = trim((string)$workflow['current_stage']);

                        $canAdvance = in_array(
                            $stage,
                            ['Draft', 'Review', 'Reviewed'],
                            true
                        );

                        $canFinalApprove = in_array(
                            $stage,
                            ['Approved', 'Final Approval'],
                            true
                        );
                        ?>

                        <?php if ($canAdvance): ?>

                            <button type="submit"
                                    name="action"
                                    value="next"
                                    class="btn btn-primary workflow-action-btn"
                                    onclick="return confirm('Advance this workflow to the next approval stage?');">

                                <i class="bi bi-arrow-right-circle me-1"></i>
                                Approve Next Step
                            </button>

                        <?php endif; ?>

                        <?php if ($canFinalApprove): ?>

                            <button type="submit"
                                    name="action"
                                    value="final"
                                    class="btn btn-success workflow-action-btn"
                                    onclick="return confirm('Confirm final approval of this workflow?');">

                                <i class="bi bi-check-circle me-1"></i>
                                Final Approve
                            </button>

                        <?php endif; ?>

                        <?php if (!$canAdvance && !$canFinalApprove): ?>

                            <div class="alert alert-warning w-100 mb-0">
                                No approval action is configured for this stage.
                                Please check the workflow stage configuration.
                            </div>

                        <?php endif; ?>

                    </div>

                </form>

            <?php else: ?>

                <div class="alert alert-secondary mb-0">
                    <i class="bi bi-info-circle me-2"></i>
                    This workflow is no longer pending. No further approval action is available.
                </div>

            <?php endif; ?>

        </div>
    </div>

</div>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>
