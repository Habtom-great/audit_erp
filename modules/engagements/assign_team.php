<?php
declare(strict_types=1);

/**
 * ============================================================
 * HAB IT Solutions
 * File: modules/engagements/assign_team.php
 * Purpose: Assign engagement team members, edit all member
 *          fields & leader status, record sign-offs, select
 *          professional texts, and print/download a standard
 *          A4 / PDF-ready Team Assignment Sheet (ISQM 1 / ISA 220).
 * ============================================================
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_login();

if (!isset($conn) && isset($pdo)) {
    $conn = $pdo;
}
if (!($conn instanceof PDO)) {
    http_response_code(500);
    exit('Database connection not initialized.');
}
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$firmName = 'HAB IT Solutions';
$firmSubtitle = 'Audit & Assurance Quality Management (ISQM 1 / ISA 220)';

function hab_e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function hab_parse_hours($val): ?float
{
    if ($val === null || $val === '') {
        return null;
    }
    if (is_int($val) || is_float($val)) {
        return (float)$val;
    }
    $clean = trim((string)$val);
    if ($clean === '' || !is_numeric($clean)) {
        return null;
    }
    return (float)$clean;
}

function hab_fmt_hours($val): string
{
    $num = hab_parse_hours($val);
    if ($num === null) {
        return '—';
    }
    return number_format($num, 1);
}

function hab_get_csrf_token(): string
{
    if (empty($_SESSION['hab_csrf_token']) || !is_string($_SESSION['hab_csrf_token'])) {
        $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['hab_csrf_token'];
}

function hab_firm_logo_markup(bool $embedDataUri = false): string
{
    $candidates = [
        ['path' => __DIR__ . '/../../assets/img/hab-logo.png', 'web' => '../../assets/img/hab-logo.png', 'mime' => 'image/png'],
        ['path' => __DIR__ . '/../../assets/img/logo.png',     'web' => '../../assets/img/logo.png',     'mime' => 'image/png'],
        ['path' => __DIR__ . '/../../assets/img/logo.jpg',     'web' => '../../assets/img/logo.jpg',     'mime' => 'image/jpeg'],
    ];
    foreach ($candidates as $item) {
        if (is_file($item['path']) && is_readable($item['path'])) {
            if ($embedDataUri) {
                $raw = file_get_contents($item['path']);
                if ($raw !== false && $raw !== '') {
                    $src = 'data:' . $item['mime'] . ';base64,' . base64_encode($raw);
                    return '<img src="' . hab_e($src) . '" alt="HAB IT Solutions Logo" style="height:38px;width:auto;object-fit:contain;">';
                }
            } else {
                return '<img src="' . hab_e($item['web']) . '" alt="HAB IT Solutions Logo" style="height:38px;width:auto;object-fit:contain;">';
            }
        }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" width="38" height="38" viewBox="0 0 38 38" style="display:block;flex:0 0 auto;">'
         . '<rect x="0" y="0" width="38" height="38" rx="6" fill="#0f1f38"/>'
         . '<path d="M10.5 9.5v19M27.5 9.5v19M10.5 19h17" stroke="#ffffff" stroke-width="2.7" stroke-linecap="round"/>'
         . '<circle cx="19" cy="19" r="3.2" fill="#38bdf8"/>'
         . '</svg>';
}

function hab_has_table(PDO $db, string $tableName): bool
{
    try {
        $stmt = $db->prepare('SHOW TABLES LIKE ?');
        $stmt->execute([$tableName]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('HAB IT Solutions table check error (' . $tableName . '): ' . $e->getMessage());
        return false;
    }
}

/**
 * @return array<string, string> lowercase_col => actual_col_name
 */
function hab_get_columns(PDO $db, string $tableName): array
{
    $cols = [];
    try {
        $stmt = $db->query("SHOW COLUMNS FROM `{$tableName}`");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!empty($row['Field'])) {
                $actual = (string)$row['Field'];
                $cols[strtolower($actual)] = $actual;
            }
        }
    } catch (Throwable $e) {
        error_log('HAB IT Solutions column check error (' . $tableName . '): ' . $e->getMessage());
    }
    return $cols;
}

function hab_pick_col(array $cols, array $candidates): ?string
{
    foreach ($candidates as $cand) {
        $key = strtolower($cand);
        if (isset($cols[$key])) {
            return $cols[$key];
        }
    }
    return null;
}

$engagementId = (int)(filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_GET, 'engagement_id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_POST, 'engagement_id', FILTER_VALIDATE_INT)
    ?: 0);

if ($engagementId < 1) {
    header('Location: engagements.php', true, 302);
    exit;
}

$teamRoles = [
    'Engagement Partner',
    'Team Leader / Manager',
    'EQR Reviewer',
    'Senior Auditor',
    'Auditor / Staff',
    'Tax / Specialist',
];

$professionalTexts = [
    'indep_conf' => 'Independence, Integrity & Confidentiality (ISQM 1 / ISA 220): Assigned team members confirm objectivity, independence from the client, and strict confidentiality of all client information, records, and working papers.',
    'comp_super' => 'Competence, Supervision & Review (ISQM 1 / ISA 220): Work must be executed with professional competence and skepticism, with timely direction, supervision, and engagement team review prior to report issuance.',
    'scope_dead' => 'Scope, Deliverables & Timelines: All assigned procedures, schedules, and deliverables must align with the approved engagement scope, reporting framework, and agreed milestone dates.',
    'local_reg'  => 'Regulatory, Tax & Grant Compliance: Engagement work and documentation must adhere to applicable statutory, tax/revenue, donor/grant, and retention requirements for the engagement jurisdiction.',
];

$errors = [];
$flash = null;
$engagement = null;
$activeUsers = [];
$teamRows = [];
$hasTeamTable = hab_has_table($conn, 'engagement_team');

$teamCols = $hasTeamTable ? hab_get_columns($conn, 'engagement_team') : [];
$engCols  = hab_has_table($conn, 'audit_engagements') ? hab_get_columns($conn, 'audit_engagements') : [];
$userCols = hab_has_table($conn, 'users') ? hab_get_columns($conn, 'users') : [];

