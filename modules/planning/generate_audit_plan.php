<?php
include '../../config/database.php';

/* ======================
   GET CLIENT RISK DATA
====================== */
$stmt = $conn->query("
SELECT cr.*, c.company_name
FROM client_risk_scores cr
JOIN clients c ON c.id = cr.client_id
");

while($row = $stmt->fetch(PDO::FETCH_ASSOC)){

    $client_id = $row['client_id'];
    $score = $row['risk_score'];
    $level = $row['risk_level'];

    /* ======================
       PRIORITY RULES
    ====================== */
    if($level == 'Critical'){
        $priority = 'IMMEDIATE';
        $auditor = 'Senior Audit Partner';
    } elseif($level == 'High'){
        $priority = 'HIGH';
        $auditor = 'Audit Manager';
    } elseif($level == 'Medium'){
        $priority = 'NORMAL';
        $auditor = 'Audit Senior';
    } else {
        $priority = 'LOW';
        $auditor = 'Junior Auditor';
    }

    /* NEXT AUDIT DATE RULE */
    if($level == 'Critical'){
        $date = date('Y-m-d', strtotime('+7 days'));
    } elseif($level == 'High'){
        $date = date('Y-m-d', strtotime('+30 days'));
    } elseif($level == 'Medium'){
        $date = date('Y-m-d', strtotime('+90 days'));
    } else {
        $date = date('Y-m-d', strtotime('+180 days'));
    }

    /* CHECK EXISTING PLAN */
    $check = $conn->prepare("SELECT id FROM audit_plans WHERE client_id=?");
    $check->execute([$client_id]);

    if($check->rowCount() > 0){

        $update = $conn->prepare("
            UPDATE audit_plans
            SET risk_score=?, risk_level=?, audit_priority=?, planned_audit_date=?, auditor_name=?
            WHERE client_id=?
        ");

        $update->execute([
            $score,
            $level,
            $priority,
            $date,
            $auditor,
            $client_id
        ]);

    } else {

        $insert = $conn->prepare("
            INSERT INTO audit_plans
            (client_id, risk_score, risk_level, audit_priority, planned_audit_date, auditor_name)
            VALUES (?,?,?,?,?,?)
        ");

        $insert->execute([
            $client_id,
            $score,
            $level,
            $priority,
            $date,
            $auditor
        ]);
    }
}

echo "Audit Plan Generated Successfully";
?>