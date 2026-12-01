<?php

function generateAuditProgram($area, $risk){

    $program = [];

    // ======================
    // CASH & BANK
    // ======================
    if($area == 'Cash & Bank'){

        if($risk == 'HIGH'){
            $program = [
                [
                    "objective" => "Verify existence and completeness of cash balances",
                    "procedure" => "Perform surprise cash count and bank confirmations"
                ],
                [
                    "objective" => "Test bank reconciliation accuracy",
                    "procedure" => "Reconcile all bank statements with ledger monthly"
                ],
                [
                    "objective" => "Detect fraud risk in cash handling",
                    "procedure" => "Review segregation of duties and approvals"
                ]
            ];
        }

        elseif($risk == 'MEDIUM'){
            $program = [
                [
                    "objective" => "Verify cash balances",
                    "procedure" => "Sample cash count and bank reconciliation testing"
                ],
                [
                    "objective" => "Validate bank transactions",
                    "procedure" => "Test selected bank statements"
                ]
            ];
        }

        else {
            $program = [
                [
                    "objective" => "Basic cash verification",
                    "procedure" => "Analytical review of cash movements"
                ]
            ];
        }
    }

    // ======================
    // REVENUE
    // ======================
    if($area == 'Revenue'){

        if($risk == 'HIGH'){
            $program = [
                [
                    "objective" => "Test completeness of revenue",
                    "procedure" => "Trace sales invoices to ledger and bank receipts"
                ],
                [
                    "objective" => "Detect revenue manipulation",
                    "procedure" => "Cut-off testing around year end"
                ],
                [
                    "objective" => "Verify pricing accuracy",
                    "procedure" => "Recalculate sample invoices"
                ]
            ];
        }

        else {
            $program = [
                [
                    "objective" => "Verify revenue accuracy",
                    "procedure" => "Sample invoice testing"
                ]
            ];
        }
    }

    // ======================
    // INVENTORY
    // ======================
    if($area == 'Inventory'){

        $program = [
            [
                "objective" => "Verify inventory existence",
                "procedure" => "Physical stock count observation"
            ],
            [
                "objective" => "Test valuation accuracy",
                "procedure" => "Recalculate inventory costing method"
            ]
        ];
    }

    return $program;
}
?>