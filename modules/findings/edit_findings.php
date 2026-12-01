<?php
// ============================================================================
// 1. INIT & SECURITY
// Error reporting, session, auth check, and PDO exception mode.
// ============================================================================
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
ini_set('log_errors', '1');

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

require_login();
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);


// ============================================================================
// 2. INPUTS & FIELD LIST
// Query params, page state, and audit_findings column list.
// ============================================================================
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$downloadMode = $_GET['download'] ?? ''; // 'a4_html', 'pdf_print', or 'excel'
$error = '';
$success = '';
$finding = null;

$fields = [
    'engagement_id', 'finding_title', 'finding_description', 'criteria',
    'cause', 'effect', 'recommendation', 'severity', 'status',
    'account_id', 'account_name', 'audit_area', 'audit_period',
    'working_paper_ref', 'audit_objectives', 'audit_procedures',
    'evidence_reference', 'financial_impact', 'management_response',
    'responsible_person', 'target_completion_date', 'follow_up_results',
    'remarks', 'prepared_by', 'reviewed_by', 'review_comments',
    'prepared_date', 'reviewed_date'
];

if (!$id) {
    $error = 'Invalid finding reference.';
}


// ============================================================================
// 3. DATA LOAD & EXPORTS
// Fetches finding + lookup lists; serves A4 HTML, PDF print, or Excel CSV.
// ============================================================================
$engagements = [];
$clients = [];
$staffList = [];

function build_a4_finding_report_html(array $f, int $findingId, bool $autoPrint = false): string {
    $h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    $val = function ($key, $fallback = '—') use ($f, $h) {
        $raw = trim((string)($f[$key] ?? ''));
        return $raw !== '' ? nl2br($h($raw)) : '<span class="muted">' . $h($fallback) . '</span>';
    };
    $fmtDate = function ($key) use ($f, $h) {
        $raw = trim((string)($f[$key] ?? ''));
        if ($raw === '') {
            return '<span class="muted">—</span>';
        }
        $ts = strtotime($raw);
        return $ts ? $h(date('d M Y', $ts)) : $h($raw);
    };

    $storedCode = trim((string)($f['finding_code'] ?? ''));
    $findingCode = $storedCode !== '' ? $storedCode : sprintf('FND-%s-%05d', date('Y'), $findingId);

    $firmName = trim((string)($f['audit_firm'] ?? $f['firm_name'] ?? 'AG Audit Firm'));
    $clientName = trim((string)($f['company_name'] ?? ''));
    $engTitle = trim((string)($f['engagement_title'] ?? ''));
    $engYear = trim((string)($f['audit_year'] ?? ''));
    $engDisplay = ($f['engagement_id'] ?? '') !== ''
        ? 'ENG-' . (int)$f['engagement_id'] . ($engTitle !== '' ? ' — ' . $engTitle : '') . ($engYear !== '' ? ' (' . $engYear . ')' : '')
        : '—';

    $autoPrintScript = $autoPrint
        ? "<script>window.addEventListener('load', function(){ setTimeout(function(){ window.print(); }, 250); });</script>"
        : '';

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Audit Finding #{$findingId} ({$h($findingCode)}) - {$h($firmName)}</title>
<style>
  @page {
    size: A4 portrait;
    margin: 12mm 12mm 14mm 12mm;
  }
  * {
    box-sizing: border-box;
  }
  body {
    margin: 0;
    padding: 16px;
    background: #eef2f6;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
    font-size: 10.5pt;
    line-height: 1.45;
    color: #0f172a;
  }
  .a4-toolbar {
    width: 210mm;
    max-width: 100%;
    margin: 0 auto 12px auto;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
  }
  .a4-btn {
    display: inline-block;
    padding: 7px 14px;
    border-radius: 6px;
    background: #0f172a;
    color: #ffffff;
    text-decoration: none;
    font-size: 9.5pt;
    font-weight: 600;
    border: 0;
    cursor: pointer;
  }
  .a4-btn.secondary {
    background: #ffffff;
    color: #0f172a;
    border: 1px solid #cbd5e1;
  }
  .a4-sheet {
    width: 210mm;
    min-height: 297mm;
    margin: 0 auto;
    background: #ffffff;
    padding: 14mm 14mm 16mm 14mm;
    box-shadow: 0 8px 28px rgba(15, 23, 42, 0.12);
    border-radius: 4px;
  }
  .doc-header {
    border-bottom: 2px solid #0f172a;
    padding-bottom: 10px;
    margin-bottom: 14px;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
  }
  .doc-firm {
    margin: 0 0 2px 0;
    font-size: 10.5pt;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #334155;
  }
  .doc-title {
    margin: 0;
    font-size: 16pt;
    font-weight: 800;
    letter-spacing: -0.01em;
  }
  .doc-id-box {
    text-align: right;
    background: #f8fafc;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    padding: 6px 10px;
    font-size: 9pt;
    white-space: nowrap;
  }
  .section-block {
    margin-bottom: 14px;
    break-inside: avoid;
  }
  .section-heading {
    background: #0f172a;
    color: #ffffff;
    font-size: 10.5pt;
    font-weight: 700;
    padding: 5px 10px;
    border-radius: 4px 4px 0 0;
    text-transform: uppercase;
    letter-spacing: 0.03em;
  }
  table.meta-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 9.5pt;
  }
  table.meta-table th,
  table.meta-table td {
    border: 1px solid #cbd5e1;
    padding: 6px 8px;
    vertical-align: top;
    text-align: left;
  }
  table.meta-table th {
    width: 22%;
    background: #f8fafc;
    color: #334155;
    font-weight: 700;
  }
  table.meta-table td {
    width: 28%;
  }
  .narrative-card {
    border: 1px solid #cbd5e1;
    border-top: 0;
    padding: 8px 10px;
  }
  .narrative-item {
    margin-bottom: 10px;
    padding-bottom: 8px;
    border-bottom: 1px dashed #e2e8f0;
    break-inside: avoid;
  }
  .narrative-item:last-child {
    margin-bottom: 0;
    padding-bottom: 0;
    border-bottom: 0;
  }
  .narrative-label {
    font-weight: 700;
    font-size: 9.5pt;
    color: #0f172a;
    margin-bottom: 3px;
  }
  .narrative-body {
    font-size: 9.5pt;
    color: #1e293b;
  }
  .sig-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
    border: 1px solid #cbd5e1;
    border-top: 0;
    padding: 10px;
  }
  .sig-box {
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    padding: 8px 10px;
    background: #fcfcfd;
    break-inside: avoid;
  }
  .sig-role {
    font-size: 8.5pt;
    font-weight: 700;
    text-transform: uppercase;
    color: #475569;
    letter-spacing: 0.03em;
    margin-bottom: 3px;
  }
  .sig-person {
    font-size: 9.5pt;
    font-weight: 700;
    color: #0f172a;
    margin-bottom: 2px;
  }
  .sig-date {
    font-size: 8.5pt;
    color: #475569;
    margin-bottom: 16px;
  }
  .sig-line {
    border-top: 1px solid #334155;
    padding-top: 3px;
    font-size: 8pt;
    color: #64748b;
  }
  .muted {
    color: #94a3b8;
  }
  @media print {
    body {
      background: #ffffff;
      padding: 0;
    }
    .no-print,
    .a4-toolbar {
      display: none !important;
    }
    .a4-sheet {
      width: 100%;
      min-height: auto;
      margin: 0;
      padding: 0;
      box-shadow: none;
      border-radius: 0;
    }
  }
