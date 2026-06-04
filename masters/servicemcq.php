<?php
// masters/servicemcq.php - Service MCQ Master (rebuild)
// Complaint Type & Compliant Nature populated from masters:
//   jos_ierp_complainttype, jos_ierp_complaintmature
// Values saved as UPPERCASE text into complainttype and compliantnature columns.

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

function h($v){ return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
function set_flash($k,$m){ $_SESSION[$k]=$m; }
function get_flash($k){ if(!empty($_SESSION[$k])){ $m=$_SESSION[$k]; unset($_SESSION[$k]); return $m; } return ''; }
function redirect_clean(){ header('Location: servicemcq.php'); exit; }
function normalize_upper($s){ $s = preg_replace('/\s+/', ' ', trim($s ?? '')); return function_exists('mb_strtoupper') ? mb_strtoupper($s,'UTF-8') : strtoupper($s); }

/* ACL / menu meta */
$aclMeta = erp_get_menu_meta_and_acl($con);
$menuMetaTitle  = $aclMeta['title']  ?? 'Service MCQ Master';
$menuMetaRemark = $aclMeta['remark'] ?? '';
$canView  = $aclMeta['can_view']  ?? false;
$canAdd   = $aclMeta['can_add']   ?? false;
$canEdit  = $aclMeta['can_edit']  ?? false;
$canDelete= $aclMeta['can_delete']?? false;
$userObj  = current_user() ?? [];

if (!$canView) {
    $CONTENT = '<div class="card" style="margin:20px;padding:24px;">You do not have permission to view this page.</div>';
    require_once __DIR__ . '/../includes/ui_autoshell.php';
    exit;
}

/* Load master lists (create id->name maps so selects use id) */
$complaintTypes = [];
$complaintTypesMap = []; // id => name
if ($stmt = $con->prepare("SELECT id, name FROM jos_ierp_complainttype ORDER BY name ASC")) {
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $complaintTypes[] = $r;
        $complaintTypesMap[(int)$r['id']] = $r['name'];
    }
    $stmt->close();
}

$complaintNatures = [];
$complaintNaturesMap = []; // id => name
if ($stmt = $con->prepare("SELECT id, name FROM jos_ierp_complaintmature ORDER BY name ASC")) {
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $complaintNatures[] = $r;
        $complaintNaturesMap[(int)$r['id']] = $r['name'];
    }
    $stmt->close();
}

/* normalized master name lists for "Other" detection */
$masterTypeNames = array_map(function($x){ return normalize_upper($x); }, $complaintTypesMap);
$masterNatureNames = array_map(function($x){ return normalize_upper($x); }, $complaintNaturesMap);

/* State */
$mode = '';
$editId = 0;
$search = '';
$page = 1;
$perPage = 20;
$viewAll = false;
$editing = null;
$hasValidationError = false;
$errorMsgLocal = '';

