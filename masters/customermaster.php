<?php
/* ============================================================
 * Customer Master – FINAL (Dropdown + Cascade)
 * Table: jos_crm_mcustomers
 * Core ERP | ui_autoshell + ACL
 * ============================================================ */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);  
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}
date_default_timezone_set('Asia/Kolkata');

/* ---------------- Helpers ---------------- */
function h($v){ return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
function redirect_self(){ header('Location: customermaster.php'); exit; }

/* ---------------- ACL ---------------- */
$acl = erp_get_menu_meta_and_acl($con);
if (!($acl['can_view'] ?? false)) die('No permission');

$canAdd    = $acl['can_add'] ?? false;
$canEdit   = $acl['can_edit'] ?? false;
$canDelete = $acl['can_delete'] ?? false;

$user   = current_user();
$userid = (int)($user['id'] ?? 0);

/* ---------------- Mode ---------------- */
$mode   = '';
$editId = 0;
$row    = [];

/* ---------------- POST Controller ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $mode   = (string)($_POST['mode'] ?? '');
    $editId = (int)($_POST['edit_id'] ?? 0);

    if (isset($_POST['cancel'])) {
        redirect_self();
    }

    /* ---------- DELETE ---------- */
    if (isset($_POST['delete_id']) && $canDelete) {
        $did = (int)$_POST['delete_id'];
        $stmt = $con->prepare("DELETE FROM jos_crm_mcustomers WHERE id=?");
        $stmt->bind_param('i', $did);
        $stmt->execute();
        $stmt->close();
        redirect_self();
    }

    /* ---------- SAVE ---------- */
    if (isset($_POST['customer_form'])) {

        $id = (int)($_POST['id'] ?? 0);

        // IMPORTANT: all these are IDs (int) except text fields
        $date           = (string)($_POST['date'] ?? date('d-m-Y'));
        $companyname    = trim((string)($_POST['companyname'] ?? ''));
        $gstno          = trim((string)($_POST['gstno'] ?? ''));
        $emailid        = trim((string)($_POST['emailid'] ?? ''));
        $countryid      = (int)($_POST['countryid'] ?? 0);
        $stateid        = (int)($_POST['stateid'] ?? 0);
        $districtid     = (int)($_POST['districtid'] ?? 0);
        $talukaid       = (int)($_POST['talukaid'] ?? 0);
        $localityid     = (int)($_POST['localityid'] ?? 0);
        $address        = trim((string)($_POST['address'] ?? ''));
        $officecontact  = trim((string)($_POST['officecontact'] ?? ''));
        $contactperson1 = trim((string)($_POST['contactperson1'] ?? ''));
        $contactno1     = trim((string)($_POST['contactno1'] ?? ''));
        $priority       = (int)($_POST['priority'] ?? 0);
        $ownername      = trim((string)($_POST['ownername'] ?? ''));
        $mobileno       = trim((string)($_POST['mobileno'] ?? ''));
        $designation    = trim((string)($_POST['designation'] ?? ''));
        $supportedby    = (int)($_POST['supportedby'] ?? 0);
        $custcategory   = (int)($_POST['custcategory'] ?? 0);

        $con->begin_transaction();

        try {

            if ($id > 0) {

                if (!$canEdit) die('No permission');

                $sql = "UPDATE jos_crm_mcustomers SET
                        date=?, userid=?, companyname=?, gstno=?, emailid=?,
                        countryid=?, stateid=?, districtid=?, talukaid=?, localityid=?,
                        address=?, officecontact=?, contactperson1=?, contactno1=?,
                        priority=?, ownername=?, mobileno=?, designation=?,
                        supportedby=?, custcategory=?
                        WHERE id=?";

                $stmt = $con->prepare($sql);

                // types:
                // date(s), userid(i), company(s), gst(s), email(s),
                // country(i), state(i), district(i), taluka(i), locality(i),
                // address(s), office(s), person(s), contact(s),
                // priority(i), owner(s), mobile(s), designation(s),
                // supportedby(i), category(i), id(i)
                $stmt->bind_param(
                    'sisssiiiiissssisssiii',
                    $date, $userid, $companyname, $gstno, $emailid,
                    $countryid, $stateid, $districtid, $talukaid, $localityid,
                    $address, $officecontact, $contactperson1, $contactno1,
                    $priority, $ownername, $mobileno, $designation,
                    $supportedby, $custcategory, $id
                );

                $stmt->execute();
                $stmt->close();

            } else {

                if (!$canAdd) die('No permission');

                $sql = "INSERT INTO jos_crm_mcustomers
                        (date, userid, companyname, gstno, emailid,
                         countryid, stateid, districtid, talukaid, localityid,
                         address, officecontact, contactperson1, contactno1,
                         priority, ownername, mobileno, designation,
                         supportedby, custcategory)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";

                $stmt = $con->prepare($sql);

                // same as above but WITHOUT last id
                $stmt->bind_param(
                    'sisssiiiiissssisssii',
                    $date, $userid, $companyname, $gstno, $emailid,
                    $countryid, $stateid, $districtid, $talukaid, $localityid,
                    $address, $officecontact, $contactperson1, $contactno1,
                    $priority, $ownername, $mobileno, $designation,
                    $supportedby, $custcategory
                );

                $stmt->execute();
                $stmt->close();
            }

            $con->commit();
            redirect_self();

        } catch (Throwable $e) {
            $con->rollback();
            die("Save failed: " . $e->getMessage());
        }
    }
}

