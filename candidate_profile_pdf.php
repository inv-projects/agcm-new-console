<?php
// candidate_profile_pdf.php – PDF of candidate application using Dompdf (UPDATED as per current form)

require_once __DIR__ . '/includes/initialize.php';
date_default_timezone_set('Asia/Kolkata');

$con = $con ?? null;
if (!$con instanceof mysqli) {
    die('DB connection missing.');
}

/* ------ Dompdf bootstrap ------ */
$dompdfLoaded = false;
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
    $dompdfLoaded = true;
} elseif (file_exists(__DIR__ . '/includes/dompdf/autoload.inc.php')) {
    require_once __DIR__ . '/includes/dompdf/autoload.inc.php';
    $dompdfLoaded = true;
}
if (!$dompdfLoaded) {
    die('Dompdf library not found. Please check its path.');
}

use Dompdf\Dompdf;

/* ------ Helpers ------ */
function h($v) {
    return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
}
function v($v) {
    $v = $v ?? '';
    if (is_string($v)) $v = trim($v);
    if ($v === '' || $v === null) return 'NA';
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
function yn($v) {
    if ($v === null || $v === '') return 'NA';
    $v = (string)$v;
    if ($v === '0') return 'Yes';
    if ($v === '1') return 'No';
    return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}
function fmt_dmY($ymd) {
    $ymd = trim((string)($ymd ?? ''));
    if ($ymd === '') return 'NA';
    $ts = strtotime($ymd);
    if (!$ts) return v($ymd);
    return date('d-m-Y', $ts);
}

/* ------ Get ID ------ */
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) die('Invalid candidate ID.');

/* ------ Fetch candidate main record (JOIN FIXED) ------ */
$sql = "SELECT c.*, jp.name AS jobpost_name
        FROM jos_erp_candidateprofile c
        LEFT JOIN jos_erp_jobpost jp ON jp.id = c.jobpost
        WHERE c.id = ?";
$stmt = $con->prepare($sql);
if (!$stmt) die('Prepare failed: ' . $con->error);
$stmt->bind_param('i', $id);
$stmt->execute();
$res  = $stmt->get_result();
$cand = $res->fetch_assoc();
$stmt->close();

if (!$cand) die('Candidate record not found.');

/* ------ Fetch related grids ------ */

// Education (NO certimark)
$eduRows = [];
$sqlEdu = "SELECT id, degree, university, passingyear, percentage, class, cgpa
          FROM jos_erp_educationalquali_grid
          WHERE eid = ?
          ORDER BY id";
if ($stmtEdu = $con->prepare($sqlEdu)) {
    $stmtEdu->bind_param('i', $id);
    $stmtEdu->execute();
    $eduRes = $stmtEdu->get_result();
    while ($row = $eduRes->fetch_assoc()) $eduRows[] = $row;
    $stmtEdu->close();
}

// Experience (NO psalary)
$expRows = [];
$sqlExp = "SELECT id, organization, position, joiningdate, leavingdate, salary
          FROM jos_erp_experience_grid
          WHERE expid = ?
          ORDER BY id";
if ($stmtExp = $con->prepare($sqlExp)) {
    $stmtExp->bind_param('i', $id);
    $stmtExp->execute();
    $expRes = $stmtExp->get_result();
    while ($row = $expRes->fetch_assoc()) $expRows[] = $row;
    $stmtExp->close();
}

// Family
$famRows = [];
$sqlFam = "SELECT id, name, relation, dependent, dob, income
          FROM jos_erp_profile_familydetails_grid
          WHERE fid = ?
          ORDER BY id";
if ($stmtFam = $con->prepare($sqlFam)) {
    $stmtFam->bind_param('i', $id);
    $stmtFam->execute();
    $famRes = $stmtFam->get_result();
    while ($row = $famRes->fetch_assoc()) $famRows[] = $row;
    $stmtFam->close();
}

/* ------ Derived fields ------ */
$regDate     = $cand['regdate'] ? date('d-m-Y', strtotime($cand['regdate'])) : null;
$jobPostName = $cand['jobpost_name'] ?? '';

/* ------ Logo (assets/akash.jpeg) as base64 ------ */
$logoSrc = '';
$logoPath = __DIR__ . '/assets/akash.jpeg';
if (file_exists($logoPath)) {
    $logoData = base64_encode(file_get_contents($logoPath));
    $logoSrc  = 'data:image/jpeg;base64,' . $logoData;
}

/* ------ Documents Uploaded (YES/NO) ------ */
$docConfig = [
    ['label' => 'Photo',       'field' => 'photo'],
    ['label' => 'Salary Slip', 'field' => 'salaryslip'],
    ['label' => 'CV',          'field' => 'cv'],
];

$docRows = [];
foreach ($docConfig as $cfg) {
    $raw = isset($cand[$cfg['field']]) ? trim((string)$cand[$cfg['field']]) : '';
    $status = ($raw !== '' && $raw !== '0') ? 'Yes' : 'No';
    $docRows[] = ['label' => $cfg['label'], 'value' => $status];
}

