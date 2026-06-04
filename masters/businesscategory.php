<?php
// masters/businesscategory.php – Business Category Master
// Mirrors Nature Master (leadnature.php)
// Table: jos_erp_contactlist_category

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
function redirect_self(){
    header('Location: businesscategory.php');
    exit;
}
function normalize_name($name){
    $name = preg_replace('/\s+/', ' ', trim($name ?? ''));
    return function_exists('mb_strtoupper')
        ? mb_strtoupper($name,'UTF-8')
        : strtoupper($name);
}

/* -------------------------------------------------------------
 * MENU META + ACL
 * -----------------------------------------------------------*/
$aclMeta = erp_get_menu_meta_and_acl($con);

$menuTitle  = $aclMeta['title']  ?? 'Business Category Master';
$menuRemark = $aclMeta['remark'] ?? '';

$canView   = $aclMeta['can_view']   ?? false;
$canAdd    = $aclMeta['can_add']    ?? false;
$canEdit   = $aclMeta['can_edit']   ?? false;
$canDelete = $aclMeta['can_delete'] ?? false;

$user = current_user() ?? [];

/* -------------------------------------------------------------
 * Access check
 * -----------------------------------------------------------*/
if (!$canView) {
    ob_start(); ?>
    <div class="alert danger">You do not have permission to view this page.</div>
    <?php
    $CONTENT = ob_get_clean();
    require_once __DIR__ . '/../includes/ui_autoshell.php';
    exit;
}

/* -------------------------------------------------------------
 * State
 * -----------------------------------------------------------*/
$mode   = '';
$editId = 0;

$searchName = '';
$page    = 1;
$perPage = 20;
$viewAll = false;

$editing = null;
$hasError = false;
$errorMsgLocal = '';

/* -------------------------------------------------------------
 * POST handling
 * -----------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* Save */
    if (isset($_POST['businesscat_form'])) {

        $id   = (int)($_POST['id'] ?? 0);
        $name = normalize_name($_POST['name'] ?? '');

        if ($id > 0 && !$canEdit) {
            set_flash('err','No permission to edit.');
            redirect_self();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('err','No permission to add.');
            redirect_self();
        }

        $errors = [];
        if ($name === '') $errors[] = 'Name is required.';
        if (mb_strlen($name) > 150) $errors[] = 'Max 150 characters allowed.';

        /* Duplicate check (ignore spaces) */
        if (!$errors) {
            if ($id > 0) {
                $sql = "SELECT COUNT(*) cnt
                        FROM jos_erp_contactlist_category
                        WHERE REPLACE(name,' ','') = REPLACE(?,' ','')
                        AND id <> ?";
                $st = $con->prepare($sql);
                $st->bind_param('si',$name,$id);
            } else {
                $sql = "SELECT COUNT(*) cnt
                        FROM jos_erp_contactlist_category
                        WHERE REPLACE(name,' ','') = REPLACE(?,' ','')";
                $st = $con->prepare($sql);
                $st->bind_param('s',$name);
            }
            $st->execute();
            $cnt = $st->get_result()->fetch_assoc()['cnt'] ?? 0;
            $st->close();

            if ($cnt > 0) $errors[] = 'This business category already exists.';
        }

        if ($errors) {
            $hasError = true;
            $errorMsgLocal = implode(' ', $errors);
            $mode = ($id > 0) ? 'edit' : 'add';
            $editing = ['id'=>$id,'name'=>$name];
        } else {
            if ($id > 0) {
                $st = $con->prepare(
                    "UPDATE jos_erp_contactlist_category SET name=? WHERE id=?"
                );
                $st->bind_param('si',$name,$id);
                $st->execute();
                $st->close();
                set_flash('ok','Business Category updated successfully.');
            } else {
                $st = $con->prepare(
                    "INSERT INTO jos_erp_contactlist_category (name) VALUES (?)"
                );
                $st->bind_param('s',$name);
                $st->execute();
                $st->close();
                set_flash('ok','Business Category added successfully.');
            }
            redirect_self();
        }
    }

    /* Delete */
    if (isset($_POST['delete_id'])) {
        if (!$canDelete) {
            set_flash('err','No permission to delete.');
            redirect_self();
        }
        $did = (int)$_POST['delete_id'];
        $st = $con->prepare(
            "DELETE FROM jos_erp_contactlist_category WHERE id=?"
        );
        $st->bind_param('i',$did);
        $st->execute();
        $st->close();
        set_flash('ok','Business Category deleted successfully.');
        redirect_self();
    }

    /* Mode */
    if (isset($_POST['mode'])) {
        $mode = $_POST['mode'];
        $editId = (int)($_POST['edit_id'] ?? 0);
    }

    /* Filters */
    if (isset($_POST['filter_submit']) || isset($_POST['view_all']) || isset($_POST['page'])) {
        $searchName = trim($_POST['name_search'] ?? '');
        $page = isset($_POST['page']) ? max(1,(int)$_POST['page']) : 1;
        $viewAll = isset($_POST['view_all']);
    }
}

/* -------------------------------------------------------------
 * Load edit record
 * -----------------------------------------------------------*/
if ($mode === 'edit' && $editId && !$editing) {
    $st = $con->prepare(
        "SELECT * FROM jos_erp_contactlist_category WHERE id=?"
    );
    $st->bind_param('i',$editId);
    $st->execute();
    $editing = $st->get_result()->fetch_assoc();
    $st->close();
    if ($editing) $editing['name'] = normalize_name($editing['name']);
}

/* -------------------------------------------------------------
 * List query
 * -----------------------------------------------------------*/