/* ---------------- Edit Load ---------------- */
if ($mode === 'edit' && $editId > 0) {
    $s = $con->prepare("SELECT * FROM jos_crm_mcustomers WHERE id=?");
    $s->bind_param('i', $editId);
    $s->execute();
    $row = $s->get_result()->fetch_assoc() ?: [];
    $s->close();
}

/* ---------------- Dropdown Masters ---------------- */
// If your country table name is different, replace here only.
$countries  = $con->query("SELECT id,name FROM jos_crm_country ORDER BY name");
$priorities = $con->query("SELECT id,name FROM jos_crm_priority ORDER BY name");
$categories = $con->query("SELECT id,name FROM jos_crm_customercategory ORDER BY name");
$users      = $con->query("SELECT id,name FROM jos_users ORDER BY name");

/* ---------------- List ---------------- */
$list = $con->query("
SELECT
  c.id,
  c.date,
  c.companyname,
  c.gstno,
  c.emailid,
  c.officecontact,
  c.contactperson1,
  c.contactno1,
  c.ownername,
  c.mobileno,
  c.designation,
  c.address,

  co.name  AS country,
  st.name  AS state,
  d.name   AS district,
  t.name   AS taluka,
  l.name   AS locality,

  p.name   AS priority,
  cat.name AS category,
  u.name   AS supported_by

FROM jos_crm_mcustomers c
LEFT JOIN jos_crm_country co        ON co.id = c.countryid
LEFT JOIN jos_crm_mstates st        ON st.id = c.stateid
LEFT JOIN jos_crm_district d        ON d.id = c.districtid
LEFT JOIN jos_crm_mcitys t          ON t.id = c.talukaid
LEFT JOIN jos_crm_locality l        ON l.id = c.localityid
LEFT JOIN jos_crm_priority p        ON p.id = c.priority
LEFT JOIN jos_crm_customercategory cat ON cat.id = c.custcategory
LEFT JOIN jos_users u               ON u.id = c.supportedby

ORDER BY c.id DESC
");

/* ---------------- UI ---------------- */
$pageTitle   = 'Customer Master';
$systemTitle = 'ERP Console';
$systemCode  = 'AGCM';

ob_start();
?>

<div class="master-wrap">
  <div class="headbar">
    <h1 class="page-title">Customer Master</h1>
  </div>

<?php if ($mode === 'add' || $mode === 'edit'): ?>

  <div class="card">
    <form method="post" enctype="multipart/form-data" class="erp-form">
      <input type="hidden" name="customer_form" value="1">
      <input type="hidden" name="mode" value="<?=h($mode)?>">
      <input type="hidden" name="id" value="<?= (int)($row['id'] ?? 0) ?>">

      <div class="erp-row cols-4">
        <div class="erp-field">
          <label>Registration Date</label>
          <input class="datepicker" name="date" value="<?=h($row['date'] ?? date('d-m-Y'))?>">
        </div>
        <div class="erp-field">
          <label>Company Name</label>
          <input name="companyname" value="<?=h($row['companyname'] ?? '')?>">
        </div>
        <div class="erp-field">
          <label>GST No</label>
          <input name="gstno" value="<?=h($row['gstno'] ?? '')?>">
        </div>
        <div class="erp-field">
          <label>Email</label>
          <input name="emailid" value="<?=h($row['emailid'] ?? '')?>">
        </div>
      </div>

      <div class="erp-row cols-5">
        <div class="erp-field">
          <label>Country</label>
          <select class="inp" name="countryid" id="countryid">
            <option value="">Select</option>
            <?php while($c = $countries->fetch_assoc()): ?>
              <option value="<?=$c['id']?>" <?=((int)($row['countryid'] ?? 0)==(int)$c['id'])?'selected':''?>>
                <?=h($c['name'])?>
              </option>
            <?php endwhile; ?>
          </select>
        </div>

        <div class="erp-field">
          <label>State</label>
          <select class="inp" name="stateid" id="stateid">
            <option value="">Select</option>
          </select>
        </div>

        <div class="erp-field">
          <label>District</label>
          <select class="inp" name="districtid" id="districtid">
            <option value="">Select</option>
          </select>
        </div>

        <div class="erp-field">
          <label>Taluka</label>
          <select class="inp" name="talukaid" id="talukaid">
            <option value="">Select</option>
          </select>
        </div>

        <div class="erp-field">
          <label>Locality</label>
          <select class="inp" name="localityid" id="localityid">
            <option value="">Select</option>
          </select>
        </div>
      </div>

      <div class="erp-row cols-4">
        <div class="erp-field" style="grid-column: span 2;">
          <label>Address</label>
          <textarea name="address"><?=h($row['address'] ?? '')?></textarea>
        </div>
        <div class="erp-field">
          <label>Office Contact</label>
          <input name="officecontact" value="<?=h($row['officecontact'] ?? '')?>">
        </div>
        <div class="erp-field">
          <label>Contact Person</label>
          <input name="contactperson1" value="<?=h($row['contactperson1'] ?? '')?>">
        </div>
      </div>

      <div class="erp-row cols-4">
        <div class="erp-field">
          <label>Contact No</label>
          <input name="contactno1" value="<?=h($row['contactno1'] ?? '')?>">
        </div>
        <div class="erp-field">
          <label>Owner Name</label>
          <input name="ownername" value="<?=h($row['ownername'] ?? '')?>">
        </div>
        <div class="erp-field">
          <label>Owner Mobile No</label>
          <input name="mobileno" value="<?=h($row['mobileno'] ?? '')?>">
        </div>
        <div class="erp-field">
          <label>Designation</label>
          <input name="designation" value="<?=h($row['designation'] ?? '')?>">
        </div>
      </div>

      <div class="erp-row cols-4">
        <div class="erp-field">
          <label>Priority</label>
          <select class="inp" name="priority">
            <option value="">Select</option>
            <?php while($p = $priorities->fetch_assoc()): ?>
              <option value="<?=$p['id']?>" <?=((int)($row['priority'] ?? 0)==(int)$p['id'])?'selected':''?>>
                <?=h($p['name'])?>
              </option>
            <?php endwhile; ?>
          </select>
        </div>

        <div class="erp-field">
          <label>Category</label>
          <select class="inp" name="custcategory">
            <option value="">Select</option>
            <?php while($cc = $categories->fetch_assoc()): ?>
              <option value="<?=$cc['id']?>" <?=((int)($row['custcategory'] ?? 0)==(int)$cc['id'])?'selected':''?>>
                <?=h($cc['name'])?>
              </option>
            <?php endwhile; ?>
          </select>
        </div>

        <div class="erp-field">
          <label>Supported By</label>
          <select class="inp" name="supportedby">
            <option value="">Select</option>
            <?php while($u = $users->fetch_assoc()): ?>
              <option value="<?=$u['id']?>" <?=((int)($row['supportedby'] ?? 0)==(int)$u['id'])?'selected':''?>>
                <?=h($u['name'])?>
              </option>
            <?php endwhile; ?>
          </select>
        </div>

        <div class="erp-field">
          <label>Visiting Card</label>
          <input type="file" name="visitingcard">
        </div>
      </div>

      <div class="erp-actions">
        <button class="btn success">Submit</button>
        <button name="cancel" class="btn danger" value="1">Cancel</button>
      </div>
    </form>
  </div>

<?php else: ?>

  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;">
      <h2 style="margin:0;">Customer List</h2>

      <?php if ($canAdd): ?>
      <form method="post" style="margin:0;">
        <input type="hidden" name="mode" value="add">
        <button class="btn primary">+ Add Customer</button>
      </form>
      <?php endif; ?>
    </div>

    <table class="table table-bordered table-striped">
<thead>
<tr>
  <th>#</th>
  <th>Company</th>
  <th>Mobile</th>
  <th>Email</th>
  <th>Location</th>
  <th>Priority</th>
  <th>Category</th>
  <th>Supported By</th>
  <th>Contact Person</th>
  <th>Office Contact</th>
  <th>Action</th>
</tr>
</thead>

<tbody>
<?php $i=1; while($r=$list->fetch_assoc()): ?>
<tr>
  <td><?=$i++?></td>
  <td><?=h($r['companyname'])?></td>
  <td><?=h($r['mobileno'])?></td>
  <td><?=h($r['emailid'])?></td>

 <td title="<?=h($r['address'])?>">
  <?=h($r['locality'])?>,
  <?=h($r['taluka'])?>,
  <?=h($r['district'])?>,
  <?=h($r['state'])?>,
  <?=h($r['country'])?>
</td>


  <td><?=h($r['priority'])?></td>
  <td><?=h($r['category'])?></td>
  <td><?=h($r['supported_by'])?></td>
  <td><?=h($r['contactperson1'])?></td>
  <td><?=h($r['officecontact'])?></td>

  <td>
    <form method="post" style="display:inline">
      <input type="hidden" name="mode" value="edit">
      <input type="hidden" name="edit_id" value="<?=$r['id']?>">
      <button class="btn btn-xs btn-primary">Edit</button>
    </form>

    <form method="post" style="display:inline" onsubmit="return confirm('Delete?')">
      <input type="hidden" name="delete_id" value="<?=$r['id']?>">
      <button class="btn btn-xs btn-danger">Delete</button>
    </form>
  </td>
</tr>
<?php endwhile; ?>
</tbody>
</table>

           
  </div>

<?php endif; ?>

</div>

<!-- jQuery + jQuery UI Datepicker -->
<link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>

<script>
$(function(){
  $('.datepicker').datepicker({ dateFormat:'dd-mm-yy' });

  function fillSelect($sel, rows, selectedId){
    var html = '<option value="">Select</option>';
    for(var i=0;i<rows.length;i++){
      var s = (selectedId && String(rows[i].id) === String(selectedId)) ? ' selected' : '';
      html += '<option value="'+rows[i].id+'"'+s+'>'+rows[i].name+'</option>';
    }
    $sel.html(html);
  }

  function load(type, parentId, $target, selectedId, cb){
    if(!parentId){ fillSelect($target, [], selectedId); if(cb) cb(); return; }
    $.ajax({
      url: 'customer_ajax.php',
      type: 'POST',
      dataType: 'json',
      data: { type:type, id: parentId },
      success: function(rows){
        fillSelect($target, rows, selectedId);
        if(cb) cb();
      },
      error: function(xhr){
        console.log('AJAX error', type, xhr.responseText);
        fillSelect($target, [], selectedId);
        if(cb) cb();
      }
    });
  }

  // cascade change events
  $('#countryid').on('change', function(){
    load('state', $(this).val(), $('#stateid'), '', function(){
      fillSelect($('#districtid'), [], '');
      fillSelect($('#talukaid'), [], '');
      fillSelect($('#localityid'), [], '');
    });
  });

  $('#stateid').on('change', function(){
    load('district', $(this).val(), $('#districtid'), '', function(){
      fillSelect($('#talukaid'), [], '');
      fillSelect($('#localityid'), [], '');
    });
  });

  $('#districtid').on('change', function(){
    load('taluka', $(this).val(), $('#talukaid'), '', function(){
      fillSelect($('#localityid'), [], '');
    });
  });

  $('#talukaid').on('change', function(){
    load('locality', $(this).val(), $('#localityid'), '');
  });

  // EDIT PREFILL: load chain using saved IDs
  var editCountry  = "<?= (int)($row['countryid'] ?? 0) ?>";
  var editState    = "<?= (int)($row['stateid'] ?? 0) ?>";
  var editDistrict = "<?= (int)($row['districtid'] ?? 0) ?>";
  var editTaluka   = "<?= (int)($row['talukaid'] ?? 0) ?>";
  var editLocality = "<?= (int)($row['localityid'] ?? 0) ?>";

  if(editCountry){
    load('state', editCountry, $('#stateid'), editState, function(){
      if(editState){
        load('district', editState, $('#districtid'), editDistrict, function(){
          if(editDistrict){
            load('taluka', editDistrict, $('#talukaid'), editTaluka, function(){
              if(editTaluka){
                load('locality', editTaluka, $('#localityid'), editLocality);
              }
            });
          }
        });
      }
    });
  }
});
</script>
<style>
    .erp-form{
    padding:24px;
}

.erp-row{
    display:grid;
    gap:16px;
    margin-bottom:16px;
}

.erp-row.cols-4{ grid-template-columns: repeat(4,1fr); }
.erp-row.cols-5{ grid-template-columns: repeat(5,1fr); }

.erp-field label{
    display:block;
    font-size:13px;
    font-weight:500;
    margin-bottom:6px;
}

.erp-field input,
.erp-field textarea,
.erp-field select{
    width:100%;
    padding:9px 10px;
    border:1px solid #d1d5db;
    border-radius:6px;
    font-size:14px;
    background:#fff;
}

.erp-field textarea{
    min-height:70px;
    resize:vertical;
}

.erp-actions{
    text-align:center;
    margin-top:20px;
}

.erp-actions .btn{
    min-width:110px;
    margin:0 6px;
}

/* ===== CUSTOMER LIST – ERP SAFE FIX ===== */

.table {
    width: 100%;
    border-collapse: collapse;
}

.table th,
.table td {
    padding: 10px 12px;
    vertical-align: middle;
    font-size: 13px;
}

/* Location column wrap only */
.table td.location {
    white-space: normal;
    line-height: 1.4;
    min-width: 220px;
}

/* Action column fix */
.table td.action {
    white-space: nowrap;
    text-align: center;
}

/* Buttons – DO NOT OVERRIDE ERP COLORS */
.table .btn {
    padding: 5px 14px;
    font-size: 12px;
    border-radius: 16px;
}

/* Ensure forms don’t stretch rows */
.table form {
    display: inline;
}

/* Action buttons alignment */
.table form {
    display: inline-block;
}

.btn.xs,
.btn.btn-xs {
    padding: 4px 10px;
    font-size: 12px;
    border-radius: 6px;
}

/* Responsive horizontal scroll */
.card {
    overflow-x: auto;
}

.table td:nth-child(5) {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 260px;
}

/* ===== FORCE BUTTON COLORS IN CUSTOMER LIST ===== */

/* EDIT BUTTON - BLUE */
.table button,
.table .btn,
.table .btn.primary,
.table .btn.btn-primary,
.table .btn.xs,
.table .btn.btn-xs {
    background-color: #0b6ea8;
    color: #ffffff;
    border: none;
}

/* DELETE BUTTON - RED */
.table .btn.danger,
.table .btn.btn-danger {
    background-color: #dc2626;
    color: #ffffff;
}

/* Hover states */
.table .btn:hover {
    opacity: 0.9;
}

/* Button spacing */
.table form {
    display: inline-block;
    margin: 2px;
}

/* Rounded ERP style */
.table .btn {
    padding: 5px 14px;
    font-size: 12px;
    border-radius: 999px;
    cursor: pointer;
}

</style>
<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
