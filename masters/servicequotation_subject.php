<?php


ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);


// masters/servicequotation_subject.php
// Service Quotation Subject master using the same template/CSS conventions as leadnature.php
// Dropdowns for qtype and title when master tables exist. Uppercase storage.

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* -------------------------------------------------------------
 * Local helpers (same as leadnature.php)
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

function redirect_clean_sq() {
    header('Location: servicequotation_subject.php');
    exit;
}

function normalize_upper($val) {
    $v = preg_replace('/\s+/', ' ', trim($val ?? ''));
    if (function_exists('mb_strtoupper')) {
        return mb_strtoupper($v, 'UTF-8');
    }
    return strtoupper($v);
}


if (!function_exists('mysqli_bind_params')) {
    function mysqli_bind_params($stmt, $types, $params) {
        $bind = [];
        $bind[] = $types;

        foreach ($params as $k => $v) {
            $bind[$k + 1] = &$params[$k];
        }

        call_user_func_array([$stmt, 'bind_param'], $bind);
    }
}

/* -------------------------------------------------------------
 * MENU META + ACL (common helper)
 * -----------------------------------------------------------*/
$aclMeta = function_exists('erp_get_menu_meta_and_acl')
    ? erp_get_menu_meta_and_acl($con)
    : [];

$menuMetaTitle  = $aclMeta['title']      ?? 'Service Quotation Subject';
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
 * STATE & defaults
 * -----------------------------------------------------------*/
$mode        = '';   // '', 'add', 'edit'
$editId      = 0;

$searchTitle   = '';
$searchSubject = '';
$page        = 1;
$perPage     = 20;
$viewAll     = false;

$editing            = null;
$hasValidationError = false;
$errorMsgLocal      = '';

/* -------------------------------------------------------------
 * Load qtypes (dropdown) from jos_crm_servicequotationtype
 * NOTE: table column here is qtype (not name)
 * -----------------------------------------------------------*/
$qtypes = [];
$qtypeTableExists = false;
$res = $con->query("SHOW TABLES LIKE 'jos_crm_servicequotationtype'");
if ($res && $res->num_rows) {
    $qtypeTableExists = true;
    $stmt = $con->prepare("SELECT id, qtype FROM jos_crm_servicequotationtype ORDER BY id ASC");
    if ($stmt) {
      $stmt->execute();
$stmt->bind_result($qid, $qqtype);

while ($stmt->fetch()) {
    $qtypes[$qid] = normalize_upper($qqtype);
}
$stmt->close();

    }
}

/* -------------------------------------------------------------
 * Load title master from jos_servicequotation_subtitle (you said this is the table)
 * -----------------------------------------------------------*/
$titles = [];
$titleTableExists = false;
$resT = $con->query("SHOW TABLES LIKE 'jos_servicequotation_subtitle'");
if ($resT && $resT->num_rows) {
    $titleTableExists = true;
    $stmtT = $con->prepare("SELECT id, name FROM jos_servicequotation_subtitle ORDER BY id ASC");
    if ($stmtT) {
       $stmtT->execute();
$stmtT->bind_result($tid, $tname);

while ($stmtT->fetch()) {
    $titles[$tid] = normalize_upper($tname);
}
$stmtT->close();

    }
}

