<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    redirect('../login.php');
}
date_default_timezone_set('Asia/Kolkata');

$con = $con ?? null;
if (!$con instanceof mysqli) { die('DB connection missing.'); }

if (session_status() === PHP_SESSION_NONE) { session_start(); }

/* ---------------- Helpers ---------------- */
function h($v){ return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

function parse_dmY_to_Ymd($d){
    $d = trim((string)$d);
    if ($d === '') return null;
    $dt = DateTime::createFromFormat('d-m-Y', $d);
    return $dt ? $dt->format('Y-m-d') : null;
}
function format_Ymd_to_dmY($d){
    $d = trim((string)$d);
    if ($d === '' || $d === '0000-00-00') return '';
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt ? $dt->format('d-m-Y') : $d;
}

/* ---------------- CSRF ---------------- */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
function csrf_token(){ return $_SESSION['csrf_token']; }
function verify_csrf(){
    $t = $_POST['csrf_token'] ?? '';
    return $t && hash_equals($_SESSION['csrf_token'] ?? '', $t);
}

/* ---------------- Config ---------------- */
$TABLE_COMPLAINT = 'jos_ierp_complaint';
$TABLE_STATUSLOG = 'jos_ierp_complaint_statuslog';

/* ---------------- MENU META + ACL (same as report pages) ---------------- */
$aclMeta = erp_get_menu_meta_and_acl($con);

$menuMetaTitle  = $aclMeta['title']    ?? 'Update Complaint Status';
$menuMetaRemark = $aclMeta['remark']   ?? 'Update complaint status with history';
$canView        = $aclMeta['can_view'] ?? true;
$canAdd         = $aclMeta['can_add']  ?? true;
$canEdit        = $aclMeta['can_edit'] ?? true;

$userObj = current_user() ?? [];
$user        = $userObj;
$pageTitle   = $menuMetaTitle;
$systemTitle = 'ERP Console';
$systemCode  = 'AGCM';
$userName    = $user['name'] ?? 'User';
$userLoginId = $user['login_id'] ?? ($user['email'] ?? ($user['mobile_no'] ?? ''));

if (!$canView) {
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

/* ---------------- State (POST-only open) ---------------- */
$ok  = $_GET['ok']  ?? '';
$err = $_GET['err'] ?? '';

$cid = 0;
$edit_log_id = 0;
$editingLog = null;

/* Accept complaint id only through POST, then keep in session */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {    
    if (!empty($_POST['cid'])) {
        $cid = (int)$_POST['cid'];
        $_SESSION['update_complaint_cid'] = $cid;
    }
    if (!empty($_POST['edit_log_id'])) {
        $edit_log_id = (int)$_POST['edit_log_id'];
    }
   
}

/* Use session if page refreshed */
if (!$cid && !empty($_SESSION['update_complaint_cid'])) {
    $cid = (int)$_SESSION['update_complaint_cid'];
}

/* ---------------- Save handler ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['save_status'])) {

    if (!$canAdd && !$canEdit) {
        header("Location: update_complaint_status.php?err=" . urlencode("You don't have permission to save."));
        exit;
    }
    if (!verify_csrf()) {
        header("Location: update_complaint_status.php?err=" . urlencode("Invalid CSRF token."));
        exit;
    }

    $cid_post = (int)($_POST['cid_hidden'] ?? 0);
    if ($cid_post <= 0) {
        header("Location: update_complaint_status.php?err=" . urlencode("Complaint not selected."));
        exit;
    }
    $_SESSION['update_complaint_cid'] = $cid_post;
    $cid = $cid_post;

    $log_id   = (int)($_POST['log_id'] ?? 0); // 0 = new
    $status   = trim((string)($_POST['complaintstatus'] ?? ''));
    $desc     = trim((string)($_POST['description'] ?? ''));
    $date_dmY = trim((string)($_POST['date'] ?? ''));
    $date_ymd = parse_dmY_to_Ymd($date_dmY);

    if ($status === '') {
        header("Location: update_complaint_status.php?err=" . urlencode("Please select complaint status."));
        exit;
    }
    if (!$date_ymd) {
        header("Location: update_complaint_status.php?err=" . urlencode("Please select valid date."));
        exit;
    }

    $userid = (int)($_SESSION['userid'] ?? ($_SESSION['user']['id'] ?? 0));
    $now = date("Y-m-d H:i:s");

    $con->begin_transaction();
    try {
        // status log insert/update
        if ($log_id > 0) {
            $sql = "UPDATE {$TABLE_STATUSLOG}
                    SET status=?, cid=?, description=?, logtime=?, date=?, userid=?
                    WHERE id=? AND cid=?";
            $st = $con->prepare($sql);
            if (!$st) throw new Exception("Prepare failed (statuslog update)");
            $st->bind_param("sissssii", $status, $cid, $desc, $now, $date_ymd, $userid, $log_id, $cid);
            if (!$st->execute()) throw new Exception("Execute failed (statuslog update)");
            $st->close();
        } else {
            $sql = "INSERT INTO {$TABLE_STATUSLOG} (status, cid, description, logtime, date, userid)
                    VALUES (?,?,?,?,?,?)";
            $st = $con->prepare($sql);
            if (!$st) throw new Exception("Prepare failed (statuslog insert)");
            $st->bind_param("sisssi", $status, $cid, $desc, $now, $date_ymd, $userid);
            if (!$st->execute()) throw new Exception("Execute failed (statuslog insert)");
            $st->close();
        }

        // complaint master update
        $sql2 = "UPDATE {$TABLE_COMPLAINT}
                 SET complaintstatus=?, description=?, statusdate=?
                 WHERE id=?";
        $st2 = $con->prepare($sql2);
        if (!$st2) throw new Exception("Prepare failed (complaint update)");
        $st2->bind_param("sssi", $status, $desc, $date_ymd, $cid);
        if (!$st2->execute()) throw new Exception("Execute failed (complaint update)");
        $st2->close();

        $con->commit();
        header("Location: update_complaint_status.php?ok=" . urlencode("Status saved successfully."));
        exit;

    } catch (Throwable $ex) {
        $con->rollback();
        header("Location: update_complaint_status.php?err=" . urlencode("Save failed: " . $ex->getMessage()));
        exit;
    }
}

/* ---------------- Fetch complaint + logs ---------------- */
$complaint = null;
$statusLogs = [];

if ($cid > 0) {
    $st = $con->prepare("
    SELECT c.*,
           pt.name AS process_type_name
    FROM {$TABLE_COMPLAINT} c
    LEFT JOIN jos_complaint_process_type pt
           ON pt.id = c.process_type
    WHERE c.id = ?
    LIMIT 1
");
$st->bind_param("i", $cid);
$st->execute();
$complaint = $st->get_result()->fetch_assoc();
$st->close();


    $st2 = $con->prepare("SELECT id, date, status, description
                          FROM {$TABLE_STATUSLOG}
                          WHERE cid=?
                          ORDER BY date DESC, id DESC");
    $st2->bind_param("i", $cid);
    $st2->execute();
    $res2 = $st2->get_result();
    while($r=$res2->fetch_assoc()) $statusLogs[]=$r;
    $st2->close();

    if ($edit_log_id > 0) {
        $st3 = $con->prepare("SELECT id, date, status, description
                              FROM {$TABLE_STATUSLOG}
                              WHERE id=? AND cid=? LIMIT 1");
        $st3->bind_param("ii", $edit_log_id, $cid);
        $st3->execute();
        $editingLog = $st3->get_result()->fetch_assoc();
        $st3->close();
    }
}

/* ---------------- Status options ----------------
   If you have master table, replace only when confirmed.
*/
/* ---------------- Complaint Status Master ---------------- */
$STATUS_TABLE = 'jos_ierp_complaintstatus';
$statusOptions = [];

$st = $con->prepare("SELECT id, name FROM {$STATUS_TABLE} ORDER BY id ASC");
$st->execute();
$res = $st->get_result();
while ($r = $res->fetch_assoc()) {
    $statusOptions[(int)$r['id']] = $r['name'];
}
$st->close();    


/* ---------------- Complaint Process Type Master ---------------- */
$PROCESS_TABLE = 'jos_complaint_process_type';
$processTypeMap = [];

$stp = $con->prepare("SELECT id, name FROM {$PROCESS_TABLE} ORDER BY id ASC");
$stp->execute();
$resP = $stp->get_result();
while ($r = $resP->fetch_assoc()) {
    $processTypeMap[(int)$r['id']] = $r['name'];
}
$stp->close();


/* Defaults for form */
$form_log_id = $editingLog['id'] ?? 0;
$form_date   = $editingLog ? format_Ymd_to_dmY($editingLog['date']) : date('d-m-Y');
$form_status = $editingLog['status'] ?? '';
$form_desc   = $editingLog['description'] ?? '';

/* ---------------- Render (ONLY ONCE) ---------------- */
ob_start();
?>
<div class="master-wrap">
    <div class="headbar no-print">
    <div>
        <h1 class="page-title"><?php echo h($menuMetaTitle); ?></h1>
        <div class="page-subtitle"><?php echo h($menuMetaRemark); ?></div>
    </div>
</div>


    </div>

    <?php if ($ok): ?>
        <div class="alert success no-print" style="margin:12px 0;"><?php echo h($ok); ?></div>
    <?php endif; ?>
    <?php if ($err): ?>
        <div class="alert danger no-print" style="margin:12px 0;"><?php echo h($err); ?></div>
    <?php endif; ?>

    <?php if (!$cid || !$complaint): ?>
        <div class="card" style="padding:18px; background:#fff; border-radius:16px;">
            <div class="alert warn">No complaint selected. Open this page using POST from complaint report/list.</div>
            <form method="post" class="no-print" style="margin-top:10px;">
                <button type="submit" name="clear_context" value="1" class="btn secondary">Clear Session Context</button>
            </form>
        </div>
    <?php else: ?>

        <!-- Header info -->
        <div class="card" style="padding:14px 16px; background:#fff; border-radius:16px; margin:12px 0;">
            <div style="font-weight:800; font-size:16px; margin-bottom:8px;">Update Complaint Status</div>

            <div style="display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px;">
                <div>
                    <div><b>Customer Name :</b> <?php echo h($complaint['customername'] ?? $complaint['customer'] ?? ''); ?></div>
                   
                </div>

               
                    
       <div>
    <b>Complaint Process Type :</b>
    <?php echo h($complaint['process_type_name'] ?? ''); ?>
</div>
                 
    <div style="margin-top:4px;"><b>Complaint Status Description :</b></div>
          
               
                    <div><b>Complaint Status :</b>
<?php echo h($statusOptions[(int)($complaint['complaintstatus'] ?? 0)] ?? ''); ?>
</div>
                </div>
            </div>
        </div>

        <!-- Status history (new ERP UI) -->
        <div class="card" style="padding:14px 16px; background:#fff; border-radius:16px; margin-top:10px;">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:10px;">
                <div style="font-weight:800; font-size:16px;">Status History</div>
               <div class="muted hide-complaint-id" style="font-size:12px;">Complaint ID: #<?php echo (int)$cid; ?></div>
    
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th style="width:160px;">Date</th>
                        <th style="width:180px;">Status</th>
                        <th>Description</th>
                        <th class="no-print" style="width:150px;">Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($statusLogs)): ?>
                        <tr><td colspan="4" style="text-align:center; padding:18px;">No status logs found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($statusLogs as $r): ?>
                            <tr>
                                <td><?php echo h(format_Ymd_to_dmY($r['date'] ?? '')); ?></td>
                                <td>
    <span class="badge">
        <?php echo h($statusOptions[(int)$r['status']] ?? ''); ?>
    </span>
</td>

                                <td><?php echo h($r['description'] ?? ''); ?></td>
                                <td class="no-print">
                                    <?php if ($canEdit): ?>
                                        <form method="post" style="display:inline;">
                                            <input type="hidden" name="cid" value="<?php echo (int)$cid; ?>">
                                            <input type="hidden" name="edit_log_id" value="<?php echo (int)$r['id']; ?>">
                                            <button type="submit" class="btn primary" style="padding:4px 10px; font-size:12px;">Edit</button>
                                        </form>
                                    <?php else: ?> — <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Update form (new ERP UI) -->
        <div class="card" style="padding:14px 16px; background:#fff; border-radius:16px; margin-top:12px;">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:10px;">
                <div style="font-weight:800; font-size:16px;">Update Status</div>
                <?php if ((int)$form_log_id > 0): ?>
                    <div class="muted" style="font-size:12px;">Editing Log ID: #<?php echo (int)$form_log_id; ?></div>
                <?php endif; ?>
            </div>

            <form method="post" id="statusForm" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
                <input type="hidden" name="save_status" value="1">
                <input type="hidden" name="cid_hidden" value="<?php echo (int)$cid; ?>">
                <input type="hidden" name="log_id" value="<?php echo (int)$form_log_id; ?>">

                <div style="display:grid; grid-template-columns:repeat(6,minmax(0,1fr)); gap:12px; align-items:end;">
                    <div class="field" style="grid-column:1 / span 2;">
                        <label>Date</label>
                        <input type="text" name="date" id="date" class="inp"
                               value="<?php echo h($form_date); ?>" placeholder="DD-MM-YYYY" required>
                    </div>

                    <div class="field" style="grid-column:3 / span 2;">
                        <label>Complaint Status</label>
                       <select name="complaintstatus" class="inp" required> 
    <option value="">Select Complaint Status</option>
    <?php foreach ($statusOptions as $id => $name): ?>
        <option value="<?php echo (int)$id; ?>"
            <?php echo ((int)$form_status === (int)$id ? 'selected' : ''); ?>>
            <?php echo h($name); ?>
        </option>
    <?php endforeach; ?>
</select>

                    </div>

                    <div class="field" style="grid-column:1 / span 6;">
                        <label>Description</label>
                        <textarea name="description" class="inp" rows="3" placeholder="Enter description..."><?php echo h($form_desc); ?></textarea>
                    </div>
                </div>

                <div class="no-print" style="display:flex; justify-content:center; gap:10px; margin-top:14px; flex-wrap:wrap;">
                    <?php if ($canAdd || $canEdit): ?>
                        <button type="submit" class="btn success" style="min-width:140px;">Save</button>
                    <?php endif; ?>

                    <?php if ((int)$form_log_id > 0): ?>
                        <a href="update_complaint_status.php" class="btn secondary" style="min-width:140px; text-align:center;">Back to List</a>
                    <?php endif; ?>

                  
                </div>
            </form>
        </div>

    <?php endif; ?>
</div>

<style>
@media print{
    .no-print{ display:none !important; }
    body{ background:#fff !important; }
    .card{ box-shadow:none !important; }
}

.hide-complaint-id{
    display: none !important;
}

</style>




<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script>
document.addEventListener('DOMContentLoaded', function(){
    try{ flatpickr("#date", { dateFormat:"d-m-Y", allowInput:true, disableMobile:true }); }catch(e){}

    document.getElementById('statusForm')?.addEventListener('submit', function(e){
        const st = (this.querySelector('[name="complaintstatus"]')?.value || '').trim();
        const dt = (this.querySelector('[name="date"]')?.value || '').trim();
        if(!dt){ alert('Please select date'); e.preventDefault(); return; }
        if(!st){ alert('Please select complaint status'); e.preventDefault(); return; }
    });
});
</script>

<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
exit;
