<?php
// masters/prodoperation.php
// Production Operation Master (single page, POST-only)
// Multi-resource support (comma-separated resourceids + names), uppercase storage, add/edit/delete, ACL
// Shows date (uses datetime, falls back to sysdate) and resolves resource names for display.

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* -------------------- Helpers -------------------- */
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

function redirect_clean_prodoperation() {
    header('Location: prodoperation.php');
    exit;
}

function normalize_name($name) {
    $name = preg_replace('/\s+/', ' ', trim($name ?? ''));
    if (function_exists('mb_strtoupper')) {
        return mb_strtoupper($name, 'UTF-8');
    }
    return strtoupper($name);
}

/* -------------------- ACL + Menu meta -------------------- */
$aclMeta = erp_get_menu_meta_and_acl($con);

$menuMetaTitle  = $aclMeta['title']      ?? 'Production Operation';
$menuMetaRemark = $aclMeta['remark']     ?? '';

$canView        = $aclMeta['can_view']   ?? false;
$canAdd         = $aclMeta['can_add']    ?? false;
$canEdit        = $aclMeta['can_edit']   ?? false;
$canDelete      = $aclMeta['can_delete'] ?? false;

$userObj       = current_user() ?? [];
$currentUserId = isset($userObj['id']) ? (int)$userObj['id'] : 0;

/* -------------------- Access check -------------------- */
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

/* -------------------- State -------------------- */
$mode        = '';   // '', 'add', 'edit'
$editId      = 0;

$searchName     = '';
$searchResource = '';
$page           = 1;
$perPage        = 20;
$viewAll        = false;

$editing            = null;
$hasValidationError = false;
$errorMsgLocal      = '';

