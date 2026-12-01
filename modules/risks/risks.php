<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

include '../../config/database.php';
include '../../includes/header.php';
// Keep the existing code below this line.
/* =====================================================
   GET ENGAGEMENT ID
   Supports BOTH:

   1. ?engagement_id=6
   2. ?client_id=5
===================================================== */

$engagement_id = 0;


/* -----------------------------------------------------
   OPTION 1: ENGAGEMENT ID
----------------------------------------------------- */

if (isset($_GET['engagement_id'])) {

    $engagement_id = (int)$_GET['engagement_id'];

}


/* -----------------------------------------------------
   OPTION 2: OLD CLIENT ID
----------------------------------------------------- */

elseif (isset($_GET['client_id'])) {

    $client_id = (int)$_GET['client_id'];

    if ($client_id > 0) {

        $stmt = $conn->prepare("
            SELECT engagement_id
            FROM audit_engagements
            WHERE client_id = ?
            ORDER BY engagement_id DESC
            LIMIT 1
        ");

        $stmt->execute([$client_id]);

        $engagement_id = (int)$stmt->fetchColumn();
    }
}


/* =====================================================
   VALIDATE ENGAGEMENT
===================================================== */

if ($engagement_id <= 0) {

    echo '
    <div class="container mt-4">

        <div class="alert alert-danger">

            <i class="bi bi-exclamation-triangle"></i>

            <strong>Invalid Engagement ID.</strong>

            <br><br>

            No audit engagement was found for this client.

        </div>

    </div>';

    include '../../includes/footer.php';

    exit;
}


/* =====================================================
   LOAD ENGAGEMENT
===================================================== */

$stmt = $conn->prepare("
    SELECT
        e.engagement_id,
        e.client_id,
        e.engagement_title,
       e.audit_type AS engagement_type,
        e.audit_year,
        e.status,

        c.company_name,
        c.tin_no,
        c.industry,
        c.phone

    FROM audit_engagements e

    LEFT JOIN clients c
        ON e.client_id = c.client_id

    WHERE e.engagement_id = ?

    LIMIT 1
");

$stmt->execute([$engagement_id]);

$eng = $stmt->fetch(PDO::FETCH_ASSOC);


/* =====================================================
   ENGAGEMENT NOT FOUND
===================================================== */

if (!$eng) {

    echo '
    <div class="container mt-4">

        <div class="alert alert-warning">

            <i class="bi bi-exclamation-triangle"></i>

            <strong>Audit engagement not found.</strong>

            <br>

            Engagement ID:
            ' . htmlspecialchars($engagement_id) . '

        </div>

    </div>';

    include '../../includes/footer.php';

    exit;
}


/* =====================================================
   STATUS
===================================================== */

$status = $eng['status'] ?? 'Open';


/* =====================================================
   STATUS BADGE
===================================================== */

switch (strtolower($status)) {

    case 'completed':

        $statusClass = 'success';

        break;


    case 'in progress':
    case 'in_progress':
    case 'ongoing':

        $statusClass = 'primary';

        break;


    case 'pending':

        $statusClass = 'warning';

        break;


    case 'cancelled':
    case 'canceled':

        $statusClass = 'danger';

        break;


    default:

        $statusClass = 'secondary';

        break;
}

?>


<div class="container-fluid py-3">

    <div class="row">

        <?php include '../../includes/sidebar.php'; ?>

        <div class="col-md-10 content">

            <!-- =================================================
                 HEADER
            ================================================== -->

            <div class="d-flex justify-content-between align-items-center mb-3">

                <div>

                    <h4 class="fw-bold mb-1">

                        <i class="bi bi-briefcase text-primary"></i>

                        Engagement Details

                    </h4>

                    <small class="text-muted">

                        Engagement ID:
                        <?= (int)$eng['engagement_id'] ?>

                    </small>

                </div>


                <!-- STATUS -->

                <span class="badge bg-<?= htmlspecialchars($statusClass) ?>">

                    <?= htmlspecialchars($status) ?>

                </span>

            </div>


            <!-- =================================================
                 CLIENT INFORMATION
            ================================================== -->

            <div class="card shadow-sm border-0 mb-3">

                <div class="card-header bg-dark text-white py-2">

                    <strong>

                        <i class="bi bi-building"></i>

                        Client Information

                    </strong>

                </div>


                <div class="card-body">

                    <div class="row g-3">


                        <!-- COMPANY -->

                        <div class="col-md-3">

                            <small class="text-muted">
                                Company
                            </small>

                            <div class="fw-semibold">

                                <?= htmlspecialchars(
                                    $eng['company_name'] ?? 'N/A'
                                ) ?>

                            </div>

                        </div>


                        <!-- TIN -->

                        <div class="col-md-3">

                            <small class="text-muted">
                                TIN
                            </small>

                            <div class="fw-semibold">

                                <?= htmlspecialchars(
                                    $eng['tin_no'] ?? 'N/A'
                                ) ?>

                            </div>

                        </div>


                        <!-- INDUSTRY -->

                        <div class="col-md-3">

                            <small class="text-muted">
                                Industry
                            </small>

                            <div class="fw-semibold">

                                <?= htmlspecialchars(
                                    $eng['industry'] ?? 'N/A'
                                ) ?>

                            </div>

                        </div>


                        <!-- PHONE -->

                        <div class="col-md-3">

                            <small class="text-muted">
                                Phone
                            </small>

                            <div class="fw-semibold">

                                <?= htmlspecialchars(
                                    $eng['phone'] ?? 'N/A'
                                ) ?>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- =================================================
                 ENGAGEMENT INFORMATION
            ================================================== -->

            <div class="card shadow-sm border-0 mb-3">

                <div class="card-header bg-primary text-white py-2">

                    <strong>

                        <i class="bi bi-clipboard-check"></i>

                        Engagement Information

                    </strong>

                </div>


                <div class="card-body">

                    <div class="row g-3">


                        <!-- ENGAGEMENT TITLE -->

                        <div class="col-md-4">

                            <small class="text-muted">
                                Engagement Title
                            </small>

                            <div class="fw-semibold">

                                <?= htmlspecialchars(
                                    $eng['engagement_title'] ?? 'N/A'
                                ) ?>

                            </div>

                        </div>


                        <!-- ENGAGEMENT TYPE -->

                        <div class="col-md-4">

                            <small class="text-muted">
                                Engagement Type
                            </small>

                            <div class="fw-semibold">

                                <?= htmlspecialchars(
                                    $eng['engagement_type'] ?? 'N/A'
                                ) ?>

                            </div>

                        </div>


                        <!-- AUDIT YEAR -->

                        <div class="col-md-2">

                            <small class="text-muted">
                                Audit Year
                            </small>

                            <div class="fw-semibold">

                                <?= htmlspecialchars(
                                    $eng['audit_year'] ?? 'N/A'
                                ) ?>

                            </div>

                        </div>


                        <!-- STATUS -->

                        <div class="col-md-2">

                            <small class="text-muted">
                                Status
                            </small>

                            <div>

                                <span class="badge bg-<?= htmlspecialchars($statusClass) ?>">

                                    <?= htmlspecialchars($status) ?>

                                </span>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- =================================================
                 AUDIT MODULES
            ================================================== -->

            <div class="card shadow-sm border-0">

                <div class="card-header bg-white py-2">

                    <strong>

                        <i class="bi bi-grid"></i>

                        Audit Modules

                    </strong>

                </div>


                <div class="card-body">

                    <div class="row g-2">


                        <!-- RISK -->

                        <div class="col-md-3">

                            <a
                                href="../risks/risks.php?engagement_id=<?= (int)$engagement_id ?>"
                                class="btn btn-danger w-100"
                            >

                                <i class="bi bi-shield-exclamation"></i>

                                Risk Assessment

                            </a>

                        </div>


                        <!-- FINDINGS -->

                        <div class="col-md-3">

                            <a
                                href="../findings/findings.php?engagement_id=<?= (int)$engagement_id ?>"
                                class="btn btn-warning w-100"
                            >

                                <i class="bi bi-exclamation-triangle"></i>

                                Audit Findings

                            </a>

                        </div>


                        <!-- WORKING PAPERS -->

                        <div class="col-md-3">

                            <a
                                href="../working_papers/upload.php?engagement_id=<?= (int)$engagement_id ?>"
                                class="btn btn-info w-100 text-white"
                            >

                                <i class="bi bi-file-earmark-arrow-up"></i>

                                Working Papers

                            </a>

                        </div>


                        <!-- REPORT -->

                        <div class="col-md-3">

                            <a
                                href="../reports/audit_report.php?engagement_id=<?= (int)$engagement_id ?>"
                                class="btn btn-success w-100"
                            >

                                <i class="bi bi-file-earmark-pdf"></i>

                                Audit Report

                            </a>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

</div>


<?php include '../../includes/footer.php'; ?>
```
