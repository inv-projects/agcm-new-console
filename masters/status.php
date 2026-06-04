<?php
// masters/status.php – Status Master (single page, clean URL, POST-only)
// Patterned after masters/taluka.php (uppercase storage/display, add/edit/delete, ACL)

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* -------------------------
 * Local helpers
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

function normalize_name($name) {
    $name = preg_replace('/\s+/', ' ', trim($name ?? ''));
    if (function_exists('mb_strtoupper')) {
        return mb_strtoupper($name, 'UTF-8');
    }
    return strtoupper($name);
}

function redirect_clean_status() {
    header('Location: status.php');
    exit;
}

/* -------------------------
 * MENU META + ACL
 * ------------------------*/
$aclMeta = erp_get_menu_meta_and_acl($con);

$menuMetaTitle  = $aclMeta['title']      ?? 'Status Master';
$menuMetaRemark = $aclMeta['remark']     ?? '';

$canView        = $aclMeta['can_view']   ?? false;
$canAdd         = $aclMeta['can_add']    ?? false;
$canEdit        = $aclMeta['can_edit']   ?? false;
$canDelete      = $aclMeta['can_delete'] ?? false;

$userObj       = current_user() ?? [];
$currentUserId = isset($userObj['id']) ? (int)$userObj['id'] : 0;

/* -------------------------
 * Access guard
 * ------------------------*/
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

/* -------------------------
 * Basic state
 * ------------------------*/
$mode        = ''; // '', 'add', 'edit'
$editId      = 0;

$searchName  = '';
$sort        = 'order_asc'; // or name_asc, name_desc, order_desc
$page        = 1;
$perPage     = 20;
$viewAll     = false;

$editing            = null;
$hasValidationError = false;
$errorMsgLocal      = '';

/* -------------------------
 * Handle POST (save / delete / modes / filters)
 * ------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Permission guards
    if (isset($_POST['status_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && !$canEdit) {
            set_flash('status_error', 'You do not have permission to edit statuses.');
            redirect_clean_status();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('status_error', 'You do not have permission to add statuses.');
            redirect_clean_status();
        }
    }
    if (isset($_POST['delete_id']) && !$canDelete) {
        set_flash('status_error', 'You do not have permission to delete statuses.');
        redirect_clean_status();
    }

    // Cancel (back to list)
    if (isset($_POST['cancel_status'])) {
        redirect_clean_status();
    }

    // Save (add / edit)
    if (isset($_POST['status_form'])) {
        $id      = (int)($_POST['id'] ?? 0);
        $nameRaw = $_POST['name'] ?? '';
        $orderid = isset($_POST['orderid']) ? (int)$_POST['orderid'] : 0;

        $name = normalize_name($nameRaw);

        // Validation
        $errors = [];
        if ($name === '') {
            $errors[] = 'Status Name is required.';
        }
        if (mb_strlen($name) > 100) {
            $errors[] = 'Status Name cannot exceed 100 characters.';
        }
        if ($orderid <= 0) {
            $errors[] = 'Order By must be a positive number.';
        }

        // Duplicate check on name
        if (empty($errors)) {
            if ($id > 0) {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_crm_mleadstatus WHERE UPPER(TRIM(name)) = UPPER(TRIM(?)) AND id <> ?";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('si', $name, $id);
            } else {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_crm_mleadstatus WHERE UPPER(TRIM(name)) = UPPER(TRIM(?))";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('s', $name);
            }
            $stmtDup->execute();
            $resDup = $stmtDup->get_result()->fetch_assoc();
            $stmtDup->close();

            if (!empty($resDup['cnt']) && (int)$resDup['cnt'] > 0) {
                $errors[] = 'A status with this name already exists.';
            }
        }

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal      = implode(' ', $errors);
            $mode = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id'      => $id,
                'name'    => $name,
                'orderid' => $orderid,
            ];
        } else {
            if ($id > 0) {
                $sql = "UPDATE jos_crm_mleadstatus SET name = ?, orderid = ? WHERE id = ?";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('sii', $name, $orderid, $id);
                $stmt->execute();
                $stmt->close();
                set_flash('status_flash', 'Status updated successfully.');
            } else {
                $sql = "INSERT INTO jos_crm_mleadstatus (name, orderid) VALUES (?, ?)";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('si', $name, $orderid);
                $stmt->execute();
                $stmt->close();
                set_flash('status_flash', 'Status added successfully.');
            }
            redirect_clean_status();
        }
    }

    // Delete
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM jos_crm_mleadstatus WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('status_flash', 'Status deleted successfully.');
        redirect_clean_status();
    }

    // Modes (add / edit)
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

    // Filters / search / pagination
    if (isset($_POST['filter_submit']) || isset($_POST['view_all']) || isset($_POST['page'])) {
        $searchName = trim($_POST['name'] ?? '');
        $sort       = $_POST['sort'] ?? 'order_asc';
        $page       = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll    = isset($_POST['view_all']);
    }
}

/* -------------------------
 * If editing (mode=edit and not validation fallback) load record
 * ------------------------*/
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM jos_crm_mleadstatus WHERE id = ?");
    $se->bind_param('i', $editId);
    $se->execute();
    $editing = $se->get_result()->fetch_assoc();
    $se->close();
    if ($editing) {
        $editing['name'] = normalize_name($editing['name'] ?? '');
        $editing['orderid'] = (int)($editing['orderid'] ?? 0);
    }
}

