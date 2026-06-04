<?php
// masters/podescription.php
// PO Terms & Description Master (single file, POST-only)
// - Main table: jos_crm_termsconditions (id, term, description, doc)
// - Term types table: jos_ierp_purchasterms_type (id, name)
// - Values saved UPPERCASE (normalize_name)
//
// Place alongside your other masters (same pattern as leadnature.php).
// Assumes $con is an open mysqli connection and helper erp_get_menu_meta_and_acl exists.

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* -----------------------
   Helpers
   ----------------------- */
function h($v) {
    return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
}
function set_flash($k, $m) { $_SESSION[$k] = $m; }
function get_flash($k) {
    if (!empty($_SESSION[$k])) { $m = $_SESSION[$k]; unset($_SESSION[$k]); return $m; }
    return '';
}
function redirect_clean_podescription() {
    header('Location: podescription.php');
    exit;
}
function normalize_name($name) {
    $name = preg_replace('/\s+/', ' ', trim($name ?? ''));
    if (function_exists('mb_strtoupper')) return mb_strtoupper($name, 'UTF-8');
    return strtoupper($name);
}

/* -----------------------
   ACL + Menu meta
   ----------------------- */
$aclMeta = erp_get_menu_meta_and_acl($con);

$menuMetaTitle  = $aclMeta['title']      ?? 'PO Terms & Description';
$menuMetaRemark = $aclMeta['remark']     ?? '';
$canView        = $aclMeta['can_view']   ?? false;
$canAdd         = $aclMeta['can_add']    ?? false;
$canEdit        = $aclMeta['can_edit']   ?? false;
$canDelete      = $aclMeta['can_delete'] ?? false;

$userObj       = current_user() ?? [];
$currentUserId = isset($userObj['id']) ? (int)$userObj['id'] : 0;

/* Access guard */
if (!$canView) {
    $pageTitle   = $menuMetaTitle;
    $systemTitle = 'ERP Console';
    $systemCode  = 'AGCM';
    $user        = $userObj;
    ob_start();
    ?>
    <div class="master-wrap">
        <div class="headbar">
            <div>
                <h1 class="page-title"><?php echo h($menuMetaTitle); ?></h1>
                <div class="page-subtitle"><?php echo h($menuMetaRemark); ?></div>
            </div>
        </div>
        <div class="card" style="margin-top:20px; padding:24px; border-radius:16px; background:#fff;">
            <div class="alert danger">You do not have permission to view this page.</div>
        </div>
    </div>
    <?php
    $CONTENT = ob_get_clean();
    require_once __DIR__ . '/../includes/ui_autoshell.php';
    exit;
}

/* -----------------------
   State
   ----------------------- */
$mode = '';            // '', 'add', 'edit'
$editId = 0;

$searchTermName = '';
$page = 1;
$perPage = 20;
$viewAll = false;

$editing = null;
$hasValidationError = false;
$errorMsgLocal = '';

/* -----------------------
   POST handling
   ----------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Permission guards for save
    if (isset($_POST['podesc_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && !$canEdit) {
            set_flash('podesc_error', 'You do not have permission to edit PO descriptions.');
            redirect_clean_podescription();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('podesc_error', 'You do not have permission to add PO descriptions.');
            redirect_clean_podescription();
        }
    }

    // Delete permission guard
    if (isset($_POST['delete_id']) && !$canDelete) {
        set_flash('podesc_error', 'You do not have permission to delete PO descriptions.');
        redirect_clean_podescription();
    }

    // Cancel
    if (isset($_POST['cancel_podesc'])) {
        redirect_clean_podescription();
    }

    // Save (add / edit)
    if (isset($_POST['podesc_form'])) {
        $id = (int)($_POST['id'] ?? 0);

        // term_id must be chosen from dropdown
        $term_id = isset($_POST['term_id']) ? (int)$_POST['term_id'] : 0;

        // description -> normalized (UPPERCASE)
        $description_raw = $_POST['description'] ?? '';
        $description = normalize_name($description_raw);

        $errors = [];
        if ($term_id <= 0) {
            $errors[] = 'Please select a Term Type from the list.';
        }
        if ($description === '') {
            $errors[] = 'Description is required.';
        }

        // Validate term_id exists (only if no earlier errors)
        if (empty($errors)) {
            $chk = $con->prepare("SELECT id FROM jos_ierp_purchasterms_type WHERE id = ?");
            $chk->bind_param('i', $term_id);
            $chk->execute();
            $reschk = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$reschk) {
                $errors[] = 'Selected Term Type not found.';
            }
        }

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(' ', $errors);
            $mode = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id' => $id,
                'term' => $term_id,
                'description' => $description
            ];
        } else {
            if ($id > 0) {
                $stmt = $con->prepare("UPDATE jos_crm_termsconditions SET term = ?, description = ? WHERE id = ?");
                $stmt->bind_param('isi', $term_id, $description, $id);
                $stmt->execute();
                $stmt->close();
                set_flash('podesc_flash', 'PO Term updated successfully.');
            } else {
                $stmt = $con->prepare("INSERT INTO jos_crm_termsconditions (term, description, doc) VALUES (?, ?, 0)");
                $stmt->bind_param('is', $term_id, $description);
                $stmt->execute();
                $stmt->close();
                set_flash('podesc_flash', 'PO Term added successfully.');
            }
            redirect_clean_podescription();
        }
    }

    // Delete
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM jos_crm_termsconditions WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('podesc_flash', 'PO Term deleted.');
        redirect_clean_podescription();
    }

    // Modes (add/edit)
    if (isset($_POST['mode']) && !$hasValidationError) {
        $modePost = $_POST['mode'];
        if ($modePost === 'edit') {
            $mode = 'edit';
            $editId = (int)($_POST['edit_id'] ?? 0);
        } elseif ($modePost === 'add') {
            $mode = 'add';
        } else {
            $mode = '';
        }
    }

    // Filters / pagination / view all
    if (isset($_POST['filter_submit']) || isset($_POST['view_all']) || isset($_POST['page'])) {
        $searchTermName = trim($_POST['term_search'] ?? '');
        $page = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll = isset($_POST['view_all']);
    }
}

/* -----------------------
   If editing: load record
   ----------------------- */
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM jos_crm_termsconditions WHERE id = ?");
    $se->bind_param('i', $editId);
    $se->execute();
    $editing = $se->get_result()->fetch_assoc();
    $se->close();
    if ($editing) {
        $editing['description'] = normalize_name($editing['description'] ?? '');
    }
}

