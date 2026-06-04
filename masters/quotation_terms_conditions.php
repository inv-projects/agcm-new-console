<?php
// masters/quotation_terms_conditions.php
// Quotation Terms & Conditions Master (Add / Edit / Delete)
// Mirrors Lead Nature Master conventions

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
    header('Location: quotation_terms_conditions.php');
    exit;
}

/* ---------------- ACL ---------------- */
$aclMeta = erp_get_menu_meta_and_acl($con);

$canView   = $aclMeta['can_view']   ?? false;
$canAdd    = $aclMeta['can_add']    ?? false;
$canEdit   = $aclMeta['can_edit']   ?? false;
$canDelete = $aclMeta['can_delete'] ?? false;

$user = current_user();
$uid  = (int)($user['id'] ?? 0);

/* ---------------- TYPE DROPDOWN SOURCE ---------------- */
$termsTypes = [];

$sqlTypes = "
    SELECT id, type
    FROM jos_quotation_terms_conditions_type
    ORDER BY `rank` ASC, type ASC
";

$resTypes = $con->query($sqlTypes);
if ($resTypes) {
    while ($r = $resTypes->fetch_assoc()) {
        $termsTypes[] = $r;
    }
}

/* ---------------- ACCESS CHECK ---------------- */
if (!$canView) {
    $CONTENT = '<div class="alert danger">Permission denied.</div>';
    require_once __DIR__ . '/../includes/ui_autoshell.php';
    exit;
}

/* ---------------- State ---------------- */
$mode   = '';
$editId = 0;
$edit   = null;

