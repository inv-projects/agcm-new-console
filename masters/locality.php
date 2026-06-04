<?php
// masters/locality.php – Locality Master (Single Page, Clean URL, POST-Only)
// Displays DB values as-is (so if DB rows are UPPERCASE, UI shows UPPERCASE)

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* -------------------------------------------------------------
 * Helpers
 * -----------------------------------------------------------*/
function h($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }

function set_flash($key, $msg) { $_SESSION[$key] = $msg; }
function get_flash($key) { $m = $_SESSION[$key] ?? ''; unset($_SESSION[$key]); return $m; }

function redirect_clean_locality() {
    header("Location: locality.php");
    exit;
}

function uppercase_input($s) {
    $s = trim((string)$s);
    if ($s === '') return '';
    if (function_exists('mb_strtoupper')) return mb_strtoupper($s, 'UTF-8');
    return strtoupper($s);
}

/* -------------------------------------------------------------
 * ACL + Meta
 * -----------------------------------------------------------*/
$acl = erp_get_menu_meta_and_acl($con);

$menuTitle  = $acl['title']  ?? "Locality Master";
$menuRemark = $acl['remark'] ?? "";

$canView   = $acl['can_view']   ?? false;
$canAdd    = $acl['can_add']    ?? false;
$canEdit   = $acl['can_edit']   ?? false;
$canDelete = $acl['can_delete'] ?? false;

$userObj = current_user() ?? [];

/* -------------------------------------------------------------
 * No View Permission
 * -----------------------------------------------------------*/
if (!$canView) {
    $CONTENT = "
    <div class='master-wrap'>
        <div class='headbar'><h1 class='page-title'>".h($menuTitle)."</h1><div class='page-subtitle'>".h($menuRemark)."</div></div>
        <div class='card' style='margin-top:20px;padding:24px;border-radius:16px;background:#fff;'>
            <div class='alert danger'>You do not have permission to view this page.</div>
        </div>
    </div>";
    require_once __DIR__ . '/../includes/ui_autoshell.php';
    exit;
}

/* -------------------------------------------------------------
 * State Variables
 * -----------------------------------------------------------*/
$mode = "";
$editId = 0;

$stateFilt = "all";
$districtFilt = "all";
$talukaFilt = "all";
$localityFilt = "";

$sort = "name_asc";
$page = 1;
$perPage = 20;
$viewAll = false;

$editing = null;
$hasValidationError = false;
$errorMsgLocal = "";

