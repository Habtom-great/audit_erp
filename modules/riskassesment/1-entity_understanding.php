
<?php
/**
 * KG CERTIFIED AUDIT FIRM
 * Risk Assessment – Understanding the Entity
 *
 * Uses existing tables:
 *   audit_plans
 *   audit_engagements
 *   audit_risk_assessments
 */

require_once __DIR__ . '/../../includes/auth.php';
require_audit_management();

require_once __DIR__ . '/../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function eu_h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$planId = filter_input(INPUT_GET, 'plan_id', FILTER_VALIDATE_INT);

if (!$planId) {
    http_response_code(400);
    exit('Invalid audit plan. Please open this page from an existing audit plan.');
}

/*
|--------------------------------------------------------------------------
| Load audit plan and engagement
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT plan_id, engagement_id
    FROM audit_plans
    WHERE plan_id = :plan_id
    LIMIT 1
");
$stmt->execute([':plan_id' => $planId]);
$plan = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$plan) {
    http_response_code(404);
    exit('The selected audit plan was not found.');
}

$engagementId = (int)$plan['engagement_id'];

$stmt = $conn->prepare("
    SELECT
        engagement_id,
        engagement_title,
        audit_year,
        audit_type,
        reporting_framework,
        fiscal_year_end,
        status,
        client_id
    FROM audit_engagements
    WHERE engagement_id = :engagement_id
      AND is_deleted = 0
    LIMIT 1
");
$stmt->execute([':engagement_id' => $engagementId]);
$engagement = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$engagement) {
    http_response_code(404);
    exit('The linked audit engagement was not found.');
}

/*
|--------------------------------------------------------------------------
| Standard entity understanding topics
|--------------------------------------------------------------------------
*/

$topics = [
    'EU-01' => [
        'title' => 'Nature of the entity and ownership',
        'prompt' => 'Understand the legal structure, ownership, governance arrangements and key decision-makers.',
        'isa' => 'ISA 315'
    ],
    'EU-02' => [
        'title' => 'Business operations and activities',
        'prompt' => 'Understand the entity’s principal activities, products, services, operating locations and business processes.',
        'isa' => 'ISA 315'
    ],
    'EU-03' => [
        'title' => 'Industry and external environment',
        'prompt' => 'Consider industry conditions, competition, economic factors, regulation and other external influences.',
        'isa' => 'ISA 315'
    ],
    'EU-04' => [
        'title' => 'Business model and revenue sources',
        'prompt' => 'Understand how the entity creates value, generates revenue, conducts transactions and finances its activities.',
        'isa' => 'ISA 315'
    ],
    'EU-05' => [
        'title' => 'Accounting policies and reporting framework',
        'prompt' => 'Understand the applicable financial reporting framework and significant accounting policies and changes.',
        'isa' => 'ISA 315'
    ],
    'EU-06' => [
        'title' => 'Objectives, strategies and related business risks',
        'prompt' => 'Identify management objectives, business strategies and related risks that may affect financial reporting.',
        'isa' => 'ISA 315'
    ],
    'EU-07' => [
        'title' => 'Regulatory and legal environment',
        'prompt' => 'Understand relevant laws and regulations and how the entity monitors and complies with them.',
        'isa' => 'ISA 250'
    ],
    'EU-08' => [
        'title' => 'Use of information technology',
        'prompt' => 'Understand significant IT systems, applications, interfaces and technology dependencies relevant to financial reporting.',
        'isa' => 'ISA 315'
    ],
    'EU-09' => [
        'title' => 'Related parties and transactions',
        'prompt' => 'Identify related parties, relationships, transactions and relevant approval and disclosure arrangements.',
        'isa' => 'ISA 550'
    ],
    'EU-10' => [
        'title' => 'Going concern considerations',
        'prompt' => 'Understand management’s assessment of going concern and relevant events or conditions that may raise doubt.',
        'isa' => 'ISA 570'
    ],
];

