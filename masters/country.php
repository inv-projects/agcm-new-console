<?php
// masters/country.php – Country Master (Single Page, Clean URL, POST-Only)
// UI/colors/layout follow the Taluka master (Add button is a blue rounded pill)

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}

date_default_timezone_set('Asia/Kolkata');

/* ---------------------------
 * Helpers
 * --------------------------*/
function h($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }

function set_flash($key, $msg) { $_SESSION[$key] = $msg; }
function get_flash($key) { $m = $_SESSION[$key] ?? ''; unset($_SESSION[$key]); return $m; }

function redirect_clean_country() {
    header("Location: country.php");
    exit;
}

function normalize_name($name) {
    $name = preg_replace('/\s+/', ' ', trim($name ?? ''));
    if (function_exists('mb_strtoupper')) return mb_strtoupper($name, 'UTF-8');
    return strtoupper($name);
}

/* ---------------------------
 * ACL + Meta
 * --------------------------*/
$acl = erp_get_menu_meta_and_acl($con);

$menuTitle  = $acl['title']  ?? "Country Master";
$menuRemark = $acl['remark'] ?? "";

$canView   = $acl['can_view']   ?? false;
$canAdd    = $acl['can_add']    ?? false;
$canEdit   = $acl['can_edit']   ?? false;
$canDelete = $acl['can_delete'] ?? false;

$userObj = current_user() ?? [];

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

/* ---------------------------
 * State
 * --------------------------*/
$mode = "";
$editId = 0;

$searchName = "";
$sort = "name_asc";
$page = 1;
$perPage = 20;
$viewAll = false;

$editing = null;
$hasValidationError = false;
$errorMsgLocal = "";

/* ---------------------------
 * POST Handling (POST-only)
 * --------------------------*/
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (isset($_POST["country_form"])) {
        $id = (int)($_POST["id"] ?? 0);
        if ($id == 0 && !$canAdd) {
            set_flash("country_error", "You do not have permission to add countries.");
            redirect_clean_country();
        }
        if ($id > 0 && !$canEdit) {
            set_flash("country_error", "You do not have permission to edit countries.");
            redirect_clean_country();
        }
    }

    if (isset($_POST["delete_id"]) && !$canDelete) {
        set_flash("country_error", "You do not have permission to delete countries.");
        redirect_clean_country();
    }

    // Cancel
    if (isset($_POST["cancel_country"])) {
        redirect_clean_country();
    }

    // Save
    if (isset($_POST["country_form"])) {
        $id = (int)($_POST["id"] ?? 0);
        $nameRaw = $_POST["name"] ?? '';

        $name = normalize_name($nameRaw);

        $errors = [];
        if ($name === "") $errors[] = "Country name is required.";
        if (mb_strlen($name) > 100) $errors[] = "Country name cannot exceed 100 characters.";

        // Duplicate check (case-insensitive)
        if (empty($errors)) {
            if ($id > 0) {
                $st = $con->prepare("SELECT COUNT(*) cnt FROM jos_crm_country WHERE UPPER(TRIM(name)) = UPPER(TRIM(?)) AND id<>?");
                $st->bind_param("si", $name, $id);
            } else {
                $st = $con->prepare("SELECT COUNT(*) cnt FROM jos_crm_country WHERE UPPER(TRIM(name)) = UPPER(TRIM(?))");
                $st->bind_param("s", $name);
            }
            $st->execute();
            $dup = $st->get_result()->fetch_assoc();
            $st->close();
            if ((int)$dup["cnt"] > 0) $errors[] = "This country already exists.";
        }

        if (!empty($errors)) {
            $hasValidationError = true;
            $errorMsgLocal = implode(" ", $errors);
            $mode = ($id > 0 ? "edit" : "add");
            $editing = ["id"=>$id, "name"=>$name];
        } else {
            if ($id > 0) {
                $st = $con->prepare("UPDATE jos_crm_country SET name=? WHERE id=?");
                $st->bind_param("si", $name, $id);
                $st->execute();
                $st->close();
                set_flash("country_flash", "Country updated successfully.");
            } else {
                $st = $con->prepare("INSERT INTO jos_crm_country(name) VALUES(?)");
                $st->bind_param("s", $name);
                $st->execute();
                $st->close();
                set_flash("country_flash", "Country added successfully.");
            }
            redirect_clean_country();
        }
    }

    // Delete
    if (isset($_POST["delete_id"])) {
        $delId = (int)$_POST["delete_id"];
        $st = $con->prepare("DELETE FROM jos_crm_country WHERE id=?");
        $st->bind_param("i", $delId);
        $st->execute();
        $st->close();
        set_flash("country_flash", "Country deleted successfully.");
        redirect_clean_country();
    }

    // Mode change
    if (isset($_POST["mode"]) && !$hasValidationError) {
        $mode = $_POST["mode"];
        if ($mode === "edit") $editId = (int)($_POST["edit_id"] ?? 0);
    }

    // Filters / pagination
    if (isset($_POST["filter_submit"]) || isset($_POST["view_all"]) || isset($_POST["page"])) {
        $searchName = trim($_POST["name_search"] ?? "");
        $sort = $_POST["sort"] ?? "name_asc";
        $page = max(1, (int)($_POST["page"] ?? 1));
        $viewAll = isset($_POST["view_all"]);
    }
}