$colTeamId   = hab_pick_col($teamCols, ['team_id', 'id', 'assignment_id']);
$colEngId    = hab_pick_col($teamCols, ['engagement_id']);
$colUserId   = hab_pick_col($teamCols, ['user_id', 'staff_id']);
$colRole     = hab_pick_col($teamCols, ['engagement_role', 'role', 'team_role']);
$colLeader   = hab_pick_col($teamCols, ['is_team_leader', 'team_leader', 'is_lead']);
$colHours    = hab_pick_col($teamCols, ['allocated_hours', 'assigned_hours', 'hours', 'planned_hours', 'est_hours', 'estimated_hours', 'budget_hours', 'work_hours']);
$colIndep    = hab_pick_col($teamCols, ['independence_confirmed', 'is_independent']);
$colComp     = hab_pick_col($teamCols, ['competence_confirmed', 'is_competent']);
$colSigned   = hab_pick_col($teamCols, ['member_signed', 'signed_off', 'is_signed']);
$colSignedAt = hab_pick_col($teamCols, ['signed_date', 'signed_at']);
$colDate     = hab_pick_col($teamCols, ['assigned_date', 'date_assigned']);
$colNotes    = hab_pick_col($teamCols, ['notes', 'remarks', 'comment']);

$engLeaderCol = hab_pick_col($engCols, ['team_leader_id', 'engagement_manager_id']);

$uIdCol     = hab_pick_col($userCols, ['user_id', 'id']) ?? 'user_id';
$uFirstCol  = hab_pick_col($userCols, ['first_name', 'fname']);
$uLastCol   = hab_pick_col($userCols, ['last_name', 'lname']);
$uFullCol   = hab_pick_col($userCols, ['full_name', 'name']);
$uEmailCol  = hab_pick_col($userCols, ['email', 'email_address']);
$uStatusCol = hab_pick_col($userCols, ['status']);

$form = [
    'user_id'                => '',
    'engagement_role'        => 'Senior Auditor',
    'is_team_leader'         => 0,
    'allocated_hours'        => '',
    'independence_confirmed' => 0,
    'competence_confirmed'   => 0,
    'member_signed'          => 0,
    'assigned_date'          => date('Y-m-d'),
    'notes'                  => '',
];

$csrfToken = hab_get_csrf_token();

try {
    $stmt = $conn->prepare('SELECT * FROM audit_engagements WHERE engagement_id = ? LIMIT 1');
    $stmt->execute([$engagementId]);
    $engagement = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$engagement || (!empty($engagement['is_deleted']) && (int)$engagement['is_deleted'] === 1)) {
        http_response_code(404);
        exit('Engagement not found.');
    }

    if (!empty($engagement['client_id']) && hab_has_table($conn, 'clients')) {
        try {
            $cStmt = $conn->prepare('SELECT company_name FROM clients WHERE client_id = ? LIMIT 1');
            $cStmt->execute([(int)$engagement['client_id']]);
            $engagement['company_name'] = (string)($cStmt->fetchColumn() ?: '');
        } catch (Throwable $e) {
            $engagement['company_name'] = '';
        }
    }

    if ($userCols) {
        $uSql = "SELECT * FROM `users`";
        if ($uStatusCol) {
            $uSql .= " WHERE `{$uStatusCol}` = 'Active'";
        }
        $uSql .= " ORDER BY `{$uIdCol}` ASC";
        $rawUsers = $conn->query($uSql)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rawUsers as $ru) {
            $display = $uFullCol ? trim((string)($ru[$uFullCol] ?? '')) : '';
            if ($display === '') {
                $display = trim((string)($uFirstCol ? ($ru[$uFirstCol] ?? '') : '') . ' ' . (string)($uLastCol ? ($ru[$uLastCol] ?? '') : ''));
            }
            if ($display === '') {
                $display = (string)($ru['username'] ?? $ru['email'] ?? ('User #' . ($ru[$uIdCol] ?? '')));
            }
            $activeUsers[] = [
                'user_id'      => (int)($ru[$uIdCol] ?? 0),
                'display_name' => $display,
                'email'        => $uEmailCol ? (string)($ru[$uEmailCol] ?? '') : '',
            ];
        }
    }
} catch (Throwable $e) {
    error_log('HAB IT Solutions assign_team load error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load engagement team workspace.');
}

