<?php
include '../../config/database.php';

$id = $_GET['id'];
$engagement_id = $_GET['engagement_id'];

/* GET FILE */
$stmt = $conn->prepare("SELECT file_path FROM audit_working_papers WHERE id=?");
$stmt->execute([$id]);
$file = $stmt->fetchColumn();

/* DELETE FILE FROM SERVER */
if(file_exists($file)){
    unlink($file);
}

/* DELETE DB */
$stmt = $conn->prepare("DELETE FROM audit_working_papers WHERE id=?");
$stmt->execute([$id]);

echo "<script>alert('Deleted'); window.location='upload.php?engagement_id=$engagement_id';</script>";