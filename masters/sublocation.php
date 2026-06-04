<?php
// masters/sublocation.php – Sublocation Master (single page, clean URL, POST-only)
// Patterned after leadnature.php: uppercase storage, add/edit/delete, ACL
// Robust: auto-detects display column on jos_usergroups (prefers 'name', falls back to 'title')
// Main Location dropdown now only lists jos_usergroups WHERE parent_id = 95

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* -------------------------
 * Helpers
 * ------------------------*/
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

function redirect_clean_sublocation() {
    header('Location: sublocation.php');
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

$menuMetaTitle  = $aclMeta['title']      ?? 'Sublocation Master';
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

$searchName      = '';
$searchMainLocId = 0;
$page        = 1;
$perPage     = 20;
$viewAll     = false;

$editing            = null;
$hasValidationError = false;
$errorMsgLocal      = '';

/* -------------------------------------------------------------
 * Determine which column to use from jos_usergroups (prefer 'name', fall back to 'title')
 * -----------------------------------------------------------*/
$usergroupDisplayCol = 'title'; // safe default
$colCheckSql = "SELECT COUNT(*) AS cnt
                FROM INFORMATION_SCHEMA.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'jos_usergroups'
                  AND COLUMN_NAME = 'name'";
$stmtCol = $con->prepare($colCheckSql);
if ($stmtCol) {
    $stmtCol->execute();
    $resCol = $stmtCol->get_result()->fetch_assoc();
    $stmtCol->close();
    if (!empty($resCol['cnt']) && (int)$resCol['cnt'] > 0) {
        $usergroupDisplayCol = 'name';
    }
}

/* -------------------------------------------------------------
 * POST handling (save / delete / mode / filters)
 * -----------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Permission guards
    if (isset($_POST['sublocation_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && !$canEdit) {
            set_flash('sublocation_error', 'You do not have permission to edit sublocations.');
            redirect_clean_sublocation();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('sublocation_error', 'You do not have permission to add sublocations.');
            redirect_clean_sublocation();
        }
    }

    if (isset($_POST['delete_id']) && !$canDelete) {
        set_flash('sublocation_error', 'You do not have permission to delete sublocations.');
        redirect_clean_sublocation();
    }

    // Cancel from add/edit
    if (isset($_POST['cancel_sublocation'])) {
        redirect_clean_sublocation();
    }

    // Save (add / edit)
    if (isset($_POST['sublocation_form'])) {
        $id           = (int)($_POST['id'] ?? 0);
        $nameRaw      = $_POST['name'] ?? '';
        $name         = normalize_name($nameRaw);
        $mainLocId    = (int)($_POST['mainlocation_gid'] ?? 0);
        $locationType = (int)($_POST['location_type'] ?? 0);

        // Validation
        $errors = [];
        if ($mainLocId <= 0) {
            $errors[] = 'Main Location is required.';
        }
        if ($locationType <= 0) {
            $errors[] = 'Location Type is required.';
        }
        if ($name === '') {
            $errors[] = 'Sublocation Name is required.';
        }
        if (mb_strlen($name) > 100) {
            $errors[] = 'Sublocation Name cannot exceed 100 characters.';
        }

        // Duplicate check: same name under same mainlocation and location_type is considered duplicate
        if (empty($errors)) {
            if ($id > 0) {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_crm_sublocation_master WHERE UPPER(TRIM(name)) = UPPER(TRIM(?)) AND mainlocation_gid = ? AND location_type = ? AND id <> ?";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('siii', $name, $mainLocId, $locationType, $id);
            } else {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_crm_sublocation_master WHERE UPPER(TRIM(name)) = UPPER(TRIM(?)) AND mainlocation_gid = ? AND location_type = ?";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('sii', $name, $mainLocId, $locationType);
            }
            $stmtDup->execute();
            $resDup = $stmtDup->get_result()->fetch_assoc();
            $stmtDup->close();

            if (!empty($resDup['cnt']) && (int)$resDup['cnt'] > 0) {
                $errors[] = 'This sublocation already exists for the selected Main Location and Location Type.';
            }
        }

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(' ', $errors);
            $mode = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id'               => $id,
                'name'             => $name,
                'mainlocation_gid' => $mainLocId,
                'location_type'    => $locationType,
            ];
        } else {
            if ($id > 0) {
                $sql = "UPDATE jos_crm_sublocation_master SET name = ?, mainlocation_gid = ?, location_type = ?, modified_by = ?, sysdate = NOW() WHERE id = ?";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('siiii', $name, $mainLocId, $locationType, $currentUserId, $id);
                $stmt->execute();
                $stmt->close();
                set_flash('sublocation_flash', 'Sublocation updated successfully.');
            } else {
                $sql = "INSERT INTO jos_crm_sublocation_master (name, mainlocation_gid, location_type, created_by, sysdate) VALUES (?, ?, ?, ?, NOW())";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('siii', $name, $mainLocId, $locationType, $currentUserId);
                $stmt->execute();
                $stmt->close();
                set_flash('sublocation_flash', 'Sublocation added successfully.');
            }
            redirect_clean_sublocation();
        }
    }

    // Delete
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM jos_crm_sublocation_master WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('sublocation_flash', 'Sublocation deleted successfully.');
        redirect_clean_sublocation();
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
        $searchMainLocId = (int)($_POST['mainlocation_search'] ?? 0);
        $page = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll = isset($_POST['view_all']);
    }
}

/* -------------------------------------------------------------
 * If editing: load record (when mode=edit and not from validation)
 * -----------------------------------------------------------*/
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM jos_crm_sublocation_master WHERE id = ?");
    $se->bind_param('i', $editId);
    $se->execute();
    $editing = $se->get_result()->fetch_assoc();
    $se->close();

    if ($editing) {
        $editing['name'] = normalize_name($editing['name'] ?? '');
    }
}

