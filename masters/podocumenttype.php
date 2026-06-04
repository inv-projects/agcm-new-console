<?php
// masters/podocumenttype.php – PO Document Type Master (single page, clean URL, POST-only)
// Mirrors the Lead Nature master template and conventions (uppercase storage, add/edit/delete, ACL)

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

function redirect_clean_podoc() {
    header('Location: podocumenttype.php');
    exit;
}

function normalize_type($val) {
    $val = preg_replace('/\s+/', ' ', trim($val ?? ''));
    if (function_exists('mb_strtoupper')) {
        return mb_strtoupper($val, 'UTF-8');
    }
    return strtoupper($val);
}

/* -------------------------------------------------------------
 * MENU META + ACL (common helper)
 * -----------------------------------------------------------*/
$aclMeta = erp_get_menu_meta_and_acl($con);

$menuMetaTitle  = $aclMeta['title']      ?? 'PO Document Type';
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

$searchType  = '';
$page        = 1;
$perPage     = 20;
$viewAll     = false;

$editing            = null;
$hasValidationError = false;
$errorMsgLocal      = '';

/* -------------------------------------------------------------
 * POST handling (save / delete / mode / filters)
 * -----------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Permission guards
    if (isset($_POST['podoc_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && !$canEdit) {
            set_flash('podoc_error', 'You do not have permission to edit PO document types.');
            redirect_clean_podoc();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('podoc_error', 'You do not have permission to add PO document types.');
            redirect_clean_podoc();
        }
    }

    if (isset($_POST['delete_id']) && !$canDelete) {
        set_flash('podoc_error', 'You do not have permission to delete PO document types.');
        redirect_clean_podoc();
    }

    // Cancel from add/edit
    if (isset($_POST['cancel_podoc'])) {
        redirect_clean_podoc();
    }

    // Save (add / edit)
    if (isset($_POST['podoc_form'])) {
        $id      = (int)($_POST['id'] ?? 0);
        $typeRaw = $_POST['type'] ?? '';
        $type    = normalize_type($typeRaw);

        // Validation
        $errors = [];
        if ($type === '') {
            $errors[] = 'Type is required.';
        }
        if (mb_strlen($type) > 100) {
            $errors[] = 'Type cannot exceed 100 characters.';
        }

        // Duplicate check
        if (empty($errors)) {
            if ($id > 0) {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_erp_podoc_type WHERE UPPER(TRIM(type)) = UPPER(TRIM(?)) AND id <> ?";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('si', $type, $id);
            } else {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_erp_podoc_type WHERE UPPER(TRIM(type)) = UPPER(TRIM(?))";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('s', $type);
            }
            $stmtDup->execute();
            $resDup = $stmtDup->get_result()->fetch_assoc();
            $stmtDup->close();

            if (!empty($resDup['cnt']) && (int)$resDup['cnt'] > 0) {
                $errors[] = 'This PO Document Type already exists.';
            }
        }

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(' ', $errors);
            $mode = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id'   => $id,
                'type' => $type,
            ];
        } else {
            if ($id > 0) {
                $sql = "UPDATE jos_erp_podoc_type SET type = ? WHERE id = ?";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('si', $type, $id);
                $stmt->execute();
                $stmt->close();
                set_flash('podoc_flash', 'PO Document Type updated successfully.');
            } else {
                $sql = "INSERT INTO jos_erp_podoc_type (`type`) VALUES (?)";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('s', $type);
                $stmt->execute();
                $stmt->close();
                set_flash('podoc_flash', 'PO Document Type added successfully.');
            }
            redirect_clean_podoc();
        }
    }

    // Delete
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM jos_erp_podoc_type WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('podoc_flash', 'PO Document Type deleted successfully.');
        redirect_clean_podoc();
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
        $searchType = trim($_POST['type_search'] ?? '');
        $page = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll = isset($_POST['view_all']);
    }
}

/* -------------------------------------------------------------
 * If editing: load record (when mode=edit and not from validation)
 * -----------------------------------------------------------*/
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM jos_erp_podoc_type WHERE id = ?");
    $se->bind_param('i', $editId);
    $se->execute();
    $editing = $se->get_result()->fetch_assoc();
    $se->close();

    if ($editing) {
        $editing['type'] = normalize_type($editing['type'] ?? '');
    }
}

