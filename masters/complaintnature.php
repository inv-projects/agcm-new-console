<?php
// masters/complaintnature.php – Complaint Nature Master (single page, clean URL, POST-only)

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* ----------------- helpers ----------------- */
function h($v) {
    return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
}
function set_flash($k,$m){ $_SESSION[$k]=$m; }
function get_flash($k){ if(!empty($_SESSION[$k])){ $m=$_SESSION[$k]; unset($_SESSION[$k]); return $m;} return ''; }
function redirect_clean(){ header('Location: complaintnature.php'); exit; }
function normalize_name($name){
    $name = preg_replace('/\s+/', ' ', trim($name ?? ''));
    if(function_exists('mb_strtoupper')) return mb_strtoupper($name,'UTF-8');
    return strtoupper($name);
}

/* -------------------------------------------------------------
 * MENU META + ACL (from common helper)
 * -----------------------------------------------------------*/
$aclMeta = erp_get_menu_meta_and_acl($con);

$menuMetaTitle  = $aclMeta['title']      ?? 'Complaint Nature Master';
$menuMetaRemark = $aclMeta['remark']     ?? '';

$canView        = $aclMeta['can_view']   ?? false;
$canAdd         = $aclMeta['can_add']    ?? false;
$canEdit        = $aclMeta['can_edit']   ?? false;
$canDelete      = $aclMeta['can_delete'] ?? false;

$userObj       = current_user() ?? [];
$currentUserId = isset($userObj['id']) ? (int)$userObj['id'] : 0;

if (!$canView) {
    $pageTitle = $menuMetaTitle;
    ob_start(); ?>
    <div class="master-wrap">
        <div class="headbar"><h1><?php echo h($menuMetaTitle); ?></h1></div>
        <div class="card" style="margin-top:20px; padding:24px;">
            <div class="alert danger">You do not have permission to view this page.</div>
        </div>
    </div>
    <?php
    $CONTENT = ob_get_clean();
    require_once __DIR__ . '/../includes/ui_autoshell.php';
    exit;
}

/* -------------------------------------------------------------
 * STATE (list / add / edit)
 * -----------------------------------------------------------*/
$mode = ''; // '', 'add', 'edit'
$editId = 0;
$hasValidationError = false;
$errorMsgLocal = '';
$editing = null;

