<?php
// masters/leadsource.php – Lead Source Master (single page, clean URL, POST-only)

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* ----------------------------
 * Local helpers
 * ---------------------------*/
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

function redirect_clean_leadsource() {
    header('Location: leadsource.php'); // always clean URL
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
 * MENU META + ACL (from common helper)
 * -----------------------------------------------------------*/
$aclMeta = erp_get_menu_meta_and_acl($con);

$menuMetaTitle  = $aclMeta['title']      ?? 'Lead Source Master';
$menuMetaRemark = $aclMeta['remark']     ?? '';

$canView        = $aclMeta['can_view']   ?? false;
$canAdd         = $aclMeta['can_add']    ?? false;
$canEdit        = $aclMeta['can_edit']   ?? false;
$canDelete      = $aclMeta['can_delete'] ?? false;

// Current user (for shell variables later)
$userObj       = current_user() ?? [];
$currentUserId = isset($userObj['id']) ? (int)$userObj['id'] : 0;

/* -------------------------------------------------------------
 * If user has no view permission, show access denied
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

$searchQ     = '';
$sort        = 'name_asc';
$page        = 1;
$perPage     = 20;
$viewAll     = false;

$editing            = null;
$hasValidationError = false;
$errorMsgLocal      = '';

/* -------------------------------------------------------------
 * HANDLE POST
 * -----------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Permission guards for save/delete
    if (isset($_POST['leadsource_form'])) {
        $id = (int)($_POST['id'] ?? 0);

        if ($id > 0 && !$canEdit) {
            set_flash('leadsource_error', 'You do not have permission to edit lead sources.');
            redirect_clean_leadsource();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('leadsource_error', 'You do not have permission to add lead sources.');
            redirect_clean_leadsource();
        }
    }

    if (isset($_POST['delete_id']) && !$canDelete) {
        set_flash('leadsource_error', 'You do not have permission to delete lead sources.');
        redirect_clean_leadsource();
    }

    // Cancel
    if (isset($_POST['cancel_leadsource'])) {
        redirect_clean_leadsource();
    }

    // SAVE (add / edit)
    if (isset($_POST['leadsource_form'])) {

        $id      = (int)($_POST['id'] ?? 0);
        $nameRaw = $_POST['leadsource'] ?? '';

        // Normalize (trim + collapse spaces + UPPER)
        $name = normalize_name($nameRaw);

        $errors = [];
        if ($name === '') {
            $errors[] = 'Lead Source is required.';
        }
        if (mb_strlen($name) > 150) {
            $errors[] = 'Lead Source cannot exceed 150 characters.';
        }

        // Duplicate check
        if (empty($errors)) {
            if ($id > 0) {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_crm_mleadsource WHERE UPPER(TRIM(leadsource)) = UPPER(TRIM(?)) AND id <> ?";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('si', $name, $id);
            } else {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_crm_mleadsource WHERE UPPER(TRIM(leadsource)) = UPPER(TRIM(?))";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('s', $name);
            }
            $stmtDup->execute();
            $resDup = $stmtDup->get_result()->fetch_assoc();
            $stmtDup->close();

            if (!empty($resDup['cnt']) && (int)$resDup['cnt'] > 0) {
                $errors[] = 'This Lead Source already exists.';
            }
        }

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(' ', $errors);
            $mode = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id' => $id,
                'leadsource' => $name,
            ];
        } else {
            if ($id > 0) {
                $sql = "UPDATE jos_crm_mleadsource SET leadsource = ? WHERE id = ?";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('si', $name, $id);
                $stmt->execute();
                $stmt->close();
                set_flash('leadsource_flash', 'Lead Source updated successfully.');
            } else {
                $sql = "INSERT INTO jos_crm_mleadsource (leadsource) VALUES (?)";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('s', $name);
                $stmt->execute();
                $stmt->close();
                set_flash('leadsource_flash', 'Lead Source added successfully.');
            }
            redirect_clean_leadsource();
        }
    }

    // DELETE
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM jos_crm_mleadsource WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('leadsource_flash', 'Lead Source deleted successfully.');
        redirect_clean_leadsource();
    }

    // MODE (add/edit)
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
        $searchQ = trim($_POST['q'] ?? '');
        $sort    = $_POST['sort'] ?? 'name_asc';
        $page    = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll = isset($_POST['view_all']);
    }

} // POST

/* -------------------------------------------------------------
 * EDIT RECORD (if mode=edit and no local $editing from validation)
 * -----------------------------------------------------------*/
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM jos_crm_mleadsource WHERE id = ?");
    $se->bind_param('i', $editId);
    $se->execute();
    $editing = $se->get_result()->fetch_assoc();
    $se->close();

    if ($editing) {
        $editing['leadsource'] = normalize_name($editing['leadsource'] ?? '');
    }
}