/*
|--------------------------------------------------------------------------
| Save selected assessment topics
|--------------------------------------------------------------------------
*/

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $submittedToken)) {
        $error = 'Your session token is invalid. Please refresh the page and try again.';
    } else {

        $selectedTopics = $_POST['topics'] ?? [];
        $descriptions = $_POST['description'] ?? [];
        $responses = $_POST['response'] ?? [];
        $ratings = $_POST['rating'] ?? [];
        $customTitle = trim($_POST['custom_title'] ?? '');
        $customDescription = trim($_POST['custom_description'] ?? '');

        try {
            $conn->beginTransaction();

            $findExisting = $conn->prepare("
                SELECT risk_assessment_id
                FROM audit_risk_assessments
                WHERE plan_id = :plan_id
                  AND section_code = 'ENTITY_UNDERSTANDING'
                  AND risk_code = :risk_code
                LIMIT 1
            ");

            $update = $conn->prepare("
                UPDATE audit_risk_assessments
                SET
                    risk_description = :description,
                    inherent_risk_rating = :rating,
                    audit_procedure_response = :response,
                    response_status = 'Pending',
                    is_custom = :is_custom
                WHERE risk_assessment_id = :id
            ");

            $insert = $conn->prepare("
                INSERT INTO audit_risk_assessments (
                    plan_id,
                    checklist_id,
                    section_code,
                    risk_code,
                    risk_description,
                    inherent_risk_rating,
                    response_status,
                    audit_procedure_response,
                    wp_reference,
                    is_custom
                ) VALUES (
                    :plan_id,
                    NULL,
                    'ENTITY_UNDERSTANDING',
                    :risk_code,
                    :description,
                    :rating,
                    'Pending',
                    :response,
                    NULL,
                    :is_custom
                )
            ");

            $saveTopic = function (
                $riskCode,
                $description,
                $rating,
                $response,
                $isCustom
            ) use (
                $findExisting,
                $update,
                $insert,
                $planId
            ) {
                $findExisting->execute([
                    ':plan_id' => $planId,
                    ':risk_code' => $riskCode
                ]);

                $existing = $findExisting->fetch(PDO::FETCH_ASSOC);

                $data = [
                    ':description' => $description,
                    ':rating' => $rating,
                    ':response' => $response,
                    ':is_custom' => $isCustom
                ];

                if ($existing) {
                    $update->execute($data + [
                        ':id' => $existing['risk_assessment_id']
                    ]);
                } else {
                    $insert->execute($data + [
                        ':plan_id' => $planId,
                        ':risk_code' => $riskCode
                    ]);
                }
            };

            foreach ($topics as $code => $topic) {

                if (!in_array($code, $selectedTopics, true)) {
                    continue;
                }

                $description = trim($descriptions[$code] ?? '');

                if ($description === '') {
                    $description = $topic['prompt'];
                }

                $rating = $ratings[$code] ?? 'Medium';

                if (!in_array($rating, ['Low', 'Medium', 'High', 'Critical'], true)) {
                    $rating = 'Medium';
                }

                $response = trim($responses[$code] ?? '');

                $saveTopic(
                    $code,
                    $description,
                    $rating,
                    $response,
                    0
                );
            }

            /*
             * Save a custom entity understanding topic, if supplied.
             */
            if ($customTitle !== '' || $customDescription !== '') {

                if ($customTitle === '' || $customDescription === '') {
                    throw new Exception(
                        'Please enter both the custom topic title and its description.'
                    );
                }

                $customCode = 'EU-CUSTOM-' . bin2hex(random_bytes(5));

                $saveTopic(
                    $customCode,
                    $customTitle . "\n\n" . $customDescription,
                    'Medium',
                    '',
                    1
                );
            }

            $conn->commit();

            header(
                'Location: entity_understanding.php?plan_id=' .
                $planId . '&saved=1'
            );
            exit;

        } catch (Throwable $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $error = 'Unable to save the assessment: ' . $e->getMessage();
        }
    }
}

/*
|--------------------------------------------------------------------------
| Load existing assessment records
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT
        risk_assessment_id,
        risk_code,
        risk_description,
        inherent_risk_rating,
        response_status,
        audit_procedure_response,
        wp_reference,
        is_custom
    FROM audit_risk_assessments
    WHERE plan_id = :plan_id
      AND section_code = 'ENTITY_UNDERSTANDING'
    ORDER BY risk_assessment_id ASC
");
$stmt->execute([':plan_id' => $planId]);

$savedRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);

$savedByCode = [];

foreach ($savedRecords as $record) {
    $savedByCode[$record['risk_code']] = $record;
}

/*
|--------------------------------------------------------------------------
| Shared KG Certified Audit Firm layout
|--------------------------------------------------------------------------
| header-1.php loads the shared sidebar-1.php.
*/

require_once __DIR__ . '/../../includes/header-1.php';

?>

<style>
.eu-main {
    width: 100%;
    min-width: 0;
    padding: 22px;
    background: #f4f6fa;
    color: #243247;
}

.eu-wrap {
    max-width: 1150px;
    margin: 0 auto;
}

.eu-heading {
    margin-bottom: 18px;
}

.eu-heading h2 {
    color: #0f1f38;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.eu-heading p {
    color: #64748b;
    margin: 0;
    font-size: 13px;
}

.eu-band {
    background: #0f1f38;
    color: #fff;
    padding: 17px 20px;
    border-radius: 9px;
    margin-bottom: 20px;
}

.eu-band-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 14px;
}

.eu-band small {
    display: block;
    color: #bdc9d9;
    font-size: 11px;
    margin-bottom: 4px;
}

.eu-band strong {
    font-size: 13px;
    overflow-wrap: anywhere;
}

.eu-block {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 9px;
    padding: 19px;
    margin-bottom: 15px;
}

.eu-block h4 {
    color: #0f1f38;
    font-size: 15px;
    font-weight: 700;
    margin-bottom: 6px;
}

.eu-block .eu-isa {
    color: #64748b;
    font-size: 11px;
}

.eu-prompt {
    color: #475569;
    font-size: 13px;
    margin: 10px 0;
}

.eu-block textarea {
    width: 100%;
    min-height: 95px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    padding: 10px;
    font-size: 13px;
    resize: vertical;
}

.eu-block textarea:focus,
.eu-block select:focus {
    border-color: #315b91;
    outline: none;
    box-shadow: 0 0 0 2px rgba(49,91,145,.10);
}

.eu-fields {
    display: grid;
    grid-template-columns: 180px 1fr;
    gap: 13px;
    margin-top: 12px;
}

.eu-fields label,
.eu-label {
    display: block;
    color: #334155;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 6px;
}

.eu-fields select,
.eu-block input[type="text"] {
    width: 100%;
    padding: 9px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    font-size: 13px;
}

.eu-check {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
    color: #0f1f38;
    font-weight: 600;
    font-size: 13px;
}

.eu-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin: 20px 0;
}