/* -----------------------
   Build where clause for list (search by term or description)
   ----------------------- */
$where = " WHERE 1 ";
$params = [];
$types = '';

if ($searchTermName !== '') {
    // search by description or term name (term types table alias ts)
    $where .= " AND (t.description LIKE CONCAT('%', ?, '%') OR ts.name LIKE CONCAT('%', ?, '%')) ";
    $params[] = $searchTermName;
    $params[] = $searchTermName;
    $types .= 'ss';
}

/* -----------------------
   Count rows
   ----------------------- */
$orderBy = " ORDER BY t.id ASC ";

$sqlCount = "SELECT COUNT(*) AS total
FROM jos_crm_termsconditions t
LEFT JOIN jos_ierp_purchasterms_type ts ON ts.id = t.term
$where";

$stmtCount = $con->prepare($sqlCount);
if (!empty($params)) {
    $stmtCount->bind_param($types, ...$params);
}
$stmtCount->execute();
$resCount = $stmtCount->get_result()->fetch_assoc();
$totalRows = (int)($resCount['total'] ?? 0);
$stmtCount->close();

/* -----------------------
   Pagination
   ----------------------- */
$useLimit = !$viewAll;

if ($viewAll) {
    $totalPages = 1;
    $page = 1;
    $offset = 0;
} else {
    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    if ($page > $totalPages) $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

/* -----------------------
   Fetch list
   ----------------------- */
$baseListSql = "SELECT t.*, COALESCE(ts.name, '') AS term_name
FROM jos_crm_termsconditions t
LEFT JOIN jos_ierp_purchasterms_type ts ON ts.id = t.term
$where
$orderBy";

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
    $row['description'] = normalize_name($row['description'] ?? '');
    $row['term_name'] = normalize_name($row['term_name'] ?? '');
    $items[] = $row;
}
$stmtList->close();

/* -----------------------
   Load term types for select
   ----------------------- */
$termTypes = [];
$rt = $con->query("SELECT id, name FROM jos_ierp_purchasterms_type ORDER BY name ASC");
if ($rt) {
    while ($r = $rt->fetch_assoc()) {
        $r['name'] = normalize_name($r['name'] ?? '');
        $termTypes[] = $r;
    }
    $rt->close();
}

/* -----------------------
   Render
   ----------------------- */
$user        = $userObj;
$pageTitle   = $menuMetaTitle;
$systemTitle = 'ERP Console';
$systemCode  = 'AGCM';

$userName    = $user['name'] ?? 'User';
$userLoginId = $user['login_id'] ?? ($user['email'] ?? ($user['mobile_no'] ?? ''));

