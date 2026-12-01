<?php
include '../../config/database.php';
include '../../includes/auth.php';

$stmt = $conn->query("
    SELECT * FROM audit_trails
    ORDER BY id DESC
");
?>

<div class="container-fluid">
<div class="row">

<?php include '../../includes/sidebar.php'; ?>

<div class="col-md-10 content">

<h4 class="mb-3">Audit Trail Log</h4>

<div class="card shadow-sm">
<div class="card-body table-responsive">

<table class="table table-hover">

<thead class="table-dark">
<tr>
<th>User</th>
<th>Action</th>
<th>Module</th>
<th>Record ID</th>
<th>IP</th>
<th>Date</th>
</tr>
</thead>

<tbody>

<?php while($row = $stmt->fetch(PDO::FETCH_ASSOC)): ?>

<tr>
<td><?= $row['username'] ?></td>
<td>
<span class="badge bg-primary"><?= $row['action'] ?></span>
</td>
<td><?= $row['module'] ?></td>
<td><?= $row['record_id'] ?></td>
<td><?= $row['ip_address'] ?></td>
<td><?= $row['created_at'] ?></td>
</tr>

<?php endwhile; ?>

</tbody>

</table>

</div>
</div>

</div>
</div>
</div>