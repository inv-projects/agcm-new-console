<?php
/* ============================================================
 * reports/service_dailyattendanceLog.php
 * Service Attendance — Date-wise / From-To Report (Core ERP)
 * ============================================================
 * - Filters: From Date, To Date (Flatpickr dd-mm-YYYY), Employee Name
 * - Employees = jos_admin_users where role_id = 4
 * - Presence rule:
 *     For each employee, if any log exists in jos_ierp_service_attendance_log
 *     between from..to => Present else Absent
 * - Shows:
 *     - In Time, Out Time (for single date: that day)
 *     - For date range: first_in_time + last_out_time within range
 *     - Coordinates (login/logout) -> map button + address (reverse geocode)
 *     - Login/Logout image: thumbnail inline, click opens modal preview (no new window)
 * - Export to Excel: flat HTML table (no merged cells)
 * - Print: only table (no buttons) in print view
 * - Prepared statements only, ui_autoshell
 * ============================================================ */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/initialize.php';
require_once __DIR__ . '/../includes/aclhelper.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    header('Location: ../login.php');
    exit;
}

date_default_timezone_set('Asia/Kolkata');

$con = $con ?? null;
if (!$con instanceof mysqli) { die('DB connection missing.'); }
if (session_status() === PHP_SESSION_NONE) { session_start(); }

/* ---------------- Helpers ---------------- */
function h($v){ return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

function base_url_guess(){
    if (defined('DOMAIN_URL')) return rtrim(DOMAIN_URL, '/') . '/';
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\','/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $dir = preg_replace('~/reports$~', '', $dir);
    return $scheme . '://' . $host . rtrim($dir, '/') . '/';
}
function file_url($path){
    $path = trim((string)$path);
    if ($path === '' || strtolower($path) === 'null') return '';
    if (preg_match('~^https?://~i', $path)) return $path;
    return base_url_guess() . ltrim($path, '/');
}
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
    return $dt ? $dt->format('d-m-Y') : '';
}

/* ---------------- Page meta for autoshell ---------------- */
$pageTitle   = 'Service Attendance Report';
$systemTitle = $systemTitle ?? 'ERP Console';
$systemCode  = $systemCode  ?? 'AGCM';

/* ---------------- Inputs ---------------- */
$fromYmd = parse_dmY_to_Ymd($_POST['from_date'] ?? '') ?: date('Y-m-d');
$toYmd   = parse_dmY_to_Ymd($_POST['to_date'] ?? '')   ?: $fromYmd;
$q       = trim((string)($_POST['q'] ?? ''));

$fromUI = format_Ymd_to_dmY($fromYmd);
$toUI   = format_Ymd_to_dmY($toYmd);

$isSingleDay = ($fromYmd === $toYmd);

/* ---------------- Export / Print flags ---------------- */
$mode = $_POST['mode'] ?? 'list'; // list | export | print

/* ---------------- Query ----------------
 * We want one row per employee (role_id=4) with:
 * - present_count
 * - first_in_time, last_out_time
 * - first_login_coord, last_logout_coord
 * - first_login_image, last_logout_image
 *
 * We use subqueries to get first/last log by id within date range.
 */
$sql = "
SELECT
  u.id AS emp_userid,
  u.name AS emp_name,
  u.username AS emp_username,
  u.mobile_no AS emp_mobile,

  COALESCE(p.present_cnt,0) AS present_cnt,

  fi.in_time  AS first_in_time,
  lo.out_time AS last_out_time,

  fi.login_coordinates  AS first_login_coordinates,
  lo.logout_coordinates AS last_logout_coordinates,

  fi.login_image  AS first_login_image,
  lo.logout_image AS last_logout_image

FROM jos_admin_users u

LEFT JOIN (
  SELECT userid, COUNT(*) AS present_cnt
  FROM jos_ierp_service_attendance_log
  WHERE entry_date BETWEEN ? AND ?
  GROUP BY userid
) p ON p.userid = u.id

LEFT JOIN jos_ierp_service_attendance_log fi
  ON fi.id = (
    SELECT id
    FROM jos_ierp_service_attendance_log
    WHERE userid = u.id AND entry_date BETWEEN ? AND ?
    ORDER BY id ASC
    LIMIT 1
  )

