<?php
//mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// candidate.php – Public Candidate Job Application Form (Production ERP Console)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/includes/initialize.php';
date_default_timezone_set('Asia/Kolkata');

$con = $con ?? null;
if (!$con instanceof mysqli) {
    die('DB connection missing.');
}

function move_temp_to_final($token, $tempDir, $finalDir, $label='file') {
    $token = trim($token ?? '');
    if ($token === '') return '';

    $token = basename($token);
    if (!preg_match('/^[a-zA-Z0-9._-]+$/', $token)) {
        return ''; // ignore invalid token
    }

    $src = rtrim($tempDir,'/') . '/' . $token;
    $dst = rtrim($finalDir,'/') . '/' . $token;

    // if temp file missing, don't fail submit
    if (!file_exists($src)) return '';

    if (!is_dir($finalDir)) @mkdir($finalDir, 0775, true);

    if (@rename($src, $dst)) return $token;
    if (@copy($src, $dst)) { @unlink($src); return $token; }

    return '';
}


/* ----------------- Helpers ----------------- */
function h($v) {
    return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
}
function normalize_upper($str) {
    $str = trim($str ?? '');
    return mb_strtoupper($str, 'UTF-8');
}
function parse_dmY_to_Ymd($d) {
    $d = trim($d ?? '');
    if ($d === '') return null;
    $dt = DateTime::createFromFormat('d-m-Y', $d);
    return $dt ? $dt->format('Y-m-d') : null;
}

/* ----------------- Dropdown data ----------------- */
$jobposts = [];
$nationalities = [];
$religions = [];
$genders = [];
$maritals = [];
$bloodgroups = ['A+','A-','B+','B-','AB+','AB-','O+','O-'];

function load_simple_list(mysqli $con, $sql) {
    $rows = [];
    if ($res = $con->query($sql)) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $res->free();
    }  
    return $rows;
}

$jobposts      = load_simple_list($con, "SELECT id, name FROM jos_erp_jobpost ORDER BY name");
$nationalities = load_simple_list($con, "SELECT id, name FROM jos_crm_nationality ORDER BY name");
$religions     = load_simple_list($con, "SELECT id, name FROM jos_crm_cast ORDER BY name");
$genders       = load_simple_list($con, "SELECT id, name FROM jos_crm_gender ORDER BY name");
$maritals      = load_simple_list($con, "SELECT id, name FROM jos_crm_marital_status ORDER BY name");

/* ----------------- Handle POST ----------------- */
$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
        // temp-upload tokens coming from JS
    $photo_token = trim($_POST['photo_token'] ?? '');
    $slip_token  = trim($_POST['slip_token'] ?? '');
    $cv_token    = trim($_POST['cv_token'] ?? '');


    // Basic fields (regdate is auto CURDATE(), not from POST)
    $candidatename = normalize_upper($_POST['candidatename'] ?? '');
    $coraddr       = normalize_upper($_POST['correspondaddress'] ?? '');
    $peraddr       = normalize_upper($_POST['permanentaddress'] ?? '');
    $email         = trim($_POST['email'] ?? '');
    $mobileno      = trim($_POST['mobileno'] ?? '');
    $altmobileno   = trim($_POST['altmobileno'] ?? '');
    $dob_raw       = $_POST['dob'] ?? '';
    $bloodgroup    = $_POST['bloodgroup'] ?? '';
    $know_agcm     = normalize_upper($_POST['abagcm'] ?? ''); // only kept in PHP, not stored

    // store as text (table columns are VARCHAR / TEXT)
    $nationality   = normalize_upper($_POST['nationality'] ?? '');
    $religion      = normalize_upper($_POST['religion'] ?? '');
    $gender        = normalize_upper($_POST['gender'] ?? '');
    $marital       = normalize_upper($_POST['maritalstatus'] ?? '');

    $esicno        = trim($_POST['esicno'] ?? '');
    $pfno          = trim($_POST['pfno'] ?? '');
    $uanno         = trim($_POST['uanno'] ?? '');
    $panno         = strtoupper(trim($_POST['panno'] ?? ''));
    $adharno       = trim($_POST['adharno'] ?? '');
    $driving       = $_POST['drivinglicence'] ?? '';   // "0" = Yes, "1" = No
    $drivingno     = trim($_POST['drivinglicenceno'] ?? '');
    $refname       = normalize_upper($_POST['refname'] ?? '');
    $passport      = $_POST['passport'] ?? '';         // "0" = Yes, "1" = No
    $passportid    = trim($_POST['passportid'] ?? '');
    $jobpost       = (int)($_POST['jobpost'] ?? 0);

    // Convert DOB
    $dob = parse_dmY_to_Ymd($dob_raw);

    // Required checks
    if ($candidatename === '') $errors[] = 'Candidate name is required.';
    if ($jobpost <= 0)         $errors[] = 'Please select a Job Post.';
    if ($coraddr === '')       $errors[] = 'Correspondence address is required.';
    if ($peraddr === '')       $errors[] = 'Permanent address is required.';
    if ($email === '')         $errors[] = 'Email is required.';
    if ($mobileno === '')      $errors[] = 'Mobile number is required.';
    if ($dob === null)         $errors[] = 'Please enter a valid Date of Birth.';
    if ($bloodgroup === '')    $errors[] = 'Please select Blood Group.';
    if ($nationality === '')   $errors[] = 'Please select Nationality.';
    if ($religion === '')      $errors[] = 'Please select Religion.';
    if ($gender   === '')      $errors[] = 'Please select Gender.';
    if ($marital  === '')      $errors[] = 'Please select Marital Status.';

    // PAN required + format   
    if ($panno === '') {
        $errors[] = 'PAN Number is required.';
    } elseif (!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $panno)) {
        $errors[] = 'Please enter valid PAN Number (e.g. ABCDE1234F).';
    }

    if ($driving === '')  $errors[] = 'Please select Driving License (Yes/No).';
    if ($passport === '') $errors[] = 'Please select Passport (Yes/No).';

    // Mobile vs alternate mobile check
    if ($altmobileno !== '' && $altmobileno === $mobileno) {
        $errors[] = 'Alternate Mobile No. should not be same as Mobile No.';
    }


// ESIC: optional but if provided must be up to 10 digits
$esicno = trim($_POST['esicno'] ?? '');
if ($esicno !== '' && !preg_match('/^[0-9]{1,10}$/', $esicno)) {
    $errors[] = 'Please enter a valid Priv. E.S.I.C No. (up to 10 digits).';
}