// pagination/filter defaults
$page = 1; $perPage = 20; $viewAll = false;
$filter_type = 'all';
$search_name = '';
$sort = 'name_asc';
$flashMsg = get_flash('complaintnature_flash');
$errorMsg = get_flash('complaintnature_error');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // permission checks for save/delete
    if (isset($_POST['complaintnature_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && !$canEdit) { set_flash('complaintnature_error','You do not have permission to edit.'); redirect_clean(); }
        if ($id === 0 && !$canAdd) { set_flash('complaintnature_error','You do not have permission to add.'); redirect_clean(); }
    }
    if (isset($_POST['delete_id']) && !$canDelete) { set_flash('complaintnature_error','You do not have permission to delete.'); redirect_clean(); }

    // cancel
    if (isset($_POST['cancel'])) redirect_clean();

    // MODE buttons
    if (isset($_POST['mode'])) {
        if ($_POST['mode'] === 'add') { $mode = 'add'; }
        elseif ($_POST['mode'] === 'edit') { $mode = 'edit'; $editId = (int)($_POST['edit_id'] ?? 0); }
    }

    // FILTERS / PAGINATION / VIEW ALL
    if (isset($_POST['filter_submit']) || isset($_POST['view_all']) || isset($_POST['page'])) {
        $filter_type = $_POST['typefilter'] ?? 'all';
        $search_name = trim($_POST['search_name'] ?? '');
        $sort = $_POST['sort'] ?? 'name_asc';
        $page = isset($_POST['page']) ? max(1,(int)$_POST['page']) : 1;
        $viewAll = isset($_POST['view_all']);
    }

    // SAVE
    if (isset($_POST['complaintnature_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        $type = (int)($_POST['type'] ?? 0);
        $nameRaw = $_POST['name'] ?? '';
        $name = normalize_name($nameRaw);

        // validation
        $errors = [];
        if ($type <= 0) $errors[] = 'Complaint Type is required.';
        if ($name === '') $errors[] = 'Complaint Nature is required.';
        if (mb_strlen($name) > 200) $errors[] = 'Complaint Nature cannot exceed 200 characters.';

        // duplicate check: same type + name (ignore spaces)
        if (empty($errors)) {
            if ($id > 0) {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_ierp_complaintmature WHERE type = ? AND REPLACE(UPPER(name),' ','') = REPLACE(UPPER(?),' ','') AND id <> ?";
                $stmtDup = $con->prepare($sqlDup);
                $cmpNameFor = preg_replace('/\s+/','',$name);
                $stmtDup->bind_param('isi',$type,$name,$id);
            } else {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_ierp_complaintmature WHERE type = ? AND REPLACE(UPPER(name),' ','') = REPLACE(UPPER(?),' ','')";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('is',$type,$name);
            }
            $stmtDup->execute();
            $resDup = $stmtDup->get_result()->fetch_assoc();
            $stmtDup->close();
            if (!empty($resDup['cnt']) && (int)$resDup['cnt'] > 0) {
                $errors[] = 'This complaint nature already exists for the selected complaint type.';
            }
        }

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(' ', $errors);
            $mode = ($id>0) ? 'edit' : 'add';
            $editing = ['id'=>$id,'type'=>$type,'name'=>$name];
        } else {
            // insert / update with prepared statements
            if ($id > 0) {
                $sql = "UPDATE jos_ierp_complaintmature SET type = ?, name = ? WHERE id = ?";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('isi', $type, $name, $id);
                $stmt->execute();
                $stmt->close();
                set_flash('complaintnature_flash','Complaint nature updated successfully.');
            } else {
                $sql = "INSERT INTO jos_ierp_complaintmature (type, name) VALUES (?, ?)";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('is', $type, $name);
                $stmt->execute();
                $stmt->close();
                set_flash('complaintnature_flash','Complaint nature added successfully.');
            }
            redirect_clean();
        }
    }

    // DELETE
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM jos_ierp_complaintmature WHERE id = ?");
            $stmt->bind_param('i',$delId);
            $stmt->execute();
            $stmt->close();
            set_flash('complaintnature_flash','Complaint nature deleted.');
        }
        redirect_clean();
    }
} // end POST

/* -------------------------------------------------------------
 * Fetch complaint types (for filter & form dropdown)
 * -----------------------------------------------------------*/
$complaintTypes = [];
$qt = $con->query("SELECT id, name FROM jos_ierp_complainttype ORDER BY name ASC");
while ($r = $qt->fetch_assoc()) {
    $complaintTypes[] = $r;
}
$qt->close();

/* -------------------------------------------------------------
 * If editing (mode=edit) and no local $editing from validation, fetch record
 * -----------------------------------------------------------*/
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM jos_ierp_complaintmature WHERE id = ?");
    $se->bind_param('i', $editId);
    $se->execute();
    $editing = $se->get_result()->fetch_assoc();
    $se->close();
    if ($editing) {
        $editing['name'] = normalize_name($editing['name'] ?? '');
    }
}

/* -------------------------------------------------------------
 * Build WHERE clause for listing
 * -----------------------------------------------------------*/
$where = " WHERE 1 ";
$params = [];
$types = '';

if ($filter_type !== 'all' && $filter_type !== '') {
    $where .= " AND t.type = ? ";
    $params[] = (int)$filter_type;
    $types .= 'i';
}
if ($search_name !== '') {
    $where .= " AND t.name LIKE CONCAT('%', ?, '%') ";
    $params[] = $search_name;
    $types .= 's';
}

