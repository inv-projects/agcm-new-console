<?php
// masters/create_user.php – Admin Users Master (single page, clean URL, POST-only)
// UPDATED:
// ✅ Role stored as role_id (jos_admin_roles.id)
// ✅ List JOIN to show role name
// ✅ Duplicate validation FIXED: on EDIT it will NOT flag same user (id <> current id)
// ✅ col_exists() uses INFORMATION_SCHEMA (no SHOW COLUMNS params issue)
// ✅ Preserves internal logic + ui_autoshell + ACL pattern

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}
date_default_timezone_set('Asia/Kolkata');

/* -------------------------------------------------------------
 * Helpers (local)
 * -----------------------------------------------------------*/
function h($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }

function set_flash($key, $msg) { $_SESSION[$key] = $msg; }

function get_flash($key) {
    if (!empty($_SESSION[$key])) { $m = $_SESSION[$key]; unset($_SESSION[$key]); return $m; }
    return '';
}

function redirect_clean_adminuser() {
    header('Location: ' . basename(__FILE__));
    exit;
}

/**
 * Column exists (safe) — uses INFORMATION_SCHEMA so parameters are bindable.
 */
function col_exists(mysqli $con, $table, $col){
    $table = (string)$table;
    $col   = (string)$col;
    if ($table === '' || $col === '') return false;

    $sql = "SELECT 1
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND COLUMN_NAME = ?
            LIMIT 1";
    $stmt = $con->prepare($sql);
    $stmt->bind_param('ss', $table, $col);
    $stmt->execute();
    $res = $stmt->get_result();
    $ok  = ($res && $res->num_rows > 0);
    $stmt->close();
    return $ok;
}

/**
 * Org Locations from jos_erp_gidlocation
 */
function get_gidlocations(mysqli $con) {
    $rows = [];
    $sql  = "SELECT id, location_type, location_name
             FROM jos_erp_gidlocation
             ORDER BY location_name ASC";
    if ($res = $con->query($sql)) {
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        $res->free();
    }
    return $rows;
}

/**
 * Roles from jos_admin_roles (ACTIVE)
 */
function get_admin_roles(mysqli $con) {
    $rows = [];
    $sql  = "SELECT id, name
             FROM jos_admin_roles
             WHERE status = 1
             ORDER BY orderby ASC, name ASC";
    if ($res = $con->query($sql)) {
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        $res->free();
    }
    return $rows;
}

/* -------------------------------------------------------------
 * MENU META + ACL
 * -----------------------------------------------------------*/
$aclMeta = erp_get_menu_meta_and_acl($con);

$menuMetaTitle  = $aclMeta['title']  ?? 'Create User';
$menuMetaRemark = $aclMeta['remark'] ?? '';

$canView   = $aclMeta['can_view']   ?? false;
$canAdd    = $aclMeta['can_add']    ?? false;
$canEdit   = $aclMeta['can_edit']   ?? false;
$canDelete = $aclMeta['can_delete'] ?? false;

// Current user
$userObj       = current_user() ?? [];
$currentUserId = isset($userObj['id']) ? (int)$userObj['id'] : 0;

$TABLE_USERS = 'jos_admin_users';
$TABLE_ROLES = 'jos_admin_roles';

/* -------------------------------------------------------------
 * Access denied
 * -----------------------------------------------------------*/
if (!$canView) {
    $pageTitle   = $menuMetaTitle;
    $systemTitle = 'ERP Console';
    $systemCode  = 'AGCM';

    $user        = $userObj;
    $userName    = $user['name'] ?? 'User';
    $userLoginId = $user['login_id'] ?? ($user['email'] ?? ($user['mobile_no'] ?? ''));

    ob_start(); ?>
    <div class="master-wrap">
        <div class="headbar">
            <div>
                <h1 class="page-title"><?php echo h($menuMetaTitle); ?></h1>
                <div class="page-subtitle"><?php echo h($menuMetaRemark); ?></div>
            </div>
        </div>
        <div class="card" style="margin-top:20px; padding:24px; border-radius:16px; background:#fff;">
            <div class="alert danger">You do not have permission to view this page.</div>
        </div>
    </div>
    <?php
    $CONTENT = ob_get_clean();
    require_once __DIR__ . '/../includes/ui_autoshell.php';
    exit;
}

