<?php
// masters/quotetitle.php – Quotation Subject Title Master (single page, POST-only)
// Table: jos_quotation_subtitle (expects columns: id (int PK), type (int), name (text/varchar))
// Mirrors conventions from leadnature.php (uppercase storage, add/edit/delete, ACL)

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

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

function redirect_clean_quotetitle() {
    header('Location: quotetitle.php');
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

$menuMetaTitle  = $aclMeta['title']      ?? 'Quotation Subject Title';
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

$searchName  = '';
$searchType  = '';
$page        = 1;
$perPage     = 20;
$viewAll     = false;

$editing            = null;
$hasValidationError = false;
$errorMsgLocal      = '';

/* -------------------------------------------------------------
 * Quotation types mapping (edit as needed)
 * -----------------------------------------------------------*/
$QUOTE_TYPES = [
    1 => 'Regular',
    2 => 'Budget',
    // add more if necessary
];

/* -------------------------------------------------------------
 * POST handling (save / delete / mode / filters)
 * -----------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Permission guards
    if (isset($_POST['quotetitle_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && !$canEdit) {
            set_flash('quotetitle_error', 'You do not have permission to edit quotation titles.');
            redirect_clean_quotetitle();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('quotetitle_error', 'You do not have permission to add quotation titles.');
            redirect_clean_quotetitle();
        }
    }

    if (isset($_POST['delete_id']) && !$canDelete) {
        set_flash('quotetitle_error', 'You do not have permission to delete quotation titles.');
        redirect_clean_quotetitle();
    }

    // Cancel from add/edit
    if (isset($_POST['cancel_quotetitle'])) {
        redirect_clean_quotetitle();
    }

    // Save (add / edit)
    if (isset($_POST['quotetitle_form'])) {
        $id      = (int)($_POST['id'] ?? 0);
        $typeRaw = (int)($_POST['type'] ?? 0);
        $nameRaw = $_POST['name'] ?? '';
        $name    = normalize_name($nameRaw);
        $type    = in_array($typeRaw, array_keys($QUOTE_TYPES), true) ? $typeRaw : 1;

        // Validation
        $errors = [];
        if ($name === '') {
            $errors[] = 'Title is required.';
        }
        if (mb_strlen($name) > 1000) {
            $errors[] = 'Title cannot exceed 1000 characters.';
        }

        // Duplicate check: same name and type
        if (empty($errors)) {
            if ($id > 0) {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_quotation_subtitle WHERE UPPER(TRIM(name)) = UPPER(TRIM(?)) AND type = ? AND id <> ?";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('sii', $name, $type, $id);
            } else {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_quotation_subtitle WHERE UPPER(TRIM(name)) = UPPER(TRIM(?)) AND type = ?";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('si', $name, $type);
            }
            $stmtDup->execute();
            $resDup = $stmtDup->get_result()->fetch_assoc();
            $stmtDup->close();

            if (!empty($resDup['cnt']) && (int)$resDup['cnt'] > 0) {
                $errors[] = 'This quotation title already exists for the selected quotation type.';
            }
        }

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(' ', $errors);
            $mode = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id'   => $id,
                'type' => $type,
                'name' => $name,
            ];
        } else {
            if ($id > 0) {
                $sql = "UPDATE jos_quotation_subtitle SET type = ?, name = ? WHERE id = ?";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('isi', $type, $name, $id);
                $stmt->execute();
                $stmt->close();
                set_flash('quotetitle_flash', 'Quotation title updated successfully.');
            } else {
                $sql = "INSERT INTO jos_quotation_subtitle (`type`, `name`) VALUES (?, ?)";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('is', $type, $name);
                $stmt->execute();
                $stmt->close();
                set_flash('quotetitle_flash', 'Quotation title added successfully.');
            }
            redirect_clean_quotetitle();
        }
    }

    // Delete
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM jos_quotation_subtitle WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('quotetitle_flash', 'Quotation title deleted successfully.');
        redirect_clean_quotetitle();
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
        $searchType = trim($_POST['type_search'] ?? '');
        $page = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll = isset($_POST['view_all']);
    }
}

/* -------------------------------------------------------------
 * If editing: load record (when mode=edit and not from validation)
 * -----------------------------------------------------------*/
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM jos_quotation_subtitle WHERE id = ?");
    $se->bind_param('i', $editId);
    $se->execute();
    $editing = $se->get_result()->fetch_assoc();
    $se->close();

    if ($editing) {
        $editing['name'] = normalize_name($editing['name'] ?? '');
        $editing['type'] = (int)($editing['type'] ?? 1);
    }
}

/* -------------------------------------------------------------
 * Build where clause for list (search by name, filter by type)
 * -----------------------------------------------------------*/
$where = " WHERE 1 ";
$params = [];
$types = '';

