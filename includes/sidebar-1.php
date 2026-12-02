<?php
/**
 * HAB IT Solutions — Compact ERP Sidebar (includes/sidebar-1.php)
 */
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/access_control.php';

$escape = static fn($v): string => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');

$scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '');
$scriptDir = str_replace('\\', '/', dirname($scriptName));
$modPos = strpos($scriptDir, '/modules/');
$basePath = '';
if ($modPos !== false) {
    $basePath = rtrim(substr($scriptDir, 0, $modPos), '/');
} elseif ($scriptDir !== '' && $scriptDir !== '/' && $scriptDir !== '.') {
    $basePath = rtrim($scriptDir, '/');
}

$normalizePath = static function ($p) use ($basePath): string {
    $path = '/' . trim(parse_url((string)$p, PHP_URL_PATH) ?: '/', '/');
    if ($basePath !== '' && strpos($path, $basePath . '/') === 0) {
        $path = substr($path, strlen($basePath));
        $path = $path === '' ? '/' : $path;
    } elseif ($basePath !== '' && $path === $basePath) {
        $path = '/';
    }
    return $path;
};

$withBase = static fn(string $p): string => ($p !== '' && $p[0] === '/') ? ($basePath . $p) : $p;

$currentPath = $normalizePath($_SERVER['REQUEST_URI'] ?? '/');
$currentQuery = [];
parse_str((string)(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY) ?? ''), $currentQuery);

$matchesModuleRoute = static function (string $current, array $candidates) use ($normalizePath): bool {
    foreach ($candidates as $cand) {
        $norm = $normalizePath($cand);
        if ($norm === '/') { if ($current === '/') return true; continue; }
        if ($current === $norm) return true;
        $dir = rtrim(dirname($norm), '/');
        if ($dir !== '' && $dir !== '/' && strpos($current . '/', $dir . '/') === 0) return true;
    }
    return false;
};

$canView = static fn($mod, string $perm = 'view'): bool => function_exists('kg_has_permission') && kg_has_permission($mod, $perm);

$firmName = defined('FIRM_NAME') && trim((string)FIRM_NAME) !== '' ? trim((string)FIRM_NAME) : (!empty($_SESSION['firm_name']) ? trim((string)$_SESSION['firm_name']) : 'HAB IT Solutions');
$firmTagline = defined('FIRM_TAGLINE') && trim((string)FIRM_TAGLINE) !== '' ? trim((string)FIRM_TAGLINE) : (!empty($_SESSION['firm_tagline']) ? trim((string)$_SESSION['firm_tagline']) : 'Audit, ERP & Assurance Suite');
$rawLogo = defined('FIRM_LOGO_URL') && trim((string)FIRM_LOGO_URL) !== '' ? trim((string)FIRM_LOGO_URL) : (!empty($_SESSION['firm_logo_url']) ? trim((string)$_SESSION['firm_logo_url']) : '/assets/images/hab-logo.png');
$firmLogo = $withBase($rawLogo);

$sidebarName = '';
foreach (['full_name', 'name', 'username'] as $k) {
    if (!empty($_SESSION[$k])) { $sidebarName = (string)$_SESSION[$k]; break; }
}
$sidebarRole = (string)($_SESSION['role'] ?? '');
$sidebarInitials = '';
if ($sidebarName !== '') {
    foreach (array_slice(preg_split('/\s+/', trim($sidebarName)), 0, 2) as $part) {
        $sidebarInitials .= function_exists('mb_substr') ? mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(substr($part, 0, 1));
    }
}

$activePlanId = isset($planId) && (int)$planId > 0
    ? (int)$planId
    : (isset($currentQuery['plan_id']) && (int)$currentQuery['plan_id'] > 0
        ? (int)$currentQuery['plan_id']
        : (int)($_SESSION['fs_plan_id'] ?? 0));
$planQuery = $activePlanId > 0 ? '&plan_id=' . $activePlanId : '';