/* -------------------------------------------------------------
 * MASTER DATA (MUST be BEFORE POST)
 * -----------------------------------------------------------*/
$gidLocations = get_gidlocations($con);
$gidMap = [];
foreach ($gidLocations as $g) $gidMap[(int)$g['id']] = $g['location_name'];

$adminRoles = get_admin_roles($con);
$roleMap = [];   // id => name
$roleIds = [];   // valid ids
foreach ($adminRoles as $r) {
    $rid = (int)$r['id'];
    $roleMap[$rid] = $r['name'];
    $roleIds[] = $rid;
}

$HAS_ROLE_ID_COL = col_exists($con, $TABLE_USERS, 'role_id'); // preferred
$HAS_ROLE_COL    = col_exists($con, $TABLE_USERS, 'role');    // optional legacy string

/* -------------------------------------------------------------
 * BASIC STATE
 * -----------------------------------------------------------*/
$mode              = '';   // '', 'add', 'edit'
$editId            = 0;
$editing           = null; // form data for add/edit
$hasValidationErr  = false;
$errorMsgLocal     = '';

$searchQ  = '';
$roleFilt = 'all';      // 'all' or role_id numeric
$sort     = 'id_desc';
$page     = 1;
$perPage  = 20;
$viewAll  = false;

/* -------------------------------------------------------------
 * HANDLE POST (SAVE / DELETE / MODES / FILTERS)
 * -----------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Permission guards
    if (isset($_POST['adminuser_form'])) {
        $id = (int)($_POST['id'] ?? 0);

        if ($id > 0 && !$canEdit) {
            set_flash('adminuser_error', 'You do not have permission to edit users.');
            redirect_clean_adminuser();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('adminuser_error', 'You do not have permission to add users.');
            redirect_clean_adminuser();
        }
    }

    if (isset($_POST['delete_id']) && !$canDelete) {
        set_flash('adminuser_error', 'You do not have permission to delete users.');
        redirect_clean_adminuser();
    }

    // Cancel
    if (isset($_POST['cancel_adminuser'])) {
        redirect_clean_adminuser();
    }

    // ---- SAVE (add / edit) -------------------------------
    if (isset($_POST['adminuser_form'])) {

        $id       = (int)($_POST['id'] ?? 0);
        $name     = trim((string)($_POST['name'] ?? ''));
        $username = trim((string)($_POST['username'] ?? ''));
        $email    = ''; // not used now
        $mobile   = preg_replace('/\D+/', '', (string)($_POST['mobile'] ?? ''));
        $gid      = (int)($_POST['gid'] ?? 0);

        $role_id  = (int)($_POST['role_id'] ?? 0);

        $status = (int)($_POST['status'] ?? 1);
        $pass   = (string)($_POST['password'] ?? '');
        $cpass  = (string)($_POST['confirm_password'] ?? '');

        $errors = [];

        if ($name === '') $errors[] = 'Name is required.';

        if ($username === '') {
            $errors[] = 'User Name is required.';
        } elseif (!preg_match('/^[A-Za-z0-9._-]{3,}$/', $username)) {
            $errors[] = 'User Name must be at least 3 characters and can contain letters, numbers, dot, underscore and hyphen.';
        }

        if ($mobile !== '' && strlen($mobile) < 10) {
            $errors[] = 'Enter a valid mobile (min 10 digits).';
        }

        // role validation
        if (!$HAS_ROLE_ID_COL && !$HAS_ROLE_COL) {
            $errors[] = 'Role field missing in jos_admin_users (role_id/role). Please add role_id column.';
        } else {
            if ($role_id <= 0 || !in_array($role_id, $roleIds, true)) {
                $errors[] = 'Please select a valid role.';
            }
        }

        if ($id === 0 && $pass === '') $errors[] = 'Password is required for new users.';
        if ($pass !== '' && $pass !== $cpass) $errors[] = 'Passwords do not match.';

        /* ---------------------------------------------------------
         * DUPLICATE CHECK (FIXED)
         * - On EDIT: excludes same record by id
         * - Checks username always
         * - Checks mobile only if provided
         * -------------------------------------------------------*/
        if (empty($errors)) {
            if ($username !== '' || $mobile !== '') {

                $dupSql = "SELECT id
                           FROM {$TABLE_USERS}
                           WHERE (
                                LOWER(username) = LOWER(?)
                                OR ( ? <> '' AND mobile_no = ? )
                           )";

                $types = "sss";
                $vals  = [$username, $mobile, $mobile];

                if ($id > 0) { // exclude self while editing
                    $dupSql .= " AND id <> ?";
                    $types  .= "i";
                    $vals[]  = $id;
                }

                $dupSql .= " LIMIT 1";

                $stmtDup = $con->prepare($dupSql);
                $stmtDup->bind_param($types, ...$vals);
                $stmtDup->execute();
                $dup = $stmtDup->get_result()->fetch_assoc();
                $stmtDup->close();

                if (!empty($dup)) {
                    $errors[] = 'User already exists with this User Name or Mobile.';
                }
            }
        }

        if (!empty($errors)) {
            $hasValidationErr = true;
            $errorMsgLocal    = implode(' ', $errors);

            $mode    = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id'        => $id,
                'name'      => $name,
                'username'  => $username,
                'mobile_no' => $mobile,
                'gid'       => $gid,
                'role_id'   => $role_id,
                'status'    => $status,
            ];
        } else {

            $role_name_for_legacy = $roleMap[$role_id] ?? '';

            // ------ DB WRITE (INSERT / UPDATE) ------
            if ($id > 0) {
                // UPDATE
                if ($pass !== '') {
                    $hash = password_hash($pass, PASSWORD_DEFAULT);

                    $sets  = "name=?, username=?, mobile_no=?, gid=?, status=?, password_hash=?";
                    $types = "sssiis";
                    $vals  = [$name, $username, $mobile, $gid, $status, $hash];

                    if ($HAS_ROLE_ID_COL) { $sets .= ", role_id=?"; $types .= "i"; $vals[] = $role_id; }
                    if ($HAS_ROLE_COL)    { $sets .= ", role=?";    $types .= "s"; $vals[] = $role_name_for_legacy; }

                    $sql = "UPDATE {$TABLE_USERS} SET {$sets} WHERE id=?";
                    $types .= "i"; $vals[] = $id;

                    $stmt = $con->prepare($sql);
                    $stmt->bind_param($types, ...$vals);
                } else {

                    $sets  = "name=?, username=?, mobile_no=?, gid=?, status=?";
                    $types = "sssii";
                    $vals  = [$name, $username, $mobile, $gid, $status];

                    if ($HAS_ROLE_ID_COL) { $sets .= ", role_id=?"; $types .= "i"; $vals[] = $role_id; }
                    if ($HAS_ROLE_COL)    { $sets .= ", role=?";    $types .= "s"; $vals[] = $role_name_for_legacy; }

                    $sql = "UPDATE {$TABLE_USERS} SET {$sets} WHERE id=?";
                    $types .= "i"; $vals[] = $id;

                    $stmt = $con->prepare($sql);
                    $stmt->bind_param($types, ...$vals);
                }
            } else {
                // INSERT
                $hash = password_hash($pass, PASSWORD_DEFAULT);

                $cols  = ["name","username","email","mobile_no","gid","password_hash","status"];
                $qs    = ["?","?","?","?","?","?","?"];
                $types = "ssssisi";
                $vals  = [$name, $username, $email, $mobile, $gid, $hash, $status];

                if ($HAS_ROLE_ID_COL) { $cols[]="role_id"; $qs[]="?"; $types.="i"; $vals[]=$role_id; }
                if ($HAS_ROLE_COL)    { $cols[]="role";    $qs[]="?"; $types.="s"; $vals[]=$role_name_for_legacy; }

                $sql  = "INSERT INTO {$TABLE_USERS} (".implode(",",$cols).") VALUES (".implode(",",$qs).")";
                $stmt = $con->prepare($sql);
                $stmt->bind_param($types, ...$vals);
            }

            $stmt->execute();
            $stmt->close();

            set_flash('adminuser_flash', ($id > 0) ? 'User updated successfully.' : 'User added successfully.');
            redirect_clean_adminuser();
        }
    }

    // ---- DELETE -------------------------------------------
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];

        if ($delId === $currentUserId) {
            set_flash('adminuser_error', 'You cannot delete your own account.');
            redirect_clean_adminuser();
        }

        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM {$TABLE_USERS} WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('adminuser_flash', 'User deleted successfully.');
        redirect_clean_adminuser();
    }

    // ---- MODES -------------------------------------------
    if (isset($_POST['mode']) && !$hasValidationErr) {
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

    // ---- FILTERS + SORT + PAGINATION + VIEW ALL ----------
    if (isset($_POST['filter_submit']) || isset($_POST['view_all']) || isset($_POST['page'])) {
        $searchQ  = trim((string)($_POST['search_q'] ?? ''));
        $roleFilt = (string)($_POST['role_filt'] ?? 'all');
        $sort     = $_POST['sort'] ?? 'id_desc';
        $page     = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll  = isset($_POST['view_all']);
    }
}

