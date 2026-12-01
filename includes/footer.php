

<?php
// ======================================================
// HAB AUDIT SOFTWARE SOLUTIONS - GLOBAL FOOTER
// ======================================================
$footerYear = date('Y');

// Replace these placeholders with your official social profile URLs.
$socialLinks = [
    ['name' => 'LinkedIn',  'icon' => 'bi-linkedin',  'url' => '#'],
    ['name' => 'YouTube',   'icon' => 'bi-youtube',   'url' => '#'],
    ['name' => 'Facebook',  'icon' => 'bi-facebook',  'url' => '#'],
    ['name' => 'X',         'icon' => 'bi-twitter-x', 'url' => '#'],
    ['name' => 'Telegram',  'icon' => 'bi-telegram',  'url' => '#'],
    ['name' => 'Instagram', 'icon' => 'bi-instagram', 'url' => '#']
];
?>

<style>
.hab-footer {
    background: #101d32;
    color: #ffffff;
    padding: 55px 0 0;
    font-family: 'Inter', sans-serif;
}

.hab-footer,
.hab-footer * {
    box-sizing: border-box;
}

.hab-footer a {
    color: #ffffff;
    text-decoration: none;
}

.hab-footer a:hover {
    color: #67d3ff;
}

.hab-footer .footer-brand {
    display: inline-flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 17px;
    color: #ffffff;
    font-size: 16px;
    font-weight: 800;
    letter-spacing: .2px;
}

.hab-footer .footer-brand-icon {
    width: 43px;
    height: 43px;
    display: grid;
    place-items: center;
    color: #ffffff;
    background: #2563eb;
    border-radius: 10px;
    font-size: 22px;
}

.hab-footer .footer-tagline {
    color: #ffffff;
    font-size: 13px;
    font-weight: 700;
}

.hab-footer .footer-description {
    max-width: 420px;
    margin-top: 12px;
    color: #ffffff;
    font-size: 12px;
    line-height: 1.9;
}

.hab-footer .footer-heading {
    margin-bottom: 17px;
    color: #ffffff;
    font-size: 13px;
    font-weight: 800;
}

.hab-footer .footer-contact {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 12px;
    color: #ffffff;
    font-size: 12px;
}

.hab-footer .footer-contact i {
    color: #67d3ff;
    font-size: 16px;
}

.hab-footer .footer-social {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
}

.hab-footer .footer-social a {
    width: 37px;
    height: 37px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #ffffff;
    background: rgba(255,255,255,.09);
    border: 1px solid rgba(255,255,255,.25);
    border-radius: 8px;
    font-size: 16px;
    transition: .2s ease;
}

.hab-footer .footer-social a:hover {
    color: #ffffff;
    background: #2563eb;
    border-color: #2563eb;
    transform: translateY(-3px);
}

.hab-footer .footer-divider {
    margin: 35px 0 20px;
    border: 0;
    border-top: 1px solid rgba(255,255,255,.2);
    opacity: 1;
}

.hab-footer .footer-bottom {
    padding-bottom: 22px;
    color: #ffffff;
    font-size: 11px;
    line-height: 1.8;
}

.hab-footer .footer-bottom strong {
    color: #ffffff;
}

.hab-footer .footer-credit {
    color: #ffffff;
    text-align: right;
}

.hab-footer .footer-credit span {
    color: #67d3ff;
    font-weight: 700;
}

.hab-footer .footer-values {
    padding: 12px 0;
    color: #ffffff;
    background: rgba(0,0,0,.15);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1px;
    text-align: center;
}

@media (max-width: 767px) {
    .hab-footer { padding-top: 40px; }

    .hab-footer .footer-column {
        margin-bottom: 25px;
    }

    .hab-footer .footer-credit {
        margin-top: 12px;
        text-align: left;
    }
}
</style>

<footer class="hab-footer">
    <div class="container">

        <div class="row g-4">

            <!-- COMPANY INFORMATION -->
            <div class="col-lg-6 col-md-6 footer-column">
                <a href="/index.php" class="footer-brand">
                    <span class="footer-brand-icon">
                        <i class="bi bi-shield-check"></i>
                    </span>
                    <span>
                        HAB AUDIT
                        <small class="d-block" style="font-size:9px;letter-spacing:1px;">
                            SOFTWARE SOLUTIONS
                        </small>
                    </span>
                </a>

                <div class="footer-tagline">
                    Smarter Auditing. Stronger Assurance.
                </div>

                <p class="footer-description">
                    Professional audit management technology designed
                    to support organised engagements, risk assessment,
                    audit documentation and quality-focused workflows.
                </p>
            </div>

            <!-- CONTACT INFORMATION -->
            <div class="col-lg-3 col-md-6 footer-column">
                <h6 class="footer-heading">Contact Information</h6>

                <div class="footer-contact">
                    <i class="bi bi-geo-alt-fill"></i>
                    <span>Addis Ababa, Ethiopia</span>
                </div>

                <div class="footer-contact">
                    <i class="bi bi-globe2"></i>
                    <span>HAB Audit Software Solutions</span>
                </div>
            </div>

            <!-- SOCIAL MEDIA -->
            <div class="col-lg-3 col-md-6 footer-column">
                <h6 class="footer-heading">Connect With Us</h6>

                <div class="footer-social">
                    <?php foreach ($socialLinks as $social): ?>
                        <a href="<?= htmlspecialchars($social['url']) ?>"
                           aria-label="<?= htmlspecialchars($social['name']) ?>"
                           title="<?= htmlspecialchars($social['name']) ?>">
                            <i class="bi <?= htmlspecialchars($social['icon']) ?>"></i>
                        </a>
                    <?php endforeach; ?>
                </div>

                <p class="footer-description">
                    Follow our updates and connect with our professional community.
                </p>
            </div>

        </div>

        <hr class="footer-divider">

        <div class="row align-items-center footer-bottom">
            <div class="col-md-6">
                &copy; <?= $footerYear ?>
                <strong>HAB Audit Software Solutions.</strong>
                All rights reserved.
            </div>

            <div class="col-md-6 footer-credit">
                Designed and Built by
                <span>Habtom Araya, FCCA</span>
            </div>
        </div>

    </div>

    <div class="footer-values">
        PROFESSIONAL AUDIT MANAGEMENT &nbsp; | &nbsp;
        QUALITY &nbsp; | &nbsp;
        INTEGRITY &nbsp; | &nbsp;
        EXCELLENCE
    </div>
</footer>