/* -------------------------------------------------------------
 * POST handling (save / delete / mode / filters)
 * -----------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Permission guards
    if (isset($_POST['sq_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && !$canEdit) {
            set_flash('sq_error', 'You do not have permission to edit service quotation subjects.');
            redirect_clean_sq();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('sq_error', 'You do not have permission to add service quotation subjects.');
            redirect_clean_sq();
        }
    }

    if (isset($_POST['delete_id']) && !$canDelete) {
        set_flash('sq_error', 'You do not have permission to delete service quotation subjects.');
        redirect_clean_sq();
    }

    // Cancel from add/edit
    if (isset($_POST['cancel_sq'])) {
        redirect_clean_sq();
    }

    // Save (add / edit)
    if (isset($_POST['sq_form'])) {
        $id         = (int)($_POST['id'] ?? 0);
        $qtypeRaw   = $_POST['qtype'] ?? '';
        $titleRaw   = $_POST['title'] ?? '';
        $subjectRaw = $_POST['subject'] ?? '';
        $descRaw    = $_POST['description'] ?? '';

        // Normalize text fields to uppercase
        $subject = normalize_upper($subjectRaw);
        $description = normalize_upper($descRaw);

        // Decide whether to store ids or text
        if ($qtypeTableExists && ctype_digit((string)$qtypeRaw)) {
            $qtypeStore = $qtypeRaw;
        } else {
            $qtypeStore = normalize_upper($qtypeRaw);
        }

        if ($titleTableExists && ctype_digit((string)$titleRaw)) {
            $titleStore = $titleRaw;
        } else {
            $titleStore = normalize_upper($titleRaw);
        }

        // Validation
        $errors = [];
        if ($qtypeStore === '') $errors[] = 'Service Quotation Type is required.';
        if ($titleStore === '') $errors[] = 'Service Quotation Title is required.';
       $strlen = function($v){
    return function_exists('mb_strlen') ? mb_strlen($v, 'UTF-8') : strlen($v);
};

if ($strlen($subject) > 255) {
    $errors[] = 'Subject cannot exceed 255 characters.';
}
if ($strlen($description) > 2000) {
    $errors[] = 'Description too long.';
}

// Duplicate check (qtype+title)
if (empty($errors)) {

    if ($id > 0) {
        // EDIT
        if ($qtypeTableExists && ctype_digit((string)$qtypeStore) &&
            $titleTableExists && ctype_digit((string)$titleStore)) {

            $sqlDup = "SELECT COUNT(*) AS cnt
                       FROM jos_crm_servicequotation_config
                       WHERE qtype = ? AND title = ? AND id <> ?";
            $stmtDup = $con->prepare($sqlDup);

            $qt = $qtypeStore;
            $tt = $titleStore;
            $ii = $id;

            $stmtDup->bind_param('ssi', $qt, $tt, $ii);

        } else {
            $sqlDup = "SELECT COUNT(*) AS cnt
                       FROM jos_crm_servicequotation_config
                       WHERE UPPER(TRIM(qtype)) = UPPER(TRIM(?))
                         AND UPPER(TRIM(title)) = UPPER(TRIM(?))
                         AND id <> ?";
            $stmtDup = $con->prepare($sqlDup);

            $qt = $qtypeStore;
            $tt = $titleStore;
            $ii = $id;

            $stmtDup->bind_param('ssi', $qt, $tt, $ii);
        }

    } else {
        // ADD  ✅ THIS WAS MISSING
        $sqlDup = "SELECT COUNT(*) AS cnt
                   FROM jos_crm_servicequotation_config
                   WHERE UPPER(TRIM(qtype)) = UPPER(TRIM(?))
                     AND UPPER(TRIM(title)) = UPPER(TRIM(?))";
        $stmtDup = $con->prepare($sqlDup);

        $qt = $qtypeStore;
        $tt = $titleStore;

        $stmtDup->bind_param('ss', $qt, $tt);
    }

    if (!$stmtDup) {
        set_flash('sq_error', 'Database error during duplicate check.');
        redirect_clean_sq();
    }

    $stmtDup->execute();
    $stmtDup->bind_result($cnt);
    $stmtDup->fetch();
    $stmtDup->close();

    if ((int)$cnt > 0) {
        $errors[] = 'A subject with this Title and Type already exists.';
    }
}

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(' ', $errors);
            $mode = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id' => $id,
                'qtype' => $qtypeRaw,
                'title' => $titleRaw,
                'subject' => $subjectRaw,
                'description' => $descRaw,
            ];
        } else {
            if ($id > 0) {
                $sql = "UPDATE jos_crm_servicequotation_config SET qtype = ?, title = ?, subject = ?, description = ? WHERE id = ?";
                $stmt = $con->prepare($sql);
                $qt = $qtypeStore;
                $tt = $titleStore;
                $sb = $subject;
                $ds = $description;
                $ii = $id;
                
                $stmt->bind_param('ssssi', $qt, $tt, $sb, $ds, $ii);

                $stmt->execute();
                $stmt->close(); 
                
                
                set_flash('sq_flash', 'Service Quotation Subject updated successfully.');
            } else {
                $sql = "INSERT INTO jos_crm_servicequotation_config (qtype, title, subject, description) VALUES (?, ?, ?, ?)";
                $stmt = $con->prepare($sql);
                $stmt = $con->prepare($sql);

                $qt = $qtypeStore;
                $tt = $titleStore;
                $sb = $subject;
                $ds = $description;
                
                $stmt->bind_param('ssss', $qt, $tt, $sb, $ds);
                $stmt->execute();
                $stmt->close();
                
                set_flash('sq_flash', 'Service Quotation Subject added successfully.');

            }
            redirect_clean_sq();
        }
    }

    // Delete
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM jos_crm_servicequotation_config WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('sq_flash', 'Service Quotation Subject deleted successfully.');
        redirect_clean_sq();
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
        $searchSubject = trim($_POST['subject_search'] ?? '');
        $page = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll = isset($_POST['view_all']);
    }
}

/* -------------------------------------------------------------
 * If editing: load record (when mode=edit and not from validation)
 * -----------------------------------------------------------*/
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM jos_crm_servicequotation_config WHERE id = ?");
    $se->bind_param('i', $editId);
    $se->execute();
    //$editing = $se->get_result()->fetch_assoc();
    
    $se->bind_result(
    $eid, $eqtype, $etitle, $esubject, $edescription
);
$se->fetch();

