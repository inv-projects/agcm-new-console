<?php
// masters/gstslab.php – GST Slab Master (single page, clean URL, POST-only)

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* ------------------ helpers -------------------- */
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
function redirect_clean_gst() {
    header('Location: gstslab.php');
    exit;
}

/* ------------------ MENU META + ACL -------------------- */
$aclMeta = erp_get_menu_meta_and_acl($con);

$menuMetaTitle  = $aclMeta['title']      ?? 'GST Slab Rate Master';
$menuMetaRemark = $aclMeta['remark']     ?? '';

$canView        = $aclMeta['can_view']   ?? false;
$canAdd         = $aclMeta['can_add']    ?? false;
$canEdit        = $aclMeta['can_edit']   ?? false;
$canDelete      = $aclMeta['can_delete'] ?? false;

$userObj       = current_user() ?? [];
$currentUserId = isset($userObj['id']) ? (int)$userObj['id'] : 0;

/* If no view permission -> show access denied */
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

/* ------------------ STATE -------------------- */
$mode        = '';   // '', 'add', 'edit'
$editId      = 0;

$search      = '';
$sort        = 'name_asc';
$page        = 1;
$perPage     = 20;
$viewAll     = false;

$editing            = null;
$hasValidationError = false;
$errorMsgLocal      = '';

/* ------------------ POST handling -------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // permission guards
    if (isset($_POST['gst_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && !$canEdit) {
            set_flash('gst_error', 'You do not have permission to edit GST slabs.');
            redirect_clean_gst();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('gst_error', 'You do not have permission to add GST slabs.');
            redirect_clean_gst();
        }
    }
    if (isset($_POST['delete_id']) && !$canDelete) {
        set_flash('gst_error', 'You do not have permission to delete GST slabs.');
        redirect_clean_gst();
    }

    // Cancel
    if (isset($_POST['cancel_gst'])) {
        redirect_clean_gst();
    }

    // Save (add / edit)
    if (isset($_POST['gst_form'])) {
        $id       = (int)($_POST['id'] ?? 0);
        $valueRaw = trim($_POST['name'] ?? '');

        // client may send spaces — normalize
        $valueClean = preg_replace('/\s+/', '', $valueRaw);

        $errors = [];

        // SERVER-SIDE numeric validation: only integers allowed
        // Change regex if you want decimals instead (e.g. '/^\d+(\.\d+)?$/')
        if ($valueClean === '') {
            $errors[] = 'GST Slab Rate is required.';
        } elseif (!preg_match('/^\d+$/', $valueClean)) {
            $errors[] = 'GST Slab Rate must contain only digits (0-9).';
        } else {
            // numeric range check: 0 - 100 (common GST range). adjust as needed.
            $intVal = (int)$valueClean;
            if ($intVal < 0 || $intVal > 100) {
                $errors[] = 'GST Slab Rate must be between 0 and 100.';
            }
        }

        // Duplicate check on name (value), case-insensitive though it's digits only
        if (empty($errors)) {
            if ($id > 0) {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_crm_gstslab WHERE TRIM(name) = TRIM(?) AND id <> ?";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('si', $valueClean, $id);
            } else {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_crm_gstslab WHERE TRIM(name) = TRIM(?)";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('s', $valueClean);
            }
            $stmtDup->execute();
            $resDup = $stmtDup->get_result()->fetch_assoc();
            $stmtDup->close();
            if (!empty($resDup['cnt']) && (int)$resDup['cnt'] > 0) {
                $errors[] = 'This GST slab already exists.';
            }
        }

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(' ', $errors);
            $mode = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id' => $id,
                'name' => $valueClean,
            ];
        } else {
            if ($id > 0) {
                $sql = "UPDATE jos_crm_gstslab SET name = ?, modified_by = ? WHERE id = ?";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('sii', $valueClean, $currentUserId, $id);
                $stmt->execute();
                $stmt->close();
                set_flash('gst_flash', 'GST slab updated successfully.');
            } else {
                $sql = "INSERT INTO jos_crm_gstslab (name, created_by, modified_by) VALUES (?, ?, ?)";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('sii', $valueClean, $currentUserId, $currentUserId);
                $stmt->execute();
                $stmt->close();
                set_flash('gst_flash', 'GST slab added successfully.');
            }
            redirect_clean_gst();
        }
    }

    // Delete
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM jos_crm_gstslab WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('gst_flash', 'GST slab deleted successfully.');
        redirect_clean_gst();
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

    // Filters/pagination
    if (isset($_POST['filter_submit']) || isset($_POST['view_all']) || isset($_POST['page'])) {
        $search  = trim($_POST['search'] ?? '');
        $sort    = $_POST['sort'] ?? 'name_asc';
        $page    = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll = isset($_POST['view_all']);
    }
}

/* ------------------ EDIT record (if requested) -------------------- */
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM jos_crm_gstslab WHERE id = ?");
    $se->bind_param('i', $editId);
    $se->execute();
    $editing = $se->get_result()->fetch_assoc();
    $se->close();
    if ($editing) {
        $editing['name'] = trim($editing['name'] ?? '');
    }
}