// UAN: optional but if provided must be up to 12 digits
$uanno = trim($_POST['uanno'] ?? '');
if ($uanno !== '' && !preg_match('/^[0-9]{1,12}$/', $uanno)) {
    $errors[] = 'Please enter a valid Priv. UAN No. (up to 12 digits).';
}







    // Education arrays
    $degree       = $_POST['degree']       ?? [];
    $university   = $_POST['university']   ?? [];
    $passingyear  = $_POST['passingyear']  ?? [];
    $percentage   = $_POST['percentage']   ?? [];
   // $certimark    = $_POST['certimark']    ?? [];
    $class        = $_POST['class']        ?? [];
    $cgpa         = $_POST['cgpa']         ?? [];

    if (!is_array($degree) || count(array_filter($degree)) === 0) {
        $errors[] = 'Please add at least one Educational Qualification.';
    }

    // Experience arrays
    $organization = $_POST['organization'] ?? [];
    $position_arr = $_POST['position']     ?? [];
    $joiningdate  = $_POST['joiningdate']  ?? [];
    $leavingdate  = $_POST['leavingdate']  ?? [];
    $salary       = $_POST['salary']       ?? [];
    //$psalary      = $_POST['psalary']      ?? [];

    // Family arrays
    $fname   = $_POST['name']      ?? [];
    $frel    = $_POST['relation']  ?? [];
    $fdep    = $_POST['dependent'] ?? [];
    $fdob    = $_POST['dob_fam']   ?? [];
    $fincome = $_POST['income']    ?? [];

    /* ----------- File uploads (simple) ----------- */





    // avoid NULL going into NOT NULL columns
    $photo_name = $photo_name ?? '';
    $slip_name  = $slip_name  ?? '';
    $cv_name = $cv_name ?? '';
    $altmobileno = $altmobileno ?? '';
    $esicno     = $esicno     ?? '';
    $pfno       = $pfno       ?? '';
    $uanno      = $uanno      ?? '';
    $adharno    = $adharno    ?? '';
    $drivingno  = $drivingno  ?? '';
    $passportid = $passportid ?? '';

    /* ----------- If no errors, save to DB ----------- */
    if (!$errors) {
        
        $tempDir  = __DIR__ . '/uploads/candidate_temp';
$finalDir = __DIR__ . '/uploads/candidate_profile';


        $con->begin_transaction();
        try {

$photo_name = move_temp_to_final($photo_token, $tempDir, $finalDir, 'photo');
$slip_name  = move_temp_to_final($slip_token,  $tempDir, $finalDir, 'salary slip');
$cv_name    = move_temp_to_final($cv_token,    $tempDir, $finalDir, 'cv');

            
            
            $created_by  = 0;
            $modified_by = 0;

            // EXACT TABLE COLUMNS (jos_erp_candidateprofile)
            // regdate is DATE NOT NULL → we use CURDATE() (no time part)
         $sql = "INSERT INTO jos_erp_candidateprofile
(
    regdate, created_by, modified_by,
    candidatename, correspondaddress, permanentaddress,
    email, mobileno, altmobileno, dob,
    nationality, religion, gender, maritalstatus,
    bloodgroup, esicno, pfno, panno, adharno,
    drivinglicence, passport,
    photo, salaryslip, uanno,
    drivinglicenceno, passportid, abagcm, refname, cv, jobpost
)
VALUES
(
    CURDATE(), ?, ?,
    ?, ?, ?,
    ?, ?, ?, ?,
    ?, ?, ?, ?,
    ?, ?, ?, ?, ?,
    ?, ?,
    ?, ?, ?,
    ?, ?, ?, ?, ?, ?
)";

$stmt = $con->prepare($sql);
if (!$stmt) {
    throw new Exception('Prepare failed: ' . $con->error);
}

/*
PARAM COUNT CHECK
- CURDATE() → no bind
- ? placeholders → 29
*/

// 29 placeholders => 29 types => 29 vars
// last one (jobpost) is INT, created/modified are INT, rest strings
$types = 'iissssssssssssssssssssssssssi';

$stmt->bind_param(
    $types,
    $created_by,      // i
    $modified_by,     // i
    $candidatename,   // s
    $coraddr,         // s
    $peraddr,         // s
    $email,           // s
    $mobileno,        // s
    $altmobileno,     // s
    $dob,             // s
    $nationality,     // s
    $religion,        // s
    $gender,          // s
    $marital,         // s
    $bloodgroup,      // s
    $esicno,          // s
    $pfno,            // s
    $panno,           // s
    $adharno,         // s
    $driving,         // s  ("0"/"1")
    $passport,        // s  ("0"/"1")
    $photo_name,      // s
    $slip_name,       // s
    $uanno,           // s
    $drivingno,       // s
    $passportid,      // s
    $know_agcm,       // s
    $refname,         // s
    $cv_name,         // s
    $jobpost          // i
);



$stmt->execute();

if ($stmt->affected_rows <= 0) {
    throw new Exception('Insert candidate failed.');
}

$candidate_id = $stmt->insert_id;
$stmt->close();




            // EDUCATION GRID
           $sqlEdu = "INSERT INTO jos_erp_educationalquali_grid
           (eid, degree, university, passingyear, percentage, class, cgpa)
           VALUES (?,?,?,?,?,?,?)";
$stmtEdu = $con->prepare($sqlEdu);
if (!$stmtEdu) {
    throw new Exception('Prepare edu failed: ' . $con->error);
}
for ($i = 0; $i < count($degree); $i++) {
    $deg = trim($degree[$i] ?? '');
    if ($deg === '') continue;
    $uni  = trim($university[$i]  ?? '');
    $yr   = trim($passingyear[$i] ?? '');
    $perc = trim($percentage[$i]  ?? '');
    // certimark removed
    $cls  = trim($class[$i]       ?? '');
    $cg   = trim($cgpa[$i]        ?? '');

    $stmtEdu->bind_param(
        'issssss',
        $candidate_id, $deg, $uni, $yr, $perc, $cls, $cg
    );
    $stmtEdu->execute();
}
$stmtEdu->close();

           // EXPERIENCE GRID
$sqlExp = "INSERT INTO jos_erp_experience_grid
           (expid, organization, position, joiningdate, leavingdate, salary)
           VALUES (?,?,?,?,?,?)";
$stmtExp = $con->prepare($sqlExp);
if (!$stmtExp) {
    throw new Exception('Prepare exp failed: ' . $con->error);
}
for ($i = 0; $i < count($organization); $i++) {
    $org = trim($organization[$i] ?? '');
    if ($org === '') continue;
    $pos = trim($position_arr[$i] ?? '');
    $jd  = parse_dmY_to_Ymd($joiningdate[$i] ?? '');
    $ld  = parse_dmY_to_Ymd($leavingdate[$i] ?? '');
    $sal = trim($salary[$i] ?? '');
    $jd  = $jd ?? ''; // avoid NULL
    $ld  = $ld ?? '';
    $stmtExp->bind_param(
        'isssss',
        $candidate_id, $org, $pos, $jd, $ld, $sal
    );
    $stmtExp->execute();
}
$stmtExp->close();


            // FAMILY GRID
            $sqlFam = "INSERT INTO jos_erp_profile_familydetails_grid
                       (fid, name, relation, dependent, dob, income)
                       VALUES (?,?,?,?,?,?)";
            $stmtFam = $con->prepare($sqlFam);
            if (!$stmtFam) {
                throw new Exception('Prepare fam failed: ' . $con->error);
            }
            for ($i = 0; $i < count($fname); $i++) {
                $n  = normalize_upper($fname[$i] ?? '');
                if ($n === '') continue;
                $rl = normalize_upper($frel[$i]  ?? '');
                $dp = trim($fdep[$i]   ?? '');
                $db = parse_dmY_to_Ymd($fdob[$i] ?? '');
                $ic = trim($fincome[$i] ?? '');
                $db = $db ?? '';
                $stmtFam->bind_param(
                    'isssss',
                    $candidate_id, $n, $rl, $dp, $db, $ic
                );
                $stmtFam->execute();
            }
                       $stmtFam->close();
                       
                       
                       
                       
                    /* ---------- MOVE TEMP FILES TO FINAL FOLDER ---------- */


/* ---------- END FILE MOVE ---------- */
   
                       
                       

            $con->commit();

            // redirect to success screen with this candidate id
            header('Location: candidate_sucessscreen.php?id=' . (int)$candidate_id);
            exit;

        } catch (Throwable $e) {
            $con->rollback();
            $errors[] = 'Error saving form: ' . $e->getMessage();
        }

    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Candidate Job Application Form</title>
<meta name="viewport" content="width=device-width, initial-scale=1">

<!-- Flatpickr for date pickers -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<style>
/* ------------- CSS (same layout, cleaned a bit) ------------- */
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
    max-width: 1180px;
    margin: 30px auto;
    padding: 0 15px 40px;
}