/* -------------------- POST handling -------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Permission guards
    if (isset($_POST['prodop_form'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && !$canEdit) {
            set_flash('prodop_error', 'You do not have permission to edit production operations.');
            redirect_clean_prodoperation();
        }
        if ($id === 0 && !$canAdd) {
            set_flash('prodop_error', 'You do not have permission to add production operations.');
            redirect_clean_prodoperation();
        }
    }

    if (isset($_POST['delete_id']) && !$canDelete) {
        set_flash('prodop_error', 'You do not have permission to delete production operations.');
        redirect_clean_prodoperation();
    }

    // Cancel
    if (isset($_POST['cancel_prodop'])) {
        redirect_clean_prodoperation();
    }

    // Save (add / edit)
    if (isset($_POST['prodop_form'])) {
        $id         = (int)($_POST['id'] ?? 0);
        $nameRaw    = $_POST['name'] ?? '';
        $name       = normalize_name($nameRaw);
        $orderby    = (int)($_POST['orderby'] ?? 0);

        // resources: accept array (multi-select) or comma-separated string
        $resourceIds = [];
        if (isset($_POST['resource_id'])) {
            if (is_array($_POST['resource_id'])) {
                foreach ($_POST['resource_id'] as $rid) {
                    $rint = (int)$rid;
                    if ($rint > 0) $resourceIds[] = $rint;
                }
            } else {
                $parts = preg_split('/[,\s]+/', trim($_POST['resource_id']));
                foreach ($parts as $p) {
                    $rint = (int)$p;
                    if ($rint > 0) $resourceIds[] = $rint;
                }
            }
        }

        // Validation
        $errors = [];
        if ($name === '') {
            $errors[] = 'Name is required.';
        }
        if (mb_strlen($name) > 150) {
            $errors[] = 'Name cannot exceed 150 characters.';
        }

        if (empty($errors)) {
            // duplicate check
            if ($id > 0) {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_ierp_prod_operation WHERE UPPER(TRIM(name)) = UPPER(TRIM(?)) AND id <> ?";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('si', $name, $id);
            } else {
                $sqlDup = "SELECT COUNT(*) AS cnt FROM jos_ierp_prod_operation WHERE UPPER(TRIM(name)) = UPPER(TRIM(?))";
                $stmtDup = $con->prepare($sqlDup);
                $stmtDup->bind_param('s', $name);
            }
            $stmtDup->execute();
            $resDup = $stmtDup->get_result()->fetch_assoc();
            $stmtDup->close();

            if (!empty($resDup['cnt']) && (int)$resDup['cnt'] > 0) {
                $errors[] = 'This production operation already exists.';
            }
        }

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(' ', $errors);
            $mode = ($id > 0) ? 'edit' : 'add';
            $editing = [
                'id' => $id,
                'name' => $name,
                'resourceid' => implode(',', $resourceIds),
                'orderby' => $orderby
            ];
        } else {
            $now = date('Y-m-d H:i:s');

            // prepare resource name string and resourceid string
            $resourceStr = '';   // comma-separated names
            $resourceIdStr = ''; // comma-separated ids
            if (!empty($resourceIds)) {
                $resourceIdStr = implode(',', array_map('intval', $resourceIds));
                // fetch names in one query (safe because elements are ints)
                $resourceTable = 'jos_crm_resource_master';
                $check = $con->query("SHOW TABLES LIKE '".$con->real_escape_string($resourceTable)."'");
                if ($check && $check->num_rows > 0) {
                    $idList = $resourceIdStr;
                    $q = "SELECT id, name FROM $resourceTable WHERE id IN ($idList)";
                    $resq = $con->query($q);
                    $names = [];
                    while ($r = $resq->fetch_assoc()) {
                        $names[] = normalize_name($r['name'] ?? '');
                    }
                    $resourceStr = implode(',', $names);
                } else {
                    // table missing: keep numeric ids as resource string fallback
                    $resourceStr = $resourceIdStr;
                }
            }

            if ($id > 0) {
                $sql = "UPDATE jos_ierp_prod_operation
                        SET name = ?, resource = ?, resourceid = ?, orderby = ?, modified_by = ?, sysdate = ?
                        WHERE id = ?";
                $stmt = $con->prepare($sql);
                $stmt->bind_param('sssiisi', $name, $resourceStr, $resourceIdStr, $orderby, $currentUserId, $now, $id);
                $stmt->execute();
                $stmt->close();
                set_flash('prodop_flash', 'Production Operation updated successfully.');
            } else {
                $sql = "INSERT INTO jos_ierp_prod_operation (created_by, modified_by, sysdate, datetime, name, resource, resourceid, orderby)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $con->prepare($sql);
                $datetime = date('Y-m-d'); // use date; change to full datetime if desired
                $stmt->bind_param('iisssssi', $currentUserId, $currentUserId, $now, $datetime, $name, $resourceStr, $resourceIdStr, $orderby);
                $stmt->execute();
                $stmt->close();
                set_flash('prodop_flash', 'Production Operation added successfully.');
            }
            redirect_clean_prodoperation();
        }
    }

    // Delete
    if (isset($_POST['delete_id'])) {
        $delId = (int)$_POST['delete_id'];
        if ($delId > 0) {
            $stmt = $con->prepare("DELETE FROM jos_ierp_prod_operation WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $stmt->close();
        }
        set_flash('prodop_flash', 'Production Operation deleted successfully.');
        redirect_clean_prodoperation();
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
        $searchResource = trim($_POST['resource_search'] ?? '');
        $page = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
        $viewAll = isset($_POST['view_all']);
    }
}

/* -------------------- If editing: load record -------------------- */
if ($mode === 'edit' && $editId > 0 && $editing === null) {
    $se = $con->prepare("SELECT * FROM jos_ierp_prod_operation WHERE id = ?");
    $se->bind_param('i', $editId);
    $se->execute();
    $editing = $se->get_result()->fetch_assoc();
    $se->close();

    if ($editing) {
        $editing['name'] = normalize_name($editing['name'] ?? '');
        $editing['resourceid'] = $editing['resourceid'] ?? '';
        $editing['orderby'] = (int)($editing['orderby'] ?? 0);
    }
}

/* -------------------- Build where clause for list -------------------- */
$where = " WHERE 1 ";
$params = [];
$types = '';

if ($searchName !== '') {
    $where .= " AND t.name LIKE CONCAT('%', ?, '%') ";
    $params[] = $searchName;
    $types .= 's';
}
if ($searchResource !== '') {
    // search by resource id or fragment in resource name
    $where .= " AND (t.resource LIKE CONCAT('%', ?, '%') OR t.resourceid LIKE CONCAT('%', ?, '%')) ";
    $params[] = $searchResource;
    $params[] = $searchResource;
    $types .= 'ss';
}

/* -------------------- Sort & Count -------------------- */
$orderBy = " ORDER BY t.orderby ASC, t.id ASC ";

$sqlCount = "SELECT COUNT(*) AS total FROM jos_ierp_prod_operation t $where";
$stmtCount = $con->prepare($sqlCount);
if (!empty($params)) {
    $stmtCount->bind_param($types, ...$params);
}
$stmtCount->execute();
$resCount = $stmtCount->get_result()->fetch_assoc();
$totalRows = (int)($resCount['total'] ?? 0);
$stmtCount->close();

/* -------------------- Pagination -------------------- */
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