/* ---------------------------
 * Edit load
 * --------------------------*/
if ($mode === "edit" && $editId > 0 && $editing === null) {
    $st = $con->prepare("SELECT * FROM jos_crm_country WHERE id=?");
    $st->bind_param("i", $editId);
    $st->execute();
    $editing = $st->get_result()->fetch_assoc();
    $st->close();
    if ($editing) $editing['name'] = normalize_name($editing['name'] ?? '');
}

/* ---------------------------
 * Build WHERE
 * --------------------------*/
$where = " WHERE 1 ";
$params = []; $types = "";

if ($searchName !== "") {
    $where .= " AND UPPER(name) LIKE CONCAT('%', UPPER(?), '%') ";
    $params[] = $searchName;
    $types .= "s";
}

/* ---------------------------
 * Sort
 * --------------------------*/
switch ($sort) {
    case "name_desc": $orderBy = " ORDER BY name DESC "; break;
    case "id_desc":   $orderBy = " ORDER BY id DESC "; break;
    case "id_asc":    $orderBy = " ORDER BY id ASC "; break;
    default:          $orderBy = " ORDER BY name ASC "; $sort = "name_asc"; break;
}

/* ---------------------------
 * Count
 * --------------------------*/
$st = $con->prepare("SELECT COUNT(*) total FROM jos_crm_country $where");
if (!empty($params)) $st->bind_param($types, ...$params);
$st->execute();
$totalRows = (int)($st->get_result()->fetch_assoc()["total"] ?? 0);
$st->close();

/* ---------------------------
 * Pagination
 * --------------------------*/
$useLimit = !$viewAll;
if ($useLimit) {
    $totalPages = max(1, ceil($totalRows / $perPage));
    if ($page > $totalPages) $page = $totalPages;
    $offset = ($page - 1) * $perPage;
} else {
    $totalPages = 1;
    $offset = 0;
}

/* ---------------------------
 * Fetch list
 * --------------------------*/
$sqlList = "SELECT * FROM jos_crm_country $where $orderBy";
if ($useLimit) $sqlList .= " LIMIT $perPage OFFSET $offset";

$st = $con->prepare($sqlList);
if (!empty($params)) $st->bind_param($types, ...$params);
$st->execute();
$rs = $st->get_result();

$countries = [];
while ($row = $rs->fetch_assoc()) {
    $row['name'] = normalize_name($row['name'] ?? '');
    $countries[] = $row;
}
$st->close();

/* ---------------------------
 * Flash
 * --------------------------*/
$flashMsg = get_flash("country_flash");
$errorMsg = get_flash("country_error");
if ($errorMsgLocal) $errorMsg = $errorMsgLocal;