/* -------------------------------------------------------------
 * EDIT RECORD LOAD
 * -----------------------------------------------------------*/
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    if ($HAS_ROLE_ID_COL) {
        $se = $con->prepare("SELECT id, name, username, email, mobile_no, gid, role_id, status FROM {$TABLE_USERS} WHERE id = ?");
        $se->bind_param('i', $editId);
        $se->execute();
        $editing = $se->get_result()->fetch_assoc();
        $se->close();
    } else {
        $se = $con->prepare("SELECT id, name, username, email, mobile_no, gid, status FROM {$TABLE_USERS} WHERE id = ?");
        $se->bind_param('i', $editId);
        $se->execute();
        $editing = $se->get_result()->fetch_assoc();
        $se->close();
        $editing['role_id'] = 0;
    }
}

/* -------------------------------------------------------------
 * FILTER WHERE
 * -----------------------------------------------------------*/
$where  = " WHERE 1 ";
$params = [];
$types  = '';

if ($searchQ !== '') {
    $where   .= " AND (u.name LIKE ? OR u.username LIKE ? OR u.email LIKE ? OR u.mobile_no LIKE ?)";
    $like     = '%' . $searchQ . '%';
    $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
    $types   .= 'ssss';
}

if ($roleFilt !== 'all' && $HAS_ROLE_ID_COL) {
    $rf = (int)$roleFilt;
    if ($rf > 0) {
        $where   .= " AND u.role_id = ?";
        $params[] = $rf;
        $types   .= 'i';
    }
}