$candidateEngagementId = 0;
foreach ([
    $engagementId ?? null,
    $id ?? null,
    $currentQuery['id'] ?? null,
    $currentQuery['engagement_id'] ?? null,
    $_POST['engagement_id'] ?? null,
] as $rawEngId) {
    if (is_numeric($rawEngId) && (int)$rawEngId > 0) {
        $candidateEngagementId = (int)$rawEngId;
        break;
    }
}
if ($candidateEngagementId > 0) {
    $_SESSION['active_engagement_id'] = $candidateEngagementId;
}
$activeEngagementId = $candidateEngagementId > 0
    ? $candidateEngagementId
    : (int)($_SESSION['active_engagement_id'] ?? 0);

$buildEngagementUrl = static function (string $baseUrl) use ($activeEngagementId, $withBase): string {
    $url = $baseUrl;
    if ($activeEngagementId > 0) {
        $sep = strpos($url, '?') !== false ? '&' : '?';
        $url .= $sep . 'id=' . $activeEngagementId;
    }
    return $withBase($url);
};

$accountsDashPath = '/modules/Financial_Statements/accounts_dashboard.php';
$fsStatementsPath = '/modules/Financial_Statements/financial_statements.php';
$notesAccountsPath = '/modules/Financial_Statements/notes_to_the_accounts.php';
$workingsPath = '/modules/Financial_Statements/accounts_workings.php';

$accountsDashUrl  = $withBase($accountsDashPath . ($activePlanId > 0 ? '?plan_id=' . $activePlanId : ''));
$fsStatementsUrl  = $withBase($fsStatementsPath . '?tab=fs' . $planQuery);
$notesAccountsUrl = $withBase($notesAccountsPath . ($activePlanId > 0 ? '?plan_id=' . $activePlanId : ''));
$workingsUrl      = $withBase($workingsPath . '?tab=fs' . $planQuery);

