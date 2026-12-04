
<?php
// ======================================================
// HAB AUDIT ERP - USER MANAGEMENT LIST
// Search, Filter, Summary and User Actions
// ======================================================

require_once __DIR__ . '/users_common.php';

// ======================================================
// SEARCH AND STATUS FILTER
// ======================================================

$search = trim((string)($_GET['q'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));

if (!in_array($statusFilter, ['Active', 'Inactive'], true)) {
    $statusFilter = '';
}

// ======================================================
// SUMMARY COUNTS
// ======================================================

$totalUsers = (int)$conn->query("
    SELECT COUNT(*) FROM users
")->fetchColumn();

$activeUsers = (int)$conn->query("
    SELECT COUNT(*) FROM users WHERE status = 'Active'
")->fetchColumn();

$inactiveUsers = (int)$conn->query("
    SELECT COUNT(*) FROM users WHERE status = 'Inactive'
")->fetchColumn();

// ======================================================
// LOAD USERS
// ======================================================

$sql = "
    SELECT
        u.user_id,
        u.first_name,
        u.last_name,
        u.email,
        u.status,
        u.created_at,
        r.role_name
    FROM users u
    LEFT JOIN roles r ON r.role_id = u.role_id
    WHERE 1 = 1
";

$params = [];

if ($search !== '') {
    $sql .= "
        AND (
            u.first_name LIKE ?
            OR u.last_name LIKE ?
            OR u.email LIKE ?
            OR r.role_name LIKE ?
        )
    ";

    $term = '%' . $search . '%';

    $params = [
        $term,
        $term,
        $term,
        $term
    ];
}

if ($statusFilter !== '') {
    $sql .= " AND u.status = ?";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY u.user_id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

$token = users_csrf_token();

// ======================================================
// NOTIFICATIONS
// ======================================================

$message = '';
$messageType = 'success';

if (isset($_GET['created'])) {
    $message = "User created successfully.";
} elseif (isset($_GET['updated'])) {
    $message = "User information updated successfully.";
} elseif (isset($_GET['status_updated'])) {
    $message = "User status updated successfully.";
} elseif (isset($_GET['error'])) {
    $message = (string)$_GET['error'];
    $messageType = 'danger';
}

// ======================================================
// PAGE HEADER
// ======================================================

require_once __DIR__ . '/../../includes/header-1.php';
require_once __DIR__ . '/../../includes/sidebar-1.php';

?>

<style>
.user-stat-card {
    background: #fff;
    border: 1px solid #e8edf3;
    border-radius: 8px;
    padding: 15px;
    height: 100%;
}

.user-stat-card small {
    display: block;
    color: #7b8795;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
}

.user-stat-card strong {
    display: block;
    font-size: 25px;
    color: #24364b;
    margin-top: 5px;
}

.user-table {
    font-size: 12px;
}

.user-table th {
    background: #f6f8fb;
    white-space: nowrap;
    font-size: 11px;
}

.user-table td,
.user-table th {
    vertical-align: middle;
    padding: 10px;
}

.user-search {
    max-width: 320px;
}

.user-actions {
    display: flex;
    gap: 5px;
    flex-wrap: wrap;
}
</style>

<div class="container-fluid">

    <!-- PAGE TITLE -->

    <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">

        <div>
            <h4 class="mb-1">User Management</h4>
            <small class="text-muted">
                Manage staff accounts, access roles and account status.
            </small>
        </div>

        <a href="create_user.php" class="btn btn-sm btn-primary">
            <i class="fas fa-user-plus"></i> Add New User
        </a>

    </div>

    <!-- NOTIFICATIONS -->

    <?php if ($message): ?>

        <div class="alert alert-<?= users_escape($messageType) ?> alert-dismissible fade show py-2">
            <?= users_escape($message) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"></button>
        </div>

    <?php endif; ?>

    <!-- SUMMARY CARDS -->

    <div class="row g-3 mb-3">

        <div class="col-12 col-md-4">
            <div class="user-stat-card">
                <small>Total Registered Users</small>
                <strong><?= number_format($totalUsers) ?></strong>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="user-stat-card">
                <small>Active Accounts</small>
                <strong class="text-success">
                    <?= number_format($activeUsers) ?>
                </strong>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="user-stat-card">
                <small>Inactive Accounts</small>
                <strong class="text-secondary">
                    <?= number_format($inactiveUsers) ?>
                </strong>
            </div>
        </div>

    </div>

    <!-- USER DIRECTORY -->

    <div class="card shadow-sm">

        <div class="card-body p-3">

            <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">

                <h6 class="mb-0">Registered Users</h6>

                <small class="text-muted">
                    <?= number_format(count($users)) ?> account(s) displayed
                </small>

            </div>

            <!-- SEARCH AND FILTER -->

            <form method="GET"
                  action="users_list.php"
                  class="d-flex flex-wrap gap-2 mb-3">

                <input type="text"
                       name="q"
                       class="form-control form-control-sm user-search"
                       placeholder="Search name, email or role..."
                       value="<?= users_escape($search) ?>">

                <select name="status"
                        class="form-select form-select-sm"
                        style="max-width:160px;">

                    <option value="">All Statuses</option>

                    <option value="Active"
                        <?= $statusFilter === 'Active' ? 'selected' : '' ?>>
                        Active
                    </option>

                    <option value="Inactive"
                        <?= $statusFilter === 'Inactive' ? 'selected' : '' ?>>
                        Inactive
                    </option>

                </select>

                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="fas fa-search"></i> Search
                </button>

                <a href="users_list.php"
                   class="btn btn-sm btn-outline-secondary">
                    Reset
                </a>

            </form>

            <!-- USERS TABLE -->

            <div class="table-responsive">

                <table class="table table-sm table-bordered table-hover user-table mb-0">

                    <thead>
                        <tr>
                            <th width="5%">ID</th>
                            <th>User Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Registered</th>
                            <th width="17%">Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($users): ?>

                        <?php foreach ($users as $user): ?>

                            <tr>

                                <td>
                                    <?= (int)$user['user_id'] ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= users_escape(
                                            trim($user['first_name'] . ' ' . ($user['last_name'] ?? ''))
                                        ) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= users_escape($user['email']) ?>
                                </td>

                                <td>
                                    <?= users_escape($user['role_name'] ?? 'Unassigned') ?>
                                </td>

                                <td>

                                    <?php if ($user['status'] === 'Active'): ?>

                                        <span class="badge bg-success">
                                            Active
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-secondary">
                                            Inactive
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>
                                    <?= $user['created_at']
                                        ? users_escape(date('d M Y', strtotime($user['created_at'])))
                                        : '—' ?>
                                </td>

                                <td>

                                    <div class="user-actions">

                                        <a href="edit_user.php?id=<?= (int)$user['user_id'] ?>"
                                           class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>

                                        <form method="POST"
                                              action="user_status.php"
                                              onsubmit="return confirm('Are you sure you want to change this user status?');">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= users_escape($token) ?>">

                                            <input type="hidden"
                                                   name="user_id"
                                                   value="<?= (int)$user['user_id'] ?>">

                                            <input type="hidden"
                                                   name="status"
                                                   value="<?= $user['status'] === 'Active' ? 'Inactive' : 'Active' ?>">

                                            <?php if ($user['status'] === 'Active'): ?>

                                                <button type="submit"
                                                        class="btn btn-sm btn-outline-danger">
                                                    Deactivate
                                                </button>

                                            <?php else: ?>

                                                <button type="submit"
                                                        class="btn btn-sm btn-outline-success">
                                                    Activate
                                                </button>

                                            <?php endif; ?>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                No user accounts found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>
    </div>

    <div class="text-muted small mt-2">
        Total registered users: <?= number_format($totalUsers) ?>
    </div>

</div>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>
