<?php
include '../../config/database.php';
include '../../includes/auth.php';

$id = $_POST['id'];

$filePath = null;

/* UPLOAD EVIDENCE */
if(!empty($_FILES['file']['name'])){

    $fileName = time().'_'.$_FILES['file']['name'];
    $target = "../../uploads/".$fileName;

    move_uploaded_file($_FILES['file']['tmp_name'], $target);

    $filePath = $target;
}

$stmt = $conn->prepare("
    UPDATE audit_checklists
    SET result=?,
        remarks=?,
        status='Completed',
        evidence_file=?,
        checked_by=?,
        checked_at=NOW()
    WHERE id=?
");

$stmt->execute([
    $_POST['result'],
    $_POST['remarks'],
    $filePath,
    $_SESSION['user_id'],
    $id
]);

echo "<script>alert('Checklist Updated'); window.history.back();</script>";
?>