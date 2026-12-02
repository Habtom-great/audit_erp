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

require_once __DIR__ . '/../../includes/auth.php';
require_login();

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/access_control.php';

if (!isset($conn) || !($conn instanceof PDO)) {
    error_log('HAB IT Solutions assign_team: Database connection unavailable.');
    http_response_code(500);
    exit('Database connection error. Please contact the administrator.');
}
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$canViewTeam = !function_exists('kg_has_permission')
    || kg_has_permission('engagements', 'view')
    || kg_has_permission('engagement_team', 'view');
if (!$canViewTeam) {
    http_response_code(403);
    exit('Access denied. You do not have permission to view engagement teams.');
}
$canEditTeam = !function_exists('kg_has_permission')
    || kg_has_permission('engagements', 'edit')
    || kg_has_permission('engagements', 'create')
    || kg_has_permission('engagement_team', 'edit');

$firmName = 'HAB IT Solutions';
$firmSubtitle = 'Audit & Assurance Quality Management (ISQM 1 / ISA 220)';

function hab_e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
    return $num === null ? '—' : number_format($num, 1);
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
    if (preg_match('/^[A-Za-z0-9_]+$/', $tableName) !== 1) {
        return false;
    }
    try {
        $db->query("SELECT 1 FROM `{$tableName}` LIMIT 1");
        return true;
    } catch (Throwable $e) {
        try {
            $stmt = $db->prepare('SHOW TABLES LIKE ?');
            $stmt->execute([$tableName]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable $inner) {
            error_log('HAB IT Solutions table check error (' . $tableName . '): ' . $inner->getMessage());
            return false;
        }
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
    if (!$canEditTeam) {
        $errors[] = 'You do not have permission to modify engagement team assignments.';
    } elseif ($postedToken === '' || !hash_equals($csrfToken, $postedToken)) {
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

$totalAllocatedHours = 0.0;
foreach ($teamRows as $tr) {
    $hVal = hab_parse_hours($tr['allocated_hours'] ?? null);
    if ($hVal !== null) {
        $totalAllocatedHours += $hVal;
    }
}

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
    if (!$listForSheet) {
        echo '<tr><td colspan="7" style="text-align:center;color:#64748b;">No team members assigned yet.</td></tr>';
    } else {
        foreach ($listForSheet as $m) {
            $mHrs = hab_parse_hours($m['allocated_hours'] ?? null);
            if ($mHrs !== null) {
                $sheetTotalHrs += $mHrs;
            }
            $indepLabel = !empty($m['independence_confirmed']) ? 'Confirmed' : 'Pending';
            $sigLabel = !empty($m['member_signed']) ? ('Signed' . (!empty($m['signed_date']) ? ' (' . $m['signed_date'] . ')' : '')) : 'Pending';
            $sigLine = !empty($m['member_signed']) ? 'Signed on file' : '_____________________';
            echo '<tr><td>' . ($n++) . '</td><td><strong>' . hab_e($m['member_name']) . '</strong>' . (!empty($m['is_team_leader']) ? ' [Leader]' : '') . '</td>';
            echo '<td>' . hab_e($m['engagement_role']) . '</td><td>' . hab_e(hab_fmt_hours($mHrs)) . '</td>';
            echo '<td>' . hab_e($indepLabel) . '</td><td>' . hab_e($sigLabel) . '</td><td>' . hab_e($sigLine) . '</td></tr>';
        }
        echo '<tr><td colspan="3" style="text-align:right;font-weight:700;background:#f8fafc;">Total Allocated Hours:</td>';
        echo '<td style="font-weight:700;background:#f8fafc;">' . hab_e(number_format($sheetTotalHrs, 1)) . '</td><td colspan="3" style="background:#f8fafc;"></td></tr>';
    }
    echo '</tbody></table>';
    echo '<div class="sec">Quality Management Authorization &amp; Approval</div>';
    echo '<table><thead><tr><th style="width:34%;">Authority Role</th><th style="width:33%;">Name</th><th style="width:33%;">Signature &amp; Date</th></tr></thead><tbody>';
    echo '<tr><td>Team Leader / Engagement Manager</td><td>' . hab_e($teamLeaderName) . '</td><td>___________________________</td></tr>';
    echo '<tr><td>Engagement Partner</td><td>' . hab_e($partnerName) . '</td><td>___________________________</td></tr>';
    echo '</tbody></table>';
    echo '<div style="font-size:10px;color:#64748b;margin-top:8px;">Generated by ' . hab_e($firmName) . ' on ' . date('Y-m-d H:i') . '</div>';
    echo '</div></body></html>';
    exit;
}

$pageTitle = 'HAB IT Solutions — Engagement Team Assignment';
require_once __DIR__ . '/../../includes/header-1.php';
?>
<style>
.at-wrap{max-width:1420px;margin:auto;padding:16px 12px 36px;font-size:13.5px}
.at-hero{background:linear-gradient(135deg,#0f1f38 0%,#1e3a5f 100%);color:#fff;border-radius:12px;padding:20px 24px;margin-bottom:18px;box-shadow:0 4px 14px rgba(15,31,56,.14)}
.at-card{background:#fff;border:1px solid #cbd5e1;border-radius:10px;margin-bottom:18px;box-shadow:0 1px 4px rgba(15,23,42,.04);overflow:hidden}
.at-card-h{background:#f8fafc;border-bottom:1px solid #e2e8f0;padding:11px 16px;font-weight:700;color:#0f1f38;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px}
.at-card-b{padding:16px}
.at-meta{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-top:14px}
.at-meta-item{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.18);border-radius:8px;padding:8px 12px}
.at-meta-item small{display:block;font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:#cbd5e1}
.at-meta-item strong{font-size:13.5px;color:#fff}
@media(max-width:900px){.at-meta{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media print{.no-print,.sidebar,.navbar{display:none!important}.at-wrap{padding:0;max-width:100%}}
</style>

<div class="at-wrap">
    <div class="at-hero">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <?= hab_firm_logo_markup(false) ?>
                <div>
                    <div class="small text-uppercase fw-semibold text-info"><?= hab_e($firmSubtitle) ?></div>
                    <h2 class="h4 fw-bold mb-1">Engagement Team Assignment &amp; Sign-Off Sheet</h2>
                    <div class="small text-white-50">
                        Ref: <strong class="text-white"><?= hab_e($refDisplay) ?></strong> ·
                        Client: <strong class="text-white"><?= hab_e((string)($engagement['company_name'] ?? 'N/A')) ?></strong>
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2 flex-wrap no-print">
                <a href="engagements.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left me-1"></i>Engagements</a>
                <a href="assign_team.php?id=<?= $engagementId ?>&download=sheet" class="btn btn-light btn-sm fw-semibold text-dark">
                    <i class="bi bi-download me-1"></i>Download Sheet (A4 / PDF)
                </a>
                <button type="button" class="btn btn-info btn-sm fw-semibold text-dark" onclick="window.print()">
                    <i class="bi bi-printer me-1"></i>Print
                </button>
            </div>
        </div>

        <div class="at-meta">
            <div class="at-meta-item">
                <small>Engagement Title</small>
                <strong><?= hab_e((string)($engagement['engagement_title'] ?? 'N/A')) ?></strong>
            </div>
            <div class="at-meta-item">
                <small>Lead Partner</small>
                <strong><?= hab_e($partnerName) ?></strong>
            </div>
            <div class="at-meta-item">
                <small>Assigned Team Leader</small>
                <strong><?= hab_e($teamLeaderName) ?></strong>
            </div>
            <div class="at-meta-item">
                <small>Team Size / Budget Hours</small>
                <strong><?= count($teamRows) ?> Members · <?= hab_e(number_format($totalAllocatedHours, 1)) ?> hrs</strong>
            </div>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= hab_e($flash['type']) ?> alert-dismissible fade show">
            <?= hab_e($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <strong>Please review the following:</strong>
            <ul class="mb-0 mt-1">
                <?php foreach ($errors as $err): ?>
                    <li><?= hab_e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (!$hasTeamTable): ?>
        <div class="alert alert-warning">The <code>engagement_team</code> table is not available in the database.</div>
    <?php else: ?>
        <?php if ($canEditTeam): ?>
        <div class="at-card no-print">
            <div class="at-card-h">
                <span><i class="bi bi-person-plus-fill text-primary me-2"></i>Assign Team Member</span>
                <span class="badge bg-light text-dark border">ISQM 1 / ISA 220 Compliance</span>
            </div>
            <div class="at-card-b">
                <form method="POST" action="assign_team.php?id=<?= $engagementId ?>">
                    <input type="hidden" name="csrf_token" value="<?= hab_e($csrfToken) ?>">
                    <input type="hidden" name="engagement_id" value="<?= $engagementId ?>">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Staff Member <span class="text-danger">*</span></label>
                            <select name="user_id" class="form-select form-select-sm" required>
                                <option value="">Select staff member...</option>
                                <?php foreach ($activeUsers as $u): ?>
                                    <option value="<?= (int)$u['user_id'] ?>" <?= (string)$u['user_id'] === $form['user_id'] ? 'selected' : '' ?>>
                                        <?= hab_e($u['display_name']) ?><?= $u['email'] !== '' ? ' (' . hab_e($u['email']) . ')' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold small">Engagement Role <span class="text-danger">*</span></label>
                            <select name="engagement_role" class="form-select form-select-sm" required>
                                <?php foreach ($teamRoles as $rName): ?>
                                    <option value="<?= hab_e($rName) ?>" <?= $form['engagement_role'] === $rName ? 'selected' : '' ?>>
                                        <?= hab_e($rName) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold small">Allocated Hours</label>
                            <input type="number" step="0.5" min="0" max="9999.9" name="allocated_hours" class="form-control form-control-sm" value="<?= hab_e($form['allocated_hours']) ?>" placeholder="e.g. 40.0">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold small">Assigned Date</label>
                            <input type="date" name="assigned_date" class="form-control form-control-sm" value="<?= hab_e($form['assigned_date']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Notes / Specific Responsibilities</label>
                            <input type="text" maxlength="250" name="notes" class="form-control form-control-sm" value="<?= hab_e($form['notes']) ?>" placeholder="Optional audit area or review focus">
                        </div>
                        <div class="col-md-6 d-flex align-items-end flex-wrap gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_team_leader" value="1" id="addLeader" <?= !empty($form['is_team_leader']) ? 'checked' : '' ?>>
                                <label class="form-check-label small fw-semibold" for="addLeader">Team Leader</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="independence_confirmed" value="1" id="addIndep" <?= !empty($form['independence_confirmed']) ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="addIndep">Independence</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="competence_confirmed" value="1" id="addComp" <?= !empty($form['competence_confirmed']) ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="addComp">Competence</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="member_signed" value="1" id="addSigned" <?= !empty($form['member_signed']) ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="addSigned">Signed Off</label>
                            </div>
                        </div>
                        <div class="col-12 text-end">
                            <button type="submit" name="add_member" value="1" class="btn btn-primary btn-sm px-4">
                                <i class="bi bi-check2-circle me-1"></i>Assign to Team
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <div class="at-card">
            <div class="at-card-h">
                <span><i class="bi bi-people-fill text-primary me-2"></i>Assigned Engagement Team</span>
                <span class="badge bg-secondary"><?= count($teamRows) ?> Assigned</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Team Member</th>
                            <th>Role</th>
                            <th>Hours</th>
                            <th>Independence</th>
                            <th>Competence</th>
                            <th>Sign-Off</th>
                            <th>Assigned Date</th>
                            <th>Notes</th>
                            <?php if ($canEditTeam): ?><th class="no-print text-end">Actions</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$teamRows): ?>
                        <tr>
                            <td colspan="<?= $canEditTeam ? 10 : 9 ?>" class="text-center text-muted py-4">
                                No team members assigned to this engagement yet.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($teamRows as $idx => $m): ?>
                            <tr>
                                <td><?= $idx + 1 ?></td>
                                <td>
                                    <strong><?= hab_e($m['member_name']) ?></strong>
                                    <?php if (!empty($m['is_team_leader'])): ?>
                                        <span class="badge bg-primary ms-1">Team Leader</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= hab_e($m['engagement_role']) ?></td>
                                <td><?= hab_e(hab_fmt_hours($m['allocated_hours'])) ?></td>
                                <td>
                                    <span class="badge bg-<?= !empty($m['independence_confirmed']) ? 'success' : 'secondary' ?>">
                                        <?= !empty($m['independence_confirmed']) ? 'Confirmed' : 'Pending' ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-<?= !empty($m['competence_confirmed']) ? 'success' : 'secondary' ?>">
                                        <?= !empty($m['competence_confirmed']) ? 'Confirmed' : 'Pending' ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($m['member_signed'])): ?>
                                        <span class="badge bg-success">Signed</span>
                                        <?php if ($m['signed_date'] !== ''): ?>
                                            <div class="small text-muted"><?= hab_e($m['signed_date']) ?></div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= hab_e($m['assigned_date'] !== '' ? $m['assigned_date'] : '—') ?></td>
                                <td class="small"><?= hab_e($m['notes'] !== '' ? $m['notes'] : '—') ?></td>
                                <?php if ($canEditTeam): ?>
                                <td class="no-print text-end text-nowrap">
                                    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#editMemberModal<?= (int)$m['team_id'] ?>">
                                        <i class="bi bi-pencil"></i> Edit
                                    </button>
                                    <?php if (empty($m['is_team_leader']) && $colLeader): ?>
                                        <form method="POST" action="assign_team.php?id=<?= $engagementId ?>" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= hab_e($csrfToken) ?>">
                                            <input type="hidden" name="engagement_id" value="<?= $engagementId ?>">
                                            <input type="hidden" name="member_id" value="<?= (int)$m['team_id'] ?>">
                                            <input type="hidden" name="target_user_id" value="<?= (int)$m['user_id'] ?>">
                                            <button type="submit" name="set_leader" value="1" class="btn btn-outline-secondary btn-sm" title="Make Team Leader">
                                                <i class="bi bi-star"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="POST" action="assign_team.php?id=<?= $engagementId ?>" class="d-inline" onsubmit="return confirm('Remove this team member from the engagement?');">
                                        <input type="hidden" name="csrf_token" value="<?= hab_e($csrfToken) ?>">
                                        <input type="hidden" name="engagement_id" value="<?= $engagementId ?>">
                                        <input type="hidden" name="member_id" value="<?= (int)$m['team_id'] ?>">
                                        <button type="submit" name="remove_member" value="1" class="btn btn-outline-danger btn-sm" title="Remove">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($canEditTeam): ?>
            <?php foreach ($teamRows as $m): ?>
            <div class="modal fade no-print" id="editMemberModal<?= (int)$m['team_id'] ?>" tabindex="-1">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <form method="POST" action="assign_team.php?id=<?= $engagementId ?>">
                            <input type="hidden" name="csrf_token" value="<?= hab_e($csrfToken) ?>">
                            <input type="hidden" name="engagement_id" value="<?= $engagementId ?>">
                            <input type="hidden" name="member_id" value="<?= (int)$m['team_id'] ?>">
                            <div class="modal-header">
                                <h5 class="modal-title fw-bold">Edit Team Assignment — <?= hab_e($m['member_name']) ?></h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Staff Member</label>
                                    <select name="edit_user_id" class="form-select form-select-sm" required>
                                        <?php foreach ($activeUsers as $u): ?>
                                            <option value="<?= (int)$u['user_id'] ?>" <?= (int)$u['user_id'] === (int)$m['user_id'] ? 'selected' : '' ?>>
                                                <?= hab_e($u['display_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Role</label>
                                    <select name="edit_role" class="form-select form-select-sm" required>
                                        <?php foreach ($teamRoles as $rName): ?>
                                            <option value="<?= hab_e($rName) ?>" <?= $m['engagement_role'] === $rName ? 'selected' : '' ?>>
                                                <?= hab_e($rName) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="row g-2 mb-2">
                                    <div class="col-6">
                                        <label class="form-label small fw-semibold">Allocated Hours</label>
                                        <input type="number" step="0.5" min="0" max="9999.9" name="edit_hours" class="form-control form-control-sm" value="<?= $m['allocated_hours'] !== null ? hab_e((string)$m['allocated_hours']) : '' ?>">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-semibold">Assigned Date</label>
                                        <input type="date" name="edit_date" class="form-control form-control-sm" value="<?= hab_e($m['assigned_date']) ?>">
                                    </div>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Notes</label>
                                    <input type="text" maxlength="250" name="edit_notes" class="form-control form-control-sm" value="<?= hab_e($m['notes']) ?>">
                                </div>
                                <div class="d-flex flex-wrap gap-3 mt-2">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="edit_leader" value="1" id="edLdr<?= (int)$m['team_id'] ?>" <?= !empty($m['is_team_leader']) ? 'checked' : '' ?>>
                                        <label class="form-check-label small fw-semibold" for="edLdr<?= (int)$m['team_id'] ?>">Team Leader</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="edit_indep" value="1" id="edInd<?= (int)$m['team_id'] ?>" <?= !empty($m['independence_confirmed']) ? 'checked' : '' ?>>
                                        <label class="form-check-label small" for="edInd<?= (int)$m['team_id'] ?>">Independence</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="edit_comp" value="1" id="edCmp<?= (int)$m['team_id'] ?>" <?= !empty($m['competence_confirmed']) ? 'checked' : '' ?>>
                                        <label class="form-check-label small" for="edCmp<?= (int)$m['team_id'] ?>">Competence</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="edit_signed" value="1" id="edSig<?= (int)$m['team_id'] ?>" <?= !empty($m['member_signed']) ? 'checked' : '' ?>>
                                        <label class="form-check-label small" for="edSig<?= (int)$m['team_id'] ?>">Signed Off</label>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="update_member" value="1" class="btn btn-primary btn-sm">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="at-card no-print">
            <div class="at-card-h">
                <span><i class="bi bi-file-text text-primary me-2"></i>Assignment Sheet Clauses &amp; Quality Instructions</span>
                <span class="small text-muted">Included in Printable / Downloadable Sheet</span>
            </div>
            <div class="at-card-b">
                <form method="POST" action="assign_team.php?id=<?= $engagementId ?>">
                    <input type="hidden" name="csrf_token" value="<?= hab_e($csrfToken) ?>">
                    <input type="hidden" name="engagement_id" value="<?= $engagementId ?>">
                    <?php foreach ($professionalTexts as $tKey => $tBody): ?>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="selected_texts[]" value="<?= hab_e($tKey) ?>" id="txt_<?= hab_e($tKey) ?>" <?= in_array($tKey, $sheetState['selected_keys'] ?? [], true) ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="txt_<?= hab_e($tKey) ?>"><?= hab_e($tBody) ?></label>
                        </div>
                    <?php endforeach; ?>
                    <div class="mt-3">
                        <label class="form-label small fw-semibold">Additional Custom Notes for Assignment Sheet</label>
                        <textarea name="custom_assignment_text" rows="2" maxlength="1000" class="form-control form-control-sm" placeholder="Optional engagement-specific instructions..."><?= hab_e($customSheetText) ?></textarea>
                    </div>
                    <?php if ($canEditTeam): ?>
                        <div class="text-end mt-3">
                            <button type="submit" name="save_sheet_texts" value="1" class="btn btn-outline-primary btn-sm">
                                Save Sheet Texts
                            </button>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer-1.php'; ?>