$menuItems = [
    ['section' => 'Overview', 'title' => 'Dashboard', 'icon' => 'bi-speedometer2', 'module' => 'dashboard', 'url' => $withBase('/modules/dashboard/index.php')],
    [
        'section' => 'Practice Management',
        'title' => 'Clients',
        'icon' => 'bi-people',
        'module' => 'clients',
        'view' => $withBase('/modules/clients/clients_list.php'),
        'create' => $withBase('/modules/clients/add_client.php'),
        'tasks' => [
            ['title' => 'Client Dashboard', 'icon' => 'bi-speedometer', 'url' => $withBase('/modules/clients/client_dashboard.php')],
        ],
        'pages' => ['/modules/clients/clients.php', '/modules/clients/client_dashboard.php', '/modules/clients/view_client.php'],
    ],
    [
        'section' => 'Practice Management',
        'title' => 'Engagements',
        'icon' => 'bi-briefcase',
        'module' => 'engagements',
        'view' => $withBase('/modules/engagements/engagements.php'),
        'create' => $withBase('/modules/engagements/new_engagement.php'),
        'tasks' => [
            ['title' => 'Engagement Letter', 'icon' => 'bi-file-earmark-check', 'url' => $buildEngagementUrl('/modules/engagements/engagement_letter.php')],
            ['title' => 'Assign Team', 'icon' => 'bi-person-lines-fill', 'url' => $buildEngagementUrl('/modules/engagements/assign_team.php')],
            ['title' => 'Engagement Documents', 'icon' => 'bi-folder2-open', 'url' => $buildEngagementUrl('/modules/engagements/engagement_documents.php')],
            ['title' => 'Engagement Completion', 'icon' => 'bi-check2-circle', 'url' => $buildEngagementUrl('/modules/engagements/engagement_completion.php')],
        ],
        'pages' => ['/modules/engagements/view_engagement.php', '/modules/engagements/edit_engagement.php', '/modules/engagements/engagement_letter.php', '/modules/engagements/assign_team.php', '/modules/engagements/engagement_documents.php', '/modules/engagements/engagement_completion.php'],
    ],
    [
        'section' => 'Audit Execution',
        'title' => 'Audit Planning',
        'icon' => 'bi-calendar-check',
        'module' => 'planning',
        'view' => $withBase('/modules/planning/audit_planning_dashboard.php'),
        'create' => $withBase('/modules/planning/create_plan.php'),
        'tasks' => [
            ['title' => 'Planning Checklist', 'icon' => 'bi-list-check', 'url' => $withBase('/modules/planning/planning_checklist.php')],
        ],
        'pages' => ['/modules/planning/view_plan.php', '/modules/planning/planning_checklist.php'],
    ],
    [
        'section' => 'Audit Execution',
        'title' => 'Risk Assessment',
        'icon' => 'bi-shield-check',
        'module' => 'risk_assessment',
        'view' => $withBase('/modules/risks/risk_dashboard.php'),
        'create' => $withBase('/modules/risks/risk_assessment.php'),
        'tasks' => [
            ['title' => 'Risk Register', 'icon' => 'bi-table', 'url' => $withBase('/modules/risks/risk_register.php')],
        ],
        'pages' => ['/modules/risks/risk_register.php', '/modules/risks/view_risk.php', '/modules/risks/edit_risk.php'],
    ],
    ['section' => 'Audit Execution', 'title' => 'Audit Findings', 'icon' => 'bi-exclamation-triangle', 'module' => 'findings', 'view' => $withBase('/modules/findings/findings_dashboard.php'), 'create' => $withBase('/modules/findings/add_findings.php')],
    ['section' => 'Audit Execution', 'title' => 'Working Papers', 'icon' => 'bi-journal-text', 'module' => 'working_papers', 'view' => $withBase('/modules/working_papers/list.php'), 'create' => $withBase('/modules/working_papers/create_workingpaper.php')],

    [
        'section'      => 'Accounts & Financial Reporting',
        'title'        => 'Accounts Dashboard',
        'icon'         => 'bi-grid-1x2',
        'module'       => 'reports',
        'url'          => $accountsDashUrl,
        'exact_active' => ($currentPath === $normalizePath($accountsDashPath)),
    ],
    [
        'section'      => 'Accounts & Financial Reporting',
        'title'        => 'Financial Statements',
        'icon'         => 'bi-file-earmark-spreadsheet',
        'module'       => 'reports',
        'url'          => $fsStatementsUrl,
        'exact_active' => ($currentPath === $normalizePath($fsStatementsPath)),
    ],
    [
        'section'      => 'Accounts & Financial Reporting',
        'title'        => 'Notes to the Accounts',
        'icon'         => 'bi-card-text',
        'module'       => 'reports',
        'url'          => $notesAccountsUrl,
        'exact_active' => ($currentPath === $normalizePath($notesAccountsPath)),
    ],
    [
        'section'      => 'Accounts & Financial Reporting',
        'title'        => 'Workings',
        'icon'         => 'bi-calculator',
        'module'       => 'reports',
        'url'          => $workingsUrl,
        'exact_active' => ($currentPath === $normalizePath($workingsPath)),
    ],

    [
        'section' => 'Quality and Reporting',
        'title' => 'Master Monitoring Suite',
        'icon' => 'bi-clipboard2-data',
        'module' => 'monitoring',
        'view' => $withBase('/modules/audit_performance_monitoring/monitoring_dashboard.php'),
        'create' => $withBase('/modules/audit_performance_monitoring/create_monitoring.php'),
        'tasks' => [
            ['title' => 'Engagement Monitoring', 'icon' => 'bi-bar-chart-steps', 'url' => $withBase('/modules/audit_performance_monitoring/engagement_monitoring.php')],
        ],
        'pages' => ['/modules/audit_performance_monitoring/engagement_monitoring.php', '/modules/audit_performance_monitoring/form_detail.php', '/modules/audit_performance_monitoring/view_monitoring.php', '/modules/audit_performance_monitoring/edit_monitoring.php'],
    ],
    ['section' => 'Quality and Reporting', 'title' => 'Audit Reports', 'icon' => 'bi-file-earmark-text', 'module' => 'reports', 'url' => $withBase('/modules/reports/audit_report.php')],
    ['section' => 'Workflow', 'title' => 'Workflow Dashboard', 'icon' => 'bi-diagram-3', 'module' => 'workflow', 'url' => $withBase('/modules/workflow/workflow_dashboard.php')],
];

