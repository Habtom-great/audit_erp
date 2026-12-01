<?php
// ======================================================
// KG CERTIFIED AUDIT FIRM - DELETE AUDIT WORKING PAPER
// URL: delete_workingpaper.php?id=<working_paper_id>
// GET shows a confirmation page, POST performs the delete.
// ======================================================

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/delete_workingpaper_error.log');

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();
require_once __DIR__ . '/../../config/database.php';

if (!isset($conn) || !($conn instanceof PDO)) {
    http_response_code(500);
    exit('Database connection is unavailable.');
}
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
if (session_status() === PHP_SESSION_NONE) session_start();

function wpH($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

if ((int)($_SESSION['user_id'] ?? 0) <= 0) { http_response_code(403); exit('Invalid login session.'); }

$wpId = 0;
foreach (['id', 'working_paper_id', 'wp_id', 'paper_id'] as $__k) {
    $__v = $_POST[$__k] ?? $_GET[$__k] ?? null;
    if ($__v !== null && !is_array($__v) && (int)$__v > 0) { $wpId = (int)$__v; break; }
}
if ($wpId <= 0) { http_response_code(400); exit('Invalid working paper reference.'); }

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrfToken = $_SESSION['csrf_token'];

$stmt = $conn->prepare("SELECT wp.working_paper_id, wp.reference_no, wp.title, wp.status, wp.audit_area, e.client_id, c.company_name
    FROM working_papers wp
    JOIN audit_engagements e ON e.engagement_id = wp.engagement_id
    JOIN clients c ON c.client_id = e.client_id
    WHERE wp.working_paper_id = ? LIMIT 1");
$stmt->execute([$wpId]);
$wp = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$wp) { http_response_code(404); exit('Working paper not found.'); }
$clientId = (int)$wp['client_id'];

$cnt = $conn->prepare('SELECT COUNT(*) FROM working_paper_items WHERE working_paper_id = ?');
$cnt->execute([$wpId]);
$itemCount = (int)$cnt->fetchColumn();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session token has expired. Please reload the page and try again.';
    } else {
        try {
            $conn->beginTransaction();
            $conn->prepare('DELETE FROM working_paper_items WHERE working_paper_id = ?')->execute([$wpId]);
            $conn->prepare('DELETE FROM working_papers WHERE working_paper_id = ?')->execute([$wpId]);
            $conn->commit();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            error_log('Working paper ' . $wp['reference_no'] . ' (id ' . $wpId . ') deleted by user ' . (int)$_SESSION['user_id']);
            header('Location: list.php?client_id=' . $clientId . '&success=deleted');
            exit;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log('Working paper delete failed: ' . $e->getMessage());
            $error = 'The working paper could not be deleted. It may be referenced by other records.';
        }
    }
}

$pageTitle = 'Delete Working Paper';
require_once __DIR__ . '/../../includes/header-1.php';
require_once __DIR__ . '/../../includes/sidebar-1.php';
?>
<style>
    .wpx{font-size:14px;color:#222;padding:16px}
    .wpx *{box-sizing:border-box}
    .wpx .box{max-width:620px;margin:30px auto;background:#fff;border:1px solid #dde2e8;border-radius:6px;padding:22px}
    .wpx h1{font-size:20px;margin:0 0 12px;color:#a12622}
    .wpx dl{margin:14px 0;display:grid;grid-template-columns:130px 1fr;gap:6px 10px}
    .wpx dt{color:#555;font-weight:bold}
    .wpx .warn{background:#fff4e5;border:1px solid #f3d19c;padding:10px 12px;border-radius:5px;margin-bottom:14px}
    .wpx .errors{background:#fdecea;border:1px solid #f5c2c0;color:#a12622;padding:10px 14px;border-radius:5px;margin-bottom:14px}
    .wpx .btn{background:#dc3545;color:#fff;border:0;padding:9px 18px;border-radius:4px;cursor:pointer;font-size:14px}
    .wpx .btn-link{color:#0b3d6b;text-decoration:none;padding:9px 12px}
</style>
<div class="wpx">
    <div class="box">
        <h1>Delete working paper?</h1>
        <?php if ($error): ?><div class="errors"><?= wpH($error) ?></div><?php endif; ?>
        <div class="warn">This permanently deletes the working paper and its <strong><?= $itemCount ?></strong> finding/follow-up item(s). This cannot be undone.</div>
        <dl>
            <dt>Reference</dt><dd><?= wpH($wp['reference_no']) ?></dd>
            <dt>Title</dt><dd><?= wpH($wp['title']) ?></dd>
            <dt>Audit area</dt><dd><?= wpH($wp['audit_area']) ?></dd>
            <dt>Status</dt><dd><?= wpH($wp['status']) ?></dd>
            <dt>Client</dt><dd><?= wpH($wp['company_name']) ?></dd>
        </dl>
        <form method="post" action="delete_workingpaper.php?id=<?= (int)$wpId ?>">
            <input type="hidden" name="csrf_token" value="<?= wpH($csrfToken) ?>">
            <input type="hidden" name="id" value="<?= (int)$wpId ?>">
            <button type="submit" class="btn">Yes, delete permanently</button>
            <a class="btn-link" href="list.php?client_id=<?= (int)$clientId ?>">Cancel</a>
        </form>
    </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>