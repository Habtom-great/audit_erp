<?php
include '../../config/database.php';
include '../../includes/auth.php';
include 'program_engine.php';

$engagement_id = $_GET['engagement_id'];

// GET ENGAGEMENT
$stmt = $conn->prepare("SELECT * FROM audit_engagements WHERE id=?");
$stmt->execute([$engagement_id]);
$eng = $stmt->fetch(PDO::FETCH_ASSOC);

// DEFAULT AREAS
$areas = ['Cash & Bank','Revenue','Inventory'];

if(isset($_POST['generate'])){

    $risk = $_POST['risk_level'];

    foreach($_POST['areas'] as $area){

        $programs = generateAuditProgram($area, $risk);

        $step = 1;

        foreach($programs as $p){

            $stmt = $conn->prepare("
                INSERT INTO audit_programs
                (engagement_id, audit_area, risk_level, procedure, objective, audit_step)
                VALUES (?,?,?,?,?,?)
            ");

            $stmt->execute([
                $engagement_id,
                $area,
                $risk,
                $p['procedure'],
                $p['objective'],
                $step++
            ]);
        }
    }

    echo "<script>alert('Audit Program Generated Successfully');</script>";
}
?>

<div class="container">

<h3>Audit Program Generator</h3>

<div class="card p-3">

<h5>Client Engagement: <?= $eng['engagement_title'] ?></h5>

<form method="POST">

<label>Risk Level</label>
<select name="risk_level" class="form-control mb-2">
    <option>HIGH</option>
    <option>MEDIUM</option>
    <option>LOW</option>
</select>

<label>Select Audit Areas</label><br>

<?php foreach($areas as $a): ?>
    <input type="checkbox" name="areas[]" value="<?= $a ?>"> <?= $a ?><br>
<?php endforeach; ?>

<br>

<button name="generate" class="btn btn-primary">
    Generate Audit Program
</button>

</form>

</div>

</div>