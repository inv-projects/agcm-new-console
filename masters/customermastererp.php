<?php
/* ============================================================
 * CUSTOMER MASTER (FINAL REBUILD)
 * Table : jos_ierp_customermaster
 * Standard ERP Master | POST Only | Uppercase Storage
 * ============================================================ */

defined('_JEXEC') or die;

ini_set('display_errors', 1);
error_reporting(E_ALL);

$user = JFactory::getUser();
$db   = JFactory::getDBO();

if ($user->id == 0) die('Unauthorized');

date_default_timezone_set('Asia/Kolkata');

/* ---------------- HELPERS ---------------- */
function h($v){ return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }  
function U($v){ return strtoupper(trim($v ?? '')); }

$task = JRequest::getCmd('task','list');
$id   = JRequest::getInt('id');

/* ============================================================
 * SAVE (ADD / EDIT)
 * ============================================================ */
if ($task == 'save')
{
    $d = JRequest::get('post');
    $row = new stdClass();

    $row->id               = (int)$d['id'];
    $row->registrationdate = date('Y-m-d', strtotime($d['registrationdate']));
    $row->company          = U($d['company']);
    $row->category         = U($d['category']);
    $row->ownername        = U($d['ownername']);
    $row->owmobileno       = U($d['owmobileno']);
    $row->address          = U($d['address']);
    $row->billlandmark     = U($d['billlandmark']);
    $row->billpincode      = $d['billpincode'];
    $row->stateid          = (int)$d['stateid'];
    $row->billdistrictid   = (int)$d['billdistrictid'];
    $row->billtalukaid     = (int)$d['billtalukaid'];
    $row->mobile           = U($d['mobile']);
    $row->whatsappno       = U($d['whatsappno']);
    $row->billemail        = U($d['billemail']);

    /* CONTACT PERSON */
    $row->cname        = U($d['cname']);
    $row->cmobileno    = U($d['cmobileno']);
    $row->altmobileno  = U($d['altmobileno']);
    $row->cemailid     = U($d['cemailid']);

    /* PURCHASE PERSON */
    $row->pname        = U($d['pname']);
    $row->pmobileno    = U($d['pmobileno']);
    $row->paltmobileno = U($d['paltmobileno']);
    $row->pemailid     = U($d['pemailid']);

    /* STATUTORY */
    $row->gstno     = U($d['gstno']);
    $row->panno     = U($d['panno']);
    $row->aadharno  = U($d['aadharno']);
    $row->msmeno    = U($d['msmeno']);
    $row->cinno     = U($d['cinno']);

    /* BANK */
    $row->bankname     = U($d['bankname']);
    $row->branchname   = U($d['branchname']);
    $row->accountno    = U($d['accountno']);
    $row->ifsc         = U($d['ifsc']);
    $row->bankaddress  = U($d['bankaddress']);

    /* TRANSPORT */
    $row->transport    = !empty($d['transport']) ? implode(',', $d['transport']) : '';
    $row->otherspecify = U($d['otherspecify']);

    $row->created_by = $user->id;

    if ($row->id > 0)
        $db->updateObject('jos_ierp_customermaster',$row,'id');
    else
        $db->insertObject('jos_ierp_customermaster',$row,'id');

    JFactory::getApplication()->redirect(
        'index.php?option=com_erp&view=customer&msg=saved'
    );
}

/* ============================================================
 * DELETE
 * ============================================================ */
if ($task=='delete' && $id>0)
{
    $db->setQuery("DELETE FROM jos_ierp_customermaster WHERE id=".(int)$id);
    $db->execute();
    JFactory::getApplication()->redirect(
        'index.php?option=com_erp&view=customer&msg=deleted'
    );
}

/* ============================================================
 * EDIT FETCH
 * ============================================================ */
$edit = null;
if ($task=='edit' && $id>0){
    $db->setQuery("SELECT * FROM jos_ierp_customermaster WHERE id=".(int)$id);
    $edit = $db->loadObject();
}