$editing = [
    'id' => $eid,
    'qtype' => $eqtype,
    'title' => $etitle,
    'subject' => $esubject,
    'description' => $edescription
];

    $se->close();

    if ($editing) {
        $editing['qtype'] = $editing['qtype'] ?? '';
        $editing['title'] = $editing['title'] ?? '';
        $editing['subject'] = $editing['subject'] ?? '';
        $editing['description'] = $editing['description'] ?? '';
    }
}

/* -------------------------------------------------------------
 * Build where clause for list (search by title/subject)
 * -----------------------------------------------------------*/
$where = " WHERE 1 ";
$params = [];
$types = '';

if ($searchTitle !== '') {
    $where .= " AND t.title LIKE CONCAT('%', ?, '%') ";
    $params[] = $searchTitle;
    $types .= 's';
}
if ($searchSubject !== '') {
    $where .= " AND t.subject LIKE CONCAT('%', ?, '%') ";
    $params[] = $searchSubject;
    $types .= 's';
}

/* -------------------------------------------------------------
 * Sort & Count
 * -----------------------------------------------------------*/
$orderBy = " ORDER BY t.id ASC ";

$sqlCount = "SELECT COUNT(*) AS total FROM jos_crm_servicequotation_config t $where";
$stmtCount = $con->prepare($sqlCount);
if (!$stmtCount) {
    die('SQL ERROR (COUNT): ' . $con->error);
}

if (!empty($params)) {
    mysqli_bind_params($stmtCount, $types, $params);

}
$stmtCount->execute();

$stmtCount->bind_result($totalRows);
$stmtCount->fetch();
$totalRows = (int)$totalRows;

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
$baseListSql = "SELECT t.* FROM jos_crm_servicequotation_config t $where $orderBy";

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
if (!$stmtList) {
    die('SQL ERROR (LIST): ' . $con->error);
}

/* ✅ BIND FIRST */
mysqli_bind_params($stmtList, $typesList, $paramsList);

/* ✅ EXECUTE */
$stmtList->execute();

/* ✅ BIND RESULT */
$stmtList->bind_result(
    $lid,
    $lqtype,
    $ltitle,
    $lsubject,
    $ldescription
);