$sections = [];
foreach ($menuItems as $item) {
    if (!$canView($item['module'], 'view')) continue;
    if (!empty($item['url'])) {
        if (array_key_exists('exact_active', $item)) {
            $item['active'] = (bool)$item['exact_active'];
        } else {
            $routeCandidates = array_merge([$item['url']], $item['pages'] ?? []);
            $item['active'] = $matchesModuleRoute($currentPath, $routeCandidates);
        }
        $sections[$item['section']][] = $item;
        continue;
    }
    $actions = [['title' => 'View Records', 'icon' => 'bi-list-ul', 'url' => $item['view']]];
    if (!empty($item['create']) && $canView($item['module'], 'create')) {
        $actions[] = ['title' => 'Create New', 'icon' => 'bi-plus-circle', 'url' => $item['create']];
    }
    foreach ($item['tasks'] ?? [] as $task) {
        $taskPerm = $task['perm'] ?? 'view';
        if (!empty($task['url']) && $canView($item['module'], $taskPerm)) {
            $actions[] = $task;
        }
    }
    $modulePaths = array_merge([$item['view']], !empty($item['create']) ? [$item['create']] : [], $item['pages'] ?? []);
    $item['active'] = $matchesModuleRoute($currentPath, $modulePaths);
    if (count($actions) === 1) {
        $item['url'] = $actions[0]['url'];
    } else {
        $item['actions'] = $actions;
    }
    $sections[$item['section']][] = $item;
}