/* ============================================================
 * LIST
 * ============================================================ */
$db->setQuery("SELECT * FROM jos_ierp_customermaster ORDER BY id DESC");
$list = $db->loadObjectList();
?>

<!-- ============================================================
     CUSTOMER FORM
============================================================ -->
<h2>Customer Master</h2>

<form method="post">
<input type="hidden" name="task" value="save">
<input type="hidden" name="id" value="<?= (int)($edit->id ?? 0) ?>">

<h4>Basic Information</h4>
<label>Registration Date *</label>
<input type="date" name="registrationdate"
 value="<?= h($edit->registrationdate ?? date('Y-m-d')) ?>" required>

<label>Company Name *</label>
<input type="text" name="company" value="<?= h($edit->company ?? '') ?>" required>

<label>Category</label>
<input type="text" name="category" value="<?= h($edit->category ?? '') ?>">

<h4>Owner Details</h4>
<input type="text" name="ownername" placeholder="Owner Name"
 value="<?= h($edit->ownername ?? '') ?>">
<input type="text" name="owmobileno" placeholder="Owner Mobile"
 value="<?= h($edit->owmobileno ?? '') ?>">

<h4>Billing Address</h4>
<textarea name="address"><?= h($edit->address ?? '') ?></textarea>
<input type="text" name="billlandmark" placeholder="Landmark"
 value="<?= h($edit->billlandmark ?? '') ?>">
<input type="text" name="billpincode" placeholder="Pincode"
 value="<?= h($edit->billpincode ?? '') ?>">

<input type="text" name="mobile" placeholder="Mobile"
 value="<?= h($edit->mobile ?? '') ?>">
<input type="text" name="whatsappno" placeholder="Whatsapp"
 value="<?= h($edit->whatsappno ?? '') ?>">
<input type="email" name="billemail" placeholder="Email"
 value="<?= h($edit->billemail ?? '') ?>">

<h4>Statutory</h4>
<input type="text" name="gstno" placeholder="GST No" value="<?= h($edit->gstno ?? '') ?>">
<input type="text" name="panno" placeholder="PAN No" value="<?= h($edit->panno ?? '') ?>">
<input type="text" name="aadharno" placeholder="Aadhar No" value="<?= h($edit->aadharno ?? '') ?>">
<input type="text" name="msmeno" placeholder="MSME No" value="<?= h($edit->msmeno ?? '') ?>">
<input type="text" name="cinno" placeholder="CIN No" value="<?= h($edit->cinno ?? '') ?>">

<h4>Bank</h4>
<input type="text" name="bankname" placeholder="Bank Name" value="<?= h($edit->bankname ?? '') ?>">
<input type="text" name="branchname" placeholder="Branch" value="<?= h($edit->branchname ?? '') ?>">
<input type="text" name="accountno" placeholder="Account No" value="<?= h($edit->accountno ?? '') ?>">
<input type="text" name="ifsc" placeholder="IFSC" value="<?= h($edit->ifsc ?? '') ?>">
<textarea name="bankaddress"><?= h($edit->bankaddress ?? '') ?></textarea>

<br><br>
<button type="submit">Save Customer</button>
</form>

<hr>

<!-- ============================================================
     LIST
============================================================ -->
<table border="1" width="100%">
<tr>
<th>ID</th><th>Company</th><th>Owner</th><th>Mobile</th><th>Action</th>
</tr>
<?php foreach($list as $r): ?>
<tr>
<td><?= $r->id ?></td>
<td><?= h($r->company) ?></td>
<td><?= h($r->ownername) ?></td>
<td><?= h($r->mobile) ?></td>
<td>
<a href="?task=edit&id=<?= $r->id ?>">Edit</a> |
<a href="?task=delete&id=<?= $r->id ?>"
 onclick="return confirm('Delete this customer?')">Delete</a>
</td>
</tr>
<?php endforeach; ?>
</table>
