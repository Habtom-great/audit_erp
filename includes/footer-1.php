<?php
// ==========================================================
// HAB IT Solutions
// PROFESSIONAL AUDIT SYSTEM FOOTER
// File: includes/footer-1.php
// ==========================================================

if (!isset($kg1Escape) || !is_callable($kg1Escape)) {
    $kg1Escape = static function ($value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    };
}

$firmName = $firmName
    ?? (defined('FIRM_NAME') && trim((string)FIRM_NAME) !== ''
        ? trim((string)FIRM_NAME)
        : (!empty($_SESSION['firm_name']) ? trim((string)$_SESSION['firm_name']) : 'KG Certified Audit Firm'));

$firmLocation = defined('FIRM_LOCATION') && trim((string)FIRM_LOCATION) !== ''
    ? trim((string)FIRM_LOCATION)
    : (!empty($_SESSION['firm_location']) ? trim((string)$_SESSION['firm_location']) : 'Addis Ababa, Ethiopia');
?>

<style>
    .kg1-footer {
        width: 100%;
        margin-top: auto;
        padding: 9px 20px;
        background: #ffffff;
        border-top: 2px solid #c49a45;
        font-size: 11px;
        color: #64748b;
        box-sizing: border-box;
    }
    .kg1-footer-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
    }
    .kg1-footer-brand { color: #0f1f38; font-weight: 700; }
    .kg1-footer-meta { text-align: right; line-height: 1.4; }

    @media (max-width: 640px) {
        .kg1-footer { padding: 8px 14px; }
        .kg1-footer-row { flex-direction: column; align-items: flex-start; gap: 4px; }
        .kg1-footer-meta { text-align: left; }
    }
</style>

        </div>
        <!-- PAGE CONTENT END -->

        <footer class="kg1-footer">
            <div class="kg1-footer-row">
                <div>
                    <span class="kg1-footer-brand"><?= $kg1Escape($firmName) ?></span>
                    · <?= $kg1Escape($firmLocation) ?>
                    · &copy; <?= date('Y') ?> All rights reserved
                </div>
                <div class="kg1-footer-meta">
                    Audit ERP · HAB IT Solutions
                </div>
            </div>
        </footer>

    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>