/* ------ Build HTML for PDF ------ */
ob_start();
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Candidate Application #<?php echo h($cand['id']); ?></title>
<style>
    * { box-sizing: border-box; }
    body {
        font-family: DejaVu Sans, Arial, sans-serif;
        font-size: 11px;
        color: #111827;
        margin: 20px;
    }
    h1 {
        font-size: 13px;
        margin: 0;
        text-align: center;
        text-transform: uppercase;
        letter-spacing: 1px;
    }
    .sub {
        font-size: 11px;
        color: #4b5563;
        margin: 4px 0 0 0;
        text-align: center;
    }
    h2 {
        font-size: 12px;
        margin: 16px 0 6px 0;
        text-transform: uppercase;
        border-bottom: 1px solid #d1d5db;
        padding-bottom: 3px;
    }
    .header-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    .header-table td { vertical-align: middle; }
    .logo-cell { width: 20%; text-align: left; }
    .title-cell { width: 80%; text-align: center; }
    .logo { height: 40px; }

    .meta {
        margin: 12px 0;
        padding: 8px 10px;
        border: 1px solid #d1d5db;
        border-radius: 4px;
        background: #f9fafb;
    }
    .summary-table { width: 100%; border-collapse: collapse; font-size: 11px; }
    .summary-table td { padding: 2px 4px; vertical-align: top; }
    .meta-label { font-weight: bold; }

    .grid { width: 100%; margin-top: 2px; }
    .row { width: 100%; display: table; }
    .col-3 { display: table-cell; width: 33%; padding: 2px 8px 4px 0; vertical-align: top; }
    .label { font-size: 11px; text-transform: uppercase; color: #6b7280; margin-bottom: 1px; }
    .value { font-size: 11px; font-weight: bold; }
    .table-wrap { margin-top: 4px; }
    table.data-table { width: 100%; border-collapse: collapse; font-size: 11px; }
    .data-table th, .data-table td { border: 1px solid #d1d5db; padding: 4px 5px; text-align: left; }
    .data-table th { background: #f3f4f6; text-transform: uppercase; font-size: 11px; }
    .section { page-break-inside: avoid; }
    .muted { font-size: 11px; color: #6b7280; }
</style>
</head>
<body>

<table class="header-table">
<tr>
    <td class="logo-cell">
        <?php if ($logoSrc): ?><img src="<?php echo $logoSrc; ?>" class="logo" alt="Logo"><?php endif; ?>
    </td>
    <td class="title-cell">
        <h1>CANDIDATE JOB APPLICATION</h1>
        <div class="sub">
            Application ID: <?php echo h($cand['id']); ?> &nbsp; | &nbsp;
            Registration Date: <?php echo v($regDate); ?>
        </div>
    </td>
</tr>
</table>

<div class="meta">
    <table class="summary-table">
        <tr>
            <td><span class="meta-label">Candidate: </span><?php echo v($cand['candidatename']); ?></td>
            <td><span class="meta-label">Job Post: </span><?php echo v($jobPostName); ?></td>
        </tr>
        <tr>
            <td><span class="meta-label">Email: </span><?php echo v($cand['email']); ?></td>
            <td><span class="meta-label">Mobile: </span><?php echo v($cand['mobileno']); ?></td>
        </tr>
    </table>
</div>

<h2>Basic Information</h2>
<div class="grid">
    <div class="row">
        <div class="col-3"><div class="label">Candidate Name</div><div class="value"><?php echo v($cand['candidatename']); ?></div></div>
        <div class="col-3"><div class="label">Date of Birth</div><div class="value"><?php echo fmt_dmY($cand['dob']); ?></div></div>
        <div class="col-3"><div class="label">Blood Group</div><div class="value"><?php echo v($cand['bloodgroup']); ?></div></div>
    </div>
    <div class="row">
        <div class="col-3"><div class="label">Correspondence Address</div><div class="value"><?php echo v($cand['correspondaddress']); ?></div></div>
        <div class="col-3"><div class="label">Permanent Address</div><div class="value"><?php echo v($cand['permanentaddress']); ?></div></div>
        <div class="col-3"><div class="label">Alternate Mobile</div><div class="value"><?php echo v($cand['altmobileno']); ?></div></div>
    </div>
    <div class="row">
        <div class="col-3"><div class="label">How came to know about AKASHGANGA</div><div class="value"><?php echo v($cand['abagcm']); ?></div></div>
        <div class="col-3"><div class="label">Reference Name</div><div class="value"><?php echo v($cand['refname']); ?></div></div>
        <div class="col-3"></div>
    </div>
</div>

<h2>Demographic Details</h2>
<div class="grid">
    <div class="row">
        <div class="col-3"><div class="label">Nationality</div><div class="value"><?php echo v($cand['nationality']); ?></div></div>
        <div class="col-3"><div class="label">Religion</div><div class="value"><?php echo v($cand['religion']); ?></div></div>
        <div class="col-3"><div class="label">Gender</div><div class="value"><?php echo v($cand['gender']); ?></div></div>
    </div>
    <div class="row">
        <div class="col-3"><div class="label">Marital Status</div><div class="value"><?php echo v($cand['maritalstatus']); ?></div></div>
    </div>
</div>

<h2>Identification Numbers</h2>
<div class="grid">
    <div class="row">
        <div class="col-3"><div class="label">PAN</div><div class="value"><?php echo v($cand['panno']); ?></div></div>
        <div class="col-3"><div class="label">Aadhaar</div><div class="value"><?php echo v($cand['adharno']); ?></div></div>
        <div class="col-3"><div class="label">ESIC No.</div><div class="value"><?php echo v($cand['esicno']); ?></div></div>
    </div>
    <div class="row">
        <div class="col-3"><div class="label">PF No.</div><div class="value"><?php echo v($cand['pfno']); ?></div></div>
        <div class="col-3"><div class="label">UAN No.</div><div class="value"><?php echo v($cand['uanno']); ?></div></div>
        <div class="col-3"></div>
    </div>
</div>

<h2>Driving License &amp; Passport</h2>
<div class="grid">
    <div class="row">
        <div class="col-3"><div class="label">Driving License</div><div class="value"><?php echo yn($cand['drivinglicence']); ?></div></div>
        <div class="col-3"><div class="label">Driving License No.</div><div class="value"><?php echo v($cand['drivinglicenceno']); ?></div></div>
        <div class="col-3"><div class="label">Passport</div><div class="value"><?php echo yn($cand['passport']); ?></div></div>
    </div>
    <div class="row">
        <div class="col-3"><div class="label">Passport ID</div><div class="value"><?php echo v($cand['passportid']); ?></div></div>
    </div>
</div>

<h2>Documents Uploaded</h2>
<div class="table-wrap">
    <table class="data-table">
        <thead><tr><th>Document Type</th><th>Uploaded</th></tr></thead>
        <tbody>
        <?php foreach ($docRows as $dr): ?>
            <tr><td><?php echo h($dr['label']); ?></td><td><?php echo h($dr['value']); ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<h2>Educational Qualification</h2>
<div class="table-wrap">
<?php if (!$eduRows): ?>
    <div class="muted">No qualifications recorded.</div>
<?php else: ?>
    <table class="data-table">
        <thead>
        <tr>
            <th>Degree</th>
            <th>University</th>
            <th>Year</th>
            <th>% Marks</th>
            <th>Class / Grade</th>
            <th>CGPA</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($eduRows as $r): ?>
            <tr>
                <td><?php echo v($r['degree']); ?></td>
                <td><?php echo v($r['university']); ?></td>
                <td><?php echo v($r['passingyear']); ?></td>
                <td><?php echo v($r['percentage']); ?></td>
                <td><?php echo v($r['class']); ?></td>
                <td><?php echo v($r['cgpa']); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</div>

<h2>Experience (Previous Employment)</h2>
<div class="table-wrap">
<?php if (!$expRows): ?>
    <div class="muted">No experience recorded.</div>
<?php else: ?>
    <table class="data-table">
        <thead>
        <tr>
            <th>Organization</th>
            <th>Position</th>
            <th>Date of Joining</th>
            <th>Date of Leaving</th>
            <th>Salary (Monthly)</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($expRows as $r): ?>
            <tr>
                <td><?php echo v($r['organization']); ?></td>
                <td><?php echo v($r['position']); ?></td>
                <td><?php echo fmt_dmY($r['joiningdate']); ?></td>
                <td><?php echo fmt_dmY($r['leavingdate']); ?></td>
                <td><?php echo v($r['salary']); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</div>

<h2>Family Members</h2>
<div class="table-wrap">
<?php if (!$famRows): ?>
    <div class="muted">No family details recorded.</div>
<?php else: ?>
    <table class="data-table">
        <thead>
        <tr>
            <th>Name</th>
            <th>Relation</th>
            <th>Dependent?</th>
            <th>Date of Birth</th>
            <th>Income</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($famRows as $r): ?>
            <tr>
                <td><?php echo v($r['name']); ?></td>
                <td><?php echo v($r['relation']); ?></td>
                <td><?php echo v($r['dependent']); ?></td>
                <td><?php echo fmt_dmY($r['dob']); ?></td>
                <td><?php echo v($r['income']); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</div>

</body>
</html>
<?php
$html = ob_get_clean();

/* ------ Render with Dompdf ------ */
$dompdf = new Dompdf();
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$filename = 'CANDIDATE_' . str_pad((int)$cand['id'], 4, '0', STR_PAD_LEFT) . '.pdf';
$dompdf->stream($filename, ['Attachment' => 1]);
exit;