$where = " WHERE 1 ";
$params = [];
$types = '';

if ($searchName !== '') {
    $where .= " AND name LIKE CONCAT('%', ?, '%') ";
    $params[] = $searchName;
    $types .= 's';
}

$st = $con->prepare("SELECT COUNT(*) cnt FROM jos_erp_contactlist_category $where");
if ($params) $st->bind_param($types,...$params);
$st->execute();
$totalRows = $st->get_result()->fetch_assoc()['cnt'] ?? 0;
$st->close();

$offset = ($page - 1) * $perPage;

$sql = "SELECT * FROM jos_erp_contactlist_category $where ORDER BY id ASC";
if (!$viewAll) {
    $sql .= " LIMIT ? OFFSET ?";
    $params[] = $perPage;
    $params[] = $offset;
    $types .= 'ii';
}

$st = $con->prepare($sql);
if ($params) $st->bind_param($types,...$params);
$st->execute();
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$st->close();

/* -------------------------------------------------------------
 * Render
 * -----------------------------------------------------------*/
$pageTitle = $menuTitle;
$flashOk  = get_flash('ok');
$flashErr = get_flash('err');
if ($errorMsgLocal) $flashErr = $errorMsgLocal;

ob_start();
?>

<div class="master-wrap">

<div class="headbar">
    <div>
        <h1 class="page-title"><?php echo h($menuTitle); ?></h1>
        <div class="page-subtitle"><?php echo h($menuRemark); ?></div>
    </div>
</div>

<?php if ($flashErr): ?>
<div class="alert danger"><?php echo h($flashErr); ?></div>
<?php elseif ($flashOk): ?>
<div class="alert success"><?php echo h($flashOk); ?></div>
<?php endif; ?>

<?php if ($mode === 'add' || $mode === 'edit' || $hasError): 
$row = $editing ?? ['id'=>0,'name'=>'']; ?>

<!-- ADD / EDIT -->
<div class="card" style="padding:24px 28px; margin:16px 0; border-radius:16px;">
<h2><?php echo $mode==='edit'?'Edit':'Add'; ?> Business Category</h2>

<form method="post" autocomplete="off">
<input type="hidden" name="businesscat_form" value="1">
<input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

<div class="field">
<label>Name<span class="req">*</span></label>
<input type="text"
       name="name"
       class="inp"
       required
       maxlength="150"
       style="text-transform:uppercase;"
       value="<?php echo h($row['name']); ?>">
</div>

<div class="form-actions" style="text-align:center;margin-top:20px;">
<button class="btn success" style="min-width:140px;">Save</button>
<button type="submit" name="mode" value="" class="btn secondary" style="margin-left:8px;">Cancel</button>
</div>
</form>
</div>

<?php else: ?>

<!-- SEARCH & FILTERS -->
<div class="card" style="margin:16px 0; padding:18px 20px; border-radius:16px;">
<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
<div class="card-title" style="font-weight:600;">Search &amp; Filters</div>

<?php if ($canAdd): ?>
<form method="post" style="margin:0;">
<input type="hidden" name="mode" value="add">
<button type="submit" class="btn primary">+ Add Business Category</button>
</form>
<?php endif; ?>
</div>

<form method="post" autocomplete="off">
<input type="hidden" name="filter_submit" value="1">
<input type="hidden" name="page" value="1">

<div style="display:flex; gap:12px; align-items:end;">
<div class="field">
<label>Business Category</label>
<input type="text" name="name_search" class="inp"
       placeholder="Search by name"
       value="<?php echo h($searchName); ?>">
</div>

<div class="field field-actions">
<button type="submit" class="btn primary">Search</button>
<button type="submit" name="view_all" value="1"
        class="btn secondary"
        style="margin-left:4px; background:#e5f0ff; color:#1f2933;">
View All
</button>
</div>
</div>
</form>
</div>

<!-- LIST -->
<div class="card table-wrap" style="border-radius:16px;">
<table class="table">
<thead>
<tr>
<th>SR No</th>
<th>Business Category</th>
<th style="text-align:right;">Action</th>
</tr>
</thead>
<tbody>
<?php if (!$rows): ?>
<tr><td colspan="3" style="text-align:center;">No records found.</td></tr>
<?php else: $sr = $viewAll ? 1 : ($offset+1); foreach($rows as $r): ?>
<tr>
<td><?php echo $sr++; ?></td>
<td><?php echo h($r['name']); ?></td>
<td style="text-align:right;">
<?php if ($canEdit): ?>
<form method="post" style="display:inline">
<input type="hidden" name="mode" value="edit">
<input type="hidden" name="edit_id" value="<?php echo $r['id']; ?>">
<button class="btn primary btn-xs">Edit</button>
</form>
<?php endif; ?>

<?php if ($canDelete): ?>
<form method="post" style="display:inline"
      onsubmit="return confirm('Delete this business category?');">
<input type="hidden" name="delete_id" value="<?php echo $r['id']; ?>">
<button class="btn danger btn-xs">Delete</button>
</form>
<?php endif; ?>
</td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>

<div style="display:flex; justify-content:space-between; margin-top:8px;">
<div class="text-muted" style="font-size:13px;">
<?php
if ($totalRows > 0) {
    $from = $viewAll ? 1 : ($offset+1);
    $to   = $viewAll ? $totalRows : min($offset+$perPage,$totalRows);
    echo "Showing {$from}–{$to} of {$totalRows}";
}
?>
</div>
</div>
</div>

<?php endif; ?>

</div>

<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