/* ------------------ Build where clause for filters -------------------- */
$where = " WHERE 1 ";
$params = [];
$types = '';

if ($search !== '') {
    $where .= " AND t.name LIKE CONCAT('%', ?, '%') ";
    $params[] = $search;
    $types .= 's';
}

/* ------------------ Sort clause -------------------- */
switch ($sort) {
    case 'name_desc':
        $orderBy = " ORDER BY CAST(t.name AS UNSIGNED) DESC, t.name DESC ";
        break;
    case 'id_desc':
        $orderBy = " ORDER BY t.id DESC ";
        break;
    case 'id_asc':
        $orderBy = " ORDER BY t.id ASC ";
        break;
    case 'name_asc':
    default:
        // sort numerically first if values are numeric
        $orderBy = " ORDER BY CAST(t.name AS UNSIGNED) ASC, t.name ASC ";
        $sort = 'name_asc';
        break;
}

/* ------------------ Count total -------------------- */
$sqlCount = "SELECT COUNT(*) AS total FROM jos_crm_gstslab t $where";
$stmtCount = $con->prepare($sqlCount);
if (!empty($params)) {
    $stmtCount->bind_param($types, ...$params);
}
$stmtCount->execute();
$resCount = $stmtCount->get_result()->fetch_assoc();
$totalRows = (int)($resCount['total'] ?? 0);
$stmtCount->close();

/* ------------------ Pagination -------------------- */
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

/* ------------------ Fetch list -------------------- */
$baseListSql = "SELECT t.* FROM jos_crm_gstslab t $where $orderBy";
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

$rows = [];
while ($r = $resList->fetch_assoc()) {
    $r['name'] = trim($r['name'] ?? '');
    $rows[] = $r;
}
$stmtList->close();

/* ------------------ Shell variables -------------------- */
$pageTitle   = $menuMetaTitle;
$systemTitle = 'ERP Console';
$systemCode  = 'AGCM';
$user        = $userObj;
$userName    = $user['name'] ?? 'User';
$userLoginId = $user['login_id'] ?? ($user['email'] ?? ($user['mobile_no'] ?? ''));

$flashMsg = get_flash('gst_flash');
$errorMsg = get_flash('gst_error');
if ($errorMsgLocal !== '') {
    $errorMsg = $errorMsgLocal;
}