/* -------------------- Fetch list -------------------- */
$baseListSql = "SELECT t.* FROM jos_ierp_prod_operation t $where $orderBy";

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

$prodops = [];
while ($row = $resList->fetch_assoc()) {
    $row['name'] = normalize_name($row['name'] ?? '');
    $row['resource'] = $row['resource'] ? normalize_name($row['resource']) : '';
    $prodops[] = $row;
}
$stmtList->close();

/* -------------------- Load resources for dropdown (safe check + map) -------------------- */
$resources = [];
$resourceMap = []; // id => name
$resourceTable = 'jos_crm_resource_master';
$check = $con->query("SHOW TABLES LIKE '".$con->real_escape_string($resourceTable)."'");
if ($check && $check->num_rows > 0) {
    $rr = $con->prepare("SELECT id, name FROM ".$resourceTable." ORDER BY name ASC");
    $rr->execute();
    $resR = $rr->get_result();
    while ($r = $resR->fetch_assoc()) {
        $r['name'] = normalize_name($r['name'] ?? '');
        $resources[] = $r;
        $resourceMap[(int)$r['id']] = $r['name'];
    }
    $rr->close();
}

/* -------------------- Helper to convert resourceid csv to names -------------------- */
function resource_ids_to_names($idCsv, $resourceMap) {
    $idCsv = trim((string)$idCsv);
    if ($idCsv === '') return '';
    $parts = preg_split('/\s*,\s*/', $idCsv);
    $names = [];
    foreach ($parts as $p) {
        $pid = (int)$p;
        if ($pid > 0 && isset($resourceMap[$pid])) {
            $names[] = $resourceMap[$pid];
        } elseif ($pid > 0) {
            $names[] = (string)$pid; // fallback to id if name missing
        }
    }
    return $names ? implode(',', $names) : '';
}

/* -------------------- Helper to parse stored resource column (names or ids) into id array for select preload */
function resource_column_to_id_array($storedResource, $storedResourceIdCsv, $resourceMap) {
    $ids = [];
    // prefer explicit resourceid CSV if present
    if (!empty($storedResourceIdCsv)) {
        $parts = preg_split('/\s*,\s*/', $storedResourceIdCsv);
        foreach ($parts as $p) {
            $pid = (int)$p;
            if ($pid > 0) $ids[] = $pid;
        }
        return $ids;
    }
    // else, try to match stored resource names to map and get ids
    if (!empty($storedResource)) {
        $parts = preg_split('/\s*,\s*/', $storedResource);
        foreach ($parts as $namePart) {
            $namePart = normalize_name($namePart);
            foreach ($resourceMap as $rid => $rname) {
                if ($rname === $namePart) {
                    $ids[] = $rid;
                    break;
                }
            }
        }
    }
    return $ids;
}

/* -------------------- Render -------------------- */
$user        = $userObj;
$pageTitle   = $menuMetaTitle;
$systemTitle = 'ERP Console';
$systemCode  = 'AGCM';

$userName    = $user['name'] ?? 'User';
$userLoginId = $user['login_id'] ?? ($user['email'] ?? ($user['mobile_no'] ?? ''));