$list = [];
while ($stmtList->fetch()) {

    $display = [
        'id' => $lid,
        'qtype' => $lqtype,
        'title' => $ltitle,
        'subject' => $lsubject,
        'description' => $ldescription,
    ];

    // qtype display
    if ($qtypeTableExists && isset($qtypes[$lqtype])) {
        $display['qtype_display'] = $qtypes[$lqtype];
    } else {
        $display['qtype_display'] = normalize_upper($lqtype);
    }

    // title display
    if ($titleTableExists && isset($titles[$ltitle])) {
        $display['title_display'] = $titles[$ltitle];
    } else {
        $display['title_display'] = normalize_upper($ltitle);
    }

    $display['subject_display'] = $lsubject;
    $display['description_display'] = $ldescription;

    $list[] = $display;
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

$flashMsg = get_flash('sq_flash');
$errorMsg = get_flash('sq_error');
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
        $row = $editing ?? ['id' => 0, 'qtype' => '', 'title' => '', 'subject' => '', 'description' => ''];
        ?>
        <div class="card" style="padding:24px 28px; margin:16px 0; background:#ffffff; border-radius:16px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2 class="card-title" style="margin:0;">
                    <?php echo ($mode === 'edit') ? 'Edit Service Quotation Subject' : 'Add Service Quotation Subject'; ?>
                </h2>

                <form method="post" style="margin:0;">
                    <button type="submit" class="btn secondary" style="background:#e5f0ff; color:#1f2933;">
                        ← Back to List
                    </button>
                </form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1" style="width:100%;">
                <input type="hidden" name="sq_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                    <div class="field">
                        <label>Quotation Types<span class="req">*</span></label>
                        <?php if ($qtypeTableExists): ?>
                            <select name="qtype" class="inp" required style="width:100%; text-transform:uppercase;">
                                <option value="">Select Quotation Type</option>
                                <?php foreach ($qtypes as $k=>$v): ?>
                                    <option value="<?php echo h($k); ?>" <?php echo ((string)$row['qtype'] === (string)$k) ? 'selected' : ''; ?>>
                                        <?php echo h($v); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input type="text" name="qtype" required class="inp" placeholder="Type ID or Name" value="<?php echo h($row['qtype']); ?>" style="width:100%; text-transform:uppercase;">
                            <small class="muted">No types table found — enter type id or name.</small>
                        <?php endif; ?>
                    </div>

                    <div class="field">
                        <label>Service Quotation Title<span class="req">*</span></label>
                        <?php if ($titleTableExists): ?>
                            <select name="title" class="inp" required style="width:100%; text-transform:uppercase;">
                                <option value="">Select Service Quotation Title</option>
                                <?php foreach ($titles as $k=>$v): ?>
                                    <option value="<?php echo h($k); ?>" <?php echo ((string)$row['title'] === (string)$k) ? 'selected' : ''; ?>>
                                        <?php echo h($v); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input type="text" name="title" class="inp" maxlength="200" style="width:100%; text-transform:uppercase;"
                                   required value="<?php echo h($row['title']); ?>">
                            <small class="muted">Title master not found — type a title (saved uppercase).</small>
                        <?php endif; ?>
                    </div>
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:12px;">
                    <div class="field">
                        <label>Subject</label>
                        <input type="text" name="subject" class="inp" maxlength="255" style="width:100%; text-transform:uppercase;"
                               value="<?php echo h($row['subject']); ?>">
                    </div>

                    <div class="field">
                        <label>Description</label>
                        <textarea name="description" rows="6" class="inp" style="width:100%; text-transform:uppercase;"><?php echo h($row['description']); ?></textarea>
                    </div>
                </div>

                <div class="form-actions" style="text-align:center; margin-top:20px;">
                    <button type="submit" class="btn success" style="min-width:140px;">Save</button>
                    <button type="submit" name="cancel_sq" value="1" formnovalidate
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
                    <button type="submit" class="btn primary">+ Add Service Quotation Subject</button>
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

                    <div class="field">
                        <label>Subject</label>
                        <input type="text" name="subject_search" class="inp" placeholder="Search by subject" value="<?php echo h($searchSubject); ?>">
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
                <h2 class="card-title">Service Quotation Subjects</h2>
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th>SR No</th>
                        <th>Service Quotation Type</th>
                        <th>Title</th>
                        <th>Subject</th>
                        <th>Description</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($list)): ?>
                    <tr>
                        <td colspan="6" style="text-align:center;">No records found.</td>
                    </tr>
                <?php else: ?>
                    <?php $sr = $useLimit ? ($offset + 1) : 1; foreach ($list as $d): ?>
                        <tr>
                            <td><?php echo $sr++; ?></td>
                            <td><?php echo h($d['qtype_display']); ?></td>
                            <td><?php echo h($d['title_display']); ?></td>
                            <td><?php echo h($d['subject_display']); ?></td>
                            <td><?php echo h($d['description_display']); ?></td>
                            <td style="text-align:right; white-space:nowrap;">
                                <?php if ($canEdit): ?>
                                <form method="post" style="display:inline; margin-left:6px;">
                                    <input type="hidden" name="mode" value="edit">
                                    <input type="hidden" name="edit_id" value="<?php echo (int)$d['id']; ?>">
                                    <button type="submit" class="btn primary btn-xs" aria-label="Edit record <?php echo (int)$d['id']; ?>">Edit</button>
                                </form>
                                <?php endif; ?>

                                <?php if ($canDelete): ?>
                                <form method="post" style="display:inline; margin-left:6px;"
                                      onsubmit="return confirm('Delete this record?');">
                                    <input type="hidden" name="delete_id" value="<?php echo (int)$d['id']; ?>">
                                    <button type="submit" class="btn danger btn-xs" aria-label="Delete record <?php echo (int)$d['id']; ?>">Delete</button>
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
                            <input type="hidden" name="subject_search" value="<?php echo h($searchSubject); ?>">
                            <button type="submit" class="btn secondary btn-xs"
                                    style="margin-left:4px; background:#e5f0ff; color:#1f2933;">Prev</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                            <input type="hidden" name="title_search" value="<?php echo h($searchTitle); ?>">
                            <input type="hidden" name="subject_search" value="<?php echo h($searchSubject); ?>">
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
/* Toast */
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
    box-shadow:0 6px 18px rgba(15,23,42,0.08);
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