/* ------------------ Page content -------------------- */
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

    <!-- Add / Edit form -->
    <?php if ($mode === 'add' || $mode === 'edit' || $hasValidationError): ?>
        <?php
        $row = $editing ?? ['id'=>0,'name'=>''];
        ?>
        <div class="card" style="padding:24px; margin:16px 0; background:#fff; border-radius:16px;">

            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2 class="card-title" style="margin:0;"><?php echo ($mode === 'edit') ? 'Edit GST Slab' : 'Add GST Slab'; ?></h2>

                <form method="post" style="margin:0;">
                    <button type="submit" class="btn secondary" style="background:#eef6ff; color:#1f2933;">← Back to List</button>
                </form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1" style="width:100%;">
                <input type="hidden" name="gst_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <!-- center and make the input medium size -->
                <div style="display:flex; gap:20px; align-items:flex-start;">
                    <div style="flex:0 0 380px; max-width:100%;">
                        <label style="display:block; margin-bottom:8px;">GST Slab Rate<span class="req">*</span></label>
                        <input type="text" name="name" id="gst_name" class="inp"
                               maxlength="6" style="width:100%; padding:10px 12px; border-radius:8px; box-sizing:border-box;"
                               autocomplete="off" required
                               pattern="\d+"
                               title="Please enter digits only (e.g. 5, 12, 18)"
                               value="<?php echo h($row['name']); ?>">
                        <small class="muted">Enter integer value (0-100). Only digits are allowed.</small>
                    </div>
                    <!-- spacer area to keep card aligned with medium box -->
                    <div style="flex:1;"></div>
                </div>

                <div class="form-actions" style="text-align:center; margin-top:24px;">
                    <button type="submit" class="btn success" style="min-width:140px;">Save</button>
                    <button type="submit" name="cancel_gst" value="1" formnovalidate class="btn secondary" style="margin-left:8px; background:#f1f5f9; color:#111827;">
                        Cancel
                    </button>
                </div>
            </form>
        </div>

    <?php else: ?>

    <!-- Filters -->
    <div class="card" style="margin:16px 0; padding:18px; border-radius:16px; background:#fff;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
            <div class="card-title" style="font-weight:600;">Search & Filters</div>

            <?php if ($canAdd): ?>
            <form method="post" style="margin:0;">
                <input type="hidden" name="mode" value="add">
                <button type="submit" class="btn primary">+ Add</button>
            </form>
            <?php endif; ?>
        </div>

        <form method="post" class="filters-row" autocomplete="off">
            <input type="hidden" name="filter_submit" value="1">
            <input type="hidden" name="page" value="1">

            <div class="field" style="display:flex; gap:20px; align-items:center;">
                <div style="flex:0 0 380px;">
                    <label>Search</label>
                    <input type="text" name="search" class="inp" value="<?php echo h($search); ?>" placeholder="Search GST Slab" style="width:100%; padding:8px 10px; border-radius:8px;">
                </div>

                <div style="flex:0 0 220px;">
                    <label>Sort By</label>
                    <select name="sort" class="inp" style="width:100%; padding:8px 10px; border-radius:8px;">
                        <option value="name_asc"<?php if ($sort==='name_asc') echo ' selected'; ?>>Value A–Z</option>
                        <option value="name_desc"<?php if ($sort==='name_desc') echo ' selected'; ?>>Value Z–A</option>
                        <option value="id_desc"<?php if ($sort==='id_desc') echo ' selected'; ?>>Newest first</option>
                        <option value="id_asc"<?php if ($sort==='id_asc') echo ' selected'; ?>>Oldest first</option>
                    </select>
                </div>

                <div style="flex:1;">
                    <div style="margin-top:22px;">
                        <button type="submit" class="btn primary">Search</button>
                        <button type="submit" class="btn secondary" name="view_all" value="1" style="margin-left:6px; background:#eef6ff; color:#1f2933;">View All</button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- List -->
    <div class="card table-wrap" style="border-radius:16px;">
        <div class="card-title-row">
            <h2 class="card-title">GST Slabs</h2>
        </div>

        <table class="table">
            <thead>
                <tr>
                    <th>SR No</th>
                    <th>GST Slab Rate</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="3" style="text-align:center;">No GST slabs found.</td></tr>
            <?php else: $sr = $useLimit ? ($offset + 1) : 1; foreach ($rows as $d): ?>
                <tr>
                    <td><?php echo $sr++; ?></td>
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
                        <form method="post" style="display:inline; margin-left:4px;" onsubmit="return confirm('Delete this GST slab?');">
                            <input type="hidden" name="delete_id" value="<?php echo (int)$d['id']; ?>">
                            <button type="submit" class="btn danger btn-xs">Delete</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>

        <div style="display:flex; justify-content:space-between; align-items:center; margin-top:8px;">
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
                    <input type="hidden" name="search" value="<?php echo h($search); ?>">
                    <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                    <button type="submit" class="btn secondary btn-xs" style="background:#eef6ff; color:#1f2933;">Prev</button>
                </form>
                <?php endif; ?>

                <?php if ($page < $totalPages): ?>
                <form method="post">
                    <input type="hidden" name="filter_submit" value="1">
                    <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                    <input type="hidden" name="search" value="<?php echo h($search); ?>">
                    <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                    <button type="submit" class="btn secondary btn-xs" style="background:#eef6ff; color:#1f2933;">Next</button>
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
.flash-toast.error{ background:#ef4444; }
.flash-toast.show{ opacity:1; transform:translateY(0); }

/* small helpers to keep medium-sized form look consistent */
.card .inp { border:1px solid #e6e6e6; }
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

    // CLIENT-SIDE: restrict GST slab input to digits only
    var gstInput = document.getElementById('gst_name');
    if (gstInput) {
        gstInput.addEventListener('input', function (e) {
            // remove any non-digit characters
            var cleaned = this.value.replace(/\D+/g, '');
            // enforce max 3 characters (if you want max 100)
            if (cleaned.length > 3) cleaned = cleaned.slice(0, 3);
            this.value = cleaned;
        });

        // optional: prevent pasting non-digits
        gstInput.addEventListener('paste', function (e) {
            var paste = (e.clipboardData || window.clipboardData).getData('text');
            if (!/^\d+$/.test(paste)) {
                e.preventDefault();
            }
        });
    }
});
</script>

<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
