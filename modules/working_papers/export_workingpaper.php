
<?php
// ============================================================
// KG AUDIT FIRM - WORKING PAPER EXPORT
// PDF: Print-ready report / Save as PDF
// Excel: CSV download
// Word: Word-compatible document
// ============================================================

ob_start();

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/export_workingpaper_error.log');

try {
    require_once __DIR__ . '/../../includes/auth.php';
    require_audit_management();
    require_once __DIR__ . '/../../config/database.php';

    if (!isset($conn) || !($conn instanceof PDO)) {
        throw new RuntimeException('Database connection is unavailable.');
    }

    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // --------------------------------------------------------
    // Request validation
    // --------------------------------------------------------
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    $format = strtolower(trim((string)($_GET['format'] ?? 'pdf')));
    $debug = isset($_GET['debug']) && $_GET['debug'] === '1';

    $formatMap = [
        'pdf'   => 'pdf',
        'excel' => 'excel',
        'csv'   => 'excel',
        'xls'   => 'excel',
        'xlsx'  => 'excel',
        'word'  => 'word',
        'doc'   => 'word',
        'docx'  => 'word'
    ];

    $format = $formatMap[$format] ?? '';

    if (!$id || $id < 1) {
        throw new RuntimeException('Invalid working paper ID.');
    }

    if ($format === '') {
        throw new RuntimeException('Invalid export format.');
    }

    // --------------------------------------------------------
    // Load working paper
    // --------------------------------------------------------
    $sql = "
        SELECT
            wp.*,
            e.engagement_title,
            e.engagement_ref,
            e.audit_year,
            e.audit_type,
            c.client_id,
            c.company_name,
            c.tin_no,
            c.registration_no,
            c.address,
            NULLIF(TRIM(CONCAT_WS(' ', up.first_name, up.last_name)), '') AS prepared_name,
            NULLIF(TRIM(CONCAT_WS(' ', ur.first_name, ur.last_name)), '') AS reviewer_name
        FROM working_papers wp
        INNER JOIN audit_engagements e
            ON e.engagement_id = wp.engagement_id
        INNER JOIN clients c
            ON c.client_id = e.client_id
        LEFT JOIN users up
            ON up.user_id = wp.prepared_by
        LEFT JOIN users ur
            ON ur.user_id = COALESCE(wp.reviewed_by, wp.reviewer_user_id)
        WHERE wp.working_paper_id = ?
        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute([$id]);
    $paper = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$paper) {
        http_response_code(404);
        exit('Working paper not found.');
    }

    // --------------------------------------------------------
    // Load working paper items
    // --------------------------------------------------------
    $items = [];

    try {
        $stmt = $conn->prepare("
            SELECT *
            FROM working_paper_items
            WHERE working_paper_id = ?
            ORDER BY item_id
        ");
        $stmt->execute([$id]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Working paper items: ' . $e->getMessage());
    }

    // --------------------------------------------------------
    // Helpers
    // --------------------------------------------------------
    $v = function ($row, $key, $default = '') {
        return $row[$key] ?? $default;
    };

    $h = function ($value): string {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    };

    $date = function ($value): string {
        $value = trim((string)($value ?? ''));

        if ($value === '' || strpos($value, '0000-00-00') === 0) {
            return '';
        }

        $time = strtotime($value);

        return $time === false
            ? $value
            : date('d M Y', $time);
    };

    $datetime = function ($value): string {
        $value = trim((string)($value ?? ''));

        if ($value === '' || strpos($value, '0000-00-00') === 0) {
            return '';
        }

        $time = strtotime($value);

        return $time === false
            ? $value
            : date('d M Y H:i', $time);
    };

    $number = function ($value): string {
        if ($value === null || $value === '') {
            return '';
        }

        return number_format((float)$value, 2);
    };

    $currency = trim((string)$v($paper, 'currency', 'ETB'));
    if ($currency === '') {
        $currency = 'ETB';
    }

    $reference = trim((string)$v($paper, 'reference_no'));

    if ($reference === '') {
        $reference = 'WP-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
    }

    $filenameRef = preg_replace(
        '/[^A-Za-z0-9._-]+/',
        '_',
        $reference
    );

    $filename = 'HAB_Working_Paper_' . $filenameRef;

    $difference = $v($paper, 'difference_amount');

    if (
        ($difference === null || $difference === '') &&
        $v($paper, 'balance_per_books') !== null &&
        $v($paper, 'balance_per_audit') !== null
    ) {
        $difference =
            (float)$paper['balance_per_audit'] -
            (float)$paper['balance_per_books'];
    }

    $itemTotal = 0;

    foreach ($items as $item) {
        $itemTotal += (float)($item['amount'] ?? 0);
    }

    // --------------------------------------------------------
    // CSV / EXCEL EXPORT
    // --------------------------------------------------------
    if ($format === 'excel') {

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header(
            'Content-Disposition: attachment; filename="' .
            $filename . '.csv"'
        );
        header('Cache-Control: no-store, no-cache, must-revalidate');

        $output = fopen('php://output', 'w');

        // Excel UTF-8 compatibility
        fwrite($output, "\xEF\xBB\xBF");

        // Protect against spreadsheet formula injection
        $safe = function ($value) {
            $value = (string)($value ?? '');

            if (preg_match('/^[=+\-@\t\r]/', $value)) {
                return "'" . $value;
            }

            return $value;
        };

        $put = function ($row) use ($output, $safe) {
            fputcsv(
                $output,
                array_map($safe, $row),
                ',',
                '"',
                '\\'
            );
        };

        $put(['HAB AUDIT ERP - AUDIT WORKING PAPER']);
        $put(['Working Paper Reference', $reference]);
        $put(['Working Paper Title', $v($paper, 'title')]);
        $put(['Client', $v($paper, 'company_name')]);
        $put(['TIN', $v($paper, 'tin_no')]);
        $put(['Registration Number', $v($paper, 'registration_no')]);
        $put(['Engagement', $v($paper, 'engagement_title')]);
        $put(['Engagement Reference', $v($paper, 'engagement_ref')]);
        $put(['Audit Year', $v($paper, 'audit_year')]);
        $put(['Audit Type', $v($paper, 'audit_type')]);
        $put(['Status', $v($paper, 'status')]);
        $put(['Audit Area', $v($paper, 'audit_area')]);
        $put(['Account Code', $v($paper, 'account_code')]);
        $put(['Account Name', $v($paper, 'account_name')]);
        $put(['Currency', $currency]);
        $put([]);

        $put(['WORKING PAPER DETAILS']);
        foreach ([
            'Objective' => 'objective',
            'Assertions' => 'assertions',
            'Description / Scope' => 'description',
            'Audit Procedures' => 'procedures',
            'Source Documents' => 'source_documents',
            'Conclusion' => 'conclusion',
            'Conclusion Notes' => 'conclusion_notes'
        ] as $label => $field) {
            $put([$label, $v($paper, $field)]);
        }

        $put([]);
        $put(['SAMPLING AND BALANCES']);
        $put(['Population Size', $v($paper, 'population_size')]);
        $put(['Sample Size', $v($paper, 'sample_size')]);
        $put(['Balance per Books', $v($paper, 'balance_per_books')]);
        $put(['Balance per Audit', $v($paper, 'balance_per_audit')]);
        $put(['Difference', $difference]);
        $put([]);

        $put(['FINDINGS AND FOLLOW-UP ITEMS']);
        $put([
            'No.',
            'Reference',
            'Date',
            'Description',
            'Finding',
            'Recommendation',
            'Management Comment',
            'Amount',
            'Responsible Person',
            'Status',
            'Due Date',
            'Follow-up Date',
            'Evidence Reference',
            'Remarks'
        ]);

        foreach ($items as $i => $item) {
            $put([
                $i + 1,
                $v($item, 'item_reference'),
                $v($item, 'item_date'),
                $v($item, 'description'),
                $v($item, 'finding_query'),
                $v($item, 'auditor_recommendation'),
                $v($item, 'management_comment'),
                $v($item, 'amount'),
                $v($item, 'responsible_person'),
                $v($item, 'status'),
                $v($item, 'due_date'),
                $v($item, 'follow_up_date'),
                $v($item, 'evidence_reference'),
                $v($item, 'remarks')
            ]);
        }

        $put([]);
        $put(['Total Item Amount', $itemTotal, $currency]);
        $put([]);
        $put(['PREPARATION AND REVIEW']);
        $put(['Prepared By', $v($paper, 'prepared_name')]);
        $put(['Prepared Date', $v($paper, 'prepared_date')]);
        $put(['Reviewer', $v($paper, 'reviewer_name')]);
        $put(['Created', $v($paper, 'created_at')]);

        fclose($output);
        exit;
    }

    // --------------------------------------------------------
    // Build report content
    // --------------------------------------------------------
    $report = '';

    $report .= '
    <div class="letterhead">
        <h1>KG AUDIT FIRM &amp; ASSURANCE</h1>
        <p>KG AUDIT FIRM | Professional Audit Documentation</p>
        <h2>AUDIT WORKING PAPER</h2>
    </div>

    <div class="report-title">
        <h3>' . $h($v($paper, 'title')) . '</h3>
        <p>
            <strong>Reference:</strong> ' . $h($reference) . '
            &nbsp; | &nbsp;
            <strong>Date:</strong> ' . $h($date($v($paper, 'paper_date'))) . '
            &nbsp; | &nbsp;
            <strong>Status:</strong> ' . $h($v($paper, 'status', 'Draft')) . '
        </p>
    </div>';

    // Client and engagement
    $report .= '
    <h4>1. CLIENT AND ENGAGEMENT INFORMATION</h4>
    <table>
        <tr><th>Client</th><td>' . $h($v($paper, 'company_name')) . '</td>
            <th>TIN</th><td>' . $h($v($paper, 'tin_no')) . '</td></tr>
        <tr><th>Registration No.</th><td>' . $h($v($paper, 'registration_no')) . '</td>
            <th>Address</th><td>' . $h($v($paper, 'address')) . '</td></tr>
        <tr><th>Engagement</th><td>' . $h($v($paper, 'engagement_title')) . '</td>
            <th>Reference</th><td>' . $h($v($paper, 'engagement_ref')) . '</td></tr>
        <tr><th>Audit Year</th><td>' . $h($v($paper, 'audit_year')) . '</td>
            <th>Audit Type</th><td>' . $h($v($paper, 'audit_type')) . '</td></tr>
    </table>';

    // Working paper details
    $report .= '
    <h4>2. WORKING PAPER DETAILS</h4>
    <table>
        <tr><th>Audit Area</th><td>' . $h($v($paper, 'audit_area')) . '</td>
            <th>Account Code</th><td>' . $h($v($paper, 'account_code')) . '</td></tr>
        <tr><th>Account Name</th><td>' . $h($v($paper, 'account_name')) . '</td>
            <th>Account Type</th><td>' . $h($v($paper, 'account_type')) . '</td></tr>
        <tr><th>Financial Statement Caption</th><td>' . $h($v($paper, 'fs_caption')) . '</td>
            <th>Currency</th><td>' . $h($currency) . '</td></tr>
        <tr><th>Due Date</th><td>' . $h($date($v($paper, 'due_date'))) . '</td>
            <th>Risk Level</th><td>' . $h($v($paper, 'risk_level')) . '</td></tr>
    </table>';

    // Narrative sections
    $narratives = [
        'Objective' => 'objective',
        'Assertions' => 'assertions',
        'Description and Scope' => 'description',
        'Audit Procedures Performed' => 'procedures',
        'Source Documents' => 'source_documents'
    ];

    $report .= '<h4>3. AUDIT OBJECTIVES AND PROCEDURES</h4>';

    foreach ($narratives as $label => $field) {
        $value = trim((string)$v($paper, $field));

        $report .= '
        <div class="narrative">
            <strong>' . $h($label) . '</strong>
            <p>' . ($value !== '' ? nl2br($h($value)) : '<em>Not recorded</em>') . '</p>
        </div>';
    }

    // Sampling and balances
    $report .= '
    <h4>4. SAMPLING AND FINANCIAL BALANCES</h4>
    <table>
        <tr><th>Population Size</th><td>' .
            $h($v($paper, 'population_size')) .
        '</td><th>Sample Size</th><td>' .
            $h($v($paper, 'sample_size')) .
        '</td></tr>
        <tr><th>Balance per Books</th><td>' .
            $h($number($v($paper, 'balance_per_books'))) .
        '</td><th>Balance per Audit</th><td>' .
            $h($number($v($paper, 'balance_per_audit'))) .
        '</td></tr>
        <tr><th>Difference</th><td colspan="3">' .
            $h($number($difference)) . ' ' . $h($currency) .
        '</td></tr>
    </table>';

    // Conclusion
    $report .= '
    <h4>5. AUDIT CONCLUSION</h4>
    <div class="narrative">
        <strong>Conclusion</strong>
        <p>' . (
            trim((string)$v($paper, 'conclusion')) !== ''
                ? nl2br($h($v($paper, 'conclusion')))
                : '<em>Not recorded</em>'
        ) . '</p>
        <strong>Conclusion Notes</strong>
        <p>' . (
            trim((string)$v($paper, 'conclusion_notes')) !== ''
                ? nl2br($h($v($paper, 'conclusion_notes')))
                : '<em>Not recorded</em>'
        ) . '</p>
    </div>';

    // Findings
    $report .= '
    <h4>6. FINDINGS AND FOLLOW-UP ITEMS</h4>';

    if ($items) {
        $report .= '
        <table class="items">
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Reference / Date</th>
                    <th>Description, Finding and Recommendation</th>
                    <th>Amount</th>
                    <th>Responsible Person</th>
                    <th>Status / Due Date</th>
                </tr>
            </thead>
            <tbody>';

        foreach ($items as $i => $item) {
            $details = '';

            foreach ([
                'Description' => 'description',
                'Finding' => 'finding_query',
                'Auditor Recommendation' => 'auditor_recommendation',
                'Management Comment' => 'management_comment',
                'Evidence' => 'evidence_reference',
                'Remarks' => 'remarks'
            ] as $label => $field) {
                $value = trim((string)$v($item, $field));

                if ($value !== '') {
                    $details .= '<p><strong>' . $h($label) . ':</strong> ' .
                        nl2br($h($value)) . '</p>';
                }
            }

            $report .= '
            <tr>
                <td>' . ($i + 1) . '</td>
                <td>
                    ' . $h($v($item, 'item_reference')) . '<br>
                    ' . $h($date($v($item, 'item_date'))) . '
                </td>
                <td>' . ($details !== '' ? $details : '<em>Not recorded</em>') . '</td>
                <td class="amount">' . $h($number($v($item, 'amount'))) . '</td>
                <td>' . $h($v($item, 'responsible_person')) . '</td>
                <td>
                    ' . $h($v($item, 'status')) . '<br>
                    Due: ' . $h($date($v($item, 'due_date'))) . '
                </td>
            </tr>';
        }

        $report .= '
            </tbody>
        </table>
        <p class="total">
            Total item amount: ' . $h($number($itemTotal)) . ' ' . $h($currency) . '
        </p>';
    } else {
        $report .= '<p><em>No findings or follow-up items recorded.</em></p>';
    }

    // Preparation and review
    $report .= '
    <h4>7. PREPARATION AND REVIEW</h4>
    <table>
        <tr><th>Prepared By</th><td>' . $h($v($paper, 'prepared_name')) . '</td>
            <th>Prepared Date</th><td>' . $h($datetime($v($paper, 'prepared_date'))) . '</td></tr>
        <tr><th>Reviewer</th><td>' . $h($v($paper, 'reviewer_name')) . '</td>
            <th>Created</th><td>' . $h($datetime($v($paper, 'created_at'))) . '</td></tr>
    </table>

    <div class="signatures">
        <div>
            <strong>Prepared By</strong><br><br>
            Name: ' . $h($v($paper, 'prepared_name')) . '<br><br>
            Signature: ______________________<br><br>
            Date: __________________________
        </div>
        <div>
            <strong>Reviewed By</strong><br><br>
            Name: ' . $h($v($paper, 'reviewer_name')) . '<br><br>
            Signature: ______________________<br><br>
            Date: __________________________
        </div>
    </div>';

    // --------------------------------------------------------
    // Word export
    // --------------------------------------------------------
    if ($format === 'word') {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: application/msword; charset=UTF-8');
        header(
            'Content-Disposition: attachment; filename="' .
            $filename . '.doc"'
        );

        echo '<html><head><meta charset="UTF-8">
        <style>
            body{font-family:Arial,sans-serif;font-size:10pt}
            h1,h2{text-align:center}
            h4{background:#1f3b64;color:white;padding:7px}
            table{width:100%;border-collapse:collapse;margin-bottom:12px}
            th,td{border:1px solid #999;padding:6px;text-align:left;vertical-align:top}
            th{background:#eef1f4}
            .signatures{display:flex;gap:30px;margin-top:30px}
            .signatures div{width:50%}
        

            /* Print isolation: print the working paper only, never the ERP shell. */
            @media print {
                @page {
                    size: A4;
                    margin: 12mm;
                }

                html, body {
                    width: 100% !important;
                    min-height: 0 !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    background: #fff !important;
                }

                /* Hide every page element first, including injected ERP navigation. */
                body * {
                    visibility: hidden !important;
                }

                /* Reveal only this report and its contents. */
                #working-paper-report,
                #working-paper-report * {
                    visibility: visible !important;
                }

                #working-paper-report {
                    display: block !important;
                    position: absolute !important;
                    left: 0 !important;
                    top: 0 !important;
                    width: 100% !important;
                    max-width: none !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    border: 0 !important;
                    box-shadow: none !important;
                    background: #fff !important;
                }

                .toolbar,
                .no-print {
                    display: none !important;
                    visibility: hidden !important;
                }

                /* Preserve the reports own footer; only hide the application shell. */
                #working-paper-report .footer {
                    display: block !important;
                    visibility: visible !important;
                }

                h4, th {
                    print-color-adjust: exact !important;
                    -webkit-print-color-adjust: exact !important;
                }

                tr, .narrative, .signatures {
                    page-break-inside: avoid;
                    break-inside: avoid;
                }

                .letterhead {
                    page-break-after: avoid;
                    break-after: avoid;
                }

                a {
                    color: inherit !important;
                    text-decoration: none !important;
                }
            }

        </style></head><body>';

        echo $report;

        echo '<p style="text-align:center;color:#777">
        HAB AUDIT ERP | Confidential Audit Documentation |
        ' . $h($reference) . ' | Exported ' . date('d M Y H:i') . '
        </p></body></html>';
        exit;
    }

    // --------------------------------------------------------
    // PDF: print-ready HTML, following Audit Planning approach
    // --------------------------------------------------------
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= $h($filename) ?></title>

        <style>
            * { box-sizing: border-box; }

            body {
                font-family: Arial, Helvetica, sans-serif;
                font-size: 10pt;
                line-height: 1.45;
                color: #222;
                background: #f1f3f5;
                margin: 0;
                padding: 20px;
            }

            .toolbar {
                max-width: 1000px;
                margin: 0 auto 15px;
                display: flex;
                justify-content: space-between;
                gap: 10px;
                flex-wrap: wrap;
            }

            .toolbar button,
            .toolbar a {
                display: inline-block;
                padding: 9px 16px;
                border-radius: 5px;
                border: 0;
                text-decoration: none;
                cursor: pointer;
                font-size: 13px;
            }

            .print-btn {
                background: #1f3b64;
                color: white;
            }

            .back-btn {
                background: #e2e6ea;
                color: #222;
            }

            .report {
                background: white;
                max-width: 1000px;
                margin: auto;
                padding: 25px 32px;
                box-shadow: 0 2px 12px rgba(0,0,0,.08);
            }

            .letterhead {
                text-align: center;
                border-bottom: 3px solid #1f3b64;
                padding-bottom: 12px;
                margin-bottom: 15px;
            }

            .letterhead h1 {
                font-size: 20px;
                margin: 0;
                color: #1f3b64;
                letter-spacing: 1px;
            }

            .letterhead p {
                color: #666;
                margin: 4px 0 10px;
                font-size: 9pt;
            }

            .letterhead h2 {
                font-size: 15px;
                margin: 8px 0 0;
            }

            .report-title {
                margin-bottom: 16px;
            }

            .report-title h3 {
                margin-bottom: 4px;
                font-size: 15px;
            }

            .report-title p {
                color: #555;
                font-size: 9pt;
            }

            h4 {
                background: #1f3b64;
                color: white;
                padding: 7px 9px;
                margin: 18px 0 8px;
                font-size: 10pt;
                page-break-after: avoid;
            }

            table {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 12px;
                table-layout: auto;
            }

            th, td {
                border: 1px solid #b9c0c8;
                padding: 6px;
                vertical-align: top;
                overflow-wrap: anywhere;
            }

            th {
                background: #eef1f4;
                text-align: left;
                font-size: 9pt;
            }

            .narrative {
                margin: 10px 0;
                padding: 8px;
                border: 1px solid #ddd;
                page-break-inside: avoid;
            }

            .narrative p {
                margin: 5px 0 10px;
                white-space: normal;
            }

            .items {
                font-size: 8.5pt;
            }

            .items th {
                background: #eef1f4;
            }

            .items p {
                margin: 2px 0 5px;
            }

            .amount {
                text-align: right;
            }

            .total {
                text-align: right;
                font-weight: bold;
            }

            .signatures {
                display: flex;
                gap: 30px;
                margin-top: 30px;
                page-break-inside: avoid;
            }

            .signatures div {
                width: 50%;
                border-top: 1px solid #777;
                padding-top: 10px;
            }

            .footer {
                border-top: 1px solid #ccc;
                padding-top: 8px;
                margin-top: 25px;
                text-align: center;
                font-size: 8pt;
                color: #777;
            }

            /* -------------------------------------------------
               PRINT ISOLATION: ONLY THE WORKING PAPER REPORT
               ------------------------------------------------- */
            @media print {
                @page {
                    size: A4;
                    margin: 12mm;
                }

                html, body {
                    width: 100% !important;
                    min-height: 0 !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    background: #fff !important;
                }

                /* Hide every element outside the report. This also
                   catches ERP menus whose class names may differ. */
                body * {
                    visibility: hidden !important;
                }

                /* Reveal only the working paper and its contents. */
                #working-paper-report,
                #working-paper-report * {
                    visibility: visible !important;
                }

                #working-paper-report {
                    display: block !important;
                    position: absolute !important;
                    left: 0 !important;
                    top: 0 !important;
                    width: 100% !important;
                    max-width: none !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    border: 0 !important;
                    box-shadow: none !important;
                    background: #fff !important;
                }

                .toolbar,
                .no-print,
                button {
                    display: none !important;
                    visibility: hidden !important;
                }

                h4, th {
                    print-color-adjust: exact !important;
                    -webkit-print-color-adjust: exact !important;
                }

                tr, .narrative, .signatures {
                    page-break-inside: avoid;
                    break-inside: avoid;
                }

                .letterhead {
                    page-break-after: avoid;
                    break-after: avoid;
                }

                a {
                    color: inherit !important;
                    text-decoration: none !important;
                }
            }</style>
    </head>

    <body>

        <div class="toolbar no-print">
            <div>
                <button class="print-btn" onclick="window.print()">
                    Print / Save as PDF
                </button>

                <a class="back-btn"
                   href="javascript:history.back()">
                    Back
                </a>
            </div>

            <div>
                <a class="back-btn"
                   href="?format=excel&id=<?= (int)$id ?>">
                    Export Excel
                </a>

                <a class="back-btn"
                   href="?format=word&id=<?= (int)$id ?>">
                    Export Word
                </a>
            </div>
        </div>

        <main class="report" id="working-paper-report">

            <?= $report ?>

            <div class="footer">
               HAB AUDIT &amp; ASSURANCE | Confidential Audit Documentation |
                <?= $h($reference) ?> |
                Exported <?= date('d M Y H:i') ?>
            </div>

        </main>

    </body>
    </html>
    <?php
    exit;

} catch (Throwable $e) {

    error_log(
        '[HAB Working Paper Export] ' .
        $e->getMessage() . ' in ' .
        $e->getFile() . ':' . $e->getLine()
    );

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');

    if (isset($_GET['debug']) && $_GET['debug'] === '1') {
        echo "WORKING PAPER EXPORT ERROR\n\n";
        echo "Message: " . $e->getMessage() . "\n";
        echo "File: " . $e->getFile() . "\n";
        echo "Line: " . $e->getLine() . "\n";
    } else {
        echo "Working paper export failed. Add &debug=1 to the URL for diagnostics.";
    }

    exit;
}
