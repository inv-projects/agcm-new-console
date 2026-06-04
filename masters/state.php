<?php
// masters/state.php – State Master (single page, clean URL, POST-only)

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* -------------------------------------------------------------
 * Helpers (local)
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

function redirect_clean_state() {
    header('Location: state.php'); // always clean URL
    exit;
}

/* -------------------------------------------------------------
 * MENU META + ACL (from common helper)
 * -----------------------------------------------------------*/
$aclMeta = erp_get_menu_meta_and_acl($con);

$menuMetaTitle  = $aclMeta['title']      ?? 'State Master';
$menuMetaRemark = $aclMeta['remark']     ?? '';

$canView        = $aclMeta['can_view']   ?? false;
$canAdd         = $aclMeta['can_add']    ?? false;
$canEdit        = $aclMeta['can_edit']   ?? false;
$canDelete      = $aclMeta['can_delete'] ?? false;

// Current user (for shell variables later)
$userObj       = current_user() ?? [];
$currentUserId = isset($userObj['id']) ? (int)$userObj['id'] : 0;

/* -------------------------------------------------------------
 * If user has no view permission, show access denied in shell and exit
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
 * BASIC STATE
 * -----------------------------------------------------------*/
$mode        = '';   // '', 'add', 'edit'
$editId      = 0;

$countryFilt = 'all';
$stateFilt   = '';
$sort        = 'name_asc'; // default sorting
$page        = 1;
$perPage     = 20;
$viewAll     = false;       // when true → NO LIMIT in SQL

$editing            = null;   // will hold form data for add/edit
$hasValidationError = false;
$errorMsgLocal      = '';

/* -------------------------------------------------------------
 * HANDLE POST (SAVE / DELETE / MODES / FILTERS)
 * -----------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Permission guards for save/delete
    if (isset($_POST['state_form'])) {
        $id = (int)($_POST['id'] ?? 0);

        if ($id > 0 && !$canEdit) {
            set_flash('state_error', 'You do not have permission to edit states.');
            redirect_clean_state();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('state_error', 'You do not have permission to add states.');
            redirect_clean_state();
        }
    }

    if (isset($_POST['delete_id']) && !$canDelete) {
        set_flash('state_error', 'You do not have permission to delete states.');
        redirect_clean_state();
    }

    // ---- CANCEL from Add/Edit -----------------------------
    if (isset($_POST['cancel_state'])) {
        redirect_clean_state();
    }

    // ---- SAVE (add / edit) -------------------------------
    if (isset($_POST['state_form'])) {

        $id         = (int)($_POST['id'] ?? 0);
        $countryid  = (int)($_POST['countryid'] ?? 0);
        $name       = trim($_POST['name'] ?? '');

        // Validation
        $errors = [];

        if ($countryid <= 0) {
            $errors[] = 'Country is required.';
        }
        if ($name === '') {
            $errors[] = 'State Name is required.';
        }

        if (!empty($errors)) {
            // Validation failed – stay on form, keep values
            $hasValidationError = true;
            $errorMsgLocal      = implode(' ', $errors);

            $mode    = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id'        => $id,
                'countryid' => $countryid,
                'name'      => $name,
            ];
        } else {
            // INSERT / UPDATE
            if ($id > 0) {
                $sql = "UPDATE jos_crm_mstates 
                           SET countryid = ?, name = ?
                         WHERE id = ?";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('isi', $countryid, $name, $id);
                $stmt->execute();
                $stmt->close();
                set_flash('state_flash', 'State updated successfully.');
            } else {
                $sql = "INSERT INTO jos_crm_mstates (countryid, name)
                        VALUES (?, ?)";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('is', $countryid, $name);
                $stmt->execute();
                $stmt->close();
                set_flash('state_flash', 'State added successfully.');
            }

            redirect_clean_state(); // back to list, clean URL
        }
    }

    // ---- DELETE -------------------------------------------
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM jos_crm_mstates WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('state_flash', 'State deleted successfully.');
        redirect_clean_state();
    }

    // ---- MODES (add / edit) -------------------------------
    if (isset($_POST['mode']) && !$hasValidationError) {
        $modePost = $_POST['mode'];
        if ($modePost === 'edit') {
            $mode   = 'edit';
            $editId = (int)($_POST['edit_id'] ?? 0);
        } elseif ($modePost === 'add') {
            $mode = 'add';
        } else {
            $mode = '';
        }
    }

    // ---- FILTERS + SORT + PAGINATION + VIEW ALL -----------
    if (isset($_POST['filter_submit']) || isset($_POST['view_all']) || isset($_POST['page'])) {
        $countryFilt = $_POST['country'] ?? 'all';
        $stateFilt   = trim($_POST['state'] ?? '');
        $sort        = $_POST['sort'] ?? 'name_asc';
        $page        = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll     = isset($_POST['view_all']); // if button pressed
    }

} // if POST

/* -------------------------------------------------------------
 * COUNTRIES DROPDOWN
 * -----------------------------------------------------------*/