/* POST handling */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // permission guards
    if (isset($_POST['servicemcq_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && !$canEdit) { set_flash('servicemcq_error','No permission to edit.'); redirect_clean(); }
        if ($id === 0 && !$canAdd)  { set_flash('servicemcq_error','No permission to add.'); redirect_clean(); }
    }
    if (isset($_POST['delete_id']) && !$canDelete) { set_flash('servicemcq_error','No permission to delete.'); redirect_clean(); }

    if (isset($_POST['cancel_servicemcq'])) redirect_clean();

    // Save
    if (isset($_POST['servicemcq_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        $dateVal = !empty($_POST['date']) ? date('Y-m-d', strtotime($_POST['date'])) : date('Y-m-d');
        $orderby = (int)($_POST['orderby'] ?? 0);

        // texts -> uppercase
        $engque = normalize_upper($_POST['engque'] ?? '');
        $marque = normalize_upper($_POST['marque'] ?? '');
        $atitle = normalize_upper($_POST['atitle'] ?? '');
        $btitle = normalize_upper($_POST['btitle'] ?? '');
        $ctitle = normalize_upper($_POST['ctitle'] ?? '');
        $dtitle = normalize_upper($_POST['dtitle'] ?? '');
        $answertype = normalize_upper($_POST['answertype'] ?? '');

        // complaint type select + other fallback
        $ctype_sel = $_POST['complainttype_select'] ?? '';
        $ctype_other = normalize_upper($_POST['complainttype_other'] ?? '');
        $complainttype = '';
        if ($ctype_sel === 'OTHER') {
            $complainttype = $ctype_other;
        } elseif ($ctype_sel !== '') {
            // numeric id expected
            $cid = (int)$ctype_sel;
            if (isset($complaintTypesMap[$cid])) $complainttype = normalize_upper($complaintTypesMap[$cid]);
            else $complainttype = normalize_upper($ctype_sel); // defensive fallback
        }

        // compliant nature select + other fallback
        $cnat_sel = $_POST['compliantnature_select'] ?? '';
        $cnat_other = normalize_upper($_POST['compliantnature_other'] ?? '');
        $compliantnature = '';
        if ($cnat_sel === 'OTHER') {
            $compliantnature = $cnat_other;
        } elseif ($cnat_sel !== '') {
            $nid = (int)$cnat_sel;
            if (isset($complaintNaturesMap[$nid])) $compliantnature = normalize_upper($complaintNaturesMap[$nid]);
            else $compliantnature = normalize_upper($cnat_sel);
        }

        // validation
        $errors = [];
        if ($engque === '') $errors[] = 'English MCQ is required.';
        if ($marque === '') $errors[] = 'Marathi MCQ is required.';
        if ($orderby <= 0) $errors[] = 'Order By must be > 0.';
        if ($complainttype === '') $errors[] = 'Complaint Type is required.';
        if ($compliantnature === '') $errors[] = 'Compliant Nature is required.';

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(' ', $errors);
            $mode = ($id>0) ? 'edit' : 'add';
            $editing = [
                'id'=>$id,'date'=>$dateVal,'orderby'=>$orderby,'engque'=>$engque,'marque'=>$marque,
                'atitle'=>$atitle,'btitle'=>$btitle,'ctitle'=>$ctitle,'dtitle'=>$dtitle,
                'answertype'=>$answertype,'complainttype'=>$complainttype,'compliantnature'=>$compliantnature,
                // when re-rendering form, we need original selects too:
                'complainttype_selected'=>$ctype_sel,
                'complainttype_other'=>$ctype_other,
                'compliantnature_selected'=>$cnat_sel,
                'compliantnature_other'=>$cnat_other
            ];
        } else {
            if ($id > 0) {
                $sql = "UPDATE jos_ierp_service_mcq SET `date`=?, `orderby`=?, `engque`=?, `marque`=?, `atitle`=?, `btitle`=?, `ctitle`=?, `dtitle`=?, `answertype`=?, `complainttype`=?, `compliantnature`=? WHERE id=?";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('sisssssssssi',$dateVal,$orderby,$engque,$marque,$atitle,$btitle,$ctitle,$dtitle,$answertype,$complainttype,$compliantnature,$id);
                $stmt->execute(); $stmt->close();
                set_flash('servicemcq_flash','Updated successfully.');
            } else {
                $sql = "INSERT INTO jos_ierp_service_mcq (`date`,`orderby`,`engque`,`marque`,`atitle`,`btitle`,`ctitle`,`dtitle`,`answertype`,`complainttype`,`compliantnature`) VALUES (?,?,?,?,?,?,?,?,?,?,?)";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('sisssssssss',$dateVal,$orderby,$engque,$marque,$atitle,$btitle,$ctitle,$dtitle,$answertype,$complainttype,$compliantnature);
                $stmt->execute(); $stmt->close();
                set_flash('servicemcq_flash','Added successfully.');
            }
            redirect_clean();
        }
    }

    // Delete
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId>0) {
            $stmt = $con->prepare("DELETE FROM jos_ierp_service_mcq WHERE id=?");
            $stmt->bind_param('i',$delId);
            $stmt->execute(); $stmt->close();
        }
        set_flash('servicemcq_flash','Deleted successfully.');
        redirect_clean();
    }

    // Mode controls
    if (isset($_POST['mode']) && !$hasValidationError) {
        $mp = $_POST['mode'];
        if ($mp === 'edit') { $mode='edit'; $editId=(int)($_POST['edit_id']??0); }
        elseif ($mp === 'add') $mode='add';
        else $mode='';
    }

    // Filters/pagination
    if (isset($_POST['filter_submit']) || isset($_POST['view_all']) || isset($_POST['page'])) {
        $search = trim($_POST['search_text'] ?? '');
        $page = isset($_POST['page']) ? max(1,(int)$_POST['page']) : 1;
        $viewAll = isset($_POST['view_all']);
    }
}

