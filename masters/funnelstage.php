<?php
// masters/funnelstage.php – Funnel Stage Master (single page, clean URL, POST-only)
// Implements Add / Edit / Delete with Lead Status dropdown showing TEXT values (no IDs).
// Stores leadstatus as UPPERCASE TEXT in jos_crm_funnel.leadstatus.

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* -------------------------------------------------------------
 * Local helpers
 * -----------------------------------------------------------*/
function h($v) {
    return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
}

function set_flash($key, $msg) {
    $_SESSION[$key] = $msg;
}

function get_flash($key) {
    if (!empty($_SESSION[$key])) {
        $m = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $m;
    }
    return '';
}

function redirect_clean_funnel() {
    header('Location: funnelstage.php');
    exit;
}

function normalize_name($name) {
    $name = preg_replace('/\s+/', ' ', trim($name ?? ''));
    if (function_exists('mb_strtoupper')) {
        return mb_strtoupper($name, 'UTF-8');
    }
    return strtoupper($name);
}

/* -------------------------------------------------------------
 * MENU META + ACL (common helper)
 * -----------------------------------------------------------*/
$aclMeta = erp_get_menu_meta_and_acl($con);

$menuMetaTitle  = $aclMeta['title']      ?? 'Funnel Stage';
$menuMetaRemark = $aclMeta['remark']     ?? '';

$canView        = $aclMeta['can_view']   ?? false;
$canAdd         = $aclMeta['can_add']    ?? false;
$canEdit        = $aclMeta['can_edit']   ?? false;
$canDelete      = $aclMeta['can_delete'] ?? false;

$userObj       = current_user() ?? [];
$currentUserId = isset($userObj['id']) ? (int)$userObj['id'] : 0;

/* -------------------------------------------------------------
 * ACCESS CHECK
 * -----------------------------------------------------------*/
if (!$canView) {
    $pageTitle   = $menuMetaTitle;
    $systemTitle = 'ERP Console';
    $systemCode  = 'AGCM';

    $user        = $userObj;
    $userName    = $user['name'] ?? 'User';
    $userLoginId = $user['login_id'] ?? ($user['email'] ?? ($user['mobile_no'] ?? ''));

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
            <div class="alert danger">
                You do not have permission to view this page.
            </div>
        </div>
    </div>
    <?php
    $CONTENT = ob_get_clean();
    require_once __DIR__ . '/../includes/ui_autoshell.php';
    exit;
}

/* -------------------------------------------------------------
 * STATE
 * -----------------------------------------------------------*/
$mode        = '';   // '', 'add', 'edit'
$editId      = 0;

$searchName    = '';
$searchLeadstatusId = '';   // id selected in filter UI (string)
$searchLeadstatusName = ''; // mapped name used in WHERE clause
$page        = 1;
$perPage     = 20;
$viewAll     = false;

$editing            = null;
$hasValidationError = false;
$errorMsgLocal      = '';

$table = 'jos_crm_funnel';

/* -------------------------------------------------------------
 * Lead Status list - load from jos_crm_mleadstatus (id => NAME)
 * We will show names in UI, use id as select value, and store
 * the UPPERCASE name in jos_crm_funnel.leadstatus on save.
 * -----------------------------------------------------------*/
$leadStatusListById = [];   // id => NAME (normalized)
$leadStatusListNames = [];  // list of names

// Load master; table name as requested: jos_crm_mleadstatus
if ($res = $con->query("SELECT id, name FROM jos_crm_mleadstatus ORDER BY name ASC")) {
    while ($r = $res->fetch_assoc()) {
        $id = (string)$r['id'];
        $nm = normalize_name($r['name']);
        $leadStatusListById[$id] = $nm;
        $leadStatusListNames[] = $nm;
    }
    $res->free();
}