/* -------------------------------------------------------------
 * SORT
 * -----------------------------------------------------------*/
switch ($sort) {
    case 'name_asc':  $orderBy = " ORDER BY u.name ASC "; break;
    case 'name_desc': $orderBy = " ORDER BY u.name DESC "; break;
    case 'role_asc':
        $orderBy = ($HAS_ROLE_ID_COL) ? " ORDER BY r.name ASC, u.id DESC " : " ORDER BY u.id DESC ";
        break;
    case 'id_asc':    $orderBy = " ORDER BY u.id ASC "; break;
    case 'id_desc':
    default:          $orderBy = " ORDER BY u.id DESC "; $sort = 'id_desc'; break;
}

/* -------------------------------------------------------------
 * COUNT
 * -----------------------------------------------------------*/
$fromSql = ($HAS_ROLE_ID_COL)
    ? "FROM {$TABLE_USERS} u LEFT JOIN {$TABLE_ROLES} r ON r.id = u.role_id"
    : "FROM {$TABLE_USERS} u";

$sqlCount = "SELECT COUNT(*) AS total {$fromSql} {$where}";
$stmtCount = $con->prepare($sqlCount);
if (!empty($params)) $stmtCount->bind_param($types, ...$params);
$stmtCount->execute();
$resCount  = $stmtCount->get_result()->fetch_assoc();
$totalRows = (int)($resCount['total'] ?? 0);
$stmtCount->close();

