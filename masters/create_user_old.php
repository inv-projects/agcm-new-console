<?php
// masters/admin_users.php – Admin Users Master (single page, clean URL, POST-only)
// Uses same UI/ACL pattern as taluka.php, but operates on jos_admin_users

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

function redirect_clean_adminuser() {
    header('Location: ' . basename(__FILE__)); // always clean URL
    exit;
}

/**
 * Fetch Org Locations from jos_erp_gidlocation
 */
function get_gidlocations(mysqli $con) {
    $rows = [];
    $sql  = "SELECT id, location_type, location_name
             FROM jos_erp_gidlocation
             ORDER BY location_name ASC";
    if ($res = $con->query($sql)) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        $res->free();
    }
    return $rows;
}

/* -------------------------------------------------------------
 * MENU META + ACL (from common helper)
 * -----------------------------------------------------------*/
$aclMeta = erp_get_menu_meta_and_acl($con);

$menuMetaTitle  = $aclMeta['title']      ?? 'Admin Users';
$menuMetaRemark = $aclMeta['remark']     ?? '';

$canView        = $aclMeta['can_view']   ?? false;
$canAdd         = $aclMeta['can_add']    ?? false;
$canEdit        = $aclMeta['can_edit']   ?? false;
$canDelete      = $aclMeta['can_delete'] ?? false;

// Current user (for shell variables later)
$userObj       = current_user() ?? [];
$currentUserId = isset($userObj['id']) ? (int)$userObj['id'] : 0;

$TABLE = 'jos_admin_users';
// include owner/root so existing users can be preserved/edited if present
$ROLES = ['staff', 'manager', 'admin', 'superadmin', 'owner', 'root'];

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
$mode              = '';   // '', 'add', 'edit'
$editId            = 0;
$editing           = null; // form data for add/edit
$hasValidationErr  = false;
$errorMsgLocal     = '';

$searchQ  = '';
$roleFilt = 'all';
$sort     = 'id_desc'; // default newest first
$page     = 1;
$perPage  = 20;
$viewAll  = false;     // when true → NO LIMIT in SQL

