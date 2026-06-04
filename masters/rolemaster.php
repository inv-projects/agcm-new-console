<?php
// masters/rolemaster.php – Role Master
// UI + flow identical to Nature Master

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* ================= HELPERS ================= */
function h($v){ return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
function uc($v){
    $v = preg_replace('/\s+/', ' ', trim($v ?? ''));
    return function_exists('mb_strtoupper') ? mb_strtoupper($v,'UTF-8') : strtoupper($v);
}
function set_flash($k,$m){ $_SESSION[$k]=$m; }
function get_flash($k){
    if(!empty($_SESSION[$k])){
        $m=$_SESSION[$k]; unset($_SESSION[$k]); return $m;
    }
    return '';
}
function redirect_self(){
    header('Location: rolemaster.php');
    exit;
}

/* ================= ACL ================= */
$acl = erp_get_menu_meta_and_acl($con);

$canView   = $acl['can_view']   ?? false;
$canAdd    = $acl['can_add']    ?? false;
$canEdit   = $acl['can_edit']   ?? false;
$canDelete = $acl['can_delete'] ?? false;

if (!$canView) die('No permission');

/* ================= STATE ================= */
$mode     = '';
$editId   = 0;
$editing  = null;
$errorMsg = '';

/* ================= POST ================= */
if ($_SERVER['REQUEST_METHOD']==='POST') {

    if (isset($_POST['cancel'])) {
        redirect_self();
    }

    /* ---------- SAVE ---------- */
    if (isset($_POST['role_form'])) {

        $id      = (int)($_POST['id'] ?? 0);
        $name    = uc($_POST['name'] ?? '');
        $orderby = (int)($_POST['orderby'] ?? 0);
        $status  = (int)($_POST['status'] ?? 1);

        if ($id && !$canEdit) { set_flash('err','No edit permission'); redirect_self(); }
        if (!$id && !$canAdd) { set_flash('err','No add permission'); redirect_self(); }

        if ($name==='') {
            $errorMsg = 'Role name is required';
        }

        /* Duplicate */
        if ($errorMsg==='') {
            if ($id) {
                $q = $con->prepare("SELECT COUNT(*) c FROM jos_admin_roles WHERE name=? AND id<>?");
                $q->bind_param('si',$name,$id);
            } else {
                $q = $con->prepare("SELECT COUNT(*) c FROM jos_admin_roles WHERE name=?");
                $q->bind_param('s',$name);
            }
            $q->execute();
            $cnt = $q->get_result()->fetch_assoc()['c'] ?? 0;
            $q->close();
            if ($cnt>0) $errorMsg = 'Role already exists';
        }

        if ($errorMsg!=='') {
            $mode = $id ? 'edit' : 'add';
            $editing = compact('id','name','orderby','status');
        } else {
            if ($id) {
                $s = $con->prepare("UPDATE jos_admin_roles SET name=?,orderby=?,status=? WHERE id=?");
                $s->bind_param('siii',$name,$orderby,$status,$id);
                $s->execute(); $s->close();
                set_flash('ok','Role updated successfully');
            } else {
                $s = $con->prepare("INSERT INTO jos_admin_roles (name,orderby,status) VALUES (?,?,?)");
                $s->bind_param('sii',$name,$orderby,$status);
                $s->execute(); $s->close();
                set_flash('ok','Role added successfully');
            }
            redirect_self();
        }
    }

    /* ---------- DELETE ---------- */
    if (isset($_POST['delete_id']) && $canDelete) {
        $did = (int)$_POST['delete_id'];
        if ($did) {
            $s = $con->prepare("DELETE FROM jos_admin_roles WHERE id=?");
            $s->bind_param('i',$did);
            $s->execute(); $s->close();
            set_flash('ok','Role deleted successfully');
        }
        redirect_self();
    }

    /* ---------- MODE ---------- */
    if (isset($_POST['mode'])) {
        if ($_POST['mode']==='add')  $mode='add';
        if ($_POST['mode']==='edit'){
            $mode='edit';
            $editId=(int)($_POST['edit_id'] ?? 0);
        }
    }
}

/* ================= LOAD EDIT ================= */
if ($mode==='edit' && $editId && !$editing) {
    $q = $con->prepare("SELECT * FROM jos_admin_roles WHERE id=?");
    $q->bind_param('i',$editId);
    $q->execute();
    $editing = $q->get_result()->fetch_assoc();
    $q->close();
}

/* ================= LIST ================= */
$list = $con->query("SELECT * FROM jos_admin_roles ORDER BY orderby,id");

/* ================= UI ================= */
$pageTitle = 'Role Master';
$user = current_user();

ob_start();
?>

<div class="master-wrap">

<div class="headbar">
    <div>
        <h1 class="page-title">Role Master</h1>
    </div>
</div>

<?php if ($errorMsg || get_flash('err')): ?>
<div class="alert danger"><?php echo h($errorMsg ?: get_flash('err')); ?></div>
<?php elseif (get_flash('ok')): ?>
<div class="alert success"><?php echo h(get_flash('ok')); ?></div>
<?php endif; ?>

<?php if ($mode==='add' || $mode==='edit'):
$row = $editing ?? ['id'=>0,'name'=>'','orderby'=>0,'status'=>1];
?>

<!-- ADD / EDIT -->
<div class="card">
<h2 class="card-title"><?php echo $mode==='edit'?'Edit Role':'Add Role'; ?></h2>

<form method="post" autocomplete="off">
<input type="hidden" name="role_form" value="1">
<input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

<div class="field">
<label>Role Name<span class="req">*</span></label>
<input type="text" name="name" class="inp" required
       value="<?php echo h($row['name']); ?>" style="text-transform:uppercase">
</div>

<div class="field">
<label>Order By</label>
<input type="number" name="orderby" class="inp"
       value="<?php echo (int)$row['orderby']; ?>">
</div>

<div class="field">
<label>Status</label>
<select name="status" class="inp">
<option value="1" <?php if($row['status']==1) echo 'selected'; ?>>Active</option>
<option value="0" <?php if($row['status']==0) echo 'selected'; ?>>Inactive</option>
</select>
</div>

<div class="form-actions" style="margin-top:16px">
<button class="btn success">Save</button>
<button class="btn secondary" name="cancel">Cancel</button>
</div>
</form>
</div>

<?php else: ?>

<!-- SEARCH & ADD -->
<div class="card">
<div style="display:flex; justify-content:space-between; align-items:center;">
<div class="card-title">Role List</div>

<?php if ($canAdd): ?>
<form method="post">
<input type="hidden" name="mode" value="add">
<button class="btn primary">+ Add Role</button>
</form>
<?php endif; ?>
</div>
</div>

<!-- LIST -->
<div class="card table-wrap">
<table class="table">
<thead>
<tr>
<th>SR No</th>
<th>Role Name</th>
<th>Order</th>
<th>Status</th>
<th style="text-align:right">Action</th>
</tr>
</thead>
<tbody>
<?php $i=1; while($r=$list->fetch_assoc()): ?>
<tr>
<td><?php echo $i++; ?></td>
<td><?php echo h($r['name']); ?></td>
<td><?php echo (int)$r['orderby']; ?></td>
<td><?php echo $r['status']?'Active':'Inactive'; ?></td>
<td style="text-align:right; white-space:nowrap">

<?php if ($canEdit): ?>
<form method="post" style="display:inline">
<input type="hidden" name="mode" value="edit">
<input type="hidden" name="edit_id" value="<?php echo $r['id']; ?>">
<button class="btn primary btn-xs">Edit</button>
</form>
<?php endif; ?>

<?php if ($canDelete): ?>
<form method="post" style="display:inline"
      onsubmit="return confirm('Delete this role?');">
<input type="hidden" name="delete_id" value="<?php echo $r['id']; ?>">
<button class="btn danger btn-xs">Delete</button>
</form>
<?php endif; ?>

</td>
</tr>
<?php endwhile; ?>
</tbody>
</table>
</div>

<?php endif; ?>

</div>

<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