/* Load record when editing (and not coming from invalid submit) */
if ($mode==='edit' && $editId>0 && $editing===null) {
    $s = $con->prepare("SELECT * FROM jos_ierp_service_mcq WHERE id=?");
    $s->bind_param('i',$editId); $s->execute();
    $editing = $s->get_result()->fetch_assoc(); $s->close();
    if ($editing) {
        // keep stored names uppercase
        $editing['engque']=normalize_upper($editing['engque'] ?? '');
        $editing['marque']=normalize_upper($editing['marque'] ?? '');
        $editing['atitle']=normalize_upper($editing['atitle'] ?? '');
        $editing['btitle']=normalize_upper($editing['btitle'] ?? '');
        $editing['ctitle']=normalize_upper($editing['ctitle'] ?? '');
        $editing['dtitle']=normalize_upper($editing['dtitle'] ?? '');
        $editing['answertype']=normalize_upper($editing['answertype'] ?? '');
        $editing['complainttype']=normalize_upper($editing['complainttype'] ?? '');
        $editing['compliantnature']=normalize_upper($editing['compliantnature'] ?? '');
        $editing['date'] = !empty($editing['date']) ? date('Y-m-d',strtotime($editing['date'])) : date('Y-m-d');

        // determine which select should be selected: if stored complainttype matches a master name -> pick that id; else OTHER
        $storedType = $editing['complainttype'] ?? '';
        $foundTypeId = null;
        foreach ($complaintTypesMap as $k => $v) {
            if (normalize_upper($v) === normalize_upper($storedType)) { $foundTypeId = (int)$k; break; }
        }
        $editing['complainttype_selected'] = $foundTypeId ? $foundTypeId : ($storedType !== '' ? 'OTHER' : '');

        $editing['complainttype_other'] = ($editing['complainttype_selected'] === 'OTHER') ? $storedType : '';

        // same for compliant nature
        $storedNat = $editing['compliantnature'] ?? '';
        $foundNatId = null;
        foreach ($complaintNaturesMap as $k => $v) {
            if (normalize_upper($v) === normalize_upper($storedNat)) { $foundNatId = (int)$k; break; }
        }
        $editing['compliantnature_selected'] = $foundNatId ? $foundNatId : ($storedNat !== '' ? 'OTHER' : '');
        $editing['compliantnature_other'] = ($editing['compliantnature_selected'] === 'OTHER') ? $storedNat : '';
    }
}

/* Build list where clause */
$where = " WHERE 1 ";
$params = []; $types = '';
if ($search!=='') {
    $where .= " AND (UPPER(engque) LIKE CONCAT('%',UPPER(?),'%') OR UPPER(marque) LIKE CONCAT('%',UPPER(?),'%')) ";
    $params[] = $search; $params[] = $search; $types .= 'ss';
}

/* Count and pagination */
$orderBy = " ORDER BY orderby ASC, id ASC ";
$sqlCount = "SELECT COUNT(*) AS total FROM jos_ierp_service_mcq t $where";
$stmt = $con->prepare($sqlCount);
if (!empty($params)) $stmt->bind_param($types,...$params);
$stmt->execute(); $res = $stmt->get_result()->fetch_assoc(); $totalRows = (int)($res['total'] ?? 0); $stmt->close();
$useLimit = !$viewAll;
if ($viewAll) { $totalPages=1; $page=1; $offset=0; } else { $totalPages = max(1,(int)ceil($totalRows/$perPage)); if ($page>$totalPages) $page=$totalPages; $offset=($page-1)*$perPage; }