/* -------------------------------------------------------------
 * HANDLE POST (SAVE / DELETE / MODES / FILTERS)
 * -----------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Permission guards for save/delete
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

    // ---- CANCEL from Add/Edit -----------------------------
    if (isset($_POST['cancel_adminuser'])) {
        redirect_clean_adminuser();
    }

    // ---- SAVE (add / edit) -------------------------------
    if (isset($_POST['adminuser_form'])) {

        $id       = (int)($_POST['id'] ?? 0);
        $name     = trim((string)($_POST['name'] ?? ''));
        $username = trim((string)($_POST['username'] ?? '')); // login user name
        $email    = ''; // not used in form now
        $mobile   = preg_replace('/\D+/', '', (string)($_POST['mobile'] ?? ''));
        $gid      = (int)($_POST['gid'] ?? 0);

        $roleIn = strtolower(trim((string)($_POST['role'] ?? 'staff')));
        $role   = in_array($roleIn, $ROLES, true) ? $roleIn : 'staff';
        $status = (int)($_POST['status'] ?? 1);
        $pass   = (string)($_POST['password'] ?? '');
        $cpass  = (string)($_POST['confirm_password'] ?? '');

        $errors = [];

        if ($name === '') {
            $errors[] = 'Name is required.';
        }
        if ($username === '') {
            $errors[] = 'User Name is required.';
        } elseif (!preg_match('/^[A-Za-z0-9._-]{3,}$/', $username)) {
            $errors[] = 'User Name must be at least 3 characters and can contain letters, numbers, dot, underscore and hyphen.';
        }
        if ($mobile !== '' && strlen($mobile) < 10) {
            $errors[] = 'Enter a valid mobile (min 10 digits).';
        }
        if ($id === 0 && $pass === '') {
            $errors[] = 'Password is required for new users.';
        }
        if ($pass !== '' && $pass !== $cpass) {
            $errors[] = 'Passwords do not match.';
        }

        // Duplicate check (username or mobile)
        if (empty($errors)) {
            $conds = [];
            $types = '';
            $vals  = [];

            if ($username !== '') {
                $conds[] = 'LOWER(username) = LOWER(?)';
                $types  .= 's';
                $vals[]  = $username;
            }
            if ($mobile !== '') {
                $conds[] = 'mobile_no = ?';
                $types  .= 's';
                $vals[]  = $mobile;
            }

            if (!empty($conds)) {
                $dupSql = "SELECT id FROM {$TABLE} WHERE (" . implode(' OR ', $conds) . ")";
                if ($id > 0) {
                    $dupSql .= " AND id <> ?";
                    $types  .= 'i';
                    $vals[]  = $id;
                }
                $dupSql .= " LIMIT 1";

                $stmtDup = $con->prepare($dupSql);
                if ($types !== '') {
                    $stmtDup->bind_param($types, ...$vals);
                }
                $stmtDup->execute();
                $dup = $stmtDup->get_result()->fetch_assoc();
                $stmtDup->close();

                if (!empty($dup)) {
                    $errors[] = 'User already exists with this User Name or Mobile.';
                }
            }
        }

        if (!empty($errors)) {
            // Validation failed – stay on form, keep values (not passwords)
            $hasValidationErr = true;
            $errorMsgLocal    = implode(' ', $errors);

            $mode    = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id'        => $id,
                'name'      => $name,
                'username'  => $username,
                'mobile_no' => $mobile,
                'gid'       => $gid,
                'role'      => $role,
                'status'    => $status,
            ];
        } else {

            // ------ DB WRITE (INSERT / UPDATE) ------
            if ($id > 0) {
                // UPDATE
                if ($pass !== '') {
                    $hash = password_hash($pass, PASSWORD_DEFAULT);
                    $sql  = "UPDATE {$TABLE}
                                SET name=?, username=?, mobile_no=?, gid=?, role=?, status=?, password_hash=?
                              WHERE id=?";
                    $stmt = $con->prepare($sql);
                    $stmt->bind_param(
                        'sssisisi',
                        $name,
                        $username,
                        $mobile,
                        $gid,
                        $role,
                        $status,
                        $hash,
                        $id
                    );
                } else {
                    $sql  = "UPDATE {$TABLE}
                                SET name=?, username=?, mobile_no=?, gid=?, role=?, status=?
                              WHERE id=?";
                    $stmt = $con->prepare($sql);
                    $stmt->bind_param(
                        'sssisii',
                        $name,
                        $username,
                        $mobile,
                        $gid,
                        $role,
                        $status,
                        $id
                    );
                }
            } else {
                // INSERT
                $hash = password_hash($pass, PASSWORD_DEFAULT);
                $sql  = "INSERT INTO {$TABLE}
                            (name, username, email, mobile_no, gid, password_hash, role, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $con->prepare($sql);
                $stmt->bind_param(
                    'ssssissi',
                    $name,
                    $username,
                    $email,
                    $mobile,
                    $gid,
                    $hash,
                    $role,
                    $status
                );
            }

            $stmt->execute();
            $stmt->close();

            if ($id > 0) {
                set_flash('adminuser_flash', 'User updated successfully.');
            } else {
                set_flash('adminuser_flash', 'User added successfully.');
            }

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
            $stmt = $con->prepare("DELETE FROM {$TABLE} WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('adminuser_flash', 'User deleted successfully.');
        redirect_clean_adminuser();
    }

    // ---- MODES (add / edit) -------------------------------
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

    // ---- FILTERS + SORT + PAGINATION + VIEW ALL -----------
    if (isset($_POST['filter_submit']) || isset($_POST['view_all']) || isset($_POST['page'])) {
        $searchQ  = trim((string)($_POST['search_q'] ?? ''));
        $roleFilt = $_POST['role_filt'] ?? 'all';
        $sort     = $_POST['sort'] ?? 'id_desc';
        $page     = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll  = isset($_POST['view_all']); // if button pressed
    }

} // end POST

/* -------------------------------------------------------------
 * EDIT RECORD (if mode=edit and no local $editing from validation)
 * -----------------------------------------------------------*/
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT id, name, username, email, mobile_no, gid, role, status FROM {$TABLE} WHERE id = ?");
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

if ($searchQ !== '') {
    $where   .= " AND (name LIKE ? OR username LIKE ? OR email LIKE ? OR mobile_no LIKE ?)";
    $like     = '%' . $searchQ . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types   .= 'ssss';
}

if ($roleFilt !== 'all' && in_array($roleFilt, $ROLES, true)) {
    $where   .= " AND LOWER(role) = ?";
    $params[] = strtolower($roleFilt);
    $types   .= 's';
}

/* -------------------------------------------------------------
 * SORT CLAUSE
 * -----------------------------------------------------------*/
switch ($sort) {
    case 'name_asc':
        $orderBy = " ORDER BY name ASC ";
        break;
    case 'name_desc':
        $orderBy = " ORDER BY name DESC ";
        break;
    case 'role_asc':
        $orderBy = " ORDER BY role ASC, id DESC ";
        break;
    case 'id_asc':
        $orderBy = " ORDER BY id ASC ";
        break;
    case 'id_desc':
    default:
        $orderBy = " ORDER BY id DESC ";
        $sort    = 'id_desc';
        break;
}

/* -------------------------------------------------------------
 * TOTAL COUNT FOR PAGINATION
 * -----------------------------------------------------------*/
$sqlCount = "SELECT COUNT(*) AS total FROM {$TABLE} {$where}";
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
 * FETCH USERS LIST
 * -----------------------------------------------------------*/