/* -------------------------------------------------------------
 * Build where clause for list (search by name / mainlocation)
 * -----------------------------------------------------------*/
$where = " WHERE 1 ";
$params = [];
$types = '';

if ($searchName !== '') {
    $where .= " AND s.name LIKE CONCAT('%', ?, '%') ";
    $params[] = $searchName;
    $types .= 's';
}

if ($searchMainLocId > 0) {
    $where .= " AND s.mainlocation_gid = ? ";
    $params[] = $searchMainLocId;
    $types .= 'i';
}

/* -------------------------------------------------------------
 * Sort & Count
 * -----------------------------------------------------------*/
$orderBy = " ORDER BY s.id ASC ";

$sqlCount = "SELECT COUNT(*) AS total FROM jos_crm_sublocation_master s $where";
$stmtCount = $con->prepare($sqlCount);
if (!empty($params)) {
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
 * Fetch list (with join to jos_usergroups using detected column)
 * -----------------------------------------------------------*/
$displayCol = $usergroupDisplayCol; // either 'name' or 'title'
$baseListSql = "
    SELECT s.*,
           ml.{$displayCol} AS mainlocation_name,
           lt.name AS location_type_name
    FROM jos_crm_sublocation_master s
    LEFT JOIN jos_usergroups ml ON ml.id = s.mainlocation_gid
    LEFT JOIN jos_crm_location_type lt ON lt.id = s.location_type
    $where
    $orderBy
";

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
if ($stmtList === false) {
    // helpful debug if something goes wrong with dynamic SQL
    die("DB prepare failed: " . $con->error);
}
if (!empty($paramsList)) {
    $stmtList->bind_param($typesList, ...$paramsList);
}
$stmtList->execute();
$resList = $stmtList->get_result();

$sublocations = [];
while ($row = $resList->fetch_assoc()) {
    $row['name'] = normalize_name($row['name'] ?? '');
    $sublocations[] = $row;
}
$stmtList->close();

/* -------------------------------------------------------------
 * Fetch options for main locations and location types to show in forms/filters
 * NOTE: main locations come from jos_usergroups (uses detected column)
 *       Only groups with parent_id = 95 are included in the dropdown
 * -----------------------------------------------------------*/
$mainLocations = [];
$mlCol = $displayCol;
// Restrict the dropdown to parent_id = 95
$mlRes = $con->query("SELECT id, {$mlCol} AS name FROM jos_usergroups WHERE parent_id = 95 ORDER BY {$mlCol} ASC");
if ($mlRes) {
    while ($r = $mlRes->fetch_assoc()) {
        $mainLocations[] = $r;
    }
    $mlRes->free();
}

$locationTypes = [];
$ltRes = $con->query("SELECT id, name FROM jos_crm_location_type ORDER BY name ASC");
if ($ltRes) {
    while ($r = $ltRes->fetch_assoc()) {
        $locationTypes[] = $r;
    }
    $ltRes->free();
}

/* -------------------------------------------------------------
 * Shell vars and render
 * -----------------------------------------------------------*/
$user        = $userObj;
$pageTitle   = $menuMetaTitle;
$systemTitle = 'ERP Console';
$systemCode  = 'AGCM';

$userName    = $user['name'] ?? 'User';
$userLoginId = $user['login_id'] ?? ($user['email'] ?? ($user['mobile_no'] ?? ''));

$flashMsg = get_flash('sublocation_flash');
$errorMsg = get_flash('sublocation_error');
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
        $row = $editing ?? ['id' => 0, 'name' => '', 'mainlocation_gid' => 0, 'location_type' => 0];
        ?>
        <div class="card" style="padding:24px 28px; margin:16px 0; background:#ffffff; border-radius:16px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2 class="card-title" style="margin:0;">
                    <?php echo ($mode === 'edit') ? 'Edit Sublocation' : 'Add Sublocation'; ?>
                </h2>

                <form method="post" style="margin:0;">
                    <button type="submit" class="btn secondary" style="background:#e5f0ff; color:#1f2933;">
                        ← Back to List
                    </button>
                </form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1" style="width:100%;">
                <input type="hidden" name="sublocation_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:12px;">
                    <div class="field">
                        <label>Main Location<span class="req">*</span></label>
                        <select name="mainlocation_gid" class="inp" required>
                            <option value="0">Select Main Location</option>
                            <?php foreach ($mainLocations as $ml): ?>
                                <option value="<?php echo (int)$ml['id']; ?>"
                                    <?php echo ((int)$row['mainlocation_gid'] === (int)$ml['id']) ? 'selected' : ''; ?>>
                                    <?php echo h(normalize_name($ml['name'])); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>Location Type<span class="req">*</span></label>
                        <select name="location_type" class="inp" required>
                            <option value="0">Select Location Type</option>
                            <?php foreach ($locationTypes as $lt): ?>
                                <option value="<?php echo (int)$lt['id']; ?>"
                                    <?php echo ((int)$row['location_type'] === (int)$lt['id']) ? 'selected' : ''; ?>>
                                    <?php echo h(normalize_name($lt['name'])); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field" style="grid-column: 1 / -1;">
                        <label>Sublocation Name<span class="req">*</span></label>
                        <input type="text" name="name" class="inp" maxlength="100" style="width:100%; text-transform:uppercase;"
                               required value="<?php echo h($row['name']); ?>">
                        <small class="muted">Max 100 characters. Will be stored in UPPERCASE.</small>
                    </div>
                </div>

                <div class="form-actions" style="text-align:center; margin-top:20px;">
                    <button type="submit" class="btn success" style="min-width:140px;">Save</button>
                    <button type="submit" name="cancel_sublocation" value="1" formnovalidate
                            class="btn secondary" style="background:#e5e7eb; color:#111827; margin-left:8px;">
                        Cancel
                    </button>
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
                    <button type="submit" class="btn primary">+ Add Sublocation</button>
                </form>
                <?php endif; ?>
            </div>

            <form method="post" class="filters-row" autocomplete="off">
                <input type="hidden" name="filter_submit" value="1">
                <input type="hidden" name="page" value="1">

                <div style="display:flex; gap:12px; align-items:end;">
                    <div class="field">
                        <label>Main Location</label>
                        <select name="mainlocation_search" class="inp">
                            <option value="0">All Main Locations</option>
                            <?php foreach ($mainLocations as $ml): ?>
                                <option value="<?php echo (int)$ml['id']; ?>" <?php echo ($searchMainLocId == $ml['id']) ? 'selected' : ''; ?>>
                                    <?php echo h(normalize_name($ml['name'])); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>Sublocation</label>
                        <input type="text" name="name_search" class="inp" placeholder="Search by sublocation" value="<?php echo h($searchName); ?>">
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
                <h2 class="card-title">Sublocation List</h2>
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th>SR No</th>
                        <th>Main Location</th>
                        <th>Location Type</th>
                        <th>Location Name</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($sublocations)): ?>
                    <tr>
                        <td colspan="5" style="text-align:center;">No records found.</td>
                    </tr>
                <?php else: ?>
                    <?php $sr = $useLimit ? ($offset + 1) : 1; foreach ($sublocations as $d): ?>
                        <tr>
                            <td><?php echo $sr++; ?></td>
                            <td><?php echo h(normalize_name($d['mainlocation_name'] ?? '')); ?></td>
                            <td><?php echo h(normalize_name($d['location_type_name'] ?? '')); ?></td>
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
                                      onsubmit="return confirm('Delete this sublocation?');">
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
                            <input type="hidden" name="mainlocation_search" value="<?php echo h($searchMainLocId); ?>">
                            <button type="submit" class="btn secondary btn-xs"
                                    style="margin-left:4px; background:#e5f0ff; color:#1f2933;">Prev</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                            <input type="hidden" name="name_search" value="<?php echo h($searchName); ?>">
                            <input type="hidden" name="mainlocation_search" value="<?php echo h($searchMainLocId); ?>">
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