/* -------------------------------------------------------------
 * POST handling (save / delete / mode / filters)
 * -----------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Permission guards
    if (isset($_POST['funnel_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && !$canEdit) {
            set_flash('funnel_error', 'You do not have permission to edit funnel stages.');
            redirect_clean_funnel();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('funnel_error', 'You do not have permission to add funnel stages.');
            redirect_clean_funnel();
        }
    }

    if (isset($_POST['delete_id']) && !$canDelete) {
        set_flash('funnel_error', 'You do not have permission to delete funnel stages.');
        redirect_clean_funnel();
    }

    // Cancel from add/edit
    if (isset($_POST['cancel_funnel'])) {
        redirect_clean_funnel();
    }

    // Save (add / edit)
    if (isset($_POST['funnel_form'])) {
        $id          = (int)($_POST['id'] ?? 0);

        // Accept leadstatus as either an id (from dropdown) or a textual name (for backwards compat)
        $leadstatusRaw = trim($_POST['leadstatus'] ?? '');

        $selectedLeadStatusName = '';
        if ($leadstatusRaw !== '' && ctype_digit((string)$leadstatusRaw) && isset($leadStatusListById[(string)$leadstatusRaw])) {
            // value is an id from master -> map to name
            $selectedLeadStatusName = $leadStatusListById[(string)$leadstatusRaw];
        } else {
            // maybe text was passed (legacy) -> normalize and validate against master list
            $selectedLeadStatusName = normalize_name($leadstatusRaw);
            if ($selectedLeadStatusName !== '' && !in_array($selectedLeadStatusName, $leadStatusListNames, true)) {
                // invalid textual status
                $selectedLeadStatusName = '';
            }
        }

        $leadstatus  = $selectedLeadStatusName; // final textual name (UPPERCASE)
        $nameRaw     = $_POST['name'] ?? '';
        $name        = normalize_name($nameRaw);
        $funnelnoRaw = $_POST['funnelno'] ?? '';
        $funnelno    = (int)$funnelnoRaw;

        // Validation
        $errors = [];
        if ($leadstatus === '') {
            $errors[] = 'Lead Status is required.';
        }
        if ($name === '') {
            $errors[] = 'Funnel Stage Name is required.';
        }
        if (mb_strlen($name) > 255) {
            $errors[] = 'Funnel Stage Name cannot exceed 255 characters.';
        }
        if ($funnelno <= 0) {
            $errors[] = 'Funnel Stage No must be a positive number.';
        }

        // Duplicate check:
        // Duplicate = same leadstatus + same funnelno OR same normalized name for same leadstatus.
        if (empty($errors)) {
            if ($id > 0) {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM {$table} WHERE ( (UPPER(TRIM(leadstatus)) = UPPER(TRIM(?)) AND funnelno = ?) OR (UPPER(TRIM(name)) = UPPER(TRIM(?)) AND UPPER(TRIM(leadstatus)) = UPPER(TRIM(?))) ) AND id <> ?";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('sissi', $leadstatus, $funnelno, $name, $leadstatus, $id);
            } else {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM {$table} WHERE ( (UPPER(TRIM(leadstatus)) = UPPER(TRIM(?)) AND funnelno = ?) OR (UPPER(TRIM(name)) = UPPER(TRIM(?)) AND UPPER(TRIM(leadstatus)) = UPPER(TRIM(?))) )";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('siss', $leadstatus, $funnelno, $name, $leadstatus);
            }
            $stmtDup->execute();
            $resDup = $stmtDup->get_result()->fetch_assoc();
            $stmtDup->close();

            if (!empty($resDup['cnt']) && (int)$resDup['cnt'] > 0) {
                $errors[] = 'A funnel stage with this Lead Status and Stage No (or identical name) already exists.';
            }
        }

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(' ', $errors);
            $mode = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id' => $id,
                'leadstatus' => $leadstatus,
                'name' => $name,
                'funnelno' => $funnelno,
            ];
        } else {
            if ($id > 0) {
                $sql = "UPDATE {$table} SET leadstatus = ?, name = ?, funnelno = ? WHERE id = ?";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('ssii', $leadstatus, $name, $funnelno, $id);
                $stmt->execute();
                $stmt->close();
                set_flash('funnel_flash', 'Funnel Stage updated successfully.');
            } else {
                $sql = "INSERT INTO {$table} (leadstatus, name, funnelno) VALUES (?, ?, ?)";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('ssi', $leadstatus, $name, $funnelno);
                $stmt->execute();
                $stmt->close();
                set_flash('funnel_flash', 'Funnel Stage added successfully.');
            }
            redirect_clean_funnel();
        }
    }

    // Delete
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM {$table} WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('funnel_flash', 'Funnel Stage deleted successfully.');
        redirect_clean_funnel();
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
        $searchName = trim($_POST['name_search'] ?? '');
        $searchLeadstatusId = trim($_POST['leadstatus_search'] ?? '');

        // normalize filter selected value:
        $searchLeadstatusName = '';
        if ($searchLeadstatusId !== '') {
            if (ctype_digit($searchLeadstatusId) && isset($leadStatusListById[$searchLeadstatusId])) {
                $searchLeadstatusName = $leadStatusListById[$searchLeadstatusId];
            } else {
                // maybe provided as text - normalize and check
                $tmp = normalize_name($searchLeadstatusId);
                if (in_array($tmp, $leadStatusListNames, true)) {
                    $searchLeadstatusName = $tmp;
                    // try to find id for UI selection (best-effort)
                    foreach ($leadStatusListById as $lid => $lname) {
                        if ($lname === $tmp) { $searchLeadstatusId = $lid; break; }
                    }
                } else {
                    // invalid -> clear
                    $searchLeadstatusId = '';
                    $searchLeadstatusName = '';
                }
            }
        }

        $page = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll = isset($_POST['view_all']);
    }
}

/* -------------------------------------------------------------
 * If editing: load record (when mode=edit and not from validation)
 * -----------------------------------------------------------*/
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM {$table} WHERE id = ?");
    $se->bind_param('i', $editId);
    $se->execute();
    $editing = $se->get_result()->fetch_assoc();
    $se->close();

    if ($editing) {
        $editing['leadstatus'] = normalize_name($editing['leadstatus'] ?? '');
        $editing['name']       = normalize_name($editing['name'] ?? '');
        $editing['funnelno']   = (int)$editing['funnelno'];
    }
}