if (!isset($_SESSION['hab_sheet_texts'][$engagementId])) {
    $_SESSION['hab_sheet_texts'][$engagementId] = [
        'selected_keys' => ['indep_conf', 'comp_super'],
        'custom_text'   => '',
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $hasTeamTable && $colTeamId && $colEngId && $colUserId && $colRole) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if ($postedToken === '' || !hash_equals($csrfToken, $postedToken)) {
        $_SESSION['hab_csrf_token'] = bin2hex(random_bytes(32));
        $csrfToken = $_SESSION['hab_csrf_token'];
        $errors[] = 'Session form token refreshed. Please submit your action again.';
    } elseif (isset($_POST['save_sheet_texts'])) {
        $rawKeys = $_POST['selected_texts'] ?? [];
        $chosenKeys = [];
        if (is_array($rawKeys)) {
            foreach ($rawKeys as $k) {
                $kStr = (string)$k;
                if (isset($professionalTexts[$kStr]) && !in_array($kStr, $chosenKeys, true)) {
                    $chosenKeys[] = $kStr;
                }
            }
        }
        $customNote = trim((string)($_POST['custom_assignment_text'] ?? ''));
        if (mb_strlen($customNote) > 1000) {
            $errors[] = 'Additional assignment text must be 1,000 characters or fewer.';
        } else {
            $_SESSION['hab_sheet_texts'][$engagementId] = [
                'selected_keys' => $chosenKeys,
                'custom_text'   => $customNote,
            ];
            $flash = ['type' => 'success', 'message' => 'Assignment sheet texts saved for printing and download.'];
        }
    } elseif (isset($_POST['add_member'])) {
        $form['user_id']                = trim((string)($_POST['user_id'] ?? ''));
        $form['engagement_role']        = trim((string)($_POST['engagement_role'] ?? 'Senior Auditor'));
        $form['is_team_leader']         = !empty($_POST['is_team_leader']) ? 1 : 0;
        $form['allocated_hours']        = trim((string)($_POST['allocated_hours'] ?? ''));
        $form['independence_confirmed'] = !empty($_POST['independence_confirmed']) ? 1 : 0;
        $form['competence_confirmed']   = !empty($_POST['competence_confirmed']) ? 1 : 0;
        $form['member_signed']          = !empty($_POST['member_signed']) ? 1 : 0;
        $form['assigned_date']          = trim((string)($_POST['assigned_date'] ?? date('Y-m-d')));
        $form['notes']                  = trim((string)($_POST['notes'] ?? ''));

        if (!ctype_digit($form['user_id']) || (int)$form['user_id'] < 1) {
            $errors[] = 'Select a team member.';
        }
        if (!in_array($form['engagement_role'], $teamRoles, true)) {
            $errors[] = 'Select a valid engagement role.';
        }

        $hoursVal = null;
        if ($form['allocated_hours'] !== '') {
            if (!is_numeric($form['allocated_hours']) || (float)$form['allocated_hours'] < 0 || (float)$form['allocated_hours'] > 9999.9) {
                $errors[] = 'Allocated hours must be between 0 and 9,999.9.';
            } else {
                $hoursVal = round((float)$form['allocated_hours'], 1);
            }
        }

        if ($form['assigned_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['assigned_date'])) {
            $errors[] = 'Enter a valid assignment date.';
        }
        if (mb_strlen($form['notes']) > 250) {
            $errors[] = 'Notes must be 250 characters or fewer.';
        }

        if (!$errors) {
            try {
                if ($form['is_team_leader'] && $colLeader) {
                    $conn->prepare("UPDATE `engagement_team` SET `{$colLeader}` = 0 WHERE `{$colEngId}` = ?")->execute([$engagementId]);
                }

                $insCols = ["`{$colEngId}`", "`{$colUserId}`", "`{$colRole}`"];
                $insVals = [$engagementId, (int)$form['user_id'], $form['engagement_role']];

                if ($colLeader) {
                    $insCols[] = "`{$colLeader}`";
                    $insVals[] = (int)$form['is_team_leader'];
                }
                if ($colHours) {
                    $insCols[] = "`{$colHours}`";
                    $insVals[] = $hoursVal;
                }
                if ($colIndep) {
                    $insCols[] = "`{$colIndep}`";
                    $insVals[] = (int)$form['independence_confirmed'];
                }
                if ($colComp) {
                    $insCols[] = "`{$colComp}`";
                    $insVals[] = (int)$form['competence_confirmed'];
                }
                if ($colSigned) {
                    $insCols[] = "`{$colSigned}`";
                    $insVals[] = (int)$form['member_signed'];
                }
                if ($colSigned && $colSignedAt && $form['member_signed']) {
                    $insCols[] = "`{$colSignedAt}`";
                    $insVals[] = date('Y-m-d');
                }
                if ($colDate) {
                    $insCols[] = "`{$colDate}`";
                    $insVals[] = $form['assigned_date'] !== '' ? $form['assigned_date'] : date('Y-m-d');
                }
                if ($colNotes) {
                    $insCols[] = "`{$colNotes}`";
                    $insVals[] = $form['notes'] !== '' ? $form['notes'] : null;
                }

                $placeholders = implode(', ', array_fill(0, count($insCols), '?'));
                $conn->prepare('INSERT INTO `engagement_team` (' . implode(', ', $insCols) . ") VALUES ({$placeholders})")->execute($insVals);

                if ($form['is_team_leader'] && $engLeaderCol) {
                    $conn->prepare("UPDATE `audit_engagements` SET `{$engLeaderCol}` = ? WHERE engagement_id = ?")
                        ->execute([(int)$form['user_id'], $engagementId]);
                }

                $flash = ['type' => 'success', 'message' => 'Team member assigned to engagement.'];
                $form['user_id'] = '';
                $form['is_team_leader'] = 0;
                $form['allocated_hours'] = '';
                $form['independence_confirmed'] = 0;
                $form['competence_confirmed'] = 0;
                $form['member_signed'] = 0;
                $form['notes'] = '';
            } catch (Throwable $e) {
                error_log('HAB IT Solutions team insert error: ' . $e->getMessage());
                $errors[] = 'Unable to save team assignment.';
            }
        }
    } elseif (isset($_POST['set_leader'])) {
        $memberId = (int)($_POST['member_id'] ?? 0);
        $targetUserId = (int)($_POST['target_user_id'] ?? 0);
        if ($memberId > 0) {
            try {
                if ($colLeader) {
                    $conn->prepare("UPDATE `engagement_team` SET `{$colLeader}` = 0 WHERE `{$colEngId}` = ?")->execute([$engagementId]);
                    $conn->prepare("UPDATE `engagement_team` SET `{$colLeader}` = 1 WHERE `{$colTeamId}` = ? AND `{$colEngId}` = ?")->execute([$memberId, $engagementId]);
                }
                if ($engLeaderCol && $targetUserId > 0) {
                    $conn->prepare("UPDATE `audit_engagements` SET `{$engLeaderCol}` = ? WHERE engagement_id = ?")->execute([$targetUserId, $engagementId]);
                }
                $flash = ['type' => 'success', 'message' => 'Team leader updated for this engagement.'];
            } catch (Throwable $e) {
                error_log('HAB IT Solutions set team leader error: ' . $e->getMessage());
                $errors[] = 'Unable to update team leader.';
            }
        }
    } elseif (isset($_POST['update_member'])) {
        $memberId = (int)($_POST['member_id'] ?? 0);
        $editUserId = (int)($_POST['edit_user_id'] ?? 0);
        $newRole = trim((string)($_POST['edit_role'] ?? ''));
        $makeLeader = !empty($_POST['edit_leader']) ? 1 : 0;
        $newHoursRaw = trim((string)($_POST['edit_hours'] ?? ''));
        $newIndep = !empty($_POST['edit_indep']) ? 1 : 0;
        $newComp = !empty($_POST['edit_comp']) ? 1 : 0;
        $newSigned = !empty($_POST['edit_signed']) ? 1 : 0;
        $newDate = trim((string)($_POST['edit_date'] ?? ''));
        $newNotes = trim((string)($_POST['edit_notes'] ?? ''));

        if ($memberId < 1) {
            $errors[] = 'Invalid team member record.';
        }
        if ($editUserId < 1) {
            $errors[] = 'Select a valid team member.';
        }
        if (!in_array($newRole, $teamRoles, true)) {
            $errors[] = 'Select a valid engagement role.';
        }

        $hrsVal = null;
        if ($newHoursRaw !== '') {
            if (!is_numeric($newHoursRaw) || (float)$newHoursRaw < 0 || (float)$newHoursRaw > 9999.9) {
                $errors[] = 'Hours must be between 0 and 9,999.9.';
            } else {
                $hrsVal = round((float)$newHoursRaw, 1);
            }
        }
        if ($newDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDate)) {
            $errors[] = 'Enter a valid assignment date.';
        }
        if (mb_strlen($newNotes) > 250) {
            $errors[] = 'Notes must be 250 characters or fewer.';
        }

        if (!$errors) {
            try {
                if ($makeLeader && $colLeader) {
                    $conn->prepare("UPDATE `engagement_team` SET `{$colLeader}` = 0 WHERE `{$colEngId}` = ?")->execute([$engagementId]);
                }

                $sets = ["`{$colUserId}` = ?", "`{$colRole}` = ?"];
                $params = [$editUserId, $newRole];

                if ($colLeader) {
                    $sets[] = "`{$colLeader}` = ?";
                    $params[] = $makeLeader;
                }
                if ($colHours) {
                    $sets[] = "`{$colHours}` = ?";
                    $params[] = $hrsVal;
                }
                if ($colIndep) {
                    $sets[] = "`{$colIndep}` = ?";
                    $params[] = $newIndep;
                }
                if ($colComp) {
                    $sets[] = "`{$colComp}` = ?";
                    $params[] = $newComp;
                }
                if ($colSigned) {
                    $sets[] = "`{$colSigned}` = ?";
                    $params[] = $newSigned;
                }
                if ($colSigned && $colSignedAt) {
                    $sets[] = "`{$colSignedAt}` = ?";
                    $params[] = $newSigned ? date('Y-m-d') : null;
                }
                if ($colDate) {
                    $sets[] = "`{$colDate}` = ?";
                    $params[] = $newDate !== '' ? $newDate : null;
                }
                if ($colNotes) {
                    $sets[] = "`{$colNotes}` = ?";
                    $params[] = $newNotes !== '' ? $newNotes : null;
                }

                $params[] = $memberId;
                $params[] = $engagementId;
                $conn->prepare("UPDATE `engagement_team` SET " . implode(', ', $sets) . " WHERE `{$colTeamId}` = ? AND `{$colEngId}` = ?")
                    ->execute($params);

                if ($makeLeader && $engLeaderCol) {
                    $conn->prepare("UPDATE `audit_engagements` SET `{$engLeaderCol}` = ? WHERE engagement_id = ?")
                        ->execute([$editUserId, $engagementId]);
                }

                $flash = ['type' => 'success', 'message' => 'All team member details updated.'];
            } catch (Throwable $e) {
                error_log('HAB IT Solutions update member error: ' . $e->getMessage());
                $errors[] = 'Unable to update team member.';
            }
        }
    } elseif (isset($_POST['remove_member'])) {
        $memberId = (int)($_POST['member_id'] ?? 0);
        if ($memberId > 0) {
            try {
                $conn->prepare("DELETE FROM `engagement_team` WHERE `{$colTeamId}` = ? AND `{$colEngId}` = ?")
                    ->execute([$memberId, $engagementId]);
                $flash = ['type' => 'success', 'message' => 'Team member removed from engagement.'];
            } catch (Throwable $e) {
                error_log('HAB IT Solutions team delete error: ' . $e->getMessage());
                $errors[] = 'Unable to remove team member.';
            }
        }
    }
}