.card {
    background: #ffffff;
    border-radius: 18px;
    padding: 28px 26px 32px;
    box-shadow: 0 18px 45px rgba(15, 23, 42, 0.15);
}

/* HEADER */
.header-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 8px;
}
.header-title {
    font-size: 22px;
    font-weight: 700;
    letter-spacing: 0.02em;
}
.header-sub {
    font-size: 12px;
    color: #6b7280;
}
.badge {
    font-size: 11px;
    padding: 6px 14px;
    border-radius: 16px;
    border: 1px solid #2563eb;
    color: #2563eb;
    background: #eff6ff;
}

/* SECTION TITLES */
.section-title {
    font-size: 13px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    margin: 24px 0 4px;
}
.section-sub {
    font-size: 11px;
    color: #9ca3af;
    margin-bottom: 10px;
}

/* SECTION BOX */
.section-box {
    border-radius: 14px;
    border: 1px dashed #e5e7eb;
    background: #f9fafb;
    padding: 16px 16px 10px;
    margin-bottom: 10px;
}

/* GRID LAYOUT */
.form-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 14px 18px;
}
.form-field {
    flex: 0 0 calc(33.333% - 12px);
    min-width: 230px;
}
.form-field-full {
    flex: 0 0 100%;
}

/* Label */
.form-field label {
    display: block;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    margin-bottom: 4px;
    color: #4b5563;
}
.form-field span.required { color: #ef4444; }

/* INPUTS */
.form-field input[type="text"],
.form-field input[type="email"],
.form-field input[type="number"],
.form-field input[type="file"],
.form-field select,
.form-field textarea {
    width: 100%;
    border-radius: 10px;
    border: 1px solid #d1d5db;
    padding: 8px 12px;
    font-size: 13px;
    outline: none;
    background: #ffffff;
    line-height: 1.3;
}
.form-field input[type="text"],
.form-field input[type="email"],
.form-field input[type="number"],
.form-field select {
    height: 38px;
}
.form-field textarea {
    min-height: 70px;
    resize: vertical;
    padding-top: 8px;
}
.form-field input:focus,
.form-field select:focus,
.form-field textarea:focus {
    border-color: #2563eb;
    box-shadow: 0 0 0 1px rgba(37,99,235,0.12);
}

/* TABLES FOR GRIDS */
.repeater-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 6px;
}
.repeater-title { font-size: 13px; font-weight: 600; }
.repeater-sub   { font-size: 11px; color: #9ca3af; }

.repeater-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    margin-top: 4px;
}
.repeater-table th,
.repeater-table td {
    border-bottom: 1px solid #e5e7eb;
    padding: 6px 8px;
    text-align: left;
}
.repeater-table th {
    font-weight: 600;
    text-transform: uppercase;
    font-size: 11px;
    color: #6b7280;
}

/* BUTTONS */
.btn-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 18px;
    padding: 6px 16px;
    font-size: 12px;
    font-weight: 600;
    border: none;
    cursor: pointer;
    transition: transform 0.08s ease, box-shadow 0.08s ease, background 0.08s ease;
}
.btn-pill-primary {
    background: #10b981;
    color: #ffffff;
    box-shadow: 0 8px 20px rgba(16,185,129,0.45);
}
.btn-pill-primary:hover {
    transform: translateY(-1px);
    box-shadow: 0 12px 30px rgba(16,185,129,0.55);
}
.btn-primary-main {
    border-radius: 18px;
    background: #2563eb;
    color: #ffffff;
    padding: 8px 20px;
    border: none;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 10px 30px rgba(37,99,235,0.45);
}
.btn-primary-main:hover {
    box-shadow: 0 14px 32px rgba(37,99,235,0.55);
    transform: translateY(-1px);
}
.btn-secondary {
    border-radius: 18px;
    padding: 8px 18px;
    font-size: 13px;
    border: 1px solid #d1d5db;
    background: #ffffff;
    color: #374151;
    cursor: pointer;
}
.btn-secondary:hover { background: #f9fafb; }

.form-footer {
    display: flex;
    justify-content: flex-start;
    gap: 10px;
    margin-top: 22px;
}

/* action buttons in grid */
.action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    padding: 3px 10px;
    font-size: 11px;
    font-weight: 500;
    border: 1px solid transparent;
    cursor: pointer;
    margin-right: 4px;
}
.action-btn.edit-btn {
    background: #eff6ff;
    color: #2563eb;
    border-color: #bfdbfe;
}
.action-btn.edit-btn:hover { background: #dbeafe; }
.action-btn.del-btn {
    background: #fef2f2;
    color: #b91c1c;
    border-color: #fecaca;
}
.action-btn.del-btn:hover { background: #fee2e2; }

/* MESSAGES */
.error-text {
    font-size: 11px;
    color: #ef4444;
    margin-top: 4px;
}
.alert-success {
    padding: 10px 14px;
    border-radius: 8px;
    background: #ecfdf5;
    color: #166534;
    font-size: 13px;
    margin-bottom: 10px;
}
.alert-error {
    padding: 10px 14px;
    border-radius: 8px;
    background: #fef2f2;
    color: #991b1b;
    font-size: 13px;
    margin-bottom: 6px;
}

/* MODALS */
.modal-backdrop-lite {
    position: fixed;
    inset: 0;
    background: rgba(15,23,42,0.42);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 1050;
}
.modal-backdrop-lite.active { display: flex; }

.modal-lite {
    background: #ffffff;
    border-radius: 18px;
    max-width: 780px;
    width: 96%;
    padding: 20px 22px 18px;
    box-shadow: 0 22px 55px rgba(15,23,42,0.45);
}
.modal-lite-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
}
.modal-lite-title { font-size: 15px; font-weight: 600; }
.modal-close {
    border: none;
    background: none;
    font-size: 18px;
    cursor: pointer;
}
.modal-lite-footer {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 14px;
}

/* modal form grid – 2 columns on desktop/tablet */
.modal-lite .form-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 12px 16px;
}
.modal-lite .form-field {
    flex: 0 0 calc(50% - 10px);
    min-width: 220px;
}

/* RESPONSIVE */
@media (max-width: 1024px) {
    .form-field {
        flex: 0 0 calc(50% - 10px);
        min-width: 210px;
    }
}
@media (max-width: 768px) {
    .card { padding: 20px 16px 22px; }
    .header-row { flex-direction: column; align-items: flex-start; gap: 6px; }
    .form-grid { flex-direction: column; }
    .form-field,
    .modal-lite .form-field {
        flex: 0 0 100%;
        min-width: 100%;
    }
    .repeater-table { font-size: 11px; }
}


.form-loader {
    position: fixed;
    inset: 0;
    background: rgba(15,23,42,0.45);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 9999;
}

.form-loader-box {
    background: #ffffff;
    padding: 18px 24px;
    border-radius: 14px;
    box-shadow: 0 18px 45px rgba(15,23,42,0.4);
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    min-width: 220px;
}

.spinner {
    width: 32px;
    height: 32px;
    border-radius: 999px;
    border: 3px solid #e5e7eb;
    border-top-color: #2563eb;
    animation: spin 0.75s linear infinite;
}