/* Inputs */
.inp {
    padding:10px 12px;
    border:1px solid #e6edf3;
    border-radius:8px;
    font-size:14px;
    background:#fff;
    box-sizing:border-box;
}

/* Buttons (pill style) */
.btn {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:8px;
    padding:6px 12px;
    border-radius:999px;
    border:0;
    cursor:pointer;
    font-weight:600;
    font-size:13px;
    transition:all .12s ease;
    box-shadow: 0 2px 6px rgba(15,23,42,0.04);
    line-height:1;
}

/* primary blue — matches screenshot */
.btn.primary {
    background:#0b74b7;
    color:#fff;
}

/* danger red */
.btn.danger {
    background:#ef4444;
    color:#fff;
}

/* secondary light */
.btn.secondary {
    background:#eaf3ff;
    color:#0f1724;
}

/* success green (used in form) */
.btn.success {
    background:#16a34a;
    color:#fff;
}

/* tiny variant for table actions */
.btn-xs {
    padding:6px 10px;
    font-size:13px;
    border-radius:999px;
    min-width:58px;
    height:34px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
}

/* hover / focus */
.btn:hover { transform:translateY(-1px); box-shadow:0 8px 20px rgba(15,23,42,0.06); }
.btn:focus { outline:3px solid rgba(11,116,183,0.14); outline-offset:2px; }

/* Table */
.table { width:100%; border-collapse:collapse; }
.table thead th { text-align:left; padding:12px 10px; color:#334155; font-weight:700; }
.table th, .table td { padding:12px 10px; border-bottom:1px solid #f1f5f9; vertical-align:middle; font-size:14px; }

/* row backgrounds similar to screenshot:
   - first visible row highlighted bluish
   - alternating subtle grey/white rows
*/
.table tbody tr:nth-child(1) td {
    background: rgba(11,116,183,0.06);
}
.table tbody tr:nth-child(odd) td {
    background: #ffffff;
}
.table tbody tr:nth-child(even) td {
    background: #fbfdff;
}

/* Action cell spacing */
.table td[style*="text-align:right"] { vertical-align:middle; }
.table td form { display:inline-block; margin-left:6px; }

/* Smaller font for muted text */
.req { color:#e11d48; margin-left:4px; }
.muted { font-size:12px; color:#6b7280; }

/* Card style */
.card { background:#fff; padding:16px; border-radius:12px; box-shadow:0 6px 18px rgba(15,23,42,0.02); }

/* responsive tweaks */
@media (max-width:900px){
    .card { padding:12px; }
    .table th, .table td { padding:8px; font-size:13px; }
    .btn { padding:6px 10px; font-size:13px; }
    .btn-xs { padding:6px 8px; font-size:13px; min-width:50px; height:32px; }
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

    // ensure uppercase typing on fields with text-transform
    var uppers = document.querySelectorAll('input[style*="text-transform:uppercase"], textarea[style*="text-transform:uppercase"]');
    uppers.forEach(function(el){
        el.addEventListener('input', function(){
            this.value = this.value.toUpperCase();
        });
    });
});
</script>

<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';

