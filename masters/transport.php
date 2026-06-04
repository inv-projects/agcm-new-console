<?php
// masters/transport.php – Transport Master
// Same UI, CSS, behavior as Lead Nature Master
// Table: jos_ierp_transport (id, name)

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}
date_default_timezone_set('Asia/Kolkata');

/* -------------------------------------------------------------
 * Helpers
 * -----------------------------------------------------------*/
function h($v){
    return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
}
function set_flash($k,$m){ $_SESSION[$k] = $m; }
function get_flash($k){
    if (!empty($_SESSION[$k])) {
        $m = $_SESSION[$k];
        unset($_SESSION[$k]);
        return $m;
    }
    return '';
}
function redirect_clean(){
    header('Location: transport.php');
    exit;
}
function normalize_upper($s){
    $s = preg_replace('/\s+/', ' ', trim($s ?? ''));
    return function_exists('mb_strtoupper')
        ? mb_strtoupper($s, 'UTF-8')
        : strtoupper($s);
}

/* -------------------------------------------------------------
 * ACL
 * -----------------------------------------------------------*/
$acl = erp_get_menu_meta_and_acl($con);

$menuTitle  = $acl['title']  ?? 'Transport Master';
$menuRemark = $acl['remark'] ?? '';

$canView   = $acl['can_view']   ?? false;
$canAdd    = $acl['can_add']    ?? false;
$canEdit   = $acl['can_edit']   ?? false;
$canDelete = $acl['can_delete'] ?? false;

$userObj = current_user() ?? [];

/* -------------------------------------------------------------
 * Access check
 * -----------------------------------------------------------*/
if (!$canView) {
    ob_start(); ?>
    <div class="master-wrap">
        <h1 class="page-title"><?=h($menuTitle)?></h1>
        <div class="card" style="padding:24px;">
            <div class="alert danger">You do not have permission to view this page.</div>
        </div>
    </div>
    <?php
    $CONTENT = ob_get_clean();
    require_once __DIR__ . '/../includes/ui_autoshell.php';
    exit;
}

/* -------------------------------------------------------------
 * State
 * -----------------------------------------------------------*/
$mode        = '';
$editId      = 0;
$editing     = null;

$searchName  = '';
$page        = 1;
$perPage     = 20;
$viewAll     = false;

$hasError    = false;
$errorLocal  = '';