/* Pagination */
$useLimit = !$viewAll;

if ($viewAll) {
    $totalPages = 1; $page = 1; $offset = 0;
} else {
    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    if ($page > $totalPages) $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

/* -------------------------------------------------------------
 * LIST (JOIN role name)
 * -----------------------------------------------------------*/
$selectSql = ($HAS_ROLE_ID_COL)
    ? "SELECT u.id, u.name, u.username, u.email, u.mobile_no, u.gid, u.role_id, u.status, r.name AS role_name
       {$fromSql} {$where} {$orderBy}"
    : "SELECT u.id, u.name, u.username, u.email, u.mobile_no, u.gid, 0 AS role_id, u.status, '' AS role_name
       {$fromSql} {$where} {$orderBy}";

if ($useLimit) {
    $sqlList    = $selectSql . " LIMIT ? OFFSET ?";
    $typesList  = $types . 'ii';
    $paramsList = $params;
    $paramsList[] = $perPage;
    $paramsList[] = $offset;
} else {
    $sqlList    = $selectSql;
    $typesList  = $types;
    $paramsList = $params;
}

$stmtList = $con->prepare($sqlList);
if (!empty($paramsList)) $stmtList->bind_param($typesList, ...$paramsList);
$stmtList->execute();
$resUsers = $stmtList->get_result();

$usersList = [];
while ($row = $resUsers->fetch_assoc()) $usersList[] = $row;
$stmtList->close();

/* -------------------------------------------------------------
 * SHELL VARIABLES
 * -----------------------------------------------------------*/
$user        = $userObj;
$pageTitle   = $menuMetaTitle;
$systemTitle = 'ERP Console';
$systemCode  = 'AGCM';

$userName    = $user['name'] ?? 'User';
$userLoginId = $user['login_id'] ?? ($user['email'] ?? ($user['mobile_no'] ?? ''));

$flashMsg = get_flash('adminuser_flash');
$errorMsg = get_flash('adminuser_error');
if ($errorMsgLocal !== '') $errorMsg = $errorMsgLocal;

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
        <div class="alert danger" id="flash-band"><?php echo h($errorMsg); ?></div>
        <div class="flash-toast error" id="flash-toast"><?php echo h($errorMsg); ?></div>
    <?php elseif ($flashMsg): ?>
        <div class="alert success" id="flash-band"><?php echo h($flashMsg); ?></div>
        <div class="flash-toast" id="flash-toast"><?php echo h($flashMsg); ?></div>
    <?php endif; ?>

    <!-- ====================== ADD / EDIT FORM ====================== -->
    <?php if ($mode === 'add' || $mode === 'edit' || $hasValidationErr): ?>
        <?php
        $row = $editing ?? [
            'id'        => 0,
            'name'      => '',
            'username'  => '',
            'mobile_no' => '',
            'gid'       => 0,
            'role_id'   => 0,
            'status'    => 1,
        ];
        ?>
        <div class="card" style="padding:24px 28px; margin:16px 0; background:#ffffff; border-radius:16px;">

            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2 class="card-title" style="margin:0;">
                    <?php echo ($mode === 'edit') ? 'Edit User' : 'Create User'; ?>
                </h2>

                <form method="post" style="margin:0;">
                    <button type="submit" class="btn secondary" style="background:#e5f0ff; color:#1f2933;">
                        ← Back to List
                    </button>
                </form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1" style="width:100%;">
                <input type="hidden" name="adminuser_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div class="form-grid-2" style="display:grid; grid-template-columns:1fr 1fr; gap:20px;">

                    <div class="field" style="grid-column:1/-1;">
                        <label>Full Name<span class="req">*</span></label>
                        <input type="text" name="name" class="inp" style="width:100%;"
                               required value="<?php echo h($row['name']); ?>">
                    </div>

                    <div class="field">
                        <label>User Name<span class="req">*</span></label>
                        <input type="text" name="username" class="inp" style="width:100%;"
                               required value="<?php echo h($row['username']); ?>"
                               placeholder="Login user name">
                    </div>

                    <div class="field">
                        <label>Mobile</label>
                        <input type="text" name="mobile" class="inp" style="width:100%;"
                               inputmode="numeric" pattern="[0-9]*"
                               value="<?php echo h($row['mobile_no']); ?>">
                    </div>

                    <div class="field">
                        <label>Org Location</label>
                        <select name="gid" class="inp" style="width:100%;">
                            <option value="">Select Org Location</option>
                            <?php
                            $currentGid = (int)($row['gid'] ?? 0);
                            foreach ($gidLocations as $g):
                                $gidVal = (int)$g['id'];
                            ?>
                                <option value="<?php echo $gidVal; ?>" <?php if ($currentGid === $gidVal) echo 'selected'; ?>>
                                    <?php echo h($g['location_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>Role<span class="req">*</span></label>
                        <select name="role_id" class="inp" style="width:100%;" required>
                            <option value="">Select Role</option>
                            <?php
                            $curRoleId = (int)($row['role_id'] ?? 0);
                            foreach ($adminRoles as $r):
                                $rid = (int)$r['id'];
                            ?>
                                <option value="<?php echo $rid; ?>" <?php if ($curRoleId === $rid) echo 'selected'; ?>>
                                    <?php echo h($r['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>Status</label>
                        <?php $st = isset($row['status']) ? (int)$row['status'] : 1; ?>
                        <select name="status" class="inp" style="width:100%;">
                            <option value="1" <?php if ($st === 1) echo 'selected'; ?>>Active</option>
                            <option value="0" <?php if ($st === 0) echo 'selected'; ?>>Inactive</option>
                        </select>
                    </div>

                    <div class="field">
                        <label><?php echo ($mode === 'edit') ? 'New Password (optional)' : 'Password*'; ?></label>
                        <input type="password" name="password" class="inp" style="width:100%;"
                               <?php echo ($mode === 'edit') ? '' : 'required'; ?>>
                    </div>

                    <div class="field">
                        <label><?php echo ($mode === 'edit') ? 'Confirm New Password' : 'Confirm Password*'; ?></label>
                        <input type="password" name="confirm_password" class="inp" style="width:100%;"
                               <?php echo ($mode === 'edit') ? '' : 'required'; ?>>
                    </div>

                </div>

                <div class="form-actions" style="text-align:center; margin-top:28px;">
                    <button type="submit" class="btn success" style="min-width:140px;">Save User</button>
                    <button type="submit" name="cancel_adminuser" value="1" formnovalidate
                            class="btn secondary" style="background:#e5e7eb; color:#111827; margin-left:8px;">
                        Cancel
                    </button>
                </div>
            </form>
        </div>

    <?php else: ?>

        <!-- ====================== FILTERS ====================== -->
        <div class="card" style="margin:16px 0; padding:18px 20px; border-radius:16px; background:#ffffff; box-shadow:var(--shadow-soft);">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                <div class="card-title" style="font-weight:600;">Search &amp; Filters</div>

                <?php if ($canAdd): ?>
                <form method="post" style="margin:0;">
                    <input type="hidden" name="mode" value="add">
                    <button type="submit" class="btn primary">+ Create User</button>
                </form>
                <?php endif; ?>
            </div>

            <form method="post" class="filters-row" autocomplete="off">
                <input type="hidden" name="filter_submit" value="1">
                <input type="hidden" name="page" value="1">

                <div class="field">
                    <label>Search</label>
                    <input type="text" name="search_q" class="inp"
                           value="<?php echo h($searchQ); ?>"
                           placeholder="Search name / user name / mobile">
                </div>

                <div class="field">
                    <label>Role</label>
                    <select name="role_filt" class="inp">
                        <option value="all"<?php if ($roleFilt === 'all') echo ' selected'; ?>>All Roles</option>
                        <?php foreach ($adminRoles as $r): $rid=(int)$r['id']; ?>
                            <option value="<?php echo $rid; ?>"<?php if ((string)$rid === (string)$roleFilt) echo ' selected'; ?>>
                                <?php echo h($r['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label>Sort By</label>
                    <select name="sort" class="inp">
                        <option value="id_desc"<?php   if ($sort === 'id_desc')   echo ' selected'; ?>>Newest first</option>
                        <option value="id_asc"<?php    if ($sort === 'id_asc')    echo ' selected'; ?>>Oldest first</option>
                        <option value="name_asc"<?php  if ($sort === 'name_asc')  echo ' selected'; ?>>Name A–Z</option>
                        <option value="name_desc"<?php if ($sort === 'name_desc') echo ' selected'; ?>>Name Z–A</option>
                        <option value="role_asc"<?php  if ($sort === 'role_asc')  echo ' selected'; ?>>Role</option>
                    </select>
                </div>

                <div class="field field-actions">
                    <button type="submit" class="btn primary">Search</button>
                    <button type="submit" class="btn secondary" name="view_all" value="1"
                            style="margin-left:4px; background:#e5f0ff; color:#1f2933;">
                        View All
                    </button>
                </div>
            </form>
        </div>

        <!-- ====================== USERS LIST ====================== -->
        <div class="card table-wrap" style="border-radius:16px;">
            <div class="card-title-row">
                <h2 class="card-title">Users</h2>
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th>SR No</th>
                        <th>Name</th>
                        <th>User Name</th>
                        <th>Mobile</th>
                        <th>Org Location</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($usersList)): ?>
                    <tr><td colspan="8" style="text-align:center;">No users found.</td></tr>
                <?php else: ?>
                    <?php $sr = $useLimit ? ($offset + 1) : 1; ?>
                    <?php foreach ($usersList as $u): ?>
                        <tr>
                            <td><?php echo $sr++; ?></td>
                            <td><?php echo h($u['name']); ?></td>
                            <td><?php echo h($u['username']); ?></td>
                            <td><?php echo h($u['mobile_no']); ?></td>
                            <td>
                                <?php
                                $gid = (int)($u['gid'] ?? 0);
                                echo $gid && isset($gidMap[$gid]) ? h($gidMap[$gid]) : '-';
                                ?>
                            </td>
                            <td><?php echo ($u['role_name'] ?? '') !== '' ? h($u['role_name']) : '-'; ?></td>
                            <td>
                                <?php if ((int)$u['status'] === 1): ?>
                                    <span class="badge on">Active</span>
                                <?php else: ?>
                                    <span class="badge off">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right; white-space:nowrap;">
                                <?php if ($canEdit): ?>
                                <form method="post" style="display:inline; margin-left:4px;">
                                    <input type="hidden" name="mode" value="edit">
                                    <input type="hidden" name="edit_id" value="<?php echo (int)$u['id']; ?>">
                                    <button type="submit" class="btn primary btn-xs">Edit</button>
                                </form>
                                <?php endif; ?>

                                <?php if ($canDelete && (int)$u['id'] !== $currentUserId): ?>
                                <form method="post" style="display:inline; margin-left:4px;"
                                      onsubmit="return confirm('Delete this user?');">
                                    <input type="hidden" name="delete_id" value="<?php echo (int)$u['id']; ?>">
                                    <button type="submit" class="btn danger btn-xs">Delete</button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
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
                    if ($searchQ !== '') echo ' for "' . h($searchQ) . '"';
                    ?>
                </div>

                <?php if ($useLimit && $totalRows > $perPage): ?>
                <div style="display:flex; gap:6px;">
                    <?php if ($page > 1): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page - 1; ?>">
                            <input type="hidden" name="search_q" value="<?php echo h($searchQ); ?>">
                            <input type="hidden" name="role_filt" value="<?php echo h($roleFilt); ?>">
                            <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                            <button type="submit" class="btn secondary btn-xs"
                                    style="margin-left:4px; background:#e5f0ff; color:#1f2933;">Prev</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                            <input type="hidden" name="search_q" value="<?php echo h($searchQ); ?>">
                            <input type="hidden" name="role_filt" value="<?php echo h($roleFilt); ?>">
                            <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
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
