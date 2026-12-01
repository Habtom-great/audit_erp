<?php
declare(strict_types=1);

/**
- ============================================================
- HAB IT Solutions
- File: modules/engagements/delete_engagement.php
- Purpose: Controlled soft-delete (archive/withdrawal) of an
-          engagement with confirmation and reason capture to
-          preserve ISQM 1 audit trail integrity.
- ============================================================
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_login();

if (!isset($conn) && isset($pdo)) {
    $conn = $pdo;
}
if (!($conn instanceof PDO)) {
    http_response_code(500);
    exit('Database connection not initialized.');
}
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function hab_e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function hab_has_column(PDO $db, string $tableName, string $columnName): bool
{
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM `{$tableName}` LIKE ?");
        $stmt->execute([$columnName]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

$engagementId = (int)(filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_GET, 'engagement_id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_POST, 'engagement_id', FILTER_VALIDATE_INT)
    ?: 0);

if ($engagementId < 1) {
    header('Location: engagements.php', true, 302);
    exit;
}

$deletionReasons = [
    'Duplicate Engagement Record',
    'Engagement Withdrawn / Scope Cancelled',
    'Client Declined / Engagement Not Accepted',
    'Registered Under Wrong Client / Year',
    'Other Administrative Reason',
];

$errors = [];
$engagement = null;

$reasonInput = '';
$notesInput = '';
$confirmed = false;

if (empty($_SESSION['hab_csrf_token'])) {
    $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['hab_csrf_token'];

try {
    $stmt = $conn->prepare('
        SELECT e.*, c.company_name,
               u.first_name AS partner_first_name, u.last_name AS partner_last_name
        FROM audit_engagements e
        LEFT JOIN clients c ON c.client_id = e.client_id
        LEFT JOIN users u ON u.user_id = e.engagement_partner_id
        WHERE e.engagement_id = ? AND COALESCE(e.is_deleted, 0) = 0
        LIMIT 1
    ');
    $stmt->execute([$engagementId]);
    $engagement = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$engagement) {
        http_response_code(404);
        exit('Engagement not found or already archived.');
    }
} catch (Throwable $e) {
    error_log('HAB IT Solutions delete_engagement load error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load engagement details.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_soft_delete'])) {
    $reasonInput = trim((string)($_POST['deletion_reason'] ?? ''));
    $notesInput  = trim((string)($_POST['deletion_notes'] ?? ''));
    $confirmed   = !empty($_POST['acknowledge_soft_delete']);

    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Invalid security token. Refresh the page and try again.';
    }
    if (!in_array($reasonInput, $deletionReasons, true)) {
        $errors[] = 'Select a valid reason for archiving/removing this engagement.';
    }
    if (mb_strlen($notesInput) > 250) {
        $errors[] = 'Supporting remarks must be 250 characters or fewer.';
    }
    if (!$confirmed) {
        $errors[] = 'Confirm that you understand this removes the engagement from the active register while retaining database history.';
    }

    if (!$errors) {
        try {
            $hasReasonCol = hab_has_column($conn, 'audit_engagements', 'deletion_reason');
            $hasDeletedAtCol = hab_has_column($conn, 'audit_engagements', 'deleted_at');

            $fullReason = $reasonInput . ($notesInput !== '' ? (' — ' . $notesInput) : '');

            $setParts = ['is_deleted = 1'];
            $params = [];

            if ($hasReasonCol) {
                $setParts[] = 'deletion_reason = ?';
                $params[] = mb_substr($fullReason, 0, 255);
            }
            if ($hasDeletedAtCol) {
                $setParts[] = 'deleted_at = NOW()';
            }

            $params[] = $engagementId;

            $sql = 'UPDATE audit_engagements SET ' . implode(', ', $setParts) . ' WHERE engagement_id = ? AND COALESCE(is_deleted, 0) = 0';
            $upd = $conn->prepare($sql);
            $upd->execute($params);

            $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['engagement_flash'] = [
                'type'    => 'success',
                'message' => 'Engagement ' . (string)($engagement['engagement_ref'] ?? ('#' . $engagementId)) . ' archived cleanly (' . $reasonInput . ').',
            ];

            header('Location: engagements.php', true, 303);
            exit;
        } catch (Throwable $e) {
            error_log('HAB IT Solutions soft-delete error: ' . $e->getMessage());
            $errors[] = 'Unable to archive the engagement. Please try again.';
        }
    }
}

$partnerName = trim((string)($engagement['partner_first_name'] ?? '') . ' ' . (string)($engagement['partner_last_name'] ?? ''));
if ($partnerName === '') {
    $partnerName = 'Not Assigned';
}
$refDisplay = !empty($engagement['engagement_ref'])
    ? (string)$engagement['engagement_ref']
    : ('ENG-' . (int)($engagement['audit_year'] ?: date('Y')) . '-' . str_pad((string)$engagementId, 6, '0', STR_PAD_LEFT));

$pageTitle = 'Archive / Remove Engagement';
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.eng-del { width: 100%; max-width: 980px; margin: 0 auto; font-size: 12.5px; color: #1e293b; }
.eng-del .eng-title { font-size: 16px; font-weight: 700; color: #0f1f38; margin: 0; }
.eng-del .card { border: 1px solid #dfe5ee; border-radius: 6px; background: #fff; margin-bottom: 10px; }
.eng-del .card-header { font-size: 11.5px; font-weight: 700; color: #0f1f38; background: #fafbfd; border-bottom: 1px solid #e6ebf2; padding: 7px 12px; }
.eng-del .card-body { padding: 10px 12px; }
.eng-del .field-label { display: block; color: #475569; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; margin-bottom: 3px; }
.eng-del .required-mark { color: #b42318; }
.eng-del .meta-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
.eng-del .meta-lbl { font-size: 10.5px; font-weight: 700; text-transform: uppercase; color: #64748b; }
.eng-del .meta-val { font-weight: 600; color: #0f1f38; margin-top: 2px; }
.eng-del .btn-sm { font-size: 11.5px; padding: 5px 10px; border-radius: 5px; }
@media (max-width: 768px) { .eng-del .meta-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>

<div class="eng-del">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div>
            <h2 class="eng-title"><i class="bi bi-archive text-danger me-1"></i>Archive Engagement (Soft-Delete)</h2>
            <div class="text-muted small">Removes the record from active lists while retaining database audit history (ISQM 1)</div>
        </div>
        <div class="d-flex gap-2">
            <a href="view_engagement.php?id=<?= (int)$engagementId ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-eye"></i> View
            </a>
            <a href="engagements.php" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left"></i> List
            </a>
        </div>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-danger py-1.5 mb-2">
            <strong>Please resolve the following:</strong>
            <ul class="mb-0 mt-1 ps-3">
                <?php foreach ($errors as $error): ?><li><?= hab_e($error) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">1. Engagement Summary</div>
        <div class="card-body">
            <div class="meta-grid">
                <div>
                    <div class="meta-lbl">Reference</div>
                    <div class="meta-val"><code><?= hab_e($refDisplay) ?></code></div>
                </div>
                <div>
                    <div class="meta-lbl">Client</div>
                    <div class="meta-val"><?= hab_e($engagement['company_name'] ?? ('Client #' . (int)$engagement['client_id'])) ?></div>
                </div>
                <div>
                    <div class="meta-lbl">Year &amp; Status</div>
                    <div class="meta-val"><?= hab_e((string)($engagement['audit_year'] ?? '')) ?> · <?= hab_e((string)($engagement['status'] ?? '')) ?></div>
                </div>
                <div>
                    <div class="meta-lbl">Lead Partner</div>
                    <div class="meta-val"><?= hab_e($partnerName) ?></div>
                </div>
            </div>
            <div class="mt-2 pt-2 border-top">
                <div class="meta-lbl">Engagement Title &amp; Type</div>
                <div class="meta-val"><?= hab_e((string)($engagement['engagement_title'] ?? '')) ?> <span class="text-muted fw-normal">(<?= hab_e((string)($engagement['audit_type'] ?? '')) ?>)</span></div>
            </div>
        </div>
    </div>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= hab_e($csrfToken) ?>">
        <input type="hidden" name="engagement_id" value="<?= (int)$engagementId ?>">

        <div class="card">
            <div class="card-header">2. Archive Reason &amp; Confirmation</div>
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
                    <div style="width: 260px;">
                        <label class="field-label">Reason <span class="required-mark">*</span></label>
                        <select name="deletion_reason" class="form-select form-select-sm" required>
                            <option value="">Select Reason</option>
                            <?php foreach ($deletionReasons as $reasonOpt): ?>
                                <option value="<?= hab_e($reasonOpt) ?>" <?= $reasonInput === $reasonOpt ? 'selected' : '' ?>>
                                    <?= hab_e($reasonOpt) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div style="flex: 1 1 260px;">
                        <label class="field-label">Audit Trail Remarks (Optional)</label>
                        <input type="text" name="deletion_notes" maxlength="250" class="form-control form-control-sm"
                               value="<?= hab_e($notesInput) ?>" placeholder="Reference approval, withdrawal notice, or note">
                    </div>
                </div>

                <label class="form-check-label small mb-0">
                    <input type="checkbox" name="acknowledge_soft_delete" value="1" class="form-check-input me-1"
                           <?= $confirmed ? 'checked' : '' ?> required>
                    I confirm this engagement should be archived (`is_deleted = 1`) rather than permanently erased.
                </label>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="view_engagement.php?id=<?= (int)$engagementId ?>" class="btn btn-outline-secondary btn-sm">Cancel</a>
            <button type="submit" name="confirm_soft_delete" value="1" class="btn btn-danger btn-sm fw-semibold">
                <i class="bi bi-archive"></i> Archive Engagement
            </button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>