/* Fetch list */
$baseSql = "SELECT t.* FROM jos_ierp_service_mcq t $where $orderBy";
if ($useLimit) { $sqlList = $baseSql . " LIMIT ? OFFSET ?"; $typesList = $types . 'ii'; $paramsList = $params; $paramsList[] = $perPage; $paramsList[] = $offset; }
else { $sqlList = $baseSql; $typesList = $types; $paramsList = $params; }
$stmt = $con->prepare($sqlList);
if (!empty($paramsList)) $stmt->bind_param($typesList, ...$paramsList);
$stmt->execute(); $resList = $stmt->get_result();
$items = [];
while ($r = $resList->fetch_assoc()) {
    // stored value could be a name (uppercase) OR old numeric id. Normalize display:
    $r['engque']=normalize_upper($r['engque'] ?? '');
    $r['marque']=normalize_upper($r['marque'] ?? '');

    // complainttype may be numeric id saved previously (e.g. older data). If numeric and present in map, replace.
    $ct = $r['complainttype'] ?? '';
    if ($ct !== '' && ctype_digit((string)$ct)) {
        $ctid = (int)$ct;
        if (isset($complaintTypesMap[$ctid])) $r['complainttype'] = normalize_upper($complaintTypesMap[$ctid]);
        else $r['complainttype'] = normalize_upper($ct);
    } else {
        $r['complainttype'] = normalize_upper($ct);
    }

    $cn = $r['compliantnature'] ?? '';
    if ($cn !== '' && ctype_digit((string)$cn)) {
        $cnid = (int)$cn;
        if (isset($complaintNaturesMap[$cnid])) $r['compliantnature'] = normalize_upper($complaintNaturesMap[$cnid]);
        else $r['compliantnature'] = normalize_upper($cn);
    } else {
        $r['compliantnature'] = normalize_upper($cn);
    }

    $items[] = $r;
}
$stmt->close();

/* Render */
$flashMsg = get_flash('servicemcq_flash'); $errorMsg = get_flash('servicemcq_error'); if ($errorMsgLocal!=='') $errorMsg = $errorMsgLocal;
ob_start();
?>
<div class="master-wrap">
  <div class="headbar"><div><h1 class="page-title"><?php echo h($menuMetaTitle); ?></h1><div class="page-subtitle"><?php echo h($menuMetaRemark); ?></div></div></div>

  <?php if ($errorMsg): ?>
    <div class="alert danger"><?php echo h($errorMsg); ?></div>
  <?php elseif ($flashMsg): ?>
    <div class="alert success"><?php echo h($flashMsg); ?></div>
  <?php endif; ?>

  <?php if ($mode==='add' || $mode==='edit' || $hasValidationError):
      $row = $editing ?? ['id'=>0,'date'=>date('Y-m-d'),'orderby'=>1,'engque'=>'','marque'=>'','atitle'=>'','btitle'=>'','ctitle'=>'','dtitle'=>'','answertype'=>'','complainttype'=>'','compliantnature'=>'','complainttype_selected'=>'','complainttype_other'=>'','compliantnature_selected'=>'','compliantnature_other'=>''];
  ?>
    <div class="card" style="padding:20px;">
      <div style="display:flex;justify-content:space-between;align-items:center;">
        <h2><?php echo ($mode==='edit')? 'Edit Service MCQ' : 'Add Service MCQ'; ?></h2>
        <a href="servicemcq.php" class="btn secondary">← Back to List</a>
      </div>

      <form method="post" data-show-loader="1" style="margin-top:12px;">
        <input type="hidden" name="servicemcq_form" value="1">
        <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

       <div class="row">


         <div class="row">

  <!-- ROW 1 -->
  <div class="col-md-3 form-group">
    <label>Date *</label>
    <input type="text" name="date" id="mcq_date" class="inp" required
           value="<?php echo h(!empty($row['date']) ? date('d-m-Y', strtotime($row['date'])) : date('d-m-Y')); ?>">
  </div>

  <div class="col-md-3 form-group">
    <label>Complaint Type *</label>
    <select name="complainttype_select" id="complainttype_select" class="inp" required>
      <option value="">Select Complaint Type</option>
      <?php foreach($complaintTypes as $ct): ?>
        <option value="<?php echo (int)$ct['id']; ?>"
          <?php echo ((string)$row['complainttype_selected'] === (string)$ct['id'])?'selected':''; ?>>
          <?php echo h($ct['name']); ?>
        </option>
      <?php endforeach; ?>
      <option value="OTHER" <?php echo ($row['complainttype_selected']==='OTHER')?'selected':''; ?>>Other</option>
    </select>
  </div>

  <div class="col-md-3 form-group">
    <label>Complaint Nature *</label>
    <select name="compliantnature_select" id="compliantnature_select" class="inp" required>
      <option value="">Select Complaint Nature</option>
      <?php foreach($complaintNatures as $cn): ?>
        <option value="<?php echo (int)$cn['id']; ?>"
          <?php echo ((string)$row['compliantnature_selected'] === (string)$cn['id'])?'selected':''; ?>>
          <?php echo h($cn['name']); ?>
        </option>
      <?php endforeach; ?>
      <option value="OTHER" <?php echo ($row['compliantnature_selected']==='OTHER')?'selected':''; ?>>Other</option>
    </select>
  </div>

  <div class="col-md-3 form-group">
    <label>Order By *</label>
    <input type="number" name="orderby" class="inp" required min="1"
           value="<?php echo h($row['orderby']); ?>">
  </div>

  <!-- ROW 2 -->
  <div class="col-md-6 form-group">
    <label>English MCQ *</label>
    <textarea name="engque" rows="4" class="inp" required style="text-transform:uppercase;"><?php echo h($row['engque']); ?></textarea>
  </div>

  <div class="col-md-6 form-group">
    <label>Marathi MCQ *</label>
    <textarea name="marque" rows="4" class="inp" required style="text-transform:uppercase;"><?php echo h($row['marque']); ?></textarea>
  </div>

  <!-- ROW 3 -->
  <div class="col-md-3 form-group">
    <label>A ) Title</label>
    <input type="text" name="atitle" class="inp"
           value="<?php echo h($row['atitle']); ?>" placeholder="A Title">
  </div>

  <div class="col-md-3 form-group">
    <label>B ) Title</label>
    <input type="text" name="btitle" class="inp"
           value="<?php echo h($row['btitle']); ?>" placeholder="B Title">
  </div>

  <div class="col-md-3 form-group">
    <label>C ) Title</label>
    <input type="text" name="ctitle" class="inp"
           value="<?php echo h($row['ctitle']); ?>" placeholder="C Title">
  </div>

  <div class="col-md-3 form-group">
    <label>D ) Title</label>
    <input type="text" name="dtitle" class="inp"
           value="<?php echo h($row['dtitle']); ?>" placeholder="D Title">
  </div>

  <!-- ROW 4 -->
  <div class="col-md-3 form-group">
    <label>Answer Type *</label>
    <select name="answertype" class="inp" required>
      <option value="">Select Answer Type</option>
      <option value="YES/NO" <?php echo ($row['answertype']==='YES/NO')?'selected':''; ?>>YES / NO</option>
      <option value="MULTIPLE CHOICE" <?php echo ($row['answertype']==='MULTIPLE CHOICE')?'selected':''; ?>>MULTIPLE CHOICE</option>
      <option value="FILL-IN" <?php echo ($row['answertype']==='FILL-IN')?'selected':''; ?>>FILL IN</option>
    </select>
  </div>