$flashMsg = get_flash('podesc_flash');
$errorMsg = get_flash('podesc_error');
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

    <!-- ADD / EDIT FORM -->
    <?php if ($mode === 'add' || $mode === 'edit' || $hasValidationError): ?>
        <?php $row = $editing ?? ['id' => 0, 'term' => 0, 'description' => '']; ?>
        <div class="card" style="padding:24px 28px; margin:16px 0; background:#fff; border-radius:16px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2 class="card-title" style="margin:0;"><?php echo ($mode === 'edit') ? 'Edit PO Term' : 'Add PO Term'; ?></h2>
                <form method="post" style="margin:0;"><button type="submit" class="btn secondary" style="background:#e5f0ff;">← Back to List</button></form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1" style="width:100%;">
                <input type="hidden" name="podesc_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div style="display:grid; grid-template-columns:1fr; gap:12px;">
                    <div class="field">
                        <label>Term Type<span class="req">*</span></label>

                        <select name="term_id" class="inp" required>
                            <option value="">-- Select Term Type --</option>
                            <?php foreach ($termTypes as $tt): ?>
                                <option value="<?php echo (int)$tt['id']; ?>" <?php echo ((int)$tt['id'] === (int)$row['term']) ? 'selected' : ''; ?>>
                                    <?php echo h($tt['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <?php if (empty($termTypes)): ?>
                            <small class="muted">No Term Types found — add them via Purchase Terms Type master.</small>
                        <?php endif; ?>
                    </div>

                    <div class="field">
                        <label>Description<span class="req">*</span></label>
                        <textarea name="description" class="inp" rows="5" required style="width:100%; text-transform:uppercase;"><?php echo h($row['description']); ?></textarea>
                        <small class="muted">Will be stored in UPPERCASE.</small>
                    </div>
                </div>

                <div class="form-actions" style="text-align:center; margin-top:20px;">
                    <button type="submit" class="btn success" style="min-width:140px;">Save</button>
                    <button type="submit" name="cancel_podesc" value="1" formnovalidate class="btn secondary" style="margin-left:8px;">Cancel</button>
                </div>
            </form>
        </div>
    <?php else: ?>

    <!-- FILTERS -->
        <div class="card" style="margin:16px 0; padding:18px 20px; border-radius:16px; background:#fff;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                <div class="card-title" style="font-weight:600;">Search &amp; Filters</div>
                <?php if ($canAdd): ?>
                <form method="post" style="margin:0;">
                    <input type="hidden" name="mode" value="add">
                    <button type="submit" class="btn primary">+ Add PO Term</button>
                </form>
                <?php endif; ?>
            </div>

            <form method="post" class="filters-row" autocomplete="off">
                <input type="hidden" name="filter_submit" value="1">
                <input type="hidden" name="page" value="1">
                <div style="display:flex; gap:12px; align-items:end;">
                    <div class="field">
                        <label>Search</label>
                        <input type="text" name="term_search" class="inp" placeholder="Search by term or description" value="<?php echo h($searchTermName); ?>">
                    </div>

                    <div class="field field-actions">
                        <button type="submit" class="btn primary">Search</button>
                        <button type="submit" class="btn secondary" name="view_all" value="1" style="margin-left:4px; background:#e5f0ff;">View All</button>
                    </div>
                </div>
            </form>
        </div>

        <!-- LIST -->
        <div class="card table-wrap" style="border-radius:16px;">
            <div class="card-title-row">
                <h2 class="card-title">PO Terms & Description List</h2>
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th>SR No</th>
                        <th>Po Terms &amp; Conditions Type</th>
                        <th>Description</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($items)): ?>
                    <tr><td colspan="4" style="text-align:center;">No records found.</td></tr>
                <?php else: $sr = $useLimit ? ($offset + 1) : 1; foreach ($items as $d): ?>
                    <tr>
                        <td><?php echo $sr++; ?></td>
                        <td><?php echo h($d['term_name']); ?></td>
                        <td><?php echo h($d['description']); ?></td>
                        <td style="text-align:right; white-space:nowrap;">
                            <?php if ($canEdit): ?>
                            <form method="post" style="display:inline; margin-left:4px;">
                                <input type="hidden" name="mode" value="edit">
                                <input type="hidden" name="edit_id" value="<?php echo (int)$d['id']; ?>">
                                <button type="submit" class="btn primary btn-xs">Edit</button>
                            </form>
                            <?php endif; ?>
                            <?php if ($canDelete): ?>
                            <form method="post" style="display:inline; margin-left:4px;" onsubmit="return confirm('Delete this PO term?');">
                                <input type="hidden" name="delete_id" value="<?php echo (int)$d['id']; ?>">
                                <button type="submit" class="btn danger btn-xs">Delete</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>

            <!-- Pagination / Info -->
            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:8px;">
                <div class="text-muted" style="font-size:13px;">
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
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page - 1; ?>">
                            <input type="hidden" name="term_search" value="<?php echo h($searchTermName); ?>">
                            <button type="submit" class="btn secondary btn-xs" style="background:#e5f0ff;">Prev</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($page < $totalPages): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                            <input type="hidden" name="term_search" value="<?php echo h($searchTermName); ?>">
                            <button type="submit" class="btn secondary btn-xs" style="background:#e5f0ff;">Next</button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

    <?php endif; ?>

</div>

<style>
.flash-toast{
    position:fixed; right:24px; top:80px; z-index:9999; padding:10px 16px; border-radius:999px; font-size:13px; background:#16a34a; color:#fff;
    box-shadow:var(--shadow-soft); opacity:0; transform:translateY(-8px); pointer-events:none; transition:all .25s ease-out;
}
.flash-toast.error{ background:#ef4444; }
.flash-toast.show{ opacity:1; transform:translateY(0); }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var forms = document.querySelectorAll('form[data-show-loader="1"]');
    forms.forEach(function (f) { f.addEventListener('submit', function () { document.body.classList.add('is-loading'); }); });

    var toast = document.getElementById('flash-toast');
    if (toast) { setTimeout(function () { toast.classList.add('show'); }, 100); setTimeout(function () { toast.classList.remove('show'); }, 4000); }
});
</script>

<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
