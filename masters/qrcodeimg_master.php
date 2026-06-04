<?php
// masters/qrcodeimg_master.php – QR Code Image Master (Customer ID removed)
// Uploads saved to explicit path and URL (no JPATH_ROOT)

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

function redirect_clean_qrcode() {
    header('Location: qrcodeimg_master.php');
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
 * Configurable upload paths (change here if needed)
 * -----------------------------------------------------------*/
// Filesystem path where uploaded files will be saved (must be writable by web server)
$uploads_dir = '/home/agcm89/public_html/erpconsole.agcm89.in/uploads';

// Public URL path used in links (relative to site root). Keep leading slash.
$uploads_url = '/uploads';

if (!is_dir($uploads_dir)) {
    @mkdir($uploads_dir, 0755, true);
}

/* -------------------------------------------------------------
 * MENU META + ACL
 * -----------------------------------------------------------*/
$aclMeta = erp_get_menu_meta_and_acl($con);

$menuMetaTitle  = $aclMeta['title']      ?? 'QR Code Image Master';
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
    if (isset($_POST['qrcode_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && !$canEdit) {
            set_flash('qrcode_error', 'You do not have permission to edit QR Code entries.');
            redirect_clean_qrcode();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('qrcode_error', 'You do not have permission to add QR Code entries.');
            redirect_clean_qrcode();
        }
    }

    if (isset($_POST['delete_id']) && !$canDelete) {
        set_flash('qrcode_error', 'You do not have permission to delete QR Code entries.');
        redirect_clean_qrcode();
    }

    // Cancel from add/edit
    if (isset($_POST['cancel_qrcode'])) {
        redirect_clean_qrcode();
    }

    // Save (add / edit)
    if (isset($_POST['qrcode_form'])) {
        $id       = (int)($_POST['id'] ?? 0);
        $custname = normalize_name($_POST['custname'] ?? '');
        $existing_img = $_POST['uploadimg_hidden'] ?? '';

        $errors = [];
        if ($custname === '') {
            $errors[] = 'Customer name is required.';
        }

        // Validate & handle uploaded file (optional)
        $uploaded_filename = '';
        if (!empty($_FILES['uploadimg']) && isset($_FILES['uploadimg']['tmp_name']) && $_FILES['uploadimg']['tmp_name'] !== '') {
            $f = $_FILES['uploadimg'];
            if ($f['error'] !== UPLOAD_ERR_OK) {
                $errors[] = 'Error uploading file.';
            } else {
                // Use finfo to check mime type
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($f['tmp_name']);
                $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'application/pdf' => 'pdf', 'image/jpg' => 'jpg'];
                if (!array_key_exists($mime, $allowed)) {
                    $errors[] = 'Only JPG, PNG, GIF or PDF files allowed.';
                } else {
                    // generate unique filename
                    try {
                        $rand = bin2hex(random_bytes(4));
                    } catch (Exception $e) {
                        $rand = uniqid();
                    }
                    $ext = $allowed[$mime];
                    $newname = time() . '_' . $rand . '.' . $ext;
                    $target = rtrim($uploads_dir, "/") . '/' . $newname;
                    if (!move_uploaded_file($f['tmp_name'], $target)) {
                        $errors[] = 'Failed to move uploaded file.';
                    } else {
                        $uploaded_filename = $newname;
                        @chmod($target, 0644);
                    }
                }
            }
        } else {
            // no uploaded file in request; use hidden existing value (if present)
            $uploaded_filename = $existing_img;
        }

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(' ', $errors);
            $mode = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id' => $id,
                'custname' => $custname,
                'uploadimg' => $uploaded_filename
            ];
        } else {
            if ($id > 0) {
                // fetch existing image to remove if changed
                $stmtOld = $con->prepare("SELECT uploadimg FROM jos_crm_qrcodeimg WHERE id = ?");
                $stmtOld->bind_param('i', $id);
                $stmtOld->execute();
                $resOld = $stmtOld->get_result()->fetch_assoc();
                $stmtOld->close();
                $oldimg = $resOld['uploadimg'] ?? '';

                $sql = "UPDATE jos_crm_qrcodeimg SET custname = ?, uploadimg = ? WHERE id = ?";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('ssi', $custname, $uploaded_filename, $id);
                $stmt->execute();
                $stmt->close();

                // If a new file was uploaded and there was an old file, delete the old file
                if ($uploaded_filename !== $oldimg && $oldimg) {
                    $oldpath = rtrim($uploads_dir, "/") . '/' . $oldimg;
                    if (is_file($oldpath)) @unlink($oldpath);
                }

                set_flash('qrcode_flash', 'QR Code entry updated successfully.');
            } else {
                $sql = "INSERT INTO jos_crm_qrcodeimg (custname, uploadimg) VALUES (?, ?)";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('ss', $custname, $uploaded_filename);
                $stmt->execute();
                $stmt->close();

                set_flash('qrcode_flash', 'QR Code entry added successfully.');
            }
            redirect_clean_qrcode();
        }
    }

    // Delete
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            // fetch filename to remove
            $stmt = $con->prepare("SELECT uploadimg FROM jos_crm_qrcodeimg WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $res = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $filename = $res['uploadimg'] ?? '';
            if ($filename) {
                $path = rtrim($uploads_dir, "/") . '/' . $filename;
                if (is_file($path)) @unlink($path);
            }

            $stmt2 = $con->prepare("DELETE FROM jos_crm_qrcodeimg WHERE id = ?");
            $stmt2->bind_param('i', $delId);
            $stmt2->execute();
            $stmt2->close();
        }
        set_flash('qrcode_flash', 'QR Code entry deleted successfully.');
        redirect_clean_qrcode();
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
        $searchName = trim($_POST['custname_search'] ?? '');
        $page = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll = isset($_POST['view_all']);
    }
}

