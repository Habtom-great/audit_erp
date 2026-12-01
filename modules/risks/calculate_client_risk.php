<?php
include '../../config/database.php';

/* ======================
   GET ALL CLIENTS
====================== */
$clients = $conn->query("SELECT id FROM clients");

while($c = $clients->fetch(PDO::FETCH_ASSOC)){

    $client_id = $c['id'];

    /* ENGAGEMENT COUNT */
    $eng = $conn->prepare("SELECT COUNT(*) FROM audit_engagements WHERE client_id=?");
    $eng->execute([$client_id]);
    $engagements = $eng->fetchColumn();

    /* OPEN FINDINGS */
    $find = $conn->prepare("
        SELECT COUNT(*) 
        FROM audit_findings f
        JOIN audit_engagements e ON e.id = f.engagement_id
        WHERE e.client_id=? AND f.status='Open'
    ");
    $find->execute([$client_id]);
    $open_findings = $find->fetchColumn();

    /* CRITICAL RISKS */
    $risk = $conn->prepare("
        SELECT COUNT(*) 
        FROM audit_risks r
        JOIN audit_engagements e ON e.id = r.engagement_id
        WHERE e.client_id=? AND r.risk_level='Critical'
    ");
    $risk->execute([$client_id]);
    $critical_risks = $risk->fetchColumn();

    /* ======================
       SCORE CALCULATION
    ====================== */
    $score =
        ($engagements * 5) +
        ($open_findings * 10) +
        ($critical_risks * 20);

    /* RISK LEVEL */
    if($score >= 80){
        $level = "Critical";
    } elseif($score >= 50){
        $level = "High";
    } elseif($score >= 20){
        $level = "Medium";
    } else {
        $level = "Low";
    }

    /* SAVE / UPDATE */
    $check = $conn->prepare("SELECT id FROM client_risk_scores WHERE client_id=?");
    $check->execute([$client_id]);

    if($check->rowCount() > 0){

        $update = $conn->prepare("
            UPDATE client_risk_scores
            SET total_engagements=?, open_findings=?, critical_risks=?, risk_score=?, risk_level=?, calculated_at=NOW()
            WHERE client_id=?
        ");

        $update->execute([
            $engagements,
            $open_findings,
            $critical_risks,
            $score,
            $level,
            $client_id
        ]);

    } else {

        $insert = $conn->prepare("
            INSERT INTO client_risk_scores
            (client_id, total_engagements, open_findings, critical_risks, risk_score, risk_level)
            VALUES (?,?,?,?,?,?)
        ");

        $insert->execute([
            $client_id,
            $engagements,
            $open_findings,
            $critical_risks,
            $score,
            $level
        ]);
    }
}

echo "Client Risk Scores Updated Successfully";
?>