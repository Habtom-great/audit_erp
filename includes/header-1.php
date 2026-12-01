<?php
// ======================================================
// HAB IT Solutions
// COMMON HEADER AND MAIN LAYOUT
// File: includes/header-1.php
// ======================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$firmName = defined('FIRM_NAME') && trim((string)FIRM_NAME) !== ''
    ? trim((string)FIRM_NAME)
    : (!empty($_SESSION['firm_name']) ? trim((string)$_SESSION['firm_name']) : 'KG Certified Audit Firm');

$firmTagline = defined('FIRM_TAGLINE') && trim((string)FIRM_TAGLINE) !== ''
    ? trim((string)FIRM_TAGLINE)
    : (!empty($_SESSION['firm_tagline']) ? trim((string)$_SESSION['firm_tagline']) : 'Smarter Auditing. Stronger Assurance.');

$kg1UserId = $_SESSION['user_id'] ?? '';
$kg1UserName = trim((string)($_SESSION['full_name'] ?? ''));
if ($kg1UserName === '') {
    $kg1UserName = (string)($_SESSION['username'] ?? 'Audit User');
}
$kg1JobTitle = $_SESSION['job_title'] ?? $_SESSION['title'] ?? $_SESSION['role'] ?? 'Audit User';

$kg1Escape = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};

$pageTitle = $pageTitle ?? 'Audit Management System';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $kg1Escape($pageTitle) ?> | <?= $kg1Escape($firmName) ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; width: 100%; min-height: 100%; }
        body {
            background: #f4f6f9;
            color: #1e293b;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
            font-size: 12.5px;
            overflow-x: hidden;
        }

        .kg1-layout { display: flex; flex-direction: row; align-items: stretch; width: 100%; min-height: 100vh; }
        .kg1-main { flex: 1 1 auto; min-width: 0; width: 0; display: flex; flex-direction: column; min-height: 100vh; }

        .kg1-topbar {
            width: 100%;
            min-height: 52px;
            padding: 7px 20px;
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .kg1-page-heading { min-width: 0; display: flex; align-items: baseline; gap: 10px; flex-wrap: wrap; }
        .kg1-page-title { margin: 0; color: #0f1f38; font-size: 16px; font-weight: 700; line-height: 1.25; }
        .kg1-page-subtitle { color: #64748b; font-size: 11px; white-space: nowrap; }

        .kg1-header-user {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 4px 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
        }
        .kg1-user-icon {
            width: 28px;
            height: 28px;
            min-width: 28px;
            border-radius: 50%;
            background: #0f1f38;
            color: #e5bd69;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
        }
        .kg1-header-user-name { color: #0f1f38; font-size: 12px; font-weight: 700; line-height: 1.2; }
        .kg1-header-user-details { color: #64748b; font-size: 10.5px; line-height: 1.25; margin-top: 1px; }
        .kg1-header-user-details strong { color: #1e293b; }

        .kg1-content { flex: 1 0 auto; width: 100%; min-width: 0; padding: 14px 20px 18px; }
        .kg1-content .table-responsive { max-width: 100%; overflow-x: auto; }
        .kg1-content img { max-width: 100%; height: auto; }

        @media (max-width: 768px) {
            .kg1-layout { flex-direction: column; }
            .kg1-main { width: 100%; min-height: auto; }
            .kg1-topbar { padding: 8px 14px; align-items: flex-start; }
            .kg1-page-title { font-size: 15px; }
            .kg1-page-subtitle { white-space: normal; }
            .kg1-content { padding: 12px 14px 16px; }
        }
    </style>
</head>

<body>
<div class="kg1-layout">
    <?php require __DIR__ . '/sidebar-1.php'; ?>

    <main class="kg1-main">
        <header class="kg1-topbar">
            <div class="kg1-page-heading">
                <h1 class="kg1-page-title"><?= $kg1Escape($pageTitle) ?></h1>
                <span class="kg1-page-subtitle"><?= $kg1Escape($firmName) ?> · <?= $kg1Escape($firmTagline) ?></span>
            </div>

            <div class="kg1-header-user">
                <div class="kg1-user-icon"><i class="bi bi-person-badge"></i></div>
                <div>
                    <div class="kg1-header-user-name"><?= $kg1Escape($kg1UserName) ?></div>
                    <div class="kg1-header-user-details">
                        ID: <strong><?= $kg1Escape($kg1UserId !== '' ? $kg1UserId : 'N/A') ?></strong>
                        · <?= $kg1Escape($kg1JobTitle) ?>
                    </div>
                </div>
            </div>
        </header>

        <div class="kg1-content">