$flashMsg = get_flash('prodop_flash');
$errorMsg = get_flash('prodop_error');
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
        $row = $editing ?? ['id' => 0, 'name' => '', 'resourceid' => '', 'resource' => '', 'orderby' => 0];
        // compute selected ids for multi-select
        $selIds = resource_column_to_id_array($row['resource'] ?? '', $row['resourceid'] ?? '', $resourceMap);
        ?>
        <div class="card" style="padding:24px 28px; margin:16px 0; background:#ffffff; border-radius:16px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                <h2 class="card-title" style="margin:0;">
                    <?php echo ($mode === 'edit') ? 'Edit Production Operation' : 'Add Production Operation'; ?>
                </h2>

                <form method="post" style="margin:0;">
                    <button type="submit" class="btn secondary" style="background:#e5f0ff; color:#1f2933;">
                        ← Back to List
                    </button>
                </form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1" style="width:100%;">
                <input type="hidden" name="prodop_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div style="display:grid; grid-template-columns:1fr 320px; gap:12px;">
                    <div class="field">
                        <label>Operation Name<span class="req">*</span></label>
                        <input type="text" name="name" class="inp" maxlength="150" style="width:100%; text-transform:uppercase;"
                               required value="<?php echo h($row['name']); ?>">
                        <small class="muted">Max 150 chars. Will be stored in UPPERCASE.</small>
                    </div>

                    <div style="display:grid; gap:8px;">
                        <div class="field">
                            <label>Resource (multi-select)</label>

                            <!-- CHIPS / TAG CLOUD container -->
                            <div class="chips-container" id="resource-chips-<?php echo (int)$row['id']; ?>" aria-live="polite" tabindex="0">
                                <!-- chips inserted here by JS -->
                            </div>

                            <!-- native multi-select kept for form submission & accessibility -->
                            <select name="resource_id[]" class="inp resource-multiselect" id="resource-select-<?php echo (int)$row['id']; ?>"
                                    style="width:100%; min-height:140px;" multiple size="6">
                                <?php foreach ($resources as $res): ?>
                                    <option value="<?php echo (int)$res['id']; ?>" <?php if (in_array((int)$res['id'], $selIds, true)) echo 'selected'; ?>>
                                        <?php echo h($res['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <small class="muted">Hold Ctrl (or Cmd) to select multiple resources. Selected resources are shown as chips above and saved as comma-separated IDs & names.</small>
                        </div>

                        <div class="field">
                            <label>Order By</label>
                            <input type="number" name="orderby" class="inp" value="<?php echo (int)($row['orderby'] ?? 0); ?>" style="width:100%;">
                            <small class="muted">Lower numbers appear first.</small>
                        </div>
                    </div>
                </div>

                <div class="form-actions" style="text-align:center; margin-top:20px;">
                    <button type="submit" class="btn success" style="min-width:140px;">Save</button>
                    <button type="submit" name="cancel_prodop" value="1" formnovalidate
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
                    <button type="submit" class="btn primary">+ Add Operation</button>
                </form>
                <?php endif; ?>
            </div>

            <form method="post" class="filters-row" autocomplete="off">
                <input type="hidden" name="filter_submit" value="1">
                <input type="hidden" name="page" value="1">

                <div style="display:flex; gap:12px; align-items:end;">
                    <div class="field">
                        <label>Operation Name</label>
                        <input type="text" name="name_search" class="inp" placeholder="Search by name" value="<?php echo h($searchName); ?>">
                    </div>

                    <div class="field">
                        <label>Resource</label>
                        <select name="resource_search" class="inp">
                            <option value="">-- All --</option>
                            <?php foreach ($resources as $res): ?>
                                <option value="<?php echo h($res['id']); ?>" <?php if ((string)$res['id'] === (string)$searchResource) echo 'selected'; ?>>
                                    <?php echo h($res['name']); ?>
                                </option>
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
                <h2 class="card-title">Production Operation List</h2>
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th>SR No</th>
                        <th>Date</th>
                        <th>Operation Name</th>
                        <th>Resource</th>
                        <th>Order By</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($prodops)): ?>
                    <tr>
                        <td colspan="6" style="text-align:center;">No records found.</td>
                    </tr>
                <?php else: ?>
                    <?php $sr = $useLimit ? ($offset + 1) : 1; foreach ($prodops as $d): ?>
                        <tr>
                            <td><?php echo $sr++; ?></td>
                            <td>
                                <?php
                                // Prefer datetime if valid; else fall back to sysdate; format as DD-MM-YYYY
                                $dt = trim((string)($d['datetime'] ?? ''));
                                $outDate = '-';
                                if ($dt !== '' && $dt !== '0000-00-00') {
                                    $ts = strtotime($dt);
                                    if ($ts !== false) $outDate = date('d-m-Y', $ts);
                                } elseif (!empty($d['sysdate']) && $d['sysdate'] !== '0000-00-00 00:00:00') {
                                    $ts = strtotime($d['sysdate']);
                                    if ($ts !== false) $outDate = date('d-m-Y', $ts);
                                }
                                echo h($outDate);
                                ?>
                            </td>
                            <td><?php echo h($d['name']); ?></td>
                            <td>
                                <?php
                                // show resource names: either stored in resource column or resolve resourceid csv via map
                                $resourceOut = '';
                                if (!empty($d['resource'])) {
                                    // stored resource may contain names OR ids; try to detect numeric-only CSV
                                    $candidate = trim($d['resource']);
                                    if (preg_match('/^[0-9,\s]+$/', $candidate) && !empty($resourceMap)) {
                                        // numeric CSV stored in resource column -> resolve to names
                                        $resourceOut = resource_ids_to_names($candidate, $resourceMap);
                                    } else {
                                        $resourceOut = normalize_name($candidate);
                                    }
                                } elseif (!empty($d['resourceid'])) {
                                    $resourceOut = resource_ids_to_names($d['resourceid'], $resourceMap);
                                }
                                echo $resourceOut ? h($resourceOut) : '-';
                                ?>
                            </td>
                            <td><?php echo (int)($d['orderby'] ?? 0); ?></td>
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
                                      onsubmit="return confirm('Delete this production operation?');">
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
                            <input type="hidden" name="resource_search" value="<?php echo h($searchResource); ?>">
                            <button type="submit" class="btn secondary btn-xs"
                                    style="margin-left:4px; background:#e5f0ff; color:#1f2933;">Prev</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>
                        <form method="post">
                            <input type="hidden" name="filter_submit" value="1">
                            <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                            <input type="hidden" name="name_search" value="<?php echo h($searchName); ?>">
                            <input type="hidden" name="resource_search" value="<?php echo h($searchResource); ?>">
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
/* chips/tag-cloud styles */
.chips-container{
    min-height:40px;
    display:flex;
    align-items:center;
    flex-wrap:wrap;
    gap:8px;
    padding:8px;
    border:1px solid #e6e7eb;
    border-radius:10px;
    background: #fafafa;
    margin-bottom:8px;
    box-shadow: none;
}
.chips-container:focus{
    outline: 2px solid rgba(59,130,246,0.2);
}

.chip{
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:6px 10px;
    border-radius:999px;
    background: linear-gradient(180deg, #ffffff, #f3f4f6);
    border:1px solid rgba(31,41,55,0.06);
    font-size:13px;
    color:#111827;
    box-shadow:0 1px 0 rgba(16,24,40,0.03);
}
.chip .label{
    max-width:160px;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
}

.chip .remove{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    width:18px;
    height:18px;
    border-radius:50%;
    cursor:pointer;
    font-weight:700;
    line-height:1;
    background:transparent;
    border:none;
    color:#6b7280;
}
.chip .remove:hover{
    color:#ef4444;
}

/* small screens */
@media (max-width:640px){
    .chips-container{ gap:6px; padding:6px; }
    .chip { padding:5px 8px; font-size:12px; }
    .chip .label { max-width:100px; }
}

/* toast styles preserved */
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

    /* ------------------ Chips UI logic ------------------ */
    // For each resource multi-select on the page, wire up chips container sync
    document.querySelectorAll('select.resource-multiselect').forEach(function(selectEl){
        var id = selectEl.id || ('rs-' + Math.random().toString(36).slice(2,8));
        selectEl.id = selectEl.id || id;

        // find corresponding chips container (we placed id using row id)
        // fallback: use previousElementSibling if explicit id not found
        var chipsId = 'resource-chips-' + (selectEl.id.replace('resource-select-', '') || '');
        var chipsContainer = document.getElementById(chipsId);
        if (!chipsContainer) {
            // try previous element
            if (selectEl.previousElementSibling && selectEl.previousElementSibling.classList.contains('chips-container')) {
                chipsContainer = selectEl.previousElementSibling;
            } else {
                // create one above select
                chipsContainer = document.createElement('div');
                chipsContainer.className = 'chips-container';
                selectEl.parentNode.insertBefore(chipsContainer, selectEl);
            }
        }

        // create chips from selected options
        function refreshChips(){
            // clear
            chipsContainer.innerHTML = '';
            var selectedOptions = Array.from(selectEl.selectedOptions || []);
            if (selectedOptions.length === 0) {
                // show placeholder like muted text
                var placeholder = document.createElement('div');
                placeholder.className = 'muted';
                placeholder.style.fontSize = '13px';
                placeholder.style.color = '#6b7280';
                placeholder.textContent = 'No resources selected.';
                chipsContainer.appendChild(placeholder);
                return;
            }

            selectedOptions.forEach(function(opt){
                var chip = document.createElement('div');
                chip.className = 'chip';
                var label = document.createElement('div');
                label.className = 'label';
                label.textContent = opt.textContent.trim();
                chip.appendChild(label);

                var rem = document.createElement('button');
                rem.className = 'remove';
                rem.type = 'button';
                rem.title = 'Remove';
                rem.innerHTML = '×';
                rem.addEventListener('click', function (e) {
                    e.preventDefault();
                    // deselect the option and refresh
                    opt.selected = false;
                    // trigger change to ensure any other listeners run
                    var ev = new Event('change', { bubbles: true });
                    selectEl.dispatchEvent(ev);
                    refreshChips();
                });
                chip.appendChild(rem);

                chipsContainer.appendChild(chip);
            });
        }

        // initial render
        refreshChips();

        // when select changes, update chips
        selectEl.addEventListener('change', function () {
            refreshChips();
        });

        // allow clicking chips container label to focus select
        chipsContainer.addEventListener('click', function () {
            try { selectEl.focus(); } catch (e){}
        });
    });

});
</script>

<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