/* ---------------------------
 * Page content
 * --------------------------*/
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
        $row = $editing ?? ["id"=>0, "name"=>""];
        ?>

        <div class="card" style="padding:24px 28px;margin:16px 0;background:#fff;border-radius:16px;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                <h2 class="card-title" style="margin:0;"><?php echo ($mode === "edit") ? "Edit Country" : "Add Country"; ?></h2>

                <!-- Back to list pill (styled like taluka) -->
                <form method="post" style="margin:0;">
                    <button type="submit" class="btn-pill-back" name="back_btn">← Back to List</button>
                </form>
            </div>

            <form method="post" autocomplete="off" data-show-loader="1" style="max-width:760px;">
                <input type="hidden" name="country_form" value="1">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">

                <div style="display:grid; grid-template-columns:1fr; gap:16px;">
                    <div class="field">
                        <label>Country Name<span class="req">*</span></label>
                        <input type="text" name="name" class="inp" maxlength="100" required style="width:100%; text-transform:uppercase;" value="<?php echo h($row['name']); ?>">
                        <small class="muted">Max 100 characters. Will be stored in UPPERCASE.</small>
                    </div>

                    <div style="text-align:center; margin-top:6px;">
                        <button type="submit" class="btn-save">Save Country</button>
                        <button type="submit" name="cancel_country" value="1" class="btn-cancel" formnovalidate>Cancel</button>
                    </div>
                </div>
            </form>
        </div>

    <?php else: ?>

        <!-- FILTERS -->
        <div class="card" style="margin:16px 0;padding:18px 20px;border-radius:16px;background:#fff;box-shadow:var(--shadow-soft);">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                <div class="card-title" style="font-weight:600;">Search & Filters</div>

                <!-- Add Country aligned right and styled like Taluka's + Add Taluka -->
                <?php if ($canAdd): ?>
                <form method="post" style="margin:0;">
                    <input type="hidden" name="mode" value="add">
                    <button type="submit" class="btn-add">+ Add Country</button>
                </form>
                <?php endif; ?>
            </div>

            <form method="post" class="filters-row" autocomplete="off">
                <input type="hidden" name="filter_submit" value="1">
                <input type="hidden" name="page" value="1">

                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:18px; align-items:end;">
                    <div class="field" style="margin:0;">
                        <label>Country</label>
                        <input type="text" name="name_search" class="inp" style="width:100%; text-transform:uppercase;" value="<?php echo h($searchName); ?>" placeholder="Search Country">
                    </div>

                    <div style="display:flex; gap:8px; justify-content:flex-end; align-items:center;">
                        <div class="field" style="margin:0;">
                            <label>Sort By</label>
                            <select name="sort" class="inp">
                                <option value="name_asc"  <?php if ($sort == 'name_asc') echo 'selected'; ?>>Name A–Z</option>
                                <option value="name_desc" <?php if ($sort == 'name_desc') echo 'selected'; ?>>Name Z–A</option>
                                <option value="id_desc"   <?php if ($sort == 'id_desc') echo 'selected'; ?>>Newest first</option>
                                <option value="id_asc"    <?php if ($sort == 'id_asc') echo 'selected'; ?>>Oldest first</option>
                            </select>
                        </div>

                        <div class="field field-actions">
                            <button class="btn-search" type="submit">Search</button>

                            <!-- View All pill (light-blue) -->
                            <button class="btn-pill-view" type="submit" name="view_all" value="1">View All</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- LIST -->
        <div class="card table-wrap" style="border-radius:16px;">
            <div class="card-title-row">
                <h2 class="card-title">Countries</h2>
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th>Sr No</th>
                        <th>Country</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($countries)): ?>
                        <tr><td colspan="3" style="text-align:center;">No countries found.</td></tr>
                    <?php else: ?>
                        <?php $sr = $offset + 1; foreach ($countries as $c): ?>
                            <tr>
                                <td><?php echo $sr++; ?></td>
                                <td><?php echo h($c['name']); ?></td>
                                <td style="text-align:right;white-space:nowrap;">
                                    <?php if ($canEdit): ?>
                                        <form method="post" style="display:inline;">
                                            <input type="hidden" name="mode" value="edit">
                                            <input type="hidden" name="edit_id" value="<?php echo (int)$c['id']; ?>">
                                            <button class="btn-action edit">Edit</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <form method="post" style="display:inline;" onsubmit="return confirm('Delete this country?');">
                                            <input type="hidden" name="delete_id" value="<?php echo (int)$c['id']; ?>">
                                            <button class="btn-action delete">Delete</button>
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
                                <input type="hidden" name="name_search" value="<?php echo h($searchName); ?>">
                                <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                                <button class="btn-page" type="submit">Prev</button>
                            </form>
                        <?php endif; ?>

                        <?php if ($page < $totalPages): ?>
                            <form method="post">
                                <input type="hidden" name="filter_submit" value="1">
                                <input type="hidden" name="page" value="<?php echo $page + 1; ?>">
                                <input type="hidden" name="name_search" value="<?php echo h($searchName); ?>">
                                <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                                <button class="btn-page" type="submit">Next</button>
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
    position:fixed; right:24px; top:80px; z-index:9999;
    padding:10px 16px; border-radius:999px; font-size:13px;
    background:#16a34a; color:#fff; box-shadow:var(--shadow-soft);
    opacity:0; transform:translateY(-8px); pointer-events:none; transition:all .25s ease-out;
}
.flash-toast.error { background:#ef4444; }
.flash-toast.show { opacity:1; transform:translateY(0); }

/* === Buttons & pills (matched to Taluka look) === */

/* Add (right-hand blue pill like Taluka "+ Add Taluka") */
.btn-add {
    display:inline-block;
    background:#0b6ea8;        /* taluka-like deep blue */
    color:#ffffff;
    border:0;
    padding:10px 16px;
    border-radius:999px;
    font-size:14px;
    cursor:pointer;
    box-shadow:0 4px 10px rgba(11,110,168,0.12);
    transition:transform .12s ease, box-shadow .12s ease;
}
.btn-add:hover { transform:translateY(-2px); box-shadow:0 8px 18px rgba(11,110,168,0.14); }

/* Back pill inside card (light blue pill) */
.btn-pill-back {
    display:inline-block;
    background:#e8f2ff;
    color:#0b3b56;
    border:0;
    padding:8px 14px;
    border-radius:999px;
    font-size:13px;
    cursor:pointer;
    transition:transform .12s ease;
}
.btn-pill-back:hover { transform:translateY(-1px); }

/* View All pill (light blue) */
.btn-pill-view {
    display:inline-block;
    background:#e8f2ff;
    color:#0b3b56;
    border:0;
    padding:8px 12px;
    border-radius:999px;
    font-size:13px;
    cursor:pointer;
    margin-left:8px;
}
.btn-pill-view:hover { transform:translateY(-1px); }

/* Search / Save / Cancel / small action buttons */
.btn-search {
    background:#0b6ea8;
    color:#fff;
    border:0;
    padding:8px 14px;
    border-radius:8px;
    cursor:pointer;
}
.btn-save {
    background:#16a34a;
    color:#fff;
    border:0;
    padding:10px 18px;
    border-radius:8px;
    cursor:pointer;
}
.btn-cancel {
    background:#f3f4f6;
    color:#111827;
    border:0;
    padding:10px 16px;
    border-radius:8px;
    margin-left:8px;
    cursor:pointer;
}

/* Table row action buttons (Edit/Delete) to match Taluka */
.btn-action {
    display:inline-block;
    border:0;
    padding:8px 12px;
    border-radius:20px;
    color:#fff;
    cursor:pointer;
    font-size:13px;
    margin-left:6px;
}
.btn-action.edit { background:#0b6ea8; box-shadow:0 4px 10px rgba(11,110,168,0.08); }
.btn-action.delete { background:#ef4444; box-shadow:0 4px 10px rgba(239,68,68,0.08); }

/* Pagination small buttons */
.btn-page {
    background:#eef2ff;
    color:#0b3b56;
    border:0;
    padding:6px 10px;
    border-radius:8px;
    cursor:pointer;
}

/* Inputs & filters styling consistent with UI */
.filters-row .field { margin-bottom:0; }
.filters-row .inp { padding:10px 12px; border-radius:8px; border:1px solid #e6eef6; background:#fff; }

/* Form label + helper text */
.field label { display:block; margin-bottom:6px; font-weight:600; color:#111827; font-size:14px; }
.field .muted { color:#6b7280; font-size:12px; display:block; margin-top:6px; }

/* Table */
.table th, .table td { padding:14px 12px; border-bottom:1px solid #f1f5f9; }

/* Keep card/title presentation consistent with ui shell */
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
});
</script>

<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