/* -------------------------------------------------------------
 * POST Handling
 * -----------------------------------------------------------*/
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Permission check for save/edit
    if (isset($_POST["locality_form"])) {
        $id = (int)($_POST["id"] ?? 0);
        if ($id == 0 && !$canAdd) {
            set_flash("locality_error", "You do not have permission to add localities.");
            redirect_clean_locality();
        }
        if ($id > 0 && !$canEdit) {
            set_flash("locality_error", "You do not have permission to edit localities.");
            redirect_clean_locality();
        }
    }

    // Permission check for delete
    if (isset($_POST["delete_id"]) && !$canDelete) {
        set_flash("locality_error", "You do not have permission to delete localities.");
        redirect_clean_locality();
    }

    // Cancel
    if (isset($_POST["cancel_locality"])) {
        redirect_clean_locality();
    }

    /* SAVE FORM */
    if (isset($_POST["locality_form"])) {

        $id         = (int)($_POST["id"] ?? 0);
        $stateid    = (int)($_POST["stateid"] ?? 0);
        $districtid = (int)($_POST["districtid"] ?? 0);
        $talukaid   = (int)($_POST["talukaid"] ?? 0);
        $nameRaw    = trim($_POST["name"] ?? "");

        // Use uppercase for input value and for comparison only.
        $nameForCompare = uppercase_input($nameRaw);
        $nameToStore    = $nameForCompare; // store uppercase (since you asked to keep capital letters in DB)

        $errors = [];

        if ($stateid <= 0)    $errors[] = "State is required.";
        if ($districtid <= 0) $errors[] = "District is required.";
        if ($talukaid <= 0)   $errors[] = "Taluka is required.";
        if ($nameRaw === "")  $errors[] = "Locality name is required.";
        if (mb_strlen($nameRaw) > 100) $errors[] = "Locality name cannot exceed 100 characters.";

        // Duplicate check (case-insensitive)
        if (empty($errors)) {
            if ($id > 0) {
                $st = $con->prepare("
                    SELECT COUNT(*) cnt 
                    FROM jos_crm_locality 
                    WHERE stateid=? AND districtid=? AND talukaid=? 
                    AND UPPER(TRIM(name)) = UPPER(TRIM(?)) AND id<>?
                ");
                $st->bind_param("iiisi", $stateid, $districtid, $talukaid, $nameForCompare, $id);
            } else {
                $st = $con->prepare("
                    SELECT COUNT(*) cnt 
                    FROM jos_crm_locality 
                    WHERE stateid=? AND districtid=? AND talukaid=? 
                    AND UPPER(TRIM(name)) = UPPER(TRIM(?))
                ");
                $st->bind_param("iiis", $stateid, $districtid, $talukaid, $nameForCompare);
            }

            $st->execute();
            $dup = $st->get_result()->fetch_assoc();
            $st->close();

            if ((int)$dup["cnt"] > 0) {
                $errors[] = "This locality already exists for the selected State–District–Taluka.";
            }
        }

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(" ", $errors);
            $mode = ($id > 0 ? "edit" : "add");
            $editing = [
                "id" => $id,
                "stateid" => $stateid,
                "districtid" => $districtid,
                "talukaid" => $talukaid,
                // show uppercase in input box
                "name" => $nameForCompare
            ];
        } else {
            if ($id > 0) {
                $st = $con->prepare("
                    UPDATE jos_crm_locality 
                    SET stateid=?, districtid=?, talukaid=?, name=? 
                    WHERE id=?
                ");
                $st->bind_param("iiisi", $stateid, $districtid, $talukaid, $nameToStore, $id);
                $st->execute();
                $st->close();
                set_flash("locality_flash", "Locality updated successfully.");
            } else {
                $st = $con->prepare("
                    INSERT INTO jos_crm_locality(stateid, districtid, talukaid, name)
                    VALUES(?, ?, ?, ?)
                ");
                $st->bind_param("iiis", $stateid, $districtid, $talukaid, $nameToStore);
                $st->execute();
                $st->close();
                set_flash("locality_flash", "Locality added successfully.");
            }

            redirect_clean_locality();
        }
    }

    /* DELETE */
    if (isset($_POST["delete_id"])) {
        $delId = (int)$_POST["delete_id"];
        $st = $con->prepare("DELETE FROM jos_crm_locality WHERE id=?");
        $st->bind_param("i", $delId);
        $st->execute();
        $st->close();

        set_flash("locality_flash", "Locality deleted successfully.");
        redirect_clean_locality();
    }

    /* MODE CHANGE */
    if (isset($_POST["mode"]) && !$hasValidationError) {
        $mode = $_POST["mode"];
        if ($mode === "edit") $editId = (int)($_POST["edit_id"] ?? 0);
    }

    /* FILTERS */
    if (isset($_POST["filter_submit"]) || isset($_POST["view_all"]) || isset($_POST["page"])) {
        $stateFilt    = $_POST["state"] ?? "all";
        $districtFilt = $_POST["district"] ?? "all";
        $talukaFilt   = $_POST["taluka"] ?? "all";
        $localityFilt = trim($_POST["locality"] ?? "");
        $sort         = $_POST["sort"] ?? "name_asc";
        $page         = max(1, (int)($_POST["page"] ?? 1));
        $viewAll      = isset($_POST["view_all"]);
    }
}

/* -------------------------------------------------------------
 * Load Dropdown Data (use raw DB values; do not alter case)
 * -----------------------------------------------------------*/
$statesList = [];
$r = $con->query("SELECT id, name FROM jos_crm_mstates ORDER BY name");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        // keep name as in DB (uppercase if DB has uppercase)
        $statesList[] = $row;
    }
    $r->close();
}