$userLookup = [];
foreach ($activeUsers as $au) {
    $userLookup[$au['user_id']] = $au['display_name'];
}
if ($userCols) {
    try {
        foreach ($conn->query("SELECT * FROM `users`")->fetchAll(PDO::FETCH_ASSOC) as $uRow) {
            $uid = (int)($uRow[$uIdCol] ?? 0);
            if ($uid > 0 && !isset($userLookup[$uid])) {
                $nm = $uFullCol ? trim((string)($uRow[$uFullCol] ?? '')) : '';
                if ($nm === '') {
                    $nm = trim((string)($uFirstCol ? ($uRow[$uFirstCol] ?? '') : '') . ' ' . (string)($uLastCol ? ($uRow[$uLastCol] ?? '') : ''));
                }
                $userLookup[$uid] = $nm !== '' ? $nm : ('User #' . $uid);
            }
        }
    } catch (Throwable $e) {
        error_log('HAB IT Solutions user lookup warning: ' . $e->getMessage());
    }
}

if ($hasTeamTable && $colEngId && $colTeamId) {
    try {
        $tStmt = $conn->prepare("SELECT * FROM `engagement_team` WHERE `{$colEngId}` = ? ORDER BY `{$colTeamId}` ASC");
        $tStmt->execute([$engagementId]);
        foreach ($tStmt->fetchAll(PDO::FETCH_ASSOC) as $rt) {
            $uid = (int)($colUserId ? ($rt[$colUserId] ?? 0) : 0);
            $roleVal = $colRole ? (string)($rt[$colRole] ?? 'Auditor / Staff') : 'Auditor / Staff';
            $isLdr = ($colLeader && !empty($rt[$colLeader])) || (stripos($roleVal, 'Leader') !== false);

            $rawHrs = null;
            if ($colHours && array_key_exists($colHours, $rt)) {
                $rawHrs = hab_parse_hours($rt[$colHours]);
            }
            if ($rawHrs === null) {
                foreach (['allocated_hours', 'assigned_hours', 'hours', 'planned_hours', 'est_hours', 'estimated_hours', 'budget_hours', 'work_hours'] as $fallbackKey) {
                    if (isset($rt[$fallbackKey]) && hab_parse_hours($rt[$fallbackKey]) !== null) {
                        $rawHrs = hab_parse_hours($rt[$fallbackKey]);
                        break;
                    }
                }
            }

            $teamRows[] = [
                'team_id'                => (int)($rt[$colTeamId] ?? 0),
                'user_id'                => $uid,
                'member_name'            => $userLookup[$uid] ?? ('User #' . $uid),
                'engagement_role'        => $roleVal,
                'is_team_leader'         => $isLdr ? 1 : 0,
                'allocated_hours'        => $rawHrs,
                'independence_confirmed' => $colIndep ? (!empty($rt[$colIndep]) ? 1 : 0) : 0,
                'competence_confirmed'   => $colComp ? (!empty($rt[$colComp]) ? 1 : 0) : 0,
                'member_signed'          => $colSigned ? (!empty($rt[$colSigned]) ? 1 : 0) : 0,
                'signed_date'            => $colSignedAt ? (string)($rt[$colSignedAt] ?? '') : '',
                'assigned_date'          => $colDate ? (string)($rt[$colDate] ?? '') : '',
                'notes'                  => $colNotes ? (string)($rt[$colNotes] ?? '') : '',
            ];
        }
    } catch (Throwable $e) {
        error_log('HAB IT Solutions team list error: ' . $e->getMessage());
        $errors[] = 'Unable to load assigned team members.';
    }
}

$partnerName = 'Not Assigned';
if (!empty($engagement['engagement_partner_id']) && isset($userLookup[(int)$engagement['engagement_partner_id']])) {
    $partnerName = $userLookup[(int)$engagement['engagement_partner_id']];
}

$teamLeaderName = 'Not Assigned';
$leaderRow = null;
$subordinateMembers = [];
foreach ($teamRows as $r) {
    if (!empty($r['is_team_leader']) && $leaderRow === null) {
        $leaderRow = $r;
        $teamLeaderName = $r['member_name'];
    } else {
        $subordinateMembers[] = $r;
    }
}
if ($teamLeaderName === 'Not Assigned' && $engLeaderCol && !empty($engagement[$engLeaderCol]) && isset($userLookup[(int)$engagement[$engLeaderCol]])) {
    $teamLeaderName = $userLookup[(int)$engagement[$engLeaderCol]];
}