$countries = [];
$rCountry = $con->query("SELECT id, name 
                           FROM jos_crm_country 
                       ORDER BY name ASC");
while ($row = $rCountry->fetch_assoc()) {
    $countries[] = $row;
}
$rCountry->close();

/* -------------------------------------------------------------
 * EDIT RECORD (if mode=edit and no local $editing from validation)
 * -----------------------------------------------------------*/
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM jos_crm_mstates WHERE id = ?");
    $se->bind_param('i', $editId);
    $se->execute();
    $editing = $se->get_result()->fetch_assoc();
    $se->close();
}

/* -------------------------------------------------------------
 * BUILD FILTER WHERE CLAUSE
 * -----------------------------------------------------------*/
$where  = " WHERE 1 ";
$params = [];
$types  = '';

if ($countryFilt !== 'all' && $countryFilt !== '') {
    $where   .= " AND s.countryid = ? ";
    $params[] = (int)$countryFilt;
    $types   .= 'i';
}

if ($stateFilt !== '') {
    $where   .= " AND s.name LIKE CONCAT('%', ?, '%') ";
    $params[] = $stateFilt;
    $types   .= 's';
}

/* -------------------------------------------------------------
 * SORT CLAUSE
 * -----------------------------------------------------------*/
switch ($sort) {
    case 'name_desc':
        $orderBy = " ORDER BY c.name ASC, s.name DESC ";
        break;
    case 'id_desc':
        $orderBy = " ORDER BY s.id DESC ";
        break;
    case 'id_asc':
        $orderBy = " ORDER BY s.id ASC ";
        break;
    case 'name_asc':
    default:
        $orderBy = " ORDER BY c.name ASC, s.name ASC ";
        $sort    = 'name_asc';
        break;
}

/* -------------------------------------------------------------
 * TOTAL COUNT FOR PAGINATION
 * -----------------------------------------------------------*/
$sqlCount = "SELECT COUNT(*) AS total
               FROM jos_crm_mstates s
          LEFT JOIN jos_crm_country c ON c.id = s.countryid
              $where";

$stmtCount = $con->prepare($sqlCount);
if (!empty($params)) {
    $stmtCount->bind_param($types, ...$params);
}
$stmtCount->execute();
$resCount  = $stmtCount->get_result()->fetch_assoc();
$totalRows = (int)($resCount['total'] ?? 0);
$stmtCount->close();

/* -------------------------------------------------------------
 * Pagination calculations / View All handling
 * -----------------------------------------------------------*/
$useLimit = !$viewAll;