$baseListSql = "SELECT id, name, username, email, mobile_no, gid, role, status
                  FROM {$TABLE}
                  {$where}
                  {$orderBy}";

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
$resUsers = $stmtList->get_result();

$usersList = [];
while ($row = $resUsers->fetch_assoc()) {
    $usersList[] = $row;
}
$stmtList->close();

/* -------------------------------------------------------------
 * Org Locations map for dropdown + listing
 * -----------------------------------------------------------*/
$gidLocations = get_gidlocations($con);
$gidMap = [];
foreach ($gidLocations as $g) {
    $gidMap[(int)$g['id']] = $g['location_name'];
}

/* -------------------------------------------------------------
 * SHELL VARIABLES
 * -----------------------------------------------------------*/
$user        = $userObj;
$pageTitle   = $menuMetaTitle;        // <title> in browser tab
$systemTitle = 'ERP Console';
$systemCode  = 'AGCM';

$userName    = $user['name'] ?? 'User';
$userLoginId = $user['login_id'] ?? ($user['email'] ?? ($user['mobile_no'] ?? ''));

$flashMsg = get_flash('adminuser_flash');
$errorMsg = get_flash('adminuser_error');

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
    <?php if ($mode === 'add' || $mode === 'edit' || $hasValidationErr): ?>
        <?php
        $row = $editing ?? [
            'id'        => 0,
            'name'      => '',
            'username'  => '',
            'mobile_no' => '',
            'gid'       => 0,
            'role'      => 'staff',
            'status'    => 1,
        ];
        ?>
        <div class="card" style="padding:24px 28px; margin:16px 0; background:#ffffff; border-radius:16px;">

            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2 class="card-title" style="margin:0;">
                    <?php echo ($mode === 'edit') ? 'Edit User' : 'Add User'; ?>
                </h2>

                <!-- Back to list -->
                <form method="post" style="margin:0;">
                    <button type="submit" class="btn secondary"
                            style="background:#e5f0ff; color:#1f2933;">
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
                                <option value="<?php echo $gidVal; ?>"
                                    <?php if ($currentGid === $gidVal) echo 'selected'; ?>>
                                    <?php echo h($g['location_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>Role</label>
                        <select name="role" class="inp" style="width:100%;">
                            <?php
                            $cr = strtolower($row['role'] ?? 'staff');
                            foreach ($ROLES as $r):
                            ?>
                                <option value="<?php echo h($r); ?>" <?php if ($cr === $r) echo 'selected'; ?>>
                                    <?php echo ucfirst($r); ?>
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
                    <button type="submit" class="btn success" style="min-width:140px;">
                        Save User
                    </button>

                    <!-- Cancel -->
                    <button type="submit"
                            name="cancel_adminuser" value="1"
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

                <!-- Add User button in right corner of filter panel (only if allowed) -->
                <?php if ($canAdd): ?>
                <form method="post" style="margin:0;">
                    <input type="hidden" name="mode" value="add">
                    <button type="submit" class="btn primary">+ Add User</button>
                </form>
                <?php endif; ?>
            </div>

            <form method="post" class="filters-row" autocomplete="off">
                <input type="hidden" name="filter_submit" value="1">
                <input type="hidden" name="page" value="1"><!-- reset to first on filter -->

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
                        <?php foreach ($ROLES as $r): ?>
                            <option value="<?php echo h($r); ?>"
                                <?php if ($roleFilt === $r) echo ' selected'; ?>>
                                <?php echo ucfirst($r); ?>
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

                    <button type="submit" class="btn secondary"
                            name="view_all" value="1"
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
                    <tr>
                        <td colspan="8" style="text-align:center;">No users found.</td>
                    </tr>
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
                            <td><?php echo ucfirst(h($u['role'])); ?></td>
                            <td>
                                <?php if ((int)$u['status'] === 1): ?>
                                    <span class="badge on">Active</span>
                                <?php else: ?>
                                    <span class="badge off">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right; white-space:nowrap;">

                                <?php if ($canEdit): ?>
                                <!-- Edit via POST -->
                                <form method="post" style="display:inline; margin-left:4px;">
                                    <input type="hidden" name="mode" value="edit">
                                    <input type="hidden" name="edit_id" value="<?php echo (int)$u['id']; ?>">
                                    <button type="submit" class="btn primary btn-xs">Edit</button>
                                </form>
                                <?php endif; ?>

                                <?php if ($canDelete && (int)$u['id'] !== $currentUserId): ?>
                                <!-- Delete via POST -->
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
                    if ($searchQ !== '') {
                        echo ' for "' . h($searchQ) . '"';
                    }
                    ?>
                </div>

                <?php if ($useLimit && $totalRows > $perPage): ?>
                <div style="display:flex; gap:6px;">

                    <!-- Prev page -->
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

                    <!-- Next page -->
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

    <?php endif; ?> <!-- end modes -->

</div> <!-- /.master-wrap -->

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
    // Show loader on Save form if needed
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