/* -------------------------------------------------------------
 * POST handling
 * -----------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (isset($_POST['transport_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && !$canEdit) {
            set_flash('transport_error','No permission to edit transport.');
            redirect_clean();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('transport_error','No permission to add transport.');
            redirect_clean();
        }
    }

    if (isset($_POST['delete_id']) && !$canDelete) {
        set_flash('transport_error','No permission to delete transport.');
        redirect_clean();
    }

    if (isset($_POST['cancel_transport'])) {
        redirect_clean();
    }

    /* Save */
    if (isset($_POST['transport_form'])) {

        $id   = (int)($_POST['id'] ?? 0);
        $name = normalize_upper($_POST['name'] ?? '');

        $errors = [];
        if ($name === '') $errors[] = 'Transport name is required.';
        if (mb_strlen($name) > 100) $errors[] = 'Max 100 characters allowed.';

        if (!$errors) {
            if ($id > 0) {
                $sql = "SELECT COUNT(*) c FROM jos_ierp_transport
                        WHERE UPPER(TRIM(name))=? AND id<>?";
                $st = $con->prepare($sql);
                $st->bind_param('si',$name,$id);
            } else {
                $sql = "SELECT COUNT(*) c FROM jos_ierp_transport
                        WHERE UPPER(TRIM(name))=?";
                $st = $con->prepare($sql);
                $st->bind_param('s',$name);
            }
            $st->execute();
            $cnt = (int)($st->get_result()->fetch_assoc()['c'] ?? 0);
            $st->close();
            if ($cnt > 0) $errors[] = 'This transport already exists.';
        }

        if ($errors) {
            $hasError   = true;
            $errorLocal = implode(' ', $errors);
            $mode       = ($id > 0) ? 'edit' : 'add';
            $editing    = ['id'=>$id,'name'=>$name];
        } else {
            if ($id > 0) {
                $st = $con->prepare(
                    "UPDATE jos_ierp_transport SET name=? WHERE id=?"
                );
                $st->bind_param('si',$name,$id);
                $st->execute();
                $st->close();
                set_flash('transport_flash','Transport updated successfully.');
            } else {
                $st = $con->prepare(
                    "INSERT INTO jos_ierp_transport (name) VALUES (?)"
                );
                $st->bind_param('s',$name);
                $st->execute();
                $st->close();
                set_flash('transport_flash','Transport added successfully.');
            }
            redirect_clean();
        }
    }

    /* Delete */
    if (isset($_POST['delete_id'])) {
        $did = (int)$_POST['delete_id'];
        if ($did > 0) {
            $st = $con->prepare("DELETE FROM jos_ierp_transport WHERE id=?");
            $st->bind_param('i',$did);
            $st->execute();
            $st->close();
        }
        set_flash('transport_flash','Transport deleted successfully.');
        redirect_clean();
    }

    /* Mode */
    if (isset($_POST['mode']) && !$hasError) {
        if ($_POST['mode'] === 'add')  $mode = 'add';
        if ($_POST['mode'] === 'edit') {
            $mode   = 'edit';
            $editId = (int)$_POST['edit_id'];
        }
    }

    /* Filters */
    if (isset($_POST['filter_submit']) || isset($_POST['page']) || isset($_POST['view_all'])) {
        $searchName = trim($_POST['name_search'] ?? '');
        $page       = max(1,(int)($_POST['page'] ?? 1));
        $viewAll    = isset($_POST['view_all']);
    }
}

/* -------------------------------------------------------------
 * Load edit record
 * -----------------------------------------------------------*/
if ($mode === 'edit' && $editId > 0 && !$editing) {
    $st = $con->prepare("SELECT * FROM jos_ierp_transport WHERE id=?");
    $st->bind_param('i',$editId);
    $st->execute();
    $editing = $st->get_result()->fetch_assoc();
    $st->close();
}

/* -------------------------------------------------------------
 * List + pagination
 * -----------------------------------------------------------*/
$where = " WHERE 1 ";
$prm = [];
$typ = '';

if ($searchName !== '') {
    $where .= " AND name LIKE CONCAT('%', ?, '%')";
    $prm[] = $searchName;
    $typ  .= 's';
}

$st = $con->prepare("SELECT COUNT(*) t FROM jos_ierp_transport $where");
if ($prm) $st->bind_param($typ, ...$prm);
$st->execute();
$totalRows = (int)($st->get_result()->fetch_assoc()['t'] ?? 0);
$st->close();

if ($viewAll) {
    $offset = 0; $page = 1;
} else {
    $totalPages = max(1, ceil($totalRows/$perPage));
    if ($page > $totalPages) $page = $totalPages;
    $offset = ($page-1)*$perPage;
}

$sql = "SELECT * FROM jos_ierp_transport $where ORDER BY id ASC";
if (!$viewAll) $sql .= " LIMIT $perPage OFFSET $offset";

$st = $con->prepare($sql);
if ($prm) $st->bind_param($typ, ...$prm);
$st->execute();
$list = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$st->close();

/* -------------------------------------------------------------
 * Render
 * -----------------------------------------------------------*/
$pageTitle = $menuTitle;
$flashMsg  = get_flash('transport_flash');
$errorMsg  = get_flash('transport_error');
if ($errorLocal) $errorMsg = $errorLocal;

ob_start();
?>

<div class="master-wrap">

<div class="headbar">
    <div>
        <h1 class="page-title"><?=h($menuTitle)?></h1>
        <div class="page-subtitle"><?=h($menuRemark)?></div>
    </div>
</div>

