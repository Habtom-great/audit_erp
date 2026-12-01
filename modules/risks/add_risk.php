<form method="POST">

<input name="engagement_id" placeholder="Engagement ID" class="form-control mb-2">

<input name="risk_name" placeholder="Risk Name" class="form-control mb-2">

<select name="risk_level" class="form-control">
    <option>High</option>
    <option>Medium</option>
    <option>Low</option>
</select>

<button name="save" class="btn btn-danger mt-2">Save Risk</button>

</form>

<?php
if(isset($_POST['save'])){
    $stmt = $conn->prepare("INSERT INTO risk_assessments VALUES(NULL,?,?,?,?,?,?)");
    $stmt->execute([
        $_POST['engagement_id'],
        $_POST['risk_name'],
        $_POST['risk_level'],
        $_POST['likelihood'],
        $_POST['impact'],
        $_POST['mitigation']
    ]);
}
?>