<?php
// masters/quotationconfig.php – Quotation Subject Master (single page, clean URL, POST-only)
// Title field changed to dropdown sourced from jos_quotation_subtitle.
// QType removed.

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* --- Helpers --- */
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
function redirect_clean_qconfig() {
    header('Location: quotationconfig.php');
    exit;
}
function normalize_upper($str) {
    $s = preg_replace('/\s+/', ' ', trim($str ?? ''));
    if (function_exists('mb_strtoupper')) return mb_strtoupper($s, 'UTF-8');
    return strtoupper($s);
}

/* -------------------------------------------------------------
 * MENU META + ACL (common helper)
 * -----------------------------------------------------------*/
$aclMeta = erp_get_menu_meta_and_acl($con);

$menuMetaTitle  = $aclMeta['title']      ?? 'Quotation Subject Master';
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
 * Load subtitle options (from jos_quotation_subtitle)
 * -----------------------------------------------------------*/
$subtitles = [];
$st = $con->prepare("SELECT id, title FROM jos_quotation_subtitle ORDER BY id ASC");
if ($st) {
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        $subtitles[] = $r;
    }
    $st->close();
}

/* -------------------------------------------------------------
 * STATE
 * -----------------------------------------------------------*/
$mode        = '';   // '', 'add', 'edit'
$editId      = 0;

$searchTitle = '';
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
    if (isset($_POST['qconfig_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && !$canEdit) {
            set_flash('qconfig_error', 'You do not have permission to edit quotation subjects.');
            redirect_clean_qconfig();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('qconfig_error', 'You do not have permission to add quotation subjects.');
            redirect_clean_qconfig();
        }
    }

    if (isset($_POST['delete_id']) && !$canDelete) {
        set_flash('qconfig_error', 'You do not have permission to delete quotation subjects.');
        redirect_clean_qconfig();
    }

    // Cancel from add/edit
    if (isset($_POST['cancel_qconfig'])) {
        redirect_clean_qconfig();
    }

    // Save (add / edit)
    if (isset($_POST['qconfig_form'])) {
        $id       = (int)($_POST['id'] ?? 0);

        // If user selected a subtitle id, fetch that title; otherwise allow custom title
        $subtitle_id = (int)($_POST['subtitle_id'] ?? 0);
        $custom_title_raw = trim($_POST['custom_title'] ?? '');

        if ($subtitle_id > 0) {
            $stmtS = $con->prepare("SELECT title FROM jos_quotation_subtitle WHERE id = ?");
            $stmtS->bind_param('i', $subtitle_id);
            $stmtS->execute();
            $resS = $stmtS->get_result()->fetch_assoc();
            $stmtS->close();
            $titleRaw = $resS['title'] ?? '';
        } else {
            $titleRaw = $custom_title_raw;
        }

        $subjectRaw  = $_POST['subject'] ?? '';
        $descRaw     = $_POST['description'] ?? '';

        // Normalize to uppercase and clean whitespace
        $title   = normalize_upper($titleRaw);
        $subject = normalize_upper($subjectRaw);
        $description = normalize_upper($descRaw);

        // Validation
        $errors = [];
        if ($title === '') $errors[] = 'Quotation Title is required.';
        if (mb_strlen($title) > 255) $errors[] = 'Title cannot exceed 255 characters.';
        if (mb_strlen($subject) > 1024) $errors[] = 'Subject is too long.';
        if (mb_strlen($description) > 4000) $errors[] = 'Description is too long.';

        // Duplicate check on title (case-insensitive)
        if (empty($errors)) {
            if ($id > 0) {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_crm_quotation_config WHERE UPPER(TRIM(title)) = UPPER(TRIM(?)) AND id <> ?";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('si', $title, $id);
            } else {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_crm_quotation_config WHERE UPPER(TRIM(title)) = UPPER(TRIM(?))";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('s', $title);
            }
            $stmtDup->execute();
            $resDup = $stmtDup->get_result()->fetch_assoc();
            $stmtDup->close();

            if (!empty($resDup['cnt']) && (int)$resDup['cnt'] > 0) {
                $errors[] = 'This quotation title already exists.';
            }
        }

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(' ', $errors);
            $mode = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id' => $id,
                'subtitle_id' => $subtitle_id,
                'title' => $title,
                'subject' => $subject,
                'description' => $description,
            ];
        } else {
            if ($id > 0) {
                $sql = "UPDATE jos_crm_quotation_config SET title = ?, subject = ?, description = ? WHERE id = ?";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('sssi', $title, $subject, $description, $id);
                $stmt->execute();
                $stmt->close();
                set_flash('qconfig_flash', 'Quotation subject updated successfully.');
            } else {
                $sql = "INSERT INTO jos_crm_quotation_config (title, subject, description) VALUES (?, ?, ?)";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('sss', $title, $subject, $description);
                $stmt->execute();
                $stmt->close();
                set_flash('qconfig_flash', 'Quotation subject added successfully.');
            }
            redirect_clean_qconfig();
        }
    }

    // Delete
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM jos_crm_quotation_config WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('qconfig_flash', 'Quotation subject deleted successfully.');
        redirect_clean_qconfig();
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
        $searchTitle = trim($_POST['title_search'] ?? '');
        $page = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll = isset($_POST['view_all']);
    }
}