if ($searchName !== '') {
    $where .= " AND t.name LIKE CONCAT('%', ?, '%') ";
    $params[] = $searchName;
    $types .= 's';
}
if ($searchType !== '' && is_numeric($searchType)) {
    $where .= " AND t.type = ? ";
    $params[] = (int)$searchType;
    $types .= 'i';
}

/* -------------------------------------------------------------
 * Sort & Count
 * -----------------------------------------------------------*/
$orderBy = " ORDER BY t.id ASC ";

$sqlCount = "SELECT COUNT(*) AS total FROM jos_quotation_subtitle t $where";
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
 * Fetch list (with type name)
 * -----------------------------------------------------------*/
$baseListSql = "SELECT t.* FROM jos_quotation_subtitle t $where $orderBy";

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
    $row['type_label'] = isset($QUOTE_TYPES[(int)$row['type']]) ? $QUOTE_TYPES[(int)$row['type']] : (string)$row['type'];
    $items[] = $row;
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

$flashMsg = get_flash('quotetitle_flash');
$errorMsg = get_flash('quotetitle_error');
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
        $row = $editing ?? ['id' => 0, 'type' => 1, 'name' => ''];
        ?>
        <div class="card" style="padding:24px 28px; margin:16px 0; background:#ffffff; border-radius:16px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2 class="card-title" style="margin:0;">
                    <?php echo ($mode === 'edit') ? 'Edit Quotation Title' : 'Add Quotation Title'; ?>
                </h2>

                <form method="post" style="margin:0;">
                    <button type="submit" class="btn secondary" style="background:#e5f0ff; color:#1f2933;">
                        ← Back to List
                    </button>
                </form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1" style="width:100%;">
                <input type="hidden" name="quotetitle_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div style="display:grid; grid-template-columns:1fr; gap:12px;">
                    <div class="field">
                        <label>Quotation Type<span class="req">*</span></label>
                        <select name="type" class="inp" required>
                            <?php foreach ($QUOTE_TYPES as $k => $v): ?>
                                <option value="<?php echo (int)$k; ?>" <?php echo ((int)$row['type'] === $k) ? 'selected' : ''; ?>>
                                    <?php echo h($v); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>Title / Subject<span class="req">*</span></label>
                        <textarea name="name" class="inp" maxlength="1000" rows="4" style="width:100%; text-transform:uppercase;" required><?php echo h($row['name']); ?></textarea>
                        <small class="muted">Max 1000 characters. Will be stored in UPPERCASE.</small>
                    </div>
                </div>

                <div class="form-actions" style="text-align:center; margin-top:20px;">
                    <button type="submit" class="btn success" style="min-width:140px;">Save</button>
                    <button type="submit" name="cancel_quotetitle" value="1" formnovalidate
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
                    <button type="submit" class="btn primary">+ Add Quotation Title</button>
                </form>
                <?php endif; ?>
            </div>

            <form method="post" class="filters-row" autocomplete="off">
                <input type="hidden" name="filter_submit" value="1">
                <input type="hidden" name="page" value="1">

                <div style="display:flex; gap:12px; align-items:end;">
                    <div class="field">
                        <label>Title</label>
                        <input type="text" name="name_search" class="inp" placeholder="Search by title" value="<?php echo h($searchName); ?>">
                    </div>

                    <div class="field">
                        <label>Quotation Type</label>
                        <select name="type_search" class="inp">
                            <option value="">-- All --</option>
                            <?php foreach ($QUOTE_TYPES as $k => $v): ?>
                                <option value="<?php echo (int)$k; ?>" <?php echo ($searchType == (string)$k) ? 'selected' : ''; ?>><?php echo h($v); ?></option>
                            <?php endforeach; ?>
                        </select>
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
                <h2 class="card-title">Quotation Title List</h2>
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th>SR No</th>
                        <th>Quotation Type</th>
                        <th>Title</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($items)): ?>
                    <tr>
                        <td colspan="4" style="text-align:center;">No records found.</td>
                    </tr>
                <?php else: ?>
                    <?php $sr = $useLimit ? ($offset + 1) : 1; foreach ($items as $d): ?>
                        <tr>
                            <td><?php echo $sr++; ?></td>
                            <td><?php echo h($d['type_label']); ?></td>
                            <td style="white-space:normal;"><?php echo h($d['name']); ?></td>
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
                                      onsubmit="return confirm('Delete this quotation title?');">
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
                            <input type="hidden" name="type_search" value="<?php echo h($searchType); ?>">
                            <button type="submit" class="btn secondary btn-xs"
                                    style="margin-left:4px; background:#e5f0ff; color:#1f2933;">Prev</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                            <input type="hidden" name="name_search" value="<?php echo h($searchName); ?>">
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