</div>


        <div style="text-align:center; margin-top:18px;">
          <button class="btn success" type="submit">Save</button>
          <button type="submit" name="cancel_servicemcq" value="1" class="btn danger" style="margin-left:8px;">Cancel</button>
        </div>
      </form>
    </div>

  <?php else: ?>
    <!-- list & filters -->
    <div class="card" style="padding:18px; margin-bottom:12px;">
      <div style="display:flex; justify-content:space-between; align-items:center;">
        <div><strong>Search & Filters</strong></div>
        <?php if ($canAdd): ?>
          <form method="post"><input type="hidden" name="mode" value="add"><button class="btn primary">+ Add Service MCQ</button></form>
        <?php endif; ?>
      </div>

      <form method="post" style="margin-top:10px;">
        <input type="hidden" name="filter_submit" value="1">
        <div style="display:flex; gap:8px; align-items:flex-end;">
          <div><label>Search Question</label><input type="text" name="search_text" class="inp" value="<?php echo h($search); ?>"></div>
          <div><button class="btn primary">Search</button> <button class="btn secondary" name="view_all" value="1">View All</button></div>
        </div>
      </form>
    </div>

    <div class="card table-wrap" style="padding:12px;">
      <h3>Service MCQ List</h3>
      <table class="table" style="width:100%; border-collapse:collapse;">
        <thead>
          <tr><th>Sr</th><th>Date</th><th>Complaint Type</th><th>Compliant Nature</th><th>English MCQ</th><th>Marathi MCQ</th><th>Options</th><th>Order</th><th>Action</th></tr>
        </thead>
        <tbody>
          <?php if (empty($items)): ?>
            <tr><td colspan="9" style="text-align:center;">No records found.</td></tr>
          <?php else: $sr = $useLimit ? ($offset+1) : 1; foreach($items as $d): ?>
            <tr>
              <td><?php echo $sr++; ?></td>
              <td><?php echo !empty($d['date']) ? date('d-m-Y',strtotime($d['date'])) : ''; ?></td>
              <td><?php echo h($d['complainttype'] ?? ''); ?></td>
              <td><?php echo h($d['compliantnature'] ?? ''); ?></td>
              <td style="max-width:220px; white-space:normal;"><?php echo h($d['engque']); ?></td>
              <td style="max-width:220px; white-space:normal;"><?php echo h($d['marque']); ?></td>
              <td><?php $opt=[]; if(!empty($d['atitle'])) $opt[]='A. '.h($d['atitle']); if(!empty($d['btitle'])) $opt[]='B. '.h($d['btitle']); if(!empty($d['ctitle'])) $opt[]='C. '.h($d['ctitle']); if(!empty($d['dtitle'])) $opt[]='D. '.h($d['dtitle']); echo implode('<br>',$opt); ?></td>
              <td><?php echo h($d['orderby']); ?></td>
              <td>
                <?php if ($canEdit): ?><form method="post" style="display:inline;"><input type="hidden" name="mode" value="edit"><input type="hidden" name="edit_id" value="<?php echo (int)$d['id']; ?>"><button class="btn primary btn-xs">Edit</button></form><?php endif; ?>
                <?php if ($canDelete): ?><form method="post" onsubmit="return confirm('Delete?');" style="display:inline;"><input type="hidden" name="delete_id" value="<?php echo (int)$d['id']; ?>"><button class="btn danger btn-xs">Delete</button></form><?php endif; ?>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>

      <div style="display:flex; justify-content:space-between; align-items:center; margin-top:8px;">
        <div class="muted"> <?php $from = $useLimit ? ($offset+1) : ($totalRows>0?1:0); $to = $useLimit ? min($offset+$perPage,$totalRows) : $totalRows; echo "Showing {$from}–{$to} of {$totalRows}"; ?> </div>
        <div>
          <?php if ($useLimit && $totalRows > $perPage): if ($page>1): ?>
            <form method="post" style="display:inline;"><input type="hidden" name="filter_submit" value="1"><input type="hidden" name="page" value="<?php echo $page-1; ?>"><button class="btn secondary btn-xs">Prev</button></form>
          <?php endif; if ($page < $totalPages): ?>
            <form method="post" style="display:inline;"><input type="hidden" name="filter_submit" value="1"><input type="hidden" name="page" value="<?php echo $page+1; ?>"><button class="btn secondary btn-xs">Next</button></form>
          <?php endif; endif; ?>
        </div>
      </div>
    </div>
  <?php endif; ?>

