<?php
// masters/resourcemaster.php - Resource Master with Location & Sublocation dropdowns
require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

function h($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
function set_flash($k,$m){ $_SESSION[$k]=$m; }
function get_flash($k){ if(!empty($_SESSION[$k])){ $m=$_SESSION[$k]; unset($_SESSION[$k]); return $m;} return ''; }
function redirect_clean_resource(){ header('Location: resourcemaster.php'); exit; }
function normalize_text_upper($s){ $s = preg_replace('/\s+/', ' ', trim($s ?? '')); if(function_exists('mb_strtoupper')) return mb_strtoupper($s,'UTF-8'); return strtoupper($s); }

$aclMeta = erp_get_menu_meta_and_acl($con);
$menuMetaTitle  = $aclMeta['title'] ?? 'Resource Master';
$menuMetaRemark = $aclMeta['remark'] ?? '';
$canView  = $aclMeta['can_view'] ?? false;
$canAdd   = $aclMeta['can_add'] ?? false;
$canEdit  = $aclMeta['can_edit'] ?? false;
$canDelete= $aclMeta['can_delete'] ?? false;

$userObj = current_user() ?? [];
$currentUserId = isset($userObj['id']) ? (int)$userObj['id'] : 0;

if (!$canView) {
    $CONTENT = '';
    ob_start();
    ?>
    <div class="master-wrap"><div class="headbar"><div><h1 class="page-title"><?php echo h($menuMetaTitle); ?></h1><div class="page-subtitle"><?php echo h($menuMetaRemark); ?></div></div></div>
    <div class="card" style="margin-top:20px; padding:24px; border-radius:16px; background:#fff;"><div class="alert danger">You do not have permission to view this page.</div></div></div>
    <?php
    $CONTENT = ob_get_clean();
    require_once __DIR__ . '/../includes/ui_autoshell.php';
    exit;
}

/* fetch locations and sublocations once for form/list */
$locations = [];
$sublocations = [];

try {
    $q1 = $con->prepare("SELECT id, title FROM jos_usergroups WHERE parent_id = ? ORDER BY title");
    $parent_id_for_locations = 27; // as your XML indicated
    $q1->bind_param('i', $parent_id_for_locations);
    $q1->execute();
    $r1 = $q1->get_result();
    while ($row = $r1->fetch_assoc()) {
        $locations[] = $row;
    }
    $q1->close();
} catch (Exception $e) {
    // ignore, leave $locations empty
}

try {
    $q2 = $con->prepare("SELECT id, name FROM jos_crm_sublocation_master ORDER BY name");
    $q2->execute();
    $r2 = $q2->get_result();
    while ($row = $r2->fetch_assoc()) {
        $sublocations[] = $row;
    }
    $q2->close();
} catch (Exception $e) {
    // ignore, leave empty
}

/* -------------------------------------------------------------
 * STATE & POST handling (same structure as prior file)
 * -----------------------------------------------------------*/
$mode = '';
$editId = 0;
$searchName = '';
$searchResourceId = '';
$page = 1;
$perPage = 20;
$viewAll = false;
$editing = null;
$hasValidationError = false;
$errorMsgLocal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['resource_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && !$canEdit) { set_flash('resource_error','You do not have permission to edit resources.'); redirect_clean_resource(); }
        if ($id === 0 && !$canAdd) { set_flash('resource_error','You do not have permission to add resources.'); redirect_clean_resource(); }
    }
    if (isset($_POST['delete_id']) && !$canDelete) { set_flash('resource_error','You do not have permission to delete resources.'); redirect_clean_resource(); }

    if (isset($_POST['cancel_resource'])) {
        redirect_clean_resource();
    }

    if (isset($_POST['resource_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        $resource_id  = normalize_text_upper($_POST['resource_id'] ?? '');
        $name         = normalize_text_upper($_POST['name'] ?? '');
        $machine_name = normalize_text_upper($_POST['machine_name'] ?? '');
        $date_val     = $_POST['date'] ?? date('Y-m-d');

        $location_gid = (isset($_POST['location_gid']) && $_POST['location_gid'] !== '') ? (int)$_POST['location_gid'] : null;
        $sublocationid = (isset($_POST['sublocationid']) && $_POST['sublocationid'] !== '') ? (int)$_POST['sublocationid'] : null;

        $errors = [];
        if ($resource_id === '') $errors[] = 'Resource ID is required.';
        if ($name === '') $errors[] = 'Name is required.';
        if (mb_strlen($resource_id) > 100) $errors[] = 'Resource ID cannot exceed 100 characters.';
        if (mb_strlen($name) > 200) $errors[] = 'Name cannot exceed 200 characters.';

        // duplicate check on resource_id
        if (empty($errors)) {
            if ($id > 0) {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_crm_resource_master WHERE UPPER(TRIM(resource_id)) = UPPER(TRIM(?)) AND id <> ?";
                $sdup = $con->prepare($sqlDup);
                $sdup->bind_param('si', $resource_id, $id);
            } else {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_crm_resource_master WHERE UPPER(TRIM(resource_id)) = UPPER(TRIM(?))";
                $sdup = $con->prepare($sqlDup);
                $sdup->bind_param('s', $resource_id);
            }
            $sdup->execute();
            $dupRes = $sdup->get_result()->fetch_assoc();
            $sdup->close();
            if (!empty($dupRes['cnt']) && (int)$dupRes['cnt'] > 0) $errors[] = 'This Resource ID already exists.';
        }

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(' ', $errors);
            $mode = ($id>0) ? 'edit' : 'add';
            $editing = [
                'id'=>$id,'resource_id'=>$resource_id,'name'=>$name,'machine_name'=>$machine_name,
                'location_gid'=>$location_gid,'sublocationid'=>$sublocationid,'date'=>$date_val
            ];
        } else {
            if ($id > 0) {
                $sql = "UPDATE jos_crm_resource_master
                        SET resource_id = ?, name = ?, machine_name = ?, location_gid = ?, sublocationid = ?, date = ?
                        WHERE id = ?";
                $stmt = $con->prepare($sql);
                // types: s s s i i s i  => 'sssiisi'
                $loc_val = $location_gid === null ? null : $location_gid;
                $subl_val = $sublocationid === null ? null : $sublocationid;
                $stmt->bind_param('sssiisi', $resource_id, $name, $machine_name, $loc_val, $subl_val, $date_val, $id);
                $stmt->execute();
                $stmt->close();
                set_flash('resource_flash','Resource updated successfully.');
            } else {
                $sql = "INSERT INTO jos_crm_resource_master (date, resource_id, name, machine_name, location_gid, sublocationid, created_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?)";
                $stmt = $con->prepare($sql);
                $created_by = $currentUserId;
                // types: s s s s i i i => 'ssssiii'
                $loc_val = $location_gid === null ? null : $location_gid;
                $subl_val = $sublocationid === null ? null : $sublocationid;
                $stmt->bind_param('ssssiii', $date_val, $resource_id, $name, $machine_name, $loc_val, $subl_val, $created_by);
                $stmt->execute();
                $stmt->close();
                set_flash('resource_flash','Resource added successfully.');
            }
            redirect_clean_resource();
        }
    }

    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM jos_crm_resource_master WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('resource_flash','Resource deleted successfully.');
        redirect_clean_resource();
    }

    if (isset($_POST['mode']) && !$hasValidationError) {
        $modePost = $_POST['mode'];
        if ($modePost === 'edit') { $mode='edit'; $editId=(int)($_POST['edit_id'] ?? 0); }
        elseif ($modePost === 'add') { $mode='add'; } else { $mode=''; }
    }

    if (isset($_POST['filter_submit']) || isset($_POST['view_all']) || isset($_POST['page'])) {
        $searchName = trim($_POST['name_search'] ?? '');
        $searchResourceId = trim($_POST['resourceid_search'] ?? '');
        $page = isset($_POST['page']) ? max(1,(int)$_POST['page']) : 1;
        $viewAll = isset($_POST['view_all']);
    }
}