/* -------------------------------------------------------------
 * Build where clause for list (search by name / leadstatus)
 * -----------------------------------------------------------*/
$where = " WHERE 1 ";
$params = [];
$types = '';

if ($searchName !== '') {
    $where .= " AND t.name LIKE CONCAT('%', ?, '%') ";
    $params[] = $searchName;
    $types .= 's';
}

if ($searchLeadstatusName !== '') {
    // funnel.leadstatus stores textual name in this implementation
    $where .= " AND UPPER(TRIM(t.leadstatus)) = UPPER(TRIM(?)) ";
    $params[] = $searchLeadstatusName;
    $types .= 's';
}

/* -------------------------------------------------------------
 * Sort & Count
 * -----------------------------------------------------------*/
$orderBy = " ORDER BY t.leadstatus ASC, t.funnelno ASC, t.id ASC ";

$sqlCount = "SELECT COUNT(*) AS total FROM {$table} t $where";
$stmtCount = $con->prepare($sqlCount);
if (!empty($params)) {
    // bind dynamically
    $stmtCount->bind_param($types, ...$params);
}
$stmtCount->execute();
$resCount = $stmtCount->get_result()->fetch_assoc();
$totalRows = (int)($resCount['total'] ?? 0);
$stmtCount->close();

/* -------------------------------------------------------------
 * Pagination
 * -----------------------------------------------------------*/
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

/* -------------------------------------------------------------
 * Fetch list
 * -----------------------------------------------------------*/
$baseListSql = "SELECT t.* FROM {$table} t $where $orderBy";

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

$funnels = [];
while ($row = $resList->fetch_assoc()) {
    // leadstatus in DB might be stored as name or id. Normalize to name for display.
    $lsRaw = $row['leadstatus'] ?? '';
    if (ctype_digit((string)$lsRaw) && isset($leadStatusListById[(string)$lsRaw])) {
        $row['leadstatus'] = $leadStatusListById[(string)$lsRaw];
    } else {
        $row['leadstatus'] = normalize_name($lsRaw);
    }

    $row['name'] = normalize_name($row['name'] ?? '');
    $row['funnelno'] = (int)$row['funnelno'];
    $funnels[] = $row;
}
$stmtList->close();

/* -------------------------------------------------------------
 * Shell vars and render
 * -----------------------------------------------------------*/
$user        = $userObj;
$pageTitle   = $menuMetaTitle;
$systemTitle = 'ERP Console';
$systemCode  = 'AGCM';

$userName    = $user['name'] ?? 'User';
$userLoginId = $user['login_id'] ?? ($user['email'] ?? ($user['mobile_no'] ?? ''));