</div>

<style>
/* minimal, non-invasive tweaks so your site CSS remains primary */
.flash-toast{
    position:fixed;
    right:24px;
    top:80px;
    z-index:9999;
    padding:10px 16px;
    border-radius:999px;
    font-size:13px;
    background:#16a34a;
    color:#fff;
    box-shadow:var(--shadow-soft);
    opacity:0;
    transform:translateY(-8px);
    pointer-events:none;
    transition:all .25s ease-out;
}

</style>
<link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function(){
  var selType = document.getElementById('complainttype_select');
  var wrapType = document.getElementById('complainttype_other_wrap');
  if (selType) selType.addEventListener('change', function(){ wrapType.style.display = (this.value==='OTHER') ? '' : 'none'; });

  var selNat = document.getElementById('compliantnature_select');
  var wrapNat = document.getElementById('compliantnature_other_wrap');
  if (selNat) selNat.addEventListener('change', function(){ wrapNat.style.display = (this.value==='OTHER') ? '' : 'none'; });

  var forms = document.querySelectorAll('form[data-show-loader="1"]');
  forms.forEach(function(f){ f.addEventListener('submit', function(){ document.body.classList.add('is-loading'); }); });
});


$(function () {
    $("#mcq_date").datepicker({
        dateFormat: "dd-mm-yy",   // dd mm yyyy
        changeMonth: true,
        changeYear: true,
        yearRange: "2000:2100",
        showButtonPanel: true
    });
});
</script>

<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
