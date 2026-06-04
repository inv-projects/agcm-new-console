<?php
// candidate_sucessscreen.php – Minimal Success Screen + PDF link

require_once __DIR__ . '/includes/initialize.php';
date_default_timezone_set('Asia/Kolkata');

$con = $con ?? null;
if (!$con instanceof mysqli) {
    die('DB connection missing.');
}

function h($v) {
    return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    die('Invalid candidate ID.');
}

/* --- Fetch candidate main record (optional, mainly for name) --- */
$sql = "SELECT candidatename FROM jos_erp_candidateprofile WHERE id = ?";
$stmt = $con->prepare($sql);
if (!$stmt) {
    die('Prepare failed: ' . $con->error);
}
$stmt->bind_param('i', $id);
$stmt->execute();
$res  = $stmt->get_result();
$cand = $res->fetch_assoc();
$stmt->close();

if (!$cand) {
    die('Candidate record not found.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Application Submitted – Candidate #<?php echo h($id); ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">

<style>
*,
*::before,
*::after { box-sizing: border-box; }

body {
    margin: 0;
    padding: 0;
    background: #e5ecff;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    color: #111827;
}

.page-wrap {
    max-width: 600px;
    margin: 40px auto;
    padding: 0 15px;
}

.card {
    background: #ffffff;
    border-radius: 18px;
    padding: 32px 26px 30px;
    box-shadow: 0 18px 45px rgba(15, 23, 42, 0.15);
    text-align: center;
}

/* Tick icon */
.success-icon {
    width: 72px;
    height: 72px;
    border-radius: 999px;
    margin: 0 auto 18px;
    background: #ecfdf5;
    border: 2px solid #bbf7d0;
    display: flex;
    align-items: center;
    justify-content: center;
}

.success-icon span {
    font-size: 40px;
    color: #16a34a;
}

/* Text */
.main-title {
    font-size: 24px;
    font-weight: 700;
    margin-bottom: 6px;
}

.sub-text {
    font-size: 14px;
    color: #6b7280;
    margin-bottom: 16px;
}

.app-id-label {
    font-size: 12px;
    color: #6b7280;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    margin-bottom: 2px;
}

.app-id-value {
    font-size: 20px;
    font-weight: 700;
    color: #111827;
}

/* Buttons */
.btn-row {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 22px;
}

.btn-primary-main {
    border-radius: 18px;
    background: #2563eb;
    color: #ffffff;
    padding: 9px 20px;
    border: none;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 10px 30px rgba(37,99,235,0.45);
    text-decoration: none;
}

.btn-primary-main:hover {
    box-shadow: 0 14px 32px rgba(37,99,235,0.55);
    transform: translateY(-1px);
}

.btn-secondary {
    border-radius: 18px;
    padding: 9px 18px;
    font-size: 13px;
    border: 1px solid #d1d5db;
    background: #ffffff;
    color: #374151;
    cursor: pointer;
    text-decoration: none;
}

.btn-secondary:hover {
    background: #f9fafb;
}

@media (max-width: 480px) {
    .card { padding: 26px 18px 24px; }
}
</style>
</head>
<body>
<div class="page-wrap">
    <div class="card">
        <div class="success-icon">
            <span>✔</span>
        </div>

        <div class="main-title">Application Submitted Successfully</div>
        <div class="sub-text">
            Thank you, <?php echo h($cand['candidatename']); ?>. Your job application has been recorded.
        </div>

        <div class="app-id-label">Application ID</div>
        <div class="app-id-value">#<?php echo h($id); ?></div>

        <div class="btn-row">
            <a class="btn-primary-main"
               href="candidate_profile_pdf.php?id=<?php echo h($id); ?>"
               target="_blank">
                Download PDF
            </a>
            <a class="btn-secondary" href="https://www.artificialsand.com/">
         Back to Website
            </a>
        </div>
    </div>
</div>
</body>
</html>