$adminLinks = [
    ['title' => 'User Management', 'icon' => 'bi-person-gear', 'url' => $withBase('/modules/administration/users.php'), 'module' => 'users'],
    ['title' => 'Role Management', 'icon' => 'bi-shield-lock', 'url' => $withBase('/modules/administration/roles.php'), 'module' => 'roles'],
    ['title' => 'Permissions Matrix', 'icon' => 'bi-key', 'url' => $withBase('/modules/administration/permissions.php'), 'module' => 'permissions'],
];
$visibleAdminLinks = [];
$adminIsActive = false;
foreach ($adminLinks as $link) {
    if (!$canView($link['module'], 'view')) continue;
    $link['active'] = ($currentPath === $normalizePath($link['url']));
    if ($link['active']) $adminIsActive = true;
    $visibleAdminLinks[] = $link;
}
?>
<style>
.kg-sidebar,.kg-sidebar *{box-sizing:border-box}
.kg-sidebar{--kg-bg:#0f1d31;--kg-bg-2:#15263d;--kg-line:rgba(255,255,255,.08);--kg-gold:#d8ad58;--kg-gold-light:#f0cf86;--kg-text:#d3dcea;--kg-muted:#8da0b7;width:248px;min-width:248px;flex:0 0 248px;height:100vh;position:sticky;top:0;align-self:flex-start;display:flex;flex-direction:column;overflow-x:hidden;overflow-y:auto;background:var(--kg-bg);color:#fff;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;font-size:12px;z-index:100;scrollbar-width:thin;scrollbar-color:#3b4d66 var(--kg-bg);box-shadow:2px 0 14px rgba(0,0,0,.10)}
.kg-sidebar::-webkit-scrollbar{width:5px}.kg-sidebar::-webkit-scrollbar-thumb{background:#3b4d66;border-radius:10px}
.kg-brand{display:flex;align-items:center;gap:10px;padding:14px;background:var(--kg-bg-2);border-bottom:1px solid var(--kg-line)}
.kg-brand-logo,.kg-brand-mark{width:38px;height:38px;flex:0 0 38px;border-radius:8px}
.kg-brand-logo{object-fit:contain;background:#fff;padding:3px}
.kg-brand-mark{display:none;place-items:center;background:rgba(216,173,88,.16);border:1px solid rgba(216,173,88,.45);color:var(--kg-gold-light);font-size:18px}
.kg-brand-text{min-width:0}.kg-brand-text h4{margin:0;color:#fff;font-size:13px;font-weight:700;letter-spacing:.2px;line-height:1.25}
.kg-brand-text p{margin:2px 0 0;color:var(--kg-gold-light);font-size:10.5px;line-height:1.25}
.kg-nav{flex:1;padding:6px 10px 14px}
.kg-nav-heading{padding:12px 8px 4px;color:var(--kg-muted);font-size:9.5px;font-weight:700;letter-spacing:.9px;text-transform:uppercase}
.kg-nav-link,.kg-nav-group summary{position:relative;min-height:34px;padding:6px 10px;margin:1px 0;display:flex;align-items:center;gap:9px;color:var(--kg-text);text-decoration:none;border-radius:6px;font-size:12px;font-weight:500;line-height:1.3;cursor:pointer;transition:background .18s ease,color .18s ease}
.kg-nav-link>i,.kg-nav-group summary>i:first-child{width:16px;flex:0 0 16px;text-align:center;font-size:13.5px;color:#9fb0c5}
.kg-nav-link span,.kg-nav-group summary span{min-width:0;flex:1}
.kg-nav-link:hover,.kg-nav-group summary:hover{background:rgba(255,255,255,.06);color:#fff}
.kg-nav-link:hover>i,.kg-nav-group summary:hover>i:first-child{color:var(--kg-gold-light)}
.kg-nav-link.active,.kg-nav-group summary.active{background:rgba(216,173,88,.14);color:var(--kg-gold-light);font-weight:600}
.kg-nav-link.active::before,.kg-nav-group summary.active::before{content:"";position:absolute;left:-10px;top:6px;bottom:6px;width:3px;border-radius:0 3px 3px 0;background:var(--kg-gold)}
.kg-nav-link.active>i,.kg-nav-group summary.active>i:first-child{color:var(--kg-gold)}
.kg-nav-group{margin:1px 0}.kg-nav-group summary{list-style:none}.kg-nav-group summary::-webkit-details-marker{display:none}
.kg-nav-caret{width:auto!important;flex:0 0 auto!important;color:#7f93ab!important;font-size:10px!important;transition:transform .2s ease}
.kg-nav-group[open] .kg-nav-caret{transform:rotate(180deg)}
.kg-submenu{margin:2px 0 6px 16px;padding:1px 0 1px 10px;border-left:1px solid rgba(255,255,255,.14)}
.kg-submenu a{display:flex;align-items:center;gap:7px;padding:5px 9px;margin:1px 0;color:#aebdd0;font-size:11.5px;line-height:1.3;text-decoration:none;border-radius:5px;transition:background .18s ease,color .18s ease}
.kg-submenu a i{font-size:11.5px;color:#8da0b7}
.kg-submenu a:hover{color:#fff;background:rgba(255,255,255,.06)}
.kg-submenu a.active{color:var(--kg-gold-light);background:rgba(216,173,88,.12);font-weight:600}.kg-submenu a.active i{color:var(--kg-gold)}
.kg-sidebar-footer{margin-top:auto;padding:10px;background:rgba(0,0,0,.14);border-top:1px solid var(--kg-line)}
.kg-user{display:flex;align-items:center;gap:9px;padding:4px 4px 8px}
.kg-user-avatar{width:32px;height:32px;flex:0 0 32px;border-radius:50%;display:grid;place-items:center;background:rgba(216,173,88,.18);border:1px solid rgba(216,173,88,.5);color:var(--kg-gold-light);font-size:11.5px;font-weight:700;letter-spacing:.4px}
.kg-user-info{min-width:0}.kg-user-info strong{display:block;color:#fff;font-size:12px;font-weight:600;line-height:1.25;overflow-wrap:anywhere}
.kg-user-info small{display:block;color:var(--kg-muted);font-size:10.5px;margin-top:1px;overflow-wrap:anywhere}
.kg-logout{min-height:32px;padding:6px 10px;display:flex;align-items:center;gap:8px;color:#f2b8b8;text-decoration:none;font-size:11.5px;font-weight:500;border:1px solid rgba(242,184,184,.25);border-radius:6px;transition:background .18s ease,color .18s ease}
.kg-logout:hover{background:rgba(220,70,70,.16);color:#fff}.kg-logout i{font-size:13.5px}
.kg-sidebar-version{padding:8px 2px 0;color:#6f8199;text-align:center;font-size:10px}
.kg-sidebar a:focus-visible,.kg-sidebar summary:focus-visible{outline:2px solid var(--kg-gold-light);outline-offset:2px}
@media (prefers-reduced-motion:reduce){.kg-sidebar *{transition:none!important}}
@media print{.kg-sidebar{display:none!important}}
@media (max-width:768px){.kg-sidebar{position:relative;width:100%;min-width:100%;flex:0 0 100%;height:auto;max-height:none;min-height:0}.kg-brand{padding:12px 14px}.kg-nav-link.active::before,.kg-nav-group summary.active::before{left:-10px}}
</style>

<aside class="kg-sidebar" aria-label="HAB ERP sidebar">
    <div class="kg-brand">
        <img src="<?= $escape($firmLogo) ?>" alt="<?= $escape($firmName) ?> logo" class="kg-brand-logo" onerror="this.style.display='none';this.nextElementSibling.style.display='grid';">
        <span class="kg-brand-mark" aria-hidden="true"><i class="bi bi-shield-check"></i></span>
        <div class="kg-brand-text">
            <h4><?= $escape($firmName) ?></h4>
            <p><?= $escape($firmTagline) ?></p>
        </div>
    </div>

    <nav class="kg-nav" aria-label="Main navigation">
        <?php foreach ($sections as $sectionTitle => $sectionItems): ?>
            <div class="kg-nav-heading"><?= $escape($sectionTitle) ?></div>
            <?php foreach ($sectionItems as $item): ?>
                <?php if (!empty($item['actions'])): ?>
                    <details class="kg-nav-group" <?= $item['active'] ? 'open' : '' ?>>
                        <summary class="<?= $item['active'] ? 'active' : '' ?>">
                            <i class="bi <?= $escape($item['icon']) ?>"></i>
                            <span><?= $escape($item['title']) ?></span>
                            <i class="bi bi-chevron-down kg-nav-caret"></i>
                        </summary>
                        <div class="kg-submenu">
                            <?php foreach ($item['actions'] as $action): ?>
                                <?php $actionActive = ($currentPath === $normalizePath($action['url'])); ?>
                                <a href="<?= $escape($action['url']) ?>" class="<?= $actionActive ? 'active' : '' ?>" <?= $actionActive ? 'aria-current="page"' : '' ?>>
                                    <i class="bi <?= $escape($action['icon']) ?>"></i><?= $escape($action['title']) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </details>
                <?php else: ?>
                    <a href="<?= $escape($item['url']) ?>" class="kg-nav-link <?= $item['active'] ? 'active' : '' ?>" <?= $item['active'] ? 'aria-current="page"' : '' ?>>
                        <i class="bi <?= $escape($item['icon']) ?>"></i><span><?= $escape($item['title']) ?></span>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endforeach; ?>

        <?php if (!empty($visibleAdminLinks)): ?>
            <div class="kg-nav-heading">System</div>
            <details class="kg-nav-group" <?= $adminIsActive ? 'open' : '' ?>>
                <summary class="<?= $adminIsActive ? 'active' : '' ?>">
                    <i class="bi bi-gear-wide-connected"></i><span>Administration</span><i class="bi bi-chevron-down kg-nav-caret"></i>
                </summary>
                <div class="kg-submenu">
                    <?php foreach ($visibleAdminLinks as $link): ?>
                        <a href="<?= $escape($link['url']) ?>" class="<?= $link['active'] ? 'active' : '' ?>" <?= $link['active'] ? 'aria-current="page"' : '' ?>>
                            <i class="bi <?= $escape($link['icon']) ?>"></i><?= $escape($link['title']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endif; ?>
    </nav>

    <div class="kg-sidebar-footer">
        <?php if ($sidebarName !== '' || $sidebarRole !== ''): ?>
            <div class="kg-user">
                <div class="kg-user-avatar" aria-hidden="true">
                    <?php if ($sidebarInitials !== ''): ?>
                        <?= $escape($sidebarInitials) ?>
                    <?php else: ?>
                        <i class="bi bi-person-fill"></i>
                    <?php endif; ?>
                </div>
                <div class="kg-user-info">
                    <?php if ($sidebarName !== ''): ?><strong><?= $escape($sidebarName) ?></strong><?php endif; ?>
                    <?php if ($sidebarRole !== ''): ?><small><?= $escape($sidebarRole) ?></small><?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        <a href="<?= $escape($withBase('/logout.php')) ?>" class="kg-logout"><i class="bi bi-box-arrow-right"></i><span>Sign Out</span></a>
        <div class="kg-sidebar-version"><?= $escape($firmName) ?> &middot; &copy; <?= date('Y') ?></div>
    </div>
</aside>