</style>
</head>
<body>
  <div class="a4-toolbar no-print">
    <button type="button" class="a4-btn" onclick="window.print()">Save as PDF / Print A4</button>
    <a href="edit_findings.php?id={$findingId}" class="a4-btn secondary">Back to Edit Finding #{$findingId}</a>
  </div>

  <div class="a4-sheet">
    <div class="doc-header">
      <div>
        <p class="doc-firm">{$h($firmName)}</p>
        <h1 class="doc-title">Audit Finding Report</h1>
      </div>
      <div class="doc-id-box">
        <div><strong>Ref Code:</strong> {$h($findingCode)}</div>
        <div><strong>Finding ID:</strong> #{$findingId}</div>
        <div><strong>Status:</strong> {$h($f['status'] ?? 'N/A')}</div>
        <div><strong>Severity:</strong> {$h($f['severity'] ?? 'N/A')}</div>
      </div>
    </div>

    <!-- 1. BASIC INFO -->
    <div class="section-block">
      <div class="section-heading">1. Basic Finding Information</div>
      <table class="meta-table">
        <tr>
          <th>Audit Firm</th>
          <td>{$h($firmName)}</td>
          <th>Client Name</th>
          <td>{$h($clientName !== '' ? $clientName : '—')}</td>
        </tr>
        <tr>
          <th>Finding Ref Code</th>
          <td><strong>{$h($findingCode)}</strong></td>
          <th>Finding ID</th>
          <td>#{$findingId}</td>
        </tr>
        <tr>
          <th>Engagement</th>
          <td colspan="3">{$h($engDisplay)}</td>
        </tr>
        <tr>
          <th>Finding Title</th>
          <td colspan="3"><strong>{$val('finding_title')}</strong></td>
        </tr>
        <tr>
          <th>Audit Area</th>
          <td>{$val('audit_area')}</td>
          <th>Audit Period</th>
          <td>{$val('audit_period')}</td>
        </tr>
        <tr>
          <th>Working Paper Ref</th>
          <td>{$val('working_paper_ref')}</td>
          <th>Financial Impact</th>
          <td>{$val('financial_impact')}</td>
        </tr>
      </table>
    </div>

    <!-- 2. ANALYSIS & EVIDENCE -->
    <div class="section-block">
      <div class="section-heading">2. Audit Analysis and Evidence</div>
      <div class="narrative-card">
        <div class="narrative-item">
          <div class="narrative-label">Condition / Observation</div>
          <div class="narrative-body">{$val('finding_description')}</div>
        </div>
        <div class="narrative-item">
          <div class="narrative-label">Criteria / Audit Standard</div>
          <div class="narrative-body">{$val('criteria')}</div>
        </div>
        <div class="narrative-item">
          <div class="narrative-label">Cause</div>
          <div class="narrative-body">{$val('cause')}</div>
        </div>
        <div class="narrative-item">
          <div class="narrative-label">Effect / Risk</div>
          <div class="narrative-body">{$val('effect')}</div>
        </div>
        <div class="narrative-item">
          <div class="narrative-label">Audit Objectives</div>
          <div class="narrative-body">{$val('audit_objectives')}</div>
        </div>
        <div class="narrative-item">
          <div class="narrative-label">Audit Procedures</div>
          <div class="narrative-body">{$val('audit_procedures')}</div>
        </div>
        <div class="narrative-item">
          <div class="narrative-label">Evidence Reference</div>
          <div class="narrative-body">{$val('evidence_reference')}</div>
        </div>
      </div>
    </div>

    <!-- 3. ACTION & FOLLOW-UP -->
    <div class="section-block">
      <div class="section-heading">3. Recommendation and Follow-up</div>
      <table class="meta-table">
        <tr>
          <th>Responsible Person</th>
          <td>{$val('responsible_person')}</td>
          <th>Target Completion</th>
          <td>{$fmtDate('target_completion_date')}</td>
        </tr>
        <tr>
          <th>Account ID</th>
          <td>{$val('account_id')}</td>
          <th>Account Name</th>
          <td>{$val('account_name')}</td>
        </tr>
      </table>
      <div class="narrative-card">
        <div class="narrative-item">
          <div class="narrative-label">Auditor's Recommendation</div>
          <div class="narrative-body">{$val('recommendation')}</div>
        </div>
        <div class="narrative-item">
          <div class="narrative-label">Management Response</div>
          <div class="narrative-body">{$val('management_response')}</div>
        </div>
        <div class="narrative-item">
          <div class="narrative-label">Follow-up Results</div>
          <div class="narrative-body">{$val('follow_up_results')}</div>
        </div>
        <div class="narrative-item">
          <div class="narrative-label">Remarks</div>
          <div class="narrative-body">{$val('remarks')}</div>
        </div>
      </div>
    </div>

    <!-- 4. PREP & REVIEW -->
    <div class="section-block">
      <div class="section-heading">4. Preparation and Review</div>
      <table class="meta-table">
        <tr>
          <th>Prepared By</th>
          <td>{$val('prepared_by')}</td>
          <th>Prepared Date</th>
          <td>{$fmtDate('prepared_date')}</td>
        </tr>
        <tr>
          <th>Reviewed By</th>
          <td>{$val('reviewed_by')}</td>
          <th>Reviewed Date</th>
          <td>{$fmtDate('reviewed_date')}</td>
        </tr>
      </table>
      <div class="narrative-card">
        <div class="narrative-item">
          <div class="narrative-label">Review Comments</div>
          <div class="narrative-body">{$val('review_comments')}</div>
        </div>
      </div>
    </div>

    <!-- 5. SIGNATURES -->
    <div class="section-block">
      <div class="section-heading">5. Signatures and Sign-Off</div>
      <div class="sig-grid">
        <div class="sig-box">
          <div class="sig-role">Prepared By (Auditor)</div>
          <div class="sig-person">{$val('prepared_by')}</div>
          <div class="sig-date">Date: {$fmtDate('prepared_date')}</div>
          <div class="sig-line">Signature</div>
        </div>
        <div class="sig-box">
          <div class="sig-role">Reviewed By (Reviewer / Manager)</div>
          <div class="sig-person">{$val('reviewed_by')}</div>
          <div class="sig-date">Date: {$fmtDate('reviewed_date')}</div>
          <div class="sig-line">Signature</div>
        </div>
        <div class="sig-box">
          <div class="sig-role">Acknowledged By (Management / Responsible)</div>
          <div class="sig-person">{$val('responsible_person')}</div>
          <div class="sig-date">Target Date: {$fmtDate('target_completion_date')}</div>
          <div class="sig-line">Signature</div>
        </div>
        <div class="sig-box">
          <div class="sig-role">Engagement Partner / Final Sign-Off</div>
          <div class="sig-person"><span class="muted">Authorized Signatory</span></div>
          <div class="sig-date">Date: <span class="muted">____ / ____ / ______</span></div>
          <div class="sig-line">Signature</div>
        </div>
      </div>
    </div>
  </div>
  {$autoPrintScript}
