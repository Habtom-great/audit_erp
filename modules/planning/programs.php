<?php
include '../../config/database.php';
include '../../includes/auth.php';

$stmt = $conn->query("
    SELECT * FROM audit_programs
    ORDER BY engagement_id DESC, audit_area
");
?>

<div class="container-fluid">

<h3>Audit Programs</h3>

<table class="table table-bordered">

<thead class="table-dark">
<tr>
<th>Area</th>
<th>Risk</th>
<th>Step</th>
<th>Objective</th>
<th>Procedure</th>
</tr>
</thead>

<tbody>

<?php while($row = $stmt->fetch(PDO::FETCH_ASSOC)): ?>

<tr>
<td><?= $row['audit_area'] ?></td>
<td><span class="badge bg-danger"><?= $row['risk_level'] ?></span></td>
<td><?= $row['audit_step'] ?></td>
<td><?= $row['objective'] ?></td>
<td><?= $row['procedure'] ?></td>
</tr>

<?php endwhile; ?>

</tbody>

</table>

</div>