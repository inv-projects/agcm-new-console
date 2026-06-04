<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// masters/menu.php – Menu Master + ACL (single page, clean URL, POST-only)

require_once __DIR__ . '/../includes/initialize.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* -------------------------------------------------------------
 * Helpers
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

function redirect_clean() {
    header('Location: menu.php'); // always clean URL
    exit;
}

function col_exists(mysqli $con, string $table, string $col): bool {
    $sql = "SELECT 1
              FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?
             LIMIT 1";
    $st = $con->prepare($sql);
    $st->bind_param('ss', $table, $col);
    $st->execute();
    $ok = (bool)$st->get_result()->fetch_row();
    $st->close();
    return $ok;
}

function ensure_menu_schema(mysqli $con): void {
    // Add show_in_menu (hidden menu) if missing
    if (!col_exists($con, 'jos_admin_menus', 'show_in_menu')) {
        @$con->query("ALTER TABLE jos_admin_menus ADD COLUMN show_in_menu TINYINT(1) NOT NULL DEFAULT 1 AFTER status");
    }
}

/* -------------------------------------------------------------
 * Ensure schema
 * -----------------------------------------------------------*/
$con = $con ?? null;
if (!$con instanceof mysqli) { die('DB connection missing.'); }
ensure_menu_schema($con);

/* -------------------------------------------------------------
 * Dynamic Page Title + Subtitle from jos_admin_menus
 * -----------------------------------------------------------*/
// Build relative link like /masters/menu.php from current script
$path    = $_SERVER['PHP_SELF'] ?? '';
$dirName = dirname($path);            // e.g. /adminconsole/masters
$folder  = basename($dirName);        // masters
$file    = basename($path);           // menu.php
$currentLink = '/' . $folder . '/' . $file;  // /masters/menu.php

$menuMetaTitle  = 'Menu';    // fallback
$menuMetaRemark = '';        // fallback