/* -------------------------------------------------------------
 * BUILD WHERE (filters)
 * -----------------------------------------------------------*/
$where = " WHERE 1 ";
$params = [];
$types  = '';

if ($searchQ !== '') {
    $where .= " AND t.leadsource LIKE CONCAT('%', ?, '%') ";
    $params[] = $searchQ;
    $types   .= 's';
}

/* -------------------------------------------------------------
 * SORT
 * -----------------------------------------------------------*/
switch ($sort) {
    case 'name_desc':
        $orderBy = " ORDER BY t.leadsource DESC ";
        break;
    case 'id_desc':
        $orderBy = " ORDER BY t.id DESC ";
        break;
    case 'id_asc':
        $orderBy = " ORDER BY t.id ASC ";
        break;
    case 'name_asc':
    default:
        $orderBy = " ORDER BY t.leadsource ASC ";
        $sort    = 'name_asc';
        break;
}

/* -------------------------------------------------------------
 * COUNT
 * -----------------------------------------------------------*/
$sqlCount = "SELECT COUNT(*) AS total FROM jos_crm_mleadsource t $where";
$stmtCount = $con->prepare($sqlCount);
if (!empty($params)) {
    $stmtCount->bind_param($types, ...$params);
}
$stmtCount->execute();
$resCount = $stmtCount->get_result()->fetch_assoc();
$totalRows = (int)($resCount['total'] ?? 0);
$stmtCount->close();

/* -------------------------------------------------------------
 * Pagination calculation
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
 * FETCH LIST
 * -----------------------------------------------------------*/
$baseListSql = "SELECT t.* FROM jos_crm_mleadsource t $where $orderBy";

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
    $row['leadsource'] = normalize_name($row['leadsource'] ?? '');
    $items[] = $row;
}
$stmtList->close();

/* -------------------------------------------------------------
 * SHELL VARS
 * -----------------------------------------------------------*/
$user        = $userObj;
$pageTitle   = $menuMetaTitle;
$systemTitle = 'ERP Console';
$systemCode  = 'AGCM';

$userName    = $user['name'] ?? 'User';
$userLoginId = $user['login_id'] ?? ($user['email'] ?? ($user['mobile_no'] ?? ''));