/* -------------------------------------------------------------
 * Build where clause for list (search by type)
 * -----------------------------------------------------------*/
$where = " WHERE 1 ";
$params = [];
$types = '';

if ($searchType !== '') {
    $where .= " AND t.type LIKE CONCAT('%', ?, '%') ";
    $params[] = $searchType;
    $types .= 's';
}

/* -------------------------------------------------------------
 * Sort & Count
 * -----------------------------------------------------------*/
$orderBy = " ORDER BY t.id ASC ";

$sqlCount = "SELECT COUNT(*) AS total FROM jos_erp_podoc_type t $where";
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
 * Fetch list
 * -----------------------------------------------------------*/
$baseListSql = "SELECT t.* FROM jos_erp_podoc_type t $where $orderBy";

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

$podocs = [];
while ($row = $resList->fetch_assoc()) {
    $row['type'] = normalize_type($row['type'] ?? '');
    $podocs[] = $row;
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

$flashMsg = get_flash('podoc_flash');
$errorMsg = get_flash('podoc_error');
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
        $row = $editing ?? ['id' => 0, 'type' => ''];
        ?>
        <div class="card" style="padding:24px 28px; margin:16px 0; background:#ffffff; border-radius:16px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2 class="card-title" style="margin:0;">
                    <?php echo ($mode === 'edit') ? 'Edit PO Document Type' : 'Add PO Document Type'; ?>
                </h2>

                <form method="post" style="margin:0;">
                    <button type="submit" class="btn secondary" style="background:#e5f0ff; color:#1f2933;">
                        ← Back to List
                    </button>
                </form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1" style="width:100%;">
                <input type="hidden" name="podoc_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div style="display:grid; grid-template-columns:1fr; gap:12px;">
                    <div class="field">
                        <label>PO Document Type<span class="req">*</span></label>
                        <input type="text" name="type" class="inp" maxlength="100" style="width:100%; text-transform:uppercase;"
                               required value="<?php echo h($row['type']); ?>">
                        <small class="muted">Max 100 characters. Will be stored in UPPERCASE.</small>
                    </div>
                </div>

                <div class="form-actions" style="text-align:center; margin-top:20px;">
                    <button type="submit" class="btn success" style="min-width:140px;">Save</button>
                    <button type="submit" name="cancel_podoc" value="1" formnovalidate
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
                    <button type="submit" class="btn primary">+ Add PO Document Type</button>
                </form>
                <?php endif; ?>
            </div>

            <form method="post" class="filters-row" autocomplete="off">
                <input type="hidden" name="filter_submit" value="1">
                <input type="hidden" name="page" value="1">

                <div style="display:flex; gap:12px; align-items:end;">
                    <div class="field">
                        <label>PO Document Type</label>
                        <input type="text" name="type_search" class="inp" placeholder="Search by type" value="<?php echo h($searchType); ?>">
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
                <h2 class="card-title">PO Document Type List</h2>
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th>SR No</th>
                        <th>Type</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($podocs)): ?>
                    <tr>
                        <td colspan="3" style="text-align:center;">No records found.</td>
                    </tr>
                <?php else: ?>
                    <?php $sr = $useLimit ? ($offset + 1) : 1; foreach ($podocs as $d): ?>
                        <tr>
                            <td><?php echo $sr++; ?></td>
                            <td><?php echo h($d['type']); ?></td>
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
                                      onsubmit="return confirm('Delete this PO Document Type?');">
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
                            <input type="hidden" name="type_search" value="<?php echo h($searchType); ?>">
                            <button type="submit" class="btn secondary btn-xs"
                                    style="margin-left:4px; background:#e5f0ff; color:#1f2933;">Prev</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                            <input type="hidden" name="type_search" value="<?php echo h($searchType); ?>">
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