LEFT JOIN jos_ierp_service_attendance_log lo
  ON lo.id = (
    SELECT id
    FROM jos_ierp_service_attendance_log
    WHERE userid = u.id AND entry_date BETWEEN ? AND ?
    ORDER BY id DESC
    LIMIT 1
  )

WHERE u.role_id = 4
  AND (? = '' OR u.name LIKE CONCAT('%', ?, '%'))
ORDER BY u.name ASC, u.id ASC
";

$stmt = $con->prepare($sql);
if (!$stmt) { die('Prepare failed: ' . h($con->error)); }

$stmt->bind_param('ssssssss', $fromYmd, $toYmd, $fromYmd, $toYmd, $fromYmd, $toYmd, $q, $q);
$stmt->execute();
$res = $stmt->get_result();
$rows = [];
while ($r = $res->fetch_assoc()) $rows[] = $r;
$stmt->close();

/* ---------------- Render table (reusable) ---------------- */
function render_table($rows, $fromUI, $toUI, $isSingleDay){
    ?>
    <table class="table" id="attTable">
      <thead>
        <tr>
          <th style="width:70px;">SR No</th>
          <th>Employee</th>
          <th style="width:110px;">Status</th>
          <th style="width:120px;"><?php echo $isSingleDay ? 'In Time' : 'First In'; ?></th>
          <th style="width:120px;"><?php echo $isSingleDay ? 'Out Time' : 'Last Out'; ?></th>
          <th>Login Location</th>
          <th>Logout Location</th>
          <th style="width:130px;">Login Photo</th>
          <th style="width:130px;">Logout Photo</th>
        </tr>
      </thead>
      <tbody>
      <?php if (empty($rows)): ?>
        <tr><td colspan="9" style="text-align:center; padding:16px; opacity:.8;">No records.</td></tr>
      <?php else: ?>
        <?php $sr=0; foreach($rows as $r): $sr++; ?>
          <?php
            $present = ((int)($r['present_cnt'] ?? 0) > 0);
            $badgeStyle = $present
              ? 'background:#dcfce7;color:#065f46;border:1px solid #86efac;'
              : 'background:#fee2e2;color:#7f1d1d;border:1px solid #fca5a5;';

            $loginCoord  = trim((string)($r['first_login_coordinates'] ?? ''));
            $logoutCoord = trim((string)($r['last_logout_coordinates'] ?? ''));

            $loginImg  = file_url($r['first_login_image'] ?? '');
            $logoutImg = file_url($r['last_logout_image'] ?? '');

            $inTime  = $present ? (string)($r['first_in_time'] ?? '') : '';
            $outTime = $present ? (string)($r['last_out_time'] ?? '') : '';
          ?>
          <tr>
            <td><?php echo (int)$sr; ?></td>
            <td>
              <div style="font-weight:800;"><?php echo h($r['emp_name'] ?? ''); ?></div>
              <div style="opacity:.85; font-size:12px;">
                UserID: <?php echo (int)($r['emp_userid'] ?? 0); ?>
                <?php if (!empty($r['emp_mobile'])): ?> • Mob: <?php echo h($r['emp_mobile']); ?><?php endif; ?>
                <?php if (!empty($r['emp_username'])): ?> • <?php echo h($r['emp_username']); ?><?php endif; ?>
              </div>
            </td>

            <td>
              <span class="badge" style="<?php echo $badgeStyle; font-weight:700; ?>">
                <?php echo $present ? 'Present' : 'Absent'; ?>
              </span>
            </td>

            <td><?php echo h($inTime); ?></td>
            <td><?php echo h($outTime); ?></td>

            <td>
              <?php if ($present && $loginCoord !== '' && strtolower($loginCoord) !== 'null'): ?>
                <div style="font-size:12px;"><b>Coord:</b> <?php echo h($loginCoord); ?></div>
                <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap; margin-top:6px;">
                  <button type="button" class="btn secondary btnMap" data-coord="<?php echo h($loginCoord); ?>">View Map</button>
                  <span style="font-size:12px; opacity:.9;">
                    <b>Address:</b> <span class="addr" data-coord="<?php echo h($loginCoord); ?>">Loading…</span>
                  </span>
                </div>
              <?php else: ?>
                <span style="opacity:.75;">-</span>
              <?php endif; ?>
            </td>

            <td>
              <?php if ($present && $logoutCoord !== '' && strtolower($logoutCoord) !== 'null'): ?>
                <div style="font-size:12px;"><b>Coord:</b> <?php echo h($logoutCoord); ?></div>
                <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap; margin-top:6px;">
                  <button type="button" class="btn secondary btnMap" data-coord="<?php echo h($logoutCoord); ?>">View Map</button>
                  <span style="font-size:12px; opacity:.9;">
                    <b>Address:</b> <span class="addr" data-coord="<?php echo h($logoutCoord); ?>">Loading…</span>
                  </span>
                </div>
              <?php else: ?>
                <span style="opacity:.75;">-</span>
              <?php endif; ?>
            </td>

            <td>
              <?php if ($present && $loginImg !== ''): ?>
                <img class="thumb" data-full="<?php echo h($loginImg); ?>" src="<?php echo h($loginImg); ?>" alt="login"
                     style="width:110px;height:70px;object-fit:cover;border-radius:10px;border:1px solid rgba(0,0,0,.12);cursor:pointer;">
              <?php else: ?>
                <span style="opacity:.75;">-</span>
              <?php endif; ?>
            </td>

            <td>
              <?php if ($present && $logoutImg !== ''): ?>
                <img class="thumb" data-full="<?php echo h($logoutImg); ?>" src="<?php echo h($logoutImg); ?>" alt="logout"
                     style="width:110px;height:70px;object-fit:cover;border-radius:10px;border:1px solid rgba(0,0,0,.12);cursor:pointer;">
              <?php else: ?>
                <span style="opacity:.75;">-</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
      </tbody>
    </table>
    <?php
}