if ($viewAll) {
    $totalPages = 1;
    $page       = 1;
    $offset     = 0;
} else {
    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    if ($page > $totalPages) $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

/* -------------------------------------------------------------
 * FETCH STATES LIST (with filters + sort + pagination / view all)
 * -----------------------------------------------------------*/
$baseListSql = "SELECT s.*, c.name AS country_name
                  FROM jos_crm_mstates s
             LEFT JOIN jos_crm_country c ON c.id = s.countryid
                 $where
                 $orderBy";

if ($useLimit) {
    $sqlList    = $baseListSql . " LIMIT ? OFFSET ?";
    $typesList  = $types . 'ii';
    $paramsList = $params;
    $paramsList[] = $perPage;
    $paramsList[] = $offset;
} else {
    $sqlList    = $baseListSql;
    $typesList  = $types;
    $paramsList = $params;
}

$stmtList = $con->prepare($sqlList);
if (!empty($paramsList)) {
    $stmtList->bind_param($typesList, ...$paramsList);
}
$stmtList->execute();
$resStates = $stmtList->get_result();

$states = [];
while ($row = $resStates->fetch_assoc()) {
    $states[] = $row;
}
$stmtList->close();

/* -------------------------------------------------------------
 * SHELL VARIABLES
 * -----------------------------------------------------------*/
$user        = $userObj;
$pageTitle   = $menuMetaTitle;        // <title> in browser tab
$systemTitle = 'ERP Console';
$systemCode  = 'AGCM';

$userName    = $user['name'] ?? 'User';
$userLoginId = $user['login_id'] ?? ($user['email'] ?? ($user['mobile_no'] ?? ''));

$flashMsg = get_flash('state_flash');
$errorMsg = get_flash('state_error');

// Override session error with local validation error if any
if ($errorMsgLocal !== '') {
    $errorMsg = $errorMsgLocal;
}

/* -------------------------------------------------------------
 * PAGE CONTENT
 * -----------------------------------------------------------*/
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
        <!-- Top band for error -->
        <div class="alert danger" id="flash-band">
            <?php echo h($errorMsg); ?>
        </div>
        <!-- Toast version -->
        <div class="flash-toast error" id="flash-toast">
            <?php echo h($errorMsg); ?>
        </div>
    <?php elseif ($flashMsg): ?>
        <!-- Top band for success -->
        <div class="alert success" id="flash-band">
            <?php echo h($flashMsg); ?>
        </div>
        <!-- Toast version -->
        <div class="flash-toast" id="flash-toast">
            <?php echo h($flashMsg); ?>
        </div>
    <?php endif; ?>

    <!-- ====================== ADD / EDIT FORM ====================== -->
    <?php if ($mode === 'add' || $mode === 'edit' || $hasValidationError): ?>
        <?php
        $row = $editing ?? [
            'id'        => 0,
            'countryid' => 0,
            'name'      => '',
        ];
        ?>
        <div class="card" style="padding:24px 28px; margin:16px 0; background:#ffffff; border-radius:16px;">

            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2 class="card-title" style="margin:0;">
                    <?php echo ($mode === 'edit') ? 'Edit State' : 'Add State'; ?>
                </h2>

                <!-- Back to list (inside card, right corner) -->
                <form method="post" style="margin:0;">
                    <button type="submit" class="btn secondary"
                            style="background:#e5f0ff; color:#1f2933;">
                        ← Back to List
                    </button>
                </form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1" style="width:100%;">
                <input type="hidden" name="state_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div class="form-grid-2" style="display:grid; grid-template-columns:1fr 1fr; gap:20px;">

                    <div class="field">
                        <label>Country<span class="req">*</span></label>
                        <select name="countryid" class="inp" style="width:100%;" required>
                            <option value="">Select Country</option>
                            <?php foreach ($countries as $c): ?>
                                <option value="<?php echo (int)$c['id']; ?>"
                                    <?php if ((int)$row['countryid'] === (int)$c['id']) echo ' selected'; ?>>
                                    <?php echo h($c['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>State Name<span class="req">*</span></label>
                        <input type="text" name="name" class="inp" style="width:100%;"
                               required value="<?php echo h($row['name']); ?>">
                    </div>
                </div>

                <div class="form-actions" style="text-align:center; margin-top:28px;">
                    <button type="submit" class="btn success" style="min-width:140px;">Save State</button>

                    <!-- Cancel -->
                    <button type="submit"
                            name="cancel_state" value="1"
                            formnovalidate
                            class="btn secondary"
                            style="background:#e5e7eb; color:#111827; margin-left:8px;">
                        Cancel
                    </button>
                </div>
            </form>
        </div>

    <?php else: ?>

    <!-- ====================== FILTERS (LIST MODE ONLY) ====================== -->
        <div class="card" style="margin:16px 0; padding:18px 20px; border-radius:16px; background:#ffffff; box-shadow:var(--shadow-soft);">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                <div class="card-title" style="font-weight:600;">Search &amp; Filters</div>

                <!-- Add State button in right corner of filter panel (only if allowed) -->
                <?php if ($canAdd): ?>
                <form method="post" style="margin:0;">
                    <input type="hidden" name="mode" value="add">
                    <button type="submit" class="btn primary">+ Add State</button>
                </form>
                <?php endif; ?>
            </div>

            <form method="post" class="filters-row" autocomplete="off">
                <input type="hidden" name="filter_submit" value="1">
                <input type="hidden" name="page" value="1"><!-- reset to first on filter -->

                <div class="field">
                    <label>Country</label>
                    <select name="country" class="inp">
                        <option value="all"<?php if ($countryFilt === 'all') echo ' selected'; ?>>All Countries</option>
                        <?php foreach ($countries as $c): ?>
                            <option value="<?php echo (int)$c['id']; ?>"
                                <?php if ((string)$countryFilt === (string)$c['id']) echo ' selected'; ?>>
                                <?php echo h($c['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label>State Name</label>
                    <input type="text" name="state" class="inp" value="<?php echo h($stateFilt); ?>">
                </div>

                <div class="field">
                    <label>Sort By</label>
                    <select name="sort" class="inp">
                        <option value="name_asc"<?php  if ($sort==='name_asc')  echo ' selected'; ?>>Name A–Z</option>
                        <option value="name_desc"<?php if ($sort==='name_desc') echo ' selected'; ?>>Name Z–A</option>
                        <option value="id_desc"<?php   if ($sort==='id_desc')   echo ' selected'; ?>>Newest first</option>
                        <option value="id_asc"<?php    if ($sort==='id_asc')    echo ' selected'; ?>>Oldest first</option>
                    </select>
                </div>

                <div class="field field-actions">
                    <button type="submit" class="btn primary">Search</button>

                    <!-- View All / reset pagination (light blue like Back to List) -->
                    <button type="submit" class="btn secondary"
                            name="view_all" value="1"
                            style="margin-left:4px; background:#e5f0ff; color:#1f2933;">
                        View All
                    </button>
                </div>
            </form>
        </div>

        <!-- ====================== STATES LIST ====================== -->
        <div class="card table-wrap" style="border-radius:16px;">
            <div class="card-title-row">
                <h2 class="card-title">States</h2>
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th>SR No</th>
                        <th>Country</th>
                        <th>State Name</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($states)): ?>
                    <tr>
                        <td colspan="4" style="text-align:center;">No states found.</td>
                    </tr>
                <?php else: ?>
                    <?php $sr = $useLimit ? ($offset + 1) : 1; foreach ($states as $s): ?>
                        <tr>
                            <td><?php echo $sr++; ?></td>
                            <td><?php echo h($s['country_name']); ?></td>
                            <td><?php echo h($s['name']); ?></td>
                            <td style="text-align:right; white-space:nowrap;">

                                <?php if ($canEdit): ?>
                                <!-- Edit via POST -->
                                <form method="post" style="display:inline; margin-left:4px;">
                                    <input type="hidden" name="mode" value="edit">
                                    <input type="hidden" name="edit_id" value="<?php echo (int)$s['id']; ?>">
                                    <button type="submit" class="btn primary btn-xs">Edit</button>
                                </form>
                                <?php endif; ?>

                                <?php if ($canDelete): ?>
                                <!-- Delete via POST -->
                                <form method="post" style="display:inline; margin-left:4px;"
                                      onsubmit="return confirm('Delete this state?');">
                                    <input type="hidden" name="delete_id" value="<?php echo (int)$s['id']; ?>">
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

                    <!-- Prev page -->
                    <?php if ($page > 1): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page - 1; ?>">
                            <input type="hidden" name="country" value="<?php echo h($countryFilt); ?>">
                            <input type="hidden" name="state" value="<?php echo h($stateFilt); ?>">
                            <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                            <button type="submit" class="btn secondary btn-xs"
                                    style="margin-left:4px; background:#e5f0ff; color:#1f2933;">Prev</button>
                        </form>
                    <?php endif; ?>

                    <!-- Next page -->
                    <?php if ($page < $totalPages): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                            <input type="hidden" name="country" value="<?php echo h($countryFilt); ?>">
                            <input type="hidden" name="state" value="<?php echo h($stateFilt); ?>">
                            <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                            <button type="submit" class="btn secondary btn-xs"
                                    style="margin-left:4px; background:#e5f0ff; color:#1f2933;">Next</button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

    <?php endif; ?> <!-- end modes -->

</div> <!-- /.master-wrap -->

<style>
/* small toast, reusing alert colors */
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
// Show global loader on Save (Add/Edit form)
document.addEventListener('DOMContentLoaded', function () {
    var forms = document.querySelectorAll('form[data-show-loader="1"]');
    forms.forEach(function (f) {
        f.addEventListener('submit', function () {
            document.body.classList.add('is-loading');
        });
    });

    // Toast animation
    var toast = document.getElementById('flash-toast');
    if (toast) {
        setTimeout(function () {
            toast.classList.add('show');
        }, 100);

        setTimeout(function () {
            toast.classList.remove('show');
        }, 4000);
    }
});
</script>

<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