$flashMsg = get_flash('leadsource_flash');
$errorMsg = get_flash('leadsource_error');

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
        $row = $editing ?? [
            'id' => 0,
            'leadsource' => '',
        ];
        ?>
        <div class="card" style="padding:20px; margin:16px 0; background:#fff; border-radius:12px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                <h2 class="card-title" style="margin:0;"><?php echo ($mode === 'edit') ? 'Edit Lead Source' : 'Add Lead Source'; ?></h2>

                <form method="post" style="margin:0;">
                    <button type="submit" class="btn secondary" style="background:#e5f0ff; color:#1f2933;">← Back to List</button>
                </form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1">
                <input type="hidden" name="leadsource_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div class="field">
                    <label>Lead Source<span class="req">*</span></label>
                    <input type="text" name="leadsource" class="inp" maxlength="50"
                           style="width:100%; text-transform:uppercase;"
                           required value="<?php echo h($row['leadsource']); ?>">
                           
                    <small class="muted">Max 150 characters. Will be stored in UPPERCASE.</small>
                    
                    
                </div>

                <div style="text-align:center; margin-top:16px;">
                    <button type="submit" class="btn success" style="min-width:140px;">
                        Save Lead Source
                    </button>

                    <button type="submit" name="cancel_leadsource" value="1" formnovalidate class="btn secondary"
                            style="margin-left:8px; background:#e5e7eb; color:#111827;">
                        Cancel
                    </button>
                </div>
            </form>
        </div>

    <?php else: ?>

    <!-- FILTERS -->
    <div class="card" style="margin:16px 0; padding:14px; border-radius:12px; background:#fff;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
            <div class="card-title" style="font-weight:600;">Search & Filters</div>

            <?php if ($canAdd): ?>
            <form method="post" style="margin:0;">
                <input type="hidden" name="mode" value="add">
                <button type="submit" class="btn primary">+ Add Lead Source</button>
            </form>
            <?php endif; ?>
        </div>

        <form method="post" class="filters-row" autocomplete="off">
            <input type="hidden" name="filter_submit" value="1">
            <input type="hidden" name="page" value="1">

            <div class="field" style="width:48%; display:inline-block;">
                <label>Lead Source</label>
                <input type="text" name="q" class="inp" value="<?php echo h($searchQ); ?>" placeholder="Search Lead Source">
            </div>

            <div class="field" style="width:24%; display:inline-block; margin-left:2%;">
                <label>Sort By</label>
                <select name="sort" class="inp">
                    <option value="name_asc"<?php if ($sort==='name_asc') echo ' selected'; ?>>Name A–Z</option>
                    <option value="name_desc"<?php if ($sort==='name_desc') echo ' selected'; ?>>Name Z–A</option>
                    <option value="id_desc"<?php if ($sort==='id_desc') echo ' selected'; ?>>Newest first</option>
                    <option value="id_asc"<?php if ($sort==='id_asc') echo ' selected'; ?>>Oldest first</option>
                </select>
            </div>

            <div class="field field-actions" style="display:inline-block; vertical-align:bottom; margin-left:2%;">
                <button type="submit" class="btn primary">Search</button>
                <button type="submit" name="view_all" value="1" class="btn secondary" style="margin-left:6px; background:#e5f0ff; color:#1f2933;">View All</button>
            </div>
        </form>
    </div>

    <!-- LIST -->
    <div class="card table-wrap" style="border-radius:12px; padding:8px;">
        <div class="card-title-row">
            <h2 class="card-title">Lead Sources</h2>
        </div>

        <table class="table">
            <thead>
                <tr>
                    <th>SR No</th>
                    <th>Lead Source</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($items)): ?>
                <tr>
                    <td colspan="3" style="text-align:center;">No lead sources found.</td>
                </tr>
            <?php else: ?>
                <?php $sr = $useLimit ? ($offset + 1) : 1; foreach ($items as $d): ?>
                    <tr>
                        <td><?php echo $sr++; ?></td>
                        <td><?php echo h($d['leadsource']); ?></td>
                        <td style="text-align:right; white-space:nowrap;">
                            <?php if ($canEdit): ?>
                            <form method="post" style="display:inline; margin-left:4px;">
                                <input type="hidden" name="mode" value="edit">
                                <input type="hidden" name="edit_id" value="<?php echo (int)$d['id']; ?>">
                                <button type="submit" class="btn primary btn-xs">Edit</button>
                            </form>
                            <?php endif; ?>

                            <?php if ($canDelete): ?>
                            <form method="post" style="display:inline; margin-left:4px;" onsubmit="return confirm('Delete this lead source?');">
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

        <!-- Pagination info -->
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
                    <input type="hidden" name="q" value="<?php echo h($searchQ); ?>">
                    <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                    <button type="submit" class="btn secondary btn-xs" style="background:#e5f0ff; color:#1f2933;">Prev</button>
                </form>
                <?php endif; ?>

                <?php if ($page < $totalPages): ?>
                <form method="post">
                    <input type="hidden" name="filter_submit" value="1">
                    <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                    <input type="hidden" name="q" value="<?php echo h($searchQ); ?>">
                    <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                    <button type="submit" class="btn secondary btn-xs" style="background:#e5f0ff; color:#1f2933;">Next</button>
                </form>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php endif; ?> <!-- end modes -->

</div> <!-- /.master-wrap -->

<style>
/* toast */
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