$flashMsg = get_flash('funnel_flash');
$errorMsg = get_flash('funnel_error');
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
        <div class="alert danger" id="flash-band">
            <?php echo h($errorMsg); ?>
        </div>
        <div class="flash-toast error" id="flash-toast">
            <?php echo h($errorMsg); ?>
        </div>
    <?php elseif ($flashMsg): ?>
        <div class="alert success" id="flash-band">
            <?php echo h($flashMsg); ?>
        </div>
        <div class="flash-toast" id="flash-toast">
            <?php echo h($flashMsg); ?>
        </div>
    <?php endif; ?>

    <!-- ADD / EDIT FORM -->
    <?php if ($mode === 'add' || $mode === 'edit' || $hasValidationError): ?>
        <?php
        $row = $editing ?? ['id' => 0, 'leadstatus' => '', 'name' => '', 'funnelno' => ''];
        ?>
        <div class="card" style="padding:24px 28px; margin:16px 0; background:#ffffff; border-radius:16px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2 class="card-title" style="margin:0;">
                    <?php echo ($mode === 'edit') ? 'Edit Funnel Stage' : 'Add Funnel Stage'; ?>
                </h2>

                <form method="post" style="margin:0;">
                    <button type="submit" class="btn secondary" style="background:#e5f0ff; color:#1f2933;">
                        ← Back to List
                    </button>
                </form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1" style="width:100%;">
                <input type="hidden" name="funnel_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                    <div class="field">
                        <label>Lead Status <span class="req">*</span></label>
                        <select name="leadstatus" class="inp" required style="width:100%; text-transform:uppercase;">
                            <option value="">Select Lead Status</option>
                            <?php
                            // determine current id for selection (handles if row['leadstatus'] contains id or name)
                            $currLS = $row['leadstatus'] ?? '';
                            $currId = '';
                            if (ctype_digit((string)$currLS) && isset($leadStatusListById[(string)$currLS])) {
                                $currId = (string)$currLS;
                            } else {
                                // try to find id by matching name
                                foreach ($leadStatusListById as $lid => $lname) {
                                    if ($lname === normalize_name($currLS)) { $currId = $lid; break; }
                                }
                            }

                            foreach ($leadStatusListById as $id => $name) {
                                $selected = ($currId === (string)$id) ? 'selected' : '';
                                echo "<option value=\"".h($id)."\" {$selected}>".h($name)."</option>";
                            }
                            ?>
                        </select>
                        <small class="muted">Will be stored in UPPERCASE.</small>
                    </div>

                    <div class="field">
                        <label>Funnel Stage No <span class="req">*</span></label>
                        <input type="number" name="funnelno" class="inp" min="1" required value="<?php echo h($row['funnelno']); ?>">
                        <small class="muted">Positive integer. Used to order stages.</small>
                    </div>

                    <div class="field" style="grid-column:1 / -1;">
                        <label>Funnel Stage Name <span class="req">*</span></label>
                        <input type="text" name="name" class="inp" maxlength="255" style="width:100%; text-transform:uppercase;"
                               required value="<?php echo h($row['name']); ?>">
                        <small class="muted">Max 255 characters. Will be stored in UPPERCASE.</small>
                    </div>
                </div>

                <div class="form-actions" style="text-align:center; margin-top:20px;">
                    <button type="submit" class="btn success" style="min-width:140px;">Save</button>
                    <button type="submit" name="cancel_funnel" value="1" formnovalidate
                            class="btn secondary" style="background:#ef4444; color:#fff; margin-left:8px;">Cancel</button>
                </div>
            </form>
        </div>
    <?php else: ?>

    <!-- FILTERS -->
        <div class="card" style="margin:16px 0; padding:18px 20px; border-radius:16px; background:#ffffff; box-shadow:var(--shadow-soft);">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                <div class="card-title" style="font-weight:600;">Search &amp; Filters</div>

                <?php if ($canAdd): ?>
                <form method="post" style="margin:0;">
                    <input type="hidden" name="mode" value="add">
                    <button type="submit" class="btn primary">+ Add Funnel Stage</button>
                </form>
                <?php endif; ?>
            </div>

            <form method="post" class="filters-row" autocomplete="off">
                <input type="hidden" name="filter_submit" value="1">
                <input type="hidden" name="page" value="1">

                <div style="display:flex; gap:12px; align-items:end;">
                    <div class="field">
                        <label>Lead Status</label>
                        <select name="leadstatus_search" class="inp">
                            <option value="">-- All --</option>
                            <?php foreach ($leadStatusListById as $id => $lsname): ?>
                                <option value="<?php echo h($id); ?>" <?php echo ($searchLeadstatusId === (string)$id) ? 'selected' : ''; ?>>
                                    <?php echo h($lsname); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>Funnel Stage</label>
                        <input type="text" name="name_search" class="inp" placeholder="Search by name" value="<?php echo h($searchName); ?>">
                    </div>

                     <div class="field field-actions">
                        <button type="submit" class="btn primary">Search</button>
                        <button type="submit" class="btn secondary" name="view_all" value="1"
                                style="margin-left:4px; background:#e5f0ff; color:#1f2933;">View All</button>
                    </div>
                </div>
            </form>
        </div>

        <!-- LIST -->
        <div class="card table-wrap" style="border-radius:16px;">
            <div class="card-title-row">
                <h2 class="card-title">Funnel Stage List</h2>
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th>SR No</th>
                        <th>Lead Status</th>
                        <th>Funnel Stage No.</th>
                        <th>Funnel Stage Name</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($funnels)): ?>
                    <tr>
                        <td colspan="5" style="text-align:center;">No records found.</td>
                    </tr>
                <?php else: ?>
                    <?php $sr = $useLimit ? ($offset + 1) : 1; foreach ($funnels as $d): ?>
                        <tr>
                            <td><?php echo $sr++; ?></td>
                            <td><?php echo h($d['leadstatus']); ?></td>
                            <td><?php echo h($d['funnelno']); ?></td>
                            <td><?php echo h($d['name']); ?></td>
                            <td style="text-align:right; white-space:nowrap;">
                                <?php if ($canEdit): ?>
                                <form method="post" style="display:inline; margin-left:4px;">
                                    <input type="hidden" name="mode" value="edit">
                                    <input type="hidden" name="edit_id" value="<?php echo (int)$d['id']; ?>">
                                    <button type="submit" class="btn primary btn-xs">Edit</button>
                                </form>
                                <?php endif; ?>

                                <?php if ($canDelete): ?>
                                <form method="post" style="display:inline; margin-left:4px;"
                                      onsubmit="return confirm('Delete this funnel stage?');">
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

            <!-- Pagination / Info -->
            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:8px;">
                <div class="text-muted" style="font-size:13px;">
                    <?php
                    if ($totalRows > 0) {
                        $from = $useLimit ? ($offset + 1) : 1;
                        $to   = $useLimit ? min($offset + $perPage, $totalRows) : $totalRows;
                    } else {
                        $from = 0;
                        $to   = 0;
                    }
                    echo "Showing {$from}–{$to} of {$totalRows}";
                    ?>
                </div>

                <?php if ($useLimit && $totalRows > $perPage): ?>
                <div style="display:flex; gap:6px;">

                    <?php if ($page > 1): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page - 1; ?>">
                            <input type="hidden" name="name_search" value="<?php echo h($searchName); ?>">
                            <input type="hidden" name="leadstatus_search" value="<?php echo h($searchLeadstatusId); ?>">
                            <button type="submit" class="btn secondary btn-xs"
                                    style="margin-left:4px; background:#e5f0ff; color:#1f2933;">Prev</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                            <input type="hidden" name="name_search" value="<?php echo h($searchName); ?>">
                            <input type="hidden" name="leadstatus_search" value="<?php echo h($searchLeadstatusId); ?>">
                            <button type="submit" class="btn secondary btn-xs"
                                    style="margin-left:4px; background:#e5f0ff; color:#1f2933;">Next</button>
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
.flash-toast.error{
    background:#ef4444;
}
.flash-toast.show{
    opacity:1;
    transform:translateY(0);
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var forms = document.querySelectorAll('form[data-show-loader="1"]');
    forms.forEach(function (f) {
        f.addEventListener('submit', function () {
            document.body.classList.add('is-loading');
        });
    });

    var toast = document.getElementById('flash-toast');
    if (toast) {
        setTimeout(function () { toast.classList.add('show'); }, 100);
        setTimeout(function () { toast.classList.remove('show'); }, 4000);
    }
});
</script>

<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
