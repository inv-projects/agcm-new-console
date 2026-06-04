<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);


/* ============================================================
 * Service Quotation Terms & Conditions Master
 * ============================================================ */

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';


if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* ---------------- HELPERS ---------------- */
function h($v){ return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
function uc($v){
    $v = preg_replace('/\s+/', ' ', trim($v ?? ''));
    return function_exists('mb_strtoupper') ? mb_strtoupper($v,'UTF-8') : strtoupper($v);
}
function flash_set($k,$v){ $_SESSION[$k]=$v; }
function flash_get($k){
    if(!empty($_SESSION[$k])){ $v=$_SESSION[$k]; unset($_SESSION[$k]); return $v; }
    return '';
}
function redirect_self(){
    header('Location: servicetermsconditions.php');
    exit;
}

/* ---------------- ACL ---------------- */
$acl = erp_get_menu_meta_and_acl($con);
$canView   = $acl['can_view']   ?? false;
$canAdd    = $acl['can_add']    ?? false;
$canEdit   = $acl['can_edit']   ?? false;
$canDelete = $acl['can_delete'] ?? false;

if(!$canView){
    $CONTENT='<div class="alert danger">No permission.</div>';
    require_once __DIR__ . '/../includes/ui_autoshell.php';
    exit;
}

$user = current_user() ?? [];
$uid  = (int)($user['id'] ?? 0);

/* ---------------- LOAD TYPE MASTER ---------------- */
$termsTypes = [];

$res = $con->query("
    SELECT id, type
    FROM jos_servicequotation_terms_conditions_type
    ORDER BY `rank` ASC
");

if(!$res){
    die('Type master SQL error: '.$con->error);
}

while($t = $res->fetch_assoc()){
    $termsTypes[] = $t;
}


/* ---------------- STATE ---------------- */
$mode='';
$editId=0;
$form=null;
$error='';

/* ---------------- POST ---------------- */
if($_SERVER['REQUEST_METHOD']==='POST'){

    if(isset($_POST['cancel'])) redirect_self();

    /* SAVE */
    if(isset($_POST['save_terms'])){
        $id = (int)($_POST['id'] ?? 0);

        /* date dd-mm-yyyy -> y-m-d */
        $dateRaw = trim($_POST['date'] ?? '');

if ($dateRaw !== '') {
    // expecting dd-mm-yyyy
    $d = DateTime::createFromFormat('d-m-Y', $dateRaw);
    $date = $d ? $d->format('Y-m-d') : date('Y-m-d');
} else {
    $date = date('Y-m-d');
}


        $title = uc($_POST['title'] ?? '');
        $type_id = (int)($_POST['type_id'] ?? 0);

        $showqr = (int)($_POST['showqr'] ?? 0);
        $desc  = $_POST['description'] ?? '';

        if ($title === '' || $type_id === 0) {

            $error='Title and Type are required';
            $mode = $id ? 'edit':'add';
            $form = compact('id','date','title','type_id','showqr','desc');

        } else {
            if($id>0){
                if(!$canEdit){ flash_set('err','No edit permission'); redirect_self(); }
            $sql = "UPDATE jos_erp_servicetermsconditions
        SET date = ?,
            title = ?,
            type = ?,
            showqr = ?,
            description = ?,
            modified_by = ?
        WHERE id = ?";

$st = $con->prepare($sql);
if (!$st) {
    die('Prepare failed: ' . $con->error);
}

$st->bind_param(
    'ssiisii',
    $date,
    $title,
    $type_id,
    $showqr,
    $desc,
    $uid,
    $id
);


$st->execute();
$st->close();

                flash_set('ok','Updated successfully');
            } else {
                if(!$canAdd){ flash_set('err','No add permission'); redirect_self(); }
                $sql="INSERT INTO jos_erp_servicetermsconditions
(date, title, type, showqr, description, created_by)
           VALUES (?,?,?,?,?,?)
            ";
                $st=$con->prepare($sql);
$st->bind_param('ssiisi',$date,$title,$type_id,$showqr,$desc,$uid);

                $st->execute(); $st->close();
                flash_set('ok','Added successfully');
            }
            redirect_self();
        }
    }

    /* DELETE */
    if(isset($_POST['delete_id'])){
        if(!$canDelete){ flash_set('err','No delete permission'); redirect_self(); }
        $id=(int)$_POST['delete_id'];
        $st=$con->prepare("DELETE FROM jos_erp_servicetermsconditions WHERE id=?");
        $st->bind_param('i',$id);
        $st->execute(); $st->close();
        flash_set('ok','Deleted successfully');
        redirect_self();
    }

    /* MODE */
    if(isset($_POST['mode'])){
        if($_POST['mode']==='add') $mode='add';
        if($_POST['mode']==='edit'){
            $mode='edit';
            $editId=(int)$_POST['edit_id'];
        }
    }
}

/* ---------------- LOAD EDIT ---------------- */
if($mode==='edit' && $editId>0 && !$form){
    $st=$con->prepare("SELECT * FROM jos_erp_servicetermsconditions WHERE id=?");
    $st->bind_param('i',$editId);
    $st->execute();
    $form=$st->get_result()->fetch_assoc();
    $st->close();
}

/* ---------------- LIST ---------------- */
$list=[];
$res = $con->query("
    SELECT t.*, ty.type AS type_name
    FROM jos_erp_servicetermsconditions t
    LEFT JOIN jos_servicequotation_terms_conditions_type ty
          ON ty.id = t.type

    ORDER BY t.id DESC
");

while($r=$res->fetch_assoc()) $list[]=$r;

/* ---------------- RENDER ---------------- */
$pageTitle='Service Quotation Terms & Conditions';
ob_start();
?>

<div class="headbar">
    <h1 class="page-title"><?=$pageTitle?></h1>
</div>

<?php if($m=flash_get('err')): ?><div class="alert danger"><?=$m?></div><?php endif;?>
<?php if($m=flash_get('ok')): ?><div class="alert success"><?=$m?></div><?php endif;?>
<?php if($error): ?><div class="alert danger"><?=$error?></div><?php endif;?>

<?php if($mode==='add'||$mode==='edit'):
$r = $form ?? [
    'id' => 0,
    'date' => date('Y-m-d'),
    'title' => '',
    'type' => 0,
    'showqr' => 1,
    'description' => ''
];


?>

<div class="card" style="padding:24px;">
<form method="post">
<input type="hidden" name="save_terms" value="1">
<input type="hidden" name="id" value="<?=$r['id']?>">

<div class="field">
<label>Date</label>
<input type="text" id="terms_date" name="date" class="inp"
       value="<?=date('d-m-Y', strtotime($r['date']))?>" autocomplete="off">
</div>

<div class="field">
<label>Title *</label>
<input type="text" name="title" class="inp" required value="<?=h($r['title'])?>">
</div>

<div class="field">
<label>Type *</label>
<select name="type_id" class="inp" required>
    <option value="">-- Select Type --</option>
    <?php foreach($termsTypes as $tp): ?>
      <option value="<?= (int)$tp['id'] ?>"
<?= ((int)$r['type'] === (int)$tp['id']) ? 'selected' : '' ?>>
<?= h($tp['type']) ?>
</option>


    <?php endforeach; ?>
</select>

   
</div>

<div class="field">
<label>Show QR Code</label>
<select name="showqr" class="inp">
<option value="1" <?=$r['showqr']?'selected':''?>>Yes</option>
<option value="0" <?=!$r['showqr']?'selected':''?>>No</option>
</select>
</div>

<div class="field">
    <label>Description</label>

    <!-- Quill editor -->
    <div id="editor_description" style="height:260px;"></div>

    <!-- Hidden input -->
    <input type="hidden" name="description" id="description">
</div>


<div class="form-actions" style="text-align:center;">
<button class="btn success">Save</button>
<button name="cancel" class="btn secondary">Cancel</button>
</div>
</form>
</div>

<?php else: ?>

<div class="card">
<?php if($canAdd): ?>
<form method="post" style="margin-bottom:10px;">
<input type="hidden" name="mode" value="add">
<button class="btn primary">+ Add</button>
</form>
<?php endif; ?>

<table class="table">
<thead>
<tr>
<th>Sr No.</th>
<th>Date</th>
<th>Title</th>
<th>Service Quotation Terms & Condition Type</th>
<th style="text-align:right;">Action</th>
</tr>
</thead>
<tbody>
<?php $i=1; foreach($list as $d): ?>
<tr>
<td><?=$i++?></td>
<td><?=date('d-m-Y', strtotime($d['date']))?></td>
<td><?=h($d['title'])?></td>
<td><?=h($d['type_name'])?></td>

<td style="text-align:right;">
<form method="post" style="display:inline">
<input type="hidden" name="mode" value="edit">
<input type="hidden" name="edit_id" value="<?=$d['id']?>">
<button class="btn btn-xs primary">Edit</button>
</form>
<?php if($canDelete): ?>
<form method="post" style="display:inline" onsubmit="return confirm('Delete?')">
<input type="hidden" name="delete_id" value="<?=$d['id']?>">
<button class="btn btn-xs danger">Delete</button>
</form>
<?php endif; ?>
</td>
</tr>
<?php endforeach;?>
</tbody>
</table>
</div>

<?php endif; ?>

<!-- jQuery UI Datepicker -->
<link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
    
<!-- Quill -->
<link href="https://cdn.quilljs.com/1.3.7/quill.snow.css" rel="stylesheet">
<script src="https://cdn.quilljs.com/1.3.7/quill.min.js"></script>

<script>
$(function(){
    $('#terms_date').datepicker({
        dateFormat:'dd-mm-yy',
        changeMonth:true,
        changeYear:true
    });
});

</script>
<script>
document.addEventListener('DOMContentLoaded', function () {

    var editor = document.getElementById('editor_description');
    if (!editor || typeof Quill === 'undefined') return;

    var quill = new Quill(editor, {
        theme: 'snow',
        modules: {
            toolbar: [
                ['bold', 'italic', 'underline'],
                [{ list: 'ordered' }, { list: 'bullet' }],
                ['link'],
                ['clean']
            ]
        }
    });

    <?php if (!empty($r['description'])): ?>
        quill.root.innerHTML = <?= json_encode($r['description']) ?>;
    <?php endif; ?>

    editor.closest('form').addEventListener('submit', function () {
        document.getElementById('description').value = quill.root.innerHTML;
    });

});
</script>






<?php
$CONTENT=ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