if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM jos_crm_resource_master WHERE id = ?");
    $se->bind_param('i', $editId);
    $se->execute();
    $editing = $se->get_result()->fetch_assoc();
    $se->close();
    if ($editing) {
        $editing['resource_id'] = normalize_text_upper($editing['resource_id'] ?? '');
        $editing['name'] = normalize_text_upper($editing['name'] ?? '');
        $editing['machine_name'] = normalize_text_upper($editing['machine_name'] ?? '');
    }
}

/* build where, count, pagination, fetch list (same as before) */
$where = " WHERE 1 ";
$params = []; $types = '';

if ($searchName !== '') { $where .= " AND t.name LIKE CONCAT('%', ?, '%') "; $params[] = $searchName; $types .= 's'; }
if (!empty($searchResourceId)) { $where .= " AND t.resource_id LIKE CONCAT('%', ?, '%') "; $params[] = $searchResourceId; $types .= 's'; }

$orderBy = " ORDER BY t.id ASC ";
$sqlCount = "SELECT COUNT(*) AS total FROM jos_crm_resource_master t $where";
$stmtCount = $con->prepare($sqlCount);
if (!empty($params)) { $stmtCount->bind_param($types, ...$params); }
$stmtCount->execute();
$resCount = $stmtCount->get_result()->fetch_assoc();
$totalRows = (int)($resCount['total'] ?? 0);
$stmtCount->close();