/* -------------------------------------------------------------
 * If editing: load record (when mode=edit and not from validation)
 * -----------------------------------------------------------*/
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM jos_crm_quotation_config WHERE id = ?");
    $se->bind_param('i', $editId);
    $se->execute();
    $editing = $se->get_result()->fetch_assoc();
    $se->close();

    if ($editing) {
        // Try to find matching subtitle id (if any) by title
        $editing['title'] = normalize_upper($editing['title'] ?? '');
        $editing['subject'] = normalize_upper($editing['subject'] ?? '');
        $editing['description'] = normalize_upper($editing['description'] ?? '');

        // Map subtitle id if title matches a subtitle row
        $editing['subtitle_id'] = 0;
        foreach ($subtitles as $s) {
            if (normalize_upper($s['title']) === $editing['title']) {
                $editing['subtitle_id'] = (int)$s['id'];
                break;
            }
        }
    }
}

/* -------------------------------------------------------------
 * Build where clause for list (search by title)
 * -----------------------------------------------------------*/
$where = " WHERE 1 ";
$params = [];
$types = '';

if ($searchTitle !== '') {
    $where .= " AND t.title LIKE CONCAT('%', ?, '%') ";
    $params[] = $searchTitle;
    $types .= 's';
}

/* -------------------------------------------------------------
 * Sort & Count
 * -----------------------------------------------------------*/
$orderBy = " ORDER BY t.id ASC ";

$sqlCount = "SELECT COUNT(*) AS total FROM jos_crm_quotation_config t $where";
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
$baseListSql = "SELECT t.* FROM jos_crm_quotation_config t $where $orderBy";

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

