

<?php
// ======================================
// HAB AUDIT ERP - PROFESSIONAL SIDEBAR
// ======================================

$current_page = basename($_SERVER['PHP_SELF']);

$menu_items = [
    [
        'title' => 'Dashboard',
        'url' => '/modules/dashboard/index.php',
        'icon' => 'fa-gauge-high'
    ],
    [
        'title' => 'Clients',
        'url' => '/modules/clients/clients.php',
        'icon' => 'fa-users'
    ],
    [
        'title' => 'Engagements',
        'url' => '/modules/engagements/engagements.php',
        'icon' => 'fa-briefcase'
    ],
    [
        'title' => 'Audit Planning',
        'url' => '/modules/planning/audit_planning_dashboard.php',
        'icon' => 'fa-diagram-project'
    ],
    [
        'title' => 'Risk Assessment',
        'url' => '/modules/risks/risk_dashboard.php',
        'icon' => 'fa-triangle-exclamation'
    ],
    [
        'title' => 'Findings',
        'url' => '/modules/findings/findings.php',
        'icon' => 'fa-magnifying-glass-chart'
    ],
    [
        'title' => 'Working Papers',
        'url' => '/modules/working_papers/list.php',
        'icon' => 'fa-folder-open'
    ],
    [
        'title' => 'Reports',
        'url' => '/modules/reports/audit_report.php',
        'icon' => 'fa-chart-column'
    ],
    [
        'title' => 'Workflow',
        'url' => '/modules/workflow/workflow_dashboard.php',
        'icon' => 'fa-sitemap'
    ]
];

$base_url = 'https://visionary.iceiy.com';
?>

<style>
/* ======================================
   SIDEBAR DESIGN
====================================== */

.hab-sidebar {
    background: #142238;
    color: #ffffff;
    min-height: 100vh;
    padding: 18px 12px;
    width: 100%;
}

.hab-sidebar .brand {
    padding: 8px 5px 20px;
    text-align: center;
    border-bottom: 1px solid rgba(255,255,255,.12);
    margin-bottom: 18px;
}

.hab-sidebar .brand-icon {
    font-size: 25px;
    color: #60a5fa;
    margin-bottom: 5px;
}

.hab-sidebar .brand h5 {
    font-size: 15px;
    font-weight: 700;
    margin: 0;
    letter-spacing: .3px;
}

.hab-sidebar .brand small {
    font-size: 10px;
    color: #a9b8cc;
}

.hab-sidebar .menu-label {
    font-size: 10px;
    font-weight: 700;
    color: #8fa3bd;
    text-transform: uppercase;
    letter-spacing: 1px;
    padding: 5px 12px 9px;
}

.hab-sidebar .nav-link {
    display: flex;
    align-items: center;
    gap: 11px;
    color: #cbd5e1;
    font-size: 12.5px;
    font-weight: 500;
    padding: 10px 12px;
    margin-bottom: 4px;
    border-radius: 6px;
    transition: all .2s ease;
}

.hab-sidebar .nav-link i {
    width: 17px;
    text-align: center;
    font-size: 14px;
}

.hab-sidebar .nav-link:hover {
    background: rgba(255,255,255,.09);
    color: #ffffff;
    transform: translateX(2px);
}

.hab-sidebar .nav-link.active {
    background: #2563eb;
    color: #ffffff;
    font-weight: 600;
    box-shadow: 0 3px 8px rgba(0,0,0,.15);
}

.hab-sidebar .sidebar-bottom {
    border-top: 1px solid rgba(255,255,255,.12);
    margin-top: 22px;
    padding-top: 12px;
}

.hab-sidebar .logout-link {
    color: #fca5a5 !important;
}

.hab-sidebar .logout-link:hover {
    background: rgba(239,68,68,.15);
    color: #ffffff !important;
}

@media (max-width: 767px) {
    .hab-sidebar {
        min-height: auto;
        padding: 12px;
    }

    .hab-sidebar .brand {
        padding-bottom: 12px;
        margin-bottom: 10px;
    }
}
</style>

<aside class="col-md-2 col-lg-2 p-0">
    <div class="hab-sidebar">

        <!-- BRAND -->
        <div class="brand">
            <div class="brand-icon">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <h5>HAB AUDIT ERP</h5>
            <small>Audit Management System</small>
        </div>

        <!-- MAIN NAVIGATION -->
        <div class="menu-label">Main Menu</div>

        <ul class="nav flex-column">

            <?php foreach ($menu_items as $item): ?>
                <?php
                $active = ($current_page === basename($item['url']));
                ?>
                <li class="nav-item">
                    <a class="nav-link <?= $active ? 'active' : '' ?>"
                       href="<?= $base_url . $item['url'] ?>">
                        <i class="fa-solid <?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                        <span><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?></span>
                    </a>
                </li>
            <?php endforeach; ?>

        </ul>

        <!-- LOGOUT -->
        <div class="sidebar-bottom">
            <a class="nav-link logout-link" href="<?= $base_url ?>/logout.php"
               onclick="return confirm('Are you sure you want to log out?');">
                <i class="fa-solid fa-right-from-bracket"></i>
                <span>Logout</span>
            </a>
        </div>

    </div>
</aside>