/* -------------------------
 * Build WHERE clause for list
 * ------------------------*/
$where  = " WHERE 1 ";
$params = [];
$types  = '';

if ($searchName !== '') {
    $where   .= " AND t.name LIKE CONCAT('%', ?, '%') ";
    $params[] = $searchName;
    $types   .= 's';
}

/* -------------------------
 * Sort clause
 * ------------------------*/
switch ($sort) {
    case 'name_desc':
        $orderBy = " ORDER BY t.name DESC ";
        break;
    case 'order_desc':
        $orderBy = " ORDER BY t.orderid DESC ";
        break;
    case 'name_asc':
        $orderBy = " ORDER BY t.name ASC ";
        break;
    case 'order_asc':
    default:
        $orderBy = " ORDER BY t.orderid ASC, t.name ASC ";
        $sort    = 'order_asc';
        break;
}

/* -------------------------
 * Total count
 * ------------------------*/
$sqlCount = "SELECT COUNT(*) AS total FROM jos_crm_mleadstatus t $where";
$stmtCount = $con->prepare($sqlCount);
if (!empty($params)) {
    $stmtCount->bind_param($types, ...$params);
}
$stmtCount->execute();
$resCount  = $stmtCount->get_result()->fetch_assoc();
$totalRows = (int)($resCount['total'] ?? 0);
$stmtCount->close();

/* -------------------------
 * Pagination
 * ------------------------*/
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

/* -------------------------
 * Fetch list
 * ------------------------*/
$baseListSql = "SELECT t.* FROM jos_crm_mleadstatus t $where $orderBy";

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
$resList = $stmtList->get_result();

$statuses = [];
while ($row = $resList->fetch_assoc()) {
    $row['name'] = normalize_name($row['name'] ?? '');
    $row['orderid'] = (int)($row['orderid'] ?? 0);
    $statuses[] = $row;
}
$stmtList->close();

/* -------------------------
 * Shell variables & messages
 * ------------------------*/
$user        = $userObj;
$pageTitle   = $menuMetaTitle;
$systemTitle = 'ERP Console';
$systemCode  = 'AGCM';

$userName    = $user['name'] ?? 'User';
$userLoginId = $user['login_id'] ?? ($user['email'] ?? ($user['mobile_no'] ?? ''));

$flashMsg = get_flash('status_flash');
$errorMsg = get_flash('status_error');

if ($errorMsgLocal !== '') {
    $errorMsg = $errorMsgLocal;
}

