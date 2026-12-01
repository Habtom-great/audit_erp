
<?php
/**
 * ============================================================
 * KG CERTIFIED AUDIT FIRM
 * KNOWLEDGE & DOCUMENT MANAGEMENT CENTRE
 * PRIVATE STORAGE SETUP
 * ============================================================
 *
 * File:
 * htdocs/modules/knowledge_centre/setup_storage.php
 *
 * Run once, verify the result, then DELETE this file.
 */

declare(strict_types=1);

/* ------------------------------------------------------------
   1. LOAD ACCESS CONTROL
------------------------------------------------------------ */

require_once __DIR__ . '/../../includes/access_control.php';

kg_require_permission('knowledge_centre', 'manage_categories');

/* ------------------------------------------------------------
   2. CONFIGURATION
------------------------------------------------------------ */

$publicRoot = __DIR__;

/*
 * Expected structure:
 * /home/account/
 *     htdocs/
 *         modules/
 *             knowledge_centre/
 *     private_storage/
 *         knowledge_centre/
 *
 * dirname(__DIR__, 3) resolves the account root
 * from htdocs/modules/knowledge_centre.
 */

$accountRoot = dirname(__DIR__, 3);

$privateRoot = $accountRoot . DIRECTORY_SEPARATOR
             . 'private_storage' . DIRECTORY_SEPARATOR
             . 'knowledge_centre';

/* ------------------------------------------------------------
   3. FOLDER CREATION FUNCTION
------------------------------------------------------------ */

function kgCreateFolder(string $path, bool $private = false): array
{
    if (!is_dir($path)) {
        if (!@mkdir($path, 0750, true) && !is_dir($path)) {
            return [
                'success' => false,
                'message' => 'Could not create folder. Check hosting permissions.'
            ];
        }
    }

    if (!is_writable($path)) {
        return [
            'success' => false,
            'message' => 'Folder exists but is not writable.'
        ];
    }

    /*
     * Protect private folders from direct web access
     * when stored inside a web-accessible location.
     */

    if ($private) {
        $htaccess = $path . DIRECTORY_SEPARATOR . '.htaccess';

        $rules = "Require all denied\n";

        if (!file_exists($htaccess)) {
            @file_put_contents($htaccess, $rules);
        }
    }

    return [
        'success' => true,
        'message' => 'Folder ready and writable.'
    ];
}

/* ------------------------------------------------------------
   4. REQUIRED PRIVATE FOLDERS
------------------------------------------------------------ */

$folders = [
    'Private storage root' => $privateRoot,

    'Reference library' =>
        $privateRoot . '/reference_library',

    'Templates' =>
        $privateRoot . '/templates',

    'Contracts' =>
        $privateRoot . '/contracts',

    'Client documents' =>
        $privateRoot . '/client_documents',

    'Quality documents' =>
        $privateRoot . '/quality_documents',

    'Correspondence' =>
        $privateRoot . '/correspondence',

    'Administrative documents' =>
        $privateRoot . '/administrative',

    'Temporary uploads' =>
        $privateRoot . '/temporary'
];

/* ------------------------------------------------------------
   5. CREATE FOLDERS
------------------------------------------------------------ */

$results = [];

foreach ($folders as $name => $path) {
    $results[] = [
        'name' => $name,
        'path' => $path,
        'result' => kgCreateFolder($path, true)
    ];
}

/* ------------------------------------------------------------
   6. CREATE PRIVATE STORAGE PROTECTION FILE
------------------------------------------------------------ */

$rootProtection = $privateRoot . '/.htaccess';

if (is_dir($privateRoot) && !file_exists($rootProtection)) {
    @file_put_contents($rootProtection, "Require all denied\n");
}

/* ------------------------------------------------------------
   7. CREATE STORAGE CONFIGURATION
------------------------------------------------------------ */

$configFile = __DIR__ . '/storage_config.php';

$configCode = <<<'PHP'
<?php
/**
 * KG Audit ERP - Private Document Storage
 * Do not expose this file publicly.
 */
return [
    'storage_root' => __DIR__ . '/../../../private_storage/knowledge_centre',
    'max_upload_bytes' => 20 * 1024 * 1024
];
PHP;

$configResult = false;

if (!file_exists($configFile)) {
    $configResult = @file_put_contents($configFile, $configCode) !== false;
} else {
    $configResult = true;
}

/* ------------------------------------------------------------
   8. DISPLAY RESULTS
------------------------------------------------------------ */

$allSuccessful = true;

foreach ($results as $item) {
    if (!$item['result']['success']) {
        $allSuccessful = false;
    }
}

if (!$configResult) {
    $allSuccessful = false;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>KG Audit ERP - Storage Setup</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            margin: 0;
            padding: 30px;
            color: #253247;
        }

        .setup-container {
            max-width: 950px;
            margin: 20px auto;
            background: #fff;
            padding: 28px;
            border-radius: 12px;
            box-shadow: 0 4px 18px rgba(0,0,0,.07);
        }

        h2 {
            margin-top: 0;
            color: #17365d;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        th, td {
            padding: 12px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
            font-size: 14px;
        }

        th {
            background: #f1f5f9;
        }

        .success {
            color: #15803d;
            font-weight: bold;
        }

        .failed {
            color: #dc2626;
            font-weight: bold;
        }

        .notice {
            background: #fff7ed;
            border-left: 4px solid #ea580c;
            padding: 15px;
            margin-top: 22px;
        }

        .complete {
            background: #ecfdf5;
            border-left: 4px solid #16a34a;
            padding: 15px;
            margin-top: 22px;
        }

        code {
            overflow-wrap: anywhere;
        }
    </style>
</head>

<body>

<div class="setup-container">

    <h2>KG CERTIFIED AUDIT FIRM</h2>

    <p>Knowledge & Document Management Centre — Storage Setup</p>

    <?php if ($allSuccessful): ?>
        <div class="complete">
            <strong>Storage setup completed.</strong>
            <p>The required folders are ready and writable.</p>
        </div>
    <?php else: ?>
        <div class="notice">
            <strong>Some setup operations were unsuccessful.</strong>
            <p>Check the results below and contact your hosting provider if necessary.</p>
        </div>
    <?php endif; ?>

    <table>
        <thead>
            <tr>
                <th>Folder</th>
                <th>Result</th>
            </tr>
        </thead>

        <tbody>

        <?php foreach ($results as $item): ?>

            <tr>
                <td>
                    <?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>
                </td>

                <td class="<?= $item['result']['success'] ? 'success' : 'failed' ?>">
                    <?= htmlspecialchars($item['result']['message'], ENT_QUOTES, 'UTF-8') ?>
                </td>
            </tr>

        <?php endforeach; ?>

        <tr>
            <td>Storage configuration</td>
            <td class="<?= $configResult ? 'success' : 'failed' ?>">
                <?= $configResult ? 'Ready' : 'Could not create configuration file' ?>
            </td>
        </tr>

        </tbody>
    </table>

    <div class="notice">
        <strong>Security instruction</strong>
        <p>
            After confirming the setup, delete
            <code>setup_storage.php</code> from your hosting File Manager.
        </p>
        <p>
            Do not upload confidential documents until you have verified
            that the private storage directory cannot be accessed directly
            through a browser.
        </p>
    </div>

</div>

</body>
</html>
