<?php

function generateAuditPlan($risk_level){

    if($risk_level == 'HIGH'){
        return [
            "scope" => "Full financial statement audit with extensive testing",
            "procedures" => "Substantive testing + full internal control testing",
            "hours" => 120
        ];
    }

    if($risk_level == 'MEDIUM'){
        return [
            "scope" => "Standard audit procedures with sample testing",
            "procedures" => "Mixed substantive and analytical procedures",
            "hours" => 80
        ];
    }

    return [
        "scope" => "Limited audit procedures focusing on analytics",
        "procedures" => "Analytical review only with limited sampling",
        "hours" => 40
    ];
}
?>