/* -------------------------
 * Page content
 * ------------------------*/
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
    <?php if ($mode === 'add' || $mode === 'edit' || $hasValidationError): 
        $row = $editing ?? ['id'=>0,'name'=>'','orderid'=>1];
    ?>
        <div class="card" style="padding:22px; margin:16px 0; border-radius:12px; background:#fff;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                <h2 class="card-title" style="margin:0;"><?php echo ($mode==='edit') ? 'Edit Status' : 'Add Status'; ?></h2>
                <form method="post" style="margin:0;">
                    <button type="submit" class="btn secondary" style="background:#e5f0ff; color:#1f2933;">← Back to List</button>
                </form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1">
                <input type="hidden" name="status_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div class="form-grid-2" style="display:grid; grid-template-columns:1fr 1fr; gap:18px;">
                    <div class="field">
                        <label>Status Name<span class="req">*</span></label>
                        <input type="text" name="name" class="inp" maxlength="100" required
                               value="<?php echo h($row['name']); ?>" style="text-transform:uppercase; width:100%;">
                        <small class="muted">Max 100 chars. Will be stored in UPPERCASE.</small>
                    </div>

                    <div class="field">
                        <label>Order By<span class="req">*</span></label>
                        <input type="number" name="orderid" class="inp" min="1" required
                               value="<?php echo (int)$row['orderid']; ?>" style="width:100%;">
                        <small class="muted">Numeric order for listing.</small>
                    </div>
                </div>

                <div class="form-actions" style="text-align:center; margin-top:18px;">
                    <button type="submit" class="btn success" style="min-width:140px;">
                        Save Status
                    </button>

                    <button type="submit" name="cancel_status" value="1" formnovalidate
                            class="btn secondary" style="margin-left:8px; background:#e5e7eb; color:#111827;">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    <?php else: ?>

    <!-- FILTERS -->
    <div class="card" style="margin:16px 0; padding:16px; border-radius:12px; background:#fff;">
        <div style="display:flex; justify-content:space-between; align-items:center;">
            <div class="card-title" style="font-weight:600;">Search & Filters</div>

            <?php if ($canAdd): ?>
            <form method="post" style="margin:0;">
                <input type="hidden" name="mode" value="add">
                <button type="submit" class="btn primary">+ Add Status</button>
            </form>
            <?php endif; ?>
        </div>

        <form method="post" class="filters-row" style="margin-top:12px;">
            <input type="hidden" name="filter_submit" value="1">
            <input type="hidden" name="page" value="1">

            <div class="field" style="display:inline-block; margin-right:10px;">
                <label>Search Name</label>
                <input type="text" name="name" class="inp" value="<?php echo h($searchName); ?>" placeholder="Search status name">
            </div>

            <div class="field" style="display:inline-block; margin-right:10px;">
                <label>Sort</label>
                <select name="sort" class="inp">
                    <option value="order_asc"<?php if ($sort==='order_asc') echo ' selected'; ?>>Order ↑</option>
                    <option value="order_desc"<?php if ($sort==='order_desc') echo ' selected'; ?>>Order ↓</option>
                    <option value="name_asc"<?php if ($sort==='name_asc') echo ' selected'; ?>>Name A–Z</option>
                    <option value="name_desc"<?php if ($sort==='name_desc') echo ' selected'; ?>>Name Z–A</option>
                </select>
            </div>

            <div class="field field-actions" style="display:inline-block; vertical-align:bottom;">
                <button type="submit" class="btn primary">Search</button>
                <button type="submit" name="view_all" value="1" class="btn secondary" style="margin-left:6px; background:#e5f0ff; color:#1f2933;">View All</button>
            </div>
        </form>
    </div>

    <!-- LIST -->
    <div class="card table-wrap" style="border-radius:12px; padding:0;">
        <div class="card-title-row" style="padding:16px;">
            <h2 class="card-title">Status List</h2>
        </div>

        <table class="table" style="width:100%; border-collapse:collapse;">
            <thead>
                <tr>
                    <th style="width:60px;">SR No</th>
                    <th>Name</th>
                    <th style="width:120px;">Order By</th>
                    <th style="text-align:right; width:140px;">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($statuses)): ?>
                <tr><td colspan="4" style="text-align:center; padding:16px;">No statuses found.</td></tr>
            <?php else: ?>
                <?php $sr = $useLimit ? ($offset + 1) : 1; foreach ($statuses as $d): ?>
                    <tr>
                        <td><?php echo $sr++; ?></td>
                        <td><?php echo h($d['name']); ?></td>
                        <td><?php echo (int)$d['orderid']; ?></td>
                        <td style="text-align:right; white-space:nowrap;">
                            <?php if ($canEdit): ?>
                            <form method="post" style="display:inline; margin-left:4px;">
                                <input type="hidden" name="mode" value="edit">
                                <input type="hidden" name="edit_id" value="<?php echo (int)$d['id']; ?>">
                                <button type="submit" class="btn primary btn-xs">Edit</button>
                            </form>
                            <?php endif; ?>

                            <?php if ($canDelete): ?>
                            <form method="post" style="display:inline; margin-left:4px;" onsubmit="return confirm('Delete this status?');">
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
        <div style="display:flex; justify-content:space-between; align-items:center; padding:12px 16px;">
            <div class="text-muted" style="font-size:13px;">
                <?php
                if ($totalRows > 0) {
                    $from = $useLimit ? ($offset + 1) : 1;
                    $to   = $useLimit ? min($offset + $perPage, $totalRows) : $totalRows;
                } else {
                    $from = 0; $to = 0;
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
                    <input type="hidden" name="name" value="<?php echo h($searchName); ?>">
                    <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                    <button type="submit" class="btn secondary btn-xs" style="background:#e5f0ff; color:#1f2933;">Prev</button>
                </form>
                <?php endif; ?>

                <?php if ($page < $totalPages): ?>
                <form method="post">
                    <input type="hidden" name="filter_submit" value="1">
                    <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                    <input type="hidden" name="name" value="<?php echo h($searchName); ?>">
                    <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                    <button type="submit" class="btn secondary btn-xs" style="background:#e5f0ff; color:#1f2933;">Next</button>
                </form>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php endif; // end modes ?>

</div> <!-- /.master-wrap -->

<style>
/* toast & small helpers (similar to taluka) */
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
.flash-toast.error{ background:#ef4444; }
.flash-toast.show{ opacity:1; transform:translateY(0); }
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