$useLimit = !$viewAll;
if ($viewAll) { $totalPages = 1; $page = 1; $offset = 0; }
else { $totalPages = max(1,(int)ceil($totalRows/$perPage)); if ($page>$totalPages) $page=$totalPages; $offset = ($page-1)*$perPage; }

$baseListSql = "SELECT t.* FROM jos_crm_resource_master t $where $orderBy";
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
if (!empty($paramsList)) { $stmtList->bind_param($typesList, ...$paramsList); }
$stmtList->execute();
$resList = $stmtList->get_result();

$resources = [];
while ($row = $resList->fetch_assoc()) {
    $row['resource_id'] = normalize_text_upper($row['resource_id'] ?? '');
    $row['name'] = normalize_text_upper($row['name'] ?? '');
    $row['machine_name'] = normalize_text_upper($row['machine_name'] ?? '');
    $resources[] = $row;
}
$stmtList->close();

/* render */
$flashMsg = get_flash('resource_flash');
$errorMsg = get_flash('resource_error');
if ($errorMsgLocal !== '') $errorMsg = $errorMsgLocal;

ob_start();
?>

<div class="master-wrap">
    <div class="headbar"><div><h1 class="page-title"><?php echo h($menuMetaTitle); ?></h1><div class="page-subtitle"><?php echo h($menuMetaRemark); ?></div></div></div>

    <?php if ($errorMsg): ?>
        <div class="alert danger" id="flash-band"><?php echo h($errorMsg); ?></div>
        <div class="flash-toast error" id="flash-toast"><?php echo h($errorMsg); ?></div>
    <?php elseif ($flashMsg): ?>
        <div class="alert success" id="flash-band"><?php echo h($flashMsg); ?></div>
        <div class="flash-toast" id="flash-toast"><?php echo h($flashMsg); ?></div>
    <?php endif; ?>

    <?php if ($mode === 'add' || $mode === 'edit' || $hasValidationError): 
        $row = $editing ?? ['id'=>0,'date'=>date('Y-m-d'),'resource_id'=>'','name'=>'','machine_name'=>'','location_gid'=>'','sublocationid'=>''];
    ?>
    <div class="card" style="padding:24px 28px; margin:16px 0; background:#fff; border-radius:16px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
            <h2 class="card-title" style="margin:0;"><?php echo ($mode==='edit') ? 'Edit Resource' : 'Add Resource'; ?></h2>
            <form method="post"><button type="submit" class="btn secondary" style="background:#e5f0ff; color:#1f2933;">← Back to List</button></form>
        </div>

        <form method="post" autocomplete="off" data-show-loader="1">
            <input type="hidden" name="resource_form" value="1">
            <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

            <div style="display:grid; grid-template-columns:repeat(2,1fr); gap:12px;">
                <div class="field">
                    <label>Date</label>
                    <input type="date" name="date" class="inp" value="<?php echo h($row['date']); ?>">
                </div>

                <div class="field">
                    <label>Resource ID<span class="req">*</span></label>
                    <input type="text" name="resource_id" class="inp" maxlength="100" style="text-transform:uppercase;" required value="<?php echo h($row['resource_id']); ?>">
                </div>

                <div class="field">
                    <label>Name<span class="req">*</span></label>
                    <input type="text" name="name" class="inp" maxlength="200" style="text-transform:uppercase;" required value="<?php echo h($row['name']); ?>">
                </div>

                <div class="field">
                    <label>Machine Name</label>
                    <input type="text" name="machine_name" class="inp" maxlength="150" style="text-transform:uppercase;" value="<?php echo h($row['machine_name']); ?>">
                </div>

                <div class="field">
                    <label>Location</label>
                    <select name="location_gid" id="location_gid" class="inp">
                        <option value="">-- Select Location --</option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?php echo (int)$loc['id']; ?>" <?php echo ((string)$loc['id'] === (string)$row['location_gid']) ? 'selected' : ''; ?>>
                                <?php echo h($loc['title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label>Sub Location</label>
                    <select name="sublocationid" id="sublocationid" class="inp">
                        <option value="">-- Select Sub Location --</option>
                        <?php foreach ($sublocations as $s): 
                            $dataLoc = isset($s['location_gid']) ? (int)$s['location_gid'] : 0;
                        ?>
                            <option value="<?php echo (int)$s['id']; ?>" data-location="<?php echo $dataLoc; ?>"
                                <?php echo ((string)$s['id'] === (string)$row['sublocationid']) ? 'selected' : ''; ?>>
                                <?php echo h($s['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

            </div>

            <div class="form-actions" style="text-align:center; margin-top:20px;">
                <button type="submit" class="btn success" style="min-width:140px;">Save</button>
                <button type="submit" name="cancel_resource" value="1" formnovalidate class="btn secondary" style="margin-left:8px;background:#e5f0ff; color:#1f2933;">Cancel</button>
            </div>
        </form>
    </div>

    <?php else: ?>
    <!-- filters & list (identical to earlier listing) -->
    <div class="card" style="margin:16px 0; padding:18px 20px; border-radius:16px; background:#fff;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
            <div class="card-title" style="font-weight:600;">Search & Filters</div>
            <?php if ($canAdd): ?>
            <form method="post"><input type="hidden" name="mode" value="add"><button type="submit" class="btn primary">+ Add Resource</button></form>
            <?php endif; ?>
        </div>

        <form method="post" class="filters-row" autocomplete="off">
            <input type="hidden" name="filter_submit" value="1">
            <input type="hidden" name="page" value="1">

            <div style="display:flex; gap:12px; align-items:end;">
                <div class="field"><label>Resource Name</label><input type="text" name="name_search" class="inp" placeholder="Search by name" value="<?php echo h($searchName); ?>"></div>
                <div class="field"><label>Resource ID</label><input type="text" name="resourceid_search" class="inp" placeholder="Search by resource id" value="<?php echo h($searchResourceId); ?>"></div>

                <div class="field field-actions">
                    <button type="submit" class="btn primary">Search</button>
                    <button type="submit" class="btn secondary" name="view_all" value="1" style="margin-left:4px;background:#e5f0ff; color:#1f2933;">View All</button>
                </div>
            </div>
        </form>
    </div>

    <div class="card table-wrap" style="border-radius:16px;">
        <div class="card-title-row"><h2 class="card-title">Resource List</h2></div>

        <table class="table">
            <thead>
                <tr><th>SR No</th><th>Date</th><th>Resource Id</th><th>Name</th><th>Machine</th><th style="text-align:right;">Action</th></tr>
            </thead>
            <tbody>
            <?php if (empty($resources)): ?>
                <tr><td colspan="6" style="text-align:center;">No records found.</td></tr>
            <?php else: ?>
                <?php $sr = $useLimit ? ($offset + 1) : 1; foreach ($resources as $d): ?>
                    <tr>
                        <td><?php echo $sr++; ?></td>
                        <td><?php echo h($d['date']); ?></td>
                        <td><?php echo h($d['resource_id']); ?></td>
                        <td><?php echo h($d['name']); ?></td>
                        <td><?php echo h($d['machine_name']); ?></td>
                        <td style="text-align:right; white-space:nowrap;">
                            <?php if ($canEdit): ?>
                                <form method="post" style="display:inline;margin-left:4px;">
                                    <input type="hidden" name="mode" value="edit">
                                    <input type="hidden" name="edit_id" value="<?php echo (int)$d['id']; ?>">
                                    <button type="submit" class="btn primary btn-xs">Edit</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($canDelete): ?>
                                <form method="post" style="display:inline;margin-left:4px;" onsubmit="return confirm('Delete this resource?');">
                                    <input type="hidden" name="delete_id" value="<?php echo (int)$d['id']; ?>">
                                    <button type="submit" class="btn danger btn-xs">Delete</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>

        <div style="display:flex; justify-content:space-between; align-items:center; margin-top:8px;">
            <div class="text-muted" style="font-size:13px;">
                <?php
                if ($totalRows > 0) { $from = $useLimit ? ($offset + 1) : 1; $to = $useLimit ? min($offset + $perPage, $totalRows) : $totalRows; }
                else { $from = 0; $to = 0; }
                echo "Showing {$from}–{$to} of {$totalRows}";
                ?>
            </div>

            <?php if ($useLimit && $totalRows > $perPage): ?>
            <div style="display:flex; gap:6px;">
                <?php if ($page > 1): ?>
                    <form method="post"><input type="hidden" name="filter_submit" value="1"><input type="hidden" name="page" value="<?php echo $page-1;?>"><input type="hidden" name="name_search" value="<?php echo h($searchName); ?>"><input type="hidden" name="resourceid_search" value="<?php echo h($searchResourceId); ?>"><button type="submit" class="btn secondary btn-xs">Prev</button></form>
                <?php endif; ?>
                <?php if ($page < $totalPages): ?>
                    <form method="post"><input type="hidden" name="filter_submit" value="1"><input type="hidden" name="page" value="<?php echo $page+1;?>"><input type="hidden" name="name_search" value="<?php echo h($searchName); ?>"><input type="hidden" name="resourceid_search" value="<?php echo h($searchResourceId); ?>"><button type="submit" class="btn secondary btn-xs">Next</button></form>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

</div>

<style>
.flash-toast{position:fixed; right:24px; top:80px; z-index:9999; padding:10px 16px; border-radius:999px; font-size:13px; background:#16a34a; color:#fff; box-shadow:var(--shadow-soft); opacity:0; transform:translateY(-8px); pointer-events:none; transition:all .25s ease-out;}
.flash-toast.error{background:#ef4444;}
.flash-toast.show{opacity:1; transform:translateY(0);}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var forms = document.querySelectorAll('form[data-show-loader="1"]');
    forms.forEach(function (f) { f.addEventListener('submit', function () { document.body.classList.add('is-loading'); }); });

    var toast = document.getElementById('flash-toast');
    if (toast) { setTimeout(function(){ toast.classList.add('show'); },100); setTimeout(function(){ toast.classList.remove('show'); },4000); }

    // Filter sublocations when location changes
    var locationSel = document.getElementById('location_gid');
    var subSel = document.getElementById('sublocationid');
    if (locationSel && subSel) {
        function filterSublocations() {
            var loc = locationSel.value;
            Array.from(subSel.options).forEach(function(opt){
                if (!opt.getAttribute) return;
                var dataLoc = opt.getAttribute('data-location');
                if (opt.value === '') { opt.style.display = ''; return; } // always keep placeholder
                if (!dataLoc || dataLoc === '' || dataLoc === '0') {
                    // show sublocations that have no location mapping or show all if no location selected
                    opt.style.display = (loc === '') ? '' : 'none';
                } else {
                    opt.style.display = (loc === dataLoc) ? '' : 'none';
                }
            });
            // if currently selected sublocation is hidden, reset to empty
            if (subSel.selectedIndex >= 0 && subSel.options[subSel.selectedIndex].style.display === 'none') {
                subSel.value = '';
            }
        }
        locationSel.addEventListener('change', filterSublocations);
        // run once on load to apply when editing
        filterSublocations();
    }
});
</script>

<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