/* order by */
switch ($sort) {
    case 'id_desc': $orderBy = " ORDER BY t.id DESC "; break;
    case 'name_desc': $orderBy = " ORDER BY t.name DESC "; break;
    case 'name_asc':
    default:
        $orderBy = " ORDER BY t.name ASC ";
        $sort = 'name_asc';
        break;
}

/* count total */
$sqlCount = "SELECT COUNT(*) AS total FROM jos_ierp_complaintmature t LEFT JOIN jos_ierp_complainttype c ON c.id = t.type $where";
$stmtCount = $con->prepare($sqlCount);
if (!empty($params)) $stmtCount->bind_param($types, ...$params);
$stmtCount->execute();
$resCount = $stmtCount->get_result()->fetch_assoc();
$totalRows = (int)($resCount['total'] ?? 0);
$stmtCount->close();

/* pagination */
$useLimit = !$viewAll;
if ($viewAll) { $offset = 0; $totalPages = 1; $page = 1; }
else {
    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    if ($page > $totalPages) $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

/* fetch list */
$baseListSql = "SELECT t.*, c.name AS type_name FROM jos_ierp_complaintmature t LEFT JOIN jos_ierp_complainttype c ON c.id = t.type $where $orderBy";
if ($useLimit) {
    $sqlList = $baseListSql . " LIMIT ? OFFSET ?";
    $typesList = $types . 'ii';
    $paramsList = $params;
    $paramsList[] = $perPage;
    $paramsList[] = $offset;
} else {
    $sqlList = $baseListSql;
    $typesList = $types;
    $paramsList = $params;
}

$stmtList = $con->prepare($sqlList);
if (!empty($paramsList)) {
    $stmtList->bind_param($typesList, ...$paramsList);
}
$stmtList->execute();
$resList = $stmtList->get_result();

$items = [];
while ($row = $resList->fetch_assoc()) {
    $row['name'] = normalize_name($row['name'] ?? '');
    $row['type_name'] = normalize_name($row['type_name'] ?? '');
    $items[] = $row;
}
$stmtList->close();

/* -------------------------------------------------------------
 * Page variables & render shell
 * -----------------------------------------------------------*/
$pageTitle = $menuMetaTitle;
$systemTitle = 'ERP Console';
$systemCode = 'AGCM';

$flashMsg = get_flash('complaintnature_flash');
if ($errorMsgLocal !== '') $errorMsg = $errorMsgLocal;

ob_start();
?>

<div class="master-wrap">
    <div class="headbar">
        <div>
            <h1 class="page-title"><?php echo h($menuMetaTitle); ?></h1>
            <div class="page-subtitle"><?php echo h($menuMetaRemark); ?></div>
        </div>
    </div>

    <?php if ($errorMsg): ?>
        <div class="alert danger" id="flash-band"><?php echo h($errorMsg); ?></div>
        <div class="flash-toast error" id="flash-toast"><?php echo h($errorMsg); ?></div>
    <?php elseif ($flashMsg): ?>
        <div class="alert success" id="flash-band"><?php echo h($flashMsg); ?></div>
        <div class="flash-toast" id="flash-toast"><?php echo h($flashMsg); ?></div>
    <?php endif; ?>

    <!-- Add/Edit Form -->
    <?php if ($mode === 'add' || $mode === 'edit' || $hasValidationError): ?>
        <?php
        $row = $editing ?? ['id'=>0,'type'=>0,'name'=>''];
        ?>
        <div class="card" style="padding:24px 28px; margin:16px 0; background:#ffffff; border-radius:16px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2><?php echo ($mode==='edit') ? 'Edit Complaint Nature' : 'Add Complaint Nature'; ?></h2>
                <form method="post"><button type="submit" class="btn secondary" style="background:#e5f0ff; color:#1f2933;">
                        ← Back to List
                    </button></form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1">
                <input type="hidden" name="complaintnature_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div class="form-grid-2" style="display:grid; grid-template-columns:1fr 2fr; gap:16px;">
                    <div class="field">
                        <label>Complaint Type<span class="req">*</span></label>
                        <select name="type" class="inp" required>
                            <option value="">Select Type</option>
                            <?php foreach ($complaintTypes as $t): ?>
                                <option value="<?php echo (int)$t['id']; ?>" <?php if ((int)$row['type'] === (int)$t['id']) echo 'selected'; ?>>
                                    <?php echo h(normalize_name($t['name'])); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>Complaint Nature<span class="req">*</span></label>
                        <input type="text" name="name" class="inp" maxlength="200" required style="width:100%; text-transform:uppercase;"
                               value="<?php echo h($row['name']); ?>">
                        <small class="muted">Will be stored in UPPERCASE. Max 200 chars.</small>
                    </div>
                </div>

                <div style="text-align:center; margin-top:18px;">
                    <button type="submit" class="btn success" style="min-width:140px;">Save</button>
                    <button type="submit" name="cancel" value="1" formnovalidate class="btn secondary" style="background:#e5e7eb; color:#111827; margin-left:8px;">Cancel</button>
                </div>
            </form>
        </div>
    <?php else: ?>

    <!-- Filters & Add button -->
          <div class="card" style="margin:16px 0; padding:18px 20px; border-radius:16px; background:#ffffff; box-shadow:var(--shadow-soft);">

        <div style="display:flex; justify-content:space-between; align-items:center;">
            <div style="font-weight:600;">Search & Filters</div>
            <?php if ($canAdd): ?>
            <form method="post"><input type="hidden" name="mode" value="add"><button type="submit" class="btn primary">+ Add Complaint Nature</button></form>
            <?php endif; ?>
        </div>

        <form method="post" style="margin-top:12px;">
            <input type="hidden" name="filter_submit" value="1">
            <div style="display:flex; gap:12px; align-items:end;">
                <div class="field">
                    <label>Complaint Type</label>
                    <select name="typefilter" class="inp">
                        <option value="all"<?php if ($filter_type==='all') echo ' selected'; ?>>All Types</option>
                        <?php foreach ($complaintTypes as $t): ?>
                            <option value="<?php echo (int)$t['id']; ?>" <?php if ((string)$filter_type === (string)$t['id']) echo 'selected'; ?>>
                                <?php echo h(normalize_name($t['name'])); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label>Complaint Nature</label>
                    <input type="text" name="search_name" class="inp" value="<?php echo h($search_name); ?>" placeholder="Search name">
                </div>

                <div class="field">
                    <label>Sort</label>
                    <select name="sort" class="inp">
                        <option value="name_asc"<?php if ($sort==='name_asc') echo ' selected'; ?>>Name A–Z</option>
                        <option value="name_desc"<?php if ($sort==='name_desc') echo ' selected'; ?>>Name Z–A</option>
                        <option value="id_desc"<?php if ($sort==='id_desc') echo ' selected'; ?>>Newest first</option>
                    </select>
                </div>

                <div class="field" style="margin-left:auto;">
                    <button type="submit" class="btn primary">Search</button>
                  <button type="submit" class="btn secondary" name="view_all" value="1"
                                style="margin-left:4px; background:#e5f0ff; color:#1f2933;">View All</button>
                </div>
            </div>
        </form>
    </div>

    <!-- List -->
    <div class="card table-wrap" style="border-radius:12px;">
        <div class="card-title-row"><h2 class="card-title">Complaint Nature List</h2></div>
        <table class="table">
            <thead>
                <tr>
                    <th>SR No</th>
                    <th>Complaint Type</th>
                    <th>Complaint Nature</th>
                    <th style="text-align:right;">Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($items)): ?>
                <tr><td colspan="4" style="text-align:center;">No records found.</td></tr>
            <?php else: $sr = $useLimit ? ($offset + 1) : 1; foreach ($items as $d): ?>
                <tr>
                    <td><?php echo $sr++; ?></td>
                    <td><?php echo h($d['type_name']); ?></td>
                    <td><?php echo h($d['name']); ?></td>
                    <td style="text-align:right; white-space:nowrap;">
                        <?php if ($canEdit): ?>
                        <form method="post" style="display:inline;">
                            <input type="hidden" name="mode" value="edit">
                            <input type="hidden" name="edit_id" value="<?php echo (int)$d['id']; ?>">
                            <button type="submit" class="btn primary btn-xs">Edit</button>
                        </form>
                        <?php endif; ?>
                        <?php if ($canDelete): ?>
                        <form method="post" style="display:inline; margin-left:6px;" onsubmit="return confirm('Delete this record?');">
                            <input type="hidden" name="delete_id" value="<?php echo (int)$d['id']; ?>">
                            <button type="submit" class="btn danger btn-xs">Delete</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>

        <div style="display:flex; justify-content:space-between; align-items:center; margin-top:8px;">
            <div class="text-muted">
                <?php
                if ($totalRows > 0) {
                    $from = $useLimit ? ($offset + 1) : 1;
                    $to   = $useLimit ? min($offset + $perPage, $totalRows) : $totalRows;
                } else { $from = 0; $to = 0; }
                echo "Showing {$from}–{$to} of {$totalRows}";
                ?>
            </div>

            <?php if ($useLimit && $totalRows > $perPage): ?>
            <div style="display:flex; gap:6px;">
                <?php if ($page > 1): ?>
                    <form method="post"><input type="hidden" name="filter_submit" value="1"><input type="hidden" name="page" value="<?php echo $page-1; ?>"><input type="hidden" name="typefilter" value="<?php echo h($filter_type); ?>"><input type="hidden" name="search_name" value="<?php echo h($search_name); ?>"><button type="submit" class="btn secondary btn-xs">Prev</button></form>
                <?php endif; ?>
                <?php if ($page < $totalPages): ?>
                    <form method="post"><input type="hidden" name="filter_submit" value="1"><input type="hidden" name="page" value="<?php echo $page+1; ?>"><input type="hidden" name="typefilter" value="<?php echo h($filter_type); ?>"><input type="hidden" name="search_name" value="<?php echo h($search_name); ?>"><button type="submit" class="btn secondary btn-xs">Next</button></form>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php endif; // end modes ?>