.eu-btn {
    border: 0;
    border-radius: 6px;
    padding: 10px 18px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
}

.eu-btn-primary {
    background: #0f1f38;
    color: #fff;
}

.eu-btn-primary:hover {
    background: #203d63;
    color: #fff;
}

.eu-btn-secondary {
    background: #e2e8f0;
    color: #243247;
}

.eu-alert {
    padding: 12px 15px;
    border-radius: 7px;
    margin-bottom: 15px;
    font-size: 13px;
}

.eu-success {
    background: #dcfce7;
    color: #166534;
}

.eu-error {
    background: #fee2e2;
    color: #991b1b;
}

.eu-saved {
    border-left: 4px solid #16a34a;
}

@media(max-width: 650px) {
    .eu-main {
        padding: 12px;
    }

    .eu-fields {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="eu-main">
    <div class="eu-wrap">

        <div class="eu-heading">
            <h2>Understanding the Entity</h2>
            <p>
                Audit planning and risk assessment |
                ISA 315, ISA 250, ISA 550 and ISA 570
            </p>
        </div>

        <div class="eu-band">
            <div class="eu-band-grid">
                <div>
                    <small>ENGAGEMENT</small>
                    <strong><?= eu_h($engagement['engagement_title']) ?></strong>
                </div>

                <div>
                    <small>AUDIT YEAR</small>
                    <strong><?= eu_h($engagement['audit_year'] ?? 'Not specified') ?></strong>
                </div>

                <div>
                    <small>AUDIT TYPE</small>
                    <strong><?= eu_h($engagement['audit_type'] ?? 'Not specified') ?></strong>
                </div>

                <div>
                    <small>REPORTING FRAMEWORK</small>
                    <strong><?= eu_h($engagement['reporting_framework'] ?? 'Not specified') ?></strong>
                </div>

                <div>
                    <small>PLAN REFERENCE</small>
                    <strong>#<?= (int)$planId ?></strong>
                </div>
            </div>
        </div>

        <?php if (isset($_GET['saved'])): ?>
            <div class="eu-alert eu-success">
                Entity understanding assessment saved successfully.
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="eu-alert eu-error">
                <?= eu_h($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST"
              action="entity_understanding.php?plan_id=<?= (int)$planId ?>">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= eu_h($_SESSION['csrf_token']) ?>">

            <div class="eu-block">
                <h4>Entity Understanding Assessment</h4>
                <p class="eu-prompt">
                    Select the relevant topics and document the auditor's
                    understanding based on information obtained and evaluated.
                    The standard notes below are guidance, not audit evidence
                    or confirmed findings.
                </p>
            </div>

            <?php foreach ($topics as $code => $topic): ?>

                <?php
                    $existing = $savedByCode[$code] ?? null;
                    $checked = $existing !== null;
                    $description = $existing
                        ? $existing['risk_description']
                        : $topic['prompt'];
                    $response = $existing
                        ? $existing['audit_procedure_response']
                        : '';
                    $rating = $existing
                        ? $existing['inherent_risk_rating']
                        : 'Medium';
                ?>

                <div class="eu-block">
                    <label class="eu-check">
                        <input type="checkbox"
                               name="topics[]"
                               value="<?= eu_h($code) ?>"
                               <?= $checked ? 'checked' : '' ?>>
                        <?= eu_h($topic['title']) ?>
                    </label>

                    <div class="eu-isa">
                        Reference: <?= eu_h($topic['isa']) ?>
                        | Code: <?= eu_h($code) ?>
                    </div>

                    <p class="eu-prompt">
                        <?= eu_h($topic['prompt']) ?>
                    </p>

                    <label class="eu-label">
                        Auditor's understanding and observations
                    </label>

                    <textarea
                        name="description[<?= eu_h($code) ?>]"
                        placeholder="Document the information obtained, sources consulted and relevant observations..."><?= eu_h($description) ?></textarea>

                    <div class="eu-fields">
                        <div>
                            <label>Preliminary risk rating</label>
                            <select name="rating[<?= eu_h($code) ?>]">
                                <?php foreach (['Low', 'Medium', 'High', 'Critical'] as $option): ?>
                                    <option value="<?= eu_h($option) ?>"
                                        <?= $rating === $option ? 'selected' : '' ?>>
                                        <?= eu_h($option) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label>Audit implications / follow-up</label>
                            <textarea
                                name="response[<?= eu_h($code) ?>]"
                                placeholder="Record matters requiring further audit consideration..."><?= eu_h($response) ?></textarea>
                        </div>
                    </div>
                </div>

            <?php endforeach; ?>

            <div class="eu-block">
                <h4>Additional Entity Understanding Topic</h4>
                <p class="eu-prompt">
                    Add a matter specific to this engagement that is not
                    covered by the standard topics above.
                </p>

                <label class="eu-label">Custom topic title</label>
                <input type="text"
                       name="custom_title"
                       maxlength="200"
                       placeholder="Enter additional topic">

                <br><br>

                <label class="eu-label">Description and auditor observations</label>
                <textarea name="custom_description"
                          placeholder="Document the additional matter..."></textarea>
            </div>

            <div class="eu-actions">
                <button type="submit" class="eu-btn eu-btn-primary">
                    Save Entity Understanding
                </button>

                <a href="../planning/planning_checklist.php?plan_id=<?= (int)$planId ?>"
                   class="eu-btn eu-btn-secondary">
                    Back to Planning Checklist
                </a>
            </div>

        </form>

        <div class="eu-block">
            <h4>Previously Saved Assessments</h4>

            <?php if (empty($savedRecords)): ?>
                <p class="eu-prompt">No entity understanding assessments have been saved for this plan yet.</p>
            <?php else: ?>

                <?php foreach ($savedRecords as $record): ?>
                    <div class="eu-block eu-saved">
                        <strong><?= eu_h($record['risk_code']) ?></strong>
                        <?php if ((int)$record['is_custom'] === 1): ?>
                            <span class="eu-isa">(Custom topic)</span>
                        <?php endif; ?>

                        <p class="eu-prompt">
                            <?= nl2br(eu_h($record['risk_description'])) ?>
                        </p>

                        <small>
                            Rating: <?= eu_h($record['inherent_risk_rating'] ?? 'Not rated') ?>
                            |
                            Status: <?= eu_h($record['response_status'] ?? 'Pending') ?>
                        </small>
                    </div>
                <?php endforeach; ?>

            <?php endif; ?>
        </div>

    </div>
</div>

<?php
require_once __DIR__ . '/../../includes/footer-1.php';
?>