/* ---------------- Export (Excel) ---------------- */
if ($mode === 'export') {
    header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
    header("Content-Disposition: attachment; filename=service_attendance_{$fromYmd}_to_{$toYmd}.xls");
    echo "<meta charset='UTF-8'>";
    echo "<table border='1' cellpadding='6' cellspacing='0'>";
    echo "<thead><tr>";
    echo "<th>SR No</th><th>Employee</th><th>Status</th><th>".($isSingleDay?'In Time':'First In')."</th><th>".($isSingleDay?'Out Time':'Last Out')."</th>";
    echo "<th>Login Coordinates</th><th>Login Address</th><th>Logout Coordinates</th><th>Logout Address</th>";
    echo "</tr></thead><tbody>";

    $sr=0;
    foreach ($rows as $r){
        $sr++;
        $present = ((int)($r['present_cnt'] ?? 0) > 0);
        $loginCoord  = trim((string)($r['first_login_coordinates'] ?? ''));
        $logoutCoord = trim((string)($r['last_logout_coordinates'] ?? ''));
        $inTime  = $present ? (string)($r['first_in_time'] ?? '') : '';
        $outTime = $present ? (string)($r['last_out_time'] ?? '') : '';

        // Address from browser not available in export (no API calls server-side)
        echo "<tr>";
        echo "<td>".(int)$sr."</td>";
        echo "<td>".h($r['emp_name'] ?? '')."</td>";
        echo "<td>".($present?'Present':'Absent')."</td>";
        echo "<td>".h($inTime)."</td>";
        echo "<td>".h($outTime)."</td>";
        echo "<td>".h($loginCoord)."</td>";
        echo "<td></td>";
        echo "<td>".h($logoutCoord)."</td>";
        echo "<td></td>";
        echo "</tr>";
    }
    echo "</tbody></table>";
    exit;
}