.loader-text {
    font-size: 13px;
    color: #111827;
    text-align: center;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

</style>
</head>



<body>
    
    <div id="upload-loader" class="form-loader" style="display:none;">
    <div class="form-loader-box">
        <div class="spinner"></div>
        <div class="loader-text">Uploading file…<br>Please wait.</div>
    </div>
</div>
    
<div class="page-wrap">
    <div class="card">
        <div class="header-row">
            <div>
                <div class="header-title">Candidate Job Application Form</div>
                <div class="header-sub">
                    Please fill all required details. All text fields will be stored in UPPERCASE where applicable.
                </div>
            </div>
            <span class="badge">Public Application</span>
        </div>

        <?php if ($success): ?>
            <div class="alert-success">Thank you. Your application has been submitted successfully.</div>
        <?php endif; ?>
        <?php foreach ($errors as $err): ?>
            <div class="alert-error"><?php echo h($err); ?></div>
        <?php endforeach; ?>

        <!-- FORM -->
        <form id="candidateForm" method="post" enctype="multipart/form-data">

            <!-- BASIC INFO -->
            <div class="section-title">Basic Information</div>
            <div class="section-sub">Registration date &amp; personal basics (registration date is captured automatically)</div>
            <div class="section-box">
                <div class="form-grid">
                    <div class="form-field">
                        <label>Candidate Name <span class="required">*</span></label>
                        <input type="text" name="candidatename"
                               value="<?php echo h($_POST['candidatename'] ?? ''); ?>" required>
                    </div>
                    <div class="form-field">
                        <label>Job Post <span class="required">*</span></label>
                        <select name="jobpost" required>
                            <option value="">Select Job Post</option>
                            <?php
                            $jobpost_old = $_POST['jobpost'] ?? '';
                            foreach ($jobposts as $jp) {
                                $sel = ($jobpost_old == $jp['id']) ? 'selected' : '';
                                echo '<option value="'.(int)$jp['id'].'" '.$sel.'>'.h($jp['name']).'</option>';
                            }
                            ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label>Correspondence Address <span class="required">*</span></label>
                        <textarea name="correspondaddress" required><?php echo h($_POST['correspondaddress'] ?? ''); ?></textarea>
                    </div>
                    <div class="form-field">
                        <label>Permanent Address <span class="required">*</span></label>
                        <textarea name="permanentaddress" required><?php echo h($_POST['permanentaddress'] ?? ''); ?></textarea>
                    </div>
                    <div class="form-field">
                        <label>Email ID <span class="required">*</span></label>
                        <input type="email" name="email" value="<?php echo h($_POST['email'] ?? ''); ?>" required>
                    </div>
                    <div class="form-field">
                        <label>Mobile No. <span class="required">*</span></label>
                        <input type="text" class="js-mobile"
                               name="mobileno" maxlength="10"
                               value="<?php echo h($_POST['mobileno'] ?? ''); ?>" required>
                    </div>
                    <div class="form-field">
                        <label>Alternate Mobile No.</label>
                        <input type="text" class="js-mobile"
                               name="altmobileno" maxlength="10"
                               value="<?php echo h($_POST['altmobileno'] ?? ''); ?>">
                    </div>
                    <div class="form-field">
                        <label>Date of Birth (DD-MM-YYYY) <span class="required">*</span></label>
                        <input type="text" class="js-date" name="dob"
                               value="<?php echo h($_POST['dob'] ?? ''); ?>" placeholder="DD-MM-YYYY" required>
                    </div>
                    <div class="form-field">
                        <label>Blood Group <span class="required">*</span></label>
                        <select name="bloodgroup" required>
                            <option value="">Select bloodgroup</option>
                            <?php
                            $bgold = $_POST['bloodgroup'] ?? '';
                            foreach ($bloodgroups as $bg) {
                                $sel = ($bgold === $bg) ? 'selected' : '';
                                echo '<option value="'.h($bg).'" '.$sel.'>'.h($bg).'</option>';
                            }
                            ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label>How did you come to know about AKASHGANGA?</label>
                        <input type="text" name="abagcm" value="<?php echo h($_POST['abagcm'] ?? ''); ?>">
                    </div>
                </div>
            </div>

            <!-- DEMOGRAPHIC -->
            <div class="section-title">Demographic Details</div>
            <div class="section-sub">Nationality, religion, gender, marital status</div>
            <div class="section-box">
                <div class="form-grid">
                    <div class="form-field">
                        <label>Nationality <span class="required">*</span></label>
                        <select name="nationality" required>
                            <option value="">Select Nationality</option>
                            <?php
                            $nat_old = $_POST['nationality'] ?? '';
                            foreach ($nationalities as $n) {
                                $val = $n['name'];
                                $sel = ($nat_old === $val) ? 'selected' : '';
                                echo '<option value="'.h($val).'" '.$sel.'>'.h($n['name']).'</option>';
                            }
                            ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label>Religion <span class="required">*</span></label>
                        <select name="religion" required>
                            <option value="">Select Religion</option>
                            <?php
                            $rel_old = $_POST['religion'] ?? '';
                            foreach ($religions as $r) {
                                $val = $r['name'];
                                $sel = ($rel_old === $val) ? 'selected' : '';
                                echo '<option value="'.h($val).'" '.$sel.'>'.h($r['name']).'</option>';
                            }
                            ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label>Gender <span class="required">*</span></label>
                        <select name="gender" required>
                            <option value="">Select Gender</option>
                            <?php
                            $gen_old = $_POST['gender'] ?? '';
                            foreach ($genders as $g) {
                                $val = $g['name'];
                                $sel = ($gen_old === $val) ? 'selected' : '';
                                echo '<option value="'.h($val).'" '.$sel.'>'.h($g['name']).'</option>';
                            }
                            ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label>Marital Status <span class="required">*</span></label>
                        <select name="maritalstatus" required>
                            <option value="">Select Marital Status</option>
                            <?php
                            $mar_old = $_POST['maritalstatus'] ?? '';
                            foreach ($maritals as $m) {
                                $val = $m['name'];
                                $sel = ($mar_old === $val) ? 'selected' : '';
                                echo '<option value="'.h($val).'" '.$sel.'>'.h($m['name']).'</option>';
                            }
                            ?>
                        </select>
                    </div>
                </div>
            </div>

            <!-- IDs -->
            <div class="section-title">Identification Numbers</div>
            <div class="section-sub">PAN, ESIC, PF, UAN, Aadhaar</div>
            <div class="section-box">
                <div class="form-grid">
                    <div class="form-field">
                        <label>I.T. PAN No. <span class="required">*</span></label>
                        <input type="text" name="panno" maxlength="10"
                               value="<?php echo h($_POST['panno'] ?? ''); ?>"
                               required
                               pattern="[A-Z]{5}[0-9]{4}[A-Z]"
                               title="Enter PAN in format ABCDE1234F">
                    </div>
                    <div class="form-field">
                        <label>Aadhaar Card No.</label>
                        <input type="text" name="adharno" maxlength="12"
                               value="<?php echo h($_POST['adharno'] ?? ''); ?>">
                    </div>
                   <div class="form-field">
    <label>Priv. E.S.I.C No.</label>
    <input type="text"
           name="esicno"
           maxlength="10"
           inputmode="numeric"
           pattern="\d{1,10}"
           title="Up to 10 digits"
           value="<?php echo h($_POST['esicno'] ?? ''); ?>">
</div>

<div class="form-field">
    <label>Priv. UAN No.</label>
    <input type="text"
           name="uanno"
           maxlength="12"
           inputmode="numeric"
           pattern="\d{1,12}"
           title="Up to 12 digits"
           value="<?php echo h($_POST['uanno'] ?? ''); ?>">
</div>

                    
                    <div class="form-field">
                        <label>Priv. P.F. No.</label>
                        <input type="text" name="pfno" value="<?php echo h($_POST['pfno'] ?? ''); ?>">
                    </div>
                    
                </div>
            </div>

            <!-- PHOTO -->
        <div class="form-field">
    <label>Upload Photo</label>
    <input type="file" name="photo" id="photo-input" accept=".jpg,.jpeg,.png">
    <input type="hidden" name="photo_token" id="photo-token">
    <div class="section-sub" id="photo-status" style="margin-top:4px;">Allowed: JPG / JPEG / PNG, max 300 KB.</div>
</div>

<div class="form-field">
    <label>Salary Slip</label>
    <input type="file" name="salaryslip" id="slip-input" accept=".jpg,.jpeg,.png,.pdf">
    <input type="hidden" name="slip_token" id="slip-token">
    <div class="section-sub" id="slip-status" style="margin-top:4px;">Optional – last drawn salary slip (max 300 KB).</div>
</div>

<div class="form-field">
    <label>Upload CV</label>
    <input type="file" name="cv" id="cv-input" accept=".jpg,.jpeg,.png,.pdf">
    <input type="hidden" name="cv_token" id="cv-token">
    <div class="section-sub" id="cv-status" style="margin-top:4px;">Optional – resume / biodata (max 1 MB).</div>
</div>


            <!-- DRIVING & PASSPORT -->
            <div class="section-title">Driving License &amp; Passport</div>
            <div class="section-sub">Mandatory only if you select YES</div>
            <div class="section-box">
                <div class="form-grid">
                    <div class="form-field">
                        <label>Driving License <span class="required">*</span></label>
                        <select name="drivinglicence" id="driving-select" required>
                            <option value="">Select Driving License</option>
                            <?php $dr_old = $_POST['drivinglicence'] ?? ''; ?>
                            <option value="0" <?php echo $dr_old==='0'?'selected':''; ?>>Yes</option>
                            <option value="1" <?php echo $dr_old==='1'?'selected':''; ?>>No</option>
                        </select>
                    </div>
                    <div class="form-field" id="drivingno-field">
                        <label>Driving License No.</label>
                        <input type="text" name="drivinglicenceno" id="drivingno-input"
                               value="<?php echo h($_POST['drivinglicenceno'] ?? ''); ?>">
                    </div>
                    <div class="form-field">
                        <label>Passport <span class="required">*</span></label>
                        <select name="passport" id="passport-select" required>
                            <option value="">Select Passport</option>
                            <?php $ps_old = $_POST['passport'] ?? ''; ?>
                            <option value="0" <?php echo $ps_old==='0'?'selected':''; ?>>Yes</option>
                            <option value="1" <?php echo $ps_old==='1'?'selected':''; ?>>No</option>
                        </select>
                    </div>
                    <div class="form-field" id="passportid-field">
                        <label>Passport ID</label>
                        <input type="text" name="passportid" id="passportid-input"
                               value="<?php echo h($_POST['passportid'] ?? ''); ?>">
                    </div>
                    <div class="form-field">
                        <label>Reference Name</label>
                        <input type="text" name="refname"
                               value="<?php echo h($_POST['refname'] ?? ''); ?>">
                    </div>
                </div>
            </div>

            <!-- EDUCATION GRID -->
            <div class="section-title">Educational Qualification</div>
            <div class="section-sub">Add one or more qualifications</div>
            <div class="section-box">
                <div class="repeater-header">
                    <div>
                        <div class="repeater-title">Your Degrees</div>
                        <div class="repeater-sub" id="edu-empty-text">No qualifications added yet.</div>
                    </div>
                    <button type="button" class="btn-pill btn-pill-primary" data-modal-open="edu-modal">+ Add</button>
                </div>
                <table class="repeater-table" id="edu-table" style="display:none;">
                   <thead>
                        <tr>
                        <th>Degree</th>
                        <th>University</th>
                        <th>Year</th>
                        <th>% Marks</th>
                        <th>Class / Grade</th>
                        <th>CGPA</th>
                        <th>Actions</th>
                        </tr>
                        </thead>
                    <tbody id="edu-tbody"></tbody>
                </table>
                <div id="edu-hidden-inputs" style="display:none;"></div>
                <div id="edu-error" class="error-text" style="display:none;"></div>
                
            </div>

            <!-- EXPERIENCE GRID -->
            <div class="section-title">Experience (Previous Employment)</div>
            <div class="section-sub">Add past organizations you worked with</div>
            <div class="section-box">
                <div class="repeater-header">
                    <div>
                        <div class="repeater-title">Previous Jobs</div>
                        <div class="repeater-sub" id="exp-empty-text">No experience added yet.</div>
                    </div>
                    <button type="button" class="btn-pill btn-pill-primary" data-modal-open="exp-modal">+ Add</button>
                </div>
                <table class="repeater-table" id="exp-table" style="display:none;">
                    <thead>
                <tr>
                <th>Organization</th>
                <th>Position</th>
                <th>Date of Joining</th>
                <th>Date of Leaving</th>
                <th>Salary (Monthly)</th>
                <th>Actions</th>
                </tr>
                </thead>
                    <tbody id="exp-tbody"></tbody>
                </table>
            </div>

            <!-- FAMILY GRID -->
            <div class="section-title">Family Members</div>
            <div class="section-sub">Dependents and financial background</div>
            <div class="section-box">
                <div class="repeater-header">
                    <div>
                        <div class="repeater-title">Family Records</div>
                        <div class="repeater-sub" id="fam-empty-text">No family members added yet.</div>
                    </div>
                    <button type="button" class="btn-pill btn-pill-primary" data-modal-open="fam-modal">+ Add</button>
                </div>
                <table class="repeater-table" id="fam-table" style="display:none;">
                    <thead>
                    <tr>
                        <th>Name</th>
                        <th>Relation</th>
                        <th>Dependent?</th>
                        <th>Date of Birth</th>
                        <th>Income</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody id="fam-tbody"></tbody>
                </table>
            </div>

            <!-- Footer buttons -->
            <div class="form-footer">
                <button type="submit" class="btn-primary-main">Submit Application</button>
                <button type="reset" class="btn-secondary">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- MODALS (same markup as before, only JS below changed a bit for stability) -->
<!-- EDUCATION MODAL -->
<div class="modal-backdrop-lite" id="edu-modal">
    <div class="modal-lite">
        <div class="modal-lite-header">
            <div class="modal-lite-title">Educational Qualification</div>
            <button type="button" class="modal-close" data-modal-close="edu-modal">&times;</button>
        </div>
        <div class="form-grid">
            <div class="form-field">
                <label>Degree <span class="required">*</span></label>
                <input type="text" id="edu-degree">
            </div>
            <div class="form-field">
                <label>University <span class="required">*</span></label>
                <input type="text" id="edu-university">
            </div>
            <div class="form-field">
                <label>Year of Passing <span class="required">*</span></label>
                <input type="text" id="edu-year" maxlength="4" placeholder="YYYY">
            </div>
            <div class="form-field">
                <label>% of Marks</label>
                <input type="text" id="edu-percentage">
            </div>
            <!-- Certificate / Marks removed -->
            <div class="form-field">
                <label>Class / Grade</label>
                <input type="text" id="edu-class">
            </div>
            <div class="form-field">
                <label>CGPA</label>
                <input type="text" id="edu-cgpa">
            </div>
        </div>
        <div id="edu-modal-error" class="error-text" style="display:none;"></div>
        <div class="modal-lite-footer">
            <button type="button" class="btn-secondary" data-modal-close="edu-modal">Cancel</button>
            <button type="button" class="btn-primary-main" id="edu-save-btn">Save &amp; Continue</button>
        </div>
    </div>
</div>

<!-- EXPERIENCE MODAL -->
<div class="modal-backdrop-lite" id="exp-modal">
    <div class="modal-lite">
        <div class="modal-lite-header">
            <div class="modal-lite-title">Experience (Previous Employment)</div>
            <button type="button" class="modal-close" data-modal-close="exp-modal">&times;</button>
        </div>
       <div class="form-grid">
    <div class="form-field">
        <label>Organization <span class="required">*</span></label>
        <input type="text" id="exp-org">
    </div>
    <div class="form-field">
        <label>Position <span class="required">*</span></label>
        <input type="text" id="exp-position">
    </div>
    <div class="form-field">
        <label>Date of Joining</label>
        <input type="text" class="js-date" id="exp-joining" placeholder="DD-MM-YYYY">
    </div>
    <div class="form-field">
        <label>Date of Leaving</label>
        <input type="text" class="js-date" id="exp-leaving" placeholder="DD-MM-YYYY">
    </div>
    <div class="form-field">
        <label>Salary (Monthly)</label>
        <input type="text" id="exp-salary">
    </div>
</div>
        <div id="exp-modal-error" class="error-text" style="display:none;"></div>
        <div class="modal-lite-footer">
            <button type="button" class="btn-secondary" data-modal-close="exp-modal">Cancel</button>
            <button type="button" class="btn-primary-main" id="exp-save-btn">Save &amp; Continue</button>
        </div>
    </div>
</div>

<!-- FAMILY MODAL -->
<div class="modal-backdrop-lite" id="fam-modal">
    <div class="modal-lite">
        <div class="modal-lite-header">
            <div class="modal-lite-title">Family Member</div>
            <button type="button" class="modal-close" data-modal-close="fam-modal">&times;</button>
        </div>
        <div class="form-grid">
            <div class="form-field">
                <label>Name <span class="required">*</span></label>
                <input type="text" id="fam-name">
            </div>
            <div class="form-field">
                <label>Relation <span class="required">*</span></label>
                <input type="text" id="fam-relation">
            </div>
            <div class="form-field">
                <label>Dependent? <span class="required">*</span></label>
                <select id="fam-dependent">
                    <option value="">Select</option>
                    <option value="Yes">Yes</option>
                    <option value="No">No</option>
                </select>
            </div>
            <div class="form-field">
                <label>Date of Birth</label>
                <input type="text" class="js-date" id="fam-dob" placeholder="DD-MM-YYYY">
            </div>
            <div class="form-field">
                <label>Income</label>
                <input type="text" id="fam-income">
            </div>
        </div>
        <div id="fam-modal-error" class="error-text" style="display:none;"></div>
        <div class="modal-lite-footer">
            <button type="button" class="btn-secondary" data-modal-close="fam-modal">Cancel</button>
            <button type="button" class="btn-primary-main" id="fam-save-btn">Save &amp; Continue</button>
        </div>
    </div>
</div>

<script>
(function(){
  const $  = (sel, ctx=document) => ctx.querySelector(sel);
  const $$ = (sel, ctx=document) => Array.prototype.slice.call(ctx.querySelectorAll(sel));

  /* =========================
     MODAL OPEN / CLOSE
  ========================== */
  $$('[data-modal-open]').forEach(btn => {
    btn.addEventListener('click', () => {
      const id = btn.getAttribute('data-modal-open');
      const modal = document.getElementById(id);
      if (modal) modal.classList.add('active');
    });
  });
  $$('[data-modal-close]').forEach(btn => {
    btn.addEventListener('click', () => {
      const id = btn.getAttribute('data-modal-close');
      const modal = document.getElementById(id);
      if (modal) modal.classList.remove('active');
    });
  });

  /* =========================
     EDUCATION GRID (NO CERTIMARK)
  ========================== */
  let eduEditIndex = null;
  const eduTable      = $('#edu-table');
  const eduTbody      = $('#edu-tbody');
  const eduEmpty      = $('#edu-empty-text');
  const eduError      = $('#edu-error');
  const eduModalError = $('#edu-modal-error');
  const eduHidden     = document.getElementById('edu-hidden-inputs');

  function refreshEdu() {
    const hasRows = eduTbody.children.length > 0;
    eduTable.style.display = hasRows ? 'table' : 'none';
    eduEmpty.textContent = hasRows ? '' : 'No qualifications added yet.';
  }

  function createHiddenInputsForRow(idx, values) {
    const existing = eduHidden.querySelectorAll('[data-row="'+idx+'"]');
    existing.forEach(n => n.remove());

    const names = ['degree','university','passingyear','percentage','class','cgpa'];
    names.forEach((nm, i) => {
      const inp = document.createElement('input');
      inp.type = 'hidden';
      inp.name = nm + '[]';
      inp.value = values[i] || '';
      inp.setAttribute('data-row', idx);
      eduHidden.appendChild(inp);
    });
  }

  function addOrUpdateEduRow(valuesObj) {
    const { degree, university, year, percentage, grade, cgpa } = valuesObj;
    let tr;
    let rowIdx;

    if (eduEditIndex !== null) {
      tr = eduTbody.querySelector('tr[data-index="'+eduEditIndex+'"]');
      if (!tr) return;
      rowIdx = eduEditIndex;
      tr.innerHTML = '';
    } else {
      rowIdx = String(Date.now()) + Math.floor(Math.random()*1000);
      tr = document.createElement('tr');
      tr.setAttribute('data-index', rowIdx);
      eduTbody.appendChild(tr);
    }

    const cells = [degree, university, year, percentage, grade, cgpa];
    cells.forEach(text => {
      const td = document.createElement('td');
      td.textContent = text || '';
      tr.appendChild(td);
    });

    const tdAct = document.createElement('td');
    tdAct.innerHTML =
      '<button type="button" class="action-btn edit-btn edu-edit">Edit</button>' +
      '<button type="button" class="action-btn del-btn edu-del">Delete</button>';
    tr.appendChild(tdAct);

    createHiddenInputsForRow(rowIdx, cells);

    eduEditIndex = null;
    refreshEdu();
  }

  const eduSaveBtn = $('#edu-save-btn');
  if (eduSaveBtn) {
    eduSaveBtn.addEventListener('click', function(){
      const degree     = $('#edu-degree').value.trim();
      const university = $('#edu-university').value.trim();
      const year       = $('#edu-year').value.trim();
      const percentage = $('#edu-percentage').value.trim();
      const grade      = $('#edu-class').value.trim();
      const cgpa       = $('#edu-cgpa').value.trim();

      eduModalError.style.display = 'none';
      if (!degree || !university || !year) {
        eduModalError.textContent = 'Degree, University and Year are required.';
        eduModalError.style.display = 'block';
        return;
      }

      addOrUpdateEduRow({degree, university, year, percentage, grade, cgpa});

      ['edu-degree','edu-university','edu-year','edu-percentage','edu-class','edu-cgpa']
        .forEach(id => { $('#'+id).value = ''; });

      document.getElementById('edu-modal').classList.remove('active');
    });
  }

  eduTbody.addEventListener('click', function(e){
    const tr = e.target.closest('tr');
    if (!tr) return;
    const idx = tr.getAttribute('data-index');

    if (e.target.classList.contains('edu-del')) {
      const hiddenInputs = eduHidden.querySelectorAll('[data-row="'+idx+'"]');
      hiddenInputs.forEach(n => n.remove());
      tr.remove();
      refreshEdu();
    } else if (e.target.classList.contains('edu-edit')) {
      eduEditIndex = idx;
      const tds = tr.querySelectorAll('td');
      $('#edu-degree').value     = tds[0].textContent.trim();
      $('#edu-university').value = tds[1].textContent.trim();
      $('#edu-year').value       = tds[2].textContent.trim();
      $('#edu-percentage').value = tds[3].textContent.trim();
      $('#edu-class').value      = tds[4].textContent.trim();
      $('#edu-cgpa').value       = tds[5].textContent.trim();
      eduModalError.style.display = 'none';
      document.getElementById('edu-modal').classList.add('active');
    }
  });

  refreshEdu();

  /* =========================
     EXPERIENCE GRID
  ========================== */
  let expEditIndex = null;
  const expTable      = $('#exp-table');
  const expTbody      = $('#exp-tbody');
  const expEmpty      = $('#exp-empty-text');
  const expModalError = $('#exp-modal-error');

  function refreshExp(){
    const has = expTbody.children.length > 0;
    expTable.style.display = has ? 'table' : 'none';
    expEmpty.textContent = has ? '' : 'No experience added yet.';
  }

  function addOrUpdateExpRow(values) {
    const { org, position, joining, leaving, salary } = values;
    let tr;
    let rowIdx;

    if (expEditIndex !== null) {
      tr = expTbody.querySelector('tr[data-index="'+expEditIndex+'"]');
      if (!tr) return;
      rowIdx = expEditIndex;
      tr.innerHTML = '';
    } else {
      rowIdx = String(Date.now()) + Math.floor(Math.random()*1000);
      tr = document.createElement('tr');
      tr.setAttribute('data-index', rowIdx);
      expTbody.appendChild(tr);
    }

    const cells = [org, position, joining, leaving, salary];
    const names = ['organization','position','joiningdate','leavingdate','salary'];

    cells.forEach((text, i) => {
      const td = document.createElement('td');
      const span = document.createElement('span');
      span.textContent = text || '';
      td.appendChild(span);

      const inp = document.createElement('input');
      inp.type = 'hidden';
      inp.name = names[i] + '[]';
      inp.value = text || '';
      td.appendChild(inp);

      tr.appendChild(td);
    });

    const tdAct = document.createElement('td');
    tdAct.innerHTML =
      '<button type="button" class="action-btn edit-btn exp-edit">Edit</button>' +
      '<button type="button" class="action-btn del-btn exp-del">Delete</button>';
    tr.appendChild(tdAct);

    expEditIndex = null;
    refreshExp();
  }

  const expSaveBtn = $('#exp-save-btn');
  if (expSaveBtn) {
    expSaveBtn.addEventListener('click', function(){
      const org      = $('#exp-org').value.trim();
      const position = $('#exp-position').value.trim();
      const joining  = $('#exp-joining').value.trim();
      const leaving  = $('#exp-leaving').value.trim();
      const salary   = $('#exp-salary').value.trim();

      expModalError.style.display = 'none';
      if (!org || !position) {
        expModalError.textContent = 'Organization and Position are required.';
        expModalError.style.display = 'block';
        return;
      }

      addOrUpdateExpRow({org, position, joining, leaving, salary});

      ['exp-org','exp-position','exp-joining','exp-leaving','exp-salary']
        .forEach(id => { $('#'+id).value = ''; });

      document.getElementById('exp-modal').classList.remove('active');
    });
  }

  expTbody.addEventListener('click', function(e){
    const tr = e.target.closest('tr');
    if (!tr) return;

    if (e.target.classList.contains('exp-del')) {
      tr.remove();
      refreshExp();
    } else if (e.target.classList.contains('exp-edit')) {
      expEditIndex = tr.getAttribute('data-index');
      const tds = tr.querySelectorAll('td');
      $('#exp-org').value      = tds[0].querySelector('span')?.textContent.trim() || '';
      $('#exp-position').value = tds[1].querySelector('span')?.textContent.trim() || '';
      $('#exp-joining').value  = tds[2].querySelector('span')?.textContent.trim() || '';
      $('#exp-leaving').value  = tds[3].querySelector('span')?.textContent.trim() || '';
      $('#exp-salary').value   = tds[4].querySelector('span')?.textContent.trim() || '';
      expModalError.style.display = 'none';
      document.getElementById('exp-modal').classList.add('active');
    }
  });

  refreshExp();

  /* =========================
     FAMILY GRID
  ========================== */
  let famEditIndex = null;
  const famTable      = $('#fam-table');
  const famTbody      = $('#fam-tbody');
  const famEmpty      = $('#fam-empty-text');
  const famModalError = $('#fam-modal-error');

  function refreshFam(){
    const has = famTbody.children.length > 0;
    famTable.style.display = has ? 'table' : 'none';
    famEmpty.textContent = has ? '' : 'No family members added yet.';
  }

  function addOrUpdateFamRow(values) {
    const { name, relation, dependent, dob, income } = values;
    let tr;
    let rowIdx;

    if (famEditIndex !== null) {
      tr = famTbody.querySelector('tr[data-index="'+famEditIndex+'"]');
      if (!tr) return;
      rowIdx = famEditIndex;
      tr.innerHTML = '';
    } else {
      rowIdx = String(Date.now()) + Math.floor(Math.random()*1000);
      tr = document.createElement('tr');
      tr.setAttribute('data-index', rowIdx);
      famTbody.appendChild(tr);
    }

    const cells = [name, relation, dependent, dob, income];
    const names = ['name','relation','dependent','dob_fam','income'];

    cells.forEach((text, i) => {
      const td = document.createElement('td');
      const span = document.createElement('span');
      span.textContent = text || '';
      td.appendChild(span);

      const inp = document.createElement('input');
      inp.type = 'hidden';
      inp.name = names[i] + '[]';
      inp.value = text || '';
      td.appendChild(inp);

      tr.appendChild(td);
    });

    const tdAct = document.createElement('td');
    tdAct.innerHTML =
      '<button type="button" class="action-btn edit-btn fam-edit">Edit</button>' +
      '<button type="button" class="action-btn del-btn fam-del">Delete</button>';
    tr.appendChild(tdAct);

    famEditIndex = null;
    refreshFam();
  }

  const famSaveBtn = $('#fam-save-btn');
  if (famSaveBtn) {
    famSaveBtn.addEventListener('click', function(){
      const name      = $('#fam-name').value.trim();
      const relation  = $('#fam-relation').value.trim();
      const dependent = $('#fam-dependent').value.trim();
      const dob       = $('#fam-dob').value.trim();
      const income    = $('#fam-income').value.trim();

      famModalError.style.display = 'none';
      if (!name || !relation || !dependent) {
        famModalError.textContent = 'Name, Relation and Dependent are required.';
        famModalError.style.display = 'block';
        return;
      }

      addOrUpdateFamRow({name, relation, dependent, dob, income});

      ['fam-name','fam-relation','fam-dependent','fam-dob','fam-income']
        .forEach(id => { $('#'+id).value=''; });

      document.getElementById('fam-modal').classList.remove('active');
    });
  }

  famTbody.addEventListener('click', function(e){
    const tr = e.target.closest('tr');
    if (!tr) return;

    if (e.target.classList.contains('fam-del')) {
      tr.remove();
      refreshFam();
    } else if (e.target.classList.contains('fam-edit')) {
      famEditIndex = tr.getAttribute('data-index');
      const tds = tr.querySelectorAll('td');
      $('#fam-name').value      = tds[0].querySelector('span')?.textContent.trim() || '';
      $('#fam-relation').value  = tds[1].querySelector('span')?.textContent.trim() || '';
      $('#fam-dependent').value = tds[2].querySelector('span')?.textContent.trim() || '';
      $('#fam-dob').value       = tds[3].querySelector('span')?.textContent.trim() || '';
      $('#fam-income').value    = tds[4].querySelector('span')?.textContent.trim() || '';
      famModalError.style.display = 'none';
      document.getElementById('fam-modal').classList.add('active');
    }
  });

  refreshFam();

  /* =========================
     NUMERIC-ONLY (MOBILE + ESIC/UAN)
  ========================== */
  $$('.js-mobile').forEach(inp => {
    inp.addEventListener('input', () => {
      inp.value = inp.value.replace(/\D/g, '');
    });
  });

  // ESIC + UAN numeric-only
  $$('input[name="esicno"], input[name="uanno"]').forEach(inp => {
    inp.addEventListener('input', () => {
      inp.value = inp.value.replace(/\D/g, '');
      const max = inp.getAttribute('maxlength');
      if (max) inp.value = inp.value.slice(0, Number(max));
    });
  });

  /* =========================
     REQUIRED FIELDS BLUR VALIDATION
  ========================== */
  $$('input[required], select[required], textarea[required]').forEach(el => {
    el.addEventListener('blur', () => {
      if (!el.checkValidity()) el.reportValidity();
    });
  });

  /* =========================
     DRIVING / PASSPORT TOGGLE
  ========================== */
  function refreshDrivingPassport() {
    const dlSel   = $('#driving-select');
    const dlField = $('#drivingno-field');
    const dlInput = $('#drivingno-input');

    const ppSel   = $('#passport-select');
    const ppField = $('#passportid-field');
    const ppInput = $('#passportid-input');

    if (dlSel && dlField && dlInput) {
      if (dlSel.value === '0') {
        dlField.style.display = '';
        dlInput.disabled = false;
        dlInput.required = true;
      } else if (dlSel.value === '1') {
        dlField.style.display = 'none';
        dlInput.value = '';
        dlInput.disabled = true;
        dlInput.required = false;
      } else {
        dlField.style.display = '';
        dlInput.disabled = false;
        dlInput.required = false;
      }
    }

    if (ppSel && ppField && ppInput) {
      if (ppSel.value === '0') {
        ppField.style.display = '';
        ppInput.disabled = false;
        ppInput.required = true;
      } else if (ppSel.value === '1') {
        ppField.style.display = 'none';
        ppInput.value = '';
        ppInput.disabled = true;
        ppInput.required = false;
      } else {
        ppField.style.display = '';
        ppInput.disabled = false;
        ppInput.required = false;
      }
    }
  }

  if ($('#driving-select')) $('#driving-select').addEventListener('change', refreshDrivingPassport);
  if ($('#passport-select')) $('#passport-select').addEventListener('change', refreshDrivingPassport);
  refreshDrivingPassport();

  /* =========================
     FLATPICKR
  ========================== */
  if (typeof flatpickr !== 'undefined') {
    flatpickr(".js-date", { dateFormat: "d-m-Y", allowInput: true });
  }

  /* =========================
     AJAX TEMP UPLOAD
  ========================== */
  async function uploadTempFile(fieldId, tokenId, statusId, maxBytes) {
    const input  = document.getElementById(fieldId);
    const token  = document.getElementById(tokenId);
    const status = document.getElementById(statusId);
    const loader = document.getElementById('upload-loader');

    if (!input || !input.files || input.files.length === 0) {
      if (token) token.value = '';
      if (status) status.textContent = 'No file selected.';
      return;
    }

    const file = input.files[0];

    if (file.size > maxBytes) {
      const mb = (maxBytes / (1024*1024)).toFixed(2);
      alert('Selected file is too large. Maximum allowed size is ' + mb + ' MB.');
      input.value = '';
      if (token) token.value = '';
      if (status) status.textContent = 'File too large, please select a smaller file.';
      return;
    }

    if (loader) loader.style.display = 'flex';
    if (status) status.textContent = 'Uploading… please wait.';

    try {
      const fd = new FormData();
      fd.append('upload_field', fieldId);
      fd.append('file', file);

      const res = await fetch('upload_candidate_temp.php', { method: 'POST', body: fd });
      const data = await res.json().catch(() => null);

      if (!res.ok || !data || !data.status) {
        const msg = (data && data.message) ? data.message : 'Upload failed.';
        alert(msg);
        input.value = '';
        if (token) token.value = '';
        if (status) status.textContent = 'Upload failed. Please try again.';
        return;
      }

      if (token) token.value = data.token || '';
      if (status) status.textContent = 'Uploaded: ' + (file.name || 'file') + ' (' + (data.size_human || '') + ')';

    } catch (err) {
      console.error(err);
      alert('Network error while uploading file.');
      input.value = '';
      if (token) token.value = '';
      if (status) status.textContent = 'Upload failed. Please try again.';
    } finally {
      if (loader) loader.style.display = 'none';
    }
  }

  /* =========================
     FORM SUBMIT VALIDATION (ONLY ONCE)
  ========================== */
  function isUploading(fieldId, tokenId) {
  const inp = document.getElementById(fieldId);
  const tok = document.getElementById(tokenId);
  const chosen = (inp && inp.files && inp.files.length > 0);
  const token  = (tok ? tok.value.trim() : '');
  return (chosen && !token);
}

const formEl = document.getElementById('candidateForm');

if (formEl) {
  formEl.addEventListener('submit', function (e) {

    // 1) Block submit if any temp upload is still pending
    if (isUploading('photo-input', 'photo-token')) {
      e.preventDefault();
      alert('Photo upload is in progress. Please wait.');
      return;
    }
    if (isUploading('slip-input', 'slip-token')) {
      e.preventDefault();
      alert('Salary Slip upload is in progress. Please wait.');
      return;
    }
    if (isUploading('cv-input', 'cv-token')) {
      e.preventDefault();
      alert('CV upload is in progress. Please wait.');
      return;
    }

    // 2) If temp upload is done, disable file inputs so browser won't upload again
    ['photo-input', 'slip-input', 'cv-input'].forEach(id => {
      const el = document.getElementById(id);
      if (el && el.getAttribute('data-tempdone') === '1') {
        el.disabled = true;
      }
    });

    // 3) Mobile vs alternate mobile validation
    const mob = (document.querySelector('input[name="mobileno"]')?.value || '').trim();
    const alt = (document.querySelector('input[name="altmobileno"]')?.value || '').trim();
    if (mob && alt && mob === alt) {
      e.preventDefault();
      alert('Alternate Mobile No should not be same as Mobile No.');
      return;
    }

    // 4) Education grid validation
    if (typeof eduError !== 'undefined' && eduError) eduError.style.display = 'none';
    if (typeof eduTbody !== 'undefined' && eduTbody && eduTbody.children.length === 0) {
      e.preventDefault();
      eduError.textContent = 'Please add at least one Educational Qualification.';
      eduError.style.display = 'block';
      eduError.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }

    // 5) HTML5 validation
    if (!formEl.checkValidity()) {
      e.preventDefault();
      formEl.reportValidity();
      return;
    }
  });
}

  /* =========================
     BIND UPLOAD CHANGE EVENTS
  ========================== */
  const photoInput = document.getElementById('photo-input');
  const slipInput  = document.getElementById('slip-input');
  const cvInput    = document.getElementById('cv-input');

  if (photoInput) photoInput.addEventListener('change', () => uploadTempFile('photo-input', 'photo-token', 'photo-status', 300 * 1024));
  if (slipInput)  slipInput.addEventListener('change',  () => uploadTempFile('slip-input',  'slip-token',  'slip-status',  300 * 1024));
  if (cvInput)    cvInput.addEventListener('change',    () => uploadTempFile('cv-input',    'cv-token',    'cv-status',   1024 * 1024));

})();
</script>




</body>
</html>