</div>

<style>
/* small toast */
.flash-toast{position:fixed; right:24px; top:80px; z-index:9999; padding:10px 16px; border-radius:999px; font-size:13px; background:#16a34a; color:#fff; opacity:0; transform:translateY(-8px); pointer-events:none; transition:all .25s;}
.flash-toast.error{background:#ef4444;}
.flash-toast.show{opacity:1; transform:translateY(0);}
</style>

<script>
document.addEventListener('DOMContentLoaded', function(){
    var forms = document.querySelectorAll('form[data-show-loader="1"]');
    forms.forEach(function (f){ f.addEventListener('submit', function(){ document.body.classList.add('is-loading'); }); });

    var toast = document.getElementById('flash-toast');
    if (toast) { setTimeout(function(){ toast.classList.add('show'); },100); setTimeout(function(){ toast.classList.remove('show'); },4000); }
});
</script>

<?php
$CONTENT = ob_get_clean();

/* Optional AJAX endpoint to return complaint types as JSON */
if (isset($_GET['ajax_types']) && intval($_GET['ajax_types'])===1) {
    if (!$canView) { header('HTTP/1.1 403 Forbidden'); echo json_encode([]); exit; }
    $out=[];
    $stmt = $con->prepare("SELECT id,name FROM jos_ierp_complainttype ORDER BY name ASC");
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) { $out[]=['id'=>(int)$r['id'],'name'=>normalize_name($r['name'])]; }
    $stmt->close();
    header('Content-Type: application/json'); echo json_encode($out); exit;
}

require_once __DIR__ . '/../includes/ui_autoshell.php';