$qconfigs = [];
while ($row = $resList->fetch_assoc()) {
    $row['title'] = normalize_upper($row['title'] ?? '');
    $row['subject'] = normalize_upper($row['subject'] ?? '');
    $row['description'] = normalize_upper($row['description'] ?? '');
    $qconfigs[] = $row;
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

$flashMsg = get_flash('qconfig_flash');
$errorMsg = get_flash('qconfig_error');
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
        $row = $editing ?? ['id' => 0, 'subtitle_id' => 0, 'title' => '', 'subject' => '', 'description' => ''];
        ?>
        <div class="card" style="padding:24px 28px; margin:16px 0; background:#ffffff; border-radius:16px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2 class="card-title" style="margin:0;">
                    <?php echo ($mode === 'edit') ? 'Edit Quotation Subject' : 'Add Quotation Subject'; ?>
                </h2>

                <form method="post" style="margin:0;">
                    <button type="submit" class="btn secondary" style="background:#e5f0ff; color:#1f2933;">
                        ← Back to List
                    </button>
                </form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1" style="width:100%;" id="qconfig-form">
                <input type="hidden" name="qconfig_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:12px;">

                    <div class="field">
                        <label>Quotation Title <span class="req">*</span></label>
                        <select name="subtitle_id" id="subtitle_id" class="inp" style="width:100%;">
                            <option value="0">-- Select Quotation Title --</option>
                            <?php foreach ($subtitles as $s): ?>
                                <option value="<?php echo (int)$s['id']; ?>"
                                    <?php echo ((int)($row['subtitle_id'] ?? 0) === (int)$s['id']) ? 'selected' : ''; ?>>
                                    <?php echo h(normalize_upper($s['title'])); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="muted">Choose an existing subtitle. To enter a custom title, choose the blank option below.</small>
                    </div>

                    <div class="field" id="custom-title-field" style="display:<?php echo ((int)($row['subtitle_id'] ?? 0)===0) ? 'block' : 'none'; ?>;">
                        <label>Custom Title <span class="req">*</span></label>
                        <input type="text" name="custom_title" id="custom_title" class="inp" maxlength="255" style="width:100%; text-transform:uppercase;"
                               value="<?php echo h(($row['subtitle_id']==0) ? ($row['title'] ?? '') : ''); ?>">
                        <small class="muted">If you didn't select an existing title, type one here.</small>
                    </div>

                    <div class="field">
                        <label>Subject</label>
                        <textarea name="subject" rows="3" class="inp" style="width:100%; text-transform:uppercase;"><?php echo h($row['subject']); ?></textarea>
                    </div>

                    <div class="field" style="grid-column:1 / -1;">
                        <label>Description</label>
                        <textarea name="description" rows="6" class="inp" style="width:100%; text-transform:uppercase;"><?php echo h($row['description']); ?></textarea>
                        <small class="muted">This will be saved in uppercase.</small>
                    </div>
                </div>

                <div class="form-actions" style="text-align:center; margin-top:20px;">
                    <button type="submit" class="btn success" style="min-width:140px;">Save</button>
                    <button type="submit" name="cancel_qconfig" value="1" formnovalidate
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
                    <button type="submit" class="btn primary">+ Add Quotation Subject</button>
                </form>
                <?php endif; ?>
            </div>

            <form method="post" class="filters-row" autocomplete="off">
                <input type="hidden" name="filter_submit" value="1">
                <input type="hidden" name="page" value="1">

                <div style="display:flex; gap:12px; align-items:end;">
                    <div class="field">
                        <label>Title</label>
                        <input type="text" name="title_search" class="inp" placeholder="Search by title" value="<?php echo h($searchTitle); ?>">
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
                <h2 class="card-title">Quotation Subject List</h2>
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th>SR No</th>
                        <th>Title</th>
                        <th>Subject</th>
                        <th>Description</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($qconfigs)): ?>
                    <tr>
                        <td colspan="5" style="text-align:center;">No records found.</td>
                    </tr>
                <?php else: ?>
                    <?php $sr = $useLimit ? ($offset + 1) : 1; foreach ($qconfigs as $d): ?>
                        <tr>
                            <td><?php echo $sr++; ?></td>
                            <td><?php echo h($d['title']); ?></td>
                            <td><?php echo h($d['subject']); ?></td>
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
                                <form method="post" style="display:inline; margin-left:4px;"
                                      onsubmit="return confirm('Delete this quotation subject?');">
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
                            <input type="hidden" name="title_search" value="<?php echo h($searchTitle); ?>">
                            <button type="submit" class="btn secondary btn-xs"
                                    style="margin-left:4px; background:#e5f0ff; color:#1f2933;">Prev</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                            <input type="hidden" name="title_search" value="<?php echo h($searchTitle); ?>">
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

    // show/hide custom title field based on subtitle select
    var select = document.getElementById('subtitle_id');
    var customField = document.getElementById('custom-title-field');

    if (select) {
        select.addEventListener('change', function () {
            if (parseInt(this.value, 10) === 0) {
                customField.style.display = 'block';
            } else {
                customField.style.display = 'none';
            }
        });
    }
});
</script>

<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