<?php if ($errorMsg): ?>
<div class="alert danger"><?=$errorMsg?></div>
<?php elseif ($flashMsg): ?>
<div class="alert success"><?=$flashMsg?></div>
<?php endif; ?>

<?php if ($mode === 'add' || $mode === 'edit'): ?>

<div class="card" style="padding:24px;border-radius:16px;">
<h2><?=($mode==='edit'?'Edit':'Add')?> Transport</h2>

<form method="post" autocomplete="off">
<input type="hidden" name="transport_form" value="1">
<input type="hidden" name="id" value="<?=$editing['id']??0?>">

<div class="field">
<label>Transport Name <span class="req">*</span></label>
<input type="text" name="name" class="inp"
 value="<?=h($editing['name']??'')?>"
 style="text-transform:uppercase;" required>
</div>

<div class="form-actions" style="text-align:center;margin-top:20px;">
<button class="btn success">Save</button>
<button name="cancel_transport" class="btn secondary">Cancel</button>
</div>
</form>
</div>

<?php else: ?>

<!-- SEARCH -->
<div class="card" style="padding:18px;border-radius:16px;">
<div style="display:flex;justify-content:space-between;align-items:center;">
<div class="card-title">Search &amp; Filters</div>
<?php if ($canAdd): ?>
<form method="post">
<input type="hidden" name="mode" value="add">
<button class="btn primary">+ Add Transport</button>
</form>
<?php endif; ?>
</div>

<form method="post" class="filters-row" style="margin-top:10px;">
<input type="hidden" name="filter_submit" value="1">
<input type="hidden" name="page" value="1">

<div style="display:flex;gap:10px;">
<div class="field">
<label>Transport</label>
<input type="text" name="name_search" class="inp"
 placeholder="Search by name" value="<?=h($searchName)?>">
</div>
<div class="field field-actions">
    <button type="submit" class="btn primary">Search</button>
    <button type="submit" class="btn secondary" name="view_all" value="1">
        View All
    </button>
</div>
</div>
</form>
</div>

<!-- LIST -->
<div class="card table-wrap" style="border-radius:16px;">
<h2 class="card-title">Transport List</h2>

<table class="table">
<thead>
<tr>
<th>SR No</th>
<th>Name</th>
<th style="text-align:right;">Action</th>
</tr>
</thead>
<tbody>
<?php if (!$list): ?>
<tr><td colspan="3" style="text-align:center;">No records found.</td></tr>
<?php else: $sr=$offset+1; foreach($list as $r): ?>
<tr>
<td><?=$sr++?></td>
<td><?=h($r['name'])?></td>
<td style="text-align:right;white-space:nowrap;">
<?php if ($canEdit): ?>
<form method="post" style="display:inline;">
<input type="hidden" name="mode" value="edit">
<input type="hidden" name="edit_id" value="<?=$r['id']?>">
<button class="btn primary btn-xs">Edit</button>
</form>
<?php endif; ?>
<?php if ($canDelete): ?>
<form method="post" style="display:inline;"
 onsubmit="return confirm('Delete this transport?');">
<input type="hidden" name="delete_id" value="<?=$r['id']?>">
<button class="btn danger btn-xs">Delete</button>
</form>
<?php endif; ?>
</td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>

<div class="text-muted" style="padding:8px 0;">
Showing <?= $totalRows ? ($offset+1) : 0 ?>–
<?= min($offset+$perPage,$totalRows) ?> of <?=$totalRows?>
</div>

</div>

<?php endif; ?>

</div>
<style>
/* Align filter buttons with input field */
.filters-row {
    align-items: flex-end;
}

.filters-row .field-actions {
    display: flex;
    align-items: flex-end;
    gap: 8px;
    padding-bottom: 2px; /* fine tune */
}

/* Ensure buttons match Nature Master height */
.filters-row .field-actions .btn {
    height: 34px !important;
    padding: 6px 14px !important;
    font-size: 13px !important;
    line-height: 20px !important;
}
</style>


<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
