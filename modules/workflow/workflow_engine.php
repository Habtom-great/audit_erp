<?php
declare(strict_types=1);

/**
 * HAB AUDIT ERP | Workflow Engine
 *
 * Compatible with the existing audit_workflow table:
 * id, module_type, record_id, current_stage, status, submitted_by,
 * assigned_to, submitted_at, updated_at.
 *
 * Status values: Pending, Approved, Rejected, Returned.
 *
 * IMPORTANT:
 * - Callers must enforce login, role/permission checks and CSRF protection.
 * - This table stores the current workflow state only. It does not provide
 *   a permanent approval history or reviewer comments.
 */

require_once __DIR__ . '/../../config/database.php';

if (!isset($conn) || !($conn instanceof PDO)) {
    throw new RuntimeException('Workflow database connection is unavailable.');
}

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/**
 * Validate common workflow text values.
 */
function workflowEngineText(string $value, string $field, int $maxLength = 150): string
{
    $value = trim($value);

    if ($value === '') {
        throw new InvalidArgumentException($field . ' is required.');
    }

    if (mb_strlen($value, 'UTF-8') > $maxLength) {
        throw new InvalidArgumentException($field . ' is too long.');
    }

    return $value;
}

/**
 * 1. SUBMIT OR RESUBMIT A RECORD
 *
 * - Returns the existing ID if the record is already Pending.
 * - Reopens the latest Returned workflow row when the record is resubmitted.
 * - Creates a new workflow row if no active/returned row exists.
 *
 * Existing function signature is retained for compatibility.
 */