$sheetState = $_SESSION['hab_sheet_texts'][$engagementId] ?? ['selected_keys' => [], 'custom_text' => ''];
$activeSheetClauses = [];
foreach (($sheetState['selected_keys'] ?? []) as $sKey) {
    if (isset($professionalTexts[$sKey])) {
        $activeSheetClauses[] = $professionalTexts[$sKey];
    }
}
$customSheetText = trim((string)($sheetState['custom_text'] ?? ''));

$refDisplay = !empty($engagement['engagement_ref'])
    ? (string)$engagement['engagement_ref']
    : ('ENG-' . (int)($engagement['audit_year'] ?: date('Y')) . '-' . str_pad((string)$engagementId, 6, '0', STR_PAD_LEFT));

if (isset($_GET['download']) && $_GET['download'] === 'sheet') {
    $safeSlug = preg_replace('/[^A-Za-z0-9_-]+/', '_', $refDisplay);
    $dlLogo = hab_firm_logo_markup(true);
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="Team_Assignment_Sheet_' . $safeSlug . '.html"');
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Team Assignment Sheet - ' . hab_e($refDisplay) . '</title>';
    echo '<style>@page{size:A4 portrait;margin:12mm;}';
    echo 'body{font-family:"Segoe UI",Arial,sans-serif;font-size:12px;line-height:1.45;color:#1e293b;background:#e2e8f0;margin:0;padding:16px;}';
    echo '.sheet-page{width:100%;max-width:780px;margin:0 auto;background:#ffffff;border:1px solid #cbd5e1;border-radius:6px;padding:18px 20px;box-sizing:border-box;}';
    echo '.toolbar{display:flex;justify-content:flex-end;margin-bottom:10px;}';
    echo '.pdf-btn{background:#0f1f38;color:#ffffff;border:none;border-radius:5px;padding:6px 12px;font-size:12px;font-weight:600;cursor:pointer;}';
    echo '.firm-hdr{display:flex;justify-content:space-between;align-items:center;gap:12px;border-bottom:2px solid #0f1f38;padding-bottom:9px;margin-bottom:11px;}';
    echo '.firm-brand{display:flex;align-items:center;gap:10px;}';
    echo '.firm-name{font-size:16px;font-weight:700;color:#0f1f38;line-height:1.2;}';
    echo '.firm-sub{font-size:11px;color:#475569;line-height:1.25;}';
    echo 'h1{font-size:15px;margin:0 0 2px;color:#0f1f38;text-align:right;}';
    echo '.ref-sub{font-size:11.5px;color:#475569;text-align:right;}';
    echo '.meta{border:1px solid #cbd5e1;border-radius:4px;padding:8px 10px;margin-bottom:11px;background:#f8fafc;font-size:11.5px;line-height:1.5;}';
    echo '.sec{font-size:11.5px;font-weight:700;margin:11px 0 5px;color:#0f1f38;text-transform:uppercase;letter-spacing:.03em;}';
    echo 'table{width:100%;border-collapse:collapse;margin-bottom:10px;font-size:11px;}';
    echo 'th,td{border:1px solid #cbd5e1;padding:6px 8px;text-align:left;vertical-align:middle;}';
    echo 'th{background:#f1f5f9;font-size:11px;font-weight:700;color:#0f1f38;}';
    echo '.clause{border-left:3px solid #0f1f38;border-radius:3px;padding:5px 9px;margin-bottom:6px;background:#f8fafc;font-size:11px;}';
    echo '@media print{body{background:#fff;padding:0;}.sheet-page{max-width:100%;border:none;border-radius:0;padding:0;}.toolbar{display:none !important;}}';
    echo '</style></head><body><div class="sheet-page">';
    echo '<div class="toolbar"><button type="button" class="pdf-btn" onclick="window.print();">Print / Save as PDF</button></div>';
    echo '<div class="firm-hdr"><div class="firm-brand">' . $dlLogo . '<div><div class="firm-name">' . hab_e($firmName) . '</div><div class="firm-sub">' . hab_e($firmSubtitle) . '</div></div></div>';
    echo '<div><h1>Engagement Team Assignment &amp; Sign-Off Sheet</h1><div class="ref-sub">Ref: <strong>' . hab_e($refDisplay) . '</strong></div></div></div>';
    echo '<div class="meta"><strong>Client:</strong> ' . hab_e((string)($engagement['company_name'] ?? '')) . ' &nbsp;|&nbsp; <strong>Audit Year:</strong> ' . hab_e((string)($engagement['audit_year'] ?? '')) . '<br>';
    echo '<strong>Engagement:</strong> ' . hab_e((string)($engagement['engagement_title'] ?? '')) . '<br>';
    echo '<strong>Lead Partner:</strong> ' . hab_e($partnerName) . ' &nbsp;|&nbsp; <strong>Team Leader:</strong> ' . hab_e($teamLeaderName) . '</div>';
    if ($activeSheetClauses || $customSheetText !== '') {
        echo '<div class="sec">Assignment Instructions &amp; Quality Terms</div>';
        foreach ($activeSheetClauses as $cl) {
            echo '<div class="clause">' . hab_e($cl) . '</div>';
        }
        if ($customSheetText !== '') {
            echo '<div class="clause"><strong>Additional Notes:</strong> ' . hab_e($customSheetText) . '</div>';
        }
    }
    echo '<div class="sec">Team Members Assigned Under Team Leader (' . hab_e($teamLeaderName) . ')</div>';
    echo '<table><thead><tr><th style="width:28px;">#</th><th>Member</th><th>Role</th><th style="width:62px;">Hrs</th><th style="width:64px;">Indep.</th><th style="width:92px;">Sign-Off</th><th style="width:145px;">Signature &amp; Date</th></tr></thead><tbody>';
    $listForSheet = $leaderRow ? array_merge([$leaderRow], $subordinateMembers) : $teamRows;
    $n = 1;
    $sheetTotalHrs = 0.0;
    foreach ($listForSheet as $m) {
        $mHrs = hab_parse_hours($m['allocated_hours'] ?? null);
        if ($mHrs !== null) {
            $sheetTotalHrs += $mHrs;
        }
        $sigLabel = !empty($m['member_signed']) ? ('Signed' . (!empty($m['signed_date']) ? ' (' . $m['signed_date'] . ')' : '')) : 'Pending';
        $sigLine = !empty($m['member_signed']) ? 'Signed on file' : '_____________________';
        echo '<tr><td>' . ($n++) . '</td><td><strong>' . hab_e($m['member_name']) . '</strong>' . (!empty($m['is_team_leader']) ? ' [Leader]' : '') . '</td>';
        echo '<td>' . hab_e($m['engagement_role']) . '</td><td>' . hab_e(hab_fmt_hours($mHrs)) . '</td>';
        echo '<td>' . (!empty($m['independence_confirmed']) ? 'Yes' : 'No') . '</td><td>' . hab_e($sigLabel) . '</td><td>' . $sigLine . '</td></tr>';
    }
    echo '<tr><td colspan="3"><strong>Total Planned Hours</strong></td><td><strong>' . hab_e(number_format($sheetTotalHrs, 1)) . '</strong></td><td colspan="3"></td></tr>';
    echo '</tbody></table></div></body></html>';
    exit;
}