/* ---------------- Print view (table only) ---------------- */
if ($mode === 'print') {
    ?>
    <!doctype html>
    <html>
    <head>
      <meta charset="utf-8">
      <title>Service Attendance Print</title>
      <style>
        body{font-family: Arial, sans-serif; margin:16px;}
        h2{margin:0 0 10px 0;}
        .meta{margin:0 0 12px 0; color:#333;}
        table{width:100%; border-collapse:collapse;}
        th,td{border:1px solid #999; padding:6px; font-size:12px; vertical-align:top;}
        th{background:#f2f2f2;}
      </style>
    </head>
    <body>
      <h2>Service Attendance</h2>
      <div class="meta">From: <b><?php echo h($fromUI); ?></b> &nbsp; To: <b><?php echo h($toUI); ?></b><?php if($q!==''):?> &nbsp; Name: <b><?php echo h($q); ?></b><?php endif;?></div>
      <?php
        // print without buttons/images (keep clean)
        echo "<table><thead><tr>";
        echo "<th>SR No</th><th>Employee</th><th>Status</th><th>".($isSingleDay?'In Time':'First In')."</th><th>".($isSingleDay?'Out Time':'Last Out')."</th>";
        echo "<th>Login Coordinates</th><th>Logout Coordinates</th>";
        echo "</tr></thead><tbody>";
        $sr=0;
        foreach($rows as $r){
            $sr++;
            $present = ((int)($r['present_cnt'] ?? 0) > 0);
            $loginCoord  = trim((string)($r['first_login_coordinates'] ?? ''));
            $logoutCoord = trim((string)($r['last_logout_coordinates'] ?? ''));
            $inTime  = $present ? (string)($r['first_in_time'] ?? '') : '';
            $outTime = $present ? (string)($r['last_out_time'] ?? '') : '';
            echo "<tr>";
            echo "<td>".(int)$sr."</td>";
            echo "<td>".h($r['emp_name'] ?? '')."</td>";
            echo "<td>".($present?'Present':'Absent')."</td>";
            echo "<td>".h($inTime)."</td>";
            echo "<td>".h($outTime)."</td>";
            echo "<td>".h($loginCoord)."</td>";
            echo "<td>".h($logoutCoord)."</td>";
            echo "</tr>";
        }
        echo "</tbody></table>";
      ?>
      <script>window.print();</script>
    </body>
    </html>
    <?php
    exit;
}

/* ---------------- Normal UI ---------------- */
ob_start();
?>
<div class="master-wrap">

  <div class="headbar">
    <div>
      <div style="font-size:18px; font-weight:800;">Service Attendance</div>
      <div style="opacity:.85; margin-top:2px;">
        From: <b><?php echo h($fromUI); ?></b> • To: <b><?php echo h($toUI); ?></b>
        <?php if ($q !== ''): ?> • Name: <b><?php echo h($q); ?></b><?php endif; ?>
      </div>
    </div>
    <div style="display:flex; gap:10px; align-items:center;">
      <a class="btn secondary" href="../dashboard.php">Back</a>
    </div>
  </div>

  <div class="card" style="margin-top:12px;">
    <div class="toolbar" style="display:flex; gap:12px; align-items:end; flex-wrap:wrap;">
      <form method="post" action="" id="filterForm" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end; width:100%;">
        <input type="hidden" name="mode" id="mode" value="list">

        <div class="field">
          <label>From Date</label>
          <input type="text" class="inp" id="from_date" name="from_date" placeholder="dd-mm-yyyy" autocomplete="off"
                 value="<?php echo h($fromUI); ?>">
        </div>

        <div class="field">
          <label>To Date</label>
          <input type="text" class="inp" id="to_date" name="to_date" placeholder="dd-mm-yyyy" autocomplete="off"
                 value="<?php echo h($toUI); ?>">
        </div>

        <div class="field" style="min-width:260px; flex:1;">
          <label>Employee Name</label>
          <input type="text" class="inp" name="q" placeholder="Search employee name..." value="<?php echo h($q); ?>">
        </div>

        <div class="field" style="min-width:120px;">
          <button class="btn primary" type="submit" onclick="document.getElementById('mode').value='list'">Search</button>
        </div>

        <div style="margin-left:auto; display:flex; gap:8px; flex-wrap:wrap; align-items:center; padding-bottom:6px;">
          <button class="btn success" type="submit" onclick="document.getElementById('mode').value='export'">Export Excel</button>
          <button class="btn secondary" type="submit" onclick="document.getElementById('mode').value='print'">Print</button>
          <div style="opacity:.85; padding-left:10px;">Total Employees: <b><?php echo (int)count($rows); ?></b></div>
        </div>
      </form>
    </div>
  </div>

  <div class="card" style="margin-top:12px;">
    <div class="table-wrap">
      <?php render_table($rows, $fromUI, $toUI, $isSingleDay); ?>
    </div>
  </div>

</div>

<!-- Image Preview Modal -->
<div id="imgModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.65); z-index:9999; align-items:center; justify-content:center; padding:20px;">
  <div style="background:#fff; border-radius:14px; max-width:900px; width:100%; max-height:90vh; overflow:auto; padding:12px; position:relative;">
    <button type="button" id="imgClose" class="btn danger" style="position:sticky; top:0; float:right;">Close</button>
    <div style="padding:10px;">
      <img id="imgFull" src="" alt="preview" style="width:100%; height:auto; border-radius:12px; border:1px solid rgba(0,0,0,.12);">
    </div>
  </div>
</div>

<!-- Map Modal -->
<div id="mapModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.65); z-index:9999; align-items:center; justify-content:center; padding:20px;">
  <div style="background:#fff; border-radius:14px; max-width:1000px; width:100%; max-height:90vh; overflow:hidden; position:relative;">
    <div style="padding:10px; display:flex; gap:10px; align-items:center; justify-content:space-between; border-bottom:1px solid #eee;">
      <div style="font-weight:800;">Map</div>
      <button type="button" id="mapClose" class="btn danger">Close</button>
    </div>
    <iframe id="mapFrame" src="" style="width:100%; height:70vh; border:0;"></iframe>
  </div>
</div>

<!-- Flatpickr (CDN) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<script>
(function(){
  // Flatpickr dd-mm-YYYY
  flatpickr("#from_date", { dateFormat: "d-m-Y", allowInput: true });
  flatpickr("#to_date",   { dateFormat: "d-m-Y", allowInput: true });

  // Image modal
  const imgModal = document.getElementById('imgModal');
  const imgFull  = document.getElementById('imgFull');
  const imgClose = document.getElementById('imgClose');

  document.addEventListener('click', function(e){
    const t = e.target;
    if (t && t.classList && t.classList.contains('thumb')) {
      const src = t.getAttribute('data-full') || '';
      if (!src) return;
      imgFull.src = src;
      imgModal.style.display = 'flex';
    }
  });
  imgClose.addEventListener('click', ()=>{ imgModal.style.display='none'; imgFull.src=''; });
  imgModal.addEventListener('click', (e)=>{ if(e.target === imgModal){ imgModal.style.display='none'; imgFull.src=''; } });

  // Map modal
  const mapModal = document.getElementById('mapModal');
  const mapFrame = document.getElementById('mapFrame');
  const mapClose = document.getElementById('mapClose');

  document.addEventListener('click', function(e){
    const t = e.target;
    if (t && t.classList && t.classList.contains('btnMap')) {
      const coord = t.getAttribute('data-coord') || '';
      if (!coord) return;
      mapFrame.src = 'https://www.google.com/maps?q=' + encodeURIComponent(coord) + '&output=embed';
      mapModal.style.display = 'flex';
    }
  });
  mapClose.addEventListener('click', ()=>{ mapModal.style.display='none'; mapFrame.src=''; });
  mapModal.addEventListener('click', (e)=>{ if(e.target === mapModal){ mapModal.style.display='none'; mapFrame.src=''; } });

  // Address reverse geocode (remove title; only value)
  const addrs = Array.from(document.querySelectorAll('.addr[data-coord]'));
  function parseCoord(coord){
    const parts = String(coord).split(',');
    if (parts.length < 2) return null;
    const lat = parseFloat(parts[0].trim());
    const lon = parseFloat(parts[1].trim());
    if (Number.isNaN(lat) || Number.isNaN(lon)) return null;
    return {lat, lon};
  }
  async function fetchAddress(el){
    const coord = el.getAttribute('data-coord') || '';
    const p = parseCoord(coord);
    if (!p) { el.textContent = 'Invalid coords'; return; }
    const url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=' + encodeURIComponent(p.lat) + '&lon=' + encodeURIComponent(p.lon);
    try{
      const res = await fetch(url, { headers: { 'Accept':'application/json' } });
      if(!res.ok) throw new Error('HTTP '+res.status);
      const data = await res.json();
      el.textContent = (data && (data.display_name||'')) ? data.display_name : '';
    }catch(e){
      el.textContent = '';
    }
  }
  let i=0;
  const timer = setInterval(()=>{
    if(i>=addrs.length){ clearInterval(timer); return; }
    fetchAddress(addrs[i]);
    i++;
  }, 900);
})();
</script>
<?php
$CONTENT = ob_get_clean();
require_once __DIR__ . '/../includes/ui_autoshell.php';