</body>
</html>
HTML;
}

try {
    if ($id) {
        try {
            $stmt = $conn->prepare("
                SELECT
                    f.*,
                    e.client_id,
                    e.engagement_title,
                    e.audit_year,
                    c.company_name
                FROM audit_findings f
                LEFT JOIN audit_engagements e
                    ON f.engagement_id = e.engagement_id
                LEFT JOIN clients c
                    ON e.client_id = c.client_id
                WHERE f.finding_id = ?
            ");
            $stmt->execute([(int)$id]);
            $finding = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('HAB Audit ERP - Edit Finding Fetch Error: ' . $e->getMessage());
            $error = 'Unable to load the finding record.';
        }

        if (!$finding && $error === '') {
            $error = 'Audit finding not found.';
        } elseif ($finding && $downloadMode === 'a4_html') {
            $filename = 'finding_' . (int)$id . '_A4_report.html';
            $htmlContent = build_a4_finding_report_html($finding, (int)$id, false);

            header('Content-Type: text/html; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($htmlContent));
            header('Pragma: no-cache');
            header('Expires: 0');

            echo $htmlContent;
            exit;
        } elseif ($finding && $downloadMode === 'pdf_print') {
            header('Content-Type: text/html; charset=UTF-8');
            echo build_a4_finding_report_html($finding, (int)$id, true);
            exit;
        } elseif ($finding && $downloadMode === 'excel') {
            $filename = 'finding_' . (int)$id . '_excel_' . date('Ymd') . '.csv';
            $storedCode = trim((string)($finding['finding_code'] ?? ''));
            $findingCode = $storedCode !== '' ? $storedCode : sprintf('FND-%s-%05d', date('Y'), (int)$id);

            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Pragma: no-cache');
            header('Expires: 0');

            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, ['Section', 'Field Name', 'Value']);
            fputcsv($out, ['1. Basic Finding Information', 'finding_code', $findingCode]);

            $sectionMap = [
                '1. Basic Finding Information' => [
                    'engagement_id', 'finding_title', 'audit_area', 'audit_period',
                    'working_paper_ref', 'severity', 'status', 'financial_impact'
                ],
                '2. Audit Analysis and Evidence' => [
                    'finding_description', 'criteria', 'cause', 'effect',
                    'audit_objectives', 'audit_procedures', 'evidence_reference'
                ],
                '3. Recommendation and Follow-up' => [
                    'recommendation', 'management_response', 'responsible_person',
                    'target_completion_date', 'account_id', 'account_name',
                    'follow_up_results', 'remarks'
                ],
                '4. Preparation and Review' => [
                    'prepared_by', 'prepared_date', 'reviewed_by',
                    'reviewed_date', 'review_comments'
                ]
            ];

            foreach ($sectionMap as $sectionTitle => $sectionFields) {
                foreach ($sectionFields as $field) {
                    fputcsv($out, [$sectionTitle, $field, (string)($finding[$field] ?? '')]);
                }
            }

            fclose($out);
            exit;
        }
    }

    $clients = $conn->query("
        SELECT client_id, company_name
        FROM clients
        ORDER BY company_name ASC, client_id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $engagements = $conn->query("
        SELECT
            e.engagement_id,
            e.client_id,
            e.engagement_title,
            e.audit_year,
            c.company_name
        FROM audit_engagements e
        LEFT JOIN clients c
            ON e.client_id = c.client_id
        ORDER BY e.engagement_id DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

    try {
        $staffRows = $conn->query("
            SELECT user_id, first_name, last_name, email
            FROM users
            WHERE status IS NULL OR LOWER(status) IN ('active', '1', 'enabled')
            ORDER BY first_name ASC, last_name ASC, user_id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $staffRows = $conn->query("
            SELECT user_id, first_name, last_name, email
            FROM users
            ORDER BY first_name ASC, last_name ASC, user_id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    foreach ($staffRows as $user) {
        $fullName = trim((string)($user['first_name'] ?? '') . ' ' . (string)($user['last_name'] ?? ''));
        $displayName = $fullName !== '' ? $fullName : (string)($user['email'] ?? ('User #' . $user['user_id']));
        $staffList[] = [
            'user_id' => (int)$user['user_id'],
            'name' => $displayName,
            'email' => (string)($user['email'] ?? '')
        ];
    }
} catch (PDOException $e) {
    error_log('HAB Audit ERP - Edit Finding Load Error: ' . $e->getMessage());
    if ($error === '') {
        $error = 'Database load failed. Please check your connection and tables.';
    }
}


// ============================================================================
// 4. POST UPDATE & DELETE HANDLER
// CSRF check, finding update, and guarded finding deletion.
// ============================================================================
if ($id && $finding && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (
        empty($_POST['csrf_token']) ||
        empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = 'Invalid security token. Please refresh the page and try again.';
    } elseif (($_POST['form_action'] ?? '') === 'delete_finding') {
        $clientRedirectId = filter_input(INPUT_POST, 'client_id', FILTER_VALIDATE_INT)
            ?: (int)($finding['client_id'] ?? 0);

        $isReviewedOrResolved = (
            !empty(trim((string)($finding['reviewed_by'] ?? ''))) ||
            (($finding['status'] ?? '') === 'Resolved')
        );
        $overrideConfirmed = !empty($_POST['confirm_reviewed_delete']);

        if ($isReviewedOrResolved && !$overrideConfirmed) {
            $error = 'This finding has a reviewer sign-off or is marked Resolved. Check the confirmation box below to authorize deletion.';
        } else {
            try {
                $delStmt = $conn->prepare("
                    DELETE FROM audit_findings
                    WHERE finding_id = ?
                ");
                $delStmt->execute([(int)$id]);

                $redirectUrl = $clientRedirectId > 0
                    ? 'findings.php?client_id=' . $clientRedirectId . '&deleted=1&id=' . (int)$id
                    : 'findings.php?deleted=1&id=' . (int)$id;

                header('Location: ' . $redirectUrl);
                exit;
            } catch (PDOException $e) {
                error_log('HAB Audit ERP - Finding Delete Error: ' . $e->getMessage());
                $error = 'Unable to delete the finding. Please check related records or database permissions.';
            }
        }
    } else {
        $data = [];
        foreach ($fields as $field) {
            $value = trim((string)($_POST[$field] ?? ''));
            $data[$field] = ($value === '') ? null : $value;
        }

        $allowedSeverity = ['Critical', 'High', 'Medium', 'Low'];
        $allowedStatus = ['Open', 'In Progress', 'Resolved'];

        if (empty($data['engagement_id']) || !filter_var($data['engagement_id'], FILTER_VALIDATE_INT)) {
            $error = 'Please select a valid engagement.';
        } elseif (empty($data['finding_title'])) {
            $error = 'Finding title is required.';
        } elseif (!in_array($data['severity'], $allowedSeverity, true)) {
            $error = 'Please select a valid severity.';
        } elseif (!in_array($data['status'], $allowedStatus, true)) {
            $error = 'Please select a valid status.';
        } else {
            try {
                $check = $conn->prepare("
                    SELECT engagement_id
                    FROM audit_engagements
                    WHERE engagement_id = ?
                ");
                $check->execute([(int)$data['engagement_id']]);

                if (!$check->fetchColumn()) {
                    $error = 'The selected engagement does not exist.';
                } else {
                    $setClause = implode(
                        ', ',
                        array_map(fn($field) => "$field = ?", $fields)
                    );

                    $values = array_map(fn($field) => $data[$field], $fields);
                    $values[] = (int)$id;

                    $sql = "
                        UPDATE audit_findings
                        SET $setClause
                        WHERE finding_id = ?
                    ";

                    $stmt = $conn->prepare($sql);
                    $stmt->execute($values);

                    header("Location: findings.php?updated=1&id=" . (int)$id);
                    exit;
                }
            } catch (PDOException $e) {
                error_log('HAB Audit ERP - Finding Update Error: ' . $e->getMessage());
                $error = 'Unable to update the finding. Please check the database.';
            }
        }
    }
}


// ============================================================================
// 5. CSRF & ESCAPE HELPERS
// Session CSRF token, reference code formatting, and safe HTML output.
// ============================================================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function edit_finding_h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function edit_value($field, $finding) {
    return edit_finding_h($_POST[$field] ?? $finding[$field] ?? '');
}

$storedCode = trim((string)($finding['finding_code'] ?? ''));
$findingCodeDisplay = $finding
    ? ($storedCode !== '' ? $storedCode : sprintf('FND-%s-%05d', date('Y'), (int)$id))
    : '';

$selectedEngagementId = (string)($_POST['engagement_id'] ?? $finding['engagement_id'] ?? '');
$selectedClientId = (string)($_POST['client_id'] ?? $finding['client_id'] ?? '');

if ($selectedClientId === '' && $selectedEngagementId !== '') {
    foreach ($engagements as $eng) {
        if ((string)$eng['engagement_id'] === $selectedEngagementId && !empty($eng['client_id'])) {
            $selectedClientId = (string)$eng['client_id'];
            break;
        }
    }
}


// ============================================================================
// 6. HEADER & A4 PRINT CSS
// Shared header include plus screen and @page A4 print styles.
// ============================================================================
include __DIR__ . '/../../includes/header-1.php';
?>

<style>
body {
    background-color: #f4f6f9;
}

.edit-finding {
    font-size: 11px;
    padding-top: 16px;
    padding-bottom: 32px;
}

.edit-finding .page-banner {
    background: linear-gradient(135deg, #ffffff 0%, #f8faff 100%);
    border: 1px solid #e9edf5;
    border-radius: 12px;
    padding: 14px 18px;
    box-shadow: 0 3px 12px rgba(15, 23, 42, 0.04);
}

.edit-finding h2 {
    font-size: 19px;
    font-weight: 700;
    color: #0f172a;
}

.edit-finding h5 {
    font-size: 13px;
    font-weight: 700;
}

.edit-finding .card {
    border: 1px solid #e9edf5;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(15, 23, 42, 0.04);
    overflow: hidden;
}

.edit-finding .card-header {
    padding: 9px 14px;
}

.edit-finding .card-body {
    padding: 12px 14px;
}

.edit-finding label {
    font-weight: 600;
    margin-bottom: 3px;
    color: #1e293b;
}

.edit-finding .form-control,
.edit-finding .form-select {
    font-size: 11px;
    padding: 5px 8px;
    border-radius: 8px;
}

.edit-finding textarea {
    min-height: 70px;
}

.edit-finding .btn {
    font-size: 11px;
    padding: 5px 11px;
    border-radius: 8px;
    font-weight: 600;
}

@page {
    size: A4 portrait;
    margin: 12mm;
}

@media print {
    body {
        background: #ffffff !important;
    }
    .no-print,
    nav,
    aside,
    .sidebar {
        display: none !important;
    }
    .edit-finding {
        font-size: 10.5pt !important;
        padding: 0 !important;
    }
    .edit-finding .card {
        box-shadow: none !important;
        border: 1px solid #cbd5e1 !important;
        break-inside: avoid;
    }
}
</style>

<!-- ========================================================================
     7. TOP BANNER & ACTIONS
     Single export bar (Print, PDF, Excel, A4 Sheet) + navigation.
     ======================================================================== -->
<div class="container-fluid edit-finding">
    <div class="row justify-content-center">
        <div class="col-12 col-xxl-11 mx-auto">

            <div class="page-banner d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <div>
                    <h2 class="mb-1">
                        Edit Audit Finding<?= $finding ? ' #' . (int)$id : '' ?>
                        <?php if ($finding): ?>
                            <span class="badge bg-dark fs-6 align-middle ms-1"><?= edit_finding_h($findingCodeDisplay) ?></span>
                        <?php endif; ?>
                    </h2>
                    <p class="text-muted mb-0">
                        Edit finding details and export as A4 PDF, Excel, or A4 sheet.
                    </p>
                </div>

                <div class="d-flex flex-wrap gap-2 no-print">
                    <?php if ($finding): ?>
                        <button type="button" onclick="window.print()" class="btn btn-outline-dark">
                            <i class="bi bi-printer"></i> Print A4
                        </button>
                        <a href="edit_findings.php?id=<?= (int)$id ?>&download=pdf_print" target="_blank" class="btn btn-outline-danger">
                            <i class="bi bi-file-earmark-pdf"></i> Download PDF (A4)
                        </a>
                        <a href="edit_findings.php?id=<?= (int)$id ?>&download=excel" class="btn btn-outline-primary">
                            <i class="bi bi-file-earmark-excel"></i> Download Excel
                        </a>
                        <a href="edit_findings.php?id=<?= (int)$id ?>&download=a4_html" class="btn btn-outline-success">
                            <i class="bi bi-download"></i> Download A4 Sheet
                        </a>
                        <a href="findings.php?client_id=<?= (int)($finding['client_id'] ?? 0) ?>" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left"></i> Client Findings
                        </a>
                    <?php else: ?>
                        <a href="findings.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left"></i> Findings Register
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger py-2 rounded-3"><?= edit_finding_h($error) ?></div>
            <?php endif; ?>

            <?php if ($finding): ?>
                <form method="POST" action="edit_findings.php?id=<?= (int)$id ?>" id="editFindingForm">
                    <input type="hidden" name="csrf_token" value="<?= edit_finding_h($_SESSION['csrf_token']) ?>">

                    <!-- ========================================================
                         8. BASIC FINDING INFORMATION
                         Client, engagement, title, scope, severity, status, impact.
                         ======================================================== -->
                    <div class="card mb-3">
                        <div class="card-header bg-dark text-white">
                            <h5 class="mb-0">1. Basic Finding Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-2">

                                <div class="col-md-6">
                                    <label for="clientSelect">Registered Client Name</label>
                                    <select id="clientSelect" name="client_id" class="form-select">
                                        <option value="">All Registered Clients</option>
                                        <?php foreach ($clients as $client): ?>
                                            <option value="<?= (int)$client['client_id'] ?>"
                                                <?= $selectedClientId === (string)$client['client_id'] ? 'selected' : '' ?>>
                                                <?= edit_finding_h($client['company_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-6">
                                    <label for="engagementSelect">Engagement ID / Client Name <span class="text-danger">*</span></label>
                                    <select id="engagementSelect" name="engagement_id" class="form-select" required>
                                        <option value="">Select Engagement</option>
                                        <?php foreach ($engagements as $engagement): ?>
                                            <?php
                                            $clientLabel = !empty($engagement['company_name'])
                                                ? $engagement['company_name']
                                                : 'Unassigned Client';
                                            ?>
                                            <option
                                                value="<?= (int)$engagement['engagement_id'] ?>"
                                                data-client-id="<?= (int)($engagement['client_id'] ?? 0) ?>"
                                                <?= $selectedEngagementId === (string)$engagement['engagement_id'] ? 'selected' : '' ?>
                                            >
                                                ENG-<?= (int)$engagement['engagement_id'] ?> —
                                                <?= edit_finding_h($clientLabel) ?> —
                                                <?= edit_finding_h($engagement['engagement_title']) ?>
                                                <?php if (!empty($engagement['audit_year'])): ?>
                                                    (<?= edit_finding_h($engagement['audit_year']) ?>)
                                                <?php endif; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-12">
                                    <label>Finding Title <span class="text-danger">*</span></label>
                                    <input type="text" name="finding_title" class="form-control"
                                           maxlength="200" required value="<?= edit_value('finding_title', $finding) ?>">
                                </div>

                                <div class="col-md-4">
                                    <label>Audit Area</label>
                                    <input type="text" name="audit_area" class="form-control" value="<?= edit_value('audit_area', $finding) ?>">
                                </div>

                                <div class="col-md-4">
                                    <label>Audit Period</label>
                                    <input type="text" name="audit_period" class="form-control" value="<?= edit_value('audit_period', $finding) ?>">
                                </div>

                                <div class="col-md-4">
                                    <label>Working Paper Reference</label>
                                    <input type="text" name="working_paper_ref" class="form-control" value="<?= edit_value('working_paper_ref', $finding) ?>">
                                </div>

                                <div class="col-md-4">
                                    <label>Severity <span class="text-danger">*</span></label>
                                    <select name="severity" class="form-select" required>
                                        <?php foreach (['Critical', 'High', 'Medium', 'Low'] as $option): ?>
                                            <option value="<?= $option ?>" <?= edit_value('severity', $finding) === $option ? 'selected' : '' ?>>
                                                <?= $option ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label>Status <span class="text-danger">*</span></label>
                                    <select name="status" class="form-select" required>
                                        <?php foreach (['Open', 'In Progress', 'Resolved'] as $option): ?>
                                            <option value="<?= $option ?>" <?= edit_value('status', $finding) === $option ? 'selected' : '' ?>>
                                                <?= $option ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label>Financial Impact</label>
                                    <input type="text" name="financial_impact" class="form-control" value="<?= edit_value('financial_impact', $finding) ?>">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ========================================================
                         9. AUDIT ANALYSIS & EVIDENCE
                         Condition, criteria, cause, effect, procedures, evidence.
                         ======================================================== -->
                    <div class="card mb-3">
                        <div class="card-header bg-dark text-white">
                            <h5 class="mb-0">2. Audit Analysis and Evidence</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-2">
                                <?php
                                $analysis = [
                                    'finding_description' => 'Condition / Observation',
                                    'criteria' => 'Criteria / Audit Standard',
                                    'cause' => 'Cause',
                                    'effect' => 'Effect / Risk',
                                    'audit_objectives' => 'Audit Objectives',
                                    'audit_procedures' => 'Audit Procedures',
                                    'evidence_reference' => 'Evidence Reference'
                                ];
                                foreach ($analysis as $field => $label):
                                ?>
                                    <div class="col-md-6">
                                        <label><?= $label ?></label>
                                        <textarea name="<?= $field ?>" class="form-control"><?= edit_value($field, $finding) ?></textarea>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- ========================================================
                         10. RECOMMENDATION & FOLLOW-UP
                         Recommendation, response, owner, due date, follow-up.
                         ======================================================== -->
                    <div class="card mb-3">
                        <div class="card-header bg-dark text-white">
                            <h5 class="mb-0">3. Recommendation and Follow-up</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label>Auditor's Recommendation</label>
                                    <textarea name="recommendation" class="form-control"><?= edit_value('recommendation', $finding) ?></textarea>
                                </div>
                                <div class="col-md-6">
                                    <label>Management Response</label>
                                    <textarea name="management_response" class="form-control"><?= edit_value('management_response', $finding) ?></textarea>
                                </div>
                                <div class="col-md-4">
                                    <label>Responsible Person</label>
                                    <input type="text" name="responsible_person" class="form-control" value="<?= edit_value('responsible_person', $finding) ?>">
                                </div>
                                <div class="col-md-4">
                                    <label>Target Completion Date</label>
                                    <input type="date" name="target_completion_date" class="form-control" value="<?= edit_value('target_completion_date', $finding) ?>">
                                </div>
                                <div class="col-md-4">
                                    <label>Account ID</label>
                                    <input type="text" name="account_id" class="form-control" value="<?= edit_value('account_id', $finding) ?>">
                                </div>
                                <div class="col-md-6">
                                    <label>Account Name</label>
                                    <input type="text" name="account_name" class="form-control" value="<?= edit_value('account_name', $finding) ?>">
                                </div>
                                <div class="col-md-6">
                                    <label>Follow-up Results</label>
                                    <textarea name="follow_up_results" class="form-control"><?= edit_value('follow_up_results', $finding) ?></textarea>
                                </div>
                                <div class="col-12">
                                    <label>Remarks</label>
                                    <textarea name="remarks" class="form-control"><?= edit_value('remarks', $finding) ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ========================================================
                         11. PREPARATION & REVIEW
                         Preparer, reviewer, dates, and review comments.
                         ======================================================== -->
                    <div class="card mb-3">
                        <div class="card-header bg-dark text-white">
                            <h5 class="mb-0">4. Preparation and Review</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-2">
                                <?php
                                $currentPreparedBy = $_POST['prepared_by'] ?? ($finding['prepared_by'] ?? '');
                                $currentReviewedBy = $_POST['reviewed_by'] ?? ($finding['reviewed_by'] ?? '');
                                $knownStaffNames = array_column($staffList, 'name');
                                ?>
                                <div class="col-md-3">
                                    <label for="preparedBySelect">Prepared By</label>
                                    <select id="preparedBySelect" name="prepared_by" class="form-select">
                                        <option value="">Select Registered Staff</option>
                                        <?php if ($currentPreparedBy !== '' && !in_array($currentPreparedBy, $knownStaffNames, true)): ?>
                                            <option value="<?= edit_finding_h($currentPreparedBy) ?>" selected>
                                                <?= edit_finding_h($currentPreparedBy) ?>
                                            </option>
                                        <?php endif; ?>
                                        <?php foreach ($staffList as $staff): ?>
                                            <option value="<?= edit_finding_h($staff['name']) ?>"
                                                <?= $currentPreparedBy === $staff['name'] ? 'selected' : '' ?>>
                                                <?= edit_finding_h($staff['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label>Prepared Date</label>
                                    <input type="date" name="prepared_date" class="form-control" value="<?= edit_value('prepared_date', $finding) ?>">
                                </div>
                                <div class="col-md-3">
                                    <label for="reviewedBySelect">Reviewed By</label>
                                    <select id="reviewedBySelect" name="reviewed_by" class="form-select">
                                        <option value="">Select Registered Staff</option>
                                        <?php if ($currentReviewedBy !== '' && !in_array($currentReviewedBy, $knownStaffNames, true)): ?>
                                            <option value="<?= edit_finding_h($currentReviewedBy) ?>" selected>
                                                <?= edit_finding_h($currentReviewedBy) ?>
                                            </option>
                                        <?php endif; ?>
                                        <?php foreach ($staffList as $staff): ?>
                                            <option value="<?= edit_finding_h($staff['name']) ?>"
                                                <?= $currentReviewedBy === $staff['name'] ? 'selected' : '' ?>>
                                                <?= edit_finding_h($staff['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label>Reviewed Date</label>
                                    <input type="date" name="reviewed_date" class="form-control" value="<?= edit_value('reviewed_date', $finding) ?>">
                                </div>
                                <div class="col-12">
                                    <label>Review Comments</label>
                                    <textarea name="review_comments" class="form-control"><?= edit_value('review_comments', $finding) ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ========================================================
                         12. SAVE & CANCEL
                         Single bottom action bar (no duplicate export buttons).
                         ======================================================== -->
                    <div class="d-flex justify-content-end flex-wrap gap-2 mb-3 no-print">
                        <a href="findings.php?client_id=<?= (int)($finding['client_id'] ?? 0) ?>" class="btn btn-outline-secondary">
                            Cancel
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save"></i> Update Finding
                        </button>
                    </div>
                </form>

                <!-- ========================================================
                     13. AUDIT-SAFE DELETION
                     Deletes draft/duplicate findings via POST + CSRF guard.
                     ======================================================== -->
                <?php
                $requiresOverride = (
                    !empty(trim((string)($finding['reviewed_by'] ?? ''))) ||
                    (($finding['status'] ?? '') === 'Resolved')
                );
                ?>
                <div class="card border-danger-subtle mb-3 no-print">
                    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2 py-2 px-3">
                        <div>
                            <strong class="text-danger">Delete Finding #<?= (int)$id ?> (<?= edit_finding_h($findingCodeDisplay) ?>)</strong>
                            <div class="text-muted">
                                Use only for duplicate or erroneous entries.
                                <?php if ($requiresOverride): ?>
                                    <span class="text-danger fw-semibold">
                                        (Reviewed or Resolved finding — confirmation checkbox required.)
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <form method="POST"
                              action="edit_findings.php?id=<?= (int)$id ?>"
                              id="deleteFindingForm"
                              class="d-flex align-items-center flex-wrap gap-2 m-0"
                              onsubmit="return confirmDeleteFinding(this, <?= $requiresOverride ? 'true' : 'false' ?>);">
                            <input type="hidden" name="csrf_token" value="<?= edit_finding_h($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="form_action" value="delete_finding">
                            <input type="hidden" name="client_id" value="<?= (int)($finding['client_id'] ?? 0) ?>">

                            <?php if ($requiresOverride): ?>
                                <label class="form-check-label d-flex align-items-center gap-1 m-0 text-danger fw-semibold">
                                    <input type="checkbox" name="confirm_reviewed_delete" value="1" class="form-check-input mt-0">
                                    Confirm reviewed/resolved deletion
                                </label>
                            <?php endif; ?>

                            <button type="submit" class="btn btn-outline-danger">
                                <i class="bi bi-trash"></i> Delete Finding
                            </button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<!-- ========================================================================
     14. CLIENT SYNC & DELETE CONFIRM SCRIPT
     Filters engagements by client and guards permanent finding deletion.
     ======================================================================== -->
<script>
(function () {
    const clientSelect = document.getElementById('clientSelect');
    const engagementSelect = document.getElementById('engagementSelect');

    function filterEngagementsByClient(autoSelectFirst = false) {
        if (!clientSelect || !engagementSelect) return;

        const selectedClient = clientSelect.value;
        let firstVisible = null;
        let currentVisible = false;

        Array.from(engagementSelect.options).forEach((opt) => {
            if (!opt.value) {
                opt.hidden = false;
                return;
            }
            const optClientId = opt.getAttribute('data-client-id') || '';
            const matches = !selectedClient || optClientId === selectedClient;
            opt.hidden = !matches;

            if (matches && !firstVisible) firstVisible = opt;
            if (matches && opt.selected) currentVisible = true;
        });

        if (!currentVisible) {
            engagementSelect.value = (autoSelectFirst && firstVisible) ? firstVisible.value : '';
        }
    }

    if (clientSelect && engagementSelect) {
        clientSelect.addEventListener('change', () => filterEngagementsByClient(true));
        engagementSelect.addEventListener('change', () => {
            const chosen = engagementSelect.options[engagementSelect.selectedIndex];
            const optClientId = chosen ? (chosen.getAttribute('data-client-id') || '') : '';
            if (optClientId && clientSelect.value !== optClientId) {
                clientSelect.value = optClientId;
                filterEngagementsByClient(false);
            }
        });
        filterEngagementsByClient(false);
    }
})();

function confirmDeleteFinding(form, requiresOverride) {
    if (requiresOverride) {
        const box = form.querySelector('input[name="confirm_reviewed_delete"]');
        if (!box || !box.checked) {
            alert('Please check "Confirm reviewed/resolved deletion" before deleting a reviewed or resolved finding.');
            return false;
        }
    }
    return confirm('Permanently delete Audit Finding #<?= (int)$id ?>? This action cannot be undone.');
}
</script>

<?php
// ============================================================================
// 15. FOOTER
// Shared layout footer include.
// ============================================================================
include __DIR__ . '/../../includes/footer-1.php';
?>