$totalHours = 0.0;
$indepCount = 0;
$signedCount = 0;
foreach ($teamRows as $r) {
    $rHrs = hab_parse_hours($r['allocated_hours'] ?? null);
    if ($rHrs !== null) {
        $totalHours += $rHrs;
    }
    if (!empty($r['independence_confirmed'])) {
        $indepCount++;
    }
    if (!empty($r['member_signed'])) {
        $signedCount++;
    }
}

$pageLogoMarkup = hab_firm_logo_markup(false);

$pageTitle = 'Assign Engagement Team';
require_once __DIR__ . '/../../includes/header-1.php';
?>

<style>
.eng-team { width: 100%; max-width: 980px; margin: 0 auto; font-size: 12.5px; color: #1e293b; }
.eng-team .eng-title { font-size: 16px; font-weight: 700; color: #0f1f38; margin: 0; }
.eng-team .card { border: 1px solid #dfe5ee; border-radius: 6px; background: #fff; margin-bottom: 10px; }
.eng-team .card-header { font-size: 11.5px; font-weight: 700; color: #0f1f38; background: #fafbfd; border-bottom: 1px solid #e6ebf2; padding: 7px 12px; }
.eng-team .card-body { padding: 10px 12px; }
.eng-team .field-label { display: block; color: #475569; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; margin-bottom: 3px; }
.eng-team .required-mark { color: #b42318; }
.eng-team input[type="date"].eng-date { width: 148px; max-width: 100%; padding-left: 7px; padding-right: 7px; font-variant-numeric: tabular-nums; }
.eng-team .eng-num { width: 95px; max-width: 100%; font-variant-numeric: tabular-nums; }
.eng-team .kpi-strip { display: flex; flex-wrap: wrap; gap: 14px; font-size: 12px; }
.eng-team .kpi-item strong { color: #0f1f38; }
.eng-team .clause-item { border: 1px solid #e6ebf2; border-radius: 5px; padding: 6px 9px; background: #fafbfd; margin-bottom: 6px; font-size: 11.5px; }
.eng-team .table th { font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: #475569; background: #fafbfd; }
.eng-team .table td { vertical-align: middle; font-variant-numeric: tabular-nums; }
.eng-team .btn-sm { font-size: 11.5px; padding: 4px 8px; border-radius: 5px; }
.eng-team .btn-save { background: #0f1f38; border-color: #0f1f38; color: #fff; }
.eng-team .btn-save:hover { background: #1b2f4f; border-color: #1b2f4f; color: #fff; }
.eng-team .print-firm-banner { display: none; }

@page { size: A4 portrait; margin: 12mm; }
@media print {
    .no-print, .sidebar, .kg1-sidebar, nav, header, footer, .btn { display: none !important; }
    body, .kg1-content, .eng-team {
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
        font-size: 12px !important;
        line-height: 1.45 !important;
        background: #fff !important;
    }
    .eng-team .print-firm-banner {
        display: flex !important;
        align-items: center;
        gap: 10px;
        border-bottom: 2px solid #0f1f38;
        padding-bottom: 8px;
        margin-bottom: 9px;
    }
    .eng-team .print-firm-name { font-size: 16px !important; font-weight: 700; color: #0f1f38; }
    .eng-team .print-firm-sub { font-size: 11px !important; color: #475569; }
    .eng-team .eng-title { font-size: 15.5px !important; }
    .eng-team .kpi-strip { font-size: 12px !important; }
    .eng-team .card { border: 1px solid #94a3b8 !important; border-radius: 4px !important; margin-bottom: 8px !important; box-shadow: none !important; }
    .eng-team .card-header { padding: 6px 10px !important; font-size: 11.5px !important; background: #f1f5f9 !important; }
    .eng-team .card-body { padding: 8px 10px !important; }
    .eng-team .clause-item { padding: 5px 8px !important; margin-bottom: 5px !important; font-size: 11px !important; }
    .eng-team .table th, .eng-team .table td { padding: 5px 7px !important; font-size: 11px !important; }
    .print-only { display: block !important; }
    th.print-only, td.print-only { display: table-cell !important; }
}
.print-only { display: none; }
th.print-only, td.print-only { display: none; }
</style>

<div class="eng-team">
    <div class="print-firm-banner">
        <?= $pageLogoMarkup ?>
        <div>
            <div class="print-firm-name"><?= hab_e($firmName) ?></div>
            <div class="print-firm-sub"><?= hab_e($firmSubtitle) ?></div>
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div>
            <h2 class="eng-title"><i class="bi bi-people text-primary me-1"></i>Engagement Team &amp; Sign-Off Sheet</h2>
            <div class="text-muted small">
                <code><?= hab_e($refDisplay) ?></code> —
                <?= hab_e(($engagement['company_name'] ?? '') !== '' ? $engagement['company_name'] : 'Client') ?> (<?= hab_e($engagement['audit_year'] ?? '') ?>)
            </div>
        </div>
        <div class="d-flex gap-1.5 flex-wrap no-print">
            <button type="button" onclick="window.print();" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-printer"></i> Print / Save PDF
            </button>
            <a href="assign_team.php?id=<?= (int)$engagementId ?>&download=sheet" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-download"></i> Download Sheet
            </a>
            <a href="view_engagement.php?id=<?= (int)$engagementId ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-eye"></i> View
            </a>
            <a href="engagements.php" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left"></i> List
            </a>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= hab_e($flash['type']) ?> py-1.5 mb-2 no-print"><?= hab_e($flash['message']) ?></div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger py-1.5 mb-2 no-print">
            <strong>Please resolve the following:</strong>
            <ul class="mb-0 mt-1 ps-3">
                <?php foreach ($errors as $error): ?><li><?= hab_e($error) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body py-2">
            <div class="kpi-strip">
                <div class="kpi-item">Engagement: <strong><?= hab_e($engagement['engagement_title'] ?? '') ?></strong></div>
                <div class="kpi-item">Lead Partner: <strong><?= hab_e($partnerName) ?></strong></div>
                <div class="kpi-item">Team Leader: <strong><?= hab_e($teamLeaderName) ?></strong></div>
                <div class="kpi-item">Team Size: <strong><?= count($teamRows) ?></strong></div>
                <div class="kpi-item">Hours: <strong><?= hab_e(number_format($totalHours, 1)) ?></strong></div>
                <div class="kpi-item">Indep.: <strong><?= $indepCount ?> / <?= count($teamRows) ?></strong></div>
                <div class="kpi-item">Signed Off: <strong><?= $signedCount ?> / <?= count($teamRows) ?></strong></div>
            </div>
        </div>
    </div>

    <?php if (!$hasTeamTable): ?>
        <div class="alert alert-warning py-2 mb-2">
            The <code>engagement_team</code> table is not created yet. Run this SQL in MySQL to enable multi-member assignment and sign-offs:
            <pre class="mb-0 mt-1 small">CREATE TABLE engagement_team (
  team_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  engagement_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  engagement_role VARCHAR(60) NOT NULL,
  is_team_leader TINYINT(1) NOT NULL DEFAULT 0,
  allocated_hours DECIMAL(6,1) NULL,
  independence_confirmed TINYINT(1) NOT NULL DEFAULT 0,
  competence_confirmed TINYINT(1) NOT NULL DEFAULT 0,
  member_signed TINYINT(1) NOT NULL DEFAULT 0,
  signed_date DATE NULL,
  assigned_date DATE NULL,
  notes VARCHAR(250) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_eng_team (engagement_id)
);</pre>
        </div>
    <?php else: ?>
        <div class="card no-print">
            <div class="card-header">1. Assign Team Member &amp; Select / Change Team Leader (ISQM 1 / ISA 220)</div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= hab_e($csrfToken) ?>">
                    <input type="hidden" name="engagement_id" value="<?= (int)$engagementId ?>">

                    <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
                        <div style="flex: 1 1 210px; max-width: 280px;">
                            <label class="field-label">Team Member <span class="required-mark">*</span></label>
                            <select name="user_id" class="form-select form-select-sm" required>
                                <option value="">Select Staff</option>
                                <?php foreach ($activeUsers as $u): ?>
                                    <option value="<?= (int)$u['user_id'] ?>" <?= (string)$form['user_id'] === (string)$u['user_id'] ? 'selected' : '' ?>>
                                        <?= hab_e($u['display_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div style="width: 185px;">
                            <label class="field-label">Role <span class="required-mark">*</span></label>
                            <select name="engagement_role" class="form-select form-select-sm" required>
                                <?php foreach ($teamRoles as $role): ?>
                                    <option value="<?= hab_e($role) ?>" <?= $form['engagement_role'] === $role ? 'selected' : '' ?>><?= hab_e($role) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="field-label">Planned Hrs</label>
                            <input type="number" name="allocated_hours" step="0.5" min="0" max="9999.9"
                                   class="form-control form-control-sm eng-num" value="<?= hab_e($form['allocated_hours']) ?>">
                        </div>

                        <div>
                            <label class="field-label">Assigned Date</label>
                            <input type="date" name="assigned_date"
                                   class="form-control form-control-sm eng-date" value="<?= hab_e($form['assigned_date']) ?>">
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <label class="form-check-label small mb-0">
                                <input type="checkbox" name="is_team_leader" value="1" class="form-check-input me-1"
                                       <?= !empty($form['is_team_leader']) ? 'checked' : '' ?>><strong>Team Leader</strong>
                            </label>
                            <label class="form-check-label small mb-0">
                                <input type="checkbox" name="independence_confirmed" value="1" class="form-check-input me-1"
                                       <?= !empty($form['independence_confirmed']) ? 'checked' : '' ?>>Independence Confirmed
                            </label>
                            <label class="form-check-label small mb-0">
                                <input type="checkbox" name="competence_confirmed" value="1" class="form-check-input me-1"
                                       <?= !empty($form['competence_confirmed']) ? 'checked' : '' ?>>Competence Verified
                            </label>
                            <label class="form-check-label small mb-0">
                                <input type="checkbox" name="member_signed" value="1" class="form-check-input me-1"
                                       <?= !empty($form['member_signed']) ? 'checked' : '' ?>>Member Signed
                            </label>
                            <input type="text" name="notes" maxlength="250" class="form-control form-control-sm"
                                   style="width: 205px;" value="<?= hab_e($form['notes']) ?>" placeholder="Scope / focus note (optional)">
                        </div>

                        <button type="submit" name="add_member" value="1" class="btn btn-save btn-sm fw-semibold">
                            <i class="bi bi-person-plus"></i> Assign
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card no-print">
            <div class="card-header">2. Selectable Professional Texts &amp; Additional Assignment Instructions</div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= hab_e($csrfToken) ?>">
                    <input type="hidden" name="engagement_id" value="<?= (int)$engagementId ?>">

                    <div class="row g-1.5 mb-2">
                        <?php foreach ($professionalTexts as $tKey => $tText): ?>
                            <div class="col-md-6">
                                <div class="clause-item mb-0">
                                    <label class="form-check-label mb-0 d-flex align-items-start gap-1.5">
                                        <input type="checkbox" name="selected_texts[]" value="<?= hab_e($tKey) ?>"
                                               class="form-check-input mt-0.5"
                                               <?= in_array($tKey, $sheetState['selected_keys'] ?? [], true) ? 'checked' : '' ?>>
                                        <span><?= hab_e($tText) ?></span>
                                    </label>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2">
                        <div style="flex: 1 1 360px;">
                            <label class="field-label">Additional Custom Assignment Text (Optional)</label>
                            <input type="text" name="custom_assignment_text" maxlength="1000"
                                   class="form-control form-control-sm"
                                   value="<?= hab_e($customSheetText) ?>"
                                   placeholder="e.g. Focus on inventory count observation, donor grant schedules, or tax filing deadlines...">
                        </div>
                        <button type="submit" name="save_sheet_texts" value="1" class="btn btn-outline-secondary btn-sm fw-semibold">
                            <i class="bi bi-check2"></i> Apply to Sheet
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <?php if ($activeSheetClauses || $customSheetText !== ''): ?>
            <div class="card">
                <div class="card-header">Assignment Terms &amp; Instructions (Leader: <?= hab_e($teamLeaderName) ?>)</div>
                <div class="card-body py-2">
                    <?php foreach ($activeSheetClauses as $clause): ?>
                        <div class="clause-item"><?= hab_e($clause) ?></div>
                    <?php endforeach; ?>
                    <?php if ($customSheetText !== ''): ?>
                        <div class="clause-item mb-0"><strong>Additional Instructions:</strong> <?= hab_e($customSheetText) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                3. Team Members Assigned Under Team Leader (<?= hab_e($teamLeaderName) ?>) &amp; Sign-Offs
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Member</th>
                                <th>Role</th>
                                <th>Leader</th>
                                <th>Hrs</th>
                                <th>Indep.</th>
                                <th>Member Sign-Off</th>
                                <th class="print-only">Signature &amp; Date</th>
                                <th class="no-print text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$teamRows): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-3">No team members assigned yet.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($teamRows as $row): ?>
                                    <?php
                                    $isLdr = !empty($row['is_team_leader']);
                                    $isIndep = !empty($row['independence_confirmed']);
                                    $isComp = !empty($row['competence_confirmed']);
                                    $isSigned = !empty($row['member_signed']);
                                    $rowHrs = hab_parse_hours($row['allocated_hours'] ?? null);
                                    ?>
                                    <tr>
                                        <td class="fw-semibold">
                                            <?= hab_e($row['member_name']) ?>
                                            <?php if ($row['notes'] !== ''): ?>
                                                <div class="text-muted fw-normal small"><?= hab_e($row['notes']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= hab_e($row['engagement_role']) ?></td>
                                        <td>
                                            <?php if ($isLdr): ?>
                                                <span class="badge bg-primary">Team Leader</span>
                                            <?php else: ?>
                                                <span class="text-muted small">Team Member</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= hab_e(hab_fmt_hours($rowHrs)) ?></td>
                                        <td>
                                            <span class="badge <?= $isIndep ? 'bg-success' : 'bg-secondary' ?>">
                                                <?= $isIndep ? 'Confirmed' : 'Pending' ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($isSigned): ?>
                                                <span class="badge bg-success">Signed</span>
                                                <?php if ($row['signed_date'] !== ''): ?>
                                                    <div class="text-muted small"><?= hab_e($row['signed_date']) ?></div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge bg-light text-dark border">Pending</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="print-only">
                                            <?= $isSigned ? 'Signed electronically' : '_____________________' ?>
                                        </td>
                                        <td class="no-print text-end text-nowrap">
                                            <?php if (!$isLdr && ($colLeader || $engLeaderCol)): ?>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= hab_e($csrfToken) ?>">
                                                    <input type="hidden" name="engagement_id" value="<?= (int)$engagementId ?>">
                                                    <input type="hidden" name="member_id" value="<?= (int)$row['team_id'] ?>">
                                                    <input type="hidden" name="target_user_id" value="<?= (int)$row['user_id'] ?>">
                                                    <button type="submit" name="set_leader" value="1" class="btn btn-outline-primary btn-sm" title="Set as Team Leader">
                                                        Make Leader
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <button type="button" class="btn btn-outline-secondary btn-sm"
                                                    data-bs-toggle="collapse" data-bs-target="#editRow<?= (int)$row['team_id'] ?>">
                                                Edit All
                                            </button>

                                            <form method="POST" class="d-inline" onsubmit="return confirm('Remove this team member from the engagement?');">
                                                <input type="hidden" name="csrf_token" value="<?= hab_e($csrfToken) ?>">
                                                <input type="hidden" name="engagement_id" value="<?= (int)$engagementId ?>">
                                                <input type="hidden" name="member_id" value="<?= (int)$row['team_id'] ?>">
                                                <button type="submit" name="remove_member" value="1" class="btn btn-outline-danger btn-sm">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <tr class="collapse no-print" id="editRow<?= (int)$row['team_id'] ?>">
                                        <td colspan="7" class="bg-light">
                                            <form method="POST" class="py-1">
                                                <input type="hidden" name="csrf_token" value="<?= hab_e($csrfToken) ?>">
                                                <input type="hidden" name="engagement_id" value="<?= (int)$engagementId ?>">
                                                <input type="hidden" name="member_id" value="<?= (int)$row['team_id'] ?>">

                                                <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
                                                    <div>
                                                        <label class="field-label">Member</label>
                                                        <select name="edit_user_id" class="form-select form-select-sm" style="width: 210px;">
                                                            <?php foreach ($activeUsers as $uOpt): ?>
                                                                <option value="<?= (int)$uOpt['user_id'] ?>" <?= (int)$row['user_id'] === (int)$uOpt['user_id'] ? 'selected' : '' ?>>
                                                                    <?= hab_e($uOpt['display_name']) ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>

                                                    <div>
                                                        <label class="field-label">Role</label>
                                                        <select name="edit_role" class="form-select form-select-sm" style="width: 175px;">
                                                            <?php foreach ($teamRoles as $roleOpt): ?>
                                                                <option value="<?= hab_e($roleOpt) ?>" <?= $row['engagement_role'] === $roleOpt ? 'selected' : '' ?>>
                                                                    <?= hab_e($roleOpt) ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>

                                                    <div>
                                                        <label class="field-label">Hours</label>
                                                        <input type="number" name="edit_hours" step="0.5" min="0" max="9999.9"
                                                               class="form-control form-control-sm eng-num"
                                                               value="<?= hab_e($rowHrs !== null ? (string)$rowHrs : '') ?>">
                                                    </div>

                                                    <div>
                                                        <label class="field-label">Assigned Date</label>
                                                        <input type="date" name="edit_date"
                                                               class="form-control form-control-sm eng-date"
                                                               value="<?= hab_e($row['assigned_date']) ?>">
                                                    </div>

                                                    <div style="flex: 1 1 180px;">
                                                        <label class="field-label">Scope / Notes</label>
                                                        <input type="text" name="edit_notes" maxlength="250"
                                                               class="form-control form-control-sm"
                                                               value="<?= hab_e($row['notes']) ?>">
                                                    </div>
                                                </div>

                                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                                    <div class="d-flex flex-wrap align-items-center gap-3">
                                                        <label class="form-check-label small mb-0">
                                                            <input type="checkbox" name="edit_leader" value="1" class="form-check-input me-1"
                                                                   <?= $isLdr ? 'checked' : '' ?>><strong>Team Leader</strong>
                                                        </label>
                                                        <label class="form-check-label small mb-0">
                                                            <input type="checkbox" name="edit_indep" value="1" class="form-check-input me-1"
                                                                   <?= $isIndep ? 'checked' : '' ?>>Indep. Confirmed
                                                        </label>
                                                        <label class="form-check-label small mb-0">
                                                            <input type="checkbox" name="edit_comp" value="1" class="form-check-input me-1"
                                                                   <?= $isComp ? 'checked' : '' ?>>Competence Verified
                                                        </label>
                                                        <label class="form-check-label small mb-0">
                                                            <input type="checkbox" name="edit_signed" value="1" class="form-check-input me-1"
                                                                   <?= $isSigned ? 'checked' : '' ?>>Member Signed Off
                                                        </label>
                                                    </div>

                                                    <button type="submit" name="update_member" value="1" class="btn btn-save btn-sm">
                                                        Save All Changes
                                                    </button>
                                                </div>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>