/* -------------------------------------------------------------
 * If editing: load record (when mode=edit and not from validation)
 * -----------------------------------------------------------*/
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM jos_crm_qrcodeimg WHERE id = ?");
    $se->bind_param('i', $editId);
    $se->execute();
    $editing = $se->get_result()->fetch_assoc();
    $se->close();

    if ($editing) {
        $editing['custname'] = normalize_name($editing['custname'] ?? '');
    }
}

/* -------------------------------------------------------------
 * Build where clause for list (search by custname)
 * -----------------------------------------------------------*/
$where = " WHERE 1 ";
$params = [];
$types = '';

if ($searchName !== '') {
    $where .= " AND t.custname LIKE CONCAT('%', ?, '%') ";
    $params[] = $searchName;
    $types .= 's';
}

/* -------------------------------------------------------------
 * Sort & Count
 * -----------------------------------------------------------*/
$orderBy = " ORDER BY t.id ASC ";

$sqlCount = "SELECT COUNT(*) AS total FROM jos_crm_qrcodeimg t $where";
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
$baseListSql = "SELECT t.* FROM jos_crm_qrcodeimg t $where $orderBy";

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

$qrcodes = [];
while ($row = $resList->fetch_assoc()) {
    $row['custname'] = normalize_name($row['custname'] ?? '');
    $qrcodes[] = $row;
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

$flashMsg = get_flash('qrcode_flash');
$errorMsg = get_flash('qrcode_error');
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
        $row = $editing ?? ['id' => 0, 'custname' => '', 'uploadimg' => ''];
        ?>
        <div class="card" style="padding:24px 28px; margin:16px 0; background:#ffffff; border-radius:16px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2 class="card-title" style="margin:0;">
                    <?php echo ($mode === 'edit') ? 'Edit QR Code Image' : 'Add QR Code Image'; ?>
                </h2>

                <form method="post" style="margin:0;">
                    <button type="submit" class="btn secondary" style="background:#e5f0ff; color:#1f2933;">
                        ← Back to List
                    </button>
                </form>
            </div>

            <form method="post" enctype="multipart/form-data" autocomplete="off" data-show-loader="1" style="width:100%;">
                <input type="hidden" name="qrcode_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div style="display:grid; grid-template-columns:1fr; gap:12px;">
                    <div class="field">
                        <label>Customer Name <span class="req">*</span></label>
                        <input type="text" name="custname" class="inp" maxlength="200" style="width:100%; text-transform:uppercase;"
                               required value="<?php echo h($row['custname']); ?>">
                        <small class="muted">Will be stored in UPPERCASE.</small>
                    </div>

                    <div class="field">
                        <label>Upload Image / PDF</label>
                        <?php if (!empty($row['uploadimg'])):
                            $imgUrl = rtrim($uploads_url, '/') . '/' . $row['uploadimg'];
                        ?>
                            <div style="margin-bottom:8px;">
                                <a href="<?php echo h($imgUrl); ?>" target="_blank">View current file</a> &nbsp;
                                <span class="muted">(Upload a new file to replace)</span>
                            </div>
                        <?php endif; ?>

                        <input type="file" name="uploadimg" accept=".jpg,.jpeg,.png,.gif,.pdf">
                        <input type="hidden" name="uploadimg_hidden" value="<?php echo h($row['uploadimg']); ?>">
                        <small class="muted">Allowed: JPG, PNG, GIF, PDF. Leave empty to keep existing file.</small>
                    </div>
                </div>

                <div class="form-actions" style="text-align:center; margin-top:20px;">
                    <button type="submit" class="btn success" style="min-width:140px;">Save</button>
                    <button type="submit" name="cancel_qrcode" value="1" formnovalidate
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
                    <button type="submit" class="btn primary">+ Add QR Code Image</button>
                </form>
                <?php endif; ?>
            </div>

            <form method="post" class="filters-row" autocomplete="off">
                <input type="hidden" name="filter_submit" value="1">
                <input type="hidden" name="page" value="1">

                <div style="display:flex; gap:12px; align-items:end;">
                    <div class="field">
                        <label>Customer Name</label>
                        <input type="text" name="custname_search" class="inp" placeholder="Search by name" value="<?php echo h($searchName); ?>">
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
                <h2 class="card-title">QR Code Image List</h2>
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th>SR No</th>
                        <th>Customer Name</th>
                        <th>QR Code Image</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($qrcodes)): ?>
                    <tr>
                        <td colspan="4" style="text-align:center;">No records found.</td>
                    </tr>
                <?php else: ?>
                    <?php $sr = $useLimit ? ($offset + 1) : 1; foreach ($qrcodes as $d): ?>
                        <tr>
                            <td><?php echo $sr++; ?></td>
                            <td><?php echo h($d['custname']); ?></td>
                            <td>
                                <?php if (!empty($d['uploadimg'])):
                                    $url = rtrim($uploads_url, '/') . '/' . $d['uploadimg'];
                                ?>
                                    <a href="<?php echo h($url); ?>" target="_blank">View Image</a>
                                <?php else: ?>
                                    <span class="muted">No file</span>
                                <?php endif; ?>
                            </td>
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
                                      onsubmit="return confirm('Delete this QR Code entry?');">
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
                            <input type="hidden" name="custname_search" value="<?php echo h($searchName); ?>">
                            <button type="submit" class="btn secondary btn-xs"
                                    style="margin-left:4px; background:#e5f0ff; color:#1f2933;">Prev</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                            <input type="hidden" name="custname_search" value="<?php echo h($searchName); ?>">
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