/* ---------------- POST ---------------- */
if ($_SERVER['REQUEST_METHOD']==='POST') {

    if(isset($_POST['mode'])){
        if($_POST['mode']==='add' && $canAdd) $mode='add';
        if($_POST['mode']==='edit' && $canEdit){
            $mode='edit';
            $editId=(int)$_POST['edit_id'];
        }
    }

    if(isset($_POST['cancel'])) redirect_self();

    if(isset($_POST['delete_id']) && $canDelete){
        $id=(int)$_POST['delete_id'];
        $st=$con->prepare("DELETE FROM jos_crm_terms_conditions WHERE id=?");
        $st->bind_param('i',$id);
        $st->execute();
        $st->close();
        flash_set('ok','Deleted successfully');
        redirect_self();
    }

    if(isset($_POST['save_terms'])){
        $id   = (int)($_POST['id'] ?? 0);
        $date = DateTime::createFromFormat('d-m-Y', $_POST['date']);
        $type = (int)($_POST['type'] ?? 0);
        $title= uc($_POST['title'] ?? '');
        $desc = $_POST['description'] ?? '';
        $qr   = (int)($_POST['showqr'] ?? 0);

        if(!$date || !$type || !$title){
            flash_set('err','All mandatory fields required');
            $mode = $id ? 'edit' : 'add';
        }else{
            $sqlDate = $date->format('Y-m-d');

            if($id>0){
                $st=$con->prepare("
                    UPDATE jos_crm_terms_conditions
                    SET date=?, type=?, title=?, description=?, showqr=?, modified_by=?
                    WHERE id=?
                ");
                $st->bind_param('ssssiii',$sqlDate,$type,$title,$desc,$qr,$uid,$id);
            }else{
                $st=$con->prepare("
                    INSERT INTO jos_crm_terms_conditions
                    (date,type,title,description,showqr,created_by)
                    VALUES (?,?,?,?,?,?)
                ");
                $st->bind_param('ssssii',$sqlDate,$type,$title,$desc,$qr,$uid);
            }
            $st->execute();
            $st->close();

            flash_set('ok','Saved successfully');
            redirect_self();
        }
    }
}

/* ---------------- Edit Load ---------------- */
if($mode==='edit' && $editId){
    $st=$con->prepare("SELECT * FROM jos_crm_terms_conditions WHERE id=?");
    $st->bind_param('i',$editId);
    $st->execute();
    $edit=$st->get_result()->fetch_assoc();
    $st->close();
}

/* ---------------- List ---------------- */
$res=$con->query("SELECT * FROM jos_crm_terms_conditions ORDER BY id DESC");

/* ---------------- Render ---------------- */
ob_start();
?>

<div class="master-wrap">
<h1 class="page-title">Quotation Terms & Conditions</h1>

<?php if($m=flash_get('err')): ?>
<div class="alert danger"><?=h($m)?></div>
<?php elseif($m=flash_get('ok')): ?>
<div class="alert success"><?=h($m)?></div>
<?php endif; ?>

<?php if($mode==='add'||$mode==='edit'):
$r=$edit ?? ['id'=>0,'date'=>date('Y-m-d'),'type'=>'','title'=>'','description'=>'','showqr'=>0];
?>

<div class="card">
<h2><?= $mode==='edit'?'Edit':'Add' ?> Terms</h2>

<form method="post">
<input type="hidden" name="save_terms" value="1">
<input type="hidden" name="id" value="<?=$r['id']?>">

<div class="qtc-form">

<label>Date *</label>
<input type="text" id="tc_date" name="date"
 value="<?=date('d-m-Y',strtotime($r['date']))?>" required>

<label>Type *</label>
<select name="type" required>
<option value="">Select Type</option>
<?php foreach($termsTypes as $tt): ?>
<option value="<?=$tt['id']?>" <?=($r['type']==$tt['id'])?'selected':''?>>
<?=h($tt['type'])?>
</option>
<?php endforeach; ?>
</select>

<label>Title *</label>
<input name="title" type="text" value="<?=h($r['title'])?>" required>

<label>Show QR</label>
<select name="showqr">
<option value="0" <?=$r['showqr']?'':'selected'?>>No</option>
<option value="1" <?=$r['showqr']?'selected':''?>>Yes</option>
</select>


<label>Description</label>
<div class="qtc-editor-wrap">
    <div id="editor"><?= $r['description'] ?></div>
</div>
<input type="hidden" name="description" id="description">


<div style="text-align:center;margin-top:20px">
<button class="btn success" style="min-width:140px">Save</button>
<button name="cancel" class="btn secondary" style="min-width:140px;margin-left:10px">Cancel</button>
</div>

</form>
</div>

<?php else: ?>

<?php if($canAdd): ?>
<form method="post">
<input type="hidden" name="mode" value="add">
<button class="btn primary">+ Add</button>
</form>
<?php endif; ?>

<table class="table">
<thead><tr><th>Date</th><th>Type</th><th>Title</th><th>Action</th></tr></thead>
<tbody>
<?php while($d=$res->fetch_assoc()): ?>
<tr>
<td><?=date('d-m-Y',strtotime($d['date']))?></td>
<td>
<?php
foreach($termsTypes as $tt){
    if($tt['id']==$d['type']){ echo h($tt['type']); break; }
}
?>
</td>
<td><?=h($d['title'])?></td>
<td>
<?php if($canEdit): ?>
<form method="post" style="display:inline">
<input type="hidden" name="mode" value="edit">
<input type="hidden" name="edit_id" value="<?=$d['id']?>">
<button class="btn primary btn-xs">Edit</button>
</form>
<?php endif; ?>
<?php if($canDelete): ?>
<form method="post" style="display:inline" onsubmit="return confirm('Delete?')">
<input type="hidden" name="delete_id" value="<?=$d['id']?>">
<button class="btn danger btn-xs">Delete</button>
</form>
<?php endif; ?>
</td>
</tr>
<?php endwhile; ?>
</tbody>
</table>

<?php endif; ?>
</div>

<link rel="stylesheet" href="https://cdn.quilljs.com/1.3.7/quill.snow.css">
<script src="https://cdn.quilljs.com/1.3.7/quill.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.js"></script>

<script>
window.addEventListener('load', function () {

    // Datepicker
    if (window.jQuery && $('#tc_date').length) {
        $('#tc_date').datepicker({ dateFormat: 'dd-mm-yy' });
    }

    // Quill init (ERP-safe)
    var editorEl = document.getElementById('editor');
    if (!editorEl) return;

    // Clear static HTML before Quill mounts
    var initialHtml = editorEl.innerHTML;
    editorEl.innerHTML = '';

    var quill = new Quill(editorEl, {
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

    // Restore content
    quill.root.innerHTML = initialHtml;

    // Sync on submit
    var form = editorEl.closest('form');
    if (form) {
        form.addEventListener('submit', function () {
            document.getElementById('description').value =
                quill.root.innerHTML;
        });
    }
});
</script>

<style>
/* ===============================
   Quotation Terms – Scoped CSS
   =============================== */

/* Form layout */
.qtc-form{
    display:grid;
    grid-template-columns: 1fr;
    gap:14px;
}

/* Two-column row (Title + Show QR) */
.qtc-row-2{
    display:grid;
    grid-template-columns: 2fr 1fr;
    gap:12px;
}

/* Inputs & selects */
.qtc-form input[type="text"],
.qtc-form select{
    width:100%;
    height:38px;
    padding:6px 10px;
    border:1px solid #d1d5db;
    border-radius:6px;
}

/* Quill editor wrapper */
.qtc-editor-wrap{
    border:1px solid #d1d5db;
    border-radius:8px;
    background:#fff;
}

/* Quill editor height control */
#editor{
    min-height:220px;
    max-height:360px;
    overflow-y:auto;
    padding:10px;
}

/* Quill toolbar fix */
.ql-toolbar{
    border-top-left-radius:8px;
    border-top-right-radius:8px;
}
.ql-container{
    border-bottom-left-radius:8px;
    border-bottom-right-radius:8px;
}

/* Buttons */
.qtc-actions{
    text-align:center;
    margin-top:20px;
}
.qtc-actions .btn{
    min-width:140px;
}
.ql-container{
    height:auto !important;
}


</style>

<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