$districtsList = [];
$r = $con->query("SELECT id, stateid, name FROM jos_crm_district ORDER BY name");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $districtsList[] = $row;
    }
    $r->close();
}

$talukasList = [];
$r = $con->query("SELECT id, districtid, name FROM jos_crm_mcitys ORDER BY name");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $talukasList[] = $row;
    }
    $r->close();
}

/* -------------------------------------------------------------
 * Edit Mode – Load record
 * -----------------------------------------------------------*/
if ($mode === "edit" && $editId > 0 && $editing === null) {
    $st = $con->prepare("SELECT * FROM jos_crm_locality WHERE id=?");
    $st->bind_param("i", $editId);
    $st->execute();
    $editing = $st->get_result()->fetch_assoc();
    $st->close();

    if ($editing) {
        // show uppercase in input (use DB value as-is)
        $editing['name'] = uppercase_input($editing['name']);
    }
}

/* -------------------------------------------------------------
 * Build WHERE (filters)
 * -----------------------------------------------------------*/
$where  = " WHERE 1 ";
$params = [];
$types  = "";

if ($stateFilt !== "all" && $stateFilt !== "") {
    $where .= " AND l.stateid=? ";
    $params[] = (int)$stateFilt;
    $types .= "i";
}

if ($districtFilt !== "all" && $districtFilt !== "") {
    $where .= " AND l.districtid=? ";
    $params[] = (int)$districtFilt;
    $types .= "i";
}

if ($talukaFilt !== "all" && $talukaFilt !== "") {
    $where .= " AND l.talukaid=? ";
    $params[] = (int)$talukaFilt;
    $types .= "i";
}

if ($localityFilt !== "") {
    $where .= " AND UPPER(l.name) LIKE CONCAT('%', UPPER(?), '%') ";
    $params[] = $localityFilt;
    $types .= "s";
}

/* -------------------------------------------------------------
 * Sort
 * -----------------------------------------------------------*/
switch ($sort) {
    case "name_desc": $orderBy = " ORDER BY l.name DESC "; break;
    case "id_desc":   $orderBy = " ORDER BY l.id DESC "; break;
    case "id_asc":    $orderBy = " ORDER BY l.id ASC "; break;
    default:          $orderBy = " ORDER BY l.name ASC "; $sort = "name_asc"; break;
}

/* -------------------------------------------------------------
 * Count
 * -----------------------------------------------------------*/
$st = $con->prepare("SELECT COUNT(*) total FROM jos_crm_locality l $where");
if (!empty($params)) $st->bind_param($types, ...$params);
$st->execute();
$totalRows = (int)($st->get_result()->fetch_assoc()["total"] ?? 0);
$st->close();

/* -------------------------------------------------------------
 * Pagination
 * -----------------------------------------------------------*/
$useLimit = !$viewAll;

if ($useLimit) {
    $totalPages = max(1, ceil($totalRows / $perPage));
    if ($page > $totalPages) $page = $totalPages;
    $offset = ($page - 1) * $perPage;
} else {
    $totalPages = 1;
    $offset = 0;
}

/* -------------------------------------------------------------
 * Fetch List (use raw DB names; do not change case)
 * -----------------------------------------------------------*/
$sqlList = "
SELECT 
    l.*, 
    s.name AS state_name, 
    d.name AS district_name, 
    t.name AS taluka_name
FROM jos_crm_locality l
LEFT JOIN jos_crm_mstates s   ON s.id = l.stateid
LEFT JOIN jos_crm_district d  ON d.id = l.districtid
LEFT JOIN jos_crm_mcitys t    ON t.id = l.talukaid
$where
$orderBy
";

if ($useLimit) $sqlList .= " LIMIT $perPage OFFSET $offset";

$st = $con->prepare($sqlList);
if (!empty($params)) $st->bind_param($types, ...$params);
$st->execute();
$rs = $st->get_result();

$localities = [];
while ($row = $rs->fetch_assoc()) {
    // keep DB values as-is (uppercase in DB remains uppercase here)
    $localities[] = $row;
}
$st->close();

/* -------------------------------------------------------------
 * Flash Messages
 * -----------------------------------------------------------*/