$stmtMeta = $con->prepare("
    SELECT menu_name, remarks
      FROM jos_admin_menus
     WHERE menu_link = ?
     LIMIT 1
");
if ($stmtMeta) {
    $stmtMeta->bind_param('s', $currentLink);
    $stmtMeta->execute();
    $metaRow = $stmtMeta->get_result()->fetch_assoc();
    $stmtMeta->close();

    if ($metaRow) {
        if (!empty($metaRow['menu_name'])) $menuMetaTitle = $metaRow['menu_name'];
        if (!empty($metaRow['remarks']))   $menuMetaRemark = $metaRow['remarks'];
    }
}

/* -------------------------------------------------------------
 * BASIC STATE
 * -----------------------------------------------------------*/
$mode        = '';   // '', 'add', 'edit', 'acl'
$editId      = 0;
$aclMenuId   = 0;

$q           = '';
$parentFilt  = 'all';
$statusFilt  = 'all';
$sort        = 'order_asc'; // default sorting
$page        = 1;
$perPage     = 20;
$viewAll     = false;       // when true → NO LIMIT in SQL

$editing            = null;   // will hold form data for add/edit
$hasValidationError = false;
$errorMsgLocal      = '';

$hasShowInMenuCol = col_exists($con, 'jos_admin_menus', 'show_in_menu');

/* -------------------------------------------------------------
 * HANDLE POST (SAVE / DELETE / MODES / FILTERS / ACL)
 * -----------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ---- 0) CANCEL from Add/Edit -----------------------------
    if (isset($_POST['cancel_menu'])) {
        redirect_clean();
    }

    // ---- 1) SAVE (add / edit) -------------------------------
    if (isset($_POST['menu_form'])) {

        $id        = (int)($_POST['id'] ?? 0);
        $menu_name = trim($_POST['menu_name'] ?? '');
        $menu_link = trim($_POST['menu_link'] ?? '');
        $icon      = trim($_POST['icon'] ?? '');
        $remarks   = trim($_POST['remarks'] ?? '');
        $parent_id = (int)($_POST['parent_id'] ?? 0);
        $orderby   = (int)($_POST['orderby'] ?? 0);
        $status    = (int)($_POST['status'] ?? -1); // -1 => not selected

        // NEW: show_in_menu (hidden menu)
        $show_in_menu = (int)($_POST['show_in_menu'] ?? 1);
        if (!in_array($show_in_menu, [0,1], true)) $show_in_menu = 1;

        if ($orderby <= 0) { $orderby = 1; }

        // ==== VALIDATION: all fields compulsory except Remarks ====
        $errors = [];

        if ($menu_name === '') $errors[] = 'Menu Name is required.';
        if ($menu_link === '') $errors[] = 'Link is required.';
        if ($icon === '')      $errors[] = 'Icon filename is required.';
        if ($orderby <= 0)     $errors[] = 'Order is required and must be greater than 0.';
        if (!in_array($status, [0, 1], true)) $errors[] = 'Status is required.';

        if (!empty($errors)) {
            // Validation failed – stay on form, keep values
            $hasValidationError = true;
            $errorMsgLocal      = implode(' ', $errors);

            $mode    = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id'          => $id,
                'menu_name'   => $menu_name,
                'menu_link'   => $menu_link,
                'icon'        => $icon,
                'remarks'     => $remarks,
                'parent_id'   => $parent_id,
                'orderby'     => $orderby,
                'status'      => ($status === -1 ? 1 : $status),
                'show_in_menu'=> $show_in_menu,
            ];
        } else {
            // INSERT / UPDATE
            if ($id > 0) {
                if ($hasShowInMenuCol) {
                    $sql = "UPDATE jos_admin_menus
                               SET menu_name = ?, menu_link = ?, icon = ?, remarks = ?,
                                   parent_id = ?, orderby = ?, status = ?, show_in_menu = ?
                             WHERE id = ?";
                    $stmt = $con->prepare($sql);
                    $stmt->bind_param(
                        'ssssiiiii',
                        $menu_name, $menu_link, $icon, $remarks,
                        $parent_id, $orderby, $status, $show_in_menu, $id
                    );
                } else {
                    $sql = "UPDATE jos_admin_menus
                               SET menu_name = ?, menu_link = ?, icon = ?, remarks = ?,
                                   parent_id = ?, orderby = ?, status = ?
                             WHERE id = ?";
                    $stmt = $con->prepare($sql);
                    $stmt->bind_param(
                        'ssssiiii',
                        $menu_name, $menu_link, $icon, $remarks,
                        $parent_id, $orderby, $status, $id
                    );
                }
                $stmt->execute();
                $stmt->close();
                set_flash('menu_flash', 'Menu updated successfully.');
            } else {
                if ($hasShowInMenuCol) {
                    $sql = "INSERT INTO jos_admin_menus
                                (menu_name, menu_link, icon, remarks, parent_id, orderby, status, show_in_menu)
                            VALUES (?,?,?,?,?,?,?,?)";
                    $stmt = $con->prepare($sql);
                    $stmt->bind_param(
                        'ssssiiii',
                        $menu_name, $menu_link, $icon, $remarks,
                        $parent_id, $orderby, $status, $show_in_menu
                    );
                } else {
                    $sql = "INSERT INTO jos_admin_menus
                                (menu_name, menu_link, icon, remarks, parent_id, orderby, status)
                            VALUES (?,?,?,?,?,?,?)";
                    $stmt = $con->prepare($sql);
                    $stmt->bind_param(
                        'ssssiii',
                        $menu_name, $menu_link, $icon, $remarks,
                        $parent_id, $orderby, $status
                    );
                }
                $stmt->execute();
                $stmt->close();
                set_flash('menu_flash', 'Menu added successfully.');
            }

            redirect_clean(); // back to list, clean URL
        }
    }

    // ---- 2) DELETE -------------------------------------------
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM jos_admin_menus WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('menu_flash', 'Menu deleted successfully.');
        redirect_clean();
    }

    // ---- 3) ACL SAVE -----------------------------------------
    if (isset($_POST['acl_save']) && isset($_POST['menu_id'])) {
        $menuAclId = (int)$_POST['menu_id'];
        $perms     = $_POST['perms'] ?? [];

        if ($menuAclId > 0) {
            // Delete existing ACL rows for this menu
            $stmt = $con->prepare("DELETE FROM jos_admin_rolemenus WHERE menu_id = ?");
            $stmt->bind_param('i', $menuAclId);
            $stmt->execute();
            $stmt->close();

            // Fetch all roles to iterate
            $roles = [];
            $rs = $con->query("SELECT id FROM jos_admin_roles");
            while ($r = $rs->fetch_assoc()) {
                $roles[] = (int)$r['id'];
            }
            $rs->close();

            // Insert new rows
            $stmt = $con->prepare("INSERT INTO jos_admin_rolemenus
                                   (menu_id, role_id, can_view, can_add, can_edit, can_delete)
                                   VALUES (?,?,?,?,?,?)");
            foreach ($roles as $rid) {
                $rPerm = $perms[$rid] ?? [];
                $view  = !empty($rPerm['view'])   ? 1 : 0;
                $add   = !empty($rPerm['add'])    ? 1 : 0;
                $edit  = !empty($rPerm['edit'])   ? 1 : 0;
                $del   = !empty($rPerm['delete']) ? 1 : 0;

                // If all zero, skip inserting row
                if ($view || $add || $edit || $del) {
                    $stmt->bind_param('iiiiii', $menuAclId, $rid, $view, $add, $edit, $del);
                    $stmt->execute();
                }
            }
            $stmt->close();
            set_flash('menu_flash', 'Access permissions updated.');
        }

        redirect_clean();
    }

    // ---- 4) MODES (add / edit / acl) -------------------------
    if (isset($_POST['mode']) && !$hasValidationError) {
        $modePost = $_POST['mode'];
        if ($modePost === 'edit') {
            $mode   = 'edit';
            $editId = (int)($_POST['edit_id'] ?? 0);
        } elseif ($modePost === 'acl') {
            $mode      = 'acl';
            $aclMenuId = (int)($_POST['acl_menu_id'] ?? 0);
        } elseif ($modePost === 'add') {
            $mode = 'add';
        } else {
            $mode = '';
        }
    }

    // ---- 5) FILTERS + SORT + PAGINATION + VIEW ALL -----------
    if (isset($_POST['filter_submit']) || isset($_POST['view_all']) || isset($_POST['page'])) {
        $q          = trim($_POST['q'] ?? '');
        $parentFilt = $_POST['parent'] ?? 'all';
        $statusFilt = $_POST['status'] ?? 'all';
        $sort       = $_POST['sort'] ?? 'order_asc';
        $page       = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll    = isset($_POST['view_all']); // if button pressed
    }

} // if POST

/* -------------------------------------------------------------
 * PARENTS DROPDOWN (multi-level, supports level 3+)
 * -----------------------------------------------------------*/
// Fetch all menus once
$parents  = [];
$allMenus = [];

$rParent = $con->query("
    SELECT id, parent_id, menu_name
      FROM jos_admin_menus
     ORDER BY parent_id, orderby, menu_name, id
");
while ($row = $rParent->fetch_assoc()) {
    $allMenus[] = $row;
}
$rParent->close();

if (!function_exists('build_parent_flat')) {
    function build_parent_flat($menus, $parentId = 0, $prefix = '')
    {
        $out = [];
        foreach ($menus as $m) {
            if ((int)$m['parent_id'] === (int)$parentId) {
                $label = ($prefix === '') ? $m['menu_name'] : ($prefix . ' › ' . $m['menu_name']);
                $out[] = [
                    'id'    => (int)$m['id'],
                    'label' => $label,
                ];
                $out = array_merge($out, build_parent_flat($menus, (int)$m['id'], $label));
            }
        }
        return $out;
    }
}
$parents = build_parent_flat($allMenus, 0, '');

/* -------------------------------------------------------------
 * EDIT RECORD (if mode=edit and no local $editing from validation)
 * -----------------------------------------------------------*/
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM jos_admin_menus WHERE id = ?");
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

if ($q !== '') {
    $where .= " AND (m.menu_name LIKE CONCAT('%', ?, '%')
                 OR m.menu_link LIKE CONCAT('%', ?, '%')
                 OR m.remarks   LIKE CONCAT('%', ?, '%')) ";
    $params[] = $q;
    $params[] = $q;
    $params[] = $q;
    $types   .= 'sss';
}

if ($parentFilt !== 'all') {
    $where   .= " AND m.parent_id = ? ";
    $params[] = (int)$parentFilt;
    $types   .= 'i';
}

if ($statusFilt !== 'all') {
    $where   .= " AND m.status = ? ";
    $params[] = (int)$statusFilt;
    $types   .= 'i';
}

/* -------------------------------------------------------------
 * SORT CLAUSE
 * -----------------------------------------------------------*/
switch ($sort) {
    case 'order_desc':
        $orderBy = " ORDER BY m.parent_id, m.orderby DESC, m.menu_name ASC ";
        break;
    case 'name_asc':
        $orderBy = " ORDER BY m.menu_name ASC ";
        break;
    case 'name_desc':
        $orderBy = " ORDER BY m.menu_name DESC ";
        break;
    case 'id_desc':
        $orderBy = " ORDER BY m.id DESC ";
        break;
    case 'id_asc':
        $orderBy = " ORDER BY m.id ASC ";
        break;
    case 'order_asc':
    default:
        $orderBy = " ORDER BY m.parent_id, m.orderby ASC, m.menu_name ASC ";
        $sort    = 'order_asc';
        break;
}

/* -------------------------------------------------------------
 * TOTAL COUNT FOR PAGINATION
 * -----------------------------------------------------------*/
$sqlCount = "SELECT COUNT(*) AS total
               FROM jos_admin_menus m
          LEFT JOIN jos_admin_menus p ON p.id = m.parent_id
              $where";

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
 * FETCH MENUS LIST (with filters + sort + pagination / view all)
 * -----------------------------------------------------------*/
$baseListSql = "SELECT m.*,
                       p.menu_name AS parent_name
                  FROM jos_admin_menus m
             LEFT JOIN jos_admin_menus p ON p.id = m.parent_id
                 $where
                 $orderBy";

if ($useLimit) {
    $sqlList   = $baseListSql . " LIMIT ? OFFSET ?";
    $typesList = $types . 'ii';
    $paramsList = $params;
    $paramsList[] = $perPage;
    $paramsList[] = $offset;
} else {
    $sqlList   = $baseListSql;
    $typesList = $types;
    $paramsList = $params;
}

$stmtList = $con->prepare($sqlList);
if (!empty($paramsList)) {
    $stmtList->bind_param($typesList, ...$paramsList);
}
$stmtList->execute();
$resMenus = $stmtList->get_result();

$menus = [];
while ($row = $resMenus->fetch_assoc()) {
    $menus[] = $row;
}
$stmtList->close();

/* -------------------------------------------------------------
 * SHELL VARIABLES
 * -----------------------------------------------------------*/
$user        = current_user() ?? [];
$pageTitle   = $menuMetaTitle;        // <title> in browser tab
$systemTitle = 'ERP Console';
$systemCode  = 'AGCM';

$userName    = $user['name'] ?? 'User';
$userLoginId = $user['login_id'] ?? ($user['email'] ?? ($user['mobile_no'] ?? ''));

$flashMsg = get_flash('menu_flash');
$errorMsg = get_flash('menu_error');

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
        <div class="alert danger" id="flash-band"><?php echo h($errorMsg); ?></div>
        <div class="flash-toast error" id="flash-toast"><?php echo h($errorMsg); ?></div>
    <?php elseif ($flashMsg): ?>
        <div class="alert success" id="flash-band"><?php echo h($flashMsg); ?></div>
        <div class="flash-toast" id="flash-toast"><?php echo h($flashMsg); ?></div>
    <?php endif; ?>

    <!-- ====================== ADD / EDIT FORM ====================== -->
    <?php if ($mode === 'add' || $mode === 'edit' || $hasValidationError): ?>
        <?php
        $row = $editing ?? [
            'id'           => 0,
            'menu_name'    => '',
            'menu_link'    => '',
            'icon'         => '',
            'remarks'      => '',
            'parent_id'    => 0,
            'orderby'      => 1,
            'status'       => 1,
            'show_in_menu' => 1,
        ];
        $currentIdForParent = (int)$row['id'];
        ?>
        <div class="card" style="padding:24px 28px; margin:16px 0; background:#ffffff; border-radius:16px;">

            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2 class="card-title" style="margin:0;">
                    <?php echo ($mode === 'edit') ? 'Edit Menu' : 'Add Menu'; ?>
                </h2>

                <form method="post" style="margin:0;">
                    <button type="submit" class="btn secondary" style="background:#e5f0ff; color:#1f2933;">
                        ← Back to List
                    </button>
                </form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1" style="width:100%;">
                <input type="hidden" name="menu_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div class="form-grid-2" style="display:grid; grid-template-columns:1fr 1fr; gap:20px;">

                    <div class="field">
                        <label>Menu Name<span class="req">*</span></label>
                        <input type="text" name="menu_name" class="inp" style="width:100%;"
                               required value="<?php echo h($row['menu_name']); ?>">
                    </div>

                    <div class="field">
                        <label>Parent</label>
                        <select name="parent_id" class="inp" style="width:100%;">
                            <option value="0">Top (no parent)</option>
                            <?php foreach ($parents as $p): ?>
                                <?php if ($currentIdForParent > 0 && $currentIdForParent === (int)$p['id']) continue; ?>
                                <option value="<?php echo (int)$p['id']; ?>"
                                    <?php if ((int)$row['parent_id'] === (int)$p['id']) echo ' selected'; ?>>
                                    <?php echo h($p['label']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field" style="grid-column:1 / -1;">
                        <label>Link<span class="req">*</span></label>
                        <input type="text" name="menu_link" class="inp" style="width:100%;"
                               required placeholder="/index.php or /masters/xyz.php"
                               value="<?php echo h($row['menu_link']); ?>">
                    </div>

                    <div class="field" style="grid-column:1 / -1;">
                        <label>Icon (SVG filename)<span class="req">*</span></label>
                        <input type="text" name="icon" class="inp" style="width:100%;"
                               required placeholder="dashboard.svg"
                               value="<?php echo h($row['icon']); ?>">
                    </div>

                    <div class="field">
                        <label>Order<span class="req">*</span></label>
                        <input type="number" name="orderby" class="inp" style="width:100%;"
                               required min="1"
                               value="<?php echo (int)$row['orderby']; ?>">
                    </div>

                    <div class="field">
                        <label>Status<span class="req">*</span></label>
                        <select name="status" class="inp" style="width:100%;" required>
                            <option value="1"<?php if ((int)$row['status'] === 1) echo ' selected'; ?>>Active</option>
                            <option value="0"<?php if ((int)$row['status'] === 0) echo ' selected'; ?>>Inactive</option>
                        </select>
                    </div>

                    <?php if ($hasShowInMenuCol): ?>
                    <div class="field" style="grid-column:1 / -1;">
                        <label>Show in Top Menu</label>
                        <select name="show_in_menu" class="inp" style="width:100%;">
                            <option value="1"<?php if ((int)($row['show_in_menu'] ?? 1) === 1) echo ' selected'; ?>>
                                Yes (Visible in Menu)
                            </option>
                            <option value="0"<?php if ((int)($row['show_in_menu'] ?? 1) === 0) echo ' selected'; ?>>
                                No (Hidden – only for ACL)
                            </option>
                        </select>
                        <div style="font-size:12px;color:#6b7280;margin-top:6px;">
                            Tip: Use Hidden for pages like “Update Status” that need ACL but should not appear in top/sub menu.
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="field" style="grid-column:1 / -1;">
                        <label>Remarks</label>
                        <textarea name="remarks" class="inp" rows="3" style="width:100%;"><?php echo h($row['remarks']); ?></textarea>
                    </div>
                </div>

                <div class="form-actions" style="text-align:center; margin-top:28px;">
                    <button type="submit" class="btn success" style="min-width:140px;">Save Menu</button>

                    <button type="submit"
                        name="cancel_menu" value="1"
                        formnovalidate
                        class="btn secondary"
                        style="background:#e5e7eb; color:#111827; margin-left:8px;">
                        Cancel
                    </button>
                </div>
            </form>
        </div>

    <?php elseif ($mode === 'acl' && $aclMenuId > 0): ?>

        <?php
        // Fetch menu info
        $stmt = $con->prepare("SELECT id, menu_name FROM jos_admin_menus WHERE id=? LIMIT 1");
        $stmt->bind_param("i", $aclMenuId);
        $stmt->execute();
        $menuInfo = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$menuInfo) {
            echo "<div class='alert danger'>Menu not found.</div>";
        } else {
            // Fetch roles
            $roles = [];
            $rs = $con->query("SELECT id, name FROM jos_admin_roles ORDER BY orderby, name");
            while ($r = $rs->fetch_assoc()) $roles[] = $r;
            $rs->close();

            // Existing ACL
            $acl = [];
            $rs2 = $con->query(
                "SELECT role_id, can_view, can_add, can_edit, can_delete
                   FROM jos_admin_rolemenus
                  WHERE menu_id = " . (int)$aclMenuId
            );
            while ($r2 = $rs2->fetch_assoc()) $acl[(int)$r2['role_id']] = $r2;
            $rs2->close();
        ?>
        <div class="card" style="margin-top:20px; padding:20px 24px; border-radius:16px; background:#ffffff;">
            <div style="display:flex; justify-content:space-between; align-items:center;">
                <h2 style="margin:0;">Access Control – <?php echo h($menuInfo['menu_name']); ?></h2>

                <form method="post">
                    <button type="submit" class="btn secondary" style="background:#e5f0ff; color:#1f2933;">
                        ← Back to List
                    </button>
                </form>
            </div>

            <form method="post" style="margin-top:20px;">
                <input type="hidden" name="acl_save" value="1">
                <input type="hidden" name="menu_id" value="<?php echo (int)$aclMenuId; ?>">

                <table class="table">
                    <thead>
                        <tr>
                            <th>Role</th>
                            <th style="text-align:center;">View</th>
                            <th style="text-align:center;">Add</th>
                            <th style="text-align:center;">Edit</th>
                            <th style="text-align:center;">Delete</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($roles as $r):
                        $rid = (int)$r['id'];
                        $rowAcl = $acl[$rid] ?? ['can_view'=>0,'can_add'=>0,'can_edit'=>0,'can_delete'=>0];
                    ?>
                        <tr>
                            <td><?php echo h($r['name']); ?></td>
                            <td style="text-align:center;">
                                <input type="checkbox" name="perms[<?php echo $rid; ?>][view]" value="1"
                                    <?php if (!empty($rowAcl['can_view'])) echo 'checked'; ?>>
                            </td>
                            <td style="text-align:center;">
                                <input type="checkbox" name="perms[<?php echo $rid; ?>][add]" value="1"
                                    <?php if (!empty($rowAcl['can_add'])) echo 'checked'; ?>>
                            </td>
                            <td style="text-align:center;">
                                <input type="checkbox" name="perms[<?php echo $rid; ?>][edit]" value="1"
                                    <?php if (!empty($rowAcl['can_edit'])) echo 'checked'; ?>>
                            </td>
                            <td style="text-align:center;">
                                <input type="checkbox" name="perms[<?php echo $rid; ?>][delete]" value="1"
                                    <?php if (!empty($rowAcl['can_delete'])) echo 'checked'; ?>>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="form-actions" style="margin-top:24px; text-align:center;">
                    <button type="submit" class="btn success" style="min-width:160px;">Save Permissions</button>
                </div>
            </form>
        </div>
        <?php } ?>

    <?php else: ?>

        <!-- ====================== FILTERS (LIST MODE ONLY) ====================== -->
        <div class="card" style="margin:16px 0; padding:18px 20px; border-radius:16px; background:#ffffff; box-shadow:var(--shadow-soft);">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                <div class="card-title" style="font-weight:600;">Search &amp; Filters</div>

                <form method="post" style="margin:0;">
                    <input type="hidden" name="mode" value="add">
                    <button type="submit" class="btn primary">+ Add Menu</button>
                </form>
            </div>

            <form method="post" class="filters-row" autocomplete="off">
                <input type="hidden" name="filter_submit" value="1">
                <input type="hidden" name="page" value="1">

                <div class="field">
                    <label>Search name, link or remarks…</label>
                    <input type="text" name="q" class="inp" value="<?php echo h($q); ?>">
                </div>

                <div class="field">
                    <label>Parent</label>
                    <select name="parent" class="inp">
                        <option value="all"<?php if ($parentFilt === 'all') echo ' selected'; ?>>All Parents</option>
                        <?php foreach ($parents as $p): ?>
                            <option value="<?php echo (int)$p['id']; ?>"
                                <?php if ((string)$parentFilt === (string)$p['id']) echo ' selected'; ?>>
                                <?php echo h($p['label']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label>Status</label>
                    <select name="status" class="inp">
                        <option value="all"<?php if ($statusFilt === 'all') echo ' selected'; ?>>All Status</option>
                        <option value="1"<?php if ((string)$statusFilt === '1') echo ' selected'; ?>>Active</option>
                        <option value="0"<?php if ((string)$statusFilt === '0') echo ' selected'; ?>>Inactive</option>
                    </select>
                </div>

                <div class="field">
                    <label>Sort By</label>
                    <select name="sort" class="inp">
                        <option value="order_asc"<?php  if ($sort==='order_asc')  echo ' selected'; ?>>Order Level ↑</option>
                        <option value="order_desc"<?php if ($sort==='order_desc') echo ' selected'; ?>>Order Level ↓</option>
                        <option value="name_asc"<?php   if ($sort==='name_asc')   echo ' selected'; ?>>Name A–Z</option>
                        <option value="name_desc"<?php  if ($sort==='name_desc')  echo ' selected'; ?>>Name Z–A</option>
                        <option value="id_desc"<?php    if ($sort==='id_desc')    echo ' selected'; ?>>Newest first</option>
                        <option value="id_asc"<?php     if ($sort==='id_asc')     echo ' selected'; ?>>Oldest first</option>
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

        <!-- ====================== MENUS LIST ====================== -->
        <div class="card table-wrap" style="border-radius:16px;">
            <div class="card-title-row">
                <h2 class="card-title">Menus</h2>
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th>SR No</th>
                        <th>Name (Parent › Menu)</th>
                        <th>Link</th>
                        <th>Icon</th>
                        <th>Remarks</th>
                        <?php if ($hasShowInMenuCol): ?><th>Visibility</th><?php endif; ?>
                        <th>Order</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($menus)): ?>
                    <tr>
                        <td colspan="<?php echo $hasShowInMenuCol ? 9 : 8; ?>" style="text-align:center;">No menus found.</td>
                    </tr>
                <?php else: ?>
                    <?php $sr = $viewAll ? 1 : ($offset + 1); foreach ($menus as $m): ?>
                        <tr>
                            <td><?php echo $sr++; ?></td>
                            <td>
                                <?php
                                if (!empty($m['parent_name'])) {
                                    echo h($m['parent_name']) . ' › ' . h($m['menu_name']);
                                } else {
                                    echo 'Top › ' . h($m['menu_name']);
                                }
                                ?>
                            </td>
                            <td><?php echo h($m['menu_link']); ?></td>
                            <td><?php echo h($m['icon']); ?></td>
                            <td><?php echo h($m['remarks']); ?></td>

                            <?php if ($hasShowInMenuCol): ?>
                            <td>
                                <?php if ((int)($m['show_in_menu'] ?? 1) === 1): ?>
                                    <span class="badge active">Visible</span>
                                <?php else: ?>
                                    <span class="badge inactive">Hidden</span>
                                <?php endif; ?>
                            </td>
                            <?php endif; ?>

                            <td><?php echo (int)$m['orderby']; ?></td>
                            <td>
                                <?php if ((int)$m['status'] === 1): ?>
                                    <span class="badge active">Active</span>
                                <?php else: ?>
                                    <span class="badge inactive">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right; white-space:nowrap;">
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="mode" value="acl">
                                    <input type="hidden" name="acl_menu_id" value="<?php echo (int)$m['id']; ?>">
                                    <button type="submit" class="btn secondary btn-xs">ACL</button>
                                </form>

                                <form method="post" style="display:inline; margin-left:4px;">
                                    <input type="hidden" name="mode" value="edit">
                                    <input type="hidden" name="edit_id" value="<?php echo (int)$m['id']; ?>">
                                    <button type="submit" class="btn primary btn-xs">Edit</button>
                                </form>

                                <form method="post" style="display:inline; margin-left:4px;"
                                      onsubmit="return confirm('Delete this menu?');">
                                    <input type="hidden" name="delete_id" value="<?php echo (int)$m['id']; ?>">
                                    <button type="submit" class="btn danger btn-xs">Delete</button>
                                </form>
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
                    ?>
                </div>

                <?php if ($useLimit && $totalRows > $perPage): ?>
                <div style="display:flex; gap:6px;">
                    <?php if ($page > 1): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page - 1; ?>">
                            <input type="hidden" name="q" value="<?php echo h($q); ?>">
                            <input type="hidden" name="parent" value="<?php echo h($parentFilt); ?>">
                            <input type="hidden" name="status" value="<?php echo h($statusFilt); ?>">
                            <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                            <button type="submit" class="btn secondary btn-xs" style="margin-left:4px; background:#e5f0ff; color:#1f2933;">Prev</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                            <input type="hidden" name="q" value="<?php echo h($q); ?>">
                            <input type="hidden" name="parent" value="<?php echo h($parentFilt); ?>">
                            <input type="hidden" name="status" value="<?php echo h($statusFilt); ?>">
                            <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                            <button type="submit" class="btn secondary btn-xs" style="margin-left:4px; background:#e5f0ff; color:#1f2933;">Next</button>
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
.flash-toast.error{ background:#ef4444; }
.flash-toast.show{ opacity:1; transform:translateY(0); }

.badge.active{
    background:rgba(34,197,94,0.15);
    color:#166534;
}
.badge.inactive{
    background:rgba(239,68,68,0.15);
    color:#991b1b;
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