function submitWorkflow(
    PDO $conn,
    string $module,
    int $record_id,
    string $user,
    string $assigned_to = 'Senior Auditor',
    string $stage = 'Review'
): int {
    $module = workflowEngineText($module, 'Module', 100);
    $user = workflowEngineText($user, 'Submitting user');
    $assigned_to = workflowEngineText($assigned_to, 'Assigned reviewer');
    $stage = trim($stage) !== '' ? trim($stage) : 'Review';

    if (mb_strlen($stage, 'UTF-8') > 100) {
        throw new InvalidArgumentException('Workflow stage is too long.');
    }

    if ($record_id <= 0) {
        throw new InvalidArgumentException('A valid record ID is required.');
    }

    $startedTransaction = !$conn->inTransaction();

    try {
        if ($startedTransaction) {
            $conn->beginTransaction();
        }

        // Lock the latest matching workflow row while checking its state.
        $check = $conn->prepare("
            SELECT id, status
            FROM audit_workflow
            WHERE module_type = :module_type
              AND record_id = :record_id
              AND status IN ('Pending', 'Returned')
            ORDER BY id DESC
            LIMIT 1
            FOR UPDATE
        ");
        $check->execute([
            ':module_type' => $module,
            ':record_id' => $record_id,
        ]);

        $existing = $check->fetch(PDO::FETCH_ASSOC);

        if ($existing && $existing['status'] === 'Pending') {
            if ($startedTransaction) {
                $conn->commit();
            }
            return (int)$existing['id'];
        }

        if ($existing && $existing['status'] === 'Returned') {
            // Resubmission after correction: reuse the returned workflow item.
            $update = $conn->prepare("
                UPDATE audit_workflow
                SET current_stage = :current_stage,
                    status = 'Pending',
                    submitted_by = :submitted_by,
                    assigned_to = :assigned_to,
                    submitted_at = NOW(),
                    updated_at = NOW()
                WHERE id = :id
                  AND status = 'Returned'
            ");
            $update->execute([
                ':current_stage' => $stage,
                ':submitted_by' => $user,
                ':assigned_to' => $assigned_to,
                ':id' => (int)$existing['id'],
            ]);

            if ($update->rowCount() !== 1) {
                throw new RuntimeException('The returned workflow could not be resubmitted.');
            }

            $workflowId = (int)$existing['id'];
        } else {
            $insert = $conn->prepare("
                INSERT INTO audit_workflow (
                    module_type, record_id, current_stage, status,
                    submitted_by, assigned_to, submitted_at, updated_at
                ) VALUES (
                    :module_type, :record_id, :current_stage, 'Pending',
                    :submitted_by, :assigned_to, NOW(), NOW()
                )
            ");
            $insert->execute([
                ':module_type' => $module,
                ':record_id' => $record_id,
                ':current_stage' => $stage,
                ':submitted_by' => $user,
                ':assigned_to' => $assigned_to,
            ]);

            $workflowId = (int)$conn->lastInsertId();
        }

        if ($startedTransaction) {
            $conn->commit();
        }

        return $workflowId;

    } catch (Throwable $e) {
        if ($startedTransaction && $conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $e;
    }
}

/**
 * 2. APPROVE CURRENT STAGE AND ASSIGN THE NEXT REVIEWER
 *
 * The workflow remains Pending until finalApprove() is called.
 */
function approveStep(
    PDO $conn,
    int $id,
    string $next_stage,
    string $next_user
): bool {
    if ($id <= 0) {
        throw new InvalidArgumentException('A valid workflow ID is required.');
    }

    $next_stage = workflowEngineText($next_stage, 'Next stage', 100);
    $next_user = workflowEngineText($next_user, 'Next reviewer');

    $stmt = $conn->prepare("
        UPDATE audit_workflow
        SET current_stage = :next_stage,
            assigned_to = :next_user,
            status = 'Pending',
            updated_at = NOW()
        WHERE id = :id
          AND status = 'Pending'
    ");
    $stmt->execute([
        ':next_stage' => $next_stage,
        ':next_user' => $next_user,
        ':id' => $id,
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException(
            'Stage approval failed. The workflow may not exist, may no longer be pending, or may already be at this stage.'
        );
    }

    return true;
}

/**
 * 3. FINAL APPROVAL
 *
 * Marks the workflow as Approved and its stage as Final Approved.
 */
function finalApprove(PDO $conn, int $id): bool
{
    if ($id <= 0) {
        throw new InvalidArgumentException('A valid workflow ID is required.');
    }

    $stmt = $conn->prepare("
        UPDATE audit_workflow
        SET current_stage = 'Final Approved',
            status = 'Approved',
            updated_at = NOW()
        WHERE id = :id
          AND status = 'Pending'
    ");
    $stmt->execute([':id' => $id]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException(
            'Final approval failed. The workflow may not exist or may no longer be pending.'
        );
    }

    return true;
}

/**
 * 4. RETURN A WORKFLOW FOR CORRECTION
 *
 * Optional $assigned_to can be used to assign the correction back to a user.
 */
function returnWorkflow(PDO $conn, int $id, string $assigned_to = ''): bool
{
    if ($id <= 0) {
        throw new InvalidArgumentException('A valid workflow ID is required.');
    }

    $assigned_to = trim($assigned_to);

    if ($assigned_to !== '') {
        $assigned_to = workflowEngineText($assigned_to, 'Assigned user');
        $stmt = $conn->prepare("
            UPDATE audit_workflow
            SET current_stage = 'Correction Required',
                assigned_to = :assigned_to,
                status = 'Returned',
                updated_at = NOW()
            WHERE id = :id
              AND status = 'Pending'
        ");
        $stmt->execute([
            ':assigned_to' => $assigned_to,
            ':id' => $id,
        ]);
    } else {
        $stmt = $conn->prepare("
            UPDATE audit_workflow
            SET current_stage = 'Correction Required',
                status = 'Returned',
                updated_at = NOW()
            WHERE id = :id
              AND status = 'Pending'
        ");
        $stmt->execute([':id' => $id]);
    }

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException(
            'The workflow could not be returned. Confirm that it exists and is Pending.'
        );
    }

    return true;
}

/**
 * 5. REJECT A WORKFLOW
 */
function rejectWorkflow(PDO $conn, int $id): bool
{
    if ($id <= 0) {
        throw new InvalidArgumentException('A valid workflow ID is required.');
    }

    $stmt = $conn->prepare("
        UPDATE audit_workflow
        SET current_stage = 'Rejected',
            status = 'Rejected',
            updated_at = NOW()
        WHERE id = :id
          AND status = 'Pending'
    ");
    $stmt->execute([':id' => $id]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException(
            'The workflow could not be rejected. Confirm that it exists and is Pending.'
        );
    }

    return true;
}

/**
 * 6. RETRIEVE A WORKFLOW ITEM
 *
 * Useful for approve.php and other workflow-aware modules.
 */
function getWorkflow(PDO $conn, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }

    $stmt = $conn->prepare("
        SELECT id, module_type, record_id, current_stage, status,
               submitted_by, assigned_to, submitted_at, updated_at
        FROM audit_workflow
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $id]);

    $workflow = $stmt->fetch(PDO::FETCH_ASSOC);

    return $workflow ?: null;
}