$flashMsg = get_flash("locality_flash");
$errorMsg = get_flash("locality_error");
if ($errorMsgLocal) $errorMsg = $errorMsgLocal;

/* -------------------------------------------------------------
 * PAGE CONTENT
 * -----------------------------------------------------------*/
ob_start();
?>

<div class="master-wrap">

    <div class="headbar">
        <div>
            <h1 class="page-title"><?php echo h($menuTitle); ?></h1>
            <div class="page-subtitle"><?php echo h($menuRemark); ?></div>
        </div>
    </div>

    <?php if ($errorMsg): ?>
        <div class="alert danger" id="flash-band"><?php echo h($errorMsg); ?></div>
        <div class="flash-toast error" id="flash-toast"><?php echo h($errorMsg); ?></div>
    <?php elseif ($flashMsg): ?>
        <div class="alert success" id="flash-band"><?php echo h($flashMsg); ?></div>
        <div class="flash-toast" id="flash-toast"><?php echo h($flashMsg); ?></div>
    <?php endif; ?>

    <!-- FORM -->
    <?php if ($mode === "add" || $mode === "edit" || $hasValidationError): ?>

        <?php
        $row = $editing ?? [
            "id" => 0,
            "stateid" => 0,
            "districtid" => 0,
            "talukaid" => 0,
            "name" => ""
        ];
        ?>

        <div class="card" style="padding:24px 28px;margin:16px 0;background:#fff;border-radius:16px;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                <h2 class="card-title"><?php echo ($mode === "edit") ? "Edit Locality" : "Add Locality"; ?></h2>
                <form method="post"><button type="submit" class="btn secondary">← Back to List</button></form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1">

                <input type="hidden" name="locality_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div class="form-grid-4" style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr;gap:20px;">

                    <div class="field">
                        <label>State<span class="req">*</span></label>
                        <select name="stateid" class="inp" required>
                            <option value="">Select State</option>
                            <?php foreach ($statesList as $s): ?>
                                <option value="<?php echo (int)$s['id']; ?>"
                                    <?php if ((int)$row['stateid'] === (int)$s['id']) echo "selected"; ?>>
                                    <?php echo h($s['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>District<span class="req">*</span></label>
                        <select name="districtid" class="inp" required>
                            <option value="">Select District</option>
                            <?php foreach ($districtsList as $d): ?>
                                <option value="<?php echo (int)$d['id']; ?>"
                                    data-state="<?php echo (int)$d['stateid']; ?>"
                                    <?php if ((int)$row['districtid'] === (int)$d['id']) echo "selected"; ?>>
                                    <?php echo h($d['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>Taluka<span class="req">*</span></label>
                        <select name="talukaid" class="inp" required>
                            <option value="">Select Taluka</option>
                            <?php foreach ($talukasList as $t): ?>
                                <option value="<?php echo (int)$t['id']; ?>"
                                    data-district="<?php echo (int)$t['districtid']; ?>"
                                    <?php if ((int)$row['talukaid'] === (int)$t['id']) echo "selected"; ?>>
                                    <?php echo h($t['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>Locality Name<span class="req">*</span></label>
                        <input type="text" 
                               name="name"
                               class="inp"
                               style="text-transform:uppercase;"
                               maxlength="100"
                               required
                               value="<?php echo h($row['name']); ?>">
                    </div>

                </div>

                <div class="form-actions" style="text-align:center;margin-top:28px;">
                    <button type="submit" class="btn success">Save Locality</button>
                    <button type="submit" name="cancel_locality" value="1" class="btn secondary">Cancel</button>
                </div>

            </form>
        </div>

    <?php else: ?>

        <!-- FILTERS -->
        <div class="card" style="margin:16px 0;padding:18px 20px;border-radius:16px;background:#fff;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                <div class="card-title">Search & Filters</div>
                <?php if ($canAdd): ?>
                    <form method="post"><input type="hidden" name="mode" value="add"><button class="btn primary">+ Add Locality</button></form>
                <?php endif; ?>
            </div>

            <form method="post" class="filters-row">
                <input type="hidden" name="filter_submit" value="1">
                <input type="hidden" name="page" value="1">

                <div class="field">
                    <label>State</label>
                    <select name="state" class="inp">
                        <option value="all">All States</option>
                        <?php foreach ($statesList as $s): ?>
                            <option value="<?php echo (int)$s['id']; ?>" <?php if ((string)$stateFilt === (string)$s['id']) echo "selected"; ?>>
                                <?php echo h($s['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label>District</label>
                    <select name="district" class="inp">
                        <option value="all">All Districts</option>
                        <?php foreach ($districtsList as $d): ?>
                            <option value="<?php echo (int)$d['id']; ?>" data-state="<?php echo (int)$d['stateid']; ?>" <?php if ((string)$districtFilt === (string)$d['id']) echo "selected"; ?>>
                                <?php echo h($d['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label>Taluka</label>
                    <select name="taluka" class="inp">
                        <option value="all">All Talukas</option>
                        <?php foreach ($talukasList as $t): ?>
                            <option value="<?php echo (int)$t['id']; ?>" data-district="<?php echo (int)$t['districtid']; ?>" <?php if ((string)$talukaFilt === (string)$t['id']) echo "selected"; ?>>
                                <?php echo h($t['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label>Locality</label>
                    <input type="text" name="locality" class="inp" style="text-transform:uppercase;" value="<?php echo h($localityFilt); ?>">
                </div>

                <div class="field">
                    <label>Sort By</label>
                    <select name="sort" class="inp">
                        <option value="name_asc"  <?php if ($sort == 'name_asc') echo 'selected'; ?>>Locality A–Z</option>
                        <option value="name_desc" <?php if ($sort == 'name_desc') echo 'selected'; ?>>Locality Z–A</option>
                        <option value="id_desc"   <?php if ($sort == 'id_desc') echo 'selected'; ?>>Newest First</option>
                        <option value="id_asc"    <?php if ($sort == 'id_asc') echo 'selected'; ?>>Oldest First</option>
                    </select>
                </div>

                <div class="field field-actions">
                    <button class="btn primary" type="submit">Search</button>
                    <button class="btn secondary" type="submit" name="view_all" value="1">View All</button>
                </div>

            </form>
        </div>

        <!-- LIST -->
        <div class="card table-wrap">
            <div class="card-title-row">
                <h2 class="card-title">Localities</h2>
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th>Sr No</th>
                        <th>State</th>
                        <th>District</th>
                        <th>Taluka</th>
                        <th>Locality</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (empty($localities)): ?>
                        <tr><td colspan="6" style="text-align:center;">No localities found.</td></tr>
                    <?php else: ?>
                        <?php $sr = $offset + 1; foreach ($localities as $loc): ?>
                            <tr>
                                <td><?php echo $sr++; ?></td>
                                <td><?php echo h($loc["state_name"]); ?></td>
                                <td><?php echo h($loc["district_name"]); ?></td>
                                <td><?php echo h($loc["taluka_name"]); ?></td>
                                <td><?php echo h($loc["name"]); ?></td>
                                <td style="text-align:right;white-space:nowrap;">
                                    <?php if ($canEdit): ?>
                                        <form method="post" style="display:inline;">
                                            <input type="hidden" name="mode" value="edit">
                                            <input type="hidden" name="edit_id" value="<?php echo (int)$loc['id']; ?>">
                                            <button class="btn primary btn-xs">Edit</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <form method="post" style="display:inline;" onsubmit="return confirm('Delete this locality?');">
                                            <input type="hidden" name="delete_id" value="<?php echo (int)$loc['id']; ?>">
                                            <button class="btn danger btn-xs">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;">
                <div class="text-muted" style="font-size:13px;">
                    <?php
                        if ($totalRows > 0) {
                            $from = $offset + 1;
                            $to   = $useLimit ? min($offset + $perPage, $totalRows) : $totalRows;
                        } else {
                            $from = $to = 0;
                        }
                        echo "Showing {$from}–{$to} of {$totalRows}";
                    ?>
                </div>

                <?php if ($useLimit && $totalRows > $perPage): ?>
                    <div style="display:flex;gap:6px;">

                        <?php if ($page > 1): ?>
                            <form method="post">
                                <input type="hidden" name="filter_submit" value="1">
                                <input type="hidden" name="page" value="<?php echo $page - 1; ?>">
                                <input type="hidden" name="state" value="<?php echo h($stateFilt); ?>">
                                <input type="hidden" name="district" value="<?php echo h($districtFilt); ?>">
                                <input type="hidden" name="taluka" value="<?php echo h($talukaFilt); ?>">
                                <input type="hidden" name="locality" value="<?php echo h($localityFilt); ?>">
                                <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                                <button class="btn secondary btn-xs">Prev</button>
                            </form>
                        <?php endif; ?>

                        <?php if ($page < $totalPages): ?>
                            <form method="post">
                                <input type="hidden" name="filter_submit" value="1">
                                <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                                <input type="hidden" name="state" value="<?php echo h($stateFilt); ?>">
                                <input type="hidden" name="district" value="<?php echo h($districtFilt); ?>">
                                <input type="hidden" name="taluka" value="<?php echo h($talukaFilt); ?>">
                                <input type="hidden" name="locality" value="<?php echo h($localityFilt); ?>">
                                <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                                <button class="btn secondary btn-xs">Next</button>
                            </form>
                        <?php endif; ?>

                    </div>
                <?php endif; ?>
            </div>
        </div>

    <?php endif; ?>

</div>

<style>
.flash-toast {
    position:fixed; right:24px; top:80px; z-index:9999;
    padding:10px 16px; border-radius:999px; font-size:13px;
    background:#16a34a; color:#fff; opacity:0; transform:translateY(-8px);
    transition:all .25s ease-out;
}
.flash-toast.error { background:#ef4444; }
.flash-toast.show { opacity:1; transform:translateY(0); }
</style>

<script>
document.addEventListener("DOMContentLoaded", function () {

    // Loader
    document.querySelectorAll("form[data-show-loader='1']").forEach(f => {
        f.addEventListener("submit", () => document.body.classList.add("is-loading"));
    });

    // Toast
    const toast = document.getElementById("flash-toast");
    if (toast) {
        setTimeout(() => toast.classList.add("show"), 100);
        setTimeout(() => toast.classList.remove("show"), 4000);
    }

    // Dependent dropdowns filtering
    function filterBy(select, attr, value) {
        if (!select) return;
        select.querySelectorAll("option").forEach(opt => {
            const dv = opt.getAttribute(attr);
            if (!dv) {
                opt.style.display = "";
                return;
            }
            if (value === "" || value === "all" || String(dv) === String(value)) {
                opt.style.display = "";
            } else {
                opt.style.display = "none";
                if (opt.selected) opt.selected = false;
            }
        });
    }

    const stateForm = document.querySelector("select[name='stateid']");
    const districtForm = document.querySelector("select[name='districtid']");
    const districtFilter = document.querySelector("select[name='district']");
    const talukaForm = document.querySelector("select[name='talukaid']");
    const talukaFilter = document.querySelector("select[name='taluka']");
    const stateFilter = document.querySelector("select[name='state']");

    if (stateForm && districtForm) {
        stateForm.addEventListener("change", () => filterBy(districtForm, "data-state", stateForm.value));
        if (stateForm.value) filterBy(districtForm, "data-state", stateForm.value);
    }
    if (stateFilter && districtFilter) {
        stateFilter.addEventListener("change", () => filterBy(districtFilter, "data-state", stateFilter.value));
        if (stateFilter.value && stateFilter.value !== "all") filterBy(districtFilter, "data-state", stateFilter.value);
    }
    if (districtForm && talukaForm) {
        districtForm.addEventListener("change", () => filterBy(talukaForm, "data-district", districtForm.value));
        if (districtForm.value) filterBy(talukaForm, "data-district", districtForm.value);
    }
    if (districtFilter && talukaFilter) {
        districtFilter.addEventListener("change", () => filterBy(talukaFilter, "data-district", districtFilter.value));
        if (districtFilter.value && districtFilter.value !== "all") filterBy(talukaFilter, "data-district", districtFilter.value);
    }

});
</script>

<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
