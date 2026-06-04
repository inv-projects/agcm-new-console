<?php
/* ============================================================
 * CUSTOMER MASTER – FINAL ERP VERSION
 * ============================================================ */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/includes/initialize.php';
date_default_timezone_set('Asia/Kolkata');

if (!$con instanceof mysqli) {
    die('Database connection missing');
}

/* ---------------- HELPERS ---------------- */
function h($v){ return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
function up($v){ return mb_strtoupper(trim($v ?? ''), 'UTF-8'); }

/* ---------------- LOAD STATES ---------------- */
$states = [];
$rs = $con->query("SELECT id, name FROM jos_crm_mstates ORDER BY name");
while ($r = $rs->fetch_assoc()) $states[] = $r;





/* ---------------- EDIT LOAD ---------------- */
$data  = [];
$sites = [];
$id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

if ($id > 0) {
    $q = $con->query("SELECT * FROM jos_ierp_customermaster WHERE id=$id");
    $data = $q ? $q->fetch_assoc() : [];

    $sq = $con->query("SELECT * FROM jos_crm_siteaddress_grid WHERE cid=$id");
    while ($s = $sq->fetch_assoc()) $sites[] = $s;
}

/* ---------------- DEFAULT SAFE VALUES ---------------- */
$defaults = [
    'registrationdate'     => date('Y-m-d'),

    'name'                 => '',
    'ownername'            => '',
    'owmobileno'           => '',

    'address'              => '',
    'billlandmark'         => '',
    'billpincode'          => '',
    'stateid'              => '',
    'billdistrictid'       => '',
    'billtalukaid'         => '',
    'mobile'               => '',
    'whatsappno'           => '',
    'billemail'            => '',

    'udyogaadhar'          => '',
    'panno'                => '',
    'gst_applicable'       => '',
    'gstno'                => '',
    'msme_applicable'      => '',
    'msmeno'               => '',

    'bank_hyp_applicable'  => '',
    'bank_hypothecation'   => '',
    'bankname'             => '',
    'branchname'           => '',
    'accountno'            => '',
    'ifsc'                 => '',
    'bankaddress'          => '',

    'transport_name'       => '',
    'transport_other'      => '',
];

if (!is_array($data)) {
    $data = [];
}
$data = array_merge($defaults, $data);


/* ---------------- SAVE ---------------- */
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = (int)($_POST['id'] ?? 0);

    /* BASIC */
   $registrationdate = !empty($_POST['registrationdate'])
    ? $_POST['registrationdate']
    : date('Y-m-d');

    $name       = up($_POST['name']);
    $ownername  = up($_POST['ownername']);
    $owmobileno = $_POST['owmobileno'];

    /* BILLING */
    $address         = up($_POST['address']);
    $billlandmark    = up($_POST['billlandmark']);
    $billpincode     = $_POST['billpincode'];
    $stateid         = $_POST['stateid'];
    $billdistrictid  = $_POST['billdistrictid'];
    $billtalukaid    = $_POST['billtalukaid'];
    $mobile          = $_POST['mobile'];
    $whatsappno      = $_POST['whatsappno'];
    $billemail       = $_POST['billemail'];

    /* COMPANY */
    $udyogaadhar     = $_POST['udyogaadhar'];
    $panno           = up($_POST['panno']);
   $gst_applicable        = $_POST['gst_applicable'] ?? 'No';
    $gstno           = up($_POST['gstno']);
    $msme_applicable       = $_POST['msme_applicable'] ?? 'No';
    $msmeno          = up($_POST['msmeno']);

    /* BANK */
  $bank_hyp_applicable   = $_POST['bank_hyp_applicable'] ?? 'No';
    $bank_hypothecation = up($_POST['bank_hypothecation'] ?? '');
$bankname           = up($_POST['bankname'] ?? '');
$branchname         = up($_POST['branchname'] ?? '');
$accountno          = $_POST['accountno'] ?? '';
$ifsc               = up($_POST['ifsc'] ?? '');
$bankaddress        = up($_POST['bankaddress'] ?? '');


    /* TRANSPORT */
$transport_name  = up($_POST['transport_name'] ?? '');
$transport_other = up($_POST['transport_other'] ?? '');


    if ($name === '') $errors[] = 'Company Name is required';

    if (!$errors) {  
        $con->begin_transaction();
        try {

            if ($id > 0) {
                $sql = "UPDATE jos_ierp_customermaster SET
                    registrationdate=?, name=?, ownername=?, owmobileno=?,
                    address=?, billlandmark=?, billpincode=?, stateid=?, billdistrictid=?, billtalukaid=?,
                    mobile=?, whatsappno=?, billemail=?,
                    udyogaadhar=?, panno=?, gst_applicable=?, gstno=?,
                    msme_applicable=?, msmeno=?,
                    bank_hyp_applicable=?, bank_hypothecation=?, bankname=?, branchname=?,
                    accountno=?, ifsc=?, bankaddress=?,
                    transport_name=?, transport_other=?
                    WHERE id=?";
            } else {
                $sql = "INSERT INTO jos_ierp_customermaster SET
                    registrationdate=?, name=?, ownername=?, owmobileno=?,
                    address=?, billlandmark=?, billpincode=?, stateid=?, billdistrictid=?, billtalukaid=?,
                    mobile=?, whatsappno=?, billemail=?,
                    udyogaadhar=?, panno=?, gst_applicable=?, gstno=?,
                    msme_applicable=?, msmeno=?,
                    bank_hyp_applicable=?, bank_hypothecation=?, bankname=?, branchname=?,
                    accountno=?, ifsc=?, bankaddress=?,
                    transport_name=?, transport_other=?";
            }

            $stmt = $con->prepare($sql);

            $params = [
                $registrationdate, $name, $ownername, $owmobileno,
                $address, $billlandmark, $billpincode, $stateid, $billdistrictid, $billtalukaid,
                $mobile, $whatsappno, $billemail,
                $udyogaadhar, $panno, $gst_applicable, $gstno,
                $msme_applicable, $msmeno,
                $bank_hyp_applicable, $bank_hypothecation, $bankname, $branchname,
                $accountno, $ifsc, $bankaddress,
                $transport_name, $transport_other
            ];

            if ($id > 0) $params[] = $id;

            $stmt->bind_param(str_repeat('s', count($params)), ...$params);
            $stmt->execute();

            if ($id == 0) $id = $stmt->insert_id;

            /* SITE GRID */
            $con->query("DELETE FROM jos_crm_siteaddress_grid WHERE cid=$id");
            if (!empty($_POST['sitename'])) {
                foreach ($_POST['sitename'] as $i => $sn) {
                    if (trim($sn) == '') continue;
                    $sa = up($_POST['siteaddress'][$i]);
                    $p = $con->prepare("
                        INSERT INTO jos_crm_siteaddress_grid
(cid,sitename,siteaddress,sitelandmark,sitecontact,sitepincode,
 sitestate,sitedistrict,sitetaluka,sitemobile,sitewhatsapp,siteemail)
VALUES (?,?,?,?,?,?,?,?,?,?,?,?)

                    ");
                    $sn = up($sn);
                    $p->bind_param(
 "issssssiiiss",
 $id,
 $sn,
 $_POST['siteaddress'][$i],
 $_POST['sitelandmark'][$i],
 $_POST['sitecontact'][$i],
 $_POST['sitepincode'][$i],
 $_POST['sitestate'][$i],
 $_POST['sitedistrict'][$i],
 $_POST['sitetaluka'][$i],
 $_POST['sitemobile'][$i],
 $_POST['sitewhatsapp'][$i],
 $_POST['siteemail'][$i]
);

                    $p->execute();
                }
            }

            $con->commit();
            header("Location: customer_profile.php");
            exit;

        } catch (Throwable $e) {
            $con->rollback();
            $errors[] = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Customer Master</title>
<meta name="viewport" content="width=device-width, initial-scale=1">

<style>
body{margin:0;background:#e5ecff;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
.page{max-width:1200px;margin:30px auto;padding:0 15px}
.card{background:#fff;border-radius:18px;padding:28px;box-shadow:0 18px 45px rgba(15,23,42,.15)}
.section-title{font-size:13px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;margin:24px 0 4px}
.section-box{border:1px dashed #e5e7eb;border-radius:14px;padding:16px;background:#f9fafb}
.grid{display:flex;flex-wrap:wrap;gap:14px 18px}
.field{flex:0 0 calc(33.33% - 12px);min-width:220px}
.full{flex:0 0 100%}
label{font-size:11px;font-weight:600;text-transform:uppercase;color:#4b5563}
input,select,textarea{width:100%;border-radius:10px;border:1px solid #d1d5db;padding:8px 12px;font-size:13px}
textarea{min-height:70px}
button{border:none;border-radius:18px;padding:8px 20px;font-size:13px;font-weight:600;cursor:pointer}
.btn{background:#2563eb;color:#fff}
.btn-add{background:#10b981}
table{width:100%;border-collapse:collapse;margin-top:10px}
th,td{border:1px solid #e5e7eb;padding:6px;font-size:12px}
.error{color:#dc2626;font-size:13px}
@media(max-width:768px){.field{flex:0 0 100%}}


/* ===== SITE MODAL FIX ===== */
#siteModal .grid{
  display:flex;
  flex-wrap:wrap;
  gap:14px 18px;
}

#siteModal .field{
  flex:0 0 calc(33.33% - 12px);
}

#siteModal .field.full{
  flex:0 0 100%;
}

#siteModal input,
#siteModal select,
#siteModal textarea{
  width:100%;
}

@media(max-width:768px){
  #siteModal .field{
    flex:0 0 100%;
  }
}

select{
  height:36px;
}

</style>
</head>

<body>
<div class="page">
<div class="card">

<h2>Customer Master</h2>

<?php foreach ($errors as $e): ?>
<div class="error"><?php echo h($e); ?></div>
<?php endforeach; ?>

<form method="post">
<input type="hidden" name="id" value="<?php echo (int)($data['id'] ?? 0); ?>">

<!-- BASIC -->
<div class="section-title">Basic Information</div>
<div class="section-box">
<div class="grid">
<div class="field"><label>Registration Date *</label><input type="date" name="registrationdate" value="<?php echo h($data['registrationdate'] ?? date('Y-m-d')); ?>"></div>
<div class="field"><label>Company Name *</label><input name="name" value="<?php echo h($data['name'] ?? ''); ?>"></div>
<div class="field"><label>Owner Name</label><input name="ownername" value="<?php echo h($data['ownername'] ?? ''); ?>"></div>
<div class="field"><label>Owner Mobile</label><input name="owmobileno" value="<?php echo h($data['owmobileno'] ?? ''); ?>"></div>
</div>
</div>

<!-- BILLING -->
<div class="section-title">Billing Address</div>
<div class="section-box">
<div class="grid">
<div class="full"><label>Address *</label><textarea name="address"><?php echo h($data['address'] ?? ''); ?></textarea></div>
<div class="field"><label>Landmark</label><input name="billlandmark" value="<?php echo h($data['billlandmark'] ?? ''); ?>"></div>
<div class="field"><label>Pincode *</label><input name="billpincode" value="<?php echo h($data['billpincode'] ?? ''); ?>"></div>
<div class="field"><label>State *</label>
<select name="stateid" id="state">
<option value="">Select</option>
<?php foreach ($states as $s): ?>
<option value="<?php echo $s['id']; ?>" <?php if (($data['stateid'] ?? '') == $s['id']) echo 'selected'; ?>>
<?php echo h($s['name']); ?>
</option>
<?php endforeach; ?>
</select>
</div>
<div class="field"><label>District *</label><select name="billdistrictid" id="district"></select></div>
<div class="field"><label>Taluka *</label><select name="billtalukaid" id="taluka"></select></div>
<div class="field"><label>Mobile *</label><input name="mobile" value="<?php echo h($data['mobile'] ?? ''); ?>"></div>
<div class="field"><label>Whatsapp</label><input name="whatsappno" value="<?php echo h($data['whatsappno'] ?? ''); ?>"></div>
<div class="field"><label>Email</label><input name="billemail" value="<?php echo h($data['billemail'] ?? ''); ?>"></div>
</div>
</div>


<!-- SITE ADDRESS CARD GRID -->
<div class="section-title">Site Addresses</div>

<div class="section-box">
  <div style="display:flex;justify-content:space-between;align-items:center">
    <div>
      <strong>Site Records</strong><br>
      <small id="siteEmptyText">No site addresses added yet</small>
    </div>
    <button type="button" class="btn-add" onclick="openSiteModal()">+ Add</button>
  </div>

  <div id="siteCardList" style="margin-top:12px;display:grid;gap:10px"></div>
</div>


<!-- COMPANY -->
<div class="section-title">Company Details</div>
<div class="section-box">
<div class="grid">
<div class="field"><label>Udyog Aadhaar</label><input name="udyogaadhar" value="<?php echo h($data['udyogaadhar'] ?? ''); ?>"></div>
<div class="field"><label>PAN *</label><input name="panno" value="<?php echo h($data['panno'] ?? ''); ?>"></div>
<div class="field"><label>GST Applicable *</label>
<select name="gst_applicable" id="gst_applicable">
<option value="">Select</option>
<option value="Yes" <?php if (($data['gst_applicable'] ?? '')=='Yes') echo 'selected'; ?>>Yes</option>
<option value="No" <?php if (($data['gst_applicable'] ?? '')=='No') echo 'selected'; ?>>No</option>
</select>
</div>
<div class="field"><label>GST No</label><input name="gstno" id="gstno" value="<?php echo h($data['gstno'] ?? ''); ?>"></div>
<div class="field"><label>MSME Applicable *</label>
<select name="msme_applicable" id="msme_applicable">
<option value="">Select</option>
<option value="Yes" <?php if (($data['msme_applicable'] ?? '')=='Yes') echo 'selected'; ?>>Yes</option>
<option value="No" <?php if (($data['msme_applicable'] ?? '')=='No') echo 'selected'; ?>>No</option>
</select>
</div>
<div class="field"><label>MSME No</label><input name="msmeno" id="msmeno" value="<?php echo h($data['msmeno'] ?? ''); ?>"></div>
</div>
</div>

<!-- BANK -->
<div class="section-title">Bank Details</div>
<div class="section-box">
<div class="grid">
<div class="field"><label>Bank Hypothecation Applicable *</label>
<select name="bank_hyp_applicable" id="bank_hyp_applicable">
<option value="">Select</option>
<option value="Yes" <?php if (($data['bank_hyp_applicable'] ?? '')=='Yes') echo 'selected'; ?>>Yes</option>
<option value="No" <?php if (($data['bank_hyp_applicable'] ?? '')=='No') echo 'selected'; ?>>No</option>
</select>
</div>
<div class="field"><label>Bank Hypothecation</label><input name="bank_hypothecation" id="bank_hypothecation" value="<?php echo h($data['bank_hypothecation'] ?? ''); ?>"></div>
<div class="field"><label>Bank Name</label><input name="bankname" value="<?php echo h($data['bankname'] ?? ''); ?>"></div>
<div class="field"><label>Branch Name</label><input name="branchname" value="<?php echo h($data['branchname'] ?? ''); ?>"></div>
<div class="field"><label>Account No</label><input name="accountno" value="<?php echo h($data['accountno'] ?? ''); ?>"></div>
<div class="field"><label>IFSC</label><input name="ifsc" value="<?php echo h($data['ifsc'] ?? ''); ?>"></div>
<div class="full"><label>Bank Address</label><textarea name="bankaddress"><?php echo h($data['bankaddress'] ?? ''); ?></textarea></div>
</div>
</div>

<!-- TRANSPORT -->
<div class="section-title">Transport Details</div>
<div class="section-box">
<div class="grid">
<div class="field"><label>Transport</label>
<select name="transport_name" id="transport_name">
<option value="">Select</option>
<option value="SELF" <?php if (($data['transport_name'] ?? '')=='SELF') echo 'selected'; ?>>SELF</option>
<option value="VRL" <?php if (($data['transport_name'] ?? '')=='VRL') echo 'selected'; ?>>VRL</option>
<option value="TCI" <?php if (($data['transport_name'] ?? '')=='TCI') echo 'selected'; ?>>TCI</option>
<option value="OTHER" <?php if (($data['transport_name'] ?? '')=='OTHER') echo 'selected'; ?>>OTHER</option>
</select>
</div>
<div class="field"><label>Other Transport</label><input name="transport_other" id="transport_other" value="<?php echo h($data['transport_other'] ?? ''); ?>"></div>
</div>
</div>

<br>
<button type="submit" class="btn">Save Customer</button>

</form>
</div>
</div>

<script>
/* STATE → DISTRICT */
state.addEventListener('change',()=>{
 fetch('ajax_location.php?state='+state.value)
 .then(r=>r.text()).then(t=>district.innerHTML=t);
});

/* DISTRICT → TALUKA */
district.addEventListener('change',()=>{
 fetch('ajax_location.php?district='+district.value)
 .then(r=>r.text()).then(t=>taluka.innerHTML=t);
});

/* SITE GRID */
function addSite(){
 let tr=document.createElement('tr');
 tr.innerHTML=
 `<td><input name="sitename[]"></td>
  <td><textarea name="siteaddress[]"></textarea></td>
  <td><button type="button" onclick="this.closest('tr').remove()">X</button></td>`;
 document.querySelector('#siteTable tbody').appendChild(tr);
}

/* TOGGLES */
function toggle(selId,fieldId){
 const s=document.getElementById(selId);
 const f=document.getElementById(fieldId);
 function run(){
  if(s.value==='Yes'){ f.disabled=false; f.required=true; }
  else{ f.value=''; f.disabled=true; f.required=false; }
 }
 s.addEventListener('change',run);
 run();
}
toggle('gst_applicable','gstno');
toggle('msme_applicable','msmeno');
toggle('bank_hyp_applicable','bank_hypothecation');

/* TRANSPORT OTHER */
transport_name.addEventListener('change',()=>{
 if(transport_name.value==='OTHER'){
   transport_other.disabled=false;
   transport_other.required=true;
 }else{
   transport_other.value='';
   transport_other.disabled=true;
   transport_other.required=false;
 }
});
</script>

<div id="siteModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:999">
  <div style="background:#fff;max-width:900px;margin:5% auto;padding:20px;border-radius:12px">
    <h3>Add Site Address</h3>

    <div class="grid">
      <div class="field"><label>Sitename *</label><input id="m_sitename"></div>
      <div class="field full"><label>Address *</label><textarea id="m_siteaddress"></textarea></div>

      <div class="field"><label>Landmark</label><input id="m_sitelandmark"></div>
      <div class="field"><label>Contact Person</label><input id="m_sitecontact"></div>
      <div class="field"><label>Pincode *</label><input id="m_sitepincode"></div>

   <select id="m_sitestate">
  <option value="">Select State</option>
  <?php foreach ($states as $s): ?>
    <option value="<?= $s['id'] ?>"><?= h($s['name']) ?></option>
  <?php endforeach; ?>
</select>

      <div class="field"><label>District *</label><select id="m_sitedistrict"></select></div>
      <div class="field"><label>Taluka *</label><select id="m_sitetaluka"></select></div>

      <div class="field"><label>Mobile No.</label><input id="m_sitemobile"></div>
      <div class="field"><label>Whatsapp No.</label><input id="m_sitewhatsapp"></div>
      <div class="field"><label>Email</label><input id="m_siteemail"></div>
    </div>

    <br>
    <button type="button" class="btn" onclick="saveSite()">Save & Continue</button>
    <button type="button" onclick="closeSiteModal()">Cancel</button>
  </div>
</div>


<script>
function openSiteModal(){
  m_sitename.value='';
  m_siteaddress.value='';
  siteModal.style.display='block';
}

function closeSiteModal(){
  siteModal.style.display='none';
}


function saveSite(){
  if(!m_sitename.value || !m_siteaddress.value){
    alert('Sitename & Address required');
    return;
  }

  siteEmptyText.style.display='none';

  const card = document.createElement('div');
  card.className='site-card';

  card.innerHTML = `
    <div>
      <strong>${m_sitename.value}</strong><br>
      <small>${m_siteaddress.value}</small><br>
      <small>${m_sitecontact.value || ''}</small>

      <input type="hidden" name="sitename[]" value="${m_sitename.value}">
      <input type="hidden" name="siteaddress[]" value="${m_siteaddress.value}">
      <input type="hidden" name="sitelandmark[]" value="${m_sitelandmark.value}">
      <input type="hidden" name="sitecontact[]" value="${m_sitecontact.value}">
      <input type="hidden" name="sitepincode[]" value="${m_sitepincode.value}">
      <input type="hidden" name="sitestate[]" value="${m_sitestate.value}">
      <input type="hidden" name="sitedistrict[]" value="${m_sitedistrict.value}">
      <input type="hidden" name="sitetaluka[]" value="${m_sitetaluka.value}">
      <input type="hidden" name="sitemobile[]" value="${m_sitemobile.value}">
      <input type="hidden" name="sitewhatsapp[]" value="${m_sitewhatsapp.value}">
      <input type="hidden" name="siteemail[]" value="${m_siteemail.value}">
    </div>

    <button type="button" onclick="removeSiteCard(this)" class="site-delete">Delete</button>
  `;

  siteCardList.appendChild(card);
  closeSiteModal();
}
</script>

<?php foreach ($sites as $s): ?>
<script>
siteEmptyText.style.display='none';
const card=document.createElement('div');
card.className='site-card';
card.innerHTML=`
<div>
 <strong><?=h($s['sitename'])?></strong><br>
 <small><?=h($s['siteaddress'])?></small><br>
 <small><?=h($s['sitecontact'])?></small>

 <input type="hidden" name="sitename[]" value="<?=h($s['sitename'])?>">
 <input type="hidden" name="siteaddress[]" value="<?=h($s['siteaddress'])?>">
 <input type="hidden" name="sitelandmark[]" value="<?=h($s['sitelandmark'])?>">
 <input type="hidden" name="sitecontact[]" value="<?=h($s['sitecontact'])?>">
 <input type="hidden" name="sitepincode[]" value="<?=h($s['sitepincode'])?>">
 <input type="hidden" name="sitestate[]" value="<?=h($s['sitestate'])?>">
 <input type="hidden" name="sitedistrict[]" value="<?=h($s['sitedistrict'])?>">
 <input type="hidden" name="sitetaluka[]" value="<?=h($s['sitetaluka'])?>">
 <input type="hidden" name="sitemobile[]" value="<?=h($s['sitemobile'])?>">
 <input type="hidden" name="sitewhatsapp[]" value="<?=h($s['sitewhatsapp'])?>">
 <input type="hidden" name="siteemail[]" value="<?=h($s['siteemail'])?>">
</div>
<button type="button" onclick="removeSiteCard(this)" class="site-delete">Delete</button>
`;
siteCardList.appendChild(card);
</script>
<?php endforeach; ?>






</body>
</html>
